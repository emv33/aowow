<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class NpcBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType  = CACHE_TYPE_DETAIL_PAGE;

    protected  string $template   = 'npc';
    protected  string $pageName   = 'npc';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 4];

    protected  array  $scripts    = [[SC_CSS_FILE, 'css/Profiler.css']];

    public  int    $type        = Type::NPC;
    public  int    $typeId      = 0;
    public  array  $placeholder = [];
    public  array  $accessory   = [];
    public ?array  $quotes      = null;
    public  array  $reputation  = [];
    public  string $subname     = '';
    public  string $modePills   = '';                   // aowow - custom
    public ?Markup $splineChains = null;                // aowow - custom

    private  CreatureList $subject;
    private ?CreatureList $altNPCs    = null;
    private  array        $soundIds   = [];
    private  array        $criteriaOf = [];
    private ?SpawnTab     $spawnTab   = null;            // aowow - custom
    private  array        $saiBoxOf   = [];             // aowow - custom: guid => id of the SmartAI box showing its own script

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId     = intVal($id);
        $this->contribute = Type::getClassAttrib($this->type, 'contribute') ?? CONTRIBUTE_NONE;
    }

    protected function generate() : void
    {
        $this->applyXRef();                                 // aowow - custom
        $this->rawRow = RawRow::buildFor($this->type, $this->typeId);   // aowow - custom
        $greetingJSG = [];
        $this->questGreeting = Gossip::buildGreetingFor(Type::NPC, $this->typeId, $greetingJSG);   // aowow - custom
        $this->extendGlobalData($greetingJSG);

        $this->subject = new CreatureList(array(['id', $this->typeId]));
        if ($this->subject->error)
            $this->generateNotFound(Lang::game('npc'), Lang::npc('notFound'));

        $this->h1      = Util::htmlEscape($this->subject->getField('name', true));
        $this->subname = Util::htmlEscape($this->subject->getField('subname', true));

        // aowow - custom: which difficulties of its instance a member of a difficulty set is used in
        $_modes = $this->subject->getModes();
        if ($_modes)
            $this->modePills = CreatureList::modePills(...$_modes);

        $this->gPageInfo += array(
            'type'   => $this->type,
            'typeId' => $this->typeId,
            'name'   => $this->subject->getField('name', true)
        );

        $_typeFlags  = $this->subject->getField('typeFlags');
        $_altIds     = [];


        /*************/
        /* Menu Path */
        /*************/

        $this->breadcrumb[] = $this->subject->getField('type');
        if ($_ = $this->subject->getField('family'))
            $this->breadcrumb[] = $_;


        /**************/
        /* Page Title */
        /**************/

        array_unshift($this->title, $this->subject->getField('name', true), mb_strtoupper(Lang::game('npc')));


        /***********************/
        /* Difficulty versions */
        /***********************/

        if ($this->subject->getField('cuFlags') & NPC_CU_DIFFICULTY_DUMMY)
            $this->placeholder = [$this->subject->getField('parentId'), $this->subject->getField('parent', true)];
        else
        {
            for ($i = 1; $i < 4; $i++)
                if ($_ = $this->subject->getField('difficultyEntry'.$i))
                    $_altIds[$_] = $i;

            if ($_altIds)
                $this->altNPCs = new CreatureList(array(['id', array_keys($_altIds)]));
        }

        if ($_ = DB::World()->selectCol('SELECT DISTINCT `entry` FROM vehicle_template_accessory WHERE `accessory_entry` = %i', $this->typeId))
        {
            $vehicles = new CreatureList(array(['id', $_]));
            foreach ($vehicles->iterate() as $id => $__)
                $this->accessory[] = [$id, $vehicles->getField('name', true)];
        }


        /**********************/
        /* Determine Map Type */
        /**********************/

        $spawnData = DB::Aowow()->selectAssoc('SELECT `guid` AS "0", `ScriptName` AS "1", `StringId` AS "2", `areaId` AS "3" FROM ::creature_spawns WHERE `typeId` = %i ORDER BY `guid` ASC', $this->typeId);

        $mapType = 0;
        if (count($areaId = array_unique(array_column($spawnData, 3))) == 1)
        {
            $mapType = match (DB::Aowow()->selectCell('SELECT `type` FROM ::zones WHERE `id` = %i', ...$areaId))
            {
                // MAP_TYPE_DUNGEON,
                MAP_TYPE_DUNGEON_HC    => 1,
                // MAP_TYPE_RAID,
                MAP_TYPE_MMODE_RAID,
                MAP_TYPE_MMODE_RAID_HC => 2,
                default                => 0
            };
        }
        // npc is difficulty dummy: get max difficulty from parent npc
        if ($this->placeholder && ($mt = DB::Aowow()->selectCell('SELECT IF(`difficultyEntry1` = %i, 1, 2) FROM ::creature WHERE `difficultyEntry1` = %i OR `difficultyEntry2` = %i OR `difficultyEntry3` = %i', $this->typeId, $this->typeId, $this->typeId, $this->typeId)))
            $mapType = max($mapType, $mt);
        // npc has difficulty dummys: 2+ dummies -> definitely raid (10/25 + hc); 1 dummy -> may be heroic (used here), but may also be 10/25-raid
        if ($_altIds)
            $mapType = max($mapType, count($_altIds) > 1 ? 2 : 1);
        // for event encounters a single npc may be reused over multiple difficulties but have different chests assigned
        if ($d = DB::Aowow()->selectCell('SELECT MAX(`difficulty`) FROM ::loot_link WHERE `npcId` IN %in', array_merge($_altIds, [$this->typeId])))
            $mapType = max($mapType, $d > 2 ? 2 : 1);
        // aowow - custom: the instance creaturedifficulty found for the set beats the guesses above
        if ($_modes && $_modes[0] != CreatureList::MODE_KIND_UNKNOWN)
            $mapType = $_modes[0];


        // aowow - custom: the spawns, read before the infobox, which may only state for the whole entry what holds for every spawn
        $this->spawnTab = new SpawnTab($this, Type::NPC, $this->typeId, $this->spawnFacts());
        $common         = $this->spawnTab->getCommon();
        $hasSpawns      = $this->spawnTab->hasSpawns();


        /***********/
        /* Infobox */
        /***********/

        $infobox = Lang::getInfoBoxForFlags($this->subject->getField('cuFlags'));

        // aowow - custom: the events of every spawn; those of only some are in their row of the Spawns tab (upstream: any spawn's events)
        if ($_ = $common['event'] ?? null)
            $infobox[] = $_;

        // Level
        if ($this->subject->getField('rank') != NPC_RANK_BOSS)
        {
            $level  = $this->subject->getField('minLevel');
            $maxLvl = $this->subject->getField('maxLevel');
            if ($level < $maxLvl)
                $level .= ' - '.$maxLvl;
        }
        else                                                // Boss Level
            $level = '??';

        $infobox[] = Lang::game('level').Lang::main('colon').$level;

        // Classification
        if ($_ = $this->subject->getField('rank'))          //  != NPC_RANK_NORMAL
        {
            $str = $this->subject->isBoss() ? '[span class=icon-boss]'.Lang::npc('rank', $_).'[/span]' : Lang::npc('rank', $_);
            $infobox[] = Lang::npc('classification', [$str]);
        }

        // aowow - custom: Mode
        if ($_modes && ($_ = CreatureList::modeLabels(...$_modes)))
            $infobox[] = Lang::game('mode').implode(', ', array_column($_, 1));

        // Reaction
        $color = fn (int $r) : string => match($r)
        {
             1      => 'q2',                                // q2  green
            -1      => 'q10',                               // q10 red
            default => 'q'                                  // q   yellow
        };
        $infobox[] = Lang::npc('react', ['[color='.$color($this->subject->getField('A')).']A[/color] [color='.$color($this->subject->getField('H')).']H[/color]']);

        // Faction
        $this->extendGlobalIds(Type::FACTION, $this->subject->getField('factionId'));
        $infobox[] = Util::ucFirst(Lang::game('faction')).Lang::main('colon').'[faction='.$this->subject->getField('factionId').']';

        // Tameable
        if ($fa = $this->subject->getTameable())
        {
            if ($_ = Lang::exist('game', 'fa', $fa))
                $infobox[] = Lang::npc('tameable', ['[url=pet='.$fa.']'.$_.'[/url]']);
            else
                $infobox[] = Lang::npc('tameable', [Lang::npc('petFamily') . '#' . $fa]);
        }

        // Wealth
        if ($_ = intVal(($this->subject->getField('minGold') + $this->subject->getField('maxGold')) / 2))
            $infobox[] = Lang::npc('worth', ['[tooltip=tooltip_avgmoneydropped][money='.$_.'][/tooltip]']);

        // is Vehicle
        if ($this->subject->getField('vehicleId'))
        {
            $infobox[] = Lang::npc('vehicle');

            // aowow - custom: vehicle_template; Unit::_ExitVehicle() despawns a summoned vehicle this long after its owner exits (default 1ms)
            if ($_ = DB::World()->selectCell('SELECT `despawnDelayMs` FROM vehicle_template WHERE `creatureId` = %i', $this->typeId))
                $infobox[] = Lang::npcExtra('vehicleDespawn', [DateTime::formatTimeElapsedFloat($_)]);
        }

        // is visible as ghost (redundant to extraFlags)
        if ($this->subject->getField('npcflag') & (NPC_FLAG_SPIRIT_HEALER | NPC_FLAG_SPIRIT_GUIDE))
            $infobox[] = Lang::npc('extraFlags', CREATURE_FLAG_EXTRA_GHOST_VISIBILITY);

        // aowow - custom start: what buying the next slot costs here
        // WorldSession::HandleBuyBankSlotOpcode() charges BankBagSlotPrices.dbc of the slot bought; the bank has 7 bag slots
        if ($this->subject->getField('npcflag') & NPC_FLAG_BANKER && ($_ = self::slotPrices('bankbagslotprices', 7)))
            $infobox[] = Lang::npcExtra('bankSlots').Lang::main('colon').$_;

        // WorldSession::HandleBuyStableSlot() charges StableSlotPrices.dbc of the slot bought, up to MAX_PET_STABLES
        if ($this->subject->getField('npcflag') & NPC_FLAG_STABLE_MASTER && ($_ = self::slotPrices('stableslotprices', 4)))
            $infobox[] = Lang::npcExtra('stableSlots').Lang::main('colon').$_;
        // aowow - custom end

        // id
        // aowow - custom start: equipment, formations and phasing
        // `creature_equip_template`, `creature_formations` and `phase_definitions` were unread
        // the lines below are per spawn: with spawns, only what every spawn has the same of (the rest is in the Spawns tab);
        // without any, what the template gives a summoned one
        if ($_ = $hasSpawns ? ($common['equip'] ?? null) : self::equipLine($this, self::equipmentSets($this->typeId), 1))
            $infobox[] = $_;

        if ($_ = $common['follows'] ?? null)
            $infobox[] = $_;

        if ($_ = $common['transport'] ?? null)
            $infobox[] = $_;

        if ($_ = $common['phase'] ?? null)
            $infobox[] = $_;

        // `creature_template_movement` and `creature_movement_override` were read nowhere, so every
        // creature was presented as if it moved like every other one
        if ($_ = $hasSpawns ? ($common['movement'] ?? null) : self::movementLine(self::templateMovement($this->typeId)))
            $infobox[] = $_;

        // the creature_template columns the setup step folds into the stats below or doesn't import at all
        if ($_ = $this->getUnitData())
            $infobox[] = Lang::npcExtra('unitData').Lang::main('colon').'[ul][li]'.implode('[/li][li]', $_).'[/li][/ul]';

        // `creature_template_addon` holds the mount a creature rides and the emote it stands in,
        // beyond the auras the spell tab already reads from the same row
        if ($hasSpawns)
        {
            foreach ($common as $key => $line)
                if (str_starts_with($key, 'addon:'))
                    $infobox[] = $line;
        }
        else if ($_ = self::templateAddon($this->typeId))
            array_push($infobox, ...self::addonLines($this, $_));

        // skin, linking to the npc search for every creature sharing it (same filter as the listview skin column)
        if ($_ = $this->subject->getField('textureString'))
            $infobox[] = Lang::npcExtra('skin').Lang::main('colon').'[url=?npcs&filter=cr=35;crs=0;crv='.urlencode($_).']'.$_.'[/url]';

        // `pet_levelstats` and `pet_name_generation` are keyed by creature entry, not by the pet
        // family `?pet=` is built on, so this is the only page they can hang off
        $this->levelCurve = self::buildPetTable($this->typeId);
        $this->splineChains = self::buildSplineChains($this->typeId);   // aowow - custom

        // the object side of this is imported by objects.ss.php; the creature side was not read at all
        if ($_ = self::getQuestItems($this->typeId))
        {
            foreach ($_ as $itemId)
                $this->extendGlobalIds(Type::ITEM, $itemId);

            $infobox[] = Lang::npcExtra('questItems').Lang::main('colon').Lang::concat(array_map(fn($x) => '[item='.$x.']', $_), Lang::CONCAT_NONE);
        }
        // aowow - custom end

        $infobox[] = Lang::npc('id') . $this->typeId;

        // aowow - custom: its loot tables, each on its own page
        if ($_ = LootTable::infoboxLine(['creature', $this->subject->getField('lootId')], ['pickpocketing', $this->subject->getField('pickpocketLootId')], ['skinning', $this->subject->getField('skinLootId')]))
            $infobox[] = $_;

        // original name
        if (Lang::getLocale() != Locale::EN)
            $infobox[] = Util::ucFirst(Lang::lang(Locale::EN->value) . Lang::main('colon')) . '[copy button=false]'.$this->subject->getField('name_loc0').'[/copy][/li]';

        if (User::canSee(U_GROUP_EMPLOYEE))
        {
            // aowow - custom: the AI / script every spawn runs - a spawn's own ScriptName replaces the template's; one that only some
            // run is in their row of the Spawns tab (upstream: the template's, with the spawns' own in a toggler)
            if ($_ = $hasSpawns ? ($common['script'] ?? null) : self::scriptLine((string)$this->subject->getField('ScriptOrAI')))
                $infobox[] = $_;

            // aowow - custom: no StringID line - the spawns' StringIds are in the Spawns tab, the template's in the raw template row (upstream: a StringID line, the spawns' in a toggler)

            // Mechanic immune
            if ($immuneMask = $this->subject->getField('mechanicImmuneMask'))
            {
                $mechanics = array_intersect_key(Lang::game('me'), Util::mask2bits($immuneMask, 1));

                array_walk($mechanics, fn(&$v, $k) => $v = '[url=?spells&filter=me='.$k.']'.$v.'[/url]');

                $mechanics = array_map(fn($x) => implode(', ', $x), array_chunk($mechanics, 3));

                $infobox[] = Lang::npc('mechanicimmune', ['[br]'.implode(',[br]', $mechanics)]);
            }
        }

        // npc flags
        if ($npcFlag = $this->subject->getField('npcflag'))
        {
            $buff = [];
            foreach (Lang::npc('npcFlags') as $idx => $str)
                if ($npcFlag & $idx)
                    $buff[] = $str;

            if ($buff)
                $infobox[] = Lang::npc('_npcFlags').'[ul][li]'.implode('[/li][li]', $buff).'[/li][/ul]';
        }

        // extra flags, plus the bits of unit_flags, unit_flags2 and type_flags that TDB sets by hand
        // (bits the core sets at runtime or never reads are skipped)
        $flagLines = function(int $flags, array $labels) : array
        {
            $buff = [];
            foreach ($labels as $mask => $str)
                if ($flags & $mask)
                    $buff[] = $str;

            return $buff;
        };

        $buff = [];
        if (User::canSee(U_GROUP_EMPLOYEE) && ($flagsExtra = $this->subject->getField('flagsExtra')))
            $buff = $flagLines($flagsExtra, Lang::npc('extraFlags'));

        $buff = array_merge(
            $buff,
            $flagLines($this->subject->getField('unitFlags'),  Lang::npcExtra('unitFlagLabels')),
            $flagLines($this->subject->getField('unitFlags2'), Lang::npcExtra('unitFlag2Labels')),
            $flagLines($_typeFlags,                            Lang::npcExtra('typeFlagLabels'))
        );

        if ($buff)
            $infobox[] = Lang::npc('_extraFlags').'[ul][li]'.implode('[/li][li]', $buff).'[/li][/ul]';

        // purely cosmetic type flags, listed like the others
        if ($buff = $flagLines($_typeFlags, Lang::npcExtra('typeFlagClientLabels')))
            $infobox[] = Lang::npcExtra('clientFlags').Lang::main('colon').'[ul][li]'.implode('[/li][li]', $buff).'[/li][/ul]';

        // aowow - custom: unit_class; links to the npc search, as ?class= is about player classes
        if ($_ = $this->subject->getField('unitClass'))
            $infobox[] = Lang::npcExtra('npcClass').Lang::main('colon').'[url=?npcs&filter=cr=107;crs='.$_.';crv=0]'.Lang::game('cl', $_).'[/url]';

        // Mode dummy references
        if ($this->altNPCs && User::canSee(U_GROUP_EMPLOYEE))
        {
            $this->extendGlobalData($this->altNPCs->getJSGlobals());
            $buff = Lang::npc('versions').'[ul]';
            foreach ($this->altNPCs->iterate() as $id => $__)
            {
                $buff .= '[li][npc='.$id.']';
                if (($m = $this->altNPCs->getModes()) && ($m = CreatureList::modeLabels(...$m)))   // aowow - custom
                    $buff .= ' ('.implode(', ', array_column($m, 1)).')';
                $buff .= '[/li]';
            }
            $infobox[] = $buff.'[/ul]';
        }

        if ($stats = $this->getCreatureStats($mapType, $_altIds))
            $infobox[] = ($_altIds ? Lang::main('parensFmt', [Lang::npc('stats'), Lang::game('modes', $mapType, 0)]) : Lang::npc('stats')).Lang::main('colon').'[ul][li]'.implode('[/li][li]', $stats).'[/li][/ul]';

        // aowow - custom: `creature_classlevelstats` dev comments of the class / level rows the stats are built from;
        // world db text, so a '[' of its own is escaped for Markup
        $clsComments = DB::World()->selectCol(
           'SELECT DISTINCT TRIM(`comment`) FROM creature_classlevelstats WHERE `class` = %i AND `level` BETWEEN %i AND %i AND TRIM(IFNULL(`comment`, "")) <> ""',
            (int)$this->subject->getField('unitClass'), (int)$this->subject->getField('minLevel'), (int)$this->subject->getField('maxLevel')
        ) ?: [];
        if ($clsComments)
            $infobox[] = Lang::npc('statsComment').Lang::main('colon').implode('; ', array_map(fn($c) => str_replace('[', '\\[', $c), $clsComments));

        if ($infobox)
        {
            $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');
            $this->extendGlobalData($this->infobox->getJSGlobals());
        }


        /****************/
        /* Main Content */
        /****************/

        // get spawns and path
        if ($spawns = $this->subject->getSpawns(SPAWNINFO_FULL, false, false, true, false))
        {
            $this->addDataLoader('zones');
            $this->map = array(
                ['parent' => 'mapper-generic'],             // Mapper
                $spawns,                                    // mapperData
                null,                                       // ShowOnMap
                [Lang::npc('foundIn')]                      // foundIn
            );
            foreach ($spawns as $areaId => $_)
                $this->map[3][$areaId] = ZoneList::getName($areaId);
        }

        // aowow - custom start: spawns without a drawable point (e.g. an instance with no extracted floor map) - name the zone/instance anyway
        foreach ($this->subject->getSpawns(SPAWNINFO_ZONES) as $areaId)
            if (!isset($spawns[$areaId]) && ($name = ZoneList::getName($areaId)))
                $this->foundInZones[$areaId] = $name;

        if ($this->foundInZones)
            $this->foundInZones = [Lang::npc('foundIn')] + $this->foundInZones;
        // aowow - custom end

        // smart AI
        $sai = null;
        if ($this->subject->getField('ScriptOrAI') == 'SmartAI')
        {
            $sai        = new SmartAI(SmartAI::SRC_TYPE_CREATURE, $this->typeId);
            $hasEntryAI = $sai->prepare();
            if ($hasEntryAI)
            {
                $this->extendGlobalData($sai->getJSGlobals());
                $this->smartAI = $sai->getMarkup();
            }

            // a guid-specific script runs instead of the entry-level one for that particular
            // spawn, so it can exist alongside an entry-level default - not only as a fallback
            // for when the entry has no script of its own. Narrow to guids that actually carry
            // an override, and bucket the guids by script body - several spawns commonly carry
            // the same override, which is rendered once with every affected guid named in the
            // title instead of once per guid.
            $rows = DB::World()->selectAssoc(
               'SELECT   c.`guid`,
                         ss.`id`, ss.`link`,
                         ss.`event_type`,  ss.`event_param1`,  ss.`event_param2`,  ss.`event_param3`,  ss.`event_param4`,  ss.`event_param5`, ss.`event_phase_mask`, ss.`event_chance`, ss.`event_flags`,
                         ss.`action_type`, ss.`action_param1`, ss.`action_param2`, ss.`action_param3`, ss.`action_param4`, ss.`action_param5`, ss.`action_param6`,
                         ss.`target_type`, ss.`target_param1`, ss.`target_param2`, ss.`target_param3`, ss.`target_param4`, ss.`target_x`, ss.`target_y`, ss.`target_z`, ss.`target_o`
                FROM     creature c
                JOIN     smart_scripts ss ON ss.`entryorguid` = -c.`guid` AND ss.`source_type` = %i
                WHERE    c.`id` = %i
                ORDER BY c.`guid`, ss.`id` ASC',
                SmartAI::SRC_TYPE_CREATURE, $this->typeId
            ) ?: [];

            $byGuid = [];                                   // guid => [row, row, ...]
            foreach ($rows as $r)
            {
                $guid = (int)$r['guid'];
                unset($r['guid']);
                $byGuid[$guid][] = $r;
            }

            $buckets = [];                                  // sig (the whole script body) => guids[]
            foreach ($byGuid as $guid => $script)
                $buckets[serialize($script)][] = $guid;

            $found = [];
            foreach ($buckets as $guids)
            {
                $g   = $guids[0];
                $ttl = count($guids) > 1
                    ? ' [small](for GUIDs: '.implode(', ', $guids).')[/small]'
                    : ' [small](for GUID: '.$g.')[/small]';

                $sai = new SmartAI(SmartAI::SRC_TYPE_CREATURE, -$g, ['uid' => 'sai-'.$g, 'title' => $ttl, 'ownerEntry' => $this->typeId]);
                if ($sai->prepare())
                {
                    $found[] = $sai;
                    foreach ($guids as $x)                  // aowow - custom: for the spawns tab to link the box
                        $this->saiBoxOf[$x] = 'sai-'.$g;
                }
            }

            if ($found)                                     // multiple guid-specific tables collapsed by default; a single one stays open unless there's already an entry-level table shown
            {
                $collapsed = $hasEntryAI || count($found) > 1;
                foreach ($found as $sai)
                {
                    $this->extendGlobalData($sai->getJSGlobals());
                    $body = $sai->getMarkupBody($collapsed);
                    if (!$this->smartAI)
                        $this->smartAI = new Markup($body, ['allow' => Markup::CLASS_ADMIN], 'smartai-generic');
                    else
                        $this->smartAI->append($body);
                }
            }
            else if (!$hasEntryAI)
                Log::info('Creature has `AIName`: SmartAI set in template but no SmartAI defined.');
        }

        // aowow - custom start: gossip menus
        // staff only, as the menu ids and option types this links to are world DB internals (the ?gossip= page is staff gated too)
        if (User::canSee(U_GROUP_STAFF))
        {
            $gossipJSG = [];
            $this->gossip = Gossip::buildMarkupFor(Gossip::getMenusForNPC($this->typeId), 'gossip-npc-'.$this->typeId, $gossipJSG);
            $this->extendGlobalData($gossipJSG);
        }
        // aowow - custom end

        // aowow - custom start: legacy script engine
        // `waypoint_scripts` rows are reached through the `action` column of the path this creature walks
        if (User::canSee(U_GROUP_STAFF))
        {
            $lsSources = [[LegacyScript::SRC_ESCORT_PATH, $this->typeId]];
            foreach (LegacyScript::getWaypointScriptIdsForNPC($this->typeId) as $scriptId)
                $lsSources[] = [LegacyScript::SRC_WAYPOINT, $scriptId];

            $lsJSG = [];
            $this->legacyScript = LegacyScript::buildMarkupFor($lsSources, 'lscript-npc-'.$this->typeId, $lsJSG);
            $this->extendGlobalData($lsJSG);

            // the escort table above is just commands - link to the full route on a map
            if ($this->legacyScript && LegacyScript::exists(LegacyScript::SRC_ESCORT_PATH, $this->typeId))
                $this->legacyScript->append('[pad][url=?waypointpath='.WaypointPathList::encodeId(WaypointPathList::KIND_ESCORT, $this->typeId).']'.Lang::waypointpath('viewFullRoute').'[/url][/pad]');
        }
        // aowow - custom end

        // consider pooled spawns
        $this->quotes       = $this->getQuotes();
        $this->reputation   = $this->getOnKillRep($_altIds, $mapType);
        $this->redButtons   = array(
            BUTTON_WOWHEAD => true,
            BUTTON_LINKS   => ['type' => $this->type, 'typeId' => $this->typeId],
            BUTTON_VIEW3D  => /* ['type' => Type::NPC, 'typeId' => $this->typeId, 'displayId' => $this->subject->getRandomModelId()] */ false // disabled due to missing models+textures
        );

     // if ($this->subject->getField('humanoid'))
     //     $this->redButtons[BUTTON_VIEW3D]['humanoid'] = 1;


        /**************/
        /* Extra Tabs */
        /**************/

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        // aowow - custom start: flight paths
        // ::taxinodes points a node at the creature standing on it, so a flight master can name its routes
        $tpJSG = [];
        if (($tpIds = TaxiPath::getPathIdsForNPC($this->typeId)) && ($tab = TaxiPath::getListview($tpIds, Lang::game('taxipaths'), 'taxipaths', $tpJSG)))
        {
            $this->extendGlobalData($tpJSG);
            $this->lvTabs->addListviewTab($tab);
        }
        // aowow - custom end

        // tab: abilities / tab_controlledabilities (dep: VehicleId)
        $tplSpells      = [];
        $genSpells      = [];
        $auraSpells     = [];
        $tplAuraSpells  = [];
        $spawnAuraGuids = [];       // spellId => [guid, ...] - only set for auras not already covered template-wide
        $spellClick     = [];
        $conditions     = [DB::OR];

        for ($i = 1; $i < 9; $i++)
            if ($_ = $this->subject->getField('spell'.$i))
                $tplSpells[] = $_;

        if ($tplSpells)
            $conditions[] = ['id', $tplSpells];

        $smartSpells = SmartAI::getSpellCastsForOwner($this->typeId, SmartAI::SRC_TYPE_CREATURE) ?: [];
        $genSpells   = $smartSpells;

        if ($auras = DB::World()->selectCell('SELECT `auras` FROM creature_template_addon WHERE `entry` = %i', $this->typeId))
        {
            $auras = preg_replace('/[^\d ]/', ' ', $auras);  // remove erroneous chars from string
            $tplAuraSpells = array_filter(explode(' ', $auras));
            $auraSpells    = $tplAuraSpells;
            $genSpells     = array_merge($genSpells, $tplAuraSpells);
        }

        // a per-spawn `creature_addon` row can carry its own auras instead of (or in addition
        // to) the template's - these were read nowhere, so a spawn-only aura never showed up
        if (self::hasTable('creature_addon') && $spawnAuraRows = DB::World()->selectAssoc(
               'SELECT ca.`guid` AS ARRAY_KEY, ca.`auras`
                FROM   creature_addon ca
                JOIN   creature c ON c.`guid` = ca.`guid`
                WHERE  c.`id` = %i AND ca.`auras` IS NOT NULL AND ca.`auras` <> \'\'',
                $this->typeId
            ))
        {
            $spawnAuraSpells = [];
            foreach ($spawnAuraRows as $guid => $row)
            {
                foreach (array_filter(explode(' ', preg_replace('/[^\d ]/', ' ', $row['auras']))) as $sId)
                {
                    $spawnAuraSpells[] = $sId;

                    // already covered for every spawn via the template - no single guid to blame
                    if (!in_array($sId, $tplAuraSpells))
                        $spawnAuraGuids[$sId][] = $guid;
                }
            }

            $auraSpells = array_unique(array_merge($auraSpells, $spawnAuraSpells));
            $genSpells  = array_merge($genSpells, $spawnAuraSpells);
        }

        if ($genSpells)
            $conditions[] = ['id', $genSpells];

        // aowow - custom: SpellMgr::LoadPetDefaultSpells() - the action bar of a creature with PetSpellDataId comes from CreatureSpellData.dbc
        $petBarSpells = [];
        if (($psd = $this->subject->getField('petSpellDataId')) && DB::Aowow()->selectCell('SHOW TABLES LIKE %s', 'aowow_creaturespelldata'))
            if ($row = DB::Aowow()->selectRow('SELECT `spell1`, `spell2`, `spell3`, `spell4` FROM ::creaturespelldata WHERE `id` = %i', $psd))
                if ($petBarSpells = array_values(array_filter(array_map('intVal', $row))))
                    $conditions[] = ['id', $petBarSpells];

        if ($spellClick = DB::World()->selectAssoc('SELECT `spell_id` AS ARRAY_KEY, `cast_flags` AS "0", `user_type` AS "1" FROM npc_spellclick_spells WHERE `npc_entry` = %i', $this->typeId))
        {
            $genSpells = array_merge($genSpells, array_keys($spellClick));
            $conditions[] = ['id', array_keys($spellClick)];
        }

        // tab: pet abilities
        if ($fa = $this->subject->getTameable())
        {
            $skill = 0;
            $mask  = 0x0;
            foreach (Game::$skillLineMask[-1] as $idx => [$familyId, $skillLineId])
            {
                if ($familyId != $fa)
                    continue;

                $skill = $skillLineId;
                $mask  = 1 << $idx;
                break;
            }
            $conditions[] = [
                DB::AND,
                ['s.typeCat', -3],
                [
                    DB::OR,
                    ['skillLine1', $skill],
                    [DB::AND, ['skillLine1', 0, '>'], ['skillLine2OrMask', $skill]],
                    [DB::AND, ['skillLine1', -1], ['skillLine2OrMask', $mask, '&']]
                ]
            ];
        }

        if (count($conditions) > 1)
        {
            $abilities = new SpellList($conditions);
            if (!$abilities->error)
            {
                $this->extendGlobalData($abilities->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));
                $controled  = $abilities->getListviewData();
                $normal     = [];
                $hasGuidCol = false;

                foreach ($controled as $id => $values)
                {
                    if (isset($spellClick[$id]))
                        $values['spellclick'] = $spellClick[$id];

                    if (in_array($id, $genSpells))
                    {
                        $src = [];
                        if (in_array($id, $tplSpells))
                            $src[] = Lang::npc('srcSpellbook');
                        if (in_array($id, $smartSpells))
                            $src[] = Lang::npc('srcSmartai');
                        if (in_array($id, $auraSpells))
                            $src[] = Lang::npc('srcSpawnaura');
                        if (isset($spellClick[$id]))
                            $src[] = Lang::npc('srcSpellclick');

                        $values['source'] = implode(', ', $src);

                        if (!empty($spawnAuraGuids[$id]))
                        {
                            $values['guids'] = implode(', ', $spawnAuraGuids[$id]);
                            $hasGuidCol      = true;
                        }

                        $normal[$id] = $values;
                        if (!in_array($id, $tplSpells))
                            unset($controled[$id]);
                    }
                }

                $cnd = new Conditions();
                $cnd->getBySource(Conditions::SRC_VEHICLE_SPELL, group: $this->typeId)->prepare();
                if ($cnd->toListviewColumn($controled, $extraCols, $this->typeId, 'id'))
                    $this->extendGlobalData($cnd->getJSGlobals());

                if ($normal)
                {
                    $abilityCols = ["\$Listview.funcBox.createSimpleCol('source', '".Lang::npc('srcColumn')."', '15%', 'source')"];
                    if ($hasGuidCol)
                        $abilityCols[] = "\$Listview.funcBox.createSimpleCol('guids', '".Lang::npc('guidColumn')."', '15%', 'guids')";

                    $this->lvTabs->addListviewTab(new Listview(array(
                        'data'      => $normal,
                        'name'      => '$LANG.tab_abilities',
                        'id'        => 'abilities',
                        'extraCols' => $abilityCols
                    ), SpellList::$brickFile));
                }

                if ($controled)
                    $this->lvTabs->addListviewTab(new Listview(array(
                        'data'      => $controled,
                        'name'      => '$LANG.tab_controlledabilities',
                        'id'        => 'controlled-abilities',
                        'extraCols' => $extraCols ?: null
                    ), SpellList::$brickFile));
            }
        }

        // tab: summoned by [spell]
        $conditions = array(
            DB::OR,
            [DB::AND, ['effect1Id', [SPELL_EFFECT_SUMMON, SPELL_EFFECT_SUMMON_PET, SPELL_EFFECT_SUMMON_DEMON, SPELL_EFFECT_CREATE_TAMED_PET]], ['effect1MiscValue', $this->typeId]],
            [DB::AND, ['effect2Id', [SPELL_EFFECT_SUMMON, SPELL_EFFECT_SUMMON_PET, SPELL_EFFECT_SUMMON_DEMON, SPELL_EFFECT_CREATE_TAMED_PET]], ['effect2MiscValue', $this->typeId]],
            [DB::AND, ['effect3Id', [SPELL_EFFECT_SUMMON, SPELL_EFFECT_SUMMON_PET, SPELL_EFFECT_SUMMON_DEMON, SPELL_EFFECT_CREATE_TAMED_PET]], ['effect3MiscValue', $this->typeId]]
        );

        // aowow - custom: also the spells, objects and creatures whose legacy scripts summon it
        $lsOwners = LegacyScript::getCommandOwners(LegacyScript::CMD_TEMP_SUMMON_CREATURE, $this->typeId);
        if (!empty($lsOwners[Type::SPELL]))
            $conditions[] = ['id', $lsOwners[Type::SPELL]];

        $sbSpell = new SpellList($conditions);
        if (!$sbSpell->error)
        {
            $this->extendGlobalData($sbSpell->getJSGlobals());

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $sbSpell->getListviewData(),
                'name' => '$LANG.tab_summonedby',
                'id'   => 'summoned-by-spell'
            ), SpellList::$brickFile));
        }

        // tab: spells - mounting, transforming into or giving kill credit for this creature (the spell page links them by MiscValue)
        $conditions = [DB::OR];
        for ($i = 1; $i <= 3; $i++)
        {
            $conditions[] = [DB::AND, ['effect'.$i.'Id', [SPELL_EFFECT_KILL_CREDIT, SPELL_EFFECT_KILL_CREDIT2]], ['effect'.$i.'MiscValue', $this->typeId]];
            $conditions[] = [DB::AND, ['effect'.$i.'AuraId', SpellList::AURAS_MODEL_NPC], ['effect'.$i.'MiscValue', $this->typeId]];
        }

        $mvSpells = new SpellList($conditions);
        if (!$mvSpells->error)
        {
            $this->extendGlobalData($mvSpells->getJSGlobals());

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $mvSpells->getListviewData(),
                'name' => '$LANG.tab_spells',
                'id'   => 'spells'
            ), SpellList::$brickFile));
        }

        // tab: summoned by [NPC]
        $sb = SmartAI::getOwnerOfNPCSummon($this->typeId);
        foreach ([Type::NPC, Type::OBJECT] as $t)           // aowow - custom: legacy script summons
            if (!empty($lsOwners[$t]))
                $sb[$t] = array_values(array_unique(array_merge($sb[$t] ?? [], $lsOwners[$t])));
        if (!empty($sb[Type::NPC]))
        {
            $sbNPC = new CreatureList(array(['id', $sb[Type::NPC]]));
            if (!$sbNPC->error)
            {
                $this->extendGlobalData($sbNPC->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $sbNPC->getListviewData(),
                    'name' => '$LANG.tab_summonedby',
                    'id'   => 'summoned-by-npc'
                ), CreatureList::$brickFile));
            }
        }

        // tab: summoned by [Object]
        if (!empty($sb[Type::OBJECT]))
        {
            $sbGO = new GameObjectList(array(['id', $sb[Type::OBJECT]]));
            if (!$sbGO->error)
            {
                $this->extendGlobalData($sbGO->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $sbGO->getListviewData(),
                    'name' => '$LANG.tab_summonedby',
                    'id'   => 'summoned-by-object'
                ), GameObjectList::$brickFile));
            }
        }

        // aowow - custom: tab: summoned by [flight path] - a node of the path fires the event as the player passes it
        $tpJSG = [];
        if (!empty($lsOwners[LegacyScript::OWNER_TAXIPATH]) && ($tab = TaxiPath::getListview($lsOwners[LegacyScript::OWNER_TAXIPATH], '$LANG.tab_summonedby', 'summoned-by-taxipath', $tpJSG)))
        {
            $this->extendGlobalData($tpJSG);
            $this->lvTabs->addListviewTab($tab);
        }

        // tab: teaches
        if ($this->subject->getField('npcflag') & NPC_FLAG_TRAINER)
        {
            // newer cores split the trainer link out; 3.3.5 keeps it in one npc_trainer row
            if (self::hasTable('creature_default_trainer') && self::hasTable('trainer_spell'))
            {
                $teachQuery =
                   'SELECT ts.`SpellId` AS ARRAY_KEY, ts.`MoneyCost` AS "cost", ts.`ReqSkillLine` AS "reqSkillId", ts.`ReqSkillRank` AS "reqSkillValue", ts.`ReqLevel` AS "reqLevel", ts.`ReqAbility1` AS "reqSpellId1", ts.`reqAbility2` AS "reqSpellId2"
                    FROM   trainer_spell ts
                    JOIN   creature_default_trainer cdt ON cdt.`TrainerId` = ts.`TrainerId`
                    WHERE  cdt.`Creatureid` = %i';

                $tSpells = DB::World()->selectAssoc($teachQuery, $this->typeId);
            }
            else if (self::hasTable('npc_trainer'))
            {
                $tSpells = DB::World()->selectAssoc(
                   'SELECT `spell` AS ARRAY_KEY, `spellcost` AS "cost", `reqskill` AS "reqSkillId", `reqskillvalue` AS "reqSkillValue", `reqlevel` AS "reqLevel"
                    FROM   npc_trainer
                    WHERE  `entry` = %i', $this->typeId
                );
            }
            else
                $tSpells = null;

            if ($tSpells)
            {
                $teaches = new SpellList(array(['id', array_keys($tSpells)]));
                if (!$teaches->error)
                {
                    $this->extendGlobalData($teaches->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));
                    $data = $teaches->getListviewData();

                    $extraCols = [];
                    $cnd = new Conditions();
                    foreach ($tSpells as $sId => $train)
                    {
                        if (empty($data[$sId]))
                            continue;

                        if ($_ = $train['reqSkillId'])
                            if (count($data[$sId]['skill']) == 1 && $_ != $data[$sId]['skill'][0])
                                $cnd->addExternalCondition(Conditions::SRC_NONE, $sId, [Conditions::SKILL, $_, $train['reqSkillValue']]);

                        for ($i = 1; $i < 3; $i++)
                            if ($_ = $train['reqSpellId'.$i])
                                $cnd->addExternalCondition(Conditions::SRC_NONE, $sId, [Conditions::SPELL, $_]);

                        if ($_ = $train['reqLevel'])
                        {
                            if (!isset($extraCols[1]))
                                $extraCols[1] = "\$Listview.funcBox.createSimpleCol('reqLevel', LANG.tooltip_reqlevel, '7%', 'reqLevel')";

                            $data[$sId]['reqLevel'] = $_;
                        }

                        if ($_ = $train['cost'])
                            $data[$sId]['trainingcost'] = $_;
                    }

                    if ($cnd->toListviewColumn($data, $extraCols))
                        $this->extendGlobalData($cnd->getJSGlobals());

                    $this->lvTabs->addListviewTab(new Listview(array(
                        'data'        => $data,
                        'name'        => '$LANG.tab_teaches',
                        'id'          => 'teaches',
                        'visibleCols' => ['trainingcost'],
                        'extraCols'   => $extraCols ?: null
                    ), SpellList::$brickFile));
                }
            }
            else
                Log::info('NPC '.$this->typeId.' is flagged as trainer, but doesn\'t have any spells set');
        }

        // tab: sells
        if ($sells = DB::World()->selectCol(
           'SELECT   nv.`item` FROM npc_vendor nv                                                               WHERE   nv.`entry` = %i UNION
            SELECT  nv1.`item` FROM npc_vendor nv1             JOIN npc_vendor nv2 ON -nv1.`entry` = nv2.`item` WHERE  nv2.`entry` = %i UNION
            SELECT genv.`item` FROM game_event_npc_vendor genv JOIN creature   c   ON genv.`guid`  =   c.`guid` WHERE    c.`id`    = %i',
            $this->typeId, $this->typeId, $this->typeId)
        )
        {
            $soldItems = new ItemList(array(['id', $sells]));
            if (!$soldItems->error)
            {
                $colAddIn  = '';
                $extraCols = ["\$Listview.funcBox.createSimpleCol('stack', 'stack', '10%', 'stack')", '$Listview.extraCols.cost'];

                $lvData = $soldItems->getListviewData(LISTVIEWINFO_VENDOR, [Type::NPC => [$this->typeId]]);

                if (array_column($lvData, 'condition'))
                    $extraCols[] = '$Listview.extraCols.condition';

                if (array_filter(array_column($lvData, 'restock')))
                {
                    $extraCols[] = '$_';
                    $colAddIn = 'vendorRestockCol';
                }

                $cnd = new Conditions();
                if ($cnd->getBySource(Conditions::SRC_NPC_VENDOR, group: $this->typeId)->prepare())
                {
                    $this->extendGlobalData($cnd->getJSGlobals());
                    $cnd->toListviewColumn($lvData, $extraCols, $this->typeId, 'id');
                }

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'      => $lvData,
                    'name'      => '$LANG.tab_sells',
                    'id'        => 'currency-for',
                    'extraCols' => array_unique($extraCols)
                ), ItemList::$brickFile, $colAddIn));

                $this->extendGlobalData($soldItems->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));
            }
        }

        // tabs: this creature contains..
        if ($this->subject->isGatherable())
            $skinTab = ['$LANG.tab_herbalism',   'herbalism',   SKILL_HERBALISM];
        else if ($this->subject->isMineable())
            $skinTab = ['$LANG.tab_mining',      'mining',      SKILL_MINING];
        else if ($this->subject->isSalvageable())
            $skinTab = ['$LANG.tab_engineering', 'engineering', SKILL_ENGINEERING];
        else
            $skinTab = ['$LANG.tab_skinning',    'skinning',    SKILL_SKINNING];

        $sourceFor = array(
            0 => [Loot::CREATURE,   [4 => $this->subject->getField('lootId')],           '$LANG.tab_drops',         'drops',         [                          ], ''],
            1 => [Loot::GAMEOBJECT, [],                                                  '$LANG.tab_drops',         'drops-object',  [                          ], ''],
            2 => [Loot::PICKPOCKET, [4 => $this->subject->getField('pickpocketLootId')], '$LANG.tab_pickpocketing', 'pickpocketing', ['side', 'slot', 'reqlevel'], ''],
            3 => [Loot::SKINNING,   [4 => $this->subject->getField('skinLootId')],       $skinTab[0],               $skinTab[1],     ['side', 'slot', 'reqlevel'], '']
        );

        /* loot tabs to sub tabs
         *   (1 << 0) => '$LANG.tab_heroic',
         *   (1 << 1) => '$LANG.tab_normal',
         *   (1 << 2) => '$LANG.tab_drops',
         *   (1 << 3) => '$$WH.sprintf(LANG.tab_normalX, 10)',
         *   (1 << 4) => '$$WH.sprintf(LANG.tab_normalX, 25)',
         *   (1 << 5) => '$$WH.sprintf(LANG.tab_heroicX, 10)',
         *   (1 << 6) => '$$WH.sprintf(LANG.tab_heroicX, 25)'
         */

        $getBit = function(int $type, int $difficulty) : int
        {
            if ($type == 1)                                 // dungeon
                return 1 << (2 - $difficulty);
            if ($type == 2)                                 // raid
                return 1 << (2 + $difficulty);
            return 4;                                       // generic case
        };

        foreach (DB::Aowow()->selectAssoc('SELECT l.`difficulty` AS ARRAY_KEY, o.`id`, o.`lootId`, o.`name_loc0`, o.`name_loc2`, o.`name_loc3`, o.`name_loc4`, o.`name_loc6`, o.`name_loc8` FROM ::loot_link l JOIN ::objects o ON o.`id` = l.`objectId` WHERE l.`npcId` = %i ORDER BY `difficulty` ASC', $this->typeId) as $difficulty => $lgo)
        {
            $sourceFor[1][1][$getBit($mapType, $difficulty)] = $lgo['lootId'];
            $sourceFor[1][5] = $sourceFor[1][5] ?: '$$WH.sprintf(LANG.lvnote_npcobjectsource, '.$lgo['id'].', "'.Util::localizedString($lgo, 'name').'")';
        }

        if ($_altIds)
        {
            if ($mapType == 1)                              // map generic loot to dungeon NH
            {
                $sourceFor[0][1] = [2 => $sourceFor[0][1][4]];
                $sourceFor[2][1] = [2 => $sourceFor[2][1][4]];
                $sourceFor[3][1] = [2 => $sourceFor[3][1][4]];
            }
            if ($mapType == 2)                              // map generic loot to raid 10NH
            {
                $sourceFor[0][1] = [8 => $sourceFor[0][1][4]];
                $sourceFor[2][1] = [8 => $sourceFor[2][1][4]];
                $sourceFor[3][1] = [8 => $sourceFor[3][1][4]];
            }

            foreach ($this->altNPCs->iterate() as $id => $__)
            {
                foreach (DB::Aowow()->selectAssoc('SELECT l.`difficulty` AS ARRAY_KEY, o.`id`, o.`lootId`, o.`name_loc0`, o.`name_loc2`, o.`name_loc3`, o.`name_loc4`, o.`name_loc6`, o.`name_loc8` FROM ::loot_link l JOIN ::objects o ON o.`id` = l.`objectId` WHERE l.`npcId` = %i ORDER BY `difficulty` ASC', $id) as $difficulty => $lgo)
                {
                    $sourceFor[1][1][$getBit($mapType, $difficulty)] = $lgo['lootId'];
                    $sourceFor[1][5] = $sourceFor[1][5] ?: '$$WH.sprintf(LANG.lvnote_npcobjectsource, '.$lgo['id'].', "'.Util::localizedString($lgo, 'name').'")';
                }

                if ($lootId = $this->altNPCs->getField('lootId'))
                    $sourceFor[0][1][$getBit($mapType, $_altIds[$id] + 1)] = $lootId;
                if ($lootId = $this->altNPCs->getField('pickpocketLootId'))
                    $sourceFor[2][1][$getBit($mapType, $_altIds[$id] + 1)] = $lootId;
                if ($lootId = $this->altNPCs->getField('skinLootId'))
                    $sourceFor[3][1][$getBit($mapType, $_altIds[$id] + 1)] = $lootId;
            }
        }

        foreach ($sourceFor as [$lootTpl, $lootEntries, $tabName, $tabId, $hiddenCols, $note])
        {
            $creatureLoot = new LootByContainer($lootTpl, ...$lootEntries);
            if ($creatureLoot->formatListview($lootEntries))
            {
                $extraCols   = $creatureLoot->extraCols;
                array_push($extraCols, '$Listview.extraCols.count', '$Listview.extraCols.percent');
                if (count($lootEntries) > 1)
                    $extraCols[] = '$Listview.extraCols.mode';

                $hiddenCols[] = 'count';

                $this->extendGlobalData($creatureLoot->jsGlobals);

                $tabData = array(
                    'data'            => $creatureLoot->getResult(),
                    'id'              => $tabId,
                    'name'            => $tabName,
                    'extraCols'       => array_unique($extraCols),
                    'hiddenCols'      => $hiddenCols ?: null,
                    'sort'            => ['-percent', 'name'],
                    '_totalCount'     => 10000,
                    'computeDataFunc' => '$Listview.funcBox.initLootTable',
                    'onAfterCreate'   => '$Listview.funcBox.addModeIndicator',
                );

                if ($note)
                    $tabData['note'] = $note;
                else if ($lootTpl == Loot::SKINNING)
                    $tabData['note'] = '<b>'.Lang::formatSkillBreakpoints(Game::getBreakpointsForSkill($skinTab[2], $this->subject->getField('maxLevel') * 5), Lang::FMT_HTML).'</b>';

                $this->lvTabs->addListviewTab(new Listview($tabData, ItemList::$brickFile));
            }
        }

        // tab: starts quest
        // tab: ends quest
        $startEnd = new QuestList(array(['qse.type', Type::NPC], ['qse.typeId', $this->typeId]));
        if (!$startEnd->error)
        {
            $this->extendGlobalData($startEnd->getJSGlobals());
            $lvData = $startEnd->getListviewData();
            $start  = $end = [];

            foreach ($startEnd->iterate() as $id => $__)
            {
                if ($startEnd->getField('method') & 0x1)
                    $start[] = $lvData[$id];
                if ($startEnd->getField('method') & 0x2)
                    $end[]   = $lvData[$id];
            }

            if ($start)
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $start,
                    'name' => '$LANG.tab_starts',
                    'id'   => 'starts'
                ), QuestList::$brickFile));

            if ($end)
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $end,
                    'name' => '$LANG.tab_ends',
                    'id'   => 'ends'
                ), QuestList::$brickFile));
        }

        // aowow - custom start: tab: mails sent by this creature
        $sentMails = array_keys(array_filter(MailList::getSenders(), fn($npcIds) => isset($npcIds[$this->typeId])));
        if ($sentMails)
        {
            $mails = new MailList(array(['id', $sentMails]));
            if (!$mails->error)
            {
                $this->extendGlobalData($mails->getJSGlobals());
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'       => $mails->getListviewData(),
                    'name'       => Util::ucFirst(Lang::game('mails')),
                    'id'         => 'mails',
                    'hiddenCols' => ['sender']
                ), MailList::$brickFile, 'mail'));
            }
        }
        // aowow - custom end

        // tab: objective of quest
        $conditions = array(
            DB::OR,
            [DB::AND, ['reqNpcOrGo1', [$this->typeId]], ['reqNpcOrGoCount1', 0, '>']],
            [DB::AND, ['reqNpcOrGo2', [$this->typeId]], ['reqNpcOrGoCount2', 0, '>']],
            [DB::AND, ['reqNpcOrGo3', [$this->typeId]], ['reqNpcOrGoCount3', 0, '>']],
            [DB::AND, ['reqNpcOrGo4', [$this->typeId]], ['reqNpcOrGoCount4', 0, '>']]
        );
        foreach ([1, 2] as $i)
            if (($_ = $this->subject->getField('KillCredit'.$i)) > 0)
                for ($j = 1; $j < 5; $j++)
                    $conditions[$j][1][1][] = $_;

        $objectiveOf = new QuestList($conditions);
        if (!$objectiveOf->error)
        {
            $this->extendGlobalData($objectiveOf->getJSGlobals());

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $objectiveOf->getListviewData(),
                'name' => '$LANG.tab_objectiveof',
                'id'   => 'objective-of'
            ), QuestList::$brickFile));
        }

        // tab: criteria of [ACHIEVEMENT_CRITERIA_TYPE_KILL_CREATURE_TYPE have no data set to check for]
        $conditions = array(
            DB::AND,
            ['ac.type', [ACHIEVEMENT_CRITERIA_TYPE_KILL_CREATURE, ACHIEVEMENT_CRITERIA_TYPE_KILLED_BY_CREATURE]],
            ['ac.value1', $this->typeId]
        );

        if ($extraCrt = DB::World()->selectCol('SELECT `criteria_id` FROM achievement_criteria_data WHERE `type` = %i AND `value1` = %i', ACHIEVEMENT_CRITERIA_DATA_TYPE_T_CREATURE, $this->typeId))
            $conditions = [DB::OR, $conditions, ['ac.id', $extraCrt]];

        $crtOf = new AchievementList($conditions);
        if (!$crtOf->error)
        {
            $this->extendGlobalData($crtOf->getJSGlobals());

            $data = $crtOf->getListviewData();

            // store achievement names for SEO
            foreach ($data as $d)
                $this->criteriaOf[] = Util::localizedString($d, 'name');

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $data,
                'name' => '$LANG.tab_criteriaof',
                'id'   => 'criteria-of'
            ), AchievementList::$brickFile));
        }

        // tab: same model as
        // aowow - custom: shown for every npc (upstream: only if $this->subject->getTameable())
        if ($model = $this->subject->getField('modelId'))
        {
            $sameModel = new CreatureList(array(['modelId', $model], ['id', $this->typeId, '!']));
            if (!$sameModel->error)
            {
                $this->extendGlobalData($sameModel->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'        => $sameModel->getListviewData(LISTVIEWINFO_TAMEABLE),
                    'name'        => '$LANG.tab_samemodelas',
                    'id'          => 'same-model-as',
                    'visibleCols' => ['skin']
                ), CreatureList::$brickFile));
            }
        }

        // aowow - custom: tab: ridden by - the reverse of the Mount: infobox line, the creatures riding this creature's model
        if ($_ = self::getMountOf($this->typeId))
        {
            $riders = new CreatureList(array(['id', $_]));
            if (!$riders->error)
            {
                $this->extendGlobalData($riders->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $riders->getListviewData(),
                    'name' => Lang::npcExtra('riddenBy'),
                    'id'   => 'ridden-by'
                ), CreatureList::$brickFile));
            }
        }

        // aowow - custom start: spawn pools
        // a pooled spawn is not respawned in place: the pool keeps a fixed number of its spawn points live and
        // brings back a random one of them, so the map alone overstates how many of these are up at once
        if ($pools = Pool::getForEntry(Type::NPC, $this->typeId))
        {
            $this->addDataLoader('zones');
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $pools,
                'name' => Lang::pool('pools'),
                'id'   => 'spawn-pools',
                'sort' => ['-mine', 'name']
            ), 'spawnpool', 'spawnpool'));

            // what this entry competes with for the same slots
            foreach (Pool::getMembers(array_keys($pools), Type::NPC, $this->typeId) as $mType => $mIds)
            {
                $mList = $mType == Type::NPC ? new CreatureList([['id', array_values($mIds)]]) : new GameObjectList([['id', array_values($mIds)]]);
                if ($mList->error)
                    continue;

                $this->extendGlobalData($mList->getJSGlobals());
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $mList->getListviewData(),
                    'name' => Lang::pool('sharesPool'),
                    'id'   => 'shares-pool-'.$mType
                ), $mType == Type::NPC ? CreatureList::$brickFile : GameObjectList::$brickFile));
            }
        }
        // aowow - custom end

        if ($tab = $this->spawnTab->getListview($this->saiBoxOf))   // aowow - custom
            $this->lvTabs->addListviewTab($tab);

        // tab: passengers
        // aowow - custom start: per-spawn accessories (`vehicle_accessory`) join the template's, and both tables' `description` is shown
        $seats = $descs = [];                               // accessory => [seat label => seat label], [text => text]
        foreach (DB::World()->selectAssoc('SELECT `accessory_entry` AS "0", `seat_id` AS "1", `description` AS "2" FROM vehicle_template_accessory WHERE `entry` = %i', $this->typeId) ?: [] as [$acc, $seat, $desc])
        {
            $seats[$acc][$seat] = $seat;
            if ($desc = trim((string)$desc))
                $descs[$acc][$desc] = $desc;
        }

        if (DB::World()->selectCell('SHOW TABLES LIKE %s', 'vehicle_accessory'))
            foreach (DB::World()->selectAssoc('SELECT va.`accessory_entry` AS "0", va.`seat_id` AS "1", va.`description` AS "2", va.`guid` AS "3" FROM vehicle_accessory va JOIN creature c ON c.`guid` = va.`guid` WHERE c.`id` = %i ORDER BY va.`guid`, va.`seat_id`', $this->typeId) ?: [] as [$acc, $seat, $desc, $guid])
            {
                $label = $seat.' (GUID: '.$guid.')';
                $seats[$acc][$label] = $label;
                if ($desc = trim((string)$desc))
                    $descs[$acc][$desc] = $desc;
            }

        if ($_ = array_map(fn($x) => implode(', ', $x), $seats))
        {
            $passengers = new CreatureList(array(['id', array_keys($_)]));
            if (!$passengers->error)
            {
                $data = $passengers->getListviewData();

                if (User::canSee(U_GROUP_STAFF))
                    foreach ($data as $id => &$d)
                        $d['seat'] = $_[$id];
                unset($d);

                foreach ($data as $id => &$d)
                    if (isset($descs[$id]))
                        $d['description'] = implode('; ', $descs[$id]);
                unset($d);

                $this->extendGlobalData($passengers->getJSGlobals(GLOBALINFO_SELF));

                $tabData = array(
                    'data' => $data,
                    'name' => Lang::npc('accessory'),
                    'id'   => 'accessory'
                );

                if (User::canSee(U_GROUP_STAFF))
                    $tabData['extraCols'] = ["\$Listview.funcBox.createSimpleCol('seat', '".Lang::npc('seat')."', '10%', 'seat')"];

                if ($descs)
                    $tabData['extraCols'][] = "\$Listview.funcBox.createSimpleCol('description', '".Lang::npc('accessoryDesc')."', '20%', 'description')";

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview($tabData, CreatureList::$brickFile));
            }
        }

        // tab: seats - `vehicle_seat_addon`, keyed by the VehicleSeat.dbc ids of the vehicle's seats, with who rides in each
        if ($seatRows = self::getSeatAddons((int)$this->subject->getField('vehicleId')))
        {
            $riders = [];                                   // seat index => [markup, ...]
            foreach (DB::World()->selectAssoc('SELECT `accessory_entry` AS "0", `seat_id` AS "1" FROM vehicle_template_accessory WHERE `entry` = %i', $this->typeId) ?: [] as [$acc, $seat])
                $riders[(int)$seat][] = '[npc='.(int)$acc.']';

            if (self::hasTable('vehicle_accessory'))
                foreach (DB::World()->selectAssoc('SELECT va.`accessory_entry` AS "0", va.`seat_id` AS "1", va.`guid` AS "2" FROM vehicle_accessory va JOIN creature c ON c.`guid` = va.`guid` WHERE c.`id` = %i ORDER BY va.`guid`', $this->typeId) ?: [] as [$acc, $seat, $guid])
                    $riders[(int)$seat][] = '[npc='.(int)$acc.'] [small class=q0](GUID: '.(int)$guid.')[/small]';

            foreach ($seatRows as &$r)
            {
                if ($_ = $riders[$r['seat']] ?? null)
                {
                    $r['passenger'] = implode('[br]', array_unique($_));
                    if (preg_match_all('/\[npc=(\d+)\]/', $r['passenger'], $m))
                        $this->extendGlobalIds(Type::NPC, ...array_map('intval', $m[1]));
                }
            }
            unset($r);

            $hidden = [];
            foreach (['passenger', 'facing', 'exit'] as $col)
                if (!array_filter(array_column($seatRows, $col)))
                    $hidden[] = $col;

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'       => $seatRows,
                'name'       => Lang::npcExtra('seats'),
                'hiddenCols' => $hidden ?: null
            ), 'vehicleseat', 'vehicleseat'));
        }
        // aowow - custom end

        /* tab sounds:
            * activity sounds => CreatureDisplayInfo.dbc => (CreatureModelData.dbc => ) CreatureSoundData.dbc
            * AI => smart_scripts
            * Dialogue VO => creature_text
            * onClick VO => CreatureDisplayInfo.dbc => NPCSounds.dbc
        */
        $this->soundIds = array_merge($this->soundIds, SmartAI::getSoundsPlayedForOwner($this->typeId, SmartAI::SRC_TYPE_CREATURE));

        // up to 4 possible displayIds .. for the love of things betwixt, just use the first!
        $activitySounds = DB::Aowow()->selectRow('SELECT * FROM ::creature_sounds WHERE `id` = %i', $this->subject->getField('displayId1'));
        array_shift($activitySounds);                       // remove id-column
        $this->soundIds = array_merge($this->soundIds, array_values($activitySounds));

        if ($this->soundIds)
        {
            $sounds = new SoundList(array(['id', $this->soundIds]));
            if (!$sounds->error)
            {
                $data = $sounds->getListviewData();
                foreach ($activitySounds as $activity => $id)
                    if (isset($data[$id]))
                        $data[$id]['activity'] = $activity; // no index, js wants a string :(

                    $this->extendGlobalData($sounds->getJSGlobals(GLOBALINFO_SELF));
                    $this->lvTabs->addListviewTab(new Listview(array(
                        'data'        => $data,
                        'visibleCols' => $activitySounds ? 'activity' : null
                    ), SoundList::$brickFile));
            }
        }

        // tab: conditions
        $cnd = new Conditions();
        $cnd->getBySource(Conditions::SRC_CREATURE_TEMPLATE_VEHICLE, entry: $this->typeId)
            ->getBySource(Conditions::SRC_SPELL_CLICK_EVENT, group: $this->typeId)
            ->getByCondition(Type::NPC, $this->typeId)
            ->getByStringId(...$this->stringIds())          // aowow - custom
            ->prepare();
        if ($tab = $cnd->toListviewTab())
        {
            $this->extendGlobalData($cnd->getJSGlobals());
            $this->lvTabs->addDataTab(...$tab);
        }

        // aowow - custom start: waypoint paths
        if ($wpIds = WaypointPathList::getPathIdsForNPC($this->typeId))
        {
            $wpList = new WaypointPathList([['id', $wpIds]]);
            if (!$wpList->error)
            {
                $wpData = $wpList->getListviewData();
                if ($areaIds = array_unique(array_filter(array_column($wpData, 'areaId'))))
                    $this->extendGlobalIds(Type::ZONE, ...$areaIds);

                $hiddenCols = ['npc'];                    // every row already walks this npc; its own name says nothing new
                if (!array_filter(array_column($wpData, 'guid')))
                    $hiddenCols[] = 'guid';                // no row is pinned to a specific spawn - the column would be empty throughout

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'       => $wpData,
                    'name'       => Lang::game('waypointpaths'),
                    'id'         => 'waypointpaths',
                    'hiddenCols' => $hiddenCols
                ), WaypointPathList::$brickFile, 'waypointpath'));
            }
        }
        // aowow - custom end

        parent::generate();
    }

    // aowow - custom start
    /** the StringIds of the template and of every spawn - CONDITION_STRING_ID matches either */
    private function stringIds() : array
    {
        $ids = DB::Aowow()->selectCol('SELECT DISTINCT `StringId` FROM ::creature_spawns WHERE `typeId` = %i AND `StringId` IS NOT NULL', $this->typeId) ?: [];
        if ($_ = $this->subject->getField('StringId'))
            $ids[] = $_;

        return array_map('strval', $ids);
    }
    // aowow - custom end

    // aowow - custom start: tab: spawns
    /**
     * what only a creature spawn has, for SpawnTab - its movement, overrides, addon, formation, accessories
     *
     * `shared` is what the infobox states for the entry: the equipment, formation leader, movement, addon and script a
     * spawn ends up with - its own row where it has one (creature_addon and ScriptName replace the template's, a
     * creature_movement_override column its NULLs excepted, equipment_id picks one set or none), else the template's
     */
    private function spawnFacts() : \Closure
    {
        return function (array $rows, array $guids) : array
        {
            $byGuid = fn(string $sql, ...$args) : array => DB::World()->selectAssoc($sql, ...$args) ?: [];
            $out    = [];

            $tplAddon = self::templateAddon($this->typeId);
            $addons   = self::hasTable('creature_addon') ? $byGuid('SELECT `guid` AS ARRAY_KEY, ca.* FROM creature_addon ca WHERE `guid` IN %in', $guids) : [];

            // ObjectMgr::LoadCreatureMovementOverrides(): a NULL column of the override takes the template's
            $tplMove   = self::templateMovement($this->typeId);
            $overrides = self::hasTable('creature_movement_override') ? $byGuid('SELECT `SpawnId` AS ARRAY_KEY, cmo.* FROM creature_movement_override cmo WHERE `SpawnId` IN %in', $guids) : [];

            $sets    = self::equipmentSets($this->typeId);
            $tplAI   = (string)$this->subject->getField('ScriptOrAI');
            $isStaff = User::canSee(U_GROUP_EMPLOYEE);

            $modelEquip = [];
            if (self::hasTable('game_event_model_equip'))
                foreach ($byGuid('SELECT `guid`, `eventEntry`, `modelid`, `equipment_id` FROM game_event_model_equip WHERE `guid` IN %in', $guids) as $e)
                {
                    $this->extendGlobalIds(Type::WORLDEVENT, (int)$e['eventEntry']);
                    $modelEquip[(int)$e['guid']][] = Lang::spawns('eventModelEquip', ['[event='.(int)$e['eventEntry'].']', (int)$e['modelid'], (int)$e['equipment_id']]);
                }

            // creature_formations: the leader this spawn follows, and how many follow it
            $leaders = $followers = [];
            if (self::hasTable('creature_formations'))
            {
                foreach ($byGuid('SELECT cf.`memberGUID`, cf.`leaderGUID`, c.`id` FROM creature_formations cf LEFT JOIN creature c ON c.`guid` = cf.`leaderGUID` WHERE cf.`memberGUID` IN %in AND cf.`leaderGUID` <> cf.`memberGUID`', $guids) as $f)
                    if ($e = (int)$f['id'])
                        $leaders[(int)$f['memberGUID']] = $e;

                foreach (DB::World()->selectCol('SELECT `leaderGUID` AS ARRAY_KEY, COUNT(*) FROM creature_formations WHERE `leaderGUID` IN %in AND `leaderGUID` <> `memberGUID` GROUP BY `leaderGUID`', $guids) ?: [] as $g => $n)
                    $followers[(int)$g] = (int)$n;
            }

            $accessories = [];
            if (self::hasTable('vehicle_accessory'))
                foreach ($byGuid('SELECT `guid`, `accessory_entry`, `seat_id` FROM vehicle_accessory WHERE `guid` IN %in ORDER BY `seat_id`', $guids) as $a)
                {
                    $this->extendGlobalIds(Type::NPC, (int)$a['accessory_entry']);
                    $accessories[(int)$a['guid']][] = '[npc='.(int)$a['accessory_entry'].'] [small class=q0]('.Lang::npc('seat').' '.(int)$a['seat_id'].')[/small]';
                }

            foreach ($rows as $r)
            {
                $guid   = (int)$r['guid'];
                $d      = [];
                $shared = [];

                // Creature::GetDefaultMovementType(): 0 idle, 1 random, 2 waypoints
                $move   = Lang::exist('spawns', 'movementTypes', (string)(int)$r['movementtype']) ?? ('#'.(int)$r['movementtype']);
                $wander = (float)($r['wander_distance'] ?? $r['spawndist'] ?? 0);
                if ((int)$r['movementtype'] == 1 && $wander)
                    $move .= ' ('.Lang::nf($wander, 1).' yd)';

                if ($_ = (int)$r['modelid'])
                    $d[] = Lang::spawns('model').Lang::main('colon').'#'.$_;

                // ObjectMgr::ChooseCreatureFlags(): a non-zero value replaces the template's; `dynamicflags` is dropped on load
                foreach (['npcflag' => 'npcFlags', 'unit_flags' => 'unitFlags'] as $col => $label)
                    if ($_ = (int)($r[$col] ?? 0))
                        $d[] = Lang::spawns($label).Lang::main('colon').Util::asHex($_);

                if ($_ = self::equipLine($this, $sets, (int)$r['equipment_id']))
                    $shared['equip'] = $_;

                if ($e = $leaders[$guid] ?? 0)
                {
                    $this->extendGlobalIds(Type::NPC, $e);
                    $shared['follows'] = Lang::npcExtra('followsLeader').Lang::main('colon').'[npc='.$e.']';
                }

                $mv = $tplMove;
                foreach (array_change_key_case($overrides[$guid] ?? [], CASE_LOWER) as $k => $v)
                    if ($k != 'spawnid' && $v !== null)
                        $mv[$k] = $v;
                if ($_ = self::movementLine($mv))
                    $shared['movement'] = $_;

                // Creature::GetCreatureAddon(): the spawn's own row replaces the template's whole
                $addon = isset($addons[$guid]) ? array_change_key_case($addons[$guid], CASE_LOWER) : $tplAddon;
                if ($_ = (int)($addon['path_id'] ?? 0))
                    $d[] = Lang::spawns('path').Lang::main('colon').'[url=?waypointpath='.$_.']#'.$_.'[/url]';

                foreach (self::addonLines($this, $addon) as $i => $line)
                    $shared['addon:'.strtok($line, ':')] = $line;

                // the template's auras hold for every spawn without a row of its own, and the abilities tab already lists them:
                // a line only where not every spawn has them; a spawn's own row always says its auras
                if ($auras = array_filter(array_map('intVal', preg_split('/\s+/', trim((string)($addon['auras'] ?? ''))))))
                {
                    $this->extendGlobalIds(Type::SPELL, ...$auras);
                    $line = Lang::spawns('auras').Lang::main('colon').implode(', ', array_map(fn($x) => '[spell='.$x.']', $auras));
                    if (isset($addons[$guid]))
                        $d[] = $line;
                    else
                        $shared['auras'] = $line;
                }

                // a spawn's own ScriptName replaces the template's script (ObjectMgr::GetScriptId of the CreatureData)
                if ($isStaff && ($_ = self::scriptLine(trim((string)($r['scriptname'] ?? '')) ?: $tplAI)))
                    $shared['script'] = $_;

                array_push($d, ...($modelEquip[$guid] ?? []));

                if ($_ = $followers[$guid] ?? 0)
                    $d[] = Lang::spawns('leads', [$_]);

                if ($_ = $accessories[$guid] ?? null)
                    $d[] = Lang::npc('accessory').Lang::main('colon').implode(', ', $_);

                $out[$guid] = ['movement' => $move, 'details' => $d, 'shared' => $shared];
            }

            return $out;
        };
    }

    /** the AI or script line of the infobox, as upstream words it */
    private static function scriptLine(string $name) : ?string
    {
        if ($name === '')
            return null;

        return match ($name)
        {
            'NullAI',    'AggressorAI',
            'ReactorAI', 'GuardAI',
            'PetAI',     'TotemAI',
            'SmartAI' => 'AI'.Lang::main('colon').$name,
            default   => 'Script'.Lang::main('colon').$name
        };
    }

    /** `creature_equip_template` as set id => item ids; the key column was renamed between revisions */
    private static function equipmentSets(int $npcId) : array
    {
        if (!self::hasTable('creature_equip_template'))
            return [];

        $rows = DB::World()->selectAssoc('SELECT * FROM creature_equip_template WHERE `CreatureID` = %i', $npcId);
        if ($rows === null)
            $rows = DB::World()->selectAssoc('SELECT * FROM creature_equip_template WHERE `entry` = %i', $npcId) ?: [];

        $out = [];
        foreach ($rows as $r)
        {
            $lc  = array_change_key_case($r, CASE_LOWER);
            $set = (int)($lc['id'] ?? 1);
            foreach (['itemid1', 'itemid2', 'itemid3'] as $k)
                if ($_ = (int)($lc[$k] ?? 0))
                    $out[$set][$_] = $_;
        }

        ksort($out);
        return $out;
    }

    /**
     * the weapons a creature with this equipment_id carries - Creature::LoadEquipment(): 0 none, -1 a random set,
     * n that set, a set that does not exist none; a summon takes set 1
     */
    private static function equipLine(self $resp, array $sets, int $eq) : ?string
    {
        $items = fn(array $ids) : string => Lang::concat(array_map(fn($x) => '[item='.$x.']', $ids), Lang::CONCAT_NONE);

        if ($eq < 0 && $sets)
        {
            foreach ($sets as $ids)
                $resp->extendGlobalIds(Type::ITEM, ...$ids);

            return Lang::npcExtra('equipped').Lang::main('colon').(count($sets) > 1 ? Lang::spawns('equipRandom').' - ' : '').implode(' / ', array_map($items, $sets));
        }

        if ($eq <= 0 || !($ids = $sets[$eq] ?? null))
            return null;

        $resp->extendGlobalIds(Type::ITEM, ...$ids);
        return Lang::npcExtra('equipped').Lang::main('colon').$items($ids);
    }

    /** `creature_template_movement`, keys lowercased; a NULL column is the core's default */
    private static function templateMovement(int $npcId) : array
    {
        if (!self::hasTable('creature_template_movement'))
            return [];

        return array_change_key_case(DB::World()->selectRow('SELECT * FROM creature_template_movement WHERE `CreatureId` = %i', $npcId) ?: [], CASE_LOWER);
    }

    /**
     * how a creature moves - ground, water and air, plus how it behaves while chasing or idle
     *
     * only what departs from the default is named, as saying "runs, swims, does not fly, is not
     * rooted" of every creature in the game says nothing about any of them
     */
    private static function movementLine(array $r) : ?string
    {
        $names = Lang::npcExtra('movementTypes');
        $out   = [];

        // a NULL column means "inherit the default", which is what the absent row already says
        foreach (array_keys($names) as $what)
            if (isset($r[$what]) && ($_ = $names[$what][(int)$r[$what]] ?? ''))
                $out[] = $_;

        // NPCHandler: a creature stops walking this long when a player talks to it; NULL takes the server's default
        if (isset($r['interactionpausetimer']))
            $out[] = Lang::npcExtra('interactionPause', [DateTime::formatTimeElapsedFloat((int)$r['interactionpausetimer'])]);

        return $out ? Lang::npcExtra('movement').Lang::main('colon').implode(', ', $out) : null;
    }

    /**
     * `creature_template_addon`, keys lowercased
     *
     * `mount` is a CreatureDisplayID, not a creature_template entry - see formatMount()
     */
    private static function templateAddon(int $npcId) : array
    {
        if (!self::hasTable('creature_template_addon'))
            return [];

        return array_change_key_case(DB::World()->selectRow('SELECT * FROM creature_template_addon WHERE `entry` = %i', $npcId) ?: [], CASE_LOWER);
    }
    // aowow - custom end

    private function getRepForId(array $entries, array &$spillover) : array
    {
        $rows  = DB::World()->selectAssoc(
           'SELECT `creature_id` AS "npc", `RewOnKillRepFaction1` AS "faction", `RewOnKillRepValue1` AS "qty", `MaxStanding1` AS "maxRank", `isTeamAward1` AS "spillover"
            FROM   creature_onkill_reputation WHERE `creature_id` IN %in AND `RewOnKillRepFaction1` > 0 UNION
            SELECT `creature_id` AS "npc", `RewOnKillRepFaction2` AS "faction", `RewOnKillRepValue2` AS "qty", `MaxStanding2` AS "maxRank", `isTeamAward2` AS "spillover"
            FROM   creature_onkill_reputation WHERE `creature_id` IN %in AND `RewOnKillRepFaction2` > 0',
            $entries, $entries
        );

        $factions = new FactionList(array(['id', array_column($rows, 'faction')]));
        $result   = [];

        foreach ($rows as $row)
        {
            if (!$factions->getEntry($row['faction']))
                continue;

            $set = array(
                $row['faction'],                            // factionId
                [$row['qty'], 0],                           // qty
                $factions->getField('name', true),          // name
                $row['maxRank'] && $row['maxRank'] < REP_EXALTED ? Lang::game('rep', $row['maxRank']) : null, // cap
                $row['npc'],                                // npcId
                0                                           // spilloverCat
            );

            $cuRate = DB::World()->selectCell('SELECT `creature_rate` FROM reputation_reward_rate WHERE `creature_rate` <> 1 AND `faction` = %i', $row['faction']);
            if ($cuRate && User::canSee(U_GROUP_EMPLOYEE))
                $set[1][1] = $set[1][0] . sprintf(Util::$dfnString, Lang::faction('customRewRate'), ($set[1][0] > 0 ? '+' : '').($set[1][0] * ($cuRate - 1)));
            else if ($cuRate)
                $set[1][1] = $set[1][0] * $cuRate;

            if ($row['spillover'])
            {
                $spill = [[$set[1][0] / 2, 0], $row['maxRank']];
                if ($cuRate && User::canSee(U_GROUP_EMPLOYEE))
                    $spill[0][1] = $spill[0][0] . sprintf(Util::$dfnString, Lang::faction('customRewRate'), ($set[1][0] > 0 ? '+' : '').($spill[0][0] * ($cuRate - 1) * 0.5));
                else if ($cuRate)
                    $spill[0][1] = $set[1][1] / 2;

                $spillover[$factions->getField('cat')] = $spill;
                $set[5] = $factions->getField('cat');       // set spillover
            }

            $result[] = $set;
        }

        return $result;
    }

    private function getOnKillRep(array $dummyIds, int $mapType) : array
    {
        $spilledParents = [];
        $reputation     = [];

        // base NPC
        if ($base = $this->getRepForId([$this->typeId], $spilledParents))
            $reputation[] = [Lang::game('modes', 1, 0), $base];

        // difficulty dummys
        if ($dummyIds && ($mapType == 1 || $mapType == 2))
        {
            $alt = [];
            $rep = $this->getRepForId(array_keys($dummyIds), $spilledParents);

            // order by difficulty
            foreach ($rep as $i => [, , , , $npcId])
                $alt[$dummyIds[$npcId]][] = $rep[$i];

            // apply by difficulty
            foreach ($alt as $mode => $dat)
                $reputation[] = [Lang::game('modes', $mapType, $mode), $dat];
        }

        // get spillover factions and apply
        if ($spilledParents)
        {
            $spilled = new FactionList(array(['parentFactionId', array_keys($spilledParents)]));

            foreach ($reputation as $i => [, $data])
            {
                foreach ($data as [$factionId, , , , , $spillover])
                {
                    if (!$spillover)
                        continue;

                    foreach ($spilled->iterate() as $spId => $__)
                    {
                        // find parent
                        if ($spilled->getField('parentFactionId') != $spillover)
                            continue;

                        // don't readd parent
                        if ($factionId == $spId)
                            continue;

                        $spMax = $spilledParents[$spillover][1];

                        $reputation[$i][1][] = array(
                            $spId,
                            $spilledParents[$spillover][0],
                            $spilled->getField('name', true),
                            $spMax && $spMax < REP_EXALTED ? Lang::game('rep', $spMax) : null
                        );
                    }
                }
            }
        }

        return $reputation;
    }

    private function getQuotes() : ?array
    {
        [$quotes, $nQuotes, $soundIds] = Game::getQuotesForCreature($this->typeId, true, $this->subject->getField('name', true));

        if ($soundIds)
            $this->soundIds = array_merge($this->soundIds, $soundIds);

        return $quotes ? [$quotes, $nQuotes] : null;
    }

    private function getCreatureStats(int $mapType, array $altIds) : array
    {
        $stats   = [];
        $modes   = [];                                      // get difficulty versions if set
        $hint    = '[tooltip name=%3$s][table cellspacing=10][tr]%1s[/tr][/table][/tooltip][span class=tip tooltip=%3$s]%2s[/span]';
        $modeRow = '[tr][td]%s&nbsp;&nbsp;[/td][td]%s[/td][/tr]';
        // Health
        $health = $this->subject->getBaseStats('health');
        $stats['health'] = Util::ucFirst(Lang::spell('powerTypes', -2)).Lang::main('colon').($health[0] < $health[1] ? Lang::nf($health[0]).' - '.Lang::nf($health[1]) : Lang::nf($health[0]));

        // Mana (may be 0)
        $mana = $this->subject->getBaseStats('power');
        $stats['mana'] = $mana[0] ? Lang::spell('powerTypes', 0).Lang::main('colon').($mana[0] < $mana[1] ? Lang::nf($mana[0]).' - '.Lang::nf($mana[1]) : Lang::nf($mana[0])) : '';

        // Armor
        $armor = $this->subject->getBaseStats('armor');
        $stats['armor'] = Lang::npc('armor').($armor[0] < $armor[1] ? Lang::nf($armor[0]).' - '.Lang::nf($armor[1]) : Lang::nf($armor[0]));

        // Resistances
        $resNames = [null, 'hol', 'fir', 'nat', 'fro', 'sha', 'arc'];
        $tmpRes   = [];
        $res      = $this->subject->getBaseStats('resistance'); // $sc => $amt
        $stats['resistance'] = '';
        foreach ($resNames as $idx => $sc)
        {
            if (!$sc)
                continue;

            if ((1 << $idx) & $this->subject->getField('schoolImmuneMask'))
                $tmpRes[] = '[tooltip=tooltip_immune][span class="tip moneyschool'.$sc.'"]∞[/span][/tooltip]';
            else if ($res[$idx])
                $tmpRes[] = '[url=?school='.$idx.'][span class="moneyschool'.$sc.'"]'.$res[$idx].'[/span][/url]';   // aowow - custom: link to ?school (upstream: no link)
        }

        if ($tmpRes)
        {
            $stats['resistance'] = Lang::npc('resistances').'[br]';
            if (count($tmpRes) > 3)
                $stats['resistance'] .= implode('&nbsp;', array_slice($tmpRes, 0, 3)).'[br]'.implode('&nbsp;', array_slice($tmpRes, 3));
            else
                $stats['resistance'] .= implode('&nbsp;', $tmpRes);
        }

        // Melee Damage
        $melee = $this->subject->getBaseStats('melee');
        if ($_ = $this->subject->getField('dmgSchool'))     // magic damage
            $stats['melee'] = Lang::npc('melee').Lang::nf($melee[0]).' - '.Lang::nf($melee[1]).Lang::main('parensFmt', ['', '[url=?school='.$_.']'.Lang::game('sc', $_).'[/url]']);   // aowow - custom: link to ?school (upstream: plain name)
        else                                                // phys. damage
            $stats['melee'] = Lang::npc('melee').Lang::nf($melee[0]).' - '.Lang::nf($melee[1]);

        // Ranged Damage
        $ranged = $this->subject->getBaseStats('ranged');
        $stats['ranged'] = Lang::npc('ranged').Lang::nf($ranged[0]).' - '.Lang::nf($ranged[1]);

        foreach ($altIds as $id => $mode)
        {
            if (!$this->altNPCs->getEntry($id))
                continue;

            $m = Lang::game('modes', $mapType, $mode);

            // Health
            $health = $this->altNPCs->getBaseStats('health');
            $modes['health'][] = sprintf($modeRow, $m, $health[0] < $health[1] ? Lang::nf($health[0]).' - '.Lang::nf($health[1]) : Lang::nf($health[0]));

            // Mana (may be 0)
            $mana = $this->altNPCs->getBaseStats('power');
            $modes['mana'][] = $mana[0] ? sprintf($modeRow, $m, $mana[0] < $mana[1] ? Lang::nf($mana[0]).' - '.Lang::nf($mana[1]) : Lang::nf($mana[0])) : null;

            // Armor
            $armor = $this->altNPCs->getBaseStats('armor');
            $modes['armor'][] = sprintf($modeRow, $m, $armor[0] < $armor[1] ? Lang::nf($armor[0]).' - '.Lang::nf($armor[1]) : Lang::nf($armor[0]));

            // Resistances
            if (array_filter($this->altNPCs->getBaseStats('resistance')))
            {
                if (!isset($modes['resistance']))           // init table head
                    $modes['resistance'][] = '[td][/td][td][span class="moneyschoolhol" style="margin: 0px 5px"][/span][/td][td][span class="moneyschoolfir" style="margin: 0px 5px"][/span][/td][td][span class="moneyschoolnat" style="margin: 0px 5px"][/span][/td][td][span class="moneyschoolfro" style="margin: 0px 5px"][/span][/td][td][span class="moneyschoolsha" style="margin: 0px 5px"][/span][/td][td][span class="moneyschoolarc" style="margin: 0px 5px"][/span][/td]';

                if (!$stats['resistance'])                  // base creature has no resistance. -> display list item.
                    $stats['resistance'] = Lang::npc('resistances').'…';

                $tmpRes = '';
                $res    = $this->altNPCs->getBaseStats('resistance');
                foreach ($resNames as $idx => $sc)
                {
                    if (!$sc)
                        continue;

                    if ((1 << $idx) & $this->altNPCs->getField('schoolImmuneMask'))
                        $tmpRes .= '[td][span style="margin: 0px 5px"]∞[/span][/td]';
                    else if ($res[$idx])
                        $tmpRes .= '[td][span style="margin: 0px 5px"]'.$res[$idx].'[/span][/td]';
                }

                $modes['resistance'][] = '[td]'.$m.'&nbsp;&nbsp;&nbsp;&nbsp;[/td]'.$tmpRes;
            }

            // Melee Damage
            $melee = $this->altNPCs->getBaseStats('melee');
            if ($_ = $this->altNPCs->getField('dmgSchool')) // magic damage
                $modes['melee'][] = sprintf($modeRow, $m, Lang::nf($melee[0]).' - '.Lang::nf($melee[1]).Lang::main('parensFmt', ['', '[url=?school='.$_.']'.Lang::game('sc', $_).'[/url]']));   // aowow - custom: link to ?school (upstream: plain name)
            else                                            // phys. damage
                $modes['melee'][] = sprintf($modeRow, $m, Lang::nf($melee[0]).' - '.Lang::nf($melee[1]));

            // Ranged Damage
            $ranged = $this->altNPCs->getBaseStats('ranged');
            $modes['ranged'][] = sprintf($modeRow, $m, Lang::nf($ranged[0]).' - '.Lang::nf($ranged[1]));
        }

        // todo: resistances can be present/missing in either $stats or $modes
        // should be handled separately..?

        if ($modes)
            foreach ($stats as $k => $v)
                if ($v)
                    $stats[$k] = isset($modes[$k]) ? sprintf($hint, implode('[/tr][tr]', $modes[$k]), $v, $k) : $v;

        return $stats;
    }

    protected function generateMetadata(bool $useArticle = true) : void
    {
        $this->metaTags[] = ['property' => 'og:title', 'content' => $this->subject->getField('name', true)];
        $this->metaTags[] = ['property' => 'og:type',  'content' => 'article'];

        $keywords = [$this->subject->getField('name', true), Util::ucFirst(Lang::game('npc'))];

        if ($t = $this->subject->getField('type'))
            if ($t != 10 && ($k = Lang::npc('cat', $t)))    // not 'uncategorized'
                $keywords[] = $k;

        if ($fa = $this->subject->getTameable())
            if (Lang::exist('game', 'fa', $fa))             // note: there are quite a few npcs with random familyIds
                $keywords[] = Lang::game('fa', $fa);

        array_unshift($this->metaTags, ['name' => 'keywords', 'content' => [...$keywords, ...Lang::meta('tags', 'generic')]]);

        if ($this->subject->isBoss())
            $prefix = Lang::npc('rank', NPC_RANK_BOSS);
        else
        {
            $prefix = Lang::npc('level', 0, [Util::createNumRange($this->subject->getField('minLevel'), $this->subject->getField('maxLevel'))]);

            if ($_ = $this->subject->getField('rank'))      //  != NPC_RANK_NORMAL
                $prefix .= (Lang::getLocale() == Locale::RU ? ', ' : ' ').Lang::npc('rank', $_);
        }

        $desc = Lang::meta('description', 'npc', [$this->subject->getField('name', true), $prefix]);

        // position
        if ($zSpawns = $this->subject->getSpawns(SPAWNINFO_ZONES))
        {
            if ($names = DB::Aowow()->selectAssoc('SELECT `id` AS ARRAY_KEY, `name_loc0`, `name_loc2`, `name_loc3`, `name_loc4`, `name_loc6`, `name_loc8` FROM ::zones WHERE `id` IN %in', ($main = array_splice($zSpawns, 0, 3))))
            {
                $zones = [];
                foreach ($main as $m)                       // keep sort from zSpawns
                    if (isset($names[$m]))
                        $zones[] = Util::localizedString($names[$m], 'name', true);

                if ($zSpawns)
                    $zones[] = Lang::meta('foundInExt', [count($zSpawns)]);

                $desc .= ' '.Lang::meta('npcFoundIn', [Lang::concat($zones)]);
            }
        }
        else
            $desc .= ' '.Lang::npc('unkPosition');

        // achivement criteria
        if ($this->criteriaOf)
            $desc .= ' '.Lang::npc('criteriaOf', [Lang::concat($this->criteriaOf)]);

        // category
        if ($this->subject->getField('type') != 10)         // not 'uncategorized'
            $desc .= ' '.Lang::meta('inCategory', [end($keywords)]);

        $this->buildBasicMetadata($desc);

        $this->buildLdJson();
    }

    // aowow - custom start: npc extras

    private static function hasTable(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    /**
     * Vehicle::Vehicle() / Unit::_ExitVehicle(): a seat can turn its passenger by an angle and set where they land
     * on leaving, either relative to the vehicle (offset) or as an absolute position (destination)
     */
    private static function getSeatAddons(int $vehicleId) : array
    {
        if (!$vehicleId || !self::hasTable('vehicle_seat_addon') || !DB::Aowow()->selectCell('SHOW TABLES LIKE %s', 'aowow_vehicleseats'))
            return [];

        if (!($seats = DB::Aowow()->selectRow('SELECT `seat1`, `seat2`, `seat3`, `seat4`, `seat5`, `seat6`, `seat7`, `seat8` FROM ::vehicleseats WHERE `id` = %i', $vehicleId)))
            return [];

        $seats = array_filter(array_map('intVal', array_values($seats)));
        if (!$seats)
            return [];

        $rows = DB::World()->selectAssoc('SELECT `SeatEntry` AS ARRAY_KEY, `SeatOrientation`, `ExitParamX`, `ExitParamY`, `ExitParamZ`, `ExitParamO`, `ExitParamValue` FROM vehicle_seat_addon WHERE `SeatEntry` IN %in', $seats) ?: [];

        $out = [];
        foreach ($seats as $idx => $seatId)                 // $idx is the seat index vehicle accessories name as seat_id
        {
            if (!($r = $rows[$seatId] ?? null))
                continue;

            $row = ['id' => $seatId, 'seat' => $idx, 'facing' => '', 'exit' => '', 'passenger' => ''];

            if ((float)$r['SeatOrientation'])
                $row['facing'] = Lang::nf(rad2deg((float)$r['SeatOrientation']), 0).'°';

            $pos = implode(', ', array_map(fn($v) => Lang::nf((float)$v, 2), [$r['ExitParamX'], $r['ExitParamY'], $r['ExitParamZ'], $r['ExitParamO']]));
            if ($r['ExitParamValue'] == 1)
                $row['exit'] = Lang::npcExtra('seatExitOffset', [$pos]);
            else if ($r['ExitParamValue'] == 2)
                $row['exit'] = Lang::npcExtra('seatExitDest', [$pos]);

            if ($row['facing'] !== '' || $row['exit'] !== '')
                $out[] = $row;
        }

        return $out;
    }




    private function getUnitData() : array
    {
        $r = DB::World()->selectRow(
           'SELECT    ct.`speed_walk`, ct.`speed_run`, ct.`scale`, ct.`HoverHeight`, ct.`HealthModifier`, ct.`ManaModifier`, ct.`ArmorModifier`,
                      ct.`DamageModifier`, ct.`ExperienceModifier`, ct.`RegenHealth`, ct.`RacialLeader`, cmi.`BoundingRadius`, cmi.`CombatReach`,
                      ct.`IconName`, ct.`BaseVariance`, ct.`RangeVariance`, ct.`dynamicflags`
            FROM      creature_template ct
            LEFT JOIN creature_model_info cmi ON cmi.`DisplayID` = ct.`modelid1`
            WHERE     ct.`entry` = %i', $this->typeId
        );
        if (!$r)
            return [];

        $out = [];

        // Creature::InitEntry(): the template values are rates on baseMoveSpeed (walk 2.5, run 7.0)
        $out[] = Lang::npcExtra('speeds', [Lang::nf(2.5 * $r['speed_walk'], 2), Lang::nf(7.0 * $r['speed_run'], 2)]);

        if ($r['scale'] > 0 && $r['scale'] != 1)
            $out[] = Lang::npcExtra('scale', [Lang::nf($r['scale'], 2)]);

        if ($r['HoverHeight'] != 1)
            $out[] = Lang::npcExtra('hoverHeight', [Lang::nf($r['HoverHeight'], 2)]);

        // already part of the health / mana / armor / damage ranges below, but not readable from them
        foreach (['health' => 'HealthModifier', 'mana' => 'ManaModifier', 'armor' => 'ArmorModifier', 'damage' => 'DamageModifier'] as $k => $col)
            if ($r[$col] != 1)
                $out[] = Lang::npcExtra('modifier', [Lang::npcExtra('modifiers', $k), Lang::nf($r[$col], 2)]);

        // Creature::CalculateMinMaxDamage(): scales the attack power part of melee / ranged damage; already in the damage ranges below
        foreach (['meleeVariance' => 'BaseVariance', 'rangedVariance' => 'RangeVariance'] as $k => $col)
            if ($r[$col] != 1)
                $out[] = Lang::npcExtra('modifier', [Lang::npcExtra('modifiers', $k), Lang::nf($r[$col], 2)]);

        // Trinity::XP::Gain(): kill xp is multiplied by it
        if ($r['ExperienceModifier'] == 0)
            $out[] = Lang::npcExtra('noXP');
        else if ($r['ExperienceModifier'] != 1)
            $out[] = Lang::npcExtra('modifier', [Lang::npcExtra('modifiers', 'experience'), Lang::nf($r['ExperienceModifier'], 2)]);

        if (!$r['RegenHealth'])
            $out[] = Lang::npcExtra('noRegen');

        if ($r['RacialLeader'])
            $out[] = Lang::npcExtra('racialLeader');

        // Creature::UpdateEntry(): the dynamic flags every spawn starts with; a spawn's own `dynamicflags` replaces them
        if ($r['dynamicflags'])
        {
            $dyn = [];
            foreach (Lang::npcExtra('dynFlags') as $bit => $str)
                if ($r['dynamicflags'] & $bit)
                    $dyn[] = $str;

            if ($dyn)
                $out[] = Lang::npcExtra('dynFlagsLabel').Lang::main('colon').implode(', ', $dyn);
        }

        // the cursor the client shows over the creature
        if ($r['IconName'])
            $out[] = Lang::npcExtra('cursor').Lang::main('colon').Util::htmlEscape($r['IconName']);

        // Creature::SetObjectScale() scales both by the creature's scale (a scale of 0 takes the model's, approximated as 1 here)
        if ($r['CombatReach'] || $r['BoundingRadius'])
        {
            $scale = $r['scale'] > 0 ? $r['scale'] : 1;
            $out[] = Lang::npcExtra('combatReach', [Lang::nf($r['CombatReach'] * $scale, 2), Lang::nf($r['BoundingRadius'] * $scale, 2)]);
        }

        return $out;
    }


    /**
     * `pet_levelstats` and `pet_name_generation`, neither of which was read anywhere
     *
     * the first is what a hunter or warlock pet of this entry actually has at each level - the
     * creature's own stats are the ones it has while it is a creature, which is a different set
     * the second is the pool the client draws a summoned pet's name from, two halves joined
     */
    /**
     * `script_spline_chain_meta` / `script_spline_chain_waypoints` - the spline paths a C++ script moves this creature
     * along (SystemMgr::LoadScriptSplineChains()); the points carry no map, so they are drawn on the map of its spawns
     */
    private static function buildSplineChains(int $npcId) : ?Markup
    {
        if (!self::hasTable('script_spline_chain_meta') || !self::hasTable('script_spline_chain_waypoints'))
            return null;

        $meta = DB::World()->selectAssoc('SELECT `chainId`, `splineId`, `expectedDuration`, `msUntilNext`, `velocity` FROM script_spline_chain_meta WHERE `entry` = %i ORDER BY `chainId`, `splineId`', $npcId);
        if (!$meta)
            return null;

        $points = [];
        foreach (DB::World()->selectAssoc('SELECT `chainId`, `splineId`, `x`, `y` FROM script_spline_chain_waypoints WHERE `entry` = %i ORDER BY `chainId`, `splineId`, `wpId`', $npcId) ?: [] as $p)
            $points[$p['chainId']][$p['splineId']][] = [(float)$p['x'], (float)$p['y']];

        $mapId = (int)DB::World()->selectCell('SELECT `map` FROM creature WHERE `id` = %i LIMIT 1', $npcId);

        $rows = '';
        foreach ($meta as $m)
        {
            $pts  = $points[$m['chainId']][$m['splineId']] ?? [];
            $pins = '';
            $zone = 0;
            foreach ($pts as [$x, $y])
            {
                if (!($pt = WorldPosition::toZonePos($mapId, $x, $y, $zone)))
                    continue;

                $pt   = $pt[0];
                $zone = $zone ?: (int)$pt['areaId'];
                if ((int)$pt['areaId'] != $zone)
                    continue;

                $pins .= str_pad((string)(int)round($pt['posX'] * 10), 3, '0', STR_PAD_LEFT).str_pad((string)(int)round($pt['posY'] * 10), 3, '0', STR_PAD_LEFT);
            }

            $where = $zone && $pins ? '[lightbox=map zone='.$zone.' pins='.$pins.']'.Lang::npcExtra('splinePoints', [count($pts)]).'[/lightbox]' : Lang::npcExtra('splinePoints', [count($pts)]);

            $info = [];
            if ($m['velocity'] > 0)
                $info[] = Lang::npcExtra('splineSpeed', [Lang::nf((float)$m['velocity'], 2)]);
            if ($m['expectedDuration'])
                $info[] = DateTime::formatTimeElapsedFloat((int)$m['expectedDuration']);
            if ($m['msUntilNext'])
                $info[] = Lang::npcExtra('splineNext', [DateTime::formatTimeElapsedFloat((int)$m['msUntilNext'])]);

            $rows .= '[tr][td]'.Lang::npcExtra('splineId', [$m['chainId'], $m['splineId']]).'[/td][td]'.$where.'[/td][td][small class=q0]'.implode(', ', $info).'[/small][/td][/tr]';
        }

        return new Markup('[pad][h3][toggler=hidden id=spline-chains]'.Lang::npcExtra('splineChains').'[/toggler][/h3][div=hidden id=spline-chains clear=left][table class=grid]'.$rows.'[/table][/div]',
                          ['allow' => Markup::CLASS_STAFF], 'spline-chains-generic');
    }

    private static function buildPetTable(int $npcId) : ?Markup
    {
        $stats = [];
        if (self::hasTable('pet_levelstats'))
            foreach (DB::World()->selectAssoc('SELECT * FROM pet_levelstats WHERE `creature_entry` = %i ORDER BY `level` ASC', $npcId) ?: [] as $r)
            {
                $lc = array_change_key_case($r, CASE_LOWER);
                $stats[(int)($lc['level'] ?? 0)] = array_map('intVal', [$lc['hp'] ?? 0, $lc['mana'] ?? 0, $lc['armor'] ?? 0, $lc['str'] ?? 0, $lc['agi'] ?? 0, $lc['sta'] ?? 0]);
            }

        $names = [];
        if (self::hasTable('pet_name_generation'))
            foreach (DB::World()->selectAssoc('SELECT `word`, `half` FROM pet_name_generation WHERE `entry` = %i ORDER BY `half`, `word` ASC', $npcId) ?: [] as $r)
                $names[(int)$r['half']][] = (string)$r['word'];

        if (!$stats && !$names)
            return null;

        $body = '';

        if ($stats)
        {
            // one row every ten levels, as with the class curve - eighty rows say no more than eight
            $levels = array_values(array_filter(array_keys($stats), fn($l) => $l == 1 || $l % 10 == 0 || $l == MAX_LEVEL));

            $head = [Lang::game('level'), Lang::levelCurve('baseHp'), Lang::levelCurve('baseMana'), Lang::npcExtra('armor'),
                     Lang::npcExtra('strength'), Lang::npcExtra('agility'), Lang::npcExtra('stamina')];

            $tbl = '[tr][td header]'.implode('[/td][td header]', $head).'[/td][/tr]';
            foreach ($levels as $lv)
                $tbl .= '[tr][td]'.$lv.'[/td][td]'.implode('[/td][td]', array_map(fn($x) => $x ?: '-', $stats[$lv])).'[/td][/tr]';

            $body .= '[table class=grid]'.$tbl.'[/table]';
        }

        if ($names)
        {
            // the client joins one word of each half, so the pool is the product of the two
            $body .= '[br]'.Lang::npcExtra('petNames', [count($names[0] ?? []) * count($names[1] ?? [])]).Lang::main('colon');
            foreach ($names as $half)
                $body .= '[br][small class=q0]'.implode(', ', $half).'[/small]';
        }

        return new Markup('[pad][h3][toggler=hidden id=pet-stats]'.Lang::npcExtra('petStats').'[/toggler][/h3][div=hidden id=pet-stats clear=left]'.$body.'[/div]',
                          ['allow' => Markup::CLASS_ADMIN], 'level-curve-generic');
    }


    // aowow - custom
    /** the price of each purchasable slot, slot 1 first, from a DBC copy of [id => cost in copper] */
    private static function slotPrices(string $table, int $maxSlots) : string
    {
        $prices = DB::Aowow()->selectCol('SELECT `id` AS ARRAY_KEY, `cost` FROM %n WHERE `id` BETWEEN 1 AND %i ORDER BY `id` ASC', '::'.$table, $maxSlots) ?: [];
        if (!$prices)
            return '';

        $li = '';
        foreach ($prices as $slot => $cost)
            $li .= '[li]'.Lang::npcExtra('slotN', [$slot]).Lang::main('colon').($cost ? '[money='.$cost.']' : Lang::npcExtra('slotFree')).'[/li]';

        return '[ul]'.$li.'[/ul]';
    }

    // aowow - custom: the template's `creature_template_addon` and a spawn's own `creature_addon` read the same way
    /** @param array $lc  an addon row, keys lowercased */
    private static function addonLines(self $resp, array $lc) : array
    {
        $mount  = (int)($lc['mount'] ?? 0);
        $emote  = (int)($lc['emote'] ?? 0);
        // newer revisions split `bytes1` into `StandState` / `AnimTier` / ...; older ones pack
        // UnitStandStateType into the low byte of `bytes1`
        $stand  = (int)($lc['standstate'] ?? ((int)($lc['bytes1'] ?? 0) & 0xFF));
        $out    = [];

        if ($mount)
            $out[] = Lang::npcExtra('mount').Lang::main('colon').self::formatMount($resp, $mount);

        if ($emote)
        {
            $resp->extendGlobalIds(Type::EMOTE, $emote);
            $out[] = Lang::npcExtra('emote').Lang::main('colon').'[emote='.$emote.']';
        }

        if ($stand)
            $out[] = Lang::npcExtra('standState').Lang::main('colon').(Lang::unit('bytes1', 0, $stand) ?? Lang::unit('bytes1', 'valueUNK', [$stand, 0]));

        // Creature::LoadCreaturesAddon(): newer revisions split `bytes1` / `bytes2` into named columns; older ones pack
        // AnimTier and VisFlags into bytes 3 and 2 of `bytes1`, SheathState and PvPFlags into bytes 0 and 1 of `bytes2`
        $animTier = (int)($lc['animtier']    ?? (((int)($lc['bytes1'] ?? 0) >> 24) & 0xFF));
        $visFlags = (int)($lc['visflags']    ?? (((int)($lc['bytes1'] ?? 0) >> 16) & 0xFF));
        $sheath   = (int)($lc['sheathstate'] ?? ((int)($lc['bytes2'] ?? 0) & 0xFF));
        $pvp      = (int)($lc['pvpflags']    ?? (((int)($lc['bytes2'] ?? 0) >> 8) & 0xFF));

        if ($animTier)
            $out[] = Lang::npcExtra('animTier').Lang::main('colon').(Lang::unit('bytes1', 3, $animTier) ?? $animTier);

        if ($visFlags)
        {
            $vf = [];
            foreach (Lang::unit('bytes1', 2) as $bit => $str)
                if ($visFlags & $bit)
                    $vf[] = $str;

            $out[] = Lang::npcExtra('visFlags').Lang::main('colon').($vf ? implode(', ', $vf) : Util::asHex($visFlags));
        }

        if ($sheath)
            $out[] = Lang::npcExtra('sheath').Lang::main('colon').(Lang::exist('npcExtra', 'sheathStates', $sheath) ?? $sheath);

        if ($pvp)
        {
            $pf = [];
            foreach (Lang::npcExtra('pvpFlags') as $bit => $str)
                if ($pvp & $bit)
                    $pf[] = $str;

            $out[] = Lang::npcExtra('pvpState').Lang::main('colon').($pf ? implode(', ', $pf) : Util::asHex($pvp));
        }

        // `VisibilityDistanceType` (0 = the map default, which is not worth a line); the core maps the
        // other values to fixed ranges (ObjectDefines.h): tiny 25, small 50, large 200, gigantic 400,
        // infinite = one grid (533.33)
        if (($vis = (int)($lc['visibilitydistancetype'] ?? 0)) > 0)
        {
            $yards = [1 => 25, 2 => 50, 3 => 200, 4 => 400, 5 => 533];
            if (isset($yards[$vis]))
                $out[] = Lang::npcExtra('visibility').Lang::main('colon').sprintf(Lang::npcExtra('visibilityTypes')[$vis], $yards[$vis]);
        }

        return $out;
    }

    /** resolve a CreatureDisplayID to a real npc that uses it, for linking/tooltip purposes */
    private static function formatMount(self $resp, int $displayId) : string
    {
        static $cache = [];

        if (!array_key_exists($displayId, $cache))
            $cache[$displayId] = (int)DB::World()->selectCell(
               'SELECT `entry` FROM creature_template WHERE `modelid1` = %i OR `modelid2` = %i OR `modelid3` = %i OR `modelid4` = %i ORDER BY `entry` ASC LIMIT 1',
                $displayId, $displayId, $displayId, $displayId
            );

        if ($cache[$displayId])
        {
            $resp->extendGlobalIds(Type::NPC, $cache[$displayId]);
            return '[npc='.$cache[$displayId].']';
        }

        return Lang::npcExtra('mountDisplayId', [$displayId]);
    }

    /**
     * the reverse of formatMount() - every npc that rides this one's model as a mount
     *
     * `creature_template_addon`/`creature_addon`.mount is a CreatureDisplayID (see templateAddon()),
     * so this matches against this creature's own modelid1-4 rather than its entry
     */
    private static function getMountOf(int $npcId) : array
    {
        if (!self::hasTable('creature_template_addon'))
            return [];

        $models = array_values(array_unique(array_filter(array_map('intVal',
            DB::World()->selectRow('SELECT `modelid1`, `modelid2`, `modelid3`, `modelid4` FROM creature_template WHERE `entry` = %i', $npcId) ?: []
        ))));
        if (!$models)
            return [];

        $ids = DB::World()->selectCol('SELECT DISTINCT `entry` FROM creature_template_addon WHERE `mount` IN %in', $models) ?: [];

        if (self::hasTable('creature_addon'))
            $ids = array_merge($ids, DB::World()->selectCol(
               'SELECT DISTINCT c.`id` FROM creature_addon ca JOIN creature c ON c.`guid` = ca.`guid` WHERE ca.`mount` IN %in',
                $models
            ) ?: []);

        return array_values(array_diff(array_unique(array_map('intVal', $ids)), [$npcId]));
    }

    /** items only lootable by a player on the right quest */
    private static function getQuestItems(int $npcId) : array
    {
        if (!self::hasTable('creature_questitem'))
            return [];

        $ids = DB::World()->selectCol('SELECT `ItemId` FROM creature_questitem WHERE `CreatureEntry` = %i ORDER BY `Idx` ASC', $npcId) ?: [];

        return array_values(array_unique(array_filter(array_map('intVal', $ids))));
    }
    // aowow - custom end
}


?>
