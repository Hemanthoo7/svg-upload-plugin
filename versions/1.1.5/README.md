=== Shipping Labels for DHL eCommerce APAC ===

Author: Algoleap Technologies Pvt Ltd
Contributors: dhlecommerceasia
Tags: shipping, ecommerce, woocommerce, labels, dhl-shipping, tracking, webhook
Requires at least: 6.0
Tested up to: 6.6
Stable tag: 1.1.5
Requires PHP: 7.4
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
WC requires at least: 3.0
WC tested up to: 9.1.0
WC HPOS Compatible: true
Integrate DHL eCommerce APAC shipping services with your WooCommerce store. Supports High-Performance Order Storage (HPOS) and automated tracking updates through Webhooks.

== Description ==

The **Shipping Labels for DHL eCommerce APAC** plugin, developed by **Algoleap Technologies Pvt Ltd**, automates your shipping workflow by connecting your WooCommerce store to DHL eCommerce APAC services — with full support for **WooCommerce HPOS** and now **automatic tracking status updates via Webhooks**.

### Key Features ###
- Generate and print shipping labels directly from WooCommerce admin.
- Automatically track shipments and update order status via Webhooks.
- Offer DHL shipping options at checkout.
- Calculate accurate shipping rates based on destination, weight, and dimensions.
- Supports WooCommerce HPOS (High-Performance Order Storage).
- Easy-to-use interface for generating and printing shipping labels.
- Seamless integration with WooCommerce checkout process.
- Detailed documentation and support available.

== New in Version 1.1.6 ==
- **Webhook Endpoint Added:** A REST API endpoint `/wp-json/dhl-apac/v1/tracking-webhook` is now created automatically when the plugin is activated.  
- **Automatic Shipment Tracking Updates:** DHL’s ELR system can send parcel status updates directly to this endpoint, updating the order’s Tracking Status column in real time.  
- **Dynamic Webhook Registration:** The webhook endpoint is automatically available on every customer’s WordPress site upon plugin installation — no manual setup required.  
- **Enhanced Logging:** Webhook payloads and responses are securely logged for debugging and traceability.  
- **Improved Order Overview:** Added new columns for **Shipment ID** and **Tracking Status** in the WooCommerce Orders page, updated dynamically via Webhook events.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/shipping-labels-dhl-ecommerce-apac`, or install via the WordPress plugin screen.
2. Activate it via **Plugins > Installed Plugins**.
3. Go to **WooCommerce → Settings → Shipping → DHL eCommerce APAC** to configure.

**Note:** Always back up your site (files and database) before updating the plugin.

== Configuration ==

1. Enter your **DHL eCommerce APAC API credentials** (Client ID and Client Secret).
2. Configure your default package dimensions and shipping preferences.
3. Enable **Webhook tracking updates** (enabled automatically by default).
4. Enable debug logging (optional) for troubleshooting.

== Usage ==

### Creating Shipping Labels
1. Go to **WooCommerce → Orders**.
2. Open any order and find the “DHL eCommerce APAC” meta box.
3. Enter shipping details and click **Generate Label**.
4. Download and print the label.

### Bulk Label Creation
1. Go to **WooCommerce → Orders**.
2. Select multiple orders.
3. Choose **Create DHL eCommerce APAC Labels** from the Bulk Actions dropdown.
4. Generate and download labels in bulk.

### Automatic Tracking Updates (New)
1. When the plugin is installed, a webhook endpoint is registered automatically.
2. DHL’s system (ELR) will send updates to this endpoint with real-time tracking events.
3. The **Tracking Status** column in WooCommerce Orders will update automatically (e.g., “Pickup Failed”, “Delivered”, etc.).
4. Merchants don’t need to manually sync or refresh — updates happen automatically.

## WooCommerce HPOS Compatibility ##

The plugin fully supports WooCommerce **High-Performance Order Storage (HPOS)**, ensuring seamless performance and data consistency.

## Privacy & Logging ##

The plugin logs webhook and API requests/responses for debugging purposes, which may include shipment IDs and order details. Logging is off by default and can be enabled under plugin settings. No data is sent to third parties without consent.

## Disclaimer ##

This plugin is an independent integration for DHL eCommerce APAC and is **not officially endorsed by DHL**, unless explicitly stated. The use of "DHL" refers solely to compatibility with DHL eCommerce APAC systems.

## Frequently Asked Questions ##

## Does this plugin support automatic tracking updates? ##
Yes. DHL’s ELR system sends shipment status updates to your site’s webhook endpoint, updating order statuses automatically.

## Do I need to manually set up the webhook? ##
No. The endpoint is automatically available after plugin activation (e.g., `https://your-site.com/wp-json/dhl-apac/v1/tracking-webhook`).

