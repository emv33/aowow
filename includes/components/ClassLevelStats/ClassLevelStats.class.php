<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * aowow - custom
 * The per level tables ObjectMgr::LoadPlayerInfo() reads for a character: player_classlevelstats (base health
 * and mana per class and level), player_levelstats (the five attributes per race, class and level) and
 * player_xp_for_level (the experience to the next level). A class and level is addressed as
 * ?classlevelstat=<class>.<level>.
 */
class ClassLevelStats
{
    public static function isAvailable() : bool
    {
        return self::hasTable('player_classlevelstats');
    }

    /** "8.80" -> [8, 80], or null if player_classlevelstats has no such row */
    public static function parse(string $param) : ?array
    {
        if (!preg_match('/^(\d+)\.(\d+)$/', $param, $m) || !self::isAvailable())
            return null;

        [, $class, $level] = array_map('intVal', $m);

        return self::get($class, $level) ? [$class, $level] : null;
    }

    public static function url(int $class, int $level) : string
    {
        return '?classlevelstat='.$class.'.'.$level;
    }

    /** @return array [[class, level, baseHp, baseMana], ..] by class, then level */
    public static function getAll() : array
    {
        if (!self::isAvailable())
            return [];

        $out = [];
        foreach (DB::World()->selectAssoc('SELECT `class`, `level`, `basehp`, `basemana` FROM player_classlevelstats ORDER BY `class` ASC, `level` ASC') ?: [] as $r)
            $out[] = array_map('intVal', array_values($r));

        return $out;
    }

    /** [baseHp, baseMana] or null */
    public static function get(int $class, int $level) : ?array
    {
        $r = DB::World()->selectRow('SELECT `basehp`, `basemana` FROM player_classlevelstats WHERE `class` = %i AND `level` = %i', $class, $level);

        return $r ? array_map('intVal', array_values($r)) : null;
    }

    /** @return array level => experience to the next one */
    public static function xp() : array
    {
        static $xp = null;

        if ($xp !== null)
            return $xp;

        $xp = [];
        if (self::hasTable('player_xp_for_level'))
            foreach (DB::World()->selectAssoc('SELECT * FROM player_xp_for_level') ?: [] as $r)
            {
                $r = array_change_key_case($r, CASE_LOWER);   // `Level` / `Experience`, older cores `lvl` / `xp_for_next_level`
                if ($lv = (int)($r['level'] ?? $r['lvl'] ?? 0))
                    $xp[$lv] = (int)($r['experience'] ?? $r['xp_for_next_level'] ?? 0);
            }

        return $xp;
    }

    /** @return array raceId => [str, agi, sta, int, spi] of a class at a level */
    public static function attributes(int $class, int $level) : array
    {
        if (!self::hasTable('player_levelstats'))
            return [];

        $out = [];
        foreach (DB::World()->selectAssoc('SELECT `race`, `str`, `agi`, `sta`, `inte`, `spi` FROM player_levelstats WHERE `class` = %i AND `level` = %i ORDER BY `race` ASC', $class, $level) ?: [] as $r)
            $out[(int)$r['race']] = array_map('intVal', [$r['str'], $r['agi'], $r['sta'], $r['inte'], $r['spi']]);

        return $out;
    }

    /** the lowest and highest level a class has rows for */
    public static function levelRange(int $class) : array
    {
        $r = DB::World()->selectRow('SELECT MIN(`level`) AS "min", MAX(`level`) AS "max" FROM player_classlevelstats WHERE `class` = %i', $class);

        return [(int)($r['min'] ?? 0), (int)($r['max'] ?? 0)];
    }

    private static function hasTable(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }
}

?>
