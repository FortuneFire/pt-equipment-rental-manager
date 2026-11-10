<?php
/**
 * Plugin Name: PT Equipment Rental Manager
 * Plugin URI: https://pronouncedtech.com/
 * Description: A reusable equipment rental management system for WordPress.
 * Version: 0.1.0
 * Author: PronouncedTech
 * Author URI: https://pronouncedtech.com/
 * Text Domain: pt-equipment-rental-manager
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin version.
 */
define( 'PT_ERM_VERSION', '0.1.0' );

/**
 * Plugin directory path.
 */
define( 'PT_ERM_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL.
 */
define( 'PT_ERM_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin directory name.
 */
define( 'PT_ERM_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Plugin initialization.
 */
function pt_erm_init() {

    // Plugin components will be loaded here.

}

add_action( 'plugins_loaded', 'pt_erm_init' );