## What if DHL sends an invalid tracking update? ##
Invalid or incomplete updates are logged in WooCommerce → Status → Logs for review.

## Does this work with HPOS? ##
Yes, the plugin is fully compatible with HPOS.

## Support ##

For assistance, please visit the WordPress.org support forum for this plugin or contact our support team via plugins@wordpress.org.

## Changelog ##

1.1.5
Added: Automatic webhook endpoint for real-time tracking updates from DHL.
Added: Dynamic webhook registration during plugin activation.
Improved: Automatic update of "Status” in WooCommerce Orders.
Enhanced: Logging for webhook requests and responses.
Tested: WooCommerce 9.1.0 & WordPress 6.6

1.1.4
Fixed: Replaced all error_log() calls with him_dhl_bulk_order_log_msg() for consistent logging during bulk label creation.
Improved: Bulk label API requests and responses are now fully logged with request payloads, response codes, and errors for better traceability.
Fixed: Ensured successful API responses save all relevant meta data only after proper delivery confirmation.
Enhanced: Logging now provides detailed tracking of both success and failure cases in WooCommerce → Status → Logs.
Improved: Shipment return address fallback logic fully validated to prevent invalid shipping data being sent to DHL API.

1.1.3
Fixed: Shipper address handling during bulk label creation – ensures the correct shipper address is always applied, preventing DHL API validation errors.  
Improved: Logging system for bulk label creation now matches single-label logging for better traceability.
Fixed: Missing error details in bulk label generation logs. 

1.1.2
Improved: Stability and minor bug fixes  
Enhanced: Compatibility with WooCommerce HPOS and latest WordPress/WooCommerce versions  
Added: Full support for bulk label generation with ZIP download  
Improved: Order metadata handling for both legacy and HPOS order tables  
Fixed: Session conflicts affecting label creation under HPOS  
Updated: Meta box rendering and data saving for HPOS architecture  
Refactored: Label generation logic to align with HPOS standards  
Enhanced: Admin UI consistency for both HPOS and non-HPOS environments  

**Note:** Please take a full site backup before updating to ensure rollback safety in case of conflicts or customization-specific issues.

1.1.1
Fix: Added messageSource parameter in API requests

1.1.0
Fix: Adjusted weight calculations based on weight unit

1.0.9
Fix: Made company name field non-mandatory

1.0.8
Fix: Limited package description to 50 characters

1.0.7
Fix: Copied shipping details from billing details when only billing is provided  
Fix: Ensured shipping details are correctly populated during shipment creation

1.0.6
Fix: Resolved conflict with Sequential Order Numbers plugin

1.0.5
New: Added support for Cash on Delivery (COD) changes

1.0.4
Fix: Corrected Address Line 1 mapping in API data

1.0.3
Fix: Populated Remark field with Package Description  
Fix: Updated tracking URL in live plugin

1.0.2
Fix: Addressed minor CSS issues

1.0.1
New: Implemented shipper address change request  
New: Added error logging for label creation  
Fix: Resolved minor CSS issues

1.0.0
Initial release of the plugin  
Supports DHL eCommerce APAC services

**Note:** Before updating the plugin, we strongly recommend backing up your site (files and database) to avoid data loss in case of compatibility issues.
