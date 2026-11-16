# PT Equipment Rental Manager
## Database Architecture and Schema Specification

**Product:** PT Equipment Rental Manager  
**Version:** 1.0  
**Status:** Approved for implementation  
**Owner:** PronouncedTech

---

# 1. Overview

PT Equipment Rental Manager is a reusable WordPress plugin designed to help equipment rental businesses manage rental bookings, inventory availability, customer applications, payments and equipment operations.

The plugin integrates with WooCommerce rather than duplicating its existing functionality.

Each business will have its own WordPress installation and database. The plugin must not contain client-specific names, configurations or assumptions.

## 1.1 Architecture

The system uses a hybrid architecture.

**WooCommerce manages:**
- Equipment products and categories.
- Product images, descriptions and specifications.
- Customer accounts.
- Shopping cart and checkout.
- Orders and payment processing.
- Taxes, discounts and coupons.

**PT Equipment Rental Manager manages:**
- Rental dates and duration.
- Equipment availability and inventory allocation.
- Rental bookings and booking items.
- Rental pricing calculations and snapshots.
- Customer first-time approval.
- Booking deposits and outstanding balances.
- Refundable security deposits.
- Equipment collection and returns.
- Maintenance and damage records.
- Booking operational workflows.

## 1.2 Database tables

The plugin will create six custom database tables.

| Table | Purpose |
|---|---|
| `pt_erm_bookings` | Main rental booking records |
| `pt_erm_booking_items` | Equipment assigned to bookings |
| `pt_erm_booking_addons` | Add-ons selected for equipment |
| `pt_erm_availability_overrides` | Manual inventory availability blocks |
| `pt_erm_applications` | Customer approval applications |
| `pt_erm_booking_events` | Audit and activity history |

All table names must use the active WordPress database prefix.

Example: `wp_pt_erm_bookings`.

---

# 2. General Database Standards

## 2.1 Database compatibility

- Use WordPress `$wpdb` for database operations.
- Use `dbDelta()` to create and update tables.
- Use the active WordPress database prefix.
- Use `$wpdb->get_charset_collate()` for character set and collation.
- Use InnoDB.
- Do not use database foreign key constraints.
- Enforce relationships and data integrity through application-level validation.

## 2.2 Data types

| Data | Database type |
|---|---|
| Primary IDs | BIGINT UNSIGNED |
| WordPress user IDs | BIGINT UNSIGNED |
| WooCommerce product IDs | BIGINT UNSIGNED |
| WooCommerce order IDs | BIGINT UNSIGNED |
| Monetary values | DECIMAL(19,4) |
| Calendar dates | DATE |
| Timestamps | DATETIME |
| Status values | VARCHAR |
| JSON data | LONGTEXT |

Monetary calculations must respect WooCommerce currency precision and rounding settings.

## 2.3 Date and time conventions

- Store timestamps in UTC.
- Display timestamps using the WordPress configured timezone.
- Store rental calendar dates as DATE values.
- Do not convert rental DATE values to UTC.
- Use WordPress business-local calendar dates for rental calculations.

## 2.4 Schema versioning

The plugin must maintain a database schema version.

- Create tables during plugin activation.
- Check schema version during plugin initialization.
- Run required migrations when the installed schema version is older.
- Never remove existing booking records during an upgrade.
- Keep database migration logic separate from business logic.

---

# 3. Table 1: Bookings

**Table:** `pt_erm_bookings`

This is the main rental booking record.

A booking belongs to one customer and links to one WooCommerce order.

One booking may contain multiple equipment items.

## 3.1 Fields

