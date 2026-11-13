<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Sanitises and validates rental customer applications.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Validation {

    /**
     * Allowed applicant types.
     *
     * @var array
     */
    private static $applicant_types = array(
        'individual',
        'business',
        'freelancer',
        'student',
    );

    /**
     * Sanitise submitted application data.
     *
     * The account email is deliberately excluded. It must come
     * from the authenticated WordPress account.
     *
     * @param array $raw_data Raw form data.
     * @return array
     */
    public static function sanitize( $raw_data ) {

        if ( ! is_array( $raw_data ) ) {
            return array();
        }

        $text_fields = array(
            'applicant_type',
            'full_name',
            'id_number',
            'phone',
            'residential_address',
            'city',
            'postcode',
            'address_ownership',
            'business_name',
            'business_registration_number',
            'business_address',
            'business_position',
            'business_nature',
            'profession',
            'specialisation',
            'years_experience',
            'institution',
            'course',
            'student_number',
            'alternative_contact_name',
            'alternative_contact_phone',
        );

        $sanitized = array();

        foreach ( $text_fields as $field ) {

            if (
                ! isset( $raw_data[ $field ] ) ||
                ! is_scalar( $raw_data[ $field ] )
            ) {
                continue;
            }

            $sanitized[ $field ] = sanitize_text_field(
                wp_unslash( (string) $raw_data[ $field ] )
            );
        }

        /**
         * Optional alternative contact email.
         */
        if (
            isset( $raw_data['alternative_contact_email'] ) &&
            is_scalar( $raw_data['alternative_contact_email'] )
        ) {
            $sanitized['alternative_contact_email'] = sanitize_email(
                wp_unslash( (string) $raw_data['alternative_contact_email'] )
            );
        }

        /**
         * Optional portfolio URL.
         */
        if (
            isset( $raw_data['portfolio_url'] ) &&
            is_scalar( $raw_data['portfolio_url'] )
        ) {
            $sanitized['portfolio_url'] = esc_url_raw(
                wp_unslash( (string) $raw_data['portfolio_url'] )
            );
        }

        /**
         * Declaration checkboxes.
         *
         * These names must match the actual application form.
         */
        $declaration_fields = array(
            'declaration_accuracy',
            'declaration_terms',
            'declaration_privacy',
        );

        foreach ( $declaration_fields as $field ) {

            $sanitized[ $field ] = (
                isset( $raw_data[ $field ] ) &&
                is_scalar( $raw_data[ $field ] ) &&
                '1' === (string) $raw_data[ $field ]
            ) ? '1' : '0';
        }

        return $sanitized;
    }

    /**
     * Validate sanitised application data.
     *
     * Drafts may be incomplete. Final submissions must contain
     * all required applicant details and declarations.
     *
     * @param array $data Sanitised application data.
     * @param bool  $for_submission Whether this is a final submission.
     * @return true|WP_Error
     */
    public static function validate( $data, $for_submission = false ) {

        if ( ! is_array( $data ) ) {
            return new WP_Error(
                'invalid_application_data',
                'The application data is invalid.'
            );
        }

        /**
         * Validate applicant type when supplied.
         */
        if (
            ! empty( $data['applicant_type'] ) &&
            ! in_array(
                $data['applicant_type'],
                self::$applicant_types,
                true
            )
        ) {
            return new WP_Error(
                'invalid_applicant_type',
                'Please select a valid applicant type.'
            );
        }

        /**
         * Drafts can be saved before all fields are completed.
         */
        if ( ! $for_submission ) {
            return true;
        }

        /**
         * Common required fields.
         */
        $required_fields = array(
            'applicant_type' => 'Please select an applicant type.',
            'full_name' => 'Please enter your full legal name.',
            'id_number' => 'Please enter your ID or passport number.',
            'phone' => 'Please enter your contact number.',
            'residential_address' => 'Please enter your residential address.',
            'city' => 'Please enter your city or town.',
            'address_ownership' => 'Please indicate your residential address ownership.',
            'alternative_contact_name' => 'Please provide an alternative contact name.',
            'alternative_contact_phone' => 'Please provide an alternative contact number.',
        );

        foreach ( $required_fields as $field => $message ) {

            if (
                ! isset( $data[ $field ] ) ||
                '' === trim( (string) $data[ $field ] )
            ) {
                return new WP_Error(
                    'missing_' . $field,
                    $message
                );
            }
        }

        /**
         * Applicant-specific requirements.
         */
        switch ( $data['applicant_type'] ) {

            case 'business':

                $business_fields = array(
                    'business_name' => 'Please enter your business name.',
                    'business_registration_number' => 'Please enter your business registration number.',
                    'business_address' => 'Please enter your business address.',
                    'business_position' => 'Please enter your position in the business.',
                    'business_nature' => 'Please describe the nature of your business.',
                );

                foreach ( $business_fields as $field => $message ) {

                    if (
                        ! isset( $data[ $field ] ) ||
                        '' === trim( (string) $data[ $field ] )
                    ) {
                        return new WP_Error(
                            'missing_' . $field,
                            $message
                        );
                    }
                }

                break;

            case 'freelancer':

                $freelancer_fields = array(
                    'profession' => 'Please enter your profession or occupation.',
                    'specialisation' => 'Please enter your area of specialisation.',
                );

                foreach ( $freelancer_fields as $field => $message ) {

                    if (
                        ! isset( $data[ $field ] ) ||
                        '' === trim( (string) $data[ $field ] )
                    ) {
                        return new WP_Error(
                            'missing_' . $field,
                            $message
                        );
                    }
                }

                /**
                 * Validate optional portfolio URL.
                 */
                if (
                    ! empty( $data['portfolio_url'] ) &&
                    ! wp_http_validate_url( $data['portfolio_url'] )
                ) {
                    return new WP_Error(
                        'invalid_portfolio_url',
                        'Please enter a valid portfolio website address.'
                    );
                }

                /**
                 * Validate years of experience when supplied.
                 */
                if (
                    isset( $data['years_experience'] ) &&
                    '' !== $data['years_experience'] &&
                    (
                        ! is_numeric( $data['years_experience'] ) ||
                        (float) $data['years_experience'] < 0
                    )
                ) {
                    return new WP_Error(
                        'invalid_years_experience',
                        'Please enter a valid number of years of experience.'
                    );
                }

                break;

            case 'student':

                $student_fields = array(
                    'institution' => 'Please enter your educational institution.',
                    'course' => 'Please enter your course or programme.',
                    'student_number' => 'Please enter your student number.',
                );

                foreach ( $student_fields as $field => $message ) {

                    if (
                        ! isset( $data[ $field ] ) ||
                        '' === trim( (string) $data[ $field ] )
                    ) {
                        return new WP_Error(
                            'missing_' . $field,
                            $message
                        );
                    }
                }

                break;

            case 'individual':

                // No additional applicant-specific fields required.
                break;
        }

        /**
         * Validate optional alternative contact email.
         */
        if (
            ! empty( $data['alternative_contact_email'] ) &&
            ! is_email( $data['alternative_contact_email'] )
        ) {
            return new WP_Error(
                'invalid_alternative_contact_email',
                'Please enter a valid alternative contact email address.'
            );
        }

        /**
         * Required declarations.
         */
        $declarations = array(
            'declaration_accuracy' => 'Please confirm that your information is accurate.',
            'declaration_terms' => 'You must accept the rental terms and conditions.',
            'declaration_privacy' => 'You must acknowledge the privacy notice.',
        );

        foreach ( $declarations as $field => $message ) {

            if (
                ! isset( $data[ $field ] ) ||
                '1' !== $data[ $field ]
            ) {
                return new WP_Error(
                    'missing_' . $field,
                    $message
                );
            }
        }

        return true;
    }
}
