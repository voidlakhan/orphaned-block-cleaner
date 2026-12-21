=== Orphaned Block Cleaner ===
Contributors: lakhanparmar
Tags: gutenberg, block editor, missing blocks, orphaned blocks, block cleanup
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find and clean up missing or orphaned Gutenberg blocks with dry-run previews, HTML conversion, versioned backups, and one-click restore.

== Description ==

Uninstalled or deactivated a Gutenberg block plugin and now seeing *"Your site doesn't include support for this block"* in the WordPress editor?

When a block plugin is deactivated or removed, or when you switch away from a theme that registered custom blocks, WordPress leaves behind serialized block comments (`<!-- wp:plugin/block -->`) inside your posts, pages, custom post types, and Site Editor templates. **Orphaned Block Cleaner** helps you safely find, preview, and clean up those missing or unregistered blocks without modifying anything automatically.

= Key Features =

* **Safe, Read-Only Scanning:** Scan your site on demand without altering any database content.
* **Missing & Unregistered Gutenberg Block Detection:** Recursively inspects top-level and nested inner blocks to find blocks whose types are no longer registered.
* **Dry-Run Before / After Previews:** Review exact Before and After content diffs for every post or template before confirming any change.
* **Remove or Convert to Custom HTML:** Completely remove obsolete block markup, or convert safe static leaf blocks into standard Custom HTML (`core/html`) blocks. Dynamic blocks, empty-HTML blocks, and container blocks carrying attributes or wrapper HTML are automatically skipped during HTML conversion to prevent layout breakage.
* **Bulk Cleanup with Exclusions:** Preview bulk changes across multiple posts and exclude individual items before applying cleanup.
* **Versioned Backups & One-Click Restore:** Every cleanup saves and verifies an explicit backup version before updating the post, so you can restore directly from **Tools → Orphaned Blocks**.
* **Post-Cleanup Edit Detection:** Compares SHA-256 content hashes before restoring to warn you if a post was edited after cleanup, and saves a verified pre-restore backup before overwriting.
* **Site Editor & Full Site Editing Support:** Scans public post types (excluding attachments) as well as `wp_template`, `wp_template_part`, and synced patterns (`wp_block`).
* **Native WordPress Integration:** Built with native WordPress admin screens under **Tools → Orphaned Blocks**, a direct **Settings** link on the Plugins screen, and full WordPress Revisions support.

= When to Use This Plugin =

* After uninstalling Gutenberg block libraries (such as Kadence Blocks, Spectra, GenerateBlocks, or other third-party/custom block plugins — listed only as examples, with no affiliation or endorsement).
* After switching WordPress themes that provided theme-specific blocks.
* During website migrations or redesigns where legacy block plugins are retired.
* During routine WordPress maintenance and content audits.
* When encountering *"Your site doesn't include support for this block"* or missing block notices in the block editor.

= How It Works (Under the Hood) =

* Uses WordPress core's `parse_blocks()` and `WP_Block_Type_Registry::get_instance()->is_registered()` to recursively detect unregistered blocks across all public post types (except attachments), `wp_template`, `wp_template_part`, and `wp_block`.
* Queries posts containing `<!-- wp:` in cursor-paginated batches (`ID > $last_id`) and caches scan results in a WordPress transient (`orphblcl_last_scan_results`) for up to one hour, automatically invalidating on `save_post` across admin, REST API, and WP-CLI requests.
* Applies updates through `wp_update_post()` so WordPress Revisions are preserved alongside the plugin's own verified post-meta backup history (`_orphblcl_backup_history`), post-cleanup hash checks (`_orphblcl_cleaned_hash`), and pre-restore backups (`_orphblcl_pre_restore_content`).

== Installation ==

= Automatic Installation (Recommended) =

1. In your WordPress admin dashboard, go to **Plugins → Add Plugin**.
2. Search for **Orphaned Block Cleaner**.
3. Click **Install Now**, then **Activate**.
4. Click **Settings** under **Orphaned Block Cleaner** on the **Plugins** screen, or navigate to **Tools → Orphaned Blocks**.

= Manual Installation =

1. Download the plugin ZIP file and extract the `orphaned-block-cleaner` folder.
2. Upload the `orphaned-block-cleaner` folder to `/wp-content/plugins/` on your server.
3. Activate **Orphaned Block Cleaner** through the **Plugins** screen in WordPress.
4. Go to **Tools → Orphaned Blocks** to run a scan.

