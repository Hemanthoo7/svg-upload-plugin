<?php
/**
 * Plugin Name: DHL Ecommerce APAC
 * Description: Pickup Account Custom Post Type for DHL Ecommerce APAC.
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * 
 * @package Algoleap Technologies Pvt Ltd DHL Ecommerce APAC
 * @since   1.0
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('DHL_APAC_Custom_Post_Types')) {

    class DHL_APAC_Custom_Post_Types {

        /**
         * Constructor: Hook into init
         */
        public function __construct() {
            add_action('init', [$this, 'register_pickup_account_post_type']);
        }

        /**
         * Register the Pickup Account custom post type
         */
        public function register_pickup_account_post_type() {
            $labels = [
                'name'               => _x('Pickup Account Information', 'Post type general name', 'dhl-ecommerce-apac'),
                'singular_name'      => _x('Pickup Account', 'Post type singular name', 'dhl-ecommerce-apac'),
                'menu_name'          => __('Manage Pickup Accounts', 'dhl-ecommerce-apac'),
                'name_admin_bar'     => __('Pickup Account', 'dhl-ecommerce-apac'),
                'add_new'            => __('Add New', 'dhl-ecommerce-apac'),
                'add_new_item'       => __('Add New Pickup Account', 'dhl-ecommerce-apac'),
                'new_item'           => __('New Pickup Account', 'dhl-ecommerce-apac'),
                'edit_item'          => __('Edit Pickup Account', 'dhl-ecommerce-apac'),
                'view_item'          => __('View Pickup Account', 'dhl-ecommerce-apac'),
                'all_items'             => __('Manage Pickup Account', 'dhl-ecommerce-apac'),
                'search_items'       => __('Search Pickup Accounts', 'dhl-ecommerce-apac'),
                'parent_item_colon'  => __('Parent Pickup Account:', 'dhl-ecommerce-apac'),
                'not_found'          => __('No pickup accounts found.', 'dhl-ecommerce-apac'),
                'not_found_in_trash' => __('No pickup accounts found in Trash.', 'dhl-ecommerce-apac'),
            ];

            $args = [
                'labels'             => $labels,
                'description'        => __('Pickup Account Custom Post Type.', 'dhl-ecommerce-apac'),
                'public'             => true,
                'publicly_queryable' => false,
                'show_ui'            => true,
                'show_in_menu'       => true,
                'menu_icon'          => 'dashicons-admin-multisite',
                'query_var'          => false,
                'rewrite'            => ['slug' => 'him_pickup_account'],
                'capability_type'    => 'post',
                'has_archive'        => true,
                'hierarchical'       => true,
                'menu_position'      => 999,
                'show_in_rest'       => false,
                'supports'           => ['title'],
            ];

            register_post_type('him_pickup_account', $args);
        }
    }

    new DHL_APAC_Custom_Post_Types();
}

/**
 * Flush rewrite rules on activation
 */
function dhl_apac_plugin_activate() {
    (new DHL_APAC_Custom_Post_Types())->register_pickup_account_post_type();
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'dhl_apac_plugin_activate');

/**
 * Flush rewrite rules on deactivation
 */
function dhl_apac_plugin_deactivate() {
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'dhl_apac_plugin_deactivate');
