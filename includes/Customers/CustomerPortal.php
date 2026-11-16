<?php
/**
 * Handles the customer-facing rental portal.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_Customer_Portal {

    /**
     * Custom WooCommerce account endpoint.
     */
    const APPLICATION_ENDPOINT = 'rental-account-application';

    /**
     * Register portal functionality.
     */
    public static function init() {

        // Register custom account endpoints.
        add_action(
            'init',
            array( __CLASS__, 'register_endpoints' ),
            5
        );

        // Customise customer account navigation.
        add_filter(
            'woocommerce_account_menu_items',
            array( __CLASS__, 'customise_navigation' ),
            20
        );

        // Render the rental account application.
        add_action(
            'woocommerce_account_' . self::APPLICATION_ENDPOINT . '_endpoint',
            array( __CLASS__, 'render_application_endpoint' )
        );

        // Add private application documents after WooCommerce downloads.
        add_action(
            'woocommerce_after_account_downloads',
            array( __CLASS__, 'render_customer_documents' ),
            20,
            1
        );

        add_action(
            'admin_post_pt_erm_download_customer_document',
            array( __CLASS__, 'download_customer_document' )
        );
        add_action(
            'admin_post_nopriv_pt_erm_download_customer_document',
            array( __CLASS__, 'download_customer_document' )
        );

        // Load customer portal assets.
        add_action(
            'wp_enqueue_scripts',
            array( __CLASS__, 'enqueue_assets' )
        );

        // Load the custom dashboard template.
        add_filter(
            'woocommerce_locate_template',
            array( __CLASS__, 'locate_dashboard_template' ),
            10,
            4
        );

    }

    /**
     * Register custom WooCommerce account endpoints.
     */
    public static function register_endpoints() {

        add_rewrite_endpoint(
            self::APPLICATION_ENDPOINT,
            EP_ROOT | EP_PAGES
        );

    }

    /**
     * Customise WooCommerce account navigation.
     *
     * @param array $items Existing navigation items.
     * @return array
     */
    public static function customise_navigation( $items ) {

        $navigation = array(
            'dashboard' => __(
                'Overview',
                'pt-equipment-rental-manager'
            ),

            'orders' => __(
                'My Rentals',
                'pt-equipment-rental-manager'
            ),

            'downloads' => __(
                'Documents',
                'pt-equipment-rental-manager'
            ),

            self::APPLICATION_ENDPOINT => __(
                'Rental Account Application',
                'pt-equipment-rental-manager'
            ),

            'edit-address' => __(
                'My Details',
                'pt-equipment-rental-manager'
            ),

            'edit-account' => __(
                'Account & Security',
                'pt-equipment-rental-manager'
            ),
        );

        // Preserve additional navigation items added by other extensions.
        foreach ( $items as $key => $label ) {

            if (
                ! array_key_exists( $key, $navigation )
                && 'customer-logout' !== $key
            ) {
                $navigation[ $key ] = $label;
            }

        }

        // Keep Sign Out as the final navigation item.
        $navigation['customer-logout'] = __(
            'Sign Out',
            'pt-equipment-rental-manager'
        );

        return $navigation;

    }

    /**
     * Render the rental account application endpoint.
     */
    public static function render_application_endpoint() {

        $customer_id = absint( get_current_user_id() );
        $eligibility = PT_ERM_Customer_Eligibility::get_status( $customer_id );
        $eligibility = is_array( $eligibility ) ? $eligibility : array();
        $application = isset( $eligibility['application'] ) && is_array( $eligibility['application'] )
            ? $eligibility['application']
            : null;
        $status_key = 'unavailable';

        if ( isset( $application['application_status'] ) && is_string( $application['application_status'] ) ) {
            $status_key = sanitize_key( $application['application_status'] );
        } elseif ( isset( $eligibility['status'] ) && is_string( $eligibility['status'] ) ) {
            $status_key = sanitize_key( $eligibility['status'] );
        }
        $status_labels = array(
            'not_applied' => __( 'Not submitted', 'pt-equipment-rental-manager' ),
            'draft'       => __( 'Draft', 'pt-equipment-rental-manager' ),
            'pending'     => __( 'Pending review', 'pt-equipment-rental-manager' ),
            'approved'    => __( 'Approved', 'pt-equipment-rental-manager' ),
            'declined'    => __( 'Declined', 'pt-equipment-rental-manager' ),
            'revoked'     => __( 'Revoked', 'pt-equipment-rental-manager' ),
            'unavailable' => __( 'Unavailable', 'pt-equipment-rental-manager' ),
        );
        $status_label = isset( $status_labels[ $status_key ] )
            ? $status_labels[ $status_key ]
            : $status_labels['unavailable'];
        $message = isset( $eligibility['message'] ) && is_string( $eligibility['message'] )
            ? $eligibility['message']
            : __( 'Your rental application status could not be loaded.', 'pt-equipment-rental-manager' );
        ?>
        <section class="woocommerce-info pt-erm-application-status" role="status">
            <p>
                <strong><?php esc_html_e( 'Rental account status:', 'pt-equipment-rental-manager' ); ?></strong>
                <?php echo esc_html( $status_label ); ?>
            </p>
            <p><?php echo esc_html( $message ); ?></p>
        </section>
        <?php

        if ( is_array( $application ) && ! empty( $application['submitted_at'] ) ) {
            self::render_customer_application_summary( $application );
        }

        if ( ! empty( $eligibility['can_submit_application'] ) ) {
            if ( shortcode_exists( 'pt_erm_application_form' ) ) {
                echo do_shortcode( '[pt_erm_application_form]' );
                return;
            }

            echo '<p class="woocommerce-error" role="alert">';
            esc_html_e(
                'The rental application form is currently unavailable.',
                'pt-equipment-rental-manager'
            );
            echo '</p>';
            return;
        }

        $documents_url = wc_get_account_endpoint_url( 'downloads' );
        ?>
        <p>
            <a href="<?php echo esc_url( $documents_url ); ?>">
                <?php esc_html_e( 'View your documents', 'pt-equipment-rental-manager' ); ?>
            </a>
        </p>
        <?php

    }

    /**
     * Render submitted application data without exposing review metadata.
     *
     * @param array $application Customer-owned application record.
     * @return void
     */
    private static function render_customer_application_summary( $application ) {

        $data = isset( $application['application_data'] ) && is_array( $application['application_data'] )
            ? $application['application_data']
            : array();
        $field_labels = array(
            'applicant_type'              => __( 'Applicant type', 'pt-equipment-rental-manager' ),
            'full_name'                   => __( 'Full legal name', 'pt-equipment-rental-manager' ),
            'email'                       => __( 'Application email', 'pt-equipment-rental-manager' ),
            'phone'                       => __( 'Phone', 'pt-equipment-rental-manager' ),
            'id_number'                   => __( 'ID / passport number', 'pt-equipment-rental-manager' ),
            'residential_address'         => __( 'Residential address', 'pt-equipment-rental-manager' ),
            'city'                        => __( 'City / town', 'pt-equipment-rental-manager' ),
            'postcode'                    => __( 'Postal code', 'pt-equipment-rental-manager' ),
            'address_ownership'           => __( 'Address ownership', 'pt-equipment-rental-manager' ),
            'business_name'               => __( 'Business name', 'pt-equipment-rental-manager' ),
            'business_registration_number' => __( 'Business registration number', 'pt-equipment-rental-manager' ),
            'business_address'            => __( 'Business address', 'pt-equipment-rental-manager' ),
            'business_position'           => __( 'Business position', 'pt-equipment-rental-manager' ),
            'business_nature'             => __( 'Nature of business', 'pt-equipment-rental-manager' ),
            'profession'                  => __( 'Profession / occupation', 'pt-equipment-rental-manager' ),
            'specialisation'              => __( 'Specialisation', 'pt-equipment-rental-manager' ),
            'years_experience'            => __( 'Years of experience', 'pt-equipment-rental-manager' ),
            'portfolio_url'               => __( 'Portfolio URL', 'pt-equipment-rental-manager' ),
            'institution'                 => __( 'Institution', 'pt-equipment-rental-manager' ),
            'course'                      => __( 'Course / programme', 'pt-equipment-rental-manager' ),
            'student_number'              => __( 'Student number', 'pt-equipment-rental-manager' ),
            'alternative_contact_name'    => __( 'Alternative contact name', 'pt-equipment-rental-manager' ),
            'alternative_contact_phone'   => __( 'Alternative contact phone', 'pt-equipment-rental-manager' ),
            'alternative_contact_email'   => __( 'Alternative contact email', 'pt-equipment-rental-manager' ),
            'declaration_accuracy'        => __( 'Accuracy declaration', 'pt-equipment-rental-manager' ),
            'declaration_terms'            => __( 'Rental terms accepted', 'pt-equipment-rental-manager' ),
            'declaration_privacy'          => __( 'Privacy notice acknowledged', 'pt-equipment-rental-manager' ),
        );
        $applicant_types = array(
            'individual' => __( 'Private Individual', 'pt-equipment-rental-manager' ),
            'business'   => __( 'Registered Business', 'pt-equipment-rental-manager' ),
            'freelancer' => __( 'Freelancer / Professional', 'pt-equipment-rental-manager' ),
            'student'    => __( 'Student', 'pt-equipment-rental-manager' ),
        );
        ?>
        <section class="pt-erm-application-submission" aria-labelledby="pt-erm-application-submission-heading">
            <h2 id="pt-erm-application-submission-heading">
                <?php
                printf(
                    esc_html__( 'Submitted application #%d', 'pt-equipment-rental-manager' ),
                    absint( $application['id'] )
                );
                ?>
            </h2>
            <p>
                <strong><?php esc_html_e( 'Submitted:', 'pt-equipment-rental-manager' ); ?></strong>
                <?php echo esc_html( $application['submitted_at'] ); ?>
            </p>
            <?php if ( empty( $data ) ) : ?>
                <p><?php esc_html_e( 'No application details are available for this submission.', 'pt-equipment-rental-manager' ); ?></p>
            <?php else : ?>
                <dl>
                    <?php foreach ( $field_labels as $field => $label ) : ?>
                        <?php
                        if (
                            ! array_key_exists( $field, $data ) ||
                            ! is_scalar( $data[ $field ] ) ||
                            '' === (string) $data[ $field ]
                        ) {
                            continue;
                        }

                        $value = (string) $data[ $field ];

                        if ( 'applicant_type' === $field && isset( $applicant_types[ $value ] ) ) {
                            $value = $applicant_types[ $value ];
                        } elseif ( 0 === strpos( $field, 'declaration_' ) ) {
                            $value = '1' === $value
                                ? __( 'Yes', 'pt-equipment-rental-manager' )
                                : __( 'No', 'pt-equipment-rental-manager' );
                        }
                        ?>
                        <div>
                            <dt><?php echo esc_html( $label ); ?></dt>
                            <dd><?php echo nl2br( esc_html( $value ) ); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>
        </section>
        <?php

    }

    /**
     * Retrieve application documents for the authenticated customer.
     *
     * @param int $customer_id Customer user ID.
     * @return array|WP_Error
     */
    public static function get_customer_documents( $customer_id ) {

        $customer_id  = absint( $customer_id );

        if (
            ! $customer_id ||
            ! is_user_logged_in() ||
            $customer_id !== absint( get_current_user_id() )
        ) {
            return new WP_Error(
                'unauthorized_customer_documents',
                __( 'Customer documents could not be retrieved.', 'pt-equipment-rental-manager' )
            );
        }

        $applications = PT_ERM_Application_Repository::get_customer_applications( $customer_id );

        if ( is_wp_error( $applications ) ) {
            return $applications;
        }

        $documents = array();

        foreach ( $applications as $application ) {
            $application_id = isset( $application['id'] )
                ? absint( $application['id'] )
                : 0;
            $application_data = isset( $application['application_data'] ) && is_array( $application['application_data'] )
                ? $application['application_data']
                : array();
            $application_documents = isset( $application_data['documents'] ) && is_array( $application_data['documents'] )
                ? $application_data['documents']
                : array();

            if ( ! $application_id ) {
                continue;
            }

            foreach ( PT_ERM_Application_Uploads::get_document_fields() as $field ) {
                if (
                    ! isset( $application_documents[ $field ] ) ||
                    ! is_array( $application_documents[ $field ] ) ||
                    empty( $application_documents[ $field ]['path'] ) ||
                    ! is_string( $application_documents[ $field ]['path'] )
                ) {
                    continue;
                }

                $document = $application_documents[ $field ];
                $path     = PT_ERM_Application_Uploads::get_document_path(
                    $customer_id,
                    $application_id,
                    $document['path']
                );
                $name = ! empty( $document['name'] ) && is_scalar( $document['name'] )
                    ? sanitize_file_name( $document['name'] )
                    : sanitize_file_name( basename( $document['path'] ) );

                if ( '' === $name ) {
                    $name = __( 'Application document', 'pt-equipment-rental-manager' );
                }

                $available    = false !== $path && is_readable( $path );
                $download_url = '';

                if ( $available ) {
                    $download_url = add_query_arg(
                        array(
                            'action'         => 'pt_erm_download_customer_document',
                            'application_id' => $application_id,
                            'document'       => $field,
                        ),
                        admin_url( 'admin-post.php' )
                    );
                    $download_url = wp_nonce_url(
                        $download_url,
                        'pt_erm_customer_download_document_' . $application_id . '_' . $field
                    );
                }

                $documents[] = array(
                    'application_id'    => $application_id,
                    'application_status' => isset( $application['application_status'] )
                        ? sanitize_key( $application['application_status'] )
                        : 'unavailable',
                    'label'              => PT_ERM_Application_Uploads::get_document_label( $field ),
                    'name'               => $name,
                    'available'          => $available,
                    'download_url'       => $download_url,
                );
            }
        }

        return $documents;

    }

    /**
     * Render application documents in the WooCommerce Downloads endpoint.
     *
     * @return void
     */
    public static function render_customer_documents( $has_downloads = false ) {

        if ( ! is_user_logged_in() ) {
            return;
        }

        $documents = self::get_customer_documents( get_current_user_id() );
        $description = $has_downloads
            ? __( 'These are documents you uploaded with your rental applications. WooCommerce product downloads are listed above.', 'pt-equipment-rental-manager' )
            : __( 'These are documents you uploaded with your rental applications.', 'pt-equipment-rental-manager' );
        ?>
        <section class="pt-erm-customer-documents" aria-labelledby="pt-erm-customer-documents-heading">
            <h2 id="pt-erm-customer-documents-heading">
                <?php esc_html_e( 'Rental application documents', 'pt-equipment-rental-manager' ); ?>
            </h2>
            <p>
                <?php echo esc_html( $description ); ?>
            </p>
            <?php if ( is_wp_error( $documents ) ) : ?>
                <p class="woocommerce-error" role="alert">
                    <?php echo esc_html( $documents->get_error_message() ); ?>
                </p>
            <?php elseif ( empty( $documents ) ) : ?>
                <p class="woocommerce-info">
                    <?php esc_html_e( 'No rental application documents are available yet.', 'pt-equipment-rental-manager' ); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url( wc_get_account_endpoint_url( self::APPLICATION_ENDPOINT ) ); ?>">
                        <?php esc_html_e( 'Open your rental application', 'pt-equipment-rental-manager' ); ?>
                    </a>
                </p>
            <?php else : ?>
                <?php
                $application_statuses = array(
                    'draft'    => __( 'Draft', 'pt-equipment-rental-manager' ),
                    'pending'  => __( 'Pending review', 'pt-equipment-rental-manager' ),
                    'approved' => __( 'Approved', 'pt-equipment-rental-manager' ),
                    'declined' => __( 'Declined', 'pt-equipment-rental-manager' ),
                    'revoked'  => __( 'Revoked', 'pt-equipment-rental-manager' ),
                );
                ?>
                <table class="woocommerce-table shop_table shop_table_responsive">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Application', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Document', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Application status', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Action', 'pt-equipment-rental-manager' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $documents as $document ) : ?>
                            <?php
                            $application_status = isset( $application_statuses[ $document['application_status'] ] )
                                ? $application_statuses[ $document['application_status'] ]
                                : __( 'Status unavailable', 'pt-equipment-rental-manager' );
                            ?>
                            <tr>
                                <td data-title="<?php esc_attr_e( 'Application', 'pt-equipment-rental-manager' ); ?>">
                                    <?php
                                    printf(
                                        /* translators: %d: application ID */
                                        esc_html__( 'Application #%d', 'pt-equipment-rental-manager' ),
                                        absint( $document['application_id'] )
                                    );
                                    ?>
                                </td>
                                <td data-title="<?php esc_attr_e( 'Document', 'pt-equipment-rental-manager' ); ?>">
                                    <strong><?php echo esc_html( $document['label'] ); ?></strong>
                                    <br>
                                    <span><?php echo esc_html( $document['name'] ); ?></span>
                                </td>
                                <td data-title="<?php esc_attr_e( 'Application status', 'pt-equipment-rental-manager' ); ?>">
                                    <?php echo esc_html( $application_status ); ?>
                                </td>
                                <td data-title="<?php esc_attr_e( 'Action', 'pt-equipment-rental-manager' ); ?>">
                                    <?php if ( $document['available'] ) : ?>
                                        <a href="<?php echo esc_url( $document['download_url'] ); ?>">
                                            <?php esc_html_e( 'Download', 'pt-equipment-rental-manager' ); ?>
                                        </a>
                                    <?php else : ?>
                                        <span class="description">
                                            <?php esc_html_e( 'File unavailable', 'pt-equipment-rental-manager' ); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php

    }

    /**
     * Download a document only when it belongs to the authenticated customer.
     *
     * @return void
     */
    public static function download_customer_document() {

        $customer_id = absint( get_current_user_id() );
        $application_id = isset( $_GET['application_id'] ) && is_scalar( $_GET['application_id'] )
            ? absint( wp_unslash( $_GET['application_id'] ) )
            : 0;
        $document_field = isset( $_GET['document'] ) && is_scalar( $_GET['document'] )
            ? sanitize_key( wp_unslash( $_GET['document'] ) )
            : '';
        $nonce = isset( $_GET['_wpnonce'] ) && is_scalar( $_GET['_wpnonce'] )
            ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
            : '';

        if (
            ! $customer_id ||
            ! $application_id ||
            ! in_array( $document_field, PT_ERM_Application_Uploads::get_document_fields(), true ) ||
            ! wp_verify_nonce(
                $nonce,
                'pt_erm_customer_download_document_' . $application_id . '_' . $document_field
            )
        ) {
            wp_die(
                esc_html__( 'This document download request is invalid or has expired.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }

        $application = PT_ERM_Application_Repository::get_application(
            $application_id,
            $customer_id
        );

        if ( ! is_array( $application ) ) {
            wp_die(
                esc_html__( 'The requested document is unavailable.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $application_data = isset( $application['application_data'] ) && is_array( $application['application_data'] )
            ? $application['application_data']
            : array();
        $application_documents = isset( $application_data['documents'] ) && is_array( $application_data['documents'] )
            ? $application_data['documents']
            : array();
        $document = isset( $application_documents[ $document_field ] ) && is_array( $application_documents[ $document_field ] )
            ? $application_documents[ $document_field ]
            : array();
        $streamed = PT_ERM_Application_Uploads::stream_document(
            $customer_id,
            $application_id,
            $document
        );

        if ( is_wp_error( $streamed ) ) {
            wp_die(
                esc_html( $streamed->get_error_message() ),
                '',
                array( 'response' => 404 )
            );
        }

    }

    /**
     * Load the plugin's custom customer dashboard template.
     *
     * @param string $template      Located template.
     * @param string $template_name Template name.
     * @param string $template_path Template path.
     * @param string $default_path  Default template path.
     * @return string
     */
    public static function locate_dashboard_template(
        $template,
        $template_name,
        $template_path,
        $default_path
    ) {

        // Only override the WooCommerce account dashboard.
        if ( 'myaccount/dashboard.php' !== $template_name ) {
            return $template;
        }

        $plugin_template = PT_ERM_PATH . 'templates/myaccount/dashboard.php';

        if ( file_exists( $plugin_template ) ) {
            return $plugin_template;
        }

        return $template;

    }

    /**
     * Load customer portal styles and scripts.
     */
    public static function enqueue_assets() {

        // Only load assets on the WooCommerce My Account page.
        if (
            ! function_exists( 'is_account_page' )
            || ! is_account_page()
        ) {
            return;
        }

        // Asset paths.
        $portal_css_path = PT_ERM_PATH . 'assets/css/customer-portal.css';
        $dashboard_css_path = PT_ERM_PATH . 'assets/css/customer-dashboard.css';
        $js_path = PT_ERM_PATH . 'assets/js/customer-portal.js';

        // Generate file-based versions to prevent stale browser caches.
        $portal_css_version = file_exists( $portal_css_path )
            ? filemtime( $portal_css_path )
            : PT_ERM_VERSION;

        $dashboard_css_version = file_exists( $dashboard_css_path )
            ? filemtime( $dashboard_css_path )
            : PT_ERM_VERSION;

        $js_version = file_exists( $js_path )
            ? filemtime( $js_path )
            : PT_ERM_VERSION;

        // Customer portal stylesheet.
        wp_enqueue_style(
            'pt-erm-customer-portal',
            PT_ERM_URL . 'assets/css/customer-portal.css',
            array(),
            $portal_css_version
        );

        // Customer dashboard stylesheet.
        wp_enqueue_style(
            'pt-erm-customer-dashboard',
            PT_ERM_URL . 'assets/css/customer-dashboard.css',
            array( 'pt-erm-customer-portal' ),
            $dashboard_css_version
        );

        // WordPress dashboard icons.
        wp_enqueue_style( 'dashicons' );

        // Customer portal mobile navigation script.
        wp_enqueue_script(
            'pt-erm-customer-portal',
            PT_ERM_URL . 'assets/js/customer-portal.js',
            array(),
            $js_version,
            true
        );

    }

}
