<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Creates booking records for eligible rental orders at classic checkout.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Booking_Creation_Service {

    /**
     * WooCommerce order metadata keys used to preserve checkout snapshots.
     */
    const APPLICATION_META_KEY = '_pt_erm_application_id';
    const APPLICATION_STATUS_META_KEY = '_pt_erm_application_status_snapshot';
    const SCHEDULING_MODE_META_KEY = '_pt_erm_scheduling_mode';

    /**
     * Retry hook and action scheduler group.
     */
    const RETRY_HOOK = 'pt_erm_retry_booking_creation';
    const RETRY_GROUP = 'pt-erm-bookings';

    /**
     * Maximum scheduled retries after synchronous creation fails.
     */
    const MAX_RETRIES = 5;

    /**
     * Register classic checkout creation and retry handlers.
     *
     * @return void
     */
    public static function init() {

        add_action(
            'woocommerce_checkout_create_order',
            array( __CLASS__, 'snapshot_scheduling_mode' ),
            10,
            2
        );
        add_action(
            'woocommerce_checkout_order_processed',
            array( __CLASS__, 'create_from_checkout' ),
            20,
            3
        );
        add_action(
            self::RETRY_HOOK,
            array( __CLASS__, 'retry_order' ),
            10,
            1
        );
        add_action(
            'woocommerce_admin_order_data_after_order_details',
            array( __CLASS__, 'render_retry_control' )
        );
        add_action(
            'admin_post_pt_erm_manual_retry_booking_creation',
            array( __CLASS__, 'manual_retry_order' )
        );
        add_action(
            'admin_notices',
            array( __CLASS__, 'render_retry_notice' )
        );
    }

    /**
     * Capture the configured scheduling mode before a rental order is saved.
     *
     * @param WC_Order $order Order being created.
     * @param array    $data  Checkout data.
     * @return void
     */
    public static function snapshot_scheduling_mode( $order, $data ) {

        if (
            ! $order instanceof WC_Order
            || ! function_exists( 'WC' )
            || ! WC()
            || ! WC()->cart
            || $order->get_meta( self::SCHEDULING_MODE_META_KEY, true )
        ) {
            return;
        }

        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if (
                is_array( $cart_item )
                && ! empty( $cart_item['pt_erm_rental'] )
            ) {
                $order->update_meta_data(
                    self::SCHEDULING_MODE_META_KEY,
                    PT_ERM_Admin_Settings::get_scheduling_mode()
                );
                return;
            }
        }

    }

    /**
     * Synchronously create the booking after classic checkout has saved its order items.
     *
     * @param int      $order_id Order ID.
     * @param array    $posted_data Checkout post data.
     * @param WC_Order $order Order.
     * @return void
     */
    public static function create_from_checkout( $order_id, $posted_data, $order ) {

        try {
            if ( ! $order instanceof WC_Order || absint( $order_id ) !== absint( $order->get_id() ) ) {
                self::log_error(
                    absint( $order_id ),
                    new WP_Error( 'invalid_checkout_order', __( 'The checkout order could not be loaded for booking creation.', 'pt-equipment-rental-manager' ) )
                );
                throw new Exception( __( 'The checkout order could not be loaded for booking creation.', 'pt-equipment-rental-manager' ) );
            }

            $result = self::create_booking( $order );

            if ( is_wp_error( $result ) ) {
                self::handle_failure( $order, $result );
                throw new Exception( $result->get_error_message() );
            }

            if ( empty( $result['booking_id'] ) ) {
                return;
            }

            self::clear_failure_state( $order );
        } finally {
            PT_ERM_Rental_Availability::release_locks();
        }
    }

    /**
     * Retry booking creation for a saved WooCommerce order.
     *
     * @param int $order_id Order ID.
     * @return void
     */
    public static function retry_order( $order_id ) {

        $order_id = absint( $order_id );
        $order    = function_exists( 'wc_get_order' )
            ? wc_get_order( $order_id )
            : false;

        if ( ! $order instanceof WC_Order ) {
            self::log_error(
                $order_id,
                new WP_Error( 'retry_order_not_found', __( 'The WooCommerce order for a booking retry could not be found.', 'pt-equipment-rental-manager' ) )
            );
            return;
        }

        if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
            return;
        }

        $result = self::create_booking( $order );

        if ( is_wp_error( $result ) ) {
            self::handle_failure( $order, $result );
            return;
        }

        if ( empty( $result['booking_id'] ) ) {
            return;
        }

        self::clear_failure_state( $order );
    }

    /**
     * Show an authorized manual retry control on an order with a recorded failure.
     *
     * @param WC_Order $order Order.
     * @return void
     */
    public static function render_retry_control( $order ) {

        if (
            ! current_user_can( 'manage_woocommerce' ) ||
            ! $order instanceof WC_Order ||
            ! $order->get_meta( '_pt_erm_booking_creation_error', true )
        ) {
            return;
        }

        if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
            echo '<p class="notice notice-warning inline"><span>' . esc_html__( 'This order is cancelled or refunded. PT ERM will not create a rental booking for it.', 'pt-equipment-rental-manager' ) . '</span></p>';
            return;
        }

        $booking = PT_ERM_Booking_Repository::get_booking_by_order_id( $order->get_id() );

        if ( is_wp_error( $booking ) ) {
            echo '<p class="notice notice-error inline"><span>' . esc_html( $booking->get_error_message() ) . '</span></p>';
            return;
        }

        if ( is_array( $booking ) ) {
            return;
        }
        ?>
        <section class="pt-erm-booking-retry">
            <h2><?php esc_html_e( 'Rental booking creation needs attention', 'pt-equipment-rental-manager' ); ?></h2>
            <p><?php esc_html_e( 'The WooCommerce order is preserved. PT ERM can retry creating its rental booking without changing order or payment status.', 'pt-equipment-rental-manager' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="pt_erm_manual_retry_booking_creation">
                <input type="hidden" name="order_id" value="<?php echo esc_attr( $order->get_id() ); ?>">
                <?php wp_nonce_field( 'pt_erm_manual_retry_booking_creation_' . $order->get_id(), 'pt_erm_booking_retry_nonce' ); ?>
                <?php submit_button( __( 'Retry rental booking creation', 'pt-equipment-rental-manager' ), 'secondary', 'submit', false ); ?>
            </form>
        </section>
        <?php
    }

    /**
     * Retry booking creation after an authorized administrator request.
     *
     * @return void
     */
    public static function manual_retry_order() {

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You are not allowed to retry rental booking creation.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }

        $order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] )
            ? absint( wp_unslash( $_POST['order_id'] ) )
            : 0;
        if ( ! $order_id ) {
            wp_die( esc_html__( 'A valid WooCommerce order is required.', 'pt-equipment-rental-manager' ), '', array( 'response' => 400 ) );
        }
        check_admin_referer( 'pt_erm_manual_retry_booking_creation_' . $order_id, 'pt_erm_booking_retry_nonce' );

        $order = wc_get_order( $order_id );
        if ( ! $order instanceof WC_Order ) {
            wp_die( esc_html__( 'The WooCommerce order could not be found.', 'pt-equipment-rental-manager' ), '', array( 'response' => 404 ) );
        }

        if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
            self::redirect_after_manual_retry( $order, 'closed' );
        }

        $existing = PT_ERM_Booking_Repository::get_booking_by_order_id( $order_id );
        if ( is_wp_error( $existing ) ) {
            self::log_error( $order_id, $existing );
            self::redirect_after_manual_retry( $order, 'error' );
        }
        if ( is_array( $existing ) ) {
            self::clear_failure_state( $order );
            self::redirect_after_manual_retry( $order, 'updated' );
        }
        if ( ! $order->get_meta( '_pt_erm_booking_creation_error', true ) ) {
            wp_die( esc_html__( 'This order does not have a recorded booking creation failure.', 'pt-equipment-rental-manager' ), '', array( 'response' => 400 ) );
        }

        $order->delete_meta_data( '_pt_erm_booking_creation_attempts' );
        $order->delete_meta_data( '_pt_erm_booking_creation_retries_exhausted' );
        $order->save();
        $result = self::create_booking( $order );

        if ( is_wp_error( $result ) ) {
            self::handle_failure( $order, $result );
            self::redirect_after_manual_retry( $order, 'error' );
        }

        if ( ! empty( $result['booking_id'] ) ) {
            self::clear_failure_state( $order );
        }
        self::redirect_after_manual_retry( $order, 'updated' );
    }

    /**
     * Display the outcome of a manual retry on the WooCommerce admin screen.
     *
     * @return void
     */
    public static function render_retry_notice() {

        if (
            ! current_user_can( 'manage_woocommerce' ) ||
            empty( $_GET['pt_erm_booking_retry'] ) ||
            ! is_scalar( $_GET['pt_erm_booking_retry'] )
        ) {
            return;
        }

        $notice = sanitize_key( wp_unslash( $_GET['pt_erm_booking_retry'] ) );
        if ( ! in_array( $notice, array( 'updated', 'error', 'closed' ), true ) ) {
            return;
        }
        $class = 'updated' === $notice
            ? 'notice-success'
            : ( 'closed' === $notice ? 'notice-warning' : 'notice-error' );
        $text  = 'updated' === $notice
            ? __( 'The PT ERM booking retry completed.', 'pt-equipment-rental-manager' )
            : ( 'closed' === $notice
                ? __( 'A cancelled or refunded order is not eligible for rental booking creation.', 'pt-equipment-rental-manager' )
                : __( 'The PT ERM booking retry failed. Review the order note and WooCommerce logs.', 'pt-equipment-rental-manager' ) );
        ?>
        <div class="notice <?php echo esc_attr( $class ); ?> is-dismissible"><p><?php echo esc_html( $text ); ?></p></div>
        <?php
    }

    /**
     * Redirect to the WooCommerce order after a manual retry.
     *
     * @param WC_Order $order Order.
     * @param string   $notice Result key.
     * @return void
     */
    private static function redirect_after_manual_retry( $order, $notice ) {

        wp_safe_redirect(
            add_query_arg(
                'pt_erm_booking_retry',
                sanitize_key( $notice ),
                $order->get_edit_order_url()
            )
        );
        exit;
    }

    /**
     * Create one booking and all eligible rental items in a database transaction.
     *
     * @param WC_Order $order WooCommerce order.
     * @return array|WP_Error Booking result or error.
     */
    public static function create_booking( $order ) {

        global $wpdb;

        if ( ! $order instanceof WC_Order || ! $order->get_id() ) {
            return self::make_error(
                'invalid_booking_order',
                __( 'A saved WooCommerce order is required to create a rental booking.', 'pt-equipment-rental-manager' ),
                false
            );
        }

        if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
            return array(
                'booking_id' => 0,
                'created'    => false,
            );
        }

        $rental_items = self::get_rental_items( $order );

        if ( is_wp_error( $rental_items ) ) {
            return $rental_items;
        }
        if ( empty( $rental_items ) ) {
            return array(
                'booking_id' => 0,
                'created'    => false,
            );
        }

        $customer_id = absint( $order->get_customer_id() );

        if ( ! $customer_id ) {
            return self::make_error(
                'rental_order_customer_missing',
                __( 'The rental order is not associated with a customer account.', 'pt-equipment-rental-manager' ),
                false
            );
        }

        $application_id = self::get_approved_application_snapshot( $order, $customer_id );

        if ( is_wp_error( $application_id ) ) {
            return $application_id;
        }

        $scheduling_mode = self::get_scheduling_mode_snapshot( $order );

        if ( is_wp_error( $scheduling_mode ) ) {
            return $scheduling_mode;
        }

        $currency = sanitize_text_field( $order->get_currency() );

        if ( '' === $currency ) {
            return self::make_error(
                'rental_order_currency_missing',
                __( 'The rental order does not have a valid currency.', 'pt-equipment-rental-manager' ),
                false
            );
        }

        if ( 'order' === $scheduling_mode && ! self::has_shared_schedule( $rental_items ) ) {
            return self::make_error(
                'inconsistent_order_rental_schedule',
                __( 'All rental items in an order-level booking must have the same collection date, return date, and duration.', 'pt-equipment-rental-manager' ),
                false
            );
        }

        $availability = PT_ERM_Rental_Availability::validate_booking_items(
            $rental_items,
            $order->get_id(),
            $scheduling_mode
        );
        if ( is_wp_error( $availability ) ) {
            $retryable = in_array(
                $availability->get_error_code(),
                array(
                    'rental_capacity_lock_failed',
                    'rental_booking_availability_query_failed',
                    'rental_override_availability_query_failed',
                ),
                true
            );
            return self::make_error(
                $availability->get_error_code(),
                $availability->get_error_message(),
                $retryable
            );
        }

        try {
        $tables  = PT_ERM_Schema::get_tables();
        $order_id = absint( $order->get_id() );

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return self::make_error(
                'booking_transaction_start_failed',
                __( 'The booking database transaction could not be started.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        $wpdb->last_error = '';
        $existing_booking_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id
                FROM {$tables['bookings']}
                WHERE woocommerce_order_id = %d
                LIMIT 1
                FOR UPDATE",
                $order_id
            )
        );

        if ( ! empty( $wpdb->last_error ) ) {
            $wpdb->query( 'ROLLBACK' );
            return self::make_error(
                'existing_booking_lookup_failed',
                __( 'The existing booking could not be checked.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        if ( null !== $existing_booking_id ) {
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                $wpdb->query( 'ROLLBACK' );
                return self::make_error(
                    'existing_booking_transaction_commit_failed',
                    __( 'The existing booking could not be confirmed.', 'pt-equipment-rental-manager' ),
                    true
                );
            }

            return array(
                'booking_id' => absint( $existing_booking_id ),
                'created'    => false,
            );
        }

        $totals = self::calculate_rental_totals( $rental_items );
        $now    = current_time( 'mysql' );
        $booking_data = array(
            'booking_number'          => '',
            'customer_id'             => $customer_id,
            'application_id'          => $application_id,
            'woocommerce_order_id'    => $order_id,
            'scheduling_mode'         => $scheduling_mode,
            'collection_date'         => 'order' === $scheduling_mode ? $rental_items[0]['start_date'] : null,
            'return_date'             => 'order' === $scheduling_mode ? $rental_items[0]['end_date'] : null,
            'rental_days'             => 'order' === $scheduling_mode ? $rental_items[0]['rental_days'] : null,
            'booking_status'          => 'confirmed',
            'currency'                => $currency,
            'rental_subtotal'         => $totals['subtotal'],
            'rental_discount'         => $totals['discount'],
            'rental_tax'              => $totals['tax'],
            'rental_total'            => $totals['total'],
            'rental_amount_paid'      => '0.0000',
            'balance_amount'          => $totals['total'],
            'booking_payment_status' => 'unpaid',
            'created_at'              => $now,
            'updated_at'              => $now,
        );
        $formats = array(
            '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s',
            '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
        );

        $inserted = false;
        for ( $attempt = 0; $attempt < 3; $attempt++ ) {
            $booking_data['booking_number'] = self::generate_booking_number();
            $inserted = $wpdb->insert( $tables['bookings'], $booking_data, $formats );
            if ( false !== $inserted ) {
                break;
            }
        }

        if ( false === $inserted || ! $wpdb->insert_id ) {
            $wpdb->query( 'ROLLBACK' );
            $existing = self::find_booking_by_order_id( $order_id );

            if ( is_int( $existing ) && $existing > 0 ) {
                return array(
                    'booking_id' => $existing,
                    'created'    => false,
                );
            }

            return self::make_error(
                'booking_insert_failed',
                __( 'The rental booking could not be saved.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        $booking_id = absint( $wpdb->insert_id );

        foreach ( $rental_items as $rental_item ) {
            $item_data = array(
                'booking_id'               => $booking_id,
                'woocommerce_order_item_id' => absint( $rental_item['order_item_id'] ),
                'product_id'               => absint( $rental_item['product_id'] ),
                'product_name'             => $rental_item['product_name'],
                'product_sku'              => $rental_item['product_sku'],
                'rental_start_date'        => $rental_item['start_date'],
                'rental_end_date'          => $rental_item['end_date'],
                'quantity'                 => $rental_item['quantity'],
                'daily_rate'               => $rental_item['daily_rate'],
                'rental_days'              => $rental_item['rental_days'],
                'line_subtotal'            => $rental_item['line_subtotal'],
                'line_discount'            => $rental_item['line_discount'],
                'line_tax'                 => $rental_item['line_tax'],
                'line_total'               => $rental_item['line_total'],
                'item_status'              => 'pending',
                'created_at'               => $now,
            );
            $item_formats = array(
                '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s',
                '%d', '%s', '%s', '%s', '%s', '%s', '%s',
            );

            if ( false === $wpdb->insert( $tables['booking_items'], $item_data, $item_formats ) ) {
                $wpdb->query( 'ROLLBACK' );
                return self::make_error(
                    'booking_item_insert_failed',
                    __( 'One or more rental items could not be saved. No partial booking was retained.', 'pt-equipment-rental-manager' ),
                    true
                );
            }
        }

        $event_data = wp_json_encode(
            array(
                'woocommerce_order_id' => $order_id,
                'application_id'       => $application_id,
                'scheduling_mode'      => $scheduling_mode,
                'rental_item_count'    => count( $rental_items ),
                'rental_total'         => $totals['total'],
                'currency'             => $order->get_currency(),
            )
        );

        if ( ! is_string( $event_data ) ) {
            $wpdb->query( 'ROLLBACK' );
            return self::make_error(
                'booking_event_encoding_failed',
                __( 'The booking audit record could not be prepared.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        $event_inserted = $wpdb->insert(
            $tables['booking_events'],
            array(
                'entity_type'       => 'booking',
                'entity_id'         => $booking_id,
                'event_type'        => 'booking_created',
                'event_description' => sprintf(
                    /* translators: 1: booking number, 2: WooCommerce order ID */
                    __( 'Booking %1$s created from WooCommerce order #%2$d.', 'pt-equipment-rental-manager' ),
                    $booking_data['booking_number'],
                    $order_id
                ),
                'event_data'        => $event_data,
                'actor_user_id'     => null,
                'created_at'        => $now,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
        );

        if ( false === $event_inserted ) {
            $wpdb->query( 'ROLLBACK' );
            return self::make_error(
                'booking_event_insert_failed',
                __( 'The booking audit record could not be saved. No partial booking was retained.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return self::make_error(
                'booking_transaction_commit_failed',
                __( 'The rental booking could not be committed.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        return array(
            'booking_id' => $booking_id,
            'created'    => true,
        );
        } finally {
            PT_ERM_Rental_Availability::release_locks();
        }
    }

    /**
     * Identify rental items from the structured metadata written at checkout.
     *
     * Ordinary WooCommerce order lines are ignored. Partial rental metadata is an error.
     *
     * @param WC_Order $order WooCommerce order.
     * @return array|WP_Error
     */
    private static function get_rental_items( $order ) {

        $rental_items = array();
        $keys = array(
            '_pt_erm_start_date',
            '_pt_erm_end_date',
            '_pt_erm_rental_days',
            '_pt_erm_daily_rate',
        );

        foreach ( $order->get_items( 'line_item' ) as $order_item ) {
            if ( ! $order_item instanceof WC_Order_Item_Product ) {
                continue;
            }

            $metadata = array();
            $has_marker = false;

            foreach ( $keys as $key ) {
                $value = $order_item->get_meta( $key, true );
                $metadata[ $key ] = $value;
                if ( '' !== $value && null !== $value ) {
                    $has_marker = true;
                }
            }

            if ( ! $has_marker ) {
                continue;
            }

            foreach ( $keys as $key ) {
                if (
                    ! is_scalar( $metadata[ $key ] ) ||
                    '' === (string) $metadata[ $key ] ||
                    null === $metadata[ $key ]
                ) {
                    return self::make_error(
                        'incomplete_rental_order_item',
                        __( 'A rental order item is missing required structured rental details.', 'pt-equipment-rental-manager' ),
                        false
                    );
                }
            }

            $start = sanitize_text_field( (string) $metadata['_pt_erm_start_date'] );
            $end   = sanitize_text_field( (string) $metadata['_pt_erm_end_date'] );
            $days  = absint( $metadata['_pt_erm_rental_days'] );
            $rate  = is_numeric( $metadata['_pt_erm_daily_rate'] )
                ? (float) $metadata['_pt_erm_daily_rate']
                : -1;
            $start_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $start );
            $end_date   = DateTimeImmutable::createFromFormat( '!Y-m-d', $end );

            if (
                ! $start_date ||
                ! $end_date ||
                $start_date->format( 'Y-m-d' ) !== $start ||
                $end_date->format( 'Y-m-d' ) !== $end ||
                $end_date <= $start_date ||
                ! $days ||
                (int) $start_date->diff( $end_date )->days !== $days ||
                $rate < 0
            ) {
                return self::make_error(
                    'invalid_rental_order_item',
                    __( 'A rental order item contains invalid dates, duration, or daily rate.', 'pt-equipment-rental-manager' ),
                    false
                );
            }

            $product = $order_item->get_product();
            $sku = $product instanceof WC_Product ? $product->get_sku() : '';
            $subtotal = (float) $order_item->get_subtotal();
            $line_total = (float) $order_item->get_total();
            $line_tax = (float) $order_item->get_total_tax();
            $quantity = absint( $order_item->get_quantity() );
            $order_item_id = absint( $order_item->get_id() );
            $product_id = absint( $order_item->get_product_id() );

            if ( ! $quantity || ! $order_item_id || ! $product_id ) {
                return self::make_error(
                    'invalid_rental_order_item_identity',
                    __( 'A rental order item has an invalid product, order-line ID, or quantity.', 'pt-equipment-rental-manager' ),
                    false
                );
            }

            $rental_items[] = array(
                'order_item_id' => $order_item_id,
                'product_id'    => $product_id,
                'product_name'  => sanitize_text_field( $order_item->get_name() ),
                'product_sku'   => $sku ? sanitize_text_field( $sku ) : null,
                'start_date'    => $start,
                'end_date'      => $end,
                'rental_days'   => $days,
                'daily_rate'    => self::decimal( $rate ),
                'quantity'      => $quantity,
                'line_subtotal' => self::decimal( $subtotal ),
                'line_discount' => self::decimal( max( 0, $subtotal - $line_total ) ),
                'line_tax'      => self::decimal( $line_tax ),
                'line_total'    => self::decimal( $line_total ),
            );
        }

        return $rental_items;
    }

    /**
     * Resolve and persist the approved application ID and scheduling mode snapshot.
     *
     * @param WC_Order $order Order.
     * @param int      $customer_id Customer ID.
     * @return int|WP_Error Application ID or error.
     */
    private static function get_approved_application_snapshot( $order, $customer_id ) {

        $application_id = absint( $order->get_meta( self::APPLICATION_META_KEY, true ) );
        $snapshot_status = (string) $order->get_meta( self::APPLICATION_STATUS_META_KEY, true );

        if ( $application_id ) {
            if ( 'approved' !== $snapshot_status ) {
                return self::make_error(
                    'invalid_application_snapshot',
                    __( 'The rental order has an invalid application snapshot.', 'pt-equipment-rental-manager' ),
                    false
                );
            }

            $application = PT_ERM_Application_Repository::get_application_by_id( $application_id );

            if (
                ! is_array( $application ) ||
                absint( $application['customer_id'] ) !== $customer_id
            ) {
                return self::make_error(
                    'application_customer_mismatch',
                    __( 'The application snapshot does not belong to the WooCommerce customer.', 'pt-equipment-rental-manager' ),
                    false
                );
            }

            return $application_id;
        }

        $eligibility = PT_ERM_Customer_Eligibility::get_status( $customer_id );
        $application = isset( $eligibility['application'] ) && is_array( $eligibility['application'] )
            ? $eligibility['application']
            : array();

        if (
            'approved' !== $eligibility['status'] ||
            empty( $eligibility['can_rent'] ) ||
            empty( $application['id'] ) ||
            absint( $application['customer_id'] ) !== $customer_id ||
            'approved' !== $application['application_status']
        ) {
            return self::make_error(
                'rental_application_not_approved',
                __( 'An approved customer application could not be confirmed for this rental order.', 'pt-equipment-rental-manager' ),
                false
            );
        }

        $application_id = absint( $application['id'] );
        $order->update_meta_data( self::APPLICATION_META_KEY, $application_id );
        $order->update_meta_data( self::APPLICATION_STATUS_META_KEY, 'approved' );

        if ( ! $order->get_meta( self::SCHEDULING_MODE_META_KEY, true ) ) {
            $order->update_meta_data(
                self::SCHEDULING_MODE_META_KEY,
                PT_ERM_Admin_Settings::get_scheduling_mode()
            );
        }

        $saved_order_id = $order->save();

        if ( absint( $saved_order_id ) !== absint( $order->get_id() ) ) {
            return self::make_error(
                'order_snapshot_save_failed',
                __( 'The rental application and scheduling snapshots could not be saved to the order.', 'pt-equipment-rental-manager' ),
                true
            );
        }

        return $application_id;
    }

    /**
     * Resolve and validate the order's immutable scheduling-mode snapshot.
     *
     * @param WC_Order $order Order.
     * @return string|WP_Error
     */
    private static function get_scheduling_mode_snapshot( $order ) {

        $mode = (string) $order->get_meta( self::SCHEDULING_MODE_META_KEY, true );

        if ( '' === $mode ) {
            $mode = PT_ERM_Admin_Settings::get_scheduling_mode();
            $order->update_meta_data( self::SCHEDULING_MODE_META_KEY, $mode );
            $saved_order_id = $order->save();

            if ( absint( $saved_order_id ) !== absint( $order->get_id() ) ) {
                return self::make_error(
                    'scheduling_snapshot_save_failed',
                    __( 'The rental scheduling mode could not be saved to the order.', 'pt-equipment-rental-manager' ),
                    true
                );
            }
        }

        if ( ! in_array( $mode, array( 'order', 'item' ), true ) ) {
            return self::make_error(
                'invalid_scheduling_snapshot',
                __( 'The rental order has an invalid scheduling-mode snapshot.', 'pt-equipment-rental-manager' ),
                false
            );
        }

        return $mode;
    }

    /**
     * Check that all lines share a canonical schedule.
     *
     * @param array $items Rental items.
     * @return bool
     */
    private static function has_shared_schedule( $items ) {

        $schedule = array(
            'start_date'  => $items[0]['start_date'],
            'end_date'    => $items[0]['end_date'],
            'rental_days' => $items[0]['rental_days'],
        );

        foreach ( $items as $item ) {
            if (
                $item['start_date'] !== $schedule['start_date'] ||
                $item['end_date'] !== $schedule['end_date'] ||
                $item['rental_days'] !== $schedule['rental_days']
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Sum rental-only order-line values without treating the whole order as rental revenue.
     *
     * @param array $items Rental items.
     * @return array Totals.
     */
    private static function calculate_rental_totals( $items ) {

        $subtotal = 0;
        $discount = 0;
        $tax      = 0;
        $total    = 0;

        foreach ( $items as $item ) {
            $subtotal += (float) $item['line_subtotal'];
            $discount += (float) $item['line_discount'];
            $tax      += (float) $item['line_tax'];
            $total    += (float) $item['line_total'] + (float) $item['line_tax'];
        }

        return array(
            'subtotal' => self::decimal( $subtotal ),
            'discount' => self::decimal( $discount ),
            'tax'      => self::decimal( $tax ),
            'total'    => self::decimal( $total ),
        );
    }

    /**
     * Generate a human-readable unique candidate booking number.
     *
     * @return string
     */
    private static function generate_booking_number() {

        return 'PT-' . current_time( 'Ymd' ) . '-' . strtoupper( wp_generate_password( 8, false, false ) );
    }

    /**
     * Find an already-created booking after a uniqueness race.
     *
     * @param int $order_id WooCommerce order ID.
     * @return int|WP_Error
     */
    private static function find_booking_by_order_id( $order_id ) {

        global $wpdb;

        $table = PT_ERM_Schema::get_tables()['bookings'];
        $wpdb->last_error = '';
        $booking_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE woocommerce_order_id = %d LIMIT 1",
                absint( $order_id )
            )
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return new WP_Error(
                'booking_duplicate_lookup_failed',
                __( 'The booking created by another checkout request could not be found.', 'pt-equipment-rental-manager' )
            );
        }

        return null === $booking_id
            ? 0
            : absint( $booking_id );
    }

    /**
     * Format a decimal value for the database.
     *
     * @param float|string $value Decimal.
     * @return string
     */
    private static function decimal( $value ) {

        return function_exists( 'wc_format_decimal' )
            ? wc_format_decimal( $value, 4 )
            : number_format( (float) $value, 4, '.', '' );
    }

    /**
     * Construct an error with retryability metadata.
     *
     * @param string $code Error code.
     * @param string $message Error message.
     * @param bool   $retryable Whether a background retry may succeed.
     * @return WP_Error
     */
    private static function make_error( $code, $message, $retryable ) {

        return new WP_Error(
            $code,
            $message,
            array( 'retryable' => (bool) $retryable )
        );
    }

    /**
     * Record a failure and queue a bounded retry for transient failures.
     *
     * @param WC_Order $order Order.
     * @param WP_Error $error Failure.
     * @return void
     */
    private static function handle_failure( $order, $error ) {

        self::log_error( $order->get_id(), $error );
        $order->update_meta_data( '_pt_erm_booking_creation_error', $error->get_error_code() );

        if ( empty( $error->get_error_data()['retryable'] ) ) {
            $order->save();
            $order->add_order_note(
                sprintf(
                    /* translators: %s: error message */
                    __( 'PT ERM could not create the rental booking: %s', 'pt-equipment-rental-manager' ),
                    $error->get_error_message()
                ),
                false
            );
            return;
        }

        $attempts = absint( $order->get_meta( '_pt_erm_booking_creation_attempts', true ) );

        if ( $attempts >= self::MAX_RETRIES ) {
            $order->update_meta_data( '_pt_erm_booking_creation_retries_exhausted', 'yes' );
            $order->save();
            $order->add_order_note(
                __( 'PT ERM could not create the rental booking after automatic retries. The WooCommerce order and payment status were not changed; an administrator should review the order and plugin logs.', 'pt-equipment-rental-manager' ),
                false
            );
            return;
        }

        $delays = array( 60, 300, 900, 3600, 21600 );
        $delay = $delays[ min( $attempts, count( $delays ) - 1 ) ];
        $order->update_meta_data( '_pt_erm_booking_creation_attempts', $attempts + 1 );
        $order->save();

        if ( ! self::schedule_retry( $order->get_id(), $delay ) ) {
            self::log_error(
                $order->get_id(),
                new WP_Error( 'booking_retry_schedule_failed', __( 'The booking retry could not be scheduled.', 'pt-equipment-rental-manager' ) )
            );
            $order->add_order_note(
                __( 'PT ERM could not schedule an automatic rental booking retry. The WooCommerce order and payment status were not changed; an administrator should review this order.', 'pt-equipment-rental-manager' ),
                false
            );
        }
    }

    /**
     * Schedule one Action Scheduler or WP-Cron retry.
     *
     * @param int $order_id Order ID.
     * @param int $delay Delay in seconds.
     * @return bool
     */
    private static function schedule_retry( $order_id, $delay ) {

        $args = array( absint( $order_id ) );

        if ( function_exists( 'as_schedule_single_action' ) ) {
            if (
                function_exists( 'as_has_scheduled_action' ) &&
                as_has_scheduled_action( self::RETRY_HOOK, $args, self::RETRY_GROUP )
            ) {
                return true;
            }

            return (bool) as_schedule_single_action(
                time() + absint( $delay ),
                self::RETRY_HOOK,
                $args,
                self::RETRY_GROUP
            );
        }

        if ( wp_next_scheduled( self::RETRY_HOOK, $args ) ) {
            return true;
        }

        return (bool) wp_schedule_single_event(
            time() + absint( $delay ),
            self::RETRY_HOOK,
            $args
        );
    }

    /**
     * Remove failure markers after booking creation succeeds or is already complete.
     *
     * @param WC_Order $order Order.
     * @return void
     */
    private static function clear_failure_state( $order ) {

        $order->delete_meta_data( '_pt_erm_booking_creation_error' );
        $order->delete_meta_data( '_pt_erm_booking_creation_attempts' );
        $order->delete_meta_data( '_pt_erm_booking_creation_retries_exhausted' );
        $order->save();
    }

    /**
     * Log a failure without exposing customer data.
     *
     * @param int      $order_id Order ID.
     * @param WP_Error $error Failure.
     * @return void
     */
    private static function log_error( $order_id, $error ) {

        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->error(
                $error->get_error_message(),
                array(
                    'source'    => 'pt-erm-bookings',
                    'order_id'  => absint( $order_id ),
                    'error_code' => $error->get_error_code(),
                )
            );
        }
    }
}
