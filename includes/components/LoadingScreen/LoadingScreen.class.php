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

    /**
     * the images of GLUES/LOADINGSCREENS/ that no LoadingScreens.dbc row names - the client ships them all the same
     * they come from the extracted folder, as simpleimg wrote it, there being no table of them
     *
     * @return array file base name => [id: 0, name, fileName, hasWideScreen: 0]
     */
    public static function getUnreferenced() : array
    {
        $named = [];
        foreach (self::getAll() as $ls)
            $named[self::baseName($ls['fileName'])] = 1;

        $out = [];
        foreach (glob(self::IMG_DIR.'*.jpg') ?: [] as $f)
        {
            $base = basename($f, '.jpg');
            // a widescreen version belongs to its standard one; one without a standard version stands for itself
            if (str_ends_with($base, 'wide'))
            {
                $std = substr($base, 0, -4);
                if (isset($named[$std]) || file_exists(self::IMG_DIR.$std.'.jpg'))
                    continue;
            }

            if (!isset($named[$base]))
                $out[$base] = ['id' => 0, 'name' => '', 'fileName' => $base, 'hasWideScreen' => 0];
        }

        ksort($out);

        return $out;
    }

    /** the entry standing for the maps Map.dbc gives no LoadingScreenID: which image the client shows for them is not in its data */
    public static function none() : array
    {
        return ['id' => 0, 'name' => Lang::loadingScreen('noneDefined'), 'fileName' => '', 'hasWideScreen' => 0];
    }

    /** the loading screen of a map, none() if Map.dbc gives it none, null for a map Map.dbc does not have */
    public static function forMap(int $mapId) : ?array
    {
        if ($mapId < 0 || !self::hasMapTable())
            return null;

        $row = DB::Aowow()->selectRow('SELECT m.`loadingScreenId`, ls.`id`, ls.`name`, ls.`fileName`, ls.`hasWideScreen` FROM dbc_map m LEFT JOIN ::loadingscreens ls ON ls.`id` = m.`loadingScreenId` WHERE m.`id` = %i', $mapId);
        if (!$row)
            return null;

        if (!$row['id'])
            return self::none();

        unset($row['loadingScreenId']);

        return $row;
    }

    /** @return array loadingScreenId => [mapId => localized map name]; 0 holds the maps without one */
    public static function getMaps(?int $id = null) : array
    {
        if (!self::hasMapTable())
            return [];

        $rows = DB::Aowow()->selectAssoc(
           'SELECT `id`, `loadingScreenId`, `name_loc0`, `name_loc'.Lang::getLocale()->value.'` AS "name" FROM dbc_map'.($id === null ? '' : ' WHERE `loadingScreenId` = %i').' ORDER BY `id` ASC',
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
     * the widescreen version is the same file with "Wide" appended; it is shown whenever the client has one, flagged
     * hasWideScreen or not
     */
    public static function imageUrl(array $screen, bool $wide = false) : ?string
    {
        if (!($base = self::baseName($screen['fileName'])))
            return null;

        if ($wide)
            $base .= 'wide';

        if (!file_exists(self::IMG_DIR.$base.'.jpg'))
            return null;

        return Cfg::get('STATIC_URL').'/images/wow/loadingscreens/'.$base.'.jpg';
    }

    /** Interface\Glues\LoadingScreens\LoadScreenDeadmines.blp -> loadscreendeadmines, as simpleimg names the image */
    private static function baseName(string $fileName) : string
    {
        return strtolower(preg_replace('/\.(blp|jpg)$/i', '', substr(strrchr('\\'.$fileName, '\\'), 1)));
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
