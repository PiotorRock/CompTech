<aside class="filter-panel">
    <div class="filter-panel__head">
        <div>
            <h2>Фильтры каталога</h2>
            <p>Быстрый поиск по названию, цене и сортировке.</p>
        </div>
    </div>

    <form id="catalog-filters-form" class="catalog-filters-form">
        <div class="filter-grid">
            <label class="field">
                <span>Поиск</span>
                <input type="search" name="search" value="<?= htmlspecialchars($searchTerm ?? '') ?>" placeholder="Например, RTX 5070 или Ryzen">
            </label>

            <label class="field">
                <span>Цена от</span>
                <input type="number" min="0" step="1000" name="min_price" value="<?= htmlspecialchars((string)($initialMinPrice ?? '')) ?>" placeholder="0">
            </label>

            <label class="field">
                <span>Цена до</span>
                <input type="number" min="0" step="1000" name="max_price" value="<?= htmlspecialchars((string)($initialMaxPrice ?? '')) ?>" placeholder="1000000">
            </label>

            <label class="field">
                <span>Сортировка</span>
                <select name="sort">
                    <option value="newest" <?= ($initialSort ?? 'newest') === 'newest' ? 'selected' : '' ?>>Сначала новые</option>
                    <option value="price_asc" <?= ($initialSort ?? '') === 'price_asc' ? 'selected' : '' ?>>Сначала дешевле</option>
                    <option value="price_desc" <?= ($initialSort ?? '') === 'price_desc' ? 'selected' : '' ?>>Сначала дороже</option>
                    <option value="name_asc" <?= ($initialSort ?? '') === 'name_asc' ? 'selected' : '' ?>>По названию</option>
                </select>
            </label>
        </div>

        <div class="filter-actions-row">
            <button type="submit" class="btn btn-primary">Применить</button>
            <a class="btn btn-ghost" href="<?= $currentCategory ? BASE_URL . '/catalog/' . $currentCategory['slug'] : BASE_URL . '/catalog.php' ?>">Сбросить</a>
        </div>
    </form>
</aside>
