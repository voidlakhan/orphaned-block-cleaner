<?php
/**
 * Safely previews and cleans up unregistered blocks.
 *
 * @package Orphaned_Block_Cleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cleaner for removing or converting unregistered blocks with revision support.
 */
class OBC_Cleaner {

	/**
	 * Generates a dry-run preview of cleaning a specific block type from a post.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $block_name Unregistered block name.
	 * @param string $mode       Cleanup mode: 'remove' or 'convert_html'.
	 * @return array{before: string, after: string, changed: int}|WP_Error
	 */
	public function preview( $post_id, $block_name, $mode = 'remove' ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'obc_invalid_post', __( 'Post not found.', 'orphaned-block-cleaner' ) );
		}

		$changed = 0;
		$blocks  = parse_blocks( $post->post_content );
		$updated = $this->transform_blocks( $blocks, $block_name, $mode, $changed );

		return array(
			'before'  => $post->post_content,
			'after'   => serialize_blocks( $updated ),
			'changed' => $changed,
		);
	}

	/**
	 * Applies cleanup to a list of post IDs using `wp_update_post()` so revisions are preserved.
	 *
	 * @param int[]  $post_ids   Post IDs to update.
	 * @param string $block_name Unregistered block name to clean.
	 * @param string $mode       Cleanup mode: 'remove' or 'convert_html'.
	 * @return array{updated_posts: int, blocks_changed: int}
	 */
	public function clean_posts( array $post_ids, $block_name, $mode = 'remove' ) {
		$updated_posts  = 0;
		$blocks_changed = 0;

		foreach ( $post_ids as $post_id ) {
			$post = get_post( absint( $post_id ) );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$changed = 0;
			$blocks  = parse_blocks( $post->post_content );
			$updated = $this->transform_blocks( $blocks, $block_name, $mode, $changed );

			if ( 0 === $changed ) {
				continue;
			}

			$result = wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => wp_slash( serialize_blocks( $updated ) ),
				),
				true
			);

			if ( ! is_wp_error( $result ) ) {
				++$updated_posts;
				$blocks_changed += $changed;
			}
		}

		return array(
			'updated_posts'  => $updated_posts,
			'blocks_changed' => $blocks_changed,
		);
	}

	/**
	 * Recursively transforms matching blocks in a parsed block tree.
	 *
	 * @param array<int, array<string, mixed>> $blocks     Parsed blocks.
	 * @param string                           $target     Target block name.
	 * @param string                           $mode       'remove' or 'convert_html'.
	 * @param int                              $changed    Counter for transformed blocks.
	 * @return array<int, array<string, mixed>> Transformed blocks.
	 */
	private function transform_blocks( array $blocks, $target, $mode, &$changed ) {
		$output = array();

		foreach ( $blocks as $block ) {
			$block_name = isset( $block['blockName'] ) ? $block['blockName'] : null;

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->transform_blocks( $block['innerBlocks'], $target, $mode, $changed );
			}

			if ( $block_name === $target ) {
				++$changed;

				if ( 'convert_html' === $mode ) {
					$inner_html = isset( $block['innerHTML'] ) ? trim( (string) $block['innerHTML'] ) : '';
					if ( '' !== $inner_html ) {
						$output[] = array(
							'blockName'    => 'core/html',
							'attrs'        => array(),
							'innerBlocks'  => array(),
							'innerHTML'    => $inner_html,
							'innerContent' => array( $inner_html ),
						);
					}

					if ( ! empty( $block['innerBlocks'] ) ) {
						foreach ( $block['innerBlocks'] as $inner_block ) {
							$output[] = $inner_block;
						}
					}
				}

				continue;
			}

			$output[] = $block;
		}

		return $output;
	}
}
