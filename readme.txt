=== Orphaned Block Cleaner ===
Contributors: lakhanparmar
Tags: blocks, gutenberg, cleanup, unregistered blocks, fse
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scan posts and FSE templates for unregistered (orphaned) blocks, with dry-run previews and revision-safe cleanup.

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

== Frequently Asked Questions ==

= Does this plugin modify my content automatically? =

No. Scanning is completely read-only. You always see a Before / After dry-run preview and must explicitly confirm before any post or template is updated.

= Can I undo a cleanup if something looks wrong? =

Yes. Before modifying any post or template, Orphaned Block Cleaner saves and verifies an explicit backup (with version history) alongside WordPress revisions, and lets you restore directly from **Tools → Orphaned Blocks**.

= What is the difference between Remove and Convert to Custom HTML? =

**Remove** strips the unregistered block wrapper and content, while **Convert to Custom HTML** converts safe leaf blocks into a `core/html` block to preserve the rendered HTML. Nested container blocks with attributes or inner blocks are skipped during conversion to avoid breaking layouts.

= Does it work with Full Site Editing (FSE) themes? =

Yes. It scans public post types as well as `wp_template`, `wp_template_part`, and synced patterns (`wp_block`).

== Changelog ==

= 1.0.0 =
* Initial release: recursive block scanner, FSE template support, dry-run preview, and revision-safe remove/convert actions.
