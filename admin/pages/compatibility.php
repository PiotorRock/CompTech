<?php
// Совместимость (правила для конструктора ПК)

$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$operators = [
    'equals' => 'равно',
    'greater_than' => 'больше или равно',
    'less_than' => 'меньше или равно',
    'contains' => 'содержит',
    'in_range' => 'диапазон'
];

$componentTypes = [
    'cpu' => 'CPU',
    'motherboard' => 'Материнская плата',
    'gpu' => 'Видеокарта',
    'ram' => 'ОЗУ',
    'storage' => 'Накопитель',
    'psu' => 'БП',
    'case' => 'Корпус',
    'cooler' => 'Охлаждение',
    'cooling' => 'Охлаждение (legacy)',
];

$attrs = $db->fetchAll("SELECT id, name, type FROM DW_attributes ORDER BY name ASC");

$notice = null;
$noticeType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        try {
            $db->delete('DW_compatibility_rules', 'id = ?', [$delId]);
            $noticeType = 'success';
            $notice = 'Правило удалено.';
        } catch (Exception $e) {
            $noticeType = 'danger';
            $notice = 'Ошибка удаления: ' . $e->getMessage();
        }
        $action = 'list';
    }

    if (isset($_POST['save_rule'])) {
        $rid = (int)($_POST['id'] ?? 0);
        $component_type1 = trim($_POST['component_type1'] ?? '');
        if ($component_type1 === 'cooling') $component_type1 = 'cooler';
        $attribute1_id = ($_POST['attribute1_id'] ?? '') !== '' ? (int)$_POST['attribute1_id'] : null;
        $operator = $_POST['operator'] ?? 'equals';
        $component_type2 = trim($_POST['component_type2'] ?? '');
        if ($component_type2 === 'cooling') $component_type2 = 'cooler';
        $attribute2_id = ($_POST['attribute2_id'] ?? '') !== '' ? (int)$_POST['attribute2_id'] : null;
        $value2 = trim($_POST['value2'] ?? '');
        $min_value = ($_POST['min_value'] ?? '') !== '' ? (float)$_POST['min_value'] : null;
        $max_value = ($_POST['max_value'] ?? '') !== '' ? (float)$_POST['max_value'] : null;
        $error_message = trim($_POST['error_message'] ?? '');
        $is_critical = isset($_POST['is_critical']) ? 1 : 0;

        if ($component_type1 === '' || $component_type2 === '' || !$attribute1_id || !$attribute2_id) {
            $noticeType = 'danger';
            $notice = 'Заполните типы компонентов и атрибуты.';
        } elseif (!isset($operators[$operator])) {
            $noticeType = 'danger';
            $notice = 'Некорректный оператор.';
        } else {
            $data = [
                'component_type1' => $component_type1,
                'attribute1_id' => $attribute1_id,
                'operator' => $operator,
                'component_type2' => $component_type2,
                'attribute2_id' => $attribute2_id,
                'value2' => $value2 !== '' ? $value2 : null,
                'min_value' => $min_value,
                'max_value' => $max_value,
                'error_message' => $error_message !== '' ? $error_message : 'Несовместимые компоненты',
                'is_critical' => $is_critical,
            ];

            try {
                if ($rid > 0) {
                    $db->update('DW_compatibility_rules', $data, 'id = ?', [$rid]);
                } else {
                    $db->insert('DW_compatibility_rules', $data);
                }
                $noticeType = 'success';
                $notice = 'Правило сохранено.';
                $action = 'list';
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }
}

$editing = null;
if (($action === 'edit') && $id) {
    $editing = $db->fetchOne("SELECT * FROM DW_compatibility_rules WHERE id = ?", [$id]);
    if (!$editing) $action = 'list';
}

$rules = $db->fetchAll(
    "SELECT r.*, a1.name as a1_name, a2.name as a2_name
     FROM DW_compatibility_rules r
     LEFT JOIN DW_attributes a1 ON a1.id = r.attribute1_id
     LEFT JOIN DW_attributes a2 ON a2.id = r.attribute2_id
     ORDER BY r.created_at DESC"
);

?>

<div class="section-header">
    <h2><i class="fas fa-puzzle-piece"></i> Совместимость</h2>
    <div class="header-actions">
        <a href="?page=compatibility&action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Добавить правило</a>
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
    <h3><i class="fas fa-edit"></i> <?= $action === 'add' ? 'Новое правило' : 'Редактирование правила' ?></h3>

    <form method="POST" action="?page=compatibility">
        <input type="hidden" name="save_rule" value="1">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Компонент #1</label>
                    <select name="component_type1">
                        <?php foreach ($componentTypes as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= (($editing['component_type1'] ?? '') === $k) ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Атрибут #1</label>
                    <select name="attribute1_id">
                        <option value="">— выбрать —</option>
                        <?php foreach ($attrs as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= ((int)($editing['attribute1_id'] ?? 0) === (int)$a['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($a['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Оператор</label>
                    <select name="operator">
                        <?php foreach ($operators as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= (($editing['operator'] ?? 'equals') === $k) ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>Компонент #2</label>
                    <select name="component_type2">
                        <?php foreach ($componentTypes as $k => $label): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= (($editing['component_type2'] ?? '') === $k) ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Атрибут #2</label>
                    <select name="attribute2_id">
                        <option value="">— выбрать —</option>
                        <?php foreach ($attrs as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= ((int)($editing['attribute2_id'] ?? 0) === (int)$a['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($a['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="form-group">
                    <label>value2 (для equals / contains)</label>
                    <input type="text" name="value2" value="<?= htmlspecialchars($editing['value2'] ?? '') ?>" placeholder="например, AM5 / DDR5">
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>min_value (для range/greater_than)</label>
                    <input type="number" step="0.01" name="min_value" value="<?= htmlspecialchars($editing['min_value'] ?? '') ?>">
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>max_value (для range/less_than)</label>
                    <input type="number" step="0.01" name="max_value" value="<?= htmlspecialchars($editing['max_value'] ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Сообщение при ошибке</label>
            <input type="text" name="error_message" value="<?= htmlspecialchars($editing['error_message'] ?? 'Несовместимые компоненты') ?>">
        </div>

        <div class="form-group checkbox-group">
            <label>
                <input type="checkbox" name="is_critical" value="1" <?= (int)($editing['is_critical'] ?? 1) ? 'checked' : '' ?>>
                <span>Критичное (блокировать сборку)</span>
            </label>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
            <a href="?page=compatibility" class="btn btn-outline">Отмена</a>
        </div>
    </form>

    <div class="alert alert-warning" style="margin-top:1rem;">
        <i class="fas fa-info-circle"></i>
        Подсказка: правила здесь — основа для конструктора ПК (проверка совместимости). Логику проверки можно расширять на стороне API/фронта.
    </div>
</div>

<?php else: ?>

<div class="dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Правило</th>
                    <th>Сообщение</th>
                    <th>Критич.</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rules): ?>
                    <tr><td colspan="5" class="text-center">Правил нет</td></tr>
                <?php endif; ?>
                <?php foreach ($rules as $r): ?>
                    <tr>
                        <td><?= (int)$r['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($componentTypes[$r['component_type1']] ?? $r['component_type1']) ?></strong>
                            .<?= htmlspecialchars($r['a1_name'] ?? ('attr#' . $r['attribute1_id'])) ?>
                            <em><?= htmlspecialchars($operators[$r['operator']] ?? $r['operator']) ?></em>
                            <strong><?= htmlspecialchars($componentTypes[$r['component_type2']] ?? $r['component_type2']) ?></strong>
                            .<?= htmlspecialchars($r['a2_name'] ?? ('attr#' . $r['attribute2_id'])) ?>
                            <?php if (!empty($r['value2'])): ?>
                                = <code><?= htmlspecialchars($r['value2']) ?></code>
                            <?php endif; ?>
                            <?php if ($r['min_value'] !== null || $r['max_value'] !== null): ?>
                                <br><small class="text-muted">диапазон: <?= htmlspecialchars((string)$r['min_value']) ?> — <?= htmlspecialchars((string)$r['max_value']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($r['error_message']) ?></td>
                        <td><?= (int)$r['is_critical'] ? 'Да' : 'Нет' ?></td>
                        <td>
                            <div class="action-buttons">
                                <a href="?page=compatibility&action=edit&id=<?= (int)$r['id'] ?>" class="btn-action btn-edit" title="Редактировать"><i class="fas fa-edit"></i></a>
                                <form method="POST" action="?page=compatibility" style="display:inline" onsubmit="return confirm('Удалить правило?');">
                                    <input type="hidden" name="delete_id" value="<?= (int)$r['id'] ?>">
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
