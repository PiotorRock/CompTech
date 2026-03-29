<?php
// Акции / промо: CRUD + привязка товаров

$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$types = [
    'percentage' => 'Процент',
    'fixed' => 'Фиксированная',
    'bogo' => 'BOGO (1+1)'
];

$notice = null;
$noticeType = 'success';

function ct_promo_products(Database $db, int $promoId): array {
    $rows = $db->fetchAll("SELECT product_id FROM DW_promotion_products WHERE promotion_id = ?", [$promoId]);
    return array_map(fn($r) => (int)$r['product_id'], $rows);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Удаление
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        $db->delete('DW_promotions', 'id = ?', [$delId]);
        $noticeType = 'success';
        $notice = 'Акция удалена.';
        $action = 'list';
    }

    // Сохранение
    if (isset($_POST['save_promo'])) {
        $pid = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $discount_type = $_POST['discount_type'] ?? 'percentage';
        $discount_value = (float)($_POST['discount_value'] ?? 0);
        $min_order_amount = ($_POST['min_order_amount'] ?? '') !== '' ? (float)$_POST['min_order_amount'] : null;
        $max_discount_amount = ($_POST['max_discount_amount'] ?? '') !== '' ? (float)$_POST['max_discount_amount'] : null;
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? '';
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $product_ids = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? array_map('intval', $_POST['product_ids']) : [];

        if ($name === '') {
            $noticeType = 'danger';
            $notice = 'Название обязательно.';
        } elseif (!isset($types[$discount_type])) {
            $noticeType = 'danger';
            $notice = 'Некорректный тип скидки.';
        } elseif ($start_date === '' || $end_date === '') {
            $noticeType = 'danger';
            $notice = 'Укажите период действия (даты).';
        } else {
            $data = [
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'discount_type' => $discount_type,
                'discount_value' => $discount_value,
                'min_order_amount' => $min_order_amount,
                'max_discount_amount' => $max_discount_amount,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'is_active' => $is_active,
            ];

            try {
                if ($pid > 0) {
                    $db->update('DW_promotions', $data, 'id = ?', [$pid]);
                } else {
                    $pid = $db->insert('DW_promotions', $data);
                }

                // Перепривязка товаров
                $db->delete('DW_promotion_products', 'promotion_id = ?', [$pid]);
                foreach ($product_ids as $prid) {
                    $db->insert('DW_promotion_products', [
                        'promotion_id' => $pid,
                        'product_id' => $prid,
                    ]);
                }

                $noticeType = 'success';
                $notice = 'Акция сохранена.';
                $action = 'list';
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }
}

$editing = null;
$selectedProducts = [];
if (($action === 'edit') && $id) {
    $editing = $db->fetchOne("SELECT * FROM DW_promotions WHERE id = ?", [$id]);
    if (!$editing) {
        $action = 'list';
    } else {
        $selectedProducts = ct_promo_products($db, $id);
    }
}

$promotions = $db->fetchAll(
    "SELECT p.*, (SELECT COUNT(*) FROM DW_promotion_products pp WHERE pp.promotion_id = p.id) as products_count
     FROM DW_promotions p
     ORDER BY p.created_at DESC"
);

// Товары для выбора (список небольшой для демо)
$products = $db->fetchAll("SELECT id, name, sku FROM DW_products ORDER BY id DESC LIMIT 500");

?>

<div class="section-header">
    <h2><i class="fas fa-percentage"></i> Акции</h2>
    <div class="header-actions">
        <a href="?page=promotions&action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Добавить акцию</a>
    </div>
</div>

<?php if ($notice): ?>
    <div class="alert alert-<?= $noticeType ?>">
        <i class="fas <?= $noticeType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= htmlspecialchars($notice) ?>
    </div>
<?php endif; ?>

<?php if ($action === 'add' || $action === 'edit'): ?>

<div class="form-card">
    <h3><i class="fas fa-edit"></i> <?= $action === 'add' ? 'Новая акция' : 'Редактирование акции' ?></h3>

    <form method="POST" action="?page=promotions">
        <input type="hidden" name="save_promo" value="1">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Название *</label>
                    <input type="text" name="name" required value="<?= htmlspecialchars($editing['name'] ?? '') ?>">
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Тип скидки</label>
                    <select name="discount_type">
                        <?php foreach ($types as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= (($editing['discount_type'] ?? 'percentage') === $k) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Значение</label>
                    <input type="number" step="0.01" name="discount_value" value="<?= htmlspecialchars($editing['discount_value'] ?? 0) ?>">
                </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Дата начала *</label>
                    <input type="date" name="start_date" value="<?= htmlspecialchars($editing['start_date'] ?? '') ?>" required>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Дата окончания *</label>
                    <input type="date" name="end_date" value="<?= htmlspecialchars($editing['end_date'] ?? '') ?>" required>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group checkbox-group" style="margin-top: 28px;">
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?= (int)($editing['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <span>Активна</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Мин. сумма заказа</label>
                    <input type="number" step="0.01" name="min_order_amount" value="<?= htmlspecialchars($editing['min_order_amount'] ?? '') ?>">
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Макс. размер скидки</label>
                    <input type="number" step="0.01" name="max_discount_amount" value="<?= htmlspecialchars($editing['max_discount_amount'] ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Описание</label>
            <textarea name="description" rows="4"><?= htmlspecialchars($editing['description'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label>Товары в акции</label>
            <select name="product_ids[]" multiple size="10">
                <?php foreach ($products as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], $selectedProducts, true) ? 'selected' : '' ?>>
                        #<?= (int)$p['id'] ?> — <?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['sku']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="text-muted">Подсказка: удерживайте Ctrl/⌘ для выбора нескольких товаров.</small>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
            <a href="?page=promotions" class="btn btn-outline">Отмена</a>
        </div>
    </form>
</div>

<?php else: ?>

<div class="dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Акция</th>
                    <th>Тип</th>
                    <th>Скидка</th>
                    <th>Период</th>
                    <th>Статус</th>
                    <th width="110">Товаров</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$promotions): ?>
                    <tr><td colspan="8" class="text-center">Акции не найдены</td></tr>
                <?php endif; ?>
                <?php foreach ($promotions as $p): ?>
                    <tr>
                        <td><?= (int)$p['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($p['name']) ?></strong>
                            <?php if (!empty($p['description'])): ?>
                                <br><small class="text-muted"><?= htmlspecialchars(mb_strimwidth($p['description'], 0, 80, '…')) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($types[$p['discount_type']] ?? $p['discount_type']) ?></td>
                        <td>
                            <?php if ($p['discount_type'] === 'percentage'): ?>
                                <?= htmlspecialchars($p['discount_value']) ?>%
                            <?php else: ?>
                                <?= number_format((float)$p['discount_value'], 0, ',', ' ') ?> ₽
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($p['start_date']) ?> → <?= htmlspecialchars($p['end_date']) ?></td>
                        <td>
                            <span class="status-badge status-<?= (int)$p['is_active'] ? 'active' : 'inactive' ?>">
                                <?= (int)$p['is_active'] ? 'Активна' : 'Выключена' ?>
                            </span>
                        </td>
                        <td><?= (int)($p['products_count'] ?? 0) ?></td>
                        <td>
                            <div class="action-buttons">
                                <a href="?page=promotions&action=edit&id=<?= (int)$p['id'] ?>" class="btn-action btn-edit" title="Редактировать"><i class="fas fa-edit"></i></a>
                                <form method="POST" action="?page=promotions" style="display:inline" onsubmit="return confirm('Удалить акцию?');">
                                    <input type="hidden" name="delete_id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="btn-action btn-delete" title="Удалить"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php endif; ?>
