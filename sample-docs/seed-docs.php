<?php
/**
 * Seed sample documentation pages to chat over.
 *
 * Usage (WP-CLI, e.g. from the WordPress Studio CLI):
 *
 *     wp eval-file sample-docs/seed-docs.php
 *
 * Also runs in a Playground blueprint `runPHP` step (no WP-CLI there).
 *
 * Creates a "Docs" parent page with six child pages documenting a fictional
 * plugin called "Acme Notes". Running it twice is safe: existing pages
 * (matched by slug) are skipped.
 */

if ( ! defined( 'WP_CLI' ) && ! defined( 'ABSPATH' ) ) {
	exit( "Run this file via WP-CLI: wp eval-file sample-docs/seed-docs.php\n" );
}

if ( ! function_exists( 'seed_docs_log' ) ) {
	function seed_docs_log( string $message ): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::log( $message );
		} else {
			echo $message, "\n";
		}
	}
}

$docs = array(
	'installation'    => array(
		'title'   => 'Installing Acme Notes',
		'content' => "Acme Notes requires WordPress 6.5 or newer and PHP 8.0 or newer.\n\n" .
			"1. Download acme-notes.zip from your account page.\n" .
			"2. In wp-admin, go to Plugins → Add New Plugin → Upload Plugin.\n" .
			"3. Upload the zip file and click Install Now, then Activate.\n\n" .
			"After activation you will find a new \"Notes\" menu item in the admin sidebar. " .
			"To install with WP-CLI instead, run: wp plugin install acme-notes.zip --activate",
	),
	'getting-started' => array(
		'title'   => 'Getting started with Acme Notes',
		'content' => "Once activated, Acme Notes adds a Notes menu to wp-admin.\n\n" .
			"Create your first note by going to Notes → Add New. Notes support the block editor, " .
			"tags, and can be pinned to the dashboard. Pinned notes appear in the Acme Notes " .
			"dashboard widget for all users with the edit_posts capability.\n\n" .
			"By default notes are private. To share a note publicly, toggle \"Public note\" in the " .
			"note sidebar and publish it. Public notes get their own URL under /notes/.",
	),
	'shortcodes'      => array(
		'title'   => 'Acme Notes shortcodes',
		'content' => "Acme Notes provides two shortcodes:\n\n" .
			"[acme_notes] — renders a list of public notes. Attributes: count (default 5), " .
			"tag (filter by tag slug), order (date or title).\n\n" .
			"Example: [acme_notes count=\"10\" tag=\"meeting\" order=\"title\"]\n\n" .
			"[acme_note id=\"123\"] — renders a single public note by its ID. " .
			"Private notes are never rendered by shortcodes, regardless of attributes.",
	),
	'user-roles'      => array(
		'title'   => 'User roles and permissions',
		'content' => "Acme Notes maps its capabilities onto WordPress roles:\n\n" .
			"- Administrators and Editors can create, edit and delete any note.\n" .
			"- Authors can create notes and edit only their own.\n" .
			"- Contributors and Subscribers can read public notes but cannot create notes.\n\n" .
			"You can customize this with the acme_notes_capabilities filter, which receives the " .
			"capability map as an array and must return the modified array.",
	),
	'troubleshooting' => array(
		'title'   => 'Troubleshooting Acme Notes',
		'content' => "Notes menu missing: make sure the plugin is activated network-wide on multisite, " .
			"and that your role has the edit_posts capability.\n\n" .
			"Public note returns 404: flush permalinks by visiting Settings → Permalinks and clicking " .
			"Save Changes. Acme Notes registers the /notes/ rewrite on activation, but other plugins " .
			"can clobber it.\n\n" .
			"Dashboard widget empty: only pinned notes appear in the widget. Open a note and toggle " .
			"\"Pin to dashboard\" in the sidebar.",
	),
	'faq'             => array(
		'title'   => 'Acme Notes FAQ',
		'content' => "Is Acme Notes compatible with multisite? Yes, it can be activated per-site or network-wide.\n\n" .
			"Does it work with classic editor? Notes require the block editor; the classic editor is not supported.\n\n" .
			"Can I export my notes? Yes, Tools → Export includes a Notes option that produces a standard WXR file.\n\n" .
			"Is there a REST API? Yes, public notes are exposed at /wp-json/acme/v1/notes for unauthenticated " .
			"reads; write operations require authentication and the edit_posts capability.",
	),
);

$parent_id = 0;
$parent    = get_page_by_path( 'docs' );
if ( $parent instanceof WP_Post ) {
	$parent_id = $parent->ID;
	seed_docs_log( 'Docs parent page already exists (#' . $parent_id . ').' );
} else {
	$parent_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Docs',
			'post_name'    => 'docs',
			'post_content' => 'Documentation for the fictional Acme Notes plugin. Ask the chatbot in the corner!',
		)
	);
	seed_docs_log( 'Created Docs parent page (#' . $parent_id . ').' );
}

foreach ( $docs as $slug => $doc ) {
	if ( get_page_by_path( 'docs/' . $slug ) instanceof WP_Post ) {
		seed_docs_log( 'Skipped (exists): ' . $doc['title'] );
		continue;
	}

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_parent'  => $parent_id,
			'post_title'   => $doc['title'],
			'post_name'    => $slug,
			'post_content' => $doc['content'],
		)
	);
	seed_docs_log( 'Created: ' . $doc['title'] . ' (#' . $post_id . ')' );
}

seed_docs_log( 'SUCCESS: Sample docs ready. Try asking the chatbot: "How do I show 10 notes with a shortcode?"' );
