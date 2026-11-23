<?php
/**
 * Registers PT Equipment Rental Manager user roles and capabilities.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_User_Roles {

    /**
     * Current role configuration version.
     */
    const ROLE_VERSION = '1.1.0';

    /**
     * Database option used to track role configuration.
     */
    const VERSION_OPTION = 'pt_erm_role_version';

    /**
     * Rental Manager capabilities.
     */
    public static function get_manager_capabilities() {

        return array(
            'read',

            // PT ERM core.
            'pt_erm_access_dashboard',

            'pt_erm_view_applications',
            'pt_erm_manage_applications',
            'pt_erm_approve_applications',

            'pt_erm_view_customers',
            'pt_erm_manage_customers',

            'pt_erm_view_equipment',
            'pt_erm_manage_equipment',

            'pt_erm_view_bookings',
            'pt_erm_manage_bookings',

            'pt_erm_manage_rental_operations',

            'pt_erm_view_reports',

            'pt_erm_manage_settings',

            // WooCommerce: orders — full lifecycle.
            'edit_shop_orders',
            'edit_others_shop_orders',
            'edit_published_shop_orders',
            'edit_private_shop_orders',
            'read_private_shop_orders',
            'publish_shop_orders',
            'delete_shop_orders',
            'delete_others_shop_orders',
            'delete_published_shop_orders',
            'delete_private_shop_orders',

            // WooCommerce: products — full lifecycle.
            'edit_products',
            'edit_others_products',
            'edit_published_products',
            'edit_private_products',
            'read_private_products',
            'publish_products',
            'delete_products',
            'delete_others_products',
            'delete_published_products',
            'delete_private_products',
            'manage_product_terms',
            'assign_product_terms',

            // WooCommerce: coupons — full lifecycle.
            'edit_shop_coupons',
            'edit_others_shop_coupons',
            'edit_published_shop_coupons',
            'edit_private_shop_coupons',
            'read_private_shop_coupons',
            'publish_shop_coupons',
            'delete_shop_coupons',
            'delete_others_shop_coupons',
            'delete_published_shop_coupons',
            'delete_private_shop_coupons',

            // WooCommerce: admin menu, reports and media.
            'manage_woocommerce',
            'view_woocommerce_reports',
            'upload_files',
            'export',
        );

    }

    /**
     * Rental Staff capabilities.
     */
    public static function get_staff_capabilities() {

        return array(
            'read',

            // PT ERM core.
            'pt_erm_access_dashboard',

            'pt_erm_view_customers',

            'pt_erm_view_equipment',

            'pt_erm_view_bookings',
            'pt_erm_manage_bookings',

            'pt_erm_manage_rental_operations',

            // WooCommerce: orders — fulfil only (edit, no delete, no publish).
            'edit_shop_orders',
            'edit_others_shop_orders',
            'edit_published_shop_orders',
            'edit_private_shop_orders',
            'read_private_shop_orders',

            // Media (for order notes attachments).
            'upload_files',
        );

    }

    /**
     * Rental Viewer capabilities.
     */
    public static function get_viewer_capabilities() {

        return array(
            'read',

            'pt_erm_access_dashboard',

            'pt_erm_view_applications',

            'pt_erm_view_customers',

            'pt_erm_view_equipment',

            'pt_erm_view_bookings',

            'pt_erm_view_reports',
        );

    }

    /**
     * Get all PT ERM role definitions.
     *
     * @return array
     */
    public static function get_role_definitions() {

        return array(
            'pt_erm_rental_manager' => array(
                'name'         => __( 'Rental Manager', 'pt-equipment-rental-manager' ),
                'capabilities' => self::get_manager_capabilities(),
            ),

            'pt_erm_rental_staff' => array(
                'name'         => __( 'Rental Staff', 'pt-equipment-rental-manager' ),
                'capabilities' => self::get_staff_capabilities(),
            ),

            'pt_erm_rental_viewer' => array(
                'name'         => __( 'Rental Viewer', 'pt-equipment-rental-manager' ),
                'capabilities' => self::get_viewer_capabilities(),
            ),
        );

    }

    /**
     * Initialise role management.
     */
    public static function init() {

        add_action(
            'init',
            array( __CLASS__, 'maybe_register_roles' ),
            5
        );

    }

    /**
     * Register roles when the configuration changes.
     */
    public static function maybe_register_roles() {

        $installed_version = get_option(
            self::VERSION_OPTION,
            ''
        );

        if ( self::ROLE_VERSION === $installed_version ) {
            return;
        }

        self::register_roles();

    }

    /**
     * Create or update PT ERM roles.
     *
     * Existing WordPress and WooCommerce roles are not modified.
     */
    public static function register_roles() {

        $definitions = self::get_role_definitions();

        foreach ( $definitions as $role_key => $definition ) {

            $role = get_role( $role_key );

            if ( ! $role ) {

                add_role(
                    $role_key,
                    $definition['name'],
                    array_fill_keys(
                        $definition['capabilities'],
                        true
                    )
                );

                continue;
            }

            foreach ( $definition['capabilities'] as $capability ) {

                $role->add_cap( $capability );

            }

        }

        update_option(
            self::VERSION_OPTION,
            self::ROLE_VERSION
        );

    }

}