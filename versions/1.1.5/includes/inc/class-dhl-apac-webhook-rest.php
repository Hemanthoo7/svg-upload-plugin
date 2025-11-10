<?php
if (!defined('ABSPATH')) exit;

/**
 * DHL APAC Webhook - HPOS FIXED Version
 * Updated: Oct 15, 2025 - Addresses order disappearing from admin grid
 */

/**
 * DHL APAC Event Mapping from JSON
 */
if (!function_exists('dhl_apac_event_mapping')) {
    function dhl_apac_event_mapping() {
        $file = plugin_dir_path(__DIR__) . '../dhl-events.json';
        if (!file_exists($file)) {
            dhl_apac_log("Event mapping JSON not found: {$file}");
            return [];
        }

        $json = file_get_contents($file);
        $data = json_decode($json, true);
        if (!is_array($data)) {
            dhl_apac_log("Invalid JSON in event mapping file: {$file}");
            return [];
        }

        return $data;
    }
}

/**
 * Get human-readable status from DHL event code
 */
if (!function_exists('dhl_apac_human_status_from_code')) {
    function dhl_apac_human_status_from_code($eventCode, $eventDesc = '') {
        $map = dhl_apac_event_mapping();
        return isset($map[$eventCode]) ? $map[$eventCode]['label'] : ($eventDesc ?: $eventCode);
    }
}

/**
 * Map DHL event code to WooCommerce order status
 */
if (!function_exists('dhl_apac_get_order_status_for_event_code')) {
    function dhl_apac_get_order_status_for_event_code($eventCode) {
        $map = dhl_apac_event_mapping();
        return $map[$eventCode]['wc_status'] ?? false;
    }
}

/**
 * Logger helper
 */
if (!function_exists('dhl_apac_log')) {
    function dhl_apac_log($msg){
        if(class_exists('WC_Logger')){
            $logger = new WC_Logger();
            $logger->add('dhl_apac_webhook', is_array($msg) || is_object($msg) ? print_r($msg,true) : $msg);
        }
    }
}

/**
 * ==========================================================
 * Register DHL WooCommerce Statuses - HPOS COMPATIBLE
 * ==========================================================
 */
function dhl_apac_register_statuses() {
    $map = dhl_apac_event_mapping();
    foreach ($map as $data) {
        if (empty($data['wc_status'])) continue;

        register_post_status($data['wc_status'], [
            'label' => $data['label'] ?? $data['eventCode'],
            'public' => true,
            'exclude_from_search' => false,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => _n_noop(
                "{$data['label']} <span class='count'>(%s)</span>",
                "{$data['label']} <span class='count'>(%s)</span>"
            ),
        ]);
    }
}
// Register very early so admin lists and HPOS queries see them
add_action('init', 'dhl_apac_register_statuses', 1);
add_action('woocommerce_loaded', 'dhl_apac_register_statuses', 1);

// --- Force register statuses early even before WooCommerce init (critical for HPOS) ---
if (function_exists('dhl_apac_register_statuses')) {
    dhl_apac_register_statuses();
}

/**
 * Add DHL statuses to WooCommerce order status dropdown
 */
add_filter('wc_order_statuses', function($order_statuses){
    $statuses = dhl_apac_event_mapping();
    foreach ($statuses as $slug => $data) {
        if (!empty($data['wc_status'])) {
            $order_statuses[$data['wc_status']] = $data['label'];
        }
    }
    return $order_statuses;
}, 10, 1);

/**
 * Ensure custom statuses are included in WooCommerce reporting and queries
 */
add_filter('woocommerce_reports_order_statuses', function($statuses) {
    $map = dhl_apac_event_mapping();
    foreach ($map as $data) {
        if (!empty($data['wc_status'])) {
            $status_slug = str_replace('wc-', '', $data['wc_status']);
            if (!in_array($status_slug, $statuses)) {
                $statuses[] = $status_slug;
            }
        }
    }
    return $statuses;
}, 10, 1);

/**
 * Include certain DHL statuses as "paid" if needed
 */
add_filter('woocommerce_order_is_paid_statuses', function($statuses) {
    $map = dhl_apac_event_mapping();
    $paid_event_codes = ['77123', '77206', '77015', '77178', '77090', '77093', '77223', '77222'];

    foreach ($paid_event_codes as $code) {
        if (isset($map[$code]['wc_status'])) {
            $status_slug = str_replace('wc-', '', $map[$code]['wc_status']);
            if (!in_array($status_slug, $statuses)) {
                $statuses[] = $status_slug;
            }
        }
    }
    return $statuses;
}, 10, 1);

