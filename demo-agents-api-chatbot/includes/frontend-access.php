<?php
/**
 * Opens the Agents API frontend chat route for the docs agent.
 *
 * Agents API ships POST /wp-json/agents-api/v1/chat but gates it through
 * `agents_chat_permission` / operator access grants by default. This filter
 * grants access to OUR agent only, under this demo's own policy
 * (logged-in `read` by default, see dcaa_can_chat()).
 *
 * @package docs-chatbot-agents-api
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'agents_frontend_chat_rest_permission',
	/**
	 * @param bool  $allowed Substrate's default decision.
	 * @param array $input   Canonical agents/chat input (agent, message, session_id, …).
	 */
	static function ( bool $allowed, array $input ): bool {
		if ( ( $input['agent'] ?? '' ) !== DCAA_AGENT ) {
			return $allowed;
		}

		return $allowed || dcaa_can_chat();
	},
	10,
	2
);
