<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Resolves rental eligibility from a customer's latest submitted application.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Customer_Eligibility {

    /**
     * Get the current rental eligibility state for a customer.
     *
     * Submitted application records are authoritative. User status metadata is
     * intentionally not used to override a missing or older application.
     *
     * @param int $customer_id Customer user ID.
     * @return array
     */
    public static function get_status( $customer_id ) {

        $customer_id = absint( $customer_id );

        if ( ! $customer_id || ! get_userdata( $customer_id ) ) {
            return self::make_status(
                'not_applied',
                false,
                false,
                __( 'Sign in and submit a rental application before checkout.', 'pt-equipment-rental-manager' ),
                null
            );
        }

        $application = PT_ERM_Application_Repository::get_latest_submitted_application(
            $customer_id
        );

        if ( is_wp_error( $application ) ) {
            return self::make_status(
                'unavailable',
                false,
                false,
                __( 'Your rental eligibility could not be confirmed. Please try again later or contact the rental administrator.', 'pt-equipment-rental-manager' ),
                null
            );
        }

        if ( ! $application ) {
            $draft = PT_ERM_Application_Repository::get_latest_draft(
                $customer_id
            );

            if ( is_wp_error( $draft ) ) {
                return self::make_status(
                    'unavailable',
                    false,
                    false,
                    __( 'Your rental eligibility could not be confirmed. Please try again later or contact the rental administrator.', 'pt-equipment-rental-manager' ),
                    null
                );
            }

            if ( $draft ) {
                return self::make_status(
                    'draft',
                    false,
                    true,
                    __( 'Complete and submit your rental application before checkout.', 'pt-equipment-rental-manager' ),
                    $draft
                );
            }

            return self::make_status(
                'not_applied',
                false,
                true,
                __( 'Submit a rental application before checkout.', 'pt-equipment-rental-manager' ),
                null
            );
        }

        $application_status = isset( $application['application_status'] )
            ? $application['application_status']
            : '';

        switch ( $application_status ) {
            case 'approved':
                return self::make_status(
                    'approved',
                    true,
                    false,
                    __( 'Your rental account is already approved. You do not need to submit another application.', 'pt-equipment-rental-manager' ),
                    $application
                );

            case 'pending':
                return self::make_status(
                    'pending',
                    false,
                    false,
                    __( 'Your rental application is awaiting review. Checkout will be available after approval.', 'pt-equipment-rental-manager' ),
                    $application
                );

            case 'declined':
                return self::make_status(
                    'declined',
                    false,
                    true,
                    __( 'Your application was declined. You may submit a new application before checkout.', 'pt-equipment-rental-manager' ),
                    $application
                );

            case 'revoked':
                return self::make_status(
                    'revoked',
                    false,
                    false,
                    __( 'Rental account approval has been revoked. Contact the rental administrator for assistance.', 'pt-equipment-rental-manager' ),
                    $application
                );

            default:
                return self::make_status(
                    'unavailable',
                    false,
                    false,
                    __( 'Your rental eligibility could not be confirmed. Please contact the rental administrator.', 'pt-equipment-rental-manager' ),
                    $application
                );
        }
    }

    /**
     * Determine whether a customer may submit or create an application.
     *
     * Pending and approved applications prevent duplicate submissions. A
     * revoked application may only be restored by an administrator.
     *
     * @param int $customer_id Customer user ID.
     * @return bool
     */
    public static function can_submit_application( $customer_id ) {

        $status = self::get_status( $customer_id );

        return ! in_array(
            $status['status'],
            array( 'pending', 'approved', 'revoked', 'unavailable' ),
            true
        );
    }

    /**
     * Build the normalized eligibility result.
     *
     * @param string     $status Status key.
     * @param bool       $can_rent Whether the customer may rent.
     * @param bool       $can_submit_application Whether an application may be submitted.
     * @param string     $message Customer-facing status message.
     * @param array|null $application Relevant application record.
     * @return array
     */
    private static function make_status(
        $status,
        $can_rent,
        $can_submit_application,
        $message,
        $application
    ) {

        return array(
            'status'                => $status,
            'can_rent'              => $can_rent,
            'can_submit_application' => $can_submit_application,
            'message'               => $message,
            'application'            => $application,
        );
    }
}
