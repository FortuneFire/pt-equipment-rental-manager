
# PT Equipment Rental Manager
## Database Architecture

## 1. Overview

PT Equipment Rental Manager uses custom database tables for rental-specific functionality and WooCommerce for products, customers, orders and payment processing.

The plugin follows a hybrid architecture:

- WooCommerce manages the product catalogue, customers, checkout and payment processing.
- PT Equipment Rental Manager manages rental bookings, availability, approval workflows and rental operations.
- Custom database tables store rental-specific information.
- All custom tables use the dynamic WordPress database prefix.
- The architecture must support deployment across multiple independent rental-business websites.

## 2. Database Tables

The initial version uses six custom database tables.

### 2.1 Bookings

Table: `{$wpdb->prefix}pt_erm_bookings`

Stores the main rental booking information.

Fields:

- `id`
- `booking_number`
- `customer_id`
- `application_id`
- `woocommerce_order_id`
- `booking_status`
- `currency`
- `subtotal`
- `deposit_amount`
- `balance_amount`
- `hold_expires_at`
- `created_at`
- `updated_at`

Responsibilities:

- Identify each rental booking.
- Link bookings to WooCommerce customers and orders.
- Track the overall rental booking status.
- Store booking-level financial totals.
- Track temporary inventory hold expiry.
- Preserve historical booking information.

### 2.2 Booking Items

Table: `{$wpdb->prefix}pt_erm_booking_items`

Stores individual equipment items within a booking.

Fields:

- `id`
- `booking_id`
- `product_id`
- `product_name`
- `product_sku`
- `rental_start_date`
- `rental_end_date`
- `quantity`
- `daily_rate`
- `rental_days`
- `line_total`
- `created_at`

Responsibilities:

- Link rental items to WooCommerce products.
- Support multiple products in one booking.
- Allow different rental dates for individual booking items.
- Preserve product name, SKU and rental price snapshots.
- Store the quantity and calculated rental duration.
- Preserve historical line-item totals.

### 2.3 Booking Add-ons

Table: `{$wpdb->prefix}pt_erm_booking_addons`

Stores optional extras associated with individual booking items.

Fields:

- `id`
- `booking_item_id`
- `addon_name`
- `quantity`
- `pricing_type`
- `unit_price`
- `total_price`
- `created_at`

Responsibilities:

- Associate extras with individual rental items.
- Support optional rental accessories and services.
- Preserve add-on prices at booking time.
- Calculate add-on totals independently.

Supported pricing types will include:

- `once`: Charged once per booking item.
- `daily`: Charged for each rental day.
- `quantity`: Charged according to the selected quantity.

### 2.4 Availability Overrides

Table: `{$wpdb->prefix}pt_erm_availability_overrides`

Stores inventory restrictions and availability blocks.

Fields:

- `id`
- `product_id`
- `start_date`
- `end_date`
- `quantity_blocked`
- `override_type`
- `notes`
- `created_at`

Responsibilities:

- Block equipment for maintenance.
- Support manual inventory restrictions.
- Record unavailable stock.
- Account for inventory restrictions when calculating availability.

Initial override types:

- `maintenance`
- `manual_block`
- `stock_adjustment`

### 2.5 Customer Applications

Table: `{$wpdb->prefix}pt_erm_applications`

Stores customer approval applications.

Fields:

- `id`
- `customer_id`
- `application_status`
- `submitted_at`
- `reviewed_by`
- `reviewed_at`
- `review_notes`

Responsibilities:

- Record customer applications.
- Track application approval status.
- Identify the administrator who reviewed an application.
- Store review notes and timestamps.
- Support first-time customer approval before checkout.

Application statuses:

- `pending`
- `approved`
- `rejected`

### 2.6 Booking Events

Table: `{$wpdb->prefix}pt_erm_booking_events`

Maintains an audit history of booking activity.

Fields:

- `id`
- `booking_id`
- `event_type`
- `previous_status`
- `new_status`
- `description`
- `actor_user_id`
- `event_data`
- `created_at`

