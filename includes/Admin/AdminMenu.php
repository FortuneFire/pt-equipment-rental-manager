<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registers the rental applications administration page.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Menu {

    /**
     * Admin page slug.
     */
    const PAGE_SLUG = 'pt-erm-applications';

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
        PT_ERM_Application_Actions::init();

    }

    /**
     * Register the application management page.
     *
     * @return void
     */
    public static function register_menu() {

        add_menu_page(
            __( 'Rental Applications', 'pt-equipment-rental-manager' ),
            __( 'Rental Applications', 'pt-equipment-rental-manager' ),
            'manage_options',
            self::PAGE_SLUG,
            array( 'PT_ERM_Application_List', 'render' ),
            'dashicons-clipboard',
            56
        );

    }

    /**
     * Load page styling only on the application management screen.
     *
     * @param string $hook_suffix Current admin page hook.
     * @return void
     */
    public static function enqueue_assets( $hook_suffix ) {

        if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook_suffix ) {
            return;
        }

        wp_enqueue_style(
            'pt-erm-admin-applications',
            PT_ERM_URL . 'assets/css/admin-applications.css',
            array(),
            PT_ERM_VERSION
        );

    }
}
