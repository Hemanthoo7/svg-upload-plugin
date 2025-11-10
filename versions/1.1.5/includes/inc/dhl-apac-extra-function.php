<?php
// Public helpers for DHL APAC plugin
// NOTE: Keep functions minimal and reusable across admin and REST contexts.

if (!function_exists('dhl_apac_log')) {
	/**
	 * Write a message to WooCommerce logger under dhl-apac channel.
	 *
	 * @param string $message
	 * @param array $context
	 * @return void
	 */
	function dhl_apac_log($message, $context = array())
	{
		if (function_exists('wc_get_logger')) {
			$logger = wc_get_logger();
			$logger->info($message, array('source' => 'dhl-apac') + (array)$context);
		}
	}
}

if (!function_exists('dhl_apac_get_logs_dir')) {
	/**
	 * Get (and ensure) uploads/dhl-logs directory
	 * @return string absolute path
	 */
	function dhl_apac_get_logs_dir()
	{
		$upload_dir = wp_get_upload_dir();
		$base = trailingslashit($upload_dir['basedir']) . 'dhl-logs';
		if (!file_exists($base)) {
			wp_mkdir_p($base);
		}
		return $base;
	}
}

if (!function_exists('dhl_apac_write_file_log')) {
	/**
	 * Append a JSON log line to daily file
	 * @param array $entry
	 * @return void
	 */
	function dhl_apac_write_file_log($entry)
	{
		$dir = dhl_apac_get_logs_dir();
		$filename = 'dhl-webhook-' . gmdate('Y-m-d') . '.log';
		$path = trailingslashit($dir) . $filename;
		$entry['ts'] = gmdate('c');
		$line = wp_json_encode($entry, JSON_UNESCAPED_SLASHES);
		if (is_string($line)) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen
			$fh = @fopen($path, 'ab');
			if ($fh) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fwrite
				fwrite($fh, $line . "\n");
				fclose($fh);
			}
		}
	}
}

if (!function_exists('dhl_apac_ensure_logs_table')) {
	/**
	 * Create webhook logs table if missing.
	 * @return void
	 */
	function dhl_apac_ensure_logs_table()
	{
		global $wpdb;
		$table = $wpdb->prefix . 'dhl_webhook_logs';
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event VARCHAR(32) NOT NULL,
			shipment_id VARCHAR(64) NULL,
			order_id BIGINT NULL,
			event_code VARCHAR(10) NULL,
			status_text VARCHAR(255) NULL,
			request_json LONGTEXT NULL,
			response_json LONGTEXT NULL,
			error_code VARCHAR(64) NULL,
			error_message VARCHAR(255) NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_shipment (shipment_id),
			KEY idx_order (order_id)
		) {$charset_collate};";
		dbDelta($sql);
	}
}

if (!function_exists('dhl_apac_ensure_status_map_table')) {
	/**
	 * Create status mapping table if missing.
	 * @return void
	 */
	function dhl_apac_ensure_status_map_table()
	{
		global $wpdb;
		$table = $wpdb->prefix . 'dhl_apac_status_map';
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			lookup_id INT NULL,
			vendor_code VARCHAR(10) NOT NULL,
			description VARCHAR(255) NOT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_vendor_code (vendor_code)
		) {$charset_collate};";
		dbDelta($sql);
	}
}

if (!function_exists('dhl_apac_status_map_upsert')) {
	/**
	 * Upsert a single mapping row.
	 * @param string $code
	 * @param string $desc
	 * @param int|null $lookupId
	 * @return void
	 */
	function dhl_apac_status_map_upsert($code, $desc, $lookupId = null)
	{
		global $wpdb;
		dhl_apac_ensure_status_map_table();
		$table = $wpdb->prefix . 'dhl_apac_status_map';
		$code = strtoupper(trim((string)$code));
		$desc = trim((string)$desc);
		if ($code === '' || $desc === '') {
			return;
		}
		$existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE vendor_code=%s", $code));
		$data = array(
			'lookup_id' => !is_null($lookupId) ? intval($lookupId) : null,
			'description' => $desc,
			'is_active' => 1,
		);
		if ($existing) {
			$wpdb->update($table, $data, array('vendor_code' => $code));
		} else {
			$wpdb->insert($table, array_merge($data, array('vendor_code' => $code)));
		}
		// Bust cache used by human status lookup
		delete_transient('dhl_apac_status_map_cache');
	}
}

if (!function_exists('dhl_apac_load_status_mapping')) {
	/**
	 * Load mapping from DB table or option, cached.
	 * @return array code => description
	 */
	function dhl_apac_load_status_mapping()
	{
		$cached = get_transient('dhl_apac_status_map_cache');
		if (is_array($cached)) {
			return $cached;
		}
		global $wpdb;
		$map = array();
		$table = $wpdb->prefix . 'dhl_apac_status_map';
		$has = $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=%s AND table_name=%s",
			DB_NAME,
			$table
		));
		if (intval($has) > 0) {
			$rows = $wpdb->get_results("SELECT vendor_code, description FROM {$table} WHERE is_active=1", ARRAY_A);
			if (is_array($rows)) {
				foreach ($rows as $row) {
					$code = strtoupper(trim((string)$row['vendor_code']));
					if ($code !== '') {
						$map[$code] = (string)$row['description'];
					}
				}
			}
		}
		if (empty($map)) {
			$opt = get_option('dhl_apac_status_mapping', array());
			if (is_array($opt)) {
				foreach ($opt as $code => $desc) {
					$code = strtoupper(trim((string)$code));
					if ($code !== '') {
						$map[$code] = (string)$desc;
					}
				}
			}
		}
		set_transient('dhl_apac_status_map_cache', $map, HOUR_IN_SECONDS);
		return $map;
	}
}

