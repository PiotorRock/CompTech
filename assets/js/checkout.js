(function () {
    function byId(id) {
        return document.getElementById(id);
    }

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

    function initCheckoutMap() {
        var mapNode = byId('delivery-map');
        if (!mapNode || typeof L === 'undefined') {
            return;
        }

        var points = Array.isArray(window.CompTechDeliveryPoints) ? window.CompTechDeliveryPoints : [];
        var state = window.CompTechCheckoutState || {};
        var methodInputs = document.querySelectorAll('input[name="shipping_method"]');
        var pointField = byId('delivery_point_id');
        var latField = byId('shipping_lat');
        var lngField = byId('shipping_lng');
        var addressField = byId('shipping_address');
        var selectedPointCard = byId('selected-point-card');
        var selectedPointName = byId('selected-point-name');
        var selectedPointAddress = byId('selected-point-address');
        var courierFields = document.querySelector('[data-role="courier-fields"]');
        var courierHint = document.querySelector('[data-role="courier-hint"]');
        var pointHint = document.querySelector('[data-role="point-hint"]');
        var mapLegend = byId('delivery-map-legend');
        var emptyState = byId('delivery-map-empty');
        var cards = document.querySelectorAll('.delivery-card');
        var pointMarkers = [];
        var courierMarker = null;
        var selectedPointId = state.selectedPointId ? parseInt(state.selectedPointId, 10) : 0;

        points = points.map(function (point) {
            point.latitude = toNumber(point.latitude);
            point.longitude = toNumber(point.longitude);
            point.id = parseInt(point.id, 10);
            point.point_type = String(point.point_type || '').trim().toLowerCase();
            point.is_active = String(point.is_active);
            return point;
        });

        var defaultCenter = [55.751244, 37.618423];
        var map = L.map(mapNode, {
            scrollWheelZoom: true
        }).setView(defaultCenter, 10);

        if (map.attributionControl) {
            map.attributionControl.setPrefix(false);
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

        function activeMethod() {
            var checked = document.querySelector('input[name="shipping_method"]:checked');
            return checked ? checked.value : 'courier';
        }

        function activePointType() {
            var method = activeMethod();
            if (method === 'pvz' || method === 'pickup') {
                return method;
            }
            return '';
        }

        function getTypeLabel(type) {
            return type === 'pickup' ? 'Самовывоз' : 'ПВЗ';
        }

        function getPointIcon(point, isSelected) {
            return createMarkerIcon(point.point_type, isSelected ? 'delivery-marker--selected' : '');
        }

        function getCourierIcon() {
            return createMarkerIcon('courier');
        }

        function findPoint(id) {
            id = parseInt(id, 10);
            for (var i = 0; i < points.length; i += 1) {
                if (points[i].id === id) {
                    return points[i];
                }
            }
            return null;
        }

        function getFilteredPoints() {
            var type = activePointType();
            return points.filter(function (point) {
                if (!type) {
                    return false;
                }
                return point.point_type === type && String(point.is_active) !== '0' && point.latitude !== null && point.longitude !== null;
            });
        }

        function clearPointMarkers() {
            pointMarkers.forEach(function (entry) {
                map.removeLayer(entry.marker);
            });
            pointMarkers = [];
        }

        function updateLegend(filtered) {
            if (!mapLegend) {
                return;
            }

            if (!filtered.length) {
                mapLegend.innerHTML = '';
                return;
            }

            var label = getTypeLabel(activePointType());
            mapLegend.innerHTML =
                '<span class="legend-chip legend-chip--' + escapeHtml(activePointType()) + '">' + escapeHtml(label) + ': ' + filtered.length + '</span>';
        }

        function refreshSelectedMarker() {
            pointMarkers.forEach(function (entry) {
                entry.marker.setIcon(getPointIcon(entry.point, entry.point.id === selectedPointId));
            });
        }

        function clearCourierMarker(removeLatLng) {
            if (courierMarker) {
                map.removeLayer(courierMarker);
                courierMarker = null;
            }
            if (removeLatLng) {
                latField.value = '';
                lngField.value = '';
            }
        }

        function setSelectedPoint(point) {
            selectedPointId = point ? parseInt(point.id, 10) : 0;
            pointField.value = selectedPointId ? String(selectedPointId) : '';

            if (point) {
                if (selectedPointCard) {
                    selectedPointCard.classList.add('is-selected');
                }
                if (selectedPointName) {
                    selectedPointName.textContent = point.name || 'Точка выдачи';
                }
                if (selectedPointAddress) {
                    var description = point.address || '';
                    if (point.city) {
                        description += (description ? ' • ' : '') + point.city;
                    }
                    selectedPointAddress.textContent = description || 'Адрес не указан';
                }
                if (latField && point.latitude !== null) {
                    latField.value = point.latitude;
                }
                if (lngField && point.longitude !== null) {
                    lngField.value = point.longitude;
                }
            } else {
                if (selectedPointCard) {
                    selectedPointCard.classList.remove('is-selected');
                }
                if (selectedPointName) {
                    selectedPointName.textContent = '—';
                }
                if (selectedPointAddress) {
                    selectedPointAddress.textContent = 'Выбери ПВЗ или точку самовывоза на карте.';
                }
            }

            refreshSelectedMarker();
        }

        function renderMarkers() {
            var method = activeMethod();
            var filtered = getFilteredPoints();
            var selected = selectedPointId ? findPoint(selectedPointId) : null;
            var activeType = activePointType();
            var hasValidSelected = !!(selected && selected.point_type === activeType && selected.is_active !== '0');

            map.closePopup();
            clearPointMarkers();
            updateLegend(filtered);

            if (method === 'courier') {
                if (courierHint) courierHint.style.display = 'block';
                if (pointHint) pointHint.style.display = 'none';
                if (emptyState) emptyState.hidden = true;
                setSelectedPoint(null);
                return;
            }

            clearCourierMarker(false);

            if (courierHint) courierHint.style.display = 'none';
            if (pointHint) pointHint.style.display = 'block';
            if (emptyState) emptyState.hidden = filtered.length > 0;

            if (!hasValidSelected && selectedPointId) {
                setSelectedPoint(null);
            }

            var bounds = [];
            filtered.forEach(function (point) {
                var marker = L.marker([point.latitude, point.longitude], {
                    icon: getPointIcon(point, point.id === selectedPointId)
                }).addTo(map);

                marker.bindPopup(
                    '<div class="delivery-popup">' +
                        '<div class="delivery-popup__type">' + escapeHtml(getTypeLabel(point.point_type)) + '</div>' +
                        '<strong>' + escapeHtml(point.name || 'Точка выдачи') + '</strong><br>' +
                        '<span>' + escapeHtml(point.address || '') + '</span>' +
                        (point.city ? '<br><span>' + escapeHtml(point.city) + '</span>' : '') +
                        '<br><button type="button" class="map-select-point" data-point-id="' + point.id + '">Выбрать</button>' +
                    '</div>'
                );

                marker.on('popupopen', function () {
                    setTimeout(function () {
                        var button = document.querySelector('.map-select-point[data-point-id="' + point.id + '"]');
                        if (button) {
                            button.onclick = function () {
                                setSelectedPoint(point);
                                map.closePopup();
                            };
                        }
                    }, 30);
                });

                marker.on('click', function () {
                    setSelectedPoint(point);
                });

                pointMarkers.push({
                    marker: marker,
                    point: point
                });
                bounds.push([point.latitude, point.longitude]);
            });

            if (hasValidSelected) {
                setSelectedPoint(selected);
            }

            if (bounds.length) {
                if (hasValidSelected && selected && selected.latitude !== null && selected.longitude !== null) {
                    map.setView([selected.latitude, selected.longitude], 14);
                } else {
                    map.fitBounds(bounds, {padding: [32, 32], maxZoom: 13});
                }
            }
        }

        function setMethodVisual() {
            var method = activeMethod();

            cards.forEach(function (card) {
                var input = card.querySelector('input[type="radio"]');
                if (!input) return;
                card.classList.toggle('is-active', input.value === method);
            });

            if (courierFields) {
                courierFields.style.display = method === 'courier' ? 'flex' : 'none';
            }

            if (method === 'courier') {
                pointField.value = '';
                if (emptyState) emptyState.hidden = true;
            } else if (selectedPointId) {
                var selected = findPoint(selectedPointId);
                if (!selected || selected.point_type !== activePointType() || selected.is_active === '0') {
                    setSelectedPoint(null);
                }
            }

            renderMarkers();

            setTimeout(function () {
                map.invalidateSize();
            }, 0);
        }

        methodInputs.forEach(function (input) {
            input.addEventListener('change', setMethodVisual);
        });

        map.on('click', function (event) {
            if (activeMethod() !== 'courier') {
                return;
            }

            if (!courierMarker) {
                courierMarker = L.marker(event.latlng, {
                    draggable: true,
                    icon: getCourierIcon()
                }).addTo(map);

                courierMarker.on('dragend', function (dragEvent) {
                    var latlng = dragEvent.target.getLatLng();
                    latField.value = latlng.lat.toFixed(6);
                    lngField.value = latlng.lng.toFixed(6);
                });
            } else {
                courierMarker.setLatLng(event.latlng);
            }

            latField.value = event.latlng.lat.toFixed(6);
            lngField.value = event.latlng.lng.toFixed(6);

            if (addressField && !addressField.value.trim()) {
                addressField.value = 'Точка на карте: ' + event.latlng.lat.toFixed(6) + ', ' + event.latlng.lng.toFixed(6);
            }
        });

        if (state.lat && state.lng) {
            var initialLatLng = [toNumber(state.lat), toNumber(state.lng)];
            if (initialLatLng[0] !== null && initialLatLng[1] !== null) {
                map.setView(initialLatLng, 13);
                if (state.method === 'courier') {
                    courierMarker = L.marker(initialLatLng, {
                        draggable: true,
                        icon: getCourierIcon()
                    }).addTo(map);

                    courierMarker.on('dragend', function (dragEvent) {
                        var latlng = dragEvent.target.getLatLng();
                        latField.value = latlng.lat.toFixed(6);
                        lngField.value = latlng.lng.toFixed(6);
                    });
                }
            }
        }

        if (selectedPointId) {
            var currentPoint = findPoint(selectedPointId);
            if (currentPoint && currentPoint.latitude !== null && currentPoint.longitude !== null) {
                map.setView([currentPoint.latitude, currentPoint.longitude], 13);
                setSelectedPoint(currentPoint);
            }
        }

        setMethodVisual();
        setTimeout(function () {
            map.invalidateSize();
        }, 150);
    }

    document.addEventListener('DOMContentLoaded', initCheckoutMap);
})();
