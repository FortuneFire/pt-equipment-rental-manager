<?php
/**
 * Handles additional WooCommerce customer registration fields.
 *
 * @package PT_Equipment_Rental_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PT_ERM_Customer_Registration {

    /**
     * Register hooks.
     */
    public static function init() {

        // Display additional registration fields.
        add_action(
            'woocommerce_register_form_start',
            array( __CLASS__, 'render_registration_fields' )
        );

        // Validate additional registration fields.
        add_filter(
            'woocommerce_registration_errors',
            array( __CLASS__, 'validate_registration_fields' ),
            10,
            3
        );

        // Save additional customer details.
        add_action(
            'woocommerce_created_customer',
            array( __CLASS__, 'save_registration_fields' ),
            20,
            3
        );

    }

    /**
     * Render additional registration fields.
     */
    public static function render_registration_fields() {

        $first_name = isset( $_POST['pt_erm_first_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_first_name'] )
            )
            : '';

        $last_name = isset( $_POST['pt_erm_last_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_last_name'] )
            )
            : '';

        $phone = isset( $_POST['pt_erm_phone'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_phone'] )
            )
            : '';

        ?>

        <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
            <label for="pt_erm_first_name">
                <?php esc_html_e( 'First name', 'pt-equipment-rental-manager' ); ?>
                <span class="required" aria-hidden="true">*</span>
            </label>

            <input
                type="text"
                class="woocommerce-Input woocommerce-Input--text input-text"
                name="pt_erm_first_name"
                id="pt_erm_first_name"
                autocomplete="given-name"
                value="<?php echo esc_attr( $first_name ); ?>"
                required
            >
        </p>

        <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
            <label for="pt_erm_last_name">
                <?php esc_html_e( 'Surname', 'pt-equipment-rental-manager' ); ?>
                <span class="required" aria-hidden="true">*</span>
            </label>

            <input
                type="text"
                class="woocommerce-Input woocommerce-Input--text input-text"
                name="pt_erm_last_name"
                id="pt_erm_last_name"
                autocomplete="family-name"
                value="<?php echo esc_attr( $last_name ); ?>"
                required
            >
        </p>

        <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
            <label for="pt_erm_phone">
                <?php esc_html_e( 'Phone number', 'pt-equipment-rental-manager' ); ?>
                <span class="required" aria-hidden="true">*</span>
            </label>

            <input
                type="tel"
                class="woocommerce-Input woocommerce-Input--text input-text"
                name="pt_erm_phone"
                id="pt_erm_phone"
                autocomplete="tel"
                value="<?php echo esc_attr( $phone ); ?>"
                required
            >
        </p>

        <?php

    }

    /**
     * Validate additional registration fields.
     *
     * @param WP_Error $errors Existing registration errors.
     * @param string   $username Submitted username.
     * @param string   $email Submitted email.
     * @return WP_Error
     */
    public static function validate_registration_fields(
        $errors,
        $username,
        $email
    ) {

        $first_name = isset( $_POST['pt_erm_first_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_first_name'] )
            )
            : '';

        $last_name = isset( $_POST['pt_erm_last_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_last_name'] )
            )
            : '';

        $phone = isset( $_POST['pt_erm_phone'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_phone'] )
            )
            : '';

        if ( '' === $first_name ) {
            $errors->add(
                'pt_erm_first_name_error',
                __( 'Please enter your first name.', 'pt-equipment-rental-manager' )
            );
        }

        if ( '' === $last_name ) {
            $errors->add(
                'pt_erm_last_name_error',
                __( 'Please enter your surname.', 'pt-equipment-rental-manager' )
            );
        }

        if ( '' === $phone ) {
            $errors->add(
                'pt_erm_phone_error',
                __( 'Please enter your phone number.', 'pt-equipment-rental-manager' )
            );
        } elseif ( ! preg_match( '/^[0-9+\s().-]{7,25}$/', $phone ) ) {
            $errors->add(
                'pt_erm_phone_invalid',
                __( 'Please enter a valid phone number.', 'pt-equipment-rental-manager' )
            );
        }

        return $errors;

    }

    /**
     * Save additional registration fields.
     *
     * @param int   $customer_id       New customer ID.
     * @param array $new_customer_data Customer data.
     * @param bool  $password_generated Whether WooCommerce generated a password.
     */
    public static function save_registration_fields(
        $customer_id,
        $new_customer_data,
        $password_generated
    ) {

        if ( ! $customer_id ) {
            return;
        }

        $first_name = isset( $_POST['pt_erm_first_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_first_name'] )
            )
            : '';

        $last_name = isset( $_POST['pt_erm_last_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_last_name'] )
            )
            : '';

        $phone = isset( $_POST['pt_erm_phone'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['pt_erm_phone'] )
            )
            : '';

        // Save WordPress profile details.
        update_user_meta(
            $customer_id,
            'first_name',
            $first_name
        );

        update_user_meta(
            $customer_id,
            'last_name',
            $last_name
        );

        // Save WooCommerce billing details.
        update_user_meta(
            $customer_id,
            'billing_first_name',
            $first_name
        );

        update_user_meta(
            $customer_id,
            'billing_last_name',
            $last_name
        );

        update_user_meta(
            $customer_id,
            'billing_phone',
            $phone
        );

        // Keep billing email aligned with the account email.
        $customer = new WC_Customer( $customer_id );

        if ( $customer->get_email() ) {
            $customer->set_billing_email(
                $customer->get_email()
            );

            $customer->save();
        }

    }

}
