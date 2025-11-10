<?php
/**
 * DHL_APAC_Order_Page_CreateShippingLabel setup
 *
 * @package Algoleap Technologies DHL Ecommerce APAC
 * @since   1.0
 * @supports HPOS
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * 
 */


/**
 * Exit if accessed directly.
 */
if (!defined('ABSPATH')) {exit;}

/**
 * Define maximum length for Pickup Account ID
 */
if (!defined('MAX_PICKUP_ACCOUNT_ID_LENGTH')) {
    define('MAX_PICKUP_ACCOUNT_ID_LENGTH', 10); // Adjust as per DHL API requirements
}


/**
 * Algoleap Technologies DHL Ecommerce APAC Create Lable Class.
 *
 * @class DHL_APAC_Order_Page_CreateShippingLabel
 */

if (!class_exists('DHL_APAC_Order_Page_CreateShippingLabel')) {

    class DHL_APAC_Order_Page_CreateShippingLabel
    {

        /**
         * Algoleap Technologies DHL Ecommerce APAC Order for label.
         *
         * @var PR_DHL_Logger
         */
        protected $logger = null;

        /**
         * Algoleap Technologies DHL Ecommerce APAC Create Lable constructor.
         */
        public function __construct()
        {
            add_action('template_redirect', array($this, 'him_dhl_order_page_id'));
            add_action('add_meta_boxes', array($this, 'him_dhl_order_create_lable_meta_box'));
            
            // Legacy hook
            add_action('woocommerce_process_shop_order_meta', array($this, 'him_dhl_create_lable'), 20);
            
            // HPOS compatible hooks
            if (class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && 
                \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
                add_action('woocommerce_update_order', array($this, 'him_dhl_create_lable'), 20, 2);
                add_action('woocommerce_new_order', array($this, 'him_dhl_create_lable'), 20, 2);
            }
        }

        /**
         * Check if the message is a duplicate shipment ID warning
         * 
         * @param string $message The error message to check
         * @return bool True if it's a duplicate shipment ID warning
         */
        private function is_duplicate_shipment_warning($message) {
            $duplicate_patterns = [
                'Shipment with same Shipment ID exists',
                'already exists',
                'duplicate shipment ID',
                'previously processed'
            ];
            
            foreach ($duplicate_patterns as $pattern) {
                if (stripos($message, $pattern) !== false) {
                    return true;
                }
            }
            return false;
        }

        /**
         * Validates and truncates the Pickup Account ID if it exceeds the maximum allowed length
         * 
         * @param string $pickupAccountId The pickup account ID to validate
         * @return string The validated (and possibly truncated) pickup account ID
         */
        private function validate_pickup_account_id($pickupAccountId) {
            if (strlen($pickupAccountId) > MAX_PICKUP_ACCOUNT_ID_LENGTH) {
                $truncatedId = substr($pickupAccountId, 0, MAX_PICKUP_ACCOUNT_ID_LENGTH);
                return $truncatedId;
            }
            return $pickupAccountId;
        }

        /**
         * Truncate text to 30 characters safely.
         *
         * @param string|null $value
         * @return string|null
         */
        private function truncate_field($value) {
            if (empty($value)) {
                return null;
            }
            $value = trim($value);
            return (strlen($value) > 30) ? substr($value, 0, 30) : $value;
        }

        public function him_dhl_order_log_msg( $msg ) {

            try {

                $dhl_debug = 'yes';

                if( ! $this->logger ) {
                    $this->logger = new DHL_APAC_Order_Page_CreateLog( $dhl_debug );
                }

                $this->logger->write( $msg );

            } catch (Exception $e) {
                // do nothing
            }
        }

        /**
         * DHL Malaysia Form..
         *
         * @return Order page ID
         */
        public function him_dhl_order_page_id()
        {
            // Check for HPOS order ID in URL
            if (isset($_GET['id']) && !empty($_GET['id'])) {
                return absint($_GET['id']);
            }
            
            // Legacy order ID from post
            $order_ID = get_the_ID();
            
            return $order_ID;
        }

        /**
         * DHL Malaysia Form..
         *
         * @return Order shipping details
         */
        public function him_dhl_order_shipping_details_return()
        {

            $Him_shipping_data_return = array();

            $him_dhl_order_page_id = $this->him_dhl_order_page_id();
            $himorderID = new WC_Order($him_dhl_order_page_id);

            if (!empty($himorderID)) {

                $Him_shipping_data_return['get_shipping_company']   = $this->truncate_field($himorderID->get_shipping_company());
                $Him_shipping_data_return['get_shipping_name']      = $this->truncate_field($himorderID->get_shipping_first_name() . ' ' . $himorderID->get_shipping_last_name());
                $Him_shipping_data_return['get_shipping_city']      = $this->truncate_field($himorderID->get_shipping_city());
                
                // Get full name of the state
                $state_code = $himorderID->get_shipping_state();
                $full_state_name = $this->get_full_state_name($state_code);
                $Him_shipping_data_return['get_shipping_state']     = $this->truncate_field($full_state_name);

                $Him_shipping_data_return['get_shipping_country']   = $himorderID->get_shipping_country();
                $Him_shipping_data_return['get_shipping_postcode']  = $himorderID->get_shipping_postcode();
                $Him_shipping_data_return['get_billing_phone']      = $himorderID->get_billing_phone();
                $Him_shipping_data_return['get_billing_email']      = $himorderID->get_billing_email();

                $Him_shipping_data_return['get_shipping_address']   = $this->truncate_field($himorderID->get_shipping_address_1());
                $Him_shipping_data_return['get_shipping_address2']  = $this->truncate_field($himorderID->get_shipping_address_2());

                $Him_shipping_data_return['get_billing_company']    = $this->truncate_field($himorderID->get_billing_company());
                $Him_shipping_data_return['get_billing_name']       = $this->truncate_field($himorderID->get_billing_first_name() . ' ' . $himorderID->get_billing_last_name());
                $Him_shipping_data_return['get_billing_city']       = $this->truncate_field($himorderID->get_billing_city());
                $Him_shipping_data_return['get_billing_state']      = $this->truncate_field($himorderID->get_billing_state());
                $Him_shipping_data_return['get_billing_country']    = $himorderID->get_billing_country();
                $Him_shipping_data_return['get_billing_postcode']   = $himorderID->get_billing_postcode();
                $Him_shipping_data_return['get_billing_address']    = $this->truncate_field($himorderID->get_billing_address_1());
                $Him_shipping_data_return['get_billing_address2']   = $this->truncate_field($himorderID->get_billing_address_2());

            }

            return $Him_shipping_data_return;
        }

        // Function to convert state code to full state name
        private function get_full_state_name($state_code)
        {
            $state_mappings = array(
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
            );

            if (isset($state_mappings[$state_code])) {
                return $state_mappings[$state_code];
            } else {
                return $state_code; // Return state code if full name is not found
            }
        }

        /**
         * Algoleap Technologies DHL Ecommerce APAC Add the meta box for create lable info on the order page
         *
         */
        public function him_dhl_order_create_lable_meta_box()
        {
            // For legacy orders
            add_meta_box(
                'him-woocommerce-create-dhl-label', 
                sprintf(__('DHL Label', 'dhl-ecommerce-apac'), 'dhl-ecommerce-apac'), 
                array($this, 'him_dhl_show_lable'), 
                'shop_order', 
                'side', 
                'default'
            );
            
            // For HPOS orders
            if (function_exists('wc_get_page_screen_id')) {
                $order_screen_id = wc_get_page_screen_id('shop-order');
                add_meta_box(
                    'him-woocommerce-create-dhl-label', 
                    sprintf(__('DHL Label', 'dhl-ecommerce-apac'), 'dhl-ecommerce-apac'), 
                    array($this, 'him_dhl_show_lable'), 
                    $order_screen_id, 
                    'side', 
                    'default'
                );
            }
        }

        /**
         * Check if a label already exists for this order
         * 
         * @param int $order_id Order ID to check
         * @return bool True if a label exists
         */
        private function label_exists_for_order($order_id) {
            $existing_label = get_post_meta($order_id, 'him_dhl_shipping_lable_mps_content', true);
            return !empty($existing_label);
        }

        /**
         * Main method to create, update, or cancel a label. Delegates to helper methods based on POST value.
         *
         * @param int $post_id Order ID
         * @param object $order Optional Order object for HPOS compatibility
         */
        public function him_dhl_create_lable($post_id, $order = null)
        {
            // Check if this method has already been processed for this request
            $transient_key = 'dhl_label_processing_' . $post_id;
            if (get_transient($transient_key)) {
                return;
            }

            $dhl_him_create_lable = isset($_POST['dhl_him_create_lable']) ? sanitize_text_field($_POST['dhl_him_create_lable']) : '';

            if (!empty($dhl_him_create_lable)) {
                // Set transient to mark this order as processed (expires in 5 seconds)
                set_transient($transient_key, true, 5);

                // Clear previous warnings/errors before processing
                delete_post_meta($post_id, 'him_dhl_shipping_lable_warning');
                delete_post_meta($post_id, 'him_dhl_shipping_lable_error_content');

                // Delegate to helper methods based on the POST value
                if ($dhl_him_create_lable == 'Update Label') {
                    $this->update_label($post_id);
                } elseif ($dhl_him_create_lable == 'Cancel Label') {
                    $this->cancel_label($post_id);
                } elseif ($dhl_him_create_lable == 'Create Label') {
                    $this->create_label($post_id);
                }
            }
        }

        /**
         * Helper method to create a label.
         *
         * @param int $post_id Order ID
         */
        private function create_label($post_id)
        {
            // Load the order object for HPOS compatibility
            $order = wc_get_order($post_id);
            if (!$order) {
                //$this->him_dhl_order_log_msg("Error: Could not load order {$post_id}");
                return;
            }

            // Prevent duplicate triggering
            if ($order->get_meta('_dhl_label_triggered_once')) {
                return;
            }

            // Clear previous error/warning meta using HPOS CRUD
            $order->delete_meta_data('him_dhl_shipping_lable_error_content');
            $order->delete_meta_data('him_dhl_shipping_lable_warning');

            $get_current_user_login_id = get_current_user_id();
            $accessToken = get_user_meta($get_current_user_login_id, 'dhlecommerce_auth_api_token', true);
            $him_pickup_account_field = get_user_meta($get_current_user_login_id, 'dhl_pickup_account', true);
            // Note: get_user_meta is fine here as it's user meta, not order meta
            $him_pickup_account_field = $this->validate_pickup_account_id(get_post_meta($him_pickup_account_field, '_him_pickup_account_field', true));
            $dhl_soldto_account = get_user_meta($get_current_user_login_id, 'dhl_soldto_account', true);

            // Retrieve meta using HPOS CRUD
            $him_dhl_shipping_handover_method = $order->get_meta('him_dhl_shipping_handover_method');
            $him_dhl_shipping_pickup_date = $order->get_meta('him_dhl_shipping_pickup_date');
            $date_default_timezone_get = date_default_timezone_get();
            $datetime = new \DateTime($him_dhl_shipping_pickup_date, new \DateTimeZone($date_default_timezone_get));
            $pickupDateTime = $datetime->format('c');

            // Get pickupAddress fields and truncate where applicable
            $him_dhl_shipping_companyName = $this->truncate_field($order->get_meta('him_dhl_shipping_companyName'));
            $him_dhl_shipping_buyer_name = $this->truncate_field($order->get_meta('him_dhl_shipping_buyer_name'));
            $him_dhl_shipping_address_line_one = $this->truncate_field($order->get_meta('him_dhl_shipping_address_line_one'));
            $him_dhl_shipping_address_line_two = $this->truncate_field($order->get_meta('him_dhl_shipping_address_line_two'));
            $him_dhl_shipping_address_line_three = $this->truncate_field($order->get_meta('him_dhl_shipping_address_line_three'));
            $him_dhl_shipping_address_city = $this->truncate_field($order->get_meta('him_dhl_shipping_address_city'));
            $him_dhl_shipping_address_state = $this->truncate_field($order->get_meta('him_dhl_shipping_address_state'));
            $him_dhl_shipping_address_country = $order->get_meta('him_dhl_shipping_address_country');
            if ($him_dhl_shipping_address_country == 'malaysia') {
                $him_dhl_shipping_address_country = 'MY';
            }
            $him_dhl_shipping_address_postcode = $order->get_meta('him_dhl_shipping_address_postcode');
            $him_dhl_shipping_address_phone = $order->get_meta('him_dhl_shipping_address_phone');
            $him_dhl_shipping_address_email = $order->get_meta('him_dhl_shipping_address_email');

            // Shipping Data return function
            $him_dhl_return_shipping_data = $this->him_dhl_order_shipping_details_return();
            if (empty(trim($him_dhl_return_shipping_data['get_shipping_name']))) {
                $shippingarray['get_billing_or_shipping_name'] = $him_dhl_return_shipping_data['get_billing_name'];
            } else {
                $shippingarray['get_billing_or_shipping_name'] = $him_dhl_return_shipping_data['get_shipping_name'];
            }

            // Get returnAddress fields and truncate where applicable
            $him_dhl_shipping_address_return_company_name = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_company_name'));
            $him_dhl_shipping_address_return_buyer_name = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_buyer_name'));
            $him_dhl_shipping_address_return_address_one = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_address_one'));
            $him_dhl_shipping_address_return_address_two = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_address_two'));
            $him_dhl_shipping_address_return_address_three = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_address_three'));
            $him_dhl_shipping_address_return_city = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_city'));
            $him_dhl_shipping_address_return_state = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_state'));
            $him_dhl_shipping_address_return_country = $order->get_meta('him_dhl_shipping_address_return_country');
            if ($him_dhl_shipping_address_return_country == 'malaysia') {
                $him_dhl_shipping_address_return_country = 'MY';
            }
            $him_dhl_shipping_address_return_postcode = $order->get_meta('him_dhl_shipping_address_return_postcode');
            $him_dhl_shipping_address_return_phone = $order->get_meta('him_dhl_shipping_address_return_phone');
            $him_dhl_shipping_address_return_email = $order->get_meta('him_dhl_shipping_address_return_email');

            // Get Shipment ID
            $him_dhl_order_shipment_id = $order->get_meta('him_dhl_order_shipment_id');

            // Get Address Return Mode
            $him_dhl_shipping_address_return_mode = $order->get_meta('him_dhl_shipping_address_return_mode');

            // Get Package description
            $him_dhl_shipping_package_description = $order->get_meta('him_dhl_shipping_package_description');

            // Get Shipment Weight
            $him_dhl_shipping_weight = $order->get_meta('him_dhl_shipping_weight');

            // Get product code
            $him_dhl_order_product_code = $order->get_meta('him_dhl_order_product_code');

            // Get cash on delivery data
            $him_dhl_shipping_cash_on_delivery = $order->get_meta('him_dhl_shipping_cash_on_delivery');

            // Get insuranceValue
            $him_dhl_shipping_shipment_value_protection = $order->get_meta('him_dhl_shipping_shipment_value_protection');

            // Get currency
            $him_dhl_shipping_currency = get_option('woocommerce_currency');

            // Get remark field
            $him_dhl_shipping_remark = $order->get_meta('him_dhl_shipping_remark');

            // Get isMulti true or false
            $him_dhl_shipping_multi_pieces_shipment = $order->get_meta('him_dhl_shipping_multi_pieces_shipment');
            if (!empty($him_dhl_shipping_multi_pieces_shipment)) {
                $him_dhl_shipping_multi_pieces_shipment = 'true';
            } else {
                $him_dhl_shipping_multi_pieces_shipment = 'false';
            }

            // Get delivery option and single repeater group
            $him_dhl_shipping_multi_pieces_complete_del = $order->get_meta('him_dhl_shipping_multi_pieces_complete_del');
            $him_dhl_shipping_single_repeter_group = $order->get_meta('him_dhl_shipping_single_repeter_group');
            $him_dhl_order_ismpsedit_true_option = $order->get_meta('him_dhl_order_ismpsedit_true_option');

            // Get label template and format
            $dhl_lable_template = get_user_meta($get_current_user_login_id, 'dhl_lable_template', true);
            $dhl_lable_format = get_user_meta($get_current_user_login_id, 'dhl_lable_format', true);

            // Base64 image meta field
            $him_dhl_shipping_lable_image_content = $order->get_meta('him_dhl_shipping_lable_image_content');
            $him_dhl_shipping_lable_delivery_number = $order->get_meta('him_dhl_shipping_lable_delivery_number');

            $him_dhl_get_edit_shipping_lable = isset($_GET['editlable']) ? sanitize_text_field($_GET['editlable']) : '';
            $him_dhl_get_delete_shipping_lable = isset($_GET['deletelable']) ? sanitize_text_field($_GET['deletelable']) : '';

            if ($him_dhl_get_edit_shipping_lable == 'true') {
                $order->update_meta_data('him_dhl_edit_shipping_lable', 1);
            } elseif ($him_dhl_get_delete_shipping_lable == 'true') {
                $order->update_meta_data('him_dhl_edit_shipping_lable', 2);
            }

            // Get edit shipping label meta
            $him_dhl_edit_shipping_lable = $order->get_meta('him_dhl_edit_shipping_lable');

            // Get isMpsEdit option field data
            $him_dhl_order_ismpsedit_true_option = $order->get_meta('him_dhl_order_ismpsedit_true_option');

            // District Fields
            $him_dhl_shipping_address_district = $this->truncate_field($order->get_meta('him_dhl_shipping_address_district'));
            $him_dhl_shipping_address_return_district = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_district'));

            $him_dhl_shipping_cash_on_delivery = (isset($him_dhl_shipping_cash_on_delivery) && ($him_dhl_shipping_cash_on_delivery > 0)) ? floatval($him_dhl_shipping_cash_on_delivery) : null;
            $him_dhl_shipping_shipment_value_protection = (isset($him_dhl_shipping_shipment_value_protection) && ($him_dhl_shipping_shipment_value_protection > 0)) ? floatval($him_dhl_shipping_shipment_value_protection) : null;

            // Open Box Fields
            $him_dhl_shipping_open_box = $order->get_meta('him_dhl_shipping_open_box');
            $him_dhl_shipping_shipment_value_ppod = $order->get_meta('him_dhl_shipping_shipment_value_ppod');

            $tz = date_default_timezone_get();
            $date = new \DateTime('NOW');
            $messageDateTime = $date->format('c');

            $headers = array(
                'Content-Type' => 'application/json',
            );

            $postArray = [
                'labelRequest' => [
                    'hdr' => [
                        'messageType' => 'LABEL',
                        'messageDateTime' => $messageDateTime,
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
                        'handoverMethod' => (int) $him_dhl_shipping_handover_method,
                        'pickupDateTime' => $pickupDateTime,
                        'pickupAddress' => [
                            'companyName' => $him_dhl_shipping_companyName,
                            'name' => $him_dhl_shipping_buyer_name,
                            'address1' => $him_dhl_shipping_address_line_one,
                            'address2' => $him_dhl_shipping_address_line_two,
                            'address3' => $him_dhl_shipping_address_line_three,
                            'city' => $him_dhl_shipping_address_city,
                            'state' => $him_dhl_shipping_address_state,
                            'district' => null,
                            'country' => $him_dhl_shipping_address_country,
                            'postCode' => $him_dhl_shipping_address_postcode,
                            'phone' => $him_dhl_shipping_address_phone,
                            'email' => $him_dhl_shipping_address_email,
                        ],
                        'shipperAddress' => [
                            'companyName' => $him_dhl_shipping_companyName,
                            'name' => $him_dhl_shipping_buyer_name,
                            'address1' => $him_dhl_shipping_address_line_one,
                            'address2' => $him_dhl_shipping_address_line_two,
                            'address3' => $him_dhl_shipping_address_line_three,
                            'city' => $him_dhl_shipping_address_city,
                            'state' => $him_dhl_shipping_address_state,
                            'district' => $him_dhl_shipping_address_district,
                            'country' => $him_dhl_shipping_address_country,
                            'postCode' => $him_dhl_shipping_address_postcode,
                            'phone' => $him_dhl_shipping_address_phone,
                            'email' => $him_dhl_shipping_address_email,
                        ],
                        'shipmentItems' => [
                            '0' => [
                                'consigneeAddress' => [
                                    'companyName' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_company'] ? $him_dhl_return_shipping_data['get_shipping_company'] : ($him_dhl_return_shipping_data['get_billing_company'] ? $him_dhl_return_shipping_data['get_billing_company'] : null)
                                    ),
                                    'name' => $this->truncate_field(isset($shippingarray['get_billing_or_shipping_name']) ? $shippingarray['get_billing_or_shipping_name'] : null),
                                    'address1' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_address'] ? $him_dhl_return_shipping_data['get_shipping_address'] : ($him_dhl_return_shipping_data['get_billing_address'] ? $him_dhl_return_shipping_data['get_billing_address'] : null)
                                    ),
                                    'address2' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_address2'] ? $him_dhl_return_shipping_data['get_shipping_address2'] : ($him_dhl_return_shipping_data['get_billing_address2'] ? $him_dhl_return_shipping_data['get_billing_address2'] : null)
                                    ),
                                    'address3' => null,
                                    'city' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_city'] ? $him_dhl_return_shipping_data['get_shipping_city'] : ($him_dhl_return_shipping_data['get_billing_city'] ? $him_dhl_return_shipping_data['get_billing_city'] : null)
                                    ),
                                    'state' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_state'] ? $him_dhl_return_shipping_data['get_shipping_state'] : ($him_dhl_return_shipping_data['get_billing_state'] ? $him_dhl_return_shipping_data['get_billing_state'] : null)
                                    ),
                                    'district' => null,
                                    'country' => (
                                        $him_dhl_return_shipping_data['get_shipping_country'] ? $him_dhl_return_shipping_data['get_shipping_country'] : ($him_dhl_return_shipping_data['get_billing_country'] ? $him_dhl_return_shipping_data['get_billing_country'] : null)
                                    ),
                                    'postCode' => (
                                        $him_dhl_return_shipping_data['get_shipping_postcode'] ? $him_dhl_return_shipping_data['get_shipping_postcode'] : ($him_dhl_return_shipping_data['get_billing_postcode'] ? $him_dhl_return_shipping_data['get_billing_postcode'] : null)
                                    ),
                                    'phone' => ($him_dhl_return_shipping_data['get_billing_phone']) ? $him_dhl_return_shipping_data['get_billing_phone'] : null,
                                    'email' => ($him_dhl_return_shipping_data['get_billing_email']) ? $him_dhl_return_shipping_data['get_billing_email'] : null,
                                    'idNumber' => null,
                                    'idType' => null,
                                ],
                                'returnAddress' => [
                                    'companyName' => $him_dhl_shipping_address_return_company_name ?: $him_dhl_shipping_companyName,
                                    'name' => $him_dhl_shipping_address_return_buyer_name ?: $him_dhl_shipping_buyer_name,
                                    'address1' => $him_dhl_shipping_address_return_address_one ?: $him_dhl_shipping_address_line_one,
                                    'address2' => $him_dhl_shipping_address_return_address_two ?: $him_dhl_shipping_address_line_two,
                                    'address3' => $him_dhl_shipping_address_return_address_three ?: $him_dhl_shipping_address_line_three,
                                    'city' => $him_dhl_shipping_address_return_city ?: $him_dhl_shipping_address_city,
                                    'state' => $him_dhl_shipping_address_return_state ?: $him_dhl_shipping_address_state,
                                    'district' => $him_dhl_shipping_address_return_district,
                                    'country' => $him_dhl_shipping_address_return_country ?: $him_dhl_shipping_address_country,
                                    'postCode' => $him_dhl_shipping_address_return_postcode ?: $him_dhl_shipping_address_postcode,
                                    'phone' => $him_dhl_shipping_address_return_phone ?: $him_dhl_shipping_address_phone,
                                    'email' => $him_dhl_shipping_address_return_email ?: $him_dhl_shipping_address_email,
                                ],
                                'shipmentID' => $him_dhl_order_shipment_id,
                                'returnMode' => $him_dhl_shipping_address_return_mode,
                                'deliveryConfirmationNo' => null,
                                'packageDesc' => (isset($him_dhl_shipping_package_description)) ? trim($him_dhl_shipping_package_description) : null,
                                'totalWeight' => (isset($him_dhl_shipping_weight)) ? (int) $him_dhl_shipping_weight : null,
                                'totalWeightUOM' => 'G',
                                'dimensionUOM' => 'cm',
                                'height' => null,
                                'length' => null,
                                'width' => null,
                                'customerReference1' => null,
                                'customerReference2' => null,
                                'productCode' => (isset($him_dhl_order_product_code)) ? $him_dhl_order_product_code : null,
                                'incoterm' => null,
                                'contentIndicator' => null,
                                'codValue' => $him_dhl_shipping_cash_on_delivery,
                                'insuranceValue' => $him_dhl_shipping_shipment_value_protection,
                                'freightCharge' => null,
                                'totalValue' => null,
                                'currency' => (isset($him_dhl_shipping_currency)) ? $him_dhl_shipping_currency : null,
                                'remarks' => ($him_dhl_shipping_remark) ? $him_dhl_shipping_remark : null,
                                'isMult' => $him_dhl_shipping_multi_pieces_shipment,
                                'isMpsEdit' => ($him_dhl_order_ismpsedit_true_option) ? $him_dhl_order_ismpsedit_true_option : 'N',
                                'deliveryOption' => ($him_dhl_shipping_multi_pieces_complete_del) ? $him_dhl_shipping_multi_pieces_complete_del : null,
                            ],
                        ],
                    ],
                ],
            ];

            // IS OpenBox yes cases
            if (($him_dhl_shipping_open_box == 'yes') && ($him_dhl_shipping_shipment_value_ppod == 'yes')) {
                $postArray['labelRequest']['bd']['shipmentItems']['0']['valueAddedServices'] = [
                    'valueAddedService' => [
                        [
                            'vasCode' => 'OBOX',
                        ],
                        [
                            'vasCode' => 'PPOD',
                        ],
                    ],
                ];
            } elseif ($him_dhl_shipping_open_box == 'yes') {
                $postArray['labelRequest']['bd']['shipmentItems']['0']['valueAddedServices'] = [
                    'valueAddedService' => [
                        [
                            'vasCode' => 'OBOX',
                        ],
                    ],
                ];
            } elseif ($him_dhl_shipping_shipment_value_ppod == 'yes') {
                $postArray['labelRequest']['bd']['shipmentItems']['0']['valueAddedServices'] = [
                    'valueAddedService' => [
                        [
                            'vasCode' => 'PPOD',
                        ],
                    ],
                ];
            }

            // Is multi true for pieces
            if ($him_dhl_shipping_multi_pieces_shipment == 'true') {
                foreach ($him_dhl_shipping_single_repeter_group as $p => $v) {
                    $postArray['labelRequest']['bd']['shipmentItems']['0']['shipmentPieces'][$p] = [
                        'pieceID' => $p + 1,
                        'announcedWeight' => [
                            'weight' => (isset($v['him_dhl_shipment_weight'])) ? (int) $v['him_dhl_shipment_weight'] : null,
                            'unit' => 'G',
                        ],
                        'codAmount' => (isset($v['him_dhl_shipment_billing_shipment_cash_on_del'])) ? floatval($v['him_dhl_shipment_billing_shipment_cash_on_del']) : null,
                        'insuranceAmount' => (isset($v['him_dhl_shipment_billing_shipment_insurance'])) ? floatval($v['him_dhl_shipment_billing_shipment_insurance']) : null,
                        'billingReference1' => (isset($v['him_dhl_shipment_billing_ref_1'])) ? $v['him_dhl_shipment_billing_ref_1'] : null,
                        'billingReference2' => (isset($v['him_dhl_shipment_billing_ref_2'])) ? $v['him_dhl_shipment_billing_ref_2'] : null,
                        'pieceDescription' => (isset($v['him_dhl_piecedescription'])) ? $v['him_dhl_piecedescription'] : null,
                    ];
                }
            }

            // Get Label format details
            $postArray['labelRequest']['bd']['label'] = [
                'pageSize' => '400x600',
                'format' => $dhl_lable_format,
                'layout' => $dhl_lable_template,
            ];

            $postData = json_encode($postArray);
            $order->update_meta_data('him_dhl_shipping_lable_postData', sanitize_text_field($postData));

            // Log the request payload for debugging
            $this->him_dhl_order_log_msg("Label creation request for order {$post_id}: " . $postData);

            $api_args = array(
                'headers' => $headers,
                'body' => $postData,
                'timeout' => 60,
                'sslverify' => false,
            );
            
            $apiResponse = wp_remote_post('https://api.dhlecommerce.dhl.com/rest/v2/Label', $api_args);
            $response_body = wp_remote_retrieve_body($apiResponse);
            
            // Only log the response if it's a success (code 200)
            $responseArray = json_decode($response_body, true);
            $resSts = $responseArray['labelResponse']['bd']['responseStatus']['code'] ?? null;
            if ($resSts === '200') {
                $this->him_dhl_order_log_msg($response_body);
            }
            
            $resBody = $responseArray['labelResponse']['bd'];
            
            if ($resSts === '200') {
                // Label created successfully, set the flag to prevent retrigger
                $order->update_meta_data('_dhl_label_triggered_once', 1);
            
                $himdhldeliveryConfirmationArray = [];
                $mpsContent = (isset($responseArray['labelResponse']['bd']['labels'][0]['pieces'])) ? $responseArray['labelResponse']['bd']['labels'][0]['pieces'] : '';
                $ppodLabel = (isset($responseArray['labelResponse']['bd']['labels'][0]['ppodLabel'])) ? $responseArray['labelResponse']['bd']['labels'][0]['ppodLabel'] : '';
            
                // Check if this is a duplicate shipment ID response
                $messageDetails = isset($resBody['labels'][0]['responseStatus']['messageDetails'][0]['messageDetail'])
                    ? $resBody['labels'][0]['responseStatus']['messageDetails'][0]['messageDetail']
                    : '';
            
                $shipment_id = $order->get_meta('him_dhl_order_shipment_id');
                $existing_label = $order->get_meta('him_dhl_shipping_lable_mps_content');
            
                // Set the just created flag only if this is a new label
                if (empty($existing_label)) {
                    $order->update_meta_data('him_dhl_label_just_created', 'yes');
                }
            
                // Only show warning if this is not the first label creation and it's a duplicate
                if ($this->is_duplicate_shipment_warning($messageDetails) && !empty($existing_label)) {
                    $order->update_meta_data('him_dhl_shipping_lable_warning',
                        'Shipment with same Shipment ID exists. To generate new label, change Shipment ID. To reprint existing shipment label, resend with matching shipment data.');
                } else {
                    $order->delete_meta_data('him_dhl_shipping_lable_warning');
                }
            
                // Handle label content storage
                if (!empty($mpsContent)) {
                    foreach ($mpsContent as $himdhlkey => $piece) {
                        if (!empty($piece['ppodLabel'])) {
                            $himdhldeliveryConfirmationArray[$piece['shipmentPieceID']] = $piece['content'];
                            $himdhldeliveryConfirmationArray[$post_id] = $piece['ppodLabel'];
                        } else {
                            $himdhldeliveryConfirmationArray[$piece['shipmentPieceID']] = $piece['content'];
                        }
                    }
                    $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                    $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                } elseif (!empty($ppodLabel)) {
                    $deliveryConfirmationNo = $resBody['labels'][0]['deliveryConfirmationNo'];
                    $base64stringtoimage = $resBody['labels'][0]['content'];
                    if (!empty($deliveryConfirmationNo) && !empty($base64stringtoimage)) {
                        $himdhldeliveryConfirmationArray[$deliveryConfirmationNo] = $base64stringtoimage;
                        $himdhldeliveryConfirmationArray[$post_id] = $ppodLabel;
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                    }
                } else {
                    $deliveryConfirmationNo = $resBody['labels'][0]['deliveryConfirmationNo'];
                    $base64stringtoimage = $resBody['labels'][0]['content'];
                    if (!empty($deliveryConfirmationNo) && !empty($base64stringtoimage)) {
                        $himdhldeliveryConfirmationArray[$deliveryConfirmationNo] = $base64stringtoimage;
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                    }
                }
            } else {
                // Label creation failed, ensure flag is not set to allow retry
                $order->delete_meta_data('_dhl_label_triggered_once');
            
                // Log the error for debugging
                $this->him_dhl_order_log_msg("Label creation failed for order {$post_id}: " . print_r($responseArray, true));
            
                // Collect error messages from all levels
                $error_messages = [];
            
                // Shipment-level errors
                if (!empty($resBody['responseStatus']['messageDetails'])) {
                    foreach ($resBody['responseStatus']['messageDetails'] as $detail) {
                        $error_messages[] = $detail['messageDetail'];
                    }
                }
            
                // Label-level errors
                if (!empty($resBody['labels'])) {
                    foreach ($resBody['labels'] as $label) {
                        if (!empty($label['responseStatus']['messageDetails'])) {
                            foreach ($label['responseStatus']['messageDetails'] as $detail) {
                                $error_messages[] = $detail['messageDetail'];
                            }
                        }
            
                        // Piece-level errors
                        if (!empty($label['pieces'])) {
                            foreach ($label['pieces'] as $piece) {
                                if (!empty($piece['responseStatus']['messageDetails'])) {
                                    foreach ($piece['responseStatus']['messageDetails'] as $detail) {
                                        $error_messages[] = $detail['messageDetail'];
                                    }
                                }
                            }
                        }
                    }
                }
            
                // Fallback message if no specific details are found
                if (empty($error_messages)) {
                    $error_messages[] = 'Unknown error occurred during label creation.';
                }
            
                $error_string = implode("\n", array_unique($error_messages));
                $order->update_meta_data('him_dhl_shipping_lable_error_content', $error_string);
            }            

            // Save all meta changes
            $order->save();
        }

        /**
         * Helper method to update a label.
         *
         * @param int $post_id Order ID
         */
        private function update_label($post_id)
        {
            // Load the order object for HPOS compatibility
            $order = wc_get_order($post_id);
            if (!$order) {
                //$this->him_dhl_order_log_msg("Error: Could not load order {$post_id}");
                return;
            }

            // Clear previous error meta using HPOS CRUD
            $order->delete_meta_data('him_dhl_shipping_lable_error_content');

            $get_current_user_login_id = get_current_user_id();
            $accessToken = get_user_meta($get_current_user_login_id, 'dhlecommerce_auth_api_token', true);
            $him_pickup_account_field = get_user_meta($get_current_user_login_id, 'dhl_pickup_account', true);
            // Note: Assuming '_him_pickup_account_field' is stored in a different post type; clarify if this is order meta
            $him_pickup_account_field = $this->validate_pickup_account_id(get_post_meta($him_pickup_account_field, '_him_pickup_account_field', true));
            $dhl_soldto_account = get_user_meta($get_current_user_login_id, 'dhl_soldto_account', true);

            // Retrieve meta using HPOS CRUD
            $him_dhl_shipping_handover_method = $order->get_meta('him_dhl_shipping_handover_method');
            $him_dhl_shipping_pickup_date = $order->get_meta('him_dhl_shipping_pickup_date');
            $date_default_timezone_get = date_default_timezone_get();
            $datetime = new \DateTime($him_dhl_shipping_pickup_date, new \DateTimeZone($date_default_timezone_get));
            $pickupDateTime = $datetime->format('c');

            // Get pickupAddress fields and truncate where applicable
            $him_dhl_shipping_companyName = $this->truncate_field($order->get_meta('him_dhl_shipping_companyName'));
            $him_dhl_shipping_buyer_name = $this->truncate_field($order->get_meta('him_dhl_shipping_buyer_name'));
            $him_dhl_shipping_address_line_one = $this->truncate_field($order->get_meta('him_dhl_shipping_address_line_one'));
            $him_dhl_shipping_address_line_two = $this->truncate_field($order->get_meta('him_dhl_shipping_address_line_two'));
            $him_dhl_shipping_address_line_three = $this->truncate_field($order->get_meta('him_dhl_shipping_address_line_three'));
            $him_dhl_shipping_address_city = $this->truncate_field($order->get_meta('him_dhl_shipping_address_city'));
            $him_dhl_shipping_address_state = $this->truncate_field($order->get_meta('him_dhl_shipping_address_state'));
            $him_dhl_shipping_address_country = $order->get_meta('him_dhl_shipping_address_country');
            if ($him_dhl_shipping_address_country == 'malaysia') {
                $him_dhl_shipping_address_country = 'MY';
            }
            $him_dhl_shipping_address_postcode = $order->get_meta('him_dhl_shipping_address_postcode');
            $him_dhl_shipping_address_phone = $order->get_meta('him_dhl_shipping_address_phone');
            $him_dhl_shipping_address_email = $order->get_meta('him_dhl_shipping_address_email');

            // Shipping Data return function
            $him_dhl_return_shipping_data = $this->him_dhl_order_shipping_details_return();
            if (empty(trim($him_dhl_return_shipping_data['get_shipping_name']))) {
                $shippingarray['get_billing_or_shipping_name'] = $him_dhl_return_shipping_data['get_billing_name'];
            } else {
                $shippingarray['get_billing_or_shipping_name'] = $him_dhl_return_shipping_data['get_shipping_name'];
            }

            // Get returnAddress fields and truncate where applicable
            $him_dhl_shipping_address_return_company_name = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_company_name'));
            $him_dhl_shipping_address_return_buyer_name = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_buyer_name'));
            $him_dhl_shipping_address_return_address_one = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_address_one'));
            $him_dhl_shipping_address_return_address_two = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_address_two'));
            $him_dhl_shipping_address_return_address_three = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_address_three'));
            $him_dhl_shipping_address_return_city = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_city'));
            $him_dhl_shipping_address_return_state = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_state'));
            $him_dhl_shipping_address_return_country = $order->get_meta('him_dhl_shipping_address_return_country');
            if ($him_dhl_shipping_address_return_country == 'malaysia') {
                $him_dhl_shipping_address_return_country = 'MY';
            }
            $him_dhl_shipping_address_return_postcode = $order->get_meta('him_dhl_shipping_address_return_postcode');
            $him_dhl_shipping_address_return_phone = $order->get_meta('him_dhl_shipping_address_return_phone');
            $him_dhl_shipping_address_return_email = $order->get_meta('him_dhl_shipping_address_return_email');

            // Get Shipment ID
            $him_dhl_order_shipment_id = $order->get_meta('him_dhl_order_shipment_id');

            // Get Address Return Mode
            $him_dhl_shipping_address_return_mode = $order->get_meta('him_dhl_shipping_address_return_mode');

            // Get Package description
            $him_dhl_shipping_package_description = $order->get_meta('him_dhl_shipping_package_description');

            // Get Shipment Weight
            $him_dhl_shipping_weight = $order->get_meta('him_dhl_shipping_weight');

            // Get product code
            $him_dhl_order_product_code = $order->get_meta('him_dhl_order_product_code');

            // Get cash on delivery data
            $him_dhl_shipping_cash_on_delivery = $order->get_meta('him_dhl_shipping_cash_on_delivery');

            // Get insuranceValue
            $him_dhl_shipping_shipment_value_protection = $order->get_meta('him_dhl_shipping_shipment_value_protection');

            // Get currency
            $him_dhl_shipping_currency = get_option('woocommerce_currency');

            // Get remark field
            $him_dhl_shipping_remark = $order->get_meta('him_dhl_shipping_remark');

            // Get isMulti true or false
            $him_dhl_shipping_multi_pieces_shipment = $order->get_meta('him_dhl_shipping_multi_pieces_shipment');
            if (!empty($him_dhl_shipping_multi_pieces_shipment)) {
                $him_dhl_shipping_multi_pieces_shipment = 'true';
            } else {
                $him_dhl_shipping_multi_pieces_shipment = 'false';
            }

            // Get delivery option and single repeter group
            $him_dhl_shipping_multi_pieces_complete_del = $order->get_meta('him_dhl_shipping_multi_pieces_complete_del');
            $him_dhl_shipping_single_repeter_group = $order->get_meta('him_dhl_shipping_single_repeter_group');

            // Get label template and format
            $dhl_lable_template = get_user_meta($get_current_user_login_id, 'dhl_lable_template', true);
            $dhl_lable_format = get_user_meta($get_current_user_login_id, 'dhl_lable_format', true);

            // Base64 image meta field
            $him_dhl_shipping_lable_image_content = $order->get_meta('him_dhl_shipping_lable_image_content');
            $him_dhl_shipping_lable_delivery_number = $order->get_meta('him_dhl_shipping_lable_delivery_number');

            $him_dhl_get_edit_shipping_lable = isset($_GET['editlable']) ? sanitize_text_field($_GET['editlable']) : '';
            $him_dhl_get_delete_shipping_lable = isset($_GET['deletelable']) ? sanitize_text_field($_GET['deletelable']) : '';

            if ($him_dhl_get_edit_shipping_lable == 'true') {
                $order->update_meta_data('him_dhl_edit_shipping_lable', 1);
            } elseif ($him_dhl_get_delete_shipping_lable == 'true') {
                $order->update_meta_data('him_dhl_edit_shipping_lable', 2);
            }

            // Get edit shipping label meta
            $him_dhl_edit_shipping_lable = $order->get_meta('him_dhl_edit_shipping_lable');

            // Check if this was previously a multi-piece shipment by checking for MPS content
            $previous_mps_content = $order->get_meta('him_dhl_shipping_lable_mps_content');
            $was_previously_mps = false;

            // Determine if this was previously an MPS shipment by looking at stored meta
            if (!empty($previous_mps_content) && is_array($previous_mps_content) && count($previous_mps_content) > 1) {
                $was_previously_mps = true;
            }

            // Set isMpsEdit flag to "Y" if either the shipment is currently MPS or was previously MPS
            $is_mps_edit = ($him_dhl_shipping_multi_pieces_shipment === 'true' || $was_previously_mps) ? 'Y' : 'N';

            // District Fields
            $him_dhl_shipping_address_district = $this->truncate_field($order->get_meta('him_dhl_shipping_address_district'));
            $him_dhl_shipping_address_return_district = $this->truncate_field($order->get_meta('him_dhl_shipping_address_return_district'));
            $him_dhl_shipping_address_district = ($him_dhl_shipping_address_district) ? $him_dhl_shipping_address_district : null;
            $him_dhl_shipping_address_return_district = ($him_dhl_shipping_address_return_district) ? $him_dhl_shipping_address_return_district : null;

            $him_dhl_shipping_cash_on_delivery = (isset($him_dhl_shipping_cash_on_delivery) && ($him_dhl_shipping_cash_on_delivery > 0)) ? floatval($him_dhl_shipping_cash_on_delivery) : null;
            $him_dhl_shipping_shipment_value_protection = (isset($him_dhl_shipping_shipment_value_protection) && ($him_dhl_shipping_shipment_value_protection > 0)) ? floatval($him_dhl_shipping_shipment_value_protection) : null;

            // Open Box Fields
            $him_dhl_shipping_open_box = $order->get_meta('him_dhl_shipping_open_box');
            $him_dhl_shipping_shipment_value_ppod = $order->get_meta('him_dhl_shipping_shipment_value_ppod');

            $tz = date_default_timezone_get();
            $date = new \DateTime('NOW');
            $messageDateTime = $date->format('c');

            $headers = array(
                'Content-Type' => 'application/json',
            );

            $postArray = [
                'labelRequest' => [
                    'hdr' => [
                        'messageType' => 'EDITSHIPMENT',
                        'messageDateTime' => $messageDateTime,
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
                        'handoverMethod' => (int) $him_dhl_shipping_handover_method,
                        'pickupDateTime' => $pickupDateTime,
                        'pickupAddress' => [
                            'companyName' => $him_dhl_shipping_companyName,
                            'name' => $him_dhl_shipping_buyer_name,
                            'address1' => $him_dhl_shipping_address_line_one,
                            'address2' => $him_dhl_shipping_address_line_two,
                            'address3' => $him_dhl_shipping_address_line_three,
                            'city' => $him_dhl_shipping_address_city,
                            'state' => $him_dhl_shipping_address_state,
                            'district' => null,
                            'country' => $him_dhl_shipping_address_country,
                            'postCode' => $him_dhl_shipping_address_postcode,
                            'phone' => $him_dhl_shipping_address_phone,
                            'email' => $him_dhl_shipping_address_email,
                        ],
                        'shipperAddress' => [
                            'companyName' => $him_dhl_shipping_companyName,
                            'name' => $him_dhl_shipping_buyer_name,
                            'address1' => $him_dhl_shipping_address_line_one,
                            'address2' => $him_dhl_shipping_address_line_two,
                            'address3' => $him_dhl_shipping_address_line_three,
                            'city' => $him_dhl_shipping_address_city,
                            'state' => $him_dhl_shipping_address_state,
                            'district' => $him_dhl_shipping_address_district,
                            'country' => $him_dhl_shipping_address_country,
                            'postCode' => $him_dhl_shipping_address_postcode,
                            'phone' => $him_dhl_shipping_address_phone,
                            'email' => $him_dhl_shipping_address_email,
                        ],
                        'shipmentItems' => [
                            '0' => [
                                'consigneeAddress' => [
                                    'companyName' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_company'] ? $him_dhl_return_shipping_data['get_shipping_company'] : ($him_dhl_return_shipping_data['get_billing_company'] ? $him_dhl_return_shipping_data['get_billing_company'] : null)
                                    ),
                                    'name' => $this->truncate_field(isset($shippingarray['get_billing_or_shipping_name']) ? $shippingarray['get_billing_or_shipping_name'] : null),
                                    'address1' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_address'] ? $him_dhl_return_shipping_data['get_shipping_address'] : ($him_dhl_return_shipping_data['get_billing_address'] ? $him_dhl_return_shipping_data['get_billing_address'] : null)
                                    ),
                                    'address2' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_address2'] ? $him_dhl_return_shipping_data['get_shipping_address2'] : ($him_dhl_return_shipping_data['get_billing_address2'] ? $him_dhl_return_shipping_data['get_billing_address2'] : null)
                                    ),
                                    'address3' => null,
                                    'city' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_city'] ? $him_dhl_return_shipping_data['get_shipping_city'] : ($him_dhl_return_shipping_data['get_billing_city'] ? $him_dhl_return_shipping_data['get_billing_city'] : null)
                                    ),
                                    'state' => $this->truncate_field(
                                        $him_dhl_return_shipping_data['get_shipping_state'] ? $him_dhl_return_shipping_data['get_shipping_state'] : ($him_dhl_return_shipping_data['get_billing_state'] ? $him_dhl_return_shipping_data['get_billing_state'] : null)
                                    ),
                                    'district' => null,
                                    'country' => ($him_dhl_return_shipping_data['get_shipping_country'] ? $him_dhl_return_shipping_data['get_shipping_country'] : ($him_dhl_return_shipping_data['get_billing_country'] ? $him_dhl_return_shipping_data['get_billing_country'] : null)),
                                    'postCode' => ($him_dhl_return_shipping_data['get_shipping_postcode'] ? $him_dhl_return_shipping_data['get_shipping_postcode'] : ($him_dhl_return_shipping_data['get_billing_postcode'] ? $him_dhl_return_shipping_data['get_billing_postcode'] : null)),
                                    'phone' => ($him_dhl_return_shipping_data['get_billing_phone']) ? $him_dhl_return_shipping_data['get_billing_phone'] : null,
                                    'email' => ($him_dhl_return_shipping_data['get_billing_email']) ? $him_dhl_return_shipping_data['get_billing_email'] : null,
                                    'idNumber' => null,
                                    'idType' => null,
                                ],
                                'returnAddress' => [
                                    'companyName' => $him_dhl_shipping_address_return_company_name ?: $him_dhl_shipping_companyName,
                                    'name' => $him_dhl_shipping_address_return_buyer_name ?: $him_dhl_shipping_buyer_name,
                                    'address1' => $him_dhl_shipping_address_return_address_one ?: $him_dhl_shipping_address_line_one,
                                    'address2' => $him_dhl_shipping_address_return_address_two ?: $him_dhl_shipping_address_line_two,
                                    'address3' => $him_dhl_shipping_address_return_address_three ?: $him_dhl_shipping_address_line_three,
                                    'city' => $him_dhl_shipping_address_return_city ?: $him_dhl_shipping_address_city,
                                    'state' => $him_dhl_shipping_address_return_state ?: $him_dhl_shipping_address_state,
                                    'district' => $him_dhl_shipping_address_return_district,
                                    'country' => $him_dhl_shipping_address_return_country ?: $him_dhl_shipping_address_country,
                                    'postCode' => $him_dhl_shipping_address_return_postcode ?: $him_dhl_shipping_address_postcode,
                                    'phone' => $him_dhl_shipping_address_return_phone ?: $him_dhl_shipping_address_phone,
                                    'email' => $him_dhl_shipping_address_return_email ?: $him_dhl_shipping_address_email,
                                ],
                                'shipmentID' => $him_dhl_order_shipment_id,
                                'returnMode' => $him_dhl_shipping_address_return_mode,
                                'deliveryConfirmationNo' => null,
                                'packageDesc' => (isset($him_dhl_shipping_package_description)) ? trim($him_dhl_shipping_package_description) : null,
                                'totalWeight' => (isset($him_dhl_shipping_weight)) ? (int) $him_dhl_shipping_weight : null,
                                'totalWeightUOM' => 'G',
                                'dimensionUOM' => 'cm',
                                'height' => null,
                                'length' => null,
                                'width' => null,
                                'customerReference1' => null,
                                'customerReference2' => null,
                                'productCode' => (isset($him_dhl_order_product_code)) ? $him_dhl_order_product_code : null,
                                'incoterm' => null,
                                'contentIndicator' => null,
                                'codValue' => $him_dhl_shipping_cash_on_delivery,
                                'insuranceValue' => $him_dhl_shipping_shipment_value_protection,
                                'freightCharge' => null,
                                'totalValue' => null,
                                'currency' => (isset($him_dhl_shipping_currency)) ? $him_dhl_shipping_currency : null,
                                'remarks' => ($him_dhl_shipping_remark) ? $him_dhl_shipping_remark : null,
                                'isMult' => $him_dhl_shipping_multi_pieces_shipment,
                                'isMpsEdit' => $is_mps_edit,
                                'deliveryOption' => ($him_dhl_shipping_multi_pieces_complete_del) ? $him_dhl_shipping_multi_pieces_complete_del : null,
                            ],
                        ],
                    ],
                ],
            ];

            if (($him_dhl_shipping_open_box == 'yes') && ($him_dhl_shipping_shipment_value_ppod == 'yes')) {
                $postArray['labelRequest']['bd']['shipmentItems']['0']['valueAddedServices'] = [
                    'valueAddedService' => [
                        [
                            'vasCode' => 'OBOX',
                        ],
                        [
                            'vasCode' => 'PPOD',
                        ],
                    ],
                ];
            } elseif ($him_dhl_shipping_open_box == 'yes') {
                $postArray['labelRequest']['bd']['shipmentItems']['0']['valueAddedServices'] = [
                    'valueAddedService' => [
                        [
                            'vasCode' => 'OBOX',
                        ],
                    ],
                ];
            } elseif ($him_dhl_shipping_shipment_value_ppod == 'yes') {
                $postArray['labelRequest']['bd']['shipmentItems']['0']['valueAddedServices'] = [
                    'valueAddedService' => [
                        [
                            'vasCode' => 'PPOD',
                        ],
                    ],
                ];
            }
            if ($him_dhl_shipping_multi_pieces_shipment == 'true') {
                foreach ($him_dhl_shipping_single_repeter_group as $p => $v) {
                    $postArray['labelRequest']['bd']['shipmentItems']['0']['shipmentPieces'][$p] = [
                        'pieceID' => $p + 1,
                        'announcedWeight' => [
                            'weight' => (isset($v['him_dhl_shipment_weight'])) ? (int) $v['him_dhl_shipment_weight'] : null,
                            'unit' => 'G',
                        ],
                        'codAmount' => (isset($v['him_dhl_shipment_billing_shipment_cash_on_del'])) ? floatval($v['him_dhl_shipment_billing_shipment_cash_on_del']) : null,
                        'insuranceAmount' => (isset($v['him_dhl_shipment_billing_shipment_insurance'])) ? floatval($v['him_dhl_shipment_billing_shipment_insurance']) : null,
                        'billingReference1' => (isset($v['him_dhl_shipment_billing_ref_1'])) ? $v['him_dhl_shipment_billing_ref_1'] : null,
                        'billingReference2' => (isset($v['him_dhl_shipment_billing_ref_2'])) ? $v['him_dhl_shipment_billing_ref_2'] : null,
                        'pieceDescription' => (isset($v['him_dhl_piecedescription'])) ? $v['him_dhl_piecedescription'] : null,
                    ];
                }
            }
            $postArray['labelRequest']['bd']['label'] = [
                'pageSize' => '400x600',
                'format' => $dhl_lable_format,
                'layout' => $dhl_lable_template,
            ];

            $postData = json_encode($postArray);
            $order->update_meta_data('him_dhl_shipping_lable_postData', sanitize_text_field($postData));

            // Log the request payload for debugging
            $this->him_dhl_order_log_msg("Label update request for order {$post_id}: " . $postData);

            $api_args = array(
                'headers' => $headers,
                'body' => $postData,
                'timeout' => 60,
                'sslverify' => false,
            );

            $apiResponse = wp_remote_post('https://api.dhlecommerce.dhl.com/rest/v2/Label/Edit', $api_args);
            $response_body = wp_remote_retrieve_body($apiResponse);

            // Only log the response if it's a success (code 200)
            $responseArray = json_decode($response_body, true);
            $resSts = $responseArray['labelResponse']['bd']['responseStatus']['code'] ?? null;
            if ($resSts === '200') {
                $this->him_dhl_order_log_msg($response_body);
            }

            $resBody = $responseArray['labelResponse']['bd'];

            if ($resSts === '200') {
                $himdhldeliveryConfirmationArray = [];
                $mpsContent = $resBody['labels'][0]['pieces'] ?? '';
                $ppodLabel = $resBody['labels'][0]['ppodLabel'] ?? '';

                if (!empty($mpsContent)) {
                    foreach ($mpsContent as $piece) {
                        if (!empty($piece['ppodLabel'])) {
                            $himdhldeliveryConfirmationArray[$post_id] = $piece['ppodLabel'];
                        }
                        $himdhldeliveryConfirmationArray[$piece['shipmentPieceID']] = $piece['content'];
                    }
                    $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                    $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                } elseif (!empty($ppodLabel)) {
                    $deliveryConfirmationNo = $resBody['labels'][0]['deliveryConfirmationNo'];
                    $base64stringtoimage = $resBody['labels'][0]['content'];
                    if (!empty($deliveryConfirmationNo) && !empty($base64stringtoimage)) {
                        $himdhldeliveryConfirmationArray[$deliveryConfirmationNo] = $base64stringtoimage;
                        $himdhldeliveryConfirmationArray[$post_id] = $ppodLabel;
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                    }
                } else {
                    $deliveryConfirmationNo = $resBody['labels'][0]['deliveryConfirmationNo'];
                    $base64stringtoimage = $resBody['labels'][0]['content'];
                    if (!empty($deliveryConfirmationNo) && !empty($base64stringtoimage)) {
                        $himdhldeliveryConfirmationArray[$deliveryConfirmationNo] = $base64stringtoimage;
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                        $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                    }
                }

                // Update isMpsEdit flag based on current MPS status
                if ($him_dhl_shipping_multi_pieces_shipment === 'false') {
                    $order->update_meta_data('him_dhl_order_ismpsedit_true_option', 'N');
                } else {
                    $order->update_meta_data('him_dhl_order_ismpsedit_true_option', 'Y');
                }
            } else {
                // Enhanced error extraction
                $error_messages = [];

                // Shipment-level
                if (!empty($resBody['responseStatus']['messageDetails'])) {
                    foreach ($resBody['responseStatus']['messageDetails'] as $detail) {
                        $error_messages[] = $detail['messageDetail'];
                    }
                }

                // Label-level and piece-level
                if (!empty($resBody['labels'])) {
                    foreach ($resBody['labels'] as $label) {
                        if (!empty($label['responseStatus']['messageDetails'])) {
                            foreach ($label['responseStatus']['messageDetails'] as $detail) {
                                $error_messages[] = $detail['messageDetail'];
                            }
                        }
                        if (!empty($label['pieces'])) {
                            foreach ($label['pieces'] as $piece) {
                                if (!empty($piece['responseStatus']['messageDetails'])) {
                                    foreach ($piece['responseStatus']['messageDetails'] as $detail) {
                                        $error_messages[] = $detail['messageDetail'];
                                    }
                                }
                            }
                        }
                    }
                }

                // Check if it's a duplicate warning and label exists
                $hasLabelContent = !empty($resBody['labels'][0]['content']) || !empty($resBody['labels'][0]['pieces']);

                if ($hasLabelContent && $this->is_duplicate_shipment_warning(implode(' ', $error_messages))) {
                    $order->update_meta_data('him_dhl_shipping_lable_warning', implode("\n", array_unique($error_messages)));

                    $himdhldeliveryConfirmationArray = [];
                    if (!empty($resBody['labels'][0]['pieces'])) {
                        foreach ($resBody['labels'][0]['pieces'] as $piece) {
                            if (!empty($piece['ppodLabel'])) {
                                $himdhldeliveryConfirmationArray[$post_id] = $piece['ppodLabel'];
                            }
                            $himdhldeliveryConfirmationArray[$piece['shipmentPieceID']] = $piece['content'];
                        }
                    } else {
                        $deliveryConfirmationNo = $resBody['labels'][0]['deliveryConfirmationNo'] ?? $post_id;
                        $himdhldeliveryConfirmationArray[$deliveryConfirmationNo] = $resBody['labels'][0]['content'];
                    }

                    $order->update_meta_data('him_dhl_shipping_lable_mps_content', $himdhldeliveryConfirmationArray);
                    $order->update_meta_data('him_dhl_shipping_lable_mps_content_dhl_lable_format', $dhl_lable_format);
                } else {
                    $error_string = !empty($error_messages)
                        ? implode("\n", array_unique($error_messages))
                        : 'Unknown error occurred';
                    $order->update_meta_data('him_dhl_shipping_lable_error_content', $error_string);
                }
            }

            // Save all meta changes
            $order->save();
        }

        /**
         * Cancel a DHL shipment label.
         *
         * @param int $post_id Order ID
         */
        private function cancel_label($post_id)
        {
            // Load order object
            $order = wc_get_order($post_id);
            if (!$order) {
                //$this->him_dhl_order_log_msg("Error: Could not load order {$post_id}");
                return;
            }

            // Get current user and required credentials
            $user_id = get_current_user_id();
            $accessToken = get_user_meta($user_id, 'dhlecommerce_auth_api_token', true);
            $pickup_account_meta_key = get_user_meta($user_id, 'dhl_pickup_account', true);
            $pickupAccountId = $this->validate_pickup_account_id(get_post_meta($pickup_account_meta_key, '_him_pickup_account_field', true));
            $soldToAccountId = get_user_meta($user_id, 'dhl_soldto_account', true);

            // Get shipment ID stored in order meta
            $shipmentID = $order->get_meta('him_dhl_order_shipment_id');
            if (empty($shipmentID)) {
                $this->him_dhl_order_log_msg("Error: No shipment ID found for order {$post_id}");
                return;
            }

            // Format message timestamp
            $messageDateTime = (new \DateTime('now', new \DateTimeZone('UTC')))->format('c');

            // Construct API payload
            $payload = [
                'deleteShipmentReq' => [
                    'hdr' => [
                        'messageType' => 'DELETESHIPMENT',
                        'messageDateTime' => $messageDateTime,
                        'accessToken' => $accessToken,
                        'messageVersion' => '1.4',
                        'messageLanguage' => 'en',
                    ],
                    'bd' => [
                        'pickupAccountId' => $pickupAccountId,
                        'soldToAccountId' => $soldToAccountId,
                        'shipmentItems' => [
                            [
                                'shipmentID' => $shipmentID,
                            ],
                        ],
                    ],
                ],
            ];

            $postData = json_encode($payload);

            // Log payload
            $this->him_dhl_order_log_msg("Delete Label Request for Order #{$post_id}: " . $postData);
            $order->update_meta_data('him_dhl_shipping_lable_postData', sanitize_text_field($postData));

            // Send API request
            $response = wp_remote_post('https://api.dhlecommerce.dhl.com/rest/v2/Label/Delete', [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'body' => $postData,
                'timeout' => 60,
                'sslverify' => false,
            ]);

            // Handle response
            $response_body = wp_remote_retrieve_body($response);
            $this->him_dhl_order_log_msg("Delete Label Response for Order #{$post_id}: " . $response_body);

            $response_data = json_decode($response_body, true);
            $status_code = $response_data['deleteShipmentResp']['bd']['responseStatus']['code'] ?? null;
            $message_detail = $response_data['deleteShipmentResp']['bd']['shipmentItems'][0]['responseStatus']['messageDetails'][0]['messageDetail'] ?? '';

            if (in_array($status_code, ['200', '201']) || stripos($message_detail, 'already been cancelled') !== false) {
                $order->update_meta_data('him_dhl_cancel_shipping_lable', 'Shipment cancellation is successful');
            } else {
                $order->update_meta_data('him_dhl_cancel_shipping_lable', $message_detail ?: 'Shipment cancellation failed');
            }

            $order->save();
        }

        /**
         * Show the meta box for shipment info on the order page
         *
         */
        public function him_dhl_show_lable()
        {
            // Get the order ID from the current context
            $him_dhl_order_page_id = $this->him_dhl_order_page_id();
            
            // Load the order object for HPOS compatibility
            $order = wc_get_order($him_dhl_order_page_id);
            if (!$order) {
                //echo '<p>' . esc_html__('Error: Could not load order.', 'dhl-ecommerce-apac') . '</p>';
                return;
            }

            // Retrieve meta using HPOS CRUD
            $him_dhl_shipping_lable_mps_content = $order->get_meta('him_dhl_shipping_lable_mps_content');
            $him_dhl_shipping_lable_mps_content_dhl_lable_format = $order->get_meta('him_dhl_shipping_lable_mps_content_dhl_lable_format');
            $him_dhl_cancel_shipping_lable = $order->get_meta('him_dhl_cancel_shipping_lable');
            $him_dhl_shipping_lable_error_content = $order->get_meta('him_dhl_shipping_lable_error_content');
            $him_dhl_shipping_lable_warning = $order->get_meta('him_dhl_shipping_lable_warning');
            $label_just_created = $order->get_meta('him_dhl_label_just_created');

            if ($him_dhl_cancel_shipping_lable) {
                echo '<p>' . esc_html($him_dhl_cancel_shipping_lable) . '</p>';
            }

            $has_label_content = !empty($him_dhl_shipping_lable_mps_content) && is_array($him_dhl_shipping_lable_mps_content);

            // Show success message only if label exists, hasn't been cancelled, and was just created
            if ($has_label_content && empty($him_dhl_cancel_shipping_lable) && $label_just_created === 'yes') {
                echo '<p class="him_dhl_lable_success_message" style="color: green; font-weight: bold;">' . 
                    esc_html__('Label created successfully', 'dhl-ecommerce-apac') . '</p>';
                // Clear the flag after displaying the message
                $order->update_meta_data('him_dhl_label_just_created', 'no');
            }

            // Show error only if it's a real error (no label content available)
            if (!empty($him_dhl_shipping_lable_error_content)) {
                echo '<div class="him_dhl_lable_error_message" style="overflow-wrap: anywhere; color: #a00; font-weight: 900;">';
                echo esc_html__('Error Details:', 'dhl-ecommerce-apac') . '<br>';
                $lines = explode("\n", $him_dhl_shipping_lable_error_content);
                foreach ($lines as $line) {
                    echo esc_html($line) . '<br>';
                }
                echo '</div>';
            }
                                
            // Show warning if we have both a warning and label content
            if (!empty($him_dhl_shipping_lable_warning) && $has_label_content) {
                echo '<p class="him_dhl_lable_warning_message" style="background-color: #ffffd5; padding: 10px; border-left: 4px solid #ffba00;">' . 
                    esc_html($him_dhl_shipping_lable_warning) . '</p>';
            }

            if ($has_label_content) {
                if ($him_dhl_cancel_shipping_lable == 'Shipment cancellation is successful') {
                    echo '<p style="display:none;">' . esc_html($him_dhl_cancel_shipping_lable) . '</p>';
                } else {
                    echo '<p class="dhl-him-action-btn">';
                        // Edit label action url
                        echo '<a class="button dhl-him-edit-lable-btn" href="javascript:void(0)">'.esc_html__('Edit Label', 'dhl-ecommerce-apac').'</a>';
                        // Delete label action url
                        echo '<input type="submit" class="button dhl_him_create_lable dhl-him-delete-lable-btn" name="dhl_him_create_lable" value="'.esc_attr__('Cancel Label', 'dhl-ecommerce-apac').'">';
                    echo '</p>';
                }

                foreach ($him_dhl_shipping_lable_mps_content as $mpsdeliveryconfirmnumber => $mpsdeliveryimagecontent) {
                    if ($him_dhl_shipping_lable_mps_content_dhl_lable_format == 'png') {
                        if ($mpsdeliveryconfirmnumber == $him_dhl_order_page_id) {
                            echo '<a download="' . esc_attr($mpsdeliveryconfirmnumber) . '-PPOD.' . esc_attr($him_dhl_shipping_lable_mps_content_dhl_lable_format) . '" href="data:image/png;base64,' . esc_attr($mpsdeliveryimagecontent) . '"><img class="him-dhl-lable-image" height="450" width="260" src="data:image/png;base64,' . esc_attr($mpsdeliveryimagecontent) . '" alt="'.esc_attr__('DHL Label', 'dhl-ecommerce-apac').'" /></a><br/><br/>';
                        } else {
                            echo '<a download="' . esc_attr($mpsdeliveryconfirmnumber) . '.' . esc_attr($him_dhl_shipping_lable_mps_content_dhl_lable_format) . '" href="data:image/png;base64,' . esc_attr($mpsdeliveryimagecontent) . '"><img class="him-dhl-lable-image" height="450" width="260" src="data:image/png;base64,' . esc_attr($mpsdeliveryimagecontent) . '" alt="'.esc_attr__('DHL Label', 'dhl-ecommerce-apac').'" /></a><br/><br/>';
                        }
                    } else {
                        if ($mpsdeliveryconfirmnumber == $him_dhl_order_page_id) {
                            echo '<a download="' . esc_attr($mpsdeliveryconfirmnumber) . '-PPOD.' . esc_attr($him_dhl_shipping_lable_mps_content_dhl_lable_format) . '" href="data:application/pdf;base64,' . esc_attr($mpsdeliveryimagecontent) . '">'.esc_html__('View PDF', 'dhl-ecommerce-apac').'</a><br/><br/>';
                        } else {
                            echo '<a download="' . esc_attr($mpsdeliveryconfirmnumber) . '.' . esc_attr($him_dhl_shipping_lable_mps_content_dhl_lable_format) . '" href="data:application/pdf;base64,' . esc_attr($mpsdeliveryimagecontent) . '">'.esc_html__('View PDF', 'dhl-ecommerce-apac').'</a><br/><br/>';
                        }
                    }
                }
            } else {
                echo '<p style="display:none;">'.esc_html__('There is no label available for this order.', 'dhl-ecommerce-apac').'</p>';
            }

            // Save any meta changes
            $order->save();
        }

    }
    new DHL_APAC_Order_Page_CreateShippingLabel();
}
