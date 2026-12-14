<?php
/**
 * Admin UI for Orphaned Block Cleaner under Tools -> Orphaned Blocks.
 *
 * @package Orphaned_Block_Cleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Tools submenu and handles scan/preview/cleanup actions.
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

		$notice          = '';
		$preview_data    = null;
		$preview_post_id = 0;
		$preview_block   = '';
		$preview_mode    = 'remove';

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
			} elseif ( 'clean' === $action && '' !== $block_name ) {
				$raw_post_ids = isset( $_POST['obc_post_ids'] ) && is_array( $_POST['obc_post_ids'] ) ? array_map( 'absint', $_POST['obc_post_ids'] ) : array();
				$raw_post_ids = array_filter( $raw_post_ids );

				if ( ! empty( $raw_post_ids ) ) {
					$summary = $this->cleaner->clean_posts( $raw_post_ids, $block_name, $mode );
					$notice  = sprintf(
						'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: 1: number of blocks updated, 2: number of posts updated */
								__( 'Cleaned %1$d block(s) across %2$d post(s). WordPress revisions were saved for rollback.', 'orphaned-block-cleaner' ),
								$summary['blocks_changed'],
								$summary['updated_posts']
							)
						)
					);
				}
			}
		}

		$scan = $this->scanner->scan();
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
				<div class="card" style="max-width: 100%; margin-bottom: 20px;">
					<h2>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: block name, 2: post ID */
								__( 'Dry-Run Preview: %1$s on Post #%2$d', 'orphaned-block-cleaner' ),
								$preview_block,
								$preview_post_id
							)
						);
						?>
					</h2>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of blocks that would be changed */
								__( 'Blocks affected: %d (no database changes made yet).', 'orphaned-block-cleaner' ),
								$preview_data['changed']
							)
						);
						?>
					</p>
					<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
						<div>
							<h3><?php esc_html_e( 'Before', 'orphaned-block-cleaner' ); ?></h3>
							<textarea readonly rows="10" style="width: 100%; font-family: monospace;"><?php echo esc_textarea( $preview_data['before'] ); ?></textarea>
						</div>
						<div>
							<h3><?php esc_html_e( 'After', 'orphaned-block-cleaner' ); ?></h3>
							<textarea readonly rows="10" style="width: 100%; font-family: monospace;"><?php echo esc_textarea( $preview_data['after'] ); ?></textarea>
						</div>
					</div>
				</div>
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
							<input type="hidden" name="obc_action" value="clean" />
							<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
							<input type="hidden" name="obc_mode" value="convert_html" />
							<?php foreach ( $post_ids as $pid ) : ?>
								<input type="hidden" name="obc_post_ids[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
							<?php endforeach; ?>
							<button type="submit" class="button button-primary">
								<?php esc_html_e( 'Convert All to Custom HTML', 'orphaned-block-cleaner' ); ?>
							</button>
						</form>

						<form method="post" style="display: inline-block;">
							<?php wp_nonce_field( 'obc_manage_blocks', 'obc_nonce' ); ?>
							<input type="hidden" name="obc_action" value="clean" />
							<input type="hidden" name="obc_block_name" value="<?php echo esc_attr( $block_group['block_name'] ); ?>" />
							<input type="hidden" name="obc_mode" value="remove" />
							<?php foreach ( $post_ids as $pid ) : ?>
								<input type="hidden" name="obc_post_ids[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
							<?php endforeach; ?>
							<button type="submit" class="button button-secondary">
								<?php esc_html_e( 'Remove All Occurrences', 'orphaned-block-cleaner' ); ?>
							</button>
						</form>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
