<?php
/**
 * Provider-agnostic model selection.
 *
 * The Agents API default chat handler requires an explicit provider + model
 * (from the request or the agent's default config). To stay provider-agnostic
 * this shim asks core's AI Client registry which configured provider can
 * generate text and picks its first suitable model — whatever key the site
 * owner saved in the core AI settings wins.
 *
 * @package docs-chatbot-agents-api
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

defined( 'ABSPATH' ) || exit;

const DCAA_AUTOSELECT_TRANSIENT = 'dcaa_provider_autoselect_v3';

/**
 * Preferred model ID prefixes per provider, best first. Providers list dated
 * model IDs (e.g. claude-haiku-4-5-20251001), so these are matched as
 * prefixes against the actual list.
 *
 * Deliberately older, non-thinking models: current WordPress AI provider
 * plugins do not round-trip thinking-block signatures yet (see
 * https://github.com/WordPress/ai-provider-for-anthropic/pull/20), which
 * breaks the Agents API tool loop with thinking-by-default models. Don't
 * "upgrade" these until that ships. Providers/models not listed here fall
 * back to the first suitable model the provider reports.
 */
const DCAA_PREFERRED_MODELS = array(
	'anthropic' => array( 'claude-haiku-4-5', 'claude-sonnet-4-5' ),
	'openai'    => array( 'gpt-4o-mini', 'gpt-4.1-mini' ),
	'google'    => array( 'gemini-2.0-flash' ),
);

/**
 * Picks the first configured provider + text-generation model.
 *
 * Model discovery can hit the provider's API, so the result is cached for
 * five minutes.
 *
 * @return array{provider: string, model: string}|null Null when no provider is configured.
 */
function dcaa_autoselect_provider_model(): ?array {
	/**
	 * Filters the provider/model pair before autoselection.
	 *
	 * Return array( 'provider' => ..., 'model' => ... ) to pin a specific
	 * model instead of letting autoselect pick the provider's first one —
	 * e.g. to force an older non-thinking model:
	 *
	 *     add_filter( 'dcaa_provider_model', fn() => array(
	 *         'provider' => 'anthropic',
	 *         'model'    => 'claude-haiku-4-5',
	 *     ) );
	 *
	 * @param array|null $choice Pinned { provider, model } pair, or null to autoselect.
	 */
	$pinned = apply_filters( 'dcaa_provider_model', null );
	if ( is_array( $pinned ) && ! empty( $pinned['provider'] ) && ! empty( $pinned['model'] ) ) {
		return array(
			'provider' => (string) $pinned['provider'],
			'model'    => (string) $pinned['model'],
		);
	}

	if ( ! function_exists( 'wp_supports_ai' ) || ! wp_supports_ai() || ! class_exists( AiClient::class ) ) {
		return null;
	}

	$cached = get_transient( DCAA_AUTOSELECT_TRANSIENT );
	if ( is_array( $cached ) && isset( $cached['provider'], $cached['model'] ) ) {
		return $cached;
	}

	$registry     = AiClient::defaultRegistry();
	$requirements = new ModelRequirements( array( CapabilityEnum::textGeneration() ), array() );

	foreach ( $registry->getRegisteredProviderIds() as $provider_id ) {
		try {
			if ( ! $registry->isProviderConfigured( $provider_id ) ) {
				continue;
			}

			$models = $registry->findProviderModelsMetadataForSupport( $provider_id, $requirements );
			if ( empty( $models ) ) {
				continue;
			}

			$available = array_map(
				static fn( $model ) => $model->getId(),
				$models
			);

			$model_id = $available[0];
			foreach ( DCAA_PREFERRED_MODELS[ $provider_id ] ?? array() as $preferred ) {
				foreach ( $available as $candidate ) {
					if ( $candidate === $preferred || str_starts_with( $candidate, $preferred . '-' ) ) {
						$model_id = $candidate;
						break 2;
					}
				}
			}

			$choice = array(
				'provider' => $provider_id,
				'model'    => $model_id,
			);

			set_transient( DCAA_AUTOSELECT_TRANSIENT, $choice, 5 * MINUTE_IN_SECONDS );

			return $choice;
		} catch ( Throwable $error ) {
			// A misbehaving provider must not break the loop over the others.
			continue;
		}
	}

	return null;
}
