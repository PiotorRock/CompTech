<?php
$pointTypes = getDeliveryPointTypes();
$adminMessage = '';
$adminMessageType = 'success';
$editPointId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$hasDeliveryTable = dbTableExists($db, 'DW_delivery_points');

if (!$hasDeliveryTable) {
    echo '<div class="alert alert-danger"><i class="fas fa-database"></i> Сначала импортируй SQL-патч для таблицы DW_delivery_points, затем эта страница начнёт работать.</div>';
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = isset($_POST['delivery_point_action']) ? $_POST['delivery_point_action'] : '';
    if ($mode === 'save') {
        $payload = array(
            'point_type' => isset($_POST['point_type']) ? trim($_POST['point_type']) : 'pvz',
            'name' => isset($_POST['name']) ? trim($_POST['name']) : '',
            'address' => isset($_POST['address']) ? trim($_POST['address']) : '',
            'city' => isset($_POST['city']) ? trim($_POST['city']) : '',
            'description' => isset($_POST['description']) ? trim($_POST['description']) : '',
            'latitude' => isset($_POST['latitude']) && $_POST['latitude'] !== '' ? (float)$_POST['latitude'] : null,
            'longitude' => isset($_POST['longitude']) && $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null,
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'sort_order' => isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0
        );

        if (!isset($pointTypes[$payload['point_type']])) {
            $adminMessage = 'Выбран неизвестный тип точки.';
            $adminMessageType = 'danger';
        } elseif ($payload['name'] === '' || $payload['address'] === '' || $payload['latitude'] === null || $payload['longitude'] === null) {
            $adminMessage = 'Заполни название, адрес и координаты точки.';
            $adminMessageType = 'danger';
        } else {
            $pointId = isset($_POST['point_id']) ? (int)$_POST['point_id'] : 0;
            if ($pointId > 0) {
                $db->update('DW_delivery_points', $payload, 'id = ?', array($pointId));
                $adminMessage = 'Точка выдачи обновлена.';
            } else {
                $db->insert('DW_delivery_points', $payload);
                $adminMessage = 'Точка выдачи добавлена.';
            }
        }
    }
}

if (isset($_GET['delete']) && (int)$_GET['delete'] > 0) {
    $db->delete('DW_delivery_points', 'id = ?', array((int)$_GET['delete']));
    echo '<script>window.location.href = "?page=delivery-points&success=1";</script>';
    return;
}

$editPoint = $editPointId > 0 ? $db->fetchOne("SELECT * FROM DW_delivery_points WHERE id = ?", array($editPointId)) : null;
if (!$editPoint) {
    $editPoint = array(
        'id' => 0,
        'point_type' => 'pvz',
        'name' => '',
        'address' => '',
        'city' => '',
        'description' => '',
        'latitude' => '',
        'longitude' => '',
        'is_active' => 1,
        'sort_order' => 100
    );
}

