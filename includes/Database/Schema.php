<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Defines the database schema for PT Equipment Rental Manager.
 *
 * @package PT_Equipment_Rental_Manager
 */

class PT_ERM_Schema {

    /**
     * Current database schema version.
     */
    const VERSION = '1.1.2';

    /**
     * Return all custom database table names.
     *
     * @return array
     */
    public static function get_tables() {
        global $wpdb;

        return array(
            'bookings'               => $wpdb->prefix . 'pt_erm_bookings',
            'booking_items'          => $wpdb->prefix . 'pt_erm_booking_items',
            'booking_addons'         => $wpdb->prefix . 'pt_erm_booking_addons',
            'availability_overrides' => $wpdb->prefix . 'pt_erm_availability_overrides',
            'applications'           => $wpdb->prefix . 'pt_erm_applications',
            'booking_events'         => $wpdb->prefix . 'pt_erm_booking_events',
        );
    }

    /**
     * Return the SQL definitions for all database tables.
     *
     * @return array
     */
    public static function get_schema_sql() {
        global $wpdb;

        $tables          = self::get_tables();
        $charset_collate = $wpdb->get_charset_collate();

        return array(

            // 1. Bookings.
            "CREATE TABLE {$tables['bookings']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                booking_number varchar(50) NOT NULL,
                customer_id bigint(20) unsigned NOT NULL,
                application_id bigint(20) unsigned DEFAULT NULL,
                woocommerce_order_id bigint(20) unsigned DEFAULT NULL,
                scheduling_mode varchar(20) NOT NULL DEFAULT 'item',
                collection_date date DEFAULT NULL,
                return_date date DEFAULT NULL,
                rental_days int(10) unsigned DEFAULT NULL,
                booking_status varchar(30) NOT NULL DEFAULT 'pending_approval',
                currency varchar(10) NOT NULL,
                rental_subtotal decimal(19,4) NOT NULL DEFAULT 0.0000,
                rental_discount decimal(19,4) NOT NULL DEFAULT 0.0000,
                rental_tax decimal(19,4) NOT NULL DEFAULT 0.0000,
                rental_total decimal(19,4) NOT NULL DEFAULT 0.0000,
                booking_deposit_method varchar(20) NOT NULL DEFAULT 'none',
                booking_deposit_value decimal(19,4) NOT NULL DEFAULT 0.0000,
                booking_deposit_amount decimal(19,4) NOT NULL DEFAULT 0.0000,
                booking_deposit_paid_at datetime DEFAULT NULL,
                rental_amount_paid decimal(19,4) NOT NULL DEFAULT 0.0000,
                balance_amount decimal(19,4) NOT NULL DEFAULT 0.0000,
                booking_payment_status varchar(30) NOT NULL DEFAULT 'unpaid',
                security_deposit_amount decimal(19,4) NOT NULL DEFAULT 0.0000,
                security_deposit_paid decimal(19,4) NOT NULL DEFAULT 0.0000,
                security_deposit_refunded decimal(19,4) NOT NULL DEFAULT 0.0000,
                security_deposit_deducted decimal(19,4) NOT NULL DEFAULT 0.0000,
                security_deposit_status varchar(30) NOT NULL DEFAULT 'not_required',
                hold_expires_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY booking_number (booking_number),
                UNIQUE KEY woocommerce_order_id (woocommerce_order_id),
                KEY customer_id (customer_id),
                KEY application_id (application_id),
                KEY booking_status (booking_status),
                KEY booking_payment_status (booking_payment_status),
                KEY hold_expires_at (hold_expires_at)
            ) ENGINE=InnoDB $charset_collate;",

            // 2. Booking items.
            "CREATE TABLE {$tables['booking_items']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                booking_id bigint(20) unsigned NOT NULL,
                woocommerce_order_item_id bigint(20) unsigned DEFAULT NULL,
                product_id bigint(20) unsigned NOT NULL,
                product_name varchar(255) NOT NULL,
                product_sku varchar(100) DEFAULT NULL,
                rental_start_date date NOT NULL,
                rental_end_date date NOT NULL,
                quantity int(10) unsigned NOT NULL DEFAULT 1,
                daily_rate decimal(19,4) NOT NULL DEFAULT 0.0000,
                rental_days int(10) unsigned NOT NULL DEFAULT 1,
                line_subtotal decimal(19,4) NOT NULL DEFAULT 0.0000,
                line_discount decimal(19,4) NOT NULL DEFAULT 0.0000,
                line_tax decimal(19,4) NOT NULL DEFAULT 0.0000,
                line_total decimal(19,4) NOT NULL DEFAULT 0.0000,
                item_status varchar(30) NOT NULL DEFAULT 'pending',
                collected_at datetime DEFAULT NULL,
                returned_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY booking_id (booking_id),
                UNIQUE KEY woocommerce_order_item_id (woocommerce_order_item_id),
                KEY product_id (product_id),
                KEY product_dates (product_id, rental_start_date, rental_end_date),
                KEY item_status (item_status)
            ) ENGINE=InnoDB $charset_collate;",

            // 3. Booking add-ons.
            "CREATE TABLE {$tables['booking_addons']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                booking_item_id bigint(20) unsigned NOT NULL,
                addon_name varchar(255) NOT NULL,
                quantity int(10) unsigned NOT NULL DEFAULT 1,
                pricing_type varchar(20) NOT NULL DEFAULT 'once',
                unit_price decimal(19,4) NOT NULL DEFAULT 0.0000,
                total_price decimal(19,4) NOT NULL DEFAULT 0.0000,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY booking_item_id (booking_item_id)
            ) ENGINE=InnoDB $charset_collate;",

            // 4. Availability overrides.
            "CREATE TABLE {$tables['availability_overrides']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                product_id bigint(20) unsigned NOT NULL,
                quantity int(10) unsigned NOT NULL DEFAULT 1,
                override_type varchar(30) NOT NULL,
                start_date date NOT NULL,
                end_date date NOT NULL,
                notes text DEFAULT NULL,
                created_by bigint(20) unsigned DEFAULT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY product_id (product_id),
                KEY product_dates (product_id, start_date, end_date),
                KEY override_type (override_type)
            ) ENGINE=InnoDB $charset_collate;",

            // 5. Customer applications.
            "CREATE TABLE {$tables['applications']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                customer_id bigint(20) unsigned NOT NULL,
                application_status varchar(30) NOT NULL DEFAULT 'draft',
                business_name varchar(255) DEFAULT NULL,
                application_data longtext DEFAULT NULL,
                admin_notes text DEFAULT NULL,
                reviewed_by bigint(20) unsigned DEFAULT NULL,
                reviewed_at datetime DEFAULT NULL,
                submitted_at datetime DEFAULT NULL,
                last_saved_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY customer_id (customer_id),
                KEY application_status (application_status),
                KEY customer_status (customer_id, application_status)
            ) ENGINE=InnoDB $charset_collate;",

            // 6. Booking and application events.
            "CREATE TABLE {$tables['booking_events']} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                entity_type varchar(40) NOT NULL,
                entity_id bigint(20) unsigned NOT NULL,
                event_type varchar(100) NOT NULL,
                event_description text DEFAULT NULL,
                event_data longtext DEFAULT NULL,
                actor_user_id bigint(20) unsigned DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY entity (entity_type, entity_id),
                KEY event_type (event_type),
                KEY actor_user_id (actor_user_id),
                KEY created_at (created_at)
            ) ENGINE=InnoDB $charset_collate;",

        );
    }

}
