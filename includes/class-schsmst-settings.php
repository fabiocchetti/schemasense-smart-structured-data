<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SCHSMST_Settings {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
	}

	public function add_settings_page() {
		add_options_page(
			__( 'SchemaSense Settings', 'schemasense-smart-structured-data' ),
			__( 'SchemaSense', 'schemasense-smart-structured-data' ),
			'manage_options',
			'schsmst-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'schsmst_settings_group',
			'schsmst_enable_collapsible',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => '0',
			)
		);
	}

	public function sanitize_checkbox( $value ) {
		return ( '1' === $value || 1 === $value ) ? '1' : '0';
	}

	public function enqueue_admin_scripts( $hook ) {
		if ( 'settings_page_schsmst-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'schsmst-admin',
			SCHSMST_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			SCHSMST_VERSION
		);

		wp_enqueue_script(
			'schsmst-admin',
			SCHSMST_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			SCHSMST_VERSION,
			true
		);

		wp_localize_script(
			'schsmst-admin',
			'schsmstAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'schsmst_batch_scan' ),
				'strings' => array(
					'processing'   => __( 'Processing...', 'schemasense-smart-structured-data' ),
					'complete'     => __( 'Scan complete!', 'schemasense-smart-structured-data' ),
					'error'        => __( 'An error occurred. Please try again.', 'schemasense-smart-structured-data' ),
					'confirmScan'  => __( 'This will scan all published posts and pages. This may take a while. Continue?', 'schemasense-smart-structured-data' ),
				),
			)
		);
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$is_processing = get_option( 'schsmst_batch_processing', false );
		$batch_offset  = get_option( 'schsmst_batch_offset', 0 );
		$batch_total   = get_option( 'schsmst_batch_total', 0 );

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'schsmst_settings_group' );
				do_settings_sections( 'schsmst_settings_group' );
				?>

				<table class="form-table">
					<tr>
						<th scope="row">
							<?php esc_html_e( 'Enable Collapsible Q&A Rendering', 'schemasense-smart-structured-data' ); ?>
						</th>
						<td>
							<label>
								<input
									type="checkbox"
									id="schsmst_enable_collapsible"
									name="schsmst_enable_collapsible"
									value="1"
									<?php checked( '1', get_option( 'schsmst_enable_collapsible', '0' ) ); ?>
								/>
								<?php esc_html_e( 'Enable collapsible Q&A interface', 'schemasense-smart-structured-data' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Adds expand/collapse functionality to Q&A pairs on posts with FAQ schema.', 'schemasense-smart-structured-data' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Retroactive Processing', 'schemasense-smart-structured-data' ); ?></h2>
			<p class="description">
			<?php esc_html_e( 'Scan existing published content to generate FAQ schema. Posts are automatically processed on save. Pages must be scanned manually.', 'schemasense-smart-structured-data' ); ?>
		</p>
		<p class="description" style="color: #d63638; font-weight: 600;">
			⚠️ <?php esc_html_e( 'Important: When you update FAQ content on PAGES, you must manually re-scan pages to update the schema. Posts update automatically on save.', 'schemasense-smart-structured-data' ); ?>
		</p>

		<div id="schsmst-batch-scan-section">
			<p>
				<button
					type="button"
					id="schsmst-scan-posts"
					class="button button-primary"
					data-post-type="post"
					<?php disabled( $is_processing ); ?>
				>
					<?php esc_html_e( 'Scan All Posts', 'schemasense-smart-structured-data' ); ?>
				</button>
				
				<button
					type="button"
					id="schsmst-scan-pages"
					class="button button-primary"
					data-post-type="page"
					<?php disabled( $is_processing ); ?>
				>
					<?php esc_html_e( 'Scan All Pages', 'schemasense-smart-structured-data' ); ?>
				</button>
			</p>

			<div id="schsmst-progress-container" style="<?php echo $is_processing ? '' : 'display:none;'; ?>">
				<div class="schsmst-progress-bar">
					<div id="schsmst-progress-fill" style="width: <?php echo $batch_total > 0 ? esc_attr( ( ( $batch_offset / $batch_total ) * 100 ) ) : 0; ?>%;"></div>
				</div>
				<p id="schsmst-progress-text"></p>
			</div>

			<div id="schsmst-scan-complete" style="display:none;">
				<p class="schsmst-success">
					<?php esc_html_e( '✓ Scan completed successfully!', 'schemasense-smart-structured-data' ); ?>
				</p>
			</div>
		</div>

		<hr />

		<h2><?php esc_html_e( 'How It Works', 'schemasense-smart-structured-data' ); ?></h2>
		<div class="schsmst-info-section">
			<p><?php esc_html_e( 'Posts are automatically scanned when saved. Pages require manual scanning using the button above.', 'schemasense-smart-structured-data' ); ?></p>
					<strong><?php esc_html_e( 'FAQ Section Detection', 'schemasense-smart-structured-data' ); ?></strong><br>
					<?php esc_html_e( 'Finds headings like "FAQ" or "Common Questions" and converts all heading+paragraph pairs in that section into Q&A schema.', 'schemasense-smart-structured-data' ); ?>
				</p>

				<p>
					<strong><?php esc_html_e( 'Q/A Format', 'schemasense-smart-structured-data' ); ?></strong><br>
					<?php esc_html_e( 'Detects lines starting with "Q:" followed by "A:" as question-answer pairs.', 'schemasense-smart-structured-data' ); ?>
				</p>

				<p>
					<strong><?php esc_html_e( 'Smart Exclusions', 'schemasense-smart-structured-data' ); ?></strong><br>
					<?php esc_html_e( 'Won\'t generate schema if FAQ schema already exists, or if Elementor, Yoast, or other FAQ plugins are detected.', 'schemasense-smart-structured-data' ); ?>
				</p>
			</div>
		</div>
		<?php
	}
}
