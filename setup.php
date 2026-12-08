<?php

/**
 * TS24 Asset Ownership
 *
 * Plugin phân loại quyền sở hữu và trạng thái kiểm kê tài sản.
 * Tương thích GLPI 10.0.x.
 */

define('PLUGIN_TS24ASSETOWNERSHIP_VERSION', '0.1.0');

/**
 * Khởi tạo plugin.
 */
function plugin_init_ts24assetownership()
{
    global $PLUGIN_HOOKS;

    // Plugin sử dụng CSRF token theo cơ chế của GLPI.
    $PLUGIN_HOOKS['csrf_compliant']['ts24assetownership'] = true;

    // Đăng ký class hiển thị tab phân quyền trong Profile.
    Plugin::registerClass(
        'PluginTs24assetownershipProfile',
        [
            'addtabon' => ['Profile'],
        ]
    );

    // Đăng ký class khai báo quyền riêng của plugin.
    Plugin::registerClass(
        'PluginTs24assetownershipRight'
    );
    // Trang quản lý phân loại tài sản.
    $PLUGIN_HOOKS['config_page']['ts24assetownership'] = 'front/manage.php';

    // Đăng ký menu trong mục Plugins.
    Plugin::registerClass(
        'PluginTs24assetownershipMenu'
    );

    $PLUGIN_HOOKS['menu_toadd']['ts24assetownership'] = [
        'admin' => 'PluginTs24assetownershipMenu',
    ];
}

/**
 * Thông tin plugin hiển thị trong GLPI.
 */
function plugin_version_ts24assetownership()
{
    return [
        'name'         => 'TS24 Asset Ownership',
        'version'      => PLUGIN_TS24ASSETOWNERSHIP_VERSION,
        'author'       => 'TS24',
        'license'      => 'GPLv2+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => '10.0.0',
                'max' => '10.1.0',
            ],
        ],
    ];
}

/**
 * Kiểm tra điều kiện trước khi cài đặt/kích hoạt.
 */
function plugin_ts24assetownership_check_prerequisites()
{
    if (!defined('GLPI_VERSION')) {
        return false;
    }

    if (version_compare(GLPI_VERSION, '10.0.0', '<')) {
        echo 'Plugin TS24 Asset Ownership yêu cầu GLPI 10.0.0 trở lên.';
        return false;
    }

    if (version_compare(GLPI_VERSION, '10.1.0', '>=')) {
        echo 'Plugin hiện được thiết kế cho GLPI 10.0.x.';
        return false;
    }

    return true;
}

/**
 * Kiểm tra cấu hình plugin.
 */
function plugin_ts24assetownership_check_config($verbose = false)
{
    return true;
}

