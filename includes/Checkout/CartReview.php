<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Tracks whether the current WooCommerce cart has been reviewed.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Cart_Review {

    /**
     * WooCommerce session key storing the reviewed cart fingerprint.
     */
    const SESSION_KEY = 'pt_erm_reviewed_cart_fingerprint';

    /**
     * Whether this request has changed the cart after loading.
     *
     * @var bool
     */
    private static $cart_mutated_this_request = false;

    /**
     * Whether an order-level schedule error was already added this request.
     *
     * @var bool
     */
    private static $schedule_error_added = false;

    /**
     * Register cart-page review tracking.
     *
     * @return void
     */
    public static function init() {

        add_action(
            'wp',
            array( __CLASS__, 'mark_cart_as_reviewed' ),
            20
        );

        $mutation_hooks = array(
            'woocommerce_add_to_cart',
            'woocommerce_cart_item_removed',
            'woocommerce_cart_item_restored',
            'woocommerce_cart_emptied',
            'woocommerce_after_cart_item_quantity_update',
            'woocommerce_applied_coupon',
            'woocommerce_removed_coupon',
        );

        foreach ( $mutation_hooks as $hook ) {
            add_action(
                $hook,
                array( __CLASS__, 'invalidate_reviewed_cart' ),
                10,
                0
            );
        }

        add_action(
            'woocommerce_check_cart_items',
            array( __CLASS__, 'validate_order_level_schedule' )
        );
        add_action(
            'woocommerce_checkout_process',
            array( __CLASS__, 'validate_order_level_schedule' ),
            2
        );
    }

    /**
     * Require identical rental dates for all rental lines in order-level mode.
     *
     * @return void
     */
    public static function validate_order_level_schedule() {

        if (
            ! class_exists( 'PT_ERM_Admin_Settings' ) ||
            'order' !== PT_ERM_Admin_Settings::get_scheduling_mode() ||
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            self::$schedule_error_added
        ) {
            return;
        }

        $schedule = null;
        $has_rental = false;

        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if (
                ! is_array( $cart_item ) ||
                empty( $cart_item['pt_erm_rental'] ) ||
                ! is_array( $cart_item['pt_erm_rental'] )
            ) {
                continue;
            }

            $rental = $cart_item['pt_erm_rental'];

            if (
                empty( $rental['start_date'] ) ||
                empty( $rental['end_date'] ) ||
                empty( $rental['rental_days'] )
            ) {
                self::add_order_schedule_error();
                return;
            }

            $line_schedule = array(
                'start_date'  => (string) $rental['start_date'],
                'end_date'    => (string) $rental['end_date'],
                'rental_days' => absint( $rental['rental_days'] ),
            );

            if ( ! $has_rental ) {
                $schedule  = $line_schedule;
                $has_rental = true;
                continue;
            }

            if ( $schedule !== $line_schedule ) {
                self::add_order_schedule_error();
                return;
            }
        }
    }

    /**
     * Add the shared schedule validation notice once per request.
     *
     * @return void
     */
    private static function add_order_schedule_error() {

        wc_add_notice(
            __( 'All rental items in this order must use the same collection date and return date. Update the rental dates in your cart before continuing.', 'pt-equipment-rental-manager' ),
            'error'
        );
        self::$schedule_error_added = true;
    }

    /**
     * Invalidate the reviewed cart after any relevant cart mutation.
     *
     * @return void
     */
    public static function invalidate_reviewed_cart() {

        self::$cart_mutated_this_request = true;

        if (
            function_exists( 'WC' ) &&
            WC() &&
            WC()->session
        ) {
            WC()->session->set( self::SESSION_KEY, '' );
        }
    }

    /**
     * Record the current non-empty cart when the cart page is visited.
     *
     * @return void
     */
    public static function mark_cart_as_reviewed() {

        if ( self::$cart_mutated_this_request ) {
            self::invalidate_reviewed_cart();
            return;
        }

        if (
            is_admin() ||
            ! function_exists( 'is_cart' ) ||
            ! is_cart() ||
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            ! WC()->session
        ) {
            return;
        }

        $fingerprint = self::get_cart_fingerprint();

        if ( false === $fingerprint ) {
            WC()->session->set( self::SESSION_KEY, '' );
            return;
        }

        WC()->session->set( self::SESSION_KEY, $fingerprint );
    }

    /**
     * Check whether the current cart matches the last reviewed cart.
     *
     * @return bool
     */
    public static function has_reviewed_current_cart() {

        if ( self::$cart_mutated_this_request ) {
            return false;
        }

        if (
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            ! WC()->session
        ) {
            return false;
        }

        $fingerprint = self::get_cart_fingerprint();

        $reviewed_fingerprint = WC()->session->get( self::SESSION_KEY, '' );

        if ( false === $fingerprint ) {
            return false;
        }

        if (
            ! is_string( $reviewed_fingerprint ) ||
            '' === $reviewed_fingerprint
        ) {
            return false;
        }

        if ( ! hash_equals( $reviewed_fingerprint, $fingerprint ) ) {
            return false;
        }

        return true;
    }

    /**
     * Create a stable fingerprint of items and rental terms in the cart.
     *
     * @return string|false False when the cart is empty or cannot be encoded.
     */
    private static function get_cart_fingerprint() {

        $cart_items = WC()->cart->get_cart();

        if ( empty( $cart_items ) || ! is_array( $cart_items ) ) {
            return false;
        }

        ksort( $cart_items, SORT_STRING );

        $fingerprint_items = array();

        foreach ( $cart_items as $cart_item_key => $cart_item ) {

            if ( ! is_array( $cart_item ) ) {
                continue;
            }

            $variation = isset( $cart_item['variation'] ) &&
                is_array( $cart_item['variation'] )
                ? $cart_item['variation']
                : array();

            if ( $variation ) {
                ksort( $variation, SORT_STRING );
            }

            $rental = isset( $cart_item['pt_erm_rental'] ) &&
                is_array( $cart_item['pt_erm_rental'] )
                ? $cart_item['pt_erm_rental']
                : array();

            ksort( $rental, SORT_STRING );

            $fingerprint_items[ (string) $cart_item_key ] = array(
                'product_id'   => isset( $cart_item['product_id'] )
                    ? absint( $cart_item['product_id'] )
                    : 0,
                'variation_id' => isset( $cart_item['variation_id'] )
                    ? absint( $cart_item['variation_id'] )
                    : 0,
                'variation'    => $variation,
                'quantity'     => isset( $cart_item['quantity'] )
                    ? (string) $cart_item['quantity']
                    : '',
                'rental'       => $rental,
            );
        }

        if ( empty( $fingerprint_items ) ) {
            return false;
        }

        $encoded_items = wp_json_encode( $fingerprint_items );

        if ( ! is_string( $encoded_items ) ) {
            return false;
        }

        return hash( 'sha256', $encoded_items );
    }

}
