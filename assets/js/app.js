(function () {
    var StoreUI = {
        wishlistIds: [],
        _initialized: false,

        init: function () {
            if (this._initialized) {
                return;
            }
            this._initialized = true;
            this.bindEvents();
            this.initHeaderToggle();
            this.loadCart();
            this.loadWishlist();
        },

        apiRequest: function (url, options) {
            options = options || {};
            return fetch(url, options).then(function (response) {
                return response.json().then(function (data) {
                    return { response: response, data: data };
                }).catch(function () {
                    return { response: response, data: {} };
                });
            });
        },


        initHeaderToggle: function () {
            if (window.CompTechHeader && typeof window.CompTechHeader.init === 'function') {
                window.CompTechHeader.init();
                return;
            }

            var headerShell = document.getElementById('site-header-shell');
            var toggle = document.querySelector('.header-toggle');
            if (!headerShell || !toggle || headerShell.dataset.menuBound === '1') {
                return;
            }

            headerShell.dataset.menuBound = '1';

            var syncState = function (isOpen) {
                headerShell.classList.toggle('is-open', isOpen);
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                document.body.classList.toggle('menu-open', isOpen && window.innerWidth <= 900);
            };

            var closeHeader = function () {
                syncState(false);
            };

            toggle.addEventListener('click', function () {
                var isOpen = !headerShell.classList.contains('is-open');
                syncState(isOpen);
            });

            document.addEventListener('click', function (event) {
                if (window.innerWidth > 900) {
                    return;
                }
                if (!headerShell.contains(event.target)) {
                    closeHeader();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeHeader();
                }
            });

            var navLinks = document.querySelectorAll('.nav-menu--enhanced a, .header-actions--enhanced a');
            Array.prototype.forEach.call(navLinks, function (link) {
                link.addEventListener('click', function () {
                    if (window.innerWidth <= 900) {
                        closeHeader();
                    }
                });
            });

            window.addEventListener('resize', function () {
                if (window.innerWidth > 900) {
                    closeHeader();
                } else if (!headerShell.classList.contains('is-open')) {
                    document.body.classList.remove('menu-open');
                }
            });
        },
        bindEvents: function () {
            var self = this;
            document.addEventListener('click', function (event) {
                var cartButton = event.target.closest('.add-to-cart');
                if (cartButton) {
                    event.preventDefault();
                    self.handleAddToCart(cartButton);
                    return;
                }

                var wishlistButton = event.target.closest('.add-to-wishlist');
                if (wishlistButton) {
                    event.preventDefault();
                    self.handleWishlistToggle(wishlistButton);
                    return;
                }

                var clickableCard = event.target.closest('.product-card[data-product-url], .wishlist-card[data-product-url], .catalog-card[data-product-url]');
                if (clickableCard && !event.target.closest('a, button, input, select, textarea, label, summary, [role="button"]')) {
                    window.location.href = clickableCard.getAttribute('data-product-url');
                    return;
                }

                var qtyButton = event.target.closest('.qty-btn');
                if (qtyButton) {
                    if (qtyButton.closest('.cart-item-form[data-ajax="off"]')) {
                        return;
                    }
                    event.preventDefault();
                    self.handleQuantityButton(qtyButton);
                }
            });

            document.addEventListener('keydown', function (event) {
                var clickableCard = event.target.closest('.product-card[data-product-url], .wishlist-card[data-product-url], .catalog-card[data-product-url]');
                if (!clickableCard) {
                    return;
                }
                if (event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }
                if (event.target.closest('a, button, input, select, textarea, label, summary, [role="button"]')) {
                    return;
                }
                event.preventDefault();
                window.location.href = clickableCard.getAttribute('data-product-url');
            });

            document.addEventListener('input', function (event) {
                var quantityInput = event.target.closest('.cart-item-form input[name="quantity"]');
                if (quantityInput) {
                    if (quantityInput.form && quantityInput.form.matches('[data-ajax="off"]')) {
                        return;
                    }
                    self.scheduleCartQuantityUpdate(quantityInput.form, quantityInput.value, false);
                }
            });

            document.addEventListener('change', function (event) {
                var quantityInput = event.target.closest('.cart-item-form input[name="quantity"]');
                if (quantityInput) {
                    if (quantityInput.form && quantityInput.form.matches('[data-ajax="off"]')) {
                        return;
                    }
                    self.scheduleCartQuantityUpdate(quantityInput.form, quantityInput.value, true);
                }
            });

            document.addEventListener('submit', function (event) {
                var form = event.target.closest('.cart-item-form');
                if (form) {
                    if (form.matches('[data-ajax="off"]')) {
                        return;
                    }
                    event.preventDefault();
                    var input = form.querySelector('input[name="quantity"]');
                    self.submitCartQuantity(form, input ? input.value : 0);
                }
            });
        },

        loadCart: function () {
            var self = this;
            this.apiRequest(API_BASE + '/cart').then(function (result) {
                self.updateCartUI(result.data || {});
            }).catch(function () {});
        },

        loadWishlist: function () {
            var self = this;
            this.apiRequest(API_BASE + '/wishlist/ids').then(function (result) {
                if (result.response.status === 401) {
                    self.updateWishlistUI(0);
                    return;
                }
                var ids = result.data && result.data.product_ids ? result.data.product_ids : [];
                self.wishlistIds = ids;
                self.updateWishlistUI(result.data && result.data.count ? result.data.count : ids.length);
                self.syncWishlistButtons();
            }).catch(function () {
                self.updateWishlistUI(0);
            });
        },

        updateCartUI: function (cart) {
            var count = cart && cart.total_items ? cart.total_items : 0;
            var total = cart && cart.total_price ? cart.total_price : 0;
            var cartCount = document.getElementById('cart-count');
            var cartTotal = document.getElementById('cart-total');
            if (cartCount) {
                cartCount.textContent = count;
                cartCount.style.display = 'flex';
            }
            if (cartTotal) {
                cartTotal.textContent = this.formatMoney(total);
            }
        },

        updateWishlistUI: function (count) {
            var wishlistCount = document.getElementById('wishlist-count');
            if (wishlistCount) {
                wishlistCount.textContent = count || 0;
                wishlistCount.style.display = 'flex';
            }
        },

        syncWishlistButtons: function () {
            var self = this;
            var buttons = document.querySelectorAll('.add-to-wishlist[data-product-id]');
            Array.prototype.forEach.call(buttons, function (button) {
                var productId = parseInt(button.getAttribute('data-product-id'), 10);
                var isActive = self.wishlistIds.indexOf(productId) !== -1;
                button.classList.toggle('active', isActive);
                var icon = button.querySelector('i');
                if (icon) {
                    icon.className = isActive ? 'fas fa-heart' : 'far fa-heart';
                }
                if (isActive) {
                    button.style.borderColor = '#fecdd3';
                    button.style.color = '#e11d48';
                } else {
                    button.style.borderColor = '';
                    button.style.color = '';
                }
            });
        },

        handleAddToCart: function (button) {
            var self = this;
            var productId = button.getAttribute('data-product-id');
            var quantity = button.getAttribute('data-quantity') || 1;
            button.disabled = true;
            this.apiRequest(API_BASE + '/cart/add', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ product_id: productId, quantity: quantity })
            }).then(function (result) {
                if (result.data && result.data.success) {
                    self.updateCartUI(result.data.cart || {});
                    self.showNotification('Товар добавлен в корзину', 'success');
                } else {
                    self.showNotification(result.data && result.data.error ? result.data.error : 'Не удалось добавить товар', 'error');
                }
            }).catch(function () {
                self.showNotification('Ошибка при добавлении в корзину', 'error');
            }).then(function () {
                button.disabled = false;
            });
        },

        handleWishlistToggle: function (button) {
            var self = this;
            var productId = parseInt(button.getAttribute('data-product-id'), 10);
            if (!productId) {
                return;
            }

            button.disabled = true;
            this.apiRequest(API_BASE + '/wishlist/toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ product_id: productId })
            }).then(function (result) {
                if (result.response.status === 401) {
                    self.showNotification('Войдите в аккаунт, чтобы пользоваться избранным', 'error');
                    setTimeout(function () {
                        var redirectPath = window.location.pathname.replace(BASE_URL, '') + window.location.search;
                        window.location.href = BASE_URL + '/auth.php?redirect=' + encodeURIComponent(redirectPath || '/wishlist.php');
                    }, 600);
                    return;
                }

                if (result.data && result.data.success) {
                    if (result.data.in_wishlist) {
                        if (self.wishlistIds.indexOf(productId) === -1) {
                            self.wishlistIds.push(productId);
                        }
                        self.showNotification('Добавлено в избранное', 'success');
                    } else {
                        self.wishlistIds = self.wishlistIds.filter(function (id) { return id !== productId; });
                        self.showNotification('Удалено из избранного', 'success');
                    }
                    self.updateWishlistUI(result.data.count || self.wishlistIds.length);
                    self.syncWishlistButtons();
                } else {
                    self.showNotification(result.data && result.data.error ? result.data.error : 'Не удалось обновить избранное', 'error');
                }
            }).catch(function () {
                self.showNotification('Ошибка при работе с избранным', 'error');
            }).then(function () {
                button.disabled = false;
            });
        },
        handleQuantityButton: function (button) {
            var form = button.closest('.cart-item-form');
            if (!form || form.dataset.updating === '1') {
                return;
            }

            var input = form.querySelector('input[name="quantity"]');
            if (!input) {
                return;
            }

            var current = parseInt(input.value || '0', 10);
            if (isNaN(current) || current < 0) {
                current = 0;
            }

            if (button.getAttribute('data-direction') === 'minus') {
                current = Math.max(0, current - 1);
            } else {
                current = current + 1;
            }

            input.value = current;
            this.submitCartQuantity(form, current);
        },

        scheduleCartQuantityUpdate: function (form, quantity, immediate) {
            if (!form) {
                return;
            }

            if (form._quantityTimer) {
                clearTimeout(form._quantityTimer);
            }

            if (immediate) {
                this.submitCartQuantity(form, quantity);
                return;
            }

            var self = this;
            form._quantityTimer = setTimeout(function () {
                self.submitCartQuantity(form, quantity);
            }, 450);
        },

        submitCartQuantity: function (form, quantity) {
            var self = this;
            if (!form || form.dataset.updating === '1') {
                return;
            }

            var cartItemInput = form.querySelector('input[name="cart_item_id"]');
            if (!cartItemInput) {
                return;
            }

            var normalizedQuantity = parseInt(quantity, 10);
            if (isNaN(normalizedQuantity) || normalizedQuantity < 0) {
                normalizedQuantity = 0;
            }

            var payload = { cart_item_id: parseInt(cartItemInput.value, 10) || 0 };
            var endpoint = '/cart/remove';
            if (normalizedQuantity > 0) {
                endpoint = '/cart/update';
                payload.quantity = normalizedQuantity;
            }

            form.dataset.updating = '1';
            form.classList.add('is-updating');

            var controls = form.querySelectorAll('button, input');
            Array.prototype.forEach.call(controls, function (control) {
                control.disabled = true;
            });

            this.apiRequest(API_BASE + endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload)
            }).then(function (result) {
                if (result.data && result.data.success) {
                    self.updateCartUI(result.data.cart || {});
                    window.location.reload();
                    return;
                }
                self.showNotification(result.data && result.data.error ? result.data.error : 'Не удалось обновить корзину', 'error');
            }).catch(function () {
                self.showNotification('Ошибка при обновлении корзины', 'error');
            }).then(function () {
                form.dataset.updating = '0';
                form.classList.remove('is-updating');
                Array.prototype.forEach.call(controls, function (control) {
                    control.disabled = false;
                });
            });
        },


        showNotification: function (message, type) {
            type = type || 'success';
            var notification = document.createElement('div');
            notification.className = 'notification notification-' + type;
            notification.textContent = message;
            document.body.appendChild(notification);
            setTimeout(function () {
                notification.remove();
            }, 2800);
        },

        formatMoney: function (value) {
            value = parseFloat(value || 0);
            return value.toLocaleString('ru-RU') + ' ₽';
        }
    };

    window.StoreUI = StoreUI;
    window.Cart = StoreUI;

    document.addEventListener('DOMContentLoaded', function () {
        StoreUI.init();
    });
})();
