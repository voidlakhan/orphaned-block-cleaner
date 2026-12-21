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
 * Description:       Find and clean up missing or orphaned Gutenberg blocks with dry-run previews, HTML conversion, versioned backups, and one-click restore.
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

define( 'ORPHBLCL_VERSION', '1.0.0' );
define( 'ORPHBLCL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ORPHBLCL_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once ORPHBLCL_PLUGIN_DIR . 'includes/class-orphblcl-scanner.php';
require_once ORPHBLCL_PLUGIN_DIR . 'includes/class-orphblcl-cleaner.php';
require_once ORPHBLCL_PLUGIN_DIR . 'includes/class-orphblcl-admin.php';

/**
 * Bootstraps the plugin hooks and admin interface.
 */
function orphblcl_init() {
	$scanner = new ORPHBLCL_Scanner();
	$cleaner = new ORPHBLCL_Cleaner();
	$admin   = new ORPHBLCL_Admin( $scanner, $cleaner );

	// Register cache invalidation for all request contexts (admin, REST API, WP-CLI, cron).
	add_action( 'save_post', array( $admin, 'invalidate_scan_cache_on_save' ), 10, 2 );

	if ( is_admin() ) {
		$admin->register_hooks();
	}
}
add_action( 'plugins_loaded', 'orphblcl_init' );
