<?php

/**
 * Menu quản lý TS24 Asset Ownership.
 */
class PluginTs24assetownershipMenu extends CommonGLPI
{
    public static function getMenuName($nb = 0)
    {
        return __('TS24 Asset Ownership');
    }

    public static function getMenuContent()
    {
        $rightname = PluginTs24assetownershipRight::$rightname;

        if (!Session::haveRightsOr($rightname, [CREATE, UPDATE, PURGE])) {
            return false;
        }

        $url = '/plugins/ts24assetownership/front/manage.php';

        return [
            'title' => self::getMenuName(),
            'page'  => $url,
            'links' => [
                'search' => $url,
            ],
        ];
    }
}
