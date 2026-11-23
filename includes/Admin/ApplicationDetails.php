<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders a structured application review page.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Details {

    /**
     * Render one application.
     *
     * @param int $application_id Application ID.
     * @return void
     */
    public static function render( $application_id ) {

        if ( ! current_user_can( 'pt_erm_view_applications' ) ) {
            wp_die(
                esc_html__( 'You do not have permission to view this application.', 'pt-equipment-rental-manager' ),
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

        $customer = get_userdata( absint( $application['customer_id'] ) );
        $data = isset( $application['application_data'] ) && is_array( $application['application_data'] )
            ? $application['application_data']
            : array();
        $status = isset( $application['application_status'] )
            ? sanitize_key( $application['application_status'] )
            : '';
        $status_labels = array(
            'draft'    => __( 'Draft', 'pt-equipment-rental-manager' ),
            'pending'  => __( 'Pending review', 'pt-equipment-rental-manager' ),
            'approved' => __( 'Approved', 'pt-equipment-rental-manager' ),
            'declined' => __( 'Declined', 'pt-equipment-rental-manager' ),
            'revoked'  => __( 'Revoked', 'pt-equipment-rental-manager' ),
        );
        $status_label = isset( $status_labels[ $status ] )
            ? $status_labels[ $status ]
            : __( 'Unknown', 'pt-equipment-rental-manager' );
        $back_url = add_query_arg(
            'page',
            PT_ERM_Admin_Menu::PAGE_SLUG,
            admin_url( 'admin.php' )
        );
        $history = PT_ERM_Application_Repository::get_review_history(
            $application_id
        );
        ?>

        <div class="wrap pt-erm-admin pt-erm-admin__details">
            <h1>
                <?php
                printf(
                    esc_html__( 'Application #%d', 'pt-equipment-rental-manager' ),
                    absint( $application['id'] )
                );
                ?>
            </h1>

            <p>
                <a class="button" href="<?php echo esc_url( $back_url ); ?>">
                    <?php esc_html_e( 'Back to applications', 'pt-equipment-rental-manager' ); ?>
                </a>
            </p>

            <?php self::render_notice(); ?>

            <div class="pt-erm-admin__detail-grid">
                <section class="pt-erm-admin__card" aria-labelledby="pt-erm-customer-heading">
                    <h2 id="pt-erm-customer-heading"><?php esc_html_e( 'Customer information', 'pt-equipment-rental-manager' ); ?></h2>
                    <dl class="pt-erm-admin__data-list">
                        <?php
                        self::render_detail(
                            __( 'Customer name', 'pt-equipment-rental-manager' ),
                            $customer ? $customer->display_name : __( 'Customer account unavailable', 'pt-equipment-rental-manager' )
                        );
                        self::render_detail(
                            __( 'Account email', 'pt-equipment-rental-manager' ),
                            $customer ? $customer->user_email : __( 'Unavailable', 'pt-equipment-rental-manager' )
                        );
                        self::render_detail(
                            __( 'Business name', 'pt-equipment-rental-manager' ),
                            isset( $application['business_name'] ) ? $application['business_name'] : ''
                        );
                        self::render_detail(
                            __( 'Applicant type', 'pt-equipment-rental-manager' ),
                            PT_ERM_Application_List::get_applicant_type_label(
                                isset( $data['applicant_type'] ) ? $data['applicant_type'] : ''
                            )
                        );
                        ?>
                    </dl>
                </section>

                <section class="pt-erm-admin__card" aria-labelledby="pt-erm-status-heading">
                    <h2 id="pt-erm-status-heading"><?php esc_html_e( 'Application status', 'pt-equipment-rental-manager' ); ?></h2>
                    <p>
                        <span class="pt-erm-status-badge pt-erm-status-badge--<?php echo esc_attr( sanitize_html_class( $status ) ); ?>">
                            <?php echo esc_html( $status_label ); ?>
                        </span>
                    </p>
                    <dl class="pt-erm-admin__data-list">
                        <?php
                        self::render_detail(
                            __( 'Submitted', 'pt-equipment-rental-manager' ),
                            self::format_datetime( isset( $application['submitted_at'] ) ? $application['submitted_at'] : '' )
                        );
                        self::render_detail(
                            __( 'Last saved', 'pt-equipment-rental-manager' ),
                            self::format_datetime( isset( $application['last_saved_at'] ) ? $application['last_saved_at'] : '' )
                        );
                        if ( ! empty( $application['reviewed_at'] ) ) {
                            $reviewer = get_userdata( absint( $application['reviewed_by'] ) );
                            self::render_detail(
                                __( 'Last reviewed by', 'pt-equipment-rental-manager' ),
                                $reviewer ? $reviewer->display_name : __( 'Administrator account unavailable', 'pt-equipment-rental-manager' )
                            );
                            self::render_detail(
                                __( 'Last reviewed', 'pt-equipment-rental-manager' ),
                                self::format_datetime( $application['reviewed_at'] )
                            );
                        }
                        ?>
                    </dl>
                </section>
            </div>

            <section class="pt-erm-admin__card" aria-labelledby="pt-erm-application-information-heading">
                <h2 id="pt-erm-application-information-heading"><?php esc_html_e( 'Application information', 'pt-equipment-rental-manager' ); ?></h2>
                <?php self::render_application_data( $data ); ?>
            </section>

            <section class="pt-erm-admin__card" aria-labelledby="pt-erm-documents-heading">
                <h2 id="pt-erm-documents-heading"><?php esc_html_e( 'Supporting documents', 'pt-equipment-rental-manager' ); ?></h2>
                <?php self::render_documents( $application, $data ); ?>
            </section>

            <section class="pt-erm-admin__card" aria-labelledby="pt-erm-review-heading">
                <h2 id="pt-erm-review-heading"><?php esc_html_e( 'Review application', 'pt-equipment-rental-manager' ); ?></h2>
                <?php
                if ( current_user_can( 'pt_erm_approve_applications' ) ) {
                    self::render_review_form( $application, $status );
                } else {
                    echo '<p>' . esc_html__( 'You do not have permission to review applications.', 'pt-equipment-rental-manager' ) . '</p>';
                }
                ?>
            </section>

            <section class="pt-erm-admin__card" aria-labelledby="pt-erm-history-heading">
                <h2 id="pt-erm-history-heading"><?php esc_html_e( 'Review history', 'pt-equipment-rental-manager' ); ?></h2>
                <?php self::render_history( $history ); ?>
            </section>
        </div>
        <?php
    }

    /**
     * Render all scalar application fields except private document metadata.
     *
     * @param array $data Application data.
     * @return void
     */
    private static function render_application_data( $data ) {

        unset( $data['documents'], $data['business_name'] );

        if ( empty( $data ) ) {
            echo '<p>' . esc_html__( 'No additional application information was submitted.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }

        $labels = array(
            'full_name'                 => __( 'Full legal name', 'pt-equipment-rental-manager' ),
            'email'                     => __( 'Application email', 'pt-equipment-rental-manager' ),
            'phone'                     => __( 'Phone', 'pt-equipment-rental-manager' ),
            'id_number'                 => __( 'ID / passport number', 'pt-equipment-rental-manager' ),
            'residential_address'       => __( 'Residential address', 'pt-equipment-rental-manager' ),
            'city'                      => __( 'City / town', 'pt-equipment-rental-manager' ),
            'postcode'                  => __( 'Postal code', 'pt-equipment-rental-manager' ),
            'address_ownership'         => __( 'Address ownership', 'pt-equipment-rental-manager' ),
            'business_registration_number' => __( 'Business registration number', 'pt-equipment-rental-manager' ),
            'business_address'          => __( 'Business address', 'pt-equipment-rental-manager' ),
            'business_position'         => __( 'Business position', 'pt-equipment-rental-manager' ),
            'business_nature'           => __( 'Nature of business', 'pt-equipment-rental-manager' ),
            'profession'                => __( 'Profession / occupation', 'pt-equipment-rental-manager' ),
            'specialisation'            => __( 'Specialisation', 'pt-equipment-rental-manager' ),
            'years_experience'          => __( 'Years of experience', 'pt-equipment-rental-manager' ),
            'portfolio_url'             => __( 'Portfolio URL', 'pt-equipment-rental-manager' ),
            'institution'               => __( 'Institution', 'pt-equipment-rental-manager' ),
            'course'                    => __( 'Course / programme', 'pt-equipment-rental-manager' ),
            'student_number'            => __( 'Student number', 'pt-equipment-rental-manager' ),
            'alternative_contact_name'  => __( 'Alternative contact name', 'pt-equipment-rental-manager' ),
            'alternative_contact_phone' => __( 'Alternative contact phone', 'pt-equipment-rental-manager' ),
            'alternative_contact_email' => __( 'Alternative contact email', 'pt-equipment-rental-manager' ),
            'declaration_accuracy'      => __( 'Accuracy declaration', 'pt-equipment-rental-manager' ),
            'declaration_terms'         => __( 'Rental terms accepted', 'pt-equipment-rental-manager' ),
            'declaration_privacy'       => __( 'Privacy notice acknowledged', 'pt-equipment-rental-manager' ),
        );
        ?>
        <dl class="pt-erm-admin__data-list pt-erm-admin__data-list--wide">
            <?php foreach ( $data as $key => $value ) : ?>
                <?php
                if (
                    ! is_scalar( $value ) ||
                    '' === (string) $value ||
                    false !== strpos( $key, 'document' ) ||
                    false !== strpos( $key, 'path' )
                ) {
                    continue;
                }

                $label = isset( $labels[ $key ] )
                    ? $labels[ $key ]
                    : ucwords( str_replace( '_', ' ', sanitize_key( $key ) ) );

                if ( 0 === strpos( $key, 'declaration_' ) ) {
                    $value = '1' === (string) $value
                        ? __( 'Yes', 'pt-equipment-rental-manager' )
                        : __( 'No', 'pt-equipment-rental-manager' );
                } elseif ( 'applicant_type' === $key ) {
                    $value = PT_ERM_Application_List::get_applicant_type_label( $value );
                }
                ?>
                <div class="pt-erm-admin__data-item">
                    <dt><?php echo esc_html( $label ); ?></dt>
                    <dd><?php echo nl2br( esc_html( (string) $value ) ); ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
        <?php
    }

    /**
     * Render authenticated document download links.
     *
     * Downloads require the application-management capability. Users who
     * can view the application but not manage it (for example the Rental
     * Viewer role) see the document list without a download link.
     *
     * @param array $application Application record.
     * @param array $data Application data.
     * @return void
     */
    private static function render_documents( $application, $data ) {

        $documents    = isset( $data['documents'] ) && is_array( $data['documents'] )
            ? $data['documents']
            : array();
        $can_download = current_user_can( 'pt_erm_manage_applications' );

        echo '<ul class="pt-erm-admin__documents">';

        foreach ( self::get_document_labels() as $field => $label ) {

            $document = isset( $documents[ $field ] ) && is_array( $documents[ $field ] )
                ? $documents[ $field ]
                : array();
            $document_path = false;

            if ( ! empty( $document['path'] ) && is_string( $document['path'] ) ) {
                $document_path = PT_ERM_Application_Uploads::get_document_path(
                    absint( $application['customer_id'] ),
                    absint( $application['id'] ),
                    $document['path']
                );
            }

            $document_available = false !== $document_path
                && is_readable( $document_path );
            ?>
            <li>
                <strong><?php echo esc_html( $label ); ?>:</strong>
                <?php if ( ! $document_available ) : ?>
                    <span class="description"><?php esc_html_e( 'Not provided', 'pt-equipment-rental-manager' ); ?></span>
                <?php elseif ( ! $can_download ) : ?>
                    <span class="description"><?php esc_html_e( 'Download restricted', 'pt-equipment-rental-manager' ); ?></span>
                <?php else : ?>
                    <?php
                    $download_url = add_query_arg(
                        array(
                            'action'         => 'pt_erm_download_application_document',
                            'application_id' => absint( $application['id'] ),
                            'document'       => $field,
                        ),
                        admin_url( 'admin-post.php' )
                    );
                    $download_url = wp_nonce_url(
                        $download_url,
                        'pt_erm_download_document_' . absint( $application['id'] ) . '_' . $field
                    );
                    $document_name = ! empty( $document['name'] ) && is_scalar( $document['name'] )
                        ? $document['name']
                        : __( 'Download document', 'pt-equipment-rental-manager' );
                    ?>
                    <a href="<?php echo esc_url( $download_url ); ?>">
                        <?php echo esc_html( $document_name ); ?>
                    </a>
                <?php endif; ?>
            </li>
            <?php
        }

        echo '</ul>';
    }

    /**
     * Render valid status actions only.
     *
     * Callers must check `pt_erm_approve_applications` before rendering this
     * form; the action handler re-checks it server-side.
     *
     * @param array  $application Application record.
     * @param string $status Current application status.
     * @return void
     */
    private static function render_review_form( $application, $status ) {

        $actions = array(
            'pending'  => array(
                'approved' => __( 'Approve application', 'pt-equipment-rental-manager' ),
                'declined' => __( 'Decline application', 'pt-equipment-rental-manager' ),
            ),
            'approved' => array(
                'revoked' => __( 'Revoke approval', 'pt-equipment-rental-manager' ),
            ),
            'revoked'  => array(
                'approved' => __( 'Restore rental approval', 'pt-equipment-rental-manager' ),
            ),
        );

        if ( ! isset( $actions[ $status ] ) ) {
            echo '<p>' . esc_html__( 'No review actions are available for this application status.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pt-erm-admin__review-form">
            <input type="hidden" name="action" value="pt_erm_review_application">
            <input type="hidden" name="application_id" value="<?php echo esc_attr( absint( $application['id'] ) ); ?>">
            <?php
            wp_nonce_field(
                'pt_erm_review_application_' . absint( $application['id'] ),
                'pt_erm_review_nonce'
            );
            ?>
            <label for="pt-erm-admin-notes">
                <?php esc_html_e( 'Administrator notes', 'pt-equipment-rental-manager' ); ?>
            </label>
            <textarea
                id="pt-erm-admin-notes"
                name="admin_notes"
                rows="5"
                class="large-text"
            ><?php echo esc_textarea( isset( $application['admin_notes'] ) ? $application['admin_notes'] : '' ); ?></textarea>
            <p class="description">
                <?php esc_html_e( 'These notes are stored with the application review.', 'pt-equipment-rental-manager' ); ?>
            </p>
            <div class="pt-erm-admin__actions">
                <?php foreach ( $actions[ $status ] as $new_status => $label ) : ?>
                    <button
                        type="submit"
                        name="new_status"
                        value="<?php echo esc_attr( $new_status ); ?>"
                        class="button <?php echo 'approved' === $new_status ? 'button-primary' : ''; ?>"
                    >
                        <?php echo esc_html( $label ); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </form>
        <?php
    }

    /**
     * Render audit history, including application submission.
     *
     * @param array $history Application events.
     * @return void
     */
    private static function render_history( $history ) {

        if ( empty( $history ) ) {
            echo '<p>' . esc_html__( 'No review history is available.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <ol class="pt-erm-admin__history">
            <?php foreach ( $history as $event ) : ?>
                <?php
                $event_data = isset( $event['event_data'] ) && is_string( $event['event_data'] )
                    ? json_decode( $event['event_data'], true )
                    : array();
                $description = ! empty( $event['event_description'] )
                    ? $event['event_description']
                    : ( isset( $event['event_type'] ) ? $event['event_type'] : '' );
                ?>
                <li>
                    <strong><?php echo esc_html( $description ); ?></strong>
                    <span>
                        <?php
                        printf(
                            esc_html__( '%1$s by %2$s', 'pt-equipment-rental-manager' ),
                            esc_html( self::format_datetime( isset( $event['created_at'] ) ? $event['created_at'] : '' ) ),
                            esc_html(
                                ! empty( $event['actor_name'] )
                                    ? $event['actor_name']
                                    : __( 'Unknown user', 'pt-equipment-rental-manager' )
                            )
                        );
                        ?>
                    </span>
                    <?php if ( is_array( $event_data ) && ! empty( $event_data['admin_notes'] ) ) : ?>
                        <p><?php echo nl2br( esc_html( $event_data['admin_notes'] ) ); ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php
    }

    /**
     * Render one escaped definition-list item.
     *
     * @param string $label Label.
     * @param string $value Value.
     * @return void
     */
    private static function render_detail( $label, $value ) {
        ?>
        <div class="pt-erm-admin__data-item">
            <dt><?php echo esc_html( $label ); ?></dt>
            <dd><?php echo esc_html( '' !== (string) $value ? $value : '—' ); ?></dd>
        </div>
        <?php
    }

    /**
     * Format a database datetime using the site's configured timezone.
     *
     * @param string $datetime Database datetime.
     * @return string
     */
    private static function format_datetime( $datetime ) {

        if ( ! is_string( $datetime ) || '' === $datetime ) {
            return '—';
        }

        return mysql2date(
            get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
            $datetime
        );
    }

    /**
     * Get localized labels for uploaded application documents.
     *
     * @return array
     */
    private static function get_document_labels() {

        return array(
            'id_document'       => __( 'Identity document', 'pt-equipment-rental-manager' ),
            'proof_of_address'  => __( 'Proof of address', 'pt-equipment-rental-manager' ),
            'business_document' => __( 'Business registration document', 'pt-equipment-rental-manager' ),
            'student_document'  => __( 'Student registration document', 'pt-equipment-rental-manager' ),
        );
    }

    /**
     * Render an action result notice.
     *
     * @return void
     */
    private static function render_notice() {

        if ( empty( $_GET['review_notice'] ) || ! is_scalar( $_GET['review_notice'] ) ) {
            return;
        }

        $notice = sanitize_key( wp_unslash( $_GET['review_notice'] ) );

        if ( 'updated' === $notice ) {
            $class   = 'notice-success';
            $message = __( 'The application review was saved.', 'pt-equipment-rental-manager' );
        } elseif ( 'error' === $notice ) {
            $class   = 'notice-error';
            $message = __( 'The application could not be updated. It may have changed or an error occurred.', 'pt-equipment-rental-manager' );
        } else {
            return;
        }
        ?>
        <div class="notice <?php echo esc_attr( $class ); ?> is-dismissible">
            <p><?php echo esc_html( $message ); ?></p>
        </div>
        <?php
    }
}