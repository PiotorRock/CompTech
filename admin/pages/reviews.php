<?php
ensureProductReviewsSchema($db);

$notice = null;
$noticeType = 'success';
$pageNum = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$limit = 20;
$offset = ($pageNum - 1) * $limit;
$searchFilter = trim((string)($_GET['search'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_review'])) {
    $result = deleteProductReview(
        $db,
        (int)($_POST['review_id'] ?? 0),
        (int)($_SESSION['user_id'] ?? 0),
        true
    );

    if (!empty($result['success'])) {
        $notice = 'Отзыв удалён.';
        $noticeType = 'success';
    } else {
        $notice = (string)($result['error'] ?? 'Не удалось удалить отзыв.');
        $noticeType = 'danger';
    }
}

$where = ['1=1'];
$params = [];
if ($searchFilter !== '') {
    $term = '%' . $searchFilter . '%';
    $where[] = '(p.name LIKE ? OR pr.comment LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR CONCAT_WS(" ", u.first_name, u.last_name) LIKE ?)';
    $params = [$term, $term, $term, $term, $term];
}
$whereClause = 'WHERE ' . implode(' AND ', $where);

$total = (int)($db->fetchOne(
    "SELECT COUNT(*) AS total
     FROM DW_product_reviews pr
     JOIN DW_products p ON p.id = pr.product_id
     JOIN DW_users u ON u.id = pr.user_id
     {$whereClause}",
    $params
)['total'] ?? 0);

$reviews = $db->fetchAll(
    "SELECT pr.*, p.name AS product_name, p.slug AS product_slug, u.username, u.email, u.first_name, u.last_name
     FROM DW_product_reviews pr
     JOIN DW_products p ON p.id = pr.product_id
     JOIN DW_users u ON u.id = pr.user_id
     {$whereClause}
     ORDER BY pr.created_at DESC, pr.id DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

foreach ($reviews as $index => $reviewRow) {
    $reviews[$index]['author_name'] = getReviewAuthorName($reviewRow);
}
?>

<div class="section-header">
    <h2><i class="fas fa-star"></i> Отзывы о товарах</h2>
</div>

<?php if ($notice): ?>
    <div class="alert alert-<?= $noticeType ?>">
        <i class="fas <?= $noticeType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= htmlspecialchars($notice) ?>
    </div>
<?php endif; ?>

<div class="filters-card form-card">
    <form method="GET" class="filter-form">
        <input type="hidden" name="page" value="reviews">
        <div class="filter-row form-row">
            <div class="filter-group form-group" style="flex:2;">
                <label>Поиск</label>
                <input type="text" name="search" value="<?= htmlspecialchars($searchFilter) ?>" placeholder="Товар, пользователь или текст отзыва...">
            </div>
            <div class="filter-actions form-group" style="display:flex;align-items:flex-end;gap:0.5rem;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Найти
                </button>
                <a href="?page=reviews" class="btn btn-outline">Сбросить</a>
            </div>
        </div>
    </form>
</div>

<div class="table-card dashboard-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="120">Дата</th>
                    <th>Товар</th>
                    <th width="220">Покупатель</th>
                    <th width="120">Оценка</th>
                    <th>Отзыв</th>
                    <th width="140">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reviews)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="review-admin-empty">
                                <i class="fas fa-comment-slash"></i>
                                <span>Отзывы пока не найдены.</span>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reviews as $review): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime($review['created_at']))) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($review['product_name']) ?></strong><br>
                                <a href="<?= BASE_URL ?>/product/<?= htmlspecialchars($review['product_slug']) ?>" target="_blank" class="text-link">Открыть товар</a>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($review['author_name']) ?></strong><br>
                                <small class="text-muted"><?= htmlspecialchars($review['email']) ?></small>
                            </td>
                            <td>
                                <div class="rating-stars rating-stars--admin" aria-label="Оценка <?= (int)$review['rating'] ?> из 5">
                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                        <span class="<?= $star <= (int)$review['rating'] ? 'is-active' : '' ?>">★</span>
                                    <?php endfor; ?>
                                </div>
                                <small class="text-muted"><?= (int)$review['rating'] ?>/5</small>
                            </td>
                            <td>
                                <div class="review-admin-comment"><?= nl2br(htmlspecialchars($review['comment'])) ?></div>
                            </td>
                            <td>
                                <form method="POST" onsubmit="return confirm('Удалить отзыв без возможности восстановления?');">
                                    <input type="hidden" name="review_id" value="<?= (int)$review['id'] ?>">
                                    <button type="submit" name="delete_review" value="1" class="btn btn-outline btn-sm btn-danger-soft">
                                        <i class="fas fa-trash"></i>
                                        <span>Удалить</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total > $limit): ?>
        <div class="pagination">
            <?php
            $totalPages = (int)ceil($total / $limit);
            $startPage = max(1, $pageNum - 2);
            $endPage = min($totalPages, $pageNum + 2);
            $baseUrl = '?page=reviews';
            if ($searchFilter !== '') {
                $baseUrl .= '&search=' . urlencode($searchFilter);
            }
            ?>
            <?php if ($pageNum > 1): ?>
                <a href="<?= $baseUrl . '&p=' . ($pageNum - 1) ?>" class="page-link">&laquo;</a>
            <?php endif; ?>
            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                <a href="<?= $baseUrl . '&p=' . $i ?>" class="page-link <?= $i === $pageNum ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($pageNum < $totalPages): ?>
                <a href="<?= $baseUrl . '&p=' . ($pageNum + 1) ?>" class="page-link">&raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
