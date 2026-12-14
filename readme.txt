=== Orphaned Block Cleaner ===
Contributors: lakhanparmar
Tags: blocks, gutenberg, cleanup, unregistered blocks, fse
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scan posts, pages, and FSE templates for unregistered (orphaned) blocks left behind by uninstalled plugins, with dry-run previews and revision-safe cleanup.

== Description ==

When a block plugin is deactivated or uninstalled, WordPress leaves behind unregistered block comments (`<!-- wp:plugin/block -->`) in posts, pages, and Site Editor templates.

**Orphaned Block Cleaner** adds a **Tools → Orphaned Blocks** screen that:

* Scans public post types, `wp_template`, `wp_template_part`, and synced patterns (`wp_block`) recursively using `parse_blocks()`.
* Compares block names against `WP_Block_Type_Registry` to detect unregistered blocks.
* Provides a **Dry-Run Preview** (Before / After) before modifying any content.
* Safely **Removes** or **Converts to Custom HTML (`core/html`)** via `wp_update_post()`, preserving WordPress Revisions for instant rollback.

== Installation ==

1. Upload the `orphaned-block-cleaner` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Navigate to **Tools → Orphaned Blocks** to scan and clean up unregistered blocks.

== Changelog ==

= 1.0.0 =
* Initial release: recursive block scanner, FSE template support, dry-run preview, and revision-safe remove/convert actions.
