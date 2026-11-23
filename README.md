# PT Equipment Rental Manager

**PT Equipment Rental Manager** is a PronouncedTech WordPress plugin that extends WooCommerce with equipment rental scheduling, availability management, customer applications, booking operations and rental reporting.

The plugin integrates with WooCommerce for products, customer accounts, carts, orders and payments, while introducing the rental-specific workflows required to manage equipment bookings, customer eligibility, collections, returns and equipment availability.

PT Equipment Rental Manager is designed for equipment rental businesses that need to manage their rental operations within their existing WordPress and WooCommerce environment.

> **Development status:** Version 0.1.0. This documentation describes the current repository source and implemented functionality. It does not imply that a new release has been published or that all features have been independently tested in a live environment.

## Features

### Equipment and rental scheduling

- **Rental product configuration:** Configure supported WooCommerce simple products for rental, with a daily rental rate and rental capacity managed independently of WooCommerce stock.
- **Flexible scheduling:** Choose between two globally configured rental scheduling modes.
  - **Product-level scheduling:** Customers select collection and return dates for each rental product individually.
  - **Order-level scheduling:** All rental products within an order share one collection date, return date and rental duration.
- **Rental pricing:** Rental totals are calculated using the daily rate, rental quantity and rental duration.
- **Availability validation:** Server-side validation checks rental schedules and capacity. Browser-side functionality is not the authority for booking validation.
- **Turnaround buffers:** Configure a buffer period of 0–30 days between rentals to accommodate preparation, cleaning, inspection or other operational requirements.
- **Unavailable periods:** Block specific quantities of equipment for maintenance, damage, internal use or other reasons.
- **Availability overview:** Review rental capacity, booked quantities and unavailable periods through the Rental Availability interface under WooCommerce.

The scheduling mode is configured under **Rental Management > Settings**.

In product-level scheduling mode, rental dates are selected on individual product pages. In order-level scheduling mode, rental dates are selected once in the cart and apply to all rental products in the order.

The availability calendar is informational and does not reserve equipment or create a checkout hold. Rental capacity is validated again during checkout.

Existing bookings retain their stored scheduling mode, rental schedule and pricing snapshots. Changing the global scheduling mode does not rewrite existing booking records.

### Customer applications and account management

PT Equipment Rental Manager includes a rental customer application workflow to help businesses manage customer eligibility before allowing equipment rentals.

- **Application submission:** Customers can save application drafts and submit applications for review.
- **Application management:** Administrators can review, approve, decline or revoke applications.
- **Application statuses:** Draft, pending, approved, declined and revoked.
- **Application history:** Review changes are recorded in the application activity history.
- **Customer account integration:** Customers can access their latest submitted application and relevant application details through WooCommerce My Account.
- **Standalone application form:** The `[pt_erm_application_form]` shortcode can be used to display the application form on a WordPress page.

The customer account includes a Rental Account Application endpoint.

The latest submitted application is used for rental checkout eligibility. The source includes application eligibility checks in the classic WooCommerce checkout flow; live checkout enforcement has not been independently verified as part of this documentation update.

Application management and private application-document downloads require the `manage_options` capability. Other rental operations generally use `manage_woocommerce`.

#### Private application documents

Supporting application documents are stored in a private directory:

`wp-content/pt-erm-private`

Files are stored outside the WordPress Media Library and are accessed through protected download mechanisms.

The WooCommerce My Account **Documents** endpoint lists the customer's own application files alongside WooCommerce product downloads.

Customer document download requests are authenticated, nonce-protected and restricted to the requesting user's application records. Administrative document downloads are restricted to authorized administrators.

The plugin creates an Apache `.htaccess` restriction for the private directory. Sites running Nginx must implement an equivalent server-level rule to prevent direct access to stored documents.

### Bookings and rental operations

Successful rental orders are associated with rental booking records containing one or more rental booking items.

The booking management interface supports rental fulfilment and operational tracking, including:

