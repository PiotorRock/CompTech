<?php
require_once __DIR__ . '/../includes/config.php';

$currentPath = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
$isCatalog = strpos($currentPath, '/catalog') !== false;
$isBuilder = strpos($currentPath, '/pc-builder') !== false;
$isWishlist = strpos($currentPath, '/wishlist') !== false;
$isCart = strpos($currentPath, '/cart') !== false;
$isCompare = strpos($currentPath, '/compare') !== false;
$isProfile = strpos($currentPath, '/profile') !== false;
$isCheckout = strpos($currentPath, '/checkout') !== false;
$canOpenAdminWorkspace = !empty($_SESSION['is_admin']) || !empty($_SESSION['can_manage_orders']);
?>
<header class="header header--glass" id="site-header">
    <div class="container">
        <div class="header-content header-content--enhanced" id="site-header-shell">
            <a href="<?= BASE_URL ?>/" class="logo logo--enhanced" aria-label="CompTech">
                <span class="logo-icon"><i class="fas fa-microchip"></i></span>
                <span class="logo-copy"><strong>CompTech</strong></span>
            </a>

            <button class="header-toggle" id="header-toggle" type="button" aria-expanded="false" aria-controls="site-navigation" aria-label="Открыть меню">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <div class="header-panel" id="site-navigation">
                <nav class="nav-menu nav-menu--enhanced" aria-label="Главная навигация">
                    <ul>
                        <li><a class="nav-link <?= $isCatalog ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/catalog.php">Каталог</a></li>
                        <li><a class="nav-link <?= $isBuilder ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/pc-builder.php">Конструктор ПК</a></li>
                        <li><a class="nav-link <?= $isCheckout ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/checkout.php">Оформление</a></li>
                    </ul>
                </nav>

                <div class="header-actions header-actions--enhanced">
                    <a class="header-action <?= $isWishlist ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/wishlist.php" title="Избранное">
                        <span class="header-action__icon"><i class="far fa-heart"></i></span>
                        <span class="header-action__text">Избранное</span>
                        <span class="cart-count wishlist-count" id="wishlist-count">0</span>
                    </a>

                    <a class="header-action <?= $isCompare ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/compare.php" title="Сравнение">
                        <span class="header-action__icon"><i class="fas fa-balance-scale"></i></span>
                        <span class="header-action__text">Сравнение</span>
                    </a>

                    <a class="header-action <?= $isCart ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/cart.php" title="Корзина">
                        <span class="header-action__icon"><i class="fas fa-shopping-bag"></i></span>
                        <span class="header-action__text">Корзина</span>
                        <span class="cart-count" id="cart-count">0</span>
                    </a>

                    <?php if (!empty($_SESSION['user_id'])): ?>
                        <?php if ($canOpenAdminWorkspace): ?>
                            <a class="header-action header-action--icon-only" href="<?= BASE_URL ?>/admin/" title="Рабочее пространство">
                                <span class="header-action__icon"><i class="fas fa-user-shield"></i></span>
                                <span class="header-action__text">Админ</span>
                            </a>
                        <?php endif; ?>
                        <a class="header-action <?= $isProfile ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/profile.php" title="Личный кабинет">
                            <span class="header-action__icon"><i class="far fa-user"></i></span>
                            <span class="header-action__text">Кабинет</span>
                        </a>
                        <a class="header-action header-action--icon-only" href="<?= BASE_URL ?>/logout.php" title="Выйти">
                            <span class="header-action__icon"><i class="fas fa-sign-out-alt"></i></span>
                            <span class="header-action__text">Выйти</span>
                        </a>
                    <?php else: ?>
                        <a class="header-action" href="<?= BASE_URL ?>/auth.php" title="Войти">
                            <span class="header-action__icon"><i class="far fa-user"></i></span>
                            <span class="header-action__text">Войти</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script>
        var BASE_URL = '<?= BASE_URL ?>';
        var API_BASE = '<?= API_BASE ?>';
        window.CompTechHeader = window.CompTechHeader || (function () {
            var shell, toggleButton, panel;
            function sync(open) {
                if (!shell) return;
                shell.classList.toggle('is-open', !!open);
                if (toggleButton) {
                    toggleButton.setAttribute('aria-expanded', open ? 'true' : 'false');
                }
                document.body.classList.toggle('menu-open', !!open && window.innerWidth <= 1210);
            }
            function close() { sync(false); }
            function toggle() {
                init();
                sync(!(shell && shell.classList.contains('is-open')));
                return false;
            }
            function init() {
                if (shell) return;
                shell = document.getElementById('site-header-shell');
                toggleButton = document.getElementById('header-toggle');
                panel = document.getElementById('site-navigation');
                if (!shell || !toggleButton || !panel) return;

                if (toggleButton.dataset.bound !== '1') {
                    toggleButton.dataset.bound = '1';
                    toggleButton.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        toggle();
                    });
                }

                document.addEventListener('click', function (event) {
                    if (window.innerWidth > 1210) return;
                    if (!shell.contains(event.target)) close();
                });
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') close();
                });
                window.addEventListener('resize', function () {
                    if (window.innerWidth > 1210) close();
                });
                panel.querySelectorAll('a').forEach(function (link) {
                    link.addEventListener('click', function () {
                        if (window.innerWidth <= 1210) close();
                    });
                });
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init);
            } else {
                init();
            }
            return { init: init, toggle: toggle, close: close };
        })();
    </script>
</header>
