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
 *
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 9.4
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin constants.
 */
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
 * Load booking functionality.
 */
require_once PT_ERM_PATH . 'includes/Bookings/BookingRepository.php';
require_once PT_ERM_PATH . 'includes/Bookings/RentalAvailability.php';
require_once PT_ERM_PATH . 'includes/Bookings/BookingCreationService.php';

/**
 * Load application functionality.
 */
require_once PT_ERM_PATH . 'includes/Applications/ApplicationRepository.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationValidation.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationUploads.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationForm.php';
require_once PT_ERM_PATH . 'includes/Applications/ApplicationHandler.php';

/**
 * Load customer functionality.
 */
require_once PT_ERM_PATH . 'includes/Customers/CustomerEligibility.php';
require_once PT_ERM_PATH . 'includes/Customers/CustomerAccess.php';
require_once PT_ERM_PATH . 'includes/Customers/CustomerPortal.php';
require_once PT_ERM_PATH . 'includes/Customers/CustomerRegistration.php';

/**
 * Load checkout functionality.
 */
require_once PT_ERM_PATH . 'includes/Checkout/CartReview.php';
require_once PT_ERM_PATH . 'includes/Checkout/CheckoutInterceptor.php';

/**
 * Load admin repositories and application management.
 */
require_once PT_ERM_PATH . 'includes/Admin/AdminRepository.php';
require_once PT_ERM_PATH . 'includes/Admin/ApplicationList.php';
require_once PT_ERM_PATH . 'includes/Admin/ApplicationDetails.php';
require_once PT_ERM_PATH . 'includes/Admin/ApplicationActions.php';

/**
 * Load admin management pages.
 */
require_once PT_ERM_PATH . 'includes/Admin/AdminDashboard.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminBookings.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminEquipment.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminReports.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminSettings.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminMenu.php';
require_once PT_ERM_PATH . 'includes/Admin/OrderRentalManagement.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminWordPressDashboard.php';

/**
 * Load role and permission management.
 */
require_once PT_ERM_PATH . 'includes/Admin/UserRoles.php';
require_once PT_ERM_PATH . 'includes/Admin/RoleManager.php';
require_once PT_ERM_PATH . 'includes/Admin/AdminPermissions.php';

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 *
 * Order data should be accessed through WooCommerce order objects
 * and CRUD APIs rather than directly through order database tables.
 *
 * @return void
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
 * Load plugin translations.
 *
 * @return void
 */
function pt_erm_load_textdomain() {

    load_plugin_textdomain(
        'pt-equipment-rental-manager',
        false,
        dirname( PT_ERM_BASENAME ) . '/languages'
    );

}

add_action(
    'init',
    'pt_erm_load_textdomain'
);

/**
 * Render an admin notice when WooCommerce is not active.
 *
 * The plugin header declares `Requires Plugins: woocommerce`, which
 * prevents activation when WooCommerce is missing on WordPress 6.5+.
 * This notice covers earlier WordPress versions and the case where
 * WooCommerce is deactivated after PT ERM is already active.
 *
 * @return void
 */
function pt_erm_woocommerce_missing_notice() {

    if ( class_exists( 'WooCommerce' ) ) {
        return;
    }

    if ( ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    printf(
        '<div class="notice notice-error"><p>%s</p></div>',
        esc_html__(
            'PT Equipment Rental Manager requires WooCommerce to be installed and active. Rental products, checkout integration and rental bookings are unavailable until WooCommerce is activated.',
            'pt-equipment-rental-manager'
        )
    );

}

add_action(
    'admin_notices',
    'pt_erm_woocommerce_missing_notice'
);

/**
 * Plugin activation.
 *
 * @return void
 */
function pt_erm_activate() {

    // Install or update the plugin database tables.
    PT_ERM_Installer::install();

    // Register customer portal endpoints before flushing rewrite rules.
    // Must not depend on state populated during `init`.
    PT_ERM_Customer_Portal::register_endpoints();

    // Register the PT ERM staff roles and capabilities.
    PT_ERM_User_Roles::register_roles();

    // Refresh WordPress rewrite rules so the portal endpoints resolve.
    flush_rewrite_rules();

}

register_activation_hook(
    __FILE__,
    'pt_erm_activate'
);

/**
 * Plugin deactivation.
 *
 * @return void
 */
function pt_erm_deactivate() {

    // Remove scheduled events owned by the plugin. Add hook names here
    // if Booking_Creation_Service or Admin_Reports register cron events.
    // Example:
    // wp_clear_scheduled_hook( 'pt_erm_booking_cleanup' );

    // Flush rewrite rules so removed endpoints stop resolving.
    flush_rewrite_rules();

}

register_deactivation_hook(
    __FILE__,
    'pt_erm_deactivate'
);

/**
 * Initialise plugin functionality.
 *
 * Runs at priority 20 so that WooCommerce and any integrating plugin
 * have defined their classes before PT ERM wires up its hooks.
 *
 * @return void
 */
function pt_erm_init() {

    // Run pending database migrations. PT_ERM_Migrations::maybe_run()
    // is expected to short-circuit on a cheap option check when the
    // installed schema version already matches.
    PT_ERM_Migrations::maybe_run();

    // Initialise WooCommerce-dependent functionality.
    if ( class_exists( 'WooCommerce' ) ) {

        PT_ERM_Rental_Availability::init();

        PT_ERM_Product_Rental_Settings::init();

        PT_ERM_Cart_Review::init();

        PT_ERM_Checkout_Interceptor::init();

        PT_ERM_Booking_Creation_Service::init();

    }

    // Initialise customer and application functionality.
    PT_ERM_Application_Form::init();

    PT_ERM_Application_Handler::init();

    PT_ERM_Customer_Access::init();

    PT_ERM_Customer_Portal::init();

    PT_ERM_Customer_Registration::init();

    // Initialise role and permission management.
    PT_ERM_User_Roles::init();

    PT_ERM_Admin_Permissions::init();

    // Initialise administration functionality.
    if ( is_admin() ) {

        PT_ERM_Admin_Menu::init();

        // Initialise the native WordPress dashboard customization.
        new AdminWordPressDashboard();

        if ( class_exists( 'WooCommerce' ) ) {

            PT_ERM_Order_Rental_Management::init();

        }

    }

}

add_action(
    'plugins_loaded',
    'pt_erm_init',
    20
);
