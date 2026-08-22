<?php
// Runs inside `wp eval-file` — full WordPress bootstrap already loaded, so
// get_posts(), wp_insert_post(), esc_attr(), get_the_title(), wp_cache_*()
// all exist.
//
// Proves three claims about the Part 4 "meta dump" snippet:
//   A) get_posts(['numberposts' => -1]) returns ONLY published posts of
//      post_type 'post' — not pages, not drafts, not private, not CPTs.
//      (This is the fact the draft DEBUGGING-ANALYSIS.md got wrong.)
//   B) An unescaped post_title placed into a content="..." attribute is
//      injectable; esc_attr() neutralises it.
//   C) The fixed code is bounded, escapes output, and serves repeat calls
//      from the object cache (no second DB query) within a request.

$seed      = array();
$post_ids  = array();
$cleanup   = function () use ( &$post_ids ) {
	foreach ( $post_ids as $id ) {
		wp_delete_post( $id, true );
	}
};

// Register a throwaway public CPT so we can prove custom types are excluded
// from get_posts()'s default scope, not just pages.
register_post_type(
	'proof_cpt',
	array(
		'public'   => true,
		'label'    => 'Proof CPT',
		'supports' => array( 'title' ),
	)
);

$seed = array(
	'published_a' => array( 'post_type' => 'post',      'post_status' => 'publish', 'post_title' => 'Proof published post A' ),
	'published_b' => array( 'post_type' => 'post',      'post_status' => 'publish', 'post_title' => 'Proof published post B' ),
	'draft'       => array( 'post_type' => 'post',      'post_status' => 'draft',   'post_title' => 'Proof draft post' ),
	'private'     => array( 'post_type' => 'post',      'post_status' => 'private',  'post_title' => 'Proof private post' ),
	'page'        => array( 'post_type' => 'page',      'post_status' => 'publish', 'post_title' => 'Proof published page' ),
	'cpt'         => array( 'post_type' => 'proof_cpt', 'post_status' => 'publish', 'post_title' => 'Proof published CPT' ),
	'malicious'   => array( 'post_type' => 'post',      'post_status' => 'publish', 'post_title' => '" onmouseover="alert(1)' ),
);

foreach ( $seed as $key => $args ) {
	$id = wp_insert_post(
		array_merge( array( 'post_content' => 'proof' ), $args ),
		true
	);
	if ( is_wp_error( $id ) ) {
		echo "SEED ERROR ({$key}): " . $id->get_error_message() . "\n";
		continue;
	}
	$post_ids[ $key ] = $id;
}

echo "=== Test A: what get_posts(['numberposts' => -1]) actually returns ===\n";
$posts    = get_posts( array( 'numberposts' => -1 ) );
$types    = array();
$statuses = array();
foreach ( $posts as $p ) {
	$types[ $p->post_type ]     = isset( $types[ $p->post_type ] ) ? $types[ $p->post_type ] + 1 : 1;
	$statuses[ $p->post_status ] = isset( $statuses[ $p->post_status ] ) ? $statuses[ $p->post_status ] + 1 : 1;
}
echo 'Returned ' . count( $posts ) . " posts (includes pre-existing sandbox content)\n";
echo 'post_type distribution:   ' . wp_json_encode( $types ) . "\n";
echo 'post_status distribution: ' . wp_json_encode( $statuses ) . "\n";
echo ( array( 'post' ) === array_keys( $types ) && array( 'publish' ) === array_keys( $statuses ) )
	? "PASS A: only 'post' type, only 'publish' status — page/draft/private/CPT all excluded\n"
	: "FAIL A: unexpected scope\n";

echo "\n=== Test B: unescaped vs escaped title in a content=\"...\" attribute ===\n";
$stored_title = '';
$raw_line     = '';
foreach ( $posts as $post ) {
	if ( (int) $post->ID === (int) $post_ids['malicious'] ) {
		$stored_title = $post->post_title;
		$raw_line     = '<meta name="post-' . $post->ID . '" content="' . $post->post_title . '">';
	}
}
$fixed_line = sprintf( '<meta name="post-%d" content="%s">', (int) $post_ids['malicious'], esc_attr( $stored_title ) );
echo 'Stored post_title: ' . $stored_title . "\n";
echo 'RAW   : ' . $raw_line . "\n";
echo 'FIXED : ' . $fixed_line . "\n";
echo ( false !== strpos( $raw_line, 'onmouseover=' ) && false === strpos( $raw_line, '&quot;' ) )
	? "PASS B: raw output carries a live onmouseover attribute (injectable)\n"
	: "FAIL B: raw output unexpectedly safe\n";
echo ( false !== strpos( $fixed_line, '&quot;' ) )
	? "PASS B2: esc_attr() neutralised the quotes\n"
	: "FAIL B2: escaped output still contains raw quotes\n";

echo "\n=== Test C: the fixed code is bounded, escaped, and cached ===\n";
global $wpdb;

$fetch = function ( $label ) {
	global $wpdb;
	$ids = wp_cache_get( 'proof_recent_posts_meta', 'proof' );
	$hit = ( false !== $ids );
	$q_before = $wpdb->num_queries;
	if ( false === $ids ) {
		$ids = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'numberposts' => 20,
				'fields'      => 'ids',
			)
		);
		wp_cache_set( 'proof_recent_posts_meta', $ids, 'proof', 5 * MINUTE_IN_SECONDS );
	}
	$q_after = $wpdb->num_queries;
	echo '  ' . $label . ': cache ' . ( $hit ? 'HIT' : 'MISS' )
		. ', new DB queries: ' . ( $q_after - $q_before )
		. ', ids returned: ' . count( $ids ) . "\n";
	return ( $q_after - $q_before );
};

$cold_queries = $fetch( 'cold' );
$warm_queries = $fetch( 'warm' );

$sample_ids  = wp_cache_get( 'proof_recent_posts_meta', 'proof' );
$sample_line = $sample_ids
	? sprintf( '<meta name="post-%d" content="%s">', (int) $sample_ids[0], esc_attr( get_the_title( $sample_ids[0] ) ) )
	: '(none)';
echo '  sample output (escaped via get_the_title + esc_attr): ' . $sample_line . "\n";

echo ( 0 === $warm_queries && $cold_queries >= 1 )
	? "PASS C: warm call served from object cache — 0 new DB queries (cold ran {$cold_queries})\n"
	: "FAIL C: cold={$cold_queries}, warm={$warm_queries} — expected warm to add 0 queries\n";
echo ( count( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 20, 'fields' => 'ids' ) ) ) <= 20 )
	? "PASS C2: fixed query is bounded to <= 20\n"
	: "FAIL C2: fixed query not bounded\n";

$cleanup();
echo "\nCleanup done (deleted seeded posts).\n";
