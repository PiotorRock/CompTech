<?php

if (!function_exists('ct_builder_normalize_component_type')) {
    function ct_builder_normalize_component_type($type) {
        $type = trim((string)$type);
        if ($type === 'cooling') {
            return 'cooler';
        }
        return $type;
    }
}

if (!function_exists('ct_builder_get_text_attribute')) {
    function ct_builder_get_text_attribute($db, $productId, $slug) {
        $row = $db->fetchOne(
            "SELECT av.value
             FROM DW_product_attribute_values pav
             JOIN DW_attribute_values av ON pav.value_id = av.id
             JOIN DW_attributes a ON av.attribute_id = a.id
             WHERE pav.product_id = ? AND a.slug = ?
             ORDER BY av.sort_order ASC, av.value ASC
             LIMIT 1",
            array((int)$productId, (string)$slug)
        );

        return $row && isset($row['value']) ? trim((string)$row['value']) : null;
    }
}

if (!function_exists('ct_builder_get_numeric_attribute')) {
    function ct_builder_get_numeric_attribute($db, $productId, $slug) {
        $row = $db->fetchOne(
            "SELECT pan.numeric_value
             FROM DW_product_attribute_numeric pan
             JOIN DW_attributes a ON pan.attribute_id = a.id
             WHERE pan.product_id = ? AND a.slug = ?
             LIMIT 1",
            array((int)$productId, (string)$slug)
        );

        return $row && isset($row['numeric_value']) ? (float)$row['numeric_value'] : null;
    }
}

