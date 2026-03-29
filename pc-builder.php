<?php
require_once 'includes/config.php';
require_once 'includes/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/auth.php?redirect=pc-builder');
    exit;
}

$db = Database::getInstance();
$requestedBuildId = isset($_GET['build_id']) ? (int)$_GET['build_id'] : 0;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Конструктор ПК - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/pc-builder.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include 'views/header.php'; ?>

    <main class="container">
        <div class="pc-builder" data-build-id="<?= $requestedBuildId ?>">
            <section class="builder-hero">
                <div class="builder-hero__content">
                    <span class="builder-eyebrow">Конструктор ПК</span>
                    <h1><i class="fas fa-desktop"></i> Собери системный блок под свои задачи</h1>
                    <p>Выбирай компоненты, проверяй совместимость, сохраняй несколько вариантов сборки и возвращайся к ним из личного кабинета.</p>
                    <div class="builder-hero__chips">
                        <span><i class="fas fa-shield-check"></i> Проверка совместимости</span>
                        <span><i class="fas fa-save"></i> Сохранение в аккаунт</span>
                        <span><i class="fas fa-cart-plus"></i> Быстрое добавление в корзину</span>
                    </div>
                </div>
                <div class="builder-hero__stats">
                    <div class="hero-stat">
                        <strong id="hero-selected-count">0</strong>
                        <span>выбрано компонентов</span>
                    </div>
                    <div class="hero-stat">
                        <strong id="hero-build-total">0 ₽</strong>
                        <span>стоимость сборки</span>
                    </div>
                    <div class="hero-stat">
                        <strong id="hero-compatibility-label">—</strong>
                        <span>статус проверки</span>
                    </div>
                </div>
            </section>

            <section class="builder-toolbar surface-panel">
                <div class="builder-toolbar__main">
                    <label class="builder-name-field" for="build-name">
                        <span>Название сборки</span>
                        <input id="build-name" type="text" maxlength="255" placeholder="Например: Игровой ПК для 2K" value="Моя сборка">
                    </label>
                    <div class="builder-hint" id="builder-save-hint">
                        <i class="fas fa-cloud"></i>
                        <span>Сохрани сборку, чтобы она появилась в личном кабинете.</span>
                    </div>
                </div>
                <div class="builder-actions">
                    <button id="save-build" class="btn btn-secondary">
                        <i class="fas fa-save"></i> Сохранить сборку
                    </button>
                    <button id="clear-build" class="btn btn-outline">
                        <i class="fas fa-trash"></i> Очистить
                    </button>
                </div>
            </section>

            <div class="builder-layout">
                <div class="components-column">
                    <div class="components-list">
                        <?php
                        $componentTypes = [
                            'cpu' => ['icon' => 'microchip', 'name' => 'Процессор', 'required' => true],
                            'motherboard' => ['icon' => 'sitemap', 'name' => 'Материнская плата', 'required' => true],
                            'gpu' => ['icon' => 'gamepad', 'name' => 'Видеокарта', 'required' => false],
                            'ram' => ['icon' => 'memory', 'name' => 'Оперативная память', 'required' => true],
                            'storage' => ['icon' => 'hard-drive', 'name' => 'Накопитель', 'required' => true],
                            'psu' => ['icon' => 'bolt', 'name' => 'Блок питания', 'required' => true],
                            'case' => ['icon' => 'desktop', 'name' => 'Корпус', 'required' => true],
                            'cooler' => ['icon' => 'fan', 'name' => 'Охлаждение', 'required' => true]
                        ];

                        foreach ($componentTypes as $type => $info):
                        ?>
                        <article class="component-card" data-type="<?= $type ?>">
                            <div class="component-header">
                                <div class="component-icon">
                                    <i class="fas fa-<?= $info['icon'] ?>"></i>
                                </div>
                                <div class="component-info">
                                    <div class="component-title-row">
                                        <h3><?= $info['name'] ?></h3>
                                        <?php if ($info['required']): ?>
                                            <span class="required-badge">Обязательно</span>
                                        <?php else: ?>
                                            <span class="optional-badge">Опционально</span>
                                        <?php endif; ?>
                                    </div>
                                    <p>Подбери подходящий компонент для этой позиции сборки.</p>
                                </div>
                                <div class="component-status">
                                    <span class="status-indicator not-selected"></span>
                                </div>
                            </div>

                            <div class="component-body">
                                <div class="selected-product" id="selected-<?= $type ?>">
                                    <p class="empty-message">Не выбрано</p>
                                </div>

                                <div class="component-actions">
                                    <button class="btn btn-small btn-select" data-type="<?= $type ?>">
                                        <i class="fas fa-plus"></i> Выбрать
                                    </button>
                                    <button class="btn btn-small btn-outline btn-remove" data-type="<?= $type ?>" disabled>
                                        <i class="fas fa-times"></i> Удалить
                                    </button>
                                </div>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </div>

                <aside class="info-column">
                    <div class="build-summary surface-panel">
                        <div class="summary-head">
                            <div>
                                <h2><i class="fas fa-clipboard-list"></i> Сводка сборки</h2>
                                <p>Следи за бюджетом, статусом совместимости и готовностью конфигурации.</p>
                            </div>
                            <span class="builder-status-pill" id="builder-status-pill">Черновик</span>
                        </div>

                        <div class="summary-grid">
                            <div class="summary-metric">
                                <span>Компонентов</span>
                                <strong id="summary-components-count">0</strong>
                            </div>
                            <div class="summary-metric">
                                <span>Мощность</span>
                                <strong id="power-consumption">0 W</strong>
                            </div>
                        </div>

                        <div class="summary-section">
                            <h3>Выбранные компоненты</h3>
                            <div class="components-summary" id="components-summary">
                                <p class="empty-summary">Компоненты ещё не выбраны.</p>
                            </div>
                        </div>

                        <div class="summary-section">
                            <h3>Совместимость</h3>
                            <div class="compatibility-status">
                                <div class="status-card" id="compatibility-status">
                                    <div class="status-header">
                                        <i class="fas fa-question-circle"></i>
                                        <h4>Проверка не выполнена</h4>
                                    </div>
                                    <p>Когда обязательные компоненты будут выбраны, можно будет запустить проверку совместимости.</p>
                                </div>
                            </div>

                            <div class="compatibility-messages" id="compatibility-messages"></div>
                        </div>

                        <div class="summary-section">
                            <h3>Итого</h3>
                            <div class="total-info">
                                <div class="total-row">
                                    <span>Стоимость компонентов</span>
                                    <span id="components-total">0 ₽</span>
                                </div>
                                <div class="total-row total">
                                    <strong>Итого</strong>
                                    <strong id="build-total">0 ₽</strong>
                                </div>
                            </div>
                        </div>

                        <div class="builder-controls">
                            <button id="check-compatibility" class="btn btn-primary" disabled>
                                <i class="fas fa-check-circle"></i> Проверить совместимость
                            </button>
                            <button id="add-to-cart" class="btn btn-secondary" disabled>
                                <i class="fas fa-cart-plus"></i> Добавить комплектующие в корзину
                            </button>
                        </div>
                    </div>
                </aside>
            </div>

            <div class="modal" id="component-modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <p class="modal-eyebrow">Каталог компонентов</p>
                            <h3 id="modal-title">Выбор компонента</h3>
                        </div>
                        <button class="modal-close" type="button" aria-label="Закрыть">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="modal-filters">
                            <label class="modal-field modal-field--search">
                                <span>Поиск</span>
                                <input type="text" id="component-search" placeholder="Например: Ryzen 7 9700X">
                            </label>
                            <label class="modal-field">
                                <span>Бренд</span>
                                <select id="component-brand">
                                    <option value="">Все бренды</option>
                                </select>
                            </label>
                            <label class="modal-field">
                                <span>Сортировка</span>
                                <select id="component-sort">
                                    <option value="price_asc">Сначала дешевле</option>
                                    <option value="price_desc">Сначала дороже</option>
                                    <option value="name_asc">По названию</option>
                                    <option value="popular">Популярные</option>
                                </select>
                            </label>
                        </div>

                        <div class="products-list" id="component-products"></div>
                        <div class="modal-pagination" id="component-pagination"></div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include 'views/footer.php'; ?>

    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/pc-builder.js"></script>
</body>
</html>
