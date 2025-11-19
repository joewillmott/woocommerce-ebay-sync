<?php
/**
 * eBay Scraper Class.
 *
 * Handles scraping of eBay listing pages to extract product data.
 *
 * @package eBay_Dropship_Sync
 */

namespace Ebay_Dropship_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Ebay_Scraper
 */
class Ebay_Scraper {

	/**
	 * Scrape eBay listing page for product data.
	 *
	 * @param string $item_id eBay Item ID.
	 * @param string $domain  eBay domain (default: ebay.co.uk).
	 * @return array|WP_Error Product data array or WP_Error on failure.
	 */
	public function scrape_listing( $item_id, $domain = 'ebay.co.uk' ) {
		$url = ebay_ds_get_ebay_url( $item_id, $domain );

		// Log the URL being requested for debugging.
		ebay_ds_log(
			sprintf( 'Attempting to fetch eBay listing: %s', $url ),
			'info',
			array( 'item_id' => $item_id, 'url' => $url )
		);

		// Fetch the page content with better headers to mimic a real browser.
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 30,
				'redirection' => 5,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
				'sslverify'   => true,
				'headers'     => array(
					'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
					'Accept-Language' => 'en-GB,en;q=0.9',
					'Accept-Encoding' => 'gzip, deflate, br',
					'Connection'      => 'keep-alive',
					'Upgrade-Insecure-Requests' => '1',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$error_message = $response->get_error_message();
			ebay_ds_log(
				sprintf( 'Failed to fetch eBay listing %s: %s', $url, $error_message ),
				'error',
				array( 'item_id' => $item_id, 'url' => $url, 'error' => $error_message )
			);
			return new \WP_Error( 'fetch_error', sprintf( 'Failed to fetch eBay listing: %s', $error_message ) );
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$final_url = wp_remote_retrieve_header( $response, 'location' ) ?: $url;
		
		if ( $status_code !== 200 ) {
			$error_message = sprintf( 'HTTP %d: Unable to fetch eBay listing at %s', $status_code, $url );
			if ( $final_url !== $url ) {
				$error_message .= sprintf( ' (redirected to: %s)', $final_url );
			}
			
			ebay_ds_log(
				$error_message,
				'error',
				array( 'item_id' => $item_id, 'url' => $url, 'status_code' => $status_code, 'final_url' => $final_url )
			);
			
			return new \WP_Error( 'http_error', $error_message );
		}

		$body = wp_remote_retrieve_body( $response );

		// Parse the HTML.
		$dom = new \DOMDocument();
		libxml_use_internal_errors( true );
		$loaded = @$dom->loadHTML( mb_convert_encoding( $body, 'HTML-ENTITIES', 'UTF-8' ) );
		libxml_clear_errors();

		if ( ! $loaded ) {
			return new \WP_Error( 'parse_error', 'Failed to parse eBay listing page' );
		}

		$xpath = new \DOMXPath( $dom );

		// Extract data.
		$data = array(
			'item_id'  => $item_id,
			'price'    => $this->extract_price( $xpath ),
			'stock'    => $this->extract_stock( $xpath ),
			'available' => $this->check_availability( $xpath ),
		);

		// Validate that we got essential data.
		if ( empty( $data['price'] ) ) {
			return new \WP_Error( 'data_error', 'Could not extract price from eBay listing' );
		}

		return $data;
	}

	/**
	 * Extract price from eBay listing.
	 *
	 * @param DOMXPath $xpath XPath object.
	 * @return float|false Price or false if not found.
	 */
	private function extract_price( $xpath ) {
		// Try multiple selectors for price.
		$price_selectors = array(
			"//span[@id='prcIsum']",
			"//span[@class='notranslate']",
			"//span[contains(@class, 'price')]",
			"//*[@itemprop='price']",
		);

		foreach ( $price_selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( $nodes && $nodes->length > 0 ) {
				$price_text = trim( $nodes->item( 0 )->textContent );
				$price = $this->parse_price( $price_text );
				if ( $price !== false ) {
					return $price;
				}
			}
		}

		// Try to find price in JSON-LD structured data.
		$json_ld_nodes = $xpath->query( "//script[@type='application/ld+json']" );
		if ( $json_ld_nodes ) {
			foreach ( $json_ld_nodes as $node ) {
				$json = json_decode( $node->textContent, true );
				if ( $json && isset( $json['offers']['price'] ) ) {
					return floatval( $json['offers']['price'] );
				}
			}
		}

		return false;
	}

	/**
	 * Parse price string to float.
	 *
	 * @param string $price_text Price text.
	 * @return float|false Parsed price or false.
	 */
	private function parse_price( $price_text ) {
		// Remove currency symbols and whitespace.
		$price_text = preg_replace( '/[£$€,\s]/', '', $price_text );
		
		// Extract numeric value.
		if ( preg_match( '/(\d+\.?\d*)/', $price_text, $matches ) ) {
			return floatval( $matches[1] );
		}

		return false;
	}

	/**
	 * Extract stock quantity from eBay listing.
	 *
	 * @param DOMXPath $xpath XPath object.
	 * @return int|false Stock quantity or false if not found.
	 */
	private function extract_stock( $xpath ) {
		// Try to find quantity available.
		$quantity_selectors = array(
			"//span[contains(text(), 'available')]",
			"//span[contains(text(), 'quantity')]",
			"//*[@id='qtySubTxt']",
		);

		foreach ( $quantity_selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( $nodes && $nodes->length > 0 ) {
				$text = trim( $nodes->item( 0 )->textContent );
				if ( preg_match( '/(\d+)/', $text, $matches ) ) {
					return intval( $matches[1] );
				}
			}
		}

		// Default to 1 if we can't determine (many eBay listings don't show exact quantity).
		return 1;
	}

	/**
	 * Check if item is available.
	 *
	 * @param DOMXPath $xpath XPath object.
	 * @return bool True if available, false otherwise.
	 */
	private function check_availability( $xpath ) {
		// Check for "sold" or "ended" indicators.
		$sold_selectors = array(
			"//span[contains(text(), 'Sold')]",
			"//span[contains(text(), 'Ended')]",
			"//*[@id='viTabs_0_is']",
		);

		foreach ( $sold_selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( $nodes && $nodes->length > 0 ) {
				$text = strtolower( trim( $nodes->item( 0 )->textContent ) );
				if ( strpos( $text, 'sold' ) !== false || strpos( $text, 'ended' ) !== false ) {
					return false;
				}
			}
		}

		// Check for "Buy It Now" or "Add to cart" buttons.
		$buy_selectors = array(
			"//a[contains(@id, 'isCartBtn')]",
			"//a[contains(text(), 'Buy It Now')]",
			"//button[contains(@id, 'binBtn')]",
		);

		foreach ( $buy_selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( $nodes && $nodes->length > 0 ) {
				return true;
			}
		}

		// Default to available if we can't determine.
		return true;
	}
}

