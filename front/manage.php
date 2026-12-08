<?php

/**
 * TS24 Asset Ownership
 *
 * Danh sách và quản lý phân loại tài sản hàng loạt.
 */

include('../../../inc/includes.php');

Session::checkLoginUser();

$rightname = PluginTs24assetownershipRight::$rightname;

if (!Session::haveRightsOr($rightname, [CREATE, UPDATE, PURGE])) {
    Html::displayRightError();
    exit;
}

global $DB, $CFG_GLPI;

$title = __('TS24 Asset Ownership');

Html::header(
    $title,
    $_SERVER['PHP_SELF'],
    'admin',
    'plugints24assetownershipmenu'
);

$asset_types = [
    'Computer'         => 'Máy tính',
    'Monitor'          => 'Màn hình',
    'Printer'          => 'Máy in',
    'Peripheral'       => 'Thiết bị ngoại vi',
    'Phone'            => 'Điện thoại',
    'NetworkEquipment' => 'Thiết bị mạng',
];

$ownership_options = [
    'company'  => 'Tài sản công ty',
    'personal' => 'Tài sản cá nhân',
    'rented'   => 'Tài sản thuê/mượn',
    'custody'  => 'Tài sản giữ hộ',
    'unknown'  => 'Chưa xác định',
];

$status_options = [
    'normal'           => 'Bình thường',
    'shortage_pending' => 'Tài sản thiếu – chờ xử lý',
    'surplus_pending'  => 'Tài sản thừa – chờ xử lý',
];

$escape = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$can_create = Session::haveRight($rightname, CREATE);
$can_update = Session::haveRight($rightname, UPDATE);

/*
 * Đọc các bộ lọc GET.
 */
$filter_type = isset($_GET['itemtype'])
    && isset($asset_types[$_GET['itemtype']])
        ? (string) $_GET['itemtype']
        : '';

$filter_department = isset($_GET['department'])
    && ctype_digit((string) $_GET['department'])
        ? (int) $_GET['department']
        : 0;

$filter_location = isset($_GET['location'])
    && ctype_digit((string) $_GET['location'])
        ? (int) $_GET['location']
        : 0;

$filter_user = isset($_GET['users_id'])
    && ctype_digit((string) $_GET['users_id'])
        ? (int) $_GET['users_id']
        : 0;

$filter_keyword = isset($_GET['keyword'])
    ? trim((string) $_GET['keyword'])
    : '';

$filter_ownership = isset($_GET['ownership'])
    && isset($ownership_options[$_GET['ownership']])
        ? (string) $_GET['ownership']
        : '';

$filter_status = isset($_GET['inventory_status'])
    && isset($status_options[$_GET['inventory_status']])
        ? (string) $_GET['inventory_status']
        : '';

$errors = [];
$assets = [];

/*
 * Danh sách phòng ban, vị trí và người dùng phục vụ bộ lọc.
 * Các danh sách này cũng được giới hạn theo entity GLPI.
 */
$departments = [];
$locations = [];
$users = [];
$department_names = [];

$iterator = $DB->request([
    'SELECT' => ['id', 'completename'],
    'FROM'   => 'glpi_entities',
    'WHERE'  => getEntitiesRestrictCriteria('glpi_entities'),
    'ORDER'  => 'completename ASC',
]);

foreach ($iterator as $row) {
    $id = (int) $row['id'];
    $name = $row['completename'] ?: $row['id'];

    $departments[$id] = $name;
    $department_names[$id] = $name;
}

$iterator = $DB->request([
    'SELECT' => ['id', 'completename'],
    'FROM'   => 'glpi_locations',
    'WHERE'  => getEntitiesRestrictCriteria('glpi_locations'),
    'ORDER'  => 'completename ASC',
]);

foreach ($iterator as $row) {
    $locations[(int) $row['id']] = $row['completename'];
}

$user_where = getEntitiesRestrictCriteria('glpi_users');
$user_where['is_deleted'] = 0;
$user_where['is_active'] = 1;

$iterator = $DB->request([
    'SELECT' => ['id', 'name', 'realname', 'firstname'],
    'FROM'   => 'glpi_users',
    'WHERE'  => $user_where,
    'ORDER'  => 'name ASC',
]);

foreach ($iterator as $row) {
    $id = (int) $row['id'];

    $display_name = trim(
        (string) ($row['realname'] ?? '') . ' ' .
        (string) ($row['firstname'] ?? '')
    );

    if ($display_name === '') {
        $display_name = $row['name'];
    } elseif (!empty($row['name'])) {
        $display_name .= ' (' . $row['name'] . ')';
    }

    $users[$id] = $display_name;
}

