<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adds rental settings and customer-facing rental functionality.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Product_Rental_Settings {

    /**
     * Prefix for per-user capacity validation notices.
     */
    const CAPACITY_SAVE_ERROR_TRANSIENT = 'pt_erm_capacity_save_error_';

    /**
     * Register product settings and rental functionality.
     */
    public static function init() {

        // Product administration.
        add_action(
            'woocommerce_product_options_general_product_data',
            array( __CLASS__, 'add_product_fields' )
        );

        add_action(
            'woocommerce_admin_process_product_object',
            array( __CLASS__, 'save_product_fields' )
        );

        add_action(
            'admin_notices',
            array( __CLASS__, 'render_capacity_save_error' )
        );

        // Customer-facing assets.
        add_action(
            'wp_enqueue_scripts',
            array( __CLASS__, 'enqueue_assets' )
        );

        // Customer-facing product display.
        add_action(
            'wp',
            array( __CLASS__, 'remove_standard_add_to_cart' ),
            20
        );

        add_filter(
            'woocommerce_get_price_html',
            array( __CLASS__, 'filter_product_price' ),
            10,
            2
        );

        add_filter(
            'woocommerce_is_purchasable',
            array( __CLASS__, 'filter_rental_product_purchasable' ),
            10,
            2
        );

        add_action(
            'woocommerce_single_product_summary',
            array( __CLASS__, 'replace_single_add_to_cart' ),
            29
        );

        add_filter(
            'woocommerce_loop_add_to_cart_link',
            array( __CLASS__, 'filter_loop_add_to_cart' ),
            10,
            3
        );

        // Rental cart functionality.
        add_filter(
            'woocommerce_add_to_cart_validation',
            array( __CLASS__, 'validate_rental_dates' ),
            10,
            2
        );

        add_filter(
            'woocommerce_add_cart_item_data',
            array( __CLASS__, 'add_rental_cart_data' ),
            10,
            2
        );

        add_action(
            'woocommerce_before_calculate_totals',
            array( __CLASS__, 'set_rental_cart_price' )
        );

        add_filter(
            'woocommerce_get_item_data',
            array( __CLASS__, 'display_rental_cart_data' ),
            10,
            2
        );

        add_action(
            'woocommerce_checkout_create_order_line_item',
            array( __CLASS__, 'save_rental_order_item_data' ),
            10,
            4
        );

    }

    /**
     * Add rental settings to WooCommerce product administration.
     */
    public static function add_product_fields() {

        echo '<div class="options_group">';

        woocommerce_wp_checkbox(
            array(
                'id'          => '_pt_erm_is_rentable',
                'label'       => 'Enable Equipment Rental',
                'description' => 'Allow customers to rent this product.',
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'                => '_pt_erm_daily_rate',
                'label'             => 'Daily Rental Rate',
                'description'       => 'Rental price per day.',
                'type'              => 'number',
                'desc_tip'          => true,
                'custom_attributes' => array(
                    'min'  => '0',
                    'step' => '0.01',
                ),
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'                => PT_ERM_Rental_Availability::CAPACITY_META_KEY,
                'label'             => __( 'Rental Stock Quantity', 'pt-equipment-rental-manager' ),
                'description'       => __( 'Total number of units available for rental. Separate from WooCommerce stock. Configure this before accepting rental orders; zero means unavailable.', 'pt-equipment-rental-manager' ),
                'type'              => 'number',
                'desc_tip'          => true,
                'custom_attributes' => array(
                    'min'  => '0',
                    'step' => '1',
                ),
            )
        );

        echo '</div>';

    }

    /**
     * Save rental settings.
     *
     * @param WC_Product $product WooCommerce product.
     */
    public static function save_product_fields( $product ) {

        if (
            ! $product instanceof WC_Product ||
            ! current_user_can( 'edit_post', $product->get_id() ) ||
            empty( $_POST['woocommerce_meta_nonce'] ) ||
            ! is_scalar( $_POST['woocommerce_meta_nonce'] ) ||
            ! wp_verify_nonce(
                wp_unslash( $_POST['woocommerce_meta_nonce'] ),
                'woocommerce_save_data'
            )
        ) {
            return;
        }

        $is_rentable = isset( $_POST['_pt_erm_is_rentable'] )
            ? 'yes'
            : 'no';

        $daily_rate = isset( $_POST['_pt_erm_daily_rate'] )
            ? wc_format_decimal(
                wp_unslash( $_POST['_pt_erm_daily_rate'] )
            )
            : '';

        if ( '' !== $daily_rate && (float) $daily_rate < 0 ) {
            $daily_rate = '0';
        }

        $product->update_meta_data(
            '_pt_erm_is_rentable',
            $is_rentable
        );

        $product->update_meta_data(
            '_pt_erm_daily_rate',
            $daily_rate
        );

        if ( array_key_exists( PT_ERM_Rental_Availability::CAPACITY_META_KEY, $_POST ) ) {
            $capacity_value = $_POST[ PT_ERM_Rental_Availability::CAPACITY_META_KEY ];

            if ( ! is_scalar( $capacity_value ) ) {
                self::add_capacity_save_error();
                return;
            }

            $capacity_value = trim( (string) wp_unslash( $capacity_value ) );

            if ( '' === $capacity_value ) {
                $product->delete_meta_data( PT_ERM_Rental_Availability::CAPACITY_META_KEY );
            } elseif (
                ! preg_match( '/^(0|[1-9][0-9]*)$/D', $capacity_value ) ||
                (float) $capacity_value > 2147483647
            ) {
                self::add_capacity_save_error();
                return;
            } else {
                $product->update_meta_data(
                    PT_ERM_Rental_Availability::CAPACITY_META_KEY,
                    (int) $capacity_value
                );
            }
        }

    }

    /**
     * Add an explicit WooCommerce product-save validation error.
     *
     * @return void
     */
    private static function add_capacity_save_error() {

        set_transient(
            self::CAPACITY_SAVE_ERROR_TRANSIENT . absint( get_current_user_id() ),
            __( 'Rental Stock Quantity must be a whole number from 0 to 2147483647. The previous value was retained.', 'pt-equipment-rental-manager' ),
            MINUTE_IN_SECONDS
        );
    }

    /**
     * Display and clear the capacity validation notice for the current user.
     *
     * @return void
     */
    public static function render_capacity_save_error() {

        $transient_key = self::CAPACITY_SAVE_ERROR_TRANSIENT . absint( get_current_user_id() );
        $message = get_transient( $transient_key );

        if ( ! is_string( $message ) || '' === $message ) {
            return;
        }

        delete_transient( $transient_key );
        ?>
        <div class="notice notice-error is-dismissible">
            <p><?php echo esc_html( $message ); ?></p>
        </div>
        <?php
    }

    /**
     * Render rental capacity information on the customer product form.
     *
     * @return void
     */
    private static function render_capacity_notice() {

        $capacity = PT_ERM_Rental_Availability::get_capacity( get_the_ID() );

        if ( null === $capacity ) {
            echo '<p class="pt-erm-rental-availability-notice">';
            esc_html_e( 'Rental availability cannot be confirmed until the administrator configures rental stock quantity.', 'pt-equipment-rental-manager' );
            echo '</p>';
        } elseif ( 0 === $capacity ) {
            echo '<p class="pt-erm-rental-availability-notice">';
            esc_html_e( 'This item is currently unavailable for rental.', 'pt-equipment-rental-manager' );
            echo '</p>';
        }
    }

    /**
     * Determine whether a product is rentable.
     *
     * @param int $product_id Product ID.
     * @return bool
     */
    private static function is_rentable( $product_id ) {

        return 'yes' === get_post_meta(
            $product_id,
            '_pt_erm_is_rentable',
            true
        );

    }

    /**
     * Get the daily rental rate.
     *
     * @param int $product_id Product ID.
     * @return float
     */
    private static function get_daily_rate( $product_id ) {

        return (float) get_post_meta(
            $product_id,
            '_pt_erm_daily_rate',
            true
        );

    }

    /**
     * Allow valid rental-enabled simple products to be purchased without a
     * WooCommerce regular price.
     *
     * @param bool       $purchasable Whether WooCommerce considers the product purchasable.
     * @param WC_Product $product     Product.
     * @return bool
     */
    public static function filter_rental_product_purchasable( $purchasable, $product ) {

        if (
            ! $product instanceof WC_Product ||
            ! $product->exists() ||
            ! $product->is_visible() ||
            ! $product->is_type( 'simple' ) ||
            ! self::is_rentable( $product->get_id() )
        ) {
            return $purchasable;
        }

        $daily_rate = get_post_meta(
            $product->get_id(),
            '_pt_erm_daily_rate',
            true
        );

        if ( is_numeric( $daily_rate ) && (float) $daily_rate > 0 ) {
            return true;
        }

        return $purchasable;
    }

    /**
     * Load rental form styles and scripts.
     */
    public static function enqueue_assets() {

        if ( ! is_product() ) {
            return;
        }

        $product_id = get_queried_object_id();

        if ( ! self::is_rentable( $product_id ) ) {
            return;
        }

        wp_enqueue_style(
            'pt-erm-rental-form',
            PT_ERM_URL . 'assets/css/rental-form.css',
            array(),
            PT_ERM_VERSION
        );

        wp_enqueue_script(
            'pt-erm-rental-form',
            PT_ERM_URL . 'assets/js/rental-form.js',
            array(),
            PT_ERM_VERSION,
            true
        );

    }

    /**
     * Replace the normal product price with the daily rental rate.
     *
     * @param string     $price_html Existing price HTML.
     * @param WC_Product $product   Product.
     * @return string
     */
    public static function filter_product_price( $price_html, $product ) {

        if ( ! self::is_rentable( $product->get_id() ) ) {
            return $price_html;
        }

        $daily_rate = self::get_daily_rate( $product->get_id() );

        if ( $daily_rate <= 0 ) {
            return '<span class="pt-erm-rate-unavailable">'
                . esc_html__( 'Rental rate not configured', 'pt-equipment-rental-manager' )
                . '</span>';
        }

        return wc_price( $daily_rate )
            . ' <span class="pt-erm-price-period">'
            . esc_html__( '/ day', 'pt-equipment-rental-manager' )
            . '</span>';

    }

    /**
     * Remove the standard WooCommerce purchase form for rental products.
     *
     * This runs before the product template renders.
     */
    public static function remove_standard_add_to_cart() {

        if ( ! is_product() ) {
            return;
        }

        $product_id = get_queried_object_id();

        if ( ! self::is_rentable( $product_id ) ) {
            return;
        }

        remove_action(
            'woocommerce_single_product_summary',
            'woocommerce_template_single_add_to_cart',
            30
        );

    }

    /**
     * Display the rental form instead of the normal purchase form.
     */
    public static function replace_single_add_to_cart() {

        global $product;

        if (
            ! $product
            || ! self::is_rentable( $product->get_id() )
        ) {
            return;
        }

        // Initial implementation supports simple products only.
        if ( ! $product->is_type( 'simple' ) ) {

            echo '<p class="woocommerce-info">';
            echo esc_html__(
                'Rental booking is currently supported for simple products only.',
                'pt-equipment-rental-manager'
            );
            echo '</p>';

            return;
        }

        self::render_rental_form( $product );

    }

    /**
     * Display the customer-facing rental booking form.
     *
     * @param WC_Product $product Product.
     */
    private static function render_rental_form( $product ) {

        $product_id = $product->get_id();
        $daily_rate = self::get_daily_rate( $product_id );
        $scheduling_mode = PT_ERM_Admin_Settings::get_scheduling_mode();
        $is_order_scheduling = 'order' === $scheduling_mode;

        if ( $daily_rate <= 0 ) {

            echo '<p class="woocommerce-error">';
            echo esc_html__(
                'This product does not have a valid rental rate.',
                'pt-equipment-rental-manager'
            );
            echo '</p>';

            return;

        }

        $today = current_time( 'Y-m-d' );

        ?>

        <form
            class="cart pt-erm-rental-form"
            method="post"
            data-daily-rate="<?php echo esc_attr( $daily_rate ); ?>"
            data-scheduling-mode="<?php echo esc_attr( $scheduling_mode ); ?>"
            data-currency-symbol="<?php echo esc_attr( get_woocommerce_currency_symbol() ); ?>"
            data-decimals="<?php echo esc_attr( wc_get_price_decimals() ); ?>"
        >

            <h3 class="pt-erm-rental-heading">
                <?php esc_html_e( 'Book This Equipment', 'pt-equipment-rental-manager' ); ?>
            </h3>

            <?php if ( $is_order_scheduling ) : ?>
                <p class="pt-erm-order-scheduling-note">
                    <?php esc_html_e( 'Order-level scheduling is active. Every rental item in your cart must use the same collection and return dates.', 'pt-equipment-rental-manager' ); ?>
                </p>
            <?php endif; ?>

            <?php self::render_capacity_notice(); ?>

            <?php if ( ! $is_order_scheduling ) : ?>
                <div class="pt-erm-rental-dates">

                    <p class="form-row">

                        <label for="pt_erm_start_date">
                            <?php esc_html_e( 'Collection Date', 'pt-equipment-rental-manager' ); ?>
                        </label>

                        <input
                            type="date"
                            id="pt_erm_start_date"
                            name="pt_erm_start_date"
                            min="<?php echo esc_attr( $today ); ?>"
                            required
                        >

                    </p>

                    <p class="form-row">

                        <label for="pt_erm_end_date">
                            <?php esc_html_e( 'Return Date', 'pt-equipment-rental-manager' ); ?>
                        </label>

                        <input
                            type="date"
                            id="pt_erm_end_date"
                            name="pt_erm_end_date"
                            min="<?php echo esc_attr( $today ); ?>"
                            required
                        >

                    </p>

                </div>
            <?php endif; ?>

            <div class="pt-erm-rental-quantity">

                <label for="pt_erm_quantity">
                    <?php esc_html_e( 'Quantity', 'pt-equipment-rental-manager' ); ?>
                </label>

                <div class="pt-erm-quantity-control">

                    <button
                        type="button"
                        class="pt-erm-quantity-minus"
                        aria-label="<?php esc_attr_e( 'Decrease quantity', 'pt-equipment-rental-manager' ); ?>"
                    >−</button>

                    <input
                        type="number"
                        id="pt_erm_quantity"
                        name="quantity"
                        value="1"
                        min="1"
                        step="1"
                        required
                    >

                    <button
                        type="button"
                        class="pt-erm-quantity-plus"
                        aria-label="<?php esc_attr_e( 'Increase quantity', 'pt-equipment-rental-manager' ); ?>"
                    >+</button>

                </div>

            </div>

            <div class="pt-erm-rental-summary">

                <h4>
                    <?php esc_html_e( 'Rental Summary', 'pt-equipment-rental-manager' ); ?>
                </h4>

                <div class="pt-erm-summary-row">

                    <span>
                        <?php esc_html_e( 'Daily rate', 'pt-equipment-rental-manager' ); ?>
                    </span>

                    <strong>
                        <?php echo wp_kses_post( wc_price( $daily_rate ) ); ?>
                    </strong>

                </div>

                <?php if ( ! $is_order_scheduling ) : ?>
                    <div class="pt-erm-summary-row">

                        <span>
                            <?php esc_html_e( 'Rental duration', 'pt-equipment-rental-manager' ); ?>
                        </span>

                        <strong data-rental-duration>
                            <?php esc_html_e( 'Not selected', 'pt-equipment-rental-manager' ); ?>
                        </strong>

                    </div>
                <?php endif; ?>

                <div class="pt-erm-summary-row">

                    <span>
                        <?php esc_html_e( 'Quantity', 'pt-equipment-rental-manager' ); ?>
                    </span>

                    <strong data-rental-quantity>1</strong>

                </div>

                <?php if ( ! $is_order_scheduling ) : ?>
                    <div class="pt-erm-summary-row pt-erm-summary-total">

                        <span>
                            <?php esc_html_e( 'Estimated total', 'pt-equipment-rental-manager' ); ?>
                        </span>

                        <strong data-rental-total>
                            <?php esc_html_e( 'Not calculated', 'pt-equipment-rental-manager' ); ?>
                        </strong>

                    </div>
                <?php endif; ?>

            </div>

            <input
                type="hidden"
                name="add-to-cart"
                value="<?php echo esc_attr( $product_id ); ?>"
            >

            <?php
            wp_nonce_field(
                'pt_erm_add_rental',
                'pt_erm_rental_nonce'
            );
            ?>

            <button
                type="submit"
                class="single_add_to_cart_button button alt pt-erm-rental-submit"
            >
                <?php esc_html_e( 'Add Rental to Cart', 'pt-equipment-rental-manager' ); ?>
            </button>

        </form>

        <?php

    }

    /**
     * Replace shop-loop purchase buttons for rentable products.
     *
     * @param string     $html    Button HTML.
     * @param WC_Product $product Product.
     * @param array      $args    Button arguments.
     * @return string
     */
    public static function filter_loop_add_to_cart( $html, $product, $args ) {

        if ( ! self::is_rentable( $product->get_id() ) ) {
            return $html;
        }

        return sprintf(
            '<a href="%s" class="button">%s</a>',
            esc_url( $product->get_permalink() ),
            esc_html__(
                'Select Rental Dates',
                'pt-equipment-rental-manager'
            )
        );

    }

    /**
     * Validate rental dates before adding to cart.
     *
     * Rental end date is exclusive.
     *
     * @param bool $passed     Validation result.
     * @param int  $product_id Product ID.
     * @return bool
     */
    public static function validate_rental_dates( $passed, $product_id ) {

        if ( ! self::is_rentable( $product_id ) ) {
            return $passed;
        }

        if (
            ! isset( $_POST['pt_erm_rental_nonce'] )
            || ! is_string( $_POST['pt_erm_rental_nonce'] )
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash( $_POST['pt_erm_rental_nonce'] )
                ),
                'pt_erm_add_rental'
            )
        ) {

            wc_add_notice(
                'Please select your rental dates using the product page.',
                'error'
            );

            return false;

        }

        if ( 'order' === PT_ERM_Admin_Settings::get_scheduling_mode() ) {
            if ( self::get_daily_rate( $product_id ) <= 0 ) {
                wc_add_notice(
                    'This product does not have a valid rental rate.',
                    'error'
                );

                return false;
            }

            return $passed;
        }

        $start_date = isset( $_POST['pt_erm_start_date'] ) && is_string( $_POST['pt_erm_start_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_start_date'] ) )
            : '';

        $end_date = isset( $_POST['pt_erm_end_date'] ) && is_string( $_POST['pt_erm_end_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_end_date'] ) )
            : '';

        if ( ! self::get_rental_days( $start_date, $end_date ) ) {

            wc_add_notice(
                'Please enter valid collection and return dates.',
                'error'
            );

            return false;

        }

        if ( $start_date < current_time( 'Y-m-d' ) ) {

            wc_add_notice(
                'The collection date cannot be in the past.',
                'error'
            );

            return false;

        }

        if ( self::get_daily_rate( $product_id ) <= 0 ) {

            wc_add_notice(
                'This product does not have a valid rental rate.',
                'error'
            );

            return false;

        }

        return $passed;

    }

    /**
     * Return the exclusive-end rental duration for a valid date pair.
     *
     * @param string $start_date Collection date.
     * @param string $end_date   Return date.
     * @return int Duration in days, or zero when invalid.
     */
    public static function get_rental_days( $start_date, $end_date ) {

        if ( ! is_string( $start_date ) || ! is_string( $end_date ) ) {
            return 0;
        }

        $start = DateTimeImmutable::createFromFormat( '!Y-m-d', $start_date );
        $end   = DateTimeImmutable::createFromFormat( '!Y-m-d', $end_date );

        if (
            ! $start
            || ! $end
            || $start->format( 'Y-m-d' ) !== $start_date
            || $end->format( 'Y-m-d' ) !== $end_date
            || $end <= $start
        ) {
            return 0;
        }

        return (int) $start->diff( $end )->days;

    }

    /**
     * Store rental details in the WooCommerce cart item.
     *
     * @param array $cart_item_data Existing cart data.
     * @param int   $product_id     Product ID.
     * @return array
     */
    public static function add_rental_cart_data( $cart_item_data, $product_id ) {

        if ( ! self::is_rentable( $product_id ) ) {
            return $cart_item_data;
        }

        $scheduling_mode = PT_ERM_Admin_Settings::get_scheduling_mode();
        $start_date      = '';
        $end_date        = '';
        $rental_days     = 0;

        if ( 'order' === $scheduling_mode && class_exists( 'PT_ERM_Cart_Review' ) ) {
            $schedule = PT_ERM_Cart_Review::get_shared_schedule();

            if ( is_array( $schedule ) ) {
                $start_date  = $schedule['start_date'];
                $end_date    = $schedule['end_date'];
                $rental_days = $schedule['rental_days'];
            }
        } elseif ( 'item' === $scheduling_mode ) {
            $start_date = isset( $_POST['pt_erm_start_date'] ) && is_string( $_POST['pt_erm_start_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_start_date'] ) )
            : '';

            $end_date = isset( $_POST['pt_erm_end_date'] ) && is_string( $_POST['pt_erm_end_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['pt_erm_end_date'] ) )
            : '';

            $rental_days = self::get_rental_days( $start_date, $end_date );
        }

        if ( 'item' === $scheduling_mode && ! $rental_days ) {
            return $cart_item_data;
        }

        $cart_item_data['pt_erm_rental'] = array(
            'start_date'        => $start_date,
            'end_date'          => $end_date,
            'rental_days'       => $rental_days,
            'daily_rate'        => self::get_daily_rate( $product_id ),
            'scheduling_mode'   => $scheduling_mode,
            'schedule_invalidated' => false,
        );

        return $cart_item_data;

    }

    /**
     * Set the cart product price based on rental duration.
     *
     * WooCommerce multiplies this unit price by the cart quantity.
     *
     * @param WC_Cart $cart WooCommerce cart.
     */
    public static function set_rental_cart_price( $cart ) {

        if ( is_admin() && ! wp_doing_ajax() ) {
            return;
        }

        foreach ( $cart->get_cart() as $cart_item ) {

            if ( empty( $cart_item['pt_erm_rental'] ) ) {
                continue;
            }

            $rental = $cart_item['pt_erm_rental'];

            $daily_rate = isset( $rental['daily_rate'] ) && is_numeric( $rental['daily_rate'] )
                ? (float) $rental['daily_rate']
                : 0;
            $rental_days = isset( $rental['rental_days'] )
                ? absint( $rental['rental_days'] )
                : 0;
            $rental_price = $daily_rate * max( 1, $rental_days );

            $cart_item['data']->set_price( $rental_price );

        }

    }

    /**
     * Display rental information in the cart and checkout.
     *
     * @param array $item_data Existing item data.
     * @param array $cart_item Cart item.
     * @return array
     */
    public static function display_rental_cart_data( $item_data, $cart_item ) {

        if ( empty( $cart_item['pt_erm_rental'] ) ) {
            return $item_data;
        }

        $rental = $cart_item['pt_erm_rental'];

        if (
            empty( $rental['schedule_invalidated'] )
            && ! empty( $rental['start_date'] )
            && ! empty( $rental['end_date'] )
            && ! empty( $rental['rental_days'] )
        ) {
            $item_data[] = array(
                'key'   => 'Collection Date',
                'value' => $rental['start_date'],
            );

            $item_data[] = array(
                'key'   => 'Return Date',
                'value' => $rental['end_date'],
            );

            $item_data[] = array(
                'key'   => 'Rental Duration',
                'value' => $rental['rental_days'] . ' days',
            );
        }

        $item_data[] = array(
            'key'   => 'Daily Rate',
            'value' => wc_price( $rental['daily_rate'] ),
        );

        return $item_data;

    }
    
/**
 * Save structured rental information to the WooCommerce order item.
 *
 * The structured metadata is used by the booking system.
 * The readable metadata is displayed to customers and administrators.
 *
 * @param WC_Order_Item_Product $item          Order item.
 * @param string                $cart_item_key Cart item key.
 * @param array                 $values        Cart item values.
 * @param WC_Order              $order         Order.
 */
public static function save_rental_order_item_data(
    $item,
    $cart_item_key,
    $values,
    $order
) {

    if ( empty( $values['pt_erm_rental'] ) ) {
        return;
    }

    $rental = $values['pt_erm_rental'];

    // Structured metadata for the booking system.
    $item->add_meta_data(
        '_pt_erm_start_date',
        sanitize_text_field( $rental['start_date'] ),
        true
    );

    $item->add_meta_data(
        '_pt_erm_end_date',
        sanitize_text_field( $rental['end_date'] ),
        true
    );

    $item->add_meta_data(
        '_pt_erm_rental_days',
        absint( $rental['rental_days'] ),
        true
    );

    $item->add_meta_data(
        '_pt_erm_daily_rate',
        wc_format_decimal( $rental['daily_rate'] ),
        true
    );

    // Customer-facing metadata.
    $item->add_meta_data(
        'Collection Date',
        $rental['start_date']
    );

    $item->add_meta_data(
        'Return Date',
        $rental['end_date']
    );

    $item->add_meta_data(
        'Rental Duration',
        absint( $rental['rental_days'] ) . ' days'
    );

    $item->add_meta_data(
        'Daily Rental Rate',
        wc_price( $rental['daily_rate'] )
    );

}


}
