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
class ORPHBLCL_Admin {

	/**
	 * Transient key for caching the most recent scan result.
	 *
	 * @var string
	 */
	const SCAN_TRANSIENT_KEY = 'orphblcl_last_scan_results';

	/**
	 * Scanner instance.
	 *
	 * @var ORPHBLCL_Scanner
	 */
	private $scanner;

	/**
	 * Cleaner instance.
	 *
	 * @var ORPHBLCL_Cleaner
	 */
	private $cleaner;

	/**
	 * Constructor.
	 *
	 * @param ORPHBLCL_Scanner $scanner Scanner instance.
	 * @param ORPHBLCL_Cleaner $cleaner Cleaner instance.
	 */
	public function __construct( ORPHBLCL_Scanner $scanner, ORPHBLCL_Cleaner $cleaner ) {
		$this->scanner = $scanner;
		$this->cleaner = $cleaner;
	}

	/**
	 * Hooks into WordPress admin.
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_tools_page' ) );
		add_filter( 'plugin_action_links_' . ORPHBLCL_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Adds a direct link to Tools -> Orphaned Blocks on the Plugins screen.
	 *
	 * @param string[] $links Existing plugin action links.
	 * @return string[] Modified plugin action links.
	 */
	public function add_plugin_action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		$url = admin_url( 'tools.php?page=orphaned-block-cleaner' );

		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html__( 'Settings', 'orphaned-block-cleaner' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Invalidates the cached scan transient when a scannable post is updated externally.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function invalidate_scan_cache_on_save( $post_id, $post ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( in_array( $post->post_type, $this->scanner->get_scannable_post_types(), true ) ) {
			delete_transient( self::SCAN_TRANSIENT_KEY );
		}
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

		if ( isset( $_POST['orphblcl_action'] ) ) {
			check_admin_referer( 'orphblcl_manage_blocks', 'orphblcl_nonce' );

			$action     = sanitize_key( wp_unslash( $_POST['orphblcl_action'] ) );
			$block_name = isset( $_POST['orphblcl_block_name'] ) ? sanitize_text_field( wp_unslash( $_POST['orphblcl_block_name'] ) ) : '';
			$mode       = isset( $_POST['orphblcl_mode'] ) ? sanitize_key( wp_unslash( $_POST['orphblcl_mode'] ) ) : 'remove';
			if ( ! in_array( $mode, array( 'remove', 'convert_html' ), true ) ) {
				$mode = 'remove';
			}

			if ( 'scan' === $action ) {
				$fresh_scan = $this->scanner->scan();
				set_transient( self::SCAN_TRANSIENT_KEY, $fresh_scan, HOUR_IN_SECONDS );
				$notice = sprintf(
					'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %d: number of posts scanned */
							__( 'Scan complete: checked %d posts, pages, and FSE templates.', 'orphaned-block-cleaner' ),
							$fresh_scan['scanned_posts']
						)
					)
				);
			} elseif ( 'preview' === $action && '' !== $block_name ) {
				$preview_post_id = isset( $_POST['orphblcl_post_id'] ) ? absint( $_POST['orphblcl_post_id'] ) : 0;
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
				$raw_post_ids  = isset( $_POST['orphblcl_post_ids'] ) && is_array( $_POST['orphblcl_post_ids'] ) ? array_map( 'absint', $_POST['orphblcl_post_ids'] ) : array();
				$raw_post_ids  = array_filter( $raw_post_ids );
				$preview_block = $block_name;
				$preview_mode  = $mode;

				if ( ! empty( $raw_post_ids ) ) {
					$bulk_preview = $this->cleaner->preview_bulk( $raw_post_ids, $block_name, $mode );
				}
			} elseif ( 'clean' === $action && '' !== $block_name ) {
				$raw_post_ids = isset( $_POST['orphblcl_post_ids'] ) && is_array( $_POST['orphblcl_post_ids'] ) ? array_map( 'absint', $_POST['orphblcl_post_ids'] ) : array();
				$raw_post_ids = array_filter( $raw_post_ids );
				$raw_hashes   = isset( $_POST['orphblcl_content_hashes'] ) && is_array( $_POST['orphblcl_content_hashes'] ) ? map_deep( wp_unslash( $_POST['orphblcl_content_hashes'] ), 'sanitize_text_field' ) : array();
				$hashes       = array();

				foreach ( $raw_hashes as $pid => $hash ) {
					$hashes[ absint( $pid ) ] = $hash;
				}

				if ( empty( $raw_post_ids ) || empty( $hashes ) ) {
					$notice = sprintf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html__( 'Cleanup requires at least one selected post from a confirmed preview.', 'orphaned-block-cleaner' )
					);
				} else {
					$summary = $this->cleaner->clean_posts( $raw_post_ids, $block_name, $mode, $hashes );
					delete_transient( self::SCAN_TRANSIENT_KEY );
					$notice = $this->format_cleanup_notice( $summary );
				}
			} elseif ( 'restore' === $action ) {
				$restore_post_id = isset( $_POST['orphblcl_post_id'] ) ? absint( $_POST['orphblcl_post_id'] ) : 0;
				$restore_id      = isset( $_POST['orphblcl_backup_id'] ) ? sanitize_text_field( wp_unslash( $_POST['orphblcl_backup_id'] ) ) : '';
				$force_restore   = ! empty( $_POST['orphblcl_force_restore'] );
				$restore_result  = $this->cleaner->restore_backup( $restore_post_id, $force_restore, $restore_id );

				if ( is_wp_error( $restore_result ) ) {
					if ( 'orphblcl_post_modified' === $restore_result->get_error_code() ) {
						$notice = $this->format_restore_conflict_notice( $restore_post_id, $restore_id, $restore_result->get_error_message() );
					} else {
						$notice = sprintf(
							'<div class="notice notice-error"><p>%s</p></div>',
							esc_html( $restore_result->get_error_message() )
						);
					}
				} else {
					delete_transient( self::SCAN_TRANSIENT_KEY );
					$notice = sprintf(
						'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %d: post ID */
								__( 'Restored original content for Post #%d from backup. Previous content was saved in pre-restore meta.', 'orphaned-block-cleaner' ),
								$restore_post_id
							)
						)
					);
				}
			}
		}

		$scan = get_transient( self::SCAN_TRANSIENT_KEY );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
		$backup_page = isset( $_GET['orphblcl_backup_page'] ) ? max( 1, absint( $_GET['orphblcl_backup_page'] ) ) : 1;
		$backups     = $this->get_posts_with_backups( $backup_page, 20 );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Orphaned Block Cleaner', 'orphaned-block-cleaner' ); ?></h1>

			<form method="post" style="margin: 12px 0 20px;">
				<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
				<input type="hidden" name="orphblcl_action" value="scan" />
				<button type="submit" class="button button-primary">
					<?php
					echo esc_html(
						is_array( $scan )
							? __( 'Refresh Scan', 'orphaned-block-cleaner' )
							: __( 'Scan for Orphaned Blocks', 'orphaned-block-cleaner' )
					);
					?>
				</button>
			</form>

			<?php echo wp_kses_post( $notice ); ?>

			<?php if ( is_array( $preview_data ) ) : ?>
				<?php $this->render_single_preview( $preview_data, $preview_block, $preview_mode ); ?>
			<?php endif; ?>

			<?php if ( is_array( $bulk_preview ) ) : ?>
				<?php $this->render_bulk_confirmation( $bulk_preview, $preview_block, $preview_mode ); ?>
			<?php endif; ?>

			<?php if ( ! is_array( $scan ) ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Click "Scan for Orphaned Blocks" to scan posts, pages, and FSE templates.', 'orphaned-block-cleaner' ); ?></p>
				</div>
			<?php else : ?>
				<p>
					<?php
					$scanned_at = isset( $scan['scanned_at'] ) ? $scan['scanned_at'] : '';
					echo esc_html(
						sprintf(
							/* translators: 1: number of posts scanned, 2: UTC scan timestamp */
							__( 'Last scanned: %2$s (%1$d posts, pages, and FSE templates). Cached for up to 1 hour; click Refresh Scan if content was edited externally.', 'orphaned-block-cleaner' ),
							$scan['scanned_posts'],
							$scanned_at
						)
					);
					?>
				</p>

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
													<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
													<input type="hidden" name="orphblcl_action" value="preview" />
													<input type="hidden" name="orphblcl_post_id" value="<?php echo esc_attr( (string) $item['ID'] ); ?>" />
													<input type="hidden" name="orphblcl_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
													<input type="hidden" name="orphblcl_mode" value="remove" />
													<button type="submit" class="button button-small"><?php esc_html_e( 'Preview Remove', 'orphaned-block-cleaner' ); ?></button>
												</form>
												<form method="post" style="display: inline;">
													<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
													<input type="hidden" name="orphblcl_action" value="preview" />
													<input type="hidden" name="orphblcl_post_id" value="<?php echo esc_attr( (string) $item['ID'] ); ?>" />
													<input type="hidden" name="orphblcl_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
													<input type="hidden" name="orphblcl_mode" value="convert_html" />
													<button type="submit" class="button button-small"><?php esc_html_e( 'Preview Convert to HTML', 'orphaned-block-cleaner' ); ?></button>
												</form>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>

							<form method="post" style="display: inline-block; margin-right: 8px;">
								<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
								<input type="hidden" name="orphblcl_action" value="preview_bulk" />
								<input type="hidden" name="orphblcl_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
								<input type="hidden" name="orphblcl_mode" value="convert_html" />
								<?php foreach ( $post_ids as $pid ) : ?>
									<input type="hidden" name="orphblcl_post_ids[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
								<?php endforeach; ?>
								<button type="submit" class="button button-primary">
									<?php esc_html_e( 'Preview & Confirm Convert All', 'orphaned-block-cleaner' ); ?>
								</button>
							</form>

							<form method="post" style="display: inline-block;">
								<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
								<input type="hidden" name="orphblcl_action" value="preview_bulk" />
								<input type="hidden" name="orphblcl_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
								<input type="hidden" name="orphblcl_mode" value="remove" />
								<?php foreach ( $post_ids as $pid ) : ?>
									<input type="hidden" name="orphblcl_post_ids[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
								<?php endforeach; ?>
								<button type="submit" class="button button-secondary">
									<?php esc_html_e( 'Preview & Confirm Remove All', 'orphaned-block-cleaner' ); ?>
								</button>
							</form>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( ! empty( $backups['items'] ) ) : ?>
				<div class="card" style="max-width: 100%; margin-top: 20px;">
					<h2>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: total saved backups */
								__( 'Saved Backups (%d)', 'orphaned-block-cleaner' ),
								$backups['total']
							)
						);
						?>
					</h2>
					<p><?php esc_html_e( 'Restore original post content saved before cleanup.', 'orphaned-block-cleaner' ); ?></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Post', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Post Type', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Versions', 'orphaned-block-cleaner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $backups['items'] as $backup_post ) : ?>
								<tr>
									<td><?php echo esc_html( '' !== $backup_post['title'] ? $backup_post['title'] : '#' . $backup_post['ID'] ); ?></td>
									<td><code><?php echo esc_html( $backup_post['post_type'] ); ?></code></td>
									<td>
										<?php foreach ( $backup_post['versions'] as $idx => $version ) : ?>
											<div style="margin-bottom: 6px;">
												<strong>
													<?php
													echo esc_html(
														sprintf(
															/* translators: 1: version number, 2: block name, 3: UTC timestamp */
															__( 'Backup #%1$d (%2$s) — %3$s', 'orphaned-block-cleaner' ),
															$idx + 1,
															$version['block_name'],
															$version['timestamp']
														)
													);
													?>
												</strong>
												<form method="post" style="display: inline; margin-left: 8px;">
													<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
													<input type="hidden" name="orphblcl_action" value="restore" />
													<input type="hidden" name="orphblcl_post_id" value="<?php echo esc_attr( (string) $backup_post['ID'] ); ?>" />
													<input type="hidden" name="orphblcl_backup_id" value="<?php echo esc_attr( $version['id'] ); ?>" />
													<button type="submit" class="button button-small"><?php esc_html_e( 'Restore', 'orphaned-block-cleaner' ); ?></button>
												</form>
											</div>
										<?php endforeach; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<?php if ( $backups['max_pages'] > 1 ) : ?>
						<div class="tablenav bottom">
							<div class="tablenav-pages">
								<?php
								echo wp_kses_post(
									paginate_links(
										array(
											'base'      => add_query_arg( 'orphblcl_backup_page', '%#%' ),
											'format'    => '',
											'current'   => $backup_page,
											'total'     => $backups['max_pages'],
											'prev_text' => __( '&laquo; Previous', 'orphaned-block-cleaner' ),
											'next_text' => __( 'Next &raquo;', 'orphaned-block-cleaner' ),
										)
									)
								);
								?>
							</div>
						</div>
					<?php endif; ?>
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
						__( 'Blocks to update: %1$d | Skipped (unsafe/dynamic/container): %2$d (no database changes made yet).', 'orphaned-block-cleaner' ),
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
					<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
					<input type="hidden" name="orphblcl_action" value="clean" />
					<input type="hidden" name="orphblcl_block_name" value="<?php echo esc_attr( $preview_block ); ?>" />
					<input type="hidden" name="orphblcl_mode" value="<?php echo esc_attr( $preview_mode ); ?>" />
					<input type="hidden" name="orphblcl_post_ids[]" value="<?php echo esc_attr( (string) $preview_data['post_id'] ); ?>" />
					<input type="hidden" name="orphblcl_content_hashes[<?php echo esc_attr( (string) $preview_data['post_id'] ); ?>]" value="<?php echo esc_attr( $preview_data['content_hash'] ); ?>" />
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Confirm & Apply to This Post', 'orphaned-block-cleaner' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the mandatory bulk preview & confirmation screen with per-post diff and exclusion checkboxes.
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
						__( '%1$d post(s) reviewed | %2$d block(s) will be updated | %3$d unsafe/nested block(s) will be skipped.', 'orphaned-block-cleaner' ),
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
				<form method="post">
					<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
					<input type="hidden" name="orphblcl_action" value="clean" />
					<input type="hidden" name="orphblcl_block_name" value="<?php echo esc_attr( $preview_block ); ?>" />
					<input type="hidden" name="orphblcl_mode" value="<?php echo esc_attr( $preview_mode ); ?>" />

					<table class="widefat striped" style="margin-bottom: 12px;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Include', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Post', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Post Type', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Will Update', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Skipped', 'orphaned-block-cleaner' ); ?></th>
								<th><?php esc_html_e( 'Before / After Preview', 'orphaned-block-cleaner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $bulk_preview['items'] as $item ) : ?>
								<tr>
									<td>
										<input type="checkbox" name="orphblcl_post_ids[]" value="<?php echo esc_attr( (string) $item['post_id'] ); ?>" <?php checked( $item['changed'] > 0 ); ?> />
										<input type="hidden" name="orphblcl_content_hashes[<?php echo esc_attr( (string) $item['post_id'] ); ?>]" value="<?php echo esc_attr( $item['content_hash'] ); ?>" />
									</td>
									<td><?php echo esc_html( $item['post_title'] ); ?> (#<?php echo esc_html( (string) $item['post_id'] ); ?>)</td>
									<td><code><?php echo esc_html( $item['post_type'] ); ?></code></td>
									<td><?php echo esc_html( (string) $item['changed'] ); ?></td>
									<td><?php echo esc_html( (string) $item['skipped'] ); ?></td>
									<td>
										<details>
											<summary><?php esc_html_e( 'Inspect Before / After', 'orphaned-block-cleaner' ); ?></summary>
											<?php if ( ! empty( $item['warnings'] ) ) : ?>
												<?php foreach ( $item['warnings'] as $warning ) : ?>
													<p style="color: #996800;"><?php echo esc_html( $warning ); ?></p>
												<?php endforeach; ?>
											<?php endif; ?>
											<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px;">
												<textarea readonly rows="6" style="width: 100%; font-family: monospace;"><?php echo esc_textarea( $item['before'] ); ?></textarea>
												<textarea readonly rows="6" style="width: 100%; font-family: monospace;"><?php echo esc_textarea( $item['after'] ); ?></textarea>
											</div>
										</details>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<?php if ( $bulk_preview['total_changed'] > 0 ) : ?>
						<button type="submit" class="button button-primary">
							<?php esc_html_e( 'Confirm & Apply Bulk Cleanup', 'orphaned-block-cleaner' ); ?>
						</button>
					<?php endif; ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders a warning notice when a post was modified after cleanup and requires explicit confirmation to restore.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $backup_id Backup version ID.
	 * @param string $message   Warning message.
	 * @return string HTML notice markup.
	 */
	private function format_restore_conflict_notice( $post_id, $backup_id, $message ) {
		ob_start();
		?>
		<div class="notice notice-warning">
			<p><?php echo esc_html( $message ); ?></p>
			<form method="post" style="margin-bottom: 10px;">
				<?php wp_nonce_field( 'orphblcl_manage_blocks', 'orphblcl_nonce' ); ?>
				<input type="hidden" name="orphblcl_action" value="restore" />
				<input type="hidden" name="orphblcl_post_id" value="<?php echo esc_attr( (string) $post_id ); ?>" />
				<input type="hidden" name="orphblcl_backup_id" value="<?php echo esc_attr( $backup_id ); ?>" />
				<input type="hidden" name="orphblcl_force_restore" value="1" />
				<button type="submit" class="button button-secondary">
					<?php esc_html_e( 'Confirm Overwrite & Restore Backup', 'orphaned-block-cleaner' ); ?>
				</button>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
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
	 * Queries paginated posts that currently have an explicit ORPHBLCL backup saved.
	 *
	 * @param int $paged    Current page number.
	 * @param int $per_page Items per page.
	 * @return array{items: array<int, array{ID: int, title: string, post_type: string, timestamp: string}>, total: int, max_pages: int}
	 */
	private function get_posts_with_backups( $paged = 1, $per_page = 20 ) {
		$query = new WP_Query(
			array(
				'post_type'      => $this->scanner->get_scannable_post_types(),
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => absint( $per_page ),
				'paged'          => absint( $paged ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded paginated admin-only query to list saved backups.
				'meta_key'       => '_orphblcl_backup_content',
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);

		$backups = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$history = $this->cleaner->get_backup_history( $post->ID );
			if ( empty( $history ) ) {
				$history = array(
					array(
						'id'         => '',
						'timestamp'  => (string) get_post_meta( $post->ID, '_orphblcl_backup_timestamp', true ),
						'block_name' => __( 'backup', 'orphaned-block-cleaner' ),
					),
				);
			}
			$backups[] = array(
				'ID'        => $post->ID,
				'title'     => $post->post_title,
				'post_type' => $post->post_type,
				'versions'  => $history,
			);
		}

		return array(
			'items'     => $backups,
			'total'     => (int) $query->found_posts,
			'max_pages' => (int) $query->max_num_pages,
		);
	}
}
