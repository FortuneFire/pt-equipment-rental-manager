
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles database installation for PT Equipment Rental Manager.
 *
 * @package PT_Equipment_Rental_Manager
 */

class PT_ERM_Installer {

    /**
     * Install or update the plugin database.
     *
     * @return void
     */
    public static function install() {

        // Load WordPress database upgrade functions.
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // Get the SQL definitions.
        $schema_sql = PT_ERM_Schema::get_schema_sql();

        // Create or update each database table.
        foreach ( $schema_sql as $sql ) {
            dbDelta( $sql );
        }

        // Store the installed database schema version.
        update_option(
            'pt_erm_db_version',
            PT_ERM_Schema::VERSION
        );

    }

}
