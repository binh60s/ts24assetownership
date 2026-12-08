<?php

/**
 * TS24 Asset Ownership
 *
 * Khai báo quyền riêng của plugin.
 */
class PluginTs24assetownershipRight extends CommonDBTM
{
    /**
     * Tên quyền lưu trong glpi_profilerights.
     */
    public static $rightname = 'plugin_ts24assetownership';

    /**
     * Các quyền được phép cấu hình trong Administration > Profiles.
     *
     * Không khai báo READ vì quyền xem kế thừa từ GLPI.
     */
    public function getRights($interface = 'central')
    {
        return [
            CREATE => __('Create'),
            UPDATE => __('Update'),
            PURGE  => __('Delete permanently'),
        ];
    }
}

