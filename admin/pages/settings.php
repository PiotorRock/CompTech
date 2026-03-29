<?php
// Настройки / обслуживание

$notice = null;
$noticeType = 'success';

function ct_rebuild_category_paths_for_settings(Database $db): void {
    $rows = $db->fetchAll("SELECT id, parent_id FROM DW_categories");
    $parentById = [];
    foreach ($rows as $r) {
        $parentById[(int)$r['id']] = $r['parent_id'] !== null ? (int)$r['parent_id'] : null;
    }

    $cache = [];
    $build = function (int $cid) use (&$build, &$cache, $parentById): string {
        if (isset($cache[$cid])) return $cache[$cid];
        $pid = $parentById[$cid] ?? null;
        $cache[$cid] = $pid ? ($build($pid) . $cid . '/') : ('/' . $cid . '/');
        return $cache[$cid];
    };

    foreach (array_keys($parentById) as $cid) {
        $db->update('DW_categories', ['path' => $build((int)$cid)], 'id = ?', [(int)$cid]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['rebuild_category_paths'])) {
        try {
            ct_rebuild_category_paths_for_settings($db);
            $noticeType = 'success';
            $notice = 'Пути категорий (path) пересобраны.';
        } catch (Exception $e) {
            $noticeType = 'danger';
            $notice = 'Ошибка: ' . $e->getMessage();
        }
    }
}

$counts = [
    'products' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_products")['cnt'] ?? 0),
    'categories' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_categories")['cnt'] ?? 0),
    'brands' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_brands")['cnt'] ?? 0),
    'orders' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_orders")['cnt'] ?? 0),
    'users' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_users")['cnt'] ?? 0),
    'promotions' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_promotions")['cnt'] ?? 0),
    'attributes' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_attributes")['cnt'] ?? 0),
    'rules' => (int)($db->fetchOne("SELECT COUNT(*) as cnt FROM DW_compatibility_rules")['cnt'] ?? 0),
];

?>

<div class="section-header">
    <h2><i class="fas fa-cog"></i> Настройки</h2>
</div>

<?php if ($notice): ?>
    <div class="alert alert-<?= $noticeType ?>">
        <i class="fas <?= $noticeType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= htmlspecialchars($notice) ?>
    </div>
<?php endif; ?>

<div class="dashboard-stats">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-box"></i></div>
        <div class="stat-content"><h3><?= $counts['products'] ?></h3><p>Товаров</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-folder"></i></div>
        <div class="stat-content"><h3><?= $counts['categories'] ?></h3><p>Категорий</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-tags"></i></div>
        <div class="stat-content"><h3><?= $counts['brands'] ?></h3><p>Брендов</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-shopping-cart"></i></div>
        <div class="stat-content"><h3><?= $counts['orders'] ?></h3><p>Заказов</p></div>
    </div>
</div>

<div class="form-card">
    <h3><i class="fas fa-wrench"></i> Обслуживание</h3>

    <p class="text-muted" style="margin-top:0;">
        Этот раздел предназначен для служебных операций проекта (CompTech). Здесь нет «опасных» действий, которые удаляют данные.
    </p>

    <form method="POST" action="?page=settings" onsubmit="return confirm('Пересобрать path для категорий?');" style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;">
        <input type="hidden" name="rebuild_category_paths" value="1">
        <button type="submit" class="btn btn-primary"><i class="fas fa-sitemap"></i> Пересобрать path категорий</button>
        <small class="text-muted">(исправляет старые значения вида <code>/0/</code> в дампе)</small>
    </form>
</div>

<div class="form-card">
    <h3><i class="fas fa-info-circle"></i> Диагностика</h3>

    <div class="form-row">
        <div class="form-col">
            <div class="form-group">
                <label>PHP</label>
                <div><?= htmlspecialchars(PHP_VERSION) ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Сервер</label>
                <div><?= htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? '—') ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Проект</label>
                <div>CompTech (admin)</div>
            </div>
        </div>
    </div>

    <div class="form-row">
        <div class="form-col">
            <div class="form-group">
                <label>Пользователей</label>
                <div><?= $counts['users'] ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Акций</label>
                <div><?= $counts['promotions'] ?></div>
            </div>
        </div>
        <div class="form-col">
            <div class="form-group">
                <label>Атрибутов / Правил совместимости</label>
                <div><?= $counts['attributes'] ?> / <?= $counts['rules'] ?></div>
            </div>
        </div>
    </div>

    <div class="alert alert-warning" style="margin-top:1rem;">
        <i class="fas fa-lightbulb"></i>
        Если требуется полноценный раздел «настройки магазина» (доставка/оплата/контакты/SEO) — удобнее хранить их в отдельной таблице key-value или в конфиге,
        а здесь сделать форму. Сейчас реализован минимальный служебный набор.
    </div>
</div>
