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
     * Internal rental staff roles.
     *
     * @var array
     */
    const STAFF_ROLES = array(
        'pt_erm_rental_manager',
        'pt_erm_rental_staff',
        'pt_erm_rental_viewer',
    );

    /**
     * Register hooks.
     *
     * @return void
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

        /**
         * Prevent WooCommerce from redirecting PT ERM staff out of wp-admin.
         *
         * WooCommerce's wc_prevent_admin_access() fires on admin_init and
         * sends users without edit_posts / manage_woocommerce /
         * view_woocommerce_reports to My Account. PT ERM roles hold none
         * of those, so without this filter they are bounced out of
         * wp-admin before the Rental Management menu can render.
         *
         * Scoped to the three PT ERM role slugs. All other users —
         * customers, subscribers, shop managers, administrators —
         * retain WooCommerce's default behaviour.
         */
        add_filter(
            'woocommerce_prevent_admin_access',
            array( __CLASS__, 'allow_staff_admin_access' )
        );

        add_filter(
            'woocommerce_login_redirect',
            array( __CLASS__, 'filter_login_redirect' ),
            20,
            2
        );

        // Also handle logins through the standard WordPress login screen.
        add_filter(
            'login_redirect',
            array( __CLASS__, 'filter_wordpress_login_redirect' ),
            20,
            3
        );

    }

    /**
     * Allow PT ERM staff to remain inside wp-admin.
     *
     * @param bool $prevent Whether WooCommerce should block admin access.
     * @return bool
     */
    public static function allow_staff_admin_access( $prevent ) {

        if ( ! is_user_logged_in() ) {
            return $prevent;
        }

        $user = wp_get_current_user();

        if ( self::is_rental_staff( $user ) ) {
            return false;
        }

        return $prevent;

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
     * Determine whether a user has an internal rental staff role.
     *
     * @param WP_User $user User object.
     * @return bool
     */
    private static function is_rental_staff( $user ) {

        if ( ! $user instanceof WP_User ) {
            return false;
        }

        return (bool) array_intersect(
            self::STAFF_ROLES,
            (array) $user->roles
        );

    }

    /**
     * Get the Rental Management dashboard URL.
     *
     * @return string
     */
    private static function get_staff_dashboard_url() {

        return admin_url(
            'admin.php?page=pt-erm-dashboard'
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
     * Handle the WooCommerce login redirect.
     *
     * @param string  $redirect Redirect URL.
     * @param WP_User $user     Logged-in user.
     * @return string
     */
    public static function filter_login_redirect( $redirect, $user ) {

        if ( ! $user instanceof WP_User ) {
            return $redirect;
        }

        // Internal rental staff go to Rental Management.
        if ( self::is_rental_staff( $user ) ) {
            return self::get_staff_dashboard_url();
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
     * Handle the standard WordPress login redirect.
     *
     * @param string           $redirect_to           Requested redirect.
     * @param string           $requested_redirect_to Original redirect.
     * @param WP_User|WP_Error $user                 Login result.
     * @return string
     */
    public static function filter_wordpress_login_redirect(
        $redirect_to,
        $requested_redirect_to,
        $user
    ) {

        if ( ! $user instanceof WP_User ) {
            return $redirect_to;
        }

        if ( self::is_rental_staff( $user ) ) {
            return self::get_staff_dashboard_url();
        }

        return $redirect_to;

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