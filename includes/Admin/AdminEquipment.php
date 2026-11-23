<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders rentable product inventory and availability administration.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Admin_Equipment {

    /**
     * Register availability override actions.
     *
     * @return void
     */
    public static function init() {
        add_action( 'admin_post_pt_erm_save_availability_override', array( __CLASS__, 'save_override' ) );
        add_action( 'admin_post_pt_erm_delete_availability_override', array( __CLASS__, 'delete_override' ) );
    }

    /**
     * Render product overview and selected product calendar.
     *
     * @return void
     */
    public static function render() {

        self::require_capability();

        if ( ! function_exists( 'wc_get_product' ) ) {
            ?>
            <div class="wrap pt-erm-admin">
                <h1><?php esc_html_e( 'Rental Availability', 'pt-equipment-rental-manager' ); ?></h1>
                <div class="notice notice-error"><p><?php esc_html_e( 'WooCommerce is required to manage rental equipment.', 'pt-equipment-rental-manager' ); ?></p></div>
            </div>
            <?php
            return;
        }

        $can_edit_products = current_user_can( 'edit_products' );

        $product_id = isset( $_GET['product_id'] ) && is_scalar( $_GET['product_id'] )
            ? absint( wp_unslash( $_GET['product_id'] ) )
            : 0;
        $search = isset( $_GET['s'] ) && is_scalar( $_GET['s'] )
            ? sanitize_text_field( wp_unslash( $_GET['s'] ) )
            : '';
        $page = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] )
            ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) )
            : 1;
        $month = isset( $_GET['month'] ) && is_scalar( $_GET['month'] )
            ? sanitize_text_field( wp_unslash( $_GET['month'] ) )
            : current_time( 'Y-m' );
        $month_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01' );
        $month_error = ! $month_date || $month_date->format( 'Y-m' ) !== $month;
        if ( ! $month_date || $month_date->format( 'Y-m' ) !== $month ) {
            $month_date = DateTimeImmutable::createFromFormat( '!Y-m-d', current_time( 'Y-m' ) . '-01' );
            $month = $month_date->format( 'Y-m' );
        }

        $products = self::get_rental_products( $search, $page );
        $product  = $product_id ? wc_get_product( $product_id ) : false;
        $is_rental = $product instanceof WC_Product && 'yes' === $product->get_meta( '_pt_erm_is_rentable', true );
        $selected_month = $month_date;
        ?>
        <div class="wrap pt-erm-admin">
            <h1><?php esc_html_e( 'Rental Availability', 'pt-equipment-rental-manager' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Products, pricing and WooCommerce stock remain managed in Products. Use this operational view to review rental capacity and maintain unavailable periods; it is not an availability guarantee or checkout hold.', 'pt-equipment-rental-manager' ); ?></p>
            <?php self::render_notice(); ?>
            <?php if ( $month_error ) : ?>
                <div class="notice notice-error inline"><p><?php esc_html_e( 'The requested calendar month was invalid. The current month is shown instead.', 'pt-equipment-rental-manager' ); ?></p></div>
            <?php endif; ?>

            <form method="get" class="pt-erm-admin__filters">
                <input type="hidden" name="page" value="<?php echo esc_attr( PT_ERM_Admin_Menu::EQUIPMENT_SLUG ); ?>">
                <label class="screen-reader-text" for="pt-erm-equipment-search"><?php esc_html_e( 'Search rental equipment', 'pt-equipment-rental-manager' ); ?></label>
                <input id="pt-erm-equipment-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Product name or SKU', 'pt-equipment-rental-manager' ); ?>">
                <?php submit_button( __( 'Search equipment', 'pt-equipment-rental-manager' ), 'secondary', '', false ); ?>
            </form>

            <?php if ( is_wp_error( $products ) ) : ?>
                <?php self::render_error( $products ); ?>
            <?php elseif ( empty( $products['items'] ) ) : ?>
                <div class="notice notice-info inline"><p><?php esc_html_e( 'No WooCommerce products are currently configured for rental.', 'pt-equipment-rental-manager' ); ?></p></div>
                <?php if ( $can_edit_products ) : ?>
                    <p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Open WooCommerce products', 'pt-equipment-rental-manager' ); ?></a></p>
                <?php endif; ?>
            <?php else : ?>
                <table class="widefat fixed striped pt-erm-admin__table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Equipment', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'SKU', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Daily rental rate', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'Rental stock quantity', 'pt-equipment-rental-manager' ); ?></th>
                            <th><?php esc_html_e( 'WooCommerce stock reference', 'pt-equipment-rental-manager' ); ?></th>
                            <?php if ( $can_edit_products ) : ?>
                                <th><?php esc_html_e( 'Configuration', 'pt-equipment-rental-manager' ); ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $products['items'] as $rental_product ) : ?>
                            <?php
                            $row_url = add_query_arg(
                                array(
                                    'page'       => PT_ERM_Admin_Menu::EQUIPMENT_SLUG,
                                    'product_id' => $rental_product->get_id(),
                                    'month'      => $month,
                                    's'          => $search,
                                ),
                                admin_url( 'admin.php' )
                            );
                            $stock = $rental_product->managing_stock()
                                ? number_format_i18n( (int) $rental_product->get_stock_quantity() )
                                : __( 'Not managed', 'pt-equipment-rental-manager' );
                            ?>
                            <tr>
                                <td><a href="<?php echo esc_url( $row_url ); ?>"><strong><?php echo esc_html( $rental_product->get_name() ); ?></strong></a></td>
                                <td><?php echo esc_html( $rental_product->get_sku() ? $rental_product->get_sku() : '—' ); ?></td>
                                <td><?php echo esc_html( wc_price( (float) $rental_product->get_meta( '_pt_erm_daily_rate', true ) ) ); ?></td>
                                <td>
                                    <?php
                                    $rental_capacity = PT_ERM_Rental_Availability::get_capacity( $rental_product->get_id() );
                                    echo esc_html(
                                        null === $rental_capacity
                                            ? __( 'Not configured', 'pt-equipment-rental-manager' )
                                            : number_format_i18n( $rental_capacity )
                                    );
                                    ?>
                                </td>
                                <td><?php echo esc_html( $stock ); ?></td>
                                <?php if ( $can_edit_products ) : ?>
                                    <td><a href="<?php echo esc_url( get_edit_post_link( $rental_product->get_id(), 'raw' ) ); ?>"><?php esc_html_e( 'Edit WooCommerce product', 'pt-equipment-rental-manager' ); ?></a></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php self::render_pagination( $products, $search ); ?>
            <?php endif; ?>

            <?php if ( $is_rental ) : ?>
                <?php
                $calendar = PT_ERM_Admin_Repository::get_product_calendar(
                    $product_id,
                    $selected_month->format( 'Y-m-d' ),
                    (int) $selected_month->format( 't' ),
                    PT_ERM_Admin_Settings::get_availability_buffer_days()
                );
                $overrides = PT_ERM_Admin_Repository::get_product_overrides( $product_id );
                $override_edit_id = isset( $_GET['edit_override'] ) && is_scalar( $_GET['edit_override'] )
                    ? absint( wp_unslash( $_GET['edit_override'] ) )
                    : 0;
                $override_to_edit = self::find_override( $overrides, $override_edit_id );
                ?>
                <section class="pt-erm-admin__panel pt-erm-admin__equipment-detail">
                    <div class="pt-erm-admin__section-heading">
                        <div>
                            <h2><?php echo esc_html( $product->get_name() ); ?> — <?php esc_html_e( 'Availability calendar', 'pt-equipment-rental-manager' ); ?></h2>
                            <p><?php esc_html_e( 'Remaining rental capacity uses the configured Rental Stock Quantity minus overlapping active booking quantities and unavailable-period quantities. WooCommerce stock is separate. Rental end dates are exclusive; the turnaround buffer is applied around existing bookings.', 'pt-equipment-rental-manager' ); ?></p>
                        </div>
                        <form method="get" class="pt-erm-admin__month-picker">
                            <input type="hidden" name="page" value="<?php echo esc_attr( PT_ERM_Admin_Menu::EQUIPMENT_SLUG ); ?>">
                            <input type="hidden" name="product_id" value="<?php echo esc_attr( $product_id ); ?>">
                            <label for="pt-erm-calendar-month"><?php esc_html_e( 'Calendar month', 'pt-equipment-rental-manager' ); ?></label>
                            <input id="pt-erm-calendar-month" type="month" name="month" value="<?php echo esc_attr( $month ); ?>">
                            <?php submit_button( __( 'View month', 'pt-equipment-rental-manager' ), 'secondary', '', false ); ?>
                        </form>
                    </div>

                    <?php if ( is_wp_error( $calendar ) ) : ?>
                        <?php self::render_error( $calendar ); ?>
                    <?php else : ?>
                        <?php self::render_calendar( $calendar ); ?>
                    <?php endif; ?>

                    <p class="description"><?php esc_html_e( 'Classic checkout rechecks this capacity while serializing checkouts for the selected equipment. Rental Stock Quantity is independent of WooCommerce stock management.', 'pt-equipment-rental-manager' ); ?></p>
                </section>

                <div class="pt-erm-admin__detail-grid">
                    <section class="pt-erm-admin__panel">
                        <h2><?php echo $override_to_edit ? esc_html__( 'Edit unavailable period', 'pt-equipment-rental-manager' ) : esc_html__( 'Add unavailable period', 'pt-equipment-rental-manager' ); ?></h2>
                        <?php self::render_override_form( $product, $override_to_edit ); ?>
                    </section>
                    <section class="pt-erm-admin__panel">
                        <h2><?php esc_html_e( 'Maintenance and unavailable periods', 'pt-equipment-rental-manager' ); ?></h2>
                        <?php self::render_overrides( $overrides, $product_id ); ?>
                    </section>
                </div>
            <?php elseif ( $product_id ) : ?>
                <div class="notice notice-warning inline"><p><?php esc_html_e( 'The selected product is not configured as rentable.', 'pt-equipment-rental-manager' ); ?></p></div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Return a page of WooCommerce products enabled for rental.
     *
     * @param string $search Search text.
     * @param int    $page   Page.
     * @return array|WP_Error
     */
    private static function get_rental_products( $search, $page ) {

        if ( ! class_exists( 'WC_Product_Query' ) ) {
            return new WP_Error( 'woocommerce_unavailable', __( 'WooCommerce product data is unavailable.', 'pt-equipment-rental-manager' ) );
        }

        $query = new WC_Product_Query(
            array(
                'status'     => array( 'publish', 'private', 'draft' ),
                'limit'      => 20,
                'page'       => max( 1, absint( $page ) ),
                'paginate'   => true,
                'orderby'    => 'title',
                'order'      => 'ASC',
                'meta_query' => array(
                    array(
                        'key'   => '_pt_erm_is_rentable',
                        'value' => 'yes',
                    ),
                ),
                's'          => $search,
            )
        );
        $result = $query->get_products();

        if ( ! is_object( $result ) || ! isset( $result->products ) ) {
            return new WP_Error( 'rental_products_unavailable', __( 'Rentable products could not be loaded.', 'pt-equipment-rental-manager' ) );
        }

        return array(
            'items'       => $result->products,
            'total'       => absint( $result->total ),
            'total_pages' => absint( $result->max_num_pages ),
            'page'        => max( 1, absint( $page ) ),
        );
    }

    /**
     * Render a month calendar with booked and blocked quantities.
     *
     * @param array     $calendar Calendar data.
     * @return void
     */
    private static function render_calendar( $calendar ) {

        reset( $calendar );
        $first_date = key( $calendar );
        $first_weekday = $first_date ? (int) wp_date( 'N', strtotime( $first_date ) ) : 1;
        ?>
        <div class="pt-erm-admin__calendar" role="table" aria-label="<?php esc_attr_e( 'Rental availability by day', 'pt-equipment-rental-manager' ); ?>">
            <?php foreach ( array( __( 'Monday', 'pt-equipment-rental-manager' ), __( 'Tuesday', 'pt-equipment-rental-manager' ), __( 'Wednesday', 'pt-equipment-rental-manager' ), __( 'Thursday', 'pt-equipment-rental-manager' ), __( 'Friday', 'pt-equipment-rental-manager' ), __( 'Saturday', 'pt-equipment-rental-manager' ), __( 'Sunday', 'pt-equipment-rental-manager' ) ) as $weekday ) : ?>
                <div class="pt-erm-admin__calendar-heading" role="columnheader"><?php echo esc_html( substr( $weekday, 0, 3 ) ); ?></div>
            <?php endforeach; ?>
            <?php for ( $blank = 1; $blank < $first_weekday; $blank++ ) : ?>
                <div class="pt-erm-admin__calendar-day pt-erm-admin__calendar-day--empty" aria-hidden="true"></div>
            <?php endfor; ?>
            <?php foreach ( $calendar as $date => $day ) : ?>
                <div class="pt-erm-admin__calendar-day" role="cell">
                    <strong><?php echo esc_html( wp_date( 'j', strtotime( $date ) ) ); ?></strong>
                    <span><?php printf( esc_html__( 'Booked: %d', 'pt-equipment-rental-manager' ), absint( $day['reserved'] ) ); ?></span>
                    <span><?php printf( esc_html__( 'Blocked: %d', 'pt-equipment-rental-manager' ), absint( $day['blocked'] ) ); ?></span>
                    <span>
                        <?php
                        echo esc_html(
                            null === $day['capacity']
                                ? __( 'Capacity: not configured', 'pt-equipment-rental-manager' )
                                : sprintf(
                                    /* translators: %d: remaining unit count */
                                    __( 'Remaining: %d', 'pt-equipment-rental-manager' ),
                                    (int) $day['remaining']
                                )
                        );
                        ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Render an availability override form.
     *
     * @param WC_Product $product Product.
     * @param array|null $override Existing record.
     * @return void
     */
    private static function render_override_form( $product, $override ) {

        $values = is_array( $override ) ? $override : array();
        $form_id = ! empty( $values['id'] ) ? absint( $values['id'] ) : 0;
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pt-erm-admin__override-form">
            <input type="hidden" name="action" value="pt_erm_save_availability_override">
            <input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
            <input type="hidden" name="override_id" value="<?php echo esc_attr( $form_id ); ?>">
            <?php wp_nonce_field( 'pt_erm_save_availability_override_' . $product->get_id(), 'pt_erm_availability_nonce' ); ?>
            <p>
                <label for="pt-erm-override-type"><?php esc_html_e( 'Reason', 'pt-equipment-rental-manager' ); ?></label>
                <select id="pt-erm-override-type" name="override_type" required>
                    <?php
                    $types = array(
                        'maintenance'         => __( 'Maintenance', 'pt-equipment-rental-manager' ),
                        'damage'              => __( 'Damage', 'pt-equipment-rental-manager' ),
                        'internal_reservation' => __( 'Internal reservation', 'pt-equipment-rental-manager' ),
                        'other'               => __( 'Other', 'pt-equipment-rental-manager' ),
                    );
                    foreach ( $types as $value => $label ) :
                        ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( isset( $values['override_type'] ) ? $values['override_type'] : 'maintenance', $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="pt-erm-override-quantity"><?php esc_html_e( 'Quantity unavailable', 'pt-equipment-rental-manager' ); ?></label>
                <input id="pt-erm-override-quantity" type="number" min="1" step="1" name="quantity" value="<?php echo esc_attr( isset( $values['quantity'] ) ? absint( $values['quantity'] ) : 1 ); ?>" required>
            </p>
            <p>
                <label for="pt-erm-override-start"><?php esc_html_e( 'First unavailable date', 'pt-equipment-rental-manager' ); ?></label>
                <input id="pt-erm-override-start" type="date" name="start_date" value="<?php echo esc_attr( isset( $values['start_date'] ) ? $values['start_date'] : '' ); ?>" required>
            </p>
            <p>
                <label for="pt-erm-override-end"><?php esc_html_e( 'Availability resumes (exclusive end date)', 'pt-equipment-rental-manager' ); ?></label>
                <input id="pt-erm-override-end" type="date" name="end_date" value="<?php echo esc_attr( isset( $values['end_date'] ) ? $values['end_date'] : '' ); ?>" required>
            </p>
            <p>
                <label for="pt-erm-override-notes"><?php esc_html_e( 'Notes', 'pt-equipment-rental-manager' ); ?></label>
                <textarea id="pt-erm-override-notes" name="notes" rows="3"><?php echo esc_textarea( isset( $values['notes'] ) ? $values['notes'] : '' ); ?></textarea>
            </p>
            <?php submit_button( $form_id ? __( 'Save unavailable period', 'pt-equipment-rental-manager' ) : __( 'Add unavailable period', 'pt-equipment-rental-manager' ), 'primary', 'submit', false ); ?>
        </form>
        <?php
    }

    /**
     * Render override records and their secure delete controls.
     *
     * @param array|WP_Error $overrides Override records.
     * @param int            $product_id Product ID.
     * @return void
     */
    private static function render_overrides( $overrides, $product_id ) {

        if ( is_wp_error( $overrides ) ) {
            self::render_error( $overrides );
            return;
        }
        if ( empty( $overrides ) ) {
            echo '<p>' . esc_html__( 'No unavailable periods are recorded for this product.', 'pt-equipment-rental-manager' ) . '</p>';
            return;
        }
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Reason', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Unavailable', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Quantity', 'pt-equipment-rental-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'pt-equipment-rental-manager' ); ?></th></tr></thead>
            <tbody>
                <?php foreach ( $overrides as $override ) : ?>
                    <tr>
                        <td><?php echo esc_html( ucwords( str_replace( '_', ' ', $override['override_type'] ) ) ); ?><?php if ( ! empty( $override['notes'] ) ) : ?><br><span class="description"><?php echo esc_html( $override['notes'] ); ?></span><?php endif; ?></td>
                        <td><?php echo esc_html( $override['start_date'] . ' – ' . $override['end_date'] ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( absint( $override['quantity'] ) ) ); ?></td>
                        <td>
                            <a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => PT_ERM_Admin_Menu::EQUIPMENT_SLUG, 'product_id' => absint( $product_id ), 'edit_override' => absint( $override['id'] ) ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'pt-equipment-rental-manager' ); ?></a>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pt-erm-admin__inline-form">
                                <input type="hidden" name="action" value="pt_erm_delete_availability_override">
                                <input type="hidden" name="override_id" value="<?php echo esc_attr( absint( $override['id'] ) ); ?>">
                                <input type="hidden" name="product_id" value="<?php echo esc_attr( absint( $product_id ) ); ?>">
                                <?php wp_nonce_field( 'pt_erm_delete_availability_override_' . absint( $override['id'] ), 'pt_erm_availability_nonce' ); ?>
                                <?php submit_button( __( 'Delete', 'pt-equipment-rental-manager' ), 'delete button-small', 'submit', false ); ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Persist a validated availability override.
     *
     * @return void
     */
    public static function save_override() {

        if ( ! current_user_can( 'pt_erm_manage_equipment' ) ) {
            wp_die(
                esc_html__( 'You do not have permission to manage rental availability.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }

        $product_id = self::posted_id( 'product_id' );
        $override_id = self::posted_id( 'override_id' );

        if ( ! $product_id ) {
            wp_die( esc_html__( 'A valid rental product is required.', 'pt-equipment-rental-manager' ), '', array( 'response' => 400 ) );
        }
        check_admin_referer( 'pt_erm_save_availability_override_' . $product_id, 'pt_erm_availability_nonce' );

        $product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
        if ( ! $product instanceof WC_Product || 'yes' !== $product->get_meta( '_pt_erm_is_rentable', true ) ) {
            wp_die( esc_html__( 'The requested product is not configured for rental.', 'pt-equipment-rental-manager' ), '', array( 'response' => 404 ) );
        }

        $type = isset( $_POST['override_type'] ) && is_scalar( $_POST['override_type'] )
            ? sanitize_key( wp_unslash( $_POST['override_type'] ) )
            : '';
        $quantity = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] )
            ? (string) wp_unslash( $_POST['quantity'] )
            : '';
        $start = isset( $_POST['start_date'] ) && is_scalar( $_POST['start_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) )
            : '';
        $end = isset( $_POST['end_date'] ) && is_scalar( $_POST['end_date'] )
            ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) )
            : '';
        $valid_types = array( 'maintenance', 'damage', 'internal_reservation', 'other' );

        if (
            ! in_array( $type, $valid_types, true ) ||
            ! preg_match( '/^[1-9][0-9]*$/', $quantity ) ||
            ! self::is_valid_date( $start ) ||
            ! self::is_valid_date( $end ) ||
            $end <= $start
        ) {
            self::redirect_to_product( $product_id, $override_id, 'error' );
        }

        $saved = PT_ERM_Admin_Repository::save_override(
            array(
                'id'           => $override_id,
                'product_id'   => $product_id,
                'quantity'     => absint( $quantity ),
                'override_type' => $type,
                'start_date'   => $start,
                'end_date'     => $end,
                'notes'        => isset( $_POST['notes'] ) && is_scalar( $_POST['notes'] )
                    ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) )
                    : '',
            ),
            get_current_user_id()
        );

        self::redirect_to_product( $product_id, 0, is_wp_error( $saved ) ? 'error' : 'updated' );
    }

    /**
     * Delete an availability override.
     *
     * @return void
     */
    public static function delete_override() {

        if ( ! current_user_can( 'pt_erm_manage_equipment' ) ) {
            wp_die(
                esc_html__( 'You do not have permission to manage rental availability.', 'pt-equipment-rental-manager' ),
                '',
                array( 'response' => 403 )
            );
        }

        $product_id = self::posted_id( 'product_id' );
        $override_id = self::posted_id( 'override_id' );

        if ( ! $product_id || ! $override_id ) {
            wp_die( esc_html__( 'A valid availability record is required.', 'pt-equipment-rental-manager' ), '', array( 'response' => 400 ) );
        }
        check_admin_referer( 'pt_erm_delete_availability_override_' . $override_id, 'pt_erm_availability_nonce' );

        $deleted = PT_ERM_Admin_Repository::delete_override( $override_id, get_current_user_id() );
        self::redirect_to_product( $product_id, 0, is_wp_error( $deleted ) ? 'error' : 'deleted' );
    }

    /**
     * Validate a posted date as an exact YYYY-MM-DD value.
     *
     * @param string $date Date.
     * @return bool
     */
    private static function is_valid_date( $date ) {

        $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
        return $parsed && $parsed->format( 'Y-m-d' ) === $date;
    }

    /**
     * Find a specific override in an existing result set.
     *
     * @param array|WP_Error $overrides Overrides.
     * @param int            $override_id Override ID.
     * @return array|null
     */
    private static function find_override( $overrides, $override_id ) {

        if ( is_wp_error( $overrides ) || ! $override_id ) {
            return null;
        }
        foreach ( $overrides as $override ) {
            if ( absint( $override['id'] ) === $override_id ) {
                return $override;
            }
        }
        return null;
    }

    /**
     * Read a strictly positive integer from POST.
     *
     * @param string $key POST key.
     * @return int
     */
    private static function posted_id( $key ) {

        if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
            return 0;
        }
        $value = (string) wp_unslash( $_POST[ $key ] );
        return preg_match( '/^[1-9][0-9]*$/', $value )
            ? absint( $value )
            : 0;
    }

    /**
     * Redirect to the equipment screen with an action result.
     *
     * @param int    $product_id Product ID.
     * @param int    $override_id Override ID.
     * @param string $notice Notice.
     * @return void
     */
    private static function redirect_to_product( $product_id, $override_id, $notice ) {

        $args = array(
            'page'       => PT_ERM_Admin_Menu::EQUIPMENT_SLUG,
            'product_id' => absint( $product_id ),
            'notice'     => sanitize_key( $notice ),
        );
        if ( $override_id ) {
            $args['edit_override'] = absint( $override_id );
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Render product pagination.
     *
     * @param array  $result Product list.
     * @param string $search Search.
     * @return void
     */
    private static function render_pagination( $result, $search ) {

        if ( 1 >= (int) $result['total_pages'] ) {
            return;
        }
        $args = array(
            'page'  => PT_ERM_Admin_Menu::EQUIPMENT_SLUG,
            'paged' => 999999999,
        );
        if ( '' !== $search ) {
            $args['s'] = $search;
        }
        $base = str_replace( '999999999', '%#%', add_query_arg( $args, admin_url( 'admin.php' ) ) );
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
            echo '<nav class="pt-erm-admin__pagination" aria-label="' . esc_attr__( 'Equipment pages', 'pt-equipment-rental-manager' ) . '">' . wp_kses_post( $links ) . '</nav>';
        }
    }

    /**
     * Render an action notice.
     *
     * @return void
     */
    private static function render_notice() {

        if ( empty( $_GET['notice'] ) || ! is_scalar( $_GET['notice'] ) ) {
            return;
        }
        $notice = sanitize_key( wp_unslash( $_GET['notice'] ) );
        $messages = array(
            'updated' => array( 'notice-success', __( 'The unavailable period was saved and audited.', 'pt-equipment-rental-manager' ) ),
            'deleted' => array( 'notice-success', __( 'The unavailable period was deleted and audited.', 'pt-equipment-rental-manager' ) ),
            'error'   => array( 'notice-error', __( 'The unavailable period could not be saved. Check the dates and try again.', 'pt-equipment-rental-manager' ) ),
        );
        if ( ! isset( $messages[ $notice ] ) ) {
            return;
        }
        ?>
        <div class="notice <?php echo esc_attr( $messages[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ][1] ); ?></p></div>
        <?php
    }

    /**
     * Render an error.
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
     * Require equipment viewing capability.
     *
     * @return void
     */
    private static function require_capability() {

        if ( ! current_user_can( 'pt_erm_view_equipment' ) ) {
            wp_die( esc_html__( 'You do not have permission to manage rental availability.', 'pt-equipment-rental-manager' ), '', array( 'response' => 403 ) );
        }
    }
}