if (!function_exists('dhl_apac_db_log_webhook')) {
	/**
	 * Insert a webhook log row.
	 * @param array $data
	 * @return void
	 */
	function dhl_apac_db_log_webhook($data)
	{
		global $wpdb;
		dhl_apac_ensure_logs_table();
		$table = $wpdb->prefix . 'dhl_webhook_logs';
		$wpdb->insert($table, array(
			'event' => isset($data['event']) ? sanitize_text_field($data['event']) : 'unknown',
			'shipment_id' => isset($data['shipment_id']) ? sanitize_text_field($data['shipment_id']) : null,
			'order_id' => isset($data['order_id']) ? absint($data['order_id']) : null,
			'event_code' => isset($data['event_code']) ? sanitize_text_field($data['event_code']) : null,
			'status_text' => isset($data['status_text']) ? sanitize_text_field($data['status_text']) : null,
			'request_json' => isset($data['request_json']) ? $data['request_json'] : null,
			'response_json' => isset($data['response_json']) ? $data['response_json'] : null,
			'error_code' => isset($data['error_code']) ? sanitize_text_field($data['error_code']) : null,
			'error_message' => isset($data['error_message']) ? sanitize_text_field($data['error_message']) : null,
		));
	}
}
if (!function_exists('dhl_apac_get_webhook_secret')) {
	/**
	 * Get or initialize webhook secret used for signature verification.
	 *
	 * @return string
	 */
	function dhl_apac_get_webhook_secret()
	{
		$secret = get_option('dhl_apac_webhook_secret');
		if (!is_string($secret) || $secret === '') {
			$secret = wp_generate_password(32, false, false);
			update_option('dhl_apac_webhook_secret', $secret, false);
		}
		return $secret;
	}
}

if (!function_exists('dhl_apac_get_webhook_endpoint_url')) {
	/**
	 * Compute the public webhook endpoint URL.
	 *
	 * @return string
	 */
	function dhl_apac_get_webhook_endpoint_url()
	{
		// Use WP REST URL helper to build the namespaced route.
		return rest_url('dhl-apac/v1/webhook');
	}
}

if (!function_exists('dhl_apac_validate_webhook_payload')) {
	/**
	 * Basic validation against expected MQ spec fields.
	 *
	 * @param array $body
	 * @return array [is_valid => bool, errors => array]
	 */
	function dhl_apac_validate_webhook_payload($body)
	{
		$errors = array();
		if (!is_array($body)) {
			$errors[] = 'Invalid JSON body';
			return array('is_valid' => false, 'errors' => $errors);
		}

		$shipmentId = isset($body['shipment']['shipmentId']) ? sanitize_text_field($body['shipment']['shipmentId']) : '';
		$events     = isset($body['events']) && is_array($body['events']) ? $body['events'] : array();

		if ($shipmentId === '') {
			$errors[] = 'Missing shipment.shipmentId';
		}
		if (empty($events)) {
			$errors[] = 'Missing events array';
		} else {
			$first = $events[0];
			$code = isset($first['vendorPrimaryEventCode']) ? sanitize_text_field($first['vendorPrimaryEventCode']) : '';
			if ($code === '') {
				$errors[] = 'Missing events[0].vendorPrimaryEventCode';
			}
		}

		return array('is_valid' => empty($errors), 'errors' => $errors);
	}
}

if (!function_exists('dhl_apac_default_status_mapping')) {
	/**
	 * Built-in fallback map for VendorPrimaryEventCode -> Human status
	 * @return array
	 */
	function dhl_apac_default_status_mapping()
	{
		return array(
			'PU' => 'Picked up',
			'IT' => 'In transit',
			'CC' => 'Customs clearance',
			'OFD' => 'Out for delivery',
			'DLV' => 'Delivered',
			'EXC' => 'Exception',
			'RTS' => 'Return to shipper',
		);
	}
}

/**
 * Extra Functions
 *
 * @package Algoleap Technologies DHL Ecommerce APAC
 * @since   1.0
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * 
 */

/**
 * Exit if accessed directly.
 */
if (!defined('ABSPATH')) {exit;}

/**
 * Truncate text to 30 characters safely.
 *
 * @param string|null $value
 * @return string|null
 */
if (!function_exists('truncate_field')) {
    function truncate_field($value) {
        if (empty($value)) {
            return null;
        }
        $value = trim($value);
        return (strlen($value) > 30) ? substr($value, 0, 30) : $value;
    }
}

/**
 * Check DHL client Auth API Data
 *
 * @return string Response message
 */
if (!function_exists('DHL_APAC_Check_Client_Auth_APi')) {
    function DHL_APAC_Check_Client_Auth_APi($client_id, $client_secret_passworrd)
    {
        $current_user_id = get_current_user_id();
        $headers = ['Content-Type' => 'application/json'];
        $args = [
            'headers' => $headers,
            'timeout' => 60,
            'sslverify' => false, // Set to true in production
        ];

        $response = wp_remote_get('https://api.dhlecommerce.dhl.com/rest/v1/OAuth/AccessToken?clientId=' . urlencode($client_id) . '&password=' . urlencode($client_secret_passworrd) . '&returnFormat=json', $args);
        
        if (is_wp_error($response)) {
            error_log("DHL_APAC: Auth API Error: " . $response->get_error_message());
            return '<p class="unsuccessfull" style="color: red;">Authentication failed: ' . esc_html($response->get_error_message()) . '</p>';
        }

        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);

        if (empty($response_data)) {
            error_log("DHL_APAC: Auth API - Empty or invalid response");
            return '<p class="unsuccessfull" style="color: red;">Authentication failed: Empty or invalid response</p>';
        }

        $response_status = $response_data['accessTokenResponse']['responseStatus']['code'] ?? '';
        $response_token = $response_data['accessTokenResponse']['token'] ?? '';

        if (!empty($response_token)) {
            update_user_meta($current_user_id, 'dhlecommerce_auth_api_token', $response_token);
        }

        if ($response_status == '100000') {
            return '<p class="successfull" style="color: green;">Connected Successfully</p>';
        } elseif ($response_status == '100099') {
            return '<p class="unsuccessfull" style="color: red;">Input parameter(s) does not match any client.</p>';
        } else {
            return '<p class="unsuccessfull" style="color: red;">ClientId or password cannot be blank or null.</p>';
        }
    }
}

