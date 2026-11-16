<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Tracks whether the current WooCommerce cart has been reviewed.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Cart_Review {

    /**
     * WooCommerce session key storing the reviewed cart fingerprint.
     */
    const SESSION_KEY = 'pt_erm_reviewed_cart_fingerprint';
    const SCHEDULE_SESSION_KEY = 'pt_erm_order_schedule';
    const MODE_SESSION_KEY = 'pt_erm_cart_scheduling_mode';

    /**
     * Whether this request has changed the cart after loading.
     *
     * @var bool
     */
    private static $cart_mutated_this_request = false;

    /**
     * Whether an order-level schedule error was already added this request.
     *
     * @var bool
     */
    private static $schedule_error_added = false;

    /**
     * Register cart-page review tracking.
     *
     * @return void
     */
    public static function init() {

        add_action(
            'wp',
            array( __CLASS__, 'mark_cart_as_reviewed' ),
            20
        );

        $mutation_hooks = array(
            'woocommerce_add_to_cart',
            'woocommerce_cart_item_removed',
            'woocommerce_cart_item_restored',
            'woocommerce_cart_emptied',
            'woocommerce_after_cart_item_quantity_update',
            'woocommerce_applied_coupon',
            'woocommerce_removed_coupon',
        );

        foreach ( $mutation_hooks as $hook ) {
            add_action(
                $hook,
                array( __CLASS__, 'invalidate_reviewed_cart' ),
                10,
                0
            );
        }

        add_filter(
            'woocommerce_get_cart_item_from_session',
            array( __CLASS__, 'restore_rental_cart_item' ),
            20,
            3
        );
        add_action(
            'woocommerce_before_cart_table',
            array( __CLASS__, 'render_shared_schedule_fields' )
        );
        add_action(
            'wp_loaded',
            array( __CLASS__, 'update_shared_schedule' ),
            19
        );
        add_action(
            'woocommerce_cart_item_removed',
            array( __CLASS__, 'clear_schedule_when_cart_has_no_rentals' ),
            20,
            2
        );
        add_action(
            'woocommerce_cart_emptied',
            array( __CLASS__, 'clear_shared_schedule' )
        );

        add_action(
            'woocommerce_check_cart_items',
            array( __CLASS__, 'validate_order_level_schedule' )
        );
        add_action(
            'woocommerce_checkout_process',
            array( __CLASS__, 'validate_order_level_schedule' ),
            2
        );
    }

    /**
     * Read the active mode's shared cart schedule, if one has been selected.
     *
     * @return array|false
     */
    public static function get_shared_schedule() {

        if (
            'order' !== self::get_scheduling_mode()
            || ! function_exists( 'WC' )
            || ! WC()
            || ! WC()->session
        ) {
            return false;
        }

        self::sync_session_mode();

        $schedule = WC()->session->get( self::SCHEDULE_SESSION_KEY, array() );

        if (
            ! is_array( $schedule )
            || ! isset( $schedule['start_date'], $schedule['end_date'] )
            || ! is_string( $schedule['start_date'] )
            || ! is_string( $schedule['end_date'] )
        ) {
            return false;
        }

        $rental_days = PT_ERM_Product_Rental_Settings::get_rental_days(
            $schedule['start_date'],
            $schedule['end_date']
        );

        if (
            ! $rental_days
            || $schedule['start_date'] < current_time( 'Y-m-d' )
        ) {
            return false;
        }

        return array(
            'start_date'  => $schedule['start_date'],
            'end_date'    => $schedule['end_date'],
            'rental_days' => $rental_days,
        );

    }

    /**
     * Reconcile a restored cart line with the currently configured mode.
     *
     * @param array  $cart_item Restored cart item.
     * @param array  $values    Cart item values from the session.
     * @param string $cart_item_key Cart item key.
     * @return array
     */
    public static function restore_rental_cart_item( $cart_item, $values, $cart_item_key ) {

        if (
            ! is_array( $cart_item )
            || empty( $cart_item['pt_erm_rental'] )
            || ! is_array( $cart_item['pt_erm_rental'] )
        ) {
            return $cart_item;
        }

        $mode           = self::get_scheduling_mode();
        $rental         = $cart_item['pt_erm_rental'];
        $original_rental = $rental;
        self::sync_session_mode();

        if (
            empty( $rental['scheduling_mode'] )
            || $mode !== $rental['scheduling_mode']
        ) {
            $rental['scheduling_mode']     = $mode;
            $rental['start_date']          = '';
            $rental['end_date']            = '';
            $rental['rental_days']         = 0;
            $rental['schedule_invalidated'] = true;
        } elseif ( 'order' === $mode ) {
            $schedule = self::get_shared_schedule();

            if ( is_array( $schedule ) ) {
                $rental['start_date']          = $schedule['start_date'];
                $rental['end_date']            = $schedule['end_date'];
                $rental['rental_days']         = $schedule['rental_days'];
                $rental['schedule_invalidated'] = false;
            } else {
                $rental['start_date']  = '';
                $rental['end_date']    = '';
                $rental['rental_days'] = 0;
            }
        } elseif ( ! empty( $rental['schedule_invalidated'] ) ) {
            $rental['start_date']  = '';
            $rental['end_date']    = '';
            $rental['rental_days'] = 0;
        }

        if (
            $rental !== $original_rental
            && function_exists( 'WC' )
            && WC()
            && WC()->session
        ) {
            WC()->session->set( 'cart_totals', null );
        }

        $cart_item['pt_erm_rental'] = $rental;

        return $cart_item;

    }

    /**
     * Render one shared date selector inside WooCommerce's existing cart form.
     *
     * @return void
     */
    public static function render_shared_schedule_fields() {

        if (
            'order' !== self::get_scheduling_mode()
            || ! function_exists( 'WC' )
            || ! WC()
            || ! WC()->cart
        ) {
            return;
        }

        $has_rental = false;
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if ( ! empty( $cart_item['pt_erm_rental'] ) ) {
                $has_rental = true;
                break;
            }
        }

        if ( ! $has_rental ) {
            return;
        }

        self::sync_session_mode();
        $schedule = self::get_shared_schedule();
        $start    = is_array( $schedule ) ? $schedule['start_date'] : '';
        $end      = is_array( $schedule ) ? $schedule['end_date'] : '';
        $today    = current_time( 'Y-m-d' );
        ?>
        <section class="pt-erm-order-schedule">
            <h2><?php esc_html_e( 'Schedule Your Rental Order', 'pt-equipment-rental-manager' ); ?></h2>
            <p><?php esc_html_e( 'Choose one collection and return date for every rental item in your cart.', 'pt-equipment-rental-manager' ); ?></p>
            <p class="form-row">
                <label for="pt_erm_order_start_date"><?php esc_html_e( 'Collection Date', 'pt-equipment-rental-manager' ); ?></label>
                <input
                    type="date"
                    id="pt_erm_order_start_date"
                    name="pt_erm_order_start_date"
                    min="<?php echo esc_attr( $today ); ?>"
                    value="<?php echo esc_attr( $start ); ?>"
                    required
                >
            </p>
            <p class="form-row">
                <label for="pt_erm_order_end_date"><?php esc_html_e( 'Return Date', 'pt-equipment-rental-manager' ); ?></label>
                <input
                    type="date"
                    id="pt_erm_order_end_date"
                    name="pt_erm_order_end_date"
                    min="<?php echo esc_attr( $today ); ?>"
                    value="<?php echo esc_attr( $end ); ?>"
                    required
                >
            </p>
            <?php wp_nonce_field( 'pt_erm_update_order_schedule', 'pt_erm_order_schedule_nonce' ); ?>
            <button type="submit" class="button" name="pt_erm_update_order_schedule" value="1">
                <?php esc_html_e( 'Apply Dates to All Rentals', 'pt-equipment-rental-manager' ); ?>
            </button>
        </section>
        <?php

    }

    /**
     * Validate and apply shared rental dates submitted from the cart.
     *
     * @return void
     */
    public static function update_shared_schedule() {

        if ( ! isset( $_POST['pt_erm_update_order_schedule'] ) ) {
            return;
        }

        if (
            'order' !== self::get_scheduling_mode()
            || ! function_exists( 'WC' )
            || ! WC()
            || ! WC()->cart
            || ! WC()->session
        ) {
            wc_add_notice(
                __( 'The rental scheduling mode changed. Reload your cart and select dates again.', 'pt-equipment-rental-manager' ),
                'error'
            );
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }

        $nonce = isset( $_POST['pt_erm_order_schedule_nonce'] ) && is_string( $_POST['pt_erm_order_schedule_nonce'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_order_schedule_nonce'] ) )
            : '';

        if ( ! wp_verify_nonce( $nonce, 'pt_erm_update_order_schedule' ) ) {
            wc_add_notice(
                __( 'Your rental schedule could not be updated. Please reload the cart and try again.', 'pt-equipment-rental-manager' ),
                'error'
            );
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }

        $start_date = isset( $_POST['pt_erm_order_start_date'] ) && is_string( $_POST['pt_erm_order_start_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_order_start_date'] ) )
            : '';
        $end_date = isset( $_POST['pt_erm_order_end_date'] ) && is_string( $_POST['pt_erm_order_end_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_order_end_date'] ) )
            : '';
        $rental_days = PT_ERM_Product_Rental_Settings::get_rental_days(
            $start_date,
            $end_date
        );

        if ( ! $rental_days || $start_date < current_time( 'Y-m-d' ) ) {
            wc_add_notice(
                __( 'Enter a valid collection date and a return date after it.', 'pt-equipment-rental-manager' ),
                'error'
            );
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }

        $cart      = WC()->cart;
        $has_rental = false;

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            if (
                empty( $cart_item['pt_erm_rental'] )
                || ! is_array( $cart_item['pt_erm_rental'] )
            ) {
                continue;
            }

            $has_rental = true;
            $cart_item['pt_erm_rental']['start_date']          = $start_date;
            $cart_item['pt_erm_rental']['end_date']            = $end_date;
            $cart_item['pt_erm_rental']['rental_days']         = $rental_days;
            $cart_item['pt_erm_rental']['scheduling_mode']    = 'order';
            $cart_item['pt_erm_rental']['schedule_invalidated'] = false;
            $cart->cart_contents[ $cart_item_key ] = $cart_item;
        }

        if ( ! $has_rental ) {
            wc_add_notice(
                __( 'There are no rental items in your cart to schedule.', 'pt-equipment-rental-manager' ),
                'error'
            );
            wp_safe_redirect( wc_get_cart_url() );
            exit;
        }

        WC()->session->set( self::MODE_SESSION_KEY, 'order' );
        WC()->session->set(
            self::SCHEDULE_SESSION_KEY,
            array(
                'start_date' => $start_date,
                'end_date'   => $end_date,
            )
        );
        $cart->calculate_totals();
        self::invalidate_reviewed_cart();

        wc_add_notice(
            __( 'The selected dates were applied to all rental items.', 'pt-equipment-rental-manager' ),
            'success'
        );
        wp_safe_redirect( wc_get_cart_url() );
        exit;

    }

    /**
     * Clear shared dates when no rental items remain in the cart.
     *
     * @param string  $cart_item_key Removed cart item key.
     * @param WC_Cart $cart          Updated cart.
     * @return void
     */
    public static function clear_schedule_when_cart_has_no_rentals( $cart_item_key, $cart ) {

        if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
            return;
        }

        foreach ( $cart->get_cart() as $cart_item ) {
            if ( ! empty( $cart_item['pt_erm_rental'] ) ) {
                return;
            }
        }

        self::clear_shared_schedule();

    }

    /**
     * Clear the shared schedule after the cart is emptied.
     *
     * @return void
     */
    public static function clear_shared_schedule() {

        if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
            return;
        }

        WC()->session->set( self::SCHEDULE_SESSION_KEY, array() );
        WC()->session->set( self::MODE_SESSION_KEY, self::get_scheduling_mode() );

    }

    /**
     * Return the configured scheduling mode.
     *
     * @return string
     */
    private static function get_scheduling_mode() {

        return class_exists( 'PT_ERM_Admin_Settings' )
            ? PT_ERM_Admin_Settings::get_scheduling_mode()
            : 'item';

    }

    /**
     * Clear shared schedule data if the configured mode changed.
     *
     * @return void
     */
    private static function sync_session_mode() {

        if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
            return;
        }

        $mode = self::get_scheduling_mode();

        if ( WC()->session->get( self::MODE_SESSION_KEY, '' ) !== $mode ) {
            WC()->session->set( self::SCHEDULE_SESSION_KEY, array() );
            WC()->session->set( self::MODE_SESSION_KEY, $mode );
            WC()->session->set( 'cart_totals', null );
        }

    }

    /**
     * Require cart rental lines to match the configured scheduling mode.
     *
     * @return void
     */
    public static function validate_order_level_schedule() {

        if (
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            self::$schedule_error_added
        ) {
            return;
        }

        $mode       = self::get_scheduling_mode();
        $schedule   = null;
        $has_rental = false;

        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if (
                ! is_array( $cart_item ) ||
                empty( $cart_item['pt_erm_rental'] ) ||
                ! is_array( $cart_item['pt_erm_rental'] )
            ) {
                continue;
            }

            $rental = $cart_item['pt_erm_rental'];

            if (
                empty( $rental['scheduling_mode'] )
                || $mode !== $rental['scheduling_mode']
                || ! empty( $rental['schedule_invalidated'] )
            ) {
                self::add_order_schedule_error( $mode );
                return;
            }

            if ( 'item' === $mode ) {
                continue;
            }

            if (
                empty( $rental['start_date'] ) ||
                empty( $rental['end_date'] ) ||
                empty( $rental['rental_days'] )
            ) {
                self::add_order_schedule_error( $mode );
                return;
            }

            $line_schedule = array(
                'start_date'  => (string) $rental['start_date'],
                'end_date'    => (string) $rental['end_date'],
                'rental_days' => absint( $rental['rental_days'] ),
            );

            if ( ! $has_rental ) {
                $schedule  = $line_schedule;
                $has_rental = true;
                continue;
            }

            if ( $schedule !== $line_schedule ) {
                self::add_order_schedule_error( $mode );
                return;
            }
        }
    }

    /**
     * Add the shared schedule validation notice once per request.
     *
     * @param string $mode Active scheduling mode.
     * @return void
     */
    private static function add_order_schedule_error( $mode ) {

        $message = 'order' === $mode
            ? __( 'Choose one collection date and return date for all rental items in the cart before continuing.', 'pt-equipment-rental-manager' )
            : __( 'The scheduling mode changed after these rental items were added. Remove the affected items and add them again from their product pages to select individual dates.', 'pt-equipment-rental-manager' );

        wc_add_notice(
            $message,
            'error'
        );
        self::$schedule_error_added = true;
    }

    /**
     * Invalidate the reviewed cart after any relevant cart mutation.
     *
     * @return void
     */
    public static function invalidate_reviewed_cart() {

        self::$cart_mutated_this_request = true;

        if (
            function_exists( 'WC' ) &&
            WC() &&
            WC()->session
        ) {
            WC()->session->set( self::SESSION_KEY, '' );
            self::sync_session_mode();
        }
    }

    /**
     * Record the current non-empty cart when the cart page is visited.
     *
     * @return void
     */
    public static function mark_cart_as_reviewed() {

        if ( self::$cart_mutated_this_request ) {
            self::invalidate_reviewed_cart();
            return;
        }

        if (
            is_admin() ||
            ! function_exists( 'is_cart' ) ||
            ! is_cart() ||
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            ! WC()->session
        ) {
            return;
        }

        $fingerprint = self::get_cart_fingerprint();

        if ( false === $fingerprint ) {
            WC()->session->set( self::SESSION_KEY, '' );
            return;
        }

        WC()->session->set( self::SESSION_KEY, $fingerprint );
    }

    /**
     * Check whether the current cart matches the last reviewed cart.
     *
     * @return bool
     */
    public static function has_reviewed_current_cart() {

        if ( self::$cart_mutated_this_request ) {
            return false;
        }

        if (
            ! function_exists( 'WC' ) ||
            ! WC() ||
            ! WC()->cart ||
            ! WC()->session
        ) {
            return false;
        }

        $fingerprint = self::get_cart_fingerprint();

        $reviewed_fingerprint = WC()->session->get( self::SESSION_KEY, '' );

        if ( false === $fingerprint ) {
            return false;
        }

        if (
            ! is_string( $reviewed_fingerprint ) ||
            '' === $reviewed_fingerprint
        ) {
            return false;
        }

        if ( ! hash_equals( $reviewed_fingerprint, $fingerprint ) ) {
            return false;
        }

        return true;
    }

    /**
     * Create a stable fingerprint of items and rental terms in the cart.
     *
     * @return string|false False when the cart is empty or cannot be encoded.
     */
    private static function get_cart_fingerprint() {

        $cart_items = WC()->cart->get_cart();

        if ( empty( $cart_items ) || ! is_array( $cart_items ) ) {
            return false;
        }

        ksort( $cart_items, SORT_STRING );

        $fingerprint_items = array();

        foreach ( $cart_items as $cart_item_key => $cart_item ) {

            if ( ! is_array( $cart_item ) ) {
                continue;
            }

            $variation = isset( $cart_item['variation'] ) &&
                is_array( $cart_item['variation'] )
                ? $cart_item['variation']
                : array();

            if ( $variation ) {
                ksort( $variation, SORT_STRING );
            }

            $rental = isset( $cart_item['pt_erm_rental'] ) &&
                is_array( $cart_item['pt_erm_rental'] )
                ? $cart_item['pt_erm_rental']
                : array();

            ksort( $rental, SORT_STRING );

            $fingerprint_items[ (string) $cart_item_key ] = array(
                'product_id'   => isset( $cart_item['product_id'] )
                    ? absint( $cart_item['product_id'] )
                    : 0,
                'variation_id' => isset( $cart_item['variation_id'] )
                    ? absint( $cart_item['variation_id'] )
                    : 0,
                'variation'    => $variation,
                'quantity'     => isset( $cart_item['quantity'] )
                    ? (string) $cart_item['quantity']
                    : '',
                'rental'       => $rental,
            );
        }

        if ( empty( $fingerprint_items ) ) {
            return false;
        }

        $encoded_items = wp_json_encode( $fingerprint_items );

        if ( ! is_string( $encoded_items ) ) {
            return false;
        }

        return hash( 'sha256', $encoded_items );
    }

}
