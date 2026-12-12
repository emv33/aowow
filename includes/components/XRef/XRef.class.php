<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * What else in the world DB points at this entity.
 *
 * Detail pages answer "what does this thing do" well and "what mentions this thing" barely at all.
 * The conditions system is the exception - every page that can be a condition value already runs
 * Conditions::getByCondition() - so nothing here repeats it.
 *
 * Everything is read from DB::World() live and every table is checked before it is touched.
 */
class XRef
{
    private const string BASE_CSS = <<<CSS
        #xref-generic .grid { clear:left; display: grid; grid-template-columns: 200px auto; }
        #xref-generic .grid thead,
        #xref-generic .grid tbody,
        #xref-generic .grid tr { display: contents; }
    CSS;

    // enum LinkedRespawnType - the name reads dependent_TO_master, so `guid` waits on `linkedGuid`
    private const int CREATURE_TO_CREATURE = 0;
    private const int CREATURE_TO_GO       = 1;
    private const int GO_TO_GO             = 2;
    private const int GO_TO_CREATURE       = 3;

    private ?array $guids    = null;                        // spawns of this entity, looked up at most once
    private array $rows      = [];                          // [label, value]
    private array $jsGlobals = [];

    public function __construct(public readonly int $type, public readonly int $typeId) { }

