<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles database operations for customer rental applications.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Repository {

    /**
     * Get the applications table name.
     *
     * @return string
     */
    private static function get_table_name() {

        global $wpdb;

        return $wpdb->prefix . 'pt_erm_applications';

    }

    /**
     * Get the booking events table name.
     *
     * @return string
     */
    private static function get_events_table_name() {

        global $wpdb;

        return $wpdb->prefix . 'pt_erm_booking_events';

    }

    /**
     * Encode application data for database storage.
     *
     * @param array $data Application data.
     * @return string|false
     */
    private static function encode_application_data( $data ) {

        if ( ! is_array( $data ) ) {
            return false;
        }

        return wp_json_encode( $data );

    }

    /**
     * Decode application data after database retrieval.
     *
     * @param array|null $application Application database record.
     * @return array|null|WP_Error
     */
    private static function decode_application( $application ) {

        if ( ! is_array( $application ) ) {
            return null;
        }

        $application_data = isset( $application['application_data'] )
            ? $application['application_data']
            : '';

        $decoded = json_decode( $application_data, true );

        $application['application_data'] = is_array( $decoded )
            ? $decoded
            : array();

        return $application;

    }

    /**
     * Prepare an SQL query when placeholders are present.
     *
     * This avoids calling wpdb::prepare() with an empty values array.
     *
     * @param string $query  SQL query.
     * @param array  $values Prepared values.
     * @return string
     */
    private static function prepare_query( $query, $values = array() ) {

        global $wpdb;

        if ( empty( $values ) ) {
            return $query;
        }

        return $wpdb->prepare( $query, $values );

    }

    /**
     * Create a new application draft.
     *
     * @param int   $customer_id Customer user ID.
     * @param array $data        Initial application data.
     * @return int|false Application ID or false on failure.
     */
    public static function create_draft( $customer_id, $data = array() ) {

        global $wpdb;

        $customer_id = absint( $customer_id );

        if (
            ! $customer_id ||
            ! get_userdata( $customer_id ) ||
            ! is_array( $data )
        ) {
            return false;
        }

        $encoded_data = self::encode_application_data( $data );

        if ( false === $encoded_data ) {
            return false;
        }

        $now = current_time( 'mysql' );

        $business_name = '';

        if ( ! empty( $data['business_name'] ) ) {
            $business_name = sanitize_text_field(
                $data['business_name']
            );
        }

        $result = $wpdb->insert(
            self::get_table_name(),
            array(
                'customer_id'        => $customer_id,
                'application_status' => 'draft',
                'business_name'      => $business_name,
                'application_data'   => $encoded_data,
                'created_at'         => $now,
                'updated_at'         => $now,
                'last_saved_at'      => $now,
            ),
            array(
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            )
        );

        if ( false === $result ) {
            return false;
        }

        return absint( $wpdb->insert_id );

    }

    /**
     * Retrieve the latest draft belonging to a customer.
     *
     * @param int $customer_id Customer user ID.
     * @return array|null
     */
    public static function get_latest_draft( $customer_id ) {

        global $wpdb;

        $customer_id = absint( $customer_id );

        if ( ! $customer_id ) {
            return null;
        }

        $table = self::get_table_name();

        $application = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$table}
                WHERE customer_id = %d
                AND application_status = %s
                ORDER BY updated_at DESC, id DESC
                LIMIT 1",
                $customer_id,
                'draft'
            ),
            ARRAY_A
        );

        return self::decode_application( $application );

    }

    /**
     * Retrieve the newest submitted application belonging to a customer.
     *
     * @param int $customer_id Customer user ID.
     * @return array|null|WP_Error
     */
    public static function get_latest_submitted_application( $customer_id ) {

        global $wpdb;

        $customer_id = absint( $customer_id );

        if ( ! $customer_id ) {
            return null;
        }

        $table = self::get_table_name();

        $application = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$table}
                WHERE customer_id = %d
                AND submitted_at IS NOT NULL
                ORDER BY submitted_at DESC, id DESC
                LIMIT 1",
                $customer_id
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return new WP_Error(
                'application_lookup_failed',
                __( 'The latest rental application could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        return self::decode_application( $application );

    }

    /**
     * Retrieve all applications belonging to a customer.
     *
     * @param int $customer_id Customer user ID.
     * @return array|WP_Error
     */
    public static function get_customer_applications( $customer_id ) {

        global $wpdb;

        $customer_id = absint( $customer_id );

        if ( ! $customer_id || ! get_userdata( $customer_id ) ) {
            return new WP_Error(
                'invalid_application_customer',
                __( 'Customer applications could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        $table = self::get_table_name();
        $wpdb->last_error = '';
        $applications = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, customer_id, application_status, application_data, submitted_at, updated_at
                FROM {$table}
                WHERE customer_id = %d
                ORDER BY COALESCE(submitted_at, updated_at) DESC, id DESC",
                $customer_id
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) || ! is_array( $applications ) ) {
            return new WP_Error(
                'customer_applications_lookup_failed',
                __( 'Customer applications could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        return array_map(
            array( __CLASS__, 'decode_application' ),
            $applications
        );

    }

    /**
     * Retrieve audit events for an application.
     *
     * @param int $application_id Application ID.
     * @return array
     */
    public static function get_review_history( $application_id ) {

        global $wpdb;

        $application_id = absint( $application_id );

        if ( ! $application_id ) {
            return array();
        }

        $events_table = self::get_events_table_name();
        $users_table  = $wpdb->users;

        $events = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT e.*, u.display_name AS actor_name
                FROM {$events_table} e
                LEFT JOIN {$users_table} u ON u.ID = e.actor_user_id
                WHERE e.entity_type = %s
                AND e.entity_id = %d
                ORDER BY e.created_at DESC, e.id DESC",
                'application',
                $application_id
            ),
            ARRAY_A
        );

        return is_array( $events ) ? $events : array();

    }

    /**
     * Retrieve an application belonging to a specific customer.
     *
     * @param int $application_id Application ID.
     * @param int $customer_id    Customer user ID.
     * @return array|null
     */
    public static function get_application( $application_id, $customer_id ) {

        global $wpdb;

        $application_id = absint( $application_id );
        $customer_id    = absint( $customer_id );

        if ( ! $application_id || ! $customer_id ) {
            return null;
        }

        $table = self::get_table_name();

        $application = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$table}
                WHERE id = %d
                AND customer_id = %d
                LIMIT 1",
                $application_id,
                $customer_id
            ),
            ARRAY_A
        );

        return self::decode_application( $application );

    }

    /**
     * Check whether a draft belongs to a customer.
     *
     * @param int $application_id Application ID.
     * @param int $customer_id    Customer user ID.
     * @return bool
     */
    private static function is_owned_draft( $application_id, $customer_id ) {

        global $wpdb;

        $table = self::get_table_name();

        $found_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id
                FROM {$table}
                WHERE id = %d
                AND customer_id = %d
                AND application_status = %s
                LIMIT 1",
                absint( $application_id ),
                absint( $customer_id ),
                'draft'
            )
        );

        return (int) $found_id === (int) $application_id;

    }

    /**
     * Update an existing draft.
     *
     * Only records with draft status can be changed.
     *
     * @param int   $application_id Application ID.
     * @param int   $customer_id    Customer user ID.
     * @param array $data           Application data.
     * @return bool
     */
    public static function update_draft(
        $application_id,
        $customer_id,
        $data
    ) {

        global $wpdb;

        $application_id = absint( $application_id );
        $customer_id    = absint( $customer_id );

        if (
            ! $application_id ||
            ! $customer_id ||
            ! is_array( $data )
        ) {
            return false;
        }

        $encoded_data = self::encode_application_data( $data );

        if ( false === $encoded_data ) {
            return false;
        }

        $business_name = '';

        if ( ! empty( $data['business_name'] ) ) {
            $business_name = sanitize_text_field(
                $data['business_name']
            );
        }

        $now = current_time( 'mysql' );

        $result = $wpdb->update(
            self::get_table_name(),
            array(
                'business_name'    => $business_name,
                'application_data' => $encoded_data,
                'updated_at'       => $now,
                'last_saved_at'    => $now,
            ),
            array(
                'id'                 => $application_id,
                'customer_id'        => $customer_id,
                'application_status' => 'draft',
            ),
            array(
                '%s',
                '%s',
                '%s',
                '%s',
            ),
            array(
                '%d',
                '%d',
                '%s',
            )
        );

        if ( false === $result ) {
            return false;
        }

        if ( 1 === (int) $result ) {
            return true;
        }

        // A zero result can mean the record was unchanged.
        if ( 0 === (int) $result ) {
            return self::is_owned_draft(
                $application_id,
                $customer_id
            );
        }

        return false;

    }

    /**
     * Submit an existing draft for review.
     *
     * Submitted records cannot be edited through the draft methods.
     *
     * @param int   $application_id Application ID.
     * @param int   $customer_id    Customer user ID.
     * @param array $data           Final application data.
     * @return bool
     */
    public static function submit_application(
        $application_id,
        $customer_id,
        $data
    ) {

        global $wpdb;

        $application_id = absint( $application_id );
        $customer_id    = absint( $customer_id );

        if (
            ! $application_id ||
            ! $customer_id ||
            ! is_array( $data )
        ) {
            return false;
        }

        $encoded_data = self::encode_application_data( $data );

        if ( false === $encoded_data ) {
            return false;
        }

        $business_name = '';

        if ( ! empty( $data['business_name'] ) ) {
            $business_name = sanitize_text_field(
                $data['business_name']
            );
        }

        $now = current_time( 'mysql' );

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return false;
        }

        /*
         * Lock the customer row so submissions are serialized even when
         * the customer has no submitted application to lock yet.
         */
        $locked_customer_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT ID
                FROM {$wpdb->users}
                WHERE ID = %d
                FOR UPDATE",
                $customer_id
            )
        );

        if (
            (int) $locked_customer_id !== $customer_id ||
            ! empty( $wpdb->last_error )
        ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        /*
         * Lock the customer's most recent submitted record so parallel
         * requests cannot submit multiple applications while one is pending.
         */
        $latest_submitted = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, application_status
                FROM " . self::get_table_name() . "
                WHERE customer_id = %d
                AND submitted_at IS NOT NULL
                ORDER BY submitted_at DESC, id DESC
                LIMIT 1
                FOR UPDATE",
                $customer_id
            ),
            ARRAY_A
        );

        if ( ! empty( $wpdb->last_error ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        if (
            is_array( $latest_submitted ) &&
            in_array(
                $latest_submitted['application_status'],
                array( 'pending', 'approved', 'revoked' ),
                true
            )
        ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        $result = $wpdb->update(
            self::get_table_name(),
            array(
                'application_status' => 'pending',
                'business_name'      => $business_name,
                'application_data'   => $encoded_data,
                'submitted_at'       => $now,
                'updated_at'         => $now,
                'last_saved_at'      => $now,
            ),
            array(
                'id'                 => $application_id,
                'customer_id'        => $customer_id,
                'application_status' => 'draft',
            ),
            array(
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            ),
            array(
                '%d',
                '%d',
                '%s',
            )
        );

        if ( 1 !== (int) $result ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        return true;

    }

    /**
     * Retrieve applications for the admin listing.
     *
     * Supports status filtering, customer/business search
     * and pagination.
     *
     * @param array $args Listing arguments.
     * @return array
     */
    public static function get_applications( $args = array() ) {

        global $wpdb;

        $defaults = array(
            'status'   => '',
            'search'   => '',
            'page'     => 1,
            'per_page' => 20,
        );

        $args = wp_parse_args( $args, $defaults );

        $allowed_statuses = array(
            'draft',
            'pending',
            'approved',
            'declined',
            'revoked',
        );

        $where  = array( '1 = 1' );
        $values = array();

        $status = sanitize_key( $args['status'] );

        if (
            '' !== $status &&
            in_array( $status, $allowed_statuses, true )
        ) {
            $where[]  = 'a.application_status = %s';
            $values[] = $status;
        }

        $search = sanitize_text_field( $args['search'] );

        if ( '' !== $search ) {

            $like = '%' . $wpdb->esc_like( $search ) . '%';

            $where[] = '(
                a.business_name LIKE %s
                OR u.display_name LIKE %s
                OR u.user_email LIKE %s
                OR a.application_data LIKE %s
            )';

            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
            $values[] = '%"full_name":%' . $wpdb->esc_like( $search ) . '%';

        }

        $where_sql = implode( ' AND ', $where );

        $table = self::get_table_name();
        $users = $wpdb->users;

        $page     = max( 1, absint( $args['page'] ) );
        $per_page = min( 100, max( 1, absint( $args['per_page'] ) ) );
        $offset   = ( $page - 1 ) * $per_page;

        $count_sql = "
            SELECT COUNT(*)
            FROM {$table} a
            LEFT JOIN {$users} u ON u.ID = a.customer_id
            WHERE {$where_sql}
        ";

        $total = (int) $wpdb->get_var(
            self::prepare_query( $count_sql, $values )
        );

        $items_sql = "
            SELECT a.*, u.display_name, u.user_email
            FROM {$table} a
            LEFT JOIN {$users} u ON u.ID = a.customer_id
            WHERE {$where_sql}
            ORDER BY
                CASE WHEN a.application_status = 'pending' THEN 0 ELSE 1 END,
                COALESCE(a.submitted_at, a.updated_at) DESC,
                a.id DESC
            LIMIT %d OFFSET %d
        ";

        $items_values   = $values;
        $items_values[] = $per_page;
        $items_values[] = $offset;

        $items = $wpdb->get_results(
            $wpdb->prepare( $items_sql, $items_values ),
            ARRAY_A
        );

        if ( ! is_array( $items ) ) {
            $items = array();
        }

        $items = array_map(
            array( __CLASS__, 'decode_application' ),
            $items
        );

        return array(
            'items'       => $items,
            'total'       => $total,
            'total_pages' => (int) ceil( $total / $per_page ),
            'page'        => $page,
        );

    }

    /**
     * Retrieve an application by ID for admin review.
     *
     * @param int $application_id Application ID.
     * @return array|null
     */
    public static function get_application_by_id( $application_id ) {

        global $wpdb;

        $application_id = absint( $application_id );

        if ( ! $application_id ) {
            return null;
        }

        $table = self::get_table_name();

        $application = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$table}
                WHERE id = %d
                LIMIT 1",
                $application_id
            ),
            ARRAY_A
        );

        return self::decode_application( $application );

    }

    /**
     * Update an application following an admin review.
     *
     * Valid transitions:
     * pending  -> approved
     * pending  -> declined
     * approved -> revoked
     * revoked  -> approved (administrator restoration)
     *
     * The application update, customer status update and audit
     * event are performed within a database transaction.
     *
     * @param int    $application_id Application ID.
     * @param string $new_status     New application status.
     * @param string $admin_notes    Admin review notes.
     * @param int    $reviewer_id    Reviewing admin user ID.
     * @return bool
     */
    public static function update_review(
        $application_id,
        $new_status,
        $admin_notes,
        $reviewer_id
    ) {

        global $wpdb;

        $application_id = absint( $application_id );
        $reviewer_id    = absint( $reviewer_id );
        $new_status     = sanitize_key( $new_status );
        $admin_notes    = sanitize_textarea_field( $admin_notes );

        $transitions = array(
            'approved' => array( 'pending', 'revoked' ),
            'declined' => array( 'pending' ),
            'revoked'  => array( 'approved' ),
        );

        $event_types = array(
            'approved' => 'application_approved',
            'declined' => 'application_declined',
            'revoked'  => 'application_revoked',
        );

        if (
            ! $application_id ||
            ! $reviewer_id ||
            ! get_userdata( $reviewer_id ) ||
            ! isset( $transitions[ $new_status ] )
        ) {
            return false;
        }

        $applications_table = self::get_table_name();
        $events_table       = self::get_events_table_name();

        $now = current_time( 'mysql' );

        /*
         * Start transaction.
         */
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return false;
        }

        /*
         * Lock and retrieve the application.
         */
        $application = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$applications_table}
                WHERE id = %d
                LIMIT 1
                FOR UPDATE",
                $application_id
            ),
            ARRAY_A
        );

        if ( ! is_array( $application ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        /*
         * Confirm that the requested transition is valid.
         */
        $expected_status = $application['application_status'];

        if ( ! in_array( $expected_status, $transitions[ $new_status ], true ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        $customer_id = absint( $application['customer_id'] );

        if ( ! $customer_id || ! get_userdata( $customer_id ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        /*
         * Update the application.
         */
        $updated = $wpdb->update(
            $applications_table,
            array(
                'application_status' => $new_status,
                'admin_notes'        => $admin_notes,
                'reviewed_by'        => $reviewer_id,
                'reviewed_at'        => $now,
                'updated_at'         => $now,
            ),
            array(
                'id'                 => $application_id,
                'application_status' => $expected_status,
            ),
            array(
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
            ),
            array(
                '%d',
                '%s',
            )
        );

        if ( 1 !== (int) $updated ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        /*
         * Record the review in the booking events table.
         */
        $event_data = wp_json_encode(
            array(
                'previous_status' => $expected_status,
                'new_status'      => $new_status,
                'admin_notes'     => $admin_notes,
            )
        );

        if ( false === $event_data ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        $event_inserted = $wpdb->insert(
            $events_table,
            array(
                'entity_type'        => 'application',
                'entity_id'          => $application_id,
                'event_type'         => (
                    'revoked' === $expected_status &&
                    'approved' === $new_status
                )
                    ? 'application_approval_restored'
                    : $event_types[ $new_status ],
                'event_description'  => sprintf(
                    'Application status changed from %s to %s.',
                    $expected_status,
                    $new_status
                ),
                'event_data'         => $event_data,
                'actor_user_id'      => $reviewer_id,
                'created_at'         => $now,
            ),
            array(
                '%s',
                '%d',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
            )
        );

        if ( false === $event_inserted ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        /*
         * Update the customer's rental account status.
         *
         * The user metadata update is performed before committing
         * so it participates in the transaction when the WordPress
         * usermeta table uses a transactional storage engine.
         */
        $previous_customer_status = get_user_meta(
            $customer_id,
            '_pt_erm_customer_status',
            true
        );

        if ( $previous_customer_status !== $new_status ) {

            $meta_updated = update_user_meta(
                $customer_id,
                '_pt_erm_customer_status',
                $new_status
            );

            if ( false === $meta_updated ) {

                $current_customer_status = get_user_meta(
                    $customer_id,
                    '_pt_erm_customer_status',
                    true
                );

                if ( $current_customer_status !== $new_status ) {
                    $wpdb->query( 'ROLLBACK' );
                    return false;
                }

            }

        }

        /*
         * Commit the transaction.
         */
        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        return true;

    }

}
