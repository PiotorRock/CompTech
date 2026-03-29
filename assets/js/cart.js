document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('click', function (event) {
        var button = event.target.closest('.qty-btn');
        if (!button) {
            return;
        }
        var control = button.closest('.quantity-control');
        if (!control) {
            return;
        }
        var input = control.querySelector('input[type="number"]');
        if (!input) {
            return;
        }
        var current = parseInt(input.value || '1', 10);
        if (isNaN(current) || current < 1) {
            current = 1;
        }
        if (button.getAttribute('data-direction') === 'minus') {
            current = Math.max(1, current - 1);
        } else {
            current = current + 1;
        }
        input.value = current;
    });
});
