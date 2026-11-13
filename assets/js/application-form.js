document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('pt-erm-application-form');

    if (!form) {
        return;
    }

    const steps = Array.from(
        form.querySelectorAll('.pt-erm-form-step')
    );

    const progressSteps = Array.from(
        document.querySelectorAll('.pt-erm-progress-step')
    );

    const applicantType = form.querySelector('[name="applicant_type"]');
    const applicationIdField = form.querySelector('[name="application_id"]');

    const previousButton = form.querySelector('.pt-erm-previous-step');
    const nextButton = form.querySelector('.pt-erm-next-step');
    const saveButton = form.querySelector('.pt-erm-save-draft');
    const submitButton = form.querySelector('.pt-erm-submit-application');
    const feedback = form.querySelector('.pt-erm-application-feedback');

    let currentStep = 1;
    let isSaving = false;
    let isSubmitting = false;
    let isSubmitted = false;

    const totalSteps = steps.length;

    if (
        totalSteps === 0 ||
        !previousButton ||
        !nextButton ||
        !saveButton ||
        !submitButton ||
        !applicationIdField
    ) {
        return;
    }

    /**
     * Disable native browser validation.
     * Validation is handled step by step below.
     */
    form.noValidate = true;

    /**
     * Display customer feedback.
     */
    function showFeedback(message, type = 'info') {

        if (!feedback) {
            return;
        }

        feedback.textContent = message;
        feedback.className =
            'pt-erm-application-feedback ' + type;

    }

    /**
     * Update conditional fields based on applicant type.
     */
    function updateConditionalFields() {

        const selectedType = applicantType
            ? applicantType.value
            : '';

        const conditionalGroups = form.querySelectorAll(
            '.pt-erm-conditional-fields'
        );

        conditionalGroups.forEach(function (group) {

            const shouldShow =
                group.dataset.applicantType === selectedType;

            group.hidden = !shouldShow;

            group.querySelectorAll(
                'input, select, textarea'
            ).forEach(function (field) {
                field.disabled = !shouldShow;
            });

        });

    }

    /**
     * Validate one form step.
     */
    function validateStep(stepNumber) {

        const step = steps[stepNumber - 1];

        if (!step) {
            return false;
        }

        const fields = step.querySelectorAll(
            'input:not(:disabled), select:not(:disabled), textarea:not(:disabled)'
        );

        for (const field of fields) {

            if (
                field.type === 'hidden' ||
                field.type === 'button' ||
                field.type === 'submit'
            ) {
                continue;
            }

            if (!field.checkValidity()) {

                field.reportValidity();
                field.focus();

                return false;

            }

        }

        return true;

    }

    /**
     * Validate all steps before final submission.
     */
    function validateAllSteps() {

        for (let index = 1; index <= totalSteps; index++) {

            if (!validateStep(index)) {

                showStep(index);

                const step = steps[index - 1];
                const invalidField = step.querySelector(
                    ':invalid:not(:disabled)'
                );

                if (invalidField) {
                    invalidField.reportValidity();
                    invalidField.focus();
                }

                return false;

            }

        }

        return true;

    }

    /**
     * Display a requested form step.
     */
    function showStep(stepNumber) {

        if (stepNumber < 1 || stepNumber > totalSteps) {
            return;
        }

        currentStep = stepNumber;

        steps.forEach(function (step, index) {

            const isActive = index + 1 === currentStep;

            step.classList.toggle('active', isActive);
            step.hidden = !isActive;

        });

        progressSteps.forEach(function (step, index) {

            const number = index + 1;

            step.classList.toggle(
                'active',
                number === currentStep
            );

            step.classList.toggle(
                'completed',
                number < currentStep
            );

        });

        previousButton.disabled =
            currentStep === 1 || isSaving || isSubmitting;

        nextButton.hidden = currentStep === totalSteps;
        nextButton.disabled = isSaving || isSubmitting;

        saveButton.disabled =
            isSaving || isSubmitting || isSubmitted;

        submitButton.hidden =
            currentStep !== totalSteps || isSubmitted;

        submitButton.disabled =
            isSaving || isSubmitting || isSubmitted;

        const application = document.querySelector(
            '.pt-erm-application'
        );

        if (application) {

            application.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });

        }

    }

    /**
     * Update button states during an AJAX request.
     */
    function updateButtonStates() {

        previousButton.disabled =
            currentStep === 1 || isSaving || isSubmitting;

        nextButton.disabled = isSaving || isSubmitting;

        saveButton.disabled =
            isSaving || isSubmitting || isSubmitted;

        submitButton.disabled =
            isSaving || isSubmitting || isSubmitted;

    }

    /**
     * Send application data to WordPress.
     *
     * @param {string} action AJAX action.
     */
    async function sendApplication(action) {

        if (!window.ptErmApplication ||
            !ptErmApplication.ajaxUrl ||
            !ptErmApplication.nonce) {

            showFeedback(
                'The application service is unavailable. Please refresh the page.',
                'error'
            );

            return false;

        }

        const formData = new FormData(form);

        formData.set('action', action);

        formData.set(
            'pt_erm_application_nonce',
            ptErmApplication.nonce
        );

        try {

            const response = await fetch(
                ptErmApplication.ajaxUrl,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {

                const message =
                    result &&
                    result.data &&
                    result.data.message
                        ? result.data.message
                        : 'Something went wrong. Please try again.';

                showFeedback(message, 'error');

                return false;

            }

            if (result.data.application_id) {

                applicationIdField.value =
                    result.data.application_id;

            }

            showFeedback(
                result.data.message || 'Your application was saved.',
                'success'
            );

            return result.data;

        } catch (error) {

            showFeedback(
                'We could not connect to the application service. Please check your connection and try again.',
                'error'
            );

            return false;

        }

    }

    /**
     * Save the current application as a draft.
     */
    async function saveDraft() {

        if (isSaving || isSubmitting || isSubmitted) {
            return;
        }

        isSaving = true;
        updateButtonStates();

        showFeedback('Saving your application...', 'info');

        const result = await sendApplication(
            'pt_erm_save_application'
        );

        isSaving = false;
        updateButtonStates();

        if (result) {
            showFeedback(
                result.message || 'Your application draft has been saved.',
                'success'
            );
        }

    }

    /**
     * Submit the completed application.
     */
    async function submitApplication() {

        if (isSaving || isSubmitting || isSubmitted) {
            return;
        }

        if (!validateAllSteps()) {
            return;
        }

        if (!applicationIdField.value) {

            showFeedback(
                'Please save your application draft before submitting it.',
                'error'
            );

            return;

        }

        isSubmitting = true;
        updateButtonStates();

        showFeedback('Submitting your application...', 'info');

        const result = await sendApplication(
            'pt_erm_submit_application'
        );

        isSubmitting = false;

        if (result) {

            isSubmitted = true;

            updateButtonStates();

            previousButton.disabled = true;
            nextButton.hidden = true;
            saveButton.disabled = true;
            submitButton.hidden = true;

            showFeedback(
                result.message ||
                'Your application has been submitted and is awaiting review.',
                'success'
            );

            return;

        }

        updateButtonStates();

    }

    /**
     * Applicant type changes.
     */
    if (applicantType) {

        applicantType.addEventListener('change', function () {

            updateConditionalFields();

            showFeedback('');

        });

    }

    /**
     * Next step.
     */
    nextButton.addEventListener('click', function () {

        if (isSaving || isSubmitting || isSubmitted) {
            return;
        }

        if (!validateStep(currentStep)) {
            return;
        }

        showStep(currentStep + 1);

    });

    /**
     * Previous step.
     */
    previousButton.addEventListener('click', function () {

        if (isSaving || isSubmitting || isSubmitted) {
            return;
        }

        showStep(currentStep - 1);

    });

    /**
     * Save draft.
     */
    saveButton.addEventListener('click', function (event) {

        event.preventDefault();

        saveDraft();

    });

    /**
     * Submit application.
     */
    submitButton.addEventListener('click', function (event) {

        event.preventDefault();

        submitApplication();

    });

    /**
     * Prevent normal browser form submission.
     */
    form.addEventListener('submit', function (event) {

        event.preventDefault();

        submitApplication();

    });

    /**
     * Initialise the form.
     */
    updateConditionalFields();

    showStep(1);

});