- Reviewing booking details, equipment, quantities and rental schedules.
- Managing rental item operational statuses.
- Preparing equipment for collection.
- Recording equipment collections.
- Recording equipment returns.
- Reviewing booking and item activity history.
- Identifying overdue rentals.

Rental item operational statuses include the supported fulfilment, collection, rental and return states.

Overdue status is derived from an outstanding rental item and its scheduled return date.

Rental operational statuses are independent of WooCommerce order, payment and refund statuses. The plugin does not automatically change WooCommerce commercial records when rental items progress through their operational lifecycle.

PT Equipment Rental Manager declares compatibility with WooCommerce High-Performance Order Storage (HPOS) and accesses WooCommerce order data through WooCommerce APIs.

### Rental Management dashboard

The plugin introduces a dedicated **Rental Management** administration area for managing rental operations.

The management menu includes:

| Section | Purpose |
|---|---|
| **Dashboard** | Operational overview of bookings, rentals, collections, returns, overdue items and pending applications where permitted. |
| **Applications** | Review and manage customer rental applications, statuses and supporting documents. |
| **Bookings** | Manage rental booking records, equipment fulfilment, collections, returns and operational activity. |
| **Reports** | Review rental booking activity, rental charges, equipment booking summaries and customer booking information. |
| **Settings** | Configure rental scheduling mode and availability buffer settings. |

**Rental Availability** is registered separately under WooCommerce.

Rental products and their rental configuration remain managed through WooCommerce product management.

### Rental reporting

The plugin provides rental reporting capabilities designed to help businesses review their booking activity and equipment rental operations.

Available reporting includes:

- Booking and rental-charge summaries.
- Amounts recorded as paid.
- Active and upcoming rental counts.
- Equipment booking quantities.
- Booked unit-days.
- Customer booking summaries.

Reports are based on rental booking records and stored snapshots. They are not a reconciliation of WooCommerce payments, refunds or actual revenue.

Historical equipment capacity is not retained, so the plugin cannot currently calculate reliable historical equipment utilization percentages.

### Staff roles and permissions

PT Equipment Rental Manager introduces dedicated rental management roles to help businesses delegate operational responsibilities without granting all staff WordPress administrator access.

| Role | Access |
|---|---|
| **Rental Manager** | Rental management functionality, including operational management, application review, settings, equipment configuration and reporting, subject to the plugin's permission structure. |
| **Rental Staff** | Day-to-day rental operations, including booking-related activities and equipment viewing, without access to restricted management areas. |
| **Rental Viewer** | Read-only access to permitted rental management information. |

WordPress administrators retain full access to the plugin's functionality.

The plugin uses WordPress capabilities to restrict access to rental management functionality.

## Installation and setup

### Requirements

- WordPress 6.0 or later.
- PHP 8.0 or later.
- WooCommerce installed and active.

WooCommerce is required for product management, cart and checkout integration, orders and customer account functionality.

The plugin does not currently declare a minimum WooCommerce version.

### Installation

1. Install WordPress and activate WooCommerce.
2. Install PT Equipment Rental Manager in the WordPress plugins directory.
3. Activate **PT Equipment Rental Manager** through the WordPress Plugins screen.
4. Activation installs or updates the plugin's custom database tables.
5. Configure supported WooCommerce simple products for rental.
6. Set the daily rental rate and rental capacity for each rentable product.
7. Open **Rental Management > Settings** and choose the scheduling mode.
8. Configure the optional availability buffer.
9. Configure the WooCommerce My Account page to provide customer access to the Rental Account Application endpoint.

### Standalone application page

To display the rental application form on a standalone WordPress page:

1. Create a new WordPress page.
2. Add the shortcode:

   ```text
   [pt_erm_application_form]
   ```

3. Publish the page.

The dashboard setup checklist looks for a page with the `rental-application` slug.

### Private document storage configuration

The plugin stores supporting documents in `wp-content/pt-erm-private`.

Apache installations use the plugin's `.htaccess` restriction. Nginx installations must configure an equivalent server-level restriction to deny direct access to the private directory.

