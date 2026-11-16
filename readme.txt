=== PT Equipment Rental Manager ===
Contributors: pronouncedtech
Tags: equipment rental, booking, inventory, rental management
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage equipment rentals alongside WooCommerce with rental scheduling, availability management, customer applications, booking operations and rental status tracking.

== Description ==

PT Equipment Rental Manager extends WooCommerce with equipment rental scheduling and operational management for businesses that rent equipment.

The plugin integrates with WooCommerce while keeping rental operations separate from standard e-commerce functionality.

WooCommerce remains responsible for products, customers, orders, payments and refunds. PT Equipment Rental Manager manages rental-specific information, including customer applications, rental schedules, availability, bookings and collection and return operations.

**Key features**

* Configure supported WooCommerce products for rental with a daily rental rate and rental capacity.
* Choose between item-level and order-level rental scheduling.
* Manage customer rental applications and administrative approval.
* Integrate rental account functionality into WooCommerce My Account.
* Let customers access their own application documents alongside WooCommerce product downloads.
* Manage saved bookings and rental booking records.
* Validate rental availability during the booking and checkout process.
* Manage booking-item collection and return operations.
* Record unavailable rental periods.
* View rental management information through the administrative dashboard and reports.
* Maintain rental operational statuses independently of WooCommerce order and payment statuses.

**Rental scheduling**

The plugin supports two mutually exclusive scheduling modes, configured globally.

* Item-level scheduling: Each rental product in an order can have its own collection date, return date and rental duration.
* Order-level scheduling: All rental products in an order share one collection date, return date and rental duration. Customers requiring different rental periods must place separate orders.

**WooCommerce integration**

WooCommerce manages the e-commerce side of the business, including products, customers, orders, payments and refunds.

PT Equipment Rental Manager manages rental applications, rental bookings, schedules, availability and rental operations.

Rental status changes do not automatically change WooCommerce order or payment statuses.

The plugin declares compatibility with WooCommerce High-Performance Order Storage (HPOS). See the plugin's actual compatibility requirements and tested versions before deployment.

== Frequently Asked Questions ==

= Which products can be rented? =

The rental form currently supports simple WooCommerce products configured with rental-specific settings, including a daily rental rate and rental capacity. Product variations are not supported.

= How does rental scheduling work? =

The plugin supports two mutually exclusive scheduling modes.

Item-level scheduling allows individual rental products in an order to have their own collection date, return date and rental duration.

Order-level scheduling applies one shared collection date, return date and rental duration to all rental products in an order. Customers who need different rental periods must place separate orders.

= Can I change the scheduling mode? =

The scheduling mode is configured globally under Rental Management > Settings.

Only one scheduling mode is active at a time. Changing the mode can invalidate existing cart rental schedules. Customers may need to update or re-add affected rental products before proceeding.

= Does the availability calendar reserve equipment? =

No. The calendar displays rental booking and unavailable-period information but does not place a reservation hold while a customer shops.

Availability is validated again during checkout. Customers should complete checkout to establish their rental booking.

= How are rental applications submitted? =

Customers can access the Rental Account Application endpoint through WooCommerce My Account to see the status and submitted details of their latest submitted application. Drafts remain editable through the existing application form.

The `[pt_erm_application_form]` shortcode can also be added to a WordPress page when a standalone application form is required.

Applications are reviewed through the plugin's administrative application management workflow.

= Do customers need approval before renting? =

The rental application and approval workflow is designed to restrict checkout to approved customers.

Pending, declined, revoked and draft applications are not eligible for rental checkout. Customers who have not applied must complete the application process where approval is required.

= Can customers access their application documents? =

Application documents are stored privately outside the WordPress Media Library in the plugin's private storage directory:

`wp-content/pt-erm-private`

Document access must be protected by authentication and customer ownership checks.

The My Account Documents endpoint lists documents saved with the signed-in customer's applications, alongside WooCommerce product downloads. Customer downloads are authenticated and scoped to the current customer's application records.

Apache access restrictions are generated where supported. Nginx installations must deny direct web access to the private directory at the server level.

= Does a rental status change update the WooCommerce order? =

No. Rental operational statuses and WooCommerce order, payment and refund statuses are maintained separately.

Changing a rental booking or booking-item status does not automatically change the associated WooCommerce order status.

= Where are rental products managed? =

Rental products are managed through the standard WooCommerce product administration interface. Rental-specific settings extend supported WooCommerce products.

= Where are rental bookings managed? =

Rental bookings and operational activities are managed through the Rental Management administration area.

The main administration sections are:

* Dashboard
* Applications
* Bookings
* Reports
* Settings

Rental Availability is accessible through the WooCommerce administration area.

= Does the plugin require WooCommerce? =

Yes. WooCommerce must be installed and active for rental product configuration, cart, checkout and order integration.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the PT Equipment Rental Manager plugin to the `/wp-content/plugins/` directory, or install it through the WordPress Plugins screen.
3. Activate PT Equipment Rental Manager.
4. Open WooCommerce product management and configure supported simple products with rental-specific settings.
5. Set the daily rental rate and rental capacity for each applicable product.
6. Navigate to Rental Management > Settings and choose the required scheduling mode.
7. Configure the WooCommerce My Account page and verify that the plugin's customer account endpoints are available.
8. If using a standalone application page, create a WordPress page and add the `[pt_erm_application_form]` shortcode.
9. Configure server-level restrictions for the private document directory when using Nginx.

**Important:** Ensure the private document storage directory cannot be accessed directly through a public web request.

== Changelog ==

= 0.1.0 =
* Initial development release.
* Established WooCommerce rental product configuration.
* Introduced rental scheduling modes.
* Added customer rental application and administrative review functionality.
* Added rental booking and operational management foundations.
* Added WooCommerce My Account integration.
* Introduced rental availability and checkout integration.
* Added rental administration dashboard and management sections.

== Upgrade Notice ==

= 0.1.0 =
Initial development release of PT Equipment Rental Manager.

== Credits ==

Developed and maintained by PronouncedTech.

Website: https://pronouncedtech.com/