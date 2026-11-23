<?php
/**
 * Provides reusable PT ERM role and capability checks.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_Role_Manager {

    /**
     * Check whether the current user has a capability.
     *
     * @param string $capability Capability to check.
     * @return bool
     */
    public static function current_user_can( $capability ) {

        if ( ! is_string( $capability ) || '' === $capability ) {
            return false;
        }

        return current_user_can( $capability );

    }

    /**
     * Check whether a specific user has a capability.
     *
     * @param int    $user_id    User ID.
     * @param string $capability Capability to check.
     * @return bool
     */
    public static function user_can( $user_id, $capability ) {

        $user_id = absint( $user_id );

        if (
            ! $user_id
            || ! is_string( $capability )
            || '' === $capability
        ) {
            return false;
        }

        return user_can( $user_id, $capability );

    }

    /**
     * Check whether the current user has a rental role.
     *
     * @param string $role_key Role key.
     * @return bool
     */
    public static function current_user_has_role( $role_key ) {

        $user = wp_get_current_user();

        if ( ! $user || ! $user->exists() ) {
            return false;
        }

        return in_array(
            $role_key,
            (array) $user->roles,
            true
        );

    }

    /**
     * Get the PT ERM roles assigned to a user.
     *
     * @param int $user_id User ID.
     * @return array
     */
    public static function get_user_rental_roles( $user_id ) {

        $user = get_userdata( absint( $user_id ) );

        if ( ! $user ) {
            return array();
        }

        $rental_roles = array_keys(
            PT_ERM_User_Roles::get_role_definitions()
        );

        return array_values(
            array_intersect(
                (array) $user->roles,
                $rental_roles
            )
        );

    }

    /**
     * Require a capability before continuing.
     *
     * @param string $capability Capability to require.
     */
    public static function require_capability( $capability ) {

        if ( self::current_user_can( $capability ) ) {
            return;
        }

        wp_die(
            esc_html__(
                'You do not have permission to access this rental management feature.',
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

}