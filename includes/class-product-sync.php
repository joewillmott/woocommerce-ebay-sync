<?php
/**
 * Product Sync Class.
 *
 * Handles syncing WooCommerce products with eBay listings.
 *
 * @package eBay_Dropship_Sync
 */

namespace Ebay_Dropship_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Product_Sync
 */
class Product_Sync {

	/**
	 * Instance of this class.
	 *
	 * @var Product_Sync
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @return Product_Sync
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
		// Hook into WP-Cron.
		add_action( 'ebay_ds_hourly_sync', array( $this, 'sync_all_products' ) );

		// Allow manual sync via admin action.
		add_action( 'wp_ajax_ebay_ds_manual_sync', array( $this, 'manual_sync' ) );
	}

	/**
	 * Sync all products with eBay listings.
	 */
	public function sync_all_products() {
		ebay_ds_log( 'Starting scheduled sync of all products', 'info' );

		$product_ids = ebay_ds_get_synced_products();
		$total = count( $product_ids );
		$synced = 0;
		$errors = 0;

		if ( empty( $product_ids ) ) {
			ebay_ds_log( 'No products found with eBay Item ID', 'info' );
			return;
		}

		foreach ( $product_ids as $product_id ) {
			$result = $this->sync_product( $product_id );
			
			if ( is_wp_error( $result ) ) {
				$errors++;
				ebay_ds_log(
					sprintf( 'Failed to sync product %d: %s', $product_id, $result->get_error_message() ),
					'error',
					array( 'product_id' => $product_id )
				);
			} else {
				$synced++;
			}
		}

		ebay_ds_log(
			sprintf( 'Sync completed: %d/%d products synced, %d errors', $synced, $total, $errors ),
			$errors > 0 ? 'warning' : 'info',
			array(
				'total'   => $total,
				'synced'  => $synced,
				'errors'  => $errors,
			)
		);
	}

	/**
	 * Sync a single product with eBay.
	 *
	 * @param int $product_id Product ID.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function sync_product( $product_id ) {
		$item_id = ebay_ds_get_item_id( $product_id );
		
		// Log the item ID being used for debugging.
		ebay_ds_log(
			sprintf( 'Syncing product %d with eBay Item ID: %s', $product_id, $item_id ? $item_id : '(none)' ),
			'info',
			array( 'product_id' => $product_id, 'item_id' => $item_id )
		);
		
		if ( ! $item_id || ! ebay_ds_validate_item_id( $item_id ) ) {
			$error = new \WP_Error( 'invalid_item_id', sprintf( 'Invalid or missing eBay Item ID: %s', $item_id ? $item_id : '(empty)' ) );
			ebay_ds_log(
				sprintf( 'Invalid eBay Item ID for product %d: %s', $product_id, $item_id ? $item_id : '(empty)' ),
				'error',
				array( 'product_id' => $product_id, 'item_id' => $item_id )
			);
			return $error;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', 'Product not found' );
		}

		// Scrape eBay listing.
		$scraper = new Ebay_Scraper();
		$ebay_data = $scraper->scrape_listing( $item_id );

		if ( is_wp_error( $ebay_data ) ) {
			ebay_ds_log(
				sprintf( 'Failed to scrape eBay listing for product %d: %s', $product_id, $ebay_data->get_error_message() ),
				'error',
				array(
					'product_id' => $product_id,
					'item_id'    => $item_id,
					'error_code' => $ebay_data->get_error_code(),
					'error_message' => $ebay_data->get_error_message(),
				)
			);
			return $ebay_data;
		}

		// Update product with eBay data.
		return $this->update_product( $product, $ebay_data );
	}

	/**
	 * Update WooCommerce product with eBay data.
	 *
	 * @param WC_Product $product   WooCommerce product object.
	 * @param array      $ebay_data eBay product data.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function update_product( $product, $ebay_data ) {
		$markup = floatval( get_option( 'ebay_ds_price_markup', 3.0 ) );
		$new_price = floatval( $ebay_data['price'] ) * $markup;

		// Update price.
		$product->set_regular_price( $new_price );
		$product->set_price( $new_price );

		// Update stock status and quantity.
		if ( isset( $ebay_data['available'] ) && ! $ebay_data['available'] ) {
			// Item is sold or ended.
			$product->set_stock_status( 'outofstock' );
			$product->set_stock_quantity( 0 );
		} elseif ( isset( $ebay_data['stock'] ) ) {
			$stock_quantity = intval( $ebay_data['stock'] );
			$product->set_stock_quantity( $stock_quantity );
			
			if ( $stock_quantity > 0 ) {
				$product->set_stock_status( 'instock' );
			} else {
				$product->set_stock_status( 'outofstock' );
			}
		} else {
			// If we can't determine stock, assume in stock.
			$product->set_stock_status( 'instock' );
		}

		// Save product.
		$saved = $product->save();

		if ( ! $saved ) {
			return new \WP_Error( 'save_failed', 'Failed to save product updates' );
		}

		ebay_ds_log(
			sprintf( 'Updated product %d: Price £%.2f, Stock: %s', $product->get_id(), $new_price, $product->get_stock_status() ),
			'info',
			array(
				'product_id' => $product->get_id(),
				'ebay_price' => $ebay_data['price'],
				'woo_price'  => $new_price,
				'stock'      => $product->get_stock_quantity(),
			)
		);

		return true;
	}

	/**
	 * Manual sync handler (AJAX).
	 */
	public function manual_sync() {
		// Check permissions.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions' ) );
		}

		// Check nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ebay_ds_manual_sync' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ) );
		}

		$this->sync_all_products();

		wp_send_json_success( array( 'message' => 'Sync completed' ) );
	}
}

