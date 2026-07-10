<?php
/**
 * Registers the docs-search ability the agent may call.
 *
 * Deliberately a near-copy of demo 1's ability (under its own namespace) so
 * each demo stays fully standalone and the two stacks share the same tool.
 *
 * @package docs-chatbot-agents-api
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_categories_init',
	static function (): void {
		wp_register_ability_category(
			'docs-demo-two',
			array(
				'label'       => __( 'Docs Chatbot Demo (Agents API)', 'docs-chatbot-agents-api' ),
				'description' => __( 'Abilities used by the Agents-API docs chatbot demo.', 'docs-chatbot-agents-api' ),
			)
		);
	}
);

add_action(
	'wp_abilities_api_init',
	static function (): void {
		wp_register_ability(
			DCAA_ABILITY,
			array(
				'label'               => __( 'Search documentation', 'docs-chatbot-agents-api' ),
				'description'         => __( 'Searches the published documentation pages and posts of this site for a query and returns matching titles, excerpts and URLs. Use it to find the information needed to answer a question before answering.', 'docs-chatbot-agents-api' ),
				'category'            => 'docs-demo-two',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array(
							'type'        => 'string',
							'description' => __( 'Search terms, e.g. keywords from the user question.', 'docs-chatbot-agents-api' ),
						),
						'limit' => array(
							'type'        => 'integer',
							'description' => __( 'Maximum number of results (1-10). Default 5.', 'docs-chatbot-agents-api' ),
							'minimum'     => 1,
							'maximum'     => 10,
						),
					),
					'required'   => array( 'query' ),
				),
				'output_schema'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'title'   => array( 'type' => 'string' ),
							'excerpt' => array( 'type' => 'string' ),
							'url'     => array( 'type' => 'string' ),
						),
					),
				),
				'execute_callback'    => 'dcaa_search_docs',
				// Reading published content is public; the chat surface is the gate.
				'permission_callback' => '__return_true',
				'meta'                => array(
					'readonly'     => true,
					'show_in_rest' => false,
				),
			)
		);
	}
);

/**
 * Executes the docs search.
 *
 * @param array $input Validated ability input.
 * @return array List of { title, excerpt, url } result objects.
 */
function dcaa_search_docs( array $input ): array {
	$limit = isset( $input['limit'] ) ? min( 10, max( 1, (int) $input['limit'] ) ) : 5;

	$query = new WP_Query(
		array(
			'post_type'           => array( 'page', 'post' ),
			'post_status'         => 'publish',
			's'                   => (string) $input['query'],
			'posts_per_page'      => $limit,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		)
	);

	$results = array();
	foreach ( $query->posts as $post ) {
		$results[] = array(
			'title'   => get_the_title( $post ),
			'excerpt' => wp_trim_words( wp_strip_all_tags( $post->post_content ), 150 ),
			'url'     => get_permalink( $post ),
		);
	}

	return $results;
}
