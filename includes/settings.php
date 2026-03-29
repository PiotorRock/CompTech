<?php
// Простое хранилище настроек магазина (key/value).
// Используется страницей "Настройки" в админке и некоторыми вычислениями (например, порог низкого остатка).

require_once __DIR__ . '/database.php';

/**
 * Создаёт таблицу DW_settings, если её ещё нет.
 * Если на хостинге нет прав на CREATE, функция молча завершится.
 */
function ct_ensure_settings_table(Database $db): void {
    try {
        $exists = $db->fetchOne("SHOW TABLES LIKE 'DW_settings'");
        if ($exists) {
            return;
        }

        $db->query("CREATE TABLE IF NOT EXISTS DW_settings (
            id INT NOT NULL AUTO_INCREMENT,
            setting_key VARCHAR(100) NOT NULL,
            setting_value TEXT NULL,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_setting_key (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3");

        $defaults = [
            'store_name' => 'CompTech',
            'store_email' => 'support@example.com',
            'store_phone' => '+7 (000) 000-00-00',
            'store_address' => 'Россия',
            'currency_symbol' => '₽',
            'low_stock_threshold' => '10',
            'pc_builder_power_margin' => '1.2',
        ];

        foreach ($defaults as $k => $v) {
            $db->query(
                "INSERT IGNORE INTO DW_settings (setting_key, setting_value) VALUES (?, ?)",
                [$k, $v]
            );
        }
    } catch (Exception $e) {
        // ignore
    }
}

function ct_get_setting(Database $db, string $key, $default = null) {
    ct_ensure_settings_table($db);
    try {
        $row = $db->fetchOne("SELECT setting_value FROM DW_settings WHERE setting_key = ? LIMIT 1", [$key]);
        if (!$row) return $default;
        return $row['setting_value'];
    } catch (Exception $e) {
        return $default;
    }
}

function ct_set_setting(Database $db, string $key, $value): void {
    ct_ensure_settings_table($db);

    try {
        $existing = $db->fetchOne("SELECT id FROM DW_settings WHERE setting_key = ? LIMIT 1", [$key]);
        if ($existing) {
            $db->update('DW_settings', ['setting_value' => (string)$value], 'setting_key = ?', [$key]);
        } else {
            $db->insert('DW_settings', ['setting_key' => $key, 'setting_value' => (string)$value]);
        }
    } catch (Exception $e) {
        // ignore
    }
}