    private static function hasTable(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    private function add(string $label, array $links) : void
    {
        if ($links)
            $this->rows[] = [$label, Lang::concat($links, Lang::CONCAT_NONE)];
    }

    /** [Type => ids[]] as a list of markup links, registering the globals each one needs */
    private function linksFor(array $byType) : array
    {
        $out = [];
        foreach ($byType as $type => $ids)
        {
            // a failed lookup answers null rather than an empty list, so it is not mapped over
            foreach (array_unique(array_filter(array_map('intVal', $ids ?? []))) as $id)
            {
                // not every type has a markup tag of its own
                if ($tag = Markup::getTagForType($type))
                {
                    $this->jsGlobals[$type][$id] = $id;
                    $out[] = '['.$tag.'='.$id.']';
                }
                else if ($type == Type::AREATRIGGER)
                    $out[] = '[url=?areatrigger='.$id.']'.Lang::areatrigger('unnamed', [$id]).'[/url]';
            }
        }

        return $out;
    }

    /**
     * every SmartAI script that names this entity in an event, action or target parameter
     * the four hand written getOwnerOf* lookups only ever covered summons, casts and sounds
     */
    private function smartAI() : void
    {
        $this->add(Lang::xRef('smartAI'), $this->linksFor(SmartAI::getOwnerOfReference($this->type, $this->typeId)));
    }

    /**
     * `creature_summon_groups` - who this creature is a member of someone else's summon group
     * links to the group's own ?summongroup= page rather than straight to the summoner - the
     * group is the actual unit of "summoned together", and the page names the summoner anyway
     */
    private function summonedBy() : void
    {
        if ($this->type != Type::NPC || !self::hasTable('creature_summon_groups'))
            return;

        $rows = DB::World()->selectAssoc(
           'SELECT DISTINCT `summonerId`, `summonerType`, `groupId` FROM creature_summon_groups WHERE `entry` = %i',
            $this->typeId
        ) ?: [];

        $links = [];
        foreach ($rows as $r)
        {
            $sType = (int)$r['summonerType'];
            $sId   = (int)$r['summonerId'];

            if ($label = self::summonerLabel($sType, $sId))
                $links[] = self::summonGroupUrl($sType, $sId, (int)$r['groupId'], $label);
        }

        $this->add(Lang::xRef('summonedBy'), $links);
    }

    /**
     * `creature_summon_groups` read forwards - the summon groups this creature/object is the
     * summoner of; `entry` is always a creature, so no gameobject case is possible there
     *
     * links to each group's own ?summongroup= page rather than every individual member - a
     * summoner with several groups (or one group with many members) turned this into an
     * unreadable wall of npc links otherwise
     */
    private function summons() : void
    {
        if (!in_array($this->type, [Type::NPC, Type::OBJECT]) || !self::hasTable('creature_summon_groups'))
            return;

        $summonerType = $this->type == Type::NPC ? SUMMONER_TYPE_CREATURE : SUMMONER_TYPE_GAMEOBJECT;

        $groupIds = DB::World()->selectCol(
            'SELECT DISTINCT `groupId` FROM creature_summon_groups WHERE `summonerId` = %i AND `summonerType` = %i',
            $this->typeId, $summonerType
        ) ?: [];

        $links = [];
        foreach ($groupIds as $gId)
            $links[] = self::summonGroupUrl($summonerType, $this->typeId, (int)$gId, Lang::xRef('unnamedGroup', [(int)$gId]));

        $this->add(Lang::xRef('summons'), $links);
    }

    /** a raw [url=] link to a summon group's own page - the table has no Type:: tag of its own */
    private static function summonGroupUrl(int $summonerType, int $summonerId, int $groupId, string $label) : string
    {
        return '[url=?summongroup='.$summonerType.':'.$summonerId.':'.$groupId.']'.$label.'[/url]';
    }

    /** display name for a summon group's owner; null for an unrecognized summonerType */
    private static function summonerLabel(int $summonerType, int $summonerId) : ?string
    {
        return match ($summonerType)
        {
            SUMMONER_TYPE_CREATURE   => (string)(CreatureList::getName($summonerId) ?? ('#'.$summonerId)),
            SUMMONER_TYPE_GAMEOBJECT => (string)(GameObjectList::getName($summonerId) ?? ('#'.$summonerId)),
            SUMMONER_TYPE_MAP        => self::mapName($summonerId),
            default                  => null
        };
    }

    /** SUMMONER_TYPE_MAP has no owning entity - name the map instead, same fallback graveyards.php uses */
    private static function mapName(int $mapId) : string
    {
        if (DB::Aowow()->selectCell('SHOW TABLES LIKE %s', 'dbc_map'))
        {
            $name = DB::Aowow()->selectCell('SELECT `name_loc'.Lang::getLocale()->value.'` FROM dbc_map WHERE `id` = %i', $mapId);
            if ($name !== null && $name !== '')
                return (string)$name;
        }

        return match ($mapId)
        {
            0   => Lang::maps('EasternKingdoms'),
            1   => Lang::maps('Kalimdor'),
            530 => Lang::maps('Outland'),
            571 => Lang::maps('Northrend'),
            default => '#'.$mapId
        };
    }

    /**
     * `vehicle_accessory` - the vehicle this creature rides on, seated by spawn rather than by entry
     * the by-entry table is already in the infobox, so only vehicles that exist nowhere else are
     * listed here
     */
    private function ridesOn() : void
    {
        if ($this->type != Type::NPC || !self::hasTable('vehicle_accessory'))
            return;

        $ids = DB::World()->selectCol(
           'SELECT c.`id` FROM vehicle_accessory va JOIN creature c ON c.`guid` = va.`guid` WHERE va.`accessory_entry` = %i',
            $this->typeId
        ) ?: [];

        if ($ids && self::hasTable('vehicle_template_accessory'))
            $ids = array_diff($ids, DB::World()->selectCol('SELECT `entry` FROM vehicle_template_accessory WHERE `accessory_entry` = %i', $this->typeId) ?: []);

        $this->add(Lang::xRef('ridesOn'), $this->linksFor([Type::NPC => $ids]));
    }

    /** every spawn of this creature or object, as both spawn tables below are keyed by guid */
    private function ownGuids() : array
    {
        return $this->guids ??= array_map('intVal', ($this->type == Type::NPC
            ? DB::World()->selectCol('SELECT `guid` FROM creature WHERE `id` = %i', $this->typeId)
            : DB::World()->selectCol('SELECT `guid` FROM gameobject WHERE `id` = %i', $this->typeId)) ?: []);
    }

    /** `spawn_group` - the groups this entity's spawns are part of; a group has no page to link to */
    private function spawnGroups() : void
    {
        if (($this->type != Type::NPC && $this->type != Type::OBJECT) || !self::hasTable('spawn_group'))
            return;

        if (!($guids = $this->ownGuids()))
            return;

        $rows = DB::World()->selectAssoc(
           'SELECT   sg.`groupId`, sgt.`GroupName`
            FROM     spawn_group sg
            LEFT JOIN spawn_group_template sgt ON sgt.`groupId` = sg.`groupId`
            WHERE    sg.`spawnType` = %i AND sg.`spawnId` IN %in
            GROUP BY sg.`groupId`, sgt.`GroupName`',
            $this->type == Type::NPC ? SUMMONER_TYPE_CREATURE : SUMMONER_TYPE_GAMEOBJECT, array_map('intVal', $guids)
        ) ?: [];

        // `instance_spawn_groups` - InstanceScript::UpdateSpawnGroups() turns a group on or off by boss state; the boss is the
        // script's own index, which nothing in the DB maps to a creature
        $rules = [];
        if ($rows && self::hasTable('instance_spawn_groups'))
        {
            $isg = DB::World()->selectAssoc(
               'SELECT `spawnGroupId`, `instanceMapId`, `bossStateId`, `bossStates`, `flags` FROM instance_spawn_groups WHERE `spawnGroupId` IN %in ORDER BY `bossStateId`',
                array_map('intVal', array_column($rows, 'groupId'))
            ) ?: [];

            $zones = $isg ? DB::Aowow()->selectCol('SELECT `mapIdBak` AS ARRAY_KEY, `id` FROM ::zones WHERE `mapIdBak` IN %in AND `parentArea` = 0', array_unique(array_column($isg, 'instanceMapId'))) : [];

            foreach ($isg as $r)
            {
                // FLAG_ACTIVATE_SPAWN / FLAG_BLOCK_SPAWN; neither set does nothing
                if (!($action = Lang::exist('xRef', 'instActions', (string)($r['flags'] & 0x3))))
                    continue;

                $states = [];
                foreach (Lang::xRef('bossStates') as $i => $str)
                    if ($r['bossStates'] & (1 << $i))
                        $states[] = $str;

                if ($zoneId = $zones[$r['instanceMapId']] ?? 0)
                {
                    $this->jsGlobals[Type::ZONE][$zoneId] = $zoneId;
                    $where = '[zone='.$zoneId.']';
                }
                else
                    $where = WorldPosition::getMapNames([$r['instanceMapId']])[$r['instanceMapId']] ?? '#'.$r['instanceMapId'];

                $rule = Lang::xRef('instSpawn', [$action, $r['bossStateId'], $where, Lang::concat($states, Lang::CONCAT_OR)]);
                if ($_ = Lang::exist('xRef', 'factionOnly', (string)($r['flags'] & 0xC)))
                    $rule .= Lang::main('parensFmt', ['', $_]);

                $rules[$r['spawnGroupId']][] = $rule;
            }
        }

        $out = [];
        foreach ($rows as $r)
        {
            // no escaping: the name is substituted into markup, and Markup::cleanText() json_encodes the whole body
            $name = $r['GroupName'] ?: Lang::xRef('unnamedGroup', [(int)$r['groupId']]);
            if ($_ = $rules[$r['groupId']] ?? [])
                $name .= Lang::main('parensFmt', ['', implode('; ', $_)]);

            $out[] = $name;
        }

        $this->add(Lang::xRef('spawnGroup'), $out);
    }

    /**
     * `linked_respawn` - spawns whose respawn is tied to another spawn's, read nowhere until now
     *
     * an instance ties its trash to the boss through this table, so a creature that only comes back
     * once something else dies looked exactly like one on a plain timer
     */
    private function linkedRespawn() : void
    {
        if (($this->type != Type::NPC && $this->type != Type::OBJECT) || !self::hasTable('linked_respawn'))
            return;

        $isNPC = $this->type == Type::NPC;
        $guids = $this->ownGuids();
        if (!$guids)
            return;

        // which end of the link our own spawns sit on decides both the row filter and what the other end is
        $waitsOn  = $isNPC ? [self::CREATURE_TO_CREATURE => Type::NPC, self::CREATURE_TO_GO => Type::OBJECT]
                           : [self::GO_TO_GO => Type::OBJECT, self::GO_TO_CREATURE => Type::NPC];
        $waitedOn = $isNPC ? [self::CREATURE_TO_CREATURE => Type::NPC, self::GO_TO_CREATURE => Type::OBJECT]
                           : [self::CREATURE_TO_GO => Type::NPC, self::GO_TO_GO => Type::OBJECT];

        foreach ([['linkedGuid', 'guid', $waitsOn, 'respawnsWith'], ['guid', 'linkedGuid', $waitedOn, 'respawnGates']] as [$take, $match, $types, $label])
        {
            $rows = DB::World()->selectAssoc(
               'SELECT `'.$take.'` AS "guid", `linkType` FROM linked_respawn WHERE `'.$match.'` IN %in AND `linkType` IN %in',
                $guids, array_keys($types)
            ) ?: [];

            $byGuid = [];
            foreach ($rows as $r)
                $byGuid[$types[(int)$r['linkType']]][] = (int)$r['guid'];

            $byType = [];
            foreach ($byGuid as $type => $ids)
                $byType[$type] = $type == Type::NPC
                               ? DB::World()->selectCol('SELECT `id` FROM creature WHERE `guid` IN %in', $ids)
                               : DB::World()->selectCol('SELECT `id` FROM gameobject WHERE `guid` IN %in', $ids);

            $this->add(Lang::xRef($label), $this->linksFor($byType));
        }
    }

    /**
     * `creature_formations` read backwards - who follows this creature
     * the forward direction (this creature follows a leader) is in the npc infobox already
     */
    private function leadsFormation() : void
    {
        if ($this->type != Type::NPC || !self::hasTable('creature_formations'))
            return;

        $ids = DB::World()->selectCol(
           'SELECT mc.`id`
            FROM   creature_formations cf
            JOIN   creature mc ON mc.`guid` = cf.`memberGUID`
            JOIN   creature lc ON lc.`guid` = cf.`leaderGUID`
            WHERE  lc.`id` = %i AND lc.`id` <> mc.`id`',
            $this->typeId
        ) ?: [];

        $this->add(Lang::xRef('leadsFormation'), $this->linksFor([Type::NPC => $ids]));
    }

    /**
     * CharStartOutfit.dbc and `playercreateinfo_item` read backwards - who starts out with this item
     * the forward direction is the "Starting out" block on the race and class pages
     */
    private function startingItem() : void
    {
        if ($this->type != Type::ITEM)
            return;

        $pairs = StartOutfit::pairsForItem($this->typeId);

        foreach (['outfit' => 'startOutfit', 'extra' => 'startItem'] as $key => $label)
        {
            $byClass = [];
            foreach ($pairs[$key] as [$race, $class])
                $byClass[$class][] = $race;

            // a class every race of which gets the item is named alone
            $links = [];
            $split = false;
            foreach ($byClass as $class => $races)
            {
                $this->jsGlobals[Type::CHR_CLASS][$class] = $class;

                if (!array_diff($pairs['all'][$class], $races))
                {
                    $links[] = '[class='.$class.']';
                    continue;
                }

                foreach ($races as $race)
                    $this->jsGlobals[Type::CHR_RACE][$race] = $race;

                $links[] = '[class='.$class.'] ('.Lang::concat(array_map(fn($r) => '[race='.$r.']', $races), Lang::CONCAT_NONE).')';
                $split   = true;
            }

            // race lists in parentheses read as one run-on list when comma joined, so those go one class per line
            if ($split)
                $this->rows[] = [Lang::xRef($label), implode('[br]', $links)];
            else
                $this->add(Lang::xRef($label), $links);
        }
    }

    /**
     * shapeshift forms - ?form links out to these through its tabs; this is the way back
     *   spell: a form's PresetSpellID, a spell the core casts on entering a form, a form it may also be used in
     *   item / npc: the forms its spells enter
     */
    private function shapeshiftForms() : void
    {
        if (!ShapeshiftForm::hasTable())
            return;

        $link = ShapeshiftForm::link(...);

        if ($this->type == Type::SPELL)
        {
            $this->add(Lang::xRef('formAbility'), array_map($link, ShapeshiftForm::formsWithAbility($this->typeId)));

            $boosts = [];
            foreach (ShapeshiftForm::formsWithBoost($this->typeId) as $form => $conditional)
                $boosts[] = $link($form).($conditional ? ' [span class=q0]('.Lang::xRef('formHotW').')[/span]' : '');
            $this->add(Lang::xRef('formBoost'), $boosts);

            // the spell page's own Stances line skips these - SPELL_ATTR2_NOT_NEED_SHAPESHIFT makes the forms optional, not required
            $s = DB::Aowow()->selectRow('SELECT `stanceMask`, `attributes2` FROM ::spell WHERE `id` = %i', $this->typeId);
            if ($s && $s['stanceMask'] && ($s['attributes2'] & SPELL_ATTR2_NOT_NEED_SHAPESHIFT))
                $this->add(Lang::xRef('formAlsoUsable'), array_map($link, array_filter(array_keys(ShapeshiftForm::getRows()), fn($f) => $s['stanceMask'] & ShapeshiftForm::stanceBit($f))));

            return;
        }

        $spells = [];
        if ($this->type == Type::ITEM)
        {
            $row = DB::Aowow()->selectRow('SELECT * FROM ::items WHERE `id` = %i', $this->typeId) ?: [];
            for ($i = 1; $i <= 5; $i++)
                if (($row['spellId'.$i] ?? 0) > 0 && $row['spellTrigger'.$i] != SPELL_TRIGGER_LEARN)
                    $spells[] = $row['spellId'.$i];
        }
        else if ($this->type == Type::NPC)
        {
            $row = DB::Aowow()->selectRow('SELECT `spell1`, `spell2`, `spell3`, `spell4`, `spell5`, `spell6`, `spell7`, `spell8` FROM ::creature WHERE `id` = %i', $this->typeId) ?: [];
            $spells = array_values($row);

            if (self::hasTable('creature_template_addon') && ($auras = DB::World()->selectCell('SELECT `auras` FROM creature_template_addon WHERE `entry` = %i', $this->typeId)))
                $spells = array_merge($spells, preg_split('/\s+/', trim($auras)));
        }
        else
            return;

        $this->add(Lang::xRef('formEnters'), array_map($link, ShapeshiftForm::formsEnteredBy($spells)));
    }

    /**
     * `disables` - DisableMgr turns the entity off; the table was only ever folded into CUSTOM_DISABLED,
     * its flags, params and comment were shown nowhere
     *
     * @param  array $pairs  [DISABLE_TYPE_*, entry][]
     * @return string[]      one markup line per row
     */
    public static function disables(array $pairs) : array
    {
        if (!$pairs || !self::hasTable('disables'))
            return [];

        $where = [];
        foreach ($pairs as [$srcType, $entry])
            $where[] = [DB::AND, [['`sourceType` = %i', $srcType], ['`entry` = %i', $entry]]];

        $out = [];
        foreach (DB::World()->selectAssoc('SELECT `sourceType`, `entry`, `flags`, `params_0`, `params_1`, `comment` FROM disables WHERE %or ORDER BY `sourceType`', $where) ?: [] as $r)
        {
            $details = [Lang::xRef('disableFlags', [(int)$r['flags']])];
            foreach (['params_0', 'params_1'] as $p)
                if (($_ = trim((string)$r[$p])) !== '')
                    $details[] = $p.Lang::main('colon').$_;

            $kind = (Lang::exist('xRef', 'disableTypes', (string)$r['sourceType']) ?: 'Type '.$r['sourceType']).' #'.$r['entry'];

            // no escaping of the markup itself, as in spawnGroups(); a '[' of the text's own is escaped though
            $text = trim((string)$r['comment']);
            $out[] = $kind.($text !== '' ? Lang::main('colon').str_replace('[', '\\[', $text) : '').' [small class=q0]('.str_replace('[', '\\[', implode('; ', $details)).')[/small]';
        }

        return $out;
    }

    private function disabled() : void
    {
        $srcType = match ($this->type)
        {
            Type::SPELL => 0,                               // DISABLE_TYPE_SPELL
            Type::QUEST => 1,                               // DISABLE_TYPE_QUEST
            default     => null
        };

        if ($srcType !== null && ($lines = self::disables([[$srcType, $this->typeId]])))
            $this->rows[] = [Lang::xRef('disabled'), implode('[br]', $lines)];
    }

    public function getMarkup() : ?Markup
    {
        $this->disabled();
        $this->smartAI();
        $this->summonedBy();
        $this->summons();
        $this->ridesOn();
        $this->spawnGroups();
        $this->linkedRespawn();
        $this->leadsFormation();
        $this->startingItem();
        $this->shapeshiftForms();

        if (!$this->rows)
            return null;

        $tbl = '';
        foreach ($this->rows as [$label, $value])
            $tbl .= '[tr][td][b]'.$label.'[/b][/td][td]'.$value.'[/td][/tr]';

        $body = '[style]'.strtr(self::BASE_CSS, "\n", ' ').'[/style]'.
                '[pad][h3][toggler id=xref]'.Lang::xRef('title').'[/toggler][/h3]'.
                '[div id=xref clear=left][table class=grid]'.$tbl.'[/table][/div]';

        return new Markup($body, ['allow' => Markup::CLASS_ADMIN], 'xref-generic');
    }

    public function getJSGlobals() : array
    {
        return $this->jsGlobals;
    }
}

?>
