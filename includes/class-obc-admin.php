<?php
/**
 * Admin UI for Orphaned Block Cleaner under Tools -> Orphaned Blocks.
 *
 * @package Orphaned_Block_Cleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Tools submenu and handles scan, dry-run preview, confirmation, cleanup, and restore actions.
 */
class OBC_Admin {

	/**
	 * Scanner instance.
	 *
	 * @var OBC_Scanner
	 */
	private $scanner;

	/**
	 * Cleaner instance.
	 *
	 * @var OBC_Cleaner
	 */
	private $cleaner;

	/**
	 * Constructor.
	 *
	 * @param OBC_Scanner $scanner Scanner instance.
	 * @param OBC_Cleaner $cleaner Cleaner instance.
	 */
	public function __construct( OBC_Scanner $scanner, OBC_Cleaner $cleaner ) {
		$this->scanner = $scanner;
		$this->cleaner = $cleaner;
	}

	/**
	 * Hooks into WordPress admin.
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_tools_page' ) );
	}

	/**
	 * Registers the Tools -> Orphaned Blocks submenu page.
	 */
	public function add_tools_page() {
		add_management_page(
			__( 'Orphaned Blocks', 'orphaned-block-cleaner' ),
			__( 'Orphaned Blocks', 'orphaned-block-cleaner' ),
			'manage_options',
			'orphaned-block-cleaner',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Renders the admin page and processes POST actions.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'orphaned-block-cleaner' ) );
		}

		$notice        = '';
		$preview_data  = null;
		$bulk_preview  = null;
		$preview_block = '';
		$preview_mode  = 'remove';

		if ( isset( $_POST['obc_action'] ) ) {
			check_admin_referer( 'obc_manage_blocks', 'obc_nonce' );

			$action     = sanitize_key( wp_unslash( $_POST['obc_action'] ) );
			$block_name = isset( $_POST['obc_block_name'] ) ? sanitize_text_field( wp_unslash( $_POST['obc_block_name'] ) ) : '';
			$mode       = isset( $_POST['obc_mode'] ) ? sanitize_key( wp_unslash( $_POST['obc_mode'] ) ) : 'remove';
			if ( ! in_array( $mode, array( 'remove', 'convert_html' ), true ) ) {
				$mode = 'remove';
			}

			if ( 'preview' === $action && '' !== $block_name ) {
				$preview_post_id = isset( $_POST['obc_post_id'] ) ? absint( $_POST['obc_post_id'] ) : 0;
				$preview_block   = $block_name;
				$preview_mode    = $mode;
				$preview_result  = $this->cleaner->preview( $preview_post_id, $block_name, $mode );

				if ( is_wp_error( $preview_result ) ) {
					$notice = sprintf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html( $preview_result->get_error_message() )
					);
				} else {
					$preview_data = $preview_result;
				}
			} elseif ( 'preview_bulk' === $action && '' !== $block_name ) {
				$raw_post_ids  = isset( $_POST['obc_post_ids'] ) && is_array( $_POST['obc_post_ids'] ) ? array_map( 'absint', $_POST['obc_post_ids'] ) : array();
				$raw_post_ids  = array_filter( $raw_post_ids );
				$preview_block = $block_name;
				$preview_mode  = $mode;

				if ( ! empty( $raw_post_ids ) ) {
					$bulk_preview = $this->cleaner->preview_bulk( $raw_post_ids, $block_name, $mode );
				}
			} elseif ( 'clean' === $action && '' !== $block_name ) {
				$raw_post_ids = isset( $_POST['obc_post_ids'] ) && is_array( $_POST['obc_post_ids'] ) ? array_map( 'absint', $_POST['obc_post_ids'] ) : array();
				$raw_post_ids = array_filter( $raw_post_ids );
				$raw_hashes   = isset( $_POST['obc_content_hashes'] ) && is_array( $_POST['obc_content_hashes'] ) ? map_deep( wp_unslash( $_POST['obc_content_hashes'] ), 'sanitize_text_field' ) : array();
				$hashes       = array();

				foreach ( $raw_hashes as $pid => $hash ) {
					$hashes[ absint( $pid ) ] = sanitize_text_field( $hash );
				}

				if ( empty( $raw_post_ids ) || empty( $hashes ) ) {
					$notice = sprintf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html__( 'Cleanup requires a confirmed preview.', 'orphaned-block-cleaner' )
					);
				} else {
					$summary = $this->cleaner->clean_posts( $raw_post_ids, $block_name, $mode, $hashes );
					$notice  = $this->format_cleanup_notice( $summary );
				}
			} elseif ( 'restore' === $action ) {
				$restore_post_id = isset( $_POST['obc_post_id'] ) ? absint( $_POST['obc_post_id'] ) : 0;
				$restore_result  = $this->cleaner->restore_backup( $restore_post_id );

				if ( is_wp_error( $restore_result ) ) {
					$notice = sprintf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html( $restore_result->get_error_message() )
					);
				} else {
					$notice = sprintf(
						'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %d: post ID */
								__( 'Restored original content for Post #%d from backup.', 'orphaned-block-cleaner' ),
								$restore_post_id
							)
						)
					);
				}
			}
		}

		$scan    = $this->scanner->scan();
		$backups = $this->get_posts_with_backups();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Orphaned Block Cleaner', 'orphaned-block-cleaner' ); ?></h1>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of posts scanned */
						__( 'Scanned %d posts, pages, and FSE templates for unregistered blocks.', 'orphaned-block-cleaner' ),
						$scan['scanned_posts']
					)
				);
				?>
			</p>

			<?php echo wp_kses_post( $notice ); ?>

			<?php if ( is_array( $preview_data ) ) : ?>
				<?php $this->render_single_preview( $preview_data, $preview_block, $preview_mode ); ?>
			<?php endif; ?>

			<?php if ( is_array( $bulk_preview ) ) : ?>
				<?php $this->render_bulk_confirmation( $bulk_preview, $preview_block, $preview_mode ); ?>
			<?php endif; ?>

			<?php if ( empty( $scan['blocks'] ) ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'No unregistered (orphaned) blocks found.', 'orphaned-block-cleaner' ); ?></p>
				</div>
			<?php else : ?>
				<?php foreach ( $scan['blocks'] as $block_group ) : ?>
					<?php
					$post_ids = wp_list_pluck( $block_group['posts'], 'ID' );
					?>
					<div class="card" style="max-width: 100%; margin-bottom: 20px;">
						<h2>
							<code><?php echo esc_html( $block_group['block_name'] ); ?></code>
							&mdash;
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: total occurrences, 2: post count */
									__( '%1$d occurrence(s) in %2$d item(s)', 'orphaned-block-cleaner' ),
									$block_group['total_count'],
									count( $block_group['posts'] )
								)
							);
							?>
						</h2>

						<table class="widefat striped" style="margin-bottom: 12px;">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Title', 'orphaned-block-cleaner' ); ?></th>
									<th><?php esc_html_e( 'Post Type', 'orphaned-block-cleaner' ); ?></th>
									<th><?php esc_html_e( 'Status', 'orphaned-block-cleaner' ); ?></th>
									<th><?php esc_html_e( 'Count', 'orphaned-block-cleaner' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'orphaned-block-cleaner' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $block_group['posts'] as $item ) : ?>
									<tr>
										<td>
											<?php if ( '' !== $item['edit_link'] ) : ?>
												<a href="<?php echo esc_url( $item['edit_link'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
											<?php else : ?>
												<?php echo esc_html( $item['title'] ); ?>
											<?php endif; ?>
										</td>
										<td><code><?php echo esc_html( $item['post_type'] ); ?></code></td>
										<td><?php echo esc_html( $item['post_status'] ); ?></td>
										<td><?php echo esc_html( (string) $item['count'] ); ?></td>
										<td>
											<form method="post" style="display: inline;">
												<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
												<input type="hidden" name="obc_action" value="preview" />
												<input type="hidden" name="obc_post_id" value="<?php echo esc_attr( (string) $item['ID'] ); ?>" />
												<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
												<input type="hidden" name="obc_mode" value="remove" />
												<button type="submit" class="button button-small"><?php esc_html_e( 'Preview Remove', 'orphaned-block-cleaner' ); ?></button>
											</form>
											<form method="post" style="display: inline;">
												<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
												<input type="hidden" name="obc_action" value="preview" />
												<input type="hidden" name="obc_post_id" value="<?php echo esc_attr( (string) $item['ID'] ); ?>" />
												<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
												<input type="hidden" name="obc_mode" value="convert_html" />
												<button type="submit" class="button button-small"><?php esc_html_e( 'Preview Convert to HTML', 'orphaned-block-cleaner' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>

						<form method="post" style="display: inline-block; margin-right: 8px;">
							<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
							<input type="hidden" name="obc_action" value="preview_bulk" />
							<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
							<input type="hidden" name="obc_mode" value="convert_html" />
							<?php foreach ( $post_ids as $pid ) : ?>
								<input type="hidden" name="obc_post_ids[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
							<?php endforeach; ?>
							<button type="submit" class="button button-primary">
								<?php esc_html_e( 'Preview & Confirm Convert All', 'orphaned-block-cleaner' ); ?>
							</button>
						</form>

						<form method="post" style="display: inline-block;">
							<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
							<input type="hidden" name="obc_action" value="preview_bulk" />
							<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
							<input type="hidden" name="obc_mode" value="remove" />
							<?php foreach ( $post_ids as $pid ) : ?>
								<input type="hidden" name="obc_post_ids[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
							<?php endforeach; ?>
							<button type="submit" class="button button-secondary">
								<?php esc_html_e( 'Preview & Confirm Remove All', 'orphaned-block-cleaner' ); ?>
							</button>
						</form>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>

			<?php if ( ! empty( $backups ) ) : ?>
				<div class="card" style="max-width: 100%; margin-top: 20px;">
					<h2><?php esc_html_e( 'Saved Backups (Recovery)', 'orphaned-block-cleaner' ); ?></h2>
					<p><?php esc_html_e( 'Restore original post content saved before cleanup.', 'orphaned-block-cleaner' ); ?></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Post', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Post Type', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Backup Saved (UTC)', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Restore', 'orphaned-block-cleaner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $backups as $backup_post ) : ?>
								<tr>
									<td><?php echo esc_html( '' !== $backup_post['title'] ? $backup_post['title'] : '#' . $backup_post['ID'] ); ?></td>
									<td><code><?php echo esc_html( $backup_post['post_type'] ); ?></code></td>
									<td><?php echo esc_html( $backup_post['timestamp'] ); ?></td>
									<td>
										<form method="post" style="display: inline;">
											<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
											<input type="hidden" name="obc_action" value="restore" />
											<input type="hidden" name="obc_post_id" value="<?php echo esc_attr( (string) $backup_post['ID'] ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'Restore Backup', 'orphaned-block-cleaner' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders a single-post dry-run preview with confirmation action.
	 *
	 * @param array<string, mixed> $preview_data  Preview data.
	 * @param string               $preview_block Block name.
	 * @param string               $preview_mode  Cleanup mode.
	 */
	private function render_single_preview( array $preview_data, $preview_block, $preview_mode ) {
		?>
		<div class="card" style="max-width: 100%; margin-bottom: 20px;">
			<h2>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: block name, 2: post ID */
						__( 'Dry-Run Preview: %1$s on Post #%2$d', 'orphaned-block-cleaner' ),
						$preview_block,
						$preview_data['post_id']
					)
				);
				?>
			</h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: blocks changed, 2: blocks skipped */
						__( 'Blocks to update: %1$d | Skipped (unsafe/dynamic): %2$d (no database changes made yet).', 'orphaned-block-cleaner' ),
						$preview_data['changed'],
						$preview_data['skipped']
					)
				);
				?>
			</p>

			<?php if ( ! empty( $preview_data['warnings'] ) ) : ?>
				<div class="notice notice-warning inline">
					<?php foreach ( $preview_data['warnings'] as $warning ) : ?>
						<p><?php echo esc_html( $warning ); ?></p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 12px;">
				<div>
					<h3><?php esc_html_e( 'Before', 'orphaned-block-cleaner' ); ?></h3>
					<textarea readonly rows="10" style="width: 100%; font-family: monospace;"><?php echo esc_textarea( $preview_data['before'] ); ?></textarea>
				</div>
				<div>
					<h3><?php esc_html_e( 'After', 'orphaned-block-cleaner' ); ?></h3>
					<textarea readonly rows="10" style="width: 100%; font-family: monospace;"><?php echo esc_textarea( $preview_data['after'] ); ?></textarea>
				</div>
			</div>

			<?php if ( $preview_data['changed'] > 0 ) : ?>
				<form method="post" style="display: inline-block;">
					<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
					<input type="hidden" name="obc_action" value="clean" />
					<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $preview_block ); ?>" />
					<input type="hidden" name="obc_mode" value="<?php echo esc_attr( $preview_mode ); ?>" />
					<input type="hidden" name="obc_post_ids[]" value="<?php echo esc_attr( (string) $preview_data['post_id'] ); ?>" />
					<input type="hidden" name="obc_content_hashes[<?php echo esc_attr( (string) $preview_data['post_id'] ); ?>]" value="<?php echo esc_attr( $preview_data['content_hash'] ); ?>" />
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Confirm & Apply to This Post', 'orphaned-block-cleaner' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the mandatory bulk preview & confirmation screen.
	 *
	 * @param array<string, mixed> $bulk_preview  Bulk preview data.
	 * @param string               $preview_block Block name.
	 * @param string               $preview_mode  Cleanup mode.
	 */
	private function render_bulk_confirmation( array $bulk_preview, $preview_block, $preview_mode ) {
		$action_label = 'convert_html' === $preview_mode
			? __( 'Convert to Custom HTML', 'orphaned-block-cleaner' )
			: __( 'Remove', 'orphaned-block-cleaner' );
		?>
		<div class="card" style="max-width: 100%; margin-bottom: 20px; border-left: 4px solid #2271b1;">
			<h2>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: action label, 2: block name */
						__( 'Confirm Bulk Cleanup (%1$s): %2$s', 'orphaned-block-cleaner' ),
						$action_label,
						$preview_block
					)
				);
				?>
			</h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: post count, 2: blocks to change, 3: blocks skipped */
						__( '%1$d post(s) reviewed | %2$d block(s) will be updated | %3$d dynamic/empty block(s) will be skipped.', 'orphaned-block-cleaner' ),
						count( $bulk_preview['items'] ),
						$bulk_preview['total_changed'],
						$bulk_preview['total_skipped']
					)
				);
				?>
			</p>

			<?php if ( ! empty( $bulk_preview['errors'] ) ) : ?>
				<div class="notice notice-error inline">
					<?php foreach ( $bulk_preview['errors'] as $error ) : ?>
						<p><?php echo esc_html( $error ); ?></p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $bulk_preview['items'] ) ) : ?>
				<table class="widefat striped" style="margin-bottom: 12px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Post', 'orphaned-block-cleaner' ); ?></th>
							<th><?php esc_html_e( 'Post Type', 'orphaned-block-cleaner' ); ?></th>
							<th><?php esc_html_e( 'Will Update', 'orphaned-block-cleaner' ); ?></th>
							<th><?php esc_html_e( 'Skipped', 'orphaned-block-cleaner' ); ?></th>
							<th><?php esc_html_e( 'Protection', 'orphaned-block-cleaner' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bulk_preview['items'] as $item ) : ?>
							<tr>
								<td><?php echo esc_html( $item['post_title'] ); ?> (#<?php echo esc_html( (string) $item['post_id'] ); ?>)</td>
								<td><code><?php echo esc_html( $item['post_type'] ); ?></code></td>
								<td><?php echo esc_html( (string) $item['changed'] ); ?></td>
								<td><?php echo esc_html( (string) $item['skipped'] ); ?></td>
								<td>
									<?php
									echo esc_html(
										$item['revisions_enabled']
											? __( 'Revision + Meta Backup', 'orphaned-block-cleaner' )
											: __( 'Meta Backup (Revisions Disabled)', 'orphaned-block-cleaner' )
									);
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $bulk_preview['total_changed'] > 0 ) : ?>
					<form method="post" style="display: inline-block;">
						<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
						<input type="hidden" name="obc_action" value="clean" />
						<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $preview_block ); ?>" />
						<input type="hidden" name="obc_mode" value="<?php echo esc_attr( $preview_mode ); ?>" />
						<?php foreach ( $bulk_preview['items'] as $item ) : ?>
							<input type="hidden" name="obc_post_ids[]" value="<?php echo esc_attr( (string) $item['post_id'] ); ?>" />
							<input type="hidden" name="obc_content_hashes[<?php echo esc_attr( (string) $item['post_id'] ); ?>]" value="<?php echo esc_attr( $item['content_hash'] ); ?>" />
						<?php endforeach; ?>
						<button type="submit" class="button button-primary">
							<?php esc_html_e( 'Confirm & Apply Bulk Cleanup', 'orphaned-block-cleaner' ); ?>
						</button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Formats an accurate admin notice from a cleanup summary.
	 *
	 * @param array<string, mixed> $summary Cleanup summary.
	 * @return string HTML notice markup.
	 */
	private function format_cleanup_notice( array $summary ) {
		$notice_class = 'notice-success';
		if ( $summary['failed_posts'] > 0 ) {
			$notice_class = 'notice-error';
		} elseif ( $summary['skipped_posts'] > 0 || $summary['blocks_skipped'] > 0 ) {
			$notice_class = 'notice-warning';
		}

		$message = sprintf(
			/* translators: 1: blocks changed, 2: posts updated, 3: skipped posts, 4: failed posts, 5: backups saved, 6: revisions saved */
			__( 'Updated %1$d block(s) across %2$d post(s). Skipped posts: %3$d. Failed posts: %4$d. Backups saved: %5$d. Revisions saved: %6$d.', 'orphaned-block-cleaner' ),
			$summary['blocks_changed'],
			$summary['updated_posts'],
			$summary['skipped_posts'],
			$summary['failed_posts'],
			$summary['backups_saved'],
			$summary['revisions_saved']
		);

		$html = sprintf( '<div class="notice %s is-dismissible"><p>%s</p>', esc_attr( $notice_class ), esc_html( $message ) );

		if ( ! empty( $summary['details'] ) ) {
			$html .= '<ul style="list-style: disc; margin-left: 20px;">';
			foreach ( $summary['details'] as $detail ) {
				$html .= sprintf( '<li>%s</li>', esc_html( $detail ) );
			}
			$html .= '</ul>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Queries posts that currently have an explicit OBC backup saved.
	 *
	 * @return array<int, array{ID: int, title: string, post_type: string, timestamp: string}>
	 */
	private function get_posts_with_backups() {
		$query = new WP_Query(
			array(
				'post_type'      => $this->scanner->get_scannable_post_types(),
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 50,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded admin-only query to list saved backups.
				'meta_key'       => '_obc_backup_content',
				'no_found_rows'  => true,
			)
		);

		$backups = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$backups[] = array(
				'ID'        => $post->ID,
				'title'     => $post->post_title,
				'post_type' => $post->post_type,
				'timestamp' => (string) get_post_meta( $post->ID, '_obc_backup_timestamp', true ),
			);
		}

		return $backups;
	}
}
