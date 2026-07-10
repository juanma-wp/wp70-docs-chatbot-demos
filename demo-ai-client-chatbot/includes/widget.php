<?php
/**
 * Front-end chat widget, rendered with the Interactivity API.
 *
 * Server-rendered markup with data-wp-* directives (processed manually via
 * wp_interactivity_process_directives(), since this is not block content)
 * plus a plain ES-module store — no build step.
 *
 * @package docs-chatbot-ai-client
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		if ( ! dcac_can_chat() ) {
			return;
		}

		wp_enqueue_style( 'dcac-widget', DCAC_URL . 'assets/style.css', array(), DCAC_VERSION );

		wp_register_script_module(
			'@docs-chatbot-ai-client/view',
			DCAC_URL . 'assets/view.js',
			array( '@wordpress/interactivity' ),
			DCAC_VERSION
		);
		wp_enqueue_script_module( '@docs-chatbot-ai-client/view' );
	}
);

add_action(
	'wp_footer',
	static function (): void {
		if ( ! dcac_can_chat() ) {
			return;
		}

		wp_interactivity_state(
			'docsChatbotAiClient',
			array(
				'open'     => false,
				'sending'  => false,
				'input'    => '',
				'messages' => array(),
				'restUrl'  => rest_url( 'docs-chatbot/v1/chat' ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);

		ob_start();
		?>
		<div class="dcac-widget" data-wp-interactive="docsChatbotAiClient">
			<button type="button" class="dcac-fab" data-wp-on--click="actions.toggle" aria-label="<?php esc_attr_e( 'Ask the docs', 'docs-chatbot-ai-client' ); ?>">💬</button>
			<section class="dcac-panel" data-wp-bind--hidden="!state.open" aria-label="<?php esc_attr_e( 'Docs chatbot', 'docs-chatbot-ai-client' ); ?>">
				<header class="dcac-header">
					<strong><?php esc_html_e( 'Docs assistant', 'docs-chatbot-ai-client' ); ?></strong>
					<span class="dcac-engine"><?php esc_html_e( 'core AI Client', 'docs-chatbot-ai-client' ); ?></span>
					<button type="button" data-wp-on--click="actions.toggle" aria-label="<?php esc_attr_e( 'Close', 'docs-chatbot-ai-client' ); ?>">×</button>
				</header>
				<div class="dcac-messages" data-wp-watch="callbacks.scrollToBottom">
					<template data-wp-each--msg="state.messages" data-wp-each-key="context.msg.id">
						<div class="dcac-msg" data-wp-class--is-user="context.msg.isUser" data-wp-class--is-error="context.msg.isError">
							<p data-wp-text="context.msg.text"></p>
							<ul class="dcac-sources" data-wp-bind--hidden="!context.msg.hasSources">
								<template data-wp-each--src="context.msg.sources" data-wp-each-key="context.src.url">
									<li><a target="_blank" rel="noopener" data-wp-bind--href="context.src.url" data-wp-text="context.src.title"></a></li>
								</template>
							</ul>
						</div>
					</template>
				</div>
				<p class="dcac-typing" data-wp-bind--hidden="!state.sending"><?php esc_html_e( 'Searching the docs…', 'docs-chatbot-ai-client' ); ?></p>
				<form class="dcac-form" data-wp-on--submit="actions.send">
					<input
						type="text"
						data-wp-bind--value="state.input"
						data-wp-on--input="actions.updateInput"
						placeholder="<?php esc_attr_e( 'Ask the docs…', 'docs-chatbot-ai-client' ); ?>"
					/>
					<button type="submit" data-wp-bind--disabled="state.sending"><?php esc_html_e( 'Send', 'docs-chatbot-ai-client' ); ?></button>
				</form>
			</section>
		</div>
		<?php
		echo wp_interactivity_process_directives( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
);
