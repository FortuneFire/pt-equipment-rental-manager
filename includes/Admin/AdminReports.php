<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders operational and business reports from saved rental records.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Reports {

    /**
     * Render reports for a selected booking-created date range.
     *
     * @return void
     */
    public static function render() {

        if ( ! current_user_can( 'pt_erm_view_reports' ) ) {
            wp_die( esc_html__( 'You do not have permission to view rental reports.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }

        $default_from = current_time( 'Y-m-01' );
        $default_to   = current_time( 'Y-m-d' );
        $invalid_date = self::has_invalid_requested_date( 'from' ) || self::has_invalid_requested_date( 'to' );
        $from         = self::get_requested_date( 'from', $default_from );
        $to           = self::get_requested_date( 'to', $default_to );
        $range_error  = $from > $to;

        if ( $range_error ) {
            $from = $default_from;
            $to   = $default_to;
        }

        $summary = PT_ERM_Admin_Repository::get_report_summary( $from, $to );
        $trends  = PT_ERM_Admin_Repository::get_booking_trends( $from, $to );
        $popular = PT_ERM_Admin_Repository::get_popular_equipment( $from, $to );
        $customers = PT_ERM_Admin_Repository::get_top_customers( $from, $to );
        $unit_days = PT_ERM_Admin_Repository::get_rental_unit_days( $from, $to );
        $utilization = self::calculate_utilization( $unit_days );
        ?>
        <div class="wrap pt-erm-admin pt-erm-reports">
            <h1><?php esc_html_e( 'Rental Reports', 'pt-equipment-rental-manager' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Rental charges and amounts recorded as paid are booking snapshots, not a reconciliation of WooCommerce transactions. Rental operational states are independent of order/payment status.', 'pt-equipment-rental-manager' ); ?></p>
            <?php if ( $range_error || $invalid_date ) : ?>
                <div class="notice notice-error inline"><p>
                    <?php
                    if ( $range_error ) {
                        esc_html_e( 'The start date must be on or before the end date. The current month is shown instead.', 'pt-equipment-rental-manager' );
                    } else {
                        esc_html_e( 'One or both report dates were invalid. The current month is shown for invalid values.', 'pt-equipment-rental-manager' );
                    }
                    ?>
                </p></div>
            <?php endif; ?>

            <form method="get" class="pt-erm-admin__filters">
                <input type="hidden" name="page" value="<?php echo esc_attr( PT_ERM_Admin_Menu::REPORTS_SLUG ); ?>">
                <label for="pt-erm-report-from"><?php esc_html_e( 'From', 'pt-equipment-rental-manager' ); ?></label>
                <input id="pt-erm-report-from" type="date" name="from" value="<?php echo esc_attr( $from ); ?>" required>
                <label for="pt-erm-report-to"><?php esc_html_e( 'To', 'pt-equipment-rental-manager' ); ?></label>
                <input id="pt-erm-report-to" type="date" name="to" value="<?php echo esc_attr( $to ); ?>" required>
                <?php submit_button( __( 'Run report', 'pt-equipment-rental-manager' ), 'secondary', '', false ); ?>
            </form>

            <?php if ( is_wp_error( $summary ) ) : ?>
                <?php self::render_error( $summary ); ?>
            <?php else : ?>
                <div class="pt-erm-admin__metric-grid">
                    <?php self::render_metric( __( 'Bookings created in range', 'pt-equipment-rental-manager' ), number_format_i18n( absint( $summary['booking_count'] ) ) ); ?>
                    <?php self::render_metric( __( 'Active rental items', 'pt-equipment-rental-manager' ), number_format_i18n( absint( $summary['active_rentals'] ) ) ); ?>
                    <?php self::render_metric( __( 'Upcoming collections · 7 days', 'pt-equipment-rental-manager' ), number_format_i18n( absint( $summary['upcoming_collections'] ) ) ); ?>
                    <?php self::render_metric( __( 'Currently overdue rental items', 'pt-equipment-rental-manager' ), number_format_i18n( absint( $summary['overdue_items'] ) ) ); ?>
                    <?php self::render_metric( __( 'Booked unit-days', 'pt-equipment-rental-manager' ), is_wp_error( $utilization ) ? __( 'Unavailable', 'pt-equipment-rental-manager' ) : number_format_i18n( $utilization['booked_unit_days'], 1 ) ); ?>
                    <?php self::render_metric( __( 'Equipment utilization', 'pt-equipment-rental-manager' ), is_wp_error( $utilization ) ? __( 'Unavailable', 'pt-equipment-rental-manager' ) : $utilization['label'] ); ?>
                </div>
                <p class="description"><?php esc_html_e( 'Booked unit-days are calculated from rental dates overlapping the selected range. Rental stock quantity is configured per product, but historic capacity snapshots are not stored, so a period utilization percentage cannot be calculated reliably. The operational figures above are current totals and are not restricted by the selected booking-created date range.', 'pt-equipment-rental-manager' ); ?></p>

                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Rental charges and recorded payments by currency', 'pt-equipment-rental-manager' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Metrics below include bookings created in the selected date range. Rental charges use the saved booking rental total; recorded paid uses the booking payment snapshot field. Neither is asserted to be captured or settled WooCommerce revenue.', 'pt-equipment-rental-manager' ); ?></p>
                    <?php self::render_currency_table( $summary['currencies'] ); ?>
                </section>
            <?php endif; ?>

            <div class="pt-erm-admin__detail-grid">
                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Booking trends', 'pt-equipment-rental-manager' ); ?></h2>
                    <?php self::render_trends( $trends ); ?>
                </section>
                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Popular rental equipment', 'pt-equipment-rental-manager' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Units and unit-days include saved rental items from bookings created in the selected range, excluding cancelled records.', 'pt-equipment-rental-manager' ); ?></p>
                    <?php self::render_popular_equipment( $popular ); ?>
                </section>
                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Customer booking summary', 'pt-equipment-rental-manager' ); ?></h2>
                    <?php self::render_customers( $customers ); ?>
                </section>
            </div>
        </div>
        <?php
    }

    /**
     * Validate a requested date or use the provided default.
     *
     * @param string $key Date input.
     * @param string $default Default date.
     * @return string
     */
    private static function get_requested_date( $key, $default ) {

        if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
            return $default;
        }
        $date = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
        $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

        return $parsed && $parsed->format( 'Y-m-d' ) === $date
            ? $date
            : $default;
    }

    /**
     * Determine whether a supplied date is malformed.
     *
     * @param string $key Request key.
     * @return bool
     */
    private static function has_invalid_requested_date( $key ) {

        if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
            return isset( $_GET[ $key ] );
        }

        $date = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
        $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

        return ! $parsed || $parsed->format( 'Y-m-d' ) !== $date;
    }

    /**
     * Sum booked rental unit-days while avoiding an unsupported capacity estimate.
     *
     * @param array|WP_Error $unit_days Booked unit-days by product.
     * @return array|WP_Error
     */
    private static function calculate_utilization( $unit_days ) {

        if ( is_wp_error( $unit_days ) ) {
            return $unit_days;
        }
        $booked_days = 0;
        foreach ( $unit_days as $row ) {
            $booked_days += (float) $row['booked_unit_days'];
        }

        return array(
            'booked_unit_days' => $booked_days,
            'label'            => __( 'Not available', 'pt-equipment-rental-manager' ),
        );
    }

    /**
     * Render a dashboard metric card.
     *
     * @param string $label Metric label.
     * @param string $value Metric value.
     * @return void
     */
    private static function render_metric( $label, $value ) {
        ?>
        <article class="pt-erm-admin__metric"><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( $value ); ?></strong></article>
        <?php
    }

    /**
     * Render per-currency booking totals.
     *
     * @param array $rows Currency summary rows.
     * @return void
     */
    private static function render_currency_table( $rows ) {

        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No bookings were created in this range.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Currency', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Bookings', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Rental charges', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Amount recorded paid', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Active rental items', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Completed rental items', 'pt-equipment-rental-manager' ); ?></th></tr></thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <tr>
                        <td><?php echo esc_html( $row['currency'] ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['booking_count'] ) ) ); ?></td>
                        <td><?php echo esc_html( self::format_money( $row['rental_charges'], $row['currency'] ) ); ?></td>
                        <td><?php echo esc_html( self::format_money( $row['amount_recorded_paid'], $row['currency'] ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['active_rental_items'] ) ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['completed_rental_items'] ) ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render grouped monthly trends.
     *
     * @param array|WP_Error $rows Trend rows.
     * @return void
     */
    private static function render_trends( $rows ) {

        if ( is_wp_error( $rows ) ) {
            self::render_error( $rows );
            return;
        }
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No booking trend data is available for this range.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Month', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Currency', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Bookings', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Rental charges', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Recorded paid', 'pt-equipment-rental-manager' ); ?></th></tr></thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <tr>
                        <td><?php echo esc_html( $row['period'] ); ?></td>
                        <td><?php echo esc_html( $row['currency'] ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['bookings'] ) ) ); ?></td>
                        <td><?php echo esc_html( self::format_money( $row['rental_charges'], $row['currency'] ) ); ?></td>
                        <td><?php echo esc_html( self::format_money( $row['amount_recorded_paid'], $row['currency'] ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render popular equipment totals.
     *
     * @param array|WP_Error $rows Popular products.
     * @return void
     */
    private static function render_popular_equipment( $rows ) {

        if ( is_wp_error( $rows ) ) {
            self::render_error( $rows );
            return;
        }
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No equipment bookings are available for this range.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Equipment', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Units booked', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Booked unit-days', 'pt-equipment-rental-manager' ); ?></th></tr></thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <tr>
                        <td>
                            <?php
                            $product = function_exists( 'wc_get_product' )
                                ? wc_get_product( absint( $row['product_id'] ) )
                                : false;
                            if ( $product instanceof WC_Product ) :
                                ?>
                                <a href="<?php echo esc_url( get_edit_post_link( $product->get_id(), 'raw' ) ); ?>"><?php echo esc_html( $row['product_name'] ); ?></a>
                            <?php else : ?>
                                <?php echo esc_html( $row['product_name'] ); ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['units_booked'] ) ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['booked_unit_days'] ) ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render customer summaries without combining currencies.
     *
     * @param array|WP_Error $rows Customer summary rows.
     * @return void
     */
    private static function render_customers( $rows ) {

        if ( is_wp_error( $rows ) ) {
            self::render_error( $rows );
            return;
        }
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No customer booking data is available for this range.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Customer', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Bookings', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Currency', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Rental charges', 'pt-equipment-rental-manager' ); ?></th></tr></thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <tr>
                        <td>
                            <?php echo esc_html( $row['customer_name'] ? $row['customer_name'] : __( 'Customer unavailable', 'pt-equipment-rental-manager' ) ); ?>
                            <?php if ( ! empty( $row['customer_email'] ) ) : ?><br><a href="mailto:<?php echo esc_attr( $row['customer_email'] ); ?>"><?php echo esc_html( $row['customer_email'] ); ?></a><?php endif; ?>
                        </td>
                        <td><?php echo esc_html( number_format_i18n( absint( $row['booking_count'] ) ) ); ?></td>
                        <td><?php echo esc_html( $row['currency'] ); ?></td>
                        <td><?php echo esc_html( self::format_money( $row['rental_charges'], $row['currency'] ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Format a saved amount without mixing currency snapshots.
     *
     * @param float|string $amount Amount.
     * @param string       $currency Currency.
     * @return string
     */
    private static function format_money( $amount, $currency ) {

        if ( function_exists( 'wc_price' ) ) {
            return wp_strip_all_tags(
                wc_price(
                    (float) $amount,
                    array( 'currency' => sanitize_text_field( $currency ) )
                )
            );
        }

        return number_format_i18n( (float) $amount, 2 ) . ' ' . sanitize_text_field( $currency );
    }

    /**
     * Render a repository failure.
     *
     * @param WP_Error $error Failure.
     * @return void
     */
    private static function render_error( $error ) {
        ?>
        <div class="notice notice-error inline"><p><?php echo esc_html( $error->get_error_message() ); ?></p></div>
        <?php
    }
}