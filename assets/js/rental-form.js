document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.pt-erm-rental-form').forEach(function (form) {

        const startDate = form.querySelector('[name="pt_erm_start_date"]');
        const endDate = form.querySelector('[name="pt_erm_end_date"]');
        const quantity = form.querySelector('[name="quantity"]');
        const decrease = form.querySelector('.pt-erm-quantity-minus');
        const increase = form.querySelector('.pt-erm-quantity-plus');

        const summary = form.querySelector('.pt-erm-rental-summary');
        const durationOutput = form.querySelector('[data-rental-duration]');
        const quantityOutput = form.querySelector('[data-rental-quantity]');
        const totalOutput = form.querySelector('[data-rental-total]');
        const requiresProductDates = 'item' === form.dataset.schedulingMode;

        if (!quantity || !summary || (requiresProductDates && (!startDate || !endDate))) {
            return;
        }

        const dailyRate = parseFloat(form.dataset.dailyRate) || 0;
        const currencySymbol = form.dataset.currencySymbol || '';
        const decimals = parseInt(form.dataset.decimals || '2', 10);

        function formatMoney(amount) {
            return currencySymbol + Number(amount).toFixed(decimals);
        }

        function getRentalDays() {

            if (!requiresProductDates || !startDate.value || !endDate.value) {
                return 0;
            }

            const start = new Date(startDate.value + 'T00:00:00Z');
            const end = new Date(endDate.value + 'T00:00:00Z');

            return Math.round((end - start) / 86400000);

        }

        function updateSummary() {

            const days = getRentalDays();
            const units = Math.max(1, parseInt(quantity.value, 10) || 1);

            quantity.value = units;

            quantityOutput.textContent = units;

            if (requiresProductDates && days > 0 && dailyRate > 0) {

                const total = dailyRate * days * units;

                if (durationOutput) {
                    durationOutput.textContent = days + (days === 1 ? ' day' : ' days');
                }
                if (totalOutput) {
                    totalOutput.textContent = formatMoney(total);
                }

            } else if (requiresProductDates) {

                if (durationOutput) {
                    durationOutput.textContent = 'Not selected';
                }
                if (totalOutput) {
                    totalOutput.textContent = 'Not calculated';
                }

            }

        }

        if (requiresProductDates) {
            startDate.addEventListener('change', function () {

                if (startDate.value) {

                    const nextDay = new Date(startDate.value + 'T00:00:00Z');
                    nextDay.setUTCDate(nextDay.getUTCDate() + 1);

                    endDate.min = nextDay.toISOString().slice(0, 10);

                    if (endDate.value && endDate.value <= startDate.value) {
                        endDate.value = '';
                    }
                }

                updateSummary();

            });

            endDate.addEventListener('change', updateSummary);
        }
        quantity.addEventListener('input', updateSummary);

        if (decrease) {
            decrease.addEventListener('click', function () {
                quantity.value = Math.max(1, (parseInt(quantity.value, 10) || 1) - 1);
                updateSummary();
            });
        }

        if (increase) {
            increase.addEventListener('click', function () {
                quantity.value = (parseInt(quantity.value, 10) || 1) + 1;
                updateSummary();
            });
        }

        form.addEventListener('submit', function (event) {

            if (!requiresProductDates) {
                return;
            }

            const days = getRentalDays();

            if (!startDate.value || !endDate.value || days < 1) {
                event.preventDefault();
                alert('Please select a valid collection and return date.');
            }

        });

        updateSummary();

    });

});
