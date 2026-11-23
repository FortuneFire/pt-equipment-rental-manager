<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders rental booking lists and details.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Bookings {

    /**
     * Register booking administration actions.
     *
     * @return void
     */
    public static function init() {
        add_action( 'admin_post_pt_erm_update_booking_item_state', array( __CLASS__, 'update_item_state' ) );
    }

    /**
     * Render booking list or details.
     *
     * @return void
     */
    public static function render() {

        self::require_capability();

        $booking_id = isset( $_GET['booking_id'] ) && is_scalar( $_GET['booking_id'] )
            ? absint( wp_unslash( $_GET['booking_id'] ) )
            : 0;

        if ( $booking_id ) {
            self::render_details( $booking_id );
            return;
        }

        self::render_list();
    }

    /**
     * Render searchable, paginated bookings.
     *
     * @return void
     */
    private static function render_list() {

        $search = isset( $_GET['s'] ) && is_scalar( $_GET['s'] )
            ? sanitize_text_field( wp_unslash( $_GET['s'] ) )
            : '';
        $status = isset( $_GET['status'] ) && is_scalar( $_GET['status'] )
            ? sanitize_key( wp_unslash( $_GET['status'] ) )
            : '';
        $page   = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] )
            ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) )
            : 1;
        $result = PT_ERM_Admin_Repository::get_bookings(
            array(
                'search' => $search,
                'status' => $status,
                'page'   => $page,
            )
        );
        ?>
        <div class="wrap pt-erm-admin">
            <h1><?php esc_html_e( 'Rental Bookings', 'pt-equipment-rental-manager' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Operational rental states are derived from booking items and do not change WooCommerce order or payment status.', 'pt-equipment-rental-manager' ); ?></p>
            <?php self::render_action_notice(); ?>

            <?php if ( is_wp_error( $result ) ) : ?>
                <?php self::render_error( $result ); ?>
            <?php else : ?>
                <form method="get" class="pt-erm-admin__filters">
                    <input type="hidden" name="page" value="<?php echo esc_attr( PT_ERM_Admin_Menu::BOOKINGS_SLUG ); ?>">
                    <label class="screen-reader-text" for="pt-erm-booking-search"><?php esc_html_e( 'Search bookings', 'pt-equipment-rental-manager' ); ?></label>
                    <input id="pt-erm-booking-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Booking number, customer, order, or equipment', 'pt-equipment-rental-manager' ); ?>">
                    <label for="pt-erm-booking-status"><?php esc_html_e( 'Record status', 'pt-equipment-rental-manager' ); ?></label>
                    <select id="pt-erm-booking-status" name="status">
                        <option value=""><?php esc_html_e( 'All statuses', 'pt-equipment-rental-manager' ); ?></option>
                        <?php foreach ( PT_ERM_Booking_Repository::get_rental_statuses() as $value => $label ) : ?>
                            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php submit_button( __( 'Filter bookings', 'pt-equipment-rental-manager' ), 'secondary', '', false ); ?>
                </form>

                <p><?php printf( esc_html( _n( '%s booking found.', '%s bookings found.', $result['total'], 'pt-equipment-rental-manager' ) ), esc_html( number_format_i18n( $result['total'] ) ) ); ?></p>
                <table class="widefat fixed striped pt-erm-admin__table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Booking', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Customer', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'WooCommerce order', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Collection – return', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Rental operational state', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Stored booking status', 'pt-equipment-rental-manager' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ( empty( $result['items'] ) ) : ?>
                            <tr><td colspan="6"><?php esc_html_e( 'No bookings match these filters.', 'pt-equipment-rental-manager' ); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ( $result['items'] as $booking ) : ?>
                                <?php
                                $detail_url = add_query_arg(
                                    array(
                                        'page'       => PT_ERM_Admin_Menu::BOOKINGS_SLUG,
                                        'booking_id' => absint( $booking['id'] ),
                                    ),
                                    admin_url( 'admin.php' )
                                );
                                $state = self::get_list_operational_state( $booking );
                                ?>
                                <tr>
                                    <td><a href="<?php echo esc_url( $detail_url ); ?>"><strong><?php echo esc_html( $booking['booking_number'] ); ?></strong></a></td>
                                    <td>
                                        <?php echo esc_html( $booking['customer_name'] ? $booking['customer_name'] : __( 'Customer unavailable', 'pt-equipment-rental-manager' ) ); ?>
                                        <?php if ( ! empty( $booking['customer_email'] ) ) : ?><br><a href="mailto:<?php echo esc_attr( $booking['customer_email'] ); ?>"><?php echo esc_html( $booking['customer_email'] ); ?></a><?php endif; ?>
                                    </td>
                                    <td><?php self::render_order_link( $booking['woocommerce_order_id'] ); ?></td>
                                    <td><?php echo esc_html( $booking['first_collection'] ? $booking['first_collection'] . ' – ' . $booking['last_return'] : '—' ); ?></td>
                                    <td><span class="pt-erm-status-badge pt-erm-status-badge--<?php echo esc_attr( sanitize_html_class( $state ) ); ?>"><?php echo esc_html( self::get_operational_label( $state ) ); ?></span></td>
                                    <td><?php echo esc_html( self::get_stored_booking_status_label( $booking['booking_status'] ) ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php self::render_pagination( $result, $search, $status ); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render a booking's customer, WooCommerce order, item and audit information.
     *
     * @param int $booking_id Booking ID.
     * @return void
     */
    private static function render_details( $booking_id ) {

        $booking = PT_ERM_Admin_Repository::get_booking( $booking_id );
        ?>
        <div class="wrap pt-erm-admin">
            <h1><?php esc_html_e( 'Booking details', 'pt-equipment-rental-manager' ); ?></h1>
            <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PT_ERM_Admin_Menu::BOOKINGS_SLUG ) ); ?>">&larr; <?php esc_html_e( 'Back to bookings', 'pt-equipment-rental-manager' ); ?></a></p>
            <?php self::render_action_notice(); ?>
            <?php if ( is_wp_error( $booking ) ) : ?>
                <?php self::render_error( $booking ); ?>
            <?php elseif ( ! is_array( $booking ) ) : ?>
                <div class="notice notice-error"><p><?php esc_html_e( 'The requested booking was not found.', 'pt-equipment-rental-manager' ); ?></p></div>
            <?php else : ?>
                <?php
                $operational_state = PT_ERM_Admin_Repository::get_booking_operational_state( $booking['items'], $booking['booking_status'] );
                $order = ! empty( $booking['woocommerce_order_id'] ) && function_exists( 'wc_get_order' )
                    ? wc_get_order( absint( $booking['woocommerce_order_id'] ) )
                    : false;
                ?>
                <div class="pt-erm-admin__detail-grid">
                    <section class="pt-erm-admin__panel">
                        <h2><?php echo esc_html( $booking['booking_number'] ); ?></h2>
                        <dl class="pt-erm-admin__definition-list">
                            <dt><?php esc_html_e( 'Customer', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd>
                                <?php echo esc_html( $booking['customer_name'] ? $booking['customer_name'] : __( 'Customer account unavailable', 'pt-equipment-rental-manager' ) ); ?>
                                <?php if ( ! empty( $booking['customer_email'] ) ) : ?><br><a href="mailto:<?php echo esc_attr( $booking['customer_email'] ); ?>"><?php echo esc_html( $booking['customer_email'] ); ?></a><?php endif; ?>
                            </dd>
                            <?php if ( current_user_can( 'pt_erm_view_applications' ) ) : ?>
                                <dt><?php esc_html_e( 'Application', 'pt-equipment-rental-manager' ); ?></dt>
                                <dd>
                                    <?php if ( ! empty( $booking['application_id'] ) ) : ?>
                                        <a href="<?php echo esc_url( add_query_arg( array( 'page' => PT_ERM_Admin_Menu::PAGE_SLUG, 'application_id' => absint( $booking['application_id'] ) ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( '#' . absint( $booking['application_id'] ) ); ?></a>
                                    <?php else : ?>
                                        <?php esc_html_e( 'No application linked', 'pt-equipment-rental-manager' ); ?>
                                    <?php endif; ?>
                                </dd>
                            <?php endif; ?>
                            <dt><?php esc_html_e( 'WooCommerce order', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd><?php self::render_order_link( $booking['woocommerce_order_id'] ); ?></dd>
                            <dt><?php esc_html_e( 'WooCommerce order/payment status', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd>
                                <?php
                                if ( $order instanceof WC_Order ) {
                                    printf(
                                        /* translators: 1: order status, 2: payment method */
                                        esc_html__( '%1$s · %2$s', 'pt-equipment-rental-manager' ),
                                        esc_html( wc_get_order_status_name( $order->get_status() ) ),
                                        esc_html( $order->get_payment_method_title() ? $order->get_payment_method_title() : __( 'Payment method unavailable', 'pt-equipment-rental-manager' ) )
                                    );
                                } else {
                                    esc_html_e( 'Order unavailable', 'pt-equipment-rental-manager' );
                                }
                                ?>
                            </dd>
                            <dt><?php esc_html_e( 'Rental operational state', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd><strong><?php echo esc_html( self::get_operational_label( $operational_state ) ); ?></strong></dd>
                            <dt><?php esc_html_e( 'Stored booking status (legacy record)', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd><?php echo esc_html( self::get_stored_booking_status_label( $booking['booking_status'] ) ); ?></dd>
                            <dt><?php esc_html_e( 'Rental total', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd><?php echo esc_html( self::format_price( $booking['rental_total'], $booking['currency'] ) ); ?></dd>
                            <dt><?php esc_html_e( 'Payment amount recorded in booking', 'pt-equipment-rental-manager' ); ?></dt>
                            <dd><?php echo esc_html( self::format_price( $booking['rental_amount_paid'], $booking['currency'] ) ); ?></dd>
                        </dl>
                    </section>

                    <section class="pt-erm-admin__panel">
                        <h2><?php esc_html_e( 'Rental items', 'pt-equipment-rental-manager' ); ?></h2>
                        <?php if ( empty( $booking['items'] ) ) : ?>
                            <p><?php esc_html_e( 'This booking has no item records.', 'pt-equipment-rental-manager' ); ?></p>
                        <?php else : ?>
                            <?php foreach ( $booking['items'] as $item ) : ?>
                                <?php self::render_booking_item( $item ); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <p class="description"><?php esc_html_e( 'A status action applies to the complete WooCommerce order line quantity. Per-unit partial returns and condition records are not available in the current schema.', 'pt-equipment-rental-manager' ); ?></p>
                    </section>
                </div>

                <section class="pt-erm-admin__panel">
                    <h2><?php esc_html_e( 'Booking history', 'pt-equipment-rental-manager' ); ?></h2>
                    <?php self::render_events( $booking['events'] ); ?>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render one booking item, its dates, price snapshot, and supported actions.
     *
     * @param array $item Booking item.
     * @return void
     */
    private static function render_booking_item( $item ) {

        $stored_state = sanitize_key( $item['item_status'] );
        $state        = PT_ERM_Admin_Repository::normalize_item_state( $stored_state );
        ?>
        <article class="pt-erm-admin__booking-item">
            <h3>
                <?php if ( ! empty( $item['product_id'] ) ) : ?>
                    <a href="<?php echo esc_url( get_edit_post_link( absint( $item['product_id'] ), 'raw' ) ); ?>"><?php echo esc_html( $item['product_name'] ); ?></a>
                <?php else : ?>
                    <?php echo esc_html( $item['product_name'] ); ?>
                <?php endif; ?>
            </h3>
            <dl class="pt-erm-admin__definition-list">
                <dt><?php esc_html_e( 'Quantity', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( number_format_i18n( absint( $item['quantity'] ) ) ); ?></dd>
                <dt><?php esc_html_e( 'Collection – return', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( $item['rental_start_date'] . ' – ' . $item['rental_end_date'] ); ?></dd>
                <dt><?php esc_html_e( 'Duration', 'pt-equipment-rental-manager' ); ?></dt><dd><?php printf( esc_html( _n( '%s day', '%s days', absint( $item['rental_days'] ), 'pt-equipment-rental-manager' ) ), esc_html( number_format_i18n( absint( $item['rental_days'] ) ) ) ); ?></dd>
                <dt><?php esc_html_e( 'Daily rate', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( self::format_price( $item['daily_rate'] ) ); ?></dd>
                <dt><?php esc_html_e( 'Line total', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( self::format_price( $item['line_total'] ) ); ?></dd>
                <dt><?php esc_html_e( 'Item status', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( self::get_item_state_label( $stored_state, $item['rental_end_date'] ) ); ?></dd>
                <dt><?php esc_html_e( 'Collected', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( ! empty( $item['collected_at'] ) ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['collected_at'] ) : '—' ); ?></dd>
                <dt><?php esc_html_e( 'Returned', 'pt-equipment-rental-manager' ); ?></dt><dd><?php echo esc_html( ! empty( $item['returned_at'] ) ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['returned_at'] ) : '—' ); ?></dd>
            </dl>
            <?php self::render_item_action_forms( $item, $state ); ?>
            <?php
            $events = PT_ERM_Admin_Repository::get_events( 'booking_item', $item['id'] );
            if ( ! is_wp_error( $events ) && ! empty( $events ) ) :
                ?>
                <details class="pt-erm-admin__item-history">
                    <summary><?php esc_html_e( 'Item history', 'pt-equipment-rental-manager' ); ?></summary>
                    <?php self::render_events( $events ); ?>
                </details>
            <?php elseif ( is_wp_error( $events ) ) : ?>
                <p class="description"><?php echo esc_html( $events->get_error_message() ); ?></p>
            <?php endif; ?>
        </article>
        <?php
    }

    /**
     * Render legal transitions for an item.
     *
     * @param array  $item  Booking item.
     * @param string $state Normalized item state.
     * @return void
     */
    private static function render_item_action_forms( $item, $state ) {

        $actions = array(
            'awaiting_fulfilment' => array(
                'ready_for_collection' => __( 'Mark ready for collection', 'pt-equipment-rental-manager' ),
                'cancelled'            => __( 'Cancel rental item', 'pt-equipment-rental-manager' ),
            ),
            'ready_for_collection' => array(
                'awaiting_fulfilment' => __( 'Return to awaiting fulfilment', 'pt-equipment-rental-manager' ),
                'rented_out'          => __( 'Record collection', 'pt-equipment-rental-manager' ),
                'cancelled'           => __( 'Cancel rental item', 'pt-equipment-rental-manager' ),
            ),
            'rented_out' => array(
                'returned' => __( 'Record full return', 'pt-equipment-rental-manager' ),
            ),
            'overdue' => array(
                'returned' => __( 'Record full return', 'pt-equipment-rental-manager' ),
            ),
        );

        if ( empty( $actions[ $state ] ) ) {
            return;
        }
        ?>
        <div class="pt-erm-admin__item-actions">
            <?php foreach ( $actions[ $state ] as $target => $label ) : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="pt_erm_update_booking_item_state">
                    <input type="hidden" name="item_id" value="<?php echo esc_attr( absint( $item['id'] ) ); ?>">
                    <input type="hidden" name="new_state" value="<?php echo esc_attr( $target ); ?>">
                    <?php wp_nonce_field( 'pt_erm_update_booking_item_state_' . absint( $item['id'] ), 'pt_erm_booking_item_nonce' ); ?>
                    <?php submit_button( $label, 'secondary', 'submit', false ); ?>
                </form>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Handle a secure booking item transition.
     *
     * @return void
     */
    public static function update_item_state() {

        if ( ! current_user_can( 'pt_erm_manage_rental_operations' ) ) {
            wp_die( esc_html__( 'You are not allowed to manage rental items.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }

        $item_id = isset( $_POST['item_id'] ) && is_scalar( $_POST['item_id'] )
            ? absint( wp_unslash( $_POST['item_id'] ) )
            : 0;
        $new_state = isset( $_POST['new_state'] ) && is_scalar( $_POST['new_state'] )
            ? sanitize_key( wp_unslash( $_POST['new_state'] ) )
            : '';

        if ( ! $item_id ) {
            wp_die( esc_html__( 'A valid rental item is required.', 'pt-equipment-rental-manager' ), '', array( 'response' => 400 ) );
        }

        check_admin_referer( 'pt_erm_update_booking_item_state_' . $item_id, 'pt_erm_booking_item_nonce' );

        $updated = PT_ERM_Admin_Repository::update_booking_item_state(
            $item_id,
            $new_state,
            get_current_user_id()
        );

        $booking_id = self::get_booking_id_for_item( $item_id );

        if ( ! $booking_id ) {
            wp_die( esc_html__( 'The rental item was updated, but its booking could not be located.', 'pt-equipment-rental-manager' ), '', array( 'response' => 500 ) );
        }

        $url = add_query_arg(
            array(
                'page'       => PT_ERM_Admin_Menu::BOOKINGS_SLUG,
                'booking_id' => $booking_id,
                'notice'     => is_wp_error( $updated ) ? 'error' : 'updated',
            ),
            admin_url( 'admin.php' )
        );
        wp_safe_redirect( $url );
        exit;
    }

    /**
     * Resolve the booking associated with an item for redirect.
     *
     * @param int $item_id Item ID.
     * @return int
     */
    private static function get_booking_id_for_item( $item_id ) {

        global $wpdb;

        $tables = PT_ERM_Schema::get_tables();
        return absint(
            $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT booking_id FROM {$tables['booking_items']} WHERE id = %d",
                    absint( $item_id )
                )
            )
        );
    }

    /**
     * Render a list of booking or item audit events.
     *
     * @param array|WP_Error $events Events.
     * @return void
     */
    private static function render_events( $events ) {

        if ( is_wp_error( $events ) ) {
            self::render_error( $events );
            return;
        }

        if ( empty( $events ) ) {
            echo '<p>' . esc_html__( 'No audit events have been recorded.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <ol class="pt-erm-admin__event-list">
            <?php foreach ( $events as $event ) : ?>
                <li>
                    <strong><?php echo esc_html( $event['event_description'] ? $event['event_description'] : $event['event_type'] ); ?></strong>
                    <span class="description">
                        <?php
                        printf(
                            /* translators: 1: actor, 2: timestamp */
                            esc_html__( '%1$s · %2$s', 'pt-equipment-rental-manager' ),
                            esc_html( ! empty( $event['actor_name'] ) ? $event['actor_name'] : __( 'System', 'pt-equipment-rental-manager' ) ),
                            esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $event['created_at'] ) )
                        );
                        ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php
    }

    /**
     * Render the linked WooCommerce order.
     *
     * @param int|string|null $order_id WooCommerce order ID.
     * @return void
     */
    private static function render_order_link( $order_id ) {

        $order_id = absint( $order_id );

        if ( ! $order_id ) {
            esc_html_e( 'Not linked', 'pt-equipment-rental-manager' );
            return;
        }

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;

        if ( ! $order instanceof WC_Order ) {
            printf( esc_html__( 'Order #%d (unavailable)', 'pt-equipment-rental-manager' ), $order_id );
            return;
        }

        printf(
            '<a href="%1$s">#%2$d</a>',
            esc_url( $order->get_edit_order_url() ),
            $order_id
        );
    }

    /**
     * Determine list operational state, requiring actual item records.
     *
     * @param array $booking Booking row.
     * @return string
     */
    private static function get_list_operational_state( $booking ) {

        if ( empty( $booking['item_count'] ) ) {
            return 'unavailable';
        }

        if ( ! empty( $booking['overdue_items'] ) ) {
            return 'overdue';
        }

        if (
            ! empty( $booking['returned_items'] ) &&
            (
                ! empty( $booking['awaiting_items'] ) ||
                ! empty( $booking['ready_items'] ) ||
                ! empty( $booking['rented_items'] )
            )
        ) {
            return 'partially_returned';
        }
        if ( ! empty( $booking['rented_items'] ) ) {
            return 'rented_out';
        }
        if ( ! empty( $booking['ready_items'] ) ) {
            return 'ready_for_collection';
        }
        if ( ! empty( $booking['awaiting_items'] ) ) {
            return 'awaiting_fulfilment';
        }
        if ( ! empty( $booking['returned_items'] ) ) {
            return 'returned';
        }
        if ( ! empty( $booking['cancelled_items'] ) ) {
            return 'cancelled';
        }

        return 'unavailable';
    }

    /**
     * Return a readable operational state label.
     *
     * @param string $state Operational state.
     * @return string
     */
    private static function get_operational_label( $state ) {

        $labels = array(
            'awaiting_fulfilment' => __( 'Awaiting fulfilment', 'pt-equipment-rental-manager' ),
            'ready_for_collection' => __( 'Ready for collection', 'pt-equipment-rental-manager' ),
            'rented_out'           => __( 'Rented out', 'pt-equipment-rental-manager' ),
            'partially_returned'   => __( 'Partially returned', 'pt-equipment-rental-manager' ),
            'returned'             => __( 'Returned', 'pt-equipment-rental-manager' ),
            'overdue'              => __( 'Overdue', 'pt-equipment-rental-manager' ),
            'cancelled'            => __( 'Cancelled', 'pt-equipment-rental-manager' ),
            'unavailable'          => __( 'Operational data unavailable', 'pt-equipment-rental-manager' ),
        );

        return isset( $labels[ $state ] )
            ? $labels[ $state ]
            : sprintf( __( 'Unmapped item state (%s)', 'pt-equipment-rental-manager' ), sanitize_key( $state ) );
    }

    /**
     * Return a safe label for known, legacy, or unknown item status values.
     *
     * @param string $status Stored item state.
     * @param string $end_date Rental end date.
     * @return string
     */
    private static function get_item_state_label( $status, $end_date ) {

        $state = PT_ERM_Admin_Repository::normalize_item_state( $status );

        if ( 'rented_out' === $state && $end_date < current_time( 'Y-m-d' ) ) {
            return __( 'Overdue (derived from rental end date)', 'pt-equipment-rental-manager' );
        }

        $labels = array(
            'awaiting_fulfilment' => __( 'Awaiting fulfilment', 'pt-equipment-rental-manager' ),
            'ready_for_collection' => __( 'Ready for collection', 'pt-equipment-rental-manager' ),
            'rented_out'           => __( 'Rented out', 'pt-equipment-rental-manager' ),
            'returned'             => __( 'Returned', 'pt-equipment-rental-manager' ),
            'cancelled'            => __( 'Cancelled', 'pt-equipment-rental-manager' ),
            'under_inspection'     => __( 'Under inspection (legacy status)', 'pt-equipment-rental-manager' ),
            'damaged'              => __( 'Damaged (legacy status)', 'pt-equipment-rental-manager' ),
            'overdue'              => __( 'Overdue (stored status)', 'pt-equipment-rental-manager' ),
        );

        return isset( $labels[ $state ] )
            ? $labels[ $state ]
            : sprintf( __( 'Unmapped status (%s)', 'pt-equipment-rental-manager' ), sanitize_key( $status ) );
    }

    /**
     * Return a label for the booking's stored status without remapping it.
     *
     * @param string $status Stored booking status.
     * @return string
     */
    private static function get_stored_booking_status_label( $status ) {

        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();
        $status   = sanitize_key( $status );

        return isset( $statuses[ $status ] )
            ? $statuses[ $status ]
            : sprintf( __( 'Unmapped status (%s)', 'pt-equipment-rental-manager' ), $status );
    }

    /**
     * Render listing pagination.
     *
     * @param array  $result Listing data.
     * @param string $search Search text.
     * @param string $status Status filter.
     * @return void
     */
    private static function render_pagination( $result, $search, $status ) {

        if ( 1 >= (int) $result['total_pages'] ) {
            return;
        }

        $args = array(
            'page'  => PT_ERM_Admin_Menu::BOOKINGS_SLUG,
            'paged' => 999999999,
        );
        if ( '' !== $search ) {
            $args['s'] = $search;
        }
        if ( '' !== $status ) {
            $args['status'] = $status;
        }

        $base = str_replace(
            '999999999',
            '%#%',
            add_query_arg( $args, admin_url( 'admin.php' ) )
        );
        $links = paginate_links(
            array(
                'base'      => $base,
                'format'    => '',
                'current'   => absint( $result['page'] ),
                'total'     => absint( $result['total_pages'] ),
                'type'      => 'list',
                'prev_text' => __( '&laquo; Previous', 'pt-equipment-rental-manager' ),
                'next_text' => __( 'Next &raquo;', 'pt-equipment-rental-manager' ),
            )
        );

        if ( $links ) {
            echo '<nav class="pt-erm-admin__pagination" aria-label="' . esc_attr__( 'Booking pages', 'pt-equipment-rental-manager' ) . '">' . wp_kses_post( $links ) . '</nav>';
        }
    }

    /**
     * Render an action result notice.
     *
     * @return void
     */
    private static function render_action_notice() {

        if ( empty( $_GET['notice'] ) || ! is_scalar( $_GET['notice'] ) ) {
            return;
        }

        $notice = sanitize_key( wp_unslash( $_GET['notice'] ) );

        if ( 'updated' === $notice ) {
            $class = 'notice-success';
            $text  = __( 'The rental item state was updated.', 'pt-equipment-rental-manager' );
        } elseif ( 'error' === $notice ) {
            $class = 'notice-error';
            $text  = __( 'The rental item state could not be updated.', 'pt-equipment-rental-manager' );
        } else {
            return;
        }
        ?>
        <div class="notice <?php echo esc_attr( $class ); ?> is-dismissible"><p><?php echo esc_html( $text ); ?></p></div>
        <?php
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

    /**
     * Format a saved amount without requiring WooCommerce to be active.
     *
     * @param float|string $amount Amount.
     * @param string       $currency Currency.
     * @return string
     */
    private static function format_price( $amount, $currency = '' ) {

        if ( function_exists( 'wc_price' ) ) {
            $args = $currency ? array( 'currency' => sanitize_text_field( $currency ) ) : array();
            return wp_strip_all_tags( wc_price( (float) $amount, $args ) );
        }

        return number_format_i18n( (float) $amount, 2 ) . ( $currency ? ' ' . sanitize_text_field( $currency ) : '' );
    }

    /**
     * Require booking viewing capability.
     *
     * @return void
     */
    private static function require_capability() {

        if ( ! current_user_can( 'pt_erm_view_bookings' ) ) {
            wp_die( esc_html__( 'You do not have permission to manage rental bookings.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }
    }
}