Responsibilities:

- Record booking status changes.
- Track important booking actions.
- Identify the user or system responsible for an action.
- Store additional event information.
- Provide an auditable booking history.

Event records should be append-only and must not be silently overwritten.

## 3. Design Principles

- WooCommerce manages the product catalogue.
- WooCommerce manages customer accounts.
- WooCommerce manages checkout and payment processing.
- Rental bookings are managed independently by the plugin.
- Booking items reference WooCommerce product IDs.
- Historical rental prices must be preserved.
- Different booking items may have different rental dates.
- Multiple products must be supported in one booking.
- Inventory is quantity-based in version 1.
- Temporary inventory holds must expire.
- Booking activity must be auditable.
- Database table names must use the dynamic WordPress prefix.
- Client-specific names must never be hardcoded.
- Individual equipment-unit tracking may be introduced in a future version without redesigning the booking system.

## 4. Rental Date and Availability Rules

### 4.1 Date Convention

The plugin uses an inclusive start date and exclusive end date.

- Rental start date is included in the rental period.
- Rental end date is excluded from the rental period.
- Rental duration is calculated as the difference between the end date and start date.
- A rental from 12 November to 15 November is charged for 3 days.
- Consecutive bookings may share a boundary date.

### 4.2 Rental Duration Calculation

```php
$start = new DateTime( $rental_start_date );
$end   = new DateTime( $rental_end_date );

$rental_days = $start->diff( $end )->days;
```

The rental end date must be later than the rental start date.

### 4.3 Availability Overlap

Two rental periods overlap when:

```php
$existing_start < $requested_end
&& $existing_end > $requested_start;
```

This allows consecutive bookings without incorrectly treating their shared boundary date as an overlap.

### 4.4 Inventory Availability

Available inventory must account for:

- Total product inventory quantity.
- Confirmed rental bookings.
- Active temporary inventory holds.
- Maintenance restrictions.
- Manual availability blocks.
- Equipment that has not yet been returned.

The system must not allow the total allocated quantity to exceed available inventory.

### 4.5 Equipment Returns

- A booking's scheduled end date does not automatically mean equipment has been returned.
- Equipment must be physically checked in before it can be released back into available inventory.
- Overdue or unreturned equipment must remain unavailable.
- Returned equipment requiring inspection or maintenance must remain unavailable until cleared.

## 5. Deposit and Payment Rules


### 5.1 Booking Deposits

Booking deposits are upfront payments towards the rental cost.

Each rental business must be able to configure its booking deposit requirements independently.

#### Supported Calculation Methods

- `percentage`: A percentage of the rental subtotal.
- `fixed`: A fixed monetary amount.

#### Deposit Calculation Rules

- Percentage deposits are calculated using the rental subtotal.
- The rental subtotal includes equipment rental charges and applicable rental add-ons.
- Refundable security deposits are excluded from the booking deposit calculation.
- The plugin must calculate the required booking deposit automatically.
- The remaining rental balance is calculated by subtracting the booking deposit from the rental subtotal.
- The security deposit is added separately to the amount payable upfront.
- Currency rounding must follow the applicable currency's precision.

#### Calculation Example

| Item | Amount |
|---|---:|
| Equipment rental | R3,000 |
| Rental add-ons | R500 |
| Rental subtotal | R3,500 |
| Booking deposit (30%) | R1,050 |
| Outstanding rental balance | R2,450 |
| Refundable security deposit | R1,000 |
| Total payable upfront | R2,050 |

#### Historical Records

- Deposit settings must be configurable independently for each installation.
- The deposit method, configured value and calculated amount must be preserved in each booking.
- Changes to deposit settings must not affect existing bookings.
- Booking deposits and security deposits must be tracked separately.
- WooCommerce manages payment processing.
- The plugin manages rental-specific payment calculations.


### 5.2 Security Deposits

A security deposit is a refundable amount collected to protect against damage, loss or late returns.

