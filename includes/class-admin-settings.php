<?php
/**
 * Admin Settings Class.
 *
 * Handles admin settings page for the plugin.
 *
 * @package eBay_Dropship_Sync
 */

namespace Ebay_Dropship_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Settings
 */
class Admin_Settings {

	/**
	 * Instance of this class.
	 *
	 * @var Admin_Settings
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @return Admin_Settings
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Add admin menu.
	 */
	public function add_admin_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'eBay Dropship Sync', 'ebay-dropship-sync' ),
			__( 'eBay Sync', 'ebay-dropship-sync' ),
			'manage_woocommerce',
			'ebay-dropship-sync',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting( 'ebay_ds_settings', 'ebay_ds_api_key' );
		register_setting( 'ebay_ds_settings', 'ebay_ds_price_markup' );
		register_setting( 'ebay_ds_settings', 'ebay_ds_default_status' );

		add_settings_section(
			'ebay_ds_api_section',
			__( 'API Settings', 'ebay-dropship-sync' ),
			array( $this, 'render_api_section' ),
			'ebay-dropship-sync'
		);

		add_settings_field(
			'ebay_ds_api_key',
			__( 'API Key', 'ebay-dropship-sync' ),
			array( $this, 'render_api_key_field' ),
			'ebay-dropship-sync',
			'ebay_ds_api_section'
		);

		add_settings_section(
			'ebay_ds_product_section',
			__( 'Product Settings', 'ebay-dropship-sync' ),
			array( $this, 'render_product_section' ),
			'ebay-dropship-sync'
		);

		add_settings_field(
			'ebay_ds_price_markup',
			__( 'Price Markup', 'ebay-dropship-sync' ),
			array( $this, 'render_markup_field' ),
			'ebay-dropship-sync',
			'ebay_ds_product_section'
		);

		add_settings_field(
			'ebay_ds_default_status',
			__( 'Default Product Status', 'ebay-dropship-sync' ),
			array( $this, 'render_status_field' ),
			'ebay-dropship-sync',
			'ebay_ds_product_section'
		);
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'woocommerce_page_ebay-dropship-sync' !== $hook ) {
			return;
		}

		wp_enqueue_script( 'jquery' );
		wp_add_inline_script(
			'jquery',
			"
			jQuery(document).ready(function($) {
				$('#ebay-ds-generate-key').on('click', function(e) {
					e.preventDefault();
					var newKey = Math.random().toString(36).substring(2, 15) + Math.random().toString(36).substring(2, 15) + Math.random().toString(36).substring(2, 15) + Math.random().toString(36).substring(2, 15);
					$('#ebay_ds_api_key').val(newKey);
				});

				$('#ebay-ds-manual-sync').on('click', function(e) {
					e.preventDefault();
					var button = $(this);
					button.prop('disabled', true).text('Syncing...');
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'ebay_ds_manual_sync',
							nonce: '" . wp_create_nonce( 'ebay_ds_manual_sync' ) . "'
						},
						success: function(response) {
							if (response.success) {
								alert('Sync completed successfully!');
							} else {
								alert('Sync failed: ' + (response.data.message || 'Unknown error'));
							}
						},
						error: function() {
							alert('Sync failed: Network error');
						},
						complete: function() {
							button.prop('disabled', false).text('Run Manual Sync Now');
							location.reload();
						}
					});
				});

				$('#ebay-ds-clear-logs').on('click', function(e) {
					e.preventDefault();
					if (confirm('Are you sure you want to clear all logs?')) {
						$.ajax({
							url: ajaxurl,
							type: 'POST',
							data: {
								action: 'ebay_ds_clear_logs',
								nonce: '" . wp_create_nonce( 'ebay_ds_clear_logs' ) . "'
							},
							success: function() {
								location.reload();
							}
						});
					}
				});
			});
			"
		);
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ebay-dropship-sync' ) );
		}

		// Handle form submission.
		if ( isset( $_POST['submit'] ) && check_admin_referer( 'ebay_ds_settings' ) ) {
			// Settings are saved via register_settings.
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'ebay-dropship-sync' ) . '</p></div>';
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'ebay_ds_settings' );
				do_settings_sections( 'ebay-dropship-sync' );
				submit_button();
				?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Sync Management', 'ebay-dropship-sync' ); ?></h2>
			<p>
				<button type="button" id="ebay-ds-manual-sync" class="button button-secondary">
					<?php esc_html_e( 'Run Manual Sync Now', 'ebay-dropship-sync' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'Manually trigger a sync of all products with eBay listings.', 'ebay-dropship-sync' ); ?>
				</span>
			</p>

			<p>
				<?php
				$next_sync = wp_next_scheduled( 'ebay_ds_hourly_sync' );
				if ( $next_sync ) {
					printf(
						/* translators: %s: Next sync time */
						esc_html__( 'Next automatic sync: %s', 'ebay-dropship-sync' ),
						esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_sync ) )
					);
				}
				?>
			</p>

			<hr>

			<h2><?php esc_html_e( 'Sync Logs', 'ebay-dropship-sync' ); ?></h2>
			<p>
				<button type="button" id="ebay-ds-clear-logs" class="button button-secondary">
					<?php esc_html_e( 'Clear Logs', 'ebay-dropship-sync' ); ?>
				</button>
			</p>

			<?php $this->render_logs_table(); ?>
		</div>
		<?php
	}

	/**
	 * Render API section.
	 */
	public function render_api_section() {
		echo '<p>' . esc_html__( 'Configure API settings for Chrome extension integration.', 'ebay-dropship-sync' ) . '</p>';
	}

	/**
	 * Render API key field.
	 */
	public function render_api_key_field() {
		$api_key = get_option( 'ebay_ds_api_key', '' );
		$api_url = rest_url( 'v1/dropship/import' );
		?>
		<input type="text" id="ebay_ds_api_key" name="ebay_ds_api_key" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" readonly>
		<button type="button" id="ebay-ds-generate-key" class="button"><?php esc_html_e( 'Generate New Key', 'ebay-dropship-sync' ); ?></button>
		<p class="description">
			<?php esc_html_e( 'API endpoint URL:', 'ebay-dropship-sync' ); ?>
			<code><?php echo esc_url( $api_url ); ?></code>
		</p>
		<p class="description">
			<?php esc_html_e( 'Include this key in the X-API-Key header when making requests from the Chrome extension.', 'ebay-dropship-sync' ); ?>
		</p>
		<?php
	}

	/**
	 * Render product section.
	 */
	public function render_product_section() {
		echo '<p>' . esc_html__( 'Configure default product settings.', 'ebay-dropship-sync' ) . '</p>';
	}

	/**
	 * Render markup field.
	 */
	public function render_markup_field() {
		$markup = get_option( 'ebay_ds_price_markup', 3.0 );
		?>
		<input type="number" name="ebay_ds_price_markup" value="<?php echo esc_attr( $markup ); ?>" step="0.1" min="1" class="small-text">
		<p class="description">
			<?php esc_html_e( 'Multiplier for eBay prices. For example, 3.0 means a £10 eBay item will be listed at £30.', 'ebay-dropship-sync' ); ?>
		</p>
		<?php
	}

	/**
	 * Render status field.
	 */
	public function render_status_field() {
		$status = get_option( 'ebay_ds_default_status', 'draft' );
		?>
		<select name="ebay_ds_default_status">
			<option value="draft" <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'ebay-dropship-sync' ); ?></option>
			<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Pending Review', 'ebay-dropship-sync' ); ?></option>
			<option value="publish" <?php selected( $status, 'publish' ); ?>><?php esc_html_e( 'Published', 'ebay-dropship-sync' ); ?></option>
		</select>
		<p class="description">
			<?php esc_html_e( 'Default status for newly imported products.', 'ebay-dropship-sync' ); ?>
		</p>
		<?php
	}

	/**
	 * Render logs table.
	 */
	private function render_logs_table() {
		$logs = ebay_ds_get_logs( 50 );
		
		if ( empty( $logs ) ) {
			echo '<p>' . esc_html__( 'No logs available.', 'ebay-dropship-sync' ) . '</p>';
			return;
		}

		?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width: 150px;"><?php esc_html_e( 'Time', 'ebay-dropship-sync' ); ?></th>
					<th style="width: 100px;"><?php esc_html_e( 'Level', 'ebay-dropship-sync' ); ?></th>
					<th><?php esc_html_e( 'Message', 'ebay-dropship-sync' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $logs as $log ) : ?>
					<tr>
						<td><?php echo esc_html( $log['timestamp'] ); ?></td>
						<td>
							<span class="dashicons dashicons-<?php echo esc_attr( $this->get_log_icon( $log['level'] ) ); ?>"></span>
							<?php echo esc_html( ucfirst( $log['level'] ) ); ?>
						</td>
						<td><?php echo esc_html( $log['message'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Get icon for log level.
	 *
	 * @param string $level Log level.
	 * @return string Dashicon name.
	 */
	private function get_log_icon( $level ) {
		switch ( $level ) {
			case 'error':
				return 'warning';
			case 'warning':
				return 'flag';
			default:
				return 'yes-alt';
		}
	}
}

// Add AJAX handler for clearing logs.
add_action( 'wp_ajax_ebay_ds_clear_logs', function() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions' ) );
	}

	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ebay_ds_clear_logs' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid nonce' ) );
	}

	ebay_ds_clear_logs();
	wp_send_json_success();
} );

