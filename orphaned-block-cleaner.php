<?php
/**
 * Orphaned Block Cleaner
 *
 * @package           Orphaned_Block_Cleaner
 * @author            Lakhan Parmar
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Orphaned Block Cleaner
 * Plugin URI:        https://github.com/voidlakhan/orphaned-block-cleaner
 * Description:       Scans posts and FSE templates for unregistered blocks, with dry-run previews and revision-safe cleanup.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Lakhan Parmar
 * Author URI:        https://profiles.wordpress.org/lakhanparmar/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       orphaned-block-cleaner
 */

defined( 'ABSPATH' ) || exit;

define( 'OBC_VERSION', '1.0.0' );
define( 'OBC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once OBC_PLUGIN_DIR . 'includes/class-obc-scanner.php';
require_once OBC_PLUGIN_DIR . 'includes/class-obc-cleaner.php';
require_once OBC_PLUGIN_DIR . 'includes/class-obc-admin.php';

/**
 * Bootstraps the plugin hooks and admin interface.
 */
function obc_init() {
	$scanner = new OBC_Scanner();
	$cleaner = new OBC_Cleaner();
	$admin   = new OBC_Admin( $scanner, $cleaner );

	// Register cache invalidation for all request contexts (admin, REST API, WP-CLI, cron).
	add_action( 'save_post', array( $admin, 'invalidate_scan_cache_on_save' ), 10, 2 );

	if ( is_admin() ) {
		$admin->register_hooks();
	}
}
add_action( 'plugins_loaded', 'obc_init' );
