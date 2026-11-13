<?php
/**
 * Handles the customer-facing rental portal.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_Customer_Portal {

    /**
     * Custom WooCommerce account endpoint.
     */
    const APPLICATION_ENDPOINT = 'rental-account-application';

    /**
     * Register portal functionality.
     */
    public static function init() {

        add_action(
            'init',
            array( __CLASS__, 'register_endpoints' ),
            5
        );

        add_filter(
            'woocommerce_account_menu_items',
            array( __CLASS__, 'customise_navigation' ),
            20
        );

        add_action(
            'woocommerce_account_' . self::APPLICATION_ENDPOINT . '_endpoint',
            array( __CLASS__, 'render_application_endpoint' )
        );

        add_action(
            'wp_enqueue_scripts',
            array( __CLASS__, 'enqueue_assets' )
        );

    }

    /**
     * Register custom WooCommerce account endpoints.
     */
    public static function register_endpoints() {

        add_rewrite_endpoint(
            self::APPLICATION_ENDPOINT,
            EP_ROOT | EP_PAGES
        );

    }

    /**
     * Customise the WooCommerce account navigation.
     *
     * @param array $items Existing navigation items.
     * @return array
     */
    public static function customise_navigation( $items ) {

        $navigation = array(
            'dashboard' => __( 'Overview', 'pt-equipment-rental-manager' ),
            'orders' => __( 'My Rentals', 'pt-equipment-rental-manager' ),
            'downloads' => __( 'Documents', 'pt-equipment-rental-manager' ),
            self::APPLICATION_ENDPOINT => __(
                'Rental Account Application',
                'pt-equipment-rental-manager'
            ),
            'edit-address' => __( 'My Details', 'pt-equipment-rental-manager' ),
            'edit-account' => __( 'Account & Security', 'pt-equipment-rental-manager' ),
        );

        // Preserve additional navigation items added by other extensions.
        foreach ( $items as $key => $label ) {

            if (
                ! array_key_exists( $key, $navigation )
                && 'customer-logout' !== $key
            ) {
                $navigation[ $key ] = $label;
            }

        }

        $navigation['customer-logout'] = __(
            'Sign Out',
            'pt-equipment-rental-manager'
        );

        return $navigation;

    }

    /**
     * Render the rental account application endpoint.
     */
    public static function render_application_endpoint() {

        if ( shortcode_exists( 'pt_erm_application_form' ) ) {

            echo do_shortcode( '[pt_erm_application_form]' );

            return;

        }

        echo '<p>';
        esc_html_e(
            'The rental application form is currently unavailable.',
            'pt-equipment-rental-manager'
        );
        echo '</p>';

    }

    /**
     * Load customer portal styles.
     */
    public static function enqueue_assets() {

        if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
            return;
        }

        wp_enqueue_style(
            'pt-erm-customer-portal',
            PT_ERM_URL . 'assets/css/customer-portal.css',
            array(),
            PT_ERM_VERSION
        );

        wp_enqueue_script(
            'pt-erm-customer-portal',
            PT_ERM_URL . 'assets/js/customer-portal.js',
            array(),
            PT_ERM_VERSION,
            true
        );

    }

}