| Field | Data type | Null | Default | Description |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | Auto increment | Primary key |
| booking_number | VARCHAR(32) | No | - | Unique human-readable booking reference |
| customer_id | BIGINT UNSIGNED | No | - | WordPress customer ID |
| application_id | BIGINT UNSIGNED | Yes | NULL | Customer application reference |
| woocommerce_order_id | BIGINT UNSIGNED | Yes | NULL | Linked WooCommerce order |
| scheduling_mode | VARCHAR(20) | No | item | Scheduling mode snapshotted for this booking |
| collection_date | DATE | Yes | NULL | Shared collection date for order-level scheduling |
| return_date | DATE | Yes | NULL | Shared return date for order-level scheduling |
| rental_days | INT UNSIGNED | Yes | NULL | Shared duration for order-level scheduling |
| booking_status | VARCHAR(32) | No | pending_approval | Overall booking status |
| currency | VARCHAR(10) | No | - | Booking currency snapshot |
| rental_subtotal | DECIMAL(19,4) | No | 0.0000 | Rental subtotal |
| rental_discount | DECIMAL(19,4) | No | 0.0000 | Rental discount |
| rental_tax | DECIMAL(19,4) | No | 0.0000 | Rental tax |
| rental_total | DECIMAL(19,4) | No | 0.0000 | Total rental charges |
| booking_deposit_method | VARCHAR(20) | Yes | NULL | Percentage or fixed |
| booking_deposit_value | DECIMAL(19,4) | Yes | NULL | Configured deposit value |
| booking_deposit_amount | DECIMAL(19,4) | No | 0.0000 | Required deposit snapshot |
| booking_deposit_paid_at | DATETIME | Yes | NULL | Deposit payment timestamp |
| rental_amount_paid | DECIMAL(19,4) | No | 0.0000 | Rental payments received |
| balance_amount | DECIMAL(19,4) | No | 0.0000 | Outstanding rental balance |
| booking_payment_status | VARCHAR(20) | No | unpaid | Rental payment status |
| security_deposit_amount | DECIMAL(19,4) | No | 0.0000 | Required refundable security deposit |
| security_deposit_paid | DECIMAL(19,4) | No | 0.0000 | Security deposit collected |
| security_deposit_refunded | DECIMAL(19,4) | No | 0.0000 | Security deposit refunded |
| security_deposit_deducted | DECIMAL(19,4) | No | 0.0000 | Amount deducted |
| security_deposit_status | VARCHAR(32) | No | not_required | Security deposit status |
| hold_expires_at | DATETIME | Yes | NULL | Temporary inventory hold expiry |
| created_at | DATETIME | No | - | Creation timestamp |
| updated_at | DATETIME | No | - | Last update timestamp |

## 3.2 Indexes

- PRIMARY KEY (`id`)
- UNIQUE KEY (`booking_number`)
- UNIQUE KEY (`woocommerce_order_id`)
- KEY (`customer_id`)
- KEY (`application_id`)
- KEY (`booking_status`)
- KEY (`booking_payment_status`)
- KEY (`hold_expires_at`)

The WooCommerce order ID is nullable until the order is created. Multiple NULL values are permitted by the unique index.

`scheduling_mode` preserves the active business mode at booking creation. Order-level dates and duration are stored on the booking; item-level dates and durations remain snapshotted on each booking item. Changing the business setting does not rewrite existing booking records.

## 3.3 Booking status values

- `pending_approval`
- `awaiting_deposit`
- `confirmed`
- `in_progress`
- `completed`
- `cancelled`
- `rejected`
- `expired`

## 3.4 Payment status values

- `unpaid`
- `deposit_paid`
- `partially_paid`
- `paid`
- `refunded`

## 3.5 Security deposit status values

- `not_required`
- `pending`
- `paid`
- `partially_refunded`
- `refunded`
- `deducted`

---

# 4. Table 2: Booking Items

**Table:** `pt_erm_booking_items`

Each booking item represents an equipment product included in a booking.

A booking can contain multiple booking items, including multiple items referencing the same WooCommerce product.

Different items within the same booking may have different rental dates.

## 4.1 Fields