/**
 * Check DHL client Auth API Data
 *
 * @return string Response message
 */
if (!function_exists('him_dhl_bulk_order_log_msg')) {
    function him_dhl_bulk_order_log_msg($msg) {
        try {
            $dhl_debug = 'yes';
            static $logger = null;
            
            if (!$logger) {
                $logger = new DHL_APAC_Order_Page_CreateLog($dhl_debug);
            }

            $logger->write($msg);

        } catch (Exception $e) {
            // silently fail
        }
    }
}

/**
 * Extra Function File Call.
 *
 * @return Check Get Pickup-account Shipper address ( new client changes - 16/5/2023 )
 */
function him_get_shipper_address_require_changes() {
    global $wpdb;

    $pickupIDarray = array();

    $current_user_id = get_current_user_id();

    $dhl_pickup_account = get_user_meta($current_user_id, 'dhl_pickup_account', true);

    return $dhl_pickup_account;
}

/**
 * Check Testing Connection via AJAX
 */
add_action('wp_ajax_him_check_dhl_auth_client_api', 'him_check_dhl_auth_client_api');
if (!function_exists('him_check_dhl_auth_client_api')) {
    function him_check_dhl_auth_client_api()
    {
        $response = ['status' => false];

        if (!is_admin()) {
            error_log("DHL_APAC: Auth API check - Not an admin user");
            echo wp_json_encode($response);
            wp_die();
        }

        $dhl_client_id = sanitize_text_field($_POST['dhl_client_id'] ?? '');
        $dhl_secret_client_id = sanitize_text_field($_POST['dhl_secret_client_id'] ?? '');

        if (empty($dhl_client_id) || empty($dhl_secret_client_id)) {
            error_log("DHL_APAC: Auth API check - Missing client ID or secret");
            $response['him_auth_response'] = '<p class="unsuccessfull" style="color: red;">Client ID or secret cannot be blank.</p>';
            echo wp_json_encode($response);
            wp_die();
        }

        $response_list = DHL_APAC_Check_Client_Auth_APi($dhl_client_id, $dhl_secret_client_id);
        $response = [
            'him_auth_response' => $response_list,
            'dhl_client_id' => $dhl_client_id,
            'dhl_secret_client_id' => $dhl_secret_client_id,
            'status' => true,
        ];

        echo wp_json_encode($response);
        wp_die();
    }
}

/**
 * Extra Function File Call.
 *
 * @param int $him_dhl_all_shippingorder_id Order ID
 * @return array DHL_APAC return shipping address details
 */
if (!function_exists('dhl_apac_multipleorder_shipping_details_return')) {
    function dhl_apac_multipleorder_shipping_details_return($him_dhl_all_shippingorder_id)
    {
        $Him_shipping_data_return = [];

        // Sanitize input as integer
        $him_dhl_order_page_id = absint($him_dhl_all_shippingorder_id);
        $order = wc_get_order($him_dhl_order_page_id);

        if ($order instanceof WC_Order) {

            $Him_shipping_data_return['get_shipping_company']  = truncate_field(sanitize_text_field($order->get_shipping_company()));
            $Him_shipping_data_return['get_shipping_name']     = truncate_field(sanitize_text_field(trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name())));
            $Him_shipping_data_return['get_shipping_city']     = truncate_field(sanitize_text_field($order->get_shipping_city()));

            // Get full name of the state
            $state_code = sanitize_text_field($order->get_shipping_state());
            $full_state_name = get_full_state_name($state_code);
            $Him_shipping_data_return['get_shipping_state']    = truncate_field(sanitize_text_field($full_state_name));

            $Him_shipping_data_return['get_shipping_country']  = sanitize_text_field($order->get_shipping_country());
            $Him_shipping_data_return['get_shipping_postcode'] = sanitize_text_field($order->get_shipping_postcode());
            $Him_shipping_data_return['get_billing_phone']     = sanitize_text_field($order->get_billing_phone());
            $Him_shipping_data_return['get_billing_email']     = sanitize_email($order->get_billing_email());

            $Him_shipping_data_return['get_shipping_address']  = truncate_field(sanitize_text_field($order->get_shipping_address_1()));
            $Him_shipping_data_return['get_shipping_address2'] = truncate_field(sanitize_text_field($order->get_shipping_address_2()));

            $Him_shipping_data_return['get_billing_company']   = truncate_field(sanitize_text_field($order->get_billing_company()));
            $Him_shipping_data_return['get_billing_name']      = truncate_field(sanitize_text_field(trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name())));
            $Him_shipping_data_return['get_billing_city']      = truncate_field(sanitize_text_field($order->get_billing_city()));
            $Him_shipping_data_return['get_billing_state']     = truncate_field(sanitize_text_field(get_full_state_name($order->get_billing_state())));
            $Him_shipping_data_return['get_billing_country']   = sanitize_text_field($order->get_billing_country());
            $Him_shipping_data_return['get_billing_postcode']  = sanitize_text_field($order->get_billing_postcode());
            $Him_shipping_data_return['get_billing_address']   = truncate_field(sanitize_text_field($order->get_billing_address_1()));
            $Him_shipping_data_return['get_billing_address2']  = truncate_field(sanitize_text_field($order->get_billing_address_2()));
        }

        return $Him_shipping_data_return;
    }
}

