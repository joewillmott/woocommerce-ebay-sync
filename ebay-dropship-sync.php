<?php
/**
 * Plugin Name: eBay Dropship Sync
 * Plugin URI: https://github.com/yourusername/woocommerce-ebay-sync
 * Description: Syncs WooCommerce products with eBay listings, automatically updating prices and stock status.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://yourwebsite.com
 * Text Domain: ebay-dropship-sync
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 *
 * @package eBay_Dropship_Sync
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'EBAY_DS_VERSION', '1.0.0' );
define( 'EBAY_DS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EBAY_DS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'EBAY_DS_PLUGIN_FILE', __FILE__ );

/**
 * Check if WooCommerce is active.
 */
function ebay_ds_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'ebay_ds_woocommerce_missing_notice' );
		return false;
	}
	return true;
}

/**
 * Display notice if WooCommerce is not active.
 */
function ebay_ds_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p><?php esc_html_e( 'eBay Dropship Sync requires WooCommerce to be installed and active.', 'ebay-dropship-sync' ); ?></p>
	</div>
	<?php
}

/**
 * Initialize the plugin.
 */
function ebay_ds_init() {
	if ( ! ebay_ds_check_woocommerce() ) {
		return;
	}

	// Load plugin files.
	require_once EBAY_DS_PLUGIN_DIR . 'includes/class-ebay-scraper.php';
	require_once EBAY_DS_PLUGIN_DIR . 'includes/class-product-sync.php';
	require_once EBAY_DS_PLUGIN_DIR . 'includes/class-rest-api.php';
	require_once EBAY_DS_PLUGIN_DIR . 'includes/class-admin-settings.php';
	require_once EBAY_DS_PLUGIN_DIR . 'includes/class-product-meta.php';
	require_once EBAY_DS_PLUGIN_DIR . 'includes/functions.php';

	// Initialize classes.
	Ebay_Dropship_Sync\Admin_Settings::get_instance();
	Ebay_Dropship_Sync\REST_API::get_instance();
	Ebay_Dropship_Sync\Product_Sync::get_instance();
	Ebay_Dropship_Sync\Product_Meta::get_instance();
}
add_action( 'plugins_loaded', 'ebay_ds_init' );

/**
 * Activation hook.
 */
function ebay_ds_activate() {
	if ( ! ebay_ds_check_woocommerce() ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die( esc_html__( 'eBay Dropship Sync requires WooCommerce to be installed and active.', 'ebay-dropship-sync' ) );
	}

	// Schedule the cron job.
	if ( ! wp_next_scheduled( 'ebay_ds_hourly_sync' ) ) {
		wp_schedule_event( time(), 'hourly', 'ebay_ds_hourly_sync' );
	}

	// Set default options.
	$default_options = array(
		'api_key'           => wp_generate_password( 32, false ),
		'price_markup'      => 3.0,
		'default_status'    => 'draft',
	);
	
	foreach ( $default_options as $key => $value ) {
		if ( get_option( 'ebay_ds_' . $key ) === false ) {
			add_option( 'ebay_ds_' . $key, $value );
		}
	}
}
register_activation_hook( __FILE__, 'ebay_ds_activate' );

/**
 * Deactivation hook.
 */
function ebay_ds_deactivate() {
	// Clear scheduled cron job.
	$timestamp = wp_next_scheduled( 'ebay_ds_hourly_sync' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'ebay_ds_hourly_sync' );
	}
}
register_deactivation_hook( __FILE__, 'ebay_ds_deactivate' );

