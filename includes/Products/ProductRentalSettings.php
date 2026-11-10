
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adds rental settings to WooCommerce products.
 */
class PT_ERM_Product_Rental_Settings {

    /**
     * Register product settings hooks.
     */
    public static function init() {

        add_action(
            'woocommerce_product_options_general_product_data',
            array( __CLASS__, 'add_product_fields' )
        );

        add_action(
            'woocommerce_admin_process_product_object',
            array( __CLASS__, 'save_product_fields' )
        );

    }

    /**
     * Display rental settings in product general data.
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

        echo '</div>';

    }

    /**
     * Save rental settings.
     *
     * @param WC_Product $product WooCommerce product object.
     */
    public static function save_product_fields( $product ) {

        $is_rentable = isset( $_POST['_pt_erm_is_rentable'] )
            ? 'yes'
            : 'no';

        $daily_rate = isset( $_POST['_pt_erm_daily_rate'] )
            ? wc_format_decimal( wp_unslash( $_POST['_pt_erm_daily_rate'] ) )
            : '';

        $product->update_meta_data(
            '_pt_erm_is_rentable',
            $is_rentable
        );

        $product->update_meta_data(
            '_pt_erm_daily_rate',
            $daily_rate
        );

    }

}
