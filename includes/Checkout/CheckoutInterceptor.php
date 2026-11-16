<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enforces rental eligibility and cart review for classic checkout.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Checkout_Interceptor {

    /**
     * WooCommerce session key indicating a checkout journey is in progress.
     */
    const SESSION_KEY = 'pt_erm_checkout_return';

    /**
     * Register classic checkout enforcement.
     *
     * @return void
     */
    public static function init() {

        add_action(
            'template_redirect',
            array( __CLASS__, 'maybe_intercept_checkout_page' ),
            1
        );

        add_action(
            'woocommerce_checkout_process',
            array( __CLASS__, 'validate_checkout_submission' ),
            1
        );

        add_filter(
            'woocommerce_login_redirect',
            array( __CLASS__, 'filter_login_redirect' ),
            30,
            2
        );

        add_filter(
            'woocommerce_registration_redirect',
            array( __CLASS__, 'filter_registration_redirect' ),
            30,
            1
        );

    }

    /**
     * Protect direct access to the classic checkout page.
     *
     * @return void
     */
    public static function maybe_intercept_checkout_page() {

        if (
            is_admin() ||
            ! function_exists( 'is_checkout' ) ||
            ! is_checkout() ||
            self::is_existing_order_endpoint()
        ) {
            return;
        }

        $restriction = self::get_checkout_restriction();

        if ( ! $restriction ) {
            self::clear_checkout_return_intent();
            return;
        }

        if ( 'login' === $restriction['reason'] ) {
            self::set_checkout_return_intent();
        }

        wc_add_notice( $restriction['message'], 'notice' );

        wp_safe_redirect( $restriction['redirect'] );
        exit;
    }

    /**
     * Block checkout submission before customer or order creation.
     *
     * WooCommerce 11.3.0 invokes this action inside
     * WC_Checkout::process_checkout() before its error-notice check.
     *
     * @return void
     */
    public static function validate_checkout_submission() {

        $restriction = self::get_checkout_restriction();

        if ( ! $restriction ) {
            return;
        }

        if ( 'login' === $restriction['reason'] ) {
            self::set_checkout_return_intent();
        }

        wc_add_notice( $restriction['message'], 'error' );
    }

    /**
     * Resume an intercepted checkout journey after successful login.
     *
     * @param string  $redirect Default WooCommerce redirect.
     * @param WP_User $user     Authenticated user.
     * @return string
     */
    public static function filter_login_redirect( $redirect, $user ) {

        if ( ! $user instanceof WP_User ) {
            return $redirect;
        }

        return self::get_checkout_return_redirect( $redirect );
    }

    /**
     * Resume an intercepted checkout journey after successful registration.
     *
     * @param string $redirect Default WooCommerce redirect.
     * @return string
     */
    public static function filter_registration_redirect( $redirect ) {

        return self::get_checkout_return_redirect( $redirect );
    }

    /**
     * Resolve and consume checkout-return intent for an authenticated customer.
     *
     * @param string $redirect Default WooCommerce redirect.
     * @return string
     */
    private static function get_checkout_return_redirect( $redirect ) {

        if ( ! self::has_checkout_return_intent() ) {
            return $redirect;
        }

        self::clear_checkout_return_intent();

        $restriction = self::get_checkout_restriction();

        if ( ! $restriction ) {
            return wc_get_checkout_url();
        }

        return $restriction['redirect'];
    }

    /**
     * Determine whether a checkout requirement is not satisfied.
     *
     * @return array|null Restriction data or null when checkout is allowed.
     */
    private static function get_checkout_restriction() {

        if (
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            ! WC()->session
        ) {
            return array(
                'reason'   => 'unavailable',
                'message'  => __( 'Checkout is temporarily unavailable. Please try again later.', 'pt-equipment-rental-manager' ),
                'redirect' => self::get_cart_url(),
            );
        }

        if ( WC()->cart->is_empty() ) {
            return array(
                'reason'   => 'empty_cart',
                'message'  => __( 'Your cart is empty. Add equipment before continuing to checkout.', 'pt-equipment-rental-manager' ),
                'redirect' => self::get_cart_url(),
            );
        }

        if ( ! is_user_logged_in() ) {
            return array(
                'reason'   => 'login',
                'message'  => __( 'Please sign in or create an account to continue to checkout. Your cart will be preserved.', 'pt-equipment-rental-manager' ),
                'redirect' => self::get_account_url(),
            );
        }

        $eligibility = PT_ERM_Customer_Eligibility::get_status(
            get_current_user_id()
        );

        $status = isset( $eligibility['status'] ) && is_string( $eligibility['status'] )
            ? $eligibility['status']
            : 'unavailable';
        $message = isset( $eligibility['message'] ) && is_string( $eligibility['message'] )
            ? $eligibility['message']
            : __( 'Your rental eligibility could not be confirmed. Please contact the rental administrator.', 'pt-equipment-rental-manager' );

        if ( in_array( $status, array( 'not_applied', 'draft', 'declined' ), true ) ) {
            return array(
                'reason'   => $status,
                'message'  => $message,
                'redirect' => self::get_application_url(),
            );
        }

        if ( in_array( $status, array( 'pending', 'revoked', 'unavailable' ), true ) ) {
            return array(
                'reason'   => $status,
                'message'  => $message,
                'redirect' => self::get_account_destination(),
            );
        }

        if ( 'approved' !== $status || empty( $eligibility['can_rent'] ) ) {
            return array(
                'reason'   => 'unavailable',
                'message'  => $message,
                'redirect' => self::get_account_destination(),
            );
        }

        if ( ! PT_ERM_Cart_Review::has_reviewed_current_cart() ) {
            return array(
                'reason'   => 'cart_review',
                'message'  => __( 'Please review your current cart before continuing to checkout.', 'pt-equipment-rental-manager' ),
                'redirect' => self::get_cart_url(),
            );
        }

        return null;
    }

    /**
     * Get the WooCommerce My Account login URL with checkout context.
     *
     * @return string
     */
    private static function get_account_url() {

        $account_url = wc_get_page_permalink( 'myaccount' );

        if ( ! $account_url ) {
            $account_url = wp_login_url( wc_get_checkout_url() );
        }

        return add_query_arg(
            array(
                'pt_erm_checkout_return' => '1',
            ),
            $account_url
        );

    }

    /**
     * Get the customer account destination for blocked eligibility states.
     *
     * @return string
     */
    private static function get_account_destination() {

        $account_url = wc_get_page_permalink( 'myaccount' );

        return $account_url ? $account_url : home_url( '/' );
    }

    /**
     * Get the customer's rental application endpoint URL.
     *
     * @return string
     */
    private static function get_application_url() {

        if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
            return wc_get_account_endpoint_url(
                PT_ERM_Customer_Portal::APPLICATION_ENDPOINT
            );
        }

        return add_query_arg(
            PT_ERM_Customer_Portal::APPLICATION_ENDPOINT,
            '',
            wc_get_page_permalink( 'myaccount' )
        );
    }

    /**
     * Get the configured cart URL.
     *
     * @return string
     */
    private static function get_cart_url() {

        $cart_url = wc_get_cart_url();

        return $cart_url ? $cart_url : home_url( '/' );
    }

    /**
     * Check for valid intent on the login request or in the WooCommerce session.
     *
     * @return bool
     */
    private static function has_checkout_return_intent() {

        if (
            isset( $_GET['pt_erm_checkout_return'] ) &&
            is_scalar( $_GET['pt_erm_checkout_return'] ) &&
            '1' === sanitize_text_field(
                wp_unslash( $_GET['pt_erm_checkout_return'] )
            )
        ) {
            return true;
        }

        if (
            isset( $_POST['pt_erm_checkout_return'] ) &&
            is_scalar( $_POST['pt_erm_checkout_return'] ) &&
            '1' === sanitize_text_field(
                wp_unslash( $_POST['pt_erm_checkout_return'] )
            )
        ) {
            return true;
        }

        return (
            function_exists( 'WC' ) &&
            WC() &&
            WC()->session &&
            'yes' === WC()->session->get( self::SESSION_KEY, '' )
        );
    }

    /**
     * Store the checkout journey marker in the WooCommerce session.
     *
     * @return void
     */
    private static function set_checkout_return_intent() {

        if (
            function_exists( 'WC' ) &&
            WC() &&
            WC()->session
        ) {
            WC()->session->set( self::SESSION_KEY, 'yes' );
        }
    }

    /**
     * Clear the checkout journey marker after routing to checkout or cart review.
     *
     * @return void
     */
    private static function clear_checkout_return_intent() {

        if (
            function_exists( 'WC' ) &&
            WC() &&
            WC()->session
        ) {
            WC()->session->set( self::SESSION_KEY, '' );
        }
    }

    /**
     * Identify payment and order-received endpoints that must remain untouched.
     *
     * @return bool
     */
    private static function is_existing_order_endpoint() {

        if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
            return false;
        }

        if (
            is_wc_endpoint_url( 'order-pay' ) ||
            is_wc_endpoint_url( 'order-received' )
        ) {
            return true;
        }

        return false;
    }
}