$allPoints = getAllDeliveryPoints($db);
$pointsJson = json_encode($allPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$pointStats = array(
    'pvz' => 0,
    'pickup' => 0,
    'active' => 0,
    'inactive' => 0
);

foreach ($allPoints as $point) {
    if (isset($pointStats[$point['point_type']])) {
        $pointStats[$point['point_type']] += 1;
    }
    if (!empty($point['is_active'])) {
        $pointStats['active'] += 1;
    } else {
        $pointStats['inactive'] += 1;
    }
}
?>

<?php if ($adminMessage !== ''): ?>
    <div class="alert alert-<?= $adminMessageType === 'danger' ? 'danger' : 'success' ?>">
        <i class="fas fa-<?= $adminMessageType === 'danger' ? 'exclamation-circle' : 'check-circle' ?>"></i>
        <?= htmlspecialchars($adminMessage) ?>
    </div>
<?php endif; ?>

<div class="section-header">
    <h2><i class="fas fa-map-marked-alt"></i> Точки выдачи и самовывоза</h2>
    <div class="header-actions">
        <a href="?page=delivery-points" class="btn btn-outline"><i class="fas fa-plus"></i> Новая точка</a>
    </div>
</div>

<div class="delivery-points-summary">
    <div class="delivery-points-summary__item">
        <span class="delivery-points-summary__label">ПВЗ</span>
        <strong><?= (int)$pointStats['pvz'] ?></strong>
    </div>
    <div class="delivery-points-summary__item">
        <span class="delivery-points-summary__label">Самовывоз</span>
        <strong><?= (int)$pointStats['pickup'] ?></strong>
    </div>
    <div class="delivery-points-summary__item">
        <span class="delivery-points-summary__label">Активные точки</span>
        <strong><?= (int)$pointStats['active'] ?></strong>
    </div>
    <div class="delivery-points-summary__item">
        <span class="delivery-points-summary__label">Скрытые точки</span>
        <strong><?= (int)$pointStats['inactive'] ?></strong>
    </div>
</div>

<div class="delivery-admin-grid">
    <section class="form-card delivery-editor-card">
        <h3><i class="fas fa-location-dot"></i> <?= !empty($editPoint['id']) ? 'Редактирование точки' : 'Добавление точки' ?></h3>
        <div class="delivery-admin-helper">
            <div class="delivery-admin-helper__item"><span class="legend-chip legend-chip--pvz">ПВЗ</span> Такие точки увидит клиент только при выборе получения в ПВЗ.</div>
            <div class="delivery-admin-helper__item"><span class="legend-chip legend-chip--pickup">Самовывоз</span> Такие точки появятся только при выборе самовывоза.</div>
        </div>
        <form method="post">
            <input type="hidden" name="delivery_point_action" value="save">
            <input type="hidden" name="point_id" value="<?= (int)$editPoint['id'] ?>">
            <div class="form-row">
                <div class="form-col">
                    <div class="form-group">
                        <label for="point_type">Тип точки</label>
                        <select id="point_type" name="point_type">
                            <?php foreach ($pointTypes as $key => $label): ?>
                                <option value="<?= htmlspecialchars($key) ?>" <?= $editPoint['point_type'] === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-col">
                    <div class="form-group">
                        <label for="sort_order">Порядок</label>
                        <input type="number" id="sort_order" name="sort_order" value="<?= htmlspecialchars((string)$editPoint['sort_order']) ?>">
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="name">Название точки</label>
                <input type="text" id="name" name="name" value="<?= htmlspecialchars($editPoint['name']) ?>" required>
            </div>

            <div class="form-group">
                <label for="address">Адрес</label>
                <textarea id="address" name="address" rows="3" required><?= htmlspecialchars($editPoint['address']) ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="form-group">
                        <label for="city">Город</label>
                        <input type="text" id="city" name="city" value="<?= htmlspecialchars($editPoint['city']) ?>">
                    </div>
                </div>
                <div class="form-col">
                    <div class="form-group checkbox-group" style="padding-top:2rem;">
                        <label><input type="checkbox" name="is_active" <?= !empty($editPoint['is_active']) ? 'checked' : '' ?>> Активна и видна в checkout</label>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="description">Комментарий</label>
                <textarea id="description" name="description" rows="3"><?= htmlspecialchars($editPoint['description']) ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="form-group">
                        <label for="latitude">Широта</label>
                        <input type="text" id="latitude" name="latitude" value="<?= htmlspecialchars((string)$editPoint['latitude']) ?>" required>
                    </div>
                </div>
                <div class="form-col">
                    <div class="form-group">
                        <label for="longitude">Долгота</label>
                        <input type="text" id="longitude" name="longitude" value="<?= htmlspecialchars((string)$editPoint['longitude']) ?>" required>
                    </div>
                </div>
            </div>

            <div class="delivery-admin-map-card">
                <div id="admin-delivery-map" class="admin-delivery-map"></div>
                <div class="delivery-admin-map-toolbar">
                    <div class="delivery-admin-map-note">
                        Кликни по карте, чтобы поставить точку. Маркер можно перетаскивать. Цвета на карте разделяют ПВЗ и самовывоз.
                    </div>
                    <div class="delivery-admin-map-filter">
                        <label for="map_point_filter">Показать на карте</label>
                        <select id="map_point_filter">
                            <option value="all">Все точки</option>
                            <option value="pvz">Только ПВЗ</option>
                            <option value="pickup">Только самовывоз</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить точку</button>
                <?php if (!empty($editPoint['id'])): ?>
                    <a href="?page=delivery-points" class="btn btn-outline">Отменить редактирование</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="dashboard-section delivery-list-card">
        <div class="section-header" style="margin-bottom:1rem; padding-bottom:0.75rem;">
            <h2><i class="fas fa-list"></i> Список точек</h2>
        </div>
        <div class="delivery-point-list">
            <?php if (empty($allPoints)): ?>
                <div class="empty-inline-state">Точек пока нет. Добавь первую.</div>
            <?php else: ?>
                <?php foreach ($allPoints as $point): ?>
                    <article class="delivery-point-item" data-point-id="<?= (int)$point['id'] ?>" data-point-type="<?= htmlspecialchars($point['point_type']) ?>" data-point-lat="<?= htmlspecialchars((string)$point['latitude']) ?>" data-point-lng="<?= htmlspecialchars((string)$point['longitude']) ?>">
                        <div class="delivery-point-item__top">
                            <span class="status-badge <?= $point['point_type'] === 'pvz' ? 'status-processing' : 'status-featured' ?>"><?= htmlspecialchars($pointTypes[$point['point_type']] ?? $point['point_type']) ?></span>
                            <span class="status-badge <?= !empty($point['is_active']) ? 'status-active' : 'status-inactive' ?>"><?= !empty($point['is_active']) ? 'Активна' : 'Скрыта' ?></span>
                        </div>
                        <h4><?= htmlspecialchars($point['name']) ?></h4>
                        <p><?= nl2br(htmlspecialchars($point['address'])) ?></p>
                        <div class="delivery-point-item__meta">
                            <span><i class="fas fa-city"></i> <?= htmlspecialchars($point['city'] ?: 'Без города') ?></span>
                            <span><i class="fas fa-arrows-up-down-left-right"></i> <?= htmlspecialchars((string)$point['sort_order']) ?></span>
                        </div>
                        <div class="action-buttons" style="margin-top:1rem;">
                            <a class="btn btn-outline btn-small" href="?page=delivery-points&id=<?= (int)$point['id'] ?>"><i class="fas fa-edit"></i> Редактировать</a>
                            <a class="btn btn-danger btn-small" href="?page=delivery-points&delete=<?= (int)$point['id'] ?>" onclick="return confirm('Удалить точку?')"><i class="fas fa-trash"></i> Удалить</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<script>
(function () {
    function initAdminDeliveryMap() {
        var mapNode = document.getElementById('admin-delivery-map');
        if (!mapNode || typeof L === 'undefined') {
            return;
        }

    var points = <?= $pointsJson ? $pointsJson : '[]' ?>;
    var latInput = document.getElementById('latitude');
    var lngInput = document.getElementById('longitude');
    var typeInput = document.getElementById('point_type');
    var filterInput = document.getElementById('map_point_filter');
    var listItems = document.querySelectorAll('.delivery-point-item');
    var initialLat = parseFloat(latInput.value || '55.751244');
    var initialLng = parseFloat(lngInput.value || '37.618423');
    var map = L.map(mapNode).setView([initialLat, initialLng], 11);
    if (map.attributionControl) {
        map.attributionControl.setPrefix(false);
    }
    var existingMarkers = [];
    var draftMarker = null;

    function toNumber(value) {
        var parsed = parseFloat(value);
        return isNaN(parsed) ? null : parsed;
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function createMarkerIcon(type, extraClass) {
        var iconClass = 'delivery-marker delivery-marker--' + (type || 'pvz');
        if (extraClass) {
            iconClass += ' ' + extraClass;
        }

        return L.divIcon({
            className: 'delivery-marker-wrap',
            html: '<span class="' + iconClass + '"></span>',
            iconSize: [24, 24],
            iconAnchor: [12, 24],
            popupAnchor: [0, -20]
        });
    }

    function renderExistingPoints() {
        var filter = filterInput ? filterInput.value : 'all';

        existingMarkers.forEach(function (marker) {
            map.removeLayer(marker);
        });
        existingMarkers = [];

        points.forEach(function (point) {
            point.latitude = toNumber(point.latitude);
            point.longitude = toNumber(point.longitude);

            if (point.latitude === null || point.longitude === null) {
                return;
            }
            if (filter !== 'all' && point.point_type !== filter) {
                return;
            }

            var marker = L.marker([point.latitude, point.longitude], {
                icon: createMarkerIcon(point.point_type)
            }).addTo(map);

            marker.bindPopup(
                '<div class="delivery-popup">' +
                    '<div class="delivery-popup__type">' + escapeHtml(point.point_type === 'pickup' ? 'Самовывоз' : 'ПВЗ') + '</div>' +
                    '<strong>' + escapeHtml(point.name || 'Точка выдачи') + '</strong><br>' +
                    '<span>' + escapeHtml(point.address || '') + '</span>' +
                '</div>'
            );

            existingMarkers.push(marker);
        });
    }

    function syncInputs(latlng) {
        latInput.value = latlng.lat.toFixed(6);
        lngInput.value = latlng.lng.toFixed(6);
    }

    function ensureDraftMarker(latlng) {
        if (!draftMarker) {
            draftMarker = L.marker(latlng, {
                draggable: true,
                icon: createMarkerIcon(typeInput ? typeInput.value : 'pvz', 'delivery-marker--draft')
            }).addTo(map);

            draftMarker.on('dragend', function (e) {
                syncInputs(e.target.getLatLng());
            });
        } else {
            draftMarker.setLatLng(latlng);
        }

        draftMarker.setIcon(createMarkerIcon(typeInput ? typeInput.value : 'pvz', 'delivery-marker--draft'));
    }

    if (typeof L.maplibreGL === 'function') {
        L.maplibreGL({
            style: 'https://tiles.openfreemap.org/styles/liberty'
        }).addTo(map);
    } else {
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
    }

    renderExistingPoints();
    ensureDraftMarker([initialLat, initialLng]);

    if (filterInput) {
        filterInput.addEventListener('change', renderExistingPoints);
    }

    if (typeInput) {
        typeInput.addEventListener('change', function () {
            if (draftMarker) {
                draftMarker.setIcon(createMarkerIcon(typeInput.value, 'delivery-marker--draft'));
            }
        });
    }

    map.on('click', function (e) {
        ensureDraftMarker(e.latlng);
        syncInputs(e.latlng);
    });

    listItems.forEach(function (item) {
        item.addEventListener('click', function (event) {
            if (event.target.closest('a, button')) {
                return;
            }

            var lat = toNumber(item.getAttribute('data-point-lat'));
            var lng = toNumber(item.getAttribute('data-point-lng'));
            if (lat === null || lng === null) {
                return;
            }

            map.setView([lat, lng], 14);
        });
    });

        setTimeout(function () {
            map.invalidateSize();
        }, 150);

        window.addEventListener('resize', function () {
            map.invalidateSize();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAdminDeliveryMap);
    } else {
        initAdminDeliveryMap();
    }
})();
</script>
