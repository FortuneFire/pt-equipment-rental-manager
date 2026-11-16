# PT Equipment Rental Manager

PronouncedTech's WordPress plugin for managing equipment rentals alongside WooCommerce.

The plugin uses WooCommerce for products, customer accounts, carts, orders and payments. PT Equipment Rental Manager adds rental schedules, capacity-based availability, customer rental applications, booking operations and rental reports. It does not replace WooCommerce stock or order/payment status.

The plugin header version is **0.1.0**. This documentation describes the current repository source; it does not assert that a new release has been published.

## Features

### Rental products and scheduling

- Configure a WooCommerce **simple product** as rentable, with a daily rental rate and rental capacity. Rental capacity is separate from WooCommerce stock.
- Choose one global scheduling mode in **Rental Management > Settings**:
  - **Item-level** (the current default): each rental product has its own collection date, return date and duration.
  - **Order-level**: rental products in a cart share one collection date, return date and duration.
- In item-level mode, dates are selected on each product page. In order-level mode, dates are selected once in the cart.
- Rental totals use the daily rate, quantity and rental duration. Server-side checks validate schedules and capacity; browser-side behavior is not the authority.
- Set a 0-30 day turnaround buffer and manage quantity-based unavailable periods for maintenance, damage, internal reservations or other reasons.
- Review capacity, booked quantities and unavailable periods in the Rental Availability screen under WooCommerce.

The availability calendar is informational, not a reservation or checkout hold. Capacity is checked again during checkout. Switching the global scheduling mode does not rewrite existing booking records: each booking stores its scheduling mode, and its schedule and prices are saved as booking snapshots.

### Applications and customer accounts

- Customers can save an application draft, submit it for review and view the status and submitted details of their latest submitted application through the WooCommerce My Account area.
- Administrators review applications through **Rental Management > Applications**. Application states include draft, pending, approved, declined and revoked; review changes are recorded in the activity history.
- The latest submitted application is used for rental checkout eligibility. The source includes application checks in the classic WooCommerce checkout flow; live checkout behavior has not been verified as part of this documentation update.
- The `[pt_erm_application_form]` shortcode can render the form on a WordPress page. The customer account also includes a Rental Account Application endpoint.
- Application management and private application-document downloads require `manage_options`. Other rental operations generally use `manage_woocommerce`.

Supporting files are stored under `wp-content/pt-erm-private`, outside the Media Library. The My Account **Documents** endpoint lists the customer's own application files alongside WooCommerce product downloads. Customer download requests are authenticated, nonce-protected and scoped to the current user's application records. The plugin creates an Apache `.htaccess` restriction; sites using Nginx need an equivalent server-level rule to deny direct access. Admin document downloads remain restricted to authorized administrators.

### Bookings and rental operations

- A rental booking is linked to a WooCommerce order and contains one or more rental items.
- Staff can move rental items through the supported fulfilment, collection and return states. Item state changes are recorded in the event history. Overdue status is derived from an outstanding rental item and its scheduled return date.
- Rental operational states do not automatically change WooCommerce order, payment or refund status. WooCommerce remains responsible for those commercial records.
- The plugin declares compatibility with WooCommerce High-Performance Order Storage (HPOS) and accesses order data through WooCommerce APIs.

### Admin pages and reports

The Rental Management menu contains **Dashboard**, **Applications**, **Bookings**, **Reports** and **Settings**. **Rental Availability** is registered under WooCommerce. Products and their rental settings remain WooCommerce products.

The dashboard summarizes bookings, active rentals, upcoming collections and returns, overdue items, and (for users who can manage applications) pending applications.

Reports include booking and rental-charge summaries, amounts recorded as paid, active and upcoming rental counts, equipment booking quantities and booked unit-days, and customer booking summaries. These are booking-record snapshots, not a reconciliation of WooCommerce payments, refunds or revenue. The plugin does not retain historical capacity snapshots, so it cannot produce a reliable historical utilization percentage.

## Installation and initial setup

1. Install WordPress and activate WooCommerce. WooCommerce is required for rental products, cart and checkout integration, orders, and the customer account area. The plugin does not declare a minimum WooCommerce version.
2. Install this plugin in the WordPress plugins directory and activate **PT Equipment Rental Manager**. Activation installs or updates the plugin's custom database tables.
3. In WooCommerce Products, configure supported simple products as rentable and set a daily rate and rental capacity.
4. Open **Rental Management > Settings** and select the business scheduling mode. Optionally set the availability buffer.
5. Configure the WooCommerce My Account page. Customers can use its Rental Account Application endpoint. To provide a standalone application page, create a page with the `[pt_erm_application_form]` shortcode; the dashboard setup checklist looks for the `rental-application` page slug.
6. If the site uses Nginx, configure the web server to deny direct requests to `wp-content/pt-erm-private`. Do not rely on Apache `.htaccess` rules on Nginx.

## Data and compatibility

The plugin creates six prefixed custom tables:

| Table | Purpose |
| --- | --- |
| `pt_erm_bookings` | Rental booking records linked to WooCommerce orders |
| `pt_erm_booking_items` | Product, schedule, quantity, price and operational state snapshots |
| `pt_erm_booking_addons` | Rental item add-ons |
| `pt_erm_availability_overrides` | Product capacity unavailable periods |
| `pt_erm_applications` | Customer application records |
| `pt_erm_booking_events` | Booking, item and application activity history |

The installed schema version is **1.1.2**. Tables are created or updated on activation, and versioned migrations run during plugin initialization. See the implementation in `includes/Database/` for the current schema and migration behavior.

The plugin readme metadata lists WordPress 6.0 and PHP 8.0 as minimum requirements, and lists WordPress 6.9 as tested up to. The latter is existing metadata, not a result of a test run performed for this documentation. HPOS compatibility is declared in the plugin bootstrap; this documentation does not claim a live HPOS integration test.

## Current limitations and verification

- Rental booking is currently supported for simple products only; product variations are not supported by the rental form.
- Returns are recorded for whole booking items. Partial unit returns and equipment condition reports are not supported by the current data model.
- The availability calendar does not hold inventory while a customer shops. Availability is rechecked at checkout.
- Historical capacity is not stored, so historical utilization percentages are unavailable.
- Classic WooCommerce checkout hooks are implemented for rental eligibility and schedule validation. Checkout Blocks/Store API behavior has not been established.
- The repository does not contain an automated PHP or WooCommerce integration test suite. Code inspection is not evidence that private-file access, two-customer isolation, review transitions, live checkout enforcement, or booking persistence has passed runtime testing. The customer dashboard was previously reported as manually confirmed; no repeatable test artifact for that check is stored in this repository.

### Prioritized follow-up

1. On staging, verify that two customer accounts cannot access each other's applications or bookings; test authorized document downloads and direct-file denial on the deployed web server.
2. Exercise application state transitions and both scheduling modes through real WooCommerce checkout, including unavailable capacity, mode changes, and persisted order and booking records.
3. Decide whether the rental workflow needs partial-unit returns or equipment condition records before extending the data model.
4. If utilization reporting is required, add and validate historical capacity snapshots before presenting utilization percentages.

## WordPress.org readme

See [`readme.txt`](readme.txt) for the concise WordPress plugin readme, requirements and existing changelog.