/**
 * Function to convert state code to full state name
 *
 * @param string $state_code State code abbreviation
 * @return string Full state name or original code if not found
 */
function get_full_state_name($state_code)
{
    $state_code = strtoupper(sanitize_text_field($state_code)); // Normalize input

    $state_mappings = [
        'JHR' => 'Johor',
        'KDH' => 'Kedah',
        'KTN' => 'Kelantan',
        'MLK' => 'Melaka',
        'NSN' => 'Negeri Sembilan',
        'PHG' => 'Pahang',
        'PNG' => 'Penang',
        'PRK' => 'Perak',
        'PLS' => 'Perlis',
        'SBH' => 'Sabah',
        'SWK' => 'Sarawak',
        'SGR' => 'Selangor',
        'TRG' => 'Terengganu',
        'KUL' => 'Kuala Lumpur',
        'PJY' => 'Putrajaya',
        'LBN' => 'Labuan',
        // Add more state mappings as needed
    ];

    return $state_mappings[$state_code] ?? $state_code;
}

/**
 * Generate a DHL shipping label for a single order in bulk action
 *
 * @param int $order_id The order ID
 * @return bool True on success, false on failure
 */
if (!function_exists('dhl_apac_create_multipleorder_bulk_lable')) {
    function dhl_apac_create_multipleorder_bulk_lable($order_id)
    {
        $order_id = absint($order_id);
        $order = wc_get_order($order_id);
        if (!$order) {
            him_dhl_bulk_order_log_msg("DHL_APAC: Invalid Order ID {$order_id}");
            return false;
        }

        $current_user_id = get_current_user_id();

        // Get pickup and soldTo accounts
        $dhl_pickup_account = sanitize_text_field(get_user_meta($current_user_id, 'dhl_pickup_account', true));
        $him_pickup_account_field = sanitize_text_field(get_post_meta($dhl_pickup_account, '_him_pickup_account_field', true));
        $dhl_soldto_account = sanitize_text_field(get_user_meta($current_user_id, 'dhl_soldto_account', true));
        $accessToken = sanitize_text_field(get_user_meta($current_user_id, 'dhlecommerce_auth_api_token', true));

        if (empty($accessToken) || empty($him_pickup_account_field)) {
            him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - Missing token or pickup account.");
            return false;
        }

        $product_names = [];
        $product_ids = [];
        foreach ($order->get_items() as $item) {
            $product_names[] = sanitize_text_field($item->get_name());
            $product_ids[] = absint($item->get_product_id());
        }
        if (empty($product_names)) {
            him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - No items in order.");
            return false;
        }

        // Calculate total weight
        $weights = [];
        foreach ($product_ids as $product_id) {
            $weight = get_post_meta($product_id, '_weight', true);
            if ($weight !== '') {
                $weights[] = floatval($weight);
            }
        }
        $weight_unit = get_option('woocommerce_weight_unit');
        $shipping_weight = array_sum($weights);
        if ($weight_unit === 'kg') {
            $shipping_weight *= 1000;
        }
        if ($shipping_weight <= 0) {
            him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - Invalid shipping weight.");
            return false;
        }

        $package_description = substr(implode(' ', $product_names), 0, 50);

        // Shipper address
        $pickup_id = him_get_shipper_address_require_changes();
        $shipper_data = [
            'company_name' => sanitize_text_field(get_the_title($pickup_id)),
            'buyer_name'   => sanitize_text_field(get_post_meta($pickup_id, '_him_pickup_your_name_field', true)),
            'address_line_one' => sanitize_text_field(get_post_meta($pickup_id, '_him_address_one_field', true)),
            'address_line_two' => sanitize_text_field(get_post_meta($pickup_id, '_him_address_two_field', true)),
            'address_line_three' => sanitize_text_field(get_post_meta($pickup_id, '_him_address_three_field', true)),
            'city' => sanitize_text_field(get_post_meta($pickup_id, '_him_city_field', true)),
            'state' => sanitize_text_field(get_post_meta($pickup_id, '_him_state_field', true)),
            'country' => sanitize_text_field(get_user_meta($current_user_id, 'dhl_country', true)),
            'postcode' => sanitize_text_field(get_post_meta($pickup_id, '_him_postcode_field', true)),
            'phone' => sanitize_text_field(get_post_meta($pickup_id, '_him_phone_field', true)),
            'email' => sanitize_email(get_post_meta($pickup_id, '_him_email_field', true)),
        ];

        // Truncate shipper fields
        $truncate_fields = ['company_name', 'buyer_name', 'address_line_one', 'address_line_two', 'address_line_three', 'city', 'state'];
        foreach ($truncate_fields as $field) {
            if (isset($shipper_data[$field])) {
                $shipper_data[$field] = truncate_field($shipper_data[$field]);
            }
        }

        if (empty($shipper_data['company_name']) || empty($shipper_data['city'])) {
            him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - Missing required shipper fields.");
            return false;
        }

        // COD check
        $payment_method = $order->get_payment_method();
        $cod_settings = get_option('woocommerce_cod_settings');
        $cod_value = ($cod_settings['enabled'] === 'yes' && $payment_method === 'cod') ? floatval($order->get_total()) : null;

        $shipping_data = dhl_apac_multipleorder_shipping_details_return($order_id);
        $consignee_name = !empty(trim($shipping_data['get_shipping_name'])) ? $shipping_data['get_shipping_name'] : $shipping_data['get_billing_name'];

        // Return address (fixed: use shipping/billing data instead of undefined $order_data)
        $return_address = [
            'company_name' => truncate_field($shipping_data['get_billing_company'] ?: $shipping_data['get_shipping_company']),
            'buyer_name' => truncate_field($shipping_data['get_billing_name']),
            'address_one' => truncate_field($shipping_data['get_billing_address']),
            'address_two' => truncate_field($shipping_data['get_billing_address2']),
            'address_three' => null,
            'city' => truncate_field($shipping_data['get_billing_city']),
            'state' => truncate_field(get_full_state_name($shipping_data['get_billing_state'])),
            'country' => $shipping_data['get_billing_country'],
            'postcode' => $shipping_data['get_billing_postcode'],
            'phone' => $shipping_data['get_billing_phone'],
            'email' => $shipping_data['get_billing_email'],
        ];

        $needs_fallback = (
            empty($return_address['buyer_name']) || strlen($return_address['buyer_name']) < 2 ||
            empty($return_address['address_one']) ||
            empty($return_address['city']) || strlen($return_address['city']) < 2 ||
            empty($return_address['state']) || strlen($return_address['state']) < 2 ||
            empty($return_address['postcode']) || strlen($return_address['postcode']) < 3
        );

        if ($needs_fallback) {
            $return_address = [
                'company_name' => $shipper_data['company_name'],
                'buyer_name' => $shipper_data['buyer_name'],
                'address_one' => $shipper_data['address_line_one'],
                'address_two' => $shipper_data['address_line_two'],
                'address_three' => $shipper_data['address_line_three'],
                'city' => $shipper_data['city'],
                'state' => $shipper_data['state'],
                'country' => $shipper_data['country'] === 'malaysia' ? 'MY' : $shipper_data['country'],
                'postcode' => $shipper_data['postcode'],
                'phone' => $shipper_data['phone'],
                'email' => $shipper_data['email'],
            ];
        }

        // Shipment details
        $dhl_prefix = get_user_meta($current_user_id, 'dhl_prefix', true);
        $shipment_id = $dhl_prefix . $order_id;
        $return_mode = '01';
        $product_code = get_user_meta($current_user_id, 'dhl_product_code', true);
        $currency = get_option('woocommerce_currency');
        $remark = $package_description;
        $label_template = get_user_meta($current_user_id, 'dhl_lable_template', true);
        $label_format = get_user_meta($current_user_id, 'dhl_lable_format', true);

        // Skip if label exists
        $existing_label = $order->get_meta('him_dhl_shipping_lable_mps_content', true);
        if (!empty($existing_label) && is_array($existing_label)) {
            him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - Label already exists, skipping API call.");
            return true;
        }

        // Prepare API request
        $headers = ['Content-Type' => 'application/json'];
        $message_date_time = (new \DateTime('NOW'))->format('c');

        $post_array = [
            'labelRequest' => [
                'hdr' => [
                    'messageType' => 'LABEL',
                    'messageDateTime' => $message_date_time,
                    'accessToken' => $accessToken,
                    'messageVersion' => '1.4',
                    'messageLanguage' => 'en',
                    'messageSource' => 'WC',
                ],
                'bd' => [
                    'inlineLabelReturn' => 'Y',
                    'customerAccountId' => null,
                    'pickupAccountId' => $him_pickup_account_field,
                    'soldToAccountId' => $dhl_soldto_account,
                    'handoverMethod' => 1,
                    'pickupDateTime' => null,
                    'pickupAddress' => [
                        'companyName' => $shipper_data['company_name'],
                        'name' => $shipper_data['buyer_name'],
                        'address1' => $shipper_data['address_line_one'] ?: null,
                        'address2' => $shipper_data['address_line_two'] ?: null,
                        'address3' => $shipper_data['address_line_three'] ?: null,
                        'city' => $shipper_data['city'],
                        'state' => $shipper_data['state'],
                        'district' => null,
                        'country' => $shipper_data['country'] === 'malaysia' ? 'MY' : $shipper_data['country'],
                        'postCode' => $shipper_data['postcode'],
                        'phone' => $shipper_data['phone'],
                        'email' => $shipper_data['email'],
                    ],
                    'shipperAddress' => [
                        'companyName' => $shipper_data['company_name'],
                        'name' => $shipper_data['buyer_name'],
                        'address1' => $shipper_data['address_line_one'] ?: null,
                        'address2' => $shipper_data['address_line_two'] ?: null,
                        'address3' => $shipper_data['address_line_three'] ?: null,
                        'city' => $shipper_data['city'],
                        'state' => $shipper_data['state'],
                        'district' => null,
                        'country' => $shipper_data['country'] === 'malaysia' ? 'MY' : $shipper_data['country'],
                        'postCode' => $shipper_data['postcode'],
                        'phone' => $shipper_data['phone'],
                        'email' => $shipper_data['email'],
                    ],
                    'shipmentItems' => [
                        '0' => [
                            'consigneeAddress' => [
                                'companyName' => truncate_field($shipping_data['get_shipping_company'] ?: ($shipping_data['get_billing_company'] ?: null)),
                                'name' => truncate_field($consignee_name ?: null),
                                'address1' => truncate_field($shipping_data['get_shipping_address'] ?: ($shipping_data['get_billing_address'] ?: null)),
                                'address2' => truncate_field($shipping_data['get_shipping_address2'] ?: ($shipping_data['get_billing_address2'] ?: null)),
                                'address3' => null,
                                'city' => truncate_field($shipping_data['get_shipping_city'] ?: ($shipping_data['get_billing_city'] ?: null)),
                                'state' => truncate_field($shipping_data['get_shipping_state'] ?: ($shipping_data['get_billing_state'] ?: null)),
                                'district' => null,
                                'country' => $shipping_data['get_shipping_country'] ?: ($shipping_data['get_billing_country'] ?: null),
                                'postCode' => $shipping_data['get_shipping_postcode'] ?: ($shipping_data['get_billing_postcode'] ?: null),
                                'phone' => $shipping_data['get_billing_phone'] ?: null,
                                'email' => $shipping_data['get_billing_email'] ?: null,
                                'idNumber' => null,
                                'idType' => null,
                            ],
                            'returnAddress' => [
                                'companyName' => $return_address['company_name'],
                                'name' => $return_address['buyer_name'],
                                'address1' => $return_address['address_one'] ?: null,
                                'address2' => $return_address['address_two'] ?: null,
                                'address3' => $return_address['address_three'],
                                'city' => $return_address['city'],
                                'state' => $return_address['state'],
                                'district' => null,
                                'country' => $return_address['country'] === 'malaysia' ? 'MY' : $return_address['country'],
                                'postCode' => $return_address['postcode'],
                                'phone' => $return_address['phone'],
                                'email' => $return_address['email'],
                            ],
                            'shipmentID' => $shipment_id,
                            'returnMode' => $return_mode,
                            'deliveryConfirmationNo' => null,
                            'packageDesc' => trim($package_description) ?: null,
                            'totalWeight' => (int) $shipping_weight ?: null,
                            'totalWeightUOM' => 'G',
                            'dimensionUOM' => 'cm',
                            'height' => null,
                            'length' => null,
                            'width' => null,
                            'customerReference1' => null,
                            'customerReference2' => null,
                            'productCode' => $product_code ?: null,
                            'incoterm' => null,
                            'contentIndicator' => null,
                            'codValue' => $cod_value,
                            'insuranceValue' => null,
                            'freightCharge' => null,
                            'totalValue' => null,
                            'currency' => $currency ?: null,
                            'remarks' => $remark ?: null,
                            'isMult' => 'false',
                        ],
                    ],
                ],
            ],
        ];

        $post_array['labelRequest']['bd']['label'] = [
            'pageSize' => '400x600',
            'format' => $label_format,
            'layout' => $label_template,
        ];

        $post_data = json_encode($post_array);
        $order->update_meta_data('him_dhl_shipping_lable_postData', $post_data);
        $order->save();

        // Log request
        him_dhl_bulk_order_log_msg("Bulk Label Creation Request for Order #{$order_id}: " . $post_data);

        $api_args = [
            'headers' => $headers,
            'body'    => $post_data,
            'timeout' => 120,
            'sslverify' => false,
        ];

        // Get WooCommerce logger
        $logger  = wc_get_logger();
        $context = array( 'source' => 'dhl_apac' );

        // Example log entries
        $logger->info( "Bulk Label print creation request for order {$order_id}: " . $post_data, $context );
        error_log("DHL_APAC: Order $order_id - API Request: " . $post_data);

        $api_response = wp_remote_post('https://api.dhlecommerce.dhl.com/rest/v2/Label', $api_args);
        $response_body = wp_remote_retrieve_body($api_response);
        $response_code = wp_remote_retrieve_response_code($api_response);

        // Log API response
        him_dhl_bulk_order_log_msg("Bulk Label API Response for Order #{$order_id}: Code={$response_code}, Body={$response_body}");

        if (is_wp_error($api_response)) {
            him_dhl_bulk_order_log_msg("Bulk Label API Error for Order #{$order_id}: " . $api_response->get_error_message());
            return false;
        }

        $response_array = json_decode($response_body, true);
        $resSts = $response_array['labelResponse']['bd']['responseStatus']['code'] ?? null;

        if ($resSts == 200) {
            him_dhl_bulk_order_log_msg("Bulk Label successfully created for Order #{$order_id}: " . print_r($response_array, true));
        } else {
            him_dhl_bulk_order_log_msg("Bulk Label failed for Order #{$order_id}: " . print_r($response_array, true));
        }

        // Process labels (same as original)
        if (!empty($response_array['labelResponse']['bd']['labels'][0]['deliveryConfirmationNo']) &&
            !empty($response_array['labelResponse']['bd']['labels'][0]['content'])) {
            
            $labels = $response_array['labelResponse']['bd']['labels'];
            $delivery_confirmation_no = $labels[0]['deliveryConfirmationNo'];
            $base64_content = $labels[0]['content'];
            $label_data = [$delivery_confirmation_no => $base64_content];

            // Save meta data
            $meta_data = [
                    'him_dhl_order_lable_form_data_save' => 'yes',
                    'him_dhl_order_pickup_account' => $dhl_pickup_account,
                    'him_dhl_order_shipment_id' => $shipment_id,
                    'him_dhl_order_product_code' => $product_code,
                    'him_dhl_shipping_remark' => $remark,
                    'him_dhl_shipping_package_description' => $package_description,
                    'him_dhl_shipping_handover_method' => '1',
                    'him_dhl_shipping_currency' => $currency,
                    'him_dhl_shipping_companyName' => $shipper_data['company_name'],
                    'him_dhl_shipping_buyer_name' => $shipper_data['buyer_name'],
                    'him_dhl_shipping_address_line_one' => $shipper_data['address_line_one'],
                    'him_dhl_shipping_address_line_two' => $shipper_data['address_line_two'],
                    'him_dhl_shipping_address_line_three' => $shipper_data['address_line_three'],
                    'him_dhl_shipping_address_city' => $shipper_data['city'],
                    'him_dhl_shipping_address_state' => $shipper_data['state'],
                    'him_dhl_shipping_address_country' => $shipper_data['country'],
                    'him_dhl_shipping_address_postcode' => $shipper_data['postcode'],
                    'him_dhl_shipping_address_phone' => $shipper_data['phone'],
                    'him_dhl_shipping_address_email' => $shipper_data['email'],
                    'him_dhl_shipping_address_return_mode' => $return_mode,
                    'him_dhl_shipping_address_return_company_name' => $shipper_data['company_name'],
                    'him_dhl_shipping_address_return_buyer_name' => $shipper_data['buyer_name'],
                    'him_dhl_shipping_address_return_address_one' => $shipper_data['address_line_one'],
                    'him_dhl_shipping_address_return_address_two' => $shipper_data['address_line_two'],
                    'him_dhl_shipping_address_return_address_three' => $shipper_data['address_line_three'],
                    'him_dhl_shipping_address_return_city' => $shipper_data['city'],
                    'him_dhl_shipping_address_return_state' => $shipper_data['state'],
                    'him_dhl_shipping_address_return_country' => $return_address['country'],
                    'him_dhl_shipping_address_return_postcode' => $return_address['postcode'],
                    'him_dhl_shipping_address_return_phone' => $return_address['phone'],
                    'him_dhl_shipping_address_return_email' => $return_address['email'],
                    'him_dhl_shipping_weight' => $shipping_weight,
                    'him_dhl_shipping_cash_on_delivery' => $cod_value,
                    'him_dhl_shipping_lable_mps_content' => $label_data,
                    'him_dhl_shipping_lable_mps_content_dhl_lable_format' => $label_format,
                ];
                foreach ($meta_data as $key => $value) {
                    $order->update_meta_data($key, $value);
                }
                $order->save();

                him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - Label created successfully");
                return true;
            }

            him_dhl_bulk_order_log_msg("DHL_APAC: Order {$order_id} - Missing deliveryConfirmationNo or content in API response");
            return false;
        }
    }

