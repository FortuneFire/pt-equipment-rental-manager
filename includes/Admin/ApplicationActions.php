<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles secure application review actions and document downloads.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Actions {

    /**
     * Allowed transitions keyed by current status.
     *
     * @var array
     */
    private static $transitions = array(
        'pending'  => array( 'approved', 'declined' ),
        'approved' => array( 'revoked' ),
        'revoked'  => array( 'approved' ),
    );

    /**
     * Allowed private application document fields.
     *
     * @var array
     */
    private static $document_fields = array(
        'id_document',
        'proof_of_address',
        'business_document',
        'student_document',
    );

    /**
     * Register authenticated admin-post handlers.
     *
     * @return void
     */
    public static function init() {

        add_action(
            'admin_post_pt_erm_review_application',
            array( __CLASS__, 'review_application' )
        );
        add_action(
            'admin_post_pt_erm_download_application_document',
            array( __CLASS__, 'download_document' )
        );

    }

    /**
     * Validate and apply a review transition.
     *
     * @return void
     */
    public static function review_application() {

        self::require_capability();

        $application_id = self::get_posted_application_id();

        if ( ! $application_id ) {
            wp_die(
                esc_html__( 'A valid application ID is required.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 400 )
            );
        }

        check_admin_referer(
            'pt_erm_review_application_' . $application_id,
            'pt_erm_review_nonce'
        );

        $requested_status = isset( $_POST['new_status'] ) && is_scalar( $_POST['new_status'] )
            ? sanitize_key( wp_unslash( $_POST['new_status'] ) )
            : '';
        $application = PT_ERM_Application_Repository::get_application_by_id(
            $application_id
        );

        if ( ! is_array( $application ) ) {
            wp_die(
                esc_html__( 'The application could not be found.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $current_status = isset( $application['application_status'] )
            ? sanitize_key( $application['application_status'] )
            : '';

        if (
            ! isset( self::$transitions[ $current_status ] ) ||
            ! in_array( $requested_status, self::$transitions[ $current_status ], true )
        ) {
            self::redirect_after_review( $application_id, 'error' );
        }

        $admin_notes = isset( $_POST['admin_notes'] ) && is_scalar( $_POST['admin_notes'] )
            ? sanitize_textarea_field( wp_unslash( $_POST['admin_notes'] ) )
            : '';

        $updated = PT_ERM_Application_Repository::update_review(
            $application_id,
            $requested_status,
            $admin_notes,
            get_current_user_id()
        );

        self::redirect_after_review(
            $application_id,
            $updated ? 'updated' : 'error'
        );
    }

    /**
     * Stream an application document to an authorized administrator.
     *
     * @return void
     */
    public static function download_document() {

        self::require_capability();

        $application_id = self::get_get_application_id();
        $document_field = isset( $_GET['document'] ) && is_scalar( $_GET['document'] )
            ? sanitize_key( wp_unslash( $_GET['document'] ) )
            : '';
        $nonce = isset( $_GET['_wpnonce'] ) && is_scalar( $_GET['_wpnonce'] )
            ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
            : '';

        if (
            ! $application_id ||
            ! in_array( $document_field, self::$document_fields, true ) ||
            ! wp_verify_nonce(
                $nonce,
                'pt_erm_download_document_' . $application_id . '_' . $document_field
            )
        ) {
            wp_die(
                esc_html__( 'This document download request is invalid or has expired.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }

        $application = PT_ERM_Application_Repository::get_application_by_id(
            $application_id
        );

        if ( ! is_array( $application ) ) {
            wp_die(
                esc_html__( 'The application could not be found.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $data = isset( $application['application_data'] ) && is_array( $application['application_data'] )
            ? $application['application_data']
            : array();
        $document = isset( $data['documents'][ $document_field ] )
            && is_array( $data['documents'][ $document_field ] )
            ? $data['documents'][ $document_field ]
            : array();

        if ( empty( $document['path'] ) || ! is_string( $document['path'] ) ) {
            wp_die(
                esc_html__( 'The requested document is unavailable.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $file_path = PT_ERM_Application_Uploads::get_document_path(
            absint( $application['customer_id'] ),
            $application_id,
            $document['path']
        );

        if ( false === $file_path || ! is_readable( $file_path ) ) {
            wp_die(
                esc_html__( 'The requested document is unavailable.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $allowed_mime_types = array(
            'application/pdf',
            'image/jpeg',
            'image/png',
        );
        $mime_type = isset( $document['mime_type'] )
            && in_array( $document['mime_type'], $allowed_mime_types, true )
            ? $document['mime_type']
            : 'application/octet-stream';
        $filename = ! empty( $document['name'] ) && is_scalar( $document['name'] )
            ? sanitize_file_name( $document['name'] )
            : sanitize_file_name( basename( $document['path'] ) );

        if ( '' === $filename ) {
            $filename = 'application-document';
        }

        $file_handle = fopen( $file_path, 'rb' );

        if ( false === $file_handle ) {
            wp_die(
                esc_html__( 'The requested document is unavailable.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $file_stats = fstat( $file_handle );

        if ( false === $file_stats || ! isset( $file_stats['size'] ) ) {
            fclose( $file_handle );
            wp_die(
                esc_html__( 'The requested document is unavailable.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        while ( ob_get_level() ) {
            ob_end_clean();
        }

        nocache_headers();
        header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        header( 'Content-Type: ' . $mime_type );
        header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $filename ) . '"' );
        header( 'Content-Length: ' . (string) $file_stats['size'] );
        header( 'X-Content-Type-Options: nosniff' );

        fpassthru( $file_handle );
        fclose( $file_handle );
        exit;
    }

    /**
     * Ensure the caller is an authenticated administrator.
     *
     * @return void
     */
    private static function require_capability() {

        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            wp_die(
                esc_html__( 'You are not allowed to perform this action.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }
    }

    /**
     * Read and strictly validate an application ID from POST.
     *
     * @return int
     */
    private static function get_posted_application_id() {

        if ( ! isset( $_POST['application_id'] ) || ! is_scalar( $_POST['application_id'] ) ) {
            return 0;
        }

        $raw_id = (string) wp_unslash( $_POST['application_id'] );

        if ( ! preg_match( '/^[1-9][0-9]*$/', $raw_id ) ) {
            return 0;
        }

        return absint( $raw_id );
    }

    /**
     * Read and strictly validate an application ID from GET.
     *
     * @return int
     */
    private static function get_get_application_id() {

        if ( ! isset( $_GET['application_id'] ) || ! is_scalar( $_GET['application_id'] ) ) {
            return 0;
        }

        $raw_id = (string) wp_unslash( $_GET['application_id'] );

        if ( ! preg_match( '/^[1-9][0-9]*$/', $raw_id ) ) {
            return 0;
        }

        return absint( $raw_id );
    }

    /**
     * Return to the application details with a status notice.
     *
     * @param int    $application_id Application ID.
     * @param string $notice Notice key.
     * @return void
     */
    private static function redirect_after_review( $application_id, $notice ) {

        $url = add_query_arg(
            array(
                'page'           => PT_ERM_Admin_Menu::PAGE_SLUG,
                'application_id' => absint( $application_id ),
                'review_notice'  => sanitize_key( $notice ),
            ),
            admin_url( 'admin.php' )
        );

        wp_safe_redirect( $url );
        exit;
    }
}
