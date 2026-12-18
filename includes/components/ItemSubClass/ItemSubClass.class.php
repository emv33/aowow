<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * aowow - custom
 * ItemSubClass.dbc - every class / subclass pair an item can carry, addressed as "<class>.<subclass>" like
 * ?items= addresses them. The names are the ones Lang::item('subClass') already holds for that table; the
 * items are matched by their item_template class / subclass (classBak / subClassBak), not by the
 * categories aowow regroups them into.
 */
class ItemSubClass
{
    /** @return array class => [subClass => name] */
    public static function getAll() : array
    {
        $out = [];
        foreach (Lang::item('subClass') as $class => [, $subs])
            foreach ($subs as $sub => $name)
                if ($name !== null)
                    $out[$class][$sub] = self::name($class, $sub);

        return $out;
    }

    /** "2.0" -> [2, 0], or null if it names no ItemSubClass.dbc row */
    public static function parse(string $param) : ?array
    {
        if (!preg_match('/^(\d+)\.(\d+)$/', $param, $m))
            return null;

        [, $class, $sub] = array_map('intVal', $m);

        return isset(self::getAll()[$class][$sub]) ? [$class, $sub] : null;
    }

    /** the verbose name of a weapon or armor type (One-Handed Axes), else the short one the tooltip shows */
    public static function name(int $class, int $sub) : string
    {
        $verbose = match ($class)
        {
            ITEM_CLASS_WEAPON => Lang::spell('weaponSubClass')[$sub] ?? null,
            ITEM_CLASS_ARMOR  => Lang::spell('armorSubClass')[$sub]  ?? null,
            default           => null
        };

        return $verbose ?? (Lang::item('subClass', $class, 1)[$sub] ?? '');
    }

    public static function className(int $class) : string
    {
        return Lang::item('subClass', $class, 0) ?? '';
    }

    public static function url(int $class, int $sub) : string
    {
        return '?itemsubclass='.$class.'.'.$sub;
    }

    /** @return array class => [subClass => number of items] */
    public static function itemCounts() : array
    {
        $out = [];
        foreach (DB::Aowow()->selectAssoc('SELECT `classBak`, `subClassBak`, COUNT(*) AS "n" FROM ::items GROUP BY `classBak`, `subClassBak`') ?: [] as $r)
            $out[$r['classBak']][$r['subClassBak']] = (int)$r['n'];

        return $out;
    }

    /** ItemList conditions for the items of a subclass */
    public static function itemConditions(int $class, int $sub) : array
    {
        return [['classBak', $class], ['subClassBak', $sub]];
    }

    /**
     * SpellList conditions for the spells that need an item of the subclass, as Item::IsFitToSpellRequirements()
     * matches them: the class named and the subclass in the mask (a mask of 0 takes any subclass and is left out)
     */
    public static function spellConditions(int $class, int $sub) : array
    {
        return [['equippedItemClass', $class], ['equippedItemSubClassMask', 1 << $sub, '&']];
    }

    /**
     * the skill line spells with SPELL_EFFECT_PROFICIENCY granting each subclass - the ones teaching the weapon
     * or armor skill (Axes, Plate Mail, ..)
     *
     * @return array class => [subClass => [spellId => [name, icon]]]
     */
    public static function proficiencies() : array
    {
        $rows = DB::Aowow()->selectAssoc(
           'SELECT s.`id`, `equippedItemClass`, `equippedItemSubClassMask`, s.`name_loc0`, s.`name_loc'.Lang::getLocale()->value.'` AS "name", ic.`name` AS "icon"
            FROM   ::spell s
            LEFT JOIN ::icons ic ON ic.`id` = s.`iconId`
            WHERE  `skillLine1` > 0 AND `equippedItemClass` >= 0 AND `equippedItemSubClassMask` <> 0 AND (`effect1Id` = %i OR `effect2Id` = %i OR `effect3Id` = %i)
            ORDER BY s.`id` ASC',
            SPELL_EFFECT_PROFICIENCY, SPELL_EFFECT_PROFICIENCY, SPELL_EFFECT_PROFICIENCY
        ) ?: [];

        $out = [];
        foreach ($rows as $r)
            foreach (Util::mask2bits((int)$r['equippedItemSubClassMask']) as $sub)
                $out[$r['equippedItemClass']][$sub][$r['id']] = [$r['name'] ?: $r['name_loc0'], $r['icon'] ?: DEFAULT_ICON];

        return $out;
    }

    /**
     * the classes able to learn a weapon or armor type, from the proficiencies the classes step reads into
     * weaponTypeMask / armorTypeMask
     *
     * @return array class => [subClass => [classId => 1]]
     */
    public static function charClasses() : array
    {
        $out = [];
        foreach (DB::Aowow()->selectAssoc('SELECT `id`, `weaponTypeMask`, `armorTypeMask` FROM ::classes') ?: [] as $r)
        {
            foreach (Util::mask2bits((int)$r['weaponTypeMask']) as $sub)
                $out[ITEM_CLASS_WEAPON][$sub][$r['id']] = 1;
            foreach (Util::mask2bits((int)$r['armorTypeMask']) as $sub)
                $out[ITEM_CLASS_ARMOR][$sub][$r['id']] = 1;
        }

        return $out;
    }
}

?>
