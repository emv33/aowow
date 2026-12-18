<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * aowow - custom
 * trinity_string - the texts the server itself sends (command replies, system messages, channel name
 * parts, ..), read by ObjectMgr::LoadTrinityStrings(): content_default and one column per client locale,
 * content_loc1 .. 8 in LocaleConstant order.
 */
class ServerString
{
    // LocaleConstant => name; the site's own locales are among them
    public const array LOCALES = array(
        0 => 'enUS', 1 => 'koKR', 2 => 'frFR', 3 => 'deDE', 4 => 'zhCN', 5 => 'zhTW', 6 => 'esES', 7 => 'esMX', 8 => 'ruRU'
    );

    public static function isAvailable() : bool
    {
        static $has = null;

        return $has ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', 'trinity_string');
    }

    /** @return array entry => text in the page's locale, the default one where it has none */
    public static function getAll() : array
    {
        if (!self::isAvailable())
            return [];

        $loc  = Lang::getLocale()->value;
        $cols = $loc ? 'IFNULL(NULLIF(`content_loc'.$loc.'`, \'\'), `content_default`)' : '`content_default`';

        return DB::World()->selectCol('SELECT `entry` AS ARRAY_KEY, '.$cols.' FROM trinity_string ORDER BY `entry` ASC') ?: [];
    }

    /** @return ?array LocaleConstant => text, the locales without one left out */
    public static function get(int $entry) : ?array
    {
        if (!self::isAvailable() || !($row = DB::World()->selectRow('SELECT * FROM trinity_string WHERE `entry` = %i', $entry)))
            return null;

        $out = [0 => (string)$row['content_default']];
        for ($i = 1; $i <= 8; $i++)
            if (($row['content_loc'.$i] ?? '') !== '' && $row['content_loc'.$i] !== null)
                $out[$i] = $row['content_loc'.$i];

        return $out;
    }

    public static function url(int $entry) : string
    {
        return '?serverstring='.$entry;
    }
}

?>
