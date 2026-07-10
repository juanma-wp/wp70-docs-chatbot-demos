<?php
/**
 * Chat REST endpoint: POST /wp-json/docs-chatbot/v1/chat
 *
 * Stateless by design: the widget sends the whole conversation history with
 * every request. Contrast with the Agents API demo, where the server keeps
 * the transcript and the client only threads a session id.
 *
 * @package docs-chatbot-ai-client
 */

defined( 'ABSPATH' ) || exit;

class DCAC_Chat_REST_Route {

	public function register(): void {
		register_rest_route(
			'docs-chatbot/v1',
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'message' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => static fn( $value ): bool => is_string( $value ) && '' !== trim( $value ),
					),
					'history' => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'role' => array(
									'type' => 'string',
									'enum' => array( 'user', 'assistant' ),
								),
								'text' => array( 'type' => 'string' ),
							),
						),
					),
				),
			)
		);
	}

	public function permission(): bool|WP_Error {
		if ( dcac_can_chat() ) {
			return true;
		}

		return new WP_Error(
			'dcac_forbidden',
			__( 'You are not allowed to use the docs chatbot.', 'docs-chatbot-ai-client' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	public function handle( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		// Cap history so a client cannot grow requests without bound.
		$history = array_slice( (array) $request['history'], -20 );

		$result = ( new DCAC_Agent_Loop() )->run( (string) $request['message'], $history );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'reply'   => $result['reply'],
				'sources' => $result['sources'],
				'engine'  => 'core-ai-client',
			)
		);
	}
}
