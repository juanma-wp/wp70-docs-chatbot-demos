<?php
/**
 * Plugin Name: Docs Chatbot — Agents API
 * Plugin URI: https://github.com/juanmagarrido
 * Description: Front-end docs chatbot built on the Automattic Agents API substrate: a registered agent, the canonical agents/chat ability with its default provider-agnostic handler, and server-side conversation sessions.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.1
 * Author: JuanMa Garrido
 * License: GPLv2 or later
 * Text Domain: docs-chatbot-agents-api
 */

defined( 'ABSPATH' ) || exit;

define( 'DCAA_VERSION', '0.1.0' );
define( 'DCAA_PATH', plugin_dir_path( __FILE__ ) );
define( 'DCAA_URL', plugin_dir_url( __FILE__ ) );

/** Ability the agent may call; agents-api dispatches it back through the Abilities API. */
define( 'DCAA_ABILITY', 'docs-demo-two/search-docs' );

/** Agent slug registered with wp_register_agent() and addressed by the chat widget. */
define( 'DCAA_AGENT', 'docs-assistant' );

require DCAA_PATH . 'includes/abilities.php';
require DCAA_PATH . 'includes/provider-autoselect.php';
require DCAA_PATH . 'includes/class-dcaa-chat-runtime.php';
require DCAA_PATH . 'includes/agent.php';
require DCAA_PATH . 'includes/frontend-access.php';
require DCAA_PATH . 'includes/widget.php';

/**
 * Whether the Agents API substrate is available.
 */
function dcaa_agents_api_active(): bool {
	return function_exists( 'wp_register_agent' );
}

add_action(
	'admin_notices',
	static function (): void {
		if ( dcaa_agents_api_active() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			wp_kses(
				__( '<strong>Docs Chatbot — Agents API</strong> needs the <a href="https://github.com/Automattic/agents-api">Agents API</a> plugin. Install it with <code>bin/install-agents-api.sh</code> and activate it.', 'docs-chatbot-agents-api' ),
				array(
					'strong' => array(),
					'a'      => array( 'href' => array() ),
					'code'   => array(),
				)
			)
		);
	}
);

/**
 * Whether the current user may talk to the chatbot.
 *
 * Defaults to logged-in users with `read`. Open it to anonymous visitors —
 * knowing every message spends AI provider credits — with:
 * add_filter( 'dcaa_chat_permission', '__return_true' );
 */
function dcaa_can_chat(): bool {
	/**
	 * Filters who may use the docs chatbot.
	 *
	 * @param bool $can Whether the current visitor may chat.
	 */
	return (bool) apply_filters( 'dcaa_chat_permission', is_user_logged_in() && current_user_can( 'read' ) );
}
