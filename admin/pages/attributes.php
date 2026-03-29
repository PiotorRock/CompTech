<?php
// Атрибуты: CRUD + значения (для select/boolean) + привязка к категориям

$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$attrTypes = [
    'select' => 'Список (select)',
    'number' => 'Число',
    'boolean' => 'Да/Нет',
    'range' => 'Диапазон'
];

$notice = null;
$noticeType = 'success';

$categories = $db->fetchAll("SELECT id, name, parent_id, sort_order FROM DW_categories ORDER BY sort_order ASC, name ASC");

function ct_cat_tree(array $cats, $parent = null, int $depth = 0): array {
    $out = [];
    foreach ($cats as $c) {
        if ((string)($c['parent_id'] ?? '') === (string)($parent ?? '')) {
            $c['_depth'] = $depth;
            $out[] = $c;
            $out = array_merge($out, ct_cat_tree($cats, (int)$c['id'], $depth + 1));
        }
    }
    return $out;
}

$catFlat = ct_cat_tree($categories, null, 0);

function ct_attribute_categories(Database $db, int $attrId): array {
    $rows = $db->fetchAll("SELECT category_id, is_required FROM DW_category_attributes WHERE attribute_id = ?", [$attrId]);
    $selected = [];
    $required = [];
    foreach ($rows as $r) {
        $selected[] = (int)$r['category_id'];
        if ((int)$r['is_required'] === 1) $required[] = (int)$r['category_id'];
    }
    return [$selected, $required];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Удаление атрибута
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        try {
            $db->delete('DW_attributes', 'id = ?', [$delId]);
            $noticeType = 'success';
            $notice = 'Атрибут удалён.';
        } catch (Exception $e) {
            $noticeType = 'danger';
            $notice = 'Ошибка удаления: ' . $e->getMessage();
        }
        $action = 'list';
    }

    // Создание/обновление атрибута
    if (isset($_POST['save_attribute'])) {
        $aid = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $type = $_POST['type'] ?? 'select';
        $unit = trim($_POST['unit'] ?? '');
        $is_filterable = isset($_POST['is_filterable']) ? 1 : 0;
        $sort_order = (int)($_POST['sort_order'] ?? 0);

        $selectedCats = isset($_POST['category_ids']) && is_array($_POST['category_ids']) ? array_map('intval', $_POST['category_ids']) : [];
        $requiredCats = isset($_POST['required_category_ids']) && is_array($_POST['required_category_ids']) ? array_map('intval', $_POST['required_category_ids']) : [];

        if ($name === '') {
            $noticeType = 'danger';
            $notice = 'Название обязательно.';
        } elseif (!isset($attrTypes[$type])) {
            $noticeType = 'danger';
            $notice = 'Некорректный тип.';
        } else {
            if ($slug === '') $slug = generateSlug($name);

            $data = [
                'name' => $name,
                'slug' => $slug,
                'type' => $type,
                'unit' => $unit !== '' ? $unit : null,
                'is_filterable' => $is_filterable,
                'sort_order' => $sort_order,
            ];

            try {
                if ($aid > 0) {
                    $db->update('DW_attributes', $data, 'id = ?', [$aid]);
                } else {
                    $aid = $db->insert('DW_attributes', $data);
                }

                // Привязка к категориям
                $db->delete('DW_category_attributes', 'attribute_id = ?', [$aid]);
                foreach ($selectedCats as $cid) {
                    $db->insert('DW_category_attributes', [
                        'category_id' => $cid,
                        'attribute_id' => $aid,
                        'is_required' => in_array($cid, $requiredCats, true) ? 1 : 0,
                    ]);
                }

                // Для boolean гарантируем два значения (Да/Нет), если их нет
                if ($type === 'boolean') {
                    $vals = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_attribute_values WHERE attribute_id = ?", [$aid]);
                    if ((int)($vals['cnt'] ?? 0) === 0) {
                        $db->insert('DW_attribute_values', ['attribute_id' => $aid, 'value' => 'Да', 'sort_order' => 0]);
                        $db->insert('DW_attribute_values', ['attribute_id' => $aid, 'value' => 'Нет', 'sort_order' => 1]);
                    }
                }

                $noticeType = 'success';
                $notice = 'Атрибут сохранён.';
                $action = 'list';
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }

    // Значения атрибута
    if (isset($_POST['add_value'])) {
        $aid = (int)($_POST['attribute_id'] ?? 0);
        $value = trim($_POST['value'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);

        if ($aid && $value !== '') {
            try {
                $db->insert('DW_attribute_values', [
                    'attribute_id' => $aid,
                    'value' => $value,
                    'sort_order' => $sort_order,
                ]);
                $noticeType = 'success';
                $notice = 'Значение добавлено.';
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка добавления значения: ' . $e->getMessage();
            }
        }
        $action = 'edit';
        $id = $aid;
    }

    if (isset($_POST['delete_value_id'])) {
        $vid = (int)$_POST['delete_value_id'];
        $aid = (int)($_POST['attribute_id'] ?? 0);
        if ($vid) {
            try {
                $db->delete('DW_attribute_values', 'id = ?', [$vid]);
                $noticeType = 'success';
                $notice = 'Значение удалено.';
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка удаления значения: ' . $e->getMessage();
            }
        }
        $action = 'edit';
        $id = $aid;
    }
}

$editing = null;
$selectedCats = [];
$requiredCats = [];
$values = [];
if (($action === 'edit') && $id) {
    $editing = $db->fetchOne("SELECT * FROM DW_attributes WHERE id = ?", [$id]);
    if (!$editing) {
        $action = 'list';
    } else {
        [$selectedCats, $requiredCats] = ct_attribute_categories($db, $id);
        $values = $db->fetchAll("SELECT * FROM DW_attribute_values WHERE attribute_id = ? ORDER BY sort_order ASC, value ASC", [$id]);
    }
}

$attributes = $db->fetchAll("SELECT * FROM DW_attributes ORDER BY sort_order ASC, id ASC");

?>

<div class="section-header">
    <h2><i class="fas fa-sliders-h"></i> Атрибуты</h2>
    <div class="header-actions">
        <a href="?page=attributes&action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Добавить атрибут</a>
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
    <h3><i class="fas fa-edit"></i> <?= $action === 'add' ? 'Новый атрибут' : 'Редактирование атрибута' ?></h3>

    <form method="POST" action="?page=attributes">
        <input type="hidden" name="save_attribute" value="1">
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
                    <label>Slug</label>
                    <input type="text" name="slug" placeholder="auto" value="<?= htmlspecialchars($editing['slug'] ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Тип</label>
                    <select name="type">
                        <?php foreach ($attrTypes as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= (($editing['type'] ?? 'select') === $k) ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Ед. измерения</label>
                    <input type="text" name="unit" value="<?= htmlspecialchars($editing['unit'] ?? '') ?>" placeholder="например, GB / W / GHz">
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Порядок</label>
                    <input type="number" name="sort_order" value="<?= (int)($editing['sort_order'] ?? 0) ?>">
                </div>
            </div>
        </div>

        <div class="form-group checkbox-group">
            <label>
                <input type="checkbox" name="is_filterable" value="1" <?= (int)($editing['is_filterable'] ?? 0) ? 'checked' : '' ?>>
                <span>Использовать в фильтрах</span>
            </label>
        </div>

        <div class="form-group">
            <label>Привязка к категориям</label>
            <div style="max-height:260px; overflow:auto; border:1px solid #e5e7eb; border-radius:10px; padding:10px;">
                <?php foreach ($catFlat as $c):
                    $cid = (int)$c['id'];
                    $indent = str_repeat('— ', (int)($c['_depth'] ?? 0));
                    $isSel = in_array($cid, $selectedCats, true);
                    $isReq = in_array($cid, $requiredCats, true);
                ?>
                    <div style="display:flex;align-items:center;gap:10px;padding:4px 0;">
                        <label style="flex:1;">
                            <input type="checkbox" name="category_ids[]" value="<?= $cid ?>" <?= $isSel ? 'checked' : '' ?>>
                            <span><?= htmlspecialchars($indent . $c['name']) ?></span>
                        </label>
                        <label style="min-width:150px;opacity:0.9;">
                            <input type="checkbox" name="required_category_ids[]" value="<?= $cid ?>" <?= $isReq ? 'checked' : '' ?>>
                            <span>обязательный</span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <small class="text-muted">"Обязательный" имеет смысл в конструкторе / карточке товара для выбранных категорий.</small>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
            <a href="?page=attributes" class="btn btn-outline">Отмена</a>
        </div>
    </form>
</div>

<?php if ($editing && in_array($editing['type'], ['select', 'boolean'], true)): ?>

<div class="dashboard-section">
    <div class="section-header">
        <h2><i class="fas fa-list"></i> Значения атрибута</h2>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="70">ID</th>
                    <th>Значение</th>
                    <th width="120">Порядок</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$values): ?>
                    <tr><td colspan="4" class="text-center">Значений пока нет</td></tr>
                <?php endif; ?>
                <?php foreach ($values as $v): ?>
                    <tr>
                        <td><?= (int)$v['id'] ?></td>
                        <td><?= htmlspecialchars($v['value']) ?></td>
                        <td><?= (int)$v['sort_order'] ?></td>
                        <td>
                            <form method="POST" action="?page=attributes" style="display:inline" onsubmit="return confirm('Удалить значение?');">
                                <input type="hidden" name="attribute_id" value="<?= (int)$editing['id'] ?>">
                                <input type="hidden" name="delete_value_id" value="<?= (int)$v['id'] ?>">
                                <button type="submit" class="btn btn-outline"><i class="fas fa-trash"></i> Удалить</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="form-card" style="margin-top:1rem;">
        <h3 style="margin-top:0;"><i class="fas fa-plus"></i> Добавить значение</h3>
        <form method="POST" action="?page=attributes" style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:end;">
            <input type="hidden" name="add_value" value="1">
            <input type="hidden" name="attribute_id" value="<?= (int)$editing['id'] ?>">

            <div class="form-group" style="min-width:260px;">
                <label>Значение</label>
                <input type="text" name="value" required>
            </div>
            <div class="form-group" style="width:140px;">
                <label>Порядок</label>
                <input type="number" name="sort_order" value="0">
            </div>
            <div class="form-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> Добавить</button>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<?php else: ?>

<div class="dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Название</th>
                    <th>Slug</th>
                    <th>Тип</th>
                    <th>Ед.</th>
                    <th>Фильтр</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$attributes): ?>
                    <tr><td colspan="7" class="text-center">Атрибутов нет</td></tr>
                <?php endif; ?>
                <?php foreach ($attributes as $a):
                    $aid = (int)$a['id'];
                    $valCount = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_attribute_values WHERE attribute_id = ?", [$aid]);
                ?>
                <tr>
                    <td><?= $aid ?></td>
                    <td>
                        <strong><?= htmlspecialchars($a['name']) ?></strong>
                        <?php if ($a['type'] === 'select' || $a['type'] === 'boolean'): ?>
                            <br><small class="text-muted">значений: <?= (int)($valCount['cnt'] ?? 0) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($a['slug']) ?></td>
                    <td><?= htmlspecialchars($attrTypes[$a['type']] ?? $a['type']) ?></td>
                    <td><?= htmlspecialchars($a['unit'] ?? '') ?></td>
                    <td><?= (int)$a['is_filterable'] ? 'Да' : 'Нет' ?></td>
                    <td>
                        <div class="action-buttons">
                            <a href="?page=attributes&action=edit&id=<?= $aid ?>" class="btn-action btn-edit" title="Редактировать"><i class="fas fa-edit"></i></a>
                            <form method="POST" action="?page=attributes" style="display:inline" onsubmit="return confirm('Удалить атрибут?');">
                                <input type="hidden" name="delete_id" value="<?= $aid ?>">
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
