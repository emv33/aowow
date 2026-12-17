<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class ZoneBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType  = CACHE_TYPE_DETAIL_PAGE;

    protected  string $template   = 'detail-page-generic';
    protected  string $pageName   = 'zone';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 6];

    protected  array  $dataLoader = ['zones'];
    protected  array  $scripts    = [[SC_JS_FILE, 'js/ShowOnMap.js']];

    public  int    $type      = Type::ZONE;
    public  int    $typeId    = 0;
    public  array  $zoneMusic = [];
    public ?string $expansion = null;

    private ZoneList $subject;

    // aowow - custom: ChannelDBCFlags (Channel.h) and LANG_CHANNEL_CITY (Language.h)
    private const int CHANNEL_DBC_FLAG_ZONE_DEP  = 0x00002;
    private const int CHANNEL_DBC_FLAG_GLOBAL    = 0x00004;
    private const int CHANNEL_DBC_FLAG_CITY_ONLY = 0x00010;
    private const int CHANNEL_DBC_FLAG_GUILD_REQ = 0x20000;
    private const int LANG_CHANNEL_CITY          = 819;

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId     = intVal($id);
        $this->contribute = Type::getClassAttrib($this->type, 'contribute') ?? CONTRIBUTE_NONE;
    }

    protected function generate() : void
    {
        $this->applyXRef();                                 // aowow - custom

        $this->subject = new ZoneList(array(['id', $this->typeId]));
        if ($this->subject->error)
            $this->generateNotFound(Lang::game('zone'), Lang::zone('notFound'));

        $this->h1 = $this->subject->getField('name', true);

        $this->gPageInfo += array(
            'type'   => $this->type,
            'typeId' => $this->typeId,
            'name'   => $this->h1
        );

        $_parentArea = $this->subject->getField('parentArea');
        $_type       = $this->subject->getField('type');
        $_continent  = in_array($this->typeId, WorldPosition::CONTINENT_MAPS);  // aowow - custom: pseudo zone of what lies on a continent outside every zone


        /*************/
        /* Menu Path */
        /*************/

        $this->breadcrumb[] = $this->subject->getField('category');

        if (in_array($this->subject->getField('category'), [MAP_TYPE_DUNGEON, MAP_TYPE_RAID]))
            $this->breadcrumb[] = $this->subject->getField('expansion');


        /**************/
        /* Page Title */
        /**************/

        array_unshift($this->title, $this->h1, Util::ucFirst(Lang::game('zone')));


        /***********/
        /* Infobox */
        /***********/

        $quickFactsRows = DB::Aowow()->selectCol('SELECT `orderIdx` AS  ARRAY_KEY, `row` FROM ::quickfacts WHERE `type` = %i AND `typeId` = %i ORDER BY `orderIdx` ASC', $this->type, $this->typeId);
        $quickFactsRows = preg_replace_callback('/\|L:(\w+)((:\w+)+)\|/i', function ($m)
        {
            [, $grp, $args] = $m;
            $args = array_filter(explode(':', $args), fn($x) => $x != '');

            return Lang::$grp(...$args);
        }, $quickFactsRows);

        foreach ($quickFactsRows as $er)
            $this->extendGlobalData(Markup::parseTags($er));

        $infobox = Lang::getInfoBoxForFlags($this->subject->getField('cuFlags'));

        if ($topRows = array_filter($quickFactsRows, fn($x) => $x < 0, ARRAY_FILTER_USE_KEY))
            $infobox = array_merge($infobox, $topRows);

        // City
        if ($this->subject->getField('flags') & AREA_FLAG_SLAVE_CAPITAL && !$_parentArea)
            $infobox[] = Lang::zone('city');

        // Auto repop
        if ($this->subject->getField('flags') & AREA_FLAG_NEED_FLY && !$_parentArea)
            $infobox[] = Lang::zone('autoRez');

        // aowow - custom start: area flags the core acts on
        // most are read off the area a player stands in (Player::UpdateArea, Spell::EffectDuel, ...), so a subzone carries its own;
        // AREA_FLAG_CAPITAL is only ever read off the zone (Player::UpdateZone)
        if (!$_continent)
            foreach ($this->getAreaFlagLines(!$_parentArea) as $line)
                $infobox[] = $line;
        // aowow - custom end

        // Level
        if ($_ = $this->subject->getField('levelMin'))
        {
            if ($_ < $this->subject->getField('levelMax'))
                $_ .= ' - '.$this->subject->getField('levelMax');

            $infobox[] = Lang::game('level').Lang::main('colon').$_;
        }

        // required Level
        if ($_ = $this->subject->getField('levelReq'))
        {
            if ($__ = $this->subject->getField('levelReqLFG'))
                $buff = Lang::zone('reqLevels', [$_, $__]);
            else
                $buff = Lang::main('_reqLevel').Lang::main('colon').$_;

            $infobox[] = $buff;
        }

        // aowow - custom: Player::CheckAreaExploreAndOutdoor() - the base xp at the area's exploration level, as a player within
        // 5 levels of it gets at rate 1 (more levels above it cut 5% per level, below it the player's level + 5 is used)
        if ($expLvl = $this->subject->getField('explorationLevel'))
            if ($xp = DB::World()->selectCell('SELECT `basexp` FROM exploration_basexp WHERE `level` = %i', $expLvl))
                $infobox[] = Lang::zone('exploreXP', [Lang::nf($xp), $expLvl]);

        // Territory
        $faction = $this->subject->getField('faction');
        $wrap    = match ($faction)
        {
            TEAM_ALLIANCE => '[span class=icon-alliance]%s[/span]',
            TEAM_HORDE    => '[span class=icon-horde]%s[/span]',
            4, 5          => '[span class=icon-ffa]%s[/span]',
            default       => '%s'
        };

        if (!$_continent)                                   // aowow - custom: a continent has neither
        {
            $infobox[] = Lang::zone('territory').sprintf($wrap, Lang::zone('territories', $faction));

            // Instance Type
            $infobox[] = Lang::zone('instanceType').'[span class=icon-instance'.$this->subject->getField('type').']'.Lang::zone('instanceTypes', $this->subject->getField('type')).'[/span]';
        }

        // Heroic mode
        if ($_ = $this->subject->getField('levelHeroic'))
            $infobox[] = '[icon preset=heroic]'.Lang::zone('hcAvailable', [$_]).'[/icon]';

        // number of players
        if ($_ = $this->subject->getField('maxPlayer'))
        {
            if (in_array($this->subject->getField('category'), [6, 9]))
                $infobox[] = Lang::zone('numPlayersVs', [$_]);
            else
                $infobox[] = Lang::zone('numPlayers', [$_ == -2 ? '10/25' : $_]);
        }

        // Instances
        if ($_ = DB::Aowow()->selectCol('SELECT `typeId` FROM ::zones_spawns WHERE `areaId` = %i ', $this->typeId))
        {
            $this->extendGlobalIds(Type::ZONE, ...$_);
            $infobox[] = Lang::maps('Instances').Lang::main('colon').Lang::concat($_, Lang::CONCAT_NONE, fn($x) => "\n[zone=".$x."]");
        }

        // start area
        if ($_ = DB::Aowow()->selectCol('SELECT `id` FROM ::races WHERE `startAreaId` = %i', $this->typeId))
        {
            $this->extendGlobalIds(Type::CHR_RACE, ...$_);
            // aowow - custom start: "Starting zone: Dwarf, Gnome" (upstream: "Dwarf, Gnome starting zone")
            // $infobox[] = Lang::concat($_, Lang::CONCAT_NONE, fn($x) => '[race='.$x.']').' '.Lang::race('startZone');
            $infobox[] = Lang::race('startZone').Lang::main('colon').Lang::concat($_, Lang::CONCAT_NONE, fn($x) => '[race='.$x.']');
            // aowow - custom end
        }

        parent::generate(); // calls applyGlobals .. probably too early here, but addMoveLocationMenu requires PageTemplate to be initialized

        // location (if instance)
        if ($pa = DB::Aowow()->selectRow('SELECT `areaId`, `areaX`, `areaY`, `floor` FROM ::zones_spawns WHERE `typeId` = %i ', $this->typeId))
        {
            $this->addMoveLocationMenu($pa['areaId'], $pa['floor']);

            $infobox[] = Lang::zone('location').self::makeMapLink($pa);
        }

        // Attunement Quest/Achievements & Keys
        if ($attmnt = $this->subject->getField('attunes'))
        {
            foreach ($attmnt as $type => $ids)
            {
                $this->extendGlobalIds($type, ...array_map('abs', $ids));

                // one line per kind (normal / heroic), its ids as a list
                $tag  = $type == Type::ITEM ? 'item' : Type::getFileString($type);
                $name = $type == Type::ITEM ? 'key' : 'attunement';

                foreach ([false, true] as $heroic)
                {
                    if (!$_ = array_values(array_filter($ids, fn($id) => ($id < 0) === $heroic)))
                        continue;

                    $infobox[] = Lang::zone($name, (int)$heroic).Lang::concat(array_map(fn($id) => '['.$tag.'='.abs($id).']', $_), Lang::CONCAT_NONE);
                }
            }
        }

        // aowow - custom start: weather
        // `game_weather` says what falls on you while you are alive; it was read nowhere
        if ($w = self::getWeather($this->typeId))
            $infobox[] = Lang::zone('weather').Lang::main('colon').$w;
        // aowow - custom end

        // aowow - custom start: battleground bracket and dungeon finder bracket
        // zones.ss.php reads BattlemasterList.dbc for `maxPlayers` and LFGDungeons.dbc for the
        // queue level only; the brackets in both were never carried over
        $mapId = $this->subject->getField('mapId');

        if ($bg = self::getBattlemasterList($mapId))
        {
            if ($bg['minLevel'] || $bg['maxLevel'])
                $infobox[] = Lang::zone('bgBracket').Lang::main('colon').$bg['minLevel'].' - '.$bg['maxLevel'];

            // `battleground_template` was read nowhere, though it is what the server actually enforces
            if ($bgt = self::getBattlegroundTemplate($bg['id']))
            {
                $tMin = (int)($bgt['minplayersperteam'] ?? 0);
                $tMax = (int)($bgt['maxplayersperteam'] ?? 0);
                if ($tMax)
                    $infobox[] = Lang::zone('bgTeamSize').Lang::main('colon').($tMin && $tMin != $tMax ? $tMin.' - '.$tMax : $tMax);

                $sMin = (int)($bgt['minlvl'] ?? 0);
                $sMax = (int)($bgt['maxlvl'] ?? 0);
                if (($sMin || $sMax) && ($sMin != $bg['minLevel'] || $sMax != $bg['maxLevel']))
                    $infobox[] = Lang::zone('bgBracketServer').Lang::main('colon').$sMin.' - '.$sMax;

                // the row's dev comment; world db text, so a '[' of its own is escaped for Markup
                if ($_ = trim((string)($bgt['comment'] ?? '')))
                    $infobox[] = Lang::main('comment').Lang::main('colon').str_replace('[', '\\[', $_);
            }

            // `game_event_battleground_holiday` - the Call to Arms rotation, read nowhere
            if ($holidays = self::getBattlegroundHoliday($bg['id']))
            {
                $this->extendGlobalIds(Type::WORLDEVENT, ...$holidays);
                $infobox[] = Lang::zone('holiday').Lang::main('colon').Lang::concat(array_map(fn($x) => '[event='.$x.']', $holidays), Lang::CONCAT_NONE);
            }
        }

        // `disables` - the map itself, its battleground and its dungeon finder entry; a continent's rows would repeat on every zone of it
        if (!in_array($mapId, [0, 1, 530, 571]))
        {
            $pairs = [[2, $mapId], [6, $mapId], [7, $mapId], [8, $mapId]];   // DISABLE_TYPE_MAP, _VMAP, _MMAP, _LFG_MAP
            if ($bg)
                $pairs[] = [3, $bg['id']];                  // DISABLE_TYPE_BATTLEGROUND

            if ($lines = XRef::disables($pairs))
                $infobox[] = Lang::xRef('disabled').Lang::main('colon').implode('[br]', $lines);
        }

        if ($lfg = self::getLFGDungeon($mapId))
        {
            if ($lfg['levelMin'] || $lfg['levelMax'])
                $infobox[] = Lang::zone('lfgBracket').Lang::main('colon').$lfg['levelMin'].' - '.$lfg['levelMax'];

            if ($_ = Lang::zone('lfgTypes', $lfg['type']))
                $infobox[] = Lang::zone('lfgType').Lang::main('colon').$_;

            // `lfg_dungeon_template` - where the Dungeon Finder teleports a group in; LFGMgr falls back to the entrance areatrigger without it
            if ($_ = self::getLFGEntrance($lfg['id'], $mapId))
                $infobox[] = Lang::zone('lfgEntrance').Lang::main('colon').$_;

            // LFGDungeonGroup.dbc - the heading the Dungeon Finder lists the dungeon under, one per difficulty
            if ($_ = self::getLFGGroups($mapId))
                $infobox[] = Lang::zone('lfgGroup').Lang::main('colon').Lang::concat($_, Lang::CONCAT_NONE);
        }

        // MapDifficulty.dbc RaidDuration - InstanceSaveManager::LoadResetTimes() resets a difficulty that has one every
        // RaidDuration * Rate.InstanceResetTime, cut to whole days and never below one; one without a duration keeps no lockout
        $realMapId = $this->subject->getField('mapIdBak');   // mapId may be the map the zone is drawn on, not the one it is on
        if (!in_array($realMapId, [0, 1, 530, 571]) && ($_ = self::getLockouts($realMapId)))
            $infobox[] = Lang::zone('lockout').Lang::main('colon').$_;

        // ChatChannels.dbc - the constant channels a player in this zone is put into (Player::UpdateLocalChannels())
        if (!$_parentArea && !$_continent && ($_ = $this->getChatChannels()))
            $infobox[] = Lang::zone('chatChannels').Lang::main('colon').Lang::concat($_, Lang::CONCAT_NONE, fn($x) => "\n".$x);

        // Map.dbc LoadingScreenID -> LoadingScreens.dbc - shown while entering the map; a continent's screen belongs to the
        // continent, not to each zone on it
        if (($_continent || $_type) && !$_parentArea && ($_ = self::getLoadingScreen($realMapId)))
            $infobox[] = Lang::zone('loadingScreen').Lang::main('colon').$_;
        // aowow - custom end

        // aowow - custom start: `instance_template` was read nowhere
        // it is the server's own row for an instance map - whether mounts work inside, which map it
        // is entered from, and the name of the C++ script that runs it
        // a sub-area has no entrance row of its own; it is entered through its parent zone's
        $entrance = $pa ?: ($_parentArea ? DB::Aowow()->selectRow('SELECT `areaId`, `areaX`, `areaY`, `floor` FROM ::zones_spawns WHERE `typeId` = %i ', $_parentArea) : null);
        foreach ($this->getInstanceTemplate($mapId, $entrance ?: null) as $line)
            $infobox[] = $line;
        // aowow - custom end

        // id
        $infobox[] = Lang::zone('id') . $this->typeId;

        // original name
        if (Lang::getLocale() != Locale::EN)
            $infobox[] = Util::ucFirst(Lang::lang(Locale::EN->value) . Lang::main('colon')) . '[copy button=false]'.$this->subject->getField('name_loc0').'[/copy][/li]';

        if ($botRows = array_filter($quickFactsRows, fn($x) => $x > 0, ARRAY_FILTER_USE_KEY))
            $infobox = array_merge($infobox, $botRows);

        if ($infobox)
            $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /****************/
        /* Main Content */
        /****************/

        $addToSOM = function (string $what, string $group, array $entry) use (&$som) : void
        {
            // entry always contains: type, id, name, level, coords[]
            if (!isset($som[$what][$group]))                // not found yet
                $som[$what][$group][] = $entry;
            else                                            // found .. something..
            {
                // check for identical floors
                foreach ($som[$what][$group] as &$byFloor)
                {
                    if ($byFloor['level'] != $entry['level'])
                        continue;

                    // found existing floor, ammending coords
                    $byFloor['coords'][] = $entry['coords'][0];
                    return;
                }

                // floor not used yet, create it
                $som[$what][$group][] = $entry;
            }
        };

        if ($_parentArea)
        {
            $this->extraText = new Markup(Lang::zone('zonePartOf', [$_parentArea]), ['dbpage' => true, 'allow' => Markup::CLASS_ADMIN], 'text-generic');
            $this->extendGlobalIds(Type::ZONE, $_parentArea);
        }
        else if ($_continent)                               // aowow - custom
            $this->extraText = new Markup(Lang::zone('continentOutside'), ['dbpage' => true, 'allow' => Markup::CLASS_ADMIN], 'text-generic');

        // we cannot fetch spawns via lists. lists are grouped by entry
        $oSpawns = DB::Aowow()->selectAssoc('SELECT `typeId`, `areaX`, `areaY`, `floor` FROM ::objects_spawns WHERE `areaId` = %i AND `areaX` > 0 AND `areaY` > 0', $this->typeId);
        $cSpawns = DB::Aowow()->selectAssoc('SELECT `typeId`, `areaX`, `areaY`, `floor` FROM ::creature_spawns WHERE `areaId` = %i AND `areaX` > 0 AND `areaY` > 0', $this->typeId);
        $aSpawns = [];
        if (User::canSee(U_GROUP_STAFF))
            $aSpawns = DB::Aowow()->selectAssoc('SELECT `typeId`, `areaX`, `areaY`, `floor` FROM ::areatrigger_spawns WHERE `areaId` = %i AND `areaX` > 0 AND `areaY` > 0 AND (`flags` & %i) = 0', $this->typeId, SPAWNTYPE_TELEPORTER_DEST);

        $conditions = [['s.areaId', $this->typeId]];
        if (!User::canSee(U_GROUP_STAFF))
            $conditions[] = [['cuFlags', CUSTOM_EXCLUDE_FOR_LISTVIEW, '&'], 0];

        $objectSpawns   = new GameObjectList($conditions, ['calcTotal' => true]);
        $creatureSpawns = new CreatureList($conditions, ['calcTotal' => true]);
        $atSpawns       = new AreaTriggerList($conditions);
        $zoneQuests     = null;

        $questsLV = $rewardsLV = $oQuestIds = $cQuestIds = $startEndMap = $atQuestIds = [];

        // aowow - custom: also items dropped by npcs/objects spawned in this zone, with or without a drawable point (upstream: moreZoneId only)
        $zoneItems = DB::Aowow()->selectCol(
           'SELECT src.`typeId` AS ARRAY_KEY, i.`startQuest` FROM ::source src LEFT JOIN ::items i ON src.`typeId` = i.`id` WHERE src.`src2` IS NOT NULL AND src.`type` = %i AND (src.`moreZoneId` = %i OR (src.`moreType` = %i AND src.`moreTypeId` IN %in) OR (src.`moreType` = %i AND src.`moreTypeId` IN %in))',
            Type::ITEM,   $this->typeId,
            Type::NPC,    $creatureSpawns->getFoundIDs() ?: [0],
            Type::OBJECT, $objectSpawns->getFoundIDs()   ?: [0]
        ) ?: [];

        foreach ($objectSpawns->iterate() as $entry)
            $oQuestIds[] = $entry['id'];
        foreach ($creatureSpawns->iterate() as $entry)
            $cQuestIds[] = $entry['id'];
        foreach ($atSpawns->iterate() as $at)
            if ($at['type'] == AT_TYPE_OBJECTIVE && $at['quest'])
                $atQuestIds[] = $at['quest'];

        if ($oQuestIds)
            $startEndMap += DB::Aowow()->selectCol('SELECT -`typeId` AS ARRAY_KEY, `questId` AS ARRAY_KEY2, `method` FROM ::quests_startend WHERE `type` = %i AND `typeId` IN %in', Type::OBJECT, $oQuestIds);
        if ($cQuestIds)
            $startEndMap += DB::Aowow()->selectCol('SELECT  `typeId` AS ARRAY_KEY, `questId` AS ARRAY_KEY2, `method` FROM ::quests_startend WHERE `type` = %i AND `typeId` IN %in', Type::NPC, $cQuestIds);

        $conditions = array(
            DB::OR,
            ['questSortId', [$this->typeId]],
            ['id', []]                                      // starts quest
        );

        foreach (Game::$questSubCats as $parent => $children)
        {
            if (in_array($this->typeId, $children))
                array_push($conditions[1][1], $parent);
            else if ($this->typeId == $parent)
                array_push($conditions[1][1], ...$children);
        }

        foreach ($startEndMap as $quests)
            array_push($conditions[2][1], ...array_keys($quests));

        array_push($conditions[2][1], ...array_values(array_filter($zoneItems)), ...$atQuestIds);

        if (!$conditions[2][1])
            unset($conditions[2]);

        if ($zoneItems)
        {
            for ($i = 1; $i < 7; $i++)
                $conditions[] = ['reqItemId'.$i, array_keys($zoneItems)];
            for ($i = 1; $i < 5; $i++)
                $conditions[] = ['reqSourceItemId'.$i, array_keys($zoneItems)];
        }

        if ($objectiveIds = array_merge($cQuestIds, array_map(fn($x) => -$x, $oQuestIds)))
            for ($i = 1; $i < 5; $i++)
                $conditions[] = ['reqNpcOrGo'.$i, $objectiveIds];

        if (!User::canSee(U_GROUP_STAFF))
            $conditions = [DB::AND, $conditions, [['cuFlags', CUSTOM_DISABLED | CUSTOM_UNAVAILABLE, '&'], 0], [['flags', QUEST_FLAG_UNAVAILABLE, '&'], 0]];

        if (!($zoneQuests = new QuestList($conditions))->error)
        {
            // store data for misc tabs
            $questsLV += $zoneQuests->getListviewData();
            foreach ($zoneQuests->iterate() as $id => $questEntry)
                array_push($rewardsLV, ...array_keys($zoneQuests->choices[$id][Type::ITEM] ?? []), ...array_keys($zoneQuests->rewards[$id][Type::ITEM] ?? []));

            $this->extendGlobalData($zoneQuests->getJSGlobals());
        }

        // see if we can actually display a map
        $mapFilePath = 'static/images/wow/maps/%s/%d%s.png';
        $options     = array(
            [Lang::getLocale()->json(), ''],                // default case
            [Lang::getLocale()->json(), '-1'],              // try multifloor
            ['enus', ''],                                   // try english fallback
            ['enus', '-1']                                  // try english fallback, multifloor
        );
        $hasMap = false;
        foreach ($options as [$lang, $floor])
        {
            if (!file_exists(sprintf($mapFilePath, $lang, $this->typeId, $floor)))
                continue;

            $hasMap = true;
            break;
        }

        if ($hasMap)
        {
            $som = [];
            foreach ($oSpawns as $spawn)
            {
                $tpl = $objectSpawns->getEntry($spawn['typeId']);
                if (!$tpl)
                    continue;

                $n = Util::localizedString($tpl, 'name');

                $what = match ((int)$tpl['typeCat'])
                {
                    -3      => 'herb',
                    -4      => 'vein',
                     9      => 'book',
                    25      => 'pool',
                     0      => $tpl['type'] == 19 ? 'mail' : '',
                    -6      => $tpl['spellFocusId'] == 1 ? 'anvil' : ($tpl['spellFocusId'] == 3 ? 'forge' : ''),
                    default => ''
                };

                if ($what)
                {
                    $blob = array(
                        'coords' => [[$spawn['areaX'], $spawn['areaY']]],
                        'level'  => $spawn['floor'],
                        'name'   => $n,
                        'type'   => Type::OBJECT,
                        'id'     => $tpl['id']
                    );

                    if ($what == 'mail')
                    {
                        $blob['side'] = (($tpl['A'] < 0 ? 0 : SIDE_ALLIANCE) | ($tpl['H'] < 0 ? 0 : SIDE_HORDE));
                        $addToSOM($what, $tpl['id'], $blob);
                    }
                    else
                        $addToSOM($what, $n, $blob);
                }

                if ($tpl['startsQuests'])
                {
                    if (($tpl['A'] != -1) && ($_ = $zoneQuests->getSOMData(array_keys(array_filter($startEndMap[-$tpl['id']] ?? [], fn($x) => $x & 0x1)), SIDE_ALLIANCE)))
                        $addToSOM('alliancequests', $n, array(
                            'coords' => [[$spawn['areaX'], $spawn['areaY']]],
                            'level'  => $spawn['floor'],
                            'name'   => $n,
                            'type'   => Type::OBJECT,
                            'id'     => $tpl['id'],
                            'side'   => (($tpl['A'] < 0 ? 0 : SIDE_ALLIANCE) | ($tpl['H'] < 0 ? 0 : SIDE_HORDE)),
                            'quests' => array_values($_)
                        ));

                    if (($tpl['H'] != -1) && ($_ = $zoneQuests->getSOMData(array_keys(array_filter($startEndMap[-$tpl['id']] ?? [], fn($x) => $x & 0x1)), SIDE_HORDE)))
                        $addToSOM('hordequests', $n, array(
                            'coords' => [[$spawn['areaX'], $spawn['areaY']]],
                            'level'  => $spawn['floor'],
                            'name'   => $n,
                            'type'   => Type::OBJECT,
                            'id'     => $tpl['id'],
                            'side'   => (($tpl['A'] < 0 ? 0 : SIDE_ALLIANCE) | ($tpl['H'] < 0 ? 0 : SIDE_HORDE)),
                            'quests' => array_values($_)
                        ));
                }
            }

            $flightNodes = [];
            foreach ($cSpawns as $spawn)
            {
                $tpl = $creatureSpawns->getEntry($spawn['typeId']);
                if (!$tpl)
                    continue;

                $n  = Util::localizedString($tpl, 'name');
                $sn = Util::localizedString($tpl, 'subname');

                $somNPC = array(
                    'coords'        => [[$spawn['areaX'], $spawn['areaY']]],
                    'level'         => $spawn['floor'],
                    'name'          => $n,
                    'type'          => Type::NPC,
                    'id'            => $tpl['id'],
                    'reacthorde'    => $tpl['H'] ?: 1,      // no neutral (0) setting
                    'reactalliance' => $tpl['A'] ?: 1,
                    'description'   => $sn
                );

                $flagsMap = array(
                    NPC_FLAG_REPAIRER        => 'repair',
                    NPC_FLAG_AUCTIONEER      => 'auctioneer',
                    NPC_FLAG_BANKER          => 'banker',
                    NPC_FLAG_BATTLEMASTER    => 'battlemaster',
                    NPC_FLAG_INNKEEPER       => 'innkeeper',
                    NPC_FLAG_TRAINER         => 'trainer',
                    NPC_FLAG_VENDOR          => 'vendor',
                    NPC_FLAG_FLIGHT_MASTER   => 'flightmaster',
                    NPC_FLAG_STABLE_MASTER   => 'stablemaster',
                    NPC_FLAG_GUILD_MASTER    => 'guildmaster',
                    NPC_FLAG_SPIRIT_HEALER |
                    NPC_FLAG_SPIRIT_GUIDE    => 'spirithealer'
                );

                foreach ($flagsMap as $flag => $what)
                    if ($tpl['npcflag'] & $flag)
                        $addToSOM($what, $n, $somNPC);

                if ($creatureSpawns->isBoss())
                    $addToSOM('boss', $n, $somNPC);
                else if ($tpl['rank'] == NPC_RANK_RARE_ELITE || $tpl['rank'] == NPC_RANK_RARE)
                    $addToSOM('rare', $n, $somNPC);

                if ($tpl['npcflag'] & NPC_FLAG_FLIGHT_MASTER)
                    $flightNodes[$tpl['id']] = [$spawn['areaX'], $spawn['areaY']];

                if ($tpl['startsQuests'])
                {
                    if (($tpl['A'] != -1) && ($_ = $zoneQuests->getSOMData(array_keys(array_filter($startEndMap[$tpl['id']] ?? [], fn($x) => $x & 0x1)), SIDE_ALLIANCE)))
                        $addToSOM('alliancequests', $n, array(
                            'coords'        => [[$spawn['areaX'], $spawn['areaY']]],
                            'level'         => $spawn['floor'],
                            'name'          => $n,
                            'type'          => Type::NPC,
                            'id'            => $tpl['id'],
                            'reacthorde'    => $tpl['H'],
                            'reactalliance' => $tpl['A'],
                            'side'          => (($tpl['A'] < 0 ? 0 : SIDE_ALLIANCE) | ($tpl['H'] < 0 ? 0 : SIDE_HORDE)),
                            'quests'        => array_values($_)
                        ));

                    if (($tpl['H'] != -1) && ($_ = $zoneQuests->getSOMData(array_keys(array_filter($startEndMap[$tpl['id']] ?? [], fn($x) => $x & 0x1)), SIDE_HORDE)))
                        $addToSOM('hordequests', $n, array(
                            'coords'        => [[$spawn['areaX'], $spawn['areaY']]],
                            'level'         => $spawn['floor'],
                            'name'          => $n,
                            'type'          => Type::NPC,
                            'id'            => $tpl['id'],
                            'reacthorde'    => $tpl['H'],
                            'reactalliance' => $tpl['A'],
                            'side'          => (($tpl['A'] < 0 ? 0 : SIDE_ALLIANCE) | ($tpl['H'] < 0 ? 0 : SIDE_HORDE)),
                            'quests'        => array_values($_)
                        ));
                }
            }

            foreach ($aSpawns as $spawn)
            {
                $tpl = $atSpawns->getEntry($spawn['typeId']);
                if (!$tpl)
                    continue;

                $n = Util::localizedString($tpl, 'name');
                $addToSOM('areatrigger', $n, array(
                    'coords'        => [[$spawn['areaX'], $spawn['areaY']]],
                    'level'         => $spawn['floor'],
                    'name'          => $n,
                    'type'          => Type::AREATRIGGER,
                    'id'            => $spawn['typeId'],
                    'description'   => Lang::game('type').Lang::areatrigger('types', $tpl['type'])
                ));
            }

            // remove unwanted indizes
            foreach ($som as $what => &$dataz)
            {
                if (empty($som[$what]))
                    continue;

                foreach ($dataz as &$data)
                    $data = array_values($data);

                if (!in_array($what, ['vein', 'herb', 'rare', 'pool']))
                {
                    $foo = [];
                    foreach ($dataz as $d)
                        foreach ($d as $_)
                            $foo[] = $_;

                    $dataz = $foo;
                }
            }

            unset($data);

            // append paths between nodes
            if ($flightNodes)
            {
                // neutral nodes come last as the line is colored by the node it's attached to
                usort($som['flightmaster'], function($a, $b) {
                    $n1 = (int)$a['reactalliance'] == $a['reacthorde'];
                    $n2 = (int)$b['reactalliance'] == $b['reacthorde'];

                    return $n1 <=> $n2;
                });

                $paths = DB::Aowow()->selectAssoc('SELECT n1.`typeId` AS "0", n2.`typeId` AS "1" FROM ::taxipath p JOIN ::taxinodes n1 ON n1.`id` = p.`startNodeId` JOIN ::taxinodes n2 ON n2.`id` = p.`endNodeId` WHERE n1.`typeId` IN %in AND n2.`typeId` IN %in', array_keys($flightNodes), array_keys($flightNodes));

                foreach ($paths as $k => $path)
                {
                    foreach ($som['flightmaster'] as &$fm)
                    {
                        if ($fm['id'] != $path[0] && $fm['id'] != $path[1])
                            continue;

                        if ($fm['id'] == $path[0])
                            $fm['paths'][] = $flightNodes[$path[1]];

                        if ($fm['id'] == $path[1])
                            $fm['paths'][] = $flightNodes[$path[0]];

                        unset($paths[$k]);
                        break;
                    }
                }
            }

            // preselect bosses for raids/dungeons
            if (in_array($_type, [MAP_TYPE_DUNGEON, MAP_TYPE_RAID, MAP_TYPE_BATTLEGROUND, MAP_TYPE_DUNGEON_HC, MAP_TYPE_MMODE_RAID, MAP_TYPE_MMODE_RAID_HC]))
                $som['instance'] = true;

            $this->map = array(
                array(                                      // Mapper
                    'parent'   => 'mapper-generic',
                    'zone'     => $this->typeId,
                    'zoneLink' => false
                ),
                null,                                       // mapperData
                $som,                                       // ShowOnMap
                null                                        // foundIn
            );
        }

        $this->expansion  = Util::$expansionString[$this->subject->getField('expansion')];
        $this->redButtons = array(
            BUTTON_WOWHEAD => true,
            BUTTON_LINKS   => ['type' => $this->type, 'typeId' => $this->typeId]
        );


        /**************/
        /* Extra Tabs */
        /**************/

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        // aowow - custom start: the NPCs that queue for this battleground
        // `battlemaster_entry` is the only link between a creature and a bgTypeId and was read nowhere
        if ($bg && ($bmIds = self::getBattlemastersFor($bg['id'])))
        {
            $bms = new CreatureList(array(['id', $bmIds]));
            if (!$bms->error)
            {
                $this->extendGlobalData($bms->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $bms->getListviewData(),
                    'name' => Lang::zone('battlemasters'),
                    'id'   => 'battlemasters'
                ), CreatureList::$brickFile));
            }
        }

        // tab: Dungeon Finder rewards - `lfg_dungeon_rewards`, the quest a completed run hands out per level bracket, which was read nowhere
        if ($lfg && ($rewards = self::getLFGRewards($lfg['id'])))
        {
            $runs = [];                                     // questId => [maxLevel, [run label, ...]]
            foreach ($rewards as $rw)
                foreach (['firstQuestId' => 'lfgRewardFirst', 'otherQuestId' => 'lfgRewardRepeat'] as $col => $label)
                    if ($rw[$col])
                    {
                        $runs[$rw[$col]][0] ??= $rw['maxLevel'];
                        $runs[$rw[$col]][1][] = Lang::zone($label);
                    }

            $quests = $runs ? new QuestList(array(['id', array_keys($runs)])) : null;
            if ($quests && !$quests->error)
            {
                $this->extendGlobalData($quests->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_REWARDS));

                $data = $quests->getListviewData();
                foreach ($data as $id => &$row)
                {
                    $row['lfgMaxLevel'] = $runs[$id][0];
                    $row['lfgRun']      = implode(', ', array_unique($runs[$id][1]));
                }
                unset($row);

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'      => $data,
                    'id'        => 'lfg-rewards',
                    'name'      => Lang::zone('lfgRewards'),
                    'extraCols' => array(
                        "\$Listview.funcBox.createSimpleCol('lfgMaxLevel', '".Lang::zone('lfgRewardLevel')."', '10%', 'lfgMaxLevel')",
                        "\$Listview.funcBox.createSimpleCol('lfgRun', '".Lang::zone('lfgRewardRun')."', '10%', 'lfgRun')"
                    ),
                    'sort'      => ['lfgMaxLevel']
                ), QuestList::$brickFile));
            }
        }
        // aowow - custom end

        // tab: drops
        if (in_array($this->subject->getField('category'), [MAP_TYPE_DUNGEON, MAP_TYPE_RAID]))
        {
            // Issue 1 - if the bosses drop items that are also sold by vendors moreZoneId will be 0 as vendor location and boss location are likely in conflict with each other
            // Issue 2 - if the boss/chest isn't spawned the loot will not show up
            $items   = new ItemList(array(['src.moreZoneId', $this->typeId], ['src.src2', 0, '>'], ['quality', ITEM_QUALITY_UNCOMMON, '>=']), ['calcTotal' => true]);
            $data    = $items->getListviewData();
            $subTabs = false;
            foreach ($items->iterate() as $id => $__)
            {
                $src = $items->getRawSource(SRC_DROP);
                $map = ($items->getField('moreMask') ?: 0) & (SRC_FLAG_DUNGEON_DROP | SRC_FLAG_RAID_DROP);
                if (!$src || !$map)
                    continue;

                $subTabs = true;

                if ($map & SRC_FLAG_RAID_DROP)
                    $mode = ($src[0] << 3);
                else
                    $mode = ($src[0] & 0x1 ? 0x2 : 0) | ($src[0] & 0x2 ? 0x1 : 0);

                $data[$id] += ['modes' => ['mode' => $mode]];
            }

            $tabData = array(
                'data'            => $data,
                'id'              => 'drops',
                'name'            => '$LANG.tab_drops',
                'extraCols'       => $subTabs ? ['$Listview.extraCols.mode'] : null,
                'computeDataFunc' => '$Listview.funcBox.initLootTable',
                'onAfterCreate'   => $subTabs ? '$Listview.funcBox.addModeIndicator' : null
            );

            if (!is_null(ItemListFilter::getCriteriaIndex(16, $this->typeId)))
                $tabData['note'] = sprintf(Util::$filterResultString, '?items&filter=cr=16;crs='.$this->typeId.';crv=0');

            $this->extendGlobalData($items->getJSGlobals(GLOBALINFO_SELF));

            $this->lvTabs->addListviewTab(new Listview($tabData, ItemList::$brickFile));
        }

        // tab: npcs
        if (!$creatureSpawns->error)                       // aowow - custom: also spawns without a drawable point (upstream: $cSpawns && ..)
        {
            $tabData = ['data' => $creatureSpawns->getListviewData()];

            if (!is_null(CreatureListFilter::getCriteriaIndex(6, $this->typeId)))
                $tabData['note'] = sprintf(Util::$filterResultString, '?npcs&filter=cr=6;crs='.$this->typeId.';crv=0');

            if ($creatureSpawns->getMatches() > Listview::DEFAULT_SIZE)
                $tabData['_truncated'] = 1;

            $this->extendGlobalData($creatureSpawns->getJSGlobals(GLOBALINFO_SELF));

            $this->lvTabs->addListviewTab(new Listview($tabData, CreatureList::$brickFile));
        }

        // tab: objects
        if (!$objectSpawns->error)                         // aowow - custom: also spawns without a drawable point (upstream: $oSpawns && ..)
        {
            $tabData = ['data' => $objectSpawns->getListviewData()];

            if (!is_null(GameObjectListFilter::getCriteriaIndex(1, $this->typeId)))
                $tabData['note'] = sprintf(Util::$filterResultString, '?objects&filter=cr=1;crs='.$this->typeId.';crv=0');

            if ($objectSpawns->getMatches() > Listview::DEFAULT_SIZE)
                $tabData['_truncated'] = 1;

            $this->extendGlobalData($objectSpawns->getJSGlobals(GLOBALINFO_SELF));

            $this->lvTabs->addListviewTab(new Listview($tabData, GameObjectList::$brickFile));
        }

        // aowow - custom start: the areatriggers that lie in this zone, next to the objects
        if (!$atSpawns->error)
        {
            $tabData = array(
                'data' => $atSpawns->getListviewData(),
                'name' => Lang::game('areatriggers'),
                'id'   => 'areatriggers'
            );

            if (!is_null(AreaTriggerListFilter::getCriteriaIndex(3, $this->typeId)))
                $tabData['note'] = sprintf(Util::$filterResultString, '?areatriggers&filter=cr=3;crs='.$this->typeId.';crv=0');

            $this->lvTabs->addListviewTab(new Listview($tabData, AreaTriggerList::$brickFile, AreaTriggerList::$brickFile));
        }

        // the areatriggers whose teleport target (stored as a spawn flagged SPAWNTYPE_TELEPORTER_DEST) lies in this zone
        if ($inbound = DB::Aowow()->selectCol('SELECT DISTINCT `typeId` FROM ::areatrigger_spawns WHERE (`flags` & %i) AND `areaId` = %i', SPAWNTYPE_TELEPORTER_DEST, $this->typeId))
        {
            $atInbound = new AreaTriggerList(array(['id', $inbound]));
            if (!$atInbound->error)
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $atInbound->getListviewData(),
                    'name' => Lang::areatrigger('teleportsHere'),
                    'id'   => 'teleports-here'
                ), AreaTriggerList::$brickFile, AreaTriggerList::$brickFile));
        }

        // `game_graveyard` + `graveyard_zone`: where the ghosts of this zone resurrect
        if ($gyData = $this->getGraveyards($this->typeId))
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $gyData,
                'name' => Util::ucFirst(Lang::graveyard('title')),
                'id'   => 'graveyards'
            ), 'graveyard', 'graveyard'));
        // aowow - custom end

        // tab: quests [including data collected by SOM-routine]
        if ($questsLV)
        {
            // init quest subtab filter
            foreach ($questsLV as $id => &$row)
            {
                $row['_type'] = 0;
                // quest belongs to zone (QuestSort)
                if ($row['category'] == $this->typeId)
                    $row['_type'] |= 1 << 0;

                // quest starts|ends in zone
                foreach ($startEndMap as $quests)
                    $row['_type'] |= (($quests[$id] ?? 0) & 0x3) << 1;

                // quest starts in zone (by item)
                if ($startsFromItem = in_array($id, $zoneItems))
                    $row['_type'] |= 1 << 1;

                // quest has objectives in zone (note: WH only lists quests with item requirements or quests started by zone dropped item)
                if ($startsFromItem ||
                    array_intersect($zoneQuests->requires[$id][Type::ITEM] ?? [], array_keys($zoneItems)) ||
                    array_intersect($zoneQuests->requires[$id][Type::NPC] ?? [], $cQuestIds) ||
                    array_intersect($zoneQuests->requires[$id][Type::OBJECT] ?? [], $oQuestIds) ||
                    in_array($id, $atQuestIds))
                    $row['_type'] |= 1 << 3;
            }

            unset($row);

            foreach (Game::QUEST_CLASSES as $parent => $children)
            {
                if (!in_array($this->typeId, $children))
                    continue;

                if (!is_null(ItemListFilter::getCriteriaIndex(126, $this->typeId)))
                    $note = '$$WH.sprintf(LANG.lvnote_zonequests, '.$parent.', '.$this->typeId.',"'.$this->subject->getField('name', true).'", '.$this->typeId.')';
                else
                    $note = '$$WH.sprintf(LANG.lvnote_questsind, '.$parent.', '.$this->typeId.',"'.$this->subject->getField('name', true).'")';
                break;
            }

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'            => $questsLV,
                'note'            => $note ?? null,
                'computeDataFunc' => '$Listview.funcBox.initQuestFilter',
                'onAfterCreate'   => '$Listview.funcBox.addQuestIndicator',
            ), QuestList::$brickFile));
        }

        // tab: starts-quest
        if ($questStartItem = array_filter($zoneItems, fn($x) => $x && isset($questsLV[$x])))
        {
            $qsiList = new ItemList(array(['id', array_keys($questStartItem)]));
            if (!$qsiList->error)
            {
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $qsiList->getListviewData(),
                    'name' => '$LANG.tab_startsquest',
                    'id'   => 'starts-quest'
                ), ItemList::$brickFile));

                $this->extendGlobalData($qsiList->getJSGlobals(GLOBALINFO_SELF));
            }
        }

        // tab: quest-rewards [ids collected by SOM-routine]
        if ($rewardsLV)
        {
            $rewards = new ItemList(array(['id', array_unique($rewardsLV)]));
            if (!$rewards->error)
            {
                $note = null;
                if (!is_null(ItemListFilter::getCriteriaIndex(126, $this->typeId)))
                    $note = sprintf(Util::$filterResultString, '?items&filter=cr=126;crs='.$this->typeId.';crv=0');

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $rewards->getListviewData(),
                    'name' => '$LANG.tab_questrewards',
                    'id'   => 'quest-rewards',
                    'note' => $note
                ), ItemList::$brickFile));

                $this->extendGlobalData($rewards->getJSGlobals(GLOBALINFO_SELF));
            }
        }

        // tab: achievements

        // tab: criteria-of
        // aowow - custom: no conditions (a continent's pseudo zone) would list every achievement
        $crtOfCnd = AchievementList::getLocationConditions($this->typeId, $this->subject->getField('category') != MAP_TYPE_ZONE ? $this->subject->getField('mapId') : 0);
        if ($crtOfCnd && !($crtOf = new AchievementList($crtOfCnd))->error)
        {
            $tabData = array(
                'data' => $crtOf->getListviewData(),
                'name' => '$LANG.tab_criteriaof',
                'id'   => 'criteria-of'
            );

            if (!is_null(AchievementListFilter::getCriteriaIndex(4, $this->typeId)))
                $tabData['note'] = sprintf(Util::$filterResultString, '?achievements&filter=cr=4;crs='.$this->typeId.';crv=0');

            $this->extendGlobalData($crtOf->getJSGlobals());

            $this->lvTabs->addListviewTab(new Listview($tabData, AchievementList::$brickFile));
        }

        // tab: fishing
        $fish = $fishLootTabs = null;
        if (($fish = new LootByContainer(Loot::FISHING, $this->typeId))->getItems())
            $fishLootTabs = $fish->formatListview();
        else if ($_parentArea && ($fish = new LootByContainer(Loot::FISHING, $_parentArea))->getItems())
            $fishLootTabs = $fish->formatListview();

        if ($fishLootTabs)
        {
            $this->extendGlobalData($fish->jsGlobals);
            $xCols = array_merge(['$Listview.extraCols.percent'], $fish->extraCols);

            $note = null;
            if ($skill = DB::World()->selectCell('SELECT `skill` FROM skill_fishing_base_level WHERE `entry` = %i', $this->typeId))
                $note = sprintf(Util::$lvTabNoteString, Lang::zone('fishingSkill'), Lang::formatSkillBreakpoints(Game::getBreakpointsForSkill(SKILL_FISHING, $skill), Lang::FMT_HTML));
            else if ($_parentArea && ($skill = DB::World()->selectCell('SELECT `skill` FROM skill_fishing_base_level WHERE `entry` = %i', $_parentArea)))
                $note = sprintf(Util::$lvTabNoteString, Lang::zone('fishingSkill'), Lang::formatSkillBreakpoints(Game::getBreakpointsForSkill(SKILL_FISHING, $skill), Lang::FMT_HTML));

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'            => $fishLootTabs,
                'name'            => '$LANG.tab_fishing',
                'id'              => 'fishing',
                'extraCols'       => array_unique($xCols),
                'hiddenCols'      => ['side'],
                'note'            => $note,
                'computeDataFunc' => '$Listview.funcBox.initLootTable'
            ), ItemList::$brickFile));
        }

        // tab: spells
        if ($saData = DB::World()->selectAssoc('SELECT * FROM spell_area WHERE `area` = %i', $this->typeId))
        {
            $spells = new SpellList(array(['id', array_column($saData, 'spell')]));
            if (!$spells->error)
            {
                $lvSpells = $spells->getListviewData();
                $this->extendGlobalData($spells->getJSGlobals());

                $cnd = new Conditions();
                foreach ($saData as $a)
                {
                    if (empty($lvSpells[$a['spell']]))
                        continue;

                    if ($a['aura_spell'])
                        $cnd->addExternalCondition(Conditions::SRC_NONE, $a['spell'], [$a['aura_spell'] >  0 ? Conditions::AURA : -Conditions::AURA, abs($a['aura_spell'])]);

                    if ($a['quest_start'])                  // status for quests needs work
                        $cnd->addExternalCondition(Conditions::SRC_NONE, $a['spell'], [Conditions::QUESTSTATE, $a['quest_start'], $a['quest_start_status']]);

                    if ($a['quest_end'] && $a['quest_end'] != $a['quest_start'])
                        $cnd->addExternalCondition(Conditions::SRC_NONE, $a['spell'], [Conditions::QUESTSTATE, $a['quest_end'], $a['quest_end_status']]);

                    if ($a['racemask'])
                        $cnd->addExternalCondition(Conditions::SRC_NONE, $a['spell'], [Conditions::CHR_RACE, $a['racemask']]);

                    if ($a['gender'] != 2)                  // 2: both
                        $cnd->addExternalCondition(Conditions::SRC_NONE, $a['spell'], [Conditions::GENDER, $a['gender']]);
                }

                if ($cnd->toListviewColumn($lvSpells, $extraCols))
                    $this->extendGlobalData($cnd->getJSGlobals());

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'       => $lvSpells,
                    'hiddenCols' => ['skill'],
                    'extraCols'  => $extraCols ?: null
                ), SpellList::$brickFile));
            }
        }

        // aowow - custom start: spells restricted to this area (spell.dbc -> areaGroupId) and the items casting them on use
        // reverse of the "Requires: [zone]" infobox line on spell and item pages
        if ($areaGroups = Game::getAreaGroupsFor($this->typeId))
        {
            $areaSpells = new SpellList(array(['areaGroupId', $areaGroups]));
            if (!$areaSpells->error)
            {
                $this->extendGlobalData($areaSpells->getJSGlobals(GLOBALINFO_SELF));
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'       => $areaSpells->getListviewData(),
                    'name'       => Lang::zone('areaSpells'),
                    'id'         => 'area-spells',
                    'hiddenCols' => ['skill']
                ), SpellList::$brickFile));

                $spellIds = $areaSpells->getFoundIDs();
                $nonUse   = [SPELL_TRIGGER_EQUIP, SPELL_TRIGGER_HIT];
                $areaItems = new ItemList(array(
                    DB::OR,
                    [DB::AND, ['spellTrigger1', $nonUse, '!'], ['spellId1', $spellIds]],
                    [DB::AND, ['spellTrigger2', $nonUse, '!'], ['spellId2', $spellIds]],
                    [DB::AND, ['spellTrigger3', $nonUse, '!'], ['spellId3', $spellIds]],
                    [DB::AND, ['spellTrigger4', $nonUse, '!'], ['spellId4', $spellIds]],
                    [DB::AND, ['spellTrigger5', $nonUse, '!'], ['spellId5', $spellIds]]
                ));
                if (!$areaItems->error)
                {
                    $this->extendGlobalData($areaItems->getJSGlobals(GLOBALINFO_SELF));
                    $this->lvTabs->addListviewTab(new Listview(array(
                        'data' => $areaItems->getListviewData(),
                        'name' => Lang::zone('areaItems'),
                        'id'   => 'area-items'
                    ), ItemList::$brickFile));
                }
            }
        }
        // aowow - custom end

        // tab: subzones
        $subZones = new ZoneList(array(['parentArea', $this->typeId]));
        if (!$subZones->error)
        {
            $this->lvTabs->addListviewTab(new Listview(array(
                'data'       => $subZones->getListviewData(),
                'name'       => '$LANG.tab_zones',
                'id'         => 'subzones',
                'hiddenCols' => ['territory', 'instancetype']
            ), ZoneList::$brickFile));

            $this->extendGlobalData($subZones->getJSGlobals(GLOBALINFO_SELF));
        }

        // tab: sound (including subzones; excluding parents)
        $areaIds = [];
        if (!$subZones->error)
            $areaIds = $subZones->getFoundIDs();

        $areaIds[] = $this->typeId;

        $soundIds  = [];
        $zoneMusic = DB::Aowow()->selectAssoc(
           'SELECT   x.`soundId` AS ARRAY_KEY, x.`soundId`, x.`worldStateId`, x.`worldStateValue`, x.`type`
            FROM    (SELECT `ambienceDay`   AS "soundId", `worldStateId`, `worldStateValue`, 1 AS "type" FROM ::zones_sounds WHERE `id` IN %in AND `ambienceDay`   > 0 UNION
                     SELECT `ambienceNight` AS "soundId", `worldStateId`, `worldStateValue`, 1 AS "type" FROM ::zones_sounds WHERE `id` IN %in AND `ambienceNight` > 0 UNION
                     SELECT `musicDay`      AS "soundId", `worldStateId`, `worldStateValue`, 2 AS "type" FROM ::zones_sounds WHERE `id` IN %in AND `musicDay`      > 0 UNION
                     SELECT `musicNight`    AS "soundId", `worldStateId`, `worldStateValue`, 2 AS "type" FROM ::zones_sounds WHERE `id` IN %in AND `musicNight`    > 0 UNION
                     SELECT `intro`         AS "soundId", `worldStateId`, `worldStateValue`, 3 AS "type" FROM ::zones_sounds WHERE `id` IN %in AND `intro`         > 0) x
            GROUP BY x.soundId, x.worldStateId, x.worldStateValue',
            $areaIds, $areaIds, $areaIds, $areaIds, $areaIds
        );

        if ($sSpawns = DB::Aowow()->selectCol('SELECT `typeId` FROM ::sounds_spawns WHERE `areaId` = %i', $this->typeId))
            $soundIds = array_merge($soundIds, $sSpawns);

        if ($zoneMusic)
            $soundIds = array_merge($soundIds, array_column($zoneMusic, 'soundId'));

        if ($soundIds)
        {
            $music = new SoundList(array(['id', array_unique($soundIds)]));
            if (!$music->error)
            {
                // tab
                $data    = $music->getListviewData();
                $tabData = [];

                if (array_filter(array_column($zoneMusic, 'worldStateId')))
                {
                    $tabData['extraCols'] = ['$Listview.extraCols.condition'];

                    foreach ($soundIds as $sId)
                        if (!empty($zoneMusic[$sId]['worldStateId']))
                            Conditions::extendListviewRow($data[$sId], Conditions::SRC_NONE, $this->typeId, [Conditions::WORLD_STATE, $zoneMusic[$sId]['worldStateId'], $zoneMusic[$sId]['worldStateValue']]);
                }

                $tabData['data'] = $data;

                $this->lvTabs->addListviewTab(new Listview($tabData, SoundList::$brickFile));

                $this->extendGlobalData($music->getJSGlobals(GLOBALINFO_SELF));

                $typeFilter = function(array $music, int $type) use ($data) : array
                {
                    $result = [];
                    foreach (array_filter($music, fn ($x) => $x['type'] == $type) as $sId => $_)
                        $result = array_merge($result, $data[$sId]['files'] ?? []);

                    return $result;
                };

                // audio controls (order how it appears on page)
                // [title, data, divID, options]
                if ($_ = $typeFilter($zoneMusic, 2))
                    $this->zoneMusic[] = [Lang::sound('music'), $_, 'zonemusic', (object)['loop' => true]];

                if ($_ = $typeFilter($zoneMusic, 3))
                    $this->zoneMusic[] = [Lang::sound('intro'), $_, 'zonemusicintro', (object)[]];

                if ($_ = $typeFilter($zoneMusic, 1))
                    $this->zoneMusic[] = [Lang::sound('ambience'), $_, 'soundambience', (object)['loop' => true]];
            }
        }

        // tab: condition-for
        $cnd = new Conditions();
        $cnd->getByCondition(Type::ZONE, $this->typeId)->prepare();
        if ($tab = $cnd->toListviewTab('condition-for', '$LANG.tab_condition_for'))
        {
            $this->extendGlobalData($cnd->getJSGlobals());
            $this->lvTabs->addDataTab(...$tab);
        }

        // aowow - custom start: the points of interest this zone's gossip options mark on the map
        // points_of_interest has no zone column; it is reached through the gossip menus of the
        // NPCs that spawn here
        if ($poiData = self::getPOIsForZone($this->typeId))
        {
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $poiData,
                'name' => Lang::zone('poi'),
                'id'   => 'poi'
            ), 'poi', 'poi'));
        }
        // aowow - custom end

        // tab: entry requirements - access_requirement of the instance map, per difficulty; a continent has none
        if (!in_array($mapId, [0, 1, 530, 571]) && ($tab = AccessRequirements::getListview($this, [$mapId])))
            $this->lvTabs->addListviewTab($tab);
    }

    private function addMoveLocationMenu(int $_parentArea, int $parentFloor) : void
    {
        // hide for non-staff
        if (!User::isInGroup(U_GROUP_EMPLOYEE))
            return;

        $worldPos = WorldPosition::getForGUID(Type::ZONE, $this->typeId);
        if (!$worldPos)
            return;

        $menu = Util::buildPosFixMenu($worldPos[$this->typeId]['mapId'], $worldPos[$this->typeId]['mapX'], $worldPos[$this->typeId]['mapY'], Type::ZONE, $this->typeId, $_parentArea, $parentFloor);
        if (!$menu)
            return;

        $menu = [1002, 'Edit DB Entry', null, $menu];

        $this->addScript([SC_JS_STRING, '$(document).ready(function () { mn_staff.push('.Util::toJSON(array_values($menu)).'); });']);
    }

    protected function generateMetadata(bool $useArticle = true) : void
    {
        $this->metaTags[] = ['property' => 'og:title', 'content' => $this->h1];
        $this->metaTags[] = ['property' => 'og:type',  'content' => 'article'];

        if ($f = ($this->zoneMusic['music'][0] ?? null))
        {
            $this->metaTags[] = ['property' => 'og:audio',      'content' => $f['url']];
            $this->metaTags[] = ['property' => 'og:audio:type', 'content' => $f['type']];
        }

        $cat = $this->subject->getField('category');

        $keywords = [$this->h1, Util::ucFirst(Lang::game('zone')), Lang::zone('cat', $cat), Lang::zone('territories', $this->subject->getField('faction'))];

        $n = Lang::zone('territories', $this->subject->getField('faction')).' '.Lang::game('zone');
        if ($t = $this->subject->getField('type'))
        {
            $n = Lang::main('parensFmt', [$n, Lang::zone('instanceTypes', $t)]);
            $keywords[] = Lang::zone('instanceTypes', $t);
        }

        $desc  = Lang::meta('description', 'genPage', [$this->h1, $n]);
        $desc .= ' '.Lang::meta('inCategory', [Lang::zone('cat', $cat)]);

        if ($cat == 2 || $cat == 3)
            $keywords[] = Lang::game('expansions', $this->subject->getField('expansion'));

        array_unshift($this->metaTags, ['name' => 'keywords', 'content' => [...$keywords, ...Lang::meta('tags', 'generic')]]);

        $this->buildBasicMetadata($desc);

        $this->buildLdJson();
    }

    // aowow - custom start: BattlemasterList.dbc / LFGDungeons.dbc lookups
    // both tables are written by the `zones` setup step and stay in the aowow DB unless setup ran
    // with --delete, so every one of these guards the table before touching it

    // aowow - custom
    /** infobox lines for the AreaTable.dbc flags TrinityCore reads; only the exceptions get a line */
    private function getAreaFlagLines(bool $isZone) : array
    {
        $flags    = $this->subject->getField('flags');
        $mapId    = $this->subject->getField('mapIdBak');
        $lines    = [];

        // Spell::EffectDuel - both duelists must stand in an area with the flag
        if (!($flags & AREA_FLAG_ALLOW_DUELS))
            $lines[] = Lang::zone('noDuels');

        // Player::UpdateArea - IsInFFAPvPArea
        if ($flags & AREA_FLAG_ARENA)
            $lines[] = Lang::zone('ffaPvP');

        // Player::UpdateZone - rested in the whole zone, and players of the other faction are hostile there even on a PvE realm
        if ($isZone && $flags & AREA_FLAG_CAPITAL)
            $lines[] = Lang::zone('capital');

        // Player::UpdateArea - REST_FLAG_IN_FACTION_AREA
        $rest = ($flags & AREA_FLAG_REST_ZONE_ALLIANCE ? SIDE_ALLIANCE : 0) | ($flags & AREA_FLAG_REST_ZONE_HORDE ? SIDE_HORDE : 0);
        if ($rest)
            $lines[] = Lang::zone('restArea', [Lang::concat(array_filter([SIDE_ALLIANCE, SIDE_HORDE], fn($s) => $rest & $s), callback: fn($s) => Lang::game('si', $s))]);

        // Spell::CheckCast - SPELL_AURA_FLY / SPELL_AURA_MOD_INCREASE_MOUNTED_FLIGHT_SPEED fail with SPELL_FAILED_NOT_HERE
        if ($flags & AREA_FLAG_NO_FLY_ZONE)
            $lines[] = Lang::zone('noFly');
        // SpellInfo::CheckLocation - SPELL_ATTR4_CAST_ONLY_IN_OUTLAND (flying mounts) needs AreaTableEntry::IsFlyable()
        else if (ZoneList::isFlyable($flags, $mapId))
        {
            // Player::CanFlyInZone - Northrend also needs Cold Weather Flying
            if ($mapId == 571)
            {
                $lines[] = Lang::zone('flyableReq', [ZoneList::SPELL_COLD_WEATHER_FLYING]);
                $this->extendGlobalIds(Type::SPELL, ZoneList::SPELL_COLD_WEATHER_FLYING);
            }
            else
                $lines[] = Lang::zone('flyable');
        }

        // Map::GetFullTerrainStatusForPosition - outside of any WMO the area decides indoors / outdoors
        if (ZoneList::isIndoors($flags))
            $lines[] = Lang::zone('indoors');

        // WorldSession::HandleHearthAndResurrect
        if ($flags & AREA_FLAG_WINTERGRASP_2)
            $lines[] = Lang::zone('hearthAndRez');

        return $lines;
    }

    private static function hasTable(string $tbl, bool $aowow = true) : bool
    {
        static $known = [];

        return $known[($aowow ? 'a:' : 'w:').$tbl] ??= (bool)($aowow ? DB::Aowow() : DB::World())->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    private static function getBattlemasterList(int $mapId) : ?array
    {
        if ($mapId <= 0 || !self::hasTable('dbc_battlemasterlist'))
            return null;

        $r = DB::Aowow()->selectRow('SELECT `id`, `minLevel`, `maxLevel`, `maxPlayers` FROM dbc_battlemasterlist WHERE `mapId` = %i AND `moreMapId` < 0 LIMIT 1', $mapId);

        return $r ? array_map('intVal', $r) : null;
    }

    private static function getLFGDungeon(int $mapId) : ?array
    {
        if ($mapId <= 0 || !self::hasTable('dbc_lfgdungeons'))
            return null;

        // a map can hold several difficulties; the normal one carries the bracket players actually queue at
        $r = DB::Aowow()->selectRow('SELECT `id`, `levelMin`, `levelMax`, `targetLevel`, `type`, `expansion` FROM dbc_lfgdungeons WHERE `mapId` = %i ORDER BY `difficulty` ASC LIMIT 1', $mapId);

        return $r ? array_map('intVal', $r) : null;
    }

    /** LFGDungeonGroup.dbc - the group every difficulty of the map is listed under, with its parent group if it has one */
    private static function getLFGGroups(int $mapId) : array
    {
        if ($mapId <= 0 || !self::hasTable('dbc_lfgdungeons'))
            return [];

        $loc  = Lang::getLocale()->value;
        $rows = DB::Aowow()->selectAssoc(
           'SELECT   g.`id` AS ARRAY_KEY, MAX(IFNULL(NULLIF(g.`name_loc'.$loc.'`, ""), g.`name_loc0`)) AS "name", MAX(IFNULL(NULLIF(p.`name_loc'.$loc.'`, ""), p.`name_loc0`)) AS "parent"
            FROM     dbc_lfgdungeons d
            JOIN     ::lfgdungeongroup g ON g.`id` = d.`groupId`
            LEFT JOIN ::lfgdungeongroup p ON p.`id` = g.`parentGroupId` AND p.`id` <> g.`id`
            WHERE    d.`mapId` = %i
            GROUP BY g.`id`
            ORDER BY MIN(d.`difficulty`) ASC',
            $mapId
        ) ?: [];

        return array_values(array_map(fn($r) => $r['parent'] ? $r['parent'].' &ndash; '.$r['name'] : $r['name'], array_filter($rows, fn($r) => $r['name'])));
    }

    /** MapDifficulty.dbc RaidDuration of every difficulty that keeps a lockout, labeled by difficulty when there is more than one */
    private static function getLockouts(int $mapId) : string
    {
        if ($mapId <= 0 || !self::hasTable('dbc_mapdifficulty') || !self::hasTable('dbc_map'))
            return '';

        $rows = DB::Aowow()->selectAssoc(
           'SELECT md.`difficulty`, md.`raidDuration`, md.`nPlayer`, m.`areaType`
            FROM   dbc_mapdifficulty md
            JOIN   dbc_map m ON m.`id` = md.`mapId`
            WHERE  md.`mapId` = %i AND md.`raidDuration` > 0
            ORDER BY md.`difficulty` ASC',
            $mapId
        ) ?: [];

        if (!$rows)
            return '';

        $out = [];
        foreach ($rows as $r)
        {
            // InstanceSaveManager::LoadResetTimes(): uint32((RaidDuration * rate / DAY) * DAY), at least DAY - at rate 1
            $days = max(1, intdiv((int)$r['raidDuration'], DAY));
            $time = Lang::formatTime($days * DAY * 1000);

            // Difficulty: a raid (MAP_RAID) has 10 / 25 normal, then 10 / 25 heroic; a dungeon normal, then heroic
            $heroic = $r['areaType'] == 2 ? $r['difficulty'] >= 2 : $r['difficulty'] >= 1;
            $out[]  = [Lang::zone($heroic ? 'lockoutModeHc' : 'lockoutMode', [(int)$r['nPlayer']]), $time];
        }

        if (count(array_unique(array_column($out, 1))) == 1)
            return $out[0][1];

        return Lang::concat($out, Lang::CONCAT_NONE, fn($x) => "\n".$x[0].Lang::main('colon').$x[1]);
    }

    /**
     * ChatChannels.dbc, filtered as Player::CanJoinConstantChannelInZone() does for this zone and named as
     * Channel::GetChannelName() names them: a global channel has one name, a city channel is named after
     * LANG_CHANNEL_CITY and every other one after the zone
     */
    private function getChatChannels() : array
    {
        $rows = DB::Aowow()->selectAssoc('SELECT `id`, `flags`, `name_loc0`, `name_loc'.Lang::getLocale()->value.'` AS "name" FROM ::chatchannels ORDER BY `id` ASC') ?: [];
        if (!$rows)
            return [];

        $flags    = $this->subject->getField('flags');
        $zoneName = $this->h1;
        // the core names it after the zone's AreaTable.dbc row; the page title may be the map's name instead
        if (self::hasTable('dbc_areatable') && ($_ = DB::Aowow()->selectRow('SELECT `name_loc0`, `name_loc'.Lang::getLocale()->value.'` AS "name" FROM dbc_areatable WHERE `id` = %i', $this->typeId)))
            $zoneName = $_['name'] ?: $_['name_loc0'];
        $cityName = null;
        $out      = [];

        foreach ($rows as $r)
        {
            $cf   = (int)$r['flags'];
            $name = $r['name'] ?: $r['name_loc0'];
            if (!$name)
                continue;

            if ($cf & self::CHANNEL_DBC_FLAG_ZONE_DEP && $flags & AREA_FLAG_ARENA_INSTANCE)
                continue;

            if ($cf & self::CHANNEL_DBC_FLAG_CITY_ONLY && !($flags & AREA_FLAG_SLAVE_CAPITAL))
                continue;

            if (!($cf & self::CHANNEL_DBC_FLAG_GLOBAL))
            {
                if ($cf & self::CHANNEL_DBC_FLAG_CITY_ONLY)
                    $name = str_replace('%s', $cityName ??= self::getCityChannelName(), $name);
                else
                    $name = str_replace('%s', $zoneName, $name);
            }

            // a guild member is kept out of it
            if ($cf & self::CHANNEL_DBC_FLAG_GUILD_REQ)
                $name .= ' ('.Lang::zone('channelNoGuild').')';

            $out[] = str_replace('[', '\\[', $name);
        }

        return $out;
    }

    /** trinity_string LANG_CHANNEL_CITY, which a city channel's name is completed with */
    private static function getCityChannelName() : string
    {
        if (!self::hasTable('trinity_string', false))
            return 'City';

        $r = DB::World()->selectRow('SELECT * FROM trinity_string WHERE `entry` = %i', self::LANG_CHANNEL_CITY);
        if (!$r)
            return 'City';

        $loc = Lang::getLocale()->value;

        return ($loc ? ($r['content_loc'.$loc] ?? null) : null) ?: ($r['content_default'] ?? 'City');
    }

    /** Map.dbc LoadingScreenID resolved through LoadingScreens.dbc, as an image if `simpleimg` has extracted it */
    private static function getLoadingScreen(int $mapId) : ?string
    {
        if ($mapId < 0 || !self::hasTable('dbc_map'))
            return null;

        $file = DB::Aowow()->selectCell('SELECT ls.`fileName` FROM dbc_map m JOIN ::loadingscreens ls ON ls.`id` = m.`loadingScreenId` WHERE m.`id` = %i', $mapId);
        if (!$file)
            return null;

        // Interface\Glues\LoadingScreens\LoadScreenDeadmines.blp -> loadscreendeadmines.jpg, as simpleimg writes it
        $base = strtolower(preg_replace('/\.blp$/i', '', substr(strrchr('\\'.$file, '\\'), 1)));
        if (!file_exists('static/images/wow/loadingscreens/'.$base.'.jpg'))
            return null;

        $src = Cfg::get('STATIC_URL').'/images/wow/loadingscreens/'.$base.'.jpg';

        // the client stretches every screen to 4:3, whatever size the texture has
        return "\n".'[url='.$src.'][img src='.$src.' width=256 height=192 border=0][/url]';
    }

    /**
     * `battleground_template` - what the server enforces, which the client's dbc does not know
     * the bracket is in both, and it is the world DB one that decides who may queue
     */
    private static function getBattlegroundTemplate(int $bgTypeId) : array
    {
        if ($bgTypeId <= 0 || !self::hasTable('battleground_template', false))
            return [];

        // the columns were renamed across TC revisions, so the row is read whole and its keys matched lowercased
        $r = DB::World()->selectRow('SELECT * FROM battleground_template WHERE `ID` = %i', $bgTypeId);

        return $r ? array_change_key_case($r, CASE_LOWER) : [];
    }

    /** the teleport point of `lfg_dungeon_template`, as a map pin where the instance has a floor map, else as coordinates */
    private static function getLFGEntrance(int $dungeonId, int $mapId) : ?string
    {
        if ($dungeonId <= 0 || !self::hasTable('lfg_dungeon_template', false))
            return null;

        if (!($r = DB::World()->selectRow('SELECT `position_x`, `position_y`, `position_z` FROM lfg_dungeon_template WHERE `dungeonId` = %i', $dungeonId)))
            return null;

        if ($pt = WorldPosition::toZonePos($mapId, (float)$r['position_x'], (float)$r['position_y']))
        {
            $pt   = $pt[0];
            $pins = str_pad((string)(int)round($pt['posX'] * 10), 3, '0', STR_PAD_LEFT).str_pad((string)(int)round($pt['posY'] * 10), 3, '0', STR_PAD_LEFT);

            return '[lightbox=map zone='.$pt['areaId'].($pt['floor'] > 1 ? ' floor='.($pt['floor'] - 1) : '').' pins='.$pins.']'.Lang::nf($pt['posX'], 1).', '.Lang::nf($pt['posY'], 1).'[/lightbox]';
        }

        return implode(', ', array_map(fn($v) => Lang::nf((float)$v, 1), [$r['position_x'], $r['position_y'], $r['position_z']]));
    }

    /** `lfg_dungeon_rewards` - the quest the Dungeon Finder hands out for a run, by level cap */
    private static function getLFGRewards(int $dungeonId) : array
    {
        if ($dungeonId <= 0 || !self::hasTable('lfg_dungeon_rewards', false))
            return [];

        $rows = DB::World()->selectAssoc(
           'SELECT `maxLevel`, `firstQuestId`, `otherQuestId` FROM lfg_dungeon_rewards WHERE `dungeonId` = %i ORDER BY `maxLevel` ASC',
            $dungeonId
        ) ?: [];

        return array_map(fn($r) => array_map('intVal', $r), $rows);
    }

    /** `instance_template` - what the server knows about an instance map that the dbc does not */
    private function getInstanceTemplate(int $mapId, ?array $portal = null) : array
    {
        if ($mapId <= 0 || !self::hasTable('instance_template', false))
            return [];

        if (!($r = DB::World()->selectRow('SELECT * FROM instance_template WHERE `map` = %i', $mapId)))
            return [];

        $r   = array_change_key_case($r, CASE_LOWER);
        $out = [];

        // only the exception is worth a line - an instance blocks mounts unless it says otherwise
        if (!empty($r['allowmount']))
            $out[] = Lang::zone('mountsAllowed');

        // the map an instance is entered from, which is how the core groups its resets
        if ($parent = (int)($r['parent'] ?? 0))
        {
            // the zone's own spawn row marks the entrance on the map it is entered from
            if ($portal)
                $out[] = Lang::zone('enteredFrom').Lang::main('colon').self::makeMapLink($portal);
            // without a position a continent is all there is to name; its pseudo zone is beyond the [zone] tag's positive ids
            else if (isset(WorldPosition::CONTINENT_MAPS[$parent]))
                $out[] = Lang::zone('enteredFrom').Lang::main('colon').'[url=?zone='.WorldPosition::CONTINENT_MAPS[$parent].']'.ZoneList::getName(WorldPosition::CONTINENT_MAPS[$parent]).'[/url]';
            else if ($zoneId = (int)DB::Aowow()->selectCell('SELECT `id` FROM ::zones WHERE `mapId` = %i AND `parentArea` = 0 AND `id` > 0 AND (`cuFlags` & %i) = 0 LIMIT 1', $parent, CUSTOM_EXCLUDE_FOR_LISTVIEW))
            {
                $this->extendGlobalIds(Type::ZONE, $zoneId);
                $out[] = Lang::zone('enteredFrom').Lang::main('colon').'[zone='.$zoneId.']';
            }
        }

        if (($script = trim((string)($r['script'] ?? ''))) && User::canSee(U_GROUP_STAFF))
            $out[] = Lang::zone('instanceScript').Lang::main('colon').$script;

        return $out;
    }

    /**
     * a [lightbox=map] link to the map a spawn row sits on, pinned at its position
     * the pin code is the tile position - six digits, zero-padded per axis - the
     * client side decodes back into the same (areaX, areaY) the mapper displays
     */
    private static function makeMapLink(array $spawn) : string
    {
        $pins = str_pad((int)round($spawn['areaX'] * 10), 3, '0', STR_PAD_LEFT) . str_pad((int)round($spawn['areaY'] * 10), 3, '0', STR_PAD_LEFT);

        return '[lightbox=map zone='.$spawn['areaId'].' '.($spawn['floor'] > 1 ? 'floor='.($spawn['floor'] - 1) : '').' pins='.$pins.']'.ZoneList::getName($spawn['areaId']).'[/lightbox]';
    }

    private static function getBattlemastersFor(int $bgTypeId) : array
    {
        if ($bgTypeId <= 0 || !DB::World()->selectCell('SHOW TABLES LIKE %s', 'battlemaster_entry'))
            return [];

        $ids = DB::World()->selectCol('SELECT `entry` FROM battlemaster_entry WHERE `bg_template` = %i', $bgTypeId) ?: [];

        return array_values(array_filter(array_map('intVal', $ids)));
    }

    /** `game_event_battleground_holiday` - which Call to Arms events rotate this battleground in */
    private static function getBattlegroundHoliday(int $bgTypeId) : array
    {
        if ($bgTypeId <= 0 || !self::hasTable('game_event_battleground_holiday', false))
            return [];

        $rows = DB::World()->selectAssoc('SELECT * FROM game_event_battleground_holiday') ?: [];

        $out = [];
        foreach ($rows as $r)
        {
            $lc   = array_change_key_case($r, CASE_LOWER);
            $flag = (int)($lc['bgflag'] ?? $lc['bg_flag'] ?? $lc['battleground'] ?? $lc['bg'] ?? 0);
            if ($flag == $bgTypeId && ($ev = (int)($lc['evententry'] ?? $lc['event'] ?? 0)))
                $out[$ev] = $ev;
        }

        return array_values($out);
    }

    /**
     * `points_of_interest` has no zone column, so the ones a zone page can show are reached
     * through the gossip menus of the NPCs that spawn there
     */
    private static function getPOIsForZone(int $areaId) : array
    {
        foreach (['points_of_interest', 'gossip_menu', 'gossip_menu_option', 'creature_template', 'creature'] as $tbl)
            if (!self::hasTable($tbl, false))
                return [];

        $guids = DB::Aowow()->selectCol('SELECT `guid` FROM ::creature_spawns WHERE `areaId` = %i AND `guid` > 0 AND `areaX` > 0 AND `areaY` > 0', $areaId);
        if (!$guids)
            return [];

        // 3.3.5 spells the columns differently from newer cores; both are tried, as in Gossip
        $rows = DB::World()->selectAssoc(
           'SELECT poi.`ID` AS "id", MIN(poi.`PositionX`) AS "x", MIN(poi.`PositionY`) AS "y", MIN(poi.`Icon`) AS "icon", MIN(poi.`Name`) AS "name"
            FROM   creature c
            JOIN   creature_template ct ON ct.`entry` = c.`id`
            JOIN   gossip_menu gm ON gm.`MenuID` = ct.`gossip_menu_id`
            JOIN   gossip_menu_option gmo ON gmo.`MenuID` = gm.`MenuID` AND gmo.`ActionPoiID` > 0
            JOIN   points_of_interest poi ON poi.`ID` = gmo.`ActionPoiID`
            WHERE  c.`guid` IN %in
            GROUP BY poi.`ID`', $guids
        );

        if ($rows === null)
        {
            $rows = DB::World()->selectAssoc(
               'SELECT poi.`entry` AS "id", MIN(poi.`x`) AS "x", MIN(poi.`y`) AS "y", MIN(poi.`icon`) AS "icon", MIN(poi.`icon_name`) AS "name"
                FROM   creature c
                JOIN   creature_template ct ON ct.`entry` = c.`id`
                JOIN   gossip_menu gm ON gm.`MenuID` = ct.`gossip_menu_id`
                JOIN   gossip_menu_option gmo ON gmo.`MenuID` = gm.`MenuID` AND gmo.`ActionPoiID` > 0
                JOIN   points_of_interest poi ON poi.`entry` = gmo.`ActionPoiID`
                WHERE  c.`guid` IN %in
                GROUP BY poi.`entry`', $guids
            ) ?: [];
        }

        $data = [];
        foreach ($rows as $r)
        {
            $name = trim((string)$r['name']);
            $x    = (float)$r['x'];
            $y    = (float)$r['y'];

            $poi = array(
                'id'      => (int)$r['id'],
                'name'    => $name !== '' && $name[0] == '$' ? ' '.$name : $name,
                'zone'    => $areaId,
                'location' => [$areaId],
                'x'       => $x,
                'y'       => $y
            );

            $data[] = $poi;
        }

        return $data;
    }
    // aowow - custom end

    // aowow - custom start: graveyard and weather lookups

    /** the graveyards linked to the zone as `graveyard` listview rows; the faction column names the side this zone's link is restricted to */
    private function getGraveyards(int $areaId) : array
    {
        if (!self::hasTable('graveyard_zone', false))
            return [];

        $links = DB::World()->selectCol('SELECT `ID` AS ARRAY_KEY, `Faction` FROM graveyard_zone WHERE `GhostZone` = %i', $areaId) ?: [];
        if (!$links)
            return [];

        $rows = Graveyard::getListviewData(array_keys($links), $zoneIds);
        if ($zoneIds)
            $this->extendGlobalIds(Type::ZONE, ...$zoneIds);

        $checkUse = self::hasTable('dbc_worldsafelocs') && self::hasTable('dbc_map');

        foreach ($rows as &$row)
        {
            // faction template: 469 Alliance, 67 Horde, 0 any
            $open = match ((int)$links[$row['id']])
            {
                469     => Graveyard::SIDE_ALLIANCE,
                67      => Graveyard::SIDE_HORDE,
                default => Graveyard::SIDE_ALLIANCE | Graveyard::SIDE_HORDE
            };
            $row['faction'] = $open == (Graveyard::SIDE_ALLIANCE | Graveyard::SIDE_HORDE) ? 0 : $open;

            // links the core never sends a ghost through, see Graveyard::supersededBy()
            if ($checkUse && ($lost = Graveyard::supersededBy($row['id'], $areaId)) && array_sum(array_keys($lost)) == $open)
                $row['unused'] = Lang::zone('graveyardUnused');
        }

        return $rows;
    }

    /** the seasonal chances of `game_weather`, summarised as the wettest season */
    private static function getWeather(int $areaId) : ?string
    {
        if (!self::hasTable('game_weather', false))
            return null;

        if (!($r = DB::World()->selectRow('SELECT * FROM game_weather WHERE `zone` = %i', $areaId)))
            return null;

        $lc    = array_change_key_case($r, CASE_LOWER);
        $parts = [];

        foreach (['rain', 'snow', 'storm'] as $what)
        {
            $max = 0;
            foreach (['spring', 'summer', 'fall', 'winter'] as $season)
                $max = max($max, (int)($lc[$season.'_'.$what.'_chance'] ?? 0));

            if ($max)
                $parts[] = Lang::zone('weatherTypes', $what).' '.$max.'%';
        }

        if (!$parts)
            return null;

        // the script the weather is handed to (WeatherMgr: `ScriptName`), read nowhere else
        $out = implode(', ', $parts);
        if ($_ = trim((string)($lc['scriptname'] ?? '')))
            $out .= ' [small class=q0](Script'.Lang::main('colon').$_.')[/small]';

        return $out;
    }
    // aowow - custom end
}

?>
