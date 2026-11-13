<?php
/**
 * Handles customer registration and access to rental applications.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_Customer_Access {

    /**
     * User meta indicating registration started from a rental application.
     */
    const META_APPLICATION_FLOW = '_pt_erm_application_registration';

    /**
     * User meta indicating the customer has completed password setup.
     */
    const META_EMAIL_CONFIRMED = '_pt_erm_email_access_confirmed';

    /**
     * Register hooks.
     */
    public static function init() {

        add_action(
            'woocommerce_register_form',
            array( __CLASS__, 'render_registration_field' )
        );

        add_action(
            'woocommerce_login_form',
            array( __CLASS__, 'render_login_field' )
        );

        add_action(
            'woocommerce_created_customer',
            array( __CLASS__, 'handle_customer_created' ),
            10,
            3
        );

        add_filter(
            'woocommerce_registration_auth_new_customer',
            array( __CLASS__, 'prevent_automatic_login' ),
            10,
            2
        );

        add_action(
            'woocommerce_customer_reset_password',
            array( __CLASS__, 'handle_password_setup' )
        );

        add_filter(
            'woocommerce_login_redirect',
            array( __CLASS__, 'filter_login_redirect' ),
            20,
            2
        );

    }

    /**
     * Check whether the current request belongs to the application journey.
     *
     * @return bool
     */
    private static function is_application_request() {

        $value = '';

        if ( isset( $_POST['pt_erm_apply'] ) ) {
            $value = sanitize_text_field(
                wp_unslash( $_POST['pt_erm_apply'] )
            );
        } elseif ( isset( $_GET['pt_erm_apply'] ) ) {
            $value = sanitize_text_field(
                wp_unslash( $_GET['pt_erm_apply'] )
            );
        }

        return '1' === $value;

    }

    /**
     * Check whether registration started from the application page
     * and has a valid nonce.
     *
     * @return bool
     */
    private static function is_application_registration() {

        if (
            ! isset( $_POST['pt_erm_application_registration'] )
            || '1' !== sanitize_text_field(
                wp_unslash( $_POST['pt_erm_application_registration'] )
            )
        ) {
            return false;
        }

        $nonce = isset( $_POST['pt_erm_application_registration_nonce'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_application_registration_nonce'] )
            )
            : '';

        return (bool) wp_verify_nonce(
            $nonce,
            'pt_erm_application_registration'
        );

    }

    /**
     * Add application registration fields to the WooCommerce form.
     */
    public static function render_registration_field() {

        if ( ! self::is_application_request() ) {
            return;
        }

        wp_nonce_field(
            'pt_erm_application_registration',
            'pt_erm_application_registration_nonce'
        );

        ?>
        <input
            type="hidden"
            name="pt_erm_application_registration"
            value="1"
        >
        <?php

    }

    /**
     * Add an application flag to the WooCommerce login form.
     */
    public static function render_login_field() {

        if ( ! self::is_application_request() ) {
            return;
        }

        ?>
        <input
            type="hidden"
            name="pt_erm_apply"
            value="1"
        >
        <?php

    }

    /**
     * Record new customers who registered to apply for a rental account.
     *
     * @param int   $customer_id        Customer ID.
     * @param array $new_customer_data  Customer data.
     * @param bool  $password_generated Whether WooCommerce generated a password.
     */
    public static function handle_customer_created(
        $customer_id,
        $new_customer_data,
        $password_generated
    ) {

        if ( ! self::is_application_registration() ) {
            return;
        }

        update_user_meta(
            $customer_id,
            self::META_APPLICATION_FLOW,
            'awaiting_password'
        );

        update_user_meta(
            $customer_id,
            self::META_EMAIL_CONFIRMED,
            'no'
        );

    }

    /**
     * Prevent automatic login for customers registering through
     * the rental application journey.
     *
     * They must first use the password setup link sent by WooCommerce.
     *
     * @param bool $authenticate Whether to authenticate the customer.
     * @param int  $customer_id  New customer ID.
     * @return bool
     */
    public static function prevent_automatic_login(
        $authenticate,
        $customer_id
    ) {

        if ( self::is_application_registration() ) {
            return false;
        }

        return $authenticate;

    }

    /**
     * Mark the customer's email access as confirmed after password setup.
     *
     * @param WP_User $user Customer account.
     */
    public static function handle_password_setup( $user ) {

        if ( ! $user instanceof WP_User ) {
            return;
        }

        $flow = get_user_meta(
            $user->ID,
            self::META_APPLICATION_FLOW,
            true
        );

        if ( 'awaiting_password' !== $flow ) {
            return;
        }

        update_user_meta(
            $user->ID,
            self::META_EMAIL_CONFIRMED,
            'yes'
        );

    }

    /**
     * Return rental applicants to the application after login.
     *
     * @param string  $redirect Redirect URL.
     * @param WP_User $user     Logged-in user.
     * @return string
     */
    public static function filter_login_redirect( $redirect, $user ) {

        if ( ! $user instanceof WP_User ) {
            return $redirect;
        }

        // Existing customer coming from the application page.
        if ( self::is_application_request() ) {
            return self::get_application_url();
        }

        // Newly registered customer who has completed password setup.
        $flow = get_user_meta(
            $user->ID,
            self::META_APPLICATION_FLOW,
            true
        );

        $confirmed = get_user_meta(
            $user->ID,
            self::META_EMAIL_CONFIRMED,
            true
        );

        if (
            'awaiting_password' !== $flow
            || 'yes' !== $confirmed
        ) {
            return $redirect;
        }

        delete_user_meta(
            $user->ID,
            self::META_APPLICATION_FLOW
        );

        return self::get_application_url();

    }

    /**
     * Get the rental application URL.
     *
     * @return string
     */
    private static function get_application_url() {

        $page = get_page_by_path( 'rental-application' );

        if ( $page ) {
            return get_permalink( $page->ID );
        }

        return home_url( '/rental-application/' );

    }

}
