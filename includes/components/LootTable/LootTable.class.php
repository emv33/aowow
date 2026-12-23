<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * aowow - custom
 * The world DB's *_loot_template tables as entities of their own: every (table, Entry) is one loot table,
 * addressed as ?loot=<kind>.<entry>, e.g. ?loot=reference.24063. What owns an entry follows Loot's table
 * notes: creature_template lootid / pickpocketloot / skinloot, gameobject_template data1 (objects.lootId),
 * the item itself (item, prospecting, milling) or its DisenchantID, the spell, the mail template, the zone
 * fished in, and for reference_loot_template every row of any table naming it in `Reference`.
 */
class LootTable
{
    // kind => world table; the kind is the table's name without _loot_template
    public const array KINDS = array(
        'creature'      => Loot::CREATURE,
        'gameobject'    => Loot::GAMEOBJECT,
        'item'          => Loot::ITEM,
        'disenchant'    => Loot::DISENCHANT,
        'prospecting'   => Loot::PROSPECTING,
        'milling'       => Loot::MILLING,
        'pickpocketing' => Loot::PICKPOCKET,
        'skinning'      => Loot::SKINNING,
        'fishing'       => Loot::FISHING,
        'mail'          => Loot::MAIL,
        'spell'         => Loot::SPELL,
        'reference'     => Loot::REFERENCE
    );

    // kind => [Type, aowow table, column naming the entry]: the owners of an entry
    private const array OWNERS = array(
        'creature'      => [Type::NPC,    '::creature', 'lootId'],
        'pickpocketing' => [Type::NPC,    '::creature', 'pickpocketLootId'],
        'skinning'      => [Type::NPC,    '::creature', 'skinLootId'],
        'gameobject'    => [Type::OBJECT, '::objects',  'lootId'],
        'item'          => [Type::ITEM,   '::items',    'id'],
        'prospecting'   => [Type::ITEM,   '::items',    'id'],
        'milling'       => [Type::ITEM,   '::items',    'id'],
        'disenchant'    => [Type::ITEM,   '::items',    'disenchantId'],
        'spell'         => [Type::SPELL,  '::spell',    'id'],
        'fishing'       => [Type::ZONE,   '::zones',    'id'],
        'mail'          => [Type::MAIL,   '::mails',    'id']
    );

    public static function isAvailable(string $kind) : bool
    {
        static $known = [];

        if (!isset(self::KINDS[$kind]))
            return false;

        return $known[$kind] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', self::KINDS[$kind]);
    }

    /** "reference.24063" -> ['reference', 24063], or null */
    public static function parse(string $param) : ?array
    {
        if (!preg_match('/^([a-z]+)\.(\d+)$/', $param, $m) || !self::isAvailable($m[1]))
            return null;

        return [$m[1], (int)$m[2]];
    }

    /** the kind of the table a loot condition source (Conditions::SRC_*_LOOT_TEMPLATE) reads, or null for any other source */
    public static function kindForConditionSource(int $srcType) : ?string
    {
        foreach (self::KINDS as $kind => $table)
            if (Conditions::lootTableToConditionSource($table) == $srcType)
                return $kind;

        return null;
    }

    public static function url(string $kind, int $entry) : string
    {
        return '?loot='.$kind.'.'.$entry;
    }

    public static function kindName(string $kind) : string
    {
        return Lang::lootTable('kinds', $kind);
    }

    public static function name(string $kind, int $entry) : string
    {
        return self::kindName($kind).' #'.$entry;
    }

    /** markup for a link to the entry, or '' if the table has no rows for it - for the infobox of an owner */
    public static function link(string $kind, int $entry) : string
    {
        if (!$entry || !self::isAvailable($kind) || !DB::World()->selectCell('SELECT 1 FROM %n WHERE `Entry` = %i LIMIT 1', self::KINDS[$kind], $entry))
            return '';

        return '[url='.self::url($kind, $entry).']'.self::name($kind, $entry).'[/url]';
    }

    /** an infobox line linking the loot tables of an owner, given as [kind, entry] pairs, or null if none has rows */
    public static function infoboxLine(array ...$tables) : ?string
    {
        $links = array_filter(array_map(fn($t) => self::link(...$t), $tables));

        return $links ? Lang::lootTable('link').Lang::main('colon').implode(', ', $links) : null;
    }