/*
 * Đọc dữ liệu phân loại hiện có một lần.
 * Không tự ghi bản ghi mặc định cho tài sản chưa được phân loại.
 */
$classifications = [];

$iterator = $DB->request([
    'SELECT' => [
        'itemtype',
        'items_id',
        'ownership',
        'inventory_status',
    ],
    'FROM' => 'glpi_plugin_ts24assetownerships',
]);

foreach ($iterator as $row) {
    $key = $row['itemtype'] . ':' . (int) $row['items_id'];

    $classifications[$key] = [
        'ownership' => $row['ownership'],
        'inventory_status' => $row['inventory_status'],
    ];
}

/*
 * Truy vấn từng loại tài sản.
 *
 * Không dùng LIMIT và không phân trang.
 * Điều kiện entity được áp dụng ngay tại SQL.
 */
$types_to_query = $filter_type !== ''
    ? [$filter_type => $asset_types[$filter_type]]
    : $asset_types;

foreach ($types_to_query as $itemtype => $type_label) {
    $item = getItemForItemtype($itemtype);

    if (!$item instanceof CommonDBTM) {
        continue;
    }

    $table = $item::getTable();

    $where = getEntitiesRestrictCriteria($table);

    if (!is_array($where)) {
        continue;
    }

    if ($DB->fieldExists($table, 'is_deleted')) {
        $where[$table . '.is_deleted'] = 0;
    }

    if ($DB->fieldExists($table, 'is_template')) {
        $where[$table . '.is_template'] = 0;
    }

    if ($filter_location > 0) {
        $where[$table . '.locations_id'] = $filter_location;
    }

    if ($filter_user > 0) {
        $where[$table . '.users_id'] = $filter_user;
    }

    if ($filter_department > 0) {
        $where['glpi_users.entities_id'] = $filter_department;
    }

    if ($filter_keyword !== '') {
        $keyword = '%' . $DB->escape($filter_keyword) . '%';

        $where[] = [
            'OR' => [
                $table . '.name'       => ['LIKE', $keyword],
                $table . '.serial'     => ['LIKE', $keyword],
                $table . '.otherserial' => ['LIKE', $keyword],
            ],
        ];
    }

    $iterator = $DB->request([
        'SELECT' => [
            $table . '.id AS items_id',
            $table . '.name AS asset_name',
            $table . '.serial AS serial',
            $table . '.otherserial AS otherserial',
            $table . '.users_id AS users_id',
            $table . '.locations_id AS locations_id',
            'glpi_users.name AS user_name',
            'glpi_users.realname AS user_realname',
            'glpi_users.firstname AS user_firstname',
            'glpi_users.entities_id AS user_entities_id',
            'glpi_locations.completename AS location_name',
        ],
        'FROM' => $table,
        'LEFT JOIN' => [
            'glpi_users' => [
                'ON' => [
                    $table => 'users_id',
                    'glpi_users' => 'id',
                ],
            ],
            'glpi_locations' => [
                'ON' => [
                    $table => 'locations_id',
                    'glpi_locations' => 'id',
                ],
            ],
        ],
        'WHERE' => $where,
        'ORDER' => $table . '.name ASC',
    ]);

    foreach ($iterator as $row) {
        $items_id = (int) $row['items_id'];

        /*
         * Kiểm tra quyền READ theo từng tài sản.
         * Không chỉ dựa vào điều kiện entity của truy vấn.
         */
        if (!$item->can($items_id, READ)) {
            continue;
        }

        $key = $itemtype . ':' . $items_id;

        $classification = $classifications[$key] ?? [
            'ownership' => 'company',
            'inventory_status' => 'normal',
        ];

        $ownership = $classification['ownership'];
        $status = $classification['inventory_status'];

        if (!isset($ownership_options[$ownership])) {
            $ownership = 'unknown';
        }

        if (!isset($status_options[$status])) {
            $status = 'normal';
        }

        if (
            $filter_ownership !== ''
            && $ownership !== $filter_ownership
        ) {
            continue;
        }

        if (
            $filter_status !== ''
            && $status !== $filter_status
        ) {
            continue;
        }

        $user_id = (int) ($row['users_id'] ?? 0);
        $department_id = (int) ($row['user_entities_id'] ?? 0);
        $location_id = (int) ($row['locations_id'] ?? 0);

        $user_name = trim(
            (string) ($row['user_realname'] ?? '') . ' ' .
            (string) ($row['user_firstname'] ?? '')
        );

        if ($user_name === '') {
            $user_name = (string) ($row['user_name'] ?? '');
        } elseif (!empty($row['user_name'])) {
            $user_name .= ' (' . $row['user_name'] . ')';
        }

        $assets[] = [
            'itemtype' => $itemtype,
            'items_id' => $items_id,
            'name' => $row['asset_name'] ?: ($type_label . ' #' . $items_id),
            'type_label' => $type_label,
            'serial' => $row['serial'] ?? '',
            'otherserial' => $row['otherserial'] ?? '',
            'users_id' => $user_id,
            'user_name' => $user_name,
            'department_id' => $department_id,
            'department_name' => $department_names[$department_id] ?? '',
            'location_id' => $location_id,
            'location_name' => $row['location_name'] ?? '',
            'ownership' => $ownership,
            'status' => $status,
            'has_record' => isset($classifications[$key]),
        ];
    }
}

