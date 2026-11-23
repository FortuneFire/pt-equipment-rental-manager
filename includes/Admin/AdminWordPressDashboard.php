<?php
/**
 * Custom WordPress dashboard for PT ERM rental roles.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminWordPressDashboard {

    /**
     * PT ERM rental role slugs.
     *
     * @var array
     */
    private $rental_roles = array(
        'pt_erm_rental_manager',
        'pt_erm_rental_staff',
        'pt_erm_rental_viewer',
    );

    /**
     * Initialise dashboard customization.
     */
    public function __construct() {

        add_action(
            'wp_dashboard_setup',
            array( $this, 'configureDashboard' ),
            99
        );

        add_action(
            'admin_enqueue_scripts',
            array( $this, 'enqueueDashboardStyles' )
        );

        add_filter(
            'admin_body_class',
            array( $this, 'addDashboardBodyClass' )
        );

        add_filter(
            'admin_footer_text',
            array( $this, 'removeAdminFooterText' ),
            100
        );

        add_filter(
            'update_footer',
            array( $this, 'removeAdminFooterVersion' ),
            100
        );

    }

    /**
     * Determine whether the current user has a PT ERM rental role.
     *
     * @return string|false Role slug or false.
     */
    private function getRentalRole() {

        $user = wp_get_current_user();

        if ( ! $user || empty( $user->roles ) ) {
            return false;
        }

        foreach ( $user->roles as $role ) {

            if ( in_array( $role, $this->rental_roles, true ) ) {
                return $role;
            }

        }

        return false;

    }

    /**
     * Configure the native WordPress dashboard for rental users.
     */
    public function configureDashboard() {

        if ( ! $this->getRentalRole() ) {
            return;
        }

        $this->removeDashboardWidgets();

        wp_add_dashboard_widget(
            'pt_erm_rental_dashboard',
            'Rental Management',
            array( $this, 'renderDashboard' )
        );

    }

    /**
     * Remove default WordPress dashboard widgets.
     */
    private function removeDashboardWidgets() {

        remove_action(
            'welcome_panel',
            'wp_welcome_panel'
        );

        remove_meta_box(
            'dashboard_site_health',
            'dashboard',
            'normal'
        );

        remove_meta_box(
            'dashboard_right_now',
            'dashboard',
            'normal'
        );

        remove_meta_box(
            'dashboard_activity',
            'dashboard',
            'normal'
        );

        remove_meta_box(
            'dashboard_recent_comments',
            'dashboard',
            'normal'
        );

        remove_meta_box(
            'dashboard_incoming_links',
            'dashboard',
            'normal'
        );

        remove_meta_box(
            'dashboard_plugins',
            'dashboard',
            'normal'
        );

        remove_meta_box(
            'dashboard_quick_press',
            'dashboard',
            'side'
        );

        remove_meta_box(
            'dashboard_recent_drafts',
            'dashboard',
            'side'
        );

        remove_meta_box(
            'dashboard_primary',
            'dashboard',
            'side'
        );

        remove_meta_box(
            'dashboard_secondary',
            'dashboard',
            'side'
        );

    }

    /**
     * Render the rental dashboard.
     */
    public function renderDashboard() {

        if ( ! $this->getRentalRole() ) {
            return;
        }

        $cards = $this->getDashboardCards();

        ?>

        <div class="pt-erm-wp-dashboard">

            <div class="pt-erm-dashboard-welcome">

                <div class="pt-erm-dashboard-welcome-content">

                    <span class="pt-erm-dashboard-eyebrow">
                        PT Equipment Rental Manager
                    </span>

                    <h2>
                        <?php esc_html_e(
                            'Welcome to Rental Manager',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </h2>

                    <p>
                        <?php esc_html_e(
                            'Manage your rental operations from one place.',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </p>

                </div>

                <div class="pt-erm-dashboard-welcome-mark"
                    aria-hidden="true">
                    PT
                </div>

            </div>

            <div class="pt-erm-dashboard-section">

                <div class="pt-erm-dashboard-section-heading">

                    <h3>
                        <?php esc_html_e(
                            'Quick access',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </h3>

                    <p>
                        <?php esc_html_e(
                            'Access the areas you need to manage your rental business.',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </p>

                </div>

                <div class="pt-erm-dashboard-grid">

                    <?php foreach ( $cards as $card ) : ?>

                        <a
                            class="pt-erm-dashboard-card"
                            href="<?php echo esc_url( $card['url'] ); ?>"
                        >

                            <span
                                class="pt-erm-dashboard-card-icon"
                                aria-hidden="true"
                            >
                                <?php echo esc_html( $card['icon'] ); ?>
                            </span>

                            <span class="pt-erm-dashboard-card-title">
                                <?php echo esc_html( $card['title'] ); ?>
                            </span>

                            <span class="pt-erm-dashboard-card-description">
                                <?php echo esc_html( $card['description'] ); ?>
                            </span>

                            <span
                                class="pt-erm-dashboard-card-arrow"
                                aria-hidden="true"
                            >
                                &rarr;
                            </span>

                        </a>

                    <?php endforeach; ?>

                </div>

            </div>

            <div class="pt-erm-dashboard-footer">

                <div class="pt-erm-dashboard-footer-support">

                    <span class="pt-erm-dashboard-footer-heading">
                        <?php esc_html_e(
                            'Need assistance?',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </span>

                    <a href="#">
                        <?php esc_html_e(
                            'Contact Support',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </a>

                </div>

                <div class="pt-erm-dashboard-footer-brand">

                    <span>
                        <?php esc_html_e(
                            'Powered by PronouncedTech',
                            'pt-equipment-rental-manager'
                        ); ?>
                    </span>

                    <a
                        href="https://pronouncedtech.com"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        pronouncedtech.com
                    </a>

                    <span class="pt-erm-dashboard-footer-services">
                        Websites · SEO · Automation · Digital Solutions
                    </span>

                </div>

            </div>

        </div>

        <?php

    }

    /**
     * Get dashboard cards based on user capabilities.
     *
     * @return array
     */
    private function getDashboardCards() {

        $cards = array();

        // Bookings.
        if ( current_user_can( 'pt_erm_view_bookings' ) ) {

            $cards[] = array(
                'title'       => __( 'Bookings', 'pt-equipment-rental-manager' ),
                'description' => __( 'View and manage rental bookings.', 'pt-equipment-rental-manager' ),
                'icon'        => '📅',
                'url'         => admin_url( 'admin.php?page=pt-erm-bookings' ),
            );

        }

        // Customers.
        if ( current_user_can( 'pt_erm_view_customers' ) ) {

            $cards[] = array(
                'title'       => __( 'Customers', 'pt-equipment-rental-manager' ),
                'description' => __( 'Access rental customer records.', 'pt-equipment-rental-manager' ),
                'icon'        => '👥',
                'url'         => admin_url( 'admin.php?page=pt-erm-customers' ),
            );

        }

        // Equipment.
        if ( current_user_can( 'pt_erm_view_equipment' ) ) {

            $cards[] = array(
                'title'       => __( 'Equipment', 'pt-equipment-rental-manager' ),
                'description' => __( 'View your rental equipment.', 'pt-equipment-rental-manager' ),
                'icon'        => '🧰',
                'url'         => admin_url( 'admin.php?page=pt-erm-equipment' ),
            );

        }

        // Applications.
        if ( current_user_can( 'pt_erm_view_applications' ) ) {

            $cards[] = array(
                'title'       => __( 'Applications', 'pt-equipment-rental-manager' ),
                'description' => __( 'Review rental customer applications.', 'pt-equipment-rental-manager' ),
                'icon'        => '📋',
                'url'         => admin_url( 'admin.php?page=pt-erm-applications' ),
            );

        }

        // Reports.
        if ( current_user_can( 'pt_erm_view_reports' ) ) {

            $cards[] = array(
                'title'       => __( 'Reports', 'pt-equipment-rental-manager' ),
                'description' => __( 'View rental operation reports.', 'pt-equipment-rental-manager' ),
                'icon'        => '📊',
                'url'         => admin_url( 'admin.php?page=pt-erm-reports' ),
            );

        }

        // Settings.
        if ( current_user_can( 'pt_erm_manage_settings' ) ) {

            $cards[] = array(
                'title'       => __( 'Settings', 'pt-equipment-rental-manager' ),
                'description' => __( 'Configure rental management settings.', 'pt-equipment-rental-manager' ),
                'icon'        => '⚙️',
                'url'         => admin_url( 'admin.php?page=pt-erm-settings' ),
            );

        }

        return $cards;

    }

    /**
     * Add a scoped admin body class for rental users.
     *
     * @param string $classes Existing body classes.
     * @return string
     */
    public function addDashboardBodyClass( $classes ) {

        if ( $this->getRentalRole() ) {
            $classes .= ' pt-erm-dashboard';
        }

        return $classes;

    }

    /**
     * Remove WordPress footer credit for PT ERM users.
     *
     * @param string $text Footer text.
     * @return string
     */
    public function removeAdminFooterText( $text ) {

        if ( $this->getRentalRole() ) {
            return '';
        }

        return $text;

    }

    /**
     * Remove WordPress version text for PT ERM users.
     *
     * @param string $text Footer text.
     * @return string
     */
    public function removeAdminFooterVersion( $text ) {

        if ( $this->getRentalRole() ) {
            return '';
        }

        return $text;

    }

    /**
     * Load dashboard stylesheet.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueueDashboardStyles( $hook ) {

        if ( 'index.php' !== $hook ) {
            return;
        }

        if ( ! $this->getRentalRole() ) {
            return;
        }

        wp_enqueue_style(
            'pt-erm-wordpress-dashboard',
            PT_ERM_URL . 'assets/css/admin-wordpress-dashboard.css',
            array(),
            PT_ERM_VERSION
        );

    }

}
