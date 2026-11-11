<?php
/**
 * Plugin Name: PT Equipment Rental Manager
 * Plugin URI: https://pronouncedtech.com/
 * Description: Manage equipment rentals, bookings, availability, and rental operations directly from WooCommerce.
 * Version: 0.1.0
 * Author: PronouncedTech
 * Author URI: https://pronouncedtech.com/
 * Text Domain: pt-equipment-rental-manager
 * Domain Path: /languages
 **/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'PT_ERM_VERSION', '0.1.0' );
define( 'PT_ERM_PATH', plugin_dir_path( __FILE__ ) );
define( 'PT_ERM_URL', plugin_dir_url( __FILE__ ) );
define( 'PT_ERM_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load database classes.
 */
require_once PT_ERM_PATH . 'includes/Database/Schema.php';
require_once PT_ERM_PATH . 'includes/Database/Installer.php';
require_once PT_ERM_PATH . 'includes/Database/Migrations.php';
require_once PT_ERM_PATH . 'includes/Products/ProductRentalSettings.php';

/**
 * Plugin activation.
 */
register_activation_hook(
    __FILE__,
    array( 'PT_ERM_Installer', 'install' )
);

/**
 * Plugin initialization.
 */
function pt_erm_init() {

    PT_ERM_Migrations::maybe_run();

    if ( class_exists( 'WooCommerce' ) ) {
        PT_ERM_Product_Rental_Settings::init();
    }

}

add_action( 'plugins_loaded', 'pt_erm_init' );
