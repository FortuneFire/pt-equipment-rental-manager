<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Rental Management settings and administrator help.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Settings {

    /**
     * Supported setting tabs and labels.
     *
     * @return array
     */
    public static function get_tabs() {

        return array(
            'general'       => __( 'General', 'pt-equipment-rental-manager' ),
            'scheduling'    => __( 'Rental Scheduling', 'pt-equipment-rental-manager' ),
            'eligibility'   => __( 'Applications & Eligibility', 'pt-equipment-rental-manager' ),
            'availability'  => __( 'Availability & Inventory', 'pt-equipment-rental-manager' ),
            'pricing'       => __( 'Pricing & Payments', 'pt-equipment-rental-manager' ),
            'returns'       => __( 'Collection & Returns', 'pt-equipment-rental-manager' ),
            'notifications' => __( 'Notifications', 'pt-equipment-rental-manager' ),
            'integrations'  => __( 'Integrations', 'pt-equipment-rental-manager' ),
            'advanced'      => __( 'Advanced & Tools', 'pt-equipment-rental-manager' ),
            'help'          => __( 'Documentation & Help', 'pt-equipment-rental-manager' ),
        );
    }

    /**
     * Register settings and sections with the WordPress Settings API.
     *
     * @return void
     */
    public static function init() {

        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_filter(
            'option_page_capability_pt_erm_admin_settings',
            array( __CLASS__, 'get_settings_capability' )
        );
    }

    /**
     * Use the same WooCommerce management capability as the settings page.
     *
     * @param string $capability Default capability.
     * @return string
     */
    public static function get_settings_capability( $capability ) {

        return current_user_can( 'manage_woocommerce' )
            ? 'manage_woocommerce'
            : $capability;
    }

    /**
     * Return the active scheduling mode, with item scheduling as the default.
     *
     * @return string
     */
    public static function get_scheduling_mode() {

        $mode = get_option( 'pt_erm_scheduling_mode', 'item' );

        return in_array( $mode, array( 'order', 'item' ), true )
            ? $mode
            : 'item';
    }

    /**
     * Return the configured availability buffer.
     *
     * @return int
     */
    public static function get_availability_buffer_days() {

        return min( 30, max( 0, absint( get_option( 'pt_erm_availability_buffer_days', 0 ) ) ) );
    }

    /**
     * Register the actual settings and content for the selected tab.
     *
     * @return void
     */
    public static function register_settings() {

        register_setting(
            'pt_erm_admin_settings',
            'pt_erm_scheduling_mode',
            array(
                'type'              => 'string',
                'sanitize_callback' => array( __CLASS__, 'sanitize_scheduling_mode' ),
                'default'           => 'item',
            )
        );
        register_setting(
            'pt_erm_admin_settings',
            'pt_erm_availability_buffer_days',
            array(
                'type'              => 'integer',
                'sanitize_callback' => array( __CLASS__, 'sanitize_buffer_days' ),
                'default'           => 0,
            )
        );

        $tab = self::get_requested_tab();
        $page = 'pt-erm-settings-' . $tab;

        if ( 'scheduling' === $tab ) {
            add_settings_section(
                'pt_erm_scheduling_section',
                __( 'Business-wide scheduling mode', 'pt-equipment-rental-manager' ),
                array( __CLASS__, 'render_scheduling_intro' ),
                $page
            );
            add_settings_field(
                'pt_erm_scheduling_mode',
                __( 'Active scheduling mode', 'pt-equipment-rental-manager' ),
                array( __CLASS__, 'render_scheduling_mode_field' ),
                $page,
                'pt_erm_scheduling_section'
            );
        } elseif ( 'availability' === $tab ) {
            add_settings_section(
                'pt_erm_availability_section',
                __( 'Availability overview settings', 'pt-equipment-rental-manager' ),
                array( __CLASS__, 'render_availability_intro' ),
                $page
            );
            add_settings_field(
                'pt_erm_availability_buffer_days',
                __( 'Preparation / turnaround buffer', 'pt-equipment-rental-manager' ),
                array( __CLASS__, 'render_buffer_days_field' ),
                $page,
                'pt_erm_availability_section'
            );
        } else {
            add_settings_section(
                'pt_erm_information_section',
                self::get_tabs()[ $tab ],
                array( __CLASS__, 'render_tab_information' ),
                $page
            );
        }
    }

    /**
     * Render the settings screen and its section navigation.
     *
     * @return void
     */
    public static function render() {

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to manage rental settings.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }

        $tabs = self::get_tabs();
        $tab  = self::get_requested_tab();
        $page = 'pt-erm-settings-' . $tab;
        ?>
        <div class="wrap pt-erm-admin">
            <h1><?php esc_html_e( 'Rental Management Settings', 'pt-equipment-rental-manager' ); ?></h1>
            <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Rental settings sections', 'pt-equipment-rental-manager' ); ?>">
                <?php foreach ( $tabs as $slug => $label ) : ?>
                    <a class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => PT_ERM_Admin_Menu::SETTINGS_SLUG, 'tab' => $slug ), admin_url( 'admin.php' ) ) ); ?>">
                        <?php echo esc_html( $label ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php if ( isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'pt-equipment-rental-manager' ); ?></p></div>
            <?php endif; ?>

            <?php if ( in_array( $tab, array( 'scheduling', 'availability' ), true ) ) : ?>
                <form action="options.php" method="post">
                    <input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
                    <?php
                    settings_fields( 'pt_erm_admin_settings' );
                    do_settings_sections( $page );
                    submit_button( __( 'Save settings', 'pt-equipment-rental-manager' ) );
                    ?>
                </form>
            <?php else : ?>
                <section class="pt-erm-admin__settings-information">
                    <?php do_settings_sections( $page ); ?>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Validate the selected scheduling mode.
     *
     * @param mixed $value Submitted option.
     * @return string
     */
    public static function sanitize_scheduling_mode( $value ) {

        if ( ! is_string( $value ) || ! in_array( $value, array( 'order', 'item' ), true ) ) {
            add_settings_error(
                'pt_erm_scheduling_mode',
                'invalid_scheduling_mode',
                __( 'Choose either order-level or item-level rental scheduling.', 'pt-equipment-rental-manager' )
            );
            return self::get_scheduling_mode();
        }

        return $value;
    }

    /**
     * Sanitize a bounded turnaround buffer.
     *
     * @param mixed $value Submitted option.
     * @return int
     */
    public static function sanitize_buffer_days( $value ) {

        if (
            ! is_scalar( $value ) ||
            ! preg_match( '/^\d+$/', (string) $value ) ||
            (int) $value > 30
        ) {
            add_settings_error(
                'pt_erm_availability_buffer_days',
                'invalid_buffer_days',
                __( 'Enter a whole number from 0 to 30.', 'pt-equipment-rental-manager' )
            );
            return self::get_availability_buffer_days();
        }

        return min( 30, max( 0, absint( $value ) ) );
    }

    /**
     * Render scheduling mode guidance.
     *
     * @return void
     */
    public static function render_scheduling_intro() {
        ?>
        <p><?php esc_html_e( 'Exactly one mode is active. Item-level scheduling is the existing default. Order-level scheduling requires all rental lines in a cart to use the same collection date, return date and duration; each line retains its own saved snapshot.', 'pt-equipment-rental-manager' ); ?></p>
        <?php
    }

    /**
     * Render the single scheduling-mode control.
     *
     * @return void
     */
    public static function render_scheduling_mode_field() {
        ?>
        <fieldset>
            <label>
                <input type="radio" name="pt_erm_scheduling_mode" value="item" <?php checked( self::get_scheduling_mode(), 'item' ); ?>>
                <?php esc_html_e( 'Item-level — each rental line has its own dates and duration (current default).', 'pt-equipment-rental-manager' ); ?>
            </label><br>
            <label>
                <input type="radio" name="pt_erm_scheduling_mode" value="order" <?php checked( self::get_scheduling_mode(), 'order' ); ?>>
                <?php esc_html_e( 'Order-level — all rental lines in the cart must share collection and return dates.', 'pt-equipment-rental-manager' ); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render availability-buffer guidance.
     *
     * @return void
     */
    public static function render_availability_intro() {
        ?>
        <p><?php esc_html_e( 'The buffer is applied around existing rentals in both the equipment calendar and classic checkout capacity checks. It does not change WooCommerce stock.', 'pt-equipment-rental-manager' ); ?></p>
        <?php
    }

    /**
     * Render the availability buffer control.
     *
     * @return void
     */
    public static function render_buffer_days_field() {
        ?>
        <label for="pt-erm-availability-buffer">
            <input id="pt-erm-availability-buffer" type="number" min="0" max="30" step="1" name="pt_erm_availability_buffer_days" value="<?php echo esc_attr( self::get_availability_buffer_days() ); ?>">
            <?php esc_html_e( 'days between rental periods', 'pt-equipment-rental-manager' ); ?>
        </label>
        <?php
    }

    /**
     * Render evidence-based help for non-configurable sections.
     *
     * @return void
     */
    public static function render_tab_information() {

        $tab = self::get_requested_tab();
        $content = array(
            'general' => __( 'Rental product configuration, applications and operational records are managed in their respective Rental Management sections. WooCommerce remains the source of product, customer and order data.', 'pt-equipment-rental-manager' ),
            'eligibility' => __( 'Customer eligibility is based on the existing application review workflow. Use Applications to review, approve, decline or revoke an application. Checkout remains subject to that eligibility check.', 'pt-equipment-rental-manager' ),
            'pricing' => __( 'Rental rates are configured on the WooCommerce product. Booking records contain their own rental totals and recorded payment fields. Payment processing remains managed by WooCommerce.', 'pt-equipment-rental-manager' ),
            'returns' => __( 'Bookings supports recording collection and full-line return timestamps. Per-unit partial returns, equipment condition reports and return charges are not supported by the current database schema.', 'pt-equipment-rental-manager' ),
            'notifications' => __( 'No separate rental notification configuration is currently available. WooCommerce order emails remain managed by WooCommerce.', 'pt-equipment-rental-manager' ),
            'integrations' => __( 'PT ERM integrates with WooCommerce products and orders, uses WooCommerce order CRUD APIs, and declares High-Performance Order Storage compatibility.', 'pt-equipment-rental-manager' ),
            'advanced' => __( 'Database installation and version checks use the plugin installer. This screen does not expose destructive cleanup tools. Review the database schema documentation before manual maintenance.', 'pt-equipment-rental-manager' ),
            'help' => __( 'Use the sections below for the current setup and operating guidance. Documentation reflects features present in this plugin; unsupported workflows are identified rather than presented as available.', 'pt-equipment-rental-manager' ),
        );

        if ( 'help' === $tab ) :
            ?>
            <p><?php echo esc_html( $content[ $tab ] ); ?></p>
            <ol>
                <li><strong><?php esc_html_e( 'Setup', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'Activate WooCommerce, configure rentable products and set the scheduling mode.', 'pt-equipment-rental-manager' ); ?></li>
                <li><strong><?php esc_html_e( 'Applications', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'Customers submit applications through the existing account/application flow. Administrators can securely view private documents and review status history.', 'pt-equipment-rental-manager' ); ?></li>
                <li><strong><?php esc_html_e( 'Equipment', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'Configure Rental Stock Quantity on each rental product. The calendar and classic checkout use that rental capacity independently of WooCommerce stock.', 'pt-equipment-rental-manager' ); ?></li>
                <li><strong><?php esc_html_e( 'Scheduling and bookings', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'Booking item dates and rates are snapshots. A shared business mode applies to new carts; it does not rewrite existing booking dates.', 'pt-equipment-rental-manager' ); ?></li>
                <li><strong><?php esc_html_e( 'Collection and returns', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'Operational state is separate from WooCommerce payment/order status. Collection and complete line returns are audited; partial unit returns and condition records are not yet represented.', 'pt-equipment-rental-manager' ); ?></li>
                <li><strong><?php esc_html_e( 'Payments', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'Order and payment actions remain in WooCommerce. PT ERM does not change WooCommerce transaction status when rental operations change.', 'pt-equipment-rental-manager' ); ?></li>
                <li><strong><?php esc_html_e( 'Troubleshooting', 'pt-equipment-rental-manager' ); ?></strong> — <?php esc_html_e( 'If a booking or calendar is unavailable, check the linked WooCommerce order and product configuration. Database query failures are shown as admin notices.', 'pt-equipment-rental-manager' ); ?></li>
            </ol>
            <p><a href="<?php echo esc_url( PT_ERM_URL . 'docs/database-schema.md' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View the database schema documentation', 'pt-equipment-rental-manager' ); ?></a></p>
            <?php
        else :
            ?>
            <p><?php echo esc_html( isset( $content[ $tab ] ) ? $content[ $tab ] : '' ); ?></p>
            <?php if ( 'general' === $tab ) : ?>
                <p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::EQUIPMENT_SLUG ) ); ?>"><?php esc_html_e( 'Open equipment', 'pt-equipment-rental-manager' ); ?></a></p>
            <?php elseif ( 'eligibility' === $tab ) : ?>
                <p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Open applications', 'pt-equipment-rental-manager' ); ?></a></p>
            <?php elseif ( 'pricing' === $tab ) : ?>
                <p><a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Open WooCommerce products', 'pt-equipment-rental-manager' ); ?></a></p>
            <?php endif; ?>
            <?php
        endif;
    }

    /**
     * Resolve and validate the requested settings tab.
     *
     * @return string
     */
    private static function get_requested_tab() {

        $requested = '';

        if ( isset( $_POST['tab'] ) && is_scalar( $_POST['tab'] ) ) {
            $requested = sanitize_key( wp_unslash( $_POST['tab'] ) );
        } elseif ( isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ) {
            $requested = sanitize_key( wp_unslash( $_GET['tab'] ) );
        }

        $tabs = self::get_tabs();

        return isset( $tabs[ $requested ] )
            ? $requested
            : 'general';
    }
}
