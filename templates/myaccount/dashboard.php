<?php
/**
 * Customer account dashboard.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$customer_id = absint( get_current_user_id() );
$current_user = wp_get_current_user();

$first_name = ! empty( $current_user->first_name )
    ? $current_user->first_name
    : $current_user->display_name;

$eligibility = class_exists( 'PT_ERM_Customer_Eligibility' )
    ? PT_ERM_Customer_Eligibility::get_status( $customer_id )
    : null;

$customer_status = (
    is_array( $eligibility )
    && isset( $eligibility['status'] )
    && is_string( $eligibility['status'] )
)
    ? sanitize_key( $eligibility['status'] )
    : 'unavailable';

$status_labels = array(
    'not_applied' => __( "Hasn't applied", 'pt-equipment-rental-manager' ),
    'draft'       => __( 'Application in progress', 'pt-equipment-rental-manager' ),
    'pending'     => __( 'Application pending', 'pt-equipment-rental-manager' ),
    'approved'    => __( 'Approved', 'pt-equipment-rental-manager' ),
    'declined'    => __( 'Declined', 'pt-equipment-rental-manager' ),
    'revoked'     => __( 'Access revoked', 'pt-equipment-rental-manager' ),
    'unavailable' => __( 'Status unavailable', 'pt-equipment-rental-manager' ),
);

$status_label = isset( $status_labels[ $customer_status ] )
    ? $status_labels[ $customer_status ]
    : $status_labels['unavailable'];

if ( ! isset( $status_labels[ $customer_status ] ) ) {
    $customer_status = 'unavailable';
}

$status_class = sanitize_html_class( $customer_status );

$active_rental_count = class_exists( 'PT_ERM_Booking_Repository' )
    ? PT_ERM_Booking_Repository::count_active_rentals( $customer_id )
    : null;

$recent_bookings = class_exists( 'PT_ERM_Booking_Repository' )
    ? PT_ERM_Booking_Repository::get_recent_bookings( $customer_id )
    : null;
$customer_documents = class_exists( 'PT_ERM_Customer_Portal' )
    ? PT_ERM_Customer_Portal::get_customer_documents( $customer_id )
    : null;

$active_rental_count_available = is_int( $active_rental_count )
    && $active_rental_count >= 0;

$recent_bookings_available = is_array( $recent_bookings );
$customer_documents_available = is_array( $customer_documents );
$document_count = 0;

if ( $customer_documents_available ) {
    foreach ( $customer_documents as $document ) {
        if ( ! empty( $document['available'] ) ) {
            $document_count++;
        }
    }
}

$booking_status_labels = array(
    'pending_approval' => __( 'Pending Approval', 'pt-equipment-rental-manager' ),
    'awaiting_deposit' => __( 'Awaiting Deposit', 'pt-equipment-rental-manager' ),
    'confirmed'        => __( 'Confirmed', 'pt-equipment-rental-manager' ),
    'in_progress'      => __( 'Active Rental', 'pt-equipment-rental-manager' ),
    'completed'        => __( 'Rental Completed', 'pt-equipment-rental-manager' ),
    'cancelled'        => __( 'Cancelled', 'pt-equipment-rental-manager' ),
    'rejected'         => __( 'Rejected', 'pt-equipment-rental-manager' ),
    'expired'          => __( 'Expired', 'pt-equipment-rental-manager' ),
);

$shop_url = function_exists( 'wc_get_page_permalink' )
    ? wc_get_page_permalink( 'shop' )
    : home_url( '/' );

$account_url = function_exists( 'wc_get_page_permalink' )
    ? wc_get_page_permalink( 'myaccount' )
    : home_url( '/' );

$rentals_url = function_exists( 'wc_get_account_endpoint_url' )
    ? wc_get_account_endpoint_url( 'orders' )
    : $account_url;

$documents_url = function_exists( 'wc_get_account_endpoint_url' )
    ? wc_get_account_endpoint_url( 'downloads' )
    : $account_url;

$application_url = function_exists( 'wc_get_account_endpoint_url' )
    ? wc_get_account_endpoint_url( PT_ERM_Customer_Portal::APPLICATION_ENDPOINT )
    : $account_url;

$application_link_description = __( 'Start your rental application', 'pt-equipment-rental-manager' );

switch ( $customer_status ) {
    case 'draft':
        $application_link_description = __( 'Continue your application', 'pt-equipment-rental-manager' );
        break;
    case 'pending':
        $application_link_description = __( 'Check your application status', 'pt-equipment-rental-manager' );
        break;
    case 'approved':
        $application_link_description = __( 'View your account status', 'pt-equipment-rental-manager' );
        break;
    case 'declined':
        $application_link_description = __( 'Start a new application', 'pt-equipment-rental-manager' );
        break;
    case 'revoked':
        $application_link_description = __( 'View your account status', 'pt-equipment-rental-manager' );
        break;
    case 'unavailable':
        $application_link_description = __( 'Check your application status', 'pt-equipment-rental-manager' );
        break;
}

$details_url = function_exists( 'wc_get_account_endpoint_url' )
    ? wc_get_account_endpoint_url( 'edit-address' )
    : $account_url;

$security_url = function_exists( 'wc_get_account_endpoint_url' )
    ? wc_get_account_endpoint_url( 'edit-account' )
    : $account_url;

?>

<div class="pt-erm-dashboard">

    <!-- Cinematic image banner -->
    <section
        class="pt-erm-dashboard__hero"
        role="img"
        aria-label="<?php esc_attr_e( 'Behind the scenes of cinematic film production', 'pt-equipment-rental-manager' ); ?>"
    >
    </section>


    <!-- Welcome message strip -->
    <section class="pt-erm-dashboard__welcome">

        <div class="pt-erm-dashboard__welcome-content">

            <span class="pt-erm-dashboard__eyebrow">
                <?php esc_html_e( 'CUSTOMER PORTAL', 'pt-equipment-rental-manager' ); ?>
            </span>

            <h2>
                <?php
                printf(
                    /* translators: %s: customer first name */
                    esc_html__( 'Welcome back, %s', 'pt-equipment-rental-manager' ),
                    esc_html( $first_name )
                );
                ?>
            </h2>

            <p>
                <?php esc_html_e(
                    'Your rental account, all in one place.',
                    'pt-equipment-rental-manager'
                ); ?>
            </p>

        </div>

    </section>


    <!-- Account information cards -->
    <section class="pt-erm-dashboard__stats">

        <!-- Active rentals -->
        <article class="pt-erm-dashboard__stat-card">

            <div class="pt-erm-dashboard__stat-icon">
                <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
            </div>

            <div class="pt-erm-dashboard__stat-content">

                <span class="pt-erm-dashboard__stat-label">
                    <?php esc_html_e( 'Active Rentals', 'pt-equipment-rental-manager' ); ?>
                </span>

                <strong class="pt-erm-dashboard__stat-value">
                    <?php
                    echo $active_rental_count_available
                        ? esc_html( number_format_i18n( $active_rental_count ) )
                        : esc_html__( 'Unavailable', 'pt-equipment-rental-manager' );
                    ?>
                </strong>

                <span class="pt-erm-dashboard__stat-description">
                    <?php
                    if ( ! $active_rental_count_available ) {
                        esc_html_e(
                            'The active rental count could not be loaded.',
                            'pt-equipment-rental-manager'
                        );
                    } elseif ( 0 === $active_rental_count ) {
                        esc_html_e(
                            'No active rentals yet',
                            'pt-equipment-rental-manager'
                        );
                    } else {
                        printf(
                            esc_html(
                                _n(
                                    '%s active rental',
                                    '%s active rentals',
                                    $active_rental_count,
                                    'pt-equipment-rental-manager'
                                )
                            ),
                            esc_html( number_format_i18n( $active_rental_count ) )
                        );
                    }
                    ?>
                </span>

                <a class="pt-erm-dashboard__stat-link" href="<?php echo esc_url( $rentals_url ); ?>">
                    <?php esc_html_e( 'View your rentals', 'pt-equipment-rental-manager' ); ?>
                    <span aria-hidden="true">&rarr;</span>
                </a>

            </div>

        </article>


        <!-- Documents -->
        <article class="pt-erm-dashboard__stat-card">

            <div class="pt-erm-dashboard__stat-icon">
                <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
            </div>

            <div class="pt-erm-dashboard__stat-content">

                <span class="pt-erm-dashboard__stat-label">
                    <?php esc_html_e( 'Application Documents', 'pt-equipment-rental-manager' ); ?>
                </span>

                <strong class="pt-erm-dashboard__stat-value">
                    <?php
                    echo $customer_documents_available
                        ? esc_html( number_format_i18n( $document_count ) )
                        : esc_html__( 'Unavailable', 'pt-equipment-rental-manager' );
                    ?>
                </strong>

                <span class="pt-erm-dashboard__stat-description">
                    <?php
                    if ( ! $customer_documents_available ) {
                        esc_html_e( 'Your documents could not be loaded.', 'pt-equipment-rental-manager' );
                    } elseif ( 0 === $document_count ) {
                        esc_html_e( 'No application documents available yet', 'pt-equipment-rental-manager' );
                    } else {
                        printf(
                            esc_html(
                                _n(
                                    '%s available application document',
                                    '%s available application documents',
                                    $document_count,
                                    'pt-equipment-rental-manager'
                                )
                            ),
                            esc_html( number_format_i18n( $document_count ) )
                        );
                    }
                    ?>
                </span>

                <a class="pt-erm-dashboard__stat-link" href="<?php echo esc_url( $documents_url ); ?>">
                    <?php esc_html_e( 'View your documents', 'pt-equipment-rental-manager' ); ?>
                    <span aria-hidden="true">&rarr;</span>
                </a>

            </div>

        </article>


        <!-- Account status -->
        <article class="pt-erm-dashboard__stat-card">

            <div class="pt-erm-dashboard__stat-icon">
                <span class="dashicons dashicons-shield" aria-hidden="true"></span>
            </div>

            <div class="pt-erm-dashboard__stat-content">

                <span class="pt-erm-dashboard__stat-label">
                    <?php esc_html_e( 'Account Status', 'pt-equipment-rental-manager' ); ?>
                </span>

                <strong class="pt-erm-dashboard__stat-status pt-erm-status--<?php echo esc_attr( $status_class ); ?>">
                    <?php echo esc_html( $status_label ); ?>
                </strong>

                <span class="pt-erm-dashboard__stat-description">
                    <?php esc_html_e( 'Your rental account status', 'pt-equipment-rental-manager' ); ?>
                </span>

                <a class="pt-erm-dashboard__stat-link" href="<?php echo esc_url( $application_url ); ?>">
                    <?php esc_html_e( 'View application', 'pt-equipment-rental-manager' ); ?>
                    <span aria-hidden="true">&rarr;</span>
                </a>

            </div>

        </article>


        <!-- Customer details -->
        <article class="pt-erm-dashboard__stat-card">

            <div class="pt-erm-dashboard__stat-icon">
                <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
            </div>

            <div class="pt-erm-dashboard__stat-content">

                <span class="pt-erm-dashboard__stat-label">
                    <?php esc_html_e( 'My Details', 'pt-equipment-rental-manager' ); ?>
                </span>

                <strong class="pt-erm-dashboard__stat-value pt-erm-dashboard__stat-value--text">
                    <?php esc_html_e( 'Profile', 'pt-equipment-rental-manager' ); ?>
                </strong>

                <a
                    class="pt-erm-dashboard__stat-link"
                    href="<?php echo esc_url( $details_url ); ?>"
                >
                    <?php esc_html_e( 'Review your details', 'pt-equipment-rental-manager' ); ?>
                    <span aria-hidden="true">&rarr;</span>
                </a>

            </div>

        </article>

    </section>


    <!-- Main dashboard content -->
    <section class="pt-erm-dashboard__content">

        <!-- Recent rentals -->
        <div class="pt-erm-dashboard__panel">

            <div class="pt-erm-dashboard__panel-header">

                <div>
                    <h3>
                        <?php esc_html_e( 'Recent Rentals', 'pt-equipment-rental-manager' ); ?>
                    </h3>

                    <p>
                        <?php esc_html_e( 'Keep track of your rental activity.', 'pt-equipment-rental-manager' ); ?>
                    </p>
                </div>

                <a href="<?php echo esc_url( $rentals_url ); ?>">
                    <?php esc_html_e( 'View all', 'pt-equipment-rental-manager' ); ?>
                </a>

            </div>

            <?php if ( ! $recent_bookings_available ) : ?>

                <p role="status">
                    <?php esc_html_e(
                        'Recent rentals could not be loaded. Please try again later.',
                        'pt-equipment-rental-manager'
                    ); ?>
                </p>

            <?php elseif ( empty( $recent_bookings ) ) : ?>

                <div class="pt-erm-dashboard__empty-state">

                    <span class="dashicons dashicons-calendar" aria-hidden="true"></span>

                    <h4>
                        <?php esc_html_e( 'No rentals yet', 'pt-equipment-rental-manager' ); ?>
                    </h4>

                    <p>
                        <?php esc_html_e(
                            'Your rental activity will appear here once you make a booking.',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </p>

                    <a
                        class="pt-erm-dashboard__button"
                        href="<?php echo esc_url( $shop_url ); ?>"
                    >
                        <?php esc_html_e( 'Explore Equipment', 'pt-equipment-rental-manager' ); ?>
                    </a>

                </div>

            <?php else : ?>

                <div class="pt-erm-dashboard__recent-rentals">

                    <?php foreach ( $recent_bookings as $booking ) : ?>
                        <?php
                        $booking_status = sanitize_key( $booking['booking_status'] );
                        $booking_status_label = isset( $booking_status_labels[ $booking_status ] )
                            ? $booking_status_labels[ $booking_status ]
                            : __( 'Status unavailable', 'pt-equipment-rental-manager' );
                        ?>

                        <article class="pt-erm-dashboard__recent-rental">

                            <h4>
                                <?php
                                printf(
                                    /* translators: %s: booking number */
                                    esc_html__( 'Booking %s', 'pt-equipment-rental-manager' ),
                                    esc_html( $booking['booking_number'] )
                                );
                                ?>
                            </h4>

                            <p>
                                <strong><?php esc_html_e( 'Status:', 'pt-equipment-rental-manager' ); ?></strong>
                                <?php echo esc_html( $booking_status_label ); ?>
                            </p>

                            <?php if ( ! empty( $booking['items'] ) ) : ?>
                                <ul>
                                    <?php foreach ( $booking['items'] as $item ) : ?>
                                        <li>
                                            <strong><?php echo esc_html( $item['product_name'] ); ?></strong>
                                            <span>
                                                <?php
                                                printf(
                                                    /* translators: 1: rental start date, 2: rental end date */
                                                    esc_html__( '%1$s to %2$s', 'pt-equipment-rental-manager' ),
                                                    esc_html( $item['rental_start_date'] ),
                                                    esc_html( $item['rental_end_date'] )
                                                );
                                                ?>
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else : ?>
                                <p>
                                    <?php esc_html_e(
                                        'Rental item details are unavailable.',
                                        'pt-equipment-rental-manager'
                                    ); ?>
                                </p>
                            <?php endif; ?>

                        </article>
                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>


        <!-- Quick links -->
        <div class="pt-erm-dashboard__panel">

            <div class="pt-erm-dashboard__panel-header">

                <div>
                    <h3>
                        <?php esc_html_e( 'Quick Links', 'pt-equipment-rental-manager' ); ?>
                    </h3>

                    <p>
                        <?php esc_html_e( 'Shortcuts to your account.', 'pt-equipment-rental-manager' ); ?>
                    </p>
                </div>

            </div>

            <div class="pt-erm-dashboard__quick-links">

                <a href="<?php echo esc_url( $rentals_url ); ?>">
                    <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>

                    <span>
                        <strong><?php esc_html_e( 'My Rentals', 'pt-equipment-rental-manager' ); ?></strong>
                        <small><?php esc_html_e( 'View your rental activity', 'pt-equipment-rental-manager' ); ?></small>
                    </span>

                    <span class="pt-erm-dashboard__link-arrow" aria-hidden="true">&rarr;</span>
                </a>


                <a href="<?php echo esc_url( $documents_url ); ?>">
                    <span class="dashicons dashicons-media-document" aria-hidden="true"></span>

                    <span>
                        <strong><?php esc_html_e( 'Documents', 'pt-equipment-rental-manager' ); ?></strong>
                        <small><?php esc_html_e( 'Access your documents', 'pt-equipment-rental-manager' ); ?></small>
                    </span>

                    <span class="pt-erm-dashboard__link-arrow" aria-hidden="true">&rarr;</span>
                </a>


                <a href="<?php echo esc_url( $application_url ); ?>">
                    <span class="dashicons dashicons-clipboard" aria-hidden="true"></span>

                    <span>
                        <strong><?php esc_html_e( 'Rental Account Application', 'pt-equipment-rental-manager' ); ?></strong>
                        <small><?php echo esc_html( $application_link_description ); ?></small>
                    </span>

                    <span class="pt-erm-dashboard__link-arrow" aria-hidden="true">&rarr;</span>
                </a>


                <a href="<?php echo esc_url( $details_url ); ?>">
                    <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>

                    <span>
                        <strong><?php esc_html_e( 'My Details', 'pt-equipment-rental-manager' ); ?></strong>
                        <small><?php esc_html_e( 'Manage your contact details', 'pt-equipment-rental-manager' ); ?></small>
                    </span>

                    <span class="pt-erm-dashboard__link-arrow" aria-hidden="true">&rarr;</span>
                </a>


                <a href="<?php echo esc_url( $security_url ); ?>">
                    <span class="dashicons dashicons-lock" aria-hidden="true"></span>

                    <span>
                        <strong><?php esc_html_e( 'Account & Security', 'pt-equipment-rental-manager' ); ?></strong>
                        <small><?php esc_html_e( 'Manage your account settings', 'pt-equipment-rental-manager' ); ?></small>
                    </span>

                    <span class="pt-erm-dashboard__link-arrow" aria-hidden="true">&rarr;</span>
                </a>

            </div>

        </div>

    </section>


    <!-- Bottom information strip -->
    <section class="pt-erm-dashboard__support">

        <div class="pt-erm-dashboard__support-icon">
            <span class="dashicons dashicons-info" aria-hidden="true"></span>
        </div>

        <div class="pt-erm-dashboard__support-content">

            <h3>
                <?php esc_html_e( 'Need assistance?', 'pt-equipment-rental-manager' ); ?>
            </h3>

            <p>
                <?php esc_html_e(
                    'For help with your account or a rental enquiry, please contact the rental team using the business contact details provided to you.',
                    'pt-equipment-rental-manager'
                ); ?>
            </p>

        </div>

    </section>

</div>
