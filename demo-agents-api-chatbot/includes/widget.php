<?php
/**
 * Front-end chat widget, rendered with the Interactivity API.
 *
 * Same widget as demo 1, but it talks to the Agents API substrate route
 * (POST /wp-json/agents-api/v1/chat) and threads the session_id it gets
 * back — the server owns the transcript, the client holds one string.
 *
 * @package docs-chatbot-agents-api
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		if ( ! dcaa_can_chat() || ! dcaa_agents_api_active() ) {
			return;
		}

		wp_enqueue_style( 'dcaa-widget', DCAA_URL . 'assets/style.css', array(), DCAA_VERSION );

		wp_register_script_module(
			'@docs-chatbot-agents-api/view',
			DCAA_URL . 'assets/view.js',
			array( '@wordpress/interactivity' ),
			DCAA_VERSION
		);
		wp_enqueue_script_module( '@docs-chatbot-agents-api/view' );
	}
);

add_action(
	'wp_footer',
	static function (): void {
		if ( ! dcaa_can_chat() || ! dcaa_agents_api_active() ) {
			return;
		}

		wp_interactivity_state(
			'docsChatbotAgentsApi',
			array(
				'open'      => false,
				'sending'   => false,
				'input'     => '',
				'messages'  => array(),
				'sessionId' => '',
				'agent'     => DCAA_AGENT,
				'restUrl'   => rest_url( 'agents-api/v1/chat' ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
			)
		);

		ob_start();
		?>
		<div class="dcaa-widget" data-wp-interactive="docsChatbotAgentsApi">
			<button type="button" class="dcaa-fab" data-wp-on--click="actions.toggle" aria-label="<?php esc_attr_e( 'Ask the docs', 'docs-chatbot-agents-api' ); ?>">💬</button>
			<section class="dcaa-panel" data-wp-bind--hidden="!state.open" aria-label="<?php esc_attr_e( 'Docs chatbot', 'docs-chatbot-agents-api' ); ?>">
				<header class="dcaa-header">
					<strong><?php esc_html_e( 'Docs assistant', 'docs-chatbot-agents-api' ); ?></strong>
					<span class="dcaa-engine"><?php esc_html_e( 'Agents API', 'docs-chatbot-agents-api' ); ?></span>
					<button type="button" data-wp-on--click="actions.toggle" aria-label="<?php esc_attr_e( 'Close', 'docs-chatbot-agents-api' ); ?>">×</button>
				</header>
				<div class="dcaa-messages" data-wp-watch="callbacks.scrollToBottom">
					<template data-wp-each--msg="state.messages" data-wp-each-key="context.msg.id">
						<div class="dcaa-msg" data-wp-class--is-user="context.msg.isUser" data-wp-class--is-error="context.msg.isError">
							<p data-wp-text="context.msg.text"></p>
						</div>
					</template>
				</div>
				<p class="dcaa-typing" data-wp-bind--hidden="!state.sending"><?php esc_html_e( 'Asking the agent…', 'docs-chatbot-agents-api' ); ?></p>
				<form class="dcaa-form" data-wp-on--submit="actions.send">
					<input
						type="text"
						data-wp-bind--value="state.input"
						data-wp-on--input="actions.updateInput"
						placeholder="<?php esc_attr_e( 'Ask the docs…', 'docs-chatbot-agents-api' ); ?>"
					/>
					<button type="submit" data-wp-bind--disabled="state.sending"><?php esc_html_e( 'Send', 'docs-chatbot-agents-api' ); ?></button>
				</form>
			</section>
		</div>
		<?php
		echo wp_interactivity_process_directives( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
);
