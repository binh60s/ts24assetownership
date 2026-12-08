<?php

/**
 * TS24 Asset Ownership
 *
 * Install/uninstall hooks.
 */

/**
 * Kiểm tra cấu trúc bảng trung tâm.
 */
function plugin_ts24assetownership_check_table()
{
    global $DB;

    $table = 'glpi_plugin_ts24assetownerships';

    $result = $DB->query("SHOW TABLES LIKE '{$table}'");

    if ($result === false || $DB->numrows($result) === 0) {
        return false;
    }

    $expected_columns = [
        'itemtype'         => 'varchar(100)',
        'items_id'         => 'int',
        'ownership'        => 'varchar(30)',
        'inventory_status' => 'varchar(30)',
    ];

    $result = $DB->query("SHOW COLUMNS FROM `{$table}`");

    if ($result === false) {
        return false;
    }

    $columns = [];

	while ($row = $DB->fetchAssoc($result)) {
        $columns[$row['Field']] = strtolower($row['Type']);
    }

    foreach ($expected_columns as $column => $expected_type) {
        if (!isset($columns[$column])) {
            return false;
        }

        if ($expected_type === 'int') {
            if (
                strpos($columns[$column], 'int') !== 0
                || strpos($columns[$column], 'unsigned') === false
            ) {
                return false;
            }
        } elseif ($columns[$column] !== $expected_type) {
            return false;
        }
    }

    $result = $DB->query("SHOW INDEX FROM `{$table}`");

    if ($result === false) {
        return false;
    }

    $primary_key = [];

    while ($row = $DB->fetchAssoc($result)) {
        if ($row['Key_name'] === 'PRIMARY') {
            $primary_key[(int) $row['Seq_in_index']] = $row['Column_name'];
        }
    }

    ksort($primary_key);

    if (array_values($primary_key) !== ['itemtype', 'items_id']) {
        return false;
    }

    return true;
}

/**
 * Đăng ký quyền riêng của plugin.
 *
 * Tất cả Profile ban đầu có quyền bằng 0.
 * Không cấp quyền mặc định cho bất kỳ Profile nào.
 * Nếu quyền đã tồn tại thì không ghi đè.
 */

function plugin_ts24assetownership_install_rights()
{
    global $DB;

    $rightname = PluginTs24assetownershipRight::$rightname;

    // Làm mới danh sách quyền có thể cấu hình.
    ProfileRight::cleanAllPossibleRights();

    $profiles = $DB->request([
        'SELECT' => 'id',
        'FROM'   => Profile::getTable(),
    ]);

    foreach ($profiles as $profile) {
        $profiles_id = (int) $profile['id'];

        $rights = ProfileRight::getProfileRights(
            $profiles_id,
            [$rightname]
        );

        // Chỉ thêm nếu Profile chưa có quyền này.
        if (!array_key_exists($rightname, $rights)) {
            ProfileRight::updateProfileRights(
                $profiles_id,
                [$rightname => 0]
            );
        }

        // Kiểm tra lại quyền sau khi bổ sung.
        $verified = ProfileRight::getProfileRights(
            $profiles_id,
            [$rightname]
        );

        if (!array_key_exists($rightname, $verified)) {
            return false;
        }
    }

    ProfileRight::cleanAllPossibleRights();

    return true;
}

/**
 * Cài đặt plugin.
 */
function plugin_ts24assetownership_install()
{
    global $DB;

    $table = 'glpi_plugin_ts24assetownerships';

    $result = $DB->query("SHOW TABLES LIKE '{$table}'");

    if ($result === false) {
        return false;
    }

    if ($DB->numrows($result) === 0) {
        $sql = "
            CREATE TABLE `{$table}` (
                `itemtype` VARCHAR(100) NOT NULL,
                `items_id` INT UNSIGNED NOT NULL,
                `ownership` VARCHAR(30) NOT NULL DEFAULT 'company',
                `inventory_status` VARCHAR(30) NOT NULL DEFAULT 'normal',
                PRIMARY KEY (`itemtype`, `items_id`),
                KEY `idx_ownership` (`ownership`),
                KEY `idx_inventory_status` (`inventory_status`)
            ) ENGINE=InnoDB
              DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci
        ";

        if (!$DB->query($sql)) {
            return false;
        }
    }

    if (!plugin_ts24assetownership_check_table()) {
        trigger_error(
            'TS24 Asset Ownership: Bảng glpi_plugin_ts24assetownerships không đúng cấu trúc yêu cầu.',
            E_USER_WARNING
        );

        return false;
    }

    if (!plugin_ts24assetownership_install_rights()) {
        return false;
    }

    return true;
}

/**
 * Gỡ plugin.
 *
 * Giữ nguyên bảng dữ liệu và quyền Profile.
 */
function plugin_ts24assetownership_uninstall()
{
    return true;
}
