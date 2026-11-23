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
     * Applications page slug.
     */
    const PAGE_SLUG = 'pt-erm-applications';

    /**
     * Bookings page slug.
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

        add_action(
            'admin_menu',
            array( __CLASS__, 'register_menu' )
        );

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
     * Register the Rental Management menu and submenu pages.
     *
     * @return void
     */
    public static function register_menu() {

        /**
         * Main Rental Management menu.
         */
        add_menu_page(
            __( 'Rental Management', 'pt-equipment-rental-manager' ),
            __( 'Rental Management', 'pt-equipment-rental-manager' ),
            'pt_erm_access_dashboard',
            self::MENU_SLUG,
            array( 'PT_ERM_Admin_Dashboard', 'render' ),
            'dashicons-calendar-alt',
            56
        );

        /**
         * Dashboard.
         */
        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Management Dashboard', 'pt-equipment-rental-manager' ),
            __( 'Dashboard', 'pt-equipment-rental-manager' ),
            'pt_erm_access_dashboard',
            self::DASHBOARD_SLUG,
            array( 'PT_ERM_Admin_Dashboard', 'render' )
        );

        /**
         * Rental applications.
         */
        self::$applications_page_hook = add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Applications', 'pt-equipment-rental-manager' ),
            __( 'Applications', 'pt-equipment-rental-manager' ),
            'pt_erm_view_applications',
            self::PAGE_SLUG,
            array( 'PT_ERM_Application_List', 'render' )
        );

        /**
         * Rental bookings.
         */
        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Bookings', 'pt-equipment-rental-manager' ),
            __( 'Bookings', 'pt-equipment-rental-manager' ),
            'pt_erm_view_bookings',
            self::BOOKINGS_SLUG,
            array( 'PT_ERM_Admin_Bookings', 'render' )
        );

        /**
         * Rental equipment and availability.
         */
        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Availability', 'pt-equipment-rental-manager' ),
            __( 'Equipment & Availability', 'pt-equipment-rental-manager' ),
            'pt_erm_view_equipment',
            self::EQUIPMENT_SLUG,
            array( 'PT_ERM_Admin_Equipment', 'render' )
        );

        /**
         * Rental reports.
         */
        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Reports', 'pt-equipment-rental-manager' ),
            __( 'Reports', 'pt-equipment-rental-manager' ),
            'pt_erm_view_reports',
            self::REPORTS_SLUG,
            array( 'PT_ERM_Admin_Reports', 'render' )
        );

        /**
         * Rental settings.
         */
        add_submenu_page(
            self::MENU_SLUG,
            __( 'Rental Management Settings', 'pt-equipment-rental-manager' ),
            __( 'Settings', 'pt-equipment-rental-manager' ),
            'pt_erm_manage_settings',
            self::SETTINGS_SLUG,
            array( 'PT_ERM_Admin_Settings', 'render' )
        );

        /**
         * Remove the duplicate top-level menu item from the submenu.
         */
        remove_submenu_page(
            self::MENU_SLUG,
            self::MENU_SLUG
        );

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

        $plugin_page_slugs = array(
            self::MENU_SLUG,
            self::DASHBOARD_SLUG,
            self::PAGE_SLUG,
            self::BOOKINGS_SLUG,
            self::EQUIPMENT_SLUG,
            self::REPORTS_SLUG,
            self::SETTINGS_SLUG,
        );

        $is_plugin_page = (
            'toplevel_page_' . self::MENU_SLUG === $hook_suffix ||
            0 === strpos(
                $hook_suffix,
                self::MENU_SLUG . '_page_'
            ) ||
            in_array(
                $page_slug,
                $plugin_page_slugs,
                true
            )
        );

        if ( ! $is_plugin_page ) {
            return;
        }

        /**
         * Main admin panel stylesheet.
         */
        $admin_panel_css_path = PT_ERM_PATH . 'assets/css/admin-panel.css';

        wp_enqueue_style(
            'pt-erm-admin-panel',
            PT_ERM_URL . 'assets/css/admin-panel.css',
            array(),
            file_exists( $admin_panel_css_path )
                ? filemtime( $admin_panel_css_path )
                : PT_ERM_VERSION
        );

        /**
         * Application-specific stylesheet.
         */
        if (
            self::$applications_page_hook === $hook_suffix ||
            self::PAGE_SLUG === $page_slug
        ) {

            $applications_css_path = PT_ERM_PATH . 'assets/css/admin-applications.css';

            wp_enqueue_style(
                'pt-erm-admin-applications',
                PT_ERM_URL . 'assets/css/admin-applications.css',
                array( 'pt-erm-admin-panel' ),
                file_exists( $applications_css_path )
                    ? filemtime( $applications_css_path )
                    : PT_ERM_VERSION
            );

        }

    }

}