== Screenshots ==

1. Scan results under Tools → Orphaned Blocks showing missing and orphaned Gutenberg blocks across multiple affected posts.
2. Dry-run Before / After preview before confirming Remove or Convert to Custom HTML.
3. Versioned backup history under Saved Backups showing multiple backup versions and one-click Restore.
4. Bulk cleanup confirmation screen with individual post inclusion checkboxes and expandable Before / After previews.
5. Example unsupported block warning in the WordPress block editor ("Your site doesn't include support for this block").

== Frequently Asked Questions ==

= What are orphaned blocks in WordPress? =

Orphaned (unregistered) blocks are Gutenberg block comments (`<!-- wp:namespace/block -->`) left behind in post or template content after the plugin or theme that registered them is deactivated or uninstalled.

= How do I fix "Your site doesn't include support for this block"? =

First, check whether the plugin or theme that originally provided the block was accidentally deactivated—reactivating it will usually restore the block. If you intentionally removed that plugin, use **Orphaned Block Cleaner** under **Tools → Orphaned Blocks** to scan your content, inspect the dry-run Before / After preview, and either **Remove** the leftover block or **Convert to Custom HTML** where safe.

= Does this plugin modify my content automatically? =

No. Scanning is strictly read-only. Nothing is modified until you open a dry-run preview (single post or bulk) and explicitly click confirm.

= Can I undo a cleanup? =

Yes. Before any post or template is modified, the plugin saves and verifies an explicit backup version in post metadata alongside WordPress Revisions. You can restore any saved version from **Tools → Orphaned Blocks**. If the post was edited after cleanup, the plugin detects the change via content hashing and requires confirmation while also saving a pre-restore backup first. Still, you should always review previews carefully and maintain a full website backup before bulk operations.

= What is the difference between Remove and Convert to Custom HTML? =

**Remove** deletes the unregistered block and its inner content from the post. **Convert to Custom HTML** converts safe static leaf blocks into a core `core/html` block to preserve the rendered HTML. Keep in mind that HTML conversion does not preserve original block CSS/JS assets, editor controls, or dynamic server-rendered behavior, and complex container/dynamic blocks are skipped automatically during conversion.

= Does this plugin work with Full Site Editing and block themes? =

Yes. In addition to posts and pages, it scans `wp_template`, `wp_template_part`, and synced patterns (`wp_block`) used by the WordPress Site Editor.

= Will this plugin remove unused registered blocks? =

No. The plugin only flags blocks that are **unregistered** in `WP_Block_Type_Registry`. If a block type is currently registered by WordPress core, your active theme, or an active plugin, it will not be flagged or modified—even if it is rarely used.

= Can I use this plugin after deactivating a block plugin? =

Yes, that is its primary use case. However, remember that a temporarily deactivated plugin's blocks will appear as unregistered while deactivated. If you plan to reactivate that plugin later, do not delete its blocks—reactivating the original plugin will resolve the missing block notice.

= Does this plugin fix invalid or broken Gutenberg blocks? =

No. Orphaned Block Cleaner is designed specifically to find and clean up **unregistered** block types. It is not a general-purpose block validation or malformed HTML markup repair tool.

= Will cleaning orphaned blocks affect my website design? =

It can. Removing a block permanently removes that block's visible content from the page (unless restored from a backup), and converting a block to Custom HTML may not preserve the original plugin's styling, scripts, or dynamic functionality. Always inspect the Before / After preview carefully and keep a full site backup.

= Does this plugin support custom post types? =

Yes. It automatically scans all public post types (excluding `attachment`) across `publish`, `draft`, `pending`, `future`, and `private` statuses.

= Does this plugin scan synced patterns and template parts? =

Yes. It explicitly includes `wp_block` (synced patterns), `wp_template`, and `wp_template_part` alongside public post types.

= Does this plugin work with third-party Gutenberg block libraries? =

Yes. Because it checks `WP_Block_Type_Registry` generically, it detects leftover blocks from any deactivated or uninstalled third-party or custom Gutenberg block plugin.

= Does this plugin send data to external services? =

No. All scanning, previewing, cleanup, and backup restoration run locally inside your WordPress database with zero external API calls or telemetry.

== Changelog ==

= 1.0.0 =
* Initial release: recursive block scanner, FSE template support, dry-run preview, and revision-safe remove/convert actions.
