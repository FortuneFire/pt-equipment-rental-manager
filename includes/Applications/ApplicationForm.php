<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles the customer-facing rental application form.
 *
 * @package PT_Equipment_Rental_Manager
 */
class PT_ERM_Application_Form {

    /**
     * Register application form functionality.
     */
    public static function init() {

        add_shortcode(
            'pt_erm_application_form',
            array( __CLASS__, 'render' )
        );

    }

    /**
     * Render the application form.
     *
     * @return string
     */
    public static function render() {

        if ( ! is_user_logged_in() ) {
            return self::render_login_notice();
        }

        self::enqueue_assets();

        $user = wp_get_current_user();

        $eligibility = PT_ERM_Customer_Eligibility::get_status(
            $user->ID
        );

        if ( ! $eligibility['can_submit_application'] ) {
            return '<div class="woocommerce-info pt-erm-application-status">'
                . esc_html( $eligibility['message'] )
                . '</div>';
        }

        $first_name = get_user_meta( $user->ID, 'first_name', true );
        $last_name  = get_user_meta( $user->ID, 'last_name', true );
        $phone      = get_user_meta( $user->ID, 'billing_phone', true );
        $address    = get_user_meta( $user->ID, 'billing_address_1', true );
        $city       = get_user_meta( $user->ID, 'billing_city', true );
        $postcode   = get_user_meta( $user->ID, 'billing_postcode', true );

        // Load the customer's latest unfinished application.
        $draft = PT_ERM_Application_Repository::get_latest_draft(
            $user->ID
        );

        $draft_data = array();

        if (
            is_array( $draft ) &&
            isset( $draft['application_data'] ) &&
            is_array( $draft['application_data'] )
        ) {
            $draft_data = $draft['application_data'];
        }

        // Account details provide defaults for a new application.
        $default_data = array(
            'full_name'           => trim( $first_name . ' ' . $last_name ),
            'email'               => $user->user_email,
            'phone'               => $phone,
            'residential_address' => $address,
            'city'                => $city,
            'postcode'            => $postcode,
        );

        // Saved draft values take priority over account defaults.
        $form_data = array_merge( $default_data, $draft_data );

        // Always use the authenticated WordPress account email.
        $form_data['email'] = $user->user_email;

        // Restore the existing draft ID.
        $application_id = ! empty( $draft['id'] )
            ? absint( $draft['id'] )
            : 0;

        // Safely retrieve and escape saved field values.
        $field_value = static function ( $field ) use ( $form_data ) {
            return esc_attr(
                isset( $form_data[ $field ] )
                    ? $form_data[ $field ]
                    : ''
            );
        };

        ob_start();
        ?>

        <div class="pt-erm-application">

            <div class="pt-erm-application-header">
                <h2>Rental Application</h2>
                <p>
                    Complete your application to request approval
                    for equipment rentals.
                </p>
            </div>

            <div class="pt-erm-application-progress">

                <div class="pt-erm-progress-step active" data-step="1">
                    <span>1</span>
                    <small>Applicant Details</small>
                </div>

                <div class="pt-erm-progress-step" data-step="2">
                    <span>2</span>
                    <small>Professional Details</small>
                </div>

                <div class="pt-erm-progress-step" data-step="3">
                    <span>3</span>
                    <small>Supporting Documents</small>
                </div>

                <div class="pt-erm-progress-step" data-step="4">
                    <span>4</span>
                    <small>Declaration</small>
                </div>

            </div>

            <form
                id="pt-erm-application-form"
                class="pt-erm-application-form"
                method="post"
                enctype="multipart/form-data"
            >

                <?php
                wp_nonce_field(
                    'pt_erm_save_application',
                    'pt_erm_application_nonce'
                );
                ?>

                <input
                    type="hidden"
                    name="application_id"
                    value="<?php echo esc_attr( $application_id ); ?>"
                >

                <!-- STEP 1: APPLICANT DETAILS -->

                <div class="pt-erm-form-step active" data-step="1">

                    <h3>Applicant Details</h3>

                    <p>
                        Tell us who is applying for the rental account.
                    </p>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-applicant-type">
                            Applicant Type
                        </label>

                        <select
                            id="pt-erm-applicant-type"
                            name="applicant_type"
                            required
                        >
                            <option value="">Select applicant type</option>
                            <option value="individual" <?php selected( $form_data['applicant_type'] ?? '', 'individual' ); ?>>Private Individual</option>
                            <option value="business" <?php selected( $form_data['applicant_type'] ?? '', 'business' ); ?>>Registered Business</option>
                            <option value="freelancer" <?php selected( $form_data['applicant_type'] ?? '', 'freelancer' ); ?>>Freelancer / Professional</option>
                            <option value="student" <?php selected( $form_data['applicant_type'] ?? '', 'student' ); ?>>Student</option>
                        </select>
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-full-name">
                            Full Legal Name
                        </label>

                        <input
                            type="text"
                            id="pt-erm-full-name"
                            name="full_name"
                            value="<?php echo $field_value( 'full_name' ); ?>"
                            autocomplete="name"
                            required
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-id-number">
                            ID / Passport Number
                        </label>

                        <input
                            type="text"
                            id="pt-erm-id-number"
                            name="id_number"
                            value="<?php echo $field_value( 'id_number' ); ?>"
                            autocomplete="off"
                            required
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-email">
                            Account Email
                        </label>

                        <input
                            type="email"
                            id="pt-erm-email"
                            name="email"
                            value="<?php echo esc_attr( $form_data['email'] ); ?>"
                            readonly
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-phone">
                            Mobile Number
                        </label>

                        <input
                            type="tel"
                            id="pt-erm-phone"
                            name="phone"
                            value="<?php echo $field_value( 'phone' ); ?>"
                            autocomplete="tel"
                            required
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-address">
                            Residential Address
                        </label>

                        <input
                            type="text"
                            id="pt-erm-address"
                            name="residential_address"
                            value="<?php echo $field_value( 'residential_address' ); ?>"
                            autocomplete="street-address"
                            required
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-city">City / Town</label>

                        <input
                            type="text"
                            id="pt-erm-city"
                            name="city"
                            value="<?php echo $field_value( 'city' ); ?>"
                            autocomplete="address-level2"
                            required
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-postcode">Postal Code</label>

                        <input
                            type="text"
                            id="pt-erm-postcode"
                            name="postcode"
                            value="<?php echo $field_value( 'postcode' ); ?>"
                            autocomplete="postal-code"
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-address-ownership">
                            Residential Address Ownership
                        </label>

                        <select
                            id="pt-erm-address-ownership"
                            name="address_ownership"
                            required
                        >
                            <option value="">Select an option</option>
                            <option value="owned" <?php selected( $form_data['address_ownership'] ?? '', 'owned' ); ?>>Owned</option>
                            <option value="rented" <?php selected( $form_data['address_ownership'] ?? '', 'rented' ); ?>>Rented</option>
                            <option value="family" <?php selected( $form_data['address_ownership'] ?? '', 'family' ); ?>>Living with family</option>
                            <option value="other" <?php selected( $form_data['address_ownership'] ?? '', 'other' ); ?>>Other</option>
                        </select>
                    </div>

                </div>

                <!-- STEP 2: PROFESSIONAL DETAILS -->

                <div class="pt-erm-form-step" data-step="2">

                    <h3>Professional Details</h3>

                    <p>
                        Provide details relevant to your applicant type.
                    </p>

                    <!-- BUSINESS FIELDS -->

                    <div
                        class="pt-erm-conditional-fields"
                        data-applicant-type="business"
                        hidden
                    >

                        <h4>Business Information</h4>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-business-name">
                                Registered Business Name
                            </label>

                            <input
                                type="text"
                                id="pt-erm-business-name"
                                name="business_name"
                                value="<?php echo $field_value( 'business_name' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-registration-number">
                                Business Registration Number
                            </label>

                            <input
                                type="text"
                                id="pt-erm-registration-number"
                                name="business_registration_number"
                                value="<?php echo $field_value( 'business_registration_number' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-business-address">
                                Business Address
                            </label>

                            <input
                                type="text"
                                id="pt-erm-business-address"
                                name="business_address"
                                value="<?php echo $field_value( 'business_address' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-business-position">
                                Your Position in the Business
                            </label>

                            <input
                                type="text"
                                id="pt-erm-business-position"
                                name="business_position"
                                value="<?php echo $field_value( 'business_position' ); ?>"
                                placeholder="e.g. Owner, Director, Manager"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-business-nature">
                                Nature of Business
                            </label>

                            <textarea
                                id="pt-erm-business-nature"
                                name="business_nature"
                                rows="4"
                            ><?php echo esc_textarea( $form_data['business_nature'] ?? '' ); ?></textarea>
                        </div>

                    </div>

                    <!-- FREELANCER FIELDS -->

                    <div
                        class="pt-erm-conditional-fields"
                        data-applicant-type="freelancer"
                        hidden
                    >

                        <h4>Professional Information</h4>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-profession">
                                Profession / Occupation
                            </label>

                            <input
                                type="text"
                                id="pt-erm-profession"
                                name="profession"
                                value="<?php echo $field_value( 'profession' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-specialisation">
                                Specialisation
                            </label>

                            <input
                                type="text"
                                id="pt-erm-specialisation"
                                name="specialisation"
                                value="<?php echo $field_value( 'specialisation' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-experience">
                                Years of Experience
                            </label>

                            <input
                                type="number"
                                id="pt-erm-experience"
                                name="years_experience"
                                value="<?php echo $field_value( 'years_experience' ); ?>"
                                min="0"
                                max="100"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-portfolio">
                                Portfolio / Website (Optional)
                            </label>

                            <input
                                type="url"
                                id="pt-erm-portfolio"
                                name="portfolio_url"
                                value="<?php echo $field_value( 'portfolio_url' ); ?>"
                                placeholder="https://"
                            >
                        </div>

                    </div>

                    <!-- STUDENT FIELDS -->

                    <div
                        class="pt-erm-conditional-fields"
                        data-applicant-type="student"
                        hidden
                    >

                        <h4>Student Information</h4>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-institution">
                                Educational Institution
                            </label>

                            <input
                                type="text"
                                id="pt-erm-institution"
                                name="institution"
                                value="<?php echo $field_value( 'institution' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-course">
                                Course / Programme
                            </label>

                            <input
                                type="text"
                                id="pt-erm-course"
                                name="course"
                                value="<?php echo $field_value( 'course' ); ?>"
                            >
                        </div>

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-student-number">
                                Student Number
                            </label>

                            <input
                                type="text"
                                id="pt-erm-student-number"
                                name="student_number"
                                value="<?php echo $field_value( 'student_number' ); ?>"
                            >
                        </div>

                    </div>

                    <!-- INDIVIDUAL INFORMATION -->

                    <div
                        class="pt-erm-conditional-fields"
                        data-applicant-type="individual"
                        hidden
                    >

                        <p>
                            No additional professional details are required
                            for a private individual.
                        </p>

                    </div>

                </div>

                <!-- STEP 3: SUPPORTING DOCUMENTS -->

                <div class="pt-erm-form-step" data-step="3">

                    <h3>Supporting Documents</h3>

                    <p>
                        Upload the documents required to verify your
                        application. Accepted formats and file-size limits
                        will be confirmed during upload.
                    </p>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-id-document">
                            ID / Passport Copy
                        </label>

                        <input
                            type="file"
                            id="pt-erm-id-document"
                            name="id_document"
                            accept=".pdf,.jpg,.jpeg,.png"
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-proof-address">
                            Proof of Residential Address
                        </label>

                        <input
                            type="file"
                            id="pt-erm-proof-address"
                            name="proof_of_address"
                            accept=".pdf,.jpg,.jpeg,.png"
                        >
                    </div>

                    <div
                        class="pt-erm-conditional-fields"
                        data-applicant-type="business"
                        hidden
                    >

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-business-document">
                                Business Registration Certificate
                            </label>

                            <input
                                type="file"
                                id="pt-erm-business-document"
                                name="business_document"
                                accept=".pdf,.jpg,.jpeg,.png"
                            >
                        </div>

                    </div>

                    <div
                        class="pt-erm-conditional-fields"
                        data-applicant-type="student"
                        hidden
                    >

                        <div class="pt-erm-form-field">
                            <label for="pt-erm-student-document">
                                Proof of Student Registration
                            </label>

                            <input
                                type="file"
                                id="pt-erm-student-document"
                                name="student_document"
                                accept=".pdf,.jpg,.jpeg,.png"
                            >
                        </div>

                    </div>

                    <h4>Alternative Contact</h4>

                    <p>
                        Provide someone we can contact if we cannot reach you.
                    </p>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-alternative-name">
                            Contact Person's Name
                        </label>

                        <input
                            type="text"
                            id="pt-erm-alternative-name"
                            name="alternative_contact_name"
                            value="<?php echo $field_value( 'alternative_contact_name' ); ?>"
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-alternative-phone">
                            Contact Person's Mobile Number
                        </label>

                        <input
                            type="tel"
                            id="pt-erm-alternative-phone"
                            name="alternative_contact_phone"
                            value="<?php echo $field_value( 'alternative_contact_phone' ); ?>"
                        >
                    </div>

                    <div class="pt-erm-form-field">
                        <label for="pt-erm-alternative-email">
                            Contact Person's Email (Optional)
                        </label>

                        <input
                            type="email"
                            id="pt-erm-alternative-email"
                            name="alternative_contact_email"
                            value="<?php echo $field_value( 'alternative_contact_email' ); ?>"
                        >
                    </div>

                </div>

                <!-- STEP 4: DECLARATION -->

                <div class="pt-erm-form-step" data-step="4">

                    <h3>Declaration</h3>

                    <p>
                        Please review and confirm the following before
                        submitting your application.
                    </p>

                    <div class="pt-erm-form-field pt-erm-declaration-field">

                        <label>
                            <input
                                type="checkbox"
                                name="declaration_accuracy"
                                value="1"
                                <?php checked( ! empty( $form_data['declaration_accuracy'] ) ); ?>
                                required
                            >

                            I confirm that the information supplied in this
                            application is accurate and complete.
                        </label>

                    </div>

                    <div class="pt-erm-form-field pt-erm-declaration-field">

                        <label>
                            <input
                                type="checkbox"
                                name="declaration_terms"
                                value="1"
                                <?php checked( ! empty( $form_data['declaration_terms'] ) ); ?>
                                required
                            >

                            I agree to comply with the applicable rental
                            terms and conditions.
                        </label>

                    </div>

                    <div class="pt-erm-form-field pt-erm-declaration-field">

                        <label>
                            <input
                                type="checkbox"
                                name="declaration_privacy"
                                value="1"
                                <?php checked( ! empty( $form_data['declaration_privacy'] ) ); ?>
                                required
                            >

                            I acknowledge that my information and supporting
                            documents will be processed for rental account
                            assessment in accordance with the privacy notice.
                        </label>

                    </div>

                    <p class="pt-erm-application-note">
                        Submitting this application does not automatically
                        approve your rental account. Your application must
                        first be reviewed.
                    </p>

                </div>

                <!-- FORM NAVIGATION -->

                <div class="pt-erm-form-actions">

                    <button
                        type="button"
                        class="pt-erm-previous-step"
                        disabled
                    >
                        Previous
                    </button>

                    <button
                        type="button"
                        class="pt-erm-save-draft"
                        disabled
                    >
                        Save Draft
                    </button>

                    <button
                        type="button"
                        class="pt-erm-next-step"
                        disabled
                    >
                        Next Step
                    </button>

                    <button
                        type="submit"
                        class="pt-erm-submit-application"
                        disabled
                    >
                        Submit Application
                    </button>

                </div>

                <div
                    class="pt-erm-application-feedback"
                    role="status"
                    aria-live="polite"
                ></div>

            </form>

            <p class="pt-erm-application-note">
                Your application details and supporting documents will be
                handled securely and used for rental account assessment.
            </p>

        </div>

        <?php

        return ob_get_clean();

    }