if (!function_exists('ct_builder_load_product')) {
    function ct_builder_load_product($db, $productId) {
        $product = $db->fetchOne(
            "SELECT p.id, p.name, p.slug, p.price, p.short_description, p.stock_quantity,
                    b.name AS brand_name,
                    (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image
             FROM DW_products p
             JOIN DW_brands b ON p.brand_id = b.id
             WHERE p.id = ? AND p.is_active = 1
             LIMIT 1",
            array((int)$productId)
        );

        if (!$product) {
            return null;
        }

        $product['id'] = (int)$product['id'];
        $product['price'] = (float)$product['price'];
        $product['type_socket'] = ct_builder_get_text_attribute($db, $product['id'], 'socket');
        $product['type_ram'] = ct_builder_get_text_attribute($db, $product['id'], 'ram_type');
        $product['tdp'] = ct_builder_get_numeric_attribute($db, $product['id'], 'tdp');
        $product['psu_wattage'] = ct_builder_get_numeric_attribute($db, $product['id'], 'psu_wattage');

        return $product;
    }
}

if (!function_exists('ct_builder_collect_components')) {
    function ct_builder_collect_components($db, $components) {
        $collected = array();

        foreach ((array)$components as $type => $productId) {
            $normalizedType = ct_builder_normalize_component_type($type);
            $productId = (int)$productId;
            if ($productId <= 0) {
                continue;
            }

            $product = ct_builder_load_product($db, $productId);
            if ($product) {
                $collected[$normalizedType] = $product;
            }
        }

        return $collected;
    }
}

if (!function_exists('ct_builder_validate_component_map')) {
    function ct_builder_validate_component_map($components) {
        $errors = array();
        $warnings = array();
        $totalPower = 0.0;

        if (isset($components['cpu']) && $components['cpu']['tdp'] !== null) {
            $totalPower += (float)$components['cpu']['tdp'];
        }

        if (isset($components['gpu']) && $components['gpu']['tdp'] !== null) {
            $totalPower += (float)$components['gpu']['tdp'];
        }

        if (isset($components['cpu']) && isset($components['motherboard'])) {
            $cpuSocket = isset($components['cpu']['type_socket']) ? trim((string)$components['cpu']['type_socket']) : '';
            $mbSocket = isset($components['motherboard']['type_socket']) ? trim((string)$components['motherboard']['type_socket']) : '';
            if ($cpuSocket !== '' && $mbSocket !== '' && strcasecmp($cpuSocket, $mbSocket) !== 0) {
                $errors[] = 'Сокет процессора (' . $cpuSocket . ') не совместим с материнской платой (' . $mbSocket . ').';
            }
        }

        if (isset($components['ram']) && isset($components['motherboard'])) {
            $ramType = isset($components['ram']['type_ram']) ? trim((string)$components['ram']['type_ram']) : '';
            $mbRamType = isset($components['motherboard']['type_ram']) ? trim((string)$components['motherboard']['type_ram']) : '';
            if ($ramType !== '' && $mbRamType !== '' && strcasecmp($ramType, $mbRamType) !== 0) {
                $errors[] = 'Тип памяти (' . $ramType . ') не поддерживается материнской платой (' . $mbRamType . ').';
            }
        }

        if (isset($components['cooler']) && isset($components['cpu'])) {
            $coolerSocket = isset($components['cooler']['type_socket']) ? trim((string)$components['cooler']['type_socket']) : '';
            $cpuSocket = isset($components['cpu']['type_socket']) ? trim((string)$components['cpu']['type_socket']) : '';
            if ($coolerSocket !== '' && $cpuSocket !== '' && stripos($coolerSocket, $cpuSocket) === false) {
                $warnings[] = 'Проверь совместимость охлаждения с сокетом ' . $cpuSocket . ': в характеристиках кулера не найдено явное совпадение.';
            }

            $coolerTdp = isset($components['cooler']['tdp']) ? (float)$components['cooler']['tdp'] : null;
            $cpuTdp = isset($components['cpu']['tdp']) ? (float)$components['cpu']['tdp'] : null;
            if ($coolerTdp !== null && $cpuTdp !== null && $coolerTdp < $cpuTdp) {
                $warnings[] = 'Паспортный TDP охлаждения (' . (int)$coolerTdp . 'W) ниже TDP процессора (' . (int)$cpuTdp . 'W).';
            }
        }

        if (isset($components['psu'])) {
            $psuWattage = isset($components['psu']['psu_wattage']) ? (float)$components['psu']['psu_wattage'] : null;
            if ($psuWattage !== null) {
                $recommendedPower = (float)ceil($totalPower * 1.35);
                if ($recommendedPower > 0 && $psuWattage < $recommendedPower) {
                    $warnings[] = 'Мощность БП (' . (int)$psuWattage . 'W) может быть недостаточной. Желательно от ' . (int)$recommendedPower . 'W.';
                }
            }
        }

        return array(
            'compatible' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'total_power' => (int)round($totalPower),
            'components' => array_keys($components)
        );
    }
}

if ($resource === 'pc-builder' && $action === 'validate') {
    requireAuth();

    $components = isset($input['components']) ? $input['components'] : array();
    $componentData = ct_builder_collect_components($db, $components);
    echo json_encode(ct_builder_validate_component_map($componentData));
    exit;
}

if ($resource === 'pc-builder' && $action === 'save') {
    requireAuth();

    try {
        $components = isset($input['components']) ? (array)$input['components'] : array();
        if (empty($components)) {
            http_response_code(422);
            echo json_encode(array('error' => 'Выберите хотя бы один компонент для сохранения сборки.'));
            exit;
        }

        $name = trim(isset($input['name']) ? (string)$input['name'] : '');
        if ($name === '') {
            $name = 'Моя сборка';
        }
        if (function_exists('mb_substr')) {
            $name = mb_substr($name, 0, 255, 'UTF-8');
        } else {
            $name = substr($name, 0, 255);
        }

        $componentData = ct_builder_collect_components($db, $components);
        if (empty($componentData)) {
            http_response_code(422);
            echo json_encode(array('error' => 'Не удалось найти выбранные товары.'));
            exit;
        }

        $validation = ct_builder_validate_component_map($componentData);
        $totalPrice = 0.0;
        foreach ($componentData as $product) {
            $totalPrice += (float)$product['price'];
        }

        $compatibilityStatus = 'compatible';
        if (!empty($validation['errors'])) {
            $compatibilityStatus = 'incompatible';
        } elseif (!empty($validation['warnings'])) {
            $compatibilityStatus = 'warning';
        }

        $notes = array();
        if (!empty($validation['errors'])) {
            $notes = array_merge($notes, $validation['errors']);
        }
        if (!empty($validation['warnings'])) {
            $notes = array_merge($notes, $validation['warnings']);
        }
        $compatibilityNotes = !empty($notes) ? implode("\n", $notes) : null;

        $buildId = isset($input['build_id']) ? (int)$input['build_id'] : 0;
        if ($buildId > 0) {
            $existingBuild = $db->fetchOne(
                'SELECT id FROM DW_pc_builds WHERE id = ? AND user_id = ? LIMIT 1',
                array($buildId, (int)$_SESSION['user_id'])
            );
            if (!$existingBuild) {
                http_response_code(403);
                echo json_encode(array('error' => 'Эта сборка недоступна для редактирования.'));
                exit;
            }

            $db->update('DW_pc_builds', array(
                'name' => $name,
                'total_price' => $totalPrice,
                'compatibility_status' => $compatibilityStatus,
                'compatibility_notes' => $compatibilityNotes
            ), 'id = ? AND user_id = ?', array($buildId, (int)$_SESSION['user_id']));

            $db->delete('DW_pc_build_items', 'pc_build_id = ?', array($buildId));
        } else {
            $buildId = $db->insert('DW_pc_builds', array(
                'user_id' => (int)$_SESSION['user_id'],
                'name' => $name,
                'total_price' => $totalPrice,
                'compatibility_status' => $compatibilityStatus,
                'compatibility_notes' => $compatibilityNotes
            ));
        }

        foreach ($componentData as $type => $product) {
            $db->insert('DW_pc_build_items', array(
                'pc_build_id' => $buildId,
                'product_id' => (int)$product['id'],
                'component_type' => ct_builder_normalize_component_type($type),
                'slot_index' => 0
            ));
        }

        echo json_encode(array(
            'success' => true,
            'build' => array(
                'id' => $buildId,
                'name' => $name,
                'total_price' => $totalPrice,
                'compatibility_status' => $compatibilityStatus,
                'compatibility_notes' => $compatibilityNotes,
                'updated_at' => date('Y-m-d H:i:s')
            ),
            'validation' => $validation
        ));
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        error_log('CompTech builder save error: ' . $e->getMessage());
        echo json_encode(array('error' => 'Не удалось сохранить сборку.'));
        exit;
    }
}

if ($resource === 'pc-builder' && $action === 'get') {
    requireAuth();

    try {
        $buildId = isset($_GET['build_id']) ? (int)$_GET['build_id'] : 0;
        if ($buildId <= 0) {
            http_response_code(422);
            echo json_encode(array('error' => 'Не указана сборка.'));
            exit;
        }

        $build = $db->fetchOne(
            'SELECT * FROM DW_pc_builds WHERE id = ? AND user_id = ? LIMIT 1',
            array($buildId, (int)$_SESSION['user_id'])
        );

        if (!$build) {
            http_response_code(404);
            echo json_encode(array('error' => 'Сборка не найдена.'));
            exit;
        }

        $items = $db->fetchAll(
            "SELECT bi.component_type,
                    p.id, p.name, p.slug, p.price, p.short_description,
                    b.name AS brand_name,
                    (SELECT image_url FROM DW_product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order ASC, id ASC LIMIT 1) AS image
             FROM DW_pc_build_items bi
             JOIN DW_products p ON p.id = bi.product_id
             JOIN DW_brands b ON b.id = p.brand_id
             WHERE bi.pc_build_id = ?
             ORDER BY bi.slot_index ASC, bi.id ASC",
            array($buildId)
        );

        $components = array();
        foreach ($items as $item) {
            $type = ct_builder_normalize_component_type($item['component_type']);
            $item['id'] = (int)$item['id'];
            $item['price'] = (float)$item['price'];
            $item['tdp'] = ct_builder_get_numeric_attribute($db, $item['id'], 'tdp');
            $item['psu_wattage'] = ct_builder_get_numeric_attribute($db, $item['id'], 'psu_wattage');
            $item['type_socket'] = ct_builder_get_text_attribute($db, $item['id'], 'socket');
            $item['type_ram'] = ct_builder_get_text_attribute($db, $item['id'], 'ram_type');
            $components[$type] = $item;
        }

        echo json_encode(array(
            'success' => true,
            'build' => array(
                'id' => (int)$build['id'],
                'name' => $build['name'],
                'total_price' => (float)$build['total_price'],
                'compatibility_status' => $build['compatibility_status'],
                'compatibility_notes' => $build['compatibility_notes'],
                'updated_at' => $build['updated_at']
            ),
            'components' => $components
        ));
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        error_log('CompTech builder get error: ' . $e->getMessage());
        echo json_encode(array('error' => 'Не удалось загрузить сборку.'));
        exit;
    }
}
