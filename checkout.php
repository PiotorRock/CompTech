<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . '/auth.php?redirect=/checkout.php');
    exit;
}

$db = Database::getInstance();
$user = $db->fetchOne("SELECT * FROM DW_users WHERE id = ?", array($_SESSION['user_id']));
$cart = getCartSummary($db);
$message = '';
$messageType = 'info';
$createdOrder = null;
$assemblyFee = getAssemblyServiceFee($db);

$deliveryPoints = getActiveDeliveryPoints($db);
$deliveryPointsJson = json_encode($deliveryPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$formData = array(
    'recipient_name' => trim(($user['first_name'] ? $user['first_name'] : '') . ' ' . ($user['last_name'] ? $user['last_name'] : '')),
    'phone' => isset($user['phone']) ? $user['phone'] : '',
    'shipping_address' => isset($user['address']) ? $user['address'] : '',
    'shipping_method' => 'courier',
    'payment_method' => 'card',
    'notes' => '',
    'delivery_point_id' => '',
    'shipping_lat' => '',
    'shipping_lng' => '',
    'assembly_option' => 'without'
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($formData as $key => $value) {
        if (isset($_POST[$key])) {
            $formData[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
        }
    }

    $result = createOrderFromCart($db, $_SESSION['user_id'], $formData);
    if (!empty($result['success'])) {
        $createdOrder = $result;
        $message = 'Заказ успешно оформлен. Номер заказа: ' . $result['order_number'];
        $messageType = 'success';
        $cart = getCartSummary($db);
    } else {
        $message = $result['error'];
        $messageType = 'error';
    }
}
$assemblyAvailable = !empty($cart['builder_assembly_available']);
$builderHasItems = !empty($cart['builder_has_items']);
if (!$assemblyAvailable) {
    $formData['assembly_option'] = 'without';
}
$checkoutTotal = (float)$cart['total_price'] + (($assemblyAvailable && $formData['assembly_option'] === 'with') ? $assemblyFee : 0);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оформление заказа - CompTech</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/account-ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl/dist/maplibre-gl.css">
</head>
<body>
    <?php include 'views/header.php'; ?>
    <main class="container account-shell">
        <section class="account-hero">
            <div class="account-hero__grid">
                <div>
                    <h1>Оформление заказа</h1>
                    <p>Выбери удобный способ получения. Для курьера можно указать адрес на карте, а для ПВЗ и самовывоза — точку прямо на карте.</p>
                </div>
                <div class="account-stats">
                    <div class="account-stat">
                        <span class="account-stat__label">Товаров в заказе</span>
                        <span class="account-stat__value"><?= (int)$cart['total_items'] ?></span>
                    </div>
                    <div class="account-stat">
                        <span class="account-stat__label">К оплате</span>
                        <span class="account-stat__value"><?= formatPrice($checkoutTotal) ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($message !== ''): ?>
            <div class="notice-bar notice-bar--<?= $messageType === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($message) ?>
                <?php if ($createdOrder): ?>
                    <div style="margin-top:0.5rem;">
                        <a class="inline-link" href="<?= BASE_URL ?>/profile.php#orders">Перейти в личный кабинет</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cart['items'])): ?>
            <div class="empty-state">
                <i class="fas fa-box-open"></i>
                <h3>Нечего оформлять</h3>
                <p>Корзина пуста. Добавь товары и возвращайся.</p>
                <a class="btn btn-primary" href="<?= BASE_URL ?>/catalog.php">Открыть каталог</a>
            </div>
        <?php else: ?>
            <div class="checkout-layout checkout-layout--map">
                <section class="surface-card">
                    <div class="surface-card__header">
                        <div>
                            <div class="surface-card__title">Данные получателя</div>
                            <div class="surface-card__subtitle">Эта информация попадёт в заказ и личный кабинет.</div>
                        </div>
                    </div>
                    <form method="post" id="checkout-form">
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="recipient_name">Имя и фамилия</label>
                                <input type="text" id="recipient_name" name="recipient_name" value="<?= htmlspecialchars($formData['recipient_name']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="phone">Телефон</label>
                                <input type="text" id="phone" name="phone" value="<?= htmlspecialchars($formData['phone']) ?>" required>
                            </div>
                            <div class="form-group form-group--full">
                                <label>Способ доставки</label>
                                <div class="delivery-methods" id="delivery-methods">
                                    <label class="delivery-card <?= $formData['shipping_method'] === 'courier' ? 'is-active' : '' ?>">
                                        <input type="radio" name="shipping_method" value="courier" <?= $formData['shipping_method'] === 'courier' ? 'checked' : '' ?>>
                                        <span class="delivery-card__icon"><i class="fas fa-truck"></i></span>
                                        <span>
                                            <strong>Курьер</strong>
                                            <small>Выбери адрес на карте или введи вручную</small>
                                        </span>
                                    </label>
                                    <label class="delivery-card <?= $formData['shipping_method'] === 'pvz' ? 'is-active' : '' ?>">
                                        <input type="radio" name="shipping_method" value="pvz" <?= $formData['shipping_method'] === 'pvz' ? 'checked' : '' ?>>
                                        <span class="delivery-card__icon"><i class="fas fa-map-pin"></i></span>
                                        <span>
                                            <strong>ПВЗ</strong>
                                            <small>Выбери пункт выдачи из точек на карте</small>
                                        </span>
                                    </label>
                                    <label class="delivery-card <?= $formData['shipping_method'] === 'pickup' ? 'is-active' : '' ?>">
                                        <input type="radio" name="shipping_method" value="pickup" <?= $formData['shipping_method'] === 'pickup' ? 'checked' : '' ?>>
                                        <span class="delivery-card__icon"><i class="fas fa-store"></i></span>
                                        <span>
                                            <strong>Самовывоз</strong>
                                            <small>Выбери магазин или склад на карте</small>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-group form-group--full checkout-address-block" data-role="courier-fields">
                                <label for="shipping_address">Адрес доставки</label>
                                <textarea id="shipping_address" name="shipping_address" placeholder="Улица, дом, квартира, комментарий курьеру"><?= htmlspecialchars($formData['shipping_address']) ?></textarea>
                                <div class="field-note">Можно поставить точку на карте ниже — координаты сохранятся вместе с адресом.</div>
                            </div>

                            <div class="form-group form-group--full">
                                <label>Карта доставки</label>
                                <div class="delivery-map-card">
                                    <div id="delivery-map" class="delivery-map"></div>
                                    <div class="delivery-map-sidebar">
                                        <div class="map-hint" data-role="courier-hint">
                                            <strong>Курьер</strong>
                                            <p>Кликни по карте, чтобы выбрать точный адрес доставки.</p>
                                        </div>
                                        <div class="map-hint" data-role="point-hint">
                                            <strong>ПВЗ / самовывоз</strong>
                                            <p>На карте появятся только те точки, которые подходят для выбранного способа получения. ПВЗ и самовывоз теперь разделены.</p>
                                            <div class="delivery-map-legend" id="delivery-map-legend"></div>
                                            <div class="delivery-map-empty" id="delivery-map-empty" hidden>
                                                Для этого способа получения пока нет доступных точек. Добавь их в админке или выбери другой способ доставки.
                                            </div>
                                        </div>
                                        <div class="selected-point-card" id="selected-point-card">
                                            <span class="account-pill">Точка ещё не выбрана</span>
                                            <div class="selected-point-card__body">
                                                <strong id="selected-point-name">—</strong>
                                                <p id="selected-point-address">Выбери ПВЗ или точку самовывоза на карте.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php if ($assemblyAvailable): ?>
                            <div class="form-group form-group--full">
                                <div class="field-note">Сборка доступна для совместимой сборки из конструктора и считается как отдельная платная услуга.</div>
                            </div>
                            <div class="form-group form-group--full">
                                <label>Сборка компьютера</label>
                                <div class="delivery-methods delivery-methods--assembly" id="assembly-methods">
                                    <label class="delivery-card <?= $formData['assembly_option'] !== 'with' ? 'is-active' : '' ?>">
                                        <input type="radio" name="assembly_option" value="without" <?= $formData['assembly_option'] !== 'with' ? 'checked' : '' ?>>
                                        <span class="delivery-card__icon"><i class="fas fa-box-open"></i></span>
                                        <span><strong>Без сборки</strong><small>Только комплектующие.</small></span>
                                    </label>
                                    <label class="delivery-card <?= $formData['assembly_option'] === 'with' ? 'is-active' : '' ?>">
                                        <input type="radio" name="assembly_option" value="with" <?= $formData['assembly_option'] === 'with' ? 'checked' : '' ?>>
                                        <span class="delivery-card__icon"><i class="fas fa-screwdriver-wrench"></i></span>
                                        <span><strong>Со сборкой</strong><small>Соберём и проверим ПК перед отправкой. +<?= formatPrice($assemblyFee) ?></small></span>
                                    </label>
                                </div>
                            </div>
                            <?php elseif ($builderHasItems): ?>
                            <div class="form-group form-group--full">
                                <label>Сборка компьютера</label>
                                <div class="field-note">Опция сборки появится, когда в корзине будет полностью совместимая сборка из конструктора ПК. Дополнительные товары не делают сборку бесплатной — услуга остаётся платной.</div>
                            </div>
                            <?php endif; ?>

                            <div class="form-group">
                                <label for="payment_method">Оплата</label>
                                <select id="payment_method" name="payment_method">
                                    <option value="card" <?= $formData['payment_method'] === 'card' ? 'selected' : '' ?>>Банковская карта</option>
                                    <option value="cash" <?= $formData['payment_method'] === 'cash' ? 'selected' : '' ?>>Наличными при получении</option>
                                    <option value="sbp" <?= $formData['payment_method'] === 'sbp' ? 'selected' : '' ?>>СБП</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="notes">Комментарий к заказу</label>
                                <input type="text" id="notes" name="notes" value="<?= htmlspecialchars($formData['notes']) ?>" placeholder="Например, позвонить за час до доставки">
                            </div>
                        </div>

                        <input type="hidden" name="delivery_point_id" id="delivery_point_id" value="<?= htmlspecialchars($formData['delivery_point_id']) ?>">
                        <input type="hidden" name="shipping_lat" id="shipping_lat" value="<?= htmlspecialchars($formData['shipping_lat']) ?>">
                        <input type="hidden" name="shipping_lng" id="shipping_lng" value="<?= htmlspecialchars($formData['shipping_lng']) ?>">

                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit"><i class="fas fa-check-circle"></i> Подтвердить заказ</button>
                            <a class="btn btn-outline" href="<?= BASE_URL ?>/cart.php">Вернуться в корзину</a>
                        </div>
                    </form>
                </section>

                <aside class="summary-box">
                    <h3>Ваш заказ</h3>
                    <div class="cart-list" style="gap:0.75rem; margin-bottom:1rem;">
                        <?php foreach ($cart['items'] as $item): ?>
                            <div class="order-product">
                                <div class="order-product__media">
                                    <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                                </div>
                                <div>
                                    <a class="order-product__title" href="<?= buildProductUrl($item['slug']) ?>"><?= htmlspecialchars($item['name']) ?></a>
                                    <div class="order-product__sub"><?= (int)$item['quantity'] ?> × <?= formatPrice($item['price']) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="summary-line"><span>Товары</span><strong><?= formatPrice($cart['subtotal']) ?></strong></div>
                    <div class="summary-line"><span>Скидка</span><strong><?= formatPrice($cart['discount']) ?></strong></div>
                    <div class="summary-line"><span>Доставка</span><strong>Бесплатно</strong></div>
                    <?php if ($assemblyAvailable): ?>
                        <div class="summary-line"><span>Сборка</span><strong id="assembly-fee-label"><?= $formData['assembly_option'] === 'with' ? formatPrice($assemblyFee) : '0 ₽' ?></strong></div>
                    <?php endif; ?>
                    <div class="summary-total"><span>К оплате</span><strong id="checkout-total-label"><?= formatPrice($checkoutTotal) ?></strong></div>
                </aside>
            </div>
        <?php endif; ?>
    </main>
    <?php include 'views/footer.php'; ?>
    <script>
        window.CompTechDeliveryPoints = <?= $deliveryPointsJson ? $deliveryPointsJson : '[]' ?>;
        window.CompTechCheckoutState = {
            method: '<?= htmlspecialchars($formData['shipping_method'], ENT_QUOTES) ?>',
            selectedPointId: '<?= htmlspecialchars((string)$formData['delivery_point_id'], ENT_QUOTES) ?>',
            lat: '<?= htmlspecialchars((string)$formData['shipping_lat'], ENT_QUOTES) ?>',
            lng: '<?= htmlspecialchars((string)$formData['shipping_lng'], ENT_QUOTES) ?>'
        };
    </script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/maplibre-gl/dist/maplibre-gl.js"></script>
    <script src="https://unpkg.com/@maplibre/maplibre-gl-leaflet/leaflet-maplibre-gl.js"></script>
    <script>
        (function () {
            document.addEventListener('DOMContentLoaded', function () {
                var methodWrap = document.getElementById('assembly-methods');
                if (!methodWrap) return;
                var totalLabel = document.getElementById('checkout-total-label');
                var feeLabel = document.getElementById('assembly-fee-label');
                var baseTotal = <?= json_encode((float)$cart['total_price']) ?>;
                var fee = <?= json_encode((float)$assemblyFee) ?>;
                var formatMoney = function (value) {
                    return new Intl.NumberFormat('ru-RU').format(Math.round(value)) + ' ₽';
                };
                var sync = function () {
                    var selected = methodWrap.querySelector('input[name="assembly_option"]:checked');
                    var withAssembly = selected && selected.value === 'with';
                    methodWrap.querySelectorAll('.delivery-card').forEach(function (card) {
                        var input = card.querySelector('input');
                        card.classList.toggle('is-active', !!input && input.checked);
                    });
                    if (feeLabel) feeLabel.textContent = withAssembly ? formatMoney(fee) : '0 ₽';
                    if (totalLabel) totalLabel.textContent = formatMoney(baseTotal + (withAssembly ? fee : 0));
                };
                methodWrap.addEventListener('change', sync);
                sync();
            });
        })();
    </script>
    <script src="<?= BASE_URL ?>/assets/js/app.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/checkout.js"></script>
</body>
</html>
