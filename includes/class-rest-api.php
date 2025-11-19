<?php
/**
 * REST API Class.
 *
 * Handles custom REST API endpoints for Chrome extension integration.
 *
 * @package eBay_Dropship_Sync
 */

namespace Ebay_Dropship_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class REST_API
 */
class REST_API {

	/**
	 * Instance of this class.
	 *
	 * @var REST_API
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @return REST_API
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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			'v1/dropship',
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import_product' ),
				'permission_callback' => array( $this, 'check_permissions' ),
				'args'                => array(
					'item_id'     => array(
						'required' => true,
						'type'     => 'string',
						'validate_callback' => 'ebay_ds_validate_item_id',
					),
					'title'       => array(
						'required' => true,
						'type'     => 'string',
					),
					'description' => array(
						'required' => true,
						'type'     => 'string',
					),
					'price'       => array(
						'required' => true,
						'type'     => 'number',
					),
					'stock'       => array(
						'required' => false,
						'type'     => 'integer',
						'default'  => 1,
					),
					'images'      => array(
						'required' => false,
						'type'     => 'array',
						'default'  => array(),
					),
				),
			)
		);
	}

	/**
	 * Check API permissions.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function check_permissions( $request ) {
		$api_key = $request->get_header( 'X-API-Key' );
		
		if ( empty( $api_key ) ) {
			return new \WP_Error(
				'rest_forbidden',
				'API key is required',
				array( 'status' => 401 )
			);
		}

		$stored_key = get_option( 'ebay_ds_api_key' );
		
		if ( empty( $stored_key ) || $api_key !== $stored_key ) {
			return new \WP_Error(
				'rest_forbidden',
				'Invalid API key',
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Import product from Chrome extension.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_product( $request ) {
		$item_id     = sanitize_text_field( $request->get_param( 'item_id' ) );
		$title       = sanitize_text_field( $request->get_param( 'title' ) );
		$description = wp_kses_post( $request->get_param( 'description' ) );
		$price       = floatval( $request->get_param( 'price' ) );
		$stock       = intval( $request->get_param( 'stock' ) );
		$images      = $request->get_param( 'images' );

		// Validate item ID.
		if ( ! ebay_ds_validate_item_id( $item_id ) ) {
			return new \WP_Error(
				'invalid_item_id',
				'Invalid eBay Item ID',
				array( 'status' => 400 )
			);
		}

		// Check if product with this eBay Item ID already exists.
		$existing_product = $this->find_product_by_item_id( $item_id );
		if ( $existing_product ) {
			return new \WP_Error(
				'product_exists',
				'Product with this eBay Item ID already exists',
				array( 'status' => 409 )
			);
		}

		// Create WooCommerce product.
		$product = new \WC_Product_Simple();
		$product->set_name( $title );
		$product->set_description( $description );
		$product->set_short_description( '' );

		// Set price with markup.
		$markup = floatval( get_option( 'ebay_ds_price_markup', 3.0 ) );
		$woo_price = $price * $markup;
		$product->set_regular_price( $woo_price );
		$product->set_price( $woo_price );

		// Set stock.
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock );
		$product->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );

		// Set status.
		$default_status = get_option( 'ebay_ds_default_status', 'draft' );
		$product->set_status( $default_status );

		// Save product.
		$product_id = $product->save();

		if ( ! $product_id ) {
			return new \WP_Error(
				'product_creation_failed',
				'Failed to create product',
				array( 'status' => 500 )
			);
		}

		// Save eBay Item ID.
		ebay_ds_save_item_id( $product_id, $item_id );

		// Handle images.
		if ( ! empty( $images ) && is_array( $images ) ) {
			$this->import_images( $product_id, $images );
		}

		ebay_ds_log(
			sprintf( 'Product imported: %s (ID: %d)', $title, $product_id ),
			'info',
			array(
				'product_id' => $product_id,
				'item_id'    => $item_id,
			)
		);

		return new \WP_REST_Response(
			array(
				'success'    => true,
				'product_id' => $product_id,
				'message'    => 'Product imported successfully',
			),
			201
		);
	}

	/**
	 * Find product by eBay Item ID.
	 *
	 * @param string $item_id eBay Item ID.
	 * @return int|false Product ID or false if not found.
	 */
	private function find_product_by_item_id( $item_id ) {
		global $wpdb;

		$product_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id 
				FROM {$wpdb->postmeta} 
				WHERE meta_key = %s 
				AND meta_value = %s 
				LIMIT 1",
				'_ebay_item_id',
				$item_id
			)
		);

		return $product_id ? intval( $product_id ) : false;
	}

	/**
	 * Import images from URLs.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $image_urls Array of image URLs.
	 */
	private function import_images( $product_id, $image_urls ) {
		$featured_set = false;
		$gallery_ids = array();

		foreach ( $image_urls as $index => $image_url ) {
			$image_id = $this->download_image( $image_url, $product_id );
			
			if ( $image_id && ! is_wp_error( $image_id ) ) {
				if ( ! $featured_set ) {
					// Set first image as featured.
					set_post_thumbnail( $product_id, $image_id );
					$featured_set = true;
				} else {
					// Add to gallery.
					$gallery_ids[] = $image_id;
				}
			}
		}

		// Set product gallery.
		if ( ! empty( $gallery_ids ) ) {
			update_post_meta( $product_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
		}
	}

	/**
	 * Download image from URL and add to media library.
	 *
	 * @param string $url        Image URL.
	 * @param int    $product_id Product ID.
	 * @return int|WP_Error Attachment ID or WP_Error.
	 */
	private function download_image( $url, $product_id ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url );

		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$file_array = array(
			'name'     => basename( $url ),
			'tmp_name' => $tmp,
		);

		$id = media_handle_sideload( $file_array, $product_id );

		if ( is_wp_error( $id ) ) {
			@unlink( $tmp );
		}

		return $id;
	}
}

