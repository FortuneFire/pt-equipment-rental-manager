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

/**
 * Load product functionality.
 */
require_once PT_ERM_PATH . 'includes/Products/ProductRentalSettings.php';

/**
 * Load booking and application classes.
 */
require_once PT_ERM_PATH . 'includes/Bookings/BookingRepository.php';
require_once PT_ERM_PATH . 'includes/Bookings/RentalAvailability.php';
require_once PT_ERM_PATH . 'includes/Bookings/BookingCreationService.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminRepository.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationRepository.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationValidation.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationUploads.php';
require_once PT_ERM_PATH . 'includes/Customers/CustomerEligibility.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationForm.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationHandler.php';
require_once PT_ERM_PATH . 'includes/Customers/CustomerAccess.php';
require_once PT_ERM_PATH . 'includes/Customers/CustomerPortal.php';
require_once PT_ERM_PATH . 'includes/Checkout/CartReview.php';
require_once PT_ERM_PATH . 'includes/Checkout/CheckoutInterceptor.php';
require_once PT_ERM_PATH . 'includes/Admin/ApplicationList.php';
require_once PT_ERM_PATH . 'includes/Admin/ApplicationDetails.php';
require_once PT_ERM_PATH . 'includes/Admin/ApplicationActions.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminDashboard.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminBookings.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminEquipment.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminReports.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminSettings.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminMenu.php';
require_once PT_ERM_PATH . 'includes/Admin/OrderRentalManagement.php';

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 *
 * Order data is accessed through WooCommerce order objects and CRUD APIs.
 */
function pt_erm_declare_hpos_compatibility() {

    if (
        class_exists(
            '\Automattic\WooCommerce\Utilities\FeaturesUtil'
        )
    ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }

}

add_action(
    'before_woocommerce_init',
    'pt_erm_declare_hpos_compatibility'
);

/**
 * Plugin activation.
 */
function pt_erm_activate() {

    PT_ERM_Installer::install();

    PT_ERM_Customer_Portal::register_endpoints();

    flush_rewrite_rules();

}

register_activation_hook(
    __FILE__,
    'pt_erm_activate'
);

/**
 * Plugin deactivation.
 */
function pt_erm_deactivate() {

    flush_rewrite_rules();

}

register_deactivation_hook(
    __FILE__,
    'pt_erm_deactivate'
);

/**
 * Plugin initialization.
 */
function pt_erm_init() {

    PT_ERM_Migrations::maybe_run();

    if ( class_exists( 'WooCommerce' ) ) {
        PT_ERM_Rental_Availability::init();
        PT_ERM_Product_Rental_Settings::init();
        PT_ERM_Cart_Review::init();
        PT_ERM_Checkout_Interceptor::init();
        PT_ERM_Booking_Creation_Service::init();
    }

    PT_ERM_Application_Form::init();
    PT_ERM_Application_Handler::init();
    PT_ERM_Customer_Access::init();
    PT_ERM_Customer_Portal::init();

    if ( is_admin() ) {
        PT_ERM_Admin_Menu::init();

        if ( class_exists( 'WooCommerce' ) ) {
            PT_ERM_Order_Rental_Management::init();
        }
    }

}

add_action( 'plugins_loaded', 'pt_erm_init' );
