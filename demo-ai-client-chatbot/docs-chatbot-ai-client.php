<?php
/**
 * Plugin Name: Docs Chatbot — Core AI Client
 * Plugin URI: https://github.com/juanmagarrido
 * Description: Front-end docs chatbot built directly on WordPress 7.0 core APIs: the AI Client (wp_ai_client_prompt) and the Abilities API. No bundled SDK, no build step.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.0
 * Author: JuanMa Garrido
 * License: GPLv2 or later
 * Text Domain: docs-chatbot-ai-client
 */

defined( 'ABSPATH' ) || exit;

define( 'DCAC_VERSION', '0.1.0' );
define( 'DCAC_PATH', plugin_dir_path( __FILE__ ) );
define( 'DCAC_URL', plugin_dir_url( __FILE__ ) );

/**
 * The ability the chatbot may call as an AI tool. Core's prompt builder
 * exposes it to the model as `wpab__docs-demo-one__search-docs`.
 */
define( 'DCAC_ABILITY', 'docs-demo-one/search-docs' );

require DCAC_PATH . 'includes/abilities.php';
require DCAC_PATH . 'includes/class-dcac-agent-loop.php';
require DCAC_PATH . 'includes/class-dcac-chat-rest-route.php';
require DCAC_PATH . 'includes/widget.php';

add_action(
	'rest_api_init',
	static function (): void {
		( new DCAC_Chat_REST_Route() )->register();
	}
);

/**
 * Whether the current user may talk to the chatbot.
 *
 * Defaults to logged-in users with `read`. A public docs site can open it to
 * anonymous visitors — knowing that every message spends AI provider credits —
 * with: add_filter( 'dcac_chat_permission', '__return_true' );
 */
function dcac_can_chat(): bool {
	/**
	 * Filters who may use the docs chatbot.
	 *
	 * @param bool $can Whether the current visitor may chat.
	 */
	return (bool) apply_filters( 'dcac_chat_permission', is_user_logged_in() && current_user_can( 'read' ) );
}
