<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders the administrator application listing.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_List {

    /**
     * Render the application listing or the selected application.
     *
     * @return void
     */
    public static function render() {

        if ( ! current_user_can( 'pt_erm_view_applications' ) ) {
            wp_die(
                esc_html__(
                    'You do not have permission to view rental applications.',
                    'pt-equipment-rental-manager'
                ),
                '',
                array( 'response' => 403 )
            );
        }

        if ( isset( $_GET['application_id'] ) ) {

            if ( ! is_scalar( $_GET['application_id'] ) ) {
                wp_die(
                    esc_html__(
                        'The application could not be found.',
                        'pt-equipment-rental-manager'
                    ),
                    '',
                    array( 'response' => 404 )
                );
            }

            $application_id = absint(
                wp_unslash( $_GET['application_id'] )
            );

            if ( ! $application_id ) {
                wp_die(
                    esc_html__(
                        'The application could not be found.',
                        'pt-equipment-rental-manager'
                    ),
                    '',
                    array( 'response' => 404 )
                );
            }

            PT_ERM_Application_Details::render( $application_id );
            return;
        }

        self::render_list();

    }

    /**
     * Render search, filters, and paginated application rows.
     *
     * @return void
     */
    private static function render_list() {

        $statuses = self::get_statuses();
        $search = isset( $_GET['s'] ) && is_scalar( $_GET['s'] )
            ? sanitize_text_field( wp_unslash( $_GET['s'] ) )
            : '';

        $requested_status = isset( $_GET['status'] ) && is_scalar( $_GET['status'] )
            ? sanitize_key( wp_unslash( $_GET['status'] ) )
            : '';

        $status = isset( $statuses[ $requested_status ] )
            ? $requested_status
            : '';

        $page = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] )
            ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) )
            : 1;

        $result = PT_ERM_Application_Repository::get_applications(
            array(
                'status'   => $status,
                'search'   => $search,
                'page'     => $page,
                'per_page' => 20,
            )
        );

        $summary_counts = array();

        foreach ( array( 'all', 'pending', 'approved', 'draft' ) as $summary_status ) {
            $query_args = array(
                'page'     => 1,
                'per_page' => 1,
            );

            if ( 'all' !== $summary_status ) {
                $query_args['status'] = $summary_status;
            }

            $summary_result = PT_ERM_Application_Repository::get_applications( $query_args );
            $summary_counts[ $summary_status ] = is_wp_error( $summary_result )
                ? null
                : (int) $summary_result['total'];
        }

        $base_url = add_query_arg(
            'page',
            PT_ERM_Admin_Menu::PAGE_SLUG,
            admin_url( 'admin.php' )
        );
        ?>

        <div class="wrap pt-erm-admin pt-erm-applications">
            <div class="pt-erm-applications__header">
                <div>
                    <h1><?php esc_html_e( 'Rental Applications', 'pt-equipment-rental-manager' ); ?></h1>
                    <p><?php esc_html_e( 'Review customer applications and manage rental eligibility.', 'pt-equipment-rental-manager' ); ?></p>
                </div>
            </div>

            <?php self::render_notice(); ?>

            <section class="pt-erm-applications__summary" aria-label="<?php esc_attr_e( 'Application summary', 'pt-equipment-rental-manager' ); ?>">
                <?php
                $summary_cards = array(
                    'all'      => __( 'Total applications', 'pt-equipment-rental-manager' ),
                    'pending'  => __( 'Pending review', 'pt-equipment-rental-manager' ),
                    'approved' => __( 'Approved', 'pt-equipment-rental-manager' ),
                    'draft'    => __( 'Draft', 'pt-equipment-rental-manager' ),
                );
                foreach ( $summary_cards as $key => $label ) :
                    $card_url = 'all' === $key ? $base_url : add_query_arg( 'status', $key, $base_url );
                    ?>
                    <a class="pt-erm-applications__stat pt-erm-applications__stat--<?php echo esc_attr( $key ); ?>" href="<?php echo esc_url( $card_url ); ?>">
                        <span><?php echo esc_html( $label ); ?></span>
                        <strong><?php echo null === $summary_counts[ $key ] ? '&mdash;' : esc_html( number_format_i18n( $summary_counts[ $key ] ) ); ?></strong>
                    </a>
                <?php endforeach; ?>
            </section>

            <?php if ( is_wp_error( $result ) ) : ?>
                <div class="notice notice-error inline"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
            <?php else : ?>
            <div class="pt-erm-applications__toolbar">
                <div>
                    <h2><?php esc_html_e( 'All applications', 'pt-equipment-rental-manager' ); ?></h2>
                    <p class="pt-erm-applications__result-count">
                        <?php
                        printf(
                            esc_html(
                                _n(
                                    '%s application found.',
                                    '%s applications found.',
                                    (int) $result['total'],
                                    'pt-equipment-rental-manager'
                                )
                            ),
                            esc_html( number_format_i18n( (int) $result['total'] ) )
                        );
                        ?>
                    </p>
                </div>

                <form method="get" class="pt-erm-applications__filters">
                    <input type="hidden" name="page" value="<?php echo esc_attr( PT_ERM_Admin_Menu::PAGE_SLUG ); ?>">
                    <label class="screen-reader-text" for="pt-erm-application-search">
                        <?php esc_html_e( 'Search applications', 'pt-equipment-rental-manager' ); ?>
                    </label>
                    <input
                        type="search"
                        id="pt-erm-application-search"
                        name="s"
                        value="<?php echo esc_attr( $search ); ?>"
                        placeholder="<?php esc_attr_e( 'Name, email, or business', 'pt-equipment-rental-manager' ); ?>"
                    >
                    <label class="screen-reader-text" for="pt-erm-application-status">
                        <?php esc_html_e( 'Filter by status', 'pt-equipment-rental-manager' ); ?>
                    </label>
                    <select id="pt-erm-application-status" name="status">
                        <option value=""><?php esc_html_e( 'All statuses', 'pt-equipment-rental-manager' ); ?></option>
                        <?php foreach ( $statuses as $value => $label ) : ?>
                            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>>
                                <?php echo esc_html( $label ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php submit_button( __( 'Apply filters', 'pt-equipment-rental-manager' ), 'secondary', '', false ); ?>
                </form>
            </div>

            <div class="pt-erm-applications__table-wrap"><table class="widefat fixed striped pt-erm-admin__table pt-erm-applications__table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e( 'Application ID', 'pt-equipment-rental-manager' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Customer', 'pt-equipment-rental-manager' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Business', 'pt-equipment-rental-manager' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Applicant type', 'pt-equipment-rental-manager' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Status', 'pt-equipment-rental-manager' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Submitted', 'pt-equipment-rental-manager' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Action', 'pt-equipment-rental-manager' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $result['items'] ) ) : ?>
                        <tr>
                            <td colspan="7">
                                <?php esc_html_e( 'No applications match these filters. Try changing your search or status filter.', 'pt-equipment-rental-manager' ); ?>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ( $result['items'] as $application ) : ?>
                            <?php
                            $application_id = absint( $application['id'] );
                            $application_data = isset( $application['application_data'] )
                                && is_array( $application['application_data'] )
                                ? $application['application_data']
                                : array();
                            $customer_name = ! empty( $application_data['full_name'] )
                                ? $application_data['full_name']
                                : ( ! empty( $application['display_name'] )
                                    ? $application['display_name']
                                    : __( 'Customer account unavailable', 'pt-equipment-rental-manager' ) );
                            $application_status = isset( $application['application_status'] )
                                ? sanitize_key( $application['application_status'] )
                                : '';
                            $status_label = isset( $statuses[ $application_status ] )
                                ? $statuses[ $application_status ]
                                : __( 'Unknown', 'pt-equipment-rental-manager' );
                            $submitted_at = ! empty( $application['submitted_at'] )
                                ? $application['submitted_at']
                                : '';
                            $details_url = add_query_arg(
                                array(
                                    'page'           => PT_ERM_Admin_Menu::PAGE_SLUG,
                                    'application_id' => $application_id,
                                ),
                                admin_url( 'admin.php' )
                            );
                            ?>
                            <tr class="<?php echo 'pending' === $application_status ? 'pt-erm-admin__row--pending' : ''; ?>">
                                <td data-label="<?php esc_attr_e( 'Application ID', 'pt-equipment-rental-manager' ); ?>"><strong class="pt-erm-applications__id">#<?php echo esc_html( $application_id ); ?></strong></td>
                                <td data-label="<?php esc_attr_e( 'Customer', 'pt-equipment-rental-manager' ); ?>">
                                    <div class="pt-erm-applications__customer"><strong><?php echo esc_html( $customer_name ); ?></strong>
                                    <?php if ( ! empty( $application['user_email'] ) ) : ?>
                                        <a href="mailto:<?php echo esc_attr( $application['user_email'] ); ?>">
                                            <?php echo esc_html( $application['user_email'] ); ?>
                                        </a>
                                    <?php else : ?>
                                        <span class="description"><?php esc_html_e( 'Email unavailable', 'pt-equipment-rental-manager' ); ?></span>
                                    <?php endif; ?></div>
                                </td>
                                <td data-label="<?php esc_attr_e( 'Business', 'pt-equipment-rental-manager' ); ?>"><?php echo esc_html( ! empty( $application['business_name'] ) ? $application['business_name'] : '—' ); ?></td>
                                <td data-label="<?php esc_attr_e( 'Applicant type', 'pt-equipment-rental-manager' ); ?>"><?php echo esc_html( self::get_applicant_type_label( isset( $application_data['applicant_type'] ) ? $application_data['applicant_type'] : '' ) ); ?></td>
                                <td data-label="<?php esc_attr_e( 'Status', 'pt-equipment-rental-manager' ); ?>">
                                    <span class="pt-erm-status-badge pt-erm-status-badge--<?php echo esc_attr( sanitize_html_class( $application_status ) ); ?>">
                                        <?php echo esc_html( $status_label ); ?>
                                    </span>
                                </td>
                                <td data-label="<?php esc_attr_e( 'Submitted', 'pt-equipment-rental-manager' ); ?>">
                                    <?php
                                    echo $submitted_at
                                        ? esc_html(
                                            mysql2date(
                                                get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
                                                $submitted_at
                                            )
                                        )
                                        : esc_html( '—' );
                                    ?>
                                </td>
                                <td data-label="<?php esc_attr_e( 'Action', 'pt-equipment-rental-manager' ); ?>">
                                    <a class="button button-small pt-erm-applications__action <?php echo 'pending' === $application_status ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $details_url ); ?>">
                                        <?php echo 'pending' === $application_status
                                            ? esc_html__( 'Review', 'pt-equipment-rental-manager' )
                                            : esc_html__( 'View', 'pt-equipment-rental-manager' ); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table></div>

            <?php self::render_pagination( $result, $base_url, $search, $status ); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Display a review action notice after redirect.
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

    /**
     * Render pagination links when there is more than one page.
     *
     * @param array  $result Listing result.
     * @param string $base_url Base page URL.
     * @param string $search Search value.
     * @param string $status Status filter.
     * @return void
     */
    private static function render_pagination( $result, $base_url, $search, $status ) {

        if ( empty( $result['total_pages'] ) || 1 >= (int) $result['total_pages'] ) {
            return;
        }

        $args = array(
            'page'  => PT_ERM_Admin_Menu::PAGE_SLUG,
            'paged' => '%#%',
        );

        if ( '' !== $search ) {
            $args['s'] = $search;
        }

        if ( '' !== $status ) {
            $args['status'] = $status;
        }

        $args['paged'] = '999999999';
        $base          = str_replace(
            '999999999',
            '%#%',
            add_query_arg( $args, $base_url )
        );

        $links = paginate_links(
            array(
                'base'      => $base,
                'format'    => '',
                'current'   => (int) $result['page'],
                'total'     => (int) $result['total_pages'],
                'type'      => 'list',
                'prev_text' => __( '&laquo; Previous', 'pt-equipment-rental-manager' ),
                'next_text' => __( 'Next &raquo;', 'pt-equipment-rental-manager' ),
            )
        );

        if ( $links ) {
            echo '<nav class="pt-erm-admin__pagination" aria-label="' .
                esc_attr__( 'Application pages', 'pt-equipment-rental-manager' ) .
                '">' . wp_kses_post( $links ) . '</nav>';
        }
    }

    /**
     * Get a readable applicant type.
     *
     * @param string $applicant_type Applicant type.
     * @return string
     */
    public static function get_applicant_type_label( $applicant_type ) {

        $labels = array(
            'individual' => __( 'Private individual', 'pt-equipment-rental-manager' ),
            'business'   => __( 'Registered business', 'pt-equipment-rental-manager' ),
            'freelancer' => __( 'Freelancer / professional', 'pt-equipment-rental-manager' ),
            'student'    => __( 'Student', 'pt-equipment-rental-manager' ),
        );

        $applicant_type = sanitize_key( $applicant_type );

        return isset( $labels[ $applicant_type ] )
            ? $labels[ $applicant_type ]
            : '—';
    }

    /**
     * Get localized application status labels.
     *
     * @return array
     */
    private static function get_statuses() {

        return array(
            'draft'    => __( 'Draft', 'pt-equipment-rental-manager' ),
            'pending'  => __( 'Pending review', 'pt-equipment-rental-manager' ),
            'approved' => __( 'Approved', 'pt-equipment-rental-manager' ),
            'declined' => __( 'Declined', 'pt-equipment-rental-manager' ),
            'revoked'  => __( 'Revoked', 'pt-equipment-rental-manager' ),
        );
    }
}