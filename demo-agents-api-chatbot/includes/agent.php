<?php
/**
 * Registers the docs agent with the Agents API.
 *
 * Everything else is substrate: the canonical `agents/chat` ability, its
 * default provider-agnostic handler (which runs the tool loop through
 * wp-ai-client), server-side conversation sessions, and the frontend REST
 * route at POST /wp-json/agents-api/v1/chat all ship with the Agents API
 * plugin. This demo only declares WHO the agent is and WHAT it may do.
 *
 * @package docs-chatbot-agents-api
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_agents_api_init',
	static function (): void {
		if ( ! function_exists( 'wp_register_agent' ) ) {
			return;
		}

		// Provider/model deliberately NOT set here: wp_agents_api_init can
		// fire before the AI provider plugins register (init, priority 5),
		// so registration-time autoselection sees an empty registry. The
		// chat-handler decoration below resolves them at request time instead.
		$default_config = array(
			'system_prompt' => sprintf(
				'You are the documentation assistant for the website "%s". ' .
				'Before answering any question, use the search tool to look up the documentation. ' .
				'Answer only with information found in the search results, in the same language the user used. ' .
				'Keep answers short and practical. When the documentation does not cover the question, say so plainly. ' .
				'Write in plain text without Markdown formatting; the interface cannot render it. ' .
				'End your answer with the title and URL of each documentation page you used, one per line.',
				get_bloginfo( 'name' )
			),
			'enabled_tools' => array( DCAA_ABILITY ),
			'max_turns'     => 6,
		);

		wp_register_agent(
			DCAA_AGENT,
			array(
				'label'          => __( 'Docs Assistant', 'docs-chatbot-agents-api' ),
				'description'    => __( 'Answers questions about this site using its documentation pages.', 'docs-chatbot-agents-api' ),
				'default_config' => $default_config,
				'meta'           => array(
					'source_plugin' => 'docs-chatbot-agents-api/docs-chatbot-agents-api.php',
				),
			)
		);
	}
);

/*
 * Storage policy: enable the substrate's built-in CPT conversation store
 * (dormant by default — the consumer decides whether transcripts persist).
 * This is what makes multi-turn context work server-side via session_id.
 */
add_filter( 'agents_api_enable_default_conversation_store', '__return_true' );

/**
 * Registers this plugin's runtime for the docs agent (the documented consumer
 * pattern — see class-dcaa-chat-runtime.php for why the default handler
 * isn't used directly). Other agents keep whatever runtime they have.
 */
add_filter(
	'wp_agent_chat_handler',
	static function ( $handler, array $input ) {
		if ( null !== $handler || ( $input['agent'] ?? '' ) !== DCAA_AGENT ) {
			return $handler;
		}

		if ( ! class_exists( '\AgentsAPI\AI\WP_Agent_Conversation_Loop' ) ) {
			return $handler;
		}

		return array( DCAA_Chat_Runtime::class, 'execute' );
	},
	10,
	2
);
