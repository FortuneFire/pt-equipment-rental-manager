<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles customer-scoped rental booking lookups.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Booking_Repository {

    /**
     * Per-request order-to-booking lookup cache.
     *
     * @var array
     */
    private static $order_booking_cache = array();

    /**
     * Default number of recent bookings to retrieve.
     */
    const DEFAULT_RECENT_LIMIT = 5;

    /**
     * Maximum number of recent bookings to retrieve.
     */
    const MAX_RECENT_LIMIT = 20;

    /**
     * Supported rental lifecycle statuses and their admin labels.
     *
     * @return array
     */
    public static function get_rental_statuses() {

        return array(
            'pending_approval' => __( 'Pending Approval', 'pt-equipment-rental-manager' ),
            'awaiting_deposit' => __( 'Awaiting Deposit', 'pt-equipment-rental-manager' ),
            'confirmed'        => __( 'Confirmed', 'pt-equipment-rental-manager' ),
            'in_progress'      => __( 'Active Rental', 'pt-equipment-rental-manager' ),
            'completed'        => __( 'Rental Completed', 'pt-equipment-rental-manager' ),
            'cancelled'        => __( 'Cancelled', 'pt-equipment-rental-manager' ),
            'rejected'         => __( 'Rejected', 'pt-equipment-rental-manager' ),
            'expired'          => __( 'Expired', 'pt-equipment-rental-manager' ),
        );

    }

    /**
     * Retrieve a booking linked to a WooCommerce order, including its items.
     *
     * @param int $order_id WooCommerce order ID.
     * @return array|null|WP_Error
     */
    public static function get_booking_by_order_id( $order_id ) {

        global $wpdb;

        $order_id = absint( $order_id );

        if ( ! $order_id ) {
            return null;
        }

        if ( array_key_exists( $order_id, self::$order_booking_cache ) ) {
            return self::$order_booking_cache[ $order_id ];
        }

        $bookings_table = $wpdb->prefix . 'pt_erm_bookings';
        $items_table    = $wpdb->prefix . 'pt_erm_booking_items';
        $query          = $wpdb->prepare(
            "SELECT bookings.id,
                bookings.booking_number,
                bookings.customer_id,
                bookings.woocommerce_order_id,
                bookings.booking_status,
                bookings.created_at,
                bookings.updated_at,
                booking_items.id AS booking_item_id,
                booking_items.product_name,
                booking_items.rental_start_date,
                booking_items.rental_end_date
            FROM {$bookings_table} AS bookings
            LEFT JOIN {$items_table} AS booking_items
                ON booking_items.booking_id = bookings.id
            WHERE bookings.woocommerce_order_id = %d
            ORDER BY booking_items.id ASC",
            $order_id
        );

        $wpdb->last_error = '';
        $rows = $wpdb->get_results( $query, ARRAY_A );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'booking_lookup_failed',
                __( 'The rental booking could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        if ( empty( $rows ) ) {
            self::$order_booking_cache[ $order_id ] = null;
            return null;
        }

        $first_row = $rows[0];
        $booking   = array(
            'id'                 => absint( $first_row['id'] ),
            'booking_number'     => (string) $first_row['booking_number'],
            'customer_id'        => absint( $first_row['customer_id'] ),
            'woocommerce_order_id' => absint( $first_row['woocommerce_order_id'] ),
            'booking_status'     => (string) $first_row['booking_status'],
            'created_at'         => (string) $first_row['created_at'],
            'updated_at'         => (string) $first_row['updated_at'],
            'items'              => array(),
        );

        foreach ( $rows as $row ) {
            if ( null === $row['booking_item_id'] ) {
                continue;
            }

            $booking['items'][] = array(
                'product_name'      => (string) $row['product_name'],
                'rental_start_date' => (string) $row['rental_start_date'],
                'rental_end_date'   => (string) $row['rental_end_date'],
            );
        }

        self::$order_booking_cache[ $order_id ] = $booking;

        return $booking;

    }

    /**
     * Retrieve order IDs whose rental bookings have the requested status.
     *
     * @param string $status Rental status.
     * @return array|WP_Error
     */
    public static function get_order_ids_by_status( $status ) {

        global $wpdb;

        $status   = sanitize_key( $status );
        $statuses = self::get_rental_statuses();

        if ( ! isset( $statuses[ $status ] ) ) {
            return new WP_Error(
                'invalid_booking_status',
                __( 'The requested rental status is invalid.', 'pt-equipment-rental-manager' )
            );
        }

        $bookings_table = $wpdb->prefix . 'pt_erm_bookings';
        $wpdb->last_error = '';
        $order_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT woocommerce_order_id
                FROM {$bookings_table}
                WHERE booking_status = %s
                AND woocommerce_order_id IS NOT NULL
                ORDER BY id DESC",
                $status
            )
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $order_ids ) ) {
            return new WP_Error(
                'booking_order_lookup_failed',
                __( 'Orders could not be filtered by rental status.', 'pt-equipment-rental-manager' )
            );
        }

        return array_values( array_unique( array_map( 'absint', $order_ids ) ) );

    }

    /**
     * Retrieve the latest rental status change audit event.
     *
     * @param int $booking_id Booking ID.
     * @return array|null|WP_Error
     */
    public static function get_latest_status_event( $booking_id ) {

        global $wpdb;

        $booking_id = absint( $booking_id );

        if ( ! $booking_id ) {
            return null;
        }

        $events_table = $wpdb->prefix . 'pt_erm_booking_events';
        $wpdb->last_error = '';
        $event = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT events.event_description,
                    events.event_data,
                    events.actor_user_id,
                    events.created_at,
                    users.display_name AS actor_name
                FROM {$events_table} AS events
                LEFT JOIN {$wpdb->users} AS users
                    ON users.ID = events.actor_user_id
                WHERE events.entity_type = %s
                AND events.entity_id = %d
                AND events.event_type = %s
                ORDER BY events.created_at DESC, events.id DESC
                LIMIT 1",
                'booking',
                $booking_id,
                'booking_status_changed'
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return new WP_Error(
                'booking_audit_lookup_failed',
                __( 'The rental status history could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        return is_array( $event ) ? $event : null;

    }

    /**
     * Update a booking status and record the administrator audit event.
     *
     * @param int    $booking_id Booking ID.
     * @param int    $order_id   WooCommerce order ID.
     * @param string $new_status New rental status.
     * @param int    $admin_id   Administrator user ID.
     * @return bool|WP_Error
     */
    public static function update_booking_status( $booking_id, $order_id, $new_status, $admin_id ) {

        global $wpdb;

        $booking_id = absint( $booking_id );
        $order_id   = absint( $order_id );
        $admin_id   = absint( $admin_id );
        $new_status = sanitize_key( $new_status );
        $statuses   = self::get_rental_statuses();

        if (
            ! $booking_id ||
            ! $order_id ||
            ! $admin_id ||
            ! get_userdata( $admin_id ) ||
            ! isset( $statuses[ $new_status ] )
        ) {
            return new WP_Error(
                'invalid_booking_status_update',
                __( 'The rental status update request is invalid.', 'pt-equipment-rental-manager' )
            );
        }

        $bookings_table = $wpdb->prefix . 'pt_erm_bookings';
        $events_table   = $wpdb->prefix . 'pt_erm_booking_events';

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'booking_transaction_failed',
                __( 'The rental status could not be updated. Please try again.', 'pt-equipment-rental-manager' )
            );
        }

        $wpdb->last_error = '';
        $booking = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT booking_status
                FROM {$bookings_table}
                WHERE id = %d
                AND woocommerce_order_id = %d
                LIMIT 1
                FOR UPDATE",
                $booking_id,
                $order_id
            ),
            ARRAY_A
        );

        if ( ! is_array( $booking ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_order_mismatch',
                __( 'The rental booking could not be found for this order.', 'pt-equipment-rental-manager' )
            );
        }

        $previous_status = (string) $booking['booking_status'];

        if ( $previous_status === $new_status ) {
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error(
                    'booking_transaction_commit_failed',
                    __( 'The rental status could not be updated. Please try again.', 'pt-equipment-rental-manager' )
                );
            }

            unset( self::$order_booking_cache[ $order_id ] );

            return true;
        }

        $now = current_time( 'mysql' );
        $wpdb->last_error = '';
        $updated = $wpdb->update(
            $bookings_table,
            array(
                'booking_status' => $new_status,
                'updated_at'     => $now,
            ),
            array(
                'id'                  => $booking_id,
                'woocommerce_order_id' => $order_id,
                'booking_status'      => $previous_status,
            ),
            array( '%s', '%s' ),
            array( '%d', '%d', '%s' )
        );

        if ( 1 !== (int) $updated ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_status_update_failed',
                __( 'The rental status could not be updated. Please try again.', 'pt-equipment-rental-manager' )
            );
        }

        $event_data = wp_json_encode(
            array(
                'previous_status' => $previous_status,
                'new_status'      => $new_status,
            )
        );

        if ( ! is_string( $event_data ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_audit_encoding_failed',
                __( 'The rental status change could not be recorded.', 'pt-equipment-rental-manager' )
            );
        }

        $wpdb->last_error = '';
        $event_inserted = $wpdb->insert(
            $events_table,
            array(
                'entity_type'       => 'booking',
                'entity_id'         => $booking_id,
                'event_type'        => 'booking_status_changed',
                'event_description' => sprintf(
                    /* translators: 1: previous rental status, 2: new rental status */
                    __( 'Rental status changed from %1$s to %2$s.', 'pt-equipment-rental-manager' ),
                    $previous_status,
                    $new_status
                ),
                'event_data'        => $event_data,
                'actor_user_id'     => $admin_id,
                'created_at'        => $now,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
        );

        if ( false === $event_inserted ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_audit_insert_failed',
                __( 'The rental status change could not be recorded.', 'pt-equipment-rental-manager' )
            );
        }

        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_transaction_commit_failed',
                __( 'The rental status could not be updated. Please try again.', 'pt-equipment-rental-manager' )
            );
        }

        unset( self::$order_booking_cache[ $order_id ] );

        return true;

    }

    /**
     * Retrieve recent bookings and their rental items for a customer.
     *
     * @param int $customer_id Customer user ID.
     * @param int $limit       Maximum bookings to retrieve.
     * @return array|WP_Error
     */
    public static function get_recent_bookings( $customer_id, $limit = self::DEFAULT_RECENT_LIMIT ) {

        global $wpdb;

        $customer_id = absint( $customer_id );

        if ( ! $customer_id ) {
            return new WP_Error(
                'invalid_booking_customer',
                __( 'Bookings could not be retrieved for this customer.', 'pt-equipment-rental-manager' )
            );
        }

        $limit = is_scalar( $limit ) && is_numeric( $limit )
            ? (int) $limit
            : 0;

        if ( $limit < 1 ) {
            $limit = self::DEFAULT_RECENT_LIMIT;
        }

        $limit = min( self::MAX_RECENT_LIMIT, $limit );

        $bookings_table = $wpdb->prefix . 'pt_erm_bookings';
        $items_table    = $wpdb->prefix . 'pt_erm_booking_items';

        $query = $wpdb->prepare(
            "SELECT recent_bookings.id,
                recent_bookings.booking_number,
                recent_bookings.booking_status,
                recent_bookings.created_at,
                booking_items.id AS booking_item_id,
                booking_items.product_name,
                booking_items.rental_start_date,
                booking_items.rental_end_date
            FROM (
                SELECT id, booking_number, booking_status, created_at
                FROM {$bookings_table}
                WHERE customer_id = %d
                ORDER BY created_at DESC, id DESC
                LIMIT %d
            ) AS recent_bookings
            LEFT JOIN {$items_table} AS booking_items
                ON booking_items.booking_id = recent_bookings.id
            ORDER BY recent_bookings.created_at DESC,
                recent_bookings.id DESC,
                booking_items.id ASC",
            $customer_id,
            $limit
        );

        $wpdb->last_error = '';
        $rows = $wpdb->get_results( $query, ARRAY_A );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'booking_lookup_failed',
                __( 'Recent rentals could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        $bookings = array();

        foreach ( $rows as $row ) {
            $booking_id = (string) $row['id'];

            if ( ! isset( $bookings[ $booking_id ] ) ) {
                $bookings[ $booking_id ] = array(
                    'id'             => absint( $row['id'] ),
                    'booking_number' => (string) $row['booking_number'],
                    'booking_status' => (string) $row['booking_status'],
                    'created_at'     => (string) $row['created_at'],
                    'items'          => array(),
                );
            }

            if ( null !== $row['booking_item_id'] ) {
                $bookings[ $booking_id ]['items'][] = array(
                    'product_name'      => (string) $row['product_name'],
                    'rental_start_date' => (string) $row['rental_start_date'],
                    'rental_end_date'   => (string) $row['rental_end_date'],
                );
            }
        }

        return array_values( $bookings );

    }

    /**
     * Count in-progress bookings belonging to a customer.
     *
     * @param int $customer_id Customer user ID.
     * @return int|WP_Error
     */
    public static function count_active_rentals( $customer_id ) {

        global $wpdb;

        $customer_id = absint( $customer_id );

        if ( ! $customer_id ) {
            return new WP_Error(
                'invalid_booking_customer',
                __( 'Active rentals could not be counted for this customer.', 'pt-equipment-rental-manager' )
            );
        }

        $bookings_table = $wpdb->prefix . 'pt_erm_bookings';

        $wpdb->last_error = '';
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM {$bookings_table}
                WHERE customer_id = %d
                AND booking_status = %s",
                $customer_id,
                'in_progress'
            )
        );

        if ( ! empty( $wpdb->last_error ) || null === $count ) {
            return new WP_Error(
                'active_rental_count_failed',
                __( 'The active rental count could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        return absint( $count );

    }

}
