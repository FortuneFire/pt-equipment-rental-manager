<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adds independent rental lifecycle management to WooCommerce orders.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Order_Rental_Management {

    /**
     * Rental status filter query argument.
     */
    const FILTER_QUERY_ARG = 'pt_erm_rental_status';

    /**
     * Register WooCommerce order administration hooks.
     *
     * @return void
     */
    public static function init() {

        add_action(
            'woocommerce_admin_order_data_after_order_details',
            array( __CLASS__, 'render_order_panel' )
        );
        add_action(
            'admin_post_pt_erm_update_rental_status',
            array( __CLASS__, 'update_rental_status' )
        );
        add_action(
            'admin_notices',
            array( __CLASS__, 'render_admin_notice' )
        );
        add_action(
            'admin_enqueue_scripts',
            array( __CLASS__, 'enqueue_assets' )
        );

        add_filter(
            'manage_edit-shop_order_columns',
            array( __CLASS__, 'add_rental_status_column' ),
            20
        );
        add_filter(
            'manage_woocommerce_page_wc-orders_columns',
            array( __CLASS__, 'add_rental_status_column' ),
            20
        );

        add_action(
            'manage_shop_order_posts_custom_column',
            array( __CLASS__, 'render_legacy_order_column' ),
            20,
            2
        );
        add_action(
            'manage_woocommerce_page_wc-orders_custom_column',
            array( __CLASS__, 'render_hpos_order_column' ),
            20,
            2
        );

        add_action(
            'restrict_manage_posts',
            array( __CLASS__, 'render_legacy_status_filter' ),
            20,
            2
        );
        add_action(
            'woocommerce_order_list_table_restrict_manage_orders',
            array( __CLASS__, 'render_hpos_status_filter' ),
            20,
            2
        );

        add_filter(
            'request',
            array( __CLASS__, 'filter_legacy_order_query' ),
            20
        );
        add_filter(
            'woocommerce_order_list_table_prepare_items_query_args',
            array( __CLASS__, 'filter_hpos_order_query' ),
            20
        );

    }

    /**
     * Render rental information on orders associated with a booking.
     *
     * @param WC_Order $order WooCommerce order.
     * @return void
     */
    public static function render_order_panel( $order ) {

        if (
            ! current_user_can( 'pt_erm_view_bookings' ) ||
            ! $order instanceof WC_Order
        ) {
            return;
        }

        $booking = PT_ERM_Booking_Repository::get_booking_by_order_id(
            $order->get_id()
        );

        if (
            ! is_array( $booking ) ||
            absint( $booking['customer_id'] ) !== absint( $order->get_customer_id() )
        ) {
            return;
        }

        $can_manage = current_user_can( 'pt_erm_manage_bookings' );

        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();
        $status   = sanitize_key( $booking['booking_status'] );
        $label    = isset( $statuses[ $status ] )
            ? $statuses[ $status ]
            : __( 'Unknown rental status', 'pt-equipment-rental-manager' );
        $status_class = sanitize_html_class( $status );
        $last_event = PT_ERM_Booking_Repository::get_latest_status_event(
            $booking['id']
        );

        ?>
        <section class="pt-erm-rental-management">
            <h2><?php esc_html_e( 'Rental Management', 'pt-equipment-rental-manager' ); ?></h2>
            <p class="pt-erm-rental-management__description">
                <?php esc_html_e(
                    'Rental status tracks equipment rental progress and is separate from WooCommerce order and payment status.',
                    'pt-equipment-rental-manager'
                ); ?>
            </p>

            <p>
                <strong><?php esc_html_e( 'Rental Status:', 'pt-equipment-rental-manager' ); ?></strong>
                <span class="pt-erm-rental-status-badge pt-erm-rental-status--<?php echo esc_attr( $status_class ); ?>">
                    <?php echo esc_html( $label ); ?>
                </span>
            </p>

            <p>
                <strong><?php esc_html_e( 'Booking Number:', 'pt-equipment-rental-manager' ); ?></strong>
                <?php echo esc_html( $booking['booking_number'] ); ?>
            </p>

            <?php if ( ! empty( $booking['items'] ) ) : ?>
                <div class="pt-erm-rental-management__items">
                    <strong><?php esc_html_e( 'Rental Items and Dates:', 'pt-equipment-rental-manager' ); ?></strong>
                    <ul>
                        <?php foreach ( $booking['items'] as $item ) : ?>
                            <li>
                                <span><?php echo esc_html( $item['product_name'] ); ?></span>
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
                </div>
            <?php endif; ?>

            <?php if ( is_array( $last_event ) ) : ?>
                <p>
                    <strong><?php esc_html_e( 'Last Rental Status Change:', 'pt-equipment-rental-manager' ); ?></strong>
                    <?php
                    echo esc_html(
                        mysql2date(
                            get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
                            $last_event['created_at']
                        )
                    );
                    ?>
                    <?php
                    printf(
                        /* translators: %s: administrator display name */
                        esc_html__( 'by %s', 'pt-equipment-rental-manager' ),
                        esc_html(
                            ! empty( $last_event['actor_name'] )
                                ? $last_event['actor_name']
                                : __( 'Unknown administrator', 'pt-equipment-rental-manager' )
                        )
                    );
                    ?>
                </p>
            <?php elseif ( is_wp_error( $last_event ) ) : ?>
                <p><?php esc_html_e( 'Rental status history is currently unavailable.', 'pt-equipment-rental-manager' ); ?></p>
            <?php endif; ?>

            <?php if ( $can_manage ) : ?>
                <form
                    class="pt-erm-rental-management__form"
                    method="post"
                    action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                >
                    <input type="hidden" name="action" value="pt_erm_update_rental_status">
                    <input type="hidden" name="order_id" value="<?php echo esc_attr( $order->get_id() ); ?>">
                    <?php
                    wp_nonce_field(
                        'pt_erm_update_rental_status_' . $order->get_id(),
                        'pt_erm_rental_status_nonce'
                    );
                    ?>
                    <label for="pt-erm-rental-status">
                        <?php esc_html_e( 'Change Rental Status', 'pt-equipment-rental-manager' ); ?>
                    </label>
                    <select id="pt-erm-rental-status" name="rental_status">
                        <?php foreach ( $statuses as $value => $status_label ) : ?>
                            <option
                                value="<?php echo esc_attr( $value ); ?>"
                                <?php selected( $status, $value ); ?>
                            >
                                <?php echo esc_html( $status_label ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php
                    submit_button(
                        __( 'Update Rental Status', 'pt-equipment-rental-manager' ),
                        'secondary',
                        'submit',
                        false
                    );
                    ?>
                </form>
            <?php endif; ?>
        </section>
        <?php

    }

    /**
     * Validate and persist a rental status change.
     *
     * @return void
     */
    public static function update_rental_status() {

        if ( ! current_user_can( 'pt_erm_manage_bookings' ) ) {
            wp_die(
                esc_html__( 'You are not allowed to manage rental status.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }

        $order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] )
            ? absint( wp_unslash( $_POST['order_id'] ) )
            : 0;
        $status = isset( $_POST['rental_status'] ) && is_scalar( $_POST['rental_status'] )
            ? sanitize_key( wp_unslash( $_POST['rental_status'] ) )
            : '';
        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();

        if (
            ! $order_id ||
            ! isset( $statuses[ $status ] )
        ) {
            wp_die(
                esc_html__( 'The rental status update request is invalid.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 400 )
            );
        }

        check_admin_referer(
            'pt_erm_update_rental_status_' . $order_id,
            'pt_erm_rental_status_nonce'
        );

        $order = wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order ) {
            wp_die(
                esc_html__( 'The WooCommerce order could not be found.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $booking = PT_ERM_Booking_Repository::get_booking_by_order_id( $order_id );

        if ( is_wp_error( $booking ) ) {
            wp_die(
                esc_html__( 'The rental booking could not be loaded. Please try again.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 500 )
            );
        }

        if (
            ! is_array( $booking ) ||
            absint( $booking['woocommerce_order_id'] ) !== $order_id ||
            absint( $booking['customer_id'] ) !== absint( $order->get_customer_id() )
        ) {
            wp_die(
                esc_html__( 'The rental booking could not be found for this order.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 404 )
            );
        }

        $updated = PT_ERM_Booking_Repository::update_booking_status(
            $booking['id'],
            $order_id,
            $status,
            get_current_user_id()
        );

        $notice = is_wp_error( $updated ) || ! $updated
            ? 'error'
            : 'updated';

        self::redirect_to_order( $order, $notice );

    }

    /**
     * Insert the Rental Status column without replacing WooCommerce columns.
     *
     * @param array $columns Existing order columns.
     * @return array
     */
    public static function add_rental_status_column( $columns ) {

        if ( ! is_array( $columns ) || isset( $columns['pt_erm_rental_status'] ) ) {
            return $columns;
        }

        $insert_after = isset( $columns['order_status'] )
            ? 'order_status'
            : ( isset( $columns['status'] ) ? 'status' : '' );

        if ( '' === $insert_after ) {
            $columns['pt_erm_rental_status'] = __( 'Rental Status', 'pt-equipment-rental-manager' );
            return $columns;
        }

        $updated_columns = array();

        foreach ( $columns as $key => $label ) {
            $updated_columns[ $key ] = $label;

            if ( $insert_after === $key ) {
                $updated_columns['pt_erm_rental_status'] = __(
                    'Rental Status',
                    'pt-equipment-rental-manager'
                );
            }
        }

        return $updated_columns;

    }

    /**
     * Render the legacy order list rental status cell.
     *
     * @param string $column  Column name.
     * @param int    $order_id Order ID.
     * @return void
     */
    public static function render_legacy_order_column( $column, $order_id ) {

        if ( 'pt_erm_rental_status' !== $column ) {
            return;
        }

        self::render_order_status_cell( absint( $order_id ) );

    }

    /**
     * Render the HPOS order list rental status cell.
     *
     * @param string        $column Column name.
     * @param WC_Order|int  $order  Order object or ID.
     * @return void
     */
    public static function render_hpos_order_column( $column, $order ) {

        if ( 'pt_erm_rental_status' !== $column ) {
            return;
        }

        $order_id = $order instanceof WC_Order
            ? $order->get_id()
            : absint( $order );

        self::render_order_status_cell( $order_id );

    }

    /**
     * Add the status selector to the legacy orders list.
     *
     * @param string $post_type Current post type.
     * @param string $which     Filter position.
     * @return void
     */
    public static function render_legacy_status_filter( $post_type, $which = '' ) {

        if ( 'shop_order' !== $post_type ) {
            return;
        }

        self::render_status_filter_control( $which );

    }

    /**
     * Add the status selector to the HPOS orders list.
     *
     * @param string $order_type Order type.
     * @param string $which      Filter position.
     * @return void
     */
    public static function render_hpos_status_filter( $order_type, $which = '' ) {

        if ( 'shop_order' !== $order_type ) {
            return;
        }

        self::render_status_filter_control( $which );

    }

    /**
     * Apply the booking status filter to legacy order list queries.
     *
     * @param array $query_vars WordPress query variables.
     * @return array
     */
    public static function filter_legacy_order_query( $query_vars ) {

        if (
            ! is_admin() ||
            ! is_array( $query_vars ) ||
            ! isset( $query_vars['post_type'] ) ||
            'shop_order' !== $query_vars['post_type']
        ) {
            return $query_vars;
        }

        $status = self::get_requested_status_filter();

        if ( null === $status ) {
            return $query_vars;
        }

        $order_ids = PT_ERM_Booking_Repository::get_order_ids_by_status( $status );

        $query_vars['post__in'] = self::intersect_order_ids(
            $order_ids,
            isset( $query_vars['post__in'] ) ? $query_vars['post__in'] : array()
        );

        return $query_vars;

    }

    /**
     * Apply the booking status filter to HPOS order list queries.
     *
     * @param array $query_args WooCommerce order query arguments.
     * @return array
     */
    public static function filter_hpos_order_query( $query_args ) {

        $screen = get_current_screen();

        if (
            ! is_admin() ||
            ! is_array( $query_args ) ||
            ! $screen ||
            'woocommerce_page_wc-orders' !== $screen->id
        ) {
            return $query_args;
        }

        $status = self::get_requested_status_filter();

        if ( null === $status ) {
            return $query_args;
        }

        $order_ids = PT_ERM_Booking_Repository::get_order_ids_by_status( $status );

        $query_args['include'] = self::intersect_order_ids(
            $order_ids,
            isset( $query_args['include'] ) ? $query_args['include'] : array()
        );

        return $query_args;

    }

    /**
     * Render a rental status badge or the non-rental marker.
     *
     * @param int $order_id WooCommerce order ID.
     * @return void
     */
    private static function render_order_status_cell( $order_id ) {

        $order = wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order ) {
            echo '&mdash;';
            return;
        }

        $booking = PT_ERM_Booking_Repository::get_booking_by_order_id(
            $order->get_id()
        );

        if ( ! is_array( $booking ) ) {
            if ( is_wp_error( $booking ) ) {
                echo esc_html__( 'Rental status unavailable', 'pt-equipment-rental-manager' );
                return;
            }

            echo '&mdash;';
            return;
        }

        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();
        $status   = sanitize_key( $booking['booking_status'] );
        $label    = isset( $statuses[ $status ] )
            ? $statuses[ $status ]
            : __( 'Unknown rental status', 'pt-equipment-rental-manager' );

        printf(
            '<span class="pt-erm-rental-status-badge pt-erm-rental-status--%1$s">%2$s</span>',
            esc_attr( sanitize_html_class( $status ) ),
            esc_html( $label )
        );

    }

    /**
     * Render the rental-status dropdown filter.
     *
     * @param string $which Filter position.
     * @return void
     */
    private static function render_status_filter_control( $which ) {

        if ( '' !== $which && 'top' !== $which ) {
            return;
        }

        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();
        $selected = self::get_requested_status_filter();

        ?>
        <label class="screen-reader-text" for="pt-erm-rental-status-filter">
            <?php esc_html_e( 'Filter by rental status', 'pt-equipment-rental-manager' ); ?>
        </label>
        <select
            id="pt-erm-rental-status-filter"
            name="<?php echo esc_attr( self::FILTER_QUERY_ARG ); ?>"
        >
            <option value=""><?php esc_html_e( 'All rental statuses', 'pt-equipment-rental-manager' ); ?></option>
            <?php foreach ( $statuses as $value => $label ) : ?>
                <option
                    value="<?php echo esc_attr( $value ); ?>"
                    <?php selected( $selected, $value ); ?>
                >
                    <?php echo esc_html( $label ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php

    }

    /**
     * Read and validate the requested rental-status filter.
     *
     * @return string|null Null means no filter was requested.
     */
    private static function get_requested_status_filter() {

        if (
            ! isset( $_GET[ self::FILTER_QUERY_ARG ] ) ||
            ! is_scalar( $_GET[ self::FILTER_QUERY_ARG ] )
        ) {
            return null;
        }

        $status   = sanitize_key( wp_unslash( $_GET[ self::FILTER_QUERY_ARG ] ) );
        $statuses = PT_ERM_Booking_Repository::get_rental_statuses();

        return isset( $statuses[ $status ] ) ? $status : '';

    }

    /**
     * Restrict filtered order IDs while preserving any existing ID constraint.
     *
     * @param array|WP_Error $filtered_ids IDs matching rental status.
     * @param mixed         $existing_ids Existing order ID constraint.
     * @return array
     */
    private static function intersect_order_ids( $filtered_ids, $existing_ids ) {

        if ( ! is_array( $filtered_ids ) || empty( $filtered_ids ) ) {
            return array( 0 );
        }

        if ( null === $existing_ids || array() === $existing_ids || '' === $existing_ids ) {
            return $filtered_ids;
        }

        $existing_ids = is_array( $existing_ids )
            ? $existing_ids
            : array( $existing_ids );

        $existing_ids = array_map( 'absint', $existing_ids );
        $matching_ids = array_values(
            array_intersect( $filtered_ids, $existing_ids )
        );

        return empty( $matching_ids ) ? array( 0 ) : $matching_ids;

    }

    /**
     * Redirect back to the order edit screen with a result notice.
     *
     * @param WC_Order $order  WooCommerce order.
     * @param string   $notice Notice key.
     * @return void
     */
    private static function redirect_to_order( $order, $notice ) {

        wp_safe_redirect(
            add_query_arg(
                array(
                    'pt_erm_rental_notice' => $notice,
                ),
                $order->get_edit_order_url()
            )
        );
        exit;

    }

    /**
     * Display an administrator-facing update result.
     *
     * @return void
     */
    public static function render_admin_notice() {

        if (
            ! current_user_can( 'pt_erm_manage_bookings' ) ||
            ! isset( $_GET['pt_erm_rental_notice'] ) ||
            ! is_scalar( $_GET['pt_erm_rental_notice'] )
        ) {
            return;
        }

        $notice = sanitize_key( wp_unslash( $_GET['pt_erm_rental_notice'] ) );

        if ( 'updated' === $notice ) {
            $class   = 'notice-success';
            $message = __( 'Rental status updated.', 'pt-equipment-rental-manager' );
        } elseif ( 'error' === $notice ) {
            $class   = 'notice-error';
            $message = __( 'Rental status could not be updated.', 'pt-equipment-rental-manager' );
        } else {
            return;
        }

        printf(
            '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr( $class ),
            esc_html( $message )
        );

    }

    /**
     * Enqueue rental styling only on WooCommerce order administration screens.
     *
     * @return void
     */
    public static function enqueue_assets() {

        $screen = get_current_screen();

        if (
            ! $screen ||
            ! in_array(
                $screen->id,
                array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ),
                true
            )
        ) {
            return;
        }

        $style_path = PT_ERM_PATH . 'assets/css/admin-rental-orders.css';
        $version    = file_exists( $style_path )
            ? filemtime( $style_path )
            : PT_ERM_VERSION;

        wp_enqueue_style(
            'pt-erm-admin-rental-orders',
            PT_ERM_URL . 'assets/css/admin-rental-orders.css',
            array(),
            $version
        );

    }

}