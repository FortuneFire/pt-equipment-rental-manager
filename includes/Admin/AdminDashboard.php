<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders the Rental Management dashboard.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Dashboard {

    /**
     * Render the operational overview.
     *
     * @return void
     */
    public static function render() {

        self::require_capability();

        $can_manage_applications = current_user_can( 'pt_erm_view_applications' );
        $counts      = PT_ERM_Admin_Repository::get_dashboard_counts( $can_manage_applications );
        $bookings    = PT_ERM_Admin_Repository::get_recent_bookings();
        $applications = $can_manage_applications
            ? PT_ERM_Admin_Repository::get_recent_application_activity()
            : array();
        $setup       = self::get_setup_checklist( $can_manage_applications );
        ?>
        <div class="wrap pt-erm-admin pt-erm-dashboard">
            <h1><?php esc_html_e( 'Rental Management Dashboard', 'pt-equipment-rental-manager' ); ?></h1>
            <p class="description">
                <?php esc_html_e( 'Rental operations shown here are separate from WooCommerce order and payment statuses.', 'pt-equipment-rental-manager' ); ?>
            </p>

            <?php if ( is_wp_error( $counts ) ) : ?>
                <?php self::render_error( $counts ); ?>
            <?php else : ?>
                <div class="pt-erm-admin__metric-grid">
                    <?php
                    $metrics = array(
                        'bookings' => array(
                            'label' => __( 'Total bookings', 'pt-equipment-rental-manager' ),
                            'icon'  => 'dashicons-portfolio',
                        ),
                        'active_rentals' => array(
                            'label' => __( 'Active rentals', 'pt-equipment-rental-manager' ),
                            'icon'  => 'dashicons-update',
                        ),
                        'upcoming_collections' => array(
                            'label' => __( 'Upcoming collections · 7 days', 'pt-equipment-rental-manager' ),
                            'icon'  => 'dashicons-calendar-alt',
                        ),
                        'upcoming_returns' => array(
                            'label' => __( 'Upcoming returns · 7 days', 'pt-equipment-rental-manager' ),
                            'icon'  => 'dashicons-calendar',
                        ),
                        'overdue_rentals' => array(
                            'label' => __( 'Overdue rental items', 'pt-equipment-rental-manager' ),
                            'icon'  => 'dashicons-warning',
                        ),
                    );
                    if ( $can_manage_applications ) {
                        $metrics['pending_applications'] = array(
                            'label' => __( 'Pending applications', 'pt-equipment-rental-manager' ),
                            'icon'  => 'dashicons-admin-users',
                        );
                    }
                    foreach ( $metrics as $key => $metric ) :
                        ?>
                        <article class="pt-erm-admin__metric pt-erm-admin__metric--<?php echo esc_attr( sanitize_html_class( $key ) ); ?>">
                            <span class="pt-erm-dashboard__metric-icon dashicons <?php echo esc_attr( $metric['icon'] ); ?>" aria-hidden="true"></span>
                            <span class="pt-erm-dashboard__metric-label"><?php echo esc_html( $metric['label'] ); ?></span>
                            <strong><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></strong>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if ( $counts['overdue_rentals'] || $counts['upcoming_collections'] || $counts['upcoming_returns'] || ( $can_manage_applications && $counts['pending_applications'] ) ) : ?>
                    <section class="pt-erm-admin__panel pt-erm-admin__alerts" aria-labelledby="pt-erm-admin-alerts-heading">
                        <h2 id="pt-erm-admin-alerts-heading"><?php esc_html_e( 'Operational alerts', 'pt-equipment-rental-manager' ); ?></h2>
                        <ul>
                            <?php if ( $counts['overdue_rentals'] ) : ?>
                                <li class="pt-erm-admin__alert--urgent">
                                    <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::BOOKINGS_SLUG ) ); ?>">
                                        <strong><?php echo esc_html( number_format_i18n( $counts['overdue_rentals'] ) ); ?></strong>
                                        <?php echo esc_html( _n( 'rental item is overdue', 'rental items are overdue', $counts['overdue_rentals'], 'pt-equipment-rental-manager' ) ); ?>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <?php if ( $counts['upcoming_collections'] ) : ?>
                                <li class="pt-erm-admin__alert--warning">
                                    <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                                    <span><strong><?php echo esc_html( number_format_i18n( $counts['upcoming_collections'] ) ); ?></strong> <?php echo esc_html( _n( 'rental item is scheduled for collection within 7 days', 'rental items are scheduled for collection within 7 days', $counts['upcoming_collections'], 'pt-equipment-rental-manager' ) ); ?></span>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::BOOKINGS_SLUG ) ); ?>"><?php esc_html_e( 'View bookings', 'pt-equipment-rental-manager' ); ?></a>
                                </li>
                            <?php endif; ?>
                            <?php if ( $counts['upcoming_returns'] ) : ?>
                                <li class="pt-erm-admin__alert--warning">
                                    <span class="dashicons dashicons-calendar" aria-hidden="true"></span>
                                    <span><strong><?php echo esc_html( number_format_i18n( $counts['upcoming_returns'] ) ); ?></strong> <?php echo esc_html( _n( 'rental item is due back within 7 days', 'rental items are due back within 7 days', $counts['upcoming_returns'], 'pt-equipment-rental-manager' ) ); ?></span>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::BOOKINGS_SLUG ) ); ?>"><?php esc_html_e( 'View bookings', 'pt-equipment-rental-manager' ); ?></a>
                                </li>
                            <?php endif; ?>
                            <?php if ( $can_manage_applications && $counts['pending_applications'] ) : ?>
                                <li class="pt-erm-admin__alert--warning">
                                    <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
                                    <span><strong><?php echo esc_html( number_format_i18n( $counts['pending_applications'] ) ); ?></strong> <?php echo esc_html( _n( 'customer application is awaiting review', 'customer applications are awaiting review', $counts['pending_applications'], 'pt-equipment-rental-manager' ) ); ?></span>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::PAGE_SLUG . '&status=pending' ) ); ?>"><?php esc_html_e( 'Review applications', 'pt-equipment-rental-manager' ); ?></a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            <?php endif; ?>

            <div class="pt-erm-admin__dashboard-grid">
                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Recent bookings', 'pt-equipment-rental-manager' ); ?></h2>
                    <?php if ( is_wp_error( $bookings ) ) : ?>
                        <?php self::render_error( $bookings ); ?>
                    <?php elseif ( empty( $bookings ) ) : ?>
                        <p><?php esc_html_e( 'No bookings have been recorded yet.', 'pt-equipment-rental-manager' ); ?></p>
                    <?php else : ?>
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Booking', 'pt-equipment-rental-manager' ); ?></th>
                                    <th><?php esc_html_e( 'Customer', 'pt-equipment-rental-manager' ); ?></th>
                                    <th><?php esc_html_e( 'Rental dates', 'pt-equipment-rental-manager' ); ?></th>
                                    <th><?php esc_html_e( 'Record status', 'pt-equipment-rental-manager' ); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $bookings as $booking ) : ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo esc_url( self::get_booking_url( $booking['id'] ) ); ?>">
                                                <?php echo esc_html( $booking['booking_number'] ); ?>
                                            </a>
                                        </td>
                                        <td><?php echo esc_html( $booking['customer_name'] ? $booking['customer_name'] : __( 'Customer unavailable', 'pt-equipment-rental-manager' ) ); ?></td>
                                        <td>
                                            <?php
                                            echo esc_html(
                                                $booking['first_collection']
                                                    ? $booking['first_collection'] . ' – ' . $booking['last_return']
                                                    : '—'
                                            );
                                            ?>
                                        </td>
                                        <td>
                                            <span class="pt-erm-dashboard__status pt-erm-dashboard__status--<?php echo esc_attr( sanitize_html_class( $booking['booking_status'] ) ); ?>">
                                                <?php echo esc_html( self::get_booking_record_status( $booking['booking_status'] ) ); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::BOOKINGS_SLUG ) ); ?>"><?php esc_html_e( 'View all bookings', 'pt-equipment-rental-manager' ); ?></a></p>
                    <?php endif; ?>
                </section>

                <?php if ( $can_manage_applications ) : ?>
                    <section class="pt-erm-admin__panel">
                        <h2><?php esc_html_e( 'Recent application activity', 'pt-equipment-rental-manager' ); ?></h2>
                        <?php if ( is_wp_error( $applications ) ) : ?>
                            <?php self::render_error( $applications ); ?>
                        <?php elseif ( empty( $applications ) ) : ?>
                            <p><?php esc_html_e( 'No application review activity has been recorded yet.', 'pt-equipment-rental-manager' ); ?></p>
                        <?php else : ?>
                            <ul class="pt-erm-admin__activity-list">
                                <?php foreach ( $applications as $activity ) : ?>
                                    <li>
                                        <a href="<?php echo esc_url( add_query_arg( array( 'page' => PT_ERM_Admin_Menu::PAGE_SLUG, 'application_id' => absint( $activity['application_id'] ) ), admin_url( 'admin.php' ) ) ); ?>">
                                            <?php
                                            printf(
                                                /* translators: 1: application ID, 2: event description */
                                                esc_html__( 'Application #%1$d: %2$s', 'pt-equipment-rental-manager' ),
                                                absint( $activity['application_id'] ),
                                                esc_html( $activity['event_description'] )
                                            );
                                            ?>
                                        </a>
                                        <span class="description">
                                            <?php
                                            printf(
                                                /* translators: 1: customer name, 2: date */
                                                esc_html__( '%1$s · %2$s', 'pt-equipment-rental-manager' ),
                                                esc_html( $activity['customer_name'] ? $activity['customer_name'] : __( 'Customer unavailable', 'pt-equipment-rental-manager' ) ),
                                                esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $activity['created_at'] ) )
                                            );
                                            ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Setup checklist', 'pt-equipment-rental-manager' ); ?></h2>
                    <ul class="pt-erm-admin__checklist">
                        <?php foreach ( $setup as $item ) : ?>
                            <li>
                                <span class="<?php echo $item['complete'] ? 'pt-erm-admin__check--done' : 'pt-erm-admin__check--todo'; ?>" aria-hidden="true">
                                    <?php echo $item['complete'] ? '✓' : '○'; ?>
                                </span>
                                <span class="pt-erm-admin__check-label"><?php echo esc_html( $item['label'] ); ?></span>
                                <?php if ( ! empty( $item['url'] ) ) : ?>
                                    <a href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Open', 'pt-equipment-rental-manager' ); ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <h3><?php esc_html_e( 'Quick links', 'pt-equipment-rental-manager' ); ?></h3>
                    <p class="pt-erm-admin__quick-links">
                        <?php if ( $can_manage_applications ) : ?>
                            <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::PAGE_SLUG . '&status=pending' ) ); ?>"><span class="dashicons dashicons-forms" aria-hidden="true"></span><?php esc_html_e( 'Review applications', 'pt-equipment-rental-manager' ); ?></a>
                        <?php endif; ?>
                        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::EQUIPMENT_SLUG ) ); ?>"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><?php esc_html_e( 'Rental availability', 'pt-equipment-rental-manager' ); ?></a>
                        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::SETTINGS_SLUG ) ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Rental settings', 'pt-equipment-rental-manager' ); ?></a>
                    </p>
                </section>
            </div>
        </div>
        <?php
    }

    /**
     * Ensure the caller can view the rental dashboard.
     *
     * @return void
     */
    private static function require_capability() {

        if ( ! current_user_can( 'pt_erm_access_dashboard' ) ) {
            wp_die(
                esc_html__( 'You do not have permission to view rental management.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }
    }

    /**
     * Get setup checks based on existing site configuration and product data.
     *
     * @param bool $can_manage_applications Whether the current user can view applications.
     * @return array
     */
    private static function get_setup_checklist( $can_manage_applications ) {

        $products = get_posts(
            array(
                'post_type'      => 'product',
                'post_status'    => array( 'publish', 'private', 'draft' ),
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_pt_erm_is_rentable',
                'meta_value'     => 'yes',
            )
        );
        $application_page = get_page_by_path( 'rental-application' );

        return array(
            array(
                'label'    => __( 'WooCommerce is active', 'pt-equipment-rental-manager' ),
                'complete' => class_exists( 'WooCommerce' ),
                'url'      => '',
            ),
            array(
                'label'    => __( 'At least one product is configured as rentable', 'pt-equipment-rental-manager' ),
                'complete' => ! empty( $products ),
                'url'      => admin_url( 'edit.php?post_type=product' ),
            ),
            array(
                'label'    => __( 'Rental application page exists', 'pt-equipment-rental-manager' ),
                'complete' => $application_page instanceof WP_Post,
                'url'      => $can_manage_applications
                    ? admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::PAGE_SLUG )
                    : '',
            ),
            array(
                'label'    => __( 'Review the business scheduling mode', 'pt-equipment-rental-manager' ),
                'complete' => in_array( get_option( 'pt_erm_scheduling_mode', 'item' ), array( 'item', 'order' ), true ),
                'url'      => admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::SETTINGS_SLUG ),
            ),
        );
    }

    /**
     * Render an explicit repository failure.
     *
     * @param WP_Error $error Query error.
     * @return void
     */
    private static function render_error( $error ) {
        ?>
        <div class="notice notice-error inline"><p><?php echo esc_html( $error->get_error_message() ); ?></p></div>
        <?php
    }

    /**
     * Return a label for the stored booking status without converting it.
     *
     * @param string $status Stored status.
     * @return string
     */
    private static function get_booking_record_status( $status ) {

        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();
        $status   = sanitize_key( $status );

        return isset( $statuses[ $status ] )
            ? $statuses[ $status ]
            : sprintf(
                /* translators: %s: legacy status key */
                __( 'Unmapped status (%s)', 'pt-equipment-rental-manager' ),
                $status
            );
    }

    /**
     * Create the bookings page URL.
     *
     * @param int $booking_id Booking ID.
     * @return string
     */
    private static function get_booking_url( $booking_id ) {

        return add_query_arg(
            array(
                'page'       => PT_ERM_Admin_Menu::BOOKINGS_SLUG,
                'booking_id' => absint( $booking_id ),
            ),
            admin_url( 'admin.php' )
        );
    }
}