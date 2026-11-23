<?php
/**
 * Provides access-control helpers for PT ERM administration.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_Admin_Permissions {

    /**
     * Initialise permission management.
     */
    public static function init() {

        /**
         * Grant PT ERM capabilities to WordPress administrators.
         *
         * The PT ERM capabilities (pt_erm_*) are only attached to the
         * three PT ERM roles. WordPress administrators do not have any
         * of them by default, so without this filter an administrator
         * cannot see the Rental Management menu or open its pages.
         *
         * Administrators are identified by the standard `manage_options`
         * capability. Shop managers and customers do NOT have
         * `manage_options` and are not affected.
         */
        add_filter(
            'user_has_cap',
            array( __CLASS__, 'grant_administrator_capabilities' ),
            10,
            4
        );

    }

    /**
     * Grant every pt_erm_* capability to users with manage_options.
     *
     * Runs on `user_has_cap` and only augments the capability list for
     * capabilities being checked that start with the `pt_erm_` prefix.
     * Other capability checks pass through unchanged.
     *
     * @param array   $allcaps All capabilities for the user.
     * @param array   $caps    Capabilities being checked.
     * @param array   $args    Arguments passed to the capability check.
     * @param WP_User $user    User object.
     * @return array
     */
    public static function grant_administrator_capabilities( $allcaps, $caps, $args, $user ) {

        if ( ! is_array( $allcaps ) || ! is_array( $caps ) ) {
            return $allcaps;
        }

        if ( empty( $allcaps['manage_options'] ) ) {
            return $allcaps;
        }

        foreach ( $caps as $cap ) {
            if ( is_string( $cap ) && 0 === strpos( $cap, 'pt_erm_' ) ) {
                $allcaps[ $cap ] = true;
            }
        }

        return $allcaps;

    }

    /**
     * Check whether the current user can access a capability.
     *
     * @param string $capability Required capability.
     * @return bool
     */
    public static function can_access( $capability ) {

        return PT_ERM_Role_Manager::current_user_can(
            $capability
        );

    }

    /**
     * Require a capability before displaying an admin page.
     *
     * Call this at the beginning of the relevant page callback.
     *
     * @param string $capability Required capability.
     */
    public static function require_admin_page_access( $capability ) {

        if ( ! is_admin() ) {
            wp_die(
                esc_html__(
                    'This area is only available in the administration panel.',
                    'pt-equipment-rental-manager'
                ),
                esc_html__(
                    'Access denied',
                    'pt-equipment-rental-manager'
                ),
                array(
                    'response' => 403,
                )
            );
        }

        PT_ERM_Role_Manager::require_capability(
            $capability
        );

    }

    /**
     * Require a capability before processing an AJAX action.
     *
     * The AJAX handler must perform its own nonce verification
     * before calling this method.
     *
     * @param string $capability Required capability.
     */
    public static function require_ajax_access( $capability ) {

        if ( ! is_user_logged_in() ) {

            wp_send_json_error(
                array(
                    'message' => __(
                        'You must be logged in to perform this action.',
                        'pt-equipment-rental-manager'
                    ),
                ),
                401
            );

        }

        if ( ! self::can_access( $capability ) ) {

            wp_send_json_error(
                array(
                    'message' => __(
                        'You do not have permission to perform this action.',
                        'pt-equipment-rental-manager'
                    ),
                ),
                403
            );

        }

    }

    /**
     * Return a permission result for a REST API request.
     *
     * Use this as the permission_callback for a REST route.
     *
     * @param string $capability Required capability.
     * @return bool|WP_Error
     */
    public static function rest_permission_callback( $capability ) {

        if ( ! is_user_logged_in() ) {

            return new WP_Error(
                'pt_erm_not_logged_in',
                __(
                    'You must be logged in to access this resource.',
                    'pt-equipment-rental-manager'
                ),
                array(
                    'status' => 401,
                )
            );

        }

        if ( ! self::can_access( $capability ) ) {

            return new WP_Error(
                'pt_erm_permission_denied',
                __(
                    'You do not have permission to access this resource.',
                    'pt-equipment-rental-manager'
                ),
                array(
                    'status' => 403,
                )
            );

        }

        return true;

    }

}