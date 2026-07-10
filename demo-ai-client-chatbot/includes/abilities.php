<?php
/**
 * Registers the docs-search ability the chatbot uses as an AI tool.
 *
 * @package docs-chatbot-ai-client
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_categories_init',
	static function (): void {
		wp_register_ability_category(
			'docs-demo-one',
			array(
				'label'       => __( 'Docs Chatbot Demo (Core AI Client)', 'docs-chatbot-ai-client' ),
				'description' => __( 'Abilities used by the core-AI-Client docs chatbot demo.', 'docs-chatbot-ai-client' ),
			)
		);
	}
);

add_action(
	'wp_abilities_api_init',
	static function (): void {
		wp_register_ability(
			DCAC_ABILITY,
			array(
				'label'               => __( 'Search documentation', 'docs-chatbot-ai-client' ),
				'description'         => __( 'Searches the published documentation pages and posts of this site for a query and returns matching titles, excerpts and URLs. Use it to find the information needed to answer a question before answering.', 'docs-chatbot-ai-client' ),
				'category'            => 'docs-demo-one',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array(
							'type'        => 'string',
							'description' => __( 'Search terms, e.g. keywords from the user question.', 'docs-chatbot-ai-client' ),
						),
						'limit' => array(
							'type'        => 'integer',
							'description' => __( 'Maximum number of results (1-10). Default 5.', 'docs-chatbot-ai-client' ),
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
				'execute_callback'    => 'dcac_search_docs',
				// Reading published content is public; the chat REST route is the gate.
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
function dcac_search_docs( array $input ): array {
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

	dcac_collect_sources( $results );

	return $results;
}

/**
 * Remembers which docs the model looked at during the current request, so the
 * chat endpoint can return them to the widget as clickable sources.
 *
 * @param array|null $results Search results to remember, or null to only read.
 * @param bool       $reset   Whether to flush the collected sources.
 * @return array Collected { title, url } pairs, unique by URL.
 */
function dcac_collect_sources( ?array $results = null, bool $reset = false ): array {
	static $sources = array();

	if ( $reset ) {
		$out     = array_values( $sources );
		$sources = array();
		return $out;
	}

	foreach ( (array) $results as $result ) {
		if ( ! empty( $result['url'] ) ) {
			$sources[ $result['url'] ] = array(
				'title' => $result['title'],
				'url'   => $result['url'],
			);
		}
	}

	return array_values( $sources );
}

/**
 * Returns the sources collected so far and clears the accumulator.
 *
 * @return array Collected { title, url } pairs.
 */
function dcac_take_sources(): array {
	return dcac_collect_sources( null, true );
}
