<?php

/**
 * TS24 Asset Ownership
 *
 * Xử lý lưu và xóa phân loại tài sản.
 * Hỗ trợ lưu đơn và lưu hàng loạt.
 */

include('../../../inc/includes.php');

Session::checkLoginUser();

global $DB, $CFG_GLPI;

$rightname = PluginTs24assetownershipRight::$rightname;

$allowed_types = [
    'Computer',
    'Monitor',
    'Printer',
    'Peripheral',
    'Phone',
    'NetworkEquipment',
    'PluginGenericobjectCcdcbanghe',
];

$ownership_values = [
    'company',
    'personal',
    'rented',
    'custody',
    'unknown',
];

$status_values = [
    'normal',
    'shortage_pending',
    'surplus_pending',
];

$redirect = $CFG_GLPI['root_doc']
    . '/plugins/ts24assetownership/front/manage.php';

$action = isset($_POST['action'])
    ? (string) $_POST['action']
    : '';

/*
 * LƯU HÀNG LOẠT
 *
 * Dữ liệu nhận từ manage.php:
 * items[Computer][]=61
 * items[Monitor][]=12
 */
if ($action === 'bulk_save') {

    $ownership = isset($_POST['ownership'])
        ? (string) $_POST['ownership']
        : '';

    $inventory_status = isset($_POST['inventory_status'])
        ? (string) $_POST['inventory_status']
        : '';

    $posted_items = isset($_POST['items'])
        ? $_POST['items']
        : null;

    if (
        !in_array($ownership, $ownership_values, true)
        || !in_array($inventory_status, $status_values, true)
        || !is_array($posted_items)
    ) {
        Session::addMessageAfterRedirect(
            'Dữ liệu lưu hàng loạt không hợp lệ.',
            false,
            ERROR
        );

        Html::redirect($redirect);
        exit;
    }

    $success_count = 0;
    $failure_count = 0;
    $failure_details = [];
    $processed = [];

    foreach ($posted_items as $itemtype => $ids) {

        if (
            !is_string($itemtype)
            || !in_array($itemtype, $allowed_types, true)
        ) {
            $failure_count++;
            $failure_details[] = 'Loại tài sản không hợp lệ.';
            continue;
        }

        if (!is_array($ids)) {
            $failure_count++;
            $failure_details[] = $itemtype . ': danh sách ID không hợp lệ.';
            continue;
        }

        foreach ($ids as $raw_id) {

            if (
                !is_scalar($raw_id)
                || !ctype_digit((string) $raw_id)
                || (int) $raw_id <= 0
            ) {
                $failure_count++;
                $failure_details[] = $itemtype . ': ID không hợp lệ.';
                continue;
            }

            $items_id = (int) $raw_id;

            // Loại bỏ ID trùng trong cùng một yêu cầu.
            $unique_key = $itemtype . ':' . $items_id;

            if (isset($processed[$unique_key])) {
                continue;
            }

            $processed[$unique_key] = true;

            // Lấy đối tượng tài sản GLPI.
            $item = getItemForItemtype($itemtype);

            if (
                !$item
                || !$item instanceof CommonDBTM
                || !$item->getFromDB($items_id)
            ) {
                $failure_count++;
                $failure_details[] =
                    $itemtype . ' #' . $items_id
                    . ': không tìm thấy tài sản.';
                continue;
            }

            // Bảo đảm người dùng được quyền xem tài sản.
            if (!$item->can($items_id, READ)) {
                $failure_count++;
                $failure_details[] =
                    $itemtype . ' #' . $items_id
                    . ': không có quyền xem tài sản.';
                continue;
            }

            $escaped_type = $DB->escape($itemtype);

            // Kiểm tra phân loại đã tồn tại chưa.
            $check = $DB->query(
                "SELECT items_id
                 FROM glpi_plugin_ts24assetownerships
                 WHERE itemtype = '{$escaped_type}'
                   AND items_id = {$items_id}
                 LIMIT 1"
            );

            if ($check === false) {
                $failure_count++;
                $failure_details[] =
                    $itemtype . ' #' . $items_id
                    . ': lỗi kiểm tra dữ liệu phân loại.';
                continue;
            }

            $exists = ($DB->numrows($check) > 0);

            // Kiểm tra quyền Plugin tương ứng.
            $required_right = $exists ? UPDATE : CREATE;

            if (!Session::haveRight($rightname, $required_right)) {
                $failure_count++;
                $failure_details[] =
                    $itemtype . ' #' . $items_id
                    . ': không có quyền '
                    . ($exists ? 'UPDATE.' : 'CREATE.');
                continue;
            }

            $escaped_ownership = $DB->escape($ownership);
            $escaped_status = $DB->escape($inventory_status);

            if ($exists) {
                $sql = "
                    UPDATE glpi_plugin_ts24assetownerships
                    SET ownership = '{$escaped_ownership}',
                        inventory_status = '{$escaped_status}'
                    WHERE itemtype = '{$escaped_type}'
                      AND items_id = {$items_id}
                ";
            } else {
                $sql = "
                    INSERT INTO glpi_plugin_ts24assetownerships
                        (itemtype, items_id, ownership, inventory_status)
                    VALUES
                        (
                            '{$escaped_type}',
                            {$items_id},
                            '{$escaped_ownership}',
                            '{$escaped_status}'
                        )
                ";
            }

            if (!$DB->query($sql)) {
                $failure_count++;
                $failure_details[] =
                    $itemtype . ' #' . $items_id
                    . ': lỗi khi ghi dữ liệu.';
                continue;
            }

            $success_count++;
        }
    }

    if ($success_count > 0) {
        Session::addMessageAfterRedirect(
            'Đã lưu thành công ' . $success_count . ' tài sản.',
            true,
            INFO
        );
    }

    if ($failure_count > 0) {

        Session::addMessageAfterRedirect(
            'Không lưu được ' . $failure_count . ' tài sản:',
            false,
            ERROR
        );

        foreach ($failure_details as $detail) {
            Session::addMessageAfterRedirect(
                $detail,
                false,
                ERROR
            );
        }
    }

    if ($success_count === 0 && $failure_count === 0) {
        Session::addMessageAfterRedirect(
            'Bạn chưa chọn tài sản nào.',
            false,
            ERROR
        );
    }

    Html::redirect($redirect);
    exit;
}