| Field | Data type | Null | Default | Description |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | Auto increment | Primary key |
| booking_id | BIGINT UNSIGNED | No | - | Parent booking ID |
| woocommerce_order_item_id | BIGINT UNSIGNED | Yes | NULL | Source WooCommerce order line; unique idempotency key |
| product_id | BIGINT UNSIGNED | No | - | WooCommerce product ID |
| product_name | VARCHAR(255) | No | - | Product name snapshot |
| product_sku | VARCHAR(100) | Yes | NULL | Product SKU snapshot |
| rental_start_date | DATE | No | - | Rental start date |
| rental_end_date | DATE | No | - | Rental end date |
| quantity | INT UNSIGNED | No | 1 | Number of units rented |
| daily_rate | DECIMAL(19,4) | No | 0.0000 | Daily rate snapshot |
| rental_days | INT UNSIGNED | No | 0 | Calculated rental days |
| line_subtotal | DECIMAL(19,4) | No | 0.0000 | Line subtotal |
| line_discount | DECIMAL(19,4) | No | 0.0000 | Line discount |
| line_tax | DECIMAL(19,4) | No | 0.0000 | Line tax |
| line_total | DECIMAL(19,4) | No | 0.0000 | Final line total |
| item_status | VARCHAR(32) | No | pending | Equipment operational status |
| collected_at | DATETIME | Yes | NULL | Actual collection timestamp |
| returned_at | DATETIME | Yes | NULL | Actual return timestamp |
| created_at | DATETIME | No | - | Creation timestamp |

## 4.2 Indexes

- PRIMARY KEY (`id`)
- KEY (`booking_id`)
- UNIQUE KEY (`woocommerce_order_item_id`)
- KEY (`product_id`)
- KEY (`product_id`, `rental_start_date`, `rental_end_date`)
- KEY (`item_status`)

## 4.3 Item status values

- `pending`
- `confirmed`
- `preparing`
- `collected`
- `returned`
- `under_inspection`
- `completed`
- `overdue`
- `cancelled`
- `damaged`

The administration workflow also stores `awaiting_fulfilment`, `ready_for_collection`, and `rented_out` for new operational transitions. Existing values are retained and displayed as legacy states rather than rewritten. Booking-level `partially_returned` and date-derived `overdue` are aggregate conditions, not item records. A complete line return is recorded on the booking item; partial unit returns and per-unit condition reports require additional schema and are not represented.

## 4.4 Product snapshots

Product information must be captured when a booking is created.

Changes to WooCommerce product names, SKUs or prices must not modify existing booking records.

---

# 5. Table 3: Booking Add-ons

**Table:** `pt_erm_booking_addons`

Add-ons are attached to individual booking items.

A customer may select different add-ons for different equipment items within the same booking.

## 5.1 Fields

| Field | Data type | Null | Default | Description |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | Auto increment | Primary key |
| booking_item_id | BIGINT UNSIGNED | No | - | Parent booking item |
| addon_name | VARCHAR(255) | No | - | Add-on name snapshot |
| quantity | INT UNSIGNED | No | 1 | Selected add-on quantity |
| pricing_type | VARCHAR(20) | No | once | Once or daily |
| unit_price | DECIMAL(19,4) | No | 0.0000 | Add-on unit price snapshot |
| total_price | DECIMAL(19,4) | No | 0.0000 | Calculated add-on total |
| created_at | DATETIME | No | - | Creation timestamp |

## 5.2 Indexes

- PRIMARY KEY (`id`)
- KEY (`booking_item_id`)

## 5.3 Pricing types

**Once**

Charged once per selected add-on unit.

Calculation:

`unit_price × quantity`

**Daily**

Charged per selected add-on unit for every rental day.

Calculation:

`unit_price × quantity × rental_days`

Add-on quantities are independent of equipment quantities.

---

# 6. Table 4: Availability Overrides

**Table:** `pt_erm_availability_overrides`

This table manages manual inventory availability blocks.

