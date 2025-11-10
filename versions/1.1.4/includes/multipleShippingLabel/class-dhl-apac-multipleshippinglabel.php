<?php
/**
 * Plugin Name: DHL eCommerce APAC Multiple Shipping Label
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Alogleap Technologies Pvt Ltd DHL Ecommerce APAC
 * @since   1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('DHL_APAC_MultipleShippingLabel')) {

    class DHL_APAC_MultipleShippingLabel {

        public function __construct() {
            $is_hpos_enabled = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') &&
                \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

            if ($is_hpos_enabled) {
                add_filter('bulk_actions-woocommerce_page_wc-orders', [$this, 'him_dhl_downloads_bulk_actions_edit_product'], 999);
                add_filter('handle_bulk_actions-woocommerce_page_wc-orders', [$this, 'him_dhl_shipping_bulk_lable_action_edit_shop_order'], 10, 3);
                add_filter('woocommerce_shop_order_list_table_columns', [$this, 'dhl_him_add_order_label_column_header'], 30);
                add_action('woocommerce_shop_order_list_table_custom_column', [$this, 'dhl_him_add_order_label_column_content'], 10, 2);
            } else {
                add_filter('bulk_actions-edit-shop_order', [$this, 'him_dhl_downloads_bulk_actions_edit_product'], 999);
                add_filter('handle_bulk_actions-edit-shop_order', [$this, 'him_dhl_shipping_bulk_lable_action_edit_shop_order'], 10, 3);
                add_filter('manage_edit-shop_order_columns', [$this, 'dhl_him_add_order_label_column_header'], 30);
                add_action('manage_shop_order_posts_custom_column', [$this, 'dhl_him_add_order_label_column_content'], 10, 2);
            }

            add_action('admin_notices', [$this, 'display_bulk_label_process_notices']);
        }

        public function him_dhl_downloads_bulk_actions_edit_product($actions) {
            $actions['him_dhl_multipleShippinglable'] = __('DHLeCS Shipping Bulk Label Print', 'dhl-ecommerce-apac');
            $actions['him_dhl_multipleShippinglableprint'] = __('DHLeCS Shipping Bulk Label Re-Print', 'dhl-ecommerce-apac');
            return $actions;
        }

        public function him_dhl_shipping_bulk_lable_action_edit_shop_order($redirect_to, $action, $order_ids) {
            $order_ids = array_map('absint', $order_ids);
            $processed_orders = [];
            $error_orders = [];
            $generated_label_ids = [];

            if ($action === 'him_dhl_multipleShippinglableprint') {
                foreach ($order_ids as $order_id) {
                    $order = wc_get_order($order_id);
                    if (!$order) {
                        error_log("DHL_APAC: Print action - Order $order_id does not exist");
                        $error_orders[] = $order_id;
                        continue;
                    }

                    $label_form_data_saved = $order->get_meta('him_dhl_order_lable_form_data_save', true);
                    $existing_label = $order->get_meta('him_dhl_shipping_lable_mps_content', true);

                    if ($label_form_data_saved === 'yes' && !empty($existing_label)) {
                        $generated_label_ids[] = $order_id;
                    } else {
                        error_log("DHL_APAC: Order $order_id has no label to print");
                        $error_orders[] = $order_id;
                    }
                }

                if (!empty($error_orders)) {
                    set_transient('dhl_apac_error_orders', $error_orders, 300);
                }

                if (!empty($generated_label_ids)) {
                    return add_query_arg([
                        'him_dhl_multipleShippinglabledownload' => '1',
                        'him_dhl_downloadlable_orderID' => implode(',', $generated_label_ids),
                    ], $redirect_to);
                }

                return $redirect_to;
            }

            if ($action !== 'him_dhl_multipleShippinglable') {
                return $redirect_to;
            }

            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) {
                    error_log("DHL_APAC: Bulk action - Order $order_id does not exist");
                    $error_orders[] = $order_id;
                    continue;
                }

                error_log("DHL_APAC: Processing bulk label for order $order_id");

                $label_form_data_saved = $order->get_meta('him_dhl_order_lable_form_data_save', true);
                $existing_label = $order->get_meta('him_dhl_shipping_lable_mps_content', true);

                if ($label_form_data_saved === 'yes' && !empty($existing_label)) {
                    error_log("DHL_APAC: Order $order_id already has a label");
                    $generated_label_ids[] = $order_id;
                    continue;
                }

                try {
                    $result = dhl_apac_create_multipleorder_bulk_lable($order_id);
                    if ($result) {
                        error_log("DHL_APAC: Successfully created label for order $order_id");
                        $processed_orders[] = $order_id;
                        $order->update_meta_data('him_dhl_order_lable_form_data_save', 'yes');
                        $order->save();
                    } else {
                        error_log("DHL_APAC: Failed to create label for order $order_id");
                        $error_orders[] = $order_id;
                    }
                } catch (Exception $e) {
                    error_log("DHL_APAC: Exception while creating label for order $order_id: " . $e->getMessage());
                    $error_orders[] = $order_id;
                }
            }

            if (!empty($processed_orders)) {
                set_transient('dhl_apac_processed_orders', $processed_orders, 300);
            }

            if (!empty($error_orders)) {
                set_transient('dhl_apac_error_orders', $error_orders, 300);
            }

            $all_ready_ids = array_merge($processed_orders, $generated_label_ids);
            if (!empty($all_ready_ids)) {
                return add_query_arg([
                    'him_dhl_multipleShippinglabledownload' => '1',
                    'him_dhl_downloadlable_orderID' => implode(',', $all_ready_ids),
                ], $redirect_to);
            }

            return $redirect_to;
        }

        public function dhl_him_add_order_label_column_header($columns) {
            $new_columns = [];
            foreach ($columns as $key => $label) {
                $new_columns[$key] = $label;
                if ('order_total' === $key) {
                    $new_columns['dhl_product_weight'] = __('DHLeCS Weight', 'dhl-ecommerce-apac');
                    $new_columns['dhl_label_created'] = __('DHLeCS Shipping Label', 'dhl-ecommerce-apac');
                    $new_columns['dhl_tracking_number'] = __('DHLeCS Tracking', 'dhl-ecommerce-apac');
                }
            }
            return $new_columns;
        }

        public function dhl_him_add_order_label_column_content($column, $order_or_post_id) {
            $order = is_object($order_or_post_id) ? $order_or_post_id : wc_get_order($order_or_post_id);
            if (!$order) {
                return;
            }

            switch ($column) {
                case 'dhl_product_weight':
                    $weight = $order->get_meta('him_dhl_shipping_weight', true);
                    echo !empty($weight) && is_numeric($weight)
                        ? '<span style="color: green;">' . esc_html__('Y/A', 'dhl-ecommerce-apac') . '</span>'
                        : '<span style="color: red;">' . esc_html__('N/A', 'dhl-ecommerce-apac') . '</span>';
                    break;

                case 'dhl_label_created':
                    $saved = $order->get_meta('him_dhl_order_lable_form_data_save', true);
                    $label = $order->get_meta('him_dhl_shipping_lable_mps_content', true);
                    echo $saved === 'yes' && !empty($label)
                        ? '<span style="color: green;">' . esc_html__('Y/A', 'dhl-ecommerce-apac') . '</span>'
                        : '<span style="color: red;">' . esc_html__('N/A', 'dhl-ecommerce-apac') . '</span>';
                    break;

                case 'dhl_tracking_number':
                    $shipment_id = $order->get_meta('him_dhl_order_shipment_id', true);
                    echo !empty($shipment_id)
                        ? '<a href="' . esc_url('https://ecommerceportal.dhl.com/track/?ref=' . urlencode($shipment_id)) . '" target="_blank">' . esc_html($shipment_id) . '</a>'
                        : esc_html__('N/A', 'dhl-ecommerce-apac');
                    break;
            }
        }

        public function display_bulk_label_process_notices() {
            $processed_orders = get_transient('dhl_apac_processed_orders');
            $error_orders = get_transient('dhl_apac_error_orders');

            if (!empty($processed_orders)) {
                $count = count($processed_orders);
                $message = sprintf(
                    _n(
                        'Successfully processed shipping label for %d order.',
                        'Successfully processed shipping labels for %d orders.',
                        $count,
                        'dhl-ecommerce-apac'
                    ),
                    $count
                );
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
                delete_transient('dhl_apac_processed_orders');
            }

            if (!empty($error_orders)) {
                $message = sprintf(
                    __('Failed to process shipping labels for the following orders: %s', 'dhl-ecommerce-apac'),
                    esc_html(implode(', ', array_map('absint', $error_orders)))
                );
                echo '<div class="notice notice-error is-dismissible"><p>' . $message . '</p></div>';
                delete_transient('dhl_apac_error_orders');
            }
        }
    }

    new DHL_APAC_MultipleShippingLabel();
}