/**
 * Extra Function File Call.
 *
 * @return DHL_APAC return already create label notice.
 */
add_action('admin_notices', 'dhl_apac_already_generated_lable_notice');
if (!function_exists('dhl_apac_already_generated_lable_notice')) {
    function dhl_apac_already_generated_lable_notice()
    {
        if (isset($_GET['him_dhl_generated_bulk_lable'])) {

            $him_dhl_generated_bulk_lable = sanitize_text_field($_GET['him_dhl_generated_bulk_lable']);

            if (!empty($him_dhl_generated_bulk_lable)) {
                $class   = 'notice notice-error';
                $message = esc_html__('Order #', 'dhl-ecommerce-apac') . esc_html($him_dhl_generated_bulk_lable) . esc_html__(' : Label already generated', 'dhl-ecommerce-apac');

                printf(
                    '<div class="%1$s"><p>%2$s</p></div>',
                    esc_attr($class),
                    esc_html($message)
                );
            }
        }
    }
}

/**
 * Handle DHL APAC bulk label download requests.
 *
 * This function buffers the HTML label output to admin_footer to avoid "headers already sent" errors.
 */
add_action('init', 'dhl_apac_download_generated_lable_multiple_images');
if (!function_exists('dhl_apac_download_generated_lable_multiple_images')) {
    function dhl_apac_download_generated_lable_multiple_images()
    {
        if (
            isset($_GET['him_dhl_multipleShippinglabledownload']) &&
            $_GET['him_dhl_multipleShippinglabledownload'] === '1' &&
            isset($_GET['him_dhl_downloadlable_orderID'])
        ) {
            $him_dhl_downloadlable_orderID = sanitize_text_field($_GET['him_dhl_downloadlable_orderID']);
            $user_id = get_current_user_id();

            if (!empty($him_dhl_downloadlable_orderID)) {
                set_transient('dhl_apac_download_labels_' . $user_id, $him_dhl_downloadlable_orderID, 60);
                add_action('admin_footer', 'dhl_apac_output_label_images_html');
            } else {
                add_action('admin_notices', function () {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Error: No order IDs provided for label download.', 'dhl-ecommerce-apac') . '</p></div>';
                });
            }
        }
    }
}
 
