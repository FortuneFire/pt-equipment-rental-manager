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

        // Register custom account endpoints.
        add_action(
            'init',
            array( __CLASS__, 'register_endpoints' ),
            5
        );

        // Customise customer account navigation.
        add_filter(
            'woocommerce_account_menu_items',
            array( __CLASS__, 'customise_navigation' ),
            20
        );

        // Render the rental account application.
        add_action(
            'woocommerce_account_' . self::APPLICATION_ENDPOINT . '_endpoint',
            array( __CLASS__, 'render_application_endpoint' )
        );

        // Load customer portal assets.
        add_action(
            'wp_enqueue_scripts',
            array( __CLASS__, 'enqueue_assets' )
        );

        // Load the custom dashboard template.
        add_filter(
            'woocommerce_locate_template',
            array( __CLASS__, 'locate_dashboard_template' ),
            10,
            4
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
     * Customise WooCommerce account navigation.
     *
     * @param array $items Existing navigation items.
     * @return array
     */
    public static function customise_navigation( $items ) {

        $navigation = array(
            'dashboard' => __(
                'Overview',
                'pt-equipment-rental-manager'
            ),

            'orders' => __(
                'My Rentals',
                'pt-equipment-rental-manager'
            ),

            'downloads' => __(
                'Documents',
                'pt-equipment-rental-manager'
            ),

            self::APPLICATION_ENDPOINT => __(
                'Rental Account Application',
                'pt-equipment-rental-manager'
            ),

            'edit-address' => __(
                'My Details',
                'pt-equipment-rental-manager'
            ),

            'edit-account' => __(
                'Account & Security',
                'pt-equipment-rental-manager'
            ),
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

        // Keep Sign Out as the final navigation item.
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
     * Load the plugin's custom customer dashboard template.
     *
     * @param string $template      Located template.
     * @param string $template_name Template name.
     * @param string $template_path Template path.
     * @param string $default_path  Default template path.
     * @return string
     */
    public static function locate_dashboard_template(
        $template,
        $template_name,
        $template_path,
        $default_path
    ) {

        // Only override the WooCommerce account dashboard.
        if ( 'myaccount/dashboard.php' !== $template_name ) {
            return $template;
        }

        $plugin_template = PT_ERM_PATH . 'templates/myaccount/dashboard.php';

        if ( file_exists( $plugin_template ) ) {
            return $plugin_template;
        }

        return $template;

    }

    /**
     * Load customer portal styles and scripts.
     */
    public static function enqueue_assets() {

        // Only load assets on the WooCommerce My Account page.
        if (
            ! function_exists( 'is_account_page' )
            || ! is_account_page()
        ) {
            return;
        }

        // Asset paths.
        $portal_css_path = PT_ERM_PATH . 'assets/css/customer-portal.css';
        $dashboard_css_path = PT_ERM_PATH . 'assets/css/customer-dashboard.css';
        $js_path = PT_ERM_PATH . 'assets/js/customer-portal.js';

        // Generate file-based versions to prevent stale browser caches.
        $portal_css_version = file_exists( $portal_css_path )
            ? filemtime( $portal_css_path )
            : PT_ERM_VERSION;

        $dashboard_css_version = file_exists( $dashboard_css_path )
            ? filemtime( $dashboard_css_path )
            : PT_ERM_VERSION;

        $js_version = file_exists( $js_path )
            ? filemtime( $js_path )
            : PT_ERM_VERSION;

        // Customer portal stylesheet.
        wp_enqueue_style(
            'pt-erm-customer-portal',
            PT_ERM_URL . 'assets/css/customer-portal.css',
            array(),
            $portal_css_version
        );

        // Customer dashboard stylesheet.
        wp_enqueue_style(
            'pt-erm-customer-dashboard',
            PT_ERM_URL . 'assets/css/customer-dashboard.css',
            array( 'pt-erm-customer-portal' ),
            $dashboard_css_version
        );

        // WordPress dashboard icons.
        wp_enqueue_style( 'dashicons' );

        // Customer portal mobile navigation script.
        wp_enqueue_script(
            'pt-erm-customer-portal',
            PT_ERM_URL . 'assets/js/customer-portal.js',
            array(),
            $js_version,
            true
        );

    }

}