    /**
     * Display login and registration options for customers
     * who need to complete a rental application.
     *
     * @return string
     */
    /**
 * Display login and registration instructions for customers
 * who need to complete a rental application.
 *
 * @return string
 */
    private static function render_login_notice() {

        // Load the application stylesheet for logged-out visitors.
        $css_path = PT_ERM_PATH . 'assets/css/application-form.css';

        wp_enqueue_style(
            'pt-erm-application-form',
            PT_ERM_URL . 'assets/css/application-form.css',
            array(),
            file_exists( $css_path ) ? filemtime( $css_path ) : PT_ERM_VERSION
        );

        // Use the WooCommerce My Account page for login and registration.
        $account_url = '';

        if ( function_exists( 'wc_get_page_permalink' ) ) {
            $account_url = wc_get_page_permalink( 'myaccount' );
        }

        // Preserve the application journey through login or registration.
        if ( $account_url ) {
            $account_url = add_query_arg(
                'pt_erm_apply',
                '1',
                $account_url
            );
        } else {
            $account_url = wp_login_url( get_permalink() );
        }

        ob_start();
        ?>

        <div class="pt-erm-application-login">

            <div class="pt-erm-login-intro">
                <span class="pt-erm-login-eyebrow">CUSTOMER PORTAL</span>

                <h2>Apply for a Rental Account</h2>

                <p>
                    To apply for a rental account, you first need to
                    have an account in our customer portal.
                </p>
            </div>

            <div class="pt-erm-login-instructions">

                <div class="pt-erm-login-option">

                    <span class="pt-erm-login-number">01</span>

                    <div>
                        <h3>Already have a portal account?</h3>

                        <p>
                            Click the button below and sign in using
                            your existing account details. Once you
                            have logged in, you will be redirected
                            straight to the rental application.
                        </p>
                    </div>

                </div>

                <div class="pt-erm-login-divider"></div>

                <div class="pt-erm-login-option">

                    <span class="pt-erm-login-number">02</span>

                    <div>
                        <h3>New to the customer portal?</h3>

                        <p>
                            Click the button below and create an
                            account using your email address. We will
                            send you an email with a link to set your
                            password.
                        </p>

                        <p>
                            After setting your password, return to
                            the portal and sign in. You will then be
                            redirected to the rental application.
                        </p>
                    </div>

                </div>

            </div>

            <div class="pt-erm-login-action">

                <a
                    class="pt-erm-login-button"
                    href="<?php echo esc_url( $account_url ); ?>"
                >
                    Sign In or Create an Account
                    <span aria-hidden="true">&rarr;</span>
                </a>

                <p>
                    You will return to this application once you
                    have successfully signed in.
                </p>

            </div>

        </div>

        <?php

        return ob_get_clean();

    }

    /**
     * Load application form assets.
     */
    private static function enqueue_assets() {

        $css_path = PT_ERM_PATH . 'assets/css/application-form.css';
        $js_path  = PT_ERM_PATH . 'assets/js/application-form.js';

        wp_enqueue_style(
            'pt-erm-application-form',
            PT_ERM_URL . 'assets/css/application-form.css',
            array(),
            file_exists( $css_path ) ? filemtime( $css_path ) : PT_ERM_VERSION
        );

        wp_enqueue_script(
            'pt-erm-application-form',
            PT_ERM_URL . 'assets/js/application-form.js',
            array(),
            file_exists( $js_path ) ? filemtime( $js_path ) : PT_ERM_VERSION,
            true
        );

        wp_localize_script(
            'pt-erm-application-form',
            'ptErmApplication',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'pt_erm_save_application' ),
            )
        );

    }

}