/**
 * Output HTML for DHL label images
 *
 * @return void
 */
if (!function_exists('dhl_apac_output_label_images_html')) {
    function dhl_apac_output_label_images_html()
    {
        $current_user_id = get_current_user_id();
        $download_order_ids = get_transient('dhl_apac_download_labels_' . $current_user_id);

        if (empty($download_order_ids)) {
            error_log("DHL_APAC: No orders selected for label download");
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error"><p>' . esc_html__('No orders selected for label download.', 'dhl-ecommerce-apac') . '</p></div>';
            });
            return;
        }

        ob_start();
        $order_ids = array_filter(array_map('trim', explode(',', $download_order_ids)), 'is_numeric');

        if (!empty($order_ids)) {
            echo '<div class="dhl-multiple-images-div" style="display:none;">';
            $has_labels = false;

            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) {
                    error_log("DHL_APAC: Order $order_id does not exist for label download");
                    continue;
                }

                $label_content = $order->get_meta('him_dhl_shipping_lable_mps_content', true);
                $label_format = get_user_meta($current_user_id, 'dhl_lable_format', true);
                $label_content_format = $order->get_meta('him_dhl_shipping_lable_mps_content_dhl_lable_format', true);
                $shipment_id = $order->get_meta('him_dhl_order_shipment_id', true);

                if (!empty($label_content) && is_array($label_content)) {
                    $has_labels = true;

                    foreach ($label_content as $delivery_confirmation_no => $image_content) {
                        $tracking_number = ($delivery_confirmation_no == $order_id)
                            ? esc_attr($shipment_id) . '-PPOD'
                            : esc_attr($shipment_id) . '-' . esc_attr($delivery_confirmation_no);

                        echo '<div class="him-dhl-lable-data" ' .
                             'data-tracking-number="' . esc_attr($tracking_number) . '" ' .
                             'data-image-type="' . esc_attr($label_content_format ?: 'pdf') . '" ' .
                             'data-content="' . esc_attr($image_content) . '"></div>';
                    }
                } else {
                    error_log("DHL_APAC: Order $order_id - No label content found for download");
                }
            }
            echo '</div>';

            if (!$has_labels) {
                error_log("DHL_APAC: No labels found for orders: " . implode(', ', $order_ids));
                add_action('admin_notices', function () use ($order_ids) {
                    $order_list = implode(', ', array_map('esc_html', $order_ids));
                    echo '<div class="notice notice-error"><p>' .
                         esc_html__('No labels found for orders:', 'dhl-ecommerce-apac') . ' ' .
                         esc_html($order_list) . '. ' .
                         esc_html__('Please generate labels first.', 'dhl-ecommerce-apac') .
                         '</p></div>';
                });
            }
        } else {
            error_log("DHL_APAC: Invalid order IDs for label download: $download_order_ids");
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error"><p>' .
                     esc_html__('Invalid order IDs for label download.', 'dhl-ecommerce-apac') .
                     '</p></div>';
            });
        }

        echo ob_get_clean();
        delete_transient('dhl_apac_download_labels_' . $current_user_id);
    }
}