    /**
     * every entry of a table
     *
     * @return array entry => [rows, items, references, owners]
     */
    public static function getEntries(string $kind) : array
    {
        if (!self::isAvailable($kind))
            return [];

        $rows = DB::World()->selectAssoc(
           'SELECT `Entry` AS ARRAY_KEY, COUNT(*) AS "rows", SUM(`Reference` = 0) AS "items", SUM(`Reference` > 0) AS "references" FROM %n GROUP BY `Entry` ORDER BY `Entry` ASC',
            self::KINDS[$kind]
        ) ?: [];

        $owners = self::ownerCounts($kind);
        foreach ($rows as $entry => &$r)
        {
            $r = array_map('intVal', $r);
            $r['owners'] = $owners[$entry] ?? 0;
        }

        return $rows;
    }

    /** [rows, items, references, owners] of one entry, or null if the table has no rows for it */
    public static function getEntry(string $kind, int $entry) : ?array
    {
        if (!self::isAvailable($kind))
            return null;

        $r = DB::World()->selectRow(
           'SELECT COUNT(*) AS "rows", SUM(`Reference` = 0) AS "items", SUM(`Reference` > 0) AS "references" FROM %n WHERE `Entry` = %i',
            self::KINDS[$kind], $entry
        );
        if (!$r || !$r['rows'])
            return null;

        $r = array_map('intVal', $r);

        if ($kind == 'reference')
            $r['owners'] = count(self::getParents($entry));
        else
        {
            [, $tbl, $col] = self::OWNERS[$kind];
            $r['owners'] = (int)DB::Aowow()->selectCell('SELECT COUNT(*) FROM '.$tbl.' WHERE %n = %i', $col, $entry);
        }

        return $r;
    }

    /** @return array entry => how many owners name it */
    private static function ownerCounts(string $kind) : array
    {
        if ($kind == 'reference')
        {
            $out = [];
            foreach (self::KINDS as $k => $tbl)
                if (self::isAvailable($k))
                    foreach (DB::World()->selectCol('SELECT `Reference` AS ARRAY_KEY, COUNT(DISTINCT `Entry`) FROM %n WHERE `Reference` > 0 GROUP BY `Reference`', $tbl) ?: [] as $ref => $n)
                        $out[$ref] = ($out[$ref] ?? 0) + $n;

            return $out;
        }

        [, $tbl, $col] = self::OWNERS[$kind];

        return DB::Aowow()->selectCol('SELECT %n AS ARRAY_KEY, COUNT(*) FROM '.$tbl.' WHERE %n > 0 GROUP BY %n', $col, $col, $col) ?: [];
    }

    /** [Type, conditions for its DBTypeList] of the owners of an entry; null for reference loot, see getParents() */
    public static function ownerConditions(string $kind, int $entry) : ?array
    {
        if (!isset(self::OWNERS[$kind]))
            return null;

        [$type, , $col] = self::OWNERS[$kind];

        return [$type, [[$col, $entry]]];
    }

    /**
     * the loot tables naming a reference entry
     *
     * @return array [[kind, entry, chance, maxCount, groupId], ..]
     */
    public static function getParents(int $refEntry) : array
    {
        $out = [];
        foreach (self::KINDS as $kind => $tbl)
            if (self::isAvailable($kind))
                foreach (DB::World()->selectAssoc('SELECT `Entry`, `Chance`, `MaxCount`, `GroupId` FROM %n WHERE `Reference` = %i ORDER BY `Entry` ASC', $tbl, $refEntry) ?: [] as $r)
                    $out[] = [$kind, (int)$r['Entry'], (float)$r['Chance'], (int)$r['MaxCount'], (int)$r['GroupId']];

        return $out;
    }

    /**
     * the reference entries a loot table names
     *
     * @return array [[entry, chance, maxCount, groupId], ..]
     */
    public static function getReferences(string $kind, int $entry) : array
    {
        $out = [];
        foreach (DB::World()->selectAssoc('SELECT `Reference`, `Chance`, `MaxCount`, `GroupId` FROM %n WHERE `Entry` = %i AND `Reference` > 0 ORDER BY `Reference` ASC', self::KINDS[$kind], $entry) ?: [] as $r)
            $out[] = [(int)$r['Reference'], (float)$r['Chance'], (int)$r['MaxCount'], (int)$r['GroupId']];

        return $out;
    }

    /** a listview row of the loottable template */
    public static function lvRow(string $kind, int $entry, array $counts = [], array $extra = []) : array
    {
        return array_merge(array(
            'id'    => $entry,
            'kind'  => $kind,
            'name'  => self::name($kind, $entry)
        ), $counts, $extra);
    }
}

?>
