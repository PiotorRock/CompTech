(function () {
    var pendingKey = 'comptech_builder_pending_component';
    var stateKey = 'comptech_builder_state';

    function showNotification(message, type) {
        if (window.StoreUI && typeof window.StoreUI.showNotification === 'function') {
            window.StoreUI.showNotification(message, type || 'success');
        }
    }

    function safeParse(value) {
        if (!value) {
            return null;
        }
        try {
            return JSON.parse(value);
        } catch (e) {
            return null;
        }
    }

    function readBuilderState() {
        var state = safeParse(localStorage.getItem(stateKey));
        if (!state || typeof state !== 'object') {
            return { selected: {}, buildName: '', loadedBuildId: 0 };
        }
        if (!state.selected || typeof state.selected !== 'object') {
            state.selected = {};
        }
        return state;
    }

    function initProductGallery() {
        var mainImage = document.getElementById('product-main-image');
        var thumbs = document.querySelectorAll('.gallery-thumb[data-image-src]');

        if (!mainImage || !thumbs.length) {
            return;
        }

        var activateThumb = function (activeThumb) {
            Array.prototype.forEach.call(thumbs, function (thumb) {
                thumb.classList.toggle('is-active', thumb === activeThumb);
                thumb.setAttribute('aria-pressed', thumb === activeThumb ? 'true' : 'false');
            });
        };

        Array.prototype.forEach.call(thumbs, function (thumb) {
            thumb.addEventListener('click', function () {
                var newSrc = thumb.getAttribute('data-image-src') || '';
                var newAlt = thumb.getAttribute('data-image-alt') || mainImage.getAttribute('alt') || '';

                if (!newSrc) {
                    return;
                }

                mainImage.setAttribute('src', newSrc);
                mainImage.setAttribute('alt', newAlt);
                activateThumb(thumb);
            });
        });

        var initialActiveThumb = document.querySelector('.gallery-thumb.is-active[data-image-src]') || thumbs[0];
        if (initialActiveThumb) {
            activateThumb(initialActiveThumb);
        }
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.add-to-builder');
        if (!button) {
            return;
        }

        event.preventDefault();

        var type = button.getAttribute('data-builder-type') || '';
        var id = parseInt(button.getAttribute('data-product-id') || '0', 10);
        if (!type || !id) {
            showNotification('Не удалось определить тип компонента', 'error');
            return;
        }

        var product = {
            id: id,
            name: button.getAttribute('data-product-name') || '',
            price: parseFloat(button.getAttribute('data-product-price') || '0') || 0,
            slug: button.getAttribute('data-product-slug') || '',
            brand_name: button.getAttribute('data-product-brand') || '',
            image: button.getAttribute('data-product-image') || ''
        };

        var state = readBuilderState();
        state.selected[type] = product;
        localStorage.setItem(stateKey, JSON.stringify(state));
        localStorage.setItem(pendingKey, JSON.stringify({ type: type, product: product }));

        showNotification('Товар добавлен в сборку. Открываем конструктор…', 'success');
        window.location.href = BASE_URL + '/pc-builder.php';
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initProductGallery);
    } else {
        initProductGallery();
    }
})();
