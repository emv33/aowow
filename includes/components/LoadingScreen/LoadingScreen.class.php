<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * aowow - custom
 * LoadingScreens.dbc, as copied by the `loadingscreens` setup step, and the maps that show each one:
 * Map.dbc LoadingScreenID, read from the dbc_map the `zones` step leaves behind. The images are the
 * ones simpleimg writes to static/images/wow/loadingscreens/, lowercased.
 */
class LoadingScreen
{
    private const string IMG_DIR = 'static/images/wow/loadingscreens/';

    // the width:height each version is shown stretched to, whatever the texture's own size
    public const array ASPECT      = [4, 3];
    public const array ASPECT_WIDE = [16, 10];

    /** every loading screen: id => [id, name, fileName, hasWideScreen] */
    public static function getAll() : array
    {
        return DB::Aowow()->selectAssoc('SELECT `id` AS ARRAY_KEY, `id`, `name`, `fileName`, `hasWideScreen` FROM ::loadingscreens ORDER BY `id` ASC') ?: [];
    }

    public static function get(int $id) : ?array
    {
        return DB::Aowow()->selectRow('SELECT `id`, `name`, `fileName`, `hasWideScreen` FROM ::loadingscreens WHERE `id` = %i', $id) ?: null;
    }

    /** the loading screen of a map, if it has one */
    public static function forMap(int $mapId) : ?array
    {
        if ($mapId < 0 || !self::hasMapTable())
            return null;

        return DB::Aowow()->selectRow('SELECT ls.`id`, ls.`name`, ls.`fileName`, ls.`hasWideScreen` FROM dbc_map m JOIN ::loadingscreens ls ON ls.`id` = m.`loadingScreenId` WHERE m.`id` = %i', $mapId) ?: null;
    }

    /** @return array loadingScreenId => [mapId => localized map name] */
    public static function getMaps(?int $id = null) : array
    {
        if (!self::hasMapTable())
            return [];

        $rows = DB::Aowow()->selectAssoc(
           'SELECT `id`, `loadingScreenId`, `name_loc0`, `name_loc'.Lang::getLocale()->value.'` AS "name" FROM dbc_map WHERE `loadingScreenId` '.($id === null ? '> 0' : '= %i').' ORDER BY `id` ASC',
            ...($id === null ? [] : [$id])
        ) ?: [];

        $out = [];
        foreach ($rows as $r)
            $out[(int)$r['loadingScreenId']][(int)$r['id']] = $r['name'] ?: $r['name_loc0'];

        return $out;
    }

    /** ZoneList conditions for the zones on the given maps, hiding sub-areas and unused zones as ?zones does */
    public static function zoneConditions(array $mapIds) : array
    {
        $conditions = [['mapIdBak', $mapIds ?: [-1]], ['parentArea', 0], ['id', 0, '>']];
        if (!User::canSee(U_GROUP_EMPLOYEE))
            $conditions[] = [['cuFlags', CUSTOM_EXCLUDE_FOR_LISTVIEW, '&'], 0];

        return $conditions;
    }

    /** @return array mapId => number of zones zoneConditions() lists for it */
    public static function zoneCounts() : array
    {
        return DB::Aowow()->selectCol(
           'SELECT `mapIdBak` AS ARRAY_KEY, COUNT(*) FROM ::zones WHERE `parentArea` = 0 AND `id` > 0 AND (`cuFlags` & %i) = 0 GROUP BY `mapIdBak`',
            User::canSee(U_GROUP_EMPLOYEE) ? 0 : CUSTOM_EXCLUDE_FOR_LISTVIEW
        ) ?: [];
    }

    /**
     * the url of the extracted image, or null if simpleimg has not written it
     * the widescreen version, which a screen flagged hasWideScreen has, is the same file with "Wide" appended
     */
    public static function imageUrl(array $screen, bool $wide = false) : ?string
    {
        if ($wide && !$screen['hasWideScreen'])
            return null;

        // Interface\Glues\LoadingScreens\LoadScreenDeadmines.blp -> loadscreendeadmines.jpg, loadscreendeadmineswide.jpg
        $base = strtolower(preg_replace('/\.blp$/i', '', substr(strrchr('\\'.$screen['fileName'], '\\'), 1)));
        if (!$base)
            return null;

        if ($wide)
            $base .= 'wide';

        if (!file_exists(self::IMG_DIR.$base.'.jpg'))
            return null;

        return Cfg::get('STATIC_URL').'/images/wow/loadingscreens/'.$base.'.jpg';
    }

    /** the internal name, or the file's when there is none */
    public static function name(array $screen) : string
    {
        return $screen['name'] ?: (substr(strrchr('\\'.$screen['fileName'], '\\'), 1) ?: 'Loading screen #'.$screen['id']);
    }

    private static function hasMapTable() : bool
    {
        static $has = null;

        return $has ??= (bool)DB::Aowow()->selectCell('SHOW TABLES LIKE %s', 'dbc_map');
    }
}

?>
