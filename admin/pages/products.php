<?php
$action = $_GET['action'] ?? 'list';
$pageNum = isset($_GET['p']) ? (int)$_GET['p'] : 1;
if ($pageNum < 1) $pageNum = 1;
$limit = 20;
$offset = ($pageNum - 1) * $limit;

if ($action === 'list') {
    $categoryFilter = $_GET['category'] ?? '';
    $brandFilter = $_GET['brand'] ?? '';
    $searchFilter = $_GET['search'] ?? '';

    $where = ['p.is_active IN (0,1)'];
    $params = [];

    if ($categoryFilter) {
        $where[] = 'p.category_id = ?';
        $params[] = (int)$categoryFilter;
    }

    if ($brandFilter) {
        $where[] = 'p.brand_id = ?';
        $params[] = (int)$brandFilter;
    }

    if ($searchFilter) {
        $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
        $searchTerm = "%{$searchFilter}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $products = $db->fetchAll(
        "SELECT p.*, c.name as category_name, b.name as brand_name,
               (SELECT COUNT(*) FROM DW_order_items oi WHERE oi.product_id = p.id) as sold_count
        FROM DW_products p
        LEFT JOIN DW_categories c ON p.category_id = c.id
        LEFT JOIN DW_brands b ON p.brand_id = b.id
        {$whereClause}
        ORDER BY p.id DESC
        LIMIT {$limit} OFFSET {$offset}"
    , $params);

    $total = $db->fetchOne(
        "SELECT COUNT(*) as total FROM DW_products p {$whereClause}",
        $params
    )['total'];

    $categories = $db->fetchAll("SELECT id, name FROM DW_categories ORDER BY name");
    $brands = $db->fetchAll("SELECT id, name FROM DW_brands ORDER BY name");
    ?>

    <div class="section-header">
        <h2><i class="fas fa-box"></i> Управление товарами</h2>
        <div class="header-actions">
            <a href="?page=products&action=add" class="btn btn-primary">
                <i class="fas fa-plus"></i> Добавить товар
            </a>
        </div>
    </div>

    <div class="filters-card form-card">
        <form method="GET" class="filter-form">
            <input type="hidden" name="page" value="products">

            <div class="filter-row form-row">
                <div class="filter-group form-group" style="flex:2;">
                    <label>Поиск</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($searchFilter) ?>"
                           placeholder="Название или SKU...">
                </div>

                <div class="filter-group form-group">
                    <label>Категория</label>
                    <select name="category">
                        <option value="">Все категории</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $categoryFilter == $cat['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group form-group">
                    <label>Бренд</label>
                    <select name="brand">
                        <option value="">Все бренды</option>
                        <?php foreach ($brands as $brand): ?>
                        <option value="<?= $brand['id'] ?>" <?= $brandFilter == $brand['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($brand['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-actions form-group" style="display:flex;align-items:flex-end;gap:0.5rem;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Фильтровать
                    </button>
                    <a href="?page=products" class="btn btn-outline">
                        Сбросить
                    </a>
                </div>
            </div>
        </form>
    </div>

    <div class="table-card dashboard-section">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th width="50">ID</th>
                        <th width="80">Изображение</th>
                        <th>Название</th>
                        <th>Категория</th>
                        <th>Бренд</th>
                        <th>Цена</th>
                        <th>Остаток</th>
                        <th>Продано</th>
                        <th>Статус</th>
                        <th width="150">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product):
                        $image = $db->fetchOne("SELECT image_url FROM DW_product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1",
                                               [$product['id']]);
                    ?>
                    <tr>
                        <td><?= $product['id'] ?></td>
                        <td>
                            <div class="product-thumb">
                                <img src="<?= htmlspecialchars($image['image_url'] ?? BASE_URL . '/assets/images/no-image.png') ?>"
                                     alt="<?= htmlspecialchars($product['name']) ?>" style="width:60px;height:60px;object-fit:cover;border-radius:4px;">
                            </div>
                        </td>
                        <td>
                            <strong><?= htmlspecialchars($product['name']) ?></strong><br>
                            <small class="text-muted">SKU: <?= htmlspecialchars($product['sku']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($product['category_name']) ?></td>
                        <td><?= htmlspecialchars($product['brand_name']) ?></td>
                        <td>
                            <span class="price"><?= number_format($product['price'], 0, ',', ' ') ?> ₽</span><br>
                            <?php if ($product['old_price']): ?>
                            <small class="old-price" style="text-decoration:line-through;color:#9ca3af;">
                                <?= number_format($product['old_price'], 0, ',', ' ') ?> ₽
                            </small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $stockClass = $product['stock_quantity'] > 10 ? 'high' : ($product['stock_quantity'] > 0 ? 'low' : 'none');
                            $stockLabel = $product['stock_quantity'] . ' шт.';
                            ?>
                            <span class="stock-<?= $stockClass ?>">
                                <?= $stockLabel ?>
                            </span>
                        </td>
                        <td><?= $product['sold_count'] ?></td>
                        <td>
                            <span class="status-badge status-<?= $product['is_active'] ? 'active' : 'inactive' ?>">
                                <?= $product['is_active'] ? 'Активен' : 'Неактивен' ?>
                            </span><br>
                            <?php if ($product['is_featured']): ?>
                            <span class="status-badge status-featured">Рекомендуемый</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <a href="<?= BASE_URL ?>/product/<?= $product['slug'] ?>"
                                   target="_blank" class="btn-action btn-view" title="Просмотреть">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="?page=products&action=edit&id=<?= $product['id'] ?>"
                                   class="btn-action btn-edit" title="Редактировать">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button onclick="deleteProduct(<?= $product['id'] ?>)"
                                        class="btn-action btn-delete" title="Удалить">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total > $limit): ?>
        <div class="pagination">
            <?php
            $totalPages = (int)ceil($total / $limit);
            $startPage = max(1, $pageNum - 2);
            $endPage = min($totalPages, $pageNum + 2);

            $baseUrl = '?page=products';
            if ($categoryFilter) $baseUrl .= '&category=' . urlencode($categoryFilter);
            if ($brandFilter) $baseUrl .= '&brand=' . urlencode($brandFilter);
            if ($searchFilter) $baseUrl .= '&search=' . urlencode($searchFilter);

            if ($pageNum > 1): ?>
            <a href="<?= $baseUrl . '&p=' . ($pageNum - 1) ?>"
               class="page-link">&laquo;</a>
            <?php endif;

            for ($i = $startPage; $i <= $endPage; $i++): ?>
            <a href="<?= $baseUrl . '&p=' . $i ?>"
               class="page-link <?= $i == $pageNum ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor;

            if ($pageNum < $totalPages): ?>
            <a href="<?= $baseUrl . '&p=' . ($pageNum + 1) ?>"
               class="page-link">&raquo;</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <script>
    function deleteProduct(id) {
        if (confirm('Удалить товар? Это действие необратимо.')) {
            fetch('<?= BASE_URL ?>/api/v1/admin/products/' + id, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Ошибка при удалении товара');
                }
            });
        }
    }
    </script>
    <?php
} elseif ($action === 'add' || $action === 'edit') {
    $productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $product = $productId ? $db->fetchOne("SELECT * FROM DW_products WHERE id = ?", [$productId]) : null;
    $notice = null;
    $noticeType = 'success';

    if (!function_exists('ct_unique_product_slug')) {
        function ct_unique_product_slug(Database $db, string $name, int $excludeId = 0): string {
            $baseSlug = generateSlug($name);
            if ($baseSlug === '') {
                $baseSlug = 'product';
            }

            $slug = $baseSlug;
            $counter = 2;
            while (true) {
                $params = [$slug];
                $sql = "SELECT id FROM DW_products WHERE slug = ?";
                if ($excludeId > 0) {
                    $sql .= " AND id <> ?";
                    $params[] = $excludeId;
                }
                $existing = $db->fetchOne($sql . " LIMIT 1", $params);
                if (!$existing) {
                    return $slug;
                }
                $slug = $baseSlug . '-' . $counter;
                $counter++;
            }
        }
    }

    if (!function_exists('ct_product_extract_uploaded_file')) {
        function ct_product_extract_uploaded_file(array $files, $key): ?array {
            if (!isset($files['name']) || !is_array($files['name']) || !array_key_exists($key, $files['name'])) {
                return null;
            }

            return [
                'name' => $files['name'][$key] ?? '',
                'type' => $files['type'][$key] ?? '',
                'tmp_name' => $files['tmp_name'][$key] ?? '',
                'error' => $files['error'][$key] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$key] ?? 0,
            ];
        }
    }

    if (!function_exists('ct_product_store_upload')) {
        function ct_product_store_upload(array $file, string $productName = ''): string {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new Exception('Не удалось загрузить файл изображения.');
            }

            $tmpName = (string)($file['tmp_name'] ?? '');
            if ($tmpName === '' || !is_uploaded_file($tmpName)) {
                throw new Exception('Файл изображения не был получен сервером.');
            }

            $mime = '';
            if (function_exists('mime_content_type')) {
                $mime = (string)mime_content_type($tmpName);
            }

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            if ($mime === '' && !empty($file['type'])) {
                $mime = (string)$file['type'];
            }
            if (!isset($allowed[$mime])) {
                throw new Exception('Поддерживаются только JPG, PNG, WEBP и GIF.');
            }

            $uploadDir = dirname(__DIR__, 2) . '/assets/uploads';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                throw new Exception('Не удалось создать папку для загрузки изображений.');
            }

            $baseName = generateSlug($productName !== '' ? $productName : pathinfo((string)$file['name'], PATHINFO_FILENAME));
            if ($baseName === '') {
                $baseName = 'product';
            }
            $filename = $baseName . '-' . date('YmdHis') . '-' . substr(md5(uniqid('', true)), 0, 8) . '.' . $allowed[$mime];
            $targetPath = $uploadDir . '/' . $filename;

            if (!move_uploaded_file($tmpName, $targetPath)) {
                throw new Exception('Не удалось сохранить изображение на сервере.');
            }

            return BASE_URL . '/assets/uploads/' . $filename;
        }
    }

    if (!function_exists('ct_product_delete_local_image')) {
        function ct_product_delete_local_image(string $imageUrl): void {
            $baseUrl = rtrim((string)BASE_URL, '/');
            $prefix = $baseUrl . '/assets/uploads/';
            if (strpos($imageUrl, $prefix) !== 0) {
                return;
            }
            $filename = basename($imageUrl);
            $path = dirname(__DIR__, 2) . '/assets/uploads/' . $filename;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['name']) && isset($_POST['sku'])) {
        $name = trim((string)($_POST['name'] ?? ''));
        $sku = trim((string)($_POST['sku'] ?? ''));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $brandId = (int)($_POST['brand_id'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);
        $oldPrice = ($_POST['old_price'] ?? '') !== '' ? (float)$_POST['old_price'] : null;
        $stockQuantity = max(0, (int)($_POST['stock_quantity'] ?? 0));
        $shortDescription = trim((string)($_POST['short_description'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $dimensions = trim((string)($_POST['dimensions'] ?? ''));
        $warrantyMonths = ($_POST['warranty_months'] ?? '') !== '' ? max(0, (int)$_POST['warranty_months']) : 24;
        $weightKg = ($_POST['weight_kg'] ?? '') !== '' ? (float)$_POST['weight_kg'] : null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

        $product = array_merge($product ?? [], [
            'name' => $name,
            'sku' => $sku,
            'category_id' => $categoryId,
            'brand_id' => $brandId,
            'price' => $price,
            'old_price' => $oldPrice,
            'stock_quantity' => $stockQuantity,
            'short_description' => $shortDescription,
            'description' => $description,
            'dimensions' => $dimensions,
            'warranty_months' => $warrantyMonths,
            'weight_kg' => $weightKg,
            'is_active' => $isActive,
            'is_featured' => $isFeatured,
        ]);

        if ($name === '' || $sku === '') {
            $noticeType = 'danger';
            $notice = 'Заполни название товара и SKU.';
        } elseif ($categoryId <= 0 || $brandId <= 0) {
            $noticeType = 'danger';
            $notice = 'Выбери категорию и бренд.';
        } elseif ($price < 0) {
            $noticeType = 'danger';
            $notice = 'Цена не может быть отрицательной.';
        } else {
            try {
                $isCreating = $productId <= 0;
                $slug = ct_unique_product_slug($db, $name, $productId);
                $data = [
                    'category_id' => $categoryId,
                    'brand_id' => $brandId,
                    'sku' => $sku,
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $description !== '' ? $description : null,
                    'short_description' => $shortDescription !== '' ? $shortDescription : null,
                    'price' => $price,
                    'old_price' => $oldPrice,
                    'stock_quantity' => $stockQuantity,
                    'is_active' => $isActive,
                    'is_featured' => $isFeatured,
                    'warranty_months' => $warrantyMonths,
                    'weight_kg' => $weightKg,
                    'dimensions' => $dimensions !== '' ? $dimensions : null,
                ];

                if ($productId > 0) {
                    $db->update('DW_products', $data, 'id = ?', [$productId]);
                } else {
                    $productId = $db->insert('DW_products', $data);
                    $action = 'edit';
                }

                $db->query("DELETE FROM DW_product_attribute_values WHERE product_id = ?", [$productId])->close();
                $db->query("DELETE FROM DW_product_attribute_numeric WHERE product_id = ?", [$productId])->close();

                $attributes = isset($_POST['attributes']) && is_array($_POST['attributes']) ? $_POST['attributes'] : [];
                foreach ($attributes as $attrId => $value) {
                    $attrId = (int)$attrId;
                    if ($attrId <= 0 || $value === '' || $value === null) {
                        continue;
                    }

                    $attribute = $db->fetchOne("SELECT type FROM DW_attributes WHERE id = ? LIMIT 1", [$attrId]);
                    if (!$attribute) {
                        continue;
                    }

                    if ($attribute['type'] === 'select') {
                        $db->insert('DW_product_attribute_values', [
                            'product_id' => $productId,
                            'attribute_id' => $attrId,
                            'value_id' => (int)$value,
                        ]);
                    } elseif ($attribute['type'] === 'number' || $attribute['type'] === 'boolean') {
                        $db->insert('DW_product_attribute_numeric', [
                            'product_id' => $productId,
                            'attribute_id' => $attrId,
                            'numeric_value' => (float)$value,
                        ]);
                    }
                }

                if (isset($_POST['delete_images']) && is_array($_POST['delete_images'])) {
                    foreach ($_POST['delete_images'] as $imageIdRaw) {
                        $imageId = (int)$imageIdRaw;
                        if ($imageId <= 0) {
                            continue;
                        }
                        $existingImage = $db->fetchOne("SELECT image_url FROM DW_product_images WHERE id = ? AND product_id = ? LIMIT 1", [$imageId, $productId]);
                        if ($existingImage) {
                            ct_product_delete_local_image((string)$existingImage['image_url']);
                            $db->delete('DW_product_images', 'id = ? AND product_id = ?', [$imageId, $productId]);
                        }
                    }
                }

                if (isset($_POST['image_sort_order']) && is_array($_POST['image_sort_order'])) {
                    foreach ($_POST['image_sort_order'] as $imageIdRaw => $sortRaw) {
                        $imageId = (int)$imageIdRaw;
                        $sortOrder = max(1, (int)$sortRaw);
                        if ($imageId > 0) {
                            $db->update('DW_product_images', ['sort_order' => $sortOrder], 'id = ? AND product_id = ?', [$imageId, $productId]);
                        }
                    }
                }

                if (isset($_FILES['replace_images']) && is_array($_FILES['replace_images']['name'] ?? null)) {
                    foreach (array_keys($_FILES['replace_images']['name']) as $imageIdKey) {
                        $imageId = (int)$imageIdKey;
                        $file = ct_product_extract_uploaded_file($_FILES['replace_images'], $imageIdKey);
                        if ($imageId <= 0 || !$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                            continue;
                        }
                        $currentImage = $db->fetchOne("SELECT image_url FROM DW_product_images WHERE id = ? AND product_id = ? LIMIT 1", [$imageId, $productId]);
                        if (!$currentImage) {
                            continue;
                        }
                        $imageUrl = ct_product_store_upload($file, $name);
                        ct_product_delete_local_image((string)$currentImage['image_url']);
                        $db->update('DW_product_images', [
                            'image_url' => $imageUrl,
                            'alt_text' => $name,
                        ], 'id = ? AND product_id = ?', [$imageId, $productId]);
                    }
                }

                $newMainImageId = isset($_POST['main_image_id']) ? (int)$_POST['main_image_id'] : 0;
                $newImageIds = [];
                if (isset($_FILES['images']) && is_array($_FILES['images']['name'] ?? null)) {
                    foreach (array_keys($_FILES['images']['name']) as $index) {
                        $file = ct_product_extract_uploaded_file($_FILES['images'], $index);
                        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                            continue;
                        }
                        $imageUrl = ct_product_store_upload($file, $name);
                        $sortOrder = isset($_POST['new_image_sort_order'][$index]) ? max(1, (int)$_POST['new_image_sort_order'][$index]) : (count($newImageIds) + 1);
                        $newImageIds[] = $db->insert('DW_product_images', [
                            'product_id' => $productId,
                            'image_url' => $imageUrl,
                            'alt_text' => $name,
                            'sort_order' => $sortOrder,
                            'is_main' => 0,
                        ]);
                    }
                }

                $finalImages = $db->fetchAll("SELECT id, is_main FROM DW_product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC, id ASC", [$productId]);
                if (!empty($finalImages)) {
                    $availableImageIds = array_map(static fn($image) => (int)$image['id'], $finalImages);
                    if ($newMainImageId <= 0 || !in_array($newMainImageId, $availableImageIds, true)) {
                        foreach ($finalImages as $image) {
                            if (!empty($image['is_main']) && in_array((int)$image['id'], $availableImageIds, true)) {
                                $newMainImageId = (int)$image['id'];
                                break;
                            }
                        }
                    }
                    if ($newMainImageId <= 0 && !empty($newImageIds)) {
                        $newMainImageId = (int)$newImageIds[0];
                    }
                    if ($newMainImageId <= 0) {
                        $newMainImageId = (int)$finalImages[0]['id'];
                    }

                    $db->query("UPDATE DW_product_images SET is_main = 0 WHERE product_id = ?", [$productId])->close();
                    $db->query("UPDATE DW_product_images SET is_main = 1 WHERE product_id = ? AND id = ?", [$productId, $newMainImageId])->close();
                }

                $product = $db->fetchOne("SELECT * FROM DW_products WHERE id = ?", [$productId]);
                $noticeType = 'success';
                $notice = $isCreating ? 'Товар добавлен.' : 'Изменения по товару сохранены.';
                $action = 'edit';
            } catch (Exception $e) {
                $noticeType = 'danger';
                $notice = 'Ошибка сохранения товара: ' . $e->getMessage();
            }
        }
    }

    $categories = $db->fetchAll("SELECT id, name, parent_id FROM DW_categories ORDER BY name");
    $brands = $db->fetchAll("SELECT id, name FROM DW_brands ORDER BY name");
    $categoryMap = [];
    foreach ($categories as $catItem) { $categoryMap[(int)$catItem['id']] = $catItem['name']; }
    $brandMap = [];
    foreach ($brands as $brandItem) { $brandMap[(int)$brandItem['id']] = $brandItem['name']; }
    $images = $productId ? $db->fetchAll("SELECT * FROM DW_product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order ASC, id ASC", [$productId]) : [];

    $mainImage = null;
    foreach ($images as $img) {
        if (!empty($img['is_main'])) {
            $mainImage = $img;
            break;
        }
    }
    if (!$mainImage && !empty($images)) {
        $mainImage = $images[0];
    }

    $stats = [
        ['icon' => 'fa-image', 'label' => 'Изображения', 'value' => count($images)],
        ['icon' => 'fa-cube', 'label' => 'Остаток', 'value' => (int)($product['stock_quantity'] ?? 0)],
        ['icon' => 'fa-ruble-sign', 'label' => 'Цена', 'value' => !empty($product['price']) ? number_format((float)$product['price'], 0, ',', ' ') . ' ₽' : 'Не указана'],
    ];

    $productAttrs = [];
    if ($productId) {
        $productAttrs = $db->fetchAll(
            "SELECT a.id, a.name, a.type, pav.value_id, pan.numeric_value
            FROM DW_attributes a
            LEFT JOIN DW_product_attribute_values pav ON a.id = pav.attribute_id AND pav.product_id = ?
            LEFT JOIN DW_product_attribute_numeric pan ON a.id = pan.attribute_id AND pan.product_id = ?
            WHERE a.type IN ('select', 'number', 'boolean')
              AND (pav.product_id IS NOT NULL OR pan.product_id IS NOT NULL)
            ORDER BY a.name",
            [$productId, $productId]
        );
    }
    ?>

    <?php if ($notice): ?>
        <div class="alert alert-<?= $noticeType ?>">
            <i class="fas <?= $noticeType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
            <?= htmlspecialchars($notice) ?>
        </div>
    <?php endif; ?>

    <div class="editor-shell">
        <div class="editor-hero">
            <div class="editor-hero__content">
                <div class="editor-kicker">
                    <span class="editor-kicker__pill"><?= $action === 'add' ? 'Новый товар' : 'Редактор товара' ?></span>
                    <?php if ($productId): ?>
                        <span class="editor-kicker__meta">ID #<?= $productId ?></span>
                    <?php endif; ?>
                </div>
                <h2 class="editor-hero__title">
                    <?= $action === 'add' ? 'Добавление товара' : 'Редактирование товара' ?>
                </h2>
                <p class="editor-hero__text">
                    Заполните основную информацию, характеристики, изображения и сохраните изменения.
                </p>
                <div class="editor-hero__meta-row">
                    <span><i class="fas fa-barcode"></i> SKU: <?= htmlspecialchars($product['sku'] ?? 'будет создан после заполнения') ?></span>
                    <span><i class="fas fa-folder-open"></i> Категория: <?= htmlspecialchars($categoryMap[(int)($product['category_id'] ?? 0)] ?? 'выбери в форме') ?></span>
                    <span><i class="fas fa-star"></i> <?= !empty($product['is_featured']) ? 'Рекомендуемый товар' : 'Обычный товар' ?></span>
                </div>
            </div>
            <div class="editor-hero__preview">
                <div class="editor-preview-card">
                    <div class="editor-preview-card__media">
                        <img src="<?= htmlspecialchars($mainImage['image_url'] ?? BASE_URL . '/assets/images/no-image.png') ?>" alt="Предпросмотр товара">
                    </div>
                    <div class="editor-preview-card__body">
                        <span class="editor-preview-card__brand"><?= htmlspecialchars($brandMap[(int)($product['brand_id'] ?? 0)] ?? ($product['sku'] ?? 'SKU')) ?></span>
                        <strong><?= htmlspecialchars($product['name'] ?? 'Новый товар') ?></strong>
                        <p><?= htmlspecialchars($product['short_description'] ?? 'Краткое описание товара.') ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="editor-stats">
            <?php foreach ($stats as $stat): ?>
                <div class="editor-stat-card">
                    <div class="editor-stat-card__icon"><i class="fas <?= $stat['icon'] ?>"></i></div>
                    <div>
                        <div class="editor-stat-card__label"><?= htmlspecialchars($stat['label']) ?></div>
                        <div class="editor-stat-card__value"><?= htmlspecialchars((string)$stat['value']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <form method="POST" action="?page=products&action=<?= $action ?><?= $productId ? '&id=' . $productId : '' ?>"
              enctype="multipart/form-data" class="product-form product-form--designer">

            <div class="editor-grid">
                <div class="editor-main-column">
                    <section class="editor-card editor-card--glass">
                        <div class="editor-card__head">
                            <div>
                                <h3><i class="fas fa-info-circle"></i> Основная информация</h3>
                                <p>Основные данные товара.</p>
                            </div>
                            <span class="editor-badge">Обязательно</span>
                        </div>

                        <div class="editor-field-grid editor-field-grid--single">
                            <div class="editor-field">
                                <label for="name">Название товара *</label>
                                <input type="text" id="name" name="name" required value="<?= htmlspecialchars($product['name'] ?? '') ?>" placeholder="Например, Видеокарта MSI GeForce RTX 5070">
                            </div>
                        </div>

                        <div class="editor-field-grid editor-field-grid--double">
                            <div class="editor-field">
                                <label for="sku">Артикул / SKU *</label>
                                <input type="text" id="sku" name="sku" required value="<?= htmlspecialchars($product['sku'] ?? '') ?>" placeholder="Например, RTX5070-MSI-12G">
                            </div>
                            <div class="editor-field">
                                <label for="dimensions">Габариты</label>
                                <input type="text" id="dimensions" name="dimensions" value="<?= htmlspecialchars($product['dimensions'] ?? '') ?>" placeholder="Например, 300×120×50 мм">
                            </div>
                        </div>

                        <div class="editor-field-grid editor-field-grid--double">
                            <div class="editor-field">
                                <label for="category_id">Категория *</label>
                                <select id="category_id" name="category_id" required>
                                    <option value="">Выберите категорию</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>" <?= ($product['category_id'] ?? 0) == $cat['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="editor-field">
                                <label for="brand_id">Бренд *</label>
                                <select id="brand_id" name="brand_id" required>
                                    <option value="">Выберите бренд</option>
                                    <?php foreach ($brands as $brand): ?>
                                        <option value="<?= $brand['id'] ?>" <?= ($product['brand_id'] ?? 0) == $brand['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($brand['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="editor-field-grid editor-field-grid--triple">
                            <div class="editor-field">
                                <label for="price">Цена *</label>
                                <input type="number" id="price" name="price" step="0.01" min="0" required value="<?= htmlspecialchars($product['price'] ?? '') ?>" placeholder="0">
                            </div>
                            <div class="editor-field">
                                <label for="old_price">Старая цена</label>
                                <input type="number" id="old_price" name="old_price" step="0.01" min="0" value="<?= htmlspecialchars($product['old_price'] ?? '') ?>" placeholder="0">
                            </div>
                            <div class="editor-field">
                                <label for="stock_quantity">Остаток *</label>
                                <input type="number" id="stock_quantity" name="stock_quantity" min="0" required value="<?= htmlspecialchars($product['stock_quantity'] ?? 0) ?>" placeholder="0">
                            </div>
                        </div>

                        <div class="editor-field-grid editor-field-grid--double">
                            <div class="editor-field">
                                <label for="short_description">Краткое описание</label>
                                <textarea id="short_description" name="short_description" rows="4" placeholder="Короткое описание товара"><?= htmlspecialchars($product['short_description'] ?? '') ?></textarea>
                            </div>
                            <div class="editor-field">
                                <label for="description">Полное описание</label>
                                <textarea id="description" name="description" rows="8" class="rich-text" placeholder="Подробно опиши преимущества, характеристики и особенности товара"><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </section>

                    <section class="editor-card">
                        <div class="editor-card__head">
                            <div>
                                <h3><i class="fas fa-list"></i> Характеристики</h3>
                                <p>Характеристики товара по выбранной категории.</p>
                            </div>
                        </div>

                        <?php if ($productId && !empty($productAttrs)): ?>
                            <div class="editor-attributes-grid">
                                <?php foreach ($productAttrs as $attr):
                                    $attrValues = $db->fetchAll("SELECT id, value FROM DW_attribute_values WHERE attribute_id = ? ORDER BY value", [$attr['id']]);
                                ?>
                                <div class="editor-attribute-box" data-attribute-id="<?= $attr['id'] ?>">
                                    <label><?= htmlspecialchars($attr['name']) ?></label>
                                    <?php if ($attr['type'] === 'select'): ?>
                                        <select name="attributes[<?= $attr['id'] ?>]" class="attribute-select">
                                            <option value="">Не указано</option>
                                            <?php foreach ($attrValues as $value): ?>
                                                <option value="<?= $value['id'] ?>" <?= (string)$attr['value_id'] === (string)$value['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($value['value']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($attr['type'] === 'number'): ?>
                                        <input type="number" name="attributes[<?= $attr['id'] ?>]" value="<?= htmlspecialchars($attr['numeric_value'] ?? '') ?>" step="0.01" class="attribute-number">
                                    <?php elseif ($attr['type'] === 'boolean'): ?>
                                        <select name="attributes[<?= $attr['id'] ?>]" class="attribute-boolean">
                                            <option value="">Не указано</option>
                                            <option value="1" <?= (string)($attr['numeric_value'] ?? '') === '1' ? 'selected' : '' ?>>Да</option>
                                            <option value="0" <?= (string)($attr['numeric_value'] ?? '') === '0' ? 'selected' : '' ?>>Нет</option>
                                        </select>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($productId): ?>
                            <div class="editor-empty-state">
                                <i class="fas fa-sliders-h"></i>
                                <strong>Для этого товара пока нет доступных атрибутов.</strong>
                                <p>Проверь настройки атрибутов и категории, затем открой товар снова.</p>
                            </div>
                        <?php else: ?>
                            <div class="editor-empty-state">
                                <i class="fas fa-save"></i>
                                <strong>Сначала сохрани товар.</strong>
                                <p>После первого сохранения здесь появятся характеристики для редактирования.</p>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <aside class="editor-side-column">
                    <section class="editor-card editor-card--sticky editor-card--gradient">
                        <div class="editor-card__head">
                            <div>
                                <h3><i class="fas fa-cog"></i> Публикация и параметры</h3>
                                <p>Основные параметры публикации товара.</p>
                            </div>
                        </div>

                        <div class="editor-toggle-list">
                            <label class="editor-toggle">
                                <input type="checkbox" name="is_active" value="1" <?= ($product['is_active'] ?? 1) ? 'checked' : '' ?>>
                                <span class="editor-toggle__ui"></span>
                                <span>
                                    <strong>Товар активен</strong>
                                    <small>Товар доступен на витрине магазина.</small>
                                </span>
                            </label>

                            <label class="editor-toggle">
                                <input type="checkbox" name="is_featured" value="1" <?= ($product['is_featured'] ?? 0) ? 'checked' : '' ?>>
                                <span class="editor-toggle__ui"></span>
                                <span>
                                    <strong>Рекомендуемый товар</strong>
                                    <small>Товар будет выводиться в подборках.</small>
                                </span>
                            </label>
                        </div>

                        <div class="editor-field-grid editor-field-grid--double compact-gap">
                            <div class="editor-field">
                                <label for="warranty_months">Гарантия, мес.</label>
                                <input type="number" id="warranty_months" name="warranty_months" min="0" value="<?= htmlspecialchars($product['warranty_months'] ?? 24) ?>">
                            </div>
                            <div class="editor-field">
                                <label for="weight_kg">Вес, кг</label>
                                <input type="number" id="weight_kg" name="weight_kg" step="0.001" min="0" value="<?= htmlspecialchars($product['weight_kg'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="editor-note-box">
                            <i class="fas fa-circle-info"></i>
                            <div>
                                <strong>Подсказка</strong>
                                <p>Рекомендуется выбрать одно основное изображение товара.</p>
                            </div>
                        </div>
                    </section>

                    <section class="editor-card">
                        <div class="editor-card__head">
                            <div>
                                <h3><i class="fas fa-images"></i> Фото товара</h3>
                                <p>Загрузка и управление изображениями товара.</p>
                            </div>
                        </div>

                        <label class="editor-upload-box" for="product_images">
                            <input type="file" id="product_images" name="images[]" accept="image/*" multiple>
                            <span class="editor-upload-box__icon"><i class="fas fa-cloud-arrow-up"></i></span>
                            <strong>Добавить изображения</strong>
                            <small>Можно выбрать несколько файлов сразу. Поддерживаются обычные форматы изображений.</small>
                        </label>
                        <div id="new-image-preview" class="editor-new-files"></div>
                        <div class="editor-note-box" style="margin-top:1rem;">
                            <i class="fas fa-arrow-down-1-9"></i>
                            <div>
                                <strong>Порядок отображения фото</strong>
                                <p>Чем меньше число, тем выше изображение будет в списке.</p>
                            </div>
                        </div>

                        <?php if ($productId && !empty($images)): ?>
                            <div class="editor-image-grid">
                                <?php foreach ($images as $image): ?>
                                    <div class="editor-image-card <?= !empty($image['is_main']) ? 'is-main' : '' ?>">
                                        <div class="editor-image-card__media">
                                            <img src="<?= htmlspecialchars($image['image_url']) ?>" alt="<?= htmlspecialchars($image['alt_text'] ?? '') ?>">
                                        </div>
                                        <div class="editor-image-card__body">
                                            <div class="editor-image-card__title-row">
                                                <strong><?= !empty($image['is_main']) ? 'Главное изображение' : 'Изображение товара' ?></strong>
                                                <span>#<?= (int)$image['id'] ?></span>
                                            </div>
                                            <div class="editor-order-row">
                                                <label>
                                                    <span>Порядок</span>
                                                    <input type="number" name="image_sort_order[<?= $image['id'] ?>]" min="1" step="1" value="<?= max(1, (int)($image['sort_order'] ?? 0) ?: 1) ?>">
                                                </label>
                                                <small>Меньше число — выше в списке</small>
                                            </div>
                                            <label class="editor-option-row">
                                                <input type="radio" name="main_image_id" value="<?= $image['id'] ?>" <?= !empty($image['is_main']) ? 'checked' : '' ?>>
                                                <span>Сделать главным</span>
                                            </label>
                                            <label class="editor-replace-box">
                                                <span><i class="fas fa-rotate"></i> Заменить файл</span>
                                                <input type="file" name="replace_images[<?= $image['id'] ?>]" accept="image/*">
                                            </label>
                                            <label class="editor-option-row editor-option-row--danger">
                                                <input type="checkbox" name="delete_images[]" value="<?= $image['id'] ?>">
                                                <span>Удалить изображение</span>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($productId): ?>
                            <div class="editor-empty-state editor-empty-state--small">
                                <i class="fas fa-image"></i>
                                <strong>У товара пока нет изображений.</strong>
                                <p>Загрузите хотя бы одно изображение товара.</p>
                            </div>
                        <?php else: ?>
                            <div class="editor-empty-state editor-empty-state--small">
                                <i class="fas fa-folder-plus"></i>
                                <strong>Фото можно добавить сразу.</strong>
                                <p>После сохранения изображения появятся в этом блоке.</p>
                            </div>
                        <?php endif; ?>
                    </section>
                </aside>
            </div>

            <div class="editor-actions-bar">
                <div class="editor-actions-bar__summary">
                    <strong><?= $action === 'add' ? 'Новый товар' : 'Редактирование #' . $productId ?></strong>
                    <span>Изменения будут сохранены для товара, характеристик и изображений.</span>
                </div>
                <div class="editor-actions-bar__buttons">
                    <a href="?page=products" class="btn btn-outline btn-lg">Отмена</a>
                    <button type="submit" class="btn btn-primary btn-lg editor-save-btn">
                        <i class="fas fa-save"></i>
                        <?= $action === 'add' ? 'Добавить товар' : 'Сохранить изменения' ?>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <script>
    (function() {
        const imageInput = document.getElementById('product_images');
        const previewContainer = document.getElementById('new-image-preview');
        const existingImagesCount = <?= (int)count($images) ?>;

        if (imageInput && previewContainer) {
            imageInput.addEventListener('change', function() {
                previewContainer.innerHTML = '';
                const files = Array.from(this.files || []);
                if (!files.length) {
                    return;
                }

                files.forEach((file, index) => {
                    const item = document.createElement('div');
                    item.className = 'editor-new-file';

                    const icon = document.createElement('div');
                    icon.className = 'editor-new-file__icon';
                    icon.innerHTML = '<i class="fas fa-file-image"></i>';

                    const meta = document.createElement('div');
                    meta.className = 'editor-new-file__meta';
                    const sizeKb = Math.max(1, Math.round(file.size / 1024));
                    meta.innerHTML = '<strong>' + file.name + '</strong><span>' + sizeKb + ' KB</span>';

                    const orderWrap = document.createElement('div');
                    orderWrap.className = 'editor-new-file__order';

                    const orderLabel = document.createElement('label');
                    orderLabel.setAttribute('for', 'new-image-order-' + index);
                    orderLabel.textContent = 'Порядок';

                    const orderInput = document.createElement('input');
                    orderInput.type = 'number';
                    orderInput.min = '1';
                    orderInput.step = '1';
                    orderInput.id = 'new-image-order-' + index;
                    orderInput.name = 'new_image_sort_order[' + index + ']';
                    orderInput.value = String(existingImagesCount + index + 1);

                    orderWrap.appendChild(orderLabel);
                    orderWrap.appendChild(orderInput);

                    item.appendChild(icon);
                    item.appendChild(meta);
                    item.appendChild(orderWrap);
                    previewContainer.appendChild(item);
                });
            });
        }
    })();
    </script>
    <?php
}
?>
