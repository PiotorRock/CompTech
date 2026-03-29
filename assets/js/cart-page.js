(function () {
    function sanitizeQuantity(value) {
        return String(value || '').replace(/[^\d]/g, '');
    }

    function normalizeQuantity(value) {
        var cleaned = sanitizeQuantity(value);
        if (cleaned === '') {
            return 0;
        }

        var parsed = parseInt(cleaned, 10);
        return isNaN(parsed) || parsed < 0 ? 0 : parsed;
    }

    function submitCartForm(form) {
        if (!form || form.dataset.submitting === '1') {
            return;
        }

        form.dataset.submitting = '1';
        form.submit();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.addEventListener('click', function (event) {
            var button = event.target.closest('.cart-item-form[data-ajax="off"] .qty-btn');
            if (!button) {
                return;
            }

            event.preventDefault();

            var form = button.closest('.cart-item-form');
            var input = form ? form.querySelector('.qty-input') : null;
            if (!form || !input) {
                return;
            }

            var current = normalizeQuantity(input.value);
            if (button.getAttribute('data-direction') === 'minus') {
                current = Math.max(0, current - 1);
            } else {
                current = current + 1;
            }

            input.value = current;
            submitCartForm(form);
        });

        document.addEventListener('input', function (event) {
            var input = event.target.closest('.cart-item-form[data-ajax="off"] .qty-input');
            if (!input) {
                return;
            }

            var form = input.form;
            input.value = sanitizeQuantity(input.value);

            if (!form || form.dataset.submitting === '1') {
                return;
            }

            if (form._quantityTimer) {
                clearTimeout(form._quantityTimer);
            }

            form._quantityTimer = setTimeout(function () {
                input.value = normalizeQuantity(input.value);
                submitCartForm(form);
            }, 450);
        });

        document.addEventListener('change', function (event) {
            var input = event.target.closest('.cart-item-form[data-ajax="off"] .qty-input');
            if (!input) {
                return;
            }

            var form = input.form;
            input.value = normalizeQuantity(input.value);
            submitCartForm(form);
        });

        document.addEventListener('keydown', function (event) {
            var input = event.target.closest('.cart-item-form[data-ajax="off"] .qty-input');
            if (!input || event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            input.value = normalizeQuantity(input.value);
            submitCartForm(input.form);
        });
    });
})();