Examples include maintenance, damage, internal reservations and temporary unavailability.

## 6.1 Fields

| Field | Data type | Null | Default | Description |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | Auto increment | Primary key |
| product_id | BIGINT UNSIGNED | No | - | WooCommerce product ID |
| quantity | INT UNSIGNED | No | 1 | Units blocked |
| override_type | VARCHAR(30) | No | other | Reason for block |
| start_date | DATE | No | - | First unavailable date |
| end_date | DATE | No | - | Date availability resumes |
| notes | TEXT | Yes | NULL | Optional explanation |
| created_by | BIGINT UNSIGNED | Yes | NULL | WordPress user ID |
| created_at | DATETIME | No | - | Creation timestamp |
| updated_at | DATETIME | No | - | Last update timestamp |

## 6.2 Indexes

- PRIMARY KEY (`id`)
- KEY (`product_id`)
- KEY (`product_id`, `start_date`, `end_date`)
- KEY (`override_type`)

## 6.3 Override types

- `maintenance`
- `damage`
- `internal_reservation`
- `other`

## 6.4 Management rules

Administrators can:

- Create overrides.
- Edit existing overrides.
- Delete overrides.

Important override changes must be recorded in the audit log.

Overrides reduce available inventory without modifying the WooCommerce product's total inventory quantity.

---

# 7. Table 5: Customer Applications

**Table:** `pt_erm_applications`

This table manages first-time customer approval.

Customers must be approved before proceeding to rental checkout.

## 7.1 Fields

| Field | Data type | Null | Default | Description |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | Auto increment | Primary key |
| customer_id | BIGINT UNSIGNED | No | - | WordPress customer ID |
| application_status | VARCHAR(20) | No | pending | Application status |
| business_name | VARCHAR(255) | Yes | NULL | Business name |
| application_data | LONGTEXT | Yes | NULL | Additional application data in JSON |
| admin_notes | TEXT | Yes | NULL | Internal administrator notes |
| reviewed_by | BIGINT UNSIGNED | Yes | NULL | Reviewing WordPress user |
| reviewed_at | DATETIME | Yes | NULL | Review timestamp |
| created_at | DATETIME | No | - | Submission timestamp |
| updated_at | DATETIME | No | - | Last update timestamp |

## 7.2 Indexes

- PRIMARY KEY (`id`)
- KEY (`customer_id`)
- KEY (`application_status`)
- KEY (`reviewed_by`)

## 7.3 Application statuses

- `pending`
- `approved`
- `rejected`

## 7.4 Approval rules

- First-time customers require approval.
- Existing WooCommerce accounts are not automatically approved.
- Approved customers remain approved for future bookings.
- Administrators can revoke approval.
- Rejected customers cannot proceed to checkout.
- Customer cart, dates, quantities and add-ons must be preserved while approval is pending.

---

# 8. Table 6: Booking Events

**Table:** `pt_erm_booking_events`

This table provides an append-only audit history for important booking and operational events.

It supports booking, customer application and availability override events.

## 8.1 Fields

| Field | Data type | Null | Default | Description |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | Auto increment | Primary key |
| entity_type | VARCHAR(40) | No | - | Related entity type |
| entity_id | BIGINT UNSIGNED | No | - | Related entity ID |
| event_type | VARCHAR(100) | No | - | Event identifier |
| event_description | TEXT | Yes | NULL | Human-readable description |
| event_data | LONGTEXT | Yes | NULL | Additional event data in JSON |
| actor_user_id | BIGINT UNSIGNED | Yes | NULL | Responsible WordPress user |
| created_at | DATETIME | No | - | Event timestamp |

## 8.2 Indexes

- PRIMARY KEY (`id`)
- KEY (`entity_type`, `entity_id`)
- KEY (`event_type`)
- KEY (`actor_user_id`)
- KEY (`created_at`)

## 8.3 Entity types

- `booking`
- `application`
- `availability_override`

