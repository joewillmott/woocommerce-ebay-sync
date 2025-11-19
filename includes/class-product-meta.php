<?php
/**
 * Product Meta Class.
 *
 * Handles adding meta boxes to WooCommerce products for eBay Item ID.
 *
 * @package eBay_Dropship_Sync
 */

namespace Ebay_Dropship_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Product_Meta
 */
class Product_Meta {

	/**
	 * Instance of this class.
	 *
	 * @var Product_Meta
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @return Product_Meta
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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Add meta box to product edit page.
	 */
	public function add_meta_box() {
		add_meta_box(
			'ebay_ds_meta_box',
			__( 'eBay Sync Settings', 'ebay-dropship-sync' ),
			array( $this, 'render_meta_box' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render meta box content.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'ebay_ds_save_meta_box', 'ebay_ds_meta_box_nonce' );

		$item_id = ebay_ds_get_item_id( $post->ID );
		$ebay_url = $item_id ? ebay_ds_get_ebay_url( $item_id ) : '';

		?>
		<p>
			<label for="ebay_item_id">
				<strong><?php esc_html_e( 'eBay Item ID', 'ebay-dropship-sync' ); ?></strong>
			</label>
		</p>
		<p>
			<input 
				type="text" 
				id="ebay_item_id" 
				name="ebay_item_id" 
				value="<?php echo esc_attr( $item_id ); ?>" 
				class="regular-text"
				placeholder="<?php esc_attr_e( 'e.g., 123456789', 'ebay-dropship-sync' ); ?>"
			>
		</p>
		<p class="description">
			<?php esc_html_e( 'Enter the eBay Item ID to sync this product with an eBay listing. The product will be automatically updated with price and stock from eBay.', 'ebay-dropship-sync' ); ?>
		</p>
		<?php if ( $item_id && $ebay_url ) : ?>
			<p>
				<a href="<?php echo esc_url( $ebay_url ); ?>" target="_blank" class="button button-small">
					<?php esc_html_e( 'View on eBay', 'ebay-dropship-sync' ); ?>
				</a>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save meta box data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta_box( $post_id, $post ) {
		// Check if this is an autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check post type.
		if ( 'product' !== $post->post_type ) {
			return;
		}

		// Check nonce.
		if ( ! isset( $_POST['ebay_ds_meta_box_nonce'] ) || 
			 ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ebay_ds_meta_box_nonce'] ) ), 'ebay_ds_save_meta_box' ) ) {
			return;
		}

		// Check user permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save eBay Item ID.
		if ( isset( $_POST['ebay_item_id'] ) ) {
			$item_id = sanitize_text_field( wp_unslash( $_POST['ebay_item_id'] ) );
			
			if ( empty( $item_id ) ) {
				// Remove meta if empty.
				delete_post_meta( $post_id, '_ebay_item_id' );
			} elseif ( ebay_ds_validate_item_id( $item_id ) ) {
				ebay_ds_save_item_id( $post_id, $item_id );
			}
		}
	}
}

