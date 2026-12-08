<?php

/**
 * TS24 Asset Ownership
 *
 * Lưu quyền plugin theo Profile.
 */

include('../../../inc/includes.php');

Session::checkLoginUser();

global $CFG_GLPI;

$redirect = $CFG_GLPI['root_doc']
    . '/front/profile.form.php';

$rightname = PluginTs24assetownershipRight::$rightname;

// Chỉ người có quyền cập nhật Profile GLPI mới được thay đổi quyền.
if (!Session::haveRight('profile', UPDATE)) {
    Html::displayRightError();
    exit;
}

// Kiểm tra ID Profile.
$raw_id = isset($_POST['profiles_id'])
    ? (string) $_POST['profiles_id']
    : '';

if (
    $raw_id === ''
    || !ctype_digit($raw_id)
    || (int) $raw_id <= 0
) {
    Session::addMessageAfterRedirect(
        'ID Profile không hợp lệ.',
        false,
        ERROR
    );

    Html::redirect($redirect);
    exit;
}

$profiles_id = (int) $raw_id;

// Kiểm tra Profile có tồn tại.
$profile = new Profile();

if (!$profile->getFromDB($profiles_id)) {
    Session::addMessageAfterRedirect(
        'Không tìm thấy Profile.',
        false,
        ERROR
    );

    Html::redirect($redirect);
    exit;
}

// Chỉ chấp nhận đúng ba quyền của plugin.
$allowed_rights = [
    CREATE,
    UPDATE,
    PURGE,
];

$selected_rights = isset($_POST['rights'])
    && is_array($_POST['rights'])
        ? $_POST['rights']
        : [];

$rights_value = 0;

foreach ($selected_rights as $right) {
    $right = filter_var($right, FILTER_VALIDATE_INT);

    if (
        $right !== false
        && in_array($right, $allowed_rights, true)
    ) {
        $rights_value |= $right;
    }
}

// Kiểm tra quyền plugin đã được đăng ký.
$registered_rights = ProfileRight::getAllPossibleRights();

if (!array_key_exists($rightname, $registered_rights)) {
    Session::addMessageAfterRedirect(
        'Quyền TS24 Asset Ownership chưa được đăng ký trong GLPI.',
        false,
        ERROR
    );

    Html::redirect(
        $redirect . '?id=' . $profiles_id
    );

    exit;
}

// Lưu quyền cho Profile được chọn.
ProfileRight::updateProfileRights(
    $profiles_id,
    [
        $rightname => $rights_value,
    ]
);

Session::addMessageAfterRedirect(
    'Đã cập nhật quyền TS24 Asset Ownership cho Profile.',
    true,
    INFO
);

Html::redirect(
    $redirect . '?id=' . $profiles_id
);

exit;
