<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registers the Rental Management administration menu.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Menu {

    /**
     * Top-level menu slug.
     */
    const MENU_SLUG = 'pt-erm';

    /**
     * Dashboard page slug.
     */
    const DASHBOARD_SLUG = 'pt-erm-dashboard';

    /**
     * Admin page slug.
     */
    const PAGE_SLUG = 'pt-erm-applications';

    /**
     * Booking page slug.
     */
    const BOOKINGS_SLUG = 'pt-erm-bookings';

    /**
     * Equipment page slug.
     */
    const EQUIPMENT_SLUG = 'pt-erm-equipment';

    /**
     * Reports page slug.
     */
    const REPORTS_SLUG = 'pt-erm-reports';

    /**
     * Settings page slug.
     */
    const SETTINGS_SLUG = 'pt-erm-settings';

    /**
     * Applications submenu hook suffix.
     *
     * @var string
     */
    private static $applications_page_hook = '';

    /**
     * Register admin hooks.
     *
     * @return void
     */
    public static function init() {

        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
        add_action(
            'admin_enqueue_scripts',
            array( __CLASS__, 'enqueue_assets' )
        );

        PT_ERM_Admin_Settings::init();
        PT_ERM_Admin_Bookings::init();
        PT_ERM_Admin_Equipment::init();
        PT_ERM_Application_Actions::init();

    }

    /**
     * Register the Rental Management menu and implemented submenu pages.
     *
     * @return void
     */
    public static function register_menu() {

        add_menu_page(
            __( 'Rental Management', 'pt-equipment-rental-manager' ),
            __( 'Rental Management', 'pt-equipment-rental-manager' ),
            'manage_woocommerce',
            self::MENU_SLUG,
            array( 'PT_ERM_Admin_Dashboard', 'render' ),
            'dashicons-calendar-alt',
            56
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Management Dashboard', 'pt-equipment-rental-manager' ),
            __( 'Dashboard', 'pt-equipment-rental-manager' ),
            'manage_woocommerce',
            self::DASHBOARD_SLUG,
            array( 'PT_ERM_Admin_Dashboard', 'render' )
        );

        self::$applications_page_hook = add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Applications', 'pt-equipment-rental-manager' ),
            __( 'Applications', 'pt-equipment-rental-manager' ),
            'manage_options',
            self::PAGE_SLUG,
            array( 'PT_ERM_Application_List', 'render' )
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Bookings', 'pt-equipment-rental-manager' ),
            __( 'Bookings', 'pt-equipment-rental-manager' ),
            'manage_woocommerce',
            self::BOOKINGS_SLUG,
            array( 'PT_ERM_Admin_Bookings', 'render' )
        );

        if ( class_exists( 'WooCommerce' ) ) {
            add_submenu_page(
                'woocommerce',
                __( 'Rental Availability', 'pt-equipment-rental-manager' ),
                __( 'Rental Availability', 'pt-equipment-rental-manager' ),
                'manage_woocommerce',
                self::EQUIPMENT_SLUG,
                array( 'PT_ERM_Admin_Equipment', 'render' )
            );
        }

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Reports', 'pt-equipment-rental-manager' ),
            __( 'Reports', 'pt-equipment-rental-manager' ),
            'manage_woocommerce',
            self::REPORTS_SLUG,
            array( 'PT_ERM_Admin_Reports', 'render' )
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Management Settings', 'pt-equipment-rental-manager' ),
            __( 'Settings', 'pt-equipment-rental-manager' ),
            'manage_woocommerce',
            self::SETTINGS_SLUG,
            array( 'PT_ERM_Admin_Settings', 'render' )
        );

        remove_submenu_page( self::MENU_SLUG, self::MENU_SLUG );

    }

    /**
     * Load styling on Rental Management pages.
     *
     * @param string $hook_suffix Current admin page hook.
     * @return void
     */
    public static function enqueue_assets( $hook_suffix ) {

        $page_slug = isset( $_GET['page'] )
            ? sanitize_key( wp_unslash( $_GET['page'] ) )
            : '';

        $is_plugin_page = (
            'toplevel_page_' . self::MENU_SLUG === $hook_suffix ||
            0 === strpos( $hook_suffix, self::MENU_SLUG . '_page_' ) ||
            in_array(
                $page_slug,
                array(
                    self::MENU_SLUG,
                    self::DASHBOARD_SLUG,
                    self::PAGE_SLUG,
                    self::BOOKINGS_SLUG,
                    self::EQUIPMENT_SLUG,
                    self::REPORTS_SLUG,
                    self::SETTINGS_SLUG,
                ),
                true
            )
        );

        if ( ! $is_plugin_page ) {
            return;
        }

        $admin_panel_css_path = PT_ERM_PATH . 'assets/css/admin-panel.css';

        wp_enqueue_style(
            'pt-erm-admin-panel',
            PT_ERM_URL . 'assets/css/admin-panel.css',
            array(),
            file_exists( $admin_panel_css_path ) ? filemtime( $admin_panel_css_path ) : PT_ERM_VERSION
        );

        if (
            self::$applications_page_hook === $hook_suffix ||
            self::PAGE_SLUG === $page_slug
        ) {
            wp_enqueue_style(
                'pt-erm-admin-applications',
                PT_ERM_URL . 'assets/css/admin-applications.css',
                array( 'pt-erm-admin-panel' ),
                PT_ERM_VERSION
            );
        }

    }
}
