<?php
/**
 * Safely previews, cleans up, and restores unregistered blocks.
 *
 * @package Orphaned_Block_Cleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cleaner for removing or converting unregistered blocks with mandatory backup and versioned recovery.
 */
class ORPHBLCL_Cleaner {

	/**
	 * Generates a dry-run preview of cleaning a specific block type from a post.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $block_name Unregistered block name.
	 * @param string $mode       Cleanup mode: 'remove' or 'convert_html'.
	 * @return array{
	 *     post_id: int,
	 *     post_title: string,
	 *     post_type: string,
	 *     before: string,
	 *     after: string,
	 *     changed: int,
	 *     skipped: int,
	 *     content_hash: string,
	 *     revisions_enabled: bool,
	 *     warnings: string[]
	 * }|WP_Error
	 */
	public function preview( $post_id, $block_name, $mode = 'remove' ) {
		$post = get_post( absint( $post_id ) );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'orphblcl_invalid_post', __( 'Post not found.', 'orphaned-block-cleaner' ) );
		}

		$warnings = array();
		if ( WP_Block_Type_Registry::get_instance()->is_registered( $block_name ) ) {
			return new WP_Error(
				'orphblcl_block_registered',
				sprintf(
					/* translators: %s: block name */
					__( 'Block "%s" is currently registered and will not be modified.', 'orphaned-block-cleaner' ),
					$block_name
				)
			);
		}

		$changed = 0;
		$skipped = 0;
		$blocks  = parse_blocks( $post->post_content );
		$updated = $this->transform_blocks( $blocks, $block_name, $mode, $changed, $skipped );

		if ( $skipped > 0 ) {
			$warnings[] = sprintf(
				/* translators: %d: number of skipped blocks */
				__( '%d block(s) (dynamic, empty-HTML, or container with layout/attributes) cannot be safely converted to Custom HTML and will be left untouched. Use Remove after preview if you want to delete them.', 'orphaned-block-cleaner' ),
				$skipped
			);
		}

		$revisions_enabled = $this->is_revision_available( $post );
		if ( ! $revisions_enabled ) {
			$warnings[] = __( 'Revisions are disabled for this post type; a verified post-meta backup version will be saved before cleanup.', 'orphaned-block-cleaner' );
		}

		return array(
			'post_id'           => $post->ID,
			'post_title'        => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'orphaned-block-cleaner' ),
			'post_type'         => $post->post_type,
			'before'            => $post->post_content,
			'after'             => serialize_blocks( $updated ),
			'changed'           => $changed,
			'skipped'           => $skipped,
			'content_hash'      => hash( 'sha256', $post->post_content ),
			'revisions_enabled' => $revisions_enabled,
			'warnings'          => $warnings,
		);
	}

	/**
	 * Generates dry-run previews for multiple posts prior to bulk cleanup.
	 *
	 * @param int[]  $post_ids   Post IDs.
	 * @param string $block_name Unregistered block name.
	 * @param string $mode       Cleanup mode: 'remove' or 'convert_html'.
	 * @return array{
	 *     items: array<int, array<string, mixed>>,
	 *     total_changed: int,
	 *     total_skipped: int,
	 *     errors: string[]
	 * }
	 */
	public function preview_bulk( array $post_ids, $block_name, $mode = 'remove' ) {
		$items         = array();
		$total_changed = 0;
		$total_skipped = 0;
		$errors        = array();

		foreach ( $post_ids as $post_id ) {
			$result = $this->preview( $post_id, $block_name, $mode );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
				continue;
			}

			$items[]        = $result;
			$total_changed += $result['changed'];
			$total_skipped += $result['skipped'];
		}

		return array(
			'items'         => $items,
			'total_changed' => $total_changed,
			'total_skipped' => $total_skipped,
			'errors'        => $errors,
		);
	}

	/**
	 * Applies validated cleanup to a list of post IDs with mandatory verified versioned backup.
	 *
	 * @param int[]              $post_ids        Post IDs to update.
	 * @param string             $block_name      Unregistered block name to clean.
	 * @param string             $mode            Cleanup mode: 'remove' or 'convert_html'.
	 * @param array<int, string> $expected_hashes Optional SHA-256 content hashes keyed by post ID.
	 * @return array{
	 *     updated_posts: int,
	 *     blocks_changed: int,
	 *     blocks_skipped: int,
	 *     skipped_posts: int,
	 *     failed_posts: int,
	 *     revisions_saved: int,
	 *     backups_saved: int,
	 *     details: array<int, string>
	 * }
	 */
	public function clean_posts( array $post_ids, $block_name, $mode = 'remove', array $expected_hashes = array() ) {
		$summary = array(
			'updated_posts'   => 0,
			'blocks_changed'  => 0,
			'blocks_skipped'  => 0,
			'skipped_posts'   => 0,
			'failed_posts'    => 0,
			'revisions_saved' => 0,
			'backups_saved'   => 0,
			'details'         => array(),
		);

		if ( WP_Block_Type_Registry::get_instance()->is_registered( $block_name ) ) {
			$summary['skipped_posts'] = count( $post_ids );
			$summary['details'][]     = sprintf(
				/* translators: %s: block name */
				__( 'Skipped all posts: block "%s" is now registered.', 'orphaned-block-cleaner' ),
				$block_name
			);
			return $summary;
		}

		foreach ( $post_ids as $raw_post_id ) {
			$post_id = absint( $raw_post_id );
			$post    = get_post( $post_id );

			if ( ! $post instanceof WP_Post ) {
				++$summary['failed_posts'];
				$summary['details'][] = sprintf(
					/* translators: %d: post ID */
					__( 'Post #%d failed: post no longer exists.', 'orphaned-block-cleaner' ),
					$post_id
				);
				continue;
			}

			$current_hash = hash( 'sha256', $post->post_content );
			if ( isset( $expected_hashes[ $post_id ] ) && '' !== $expected_hashes[ $post_id ] && ! hash_equals( $expected_hashes[ $post_id ], $current_hash ) ) {
				++$summary['skipped_posts'];
				$summary['details'][] = sprintf(
					/* translators: %d: post ID */
					__( 'Post #%d skipped: content changed since preview. Please run a new preview.', 'orphaned-block-cleaner' ),
					$post_id
				);
				continue;
			}

			$changed = 0;
			$skipped = 0;
			$blocks  = parse_blocks( $post->post_content );
			$updated = $this->transform_blocks( $blocks, $block_name, $mode, $changed, $skipped );

			$summary['blocks_skipped'] += $skipped;

			if ( 0 === $changed ) {
				++$summary['skipped_posts'];
				if ( $skipped > 0 ) {
					$summary['details'][] = sprintf(
						/* translators: 1: post ID, 2: skipped block count */
						__( 'Post #%1$d skipped: %2$d block(s) could not be safely converted.', 'orphaned-block-cleaner' ),
						$post_id,
						$skipped
					);
				} else {
					$summary['details'][] = sprintf(
						/* translators: %d: post ID */
						__( 'Post #%d skipped: target orphaned block is no longer present.', 'orphaned-block-cleaner' ),
						$post_id
					);
				}
				continue;
			}

			// Mandatory verified versioned backup before any destructive update.
			$backup_id = $this->save_and_verify_backup( $post, $block_name, $mode );
			if ( false === $backup_id ) {
				++$summary['failed_posts'];
				$summary['details'][] = sprintf(
					/* translators: %d: post ID */
					__( 'Post #%d aborted: explicit backup could not be saved and verified.', 'orphaned-block-cleaner' ),
					$post_id
				);
				continue;
			}

			++$summary['backups_saved'];

			$revisions_available = $this->is_revision_available( $post );
			$revisions_before    = $revisions_available ? count( wp_get_post_revisions( $post->ID ) ) : 0;
			$new_content         = serialize_blocks( $updated );

			$result = wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => wp_slash( $new_content ),
				),
				true
			);

			if ( is_wp_error( $result ) ) {
				++$summary['failed_posts'];
				$summary['details'][] = sprintf(
					/* translators: 1: post ID, 2: error message */
					__( 'Post #%1$d failed: %2$s', 'orphaned-block-cleaner' ),
					$post_id,
					$result->get_error_message()
				);
				continue;
			}

			$refreshed_post = get_post( $post->ID );
			if ( ! $refreshed_post instanceof WP_Post || $refreshed_post->post_content !== $new_content ) {
				++$summary['failed_posts'];
				$summary['details'][] = sprintf(
					/* translators: %d: post ID */
					__( 'Post #%d warning: updated content could not be verified. Original backup was retained.', 'orphaned-block-cleaner' ),
					$post_id
				);
				continue;
			}

			$cleaned_hash = hash( 'sha256', $refreshed_post->post_content );
			if ( ! $this->save_and_verify_cleaned_hash( $post->ID, $backup_id, $cleaned_hash ) ) {
				++$summary['failed_posts'];
				$summary['details'][] = sprintf(
					/* translators: %d: post ID */
					__( 'Post #%d recovery warning: cleaned content hash could not be verified in backup metadata. Original backup was retained.', 'orphaned-block-cleaner' ),
					$post_id
				);
				continue;
			}

			++$summary['updated_posts'];
			$summary['blocks_changed'] += $changed;

			if ( $revisions_available && count( wp_get_post_revisions( $post->ID ) ) > $revisions_before ) {
				++$summary['revisions_saved'];
			}
		}

		return $summary;
	}

	/**
	 * Restores a post's content from a specific backup version or the latest backup.
	 *
	 * Verifies pre-restore backup before modifying the post, detects post-cleanup
	 * edits via `cleaned_hash`, and retains original backup if verification fails.
	 *
	 * @param int    $post_id   Post ID.
	 * @param bool   $force     Whether to overwrite if post was modified after cleanup.
	 * @param string $backup_id Optional specific backup version ID. Defaults to latest.
	 * @return true|WP_Error True on success, WP_Error on failure or conflict.
	 */
	public function restore_backup( $post_id, $force = false, $backup_id = '' ) {
		$post_id = absint( $post_id );
		$post    = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'orphblcl_invalid_post', __( 'Post not found.', 'orphaned-block-cleaner' ) );
		}

		$history        = $this->get_backup_history( $post_id );
		$target_entry   = null;
		$backup_content = '';
		$cleaned_hash   = '';

		if ( ! empty( $history ) ) {
			if ( '' !== $backup_id ) {
				foreach ( $history as $entry ) {
					if ( isset( $entry['id'] ) && $entry['id'] === $backup_id ) {
						$target_entry = $entry;
						break;
					}
				}
			} else {
				$target_entry = end( $history );
			}

			if ( is_array( $target_entry ) && isset( $target_entry['content'] ) ) {
				$backup_content = (string) $target_entry['content'];
				$cleaned_hash   = isset( $target_entry['cleaned_hash'] ) ? (string) $target_entry['cleaned_hash'] : '';
			}
		}

		if ( '' === $backup_content ) {
			$legacy_backup = get_post_meta( $post_id, '_orphblcl_backup_content', true );
			if ( is_string( $legacy_backup ) && '' !== $legacy_backup ) {
				$backup_content = $legacy_backup;
				$cleaned_hash   = (string) get_post_meta( $post_id, '_orphblcl_cleaned_hash', true );
			}
		}

		if ( '' === $backup_content ) {
			return new WP_Error( 'orphblcl_no_backup', __( 'No backup found for this post.', 'orphaned-block-cleaner' ) );
		}

		$current_hash = hash( 'sha256', $post->post_content );
		if ( ! $force && '' !== $cleaned_hash && ! hash_equals( $cleaned_hash, $current_hash ) ) {
			return new WP_Error(
				'orphblcl_post_modified',
				sprintf(
					/* translators: %d: post ID */
					__( 'Post #%d has been modified since cleanup. Confirm overwrite to restore the backup without losing awareness of newer edits.', 'orphaned-block-cleaner' ),
					$post_id
				)
			);
		}

		// Save and verify pre-restore backup before replacing post content.
		if ( ! $this->save_and_verify_pre_restore_backup( $post ) ) {
			return new WP_Error(
				'orphblcl_pre_restore_backup_failed',
				__( 'Pre-restore backup could not be saved and verified; restoration aborted and original backup retained.', 'orphaned-block-cleaner' )
			);
		}

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $backup_content ),
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$restored_post = get_post( $post_id );
		if ( ! $restored_post instanceof WP_Post || $restored_post->post_content !== $backup_content ) {
			return new WP_Error(
				'orphblcl_restore_unverified',
				__( 'Restore verification failed; original backup was retained.', 'orphaned-block-cleaner' )
			);
		}

		// Remove only the restored backup entry from history, keeping earlier versions intact.
		if ( is_array( $target_entry ) && isset( $target_entry['id'] ) ) {
			$remaining = array_values(
				array_filter(
					$history,
					static function ( $entry ) use ( $target_entry ) {
						return isset( $entry['id'] ) && $entry['id'] !== $target_entry['id'];
					}
				)
			);

			if ( empty( $remaining ) ) {
				delete_post_meta( $post_id, '_orphblcl_backup_history' );
				delete_post_meta( $post_id, '_orphblcl_backup_content' );
				delete_post_meta( $post_id, '_orphblcl_backup_timestamp' );
				delete_post_meta( $post_id, '_orphblcl_cleaned_hash' );
			} else {
				update_post_meta( $post_id, '_orphblcl_backup_history', $remaining );
				$latest = end( $remaining );
				update_post_meta( $post_id, '_orphblcl_backup_content', wp_slash( (string) $latest['content'] ) );
				update_post_meta( $post_id, '_orphblcl_backup_timestamp', (string) $latest['timestamp'] );
				update_post_meta( $post_id, '_orphblcl_cleaned_hash', (string) ( $latest['cleaned_hash'] ?? '' ) );
			}
		} else {
			delete_post_meta( $post_id, '_orphblcl_backup_content' );
			delete_post_meta( $post_id, '_orphblcl_backup_timestamp' );
			delete_post_meta( $post_id, '_orphblcl_cleaned_hash' );
		}

		return true;
	}

	/**
	 * Returns all saved backup versions for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, array<string, string>>
	 */
	public function get_backup_history( $post_id ) {
		$history = get_post_meta( absint( $post_id ), '_orphblcl_backup_history', true );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * Checks whether WordPress revisions are active for a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private function is_revision_available( WP_Post $post ) {
		return post_type_supports( $post->post_type, 'revisions' ) && wp_revisions_enabled( $post );
	}

	/**
	 * Saves a new versioned backup in `_orphblcl_backup_history` and verifies it can be read back accurately.
	 *
	 * @param WP_Post $post       Post object.
	 * @param string  $block_name Target block name.
	 * @param string  $mode       Cleanup mode.
	 * @return string|false Backup version ID on success, false on failure.
	 */
	private function save_and_verify_backup( WP_Post $post, $block_name, $mode ) {
		$history   = $this->get_backup_history( $post->ID );
		$backup_id = uniqid( 'orphblcl_', true );
		$timestamp = gmdate( 'c' );

		$history[] = array(
			'id'           => $backup_id,
			'content'      => $post->post_content,
			'timestamp'    => $timestamp,
			'block_name'   => $block_name,
			'mode'         => $mode,
			'cleaned_hash' => '',
		);

		/**
		 * Filters the maximum number of backup versions retained per post.
		 *
		 * @param int $max_backups Default 10.
		 * @param int $post_id     Post ID.
		 */
		$max_backups = max( 1, absint( apply_filters( 'orphblcl_max_backups_per_post', 10, $post->ID ) ) );
		if ( count( $history ) > $max_backups ) {
			$history = array_slice( $history, -$max_backups );
		}

		$saved_history = update_post_meta( $post->ID, '_orphblcl_backup_history', wp_slash( $history ) );
		if ( false === $saved_history ) {
			return false;
		}

		$verified_history = $this->get_backup_history( $post->ID );
		$last_entry       = end( $verified_history );
		if ( ! is_array( $last_entry ) || ( $last_entry['id'] ?? '' ) !== $backup_id || ( $last_entry['content'] ?? null ) !== $post->post_content ) {
			return false;
		}

		// Keep latest backup pointers in sync for fast querying.
		$existing_latest = get_post_meta( $post->ID, '_orphblcl_backup_content', true );
		if ( $existing_latest !== $post->post_content ) {
			if ( false === update_post_meta( $post->ID, '_orphblcl_backup_content', wp_slash( $post->post_content ) ) ) {
				return false;
			}
		}
		update_post_meta( $post->ID, '_orphblcl_backup_timestamp', $timestamp );

		return $backup_id;
	}

	/**
	 * Saves and verifies the post-cleanup hash on both post meta and the backup version entry.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $backup_id    Backup version ID.
	 * @param string $cleaned_hash SHA-256 hash after cleanup.
	 * @return bool True if both meta values were saved and verified, false otherwise.
	 */
	private function save_and_verify_cleaned_hash( $post_id, $backup_id, $cleaned_hash ) {
		$existing_meta = get_post_meta( $post_id, '_orphblcl_cleaned_hash', true );
		if ( $existing_meta !== $cleaned_hash ) {
			if ( false === update_post_meta( $post_id, '_orphblcl_cleaned_hash', $cleaned_hash ) ) {
				return false;
			}
		}

		if ( get_post_meta( $post_id, '_orphblcl_cleaned_hash', true ) !== $cleaned_hash ) {
			return false;
		}

		$history = $this->get_backup_history( $post_id );
		$updated = false;
		foreach ( $history as $index => $entry ) {
			if ( isset( $entry['id'] ) && $entry['id'] === $backup_id ) {
				$history[ $index ]['cleaned_hash'] = $cleaned_hash;
				$updated                           = true;
				break;
			}
		}

		if ( ! $updated ) {
			return false;
		}

		if ( false === update_post_meta( $post_id, '_orphblcl_backup_history', wp_slash( $history ) ) ) {
			return false;
		}

		$verified_history = $this->get_backup_history( $post_id );
		foreach ( $verified_history as $entry ) {
			if ( isset( $entry['id'] ) && $entry['id'] === $backup_id ) {
				return isset( $entry['cleaned_hash'] ) && $entry['cleaned_hash'] === $cleaned_hash;
			}
		}

		return false;
	}

	/**
	 * Saves and verifies pre-restore content and timestamp before overwriting a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool True if verified, false otherwise.
	 */
	private function save_and_verify_pre_restore_backup( WP_Post $post ) {
		$timestamp = gmdate( 'c' );
		$existing  = get_post_meta( $post->ID, '_orphblcl_pre_restore_content', true );

		if ( $existing !== $post->post_content ) {
			if ( false === update_post_meta( $post->ID, '_orphblcl_pre_restore_content', wp_slash( $post->post_content ) ) ) {
				return false;
			}
		}

		if ( false === update_post_meta( $post->ID, '_orphblcl_pre_restore_timestamp', $timestamp ) ) {
			$existing_ts = get_post_meta( $post->ID, '_orphblcl_pre_restore_timestamp', true );
			if ( ! is_string( $existing_ts ) || '' === $existing_ts ) {
				return false;
			}
		}

		$verified_content   = get_post_meta( $post->ID, '_orphblcl_pre_restore_content', true );
		$verified_timestamp = get_post_meta( $post->ID, '_orphblcl_pre_restore_timestamp', true );

		return is_string( $verified_content )
			&& $verified_content === $post->post_content
			&& is_string( $verified_timestamp )
			&& '' !== $verified_timestamp;
	}

	/**
	 * Recursively transforms matching blocks in a parsed block tree.
	 *
	 * @param array<int, array<string, mixed>> $blocks  Parsed blocks.
	 * @param string                           $target  Target block name.
	 * @param string                           $mode    'remove' or 'convert_html'.
	 * @param int                              $changed Counter for transformed blocks.
	 * @param int                              $skipped Counter for skipped unsafe conversions.
	 * @return array<int, array<string, mixed>> Transformed blocks.
	 */
	private function transform_blocks( array $blocks, $target, $mode, &$changed, &$skipped ) {
		$output = array();

		foreach ( $blocks as $block ) {
			$block_name = isset( $block['blockName'] ) ? $block['blockName'] : null;

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->transform_blocks( $block['innerBlocks'], $target, $mode, $changed, $skipped );
			}

			if ( $block_name === $target ) {
				if ( 'convert_html' === $mode ) {
					$inner_html       = isset( $block['innerHTML'] ) ? trim( (string) $block['innerHTML'] ) : '';
					$has_inner_blocks = ! empty( $block['innerBlocks'] );
					$has_attrs        = ! empty( $block['attrs'] ) && is_array( $block['attrs'] );

					// Skip dynamic/empty-HTML blocks, container blocks with wrapper HTML, or container blocks carrying layout/style attrs.
					if ( ( '' === $inner_html && ! $has_inner_blocks ) || ( $has_inner_blocks && ( '' !== $inner_html || $has_attrs ) ) ) {
						++$skipped;
						$output[] = $block;
						continue;
					}

					++$changed;

					if ( $has_inner_blocks ) {
						foreach ( $block['innerBlocks'] as $inner_block ) {
							$output[] = $inner_block;
						}
					} elseif ( '' !== $inner_html ) {
						$output[] = array(
							'blockName'    => 'core/html',
							'attrs'        => array(),
							'innerBlocks'  => array(),
							'innerHTML'    => $inner_html,
							'innerContent' => array( $inner_html ),
						);
					}

					continue;
				}

				++$changed;
				continue;
			}

			$output[] = $block;
		}

		return $output;
	}
}
