<?php
/**
 * In-WordPress smoke tests for both chatbot demos (no AI provider key needed).
 *
 * Run via Playground/WP-CLI:
 *   wp eval-file smoke-tests.php
 *
 * Verifies everything short of the actual AI call: ability registration,
 * widget rendering for a logged-in user, REST permission gates, and that
 * both chat pipelines fail exactly at the "no AI provider configured" stage.
 */

$pass = 0;
$fail = 0;

// Also mirror output to a file, for runners that swallow stdout on success
// (mount a host dir at /wordpress/smoke-out to collect it).
ob_start();

$check = static function ( string $label, bool $ok, string $detail = '' ) use ( &$pass, &$fail ): void {
	if ( $ok ) {
		++$pass;
		echo "PASS: $label\n";
	} else {
		++$fail;
		echo "FAIL: $label — $detail\n";
	}
};

// --- Abilities registered.
$check( 'demo1 ability registered', wp_get_ability( 'docs-demo-one/search-docs' ) instanceof WP_Ability );
$check( 'demo2 ability registered', wp_get_ability( 'docs-demo-two/search-docs' ) instanceof WP_Ability );

// --- Ability executes and finds seeded docs.
$ability = wp_get_ability( 'docs-demo-one/search-docs' );
$results = $ability ? $ability->execute( array( 'query' => 'shortcode' ) ) : null;
$check(
	'demo1 ability finds seeded docs',
	is_array( $results ) && count( $results ) > 0 && isset( $results[0]['url'] ),
	is_wp_error( $results ) ? $results->get_error_message() : wp_json_encode( $results )
);

// --- Agent registered with the Agents API.
$agent = function_exists( 'wp_get_agent' ) ? wp_get_agent( 'docs-assistant' ) : null;
$check( 'docs-assistant agent registered', null !== $agent && ! is_wp_error( $agent ) && false !== $agent );

// --- Widgets render for a logged-in user.
wp_set_current_user( 1 );
ob_start();
do_action( 'wp_footer' );
$footer = (string) ob_get_clean();
$check( 'demo1 widget renders when logged in', str_contains( $footer, 'data-wp-interactive="docsChatbotAiClient"' ) );
$check( 'demo2 widget renders when logged in', str_contains( $footer, 'data-wp-interactive="docsChatbotAgentsApi"' ) );
$check( 'interactivity state contains rest nonce', str_contains( $footer, 'wp-interactivity-data' ) || wp_interactivity_state( 'docsChatbotAiClient' )['nonce'] ?? '' !== '' );

// --- Demo 1 chat pipeline as logged-in user: everything up to the AI call.
$request = new WP_REST_Request( 'POST', '/docs-chatbot/v1/chat' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( array( 'message' => 'How do I show 10 notes with a shortcode?' ) ) );
$response = rest_do_request( $request );
$data     = $response->get_data();
$code     = is_array( $data ) && isset( $data['code'] ) ? $data['code'] : ( $data['code'] ?? '' );
$check(
	'demo1 chat reaches the AI-provider stage (no key configured)',
	// With no provider configured we expect dcac_ai_unsupported (503) or a
	// provider error — anything but a permission/route error.
	in_array( $response->get_status(), array( 503, 500, 400 ), true ) && 'dcac_forbidden' !== $code && 'rest_no_route' !== $code,
	'status=' . $response->get_status() . ' body=' . wp_json_encode( $data )
);

// --- Demo 2 chat pipeline as logged-in user through the substrate route.
$request = new WP_REST_Request( 'POST', '/agents-api/v1/chat' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( array( 'agent' => 'docs-assistant', 'message' => 'hello' ) ) );
$response = rest_do_request( $request );
$data     = $response->get_data();
$code     = is_array( $data ) && isset( $data['code'] ) ? $data['code'] : '';
$check(
	'demo2 chat passes the permission gate and reaches provider resolution',
	'agents_frontend_chat_forbidden' !== $code && 'rest_no_route' !== $code,
	'status=' . $response->get_status() . ' body=' . wp_json_encode( $data )
);

// --- Anonymous user is rejected by both gates.
wp_set_current_user( 0 );

$request = new WP_REST_Request( 'POST', '/docs-chatbot/v1/chat' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( array( 'message' => 'hi' ) ) );
$response = rest_do_request( $request );
$check( 'demo1 rejects anonymous', 401 === $response->get_status() || 403 === $response->get_status() );

$request = new WP_REST_Request( 'POST', '/agents-api/v1/chat' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( array( 'agent' => 'docs-assistant', 'message' => 'hi' ) ) );
$response = rest_do_request( $request );
$check( 'demo2 rejects anonymous', 401 === $response->get_status() || 403 === $response->get_status() );

echo "\n$pass passed, $fail failed\n";

$output = ob_get_flush();
if ( is_dir( '/wordpress/smoke-out' ) ) {
	file_put_contents( '/wordpress/smoke-out/results.txt', $output );
}

if ( $fail > 0 ) {
	exit( 1 );
}
