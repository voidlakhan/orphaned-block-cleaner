<?php
/**
 * Integration test suite for Orphaned Block Cleaner (run via `wp eval-file tests/integration-test.php`).
 *
 * @package Orphaned_Block_Cleaner
 */

defined( 'ABSPATH' ) || exit;

$scanner = new OBC_Scanner();
$cleaner = new OBC_Cleaner();

$p1 = wp_insert_post(
	array(
		'post_title'   => 'OBC Integration 1',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Core Group</p><!-- /wp:paragraph --></div><!-- /wp:group --><!-- wp:fake/card --><p>Leaf 1</p><!-- /wp:fake/card --><!-- wp:fake/group {"align":"wide","backgroundColor":"accent"} --><!-- wp:paragraph --><p>Nested</p><!-- /wp:paragraph --><!-- /wp:fake/group --><!-- wp:fake/dynamic {"id":42} /--><!-- wp:fake/other --><p>Leaf 2</p><!-- /wp:fake/other -->',
	)
);

$p2 = wp_insert_post(
	array(
		'post_title'   => 'OBC Integration 2',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:fake/card --><p>Second post</p><!-- /wp:fake/card -->',
	)
);

// 1. Cursor-based batched scan (batch size = 1) finds both posts with no duplicates.
$scan = $scanner->scan( 1 );
assert( isset( $scan['blocks']['fake/card'] ) && 2 === $scan['blocks']['fake/card']['total_count'], 'Cursor scan must find 2 fake/card' );
assert( ! isset( $scan['blocks']['core/group'] ), 'Registered core/group must not be flagged' );
assert( ! empty( $scan['scanned_at'] ), 'Scan timestamp must be recorded' );

// 2. Container with attrs + empty innerHTML must be skipped in convert_html.
$grp_prev = $cleaner->preview( $p1, 'fake/group', 'convert_html' );
assert( 0 === $grp_prev['changed'] && 1 === $grp_prev['skipped'], 'Container with attrs must be skipped' );

// 3. Dynamic block must be skipped in convert_html.
$dyn_prev = $cleaner->preview( $p1, 'fake/dynamic', 'convert_html' );
assert( 0 === $dyn_prev['changed'] && 1 === $dyn_prev['skipped'], 'Dynamic block must be skipped' );

// 4. Clean twice -> verifies cleaned_hash + retains 2 backup versions.
$prev1 = $cleaner->preview( $p1, 'fake/card', 'convert_html' );
$res1  = $cleaner->clean_posts( array( $p1 ), 'fake/card', 'convert_html', array( $p1 => $prev1['content_hash'] ) );
assert( 1 === $res1['updated_posts'] && 0 === $res1['failed_posts'], 'First clean must succeed' );

$prev2 = $cleaner->preview( $p1, 'fake/other', 'convert_html' );
$res2  = $cleaner->clean_posts( array( $p1 ), 'fake/other', 'convert_html', array( $p1 => $prev2['content_hash'] ) );
assert( 1 === $res2['updated_posts'] && 0 === $res2['failed_posts'], 'Second clean must succeed' );

$history = $cleaner->get_backup_history( $p1 );
assert( 2 === count( $history ), 'Must retain both backup versions' );
assert( '' !== $history[1]['cleaned_hash'], 'Backup entry must store verified cleaned_hash' );

// 5. Post-cleanup edit detection blocks silent overwrite.
wp_update_post(
	array(
		'ID'           => $p1,
		'post_content' => wp_slash( get_post( $p1 )->post_content . "\n<!-- wp:paragraph --><p>External edit</p><!-- /wp:paragraph -->" ),
	)
);
$conflict = $cleaner->restore_backup( $p1, false, $history[1]['id'] );
assert( is_wp_error( $conflict ) && 'obc_post_modified' === $conflict->get_error_code(), 'Restore must detect post-cleanup edit' );

// 6. Forced restore of Backup #1 restores original content + saves verified pre-restore backup.
$forced = $cleaner->restore_backup( $p1, true, $history[0]['id'] );
assert( true === $forced, 'Forced restore must succeed' );
assert( false !== strpos( get_post( $p1 )->post_content, '<!-- wp:fake/card -->' ), 'Original content restored' );
assert( '' !== (string) get_post_meta( $p1, '_obc_pre_restore_content', true ), 'Pre-restore content saved' );
assert( '' !== (string) get_post_meta( $p1, '_obc_pre_restore_timestamp', true ), 'Pre-restore timestamp saved' );

// 7. Cache invalidation works outside is_admin() (e.g., REST/CLI context).
set_transient( OBC_Admin::SCAN_TRANSIENT_KEY, $scan, HOUR_IN_SECONDS );
wp_update_post(
	array(
		'ID'         => $p2,
		'post_title' => 'OBC Integration 2 Updated',
	)
);
assert( false === get_transient( OBC_Admin::SCAN_TRANSIENT_KEY ), 'save_post must invalidate scan cache outside is_admin()' );

wp_delete_post( $p1, true );
wp_delete_post( $p2, true );
echo "ALL_INTEGRATION_TESTS_PASSED\n";