/**
 * Get all post IDs for 'him_pickup_account' post type.
 *
 * @return array
 */
if (!function_exists('dhl_him_posts_id_array_him_pickup_account')) {
    function dhl_him_posts_id_array_him_pickup_account()
    {
        $posts_id_array_him_pickup_account = array();

        $him_pickup_account_args = array(
            'post_type'      => 'him_pickup_account',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        );

        $posts_id_list_him_pickup_account = get_posts($him_pickup_account_args);

        if (!empty($posts_id_list_him_pickup_account)) {
            $posts_id_array_him_pickup_account = $posts_id_list_him_pickup_account;
        }

        return $posts_id_array_him_pickup_account;
    }
}

/**
 * Sanitize a nested/multidimensional array using sanitize_text_field().
 *
 * @param array $array The array to sanitize.
 * @return array Sanitized array.
 */
if (!function_exists('dhl_him_sanitize_array_recursive')) {
    function dhl_him_sanitize_array_recursive($array)
    {
        foreach ($array as $key => &$value) {
            if (is_array($value)) {
                $value = dhl_him_sanitize_array_recursive($value);
            } else {
                $value = sanitize_text_field($value);
            }
        }

        return $array;
    }
}

/**
 * Bulk print label jQuery for DHL APAC
 */
add_action('admin_enqueue_scripts', 'dhl_him_multiple_Shippinglable_download_script');