/*
 * Sắp xếp kết quả theo loại và tên tài sản.
 */
usort($assets, static function ($a, $b) {
    $type_compare = strcmp($a['type_label'], $b['type_label']);

    if ($type_compare !== 0) {
        return $type_compare;
    }

    return strcasecmp($a['name'], $b['name']);
});

?>

<div class="container-fluid">

    <div class="card">

        <div class="card-header">
            <h3>Quản lý phân loại tài sản</h3>
        </div>

        <div class="card-body">

            <form method="get"
                  action="<?php echo $escape($_SERVER['PHP_SELF']); ?>">

                <div class="row">

                    <div class="col-md-3 mb-3">
                        <label for="itemtype">Loại tài sản</label>
                        <select class="form-select" name="itemtype" id="itemtype">
                            <option value="">Tất cả loại tài sản</option>
                            <?php foreach ($asset_types as $type => $label): ?>
                                <option value="<?php echo $escape($type); ?>"
                                    <?php echo $filter_type === $type ? 'selected' : ''; ?>>
                                    <?php echo $escape($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="department">Phòng ban của User</label>
                        <select class="form-select" name="department" id="department">
                            <option value="0">Tất cả phòng ban</option>
                            <?php foreach ($departments as $id => $name): ?>
                                <option value="<?php echo (int) $id; ?>"
                                    <?php echo $filter_department === $id ? 'selected' : ''; ?>>
                                    <?php echo $escape($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="location">Vị trí</label>
                        <select class="form-select" name="location" id="location">
                            <option value="0">Tất cả vị trí</option>
                            <?php foreach ($locations as $id => $name): ?>
                                <option value="<?php echo (int) $id; ?>"
                                    <?php echo $filter_location === $id ? 'selected' : ''; ?>>
                                    <?php echo $escape($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="users_id">Người sử dụng</label>
                        <select class="form-select" name="users_id" id="users_id">
                            <option value="0">Tất cả người sử dụng</option>
                            <?php foreach ($users as $id => $name): ?>
                                <option value="<?php echo (int) $id; ?>"
                                    <?php echo $filter_user === $id ? 'selected' : ''; ?>>
                                    <?php echo $escape($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="keyword">Từ khóa</label>
                        <input
                            type="text"
                            class="form-control"
                            name="keyword"
                            id="keyword"
                            value="<?php echo $escape($filter_keyword); ?>"
                            placeholder="Tên, serial, mã tài sản..."
                        >
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="ownership">Quyền sở hữu</label>
                        <select class="form-select" name="ownership" id="ownership">
                            <option value="">Tất cả</option>
                            <?php foreach ($ownership_options as $value => $label): ?>
                                <option value="<?php echo $escape($value); ?>"
                                    <?php echo $filter_ownership === $value ? 'selected' : ''; ?>>
                                    <?php echo $escape($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="inventory_status">Trạng thái kiểm kê</label>
                        <select class="form-select" name="inventory_status" id="inventory_status">
                            <option value="">Tất cả</option>
                            <?php foreach ($status_options as $value => $label): ?>
                                <option value="<?php echo $escape($value); ?>"
                                    <?php echo $filter_status === $value ? 'selected' : ''; ?>>
                                    <?php echo $escape($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2 mb-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            Lọc tài sản
                        </button>
                        <a class="btn btn-secondary"
                           href="<?php echo $escape($_SERVER['PHP_SELF']); ?>">
                            Xóa lọc
                        </a>
                    </div>

                </div>

            </form>

        </div>

    </div>

    <div class="card mt-3">

        <div class="card-header">
            <strong>Kết quả tài sản</strong>
            <span class="ms-2">
                Tổng số: <?php echo count($assets); ?> tài sản
            </span>
        </div>

        <div class="card-body">

            <?php if (count($assets) === 0): ?>

                <div class="alert alert-info">
                    Không tìm thấy tài sản phù hợp với điều kiện lọc.
                </div>

            <?php else: ?>

                <form
                    method="post"
                    action="<?php echo $escape($CFG_GLPI['root_doc']); ?>/plugins/ts24assetownership/front/save.php"
                    id="bulk-classification-form"
                >

                    <input
                        type="hidden"
                        name="_glpi_csrf_token"
                        value="<?php echo $escape(Session::getNewCSRFToken()); ?>"
                    >

                    <input type="hidden" name="action" value="bulk_save">

                    <div class="row mb-3">

                        <div class="col-md-4 mb-2">
                            <label for="bulk_ownership">Áp dụng quyền sở hữu</label>
                            <select
                                class="form-select"
                                name="ownership"
                                id="bulk_ownership"
                                required
                            >
                                <?php foreach ($ownership_options as $value => $label): ?>
                                    <option value="<?php echo $escape($value); ?>">
                                        <?php echo $escape($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4 mb-2">
                            <label for="bulk_status">Áp dụng trạng thái kiểm kê</label>
                            <select
                                class="form-select"
                                name="inventory_status"
                                id="bulk_status"
                                required
                            >
                                <?php foreach ($status_options as $value => $label): ?>
                                    <option value="<?php echo $escape($value); ?>">
                                        <?php echo $escape($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4 mb-2 d-flex align-items-end">
                            <button
                                type="submit"
                                class="btn btn-primary"
                                onclick="return confirmBulkSave();"
                            >
                                Áp dụng và lưu
                            </button>
                        </div>

                    </div>

                    <div class="mb-2">
                        <label>
                            <input type="checkbox" id="select-all-assets">
                            Chọn / bỏ chọn tất cả kết quả đang hiển thị
                        </label>

                        <span class="ms-3">
                            Đã chọn: <strong id="selected-count">0</strong>
                        </span>
                    </div>

                    <div class="table-responsive">

                        <table class="table table-bordered table-striped table-hover">

                            <thead>
                                <tr>
                                    <th style="width: 40px">Chọn</th>
                                    <th>ID</th>
                                    <th>Tên tài sản</th>
                                    <th>Loại</th>
                                    <th>Serial</th>
                                    <th>Người sử dụng</th>
                                    <th>Phòng ban của User</th>
                                    <th>Vị trí</th>
                                    <th>Quyền sở hữu</th>
                                    <th>Trạng thái kiểm kê</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($assets as $asset): ?>

                                    <tr>
                                        <td class="text-center">
                                            <input
                                                type="checkbox"
                                                class="asset-checkbox"
                                                name="items[<?php echo $escape($asset['itemtype']); ?>][]"
                                                value="<?php echo (int) $asset['items_id']; ?>"
                                            >
                                        </td>

                                        <td><?php echo (int) $asset['items_id']; ?></td>

                                        <td>
                                            <?php echo $escape($asset['name']); ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($asset['type_label']); ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($asset['serial']); ?>
                                            <?php if ($asset['otherserial'] !== ''): ?>
                                                <br>
                                                <small>
                                                    Mã khác: <?php echo $escape($asset['otherserial']); ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($asset['user_name']); ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($asset['department_name']); ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($asset['location_name']); ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($ownership_options[$asset['ownership']]); ?>
                                            <?php if (!$asset['has_record']): ?>
                                                <br><small class="text-muted">Mặc định</small>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php echo $escape($status_options[$asset['status']]); ?>
                                            <?php if (!$asset['has_record']): ?>
                                                <br><small class="text-muted">Mặc định</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    </div>

</div>

<script>
(function () {
    const selectAll = document.getElementById('select-all-assets');
    const countLabel = document.getElementById('selected-count');

    if (!selectAll || !countLabel) {
        return;
    }

    const checkboxes = Array.from(
        document.querySelectorAll('.asset-checkbox')
    );

    function updateCount() {
        const selected = checkboxes.filter(function (checkbox) {
            return checkbox.checked;
        }).length;

        countLabel.textContent = selected;

        selectAll.checked =
            checkboxes.length > 0 && selected === checkboxes.length;

        selectAll.indeterminate =
            selected > 0 && selected < checkboxes.length;
    }

    selectAll.addEventListener('change', function () {
        checkboxes.forEach(function (checkbox) {
            checkbox.checked = selectAll.checked;
        });

        updateCount();
    });

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', updateCount);
    });

    updateCount();
})();

function confirmBulkSave() {
    const selected = document.querySelectorAll(
        '.asset-checkbox:checked'
    ).length;

    if (selected === 0) {
        alert('Vui lòng chọn ít nhất một tài sản.');
        return false;
    }

    return confirm(
        'Bạn đang áp dụng quyền sở hữu và trạng thái kiểm kê cho ' +
        selected +
        ' tài sản đã chọn. Tiếp tục?'
    );
}
</script>

<?php

Html::footer();
