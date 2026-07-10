<?php
/**
 * Chat runtime for the docs agent, registered via `wp_agent_chat_handler`.
 *
 * This is the documented Agents API consumer pattern: the substrate ships the
 * canonical `agents/chat` dispatcher plus a default runtime, and consumers
 * take over by registering their own. We need our own for two reasons the
 * default handler can't cover yet:
 *
 * 1. It resolves provider/model at request time (registration-time
 *    autoselection sees an empty provider registry, because
 *    `wp_agents_api_init` can fire before providers register on `init`).
 * 2. It declares tools under provider-safe names. The default handler uses
 *    the raw ability name (`docs-demo-two/search-docs`) as the model-facing
 *    tool name, and providers reject the slash ("tools.0.custom.name: String
 *    should match pattern '^[a-zA-Z0-9_-]{1,128}$'"). Here the declaration
 *    name is sanitized while the `ability` field keeps the real name, which
 *    is what the substrate's own WP_Agent_Ability_Tool_Executor dispatches on.
 *
 * Everything else — conversation loop, tool mediation, session stores — is
 * still the substrate's.
 *
 * @package docs-chatbot-agents-api
 */

use AgentsAPI\AI\Tools\WP_Agent_Ability_Tool_Executor;
use AgentsAPI\AI\Tools\WP_Agent_Tool_Declaration;
use AgentsAPI\AI\WP_Agent_Conversation_Loop;
use AgentsAPI\AI\WP_Agent_Message;
use AgentsAPI\Core\Database\Chat\WP_Agent_Conversation_Sessions;
use AgentsAPI\Core\Database\Chat\WP_Agent_Conversation_Store;
use AgentsAPI\Core\Workspace\WP_Agent_Workspace_Scope;

defined( 'ABSPATH' ) || exit;

class DCAA_Chat_Runtime {

	/**
	 * Executes one canonical agents/chat turn for the docs agent.
	 *
	 * @param array $input Canonical agents/chat input.
	 * @return array|WP_Error Canonical agents/chat output.
	 */
	public static function execute( array $input ) {
		$message = is_string( $input['message'] ?? null ) ? trim( $input['message'] ) : '';
		if ( '' === $message ) {
			return new WP_Error( 'dcaa_chat_empty_message', __( 'Message cannot be empty.', 'docs-chatbot-agents-api' ), array( 'status' => 400 ) );
		}

		$choice = dcaa_autoselect_provider_model();
		$provider = is_string( $input['provider'] ?? null ) && '' !== $input['provider'] ? $input['provider'] : ( $choice['provider'] ?? '' );
		$model    = is_string( $input['model'] ?? null ) && '' !== $input['model'] ? $input['model'] : ( $choice['model'] ?? '' );

		if ( '' === $provider || '' === $model ) {
			return new WP_Error(
				'dcaa_chat_provider_required',
				__( 'No AI provider is configured. Add a provider API key in wp-admin first.', 'docs-chatbot-agents-api' ),
				array( 'status' => 503 )
			);
		}

		$agent  = function_exists( 'wp_get_agent' ) ? wp_get_agent( DCAA_AGENT ) : null;
		$config = ( $agent && ! is_wp_error( $agent ) ) ? $agent->get_default_config() : array();

		// Load or create the server-side session (the substrate's own stores).
		$store      = class_exists( WP_Agent_Conversation_Sessions::class ) ? WP_Agent_Conversation_Sessions::get_store( $input ) : null;
		$session_id = is_string( $input['session_id'] ?? null ) ? trim( $input['session_id'] ) : '';
		$messages   = array();

		if ( $store instanceof WP_Agent_Conversation_Store ) {
			$loaded = ( '' !== $session_id ) ? $store->get_session( $session_id ) : null;
			if ( is_array( $loaded ) && is_array( $loaded['messages'] ?? null ) ) {
				$messages = $loaded['messages'];
			} else {
				$session_id = self::create_session( $store );
			}
		}

		if ( '' === $session_id ) {
			$session_id = wp_generate_uuid4();
		}

		$messages[] = WP_Agent_Message::text( 'user', $message );
		$messages   = WP_Agent_Message::normalize_many( $messages );

		$result = WP_Agent_Conversation_Loop::run_conversation(
			$messages,
			self::tool_declarations( is_array( $config['enabled_tools'] ?? null ) ? $config['enabled_tools'] : array() ),
			$provider,
			$model,
			array(
				'system_prompt' => is_string( $config['system_prompt'] ?? null ) ? $config['system_prompt'] : '',
				'max_turns'     => is_numeric( $config['max_turns'] ?? null ) ? (int) $config['max_turns'] : 6,
				'context'       => array(
					'session_id' => $session_id,
					'agent_slug' => DCAA_AGENT,
				),
				'tool_executor' => new WP_Agent_Ability_Tool_Executor(),
			)
		);

		$final_messages = is_array( $result['messages'] ?? null ) ? $result['messages'] : $messages;

		if ( $store instanceof WP_Agent_Conversation_Store ) {
			$store->update_session(
				$session_id,
				$final_messages,
				array(
					'status'        => ! empty( $result['completed'] ) ? 'completed' : 'processing',
					'message_count' => count( $final_messages ),
				),
				$provider,
				$model
			);
		}

		return array(
			'session_id' => $session_id,
			'reply'      => is_string( $result['final_content'] ?? null ) ? $result['final_content'] : '',
			'messages'   => self::text_messages( $final_messages ),
			'completed'  => (bool) ( $result['completed'] ?? true ),
			'metadata'   => array(
				'agents_api' => array_filter(
					array(
						'status'      => $result['status'] ?? null,
						'turn_count'  => $result['turn_count'] ?? null,
						'run_outcome' => $result['run_outcome'] ?? null,
					)
				),
			),
		);
	}

