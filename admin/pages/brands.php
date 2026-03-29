<?php
// Бренды: CRUD (доступно любому админу)

$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$notice = null;
$noticeType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Удаление
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        $hasProducts = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_products WHERE brand_id = ?", [$delId]);
        if ((int)($hasProducts['cnt'] ?? 0) > 0) {
            $noticeType = 'danger';
            $notice = 'Нельзя удалить бренд: у него есть товары.';
        } else {
            $db->delete('DW_brands', 'id = ?', [$delId]);
            $noticeType = 'success';
            $notice = 'Бренд удалён.';
        }
        $action = 'list';
    }

    // Создание/обновление
    if (isset($_POST['save_brand'])) {
        $bid = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($name === '') {
            $noticeType = 'danger';
            $notice = 'Название обязательно.';
        } else {
            if ($slug === '') {
                $slug = generateSlug($name);
            }

            $data = [
                'name' => $name,
                'slug' => $slug,
                'description' => $description !== '' ? $description : null,
            ];

            try {
                if ($bid > 0) {
                    $db->update('DW_brands', $data, 'id = ?', [$bid]);
                    $noticeType = 'success';
                    $notice = 'Бренд обновлён.';
                    $action = 'list';
                } else {
                    $db->insert('DW_brands', $data);
                    $noticeType = 'success';
                    $notice = 'Бренд добавлен.';
                    $action = 'list';
                }
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }
}

$editing = null;
if (($action === 'edit') && $id) {
    $editing = $db->fetchOne("SELECT * FROM DW_brands WHERE id = ?", [$id]);
    if (!$editing) {
        $action = 'list';
    }
}

$brands = $db->fetchAll("SELECT * FROM DW_brands ORDER BY name ASC");

?>

<div class="section-header">
    <h2><i class="fas fa-tags"></i> Бренды</h2>
    <div class="header-actions">
        <a href="?page=brands&action=add" class="btn btn-primary">
            <i class="fas fa-plus"></i> Добавить бренд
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
    <h3><i class="fas fa-edit"></i> <?= $action === 'add' ? 'Новый бренд' : 'Редактирование бренда' ?></h3>

    <form method="POST" action="?page=brands">
        <input type="hidden" name="save_brand" value="1">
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

        <div class="form-group">
            <label>Описание</label>
            <textarea name="description" rows="4"><?= htmlspecialchars($editing['description'] ?? '') ?></textarea>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
            <a href="?page=brands" class="btn btn-outline">Отмена</a>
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
                    <th>Бренд</th>
                    <th>Slug</th>
                    <th width="120">Товаров</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($brands as $b):
                    $bid = (int)$b['id'];
                    $pcount = $db->fetchOne("SELECT COUNT(*) as cnt FROM DW_products WHERE brand_id = ?", [$bid]);
                ?>
                <tr>
                    <td><?= $bid ?></td>
                    <td>
                        <strong><?= htmlspecialchars($b['name']) ?></strong>
                    </td>
                    <td><?= htmlspecialchars($b['slug']) ?></td>
                    <td><?= (int)($pcount['cnt'] ?? 0) ?></td>
                    <td>
                        <div class="action-buttons">
                            <a class="btn-action btn-edit" title="Редактировать" href="?page=brands&action=edit&id=<?= $bid ?>"><i class="fas fa-edit"></i></a>
                            <form method="POST" action="?page=brands" style="display:inline" onsubmit="return confirm('Удалить бренд?');">
                                <input type="hidden" name="delete_id" value="<?= $bid ?>">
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