/*
 * LƯU ĐƠN / XÓA PHÂN LOẠI ĐƠN
 *
 * Giữ cấu trúc xử lý hiện tại.
 */
$itemtype = isset($_POST['itemtype'])
    ? (string) $_POST['itemtype']
    : '';

$raw_id = isset($_POST['items_id'])
    ? (string) $_POST['items_id']
    : '';

if (
    !in_array($itemtype, $allowed_types, true)
    || $raw_id === ''
    || !ctype_digit($raw_id)
    || (int) $raw_id <= 0
) {
    Session::addMessageAfterRedirect(
        'Loại tài sản hoặc ID không hợp lệ.',
        false,
        ERROR
    );

    Html::redirect($redirect);
    exit;
}

$items_id = (int) $raw_id;

// Lấy đối tượng tài sản từ GLPI.
$item = getItemForItemtype($itemtype);

if (
    !$item
    || !$item instanceof CommonDBTM
    || !$item->getFromDB($items_id)
) {
    Session::addMessageAfterRedirect(
        'Không tìm thấy tài sản.',
        false,
        ERROR
    );

    Html::redirect($redirect);
    exit;
}

// Bắt buộc có quyền READ tài sản gốc.
if (!$item->can($items_id, READ)) {
    Html::displayRightError();
    exit;
}

$escaped_type = $DB->escape($itemtype);

if ($action === 'save') {

    $ownership = isset($_POST['ownership'])
        ? (string) $_POST['ownership']
        : '';

    $inventory_status = isset($_POST['inventory_status'])
        ? (string) $_POST['inventory_status']
        : '';

    if (
        !in_array($ownership, $ownership_values, true)
        || !in_array($inventory_status, $status_values, true)
    ) {
        Session::addMessageAfterRedirect(
            'Giá trị phân loại không hợp lệ.',
            false,
            ERROR
        );

        Html::redirect(
            $redirect
            . '?itemtype=' . rawurlencode($itemtype)
            . '&items_id=' . $items_id
        );

        exit;
    }

    // Xác định bản ghi đã tồn tại hay chưa.
    $check = $DB->query(
        "SELECT items_id
         FROM glpi_plugin_ts24assetownerships
         WHERE itemtype = '{$escaped_type}'
           AND items_id = {$items_id}
         LIMIT 1"
    );

    if ($check === false) {
        Session::addMessageAfterRedirect(
            'Không thể kiểm tra dữ liệu phân loại.',
            false,
            ERROR
        );

        Html::redirect($redirect);
        exit;
    }

    $exists = ($DB->numrows($check) > 0);

    // Kiểm tra quyền tương ứng với thao tác.
    $required_right = $exists ? UPDATE : CREATE;

    if (!Session::haveRight($rightname, $required_right)) {
        Html::displayRightError();
        exit;
    }

    $escaped_ownership = $DB->escape($ownership);
    $escaped_status = $DB->escape($inventory_status);

    if ($exists) {
        $sql = "
            UPDATE glpi_plugin_ts24assetownerships
            SET ownership = '{$escaped_ownership}',
                inventory_status = '{$escaped_status}'
            WHERE itemtype = '{$escaped_type}'
              AND items_id = {$items_id}
        ";
    } else {
        $sql = "
            INSERT INTO glpi_plugin_ts24assetownerships
                (itemtype, items_id, ownership, inventory_status)
            VALUES
                (
                    '{$escaped_type}',
                    {$items_id},
                    '{$escaped_ownership}',
                    '{$escaped_status}'
                )
        ";
    }

    if (!$DB->query($sql)) {
        Session::addMessageAfterRedirect(
            'Không thể lưu phân loại tài sản.',
            false,
            ERROR
        );
    } else {
        Session::addMessageAfterRedirect(
            'Đã lưu phân loại tài sản.',
            true,
            INFO
        );
    }

} elseif ($action === 'purge') {

    if (!Session::haveRight($rightname, PURGE)) {
        Html::displayRightError();
        exit;
    }

    $sql = "
        DELETE FROM glpi_plugin_ts24assetownerships
        WHERE itemtype = '{$escaped_type}'
          AND items_id = {$items_id}
    ";

    if (!$DB->query($sql)) {
        Session::addMessageAfterRedirect(
            'Không thể xóa phân loại tài sản.',
            false,
            ERROR
        );
    } else {
        Session::addMessageAfterRedirect(
            'Đã xóa thông tin phân loại. Tài sản GLPI vẫn được giữ nguyên.',
            true,
            INFO
        );
    }

} else {
    Session::addMessageAfterRedirect(
        'Hành động không hợp lệ.',
        false,
        ERROR
    );
}

Html::redirect(
    $redirect
    . '?itemtype=' . rawurlencode($itemtype)
    . '&items_id=' . $items_id
);

exit;
