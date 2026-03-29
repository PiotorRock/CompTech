const PCBuilder = {
    selected: {},
    compatibilityResult: null,
    currentType: null,
    currentBuildId: 0,
    page: 1,
    pageSize: 6,
    allProducts: [],
    filteredProducts: [],
    draftKey: 'comptech_pc_builder_draft_v3',
    searchTimer: null,
    componentsMeta: {
        cpu: { category: 'processors', title: 'Процессор', summary: 'Процессоры' },
        motherboard: { category: 'motherboards', title: 'Материнская плата', summary: 'Материнские платы' },
        gpu: { category: 'video-cards', title: 'Видеокарта', summary: 'Видеокарты' },
        ram: { category: 'memory', title: 'Оперативная память', summary: 'Оперативная память' },
        storage: { category: 'storage', title: 'Накопитель', summary: 'Накопители' },
        psu: { category: 'power-supplies', title: 'Блок питания', summary: 'Блоки питания' },
        case: { category: 'cases', title: 'Корпус', summary: 'Корпуса' },
        cooler: { category: 'cooling', title: 'Охлаждение', summary: 'Охлаждение' }
    },

    init() {
        const builderRoot = document.querySelector('.pc-builder');
        if (!builderRoot) {
            return;
        }

        this.currentBuildId = parseInt(builderRoot.dataset.buildId || '0', 10) || 0;

        document.querySelectorAll('.btn-select').forEach((btn) => {
            btn.addEventListener('click', () => {
                const type = btn.dataset.type;
                this.openModal(type);
            });
        });

        document.querySelectorAll('.btn-remove').forEach((btn) => {
            btn.addEventListener('click', () => {
                const type = btn.dataset.type;
                this.removeComponent(type);
            });
        });

        const checkBtn = document.getElementById('check-compatibility');
        if (checkBtn) {
            checkBtn.addEventListener('click', () => this.checkCompatibility());
        }

        const addToCartBtn = document.getElementById('add-to-cart');
        if (addToCartBtn) {
            addToCartBtn.addEventListener('click', () => this.addBuildToCart());
        }

        const saveBtn = document.getElementById('save-build');
        if (saveBtn) {
            saveBtn.addEventListener('click', () => this.saveBuild());
        }

        const clearBtn = document.getElementById('clear-build');
        if (clearBtn) {
            clearBtn.addEventListener('click', () => this.clearBuild());
        }

        const modal = document.getElementById('component-modal');
        if (modal) {
            const closeBtn = modal.querySelector('.modal-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => this.closeModal());
            }
            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    this.closeModal();
                }
            });
        }

        const searchInput = document.getElementById('component-search');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(() => {
                    this.page = 1;
                    this.applyFilters();
                }, 120);
            });
        }

        const brandSelect = document.getElementById('component-brand');
        if (brandSelect) {
            brandSelect.addEventListener('change', () => {
                this.page = 1;
                this.applyFilters();
            });
        }

        const sortSelect = document.getElementById('component-sort');
        if (sortSelect) {
            sortSelect.addEventListener('change', () => {
                this.page = 1;
                this.applyFilters();
            });
        }

        const buildNameInput = document.getElementById('build-name');
        if (buildNameInput) {
            buildNameInput.addEventListener('input', () => this.saveDraft());
        }

        this.restoreDraft();

        if (this.currentBuildId > 0) {
            this.loadBuild(this.currentBuildId);
        } else {
            this.updateSummary();
        }
    },

    normalizeType(type) {
        return type === 'cooling' ? 'cooler' : type;
    },

    normalizeProduct(product) {
        const normalized = Object.assign({}, product || {});
        normalized.id = parseInt(normalized.id || 0, 10) || 0;
        normalized.price = parseFloat(normalized.price || 0) || 0;
        normalized.tdp = normalized.tdp !== undefined && normalized.tdp !== null ? parseFloat(normalized.tdp) || 0 : null;
        normalized.psu_wattage = normalized.psu_wattage !== undefined && normalized.psu_wattage !== null ? parseFloat(normalized.psu_wattage) || 0 : null;
        normalized.image = normalized.image || normalized.image_url || (BASE_URL + '/assets/images/no-image.png');
        normalized.name = normalized.name || 'Без названия';
        normalized.brand_name = normalized.brand_name || '';
        normalized.type_socket = normalized.type_socket || normalized.socket || '';
        normalized.type_ram = normalized.type_ram || normalized.ram_type || '';
        return normalized;
    },

    getBuildName() {
        const input = document.getElementById('build-name');
        return input && input.value.trim() ? input.value.trim() : 'Моя сборка';
    },

    setBuildName(name) {
        const input = document.getElementById('build-name');
        if (input) {
            input.value = name || 'Моя сборка';
        }
    },

    openModal(type) {
        const normalizedType = this.normalizeType(type);
        const meta = this.componentsMeta[normalizedType];
        const modal = document.getElementById('component-modal');
        if (!meta || !modal) {
            return;
        }

        this.currentType = normalizedType;
        this.page = 1;
        this.allProducts = [];
        this.filteredProducts = [];

        const title = document.getElementById('modal-title');
        if (title) {
            title.textContent = `Выбор: ${meta.summary}`;
        }

        const searchInput = document.getElementById('component-search');
        const brandSelect = document.getElementById('component-brand');
        const sortSelect = document.getElementById('component-sort');
        if (searchInput) {
            searchInput.value = '';
        }
        if (brandSelect) {
            brandSelect.innerHTML = '<option value="">Все бренды</option>';
            brandSelect.value = '';
        }
        if (sortSelect) {
            sortSelect.value = 'price_asc';
        }

        modal.classList.add('open');
        this.renderProductsLoading();
        this.loadProducts();
    },

    closeModal() {
        const modal = document.getElementById('component-modal');
        if (modal) {
            modal.classList.remove('open');
        }
    },

    renderProductsLoading() {
        const container = document.getElementById('component-products');
        const pagination = document.getElementById('component-pagination');
        if (container) {
            container.innerHTML = '<div class="products-empty-state"><i class="fas fa-spinner fa-spin"></i><p>Загружаем товары…</p></div>';
        }
        if (pagination) {
            pagination.innerHTML = '';
        }
    },

    async loadProducts() {
        const meta = this.componentsMeta[this.currentType];
        if (!meta) {
            return;
        }

        const params = new URLSearchParams();
        params.set('category', meta.category);
        params.set('limit', '60');
        params.set('page', '1');
        params.set('sort', 'price_asc');

        try {
            const response = await fetch(`${API_BASE}/products/search?${params.toString()}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const rawText = await response.text();
            let data = {};

            if (rawText) {
                data = JSON.parse(rawText);
            }

            if (!response.ok) {
                throw new Error(data.error || 'Не удалось загрузить товары.');
            }

            this.allProducts = Array.isArray(data.products) ? data.products.map((item) => this.normalizeProduct(item)) : [];
            this.updateBrandOptions();
            this.applyFilters();
        } catch (error) {
            console.error('Component products load error', error);
            const container = document.getElementById('component-products');
            if (container) {
                container.innerHTML = `<div class="products-empty-state products-empty-state--error"><i class="fas fa-circle-exclamation"></i><p>${error.message || 'Не удалось загрузить товары. Попробуйте ещё раз.'}</p></div>`;
            }
            const pagination = document.getElementById('component-pagination');
            if (pagination) {
                pagination.innerHTML = '';
            }
        }
    },

    updateBrandOptions() {
        const brandSelect = document.getElementById('component-brand');
        if (!brandSelect) {
            return;
        }

        const currentValue = brandSelect.value;
        const brands = [];

        this.allProducts.forEach((product) => {
            const brandName = (product.brand_name || '').trim();
            if (brandName && brands.indexOf(brandName) === -1) {
                brands.push(brandName);
            }
        });

        brands.sort((a, b) => a.localeCompare(b, 'ru'));

        brandSelect.innerHTML = '<option value="">Все бренды</option>' + brands.map((brand) => (
            `<option value="${this.escapeHtml(brand)}">${this.escapeHtml(brand)}</option>`
        )).join('');

        if (currentValue) {
            brandSelect.value = currentValue;
        }
    },

    applyFilters() {
        const searchElement = document.getElementById('component-search');
        const brandElement = document.getElementById('component-brand');
        const sortElement = document.getElementById('component-sort');
        const searchValue = ((searchElement && searchElement.value) || '').trim().toLowerCase();
        const brandValue = ((brandElement && brandElement.value) || '').trim();
        const sortValue = (sortElement && sortElement.value) || 'price_asc';

        let items = this.allProducts.slice();

        if (searchValue) {
            items = items.filter((product) => {
                const haystack = [product.name, product.brand_name, product.short_description, product.slug]
                    .join(' ')
                    .toLowerCase();
                return haystack.indexOf(searchValue) !== -1;
            });
        }

        if (brandValue) {
            items = items.filter((product) => (product.brand_name || '').trim() === brandValue);
        }

        if (sortValue === 'price_desc') {
            items.sort((a, b) => b.price - a.price);
        } else if (sortValue === 'name_asc') {
            items.sort((a, b) => a.name.localeCompare(b.name, 'ru'));
        } else if (sortValue === 'popular') {
            items.sort((a, b) => (b.stock_quantity || 0) - (a.stock_quantity || 0) || a.price - b.price);
        } else {
            items.sort((a, b) => a.price - b.price || a.name.localeCompare(b.name, 'ru'));
        }

        this.filteredProducts = items;
        this.renderProductList();
    },

    renderProductList() {
        const container = document.getElementById('component-products');
        const pagination = document.getElementById('component-pagination');
        if (!container) {
            return;
        }

        if (!this.filteredProducts.length) {
            container.innerHTML = '<div class="products-empty-state"><i class="fas fa-box-open"></i><p>По этим условиям товары не найдены.</p></div>';
            if (pagination) {
                pagination.innerHTML = '';
            }
            return;
        }

        const totalPages = Math.max(1, Math.ceil(this.filteredProducts.length / this.pageSize));
        if (this.page > totalPages) {
            this.page = totalPages;
        }

        const start = (this.page - 1) * this.pageSize;
        const pageItems = this.filteredProducts.slice(start, start + this.pageSize);

        container.innerHTML = pageItems.map((product) => `
            <article class="builder-product-card">
                <div class="builder-product-card__image">
                    <img src="${this.escapeAttribute(product.image)}" alt="${this.escapeAttribute(product.name)}">
                </div>
                <div class="builder-product-card__body">
                    <div class="builder-product-card__meta">${this.escapeHtml(product.brand_name || 'Без бренда')}</div>
                    <h4>${this.escapeHtml(product.name)}</h4>
                    <p>${this.escapeHtml(product.short_description || 'Описание появится после выбора товара.')}</p>
                    <div class="builder-product-card__footer">
                        <strong>${this.formatMoney(product.price)}</strong>
                        <button class="btn btn-small btn-primary" type="button" data-select-product="${product.id}">Выбрать</button>
                    </div>
                </div>
            </article>
        `).join('');

        container.querySelectorAll('[data-select-product]').forEach((button) => {
            button.addEventListener('click', () => {
                const productId = parseInt(button.dataset.selectProduct || '0', 10);
                const product = this.filteredProducts.find((item) => item.id === productId);
                if (product) {
                    this.selectComponent(this.currentType, product);
                    this.closeModal();
                }
            });
        });

        if (pagination) {
            pagination.innerHTML = '';
            if (totalPages > 1) {
                for (let i = 1; i <= totalPages; i += 1) {
                    const pageButton = document.createElement('button');
                    pageButton.type = 'button';
                    pageButton.className = 'page-btn' + (i === this.page ? ' active' : '');
                    pageButton.textContent = i;
                    pageButton.addEventListener('click', () => {
                        this.page = i;
                        this.renderProductList();
                    });
                    pagination.appendChild(pageButton);
                }
            }
        }
    },

    selectComponent(type, product) {
        const normalizedType = this.normalizeType(type);
        this.selected[normalizedType] = this.normalizeProduct(product);
        this.compatibilityResult = null;
        this.renderSelectedComponent(normalizedType);
        this.updateSummary();
        this.saveDraft();
    },

    renderSelectedComponent(type) {
        const product = this.selected[type];
        const target = document.getElementById(`selected-${type}`);
        const card = document.querySelector(`.component-card[data-type="${type}"]`);
        if (!target || !card) {
            return;
        }

        if (!product) {
            target.innerHTML = '<p class="empty-message">Не выбрано</p>';
            const statusIndicator = card.querySelector('.status-indicator');
            if (statusIndicator) {
                statusIndicator.classList.remove('selected');
                statusIndicator.classList.add('not-selected');
            }
            const removeBtn = card.querySelector('.btn-remove');
            if (removeBtn) {
                removeBtn.disabled = true;
            }
            return;
        }

        target.innerHTML = `
            <div class="selected-product-card">
                <div class="selected-product-card__image">
                    <img src="${this.escapeAttribute(product.image)}" alt="${this.escapeAttribute(product.name)}">
                </div>
                <div class="selected-product-card__body">
                    <div class="selected-product-card__brand">${this.escapeHtml(product.brand_name || '')}</div>
                    <div class="selected-product-card__name">${this.escapeHtml(product.name)}</div>
                    <div class="selected-product-card__price">${this.formatMoney(product.price)}</div>
                </div>
            </div>
        `;

        const statusIndicator = card.querySelector('.status-indicator');
        if (statusIndicator) {
            statusIndicator.classList.remove('not-selected');
            statusIndicator.classList.add('selected');
        }
        const removeBtn = card.querySelector('.btn-remove');
        if (removeBtn) {
            removeBtn.disabled = false;
        }
    },

    removeComponent(type) {
        const normalizedType = this.normalizeType(type);
        delete this.selected[normalizedType];
        this.compatibilityResult = null;
        this.renderSelectedComponent(normalizedType);
        this.updateSummary();
        this.saveDraft();
    },

    clearBuild() {
        this.selected = {};
        this.compatibilityResult = null;
        this.currentBuildId = 0;
        Object.keys(this.componentsMeta).forEach((type) => this.renderSelectedComponent(type));
        this.setBuildName('Моя сборка');
        this.updateSummary();
        localStorage.removeItem(this.draftKey);
        this.replaceUrlWithoutBuild();
        this.showMessage('Сборка очищена.', 'success');
    },

    updateSummary() {
        const summary = document.getElementById('components-summary');
        const totalPriceEl = document.getElementById('components-total');
        const buildTotalEl = document.getElementById('build-total');
        const heroTotalEl = document.getElementById('hero-build-total');
        const countEl = document.getElementById('summary-components-count');
        const heroCountEl = document.getElementById('hero-selected-count');
        const checkBtn = document.getElementById('check-compatibility');
        const addToCartBtn = document.getElementById('add-to-cart');
        const saveBtn = document.getElementById('save-build');
        const selectedTypes = Object.keys(this.selected);
        const powerEl = document.getElementById('power-consumption');

        if (summary) {
            if (!selectedTypes.length) {
                summary.innerHTML = '<p class="empty-summary">Компоненты ещё не выбраны.</p>';
            } else {
                summary.innerHTML = selectedTypes.map((type) => {
                    const product = this.selected[type];
                    return `
                        <div class="summary-item">
                            <div>
                                <span class="summary-item__label">${this.escapeHtml(this.componentsMeta[type].title)}</span>
                                <strong>${this.escapeHtml(product.name)}</strong>
                            </div>
                            <span class="summary-item__price">${this.formatMoney(product.price)}</span>
                        </div>
                    `;
                }).join('');
            }
        }

        const total = selectedTypes.reduce((sum, type) => sum + (this.selected[type].price || 0), 0);
        if (totalPriceEl) totalPriceEl.textContent = this.formatMoney(total);
        if (buildTotalEl) buildTotalEl.textContent = this.formatMoney(total);
        if (heroTotalEl) heroTotalEl.textContent = this.formatMoney(total);
        if (countEl) countEl.textContent = String(selectedTypes.length);
        if (heroCountEl) heroCountEl.textContent = String(selectedTypes.length);

        const estimatedPower = selectedTypes.reduce((sum, type) => {
            const value = this.selected[type].tdp;
            return sum + (value ? Number(value) : 0);
        }, 0);
        const compatibilityPower = this.compatibilityResult && this.compatibilityResult.total_power ? this.compatibilityResult.total_power : 0;
        if (powerEl) {
            powerEl.textContent = `${Math.round(compatibilityPower || estimatedPower || 0)} W`;
        }

        const requiredTypes = ['cpu', 'motherboard', 'ram', 'storage', 'psu', 'case', 'cooler'];
        const allRequiredSelected = requiredTypes.every((type) => this.selected[type]);

        if (checkBtn) checkBtn.disabled = !allRequiredSelected;
        if (saveBtn) saveBtn.disabled = selectedTypes.length === 0;

        const compatibleForCart = !this.compatibilityResult || this.compatibilityResult.compatible;
        if (addToCartBtn) addToCartBtn.disabled = !allRequiredSelected || !compatibleForCart;

        if (!this.compatibilityResult) {
            this.renderCompatibility(null);
        } else {
            this.renderCompatibility(this.compatibilityResult);
        }
    },

    async checkCompatibility() {
        const body = { components: {} };
        Object.entries(this.selected).forEach(([type, product]) => {
            body.components[type] = product.id;
        });

        const button = document.getElementById('check-compatibility');
        if (button) {
            button.disabled = true;
            button.dataset.originalText = button.innerHTML;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Проверяем';
        }

        try {
            const response = await fetch(`${API_BASE}/pc-builder/validate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            });
            const data = await response.json();
            if (!response.ok) {
                throw new Error(data.error || 'Не удалось выполнить проверку совместимости.');
            }
            this.compatibilityResult = data;
            this.renderCompatibility(data);
            this.updateSummary();
            this.saveDraft();
        } catch (error) {
            console.error('Compatibility check error', error);
            this.showMessage(error.message || 'Ошибка при проверке совместимости.', 'error');
        } finally {
            if (button) {
                button.innerHTML = button.dataset.originalText || '<i class="fas fa-check-circle"></i> Проверить совместимость';
                const requiredTypes = ['cpu', 'motherboard', 'ram', 'storage', 'psu', 'case', 'cooler'];
                button.disabled = !requiredTypes.every((type) => this.selected[type]);
            }
        }
    },

    renderCompatibility(data) {
        const statusCard = document.getElementById('compatibility-status');
        const messages = document.getElementById('compatibility-messages');
        const heroCompatibilityLabel = document.getElementById('hero-compatibility-label');
        const pill = document.getElementById('builder-status-pill');
        const hint = document.getElementById('builder-save-hint');

        if (!statusCard || !messages) {
            return;
        }

        if (!data) {
            statusCard.className = 'status-card';
            statusCard.innerHTML = `
                <div class="status-header">
                    <i class="fas fa-question-circle"></i>
                    <h4>Проверка не выполнена</h4>
                </div>
                <p>Запусти проверку после выбора обязательных компонентов.</p>
            `;
            messages.innerHTML = '';
            if (heroCompatibilityLabel) heroCompatibilityLabel.textContent = '—';
            if (pill) {
                pill.className = 'builder-status-pill';
                pill.textContent = 'Черновик';
            }
            if (hint) {
                hint.innerHTML = '<i class="fas fa-cloud"></i><span>Сохрани сборку, чтобы она появилась в личном кабинете.</span>';
            }
            return;
        }

        let statusIcon = 'fas fa-check-circle';
        let statusText = 'Совместимо';
        let statusClass = 'status-ok';
        let pillText = 'Готово';
        let heroText = 'OK';

        if (!data.compatible) {
            statusIcon = 'fas fa-times-circle';
            statusText = 'Есть ошибки совместимости';
            statusClass = 'status-error';
            pillText = 'Есть ошибки';
            heroText = 'Ошибка';
        } else if (data.warnings && data.warnings.length) {
            statusIcon = 'fas fa-triangle-exclamation';
            statusText = 'Есть предупреждения';
            statusClass = 'status-warning';
            pillText = 'Предупреждения';
            heroText = 'Внимание';
        }

        statusCard.className = `status-card ${statusClass}`;
        statusCard.innerHTML = `
            <div class="status-header">
                <i class="${statusIcon}"></i>
                <h4>${statusText}</h4>
            </div>
            <p>${!data.compatible ? 'Исправь ошибки перед оформлением.' : 'Можно продолжать работу со сборкой.'}</p>
        `;

        messages.innerHTML = '';
        (data.errors || []).forEach((message) => {
            const item = document.createElement('div');
            item.className = 'compatibility-message error';
            item.innerHTML = `<i class="fas fa-circle-xmark"></i><span>${this.escapeHtml(message)}</span>`;
            messages.appendChild(item);
        });
        (data.warnings || []).forEach((message) => {
            const item = document.createElement('div');
            item.className = 'compatibility-message warning';
            item.innerHTML = `<i class="fas fa-circle-exclamation"></i><span>${this.escapeHtml(message)}</span>`;
            messages.appendChild(item);
        });

        if (heroCompatibilityLabel) heroCompatibilityLabel.textContent = heroText;
        if (pill) {
            pill.className = `builder-status-pill ${statusClass}`;
            pill.textContent = pillText;
        }
        if (hint) {
            hint.innerHTML = `<i class="fas fa-check"></i><span>${statusText}. Сохрани сборку, чтобы вернуться к ней позже.</span>`;
        }
    },

    async saveBuild() {
        if (!Object.keys(this.selected).length) {
            this.showMessage('Сначала выбери хотя бы один компонент.', 'error');
            return;
        }

        const button = document.getElementById('save-build');
        if (button) {
            button.disabled = true;
            button.dataset.originalText = button.innerHTML;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохраняем';
        }

        const payload = {
            build_id: this.currentBuildId,
            name: this.getBuildName(),
            components: {}
        };

        Object.entries(this.selected).forEach(([type, product]) => {
            payload.components[type] = product.id;
        });

        try {
            const response = await fetch(`${API_BASE}/pc-builder/save`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload)
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.error || 'Не удалось сохранить сборку.');
            }

            this.currentBuildId = parseInt(data.build.id || 0, 10) || 0;
            if (data.validation) {
                this.compatibilityResult = data.validation;
            }
            this.replaceUrlWithBuild(this.currentBuildId);
            this.saveDraft();
            this.renderCompatibility(this.compatibilityResult);
            this.showMessage(`Сборка «${data.build.name}» сохранена.`, 'success');
        } catch (error) {
            console.error('Build save error', error);
            this.showMessage(error.message || 'Не удалось сохранить сборку.', 'error');
        } finally {
            if (button) {
                button.disabled = false;
                button.innerHTML = button.dataset.originalText || '<i class="fas fa-save"></i> Сохранить сборку';
            }
        }
    },

    async loadBuild(buildId) {
        try {
            const response = await fetch(`${API_BASE}/pc-builder/get?build_id=${encodeURIComponent(buildId)}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.error || 'Не удалось загрузить сохранённую сборку.');
            }

            this.selected = {};
            Object.keys(this.componentsMeta).forEach((type) => this.renderSelectedComponent(type));
            Object.entries(data.components || {}).forEach(([type, product]) => {
                const normalizedType = this.normalizeType(type);
                this.selected[normalizedType] = this.normalizeProduct(product);
            });
            this.currentBuildId = parseInt(data.build.id || buildId, 10) || 0;
            this.setBuildName(data.build.name || 'Моя сборка');
            this.compatibilityResult = null;
            Object.keys(this.selected).forEach((type) => this.renderSelectedComponent(type));
            this.updateSummary();
            this.saveDraft();
            this.showMessage(`Загружена сборка «${data.build.name}».`, 'success');
        } catch (error) {
            console.error('Build load error', error);
            this.showMessage(error.message || 'Не удалось загрузить сборку.', 'error');
        }
    },

    async addBuildToCart() {
        const entries = Object.values(this.selected);
        if (!entries.length) {
            this.showMessage('В сборке пока нет товаров.', 'error');
            return;
        }

        const button = document.getElementById('add-to-cart');
        if (button) {
            button.disabled = true;
            button.dataset.originalText = button.innerHTML;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Добавляем';
        }

        try {
            const validation = this.compatibilityResult || {};
            const isFullyCompatible = !!(validation.compatible && (!validation.errors || !validation.errors.length));
            const buildToken = `build_${Date.now()}_${Math.random().toString(16).slice(2, 10)}`;
            for (const product of entries) {
                const response = await fetch(`${API_BASE}/cart/add`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        product_id: product.id,
                        quantity: 1,
                        source: 'pc_builder',
                        build_id: this.currentBuildId || 0,
                        build_name: this.getBuildName(),
                        build_token: buildToken,
                        components_count: entries.length,
                        is_fully_compatible: isFullyCompatible
                    })
                });
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.error || `Не удалось добавить товар «${product.name}» в корзину.`);
                }
                if (window.StoreUI && typeof window.StoreUI.updateCartUI === 'function') {
                    window.StoreUI.updateCartUI(data.cart || {});
                }
            }
            this.showMessage('Комплектующие добавлены в корзину.', 'success');
        } catch (error) {
            console.error('Build cart add error', error);
            this.showMessage(error.message || 'Не удалось добавить сборку в корзину.', 'error');
        } finally {
            if (button) {
                button.innerHTML = button.dataset.originalText || '<i class="fas fa-cart-plus"></i> Добавить комплектующие в корзину';
                const requiredTypes = ['cpu', 'motherboard', 'ram', 'storage', 'psu', 'case', 'cooler'];
                button.disabled = !requiredTypes.every((type) => this.selected[type]) || (this.compatibilityResult && !this.compatibilityResult.compatible);
            }
        }
    },

    saveDraft() {
        try {
            const payload = {
                buildId: this.currentBuildId,
                buildName: this.getBuildName(),
                selected: this.selected,
                compatibilityResult: this.compatibilityResult
            };
            localStorage.setItem(this.draftKey, JSON.stringify(payload));
        } catch (error) {
            console.warn('Builder draft save error', error);
        }
    },

    restoreDraft() {
        try {
            const raw = localStorage.getItem(this.draftKey);
            if (!raw) {
                return;
            }
            const data = JSON.parse(raw);
            if (data.buildName) {
                this.setBuildName(data.buildName);
            }
            if (data.selected && typeof data.selected === 'object') {
                Object.entries(data.selected).forEach(([type, product]) => {
                    const normalizedType = this.normalizeType(type);
                    this.selected[normalizedType] = this.normalizeProduct(product);
                });
                Object.keys(this.selected).forEach((type) => this.renderSelectedComponent(type));
            }
            if (data.compatibilityResult) {
                this.compatibilityResult = data.compatibilityResult;
            }
        } catch (error) {
            console.warn('Builder draft restore error', error);
        }
    },

    replaceUrlWithBuild(buildId) {
        if (!buildId || !window.history || typeof window.history.replaceState !== 'function') {
            return;
        }
        const url = new URL(window.location.href);
        url.searchParams.set('build_id', String(buildId));
        window.history.replaceState({}, '', url.toString());
    },

    replaceUrlWithoutBuild() {
        if (!window.history || typeof window.history.replaceState !== 'function') {
            return;
        }
        const url = new URL(window.location.href);
        url.searchParams.delete('build_id');
        window.history.replaceState({}, '', url.toString());
    },

    showMessage(message, type = 'success') {
        if (window.StoreUI && typeof window.StoreUI.showNotification === 'function') {
            window.StoreUI.showNotification(message, type);
            return;
        }
        window.alert(message);
    },

    formatMoney(value) {
        return `${Number(value || 0).toLocaleString('ru-RU')} ₽`;
    },

    escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    },

    escapeAttribute(value) {
        return this.escapeHtml(value).replace(/`/g, '&#096;');
    }
};

document.addEventListener('DOMContentLoaded', () => {
    if (document.querySelector('.pc-builder')) {
        PCBuilder.init();
    }
});
