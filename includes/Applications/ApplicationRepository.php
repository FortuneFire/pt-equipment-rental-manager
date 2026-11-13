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
     * @return array|null
     */
    private static function decode_application( $application ) {

        if ( ! is_array( $application ) ) {
            return null;
        }

        $application['application_data'] = json_decode(
            $application['application_data'],
            true
        );

        if ( ! is_array( $application['application_data'] ) ) {
            $application['application_data'] = array();
        }

        return $application;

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

        if ( ! $customer_id || ! get_userdata( $customer_id ) ) {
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
                'customer_id'       => $customer_id,
                'application_status' => 'draft',
                'business_name'     => $business_name,
                'application_data'  => $encoded_data,
                'created_at'        => $now,
                'updated_at'        => $now,
                'last_saved_at'     => $now,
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
                'id'                => $application_id,
                'customer_id'       => $customer_id,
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

        // Database error.
        if ( false === $result ) {
            return false;
        }

        // One row was successfully updated.
        if ( 1 === (int) $result ) {
            return true;
        }

        // No changes were made. Confirm the draft still exists
        // and belongs to this customer.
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
                'id'                => $application_id,
                'customer_id'       => $customer_id,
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

        return 1 === (int) $result;

    }

}
