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
     * Use the rental settings capability for the settings page.
     *
     * @param string $capability Default capability.
     * @return string
     */
    public static function get_settings_capability( $capability ) {

        return current_user_can( 'pt_erm_manage_settings' )
            ? 'pt_erm_manage_settings'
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
     * Register the rental settings with the WordPress Settings API.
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

    }

    /**
     * Render the settings screen and its section navigation.
     *
     * @return void
     */
    public static function render() {

        if ( ! current_user_can( 'pt_erm_manage_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to manage rental settings.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }

        ?>
        <div class="wrap pt-erm-admin pt-erm-settings">
            <h1><?php esc_html_e( 'Rental Management Settings', 'pt-equipment-rental-manager' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Configure rental scheduling and availability in one place. Product details, prices, orders and payments remain managed by WooCommerce.', 'pt-equipment-rental-manager' ); ?></p>
            <?php settings_errors(); ?>

            <form action="options.php" method="post" class="pt-erm-admin__settings-form">
                <?php settings_fields( 'pt_erm_admin_settings' ); ?>

                <section class="pt-erm-admin__panel pt-erm-admin__settings-section">
                    <h2><?php esc_html_e( 'General', 'pt-equipment-rental-manager' ); ?></h2>
                    <p><?php esc_html_e( 'Manage product descriptions, images, prices and WooCommerce stock in Products. Rental-specific rates and rental stock quantity are configured on each product.', 'pt-equipment-rental-manager' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Open WooCommerce products', 'pt-equipment-rental-manager' ); ?></a>
                </section>

                <section class="pt-erm-admin__panel pt-erm-admin__settings-section">
                    <h2><?php esc_html_e( 'Rental Configuration', 'pt-equipment-rental-manager' ); ?></h2>
                    <div class="pt-erm-admin__settings-fields">
                        <div>
                            <h3><?php esc_html_e( 'Business-wide scheduling mode', 'pt-equipment-rental-manager' ); ?></h3>
                            <p><?php esc_html_e( 'Item-level scheduling is the existing default. Order-level scheduling requires every rental line in a cart to share collection and return dates. Existing bookings are not rewritten when this setting changes.', 'pt-equipment-rental-manager' ); ?></p>
                            <?php self::render_scheduling_mode_field(); ?>
                        </div>
                        <div>
                            <h3><?php esc_html_e( 'Availability buffer', 'pt-equipment-rental-manager' ); ?></h3>
                            <p><?php esc_html_e( 'Apply a preparation and turnaround buffer around existing rentals. This does not change WooCommerce stock.', 'pt-equipment-rental-manager' ); ?></p>
                            <?php self::render_buffer_days_field(); ?>
                        </div>
                    </div>
                </section>

                <section class="pt-erm-admin__panel pt-erm-admin__settings-section">
                    <h2><?php esc_html_e( 'Customer Applications', 'pt-equipment-rental-manager' ); ?></h2>
                    <p><?php esc_html_e( 'Applications are reviewed in the Applications section. Checkout eligibility follows the latest submitted application and its recorded status.', 'pt-equipment-rental-manager' ); ?></p>
                    <?php if ( current_user_can( 'pt_erm_view_applications' ) ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Open applications', 'pt-equipment-rental-manager' ); ?></a>
                    <?php endif; ?>
                </section>

                <section class="pt-erm-admin__panel pt-erm-admin__settings-section">
                    <h2><?php esc_html_e( 'Checkout and Booking', 'pt-equipment-rental-manager' ); ?></h2>
                    <p><?php esc_html_e( 'PT ERM manages rental dates, allocation and operational status. WooCommerce remains responsible for orders, payments, billing, refunds and commercial order status.', 'pt-equipment-rental-manager' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::BOOKINGS_SLUG ) ); ?>"><?php esc_html_e( 'Open rental bookings', 'pt-equipment-rental-manager' ); ?></a>
                </section>

                <section class="pt-erm-admin__panel pt-erm-admin__settings-section">
                    <h2><?php esc_html_e( 'Documentation and Help', 'pt-equipment-rental-manager' ); ?></h2>
                    <p><?php esc_html_e( 'Rental bookings snapshot the schedule and prices at checkout. Collection and complete line returns are audited; partial unit returns and equipment condition reports are not supported by the current data model.', 'pt-equipment-rental-manager' ); ?></p>
                    <a href="<?php echo esc_url( PT_ERM_URL . 'docs/database-schema.md' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View the database schema documentation', 'pt-equipment-rental-manager' ); ?></a>
                </section>

                <?php submit_button( __( 'Save rental settings', 'pt-equipment-rental-manager' ) ); ?>
            </form>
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
     * Render the single scheduling-mode control.
     *
     * @return void
     */
    public static function render_scheduling_mode_field() {
        ?>
        <fieldset>
            <label class="pt-erm-admin__radio-option">
                <input type="radio" name="pt_erm_scheduling_mode" value="item" <?php checked( self::get_scheduling_mode(), 'item' ); ?>>
                <?php esc_html_e( 'Item-level — each rental line has its own dates and duration (current default).', 'pt-equipment-rental-manager' ); ?>
            </label>
            <label class="pt-erm-admin__radio-option">
                <input type="radio" name="pt_erm_scheduling_mode" value="order" <?php checked( self::get_scheduling_mode(), 'order' ); ?>>
                <?php esc_html_e( 'Order-level — all rental lines in the cart must share collection and return dates.', 'pt-equipment-rental-manager' ); ?>
            </label>
        </fieldset>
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

}