## 8.4 Example events

- `booking_created`
- `booking_confirmed`
- `deposit_received`
- `balance_payment_received`
- `booking_cancelled`
- `booking_completed`
- `equipment_prepared`
- `equipment_collected`
- `equipment_returned`
- `equipment_damaged`
- `availability_override_created`
- `availability_override_updated`
- `availability_override_deleted`
- `customer_approved`
- `customer_rejected`
- `customer_approval_revoked`

Event records must not be edited or deleted through normal plugin operations.

---

# 9. WooCommerce Order Relationship

The WooCommerce order and rental booking are separate but linked concepts.

## 9.1 Relationship rules

- Each rental booking has one WooCommerce order.
- One WooCommerce order represents exactly one rental booking.
- One booking can contain multiple equipment products.
- Each booking item references its WooCommerce product.
- WooCommerce manages checkout, order totals and payment transactions.
- The plugin manages rental dates, availability and operational status.
- The WooCommerce order relationship must be preserved throughout the booking lifecycle.

## 9.2 Partial payments

A single WooCommerce order must support the booking deposit followed by the remaining balance.

The plugin must integrate with a compatible WooCommerce partial-payment workflow or implement a suitable custom payment integration.

The system must:

- Record the required deposit amount.
- Verify successful deposit payment.
- Confirm the booking after the required deposit is received.
- Track rental payments received.
- Calculate the outstanding balance.
- Allow the outstanding balance to be paid against the same order.
- Never treat a deposit-only payment as full payment.

WooCommerce order payment records and transaction metadata remain the source of truth for payment transactions.

No separate custom payment table is required in Version 1.

---

# 10. Rental Date and Availability Rules

## 10.1 Rental date convention

Rental periods use an inclusive start date and exclusive end date.

Example:

- Rental start: 12 November
- Rental end: 15 November
- Billable days: 3

The customer is charged for 12, 13 and 14 November.

The end date is not charged.

Consecutive bookings may share a boundary date.

## 10.2 Duration calculation

Rental duration is calculated using the difference between the start and end dates.

PHP implementation:

```php
$start = new DateTime( $rental_start_date );
$end   = new DateTime( $rental_end_date );

$rental_days = $start->diff( $end )->days;
```

The end date must always be later than the start date.

## 10.3 Overlapping bookings

Two rental periods overlap when:

```php
$existing_start < $requested_end
&& $existing_end > $requested_start;
```

This ensures consecutive bookings can share a boundary date without being considered overlapping.

## 10.4 Inventory calculation

Rental capacity is stored in the WooCommerce product meta key `_pt_erm_rental_stock_quantity`, independently from WooCommerce stock. The equipment calendar and classic checkout use:

`Remaining rental capacity = Rental Stock Quantity - overlapping active booking quantity - unavailable-period quantity`

The configured turnaround buffer is applied around existing bookings. Cancelled bookings and cancelled, returned or completed booking items do not consume capacity. Classic checkout fails closed when capacity is unset or availability data cannot be loaded.

## 10.5 Actual returns

A scheduled rental end date does not automatically release inventory.

Equipment remains unavailable until its actual return is recorded and the required return workflow is completed.

---

# 11. Inventory Holds

The `hold_expires_at` booking column is reserved for a future hold workflow. The current checkout implementation does not create, confirm, or release temporary inventory holds. Classic checkout serializes capacity checks with per-product database advisory locks; these locks do not create a time-limited booking hold.

---

# 12. Booking and Equipment Status Workflows

Booking status and booking item status are independent.

A booking can contain multiple items with different collection and return progress.

## 12.1 Booking statuses

| Status | Description |
|---|---|
| pending_approval | Customer approval required |
| awaiting_deposit | Waiting for required deposit |
| confirmed | Required deposit received |
| in_progress | Rental operations underway |
| completed | All equipment returned and booking closed |
| cancelled | Booking cancelled |
| rejected | Booking or application rejected |
| expired | Checkout hold expired |