- Security deposits must be tracked separately from rental charges.
- Security deposits must not be included in rental revenue.
- Security deposits must be recorded independently from booking deposits.
- Refunds must be recorded when equipment has been inspected and cleared.
- Any deductions must be documented with a reason and amount.

### 5.3 Payment Records

- WooCommerce manages payment transactions.
- The plugin manages rental-specific financial calculations.
- Booking totals must preserve historical prices.
- Changes to current WooCommerce product prices must not change existing bookings.
- Payment status and rental operational status must remain separate.

## 6. Booking and Operational Statuses

### 6.1 Booking Statuses

The booking workflow must support:

- `pending_approval`
- `awaiting_deposit`
- `confirmed`
- `preparing`
- `collected`
- `returned`
- `completed`
- `cancelled`
- `rejected`
- `overdue`
- `under_inspection`

### 6.2 Status Management

- Status transitions must follow defined business rules.
- Important status changes must be recorded in the booking events table.
- WooCommerce order status must not automatically replace the rental booking status.
- Payment events and operational events must be tracked independently.
- Only authorised users may perform administrative status changes.

## 7. Temporary Inventory Holds

Temporary inventory holds prevent multiple customers from reserving the same available equipment during checkout.

Rules:

- Inventory must be temporarily held during the checkout process.
- Holds must have an expiry timestamp.
- Expired holds must no longer reduce available inventory.
- Successful deposit payment must transition the booking according to the configured confirmation workflow.
- Failed, abandoned or unpaid checkouts must release their inventory holds.
- The system must prevent duplicate inventory allocation.

The initial implementation may use booking records and `hold_expires_at` to manage temporary holds.

## 8. Customer Approval Workflow

First-time customers must be approved before completing a rental booking.

Rules:

- Customers must have an approved application before checkout.
- Having a WooCommerce customer account does not automatically grant approval.
- Pending or rejected customers must not bypass the approval process.
- Customer applications must be linked to WooCommerce customer IDs.
- Approval must preserve the customer's cart, rental dates, quantities and selected add-ons.
- After approval, the customer must be able to continue the booking process.

## 9. Database Relationships

The custom tables use the following logical relationships:

- One booking can contain multiple booking items.
- One booking item can contain multiple add-ons.
- One booking can have multiple booking events.
- One customer can have multiple applications over time.
- One customer can have multiple bookings.
- One WooCommerce order may be linked to a rental booking.
- Each booking item references a WooCommerce product.
- Availability overrides reference WooCommerce products.

Relationships must be enforced through application-level validation.

Database indexes should support common lookups, especially:

- Booking number.
- WooCommerce order ID.
- Customer ID.
- Booking status.
- Booking item booking ID.
- Product ID and rental dates.
- Booking event booking ID and creation date.
- Application customer ID and application status.

## 10. Database Implementation Standards

- Use `$wpdb` for database operations.
- Use `$wpdb->prefix` when creating custom table names.
- Use WordPress database APIs and `dbDelta()` for table creation and updates.
- Maintain a database schema version.
- Run database migrations during plugin activation or controlled version upgrades.
- Use appropriate data types, indexes and unique constraints.
- Sanitize and validate all incoming data.
- Use prepared statements for database queries.
- Store monetary values using an appropriate fixed-precision decimal representation.
- Store dates consistently using the WordPress site's configured timezone rules.
- Avoid unnecessary duplication of WooCommerce data.
- Do not use hardcoded client-specific database names or identifiers.

## 11. Future Enhancements

The initial version uses quantity-based inventory.

Future versions may introduce:

- Individual equipment-unit tracking.
- Serial numbers and asset identifiers.
- Individual equipment availability calendars.
- Equipment condition reports.
- Detailed maintenance schedules.
- Damage reports and supporting images.
- Advanced payment and refund tracking.
- Automated customer notifications.
- Rental analytics and operational dashboards.

Future enhancements should extend the existing architecture without requiring a complete redesign of the booking system.