	/**
	 * Builds host tool declarations from ability names, with provider-safe
	 * model-facing names (slashes are invalid in provider tool names).
	 *
	 * @param array $ability_names Ability names from the agent config.
	 * @return array Declarations keyed by model-facing tool name.
	 */
	private static function tool_declarations( array $ability_names ): array {
		$declarations = array();

		foreach ( $ability_names as $ability_name ) {
			if ( ! is_string( $ability_name ) || '' === trim( $ability_name ) ) {
				continue;
			}
			$ability_name = trim( $ability_name );
			$safe_name    = str_replace( '/', '__', $ability_name );

			$ability     = function_exists( 'wp_get_ability' ) ? wp_get_ability( $ability_name ) : null;
			$description = $ability instanceof WP_Ability ? trim( (string) $ability->get_description() ) : '';
			$parameters  = $ability instanceof WP_Ability ? $ability->get_input_schema() : array();

			$declarations[ $safe_name ] = array(
				'name'        => $safe_name,
				'source'      => 'agents',
				'description' => '' !== $description ? $description : $ability_name,
				'parameters'  => $parameters,
				'executor'    => WP_Agent_Tool_Declaration::EXECUTOR_HOST,
				'scope'       => WP_Agent_Tool_Declaration::SCOPE_RUN,
				'ability'     => $ability_name,
			);
		}

		return $declarations;
	}

	/**
	 * Creates a session row for user-owned chats (anonymous chats run with a
	 * synthesized id, same as the substrate's default handler).
	 *
	 * @param WP_Agent_Conversation_Store $store Conversation store.
	 * @return string Session id, or empty string when none was created.
	 */
	private static function create_session( WP_Agent_Conversation_Store $store ): string {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return '';
		}

		try {
			$workspace = WP_Agent_Workspace_Scope::from_parts( 'site', (string) get_current_blog_id() );

			return $store->create_session(
				$workspace,
				$user_id,
				DCAA_AGENT,
				array( 'source' => 'docs-chatbot-agents-api' ),
				'chat'
			);
		} catch ( Throwable $error ) {
			return '';
		}
	}

	/**
	 * Reduces loop transcript envelopes to the canonical {role, content} list.
	 *
	 * @param array $conversation Loop transcript messages.
	 * @return array
	 */
	private static function text_messages( array $conversation ): array {
		$messages = array();

		foreach ( $conversation as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['role'] ?? null ) || ! is_string( $entry['content'] ?? null ) ) {
				continue;
			}
			$type = is_string( $entry['type'] ?? null ) ? $entry['type'] : '';
			if ( in_array( $type, array( 'tool_call', 'tool_result' ), true ) ) {
				continue;
			}
			$messages[] = array(
				'role'    => $entry['role'],
				'content' => $entry['content'],
			);
		}

		return $messages;
	}
}
