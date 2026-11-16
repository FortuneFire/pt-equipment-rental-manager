<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Validates rental capacity for classic checkout and the equipment calendar.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Rental_Availability {

    /**
     * Product meta key storing total rental capacity independently of Woo stock.
     */
    const CAPACITY_META_KEY = '_pt_erm_rental_stock_quantity';

    /**
     * Advisory locks held during classic checkout.
     *
     * @var array
     */
    private static $locked_products = array();

    /**
     * Whether an availability notice has already been added in this request.
     *
     * @var bool
     */
    private static $notice_added = false;

    /**
     * Register classic checkout availability checks.
     *
     * @return void
     */
    public static function init() {

        add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'validate_cart' ) );
        add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_checkout' ), 5 );
        add_action( 'shutdown', array( __CLASS__, 'release_locks' ), 0 );
    }

    /**
     * Read a configured rental capacity.
     *
     * @param int $product_id Product ID.
     * @return int|null Capacity, or null when no valid capacity is configured.
     */
    public static function get_capacity( $product_id ) {

        $value = get_post_meta( absint( $product_id ), self::CAPACITY_META_KEY, true );

        if (
            ! is_scalar( $value ) ||
            ! preg_match( '/^(0|[1-9][0-9]*)$/D', (string) $value ) ||
            (float) $value > 2147483647
        ) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Validate the current cart without holding checkout locks.
     *
     * @return void
     */
    public static function validate_cart() {

        self::validate_current_cart( false );
    }

    /**
     * Validate and lock rental products immediately before classic checkout creates an order.
     *
     * @return void
     */
    public static function validate_checkout() {

        self::validate_current_cart( true );
    }

    /**
     * Validate the rental lines of a saved order while holding product locks.
     *
     * The order ID is excluded so an idempotent retry does not count its own booking twice.
     *
     * @param array $items Rental item snapshots.
     * @param int   $order_id WooCommerce order ID.
     * @return true|WP_Error
     */
    public static function validate_booking_items( $items, $order_id, $scheduling_mode ) {

        return self::validate_items(
            $items,
            absint( $order_id ),
            true,
            $scheduling_mode
        );
    }

    /**
     * Get daily capacity, reservations and unavailable-period totals for a product calendar.
     *
     * @param int    $product_id Product ID.
     * @param string $start      First visible date.
     * @param int    $days       Number of visible days.
     * @param int    $buffer     Turnaround buffer applied around bookings.
     * @return array|WP_Error
     */
    public static function get_calendar( $product_id, $start, $days, $buffer = 0 ) {

        $product_id = absint( $product_id );
        $days       = min( 62, max( 1, absint( $days ) ) );
        $buffer     = min( 30, max( 0, absint( $buffer ) ) );
        $start_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $start );

        if ( ! $product_id || ! $start_date || $start_date->format( 'Y-m-d' ) !== $start ) {
            return new WP_Error(
                'invalid_rental_calendar',
                __( 'A valid rental product and calendar start date are required.', 'pt-equipment-rental-manager' )
            );
        }

        $end_date = $start_date->modify( '+' . $days . ' days' );
        $loads    = self::get_product_loads(
            $product_id,
            $start_date->format( 'Y-m-d' ),
            $end_date->format( 'Y-m-d' ),
            $buffer,
            0
        );

        if ( is_wp_error( $loads ) ) {
            return $loads;
        }

        $events   = $loads['events'];
        $overrides = $loads['overrides'];
        ksort( $events, SORT_STRING );

        $capacity = self::get_capacity( $product_id );
        $reserved = 0;
        $blocked  = 0;
        $event_dates = array_keys( $events );
        $event_index = 0;
        $calendar = array();

        for ( $offset = 0; $offset < $days; $offset++ ) {
            $date = $start_date->modify( '+' . $offset . ' days' )->format( 'Y-m-d' );

            while ( isset( $event_dates[ $event_index ] ) && $event_dates[ $event_index ] <= $date ) {
                $event = $events[ $event_dates[ $event_index ] ];
                $reserved += $event['reserved'];
                $blocked  += $event['blocked'];
                $event_index++;
            }

            $calendar[ $date ] = array(
                'capacity'  => $capacity,
                'reserved'  => $reserved,
                'blocked'   => $blocked,
                'remaining' => null === $capacity
                    ? null
                    : $capacity - $reserved - $blocked,
                'overrides' => array(),
            );

            foreach ( $overrides as $override ) {
                if ( $date >= $override['start_date'] && $date < $override['end_date'] ) {
                    $calendar[ $date ]['overrides'][] = $override;
                }
            }
        }

        return $calendar;
    }

    /**
     * Release any advisory locks acquired for this request.
     *
     * @return void
     */
    public static function release_locks() {

        global $wpdb;

        foreach ( array_reverse( array_keys( self::$locked_products ) ) as $product_id ) {
            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    self::get_lock_name( $product_id )
                )
            );
            unset( self::$locked_products[ $product_id ] );
        }
    }

    /**
     * Validate all rental cart lines, failing closed when capacity cannot be checked.
     *
     * @param bool $lock Whether to serialize the final checkout check.
     * @return void
     */
    private static function validate_current_cart( $lock ) {

        if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
            return;
        }

        $items = array();
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if (
                ! is_array( $cart_item ) ||
                empty( $cart_item['pt_erm_rental'] ) ||
                ! is_array( $cart_item['pt_erm_rental'] )
            ) {
                continue;
            }

            $rental = $cart_item['pt_erm_rental'];
            $items[] = array(
                'product_id' => isset( $cart_item['product_id'] ) && is_scalar( $cart_item['product_id'] )
                    ? absint( $cart_item['product_id'] )
                    : 0,
                'quantity'   => isset( $cart_item['quantity'] ) && is_scalar( $cart_item['quantity'] )
                    ? absint( $cart_item['quantity'] )
                    : 0,
                'start_date' => isset( $rental['start_date'] ) && is_scalar( $rental['start_date'] )
                    ? (string) $rental['start_date']
                    : '',
                'end_date'   => isset( $rental['end_date'] ) && is_scalar( $rental['end_date'] )
                    ? (string) $rental['end_date']
                    : '',
                'rental_days' => isset( $rental['rental_days'] ) ? absint( $rental['rental_days'] ) : 0,
                'scheduling_mode' => isset( $rental['scheduling_mode'] ) && is_string( $rental['scheduling_mode'] )
                    ? $rental['scheduling_mode']
                    : '',
                'schedule_invalidated' => ! empty( $rental['schedule_invalidated'] ),
            );
        }

        if ( empty( $items ) ) {
            return;
        }

        $result = self::validate_items( $items, 0, $lock );

        if ( is_wp_error( $result ) ) {
            if ( $lock ) {
                self::release_locks();
            }
            self::add_checkout_notice( $result->get_error_message() );
        }
    }

    /**
     * Check schedules and quantities against reservations, blocks and configured capacity.
     *
     * @param array $items Rental line snapshots.
     * @param int   $exclude_order_id Order to exclude for an idempotent retry.
     * @param bool  $lock Whether to acquire product locks before reading capacity.
     * @return true|WP_Error
     */
    private static function validate_items( $items, $exclude_order_id, $lock, $scheduling_mode = null ) {

        if ( ! is_array( $items ) ) {
            return new WP_Error(
                'invalid_rental_availability_items',
                __( 'Rental availability could not be verified for this request.', 'pt-equipment-rental-manager' )
            );
        }

        if ( ! class_exists( 'PT_ERM_Admin_Settings' ) ) {
            return new WP_Error(
                'rental_schedule_unavailable',
                __( 'Rental scheduling could not be verified. Please try again later.', 'pt-equipment-rental-manager' )
            );
        }

        $mode = null === $scheduling_mode
            ? PT_ERM_Admin_Settings::get_scheduling_mode()
            : $scheduling_mode;

        if ( ! in_array( $mode, array( 'order', 'item' ), true ) ) {
            return new WP_Error(
                'invalid_rental_scheduling_mode',
                __( 'The rental scheduling mode could not be verified.', 'pt-equipment-rental-manager' )
            );
        }
        $groups = array();
        $shared_schedule = null;
        $buffer = PT_ERM_Admin_Settings::get_availability_buffer_days();

        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                return new WP_Error(
                    'invalid_rental_availability_items',
                    __( 'Rental availability could not be verified for this request.', 'pt-equipment-rental-manager' )
                );
            }

            if (
                isset( $item['scheduling_mode'] )
                && (
                    $mode !== $item['scheduling_mode']
                    || ! empty( $item['schedule_invalidated'] )
                )
            ) {
                $message = 'order' === $mode
                    ? __( 'Apply one shared collection and return date to all rental items in your cart before continuing.', 'pt-equipment-rental-manager' )
                    : __( 'The rental scheduling mode changed. Remove the affected items and add them again from their product pages to select individual dates.', 'pt-equipment-rental-manager' );

                return new WP_Error(
                    'rental_scheduling_mode_changed',
                    $message
                );
            }

            $product_id = isset( $item['product_id'] ) && is_scalar( $item['product_id'] )
                ? absint( $item['product_id'] )
                : 0;
            $quantity = isset( $item['quantity'] ) && is_scalar( $item['quantity'] )
                ? absint( $item['quantity'] )
                : 0;
            $start = isset( $item['start_date'] ) && is_scalar( $item['start_date'] )
                ? (string) $item['start_date']
                : '';
            $end = isset( $item['end_date'] ) && is_scalar( $item['end_date'] )
                ? (string) $item['end_date']
                : '';
            $days = isset( $item['rental_days'] ) && is_scalar( $item['rental_days'] )
                ? absint( $item['rental_days'] )
                : 0;
            $start_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $start );
            $end_date   = DateTimeImmutable::createFromFormat( '!Y-m-d', $end );

            if (
                ! $product_id ||
                ! $quantity ||
                ! $days ||
                ! $start_date ||
                ! $end_date ||
                $start_date->format( 'Y-m-d' ) !== $start ||
                $end_date->format( 'Y-m-d' ) !== $end ||
                $end_date <= $start_date ||
                (int) $start_date->diff( $end_date )->days !== $days
            ) {
                return new WP_Error(
                    'invalid_rental_availability_request',
                    __( 'A rental item has invalid dates, duration, product or quantity.', 'pt-equipment-rental-manager' )
                );
            }

            if ( 'yes' !== get_post_meta( $product_id, '_pt_erm_is_rentable', true ) ) {
                return new WP_Error(
                    'rental_product_unavailable',
                    __( 'A product in your rental cart is no longer configured for rental.', 'pt-equipment-rental-manager' )
                );
            }

            $schedule = array(
                'start_date'  => $start,
                'end_date'    => $end,
                'rental_days' => $days,
            );
            if ( 'order' === $mode ) {
                if ( null === $shared_schedule ) {
                    $shared_schedule = $schedule;
                } elseif ( $shared_schedule !== $schedule ) {
                    return new WP_Error(
                        'inconsistent_order_rental_schedule',
                        __( 'All rental items must use the same collection date, return date and duration.', 'pt-equipment-rental-manager' )
                    );
                }
            }

            $capacity = self::get_capacity( $product_id );
            if ( null === $capacity ) {
                $product_name = wp_strip_all_tags( get_the_title( $product_id ) );
                return new WP_Error(
                    'rental_capacity_unconfigured',
                    sprintf(
                        /* translators: %s: product name */
                        __( 'Rental stock quantity is not configured for "%s". Please contact the rental administrator.', 'pt-equipment-rental-manager' ),
                        $product_name
                    )
                );
            }

            if ( ! isset( $groups[ $product_id ] ) ) {
                $groups[ $product_id ] = array(
                    'capacity' => $capacity,
                    'items'    => array(),
                );
            } elseif ( $groups[ $product_id ]['capacity'] !== $capacity ) {
                return new WP_Error(
                    'rental_capacity_changed',
                    __( 'Rental capacity changed while checkout was being validated. Please try again.', 'pt-equipment-rental-manager' )
                );
            }

            $groups[ $product_id ]['items'][] = array(
                'start_date'  => $start,
                'end_date'    => $end,
                'quantity'    => $quantity,
            );
        }

        if ( empty( $groups ) ) {
            return true;
        }

        if ( $lock ) {
            $locked = self::acquire_locks( array_keys( $groups ) );
            if ( is_wp_error( $locked ) ) {
                return $locked;
            }

            foreach ( array_keys( $groups ) as $product_id ) {
                wp_cache_delete( $product_id, 'post_meta' );
                $capacity = self::get_capacity( $product_id );
                if (
                    null === $capacity ||
                    'yes' !== get_post_meta( $product_id, '_pt_erm_is_rentable', true )
                ) {
                    self::release_locks();
                    return new WP_Error(
                        'rental_capacity_changed',
                        __( 'Rental capacity changed while checkout was being validated. Please try again.', 'pt-equipment-rental-manager' )
                    );
                }
                $groups[ $product_id ]['capacity'] = $capacity;
            }
        }

        foreach ( $groups as $product_id => $group ) {
            $min_start = min( array_column( $group['items'], 'start_date' ) );
            $max_end   = max( array_column( $group['items'], 'end_date' ) );
            $loads     = self::get_product_loads(
                $product_id,
                $min_start,
                $max_end,
                $buffer,
                $exclude_order_id
            );

            if ( is_wp_error( $loads ) ) {
                if ( $lock ) {
                    self::release_locks();
                }
                return $loads;
            }

            $events = $loads['events'];
            foreach ( $group['items'] as $item ) {
                self::add_interval_events(
                    $events,
                    $item['start_date'],
                    $item['end_date'],
                    $item['quantity'],
                    'requested'
                );
            }
            ksort( $events, SORT_STRING );

            $reserved  = 0;
            $blocked   = 0;
            $requested = 0;

            foreach ( $events as $date => $event ) {
                $reserved  += $event['reserved'];
                $blocked   += $event['blocked'];
                $requested += $event['requested'];

                if ( $requested > 0 && $reserved + $blocked + $requested > $group['capacity'] ) {
                    $product_name = wp_strip_all_tags( get_the_title( $product_id ) );
                    if ( $lock ) {
                        self::release_locks();
                    }
                    return new WP_Error(
                        'rental_capacity_exceeded',
                        sprintf(
                            /* translators: 1: product name, 2: date */
                            __( 'There is not enough rental stock for "%1$s" on %2$s. Reduce the quantity or choose different dates.', 'pt-equipment-rental-manager' ),
                            $product_name,
                            $date
                        )
                    );
                }
            }
        }

        return true;
    }

    /**
     * Read booking and unavailable-period intervals using the same rules for checkout and calendar.
     *
     * @param int    $product_id Product ID.
     * @param string $start      Requested start date.
     * @param string $end        Requested exclusive end date.
     * @param int    $buffer     Booking turnaround buffer.
     * @param int    $exclude_order_id Order ID to exclude.
     * @return array|WP_Error
     */
    private static function get_product_loads( $product_id, $start, $end, $buffer, $exclude_order_id ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        $query_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $start )
            ->modify( '-' . $buffer . ' days' )
            ->format( 'Y-m-d' );
        $query_end = DateTimeImmutable::createFromFormat( '!Y-m-d', $end )
            ->modify( '+' . $buffer . ' days' )
            ->format( 'Y-m-d' );

        $booking_sql = "SELECT items.rental_start_date AS start_date,
                items.rental_end_date AS end_date,
                items.quantity
            FROM {$tables['booking_items']} AS items
            INNER JOIN {$tables['bookings']} AS bookings
                ON bookings.id = items.booking_id
            WHERE items.product_id = %d
                AND items.rental_start_date < %s
                AND items.rental_end_date > %s
                AND items.item_status NOT IN ('cancelled', 'returned', 'completed')
                AND bookings.booking_status NOT IN ('cancelled', 'rejected', 'expired')
                AND (bookings.hold_expires_at IS NULL OR bookings.hold_expires_at >= %s)";
        $booking_values = array(
            absint( $product_id ),
            $query_end,
            $query_start,
            current_time( 'mysql' ),
        );

        if ( $exclude_order_id ) {
            $booking_sql .= ' AND bookings.woocommerce_order_id <> %d';
            $booking_values[] = absint( $exclude_order_id );
        }

        $wpdb->last_error = '';
        $booking_rows = $wpdb->get_results(
            $wpdb->prepare( $booking_sql, $booking_values ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $booking_rows ) ) {
            return new WP_Error(
                'rental_booking_availability_query_failed',
                __( 'Rental availability could not be verified because booking data is unavailable.', 'pt-equipment-rental-manager' )
            );
        }

        $wpdb->last_error = '';
        $override_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, quantity, override_type, start_date, end_date, notes
                FROM {$tables['availability_overrides']}
                WHERE product_id = %d
                    AND start_date < %s
                    AND end_date > %s",
                absint( $product_id ),
                $end,
                $start
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $override_rows ) ) {
            return new WP_Error(
                'rental_override_availability_query_failed',
                __( 'Rental availability could not be verified because unavailable-period data is unavailable.', 'pt-equipment-rental-manager' )
            );
        }

        $events = array();
        foreach ( $booking_rows as $row ) {
            $booking_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $row['start_date'] );
            $booking_end   = DateTimeImmutable::createFromFormat( '!Y-m-d', $row['end_date'] );
            if ( ! $booking_start || ! $booking_end ) {
                return new WP_Error(
                    'invalid_saved_rental_schedule',
                    __( 'A saved rental schedule is invalid; availability cannot be verified safely.', 'pt-equipment-rental-manager' )
                );
            }
            self::add_interval_events(
                $events,
                $booking_start->modify( '-' . $buffer . ' days' )->format( 'Y-m-d' ),
                $booking_end->modify( '+' . $buffer . ' days' )->format( 'Y-m-d' ),
                absint( $row['quantity'] ),
                'reserved'
            );
        }

        foreach ( $override_rows as $row ) {
            self::add_interval_events(
                $events,
                $row['start_date'],
                $row['end_date'],
                absint( $row['quantity'] ),
                'blocked'
            );
        }

        return array(
            'events'    => $events,
            'overrides' => $override_rows,
        );
    }

    /**
     * Add an exclusive-end quantity interval to the event map.
     *
     * @param array  $events Event map.
     * @param string $start  Inclusive start date.
     * @param string $end    Exclusive end date.
     * @param int    $quantity Units.
     * @param string $kind Event quantity key.
     * @return void
     */
    private static function add_interval_events( &$events, $start, $end, $quantity, $kind ) {

        if ( $end <= $start || ! in_array( $kind, array( 'reserved', 'blocked', 'requested' ), true ) ) {
            return;
        }

        foreach ( array( $start => absint( $quantity ), $end => -absint( $quantity ) ) as $date => $delta ) {
            if ( ! isset( $events[ $date ] ) ) {
                $events[ $date ] = array(
                    'reserved'  => 0,
                    'blocked'   => 0,
                    'requested' => 0,
                );
            }
            $events[ $date ][ $kind ] += $delta;
        }
    }

    /**
     * Acquire product locks in numeric order to serialize checkout capacity checks.
     *
     * @param array $product_ids Product IDs.
     * @return true|WP_Error
     */
    private static function acquire_locks( $product_ids ) {

        global $wpdb;

        $product_ids = array_unique( array_map( 'absint', $product_ids ) );
        sort( $product_ids, SORT_NUMERIC );

        foreach ( $product_ids as $product_id ) {
            if ( isset( self::$locked_products[ $product_id ] ) ) {
                continue;
            }

            $wpdb->last_error = '';
            $acquired = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT GET_LOCK(%s, %d)',
                    self::get_lock_name( $product_id ),
                    10
                )
            );

            if ( ! empty( $wpdb->last_error ) || '1' !== (string) $acquired ) {
                self::release_locks();
                return new WP_Error(
                    'rental_capacity_lock_failed',
                    __( 'Rental availability is temporarily busy and could not be confirmed. Please try again.', 'pt-equipment-rental-manager' )
                );
            }

            self::$locked_products[ $product_id ] = true;
        }

        return true;
    }

    /**
     * Create a short, site-scoped advisory lock name.
     *
     * @param int $product_id Product ID.
     * @return string
     */
    private static function get_lock_name( $product_id ) {

        return 'pt-erm-' . substr( md5( get_current_blog_id() . ':' . absint( $product_id ) ), 0, 40 );
    }

    /**
     * Add one checkout/cart error notice per request.
     *
     * @param string $message Error message.
     * @return void
     */
    private static function add_checkout_notice( $message ) {

        if ( self::$notice_added || ! function_exists( 'wc_add_notice' ) ) {
            return;
        }

        wc_add_notice( $message, 'error' );
        self::$notice_added = true;
    }
}
