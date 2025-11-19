<?php
/**
 * Helper functions for eBay Dropship Sync.
 *
 * @package eBay_Dropship_Sync
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get eBay Item ID from product meta.
 *
 * @param int $product_id Product ID.
 * @return string|false eBay Item ID or false if not found.
 */
function ebay_ds_get_item_id( $product_id ) {
	return get_post_meta( $product_id, '_ebay_item_id', true );
}

/**
 * Save eBay Item ID to product meta.
 *
 * @param int    $product_id Product ID.
 * @param string $item_id    eBay Item ID.
 * @return bool|int Meta ID on success, false on failure.
 */
function ebay_ds_save_item_id( $product_id, $item_id ) {
	return update_post_meta( $product_id, '_ebay_item_id', sanitize_text_field( $item_id ) );
}

/**
 * Get all products with eBay Item ID.
 *
 * @return array Array of product IDs.
 */
function ebay_ds_get_synced_products() {
	global $wpdb;

	$product_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT post_id 
			FROM {$wpdb->postmeta} 
			WHERE meta_key = %s 
			AND meta_value != ''",
			'_ebay_item_id'
		)
	);

	return array_map( 'intval', $product_ids );
}

/**
 * Log sync activity.
 *
 * @param string $message Log message.
 * @param string $level   Log level (info, warning, error).
 * @param array  $context Additional context data.
 */
function ebay_ds_log( $message, $level = 'info', $context = array() ) {
	$log_entry = array(
		'timestamp' => current_time( 'mysql' ),
		'level'     => $level,
		'message'   => $message,
		'context'   => $context,
	);

	$logs = get_option( 'ebay_ds_sync_logs', array() );
	$logs[] = $log_entry;

	// Keep only the last 100 log entries.
	if ( count( $logs ) > 100 ) {
		$logs = array_slice( $logs, -100 );
	}

	update_option( 'ebay_ds_sync_logs', $logs );
}

/**
 * Get sync logs.
 *
 * @param int $limit Number of logs to retrieve.
 * @return array Array of log entries.
 */
function ebay_ds_get_logs( $limit = 50 ) {
	$logs = get_option( 'ebay_ds_sync_logs', array() );
	return array_slice( array_reverse( $logs ), 0, $limit );
}

/**
 * Clear sync logs.
 */
function ebay_ds_clear_logs() {
	delete_option( 'ebay_ds_sync_logs' );
}

/**
 * Get eBay URL from Item ID.
 *
 * @param string $item_id eBay Item ID.
 * @param string $domain  eBay domain (default: ebay.co.uk).
 * @return string eBay listing URL.
 */
function ebay_ds_get_ebay_url( $item_id, $domain = 'ebay.co.uk' ) {
	return esc_url( "https://www.{$domain}/itm/{$item_id}" );
}

/**
 * Validate eBay Item ID format.
 *
 * @param string $item_id eBay Item ID.
 * @return bool True if valid, false otherwise.
 */
function ebay_ds_validate_item_id( $item_id ) {
	// eBay Item IDs are typically numeric strings.
	return ! empty( $item_id ) && is_numeric( $item_id );
}