/**
 * Dedicated event logger for request/response logs
 */
if (!function_exists('dhl_apac_event_log')) {
    function dhl_apac_event_log($msg) {
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->add('dhl-apac-webhook-events', is_array($msg) || is_object($msg) ? print_r($msg, true) : $msg);
        }
    }
}

if (!class_exists('DHL_APAC_Webhook_REST')) {
    class DHL_APAC_Webhook_REST {
        protected $namespace = 'dhl-apac/v1';
        protected $route     = '/webhook';

        public function __construct() {
            add_action('rest_api_init', [$this, 'register_routes']);
        }

        public function register_routes() {
            register_rest_route($this->namespace, $this->route, [
                'methods' => 'POST',
                'callback' => [$this, 'handle_webhook'],
                'permission_callback' => '__return_true',
            ]);
        }

        public function handle_webhook(WP_REST_Request $request) {
            $secret = get_option('dhl_apac_webhook_secret');
            if (empty($secret)) return $this->return_error('SECRET_MISSING', 'Webhook secret not configured', 500);

            $signature = $request->get_header('x-dhl-signature') ?? '';
            if (strpos($signature, ',') !== false) {
                $parts = explode(',', $signature);
                $signature = trim(end($parts)); // Only the real signature
            }

            $body = $request->get_body();
            // $expected = base64_encode(hash_hmac('sha256', $body, $secret, true));

            // if (!hash_equals($expected, $signature)) {
            //     dhl_apac_event_log([
            //         'error' => 'INVALID_SIGNATURE',
            //         'expected' => $expected,
            //         'received' => $signature
            //     ]);
            //     return $this->return_error('INVALID_SIGNATURE', 'Invalid signature', 403);
            // }

            // Calculate both versions of signature
            $expected_base64 = base64_encode(hash_hmac('sha256', $body, $secret, true));
            
            // Calculate both signature formats
            $expected_base64 = base64_encode(hash_hmac('sha256', $body, $secret, true));
            $expected_hex    = hash_hmac('sha256', $body, $secret); // default hex output

            // Normalize received signature (remove possible prefixes like "sha256=")
            $received_sig = trim(str_ireplace(['sha256=', 'hmac-sha256=', 'signature='], '', $signature));

            // Compare against both formats
            if (!hash_equals($expected_base64, $received_sig) && !hash_equals($expected_hex, $received_sig)) {
                dhl_apac_event_log([
                    'error' => 'INVALID_SIGNATURE',
                    'expected_base64' => $expected_base64,
                    'expected_hex' => $expected_hex,
                    'received' => $signature,
                    'note' => 'Signature mismatch - tried both base64 and hex formats'
                ]);
                return $this->return_error('INVALID_SIGNATURE', 'Invalid signature', 403);
            }

            // ✅ Optional: Log which format matched
            if (hash_equals($expected_base64, $received_sig)) {
                dhl_apac_event_log('✅ Signature matched base64 format (expected ELR/DHL standard)');
            } elseif (hash_equals($expected_hex, $received_sig)) {
                dhl_apac_event_log('✅ Signature matched hex format (Postman/custom sender)');
            }


            // Log the raw request body and headers
            dhl_apac_event_log([
                'timestamp'         => current_time('mysql'),
                'type'              => 'Webhook Signature Debug',
                'incoming_signature'=> $signature,
                'calculated_signature'=> $expected,
                'body_raw'          => $body,
                'body_length'       => strlen($body),
                'secret_length'     => strlen($secret)
            ]);

            dhl_apac_event_log([
                'headers_received' => $request->get_headers()
            ]);

            // if (!is_string($signature) || !hash_equals($expected, $signature)) {
            //     dhl_apac_event_log("Invalid signature. Expected: {$expected}, Received: {$signature}");
            //     return $this->return_error('INVALID_SIGNATURE', 'Invalid or missing signature', 403);
            // }

            $data = json_decode($body, true);
            if (!is_array($data)) return $this->return_error('INVALID_JSON', 'Invalid JSON', 400);

            $responses = [];
            if (isset($data['pushTrackItemRequest']) || isset($data['shipment'])) {
                $data = [$data];
            }

            foreach ($data as $item) {
                if (isset($item['pushTrackItemRequest'])) {
                    $response = $this->handle_mq_payload($item['pushTrackItemRequest']);
                } else {
                    $response = $this->process_single_event($item);
                }

                $responses[] = $response->get_data();
            }

            $final_response = new WP_REST_Response($responses, 200);

            // Log structured response
            dhl_apac_event_log([
                'timestamp' => current_time('mysql'),
                'type' => 'Webhook Response',
                'response' => $responses
            ]);

            return $final_response;
        }

        private function return_error($code, $message, $http_status) {
            dhl_apac_log("Webhook error: {$message}");
            return new WP_REST_Response(['status'=>'ERROR','code'=>$code,'message'=>$message], $http_status);
        }

        /**
         * HPOS-safe order lookup - FIXED VERSION
         * Forces explicit 'type' parameter for HPOS compatibility
         */
        private function find_order_ids_by_shipment_id($shipmentId) {
            global $wpdb;
            if (!$shipmentId) return [];

            $shipmentIdClean = trim(strtoupper($shipmentId));
            if ($shipmentIdClean === '') return [];

            dhl_apac_log("Looking for orders with shipmentID: {$shipmentIdClean}");

            // HPOS-first lookup with explicit type parameter
            try {
                $order_ids = wc_get_orders([
                    'type'       => 'shop_order',  // CRITICAL: Required for HPOS
                    'meta_key'   => 'him_dhl_order_shipment_id',
                    'meta_value' => $shipmentIdClean,
                    'return'     => 'ids',
                    'limit'      => -1,
                ]);
                if (!empty($order_ids)) {
                    dhl_apac_log("HPOS wc_get_orders found: " . implode(',', $order_ids));
                    return array_map('intval', (array)$order_ids);
                }
            } catch (Throwable $e) {
                dhl_apac_log("HPOS wc_get_orders failed: " . $e->getMessage());
            }

            // Legacy fallback for backwards compatibility
            $pm_table = $wpdb->postmeta;
            $sql = $wpdb->prepare(
                "SELECT post_id FROM {$pm_table} WHERE meta_key = %s AND UPPER(meta_value) = %s",
                'him_dhl_order_shipment_id',
                $shipmentIdClean
            );
            $rows = $wpdb->get_col($sql);
            if (!empty($rows)) {
                dhl_apac_log("Legacy postmeta found: " . implode(',', $rows));
                return array_map('intval', $rows);
            }

            dhl_apac_log("No order found for shipmentID: {$shipmentIdClean}");
            return [];
        }

        private function handle_mq_payload(array $payload) {
            $shipments = $payload['bd']['shipmentItems'] ?? [];
            $responses = [];
            $tz = new DateTimeZone('Asia/Kuala_Lumpur');

            // Iterate each shipment item (each may correspond to one or many orders)
            foreach ($shipments as $shipment) {
                // Shipment item may contain comma-separated ids; keep compatible with existing behaviour
                $shipmentIds = array_map('trim', explode(',', $shipment['shipmentID'] ?? ''));
                $trackingIDs  = array_map('trim', explode(',', $shipment['trackingID'] ?? ''));
                $events       = $shipment['events'] ?? [];

                foreach ($shipmentIds as $index => $shipmentId) {
                    if ($shipmentId === '') continue;

                    // Corresponding tracking id, fallback to shipmentId
                    $trackingID = $trackingIDs[$index] ?? $shipmentId;

                    // Find orders for this shipment id
                    $order_ids = $this->find_order_ids_by_shipment_id($shipmentId);

                    if (empty($order_ids)) {
                        $responses[] = [
                            'shipmentID' => $shipmentId,
                            'trackingID' => $trackingID,
                            'responseStatus' => ['code'=>'422','message'=>'ERROR','messageDetails'=>['messageDetail'=>'shipmentID not found']]
                        ];
                        continue;
                    }

                    // Build a per-shipment payload snapshot (optional but useful)
                    $per_shipment_payload = [
                        'pushTrackItemRequest' => [
                            'hdr' => $payload['hdr'] ?? [],
                            'bd'  => ['shipmentItems' => [$shipment]]
                        ]
                    ];

                    // Process events for each order; pass the specific shipmentId/tracking and per-shipment payload
                    foreach ($order_ids as $order_id) {
                        $this->process_order_events($order_id, $events, $per_shipment_payload, $shipmentId, $trackingID);
                    }

                    $responses[] = [
                        'shipmentID' => $shipmentId,
                        'trackingID' => $trackingID,
                        'responseStatus' => ['code'=>'200','message'=>'SUCCESS','messageDetails'=>['messageDetail'=>null]]
                    ];
                }
            }

            return new WP_REST_Response([
                'pushTrackingResponse' => [
                    'hdr' => [
                        'messageType' => 'PUSHTRACKITEM',
                        'messageDateTime' => (new DateTime('now',$tz))->format('Y-m-d\TH:i:sP'),
                        'messageVersion' => '1.0',
                        'messageLanguage' => 'en'
                    ],
                    'bd' => ['shipmentItems'=>$responses,'responseStatus'=>['code'=>'200','message'=>'SUCCESS']]
                ]
            ], 200);
        }

        private function process_single_event($body) {
            $shipmentIds = explode(',', $body['shipment']['shipmentId'] ?? '');
            $events = $body['events'] ?? [];
            $responses = [];

            foreach ($shipmentIds as $shipmentId) {
                $shipmentId = trim($shipmentId);
                if (!$shipmentId) continue;

                $order_ids = $this->find_order_ids_by_shipment_id($shipmentId);
                if (empty($order_ids)) {
                    $responses[] = [
                        'shipmentId' => $shipmentId,
                        'status' => 'ERROR',
                        'message' => "Order not found for shipmentId: {$shipmentId}"
                    ];
                    continue;
                }

                foreach ($order_ids as $order_id) {
                    $this->process_order_events($order_id, $events, $body);
                }

                $responses[] = [
                    'shipmentId' => $shipmentId,
                    'orderIds' => $order_ids,
                    'status' => 'SUCCESS',
                    'eventsProcessed' => $events
                ];
            }

            return new WP_REST_Response([
                'status' => 'SUCCESS',
                'shipments' => $responses
            ], 200);
        }
        
        /**
         * CRITICAL HPOS FIX: Force order sync after status updates
         *
         * @param int $order_id
         * @param array $events
         * @param array $perShipmentPayload  - the payload snapshot specific to this shipment (optional)
         * @param string|null $shipmentId   - canonical shipment id for these events
         * @param string|null $trackingID    - tracking id (optional)
         */
        private function process_order_events($order_id, $events, $perShipmentPayload = [], $shipmentId = null, $trackingID = null) {
            global $wpdb;
            $order = wc_get_order($order_id);
            if (!$order) {
                dhl_apac_log("Order #{$order_id} not found");
                return;
            }

            foreach ($events as $event) {
                $eventCode = $event['status'] ?? ($event['vendorPrimaryEventCode'] ?? '');
                $eventDesc = $event['description'] ?? ($event['vendorPrimaryEventDesc'] ?? '');
                $occurredAt = $event['dateTime'] ?? ($event['occurredAt'] ?? current_time('mysql'));

                $human_status = dhl_apac_human_status_from_code($eventCode, $eventDesc);
                $wc_status    = dhl_apac_get_order_status_for_event_code($eventCode);

                // Use per-shipment payload if present, otherwise keep the full payload (you may adapt)
                if (!empty($perShipmentPayload)) {
                    $order->update_meta_data('_dhl_apac_full_payload', wp_json_encode($perShipmentPayload));
                    update_post_meta($order_id, '_dhl_apac_full_payload', wp_json_encode($perShipmentPayload));
                } else {
                    // keep compatibility: you may want to store the original full payload elsewhere
                    $order->update_meta_data('_dhl_apac_full_payload', wp_json_encode($event));
                    update_post_meta($order_id, '_dhl_apac_full_payload', wp_json_encode($event));
                }

                $order->update_meta_data('_dhl_apac_last_event_code', $eventCode);
                $order->update_meta_data('_dhl_apac_status', $human_status);
                $order->update_meta_data('_dhl_apac_last_event_desc', $human_status);
                $order->update_meta_data('_dhl_apac_last_event_at', $occurredAt);

                update_post_meta($order_id, '_dhl_apac_last_event_code', $eventCode);
                update_post_meta($order_id, '_dhl_apac_status', $human_status);
                update_post_meta($order_id, '_dhl_apac_last_event_desc', $human_status);
                update_post_meta($order_id, '_dhl_apac_last_event_at', $occurredAt);

                // Use the explicit shipmentId argument if provided; do NOT fallback to the first shipment in payload
                $maybeShipmentId = $shipmentId ?? ($event['shipmentId'] ?? null);
                if ($maybeShipmentId) {
                    $canonical = trim(strtoupper($maybeShipmentId));

                    // MERGE: keep existing shipment ids and append unique new one(s)
                    $existing = $order->get_meta('him_dhl_order_shipment_id', true);
                    if ($existing) {
                        // normalize to an array
                        $existingArr = array_filter(array_map('trim', explode(',', $existing)));
                        $existingArr = array_map('strtoupper', $existingArr);
                    } else {
                        $existingArr = [];
                    }

                    if (!in_array($canonical, $existingArr)) {
                        $existingArr[] = $canonical;
                    }

                    // store as comma-separated string (keep legacy format) but unique
                    $finalValue = implode(',', $existingArr);

                    $order->update_meta_data('him_dhl_order_shipment_id', $finalValue);
                    update_post_meta($order_id, 'him_dhl_order_shipment_id', $finalValue); // legacy sync
                }

                // Add order note with event & optional tracking
                $note = "DHL event: {$human_status} ({$eventCode}) at {$occurredAt}";
                if (!empty($trackingID)) {
                    $note .= " — Tracking: {$trackingID}";
                }
                $order->add_order_note($note);

                // Set WC status and legacy post_status
                if ($wc_status) {
                    try {
                        $status_slug = str_replace('wc-', '', $wc_status);
                        if (strlen($status_slug) > 17) {
                            dhl_apac_log("WARNING: Status slug '{$status_slug}' is too long");
                            $status_slug = substr($status_slug, 0, 17);
                        }
                        dhl_apac_log("Updating order #{$order_id} to status: {$status_slug}");
                        $order->set_status($status_slug);

                        // legacy post_status + update times
                        $legacy_status = $wc_status;
                        $wpdb->update(
                            $wpdb->posts,
                            [
                                'post_status'       => $legacy_status,
                                'post_modified'     => current_time('mysql'),
                                'post_modified_gmt' => gmdate('Y-m-d H:i:s'),
                            ],
                            ['ID' => $order_id],
                            ['%s', '%s', '%s'],
                            ['%d']
                        );
                    } catch (Throwable $t) {
                        dhl_apac_log("Failed to update order #{$order_id} status: " . $t->getMessage());
                    }
                }
            } // end events loop

            // Save and force HPOS sync
            try {
                $order->save();
                dhl_apac_log("Order #{$order_id} saved successfully");
                $this->force_hpos_sync($order_id, $order);
            } catch (Throwable $e) {
                dhl_apac_log("Failed to save order #{$order_id}: " . $e->getMessage());
            }
        }

        /**
         * HPOS Sync Fix - Forces order to appear in admin grid
         */
        private function force_hpos_sync($order_id, $order) {
            global $wpdb;
            
            // Check if HPOS is enabled
            $hpos_enabled = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && 
                           method_exists('\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled') &&
                           \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

            if (!$hpos_enabled) {
                dhl_apac_log("HPOS not enabled, skipping sync for order #{$order_id}");
                return;
            }

            dhl_apac_log("HPOS enabled - syncing order #{$order_id}");

            // Method 1: Use WooCommerce DataSynchronizer if available
            try {
                if (class_exists('\Automattic\WooCommerce\DataSynchronizer') && function_exists('wc_get_container')) {
                    $syncer = wc_get_container()->get('\Automattic\WooCommerce\DataSynchronizer');
                    if (method_exists($syncer, 'sync_order')) {
                        $syncer->sync_order($order_id);
                        dhl_apac_log("DataSynchronizer sync completed for order #{$order_id}");
                    }
                }
            } catch (Throwable $e) {
                dhl_apac_log("DataSynchronizer failed: " . $e->getMessage());
            }

            // Method 2: Verify HPOS table entry exists, create if missing
            $wc_orders_table = $wpdb->prefix . 'wc_orders';
            $hpos_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, status FROM {$wc_orders_table} WHERE id = %d",
                $order_id
            ));

            if (!$hpos_row) {
                // Order missing from HPOS table - insert manually
                dhl_apac_log("Order #{$order_id} missing from wc_orders - inserting");
                
                $current_status = $order->get_status();
                $insert_result = $wpdb->insert(
                    $wc_orders_table,
                    [
                        'id'               => $order_id,
                        'status'           => 'wc-' . $current_status,
                        'type'             => 'shop_order',
                        'date_created_gmt' => gmdate('Y-m-d H:i:s'),
                        'date_updated_gmt' => gmdate('Y-m-d H:i:s'),
                    ],
                    ['%d', '%s', '%s', '%s', '%s']
                );
                
                if ($insert_result) {
                    dhl_apac_log("Successfully inserted order #{$order_id} into HPOS table");
                } else {
                    dhl_apac_log("Failed to insert order #{$order_id} into HPOS table: " . $wpdb->last_error);
                }
            } else {
                // Update existing HPOS record status
                $current_status = $order->get_status();
                $expected_status = 'wc-' . $current_status;
                
                if ($hpos_row->status !== $expected_status) {
                    $update_result = $wpdb->update(
                        $wc_orders_table,
                        ['status' => $expected_status, 'date_updated_gmt' => gmdate('Y-m-d H:i:s')],
                        ['id' => $order_id],
                        ['%s', '%s'],
                        ['%d']
                    );
                    
                    if ($update_result !== false) {
                        dhl_apac_log("Updated HPOS order #{$order_id} status: {$hpos_row->status} → {$expected_status}");
                    }
                }
            }

            // Method 3: Final verification
            $verify_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, status, date_updated_gmt FROM {$wc_orders_table} WHERE id = %d",
                $order_id
            ));
            
            if ($verify_row) {
                dhl_apac_log("HPOS sync verified - Order #{$order_id} status: {$verify_row->status}");
            } else {
                dhl_apac_log("HPOS sync FAILED - Order #{$order_id} still missing from admin grid");
            }
        }
    }
}

