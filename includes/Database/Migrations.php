
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles database schema migrations.
 *
 * @package PT_Equipment_Rental_Manager
 */

class PT_ERM_Migrations {

    /**
     * Check whether a database migration is required.
     *
     * @return void
     */
    public static function maybe_run() {

        $installed_version = get_option(
            'pt_erm_db_version',
            '0.0.0'
        );

        $current_version = PT_ERM_Schema::VERSION;

        // No migration is required if versions match.
        if ( version_compare( $installed_version, $current_version, '>=' ) ) {
            return;
        }

        // Run the installer to create or update tables.
        PT_ERM_Installer::install();

    }

}
