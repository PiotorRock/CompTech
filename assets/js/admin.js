class AdminPanel {
    static init() {
        this.baseUrl = (window.BASE_URL || '').replace(/\/$/, '');
        this.setupEventListeners();
        this.loadDashboardStats();
        this.initDatePickers();
    }

    static setupEventListeners() {
        // Переключение мобильного меню
        const menuToggle = document.getElementById('mobile-menu-toggle');
        const sidebar = document.querySelector('.admin-sidebar');
        const sidebarClose = document.getElementById('admin-sidebar-close');
        const sidebarBackdrop = document.getElementById('admin-sidebar-backdrop');

        const syncMobileMenuState = () => {
            const isMobile = window.innerWidth <= 980;
            const isOpen = !!(sidebar && sidebar.classList.contains('active') && isMobile);
            document.body.classList.toggle('admin-menu-open', isOpen);

            if (menuToggle) {
                menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                menuToggle.setAttribute('aria-label', isOpen ? 'Закрыть навигацию' : 'Открыть навигацию');
            }

            if (sidebar) {
                sidebar.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
            }
        };

        const openSidebar = () => {
            if (!sidebar || window.innerWidth > 980) {
                return;
            }
            sidebar.classList.add('active');
            syncMobileMenuState();
        };

        const closeSidebar = () => {
            if (!sidebar) {
                return;
            }
            sidebar.classList.remove('active');
            syncMobileMenuState();
        };

        if (menuToggle && sidebar) {
            menuToggle.addEventListener('click', () => {
                if (sidebar.classList.contains('active')) {
                    closeSidebar();
                } else {
                    openSidebar();
                }
            });

            sidebar.querySelectorAll('a').forEach((link) => {
                link.addEventListener('click', () => {
                    if (window.innerWidth <= 980) {
                        closeSidebar();
                    }
                });
            });
        }

        if (sidebarClose) {
            sidebarClose.addEventListener('click', closeSidebar);
        }

        if (sidebarBackdrop) {
            sidebarBackdrop.addEventListener('click', closeSidebar);
        }

        window.addEventListener('resize', () => {
            if (window.innerWidth > 980 && sidebar) {
                sidebar.classList.remove('active');
            }
            syncMobileMenuState();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && window.innerWidth <= 980 && sidebar && sidebar.classList.contains('active')) {
                closeSidebar();
            }
        });

        // Закрытие меню при клике вне его
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 980 && 
                sidebar && sidebar.classList.contains('active') && 
                (!menuToggle || (!sidebar.contains(e.target) && !menuToggle.contains(e.target))) &&
                (!sidebarClose || !sidebarClose.contains(e.target)) &&
                (!sidebarBackdrop || !sidebarBackdrop.contains(e.target))) {
                closeSidebar();
            }
        });

        syncMobileMenuState();

        // Подтверждение удаления
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-confirm]');
            if (btn) {
                const message = btn.dataset.confirm;
                if (!confirm(message || 'Вы уверены?')) {
                    e.preventDefault();
                }
            }
        });

        // Переключение вкладок (если есть)
        document.querySelectorAll('.tab-link').forEach(tab => {
            tab.addEventListener('click', (e) => {
                e.preventDefault();
                const tabId = tab.dataset.tab;
                AdminPanel.switchTab(tabId);
            });
        });
    }

    static async loadDashboardStats() {
        // Если на странице нет элементов для статистики, выходим
        if (!document.getElementById('total-products') && !document.getElementById('sales-chart')) {
            return;
        }

        try {
            const response = await fetch(this.baseUrl + '/api/v1/admin/stats');
            if (!response.ok) return;
            const data = await response.json();
            this.updateDashboard(data);
        } catch (error) {
            console.error('Error loading dashboard stats:', error);
        }
    }

    static updateDashboard(data) {
        if (!data || !data.stats) return;
        const stats = data.stats;

        const elProducts = document.getElementById('total-products');
        if (elProducts) {
            elProducts.textContent = Number(stats.total_products || 0).toLocaleString('ru-RU');
        }

        const elOrders = document.getElementById('total-orders');
        if (elOrders) {
            elOrders.textContent = Number(stats.total_orders || 0).toLocaleString('ru-RU');
        }

        const elRevenue = document.getElementById('total-revenue');
        if (elRevenue) {
            elRevenue.textContent = Number(stats.total_revenue || 0).toLocaleString('ru-RU') + ' ₽';
        }

        if (data.sales_data && document.getElementById('sales-chart') && window.Chart) {
            this.renderSalesChart(data.sales_data);
        }
    }

    static renderSalesChart(salesData) {
        const canvas = document.getElementById('sales-chart');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');

        const dates = salesData.map(item => {
            const date = new Date(item.date);
            return date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'short' });
        });

        const revenues = salesData.map(item => Number(item.revenue || 0));
        const orders = salesData.map(item => Number(item.orders || 0));

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: dates,
                datasets: [
                    {
                        label: 'Выручка',
                        data: revenues,
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        tension: 0.4,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Заказы',
                        data: orders,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        tension: 0.4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Выручка (₽)'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Заказы'
                        },
                        grid: {
                            drawOnChartArea: false
                        }
                    }
                }
            }
        });
    }

    static initDatePickers() {
        // Инициализация Flatpickr для полей с датами
        if (typeof flatpickr !== 'undefined') {
            document.querySelectorAll('.date-picker').forEach(input => {
                flatpickr(input, {
                    dateFormat: 'Y-m-d',
                    locale: 'ru'
                });
            });

            document.querySelectorAll('.datetime-picker').forEach(input => {
                flatpickr(input, {
                    enableTime: true,
                    dateFormat: 'Y-m-d H:i',
                    locale: 'ru'
                });
            });
        }
    }

    static switchTab(tabId) {
        // Скрыть все вкладки
        document.querySelectorAll('.tab-content').forEach(content => {
            content.classList.remove('active');
        });

        // Убрать активный класс у всех вкладок
        document.querySelectorAll('.tab-link').forEach(link => {
            link.classList.remove('active');
        });

        // Показать выбранную вкладку
        const tabContent = document.getElementById(tabId);
        if (tabContent) {
            tabContent.classList.add('active');
        }

        // Активировать ссылку
        const tabLink = document.querySelector(`.tab-link[data-tab="${tabId}"]`);
        if (tabLink) {
            tabLink.classList.add('active');
        }
    }

    // Экспорт данных
    static async exportData(type, format = 'csv') {
        try {
            const response = await fetch(this.baseUrl + `/api/v1/admin/export/${type}?format=${format}`);

            if (response.ok) {
                const blob = await response.blob();
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `${type}_export.${format}`;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                window.URL.revokeObjectURL(url);
            }
        } catch (error) {
            console.error('Error exporting data:', error);
            alert('Ошибка при экспорте данных');
        }
    }
}