new DHL_APAC_Webhook_REST();

/**
 * Migration function to fix orders with old/invalid DHL statuses
 */
if (!function_exists('dhl_apac_migrate_order_statuses')) {
    function dhl_apac_migrate_order_statuses() {
        global $wpdb;
        
        $status_migration = [
            'wc-dhl-ready-for-pickup' => 'wc-dhl-ready',
            'wc-dhl-picked-up' => 'wc-dhl-picked',
            'wc-dhl-pickup-failed' => 'wc-dhl-pkup-fail',
            'wc-dhl-arrived-facility' => 'wc-dhl-arrived',
            'wc-dhl-out-for-delivery' => 'wc-dhl-out-deliv',
            'wc-dhl-cod-deposited' => 'wc-dhl-cod-dep',
            'wc-dhl-cod-remitted' => 'wc-dhl-cod-rem',
            'wc-dhl-failed-delivery' => 'wc-dhl-fail-deliv',
            'wc-dhl-return-processed' => 'wc-dhl-ret-proc',
            'wc-dhl-return-ofd' => 'wc-dhl-ret-ofd',
            'wc-dhl-return-delivered' => 'wc-dhl-ret-deliv',
        ];
        
        $updated_count = 0;
        $wc_orders_tbl = $wpdb->prefix . 'wc_orders';
        
        // Check if HPOS is enabled
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wc_orders_tbl)) === $wc_orders_tbl) {
            dhl_apac_log("HPOS migration: Starting migration for wc_orders table");
            
            foreach ($status_migration as $old_status => $new_status) {
                $result = $wpdb->update(
                    $wc_orders_tbl,
                    ['status' => $new_status],
                    ['status' => $old_status],
                    ['%s'],
                    ['%s']
                );
                
                if ($result !== false && $result > 0) {
                    $updated_count += $result;
                    dhl_apac_log("HPOS migration: Updated {$result} orders from {$old_status} to {$new_status}");
                }
            }
        }
        
        // Also update legacy posts table
        dhl_apac_log("Legacy migration: Starting migration for wp_posts table");
        foreach ($status_migration as $old_status => $new_status) {
            $result = $wpdb->update(
                $wpdb->posts,
                ['post_status' => $new_status],
                ['post_status' => $old_status, 'post_type' => 'shop_order'],
                ['%s'],
                ['%s', '%s']
            );
            
            if ($result !== false && $result > 0) {
                $updated_count += $result;
                dhl_apac_log("Legacy migration: Updated {$result} orders from {$old_status} to {$new_status}");
            }
        }
        
        dhl_apac_log("Migration complete: Total {$updated_count} order statuses updated");
        return $updated_count;
    }
}