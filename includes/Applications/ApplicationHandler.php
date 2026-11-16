<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles customer application saving and submission.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Handler {

    /**
     * Register AJAX actions.
     */
    public static function init() {

        add_action(
            'wp_ajax_pt_erm_save_application',
            array( __CLASS__, 'save_application' )
        );

        add_action(
            'wp_ajax_pt_erm_submit_application',
            array( __CLASS__, 'submit_application' )
        );

    }

    /**
     * Verify the request and retrieve the authenticated customer.
     *
     * @return int|false Customer ID or false.
     */
    private static function verify_request() {

        if ( ! is_user_logged_in() ) {
            wp_send_json_error(
                array( 'message' => 'Please log in to continue.' ),
                401
            );
        }

        if (
            ! check_ajax_referer(
                'pt_erm_save_application',
                'pt_erm_application_nonce',
                false
            )
        ) {
            wp_send_json_error(
                array( 'message' => 'Your session has expired. Please refresh the page and try again.' ),
                403
            );
        }

        return get_current_user_id();

    }

    /**
     * Retrieve an existing draft or create one.
     *
     * @param int $customer_id  Customer ID.
     * @param int $application_id Application ID.
     * @param array $data       Application data.
     * @return array|WP_Error
     */
    private static function get_or_create_draft(
        $customer_id,
        $application_id,
        $data
    ) {

        if ( ! PT_ERM_Customer_Eligibility::can_submit_application( $customer_id ) ) {
            $eligibility = PT_ERM_Customer_Eligibility::get_status( $customer_id );

            return new WP_Error(
                'application_submission_unavailable',
                $eligibility['message']
            );
        }

        $application = null;

        if ( $application_id ) {

            $application = PT_ERM_Application_Repository::get_application(
                $application_id,
                $customer_id
            );

            if (
                ! $application ||
                'draft' !== $application['application_status']
            ) {
                return new WP_Error(
                    'invalid_application',
                    'This application cannot be edited.'
                );
            }

        } else {

            $application = PT_ERM_Application_Repository::get_latest_draft(
                $customer_id
            );

        }

        if ( $application ) {
            return $application;
        }

        $new_id = PT_ERM_Application_Repository::create_draft(
            $customer_id,
            $data
        );

        if ( ! $new_id ) {
            return new WP_Error(
                'draft_creation_failed',
                'We could not create your application. Please try again.'
            );
        }

        $application = PT_ERM_Application_Repository::get_application(
            $new_id,
            $customer_id
        );

        if ( ! $application ) {
            return new WP_Error(
                'draft_retrieval_failed',
                'We could not retrieve your application. Please try again.'
            );
        }

        return $application;

    }

    /**
     * Prepare and validate application data.
     *
     * The account email always comes from WordPress.
     *
     * @return array
     */
    private static function get_application_data() {

        $raw_data = ( $_POST );

        unset(
            $raw_data['action'],
            $raw_data['application_id'],
            $raw_data['pt_erm_application_nonce']
        );

        $data = PT_ERM_Application_Validation::sanitize(
            $raw_data
        );

        $user = wp_get_current_user();

        $data['email'] = sanitize_email( $user->user_email );

        return $data;

    }

    /**
     * Save an application draft.
     */
    public static function save_application() {

        $customer_id = self::verify_request();

        $application_id = isset( $_POST['application_id'] )
            ? absint( $_POST['application_id'] )
            : 0;

        $data = self::get_application_data();

        $validation = PT_ERM_Application_Validation::validate(
            $data,
            false
        );

        if ( is_wp_error( $validation ) ) {
            wp_send_json_error(
                array( 'message' => $validation->get_error_message() ),
                422
            );
        }

        $application = self::get_or_create_draft(
            $customer_id,
            $application_id,
            $data
        );

        if ( is_wp_error( $application ) ) {
            wp_send_json_error(
                array( 'message' => $application->get_error_message() ),
                400
            );
        }

        $application_id = absint( $application['id'] );

        $existing_documents = isset(
            $application['application_data']['documents']
        )
            ? $application['application_data']['documents']
            : array();

        $documents = PT_ERM_Application_Uploads::upload_documents(
            $customer_id,
            $application_id,
            $_FILES,
            $existing_documents
        );

        if ( is_wp_error( $documents ) ) {
            wp_send_json_error(
                array( 'message' => $documents->get_error_message() ),
                422
            );
        }

        $data['documents'] = $documents;

        $saved = PT_ERM_Application_Repository::update_draft(
            $application_id,
            $customer_id,
            $data
        );

        if ( ! $saved ) {
            wp_send_json_error(
                array( 'message' => 'Your application could not be saved. Please try again.' ),
                500
            );
        }

        wp_send_json_success(
            array(
                'message' => 'Your application draft has been saved.',
                'application_id' => $application_id,
            )
        );

    }

    /**
     * Submit a completed application.
     */
    public static function submit_application() {

        $customer_id = self::verify_request();

        if ( ! PT_ERM_Customer_Eligibility::can_submit_application( $customer_id ) ) {
            $eligibility = PT_ERM_Customer_Eligibility::get_status( $customer_id );

            wp_send_json_error(
                array( 'message' => $eligibility['message'] ),
                409
            );
        }

        $application_id = isset( $_POST['application_id'] )
            ? absint( $_POST['application_id'] )
            : 0;

        $data = self::get_application_data();

        $validation = PT_ERM_Application_Validation::validate(
            $data,
            true
        );

        if ( is_wp_error( $validation ) ) {
            wp_send_json_error(
                array( 'message' => $validation->get_error_message() ),
                422
            );
        }

        if ( ! $application_id ) {
            wp_send_json_error(
                array( 'message' => 'Please save your application before submitting it.' ),
                400
            );
        }

        $application = PT_ERM_Application_Repository::get_application(
            $application_id,
            $customer_id
        );

        if (
            ! $application ||
            'draft' !== $application['application_status']
        ) {
            wp_send_json_error(
                array( 'message' => 'This application cannot be submitted.' ),
                400
            );
        }

        $existing_documents = isset(
            $application['application_data']['documents']
        )
            ? $application['application_data']['documents']
            : array();

        $documents = PT_ERM_Application_Uploads::upload_documents(
            $customer_id,
            $application_id,
            $_FILES,
            $existing_documents
        );

        if ( is_wp_error( $documents ) ) {
            wp_send_json_error(
                array( 'message' => $documents->get_error_message() ),
                422
            );
        }

        $data['documents'] = $documents;

        $required_documents = PT_ERM_Application_Uploads::validate_required_documents(
            $data['applicant_type'],
            $documents
        );

        if ( is_wp_error( $required_documents ) ) {
            wp_send_json_error(
                array( 'message' => $required_documents->get_error_message() ),
                422
            );
        }

        /**
         * Confirm that every required document physically exists.
         */
        $required_fields = PT_ERM_Application_Uploads::get_required_document_fields(
            $data['applicant_type']
        );

        foreach ( $required_fields as $field ) {

            if (
                empty( $documents[ $field ]['path'] ) ||
                ! PT_ERM_Application_Uploads::get_document_path(
                    $customer_id,
                    $application_id,
                    $documents[ $field ]['path']
                )
            ) {
                wp_send_json_error(
                    array( 'message' => 'One or more required documents could not be found. Please upload them again.' ),
                    422
                );
            }
        }

        $submitted = PT_ERM_Application_Repository::submit_application(
            $application_id,
            $customer_id,
            $data
        );

        if ( ! $submitted ) {
            wp_send_json_error(
                array( 'message' => 'Your application could not be submitted. Another application may already be awaiting review.' ),
                409
            );
        }

        /**
         * Update the customer's account approval status.
         */
        update_user_meta(
            $customer_id,
            '_pt_erm_customer_status',
            'pending'
        );

        /**
         * Record the application submission event.
         */
        self::record_submission_event(
            $application_id,
            $customer_id
        );

        wp_send_json_success(
            array(
                'message' => 'Your application has been submitted successfully and is awaiting review.',
                'application_id' => $application_id,
                'application_status' => 'pending',
            )
        );

    }

    /**
     * Record an application submission event.
     *
     * @param int $application_id Application ID.
     * @param int $customer_id    Customer ID.
     * @return void
     */
    private static function record_submission_event(
        $application_id,
        $customer_id
    ) {

        global $wpdb;

        $table = $wpdb->prefix . 'pt_erm_booking_events';

        $wpdb->insert(
            $table,
            array(
                'entity_type' => 'application',
                'entity_id' => absint( $application_id ),
                'event_type' => 'application_submitted',
                'event_description' => 'Customer submitted a rental application.',
                'event_data' => wp_json_encode(
                    array(
                        'application_status' => 'pending',
                    )
                ),
                'actor_user_id' => absint( $customer_id ),
                'created_at' => current_time( 'mysql' ),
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

    }

}