// Инициализация при загрузке страницы
document.addEventListener('DOMContentLoaded', () => {
    AdminPanel.init();

    // Инициализация редактора текста если есть
    if (typeof tinymce !== 'undefined') {
        tinymce.init({
            selector: '.rich-text',
            height: 300,
            menubar: false,
            plugins: [
                'advlist autolink lists link image charmap print preview anchor',
                'searchreplace visualblocks code fullscreen',
                'insertdatetime media table paste code help wordcount'
            ],
            toolbar: 'undo redo | formatselect | bold italic backcolor | ' +
                     'alignleft aligncenter alignright alignjustify | ' +
                     'bullist numlist outdent indent | removeformat | help',
            language: 'ru'
        });
    }
});

// Глобальные функции для использования в inline обработчиках
window.deleteProduct = function(productId) {
    const baseUrl = (window.BASE_URL || '').replace(/\/$/, '');
    if (confirm('Вы уверены, что хотите удалить этот товар? Это действие нельзя отменить.')) {
        fetch(baseUrl + `/api/v1/admin/products/${productId}`, {
            method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Ошибка при удалении товара');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при удалении товара');
        });
    }
};

window.toggleProductStatus = function(productId, currentStatus) {
    const baseUrl = (window.BASE_URL || '').replace(/\/$/, '');
    const newStatus = currentStatus ? 0 : 1;

    fetch(baseUrl + `/api/v1/admin/products/${productId}/status`, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({ is_active: newStatus })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        }
    });
};
