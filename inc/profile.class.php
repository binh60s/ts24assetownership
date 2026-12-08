<?php

/**
 * TS24 Asset Ownership
 *
 * Hiển thị tab phân quyền của plugin trong Administration > Profiles.
 */
class PluginTs24assetownershipProfile extends CommonDBTM
{
    /**
     * Class này sử dụng quyền quản trị Profile của GLPI.
     */
    public static $rightname = 'profile';

    /**
     * Tên hiển thị.
     */
    public static function getTypeName($nb = 0)
    {
        return __('TS24 Asset Ownership');
    }

    /**
     * Đăng ký tên tab trong trang Profile.
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !$withtemplate
            && $item instanceof Profile
            && $item->getField('id') > 0
        ) {
            return self::createTabEntry(self::getTypeName());
        }

        return '';
    }

    /**
     * Hiển thị nội dung tab.
     */
    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ) {
        if (
            $item instanceof Profile
            && $item->getField('id') > 0
        ) {
            return self::showForProfile($item->getID());
        }

        return true;
    }

    /**
     * Khai báo quyền riêng của plugin với GLPI.
     */
    public static function getAllRights($all = false)
    {
        return [
            [
                'itemtype' => PluginTs24assetownershipRight::class,
                'label'    => self::getTypeName(),
                'field'    => PluginTs24assetownershipRight::$rightname,
            ],
        ];
    }

    /**
     * Hiển thị các quyền CREATE / UPDATE / PURGE của Profile.
     */
    public static function showForProfile($profiles_id)
    {
        global $CFG_GLPI;

        // Chỉ người có quyền quản trị Profile mới được thay đổi quyền.
        if (!Session::haveRight('profile', UPDATE)) {
            echo "<div class='alert alert-warning'>";
            echo htmlspecialchars(
                __('You do not have permission to update profiles.'),
                ENT_QUOTES,
                'UTF-8'
            );
            echo "</div>";

            return false;
        }

        $profile = new Profile();

        if (!$profile->getFromDB((int) $profiles_id)) {
            return false;
        }

        // Lấy quyền riêng của plugin.
        $rightname = PluginTs24assetownershipRight::$rightname;

        $rights = ProfileRight::getProfileRights(
            (int) $profiles_id,
            [$rightname]
        );

        $current = isset($rights[$rightname])
            ? (int) $rights[$rightname]
            : 0;

        $actions = [
            CREATE => 'CREATE',
            UPDATE => 'UPDATE',
            PURGE  => 'PURGE',
        ];

        $action = rtrim($CFG_GLPI['root_doc'], '/')
            . '/plugins/ts24assetownership/front/save_rights.php';

        echo "<div class='firstbloc'>";

        echo "<form method='post' action='"
            . htmlspecialchars($action, ENT_QUOTES, 'UTF-8')
            . "'>";

        echo "<input type='hidden' name='profiles_id' value='"
            . (int) $profiles_id
            . "'>";

        echo "<table class='tab_cadre_fixe'>";

        echo "<tr><th colspan='2'>"
            . htmlspecialchars(
                self::getTypeName(),
                ENT_QUOTES,
                'UTF-8'
            )
            . "</th></tr>";

        foreach ($actions as $bit => $label) {
            $checked = (($current & $bit) === $bit)
                ? ' checked'
                : '';

            echo "<tr>";

            echo "<td>"
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . "</td>";

            echo "<td>";
            echo "<input type='checkbox' name='rights[]' value='"
                . (int) $bit
                . "'"
                . $checked
                . ">";
            echo "</td>";

            echo "</tr>";
        }

        echo "<tr><td colspan='2' class='center'>";
        echo "<button type='submit' class='btn btn-primary' name='update' value='1'>";
        echo htmlspecialchars(__('Save'), ENT_QUOTES, 'UTF-8');
        echo "</button>";
        echo "</td></tr>";

        echo "</table>";

        Html::closeForm();

        echo "</div>";

        return true;
    }
}