## 12.2 Booking item statuses

| Status | Description |
|---|---|
| pending | Not yet confirmed |
| confirmed | Item allocated |
| preparing | Equipment being prepared |
| collected | Equipment collected by customer |
| returned | Equipment physically returned |
| under_inspection | Equipment awaiting inspection |
| completed | Return process completed |
| overdue | Equipment not returned by expected date |
| cancelled | Item cancelled |
| damaged | Damage identified |

## 12.3 Status management

- Booking status represents the overall booking workflow.
- Item status represents individual equipment operations.
- A booking must not be marked completed while any item remains unreturned or under inspection.
- Actual collection and return timestamps must be recorded.
- Overdue status must be based on the expected return date and actual return status.

---

# 13. Financial and Deposit Rules

## 13.1 WooCommerce financial responsibility

WooCommerce owns:

- Taxes.
- Discounts and coupons.
- Order totals.
- Payment transactions.
- Currency configuration.
- Payment gateway integration.

The plugin must use WooCommerce-calculated amounts rather than implementing a separate tax or coupon engine.

## 13.2 Booking deposit

The booking deposit supports two calculation methods:

- `percentage`
- `fixed`

The configured method, configured value and calculated amount must be saved as booking snapshots.

Changes to deposit settings must not modify existing bookings.

The booking deposit is calculated from the applicable rental charges, including rental add-ons and excluding the refundable security deposit.

The final amount must respect WooCommerce discounts, taxes and currency rounding.

## 13.3 Remaining balance

The customer pays the booking deposit first.

The remaining rental balance is payable later against the same WooCommerce order.

The outstanding balance is:

`Rental total - Rental payments received`

The balance must never include refundable security deposits.

## 13.4 Security deposit

The security deposit is separate from rental charges.

It may be:

- Collected.
- Refunded fully.
- Refunded partially.
- Deducted for damage or other applicable charges.

Security deposit transactions must not be confused with rental payments.

---

# 14. Relationships Summary

| Parent | Child | Relationship |
|---|---|---|
| WordPress customer | Bookings | One customer to many bookings |
| Customer application | Bookings | One application may relate to multiple bookings |
| WooCommerce order | Booking | One-to-one |
| Booking | Booking items | One-to-many |
| WooCommerce product | Booking items | One-to-many |
| Booking item | Booking add-ons | One-to-many |
| WooCommerce product | Availability overrides | One-to-many |
| Booking | Booking events | One-to-many |
| Application | Booking events | One-to-many |
| Availability override | Booking events | One-to-many |

Relationships are validated by plugin application logic rather than database foreign key constraints.

---

# 15. Future Enhancements

The Version 1 database architecture should allow future extension without redesigning the main booking model.

Possible future features:

- Individual equipment unit tracking.
- Serial numbers and asset identifiers.
- Individual equipment maintenance history.
- Advanced damage assessments.
- Automated overdue notifications.
- Additional rental pricing models.
- Multiple collection and return locations.
- Advanced reporting and analytics.

Individual equipment tracking may introduce a future `equipment_units` table.

It is not part of Version 1.

---

# 16. Version 1 Implementation Scope

The first implementation will include:

- Six custom database tables.
- WooCommerce product integration.
- Customer approval workflow.
- Multiple equipment items per booking.
- Per-item rental dates and quantities.
- Per-item add-ons.
- Quantity-based inventory availability.
- Manual availability overrides.
- Temporary 30-minute checkout holds.
- Booking deposit and balance tracking.
- Security deposit tracking.
- Equipment collection and return tracking.
- Audit event history.
- Database schema versioning and migrations.

**Implementation sequence:**

1. Finalise and review this database specification.
2. Create the database installer.
3. Implement schema versioning and activation.
4. Verify all six tables in the staging database.
5. Add database access and repository classes.
6. Implement inventory availability and booking workflows.