if (!function_exists('dhl_him_multiple_Shippinglable_download_script')) {
    function dhl_him_multiple_Shippinglable_download_script() {
        $screen = get_current_screen();

        if (isset($_GET['him_dhl_downloadlable_orderID']) && $screen && $screen->post_type === 'shop_order') {
            $him_dhl_downloadlable_orderID = sanitize_text_field($_GET['him_dhl_downloadlable_orderID']);

            if (!empty($him_dhl_downloadlable_orderID)) {
                wp_enqueue_script('jszip', 'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js', array(), '3.10.1', true);

                $clean_url = esc_url(remove_query_arg(array('him_dhl_multipleShippinglabledownload', 'him_dhl_downloadlable_orderID')));

                ob_start();
                ?>
                <script>
                function download(data) {
                    try {
                        const a = document.createElement("a");
                        a.href = "data:application/zip;base64," + data;
                        a.setAttribute("download", "ShippingLabel.zip");
                        a.style.display = "none";
                        document.body.appendChild(a);
                        a.click();
                        document.body.removeChild(a);
                    } catch (error) {
                        console.error("Download error:", error);
                    }
                }

                function download_all() {
                    try {
                        var zip = new JSZip();
                        var elements = document.getElementsByClassName("him-dhl-lable-data");

                        if (elements.length === 0) {
                            setTimeout(() => {
                                window.location.href = "<?php echo esc_js($clean_url); ?>";
                            }, 1000);
                            return;
                        }

                        Array.from(elements).forEach((el) => {
                            let name = el.getAttribute("data-tracking-number");
                            let format = el.getAttribute("data-image-type");
                            let base64 = el.getAttribute("data-content");

                            if (name && format && base64) {
                                zip.file(name + "." + format, base64, {base64: true});
                            } else {
                                console.warn("Missing data for label:", { name, format, base64 });
                            }
                        });

                        zip.generateAsync({type: "base64"}).then(function(base64) {
                            download(base64);
                            setTimeout(() => {
                                window.location.href = "<?php echo esc_js($clean_url); ?>";
                            }, 1000);
                        }).catch((error) => {
                            console.error("ZIP generation error:", error);
                        });

                    } catch (error) {
                        console.error("Download_all error:", error);
                    }
                }

                document.addEventListener('DOMContentLoaded', function() {
                    sessionStorage.removeItem('dhlDownloadTriggered');
                    download_all();
                    sessionStorage.setItem('dhlDownloadTriggered', 'true');
                });
                </script>
                <?php
                $script = ob_get_clean();

                add_action('admin_footer', function() use ($script) {
                    echo $script;
                });
            } else {
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Error: Order IDs are missing or invalid.', 'dhl-ecommerce-apac') . '</p></div>';
                });
            }
        }
    }
}

