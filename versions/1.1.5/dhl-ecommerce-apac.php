<?php
/**
 * Plugin Name: DHL eCommerce APAC
 * Plugin URI: https://example.com/dhl-ecommerce-apac
 * Description: DHL eCommerce APAC integration for DHL eCommerce Malaysia.
 * Author: DHL APAC
 * Author URI: https://example.com
 * Version: 1.1.5
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 3.0
 * WC tested up to: 9.0.0
 * WC HPOS Compatible: true
 * Text Domain: dhl-ecommerce-apac
 * Domain Path: /languages
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * @package DHL_Ecommerce_APAC
 */

// Exit if accessed directly.
defined('ABSPATH') || exit;

// Define plugin constants.
define('DHL_APAC_PLUGIN_FILE', __FILE__);
define('DHL_APAC_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('DHL_APAC_PLUGIN_URL', plugin_dir_url(__FILE__));

// Autoload or include the main plugin class if not already loaded.
if (!class_exists('DHL_APAC')) {
    require_once DHL_APAC_PLUGIN_PATH . 'includes/class-dhl-apac.php';
}

// ✅ Load the webhook handler
add_action('rest_api_init', function () {
    require_once plugin_dir_path(__FILE__) . 'includes/inc/class-dhl-apac-webhook-rest.php';
    new DHL_APAC_Webhook_REST();
});

/**
 * Initialize DHL_APAC plugin singleton.
 *
 * @return DHL_APAC
 */
function DHL_APAC() {
    return DHL_APAC::instance();
}

// Start the plugin.
DHL_APAC();
