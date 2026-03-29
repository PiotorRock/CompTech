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

if (!function_exists('ct_builder_is_fully_compatible_selection')) {
    function ct_builder_is_fully_compatible_selection($db, $components) {
        $requiredTypes = array('cpu', 'motherboard', 'ram', 'storage', 'psu', 'case', 'cooler');
        $componentData = ct_builder_collect_components($db, (array)$components);

        foreach ($requiredTypes as $type) {
            if (!isset($componentData[$type])) {
                return array(
                    'is_fully_compatible' => false,
                    'validation' => array(
                        'compatible' => false,
                        'errors' => array('Сборка неполная: отсутствует компонент ' . $type . '.'),
                        'warnings' => array(),
                        'total_power' => 0,
                        'components' => array_keys($componentData)
                    ),
                    'components' => $componentData
                );
            }
        }

        $validation = ct_builder_validate_component_map($componentData);
        $isFullyCompatible = !empty($validation['compatible']) && empty($validation['warnings']) && empty($validation['errors']);

        return array(
            'is_fully_compatible' => $isFullyCompatible,
            'validation' => $validation,
            'components' => $componentData
        );
    }
}
