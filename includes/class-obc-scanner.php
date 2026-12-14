<?php
/**
 * Scans posts and FSE templates for unregistered blocks.
 *
 * @package Orphaned_Block_Cleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scanner for finding unregistered (orphaned) blocks in post content.
 */
class OBC_Scanner {

	/**
	 * Returns post types eligible for block scanning.
	 *
	 * Includes all public post types plus FSE templates and template parts.
	 *
	 * @return string[] List of post type slugs.
	 */
	public function get_scannable_post_types() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );

		foreach ( array( 'wp_template', 'wp_template_part', 'wp_block' ) as $fse_type ) {
			if ( post_type_exists( $fse_type ) ) {
				$post_types[ $fse_type ] = $fse_type;
			}
		}

		unset( $post_types['attachment'] );

		return array_values( $post_types );
	}

	/**
	 * Scans content for unregistered blocks.
	 *
	 * @param int $limit Maximum number of posts to scan per run. Default 500.
	 * @return array{
	 *     scanned_posts: int,
	 *     blocks: array<string, array{
	 *         block_name: string,
	 *         total_count: int,
	 *         posts: array<int, array{
	 *             ID: int,
	 *             title: string,
	 *             post_type: string,
	 *             post_status: string,
	 *             count: int,
	 *             edit_link: string
	 *         }>
	 *     }>
	 * }
	 */
	public function scan( $limit = 500 ) {
		$registry = WP_Block_Type_Registry::get_instance();
		$query    = new WP_Query(
			array(
				'post_type'              => $this->get_scannable_post_types(),
				'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'         => absint( $limit ),
				's'                      => '<!-- wp:',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'orderby'                => 'ID',
				'order'                  => 'DESC',
			)
		);

		$results = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post || empty( $post->post_content ) ) {
				continue;
			}

			$blocks = parse_blocks( $post->post_content );
			$counts = array();
			$this->collect_unregistered_blocks( $blocks, $registry, $counts );

			if ( empty( $counts ) ) {
				continue;
			}

			foreach ( $counts as $block_name => $count ) {
				if ( ! isset( $results[ $block_name ] ) ) {
					$results[ $block_name ] = array(
						'block_name'  => $block_name,
						'total_count' => 0,
						'posts'       => array(),
					);
				}

				$results[ $block_name ]['total_count'] += $count;
				$results[ $block_name ]['posts'][]      = array(
					'ID'          => $post->ID,
					'title'       => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'orphaned-block-cleaner' ),
					'post_type'   => $post->post_type,
					'post_status' => $post->post_status,
					'count'       => $count,
					'edit_link'   => (string) get_edit_post_link( $post->ID, 'raw' ),
				);
			}
		}

		ksort( $results );

		return array(
			'scanned_posts' => count( $query->posts ),
			'blocks'        => $results,
		);
	}

	/**
	 * Recursively collects unregistered block names from parsed blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks   Parsed blocks.
	 * @param WP_Block_Type_Registry           $registry Block type registry.
	 * @param array<string, int>               $counts   Collected counts keyed by block name.
	 */
	private function collect_unregistered_blocks( array $blocks, WP_Block_Type_Registry $registry, array &$counts ) {
		foreach ( $blocks as $block ) {
			$block_name = isset( $block['blockName'] ) ? $block['blockName'] : null;

			if ( is_string( $block_name ) && '' !== $block_name && ! $registry->is_registered( $block_name ) ) {
				if ( ! isset( $counts[ $block_name ] ) ) {
					$counts[ $block_name ] = 0;
				}
				++$counts[ $block_name ];
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->collect_unregistered_blocks( $block['innerBlocks'], $registry, $counts );
			}
		}
	}
}
