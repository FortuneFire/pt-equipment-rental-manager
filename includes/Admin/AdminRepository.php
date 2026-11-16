<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Provides database-backed data for the rental administration screens.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Repository {

    /**
     * Retrieve dashboard counts.
     *
     * @param bool $include_applications Include application counts when authorized.
     * @return array|WP_Error
     */
    public static function get_dashboard_counts( $include_applications = false ) {

        global $wpdb;

        $tables  = PT_ERM_Schema::get_tables();
        $today   = current_time( 'Y-m-d' );
        $week_to = wp_date( 'Y-m-d', current_datetime()->getTimestamp() + ( 7 * DAY_IN_SECONDS ) );

        $queries = array(
            'bookings' => array(
                "SELECT COUNT(*) FROM {$tables['bookings']}",
                array(),
            ),
            'active_rentals' => array(
                "SELECT COUNT(DISTINCT bookings.id)
                FROM {$tables['bookings']} AS bookings
                INNER JOIN {$tables['booking_items']} AS items
                    ON items.booking_id = bookings.id
                WHERE items.item_status IN ('collected', 'in_progress', 'rented_out', 'overdue')
                    AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired', 'completed')",
                array(),
            ),
            'upcoming_collections' => array(
                "SELECT COUNT(*)
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE items.rental_start_date >= %s
                    AND items.rental_start_date <= %s
                    AND items.item_status NOT IN ('cancelled', 'returned', 'completed')
                    AND items.item_status NOT IN ('under_inspection', 'damaged')
                    AND bookings.booking_status IN ('confirmed', 'in_progress')",
                array( $today, $week_to ),
            ),
            'upcoming_returns' => array(
                "SELECT COUNT(*)
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE items.rental_end_date >= %s
                    AND items.rental_end_date <= %s
                    AND items.item_status NOT IN ('cancelled', 'returned', 'completed')
                    AND items.item_status NOT IN ('under_inspection', 'damaged')
                    AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired', 'completed')",
                array( $today, $week_to ),
            ),
            'overdue_rentals' => array(
                "SELECT COUNT(*)
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE items.rental_end_date < %s
                    AND items.item_status IN ('collected', 'in_progress', 'rented_out', 'overdue')
                    AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired', 'completed')",
                array( $today ),
            ),
        );

        if ( $include_applications ) {
            $queries['pending_applications'] = array(
                "SELECT COUNT(*)
                FROM {$tables['applications']}
                WHERE application_status = %s",
                array( 'pending' ),
            );
        }

        $counts = array();

        foreach ( $queries as $key => $query ) {
            $wpdb->last_error = '';
            $sql = empty( $query[1] )
                ? $query[0]
                : $wpdb->prepare( $query[0], $query[1] );
            $count = $wpdb->get_var( $sql );

            if ( ! empty( $wpdb->last_error ) || null === $count ) {
                return new WP_Error(
                    'admin_dashboard_query_failed',
                    __( 'The rental dashboard data could not be loaded.', 'pt-equipment-rental-manager' )
                );
            }

            $counts[ $key ] = absint( $count );
        }

        return $counts;
    }

    /**
     * Retrieve recent bookings for the dashboard.
     *
     * @param int $limit Maximum rows.
     * @return array|WP_Error
     */
    public static function get_recent_bookings( $limit = 5 ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $limit  = min( 20, max( 1, absint( $limit ) ) );
        $sql    = $wpdb->prepare(
            "SELECT bookings.id,
                bookings.booking_number,
                bookings.customer_id,
                bookings.woocommerce_order_id,
                bookings.booking_status,
                bookings.rental_total,
                bookings.currency,
                bookings.created_at,
                users.display_name AS customer_name,
                item_summary.first_collection,
                item_summary.last_return,
                item_summary.item_count
            FROM {$tables['bookings']} AS bookings
            LEFT JOIN {$wpdb->users} AS users
                ON users.ID = bookings.customer_id
            LEFT JOIN (
                SELECT booking_id,
                    MIN(rental_start_date) AS first_collection,
                    MAX(rental_end_date) AS last_return,
                    COUNT(*) AS item_count
                FROM {$tables['booking_items']}
                GROUP BY booking_id
            ) AS item_summary
                ON item_summary.booking_id = bookings.id
            ORDER BY bookings.created_at DESC, bookings.id DESC
            LIMIT %d",
            $limit
        );

        $wpdb->last_error = '';
        $rows = $wpdb->get_results( $sql, ARRAY_A );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'admin_recent_bookings_failed',
                __( 'Recent bookings could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Retrieve recent application audit activity.
     *
     * @param int $limit Maximum rows.
     * @return array|WP_Error
     */
    public static function get_recent_application_activity( $limit = 5 ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $limit  = min( 20, max( 1, absint( $limit ) ) );
        $sql    = $wpdb->prepare(
            "SELECT events.entity_id AS application_id,
                events.event_type,
                events.event_description,
                events.created_at,
                events.actor_user_id,
                actors.display_name AS actor_name,
                applications.customer_id,
                customers.display_name AS customer_name
            FROM {$tables['booking_events']} AS events
            LEFT JOIN {$tables['applications']} AS applications
                ON applications.id = events.entity_id
                AND events.entity_type = 'application'
            LEFT JOIN {$wpdb->users} AS actors
                ON actors.ID = events.actor_user_id
            LEFT JOIN {$wpdb->users} AS customers
                ON customers.ID = applications.customer_id
            WHERE events.entity_type = 'application'
            ORDER BY events.created_at DESC, events.id DESC
            LIMIT %d",
            $limit
        );

        $wpdb->last_error = '';
        $rows = $wpdb->get_results( $sql, ARRAY_A );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'admin_application_activity_failed',
                __( 'Recent application activity could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Search and paginate bookings.
     *
     * @param array $args Search arguments.
     * @return array|WP_Error
     */
    public static function get_bookings( $args = array() ) {

        global $wpdb;

        $defaults = array(
            'search'   => '',
            'status'   => '',
            'page'     => 1,
            'per_page' => 20,
        );
        $args     = wp_parse_args( $args, $defaults );
        $tables   = PT_ERM_Schema::get_tables();
        $where    = array( '1 = 1' );
        $values   = array();
        $search   = sanitize_text_field( $args['search'] );
        $status   = sanitize_key( $args['status'] );

        if ( '' !== $status && isset( PT_ERM_Booking_Repository::get_rental_statuses()[ $status ] ) ) {
            $where[]  = 'bookings.booking_status = %s';
            $values[] = $status;
        }

        if ( '' !== $search ) {
            $like     = '%' . $wpdb->esc_like( $search ) . '%';
            $where[]  = '(bookings.booking_number LIKE %s
                OR CAST(bookings.woocommerce_order_id AS CHAR) LIKE %s
                OR users.display_name LIKE %s
                OR users.user_email LIKE %s
                OR EXISTS (
                    SELECT 1
                    FROM ' . $tables['booking_items'] . ' AS search_items
                    WHERE search_items.booking_id = bookings.id
                    AND search_items.product_name LIKE %s
                ))';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }

        $where_sql = implode( ' AND ', $where );
        $count_sql = "
            SELECT COUNT(*)
            FROM {$tables['bookings']} AS bookings
            LEFT JOIN {$wpdb->users} AS users
                ON users.ID = bookings.customer_id
            WHERE {$where_sql}
        ";

        $wpdb->last_error = '';
        $total = (int) $wpdb->get_var(
            self::prepare_query( $count_sql, $values )
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return new WP_Error(
                'admin_booking_count_failed',
                __( 'Bookings could not be counted.', 'pt-equipment-rental-manager' )
            );
        }

        $page     = max( 1, absint( $args['page'] ) );
        $per_page = min( 100, max( 1, absint( $args['per_page'] ) ) );
        $offset   = ( $page - 1 ) * $per_page;
        $items_sql = "
            SELECT bookings.*,
                users.display_name AS customer_name,
                users.user_email AS customer_email,
                item_summary.first_collection,
                item_summary.last_return,
                item_summary.item_count,
                item_summary.awaiting_items,
                item_summary.ready_items,
                item_summary.rented_items,
                item_summary.returned_items,
                item_summary.cancelled_items,
                item_summary.overdue_items
            FROM {$tables['bookings']} AS bookings
            LEFT JOIN {$wpdb->users} AS users
                ON users.ID = bookings.customer_id
            LEFT JOIN (
                SELECT booking_id,
                    MIN(rental_start_date) AS first_collection,
                    MAX(rental_end_date) AS last_return,
                    COUNT(*) AS item_count,
                    SUM(CASE WHEN item_status IN ('pending', 'confirmed', 'awaiting_fulfilment') THEN 1 ELSE 0 END) AS awaiting_items,
                    SUM(CASE WHEN item_status IN ('preparing', 'ready_for_collection') THEN 1 ELSE 0 END) AS ready_items,
                    SUM(CASE WHEN item_status IN ('collected', 'rented_out') THEN 1 ELSE 0 END) AS rented_items,
                    SUM(CASE WHEN item_status IN ('returned', 'completed') THEN 1 ELSE 0 END) AS returned_items,
                    SUM(CASE WHEN item_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_items,
                    SUM(CASE WHEN item_status = 'overdue' OR (rental_end_date < %s AND item_status IN ('collected', 'in_progress', 'rented_out')) THEN 1 ELSE 0 END) AS overdue_items
                FROM {$tables['booking_items']}
                GROUP BY booking_id
            ) AS item_summary
                ON item_summary.booking_id = bookings.id
            WHERE {$where_sql}
            ORDER BY bookings.created_at DESC, bookings.id DESC
            LIMIT %d OFFSET %d
        ";
        $item_values   = array_merge( array( current_time( 'Y-m-d' ) ), $values );
        $item_values[] = $per_page;
        $item_values[] = $offset;

        $wpdb->last_error = '';
        $items = $wpdb->get_results(
            self::prepare_query( $items_sql, $item_values ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $items ) ) {
            return new WP_Error(
                'admin_booking_query_failed',
                __( 'Bookings could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return array(
            'items'       => $items,
            'total'       => $total,
            'total_pages' => (int) ceil( $total / $per_page ),
            'page'        => $page,
        );
    }

    /**
     * Retrieve booking details, items, and audit history.
     *
     * @param int $booking_id Booking ID.
     * @return array|null|WP_Error
     */
    public static function get_booking( $booking_id ) {

        global $wpdb;

        $booking_id = absint( $booking_id );

        if ( ! $booking_id ) {
            return null;
        }

        $tables = PT_ERM_Schema::get_tables();
        $wpdb->last_error = '';
        $booking = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT bookings.*,
                    users.display_name AS customer_name,
                    users.user_email AS customer_email
                FROM {$tables['bookings']} AS bookings
                LEFT JOIN {$wpdb->users} AS users
                    ON users.ID = bookings.customer_id
                WHERE bookings.id = %d
                LIMIT 1",
                $booking_id
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return new WP_Error(
                'admin_booking_load_failed',
                __( 'The booking could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        if ( ! is_array( $booking ) ) {
            return null;
        }

        $wpdb->last_error = '';
        $booking['items'] = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
                FROM {$tables['booking_items']}
                WHERE booking_id = %d
                ORDER BY id ASC",
                $booking_id
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $booking['items'] ) ) {
            return new WP_Error(
                'admin_booking_items_failed',
                __( 'Booking items could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        $booking['events'] = self::get_events( 'booking', $booking_id );

        if ( is_wp_error( $booking['events'] ) ) {
            return $booking['events'];
        }

        return $booking;
    }

    /**
     * Retrieve audit events for a booking or item.
     *
     * @param string $entity_type Event entity.
     * @param int    $entity_id   Entity ID.
     * @return array|WP_Error
     */
    public static function get_events( $entity_type, $entity_id ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $wpdb->last_error = '';
        $events = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT events.*,
                    users.display_name AS actor_name
                FROM {$tables['booking_events']} AS events
                LEFT JOIN {$wpdb->users} AS users
                    ON users.ID = events.actor_user_id
                WHERE events.entity_type = %s
                    AND events.entity_id = %d
                ORDER BY events.created_at DESC, events.id DESC",
                sanitize_key( $entity_type ),
                absint( $entity_id )
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $events ) ) {
            return new WP_Error(
                'admin_booking_events_failed',
                __( 'The audit history could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $events;
    }

    /**
     * Update an item's operational state and record the change atomically.
     *
     * @param int    $item_id  Booking item ID.
     * @param string $new_state Operational item state.
     * @param int    $actor_id Administrator user ID.
     * @return bool|WP_Error
     */
    public static function update_booking_item_state( $item_id, $new_state, $actor_id ) {

        global $wpdb;

        $allowed_states = array(
            'awaiting_fulfilment',
            'ready_for_collection',
            'rented_out',
            'returned',
            'cancelled',
        );
        $item_id  = absint( $item_id );
        $actor_id = absint( $actor_id );
        $new_state = sanitize_key( $new_state );

        if (
            ! $item_id ||
            ! $actor_id ||
            ! get_userdata( $actor_id ) ||
            ! in_array( $new_state, $allowed_states, true )
        ) {
            return new WP_Error(
                'invalid_booking_item_state',
                __( 'The rental item update request is invalid.', 'pt-equipment-rental-manager' )
            );
        }

        $tables = PT_ERM_Schema::get_tables();

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'booking_item_transaction_failed',
                __( 'The rental item could not be updated.', 'pt-equipment-rental-manager' )
            );
        }

        $wpdb->last_error = '';
        $item = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT items.id,
                    items.booking_id,
                    items.item_status,
                    items.collected_at,
                    items.returned_at,
                    bookings.booking_status
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE items.id = %d
                LIMIT 1
                FOR UPDATE",
                $item_id
            ),
            ARRAY_A
        );

        if ( ! is_array( $item ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_item_not_found',
                __( 'The rental item could not be found.', 'pt-equipment-rental-manager' )
            );
        }

        if ( in_array( $item['booking_status'], array( 'cancelled', 'rejected', 'expired', 'completed' ), true ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'terminal_booking_item_update',
                __( 'Rental items on a completed or closed booking cannot be changed.', 'pt-equipment-rental-manager' )
            );
        }

        $current_state = self::normalize_item_state( $item['item_status'] );
        $transitions   = array(
            'awaiting_fulfilment' => array( 'ready_for_collection', 'cancelled' ),
            'ready_for_collection' => array( 'awaiting_fulfilment', 'rented_out', 'cancelled' ),
            'rented_out'           => array( 'returned' ),
            'overdue'              => array( 'returned' ),
            'returned'             => array(),
            'cancelled'            => array(),
        );

        if (
            $current_state === $new_state
        ) {
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error(
                    'booking_item_commit_failed',
                    __( 'The rental item could not be updated.', 'pt-equipment-rental-manager' )
                );
            }

            return true;
        }

        if (
            ! isset( $transitions[ $current_state ] ) ||
            ! in_array( $new_state, $transitions[ $current_state ], true )
        ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'invalid_booking_item_transition',
                __( 'This rental item cannot be moved from its current state to the selected state.', 'pt-equipment-rental-manager' )
            );
        }

        $now = current_time( 'mysql' );
        $update_data = array(
            'item_status' => $new_state,
        );
        $formats = array( '%s' );

        if ( 'rented_out' === $new_state && empty( $item['collected_at'] ) ) {
            $update_data['collected_at'] = $now;
            $formats[] = '%s';
        }

        if ( 'returned' === $new_state ) {
            $update_data['returned_at'] = $now;
            $formats[] = '%s';
        }

        $updated = $wpdb->update(
            $tables['booking_items'],
            $update_data,
            array(
                'id'          => $item_id,
                'item_status' => $item['item_status'],
            ),
            $formats,
            array( '%d', '%s' )
        );

        if ( 1 !== (int) $updated ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_item_update_failed',
                __( 'The rental item could not be updated.', 'pt-equipment-rental-manager' )
            );
        }

        $event_data = wp_json_encode(
            array(
                'previous_status' => (string) $item['item_status'],
                'new_status'      => $new_state,
            )
        );

        if ( ! is_string( $event_data ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_item_event_encoding_failed',
                __( 'The rental item change could not be audited.', 'pt-equipment-rental-manager' )
            );
        }

        $event_inserted = $wpdb->insert(
            $tables['booking_events'],
            array(
                'entity_type'       => 'booking_item',
                'entity_id'         => $item_id,
                'event_type'        => 'booking_item_status_changed',
                'event_description' => sprintf(
                    /* translators: 1: old status, 2: new status */
                    __( 'Rental item status changed from %1$s to %2$s.', 'pt-equipment-rental-manager' ),
                    (string) $item['item_status'],
                    $new_state
                ),
                'event_data'        => $event_data,
                'actor_user_id'     => $actor_id,
                'created_at'        => $now,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
        );

        if ( false === $event_inserted || false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'booking_item_event_insert_failed',
                __( 'The rental item change could not be saved to the audit history.', 'pt-equipment-rental-manager' )
            );
        }

        return true;
    }

    /**
     * Map legacy item states for safe operational summaries, without changing storage.
     *
     * @param string $state Stored item status.
     * @return string
     */
    public static function normalize_item_state( $state ) {

        $legacy = array(
            'pending'          => 'awaiting_fulfilment',
            'confirmed'        => 'awaiting_fulfilment',
            'preparing'        => 'ready_for_collection',
            'collected'        => 'rented_out',
            'completed'        => 'returned',
        );
        $state = sanitize_key( $state );

        return isset( $legacy[ $state ] )
            ? $legacy[ $state ]
            : $state;
    }

    /**
     * Derive a booking operational state from its item records.
     *
     * @param array  $items         Booking items.
     * @param string $booking_state Stored legacy booking state.
     * @return string
     */
    public static function get_booking_operational_state( $items, $booking_state = '' ) {

        if ( empty( $items ) ) {
            return 'unavailable';
        }

        $states = array();

        foreach ( $items as $item ) {
            $state = self::normalize_item_state(
                isset( $item['item_status'] ) ? $item['item_status'] : ''
            );

            if (
                'rented_out' === $state &&
                ! empty( $item['rental_end_date'] ) &&
                $item['rental_end_date'] < current_time( 'Y-m-d' )
            ) {
                $state = 'overdue';
            }

            $states[] = $state;
        }

        $active_states = array_values(
            array_filter(
                $states,
                static function ( $state ) {
                    return 'cancelled' !== $state;
                }
            )
        );

        if ( empty( $active_states ) ) {
            return 'cancelled';
        }

        if ( count( array_unique( $active_states ) ) === 1 && 'returned' === $active_states[0] ) {
            return 'returned';
        }

        if ( in_array( 'overdue', $active_states, true ) ) {
            return 'overdue';
        }

        if ( in_array( 'returned', $active_states, true ) ) {
            return 'partially_returned';
        }

        if ( in_array( 'rented_out', $active_states, true ) ) {
            return 'rented_out';
        }

        if ( in_array( 'ready_for_collection', $active_states, true ) ) {
            return 'ready_for_collection';
        }

        if ( in_array( 'awaiting_fulfilment', $active_states, true ) ) {
            return 'awaiting_fulfilment';
        }

        return 'unavailable';
    }

    /**
     * Retrieve booking totals for a date range.
     *
     * @param string $from Inclusive start date.
     * @param string $to   Inclusive end date.
     * @return array|WP_Error
     */
    public static function get_report_summary( $from, $to ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $wpdb->last_error = '';
        $summary_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT currency,
                    COUNT(*) AS booking_count,
                    COALESCE(SUM(rental_total), 0) AS rental_charges,
                    COALESCE(SUM(rental_amount_paid), 0) AS amount_recorded_paid
                FROM {$tables['bookings']}
                WHERE DATE(created_at) >= %s
                    AND DATE(created_at) <= %s
                GROUP BY currency
                ORDER BY currency ASC",
                $from,
                $to
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $summary_rows ) ) {
            return new WP_Error(
                'admin_report_summary_failed',
                __( 'The report summary could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        $today   = current_time( 'Y-m-d' );
        $week_to = wp_date( 'Y-m-d', current_datetime()->getTimestamp() + ( 7 * DAY_IN_SECONDS ) );
        $wpdb->last_error = '';
        $operational_metrics = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COALESCE(SUM(CASE
                        WHEN items.item_status IN ('collected', 'in_progress', 'rented_out', 'overdue')
                            AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired', 'completed')
                        THEN 1 ELSE 0 END), 0) AS active_rentals,
                    COALESCE(SUM(CASE
                        WHEN items.rental_start_date >= %s
                            AND items.rental_start_date <= %s
                            AND items.item_status NOT IN ('cancelled', 'returned', 'completed', 'under_inspection', 'damaged')
                            AND bookings.booking_status IN ('confirmed', 'in_progress')
                        THEN 1 ELSE 0 END), 0) AS upcoming_collections,
                    COALESCE(SUM(CASE
                        WHEN items.rental_end_date < %s
                            AND items.item_status IN ('collected', 'in_progress', 'rented_out', 'overdue')
                            AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired', 'completed')
                        THEN 1 ELSE 0 END), 0) AS overdue_items
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id",
                $today,
                $week_to,
                $today
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $operational_metrics ) ) {
            return new WP_Error(
                'admin_report_operational_metrics_failed',
                __( 'Current rental operations could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        $wpdb->last_error = '';
        $item_state_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT bookings.currency,
                    SUM(CASE WHEN items.item_status IN ('collected', 'in_progress', 'rented_out', 'overdue') THEN 1 ELSE 0 END) AS active_rental_items,
                    SUM(CASE WHEN items.item_status IN ('returned', 'completed') THEN 1 ELSE 0 END) AS completed_rental_items
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE DATE(bookings.created_at) >= %s
                    AND DATE(bookings.created_at) <= %s
                    AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired')
                GROUP BY bookings.currency",
                $from,
                $to
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $item_state_rows ) ) {
            return new WP_Error(
                'admin_report_item_states_failed',
                __( 'Rental operational state data could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        $item_states_by_currency = array();
        foreach ( $item_state_rows as $row ) {
            $item_states_by_currency[ $row['currency'] ] = $row;
        }

        $summary = array(
            'booking_count'      => 0,
            'active_rentals'      => absint( $operational_metrics['active_rentals'] ),
            'upcoming_collections' => absint( $operational_metrics['upcoming_collections'] ),
            'overdue_items'       => absint( $operational_metrics['overdue_items'] ),
            'currencies'          => array(),
        );
        foreach ( $summary_rows as $row ) {
            $currency = sanitize_text_field( $row['currency'] );
            $row['active_rental_items'] = isset( $item_states_by_currency[ $currency ] )
                ? absint( $item_states_by_currency[ $currency ]['active_rental_items'] )
                : 0;
            $row['completed_rental_items'] = isset( $item_states_by_currency[ $currency ] )
                ? absint( $item_states_by_currency[ $currency ]['completed_rental_items'] )
                : 0;
            $summary['booking_count'] += absint( $row['booking_count'] );
            $summary['currencies'][] = $row;
        }

        return $summary;
    }

    /**
     * Retrieve month-by-month booking totals.
     *
     * @param string $from Inclusive start date.
     * @param string $to   Inclusive end date.
     * @return array|WP_Error
     */
    public static function get_booking_trends( $from, $to ) {

        global $wpdb;

        $table = PT_ERM_Schema::get_tables()['bookings'];
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DATE_FORMAT(created_at, '%%Y-%%m') AS period,
                    currency,
                    COUNT(*) AS bookings,
                    COALESCE(SUM(rental_total), 0) AS rental_charges,
                    COALESCE(SUM(rental_amount_paid), 0) AS amount_recorded_paid
                FROM {$table}
                WHERE DATE(created_at) >= %s
                    AND DATE(created_at) <= %s
                GROUP BY DATE_FORMAT(created_at, '%%Y-%%m'), currency
                ORDER BY period ASC, currency ASC",
                $from,
                $to
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'admin_booking_trends_failed',
                __( 'Booking trends could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Retrieve popular rental equipment for a booking date range.
     *
     * @param string $from Inclusive start date.
     * @param string $to   Inclusive end date.
     * @param int    $limit Maximum rows.
     * @return array|WP_Error
     */
    public static function get_popular_equipment( $from, $to, $limit = 10 ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $limit  = min( 50, max( 1, absint( $limit ) ) );
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT items.product_id,
                    items.product_name,
                    SUM(items.quantity) AS units_booked,
                    SUM(items.quantity * items.rental_days) AS booked_unit_days
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE DATE(bookings.created_at) >= %s
                    AND DATE(bookings.created_at) <= %s
                    AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired')
                    AND items.item_status <> 'cancelled'
                GROUP BY items.product_id, items.product_name
                ORDER BY units_booked DESC, booked_unit_days DESC
                LIMIT %d",
                $from,
                $to,
                $limit
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'admin_popular_equipment_failed',
                __( 'Equipment booking totals could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Retrieve booked unit-days by product for rental dates overlapping a range.
     *
     * @param string $from Inclusive start date.
     * @param string $to   Inclusive end date.
     * @return array|WP_Error
     */
    public static function get_rental_unit_days( $from, $to ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT items.product_id,
                    SUM(
                        GREATEST(
                            0,
                            DATEDIFF(
                                LEAST(items.rental_end_date, DATE_ADD(%s, INTERVAL 1 DAY)),
                                GREATEST(items.rental_start_date, %s)
                            )
                        ) * items.quantity
                    ) AS booked_unit_days
                FROM {$tables['booking_items']} AS items
                INNER JOIN {$tables['bookings']} AS bookings
                    ON bookings.id = items.booking_id
                WHERE items.rental_start_date <= %s
                    AND items.rental_end_date > %s
                    AND items.item_status <> 'cancelled'
                    AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired')
                GROUP BY items.product_id",
                $to,
                $from,
                $to,
                $from
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'admin_rental_unit_days_failed',
                __( 'Equipment utilization data could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Retrieve the most active rental customers for a date range.
     *
     * @param string $from Inclusive start date.
     * @param string $to   Inclusive end date.
     * @param int    $limit Maximum rows.
     * @return array|WP_Error
     */
    public static function get_top_customers( $from, $to, $limit = 10 ) {

        global $wpdb;

        $table = PT_ERM_Schema::get_tables()['bookings'];
        $limit = min( 50, max( 1, absint( $limit ) ) );
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT bookings.customer_id,
                    bookings.currency,
                    users.display_name AS customer_name,
                    users.user_email AS customer_email,
                    COUNT(*) AS booking_count,
                    COALESCE(SUM(bookings.rental_total), 0) AS rental_charges,
                    COALESCE(SUM(bookings.rental_amount_paid), 0) AS amount_recorded_paid
                FROM {$table} AS bookings
                LEFT JOIN {$wpdb->users} AS users
                    ON users.ID = bookings.customer_id
                WHERE DATE(bookings.created_at) >= %s
                    AND DATE(bookings.created_at) <= %s
                GROUP BY bookings.customer_id, bookings.currency, users.display_name, users.user_email
                ORDER BY booking_count DESC, rental_charges DESC
                LIMIT %d",
                $from,
                $to,
                $limit
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'admin_top_customers_failed',
                __( 'Customer booking summaries could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Retrieve date-by-date reservations and availability blocks.
     *
     * End dates are exclusive for both booking items and overrides.
     *
     * @param int    $product_id Product ID.
     * @param string $start      First visible date.
     * @param int    $days       Number of calendar days.
     * @param int    $buffer     Buffer days applied around reservations.
     * @return array|WP_Error
     */
    public static function get_product_calendar( $product_id, $start, $days, $buffer = 0 ) {

        return PT_ERM_Rental_Availability::get_calendar(
            $product_id,
            $start,
            $days,
            $buffer
        );
    }

    /**
     * Retrieve the latest availability overrides for one product.
     *
     * @param int $product_id Product ID.
     * @param int $limit      Maximum rows.
     * @return array|WP_Error
     */
    public static function get_product_overrides( $product_id, $limit = 50 ) {

        global $wpdb;

        $table = PT_ERM_Schema::get_tables()['availability_overrides'];
        $limit = min( 100, max( 1, absint( $limit ) ) );
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
                FROM {$table}
                WHERE product_id = %d
                ORDER BY start_date DESC, id DESC
                LIMIT %d",
                absint( $product_id ),
                $limit
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
            return new WP_Error(
                'product_overrides_failed',
                __( 'Availability overrides could not be loaded.', 'pt-equipment-rental-manager' )
            );
        }

        return $rows;
    }

    /**
     * Save an availability override and append an audit event.
     *
     * @param array $data    Validated override values.
     * @param int   $actor_id Administrator user ID.
     * @return int|WP_Error Override ID or error.
     */
    public static function save_override( $data, $actor_id ) {

        global $wpdb;

        $tables    = PT_ERM_Schema::get_tables();
        $override_id = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
        $product_id  = absint( $data['product_id'] );
        $now         = current_time( 'mysql' );
        $event_type  = $override_id
            ? 'availability_override_updated'
            : 'availability_override_created';

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'override_transaction_failed',
                __( 'The availability change could not be saved.', 'pt-equipment-rental-manager' )
            );
        }

        if ( $override_id ) {
            $wpdb->last_error = '';
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT id, product_id, quantity, override_type, start_date, end_date, notes
                    FROM {$tables['availability_overrides']}
                    WHERE id = %d
                    LIMIT 1
                    FOR UPDATE",
                    $override_id
                ),
                ARRAY_A
            );

            if ( ! is_array( $existing ) || absint( $existing['product_id'] ) !== $product_id ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error(
                    'override_not_found',
                    __( 'The availability block could not be found for this product.', 'pt-equipment-rental-manager' )
                );
            }

            $saved = $wpdb->update(
                $tables['availability_overrides'],
                array(
                    'quantity'    => absint( $data['quantity'] ),
                    'override_type' => sanitize_key( $data['override_type'] ),
                    'start_date'  => $data['start_date'],
                    'end_date'    => $data['end_date'],
                    'notes'       => $data['notes'],
                    'updated_at'  => $now,
                ),
                array( 'id' => $override_id ),
                array( '%d', '%s', '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );

            if ( false === $saved ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error(
                    'override_update_failed',
                    __( 'The availability block could not be updated.', 'pt-equipment-rental-manager' )
                );
            }
        } else {
            $saved = $wpdb->insert(
                $tables['availability_overrides'],
                array(
                    'product_id'   => $product_id,
                    'quantity'     => absint( $data['quantity'] ),
                    'override_type' => sanitize_key( $data['override_type'] ),
                    'start_date'   => $data['start_date'],
                    'end_date'     => $data['end_date'],
                    'notes'        => $data['notes'],
                    'created_by'   => absint( $actor_id ),
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ),
                array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
            );

            if ( false === $saved ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error(
                    'override_insert_failed',
                    __( 'The availability block could not be saved.', 'pt-equipment-rental-manager' )
                );
            }

            $override_id = absint( $wpdb->insert_id );
        }

        $event_data = wp_json_encode(
            array(
                'before' => $override_id && isset( $existing )
                    ? array(
                        'quantity'     => absint( $existing['quantity'] ),
                        'override_type' => sanitize_key( $existing['override_type'] ),
                        'start_date'   => $existing['start_date'],
                        'end_date'     => $existing['end_date'],
                        'notes'        => $existing['notes'],
                    )
                    : null,
                'after'  => array(
                    'product_id'   => $product_id,
                    'quantity'     => absint( $data['quantity'] ),
                    'override_type' => sanitize_key( $data['override_type'] ),
                    'start_date'   => $data['start_date'],
                    'end_date'     => $data['end_date'],
                    'notes'        => $data['notes'],
                ),
            )
        );

        if ( ! is_string( $event_data ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'override_event_encoding_failed',
                __( 'The availability change could not be audited.', 'pt-equipment-rental-manager' )
            );
        }

        $event_inserted = $wpdb->insert(
            $tables['booking_events'],
            array(
                'entity_type'       => 'availability_override',
                'entity_id'         => $override_id,
                'event_type'        => $event_type,
                'event_description' => $override_id && isset( $existing )
                    ? __( 'Availability block updated.', 'pt-equipment-rental-manager' )
                    : __( 'Availability block created.', 'pt-equipment-rental-manager' ),
                'event_data'        => $event_data,
                'actor_user_id'     => absint( $actor_id ),
                'created_at'        => $now,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
        );

        if ( false === $event_inserted || false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'override_event_insert_failed',
                __( 'The availability change could not be saved to the audit history.', 'pt-equipment-rental-manager' )
            );
        }

        return $override_id;
    }

    /**
     * Delete an availability override and append an audit event.
     *
     * @param int $override_id Override ID.
     * @param int $actor_id    Administrator user ID.
     * @return bool|WP_Error
     */
    public static function delete_override( $override_id, $actor_id ) {

        global $wpdb;

        $tables      = PT_ERM_Schema::get_tables();
        $override_id = absint( $override_id );

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'override_transaction_failed',
                __( 'The availability block could not be deleted.', 'pt-equipment-rental-manager' )
            );
        }

        $wpdb->last_error = '';
        $override = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$tables['availability_overrides']}
                WHERE id = %d
                LIMIT 1
                FOR UPDATE",
                $override_id
            ),
            ARRAY_A
        );

        if ( ! is_array( $override ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'override_not_found',
                __( 'The availability block could not be found.', 'pt-equipment-rental-manager' )
            );
        }

        $deleted = $wpdb->delete(
            $tables['availability_overrides'],
            array( 'id' => $override_id ),
            array( '%d' )
        );

        if ( 1 !== (int) $deleted ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'override_delete_failed',
                __( 'The availability block could not be deleted.', 'pt-equipment-rental-manager' )
            );
        }

        $event_data = wp_json_encode(
            array(
                'product_id'   => absint( $override['product_id'] ),
                'quantity'     => absint( $override['quantity'] ),
                'override_type' => sanitize_key( $override['override_type'] ),
                'start_date'   => $override['start_date'],
                'end_date'     => $override['end_date'],
            )
        );

        if ( ! is_string( $event_data ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'override_event_encoding_failed',
                __( 'The availability deletion could not be audited.', 'pt-equipment-rental-manager' )
            );
        }

        $event_inserted = $wpdb->insert(
            $tables['booking_events'],
            array(
                'entity_type'       => 'availability_override',
                'entity_id'         => $override_id,
                'event_type'        => 'availability_override_deleted',
                'event_description' => __( 'Availability block deleted.', 'pt-equipment-rental-manager' ),
                'event_data'        => $event_data,
                'actor_user_id'     => absint( $actor_id ),
                'created_at'        => current_time( 'mysql' ),
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
        );

        if ( false === $event_inserted || false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error(
                'override_event_insert_failed',
                __( 'The availability deletion could not be saved to the audit history.', 'pt-equipment-rental-manager' )
            );
        }

        return true;
    }

    /**
     * Prepare a query with an optional ordered list of values.
     *
     * @param string $query  SQL query.
     * @param array  $values Values.
     * @return string
     */
    private static function prepare_query( $query, $values ) {

        global $wpdb;

        return empty( $values )
            ? $query
            : $wpdb->prepare( $query, $values );
    }
}
