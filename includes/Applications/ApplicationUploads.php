<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles private customer application document uploads.
 *
 * Documents are stored outside the WordPress Media Library.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Uploads {

    /**
     * Maximum permitted file size: 5 MB.
     */
    const MAX_FILE_SIZE = 5242880;

    /**
     * Allowed document MIME types.
     *
     * @var array
     */
    private static $allowed_types = array(
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    );

    /**
     * Document fields matching ApplicationForm.php.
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
     * Get the private document storage directory.
     *
     * @return string
     */
    private static function get_storage_directory() {

        return trailingslashit( WP_CONTENT_DIR ) . 'pt-erm-private';
    }

    /**
     * Create and protect the private storage directory.
     *
     * @return true|WP_Error
     */
    private static function prepare_storage_directory() {

        $directory = self::get_storage_directory();

        if ( ! is_dir( $directory ) ) {

            if ( ! wp_mkdir_p( $directory ) ) {
                return new WP_Error(
                    'document_directory_error',
                    'The private document storage directory could not be created.'
                );
            }
        }

        /*
         * Apache access protection.
         *
         * Nginx installations must also deny direct web access
         * through their server configuration.
         */
        $htaccess_file = trailingslashit( $directory ) . '.htaccess';

        if ( ! file_exists( $htaccess_file ) ) {

            $htaccess_content  = "Options -Indexes\n";
            $htaccess_content .= "<IfModule mod_authz_core.c>\n";
            $htaccess_content .= "Require all denied\n";
            $htaccess_content .= "</IfModule>\n";
            $htaccess_content .= "<IfModule !mod_authz_core.c>\n";
            $htaccess_content .= "Order allow,deny\n";
            $htaccess_content .= "Deny from all\n";
            $htaccess_content .= "</IfModule>\n";

            if ( false === file_put_contents( $htaccess_file, $htaccess_content, LOCK_EX ) ) {
                return new WP_Error(
                    'document_protection_error',
                    'The private document directory could not be protected.'
                );
            }
        }

        /*
         * Add a fallback index file.
         */
        $index_file = trailingslashit( $directory ) . 'index.php';

        if ( ! file_exists( $index_file ) ) {

            if ( false === file_put_contents( $index_file, "<?php\n// Silence is golden.\n", LOCK_EX ) ) {
                return new WP_Error(
                    'document_index_error',
                    'The private document directory could not be secured.'
                );
            }
        }

        return true;
    }

    /**
     * Get required document fields for an applicant type.
     *
     * @param string $applicant_type Applicant type.
     * @return array
     */
    public static function get_required_document_fields( $applicant_type ) {

        $required = array(
            'id_document',
            'proof_of_address',
        );

        if ( 'business' === $applicant_type ) {
            $required[] = 'business_document';
        }

        if ( 'student' === $applicant_type ) {
            $required[] = 'student_document';
        }

        return $required;
    }

    /**
     * Get the supported application document fields.
     *
     * @return array
     */
    public static function get_document_fields() {

        return self::$document_fields;

    }

    /**
     * Process uploaded application documents.
     *
     * Existing documents are retained unless successfully replaced.
     *
     * @param int   $customer_id        WordPress customer ID.
     * @param int   $application_id     Application ID.
     * @param array $files              Uploaded files.
     * @param array $existing_documents Existing document metadata.
     * @return array|WP_Error
     */
    public static function upload_documents(
        $customer_id,
        $application_id,
        $files,
        $existing_documents = array()
    ) {

        $customer_id    = absint( $customer_id );
        $application_id = absint( $application_id );

        if ( ! $customer_id || ! $application_id ) {
            return new WP_Error(
                'invalid_document_owner',
                'The customer or application could not be identified.'
            );
        }

        if ( ! is_array( $files ) ) {
            return new WP_Error(
                'invalid_upload_data',
                'The uploaded document data is invalid.'
            );
        }

        if ( ! is_array( $existing_documents ) ) {
            $existing_documents = array();
        }

        $storage_ready = self::prepare_storage_directory();

        if ( is_wp_error( $storage_ready ) ) {
            return $storage_ready;
        }

        $application_directory = trailingslashit( self::get_storage_directory() )
            . $customer_id . '/'
            . $application_id;

        if ( ! is_dir( $application_directory ) ) {

            if ( ! wp_mkdir_p( $application_directory ) ) {
                return new WP_Error(
                    'application_directory_error',
                    'The application document directory could not be created.'
                );
            }
        }

        $documents        = $existing_documents;
        $uploaded_paths   = array();
        $replaced_paths   = array();

        foreach ( self::$document_fields as $field ) {

            if ( ! isset( $files[ $field ] ) ) {
                continue;
            }

            $file = $files[ $field ];

            if ( ! is_array( $file ) || ! isset( $file['error'] ) ) {

                self::delete_uploaded_files( $uploaded_paths );

                return new WP_Error(
                    'invalid_document_upload',
                    'One of the uploaded documents is invalid.'
                );
            }

            $upload_error = (int) $file['error'];

            /*
             * No new file selected.
             * Keep the previously uploaded document.
             */
            if ( UPLOAD_ERR_NO_FILE === $upload_error ) {
                continue;
            }

            if ( UPLOAD_ERR_OK !== $upload_error ) {

                self::delete_uploaded_files( $uploaded_paths );

                return new WP_Error(
                    'document_upload_error',
                    self::get_upload_error_message( $upload_error )
                );
            }

            $validation = self::validate_file( $file );

            if ( is_wp_error( $validation ) ) {

                self::delete_uploaded_files( $uploaded_paths );

                return $validation;
            }

            $original_name = sanitize_file_name( $file['name'] );
            $extension     = strtolower(
                pathinfo( $original_name, PATHINFO_EXTENSION )
            );

            $new_filename = wp_generate_password( 32, false, false )
                . '.' . $extension;

            $destination = trailingslashit( $application_directory )
                . $new_filename;

            if ( ! move_uploaded_file( $file['tmp_name'], $destination ) ) {

                self::delete_uploaded_files( $uploaded_paths );

                return new WP_Error(
                    'document_move_error',
                    'A document could not be saved. Please try again.'
                );
            }

            @chmod( $destination, 0640 );

            $relative_path = $customer_id . '/'
                . $application_id . '/'
                . $new_filename;

            /*
             * Record the previous document for deletion after
             * all new uploads have been processed successfully.
             */
            if (
                isset( $documents[ $field ]['path'] ) &&
                is_string( $documents[ $field ]['path'] )
            ) {
                $replaced_paths[] = $documents[ $field ]['path'];
            }

            $documents[ $field ] = array(
                'name'        => $original_name,
                'path'        => $relative_path,
                'mime_type'   => $validation['mime_type'],
                'size'        => (int) $file['size'],
                'uploaded_at' => current_time( 'mysql', true ),
            );

            $uploaded_paths[] = $destination;
        }

        /*
         * All new uploads succeeded.
         * It is now safe to remove replaced documents.
         */
        foreach ( $replaced_paths as $old_path ) {

            self::delete_document(
                $customer_id,
                $application_id,
                $old_path
            );
        }

        return $documents;
    }

    /**
     * Validate an uploaded file.
     *
     * @param array $file Uploaded file.
     * @return array|WP_Error
     */
    private static function validate_file( $file ) {

        if (
            empty( $file['tmp_name'] ) ||
            ! is_uploaded_file( $file['tmp_name'] )
        ) {
            return new WP_Error(
                'invalid_uploaded_file',
                'The uploaded document could not be verified.'
            );
        }

        if (
            ! isset( $file['size'] ) ||
            (int) $file['size'] <= 0
        ) {
            return new WP_Error(
                'empty_document',
                'The uploaded document is empty.'
            );
        }

        if ( (int) $file['size'] > self::MAX_FILE_SIZE ) {
            return new WP_Error(
                'document_too_large',
                'Each document must be 5 MB or smaller.'
            );
        }

        $filename = sanitize_file_name( $file['name'] );

        $extension = strtolower(
            pathinfo( $filename, PATHINFO_EXTENSION )
        );

        if ( ! isset( self::$allowed_types[ $extension ] ) ) {
            return new WP_Error(
                'unsupported_document_type',
                'Only PDF, JPG and PNG documents are accepted.'
            );
        }

        /*
         * Check extension and MIME type.
         */
        $file_info = wp_check_filetype_and_ext(
            $file['tmp_name'],
            $filename
        );

        if (
            empty( $file_info['ext'] ) ||
            empty( $file_info['type'] ) ||
            strtolower( $file_info['ext'] ) !== $extension ||
            self::$allowed_types[ $extension ] !== $file_info['type']
        ) {
            return new WP_Error(
                'document_type_mismatch',
                'The document file type could not be verified.'
            );
        }

        /*
         * Check actual file content when PHP Fileinfo is available.
         */
        if ( function_exists( 'finfo_open' ) ) {

            $finfo = finfo_open( FILEINFO_MIME_TYPE );

            if ( $finfo ) {

                $actual_mime = finfo_file(
                    $finfo,
                    $file['tmp_name']
                );

                finfo_close( $finfo );

                if ( self::$allowed_types[ $extension ] !== $actual_mime ) {
                    return new WP_Error(
                        'document_content_mismatch',
                        'The document content does not match its file extension.'
                    );
                }
            }
        }

        return array(
            'mime_type' => self::$allowed_types[ $extension ],
        );
    }

    /**
     * Validate required application documents.
     *
     * @param string $applicant_type Applicant type.
     * @param array  $documents      Saved document metadata.
     * @return true|WP_Error
     */
    public static function validate_required_documents( $applicant_type, $documents ) {

        $allowed_applicant_types = array(
            'individual',
            'business',
            'freelancer',
            'student',
        );

        if ( ! in_array( $applicant_type, $allowed_applicant_types, true ) ) {
            return new WP_Error(
                'invalid_document_applicant_type',
                'The applicant type is invalid.'
            );
        }

        if ( ! is_array( $documents ) ) {
            $documents = array();
        }

        $required_fields = self::get_required_document_fields(
            $applicant_type
        );

        foreach ( $required_fields as $field ) {

            if (
                empty( $documents[ $field ]['path'] ) ||
                ! is_string( $documents[ $field ]['path'] )
            ) {
                return new WP_Error(
                    'missing_' . $field,
                    self::get_document_label( $field ) . ' is required.'
                );
            }
        }

        return true;
    }

    /**
     * Get a readable document label.
     *
     * @param string $field Document field.
     * @return string
     */
    public static function get_document_label( $field ) {

        $labels = array(
            'id_document'       => __( 'Identity document', 'pt-equipment-rental-manager' ),
            'proof_of_address'  => __( 'Proof of address', 'pt-equipment-rental-manager' ),
            'business_document' => __( 'Business registration document', 'pt-equipment-rental-manager' ),
            'student_document'  => __( 'Student registration document', 'pt-equipment-rental-manager' ),
        );

        return isset( $labels[ $field ] )
            ? $labels[ $field ]
            : 'The required document';
    }

    /**
     * Get the safe absolute path of an application document.
     *
     * @param int    $customer_id    Customer ID.
     * @param int    $application_id Application ID.
     * @param string $relative_path  Saved relative path.
     * @return string|false
     */
    public static function get_document_path(
        $customer_id,
        $application_id,
        $relative_path
    ) {

        $customer_id    = absint( $customer_id );
        $application_id = absint( $application_id );

        if (
            ! $customer_id ||
            ! $application_id ||
            ! is_string( $relative_path )
        ) {
            return false;
        }

        $expected_prefix = $customer_id . '/'
            . $application_id . '/';

        if ( 0 !== strpos( $relative_path, $expected_prefix ) ) {
            return false;
        }

        /*
         * Only one filename is permitted after the expected prefix.
         * Directory traversal and nested paths are rejected.
         */
        $filename = substr(
            $relative_path,
            strlen( $expected_prefix )
        );

        if (
            '' === $filename ||
            $filename !== basename( $filename ) ||
            false !== strpos( $filename, '/' ) ||
            false !== strpos( $filename, '\\' )
        ) {
            return false;
        }

        $base_directory = realpath(
            self::get_storage_directory()
        );

        if ( false === $base_directory ) {
            return false;
        }

        $expected_directory = realpath(
            trailingslashit( $base_directory )
            . $customer_id . '/'
            . $application_id
        );

        if ( false === $expected_directory ) {
            return false;
        }

        $file_path = realpath(
            trailingslashit( $expected_directory ) . $filename
        );

        if ( false === $file_path || ! is_file( $file_path ) ) {
            return false;
        }

        /*
         * Ensure the resolved file is directly inside
         * the expected application directory.
         */
        if ( dirname( $file_path ) !== $expected_directory ) {
            return false;
        }

        return $file_path;
    }

    /**
     * Stream an owned application document as a private attachment.
     *
     * @param int   $customer_id    Customer user ID.
     * @param int   $application_id Application ID.
     * @param array $document       Document metadata.
     * @return WP_Error|void
     */
    public static function stream_document( $customer_id, $application_id, $document ) {

        if (
            ! is_array( $document ) ||
            empty( $document['path'] ) ||
            ! is_string( $document['path'] )
        ) {
            return new WP_Error(
                'application_document_unavailable',
                __( 'The requested document is unavailable.', 'pt-equipment-rental-manager' )
            );
        }

        $file_path = self::get_document_path(
            $customer_id,
            $application_id,
            $document['path']
        );

        if ( false === $file_path || ! is_readable( $file_path ) ) {
            return new WP_Error(
                'application_document_unavailable',
                __( 'The requested document is unavailable.', 'pt-equipment-rental-manager' )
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
            return new WP_Error(
                'application_document_unavailable',
                __( 'The requested document is unavailable.', 'pt-equipment-rental-manager' )
            );
        }

        $file_stats = fstat( $file_handle );

        if ( false === $file_stats || ! isset( $file_stats['size'] ) ) {
            fclose( $file_handle );
            return new WP_Error(
                'application_document_unavailable',
                __( 'The requested document is unavailable.', 'pt-equipment-rental-manager' )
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
     * Delete an owned application document.
     *
     * @param int    $customer_id    Customer ID.
     * @param int    $application_id Application ID.
     * @param string $relative_path  Saved relative path.
     * @return bool
     */
    public static function delete_document(
        $customer_id,
        $application_id,
        $relative_path
    ) {

        $path = self::get_document_path(
            $customer_id,
            $application_id,
            $relative_path
        );

        if ( false === $path ) {
            return false;
        }

        return unlink( $path );
    }

    /**
     * Delete files uploaded during a failed operation.
     *
     * @param array $paths Absolute paths created by this class.
     * @return void
     */
    private static function delete_uploaded_files( $paths ) {

        foreach ( $paths as $path ) {

            if (
                is_string( $path ) &&
                is_file( $path )
            ) {
                unlink( $path );
            }
        }
    }

    /**
     * Convert PHP upload errors into readable messages.
     *
     * @param int $error Upload error code.
     * @return string
     */
    private static function get_upload_error_message( $error ) {

        switch ( $error ) {

            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'The uploaded document exceeds the permitted file size.';

            case UPLOAD_ERR_PARTIAL:
                return 'The document was only partially uploaded. Please try again.';

            case UPLOAD_ERR_NO_TMP_DIR:
                return 'The server is missing a temporary upload directory.';

            case UPLOAD_ERR_CANT_WRITE:
                return 'The server could not save the uploaded document.';

            case UPLOAD_ERR_EXTENSION:
                return 'The server prevented this document from being uploaded.';

            default:
                return 'A document upload failed. Please try again.';
        }
    }
}
