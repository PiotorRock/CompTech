<?php
// Категории: CRUD (доступно любому админу)

$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

function ct_category_tree(array $cats, $parentId = null, int $depth = 0): array {
    $out = [];
    foreach ($cats as $c) {
        if ((string)($c['parent_id'] ?? '') === (string)($parentId ?? '')) {
            $c['_depth'] = $depth;
            $out[] = $c;
            $out = array_merge($out, ct_category_tree($cats, (int)$c['id'], $depth + 1));
        }
    }
    return $out;
}

function ct_rebuild_category_paths(Database $db): void {
    // Пересобираем path для всех категорий из parent_id (исправляет старый '/0/')
    $rows = $db->fetchAll("SELECT id, parent_id FROM DW_categories");
    $parentById = [];
    foreach ($rows as $r) {
        $parentById[(int)$r['id']] = $r['parent_id'] !== null ? (int)$r['parent_id'] : null;
    }

    $pathCache = [];
    $build = function (int $cid) use (&$build, &$pathCache, $parentById): string {
        if (isset($pathCache[$cid])) return $pathCache[$cid];
        $pid = $parentById[$cid] ?? null;
        if (!$pid) {
            $pathCache[$cid] = '/' . $cid . '/';
        } else {
            $pathCache[$cid] = $build($pid) . $cid . '/';
        }
        return $pathCache[$cid];
    };

    foreach (array_keys($parentById) as $cid) {
        $db->update('DW_categories', ['path' => $build((int)$cid)], 'id = ?', [(int)$cid]);
    }
}

$notice = null;
$noticeType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Удаление
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        $hasChildren = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_categories WHERE parent_id = ?", [$delId]);
        $hasProducts = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_products WHERE category_id = ?", [$delId]);

        if ((int)($hasChildren['cnt'] ?? 0) > 0) {
            $noticeType = 'danger';
            $notice = 'Нельзя удалить категорию: есть дочерние категории.';
        } elseif ((int)($hasProducts['cnt'] ?? 0) > 0) {
            $noticeType = 'danger';
            $notice = 'Нельзя удалить категорию: в ней есть товары.';
        } else {
            $db->delete('DW_categories', 'id = ?', [$delId]);
            $noticeType = 'success';
            $notice = 'Категория удалена.';
        }
        $action = 'list';
    }

    // Создание/обновление
    if (isset($_POST['save_category'])) {
        $cid = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $parent_id = ($_POST['parent_id'] ?? '') !== '' ? (int)$_POST['parent_id'] : null;
        $description = trim($_POST['description'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            $noticeType = 'danger';
            $notice = 'Название обязательно.';
        } else {
            if ($slug === '') {
                $slug = generateSlug($name);
            }

            // Защита от выбора себя как родителя
            if ($cid > 0 && $parent_id === $cid) {
                $parent_id = null;
            }

            $data = [
                'parent_id' => $parent_id,
                'name' => $name,
                'slug' => $slug,
                'description' => $description !== '' ? $description : null,
                'sort_order' => $sort_order,
                'is_active' => $is_active,
            ];

            try {
                if ($cid > 0) {
                    $db->update('DW_categories', $data, 'id = ?', [$cid]);
                    ct_rebuild_category_paths($db);
                    $noticeType = 'success';
                    $notice = 'Категория обновлена.';
                    $action = 'list';
                } else {
                    // На старых дампах path может быть NOT NULL → задаём временный
                    $data['path'] = '/0/';
                    $db->insert('DW_categories', $data);
                    ct_rebuild_category_paths($db);
                    $noticeType = 'success';
                    $notice = 'Категория добавлена.';
                    $action = 'list';
                }
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }
}

$allCategories = $db->fetchAll("SELECT * FROM DW_categories ORDER BY sort_order ASC, name ASC");
$flat = ct_category_tree($allCategories, null, 0);

$editing = null;
if (($action === 'edit') && $id) {
    $editing = $db->fetchOne("SELECT * FROM DW_categories WHERE id = ?", [$id]);
    if (!$editing) {
        $action = 'list';
    }
}

?>

<div class="section-header">
    <h2><i class="fas fa-folder"></i> Категории</h2>
    <div class="header-actions">
        <a href="?page=categories&action=add" class="btn btn-primary">
            <i class="fas fa-plus"></i> Добавить категорию
        </a>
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
    <h3><i class="fas fa-edit"></i> <?= $action === 'add' ? 'Новая категория' : 'Редактирование категории' ?></h3>

    <form method="POST" action="?page=categories">
        <input type="hidden" name="save_category" value="1">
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
                    <label>Родительская категория</label>
                    <select name="parent_id">
                        <option value="">— Без родителя —</option>
                        <?php foreach ($flat as $c):
                            $cid = (int)$c['id'];
                            if (!empty($editing['id']) && (int)$editing['id'] === $cid) continue;
                            $indent = str_repeat('— ', (int)($c['_depth'] ?? 0));
                        ?>
                            <option value="<?= $cid ?>" <?= (($editing['parent_id'] ?? null) !== null && (int)$editing['parent_id'] === $cid) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($indent . $c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="form-group">
                    <label>Порядок сортировки</label>
                    <input type="number" name="sort_order" value="<?= (int)($editing['sort_order'] ?? 0) ?>">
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

        <div class="form-group">
            <label>Описание</label>
            <textarea name="description" rows="4"><?= htmlspecialchars($editing['description'] ?? '') ?></textarea>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
            <a href="?page=categories" class="btn btn-outline">Отмена</a>
        </div>
    </form>
</div>

<?php else: ?>

<div class="table-card dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Название</th>
                    <th>Slug</th>
                    <th>Статус</th>
                    <th width="110">Товаров</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($flat as $c):
                    $cid = (int)$c['id'];
                    $indent = str_repeat('&nbsp;&nbsp;&nbsp;', (int)($c['_depth'] ?? 0));
                    $pcount = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_products WHERE category_id = ?", [$cid]);
                    $active = (int)($c['is_active'] ?? 1);
                ?>
                <tr>
                    <td><?= $cid ?></td>
                    <td><?= $indent ?><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                    <td><?= htmlspecialchars($c['slug']) ?></td>
                    <td>
                        <span class="status-badge status-<?= $active ? 'active' : 'inactive' ?>">
                            <?= $active ? 'Активна' : 'Скрыта' ?>
                        </span>
                    </td>
                    <td><?= (int)($pcount['cnt'] ?? 0) ?></td>
                    <td>
                        <div class="action-buttons">
                            <a class="btn-action btn-edit" title="Редактировать" href="?page=categories&action=edit&id=<?= $cid ?>"><i class="fas fa-edit"></i></a>
                            <form method="POST" action="?page=categories" style="display:inline" onsubmit="return confirm('Удалить категорию?');">
                                <input type="hidden" name="delete_id" value="<?= $cid ?>">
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
