# Orphaned Block Cleaner

Find and clean up missing or orphaned Gutenberg blocks with dry-run previews, HTML conversion, versioned backups, and one-click restore.

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/orphaned-block-cleaner)](https://wordpress.org/plugins/orphaned-block-cleaner/)
[![WordPress Tested Up To](https://img.shields.io/wordpress/plugin/tested/orphaned-block-cleaner)](https://wordpress.org/plugins/orphaned-block-cleaner/)
[![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://wordpress.org/plugins/orphaned-block-cleaner/)
[![WordPress Active Installs](https://img.shields.io/wordpress/plugin/installs/orphaned-block-cleaner)](https://wordpress.org/plugins/orphaned-block-cleaner/)
[![CI](https://github.com/voidlakhan/orphaned-block-cleaner/actions/workflows/ci.yml/badge.svg)](https://github.com/voidlakhan/orphaned-block-cleaner/actions/workflows/ci.yml)
[![License: GPL v2 or later](https://img.shields.io/badge/License-GPLv2%20or%20later-blue.svg)](LICENSE)

**Install from WordPress.org:** [https://wordpress.org/plugins/orphaned-block-cleaner/](https://wordpress.org/plugins/orphaned-block-cleaner/)

**[Try the live demo in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2Fvoidlakhan%2Forphaned-block-cleaner%2Fmain%2F.wordpress-org%2Fblueprints%2Fblueprint.json&storage=temp)** — no WordPress installation or account required.

The temporary demo opens **Tools → Orphaned Blocks** with two sample posts. Click **Scan for Orphaned Blocks**, then **Preview Remove** or **Preview Convert to HTML** to inspect the changes before applying them.

## Overview

When a Gutenberg block plugin is deactivated or uninstalled—or when switching themes—WordPress leaves behind unregistered block comments (`<!-- wp:plugin/block -->`) in posts, pages, and Site Editor templates, often displaying *"Your site doesn't include support for this block"* in the editor.

**Orphaned Block Cleaner** adds a **Tools → Orphaned Blocks** screen in WordPress admin to safely locate unregistered blocks, preview Before / After changes, and remove or convert them with verified versioned backups.

## Key Features

- **Read-only scanning:** Scans content in cursor-paginated batches (`ID > $last_id`) without modifying the database.
- **Recursive detection:** Inspects nested `innerBlocks` via `parse_blocks()` against `WP_Block_Type_Registry`.
- **Dry-run Before / After previews:** Side-by-side content diff before any single or bulk modification.
- **Remove or Convert to Custom HTML (`core/html`):** Strips leftover blocks or converts safe static leaf blocks while automatically skipping dynamic, empty-HTML, or attributed container blocks.
- **Bulk cleanup with exclusions:** Review per-post previews and exclude individual posts before confirming.
- **Versioned backups & one-click restore:** Saves and verifies explicit post-meta backups (`_orphblcl_backup_history`) alongside WordPress Revisions.
- **Post-cleanup edit detection:** Verifies SHA-256 content hashes before restoring and saves a pre-restore backup before overwriting.
- **Scan caching & invalidation:** Caches scan results for up to 1 hour and invalidates automatically on `save_post` (including REST API and WP-CLI edits).

## When to Use This Plugin

- After uninstalling third-party Gutenberg block libraries (e.g., Kadence Blocks, Spectra, GenerateBlocks, or custom block plugins).
- After switching WordPress themes that registered custom blocks.
- During site migrations, redesigns, or routine WordPress maintenance.
- When seeing *"Your site doesn't include support for this block"* in the block editor.

## Screenshots

1. **Scan results under Tools → Orphaned Blocks (multiple affected posts)**
   ![Scan results](.wordpress-org/screenshot-1.png)
2. **Dry-run Before / After preview**
   ![Dry-run Before / After preview](.wordpress-org/screenshot-2.png)
3. **Saved Backups with multiple backup versions and one-click Restore**
   ![Versioned backup history and restore](.wordpress-org/screenshot-3.png)
4. **Bulk cleanup confirmation with individual post exclusions**
   ![Bulk cleanup with exclusions](.wordpress-org/screenshot-4.png)
5. **Unsupported block warning in the WordPress block editor**
   ![Unsupported block warning in editor](.wordpress-org/screenshot-5.png)

## Installation

### From WordPress.org (Recommended)
1. Go to **Plugins → Add Plugin** in your WordPress admin.
2. Search for **Orphaned Block Cleaner**.
3. Click **Install Now** and **Activate**.

### Manual Installation
1. Download the plugin ZIP from WordPress.org or GitHub.
2. Upload `orphaned-block-cleaner` to `/wp-content/plugins/`.
3. Activate **Orphaned Block Cleaner** in **Plugins**.

## Usage

1. Go to **Tools → Orphaned Blocks** (or click **Settings** under the plugin row on the **Plugins** screen).
2. Click **Scan for Orphaned Blocks** (or **Refresh Scan**).
3. Click **Preview Remove** or **Preview Convert to HTML** (or use **Preview & Confirm** for bulk actions).
4. Inspect the Before / After diff and confirm cleanup.
5. Use **Saved Backups → Restore** if you ever need to roll back a change.

## Supported Content Types

- All public post types (excluding `attachment`) across `publish`, `draft`, `pending`, `future`, and `private` statuses.
- Site Editor templates (`wp_template`), template parts (`wp_template_part`), and synced patterns (`wp_block`).

## Safety Considerations & Known Limitations

- **Unregistered ≠ always safe to delete:** Temporarily deactivated plugins cause their blocks to appear unregistered; reactivating the original plugin restores them.
- **Visual/functional impact:** Removing blocks deletes their visible content, and converting to `core/html` does not preserve original plugin CSS, JS, or dynamic server rendering.
- **Not a general markup repair tool:** Only targets unregistered block types, not unused registered blocks or malformed HTML.
- Always review dry-run previews and keep a full site backup before bulk edits.

## Development & Testing

```bash
# PHP syntax check
find . -name "*.php" -not -path "./vendor/*" -print0 | xargs -0 -n1 php -l

# WordPress Coding Standards (PHPCS)
phpcs --standard=WordPress orphaned-block-cleaner.php includes/ tests/

# WordPress integration tests (inside a WordPress environment with WP-CLI)
wp eval-file tests/integration-test.php
```

## Contributing & Support

- **Bug reports & feature requests:** [GitHub Issues](https://github.com/voidlakhan/orphaned-block-cleaner/issues)
- **WordPress.org Support:** [Plugin Support Forum](https://wordpress.org/support/plugin/orphaned-block-cleaner/)
- **Author:** [Lakhan Parmar](https://profiles.wordpress.org/lakhanparmar/)

## License

Licensed under the [GPL v2 or later](LICENSE).
