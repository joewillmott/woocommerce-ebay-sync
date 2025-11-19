# eBay Dropship Sync

A WordPress plugin that automatically syncs WooCommerce products with eBay listings, keeping prices and stock status up to date.

## Features

- **Automatic Sync**: Hourly WP-Cron job checks all synced products and updates prices and stock from eBay listings
- **eBay Scraping**: Scrapes eBay listing pages to extract current price and stock information
- **Price Markup**: Configurable markup multiplier for automatic price calculation
- **REST API**: Secure API endpoint for Chrome extension integration (coming soon)
- **Admin Dashboard**: Settings page to manage API keys, markup rules, and view sync logs
- **Product Meta**: Stores eBay Item ID in hidden product meta field for tracking

## Installation

1. Upload the plugin files to `/wp-content/plugins/ebay-dropship-sync/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Ensure WooCommerce is installed and active
4. Navigate to **WooCommerce > eBay Sync** to configure settings

## Configuration

### API Settings

- **API Key**: Generated automatically on activation. Use this key in the Chrome extension (X-API-Key header)
- **API Endpoint**: `/wp-json/v1/dropship/import` (for Chrome extension integration)

### Product Settings

- **Price Markup**: Multiplier for eBay prices (e.g., 3.0 = £10 eBay item becomes £30)
- **Default Product Status**: Status for newly imported products (Draft, Pending, or Published)

## Usage

### Setting Up Products for Sync

To sync a WooCommerce product with an eBay listing, you need to add the eBay Item ID to the product:

1. Edit a WooCommerce product
2. Add the eBay Item ID to the custom meta field `_ebay_item_id`
3. The hourly sync job will automatically check and update this product

*Note: When the Chrome extension is available, products will be automatically imported with the eBay Item ID already set.*

### Manual Sync

You can trigger a manual sync from the admin settings page:
- Navigate to **WooCommerce > eBay Sync**
- Click **"Run Manual Sync Now"**

### Viewing Sync Logs

Sync logs are displayed on the admin settings page, showing:
- Timestamp of each sync operation
- Log level (info, warning, error)
- Detailed messages about sync activities

## Technical Details

### WP-Cron Schedule

The plugin schedules an hourly cron job (`ebay_ds_hourly_sync`) that:
1. Finds all products with `_ebay_item_id` meta field
2. Scrapes each eBay listing page
3. Updates product price (with markup) and stock status

### eBay Scraping

The scraper extracts:
- Current price from the listing page
- Stock quantity (if available)
- Availability status (sold/ended detection)

### Product Meta

- `_ebay_item_id`: Stores the eBay Item ID (hidden meta field)

### REST API

**Endpoint**: `POST /wp-json/v1/dropship/import`

**Headers**:
- `X-API-Key`: Your API key from settings

**Body** (JSON):
```json
{
  "item_id": "123456789",
  "title": "Product Title",
  "description": "<p>Product description HTML</p>",
  "price": 29.99,
  "stock": 5,
  "images": ["https://example.com/image1.jpg", "https://example.com/image2.jpg"]
}
```

## Requirements

- WordPress 5.8+
- PHP 7.4+
- WooCommerce 5.0+
- Active internet connection for eBay scraping

## Future Enhancements

- Chrome extension for one-click product import
- eBay Browse API integration (more reliable than scraping)
- Email notifications for sync errors
- Bulk product import/export
- Custom sync schedules per product

## Support

For issues or feature requests, please open an issue on GitHub.

## License

GPL v2 or later
