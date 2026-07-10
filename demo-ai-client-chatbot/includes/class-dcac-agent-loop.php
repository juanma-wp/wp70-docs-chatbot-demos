<?php
/**
 * Minimal agentic loop on top of the WordPress 7.0 core AI Client.
 *
 * Modeled on the loop in felixarntz/wp-ai-sdk-chatbot-demo, but with none of
 * its bundling: core's `wp_ai_client_prompt()` declares abilities as function
 * declarations (`using_abilities()`) and core's
 * `WP_AI_Client_Ability_Function_Resolver` executes the function calls the
 * model makes, so the whole loop fits in one method.
 *
 * @package docs-chatbot-ai-client
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

defined( 'ABSPATH' ) || exit;

class DCAC_Agent_Loop {

	private const MAX_TURNS = 5;

	/**
	 * Preferred models as [provider ID, model ID prefix] tuples, best first.
	 * Providers list dated model IDs (e.g. claude-haiku-4-5-20251001), so
	 * prefixes are resolved against the actual list at runtime; with no match
	 * the registry falls back to any suitable configured model.
	 *
	 * Deliberately older, non-thinking models: current WordPress AI provider
	 * plugins do not round-trip thinking-block signatures yet (see
	 * https://github.com/WordPress/ai-provider-for-anthropic/pull/20), which
	 * breaks multi-turn tool loops with thinking-by-default models. Don't
	 * "upgrade" these until that ships.
	 */
	private const MODEL_PREFERENCE = array(
		array( 'anthropic', 'claude-haiku-4-5' ),
		array( 'anthropic', 'claude-sonnet-4-5' ),
		array( 'openai', 'gpt-4o-mini' ),
		array( 'google', 'gemini-2.0-flash' ),
	);

	/**
	 * Runs a chat turn: prompt the model, execute any ability calls it makes,
	 * feed the results back, and repeat until it answers in plain text.
	 *
	 * @param string $message User message for this turn.
	 * @param array  $history Prior turns as { role: user|assistant, text } arrays (client-held).
	 * @return array|WP_Error { reply, sources } on success.
	 */
	public function run( string $message, array $history ) {
		if ( ! wp_supports_ai() ) {
			return new WP_Error(
				'dcac_ai_unsupported',
				__( 'AI is not available. Configure an AI provider in wp-admin first.', 'docs-chatbot-ai-client' ),
				array( 'status' => 503 )
			);
		}

		$messages = $this->history_to_messages( $history );

		$messages[] = new Message(
			MessageRoleEnum::user(),
			array( new MessagePart( $message ) )
		);

		$resolver = new WP_AI_Client_Ability_Function_Resolver( DCAC_ABILITY );

		/**
		 * Filters the preferred models for the docs chatbot.
		 *
		 * [provider ID, model ID prefix] tuples, in order of preference.
		 * Prefixes are resolved against the models the configured providers
		 * actually list; entries with no match are skipped.
		 *
		 * @param array $preference List of [provider, model-id-prefix] tuples.
		 */
		$preferred        = (array) apply_filters( 'dcac_model_preference', self::MODEL_PREFERENCE );
		$model_preference = $this->resolve_model_preference( $preferred );

		for ( $turn = 0; $turn < self::MAX_TURNS; $turn++ ) {
			$builder = wp_ai_client_prompt( $messages )
				->using_system_instruction( $this->get_system_instruction() )
				->using_abilities( DCAC_ABILITY );

			if ( array() !== $model_preference ) {
				$builder = $builder->using_model_preference( ...$model_preference );
			}

			$result = $builder->generate_text_result();

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$reply_message = $result->toMessage();
			$messages[]    = $reply_message;

			if ( ! $resolver->has_ability_calls( $reply_message ) ) {
				return array(
					'reply'   => $this->message_to_text( $reply_message ),
					'sources' => dcac_take_sources(),
				);
			}

			// Execute the requested ability calls and hand the responses back to the model.
			$messages[] = $resolver->execute_abilities( $reply_message );
		}

		return new WP_Error(
			'dcac_max_turns',
			__( 'The assistant did not reach an answer within the allowed number of steps.', 'docs-chatbot-ai-client' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Resolves [provider, model ID prefix] tuples to the exact model IDs the
	 * configured providers list (the SDK's model preference matching is
	 * exact, while providers report dated IDs like claude-haiku-4-5-20251001).
	 *
	 * @param array $preferred [provider ID, model ID prefix] tuples, best first.
	 * @return array [provider ID, exact model ID] tuples for using_model_preference().
	 */
	private function resolve_model_preference( array $preferred ): array {
		static $cache = array();

		$cache_key = md5( wp_json_encode( $preferred ) );
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}

		$registry     = AiClient::defaultRegistry();
		$requirements = new ModelRequirements( array( CapabilityEnum::textGeneration() ), array() );
		$available    = array();
		$resolved     = array();

		foreach ( $preferred as $tuple ) {
			if ( ! is_array( $tuple ) || 2 !== count( $tuple ) ) {
				continue;
			}
			list( $provider_id, $prefix ) = $tuple;

			try {
				if ( ! isset( $available[ $provider_id ] ) ) {
					$available[ $provider_id ] = array();
					if ( $registry->hasProvider( $provider_id ) && $registry->isProviderConfigured( $provider_id ) ) {
						foreach ( $registry->findProviderModelsMetadataForSupport( $provider_id, $requirements ) as $model ) {
							$available[ $provider_id ][] = $model->getId();
						}
					}
				}
			} catch ( Throwable $error ) {
				continue;
			}

			foreach ( $available[ $provider_id ] as $model_id ) {
				if ( $model_id === $prefix || str_starts_with( $model_id, $prefix . '-' ) ) {
					$resolved[] = array( $provider_id, $model_id );
				}
			}
		}

		$cache[ $cache_key ] = $resolved;

		return $resolved;
	}

	/**
	 * Converts client-held history into SDK message DTOs.
	 *
	 * @param array $history { role, text } arrays.
	 * @return array<Message>
	 */
	private function history_to_messages( array $history ): array {
		$messages = array();

		foreach ( $history as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['role'], $entry['text'] ) || '' === trim( (string) $entry['text'] ) ) {
				continue;
			}

			$role = 'user' === $entry['role'] ? MessageRoleEnum::user() : MessageRoleEnum::model();

			$messages[] = new Message( $role, array( new MessagePart( (string) $entry['text'] ) ) );
		}

		return $messages;
	}

	/**
	 * Extracts the plain-text parts of a model message.
	 *
	 * @param Message $message The model reply.
	 * @return string
	 */
	private function message_to_text( Message $message ): string {
		$text = '';

		foreach ( $message->getParts() as $part ) {
			if ( $part->getType()->isText() ) {
				$text .= $part->getText();
			}
		}

		return trim( $text );
	}

	/**
	 * The system instruction that turns a generic model into a docs assistant.
	 *
	 * @return string
	 */
	private function get_system_instruction(): string {
		return sprintf(
			'You are the documentation assistant for the website "%s". ' .
			'Before answering any question, use the search function to look up the documentation. ' .
			'Answer only with information found in the search results, in the same language the user used. ' .
			'Keep answers short and practical. When the documentation does not cover the question, say so plainly. ' .
			'Write in plain text without Markdown formatting; the interface cannot render it. ' .
			'Do not include raw URLs in your answer; the interface lists the source pages separately.',
			get_bloginfo( 'name' )
		);
	}
}
