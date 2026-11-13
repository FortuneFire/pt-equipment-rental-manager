<?php
/**
 * Customer account dashboard.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$current_user = wp_get_current_user();

$first_name = ! empty( $current_user->first_name )
    ? $current_user->first_name
    : $current_user->display_name;

$customer_status = get_user_meta(
    $current_user->ID,
    '_pt_erm_customer_status',
    true
);

if ( empty( $customer_status ) ) {
    $customer_status = 'not_applied';
}

$status_labels = array(
    'not_applied' => __( "Hasn't applied", 'pt-equipment-rental-manager' ),
    'pending'     => __( 'Application pending', 'pt-equipment-rental-manager' ),
    'approved'    => __( 'Approved', 'pt-equipment-rental-manager' ),
    'declined'    => __( 'Declined', 'pt-equipment-rental-manager' ),
    'revoked'     => __( 'Access revoked', 'pt-equipment-rental-manager' ),
);

$status_label = isset( $status_labels[ $customer_status ] )
    ? $status_labels[ $customer_status ]
    : __( 'Unknown', 'pt-equipment-rental-manager' );

$status_class = sanitize_html_class( $customer_status );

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
    ? wc_get_account_endpoint_url( 'rental-account-application' )
    : $account_url;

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

                <strong class="pt-erm-dashboard__stat-value">0</strong>

                <span class="pt-erm-dashboard__stat-description">
                    <?php esc_html_e( 'No active rentals yet', 'pt-equipment-rental-manager' ); ?>
                </span>

            </div>

        </article>


        <!-- Documents -->
        <article class="pt-erm-dashboard__stat-card">

            <div class="pt-erm-dashboard__stat-icon">
                <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
            </div>

            <div class="pt-erm-dashboard__stat-content">

                <span class="pt-erm-dashboard__stat-label">
                    <?php esc_html_e( 'Documents', 'pt-equipment-rental-manager' ); ?>
                </span>

                <strong class="pt-erm-dashboard__stat-value">0</strong>

                <span class="pt-erm-dashboard__stat-description">
                    <?php esc_html_e( 'No documents available yet', 'pt-equipment-rental-manager' ); ?>
                </span>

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
                        <small><?php esc_html_e( 'Apply for a rental account', 'pt-equipment-rental-manager' ); ?></small>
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