Do not rely on `.htaccess` rules when running Nginx.

## Data architecture

PT Equipment Rental Manager maintains rental-specific data in six custom database tables.

| Table | Purpose |
|---|---|
| `pt_erm_bookings` | Rental booking records linked to WooCommerce orders. |
| `pt_erm_booking_items` | Rental product, schedule, quantity, price and operational state snapshots. |
| `pt_erm_booking_addons` | Rental item add-ons. |
| `pt_erm_availability_overrides` | Product-specific unavailable periods and capacity blocks. |
| `pt_erm_applications` | Customer rental application records. |
| `pt_erm_booking_events` | Booking, item and application activity history. |

The installed schema version is **1.1.2**.

Database tables are created or updated through the plugin's versioned migration system. Migrations are managed during plugin initialization, with activation also triggering installation or updating of the custom tables.

For the current database schema and migration implementation, see `includes/Database/`.

## Compatibility

The plugin readme metadata specifies:

| Requirement | Version |
|---|---|
| Minimum WordPress | 6.0 |
| Minimum PHP | 8.0 |
| Tested up to WordPress | 6.9 |
| WooCommerce | Required, minimum version not declared |
| HPOS | Compatibility declared |

The listed WordPress tested-up-to version is existing plugin metadata, not the result of a test run performed for this documentation update.

HPOS compatibility is declared in the plugin bootstrap. This documentation does not claim a live HPOS integration test.

## Current limitations

- **Product support:** Rental booking currently supports WooCommerce simple products only. Product variations are not supported by the rental form.
- **Returns:** Returns are recorded for whole booking items. Partial unit returns are not supported.
- **Equipment condition reporting:** Equipment condition reports are not currently supported by the existing data model.
- **Availability holds:** The availability calendar does not reserve inventory while customers browse or shop.
- **Checkout validation:** Availability is rechecked at checkout.
- **Historical utilization:** Historical capacity snapshots are not stored, so reliable historical utilization percentages cannot be calculated.
- **Checkout Blocks:** Classic WooCommerce checkout hooks are implemented for rental eligibility and schedule validation. Checkout Blocks and Store API behavior have not been established.
- **Automated testing:** The repository does not contain an automated PHP or WooCommerce integration test suite.

Code inspection alone does not establish that private-file access, customer isolation, application review transitions, live checkout enforcement or booking persistence have passed runtime testing.

The customer dashboard was previously reported as manually confirmed, but no repeatable test artifact for that verification is stored in this repository.

## Verification priorities

The following areas require further staging verification:

1. **Customer isolation:** Confirm that separate customer accounts cannot access one another's applications, bookings or supporting documents.
2. **Document security:** Verify authorized document downloads, authentication and direct-file denial on the deployed web server.
3. **Application workflow:** Exercise application submission, draft handling, approval, decline and revocation.
4. **Rental checkout:** Test both scheduling modes through real WooCommerce checkout, including unavailable capacity and application eligibility.
5. **Booking persistence:** Verify that checkout produces correctly persisted WooCommerce orders and linked rental booking records.
6. **Scheduling mode changes:** Confirm the behavior of new bookings when the global scheduling mode changes, without affecting existing booking snapshots.
7. **Rental operations:** Verify collection, fulfilment, return and overdue handling.
8. **Future data model decisions:** Assess whether partial-unit returns or equipment condition records are required before extending the schema.
9. **Utilization reporting:** If utilization reporting is required, introduce and validate historical capacity snapshots before calculating or displaying utilization percentages.

## WordPress plugin readme

The [`readme.txt`](readme.txt) file contains the concise WordPress plugin readme, plugin metadata, requirements and existing changelog.

[View readme.txt on GitHub](https://github.com/FortuneFire/pt-equipment-rental-manager/blob/main/readme.txt)

---

**Developed by PronouncedTech**

PT Equipment Rental Manager is developed as a reusable WooCommerce rental-management extension for equipment rental businesses.
