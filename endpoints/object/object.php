<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class ObjectBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType  = CACHE_TYPE_DETAIL_PAGE;

    protected  string $template   = 'object';
    protected  string $pageName   = 'object';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 5];

    public  int   $type    = Type::OBJECT;
    public  int   $typeId  = 0;
    public ?Book  $book    = null;
    public ?array $relBoss = null;
    public string $modePills = '';                          // aowow - custom

    private array $difficulties = [];
    private ?SpawnTab $spawnTab = null;                     // aowow - custom
    private array $saiBoxOf     = [];                   // aowow - custom: guid => id of the SmartAI box showing its own script
    private int   $mapType      = 0;

    private  GameObjectList $subject;
    private ?string         $metaReqSkill = null;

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
        $this->questGreeting = Gossip::buildGreetingFor(Type::OBJECT, $this->typeId, $greetingJSG);   // aowow - custom
        $this->extendGlobalData($greetingJSG);

        $this->subject = new GameObjectList(array(['id', $this->typeId]));
        if ($this->subject->error)
            $this->generateNotFound(Lang::game('object'), Lang::gameobject('notFound'));

        $this->h1 = UIText::unescapeUISequences($this->subject->getField('name', true), Lang::FMT_HTML);

        // aowow - custom: the difficulties of its instance an object of ::objectdifficulty is used in, as on npcs
        if ($_ = GameObjectList::getModesFor($this->typeId))
            $this->modePills = CreatureList::modePills(...$_);

        $this->gPageInfo += array(
            'type'   => $this->type,
            'typeId' => $this->typeId,
            'name'   => UIText::unescapeUISequences($this->subject->getField('name', true), Lang::FMT_RAW)
        );

        $_typeCat = $this->subject->getField('typeCat');


        /*************/
        /* Menu Path */
        /*************/

        $this->breadcrumb[] = $_typeCat;


        /**************/
        /* Page Title */
        /**************/

        array_unshift($this->title, UIText::unescapeUISequences($this->subject->getField('name', true), Lang::FMT_RAW), Util::ucFirst(Lang::game('object')));


        /**********************/
        /* Determine Map Type */
        /**********************/

        $spawnData = DB::Aowow()->selectAssoc('SELECT `guid` AS "0", `ScriptName` AS "1", `StringId` AS "2", `areaId` AS "3" FROM ::objects_spawns WHERE `typeId` = %i ORDER BY `guid` ASC', $this->typeId);

        if ($objectdifficulty = DB::Aowow()->selectAssoc(        // has difficulty versions of itself
           'SELECT `normal10` AS "0", `normal25` AS "1",
                   `heroic10` AS "2", `heroic25` AS "3",
                   `mapType`  AS ARRAY_KEY
            FROM   ::objectdifficulty
            WHERE  `normal10` = %i OR `normal25` = %i OR
                   `heroic10` = %i OR `heroic25` = %i',
            $this->typeId, $this->typeId, $this->typeId, $this->typeId
        ))
        {
            $this->mapType      = key($objectdifficulty);
            $this->difficulties = array_pop($objectdifficulty);
        }
        else if (count($areaId = array_unique(array_column($spawnData, 3))) == 1)
        {
            $this->mapType = match ((int)DB::Aowow()->selectCell('SELECT `type` FROM ::zones WHERE `id` = %i', ...$areaId))
            {
                // MAP_TYPE_DUNGEON,
                MAP_TYPE_DUNGEON_HC    => 1,
                // MAP_TYPE_RAID,
                MAP_TYPE_MMODE_RAID,
                MAP_TYPE_MMODE_RAID_HC => 2,
                default                => 0
            };
        }


        // aowow - custom: the spawns, read before the infobox, which may only state for the whole entry what holds for every spawn
        $this->spawnTab = new SpawnTab($this, Type::OBJECT, $this->typeId, $this->spawnFacts());
        $common         = $this->spawnTab->getCommon();
        $hasSpawns      = $this->spawnTab->hasSpawns();


        /***********/
        /* Infobox */
        /***********/

        $infobox = Lang::getInfoBoxForFlags($this->subject->getField('cuFlags'));

        // aowow - custom: the events of every spawn; those of only some are in their row of the Spawns tab (upstream: any spawn's events)
        if ($_ = $common['event'] ?? null)
            $infobox[] = $_;

        // aowow - custom: Faction and Reaction - a spawn's `gameobject_overrides` row replaces the template's faction, so with spawns
        // these are the ones every spawn has (upstream: the template's)
        foreach (($hasSpawns ? [$common['faction'] ?? null, $common['react'] ?? null] : self::factionLines($this, (int)$this->subject->getField('faction'))) as $_)
            if ($_)
                $infobox[] = $_;

        // reqSkill +  difficulty
        switch ($_typeCat)
        {
            case -3:                                        // Herbalism
                $this->metaReqSkill =
                $infobox[] = Lang::game('requires', [Lang::main('parensFmt', [Lang::spell('lockType', 2), $this->subject->getField('reqSkill')])]);
                $infobox[] = Lang::formatSkillBreakpoints(Game::getBreakpointsForSkill(SKILL_HERBALISM, $this->subject->getField('reqSkill')));
                break;
            case -4:                                        // Mining
                $this->metaReqSkill =
                $infobox[] = Lang::game('requires', [Lang::main('parensFmt', [Lang::spell('lockType', 3), $this->subject->getField('reqSkill')])]);
                $infobox[] = Lang::formatSkillBreakpoints(Game::getBreakpointsForSkill(SKILL_MINING, $this->subject->getField('reqSkill')));
                break;
            case -5:                                        // Lockpicking
                $this->metaReqSkill =
                $infobox[] = Lang::game('requires', [Lang::main('parensFmt', [Lang::spell('lockType', 1), $this->subject->getField('reqSkill')])]);
                $infobox[] = Lang::formatSkillBreakpoints(Game::getBreakpointsForSkill(SKILL_LOCKPICKING, $this->subject->getField('reqSkill')));
                break;
        }

        // requires key .. maybe
        $ids = [];
        if (($lockId = $this->subject->getField('lockId')) && ($locks = Lang::getLocks($lockId, $ids, $_, true, Lang::FMT_MARKUP)))
        {
            foreach ($ids as $type => $typeIds)
                $this->extendGlobalIds($type, ...$typeIds);

            $l = [];
            foreach ($locks as [$type, $property, $str, $reqSkill])
            {
                switch($type)
                {
                    case LOCK_TYPE_ITEM:
                        $l[] = Lang::gameobject('key').Lang::main('colon').$str;
                        break;
                    case LOCK_TYPE_SKILL:                   // don't display lockpicking twice
                        if ($_typeCat != -5 || $property != 1)
                            $l[] = Lang::item($reqSkill ? 'reqSkillValue' : 'reqSkill', [$str, $reqSkill]);
                        break;
                    default:
                        $l[] = Lang::item('reqSkill', [$str]);
                }
            }

            if ($l)
                $infobox[] = implode('[br]', $l);
        }

        // linked trap
        if ($_ = $this->subject->getField('linkedTrap'))
        {
            $this->extendGlobalIds(Type::OBJECT, $_);
            $infobox[] = Lang::gameobject('trap').Lang::main('colon').'[object='.$_.']';
        }

        // aowow - custom: the type dependent data<n> fields and the template addon's gold and flags; a spawn's override replaces the
        // flags, so with spawns they are the ones every spawn has
        if ($hasSpawns && ($_ = $common['flags'] ?? null))
            $infobox[] = $_;

        if ($_ = $this->getTemplateDetails(!$hasSpawns))
            foreach ($_ as $line)
                $infobox[] = $line;

        // aowow - custom: gameobject_questitem, the quest items the client is told this object can hold; the npc page reads
        // creature_questitem the same way
        if ($_ = array_values(array_unique(array_filter(array_map('intVal', DB::World()->selectCol('SELECT `ItemId` FROM gameobject_questitem WHERE `GameObjectEntry` = %i ORDER BY `Idx` ASC', $this->typeId) ?: [])))))
        {
            foreach ($_ as $itemId)
                $this->extendGlobalIds(Type::ITEM, $itemId);

            $infobox[] = Lang::npcExtra('questItems').Lang::main('colon').Lang::concat(array_map(fn($x) => '[item='.$x.']', $_), Lang::CONCAT_NONE);
        }

        // aowow - custom: the phase every spawn sits in, as on the npc page; differing ones are in the Spawns tab
        if ($_ = $common['phase'] ?? null)
            $infobox[] = $_;

        // aowow - custom: the transport every spawn rides on; differing ones are in the Spawns tab
        if ($_ = $common['transport'] ?? null)
            $infobox[] = $_;

        // trap for X (note: moved to lv-tabs)

        // SpellFocus
        if ($_ = $this->subject->getField('spellFocusId'))
        {
            if ($sfo = DB::Aowow()->selectRow('SELECT * FROM ::spellfocusobject WHERE `id` = %i', $_))
            {
                $n = '[url=?spellfocus='.$_.']'.Util::localizedString($sfo, 'name').'[/url]';

                $infobox[] = '[tooltip name=focus]'.Lang::gameobject('focusDesc').'[/tooltip][span class=tip tooltip=focus]'.Lang::gameobject('focus').Lang::main('colon').$n.'[/span]';
            }
        }

        // lootinfo: [min, max, restock]
        if (([$min, $max, $restock] = $this->subject->getField('lootStack')) && $min)
        {
            $buff = Lang::spell('spellModOp', SPELLMOD_CHARGES).Lang::main('colon').Util::createNumRange($min, $max);

            // ore veins don't have charges in 335a, but the functionality is still there
            $infobox[] = $restock > 1 ? '[tooltip name=restock]'.Lang::gameobject('restock', [DateTime::formatTimeElapsed($restock * 1000)]).'[/tooltip][span class=tip tooltip=restock]'.$buff.'[/span]' : $buff;
        }

        // meeting stone (only on type: OBJECT_MEETINGSTONE)
        if ([$minLevel, $maxLevel, $zone] = $this->subject->getField('mStone'))
        {
            $this->extendGlobalIds(Type::ZONE, $zone);
            $m = Lang::game('meetingStone').'[zone='.$zone.']';
            $l = Util::createNumRange($minLevel, min($maxLevel, MAX_LEVEL));

            $infobox[] = $l ? '[tooltip name=meetingstone]'.Lang::game('reqLevel', [$l]).'[/tooltip][span class=tip tooltip=meetingstone]'.$m.'[/span]' : $m;
        }

        // capture area (only on type: OBJECT_CAPTURE_POINT)
        if ([$minPlayer, $maxPlayer, $minTime, $maxTime, $radius] = $this->subject->getField('capture'))
        {
            $buff = Lang::gameobject('capturePoint');

            if ($minTime > 1 || $minPlayer || $radius)
                $buff .= Lang::main('colon').'[ul]';

            if ($minTime > 1)                               // sign shenannigans reverse the display order
                $buff .= '[li]'.Lang::game('duration').Lang::main('colon').Util::createNumRange(-$maxTime, -$minTime, callback: fn($x) => DateTime::formatTimeElapsed(-$x * 1000)).'[/li]';

            if ($minPlayer)
                $buff .= '[li]'.Lang::main('players').Lang::main('colon').Util::createNumRange($minPlayer, $maxPlayer).'[/li]';

            if ($radius)
                $buff .= '[li]'.Lang::spell('range', [$radius]).'[/li]';

            if ($minTime > 1 || $minPlayer || $radius)
                $buff .= '[/ul]';

            $infobox[] = $buff;
        }

        // id
        // aowow - custom start: transport route
        // a MO_TRANSPORT names a TaxiPath in `data0`; nothing linked it to the nodes it runs between
        if ($this->subject->getField('type') == GO_TYPE_MO_TRANSPORT)
        {
            $route = GameObjectList::getTransportRoute($this->typeId);
            if ($route)
            {
                // the flight path page of the route, named as it is there and in the transport listing;
                // a literal arrow, not &rarr;: Markup._safeHtml() escapes every & and re-allows only nbsp and ndash
                $infobox[] = Lang::transport('route').Lang::main('colon').'[url=?taxipath='.$route['pathId'].']'.$route['from'].' → '.$route['to'].'[/url]';
            }
        }
        // aowow - custom end

        $infobox[] = Lang::gameobject('id') . $this->typeId;

        // aowow - custom: its loot tables, each on its own page
        if ($_ = LootTable::infoboxLine(['gameobject', $this->subject->getField('lootId')]))
            $infobox[] = $_;

        // original name
        if (Lang::getLocale() != Locale::EN)
            $infobox[] = Util::ucFirst(Lang::lang(Locale::EN->value) . Lang::main('colon')) . '[copy button=false]'.$this->subject->getField('name_loc0').'[/copy][/li]';

        // used in mode
        foreach ($this->difficulties as $n => $id)
            if ($id == $this->typeId)
                $infobox[] = Lang::game('mode').Lang::game('modes', $this->mapType, $n);

        // aowow - custom: the AI / script every spawn runs - a spawn's own ScriptName replaces the template's; one that only some run is in
        // their row of the Spawns tab (upstream: the template's with the spawns' own in a toggler, and a StringID line likewise)
        if (User::canSee(U_GROUP_EMPLOYEE))
            if ($_ = $hasSpawns ? ($common['script'] ?? null) : self::scriptLine((string)$this->subject->getField('ScriptOrAI')))
                $infobox[] = $_;

        if ($infobox)
            $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /****************/
        /* Main Content */
        /****************/

        // pageText / book
        if ($this->book = Game::getBook($this->subject->getField('pageTextId')))
            $this->addScript(
                [SC_JS_FILE,  'js/Book.js'],
                [SC_CSS_FILE, 'css/Book.css']
            );

        // get spawns and path
        if ($spawns = $this->subject->getSpawns(SPAWNINFO_FULL, false, false, true, false))
        {
            $this->addDataLoader('zones');
            $this->map = array(
                ['parent' => 'mapper-generic'],             // Mapper
                $spawns,                                    // mapperData
                null,                                       // ShowOnMap
                [Lang::gameobject('foundIn')]               // foundIn
            );
            foreach ($spawns as $areaId => $_)
                $this->map[3][$areaId] = ZoneList::getName($areaId);
        }

        // aowow - custom start: spawns without a drawable point (e.g. an instance with no extracted floor map) - name the zone/instance anyway
        foreach ($this->subject->getSpawns(SPAWNINFO_ZONES) as $areaId)
            if (!isset($spawns[$areaId]) && ($name = ZoneList::getName($areaId)))
                $this->foundInZones[$areaId] = $name;

        if ($this->foundInZones)
            $this->foundInZones = [Lang::gameobject('foundIn')] + $this->foundInZones;
        // aowow - custom end


        // todo (low): consider pooled spawns


        if ($ll = DB::Aowow()->selectRow('SELECT * FROM ::loot_link WHERE `objectId` = %i ORDER BY `priority` DESC LIMIT 1', $this->typeId))
        {
            // group encounter
            if ($ll['encounterId'])
                $this->relBoss = [$ll['npcId'], Lang::profiler('encounterNames', $ll['encounterId'])];
            // difficulty dummy
            else if ($c = DB::Aowow()->selectRow('SELECT `id`, `name_loc0`, `name_loc2`, `name_loc3`, `name_loc4`, `name_loc6`, `name_loc8` FROM ::creature WHERE `difficultyEntry1` = %i OR `difficultyEntry2` = %i OR `difficultyEntry3` = %i', $ll['npcId'], $ll['npcId'], $ll['npcId']))
                $this->relBoss = [$c['id'], Util::localizedString($c, 'name')];
            // base creature
            else if ($c = DB::Aowow()->selectRow('SELECT `id`, `name_loc0`, `name_loc2`, `name_loc3`, `name_loc4`, `name_loc6`, `name_loc8` FROM ::creature WHERE `id` = %i', $ll['npcId']))
                $this->relBoss = [$c['id'], Util::localizedString($c, 'name')];
        }

        // Smart AI
        $sai = null;
        if ($this->subject->getField('ScriptOrAI') == 'SmartGameObjectAI')
        {
            $sai        = new SmartAI(SmartAI::SRC_TYPE_OBJECT, $this->typeId);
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
               'SELECT   g.`guid`,
                         ss.`id`, ss.`link`,
                         ss.`event_type`,  ss.`event_param1`,  ss.`event_param2`,  ss.`event_param3`,  ss.`event_param4`,  ss.`event_param5`, ss.`event_phase_mask`, ss.`event_chance`, ss.`event_flags`,
                         ss.`action_type`, ss.`action_param1`, ss.`action_param2`, ss.`action_param3`, ss.`action_param4`, ss.`action_param5`, ss.`action_param6`,
                         ss.`target_type`, ss.`target_param1`, ss.`target_param2`, ss.`target_param3`, ss.`target_param4`, ss.`target_x`, ss.`target_y`, ss.`target_z`, ss.`target_o`
                FROM     gameobject g
                JOIN     smart_scripts ss ON ss.`entryorguid` = -g.`guid` AND ss.`source_type` = %i
                WHERE    g.`id` = %i
                ORDER BY g.`guid`, ss.`id` ASC',
                SmartAI::SRC_TYPE_OBJECT, $this->typeId
            ) ?: [];

            $buckets = [];                                  // sig (everything but the guid) => guids[]
            foreach ($rows as $r)
            {
                $guid = (int)$r['guid'];
                unset($r['guid']);
                $buckets[serialize($r)][] = $guid;
            }

            $found = [];
            foreach ($buckets as $guids)
            {
                $g   = $guids[0];
                $ttl = count($guids) > 1
                    ? ' [small](for GUIDs: '.implode(', ', $guids).')[/small]'
                    : ' [small](for GUID: '.$g.')[/small]';

                $sai = new SmartAI(SmartAI::SRC_TYPE_OBJECT, -$g, ['uid' => 'sai-'.$g, 'title' => $ttl]);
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
                Log::info('Gameobject has `AIName`: SmartGameObjectAI set in template but no SmartAI defined.');
        }

        // aowow - custom start: gossip menus
        // staff only, as the menu ids and option types this links to are world DB internals (the ?gossip= page is staff gated too)
        if (User::canSee(U_GROUP_STAFF))
        {
            $gossipJSG = [];
            $this->gossip = Gossip::buildMarkupFor(Gossip::getMenusForObject($this->typeId), 'gossip-object-'.$this->typeId, $gossipJSG);
            $this->extendGlobalData($gossipJSG);
        }
        // aowow - custom end

        // aowow - custom start: legacy script engine
        // the eventId an object fires lives in a type dependent `data<n>` column and drives `event_scripts`
        if (User::canSee(U_GROUP_STAFF))
        {
            $lsSources = [];
            foreach (LegacyScript::getEventIdsForObject($this->typeId) as $eventId)
                $lsSources[] = [LegacyScript::SRC_EVENT, $eventId];

            $lsJSG = [];
            $this->legacyScript = LegacyScript::buildMarkupFor($lsSources, 'lscript-object-'.$this->typeId, $lsJSG);
            $this->extendGlobalData($lsJSG);
        }
        // aowow - custom end

        $this->redButtons  = array(
            BUTTON_WOWHEAD => true,
            BUTTON_LINKS   => ['type' => $this->type, 'typeId' => $this->typeId],
            BUTTON_VIEW3D  => /* ['displayId' => $this->subject->getField('displayId'), 'type' => Type::OBJECT, 'typeId' => $this->typeId] */ false // disabled due to missing models+textures
        );


        /**************/
        /* Extra Tabs */
        /**************/

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        // tab: summoned by
        $conditions = array(
            DB::OR,
            [DB::AND, ['effect1Id', SpellList::EFFECTS_MODEL_OBJECT], ['effect1MiscValue', $this->typeId]],
            [DB::AND, ['effect2Id', SpellList::EFFECTS_MODEL_OBJECT], ['effect2MiscValue', $this->typeId]],
            [DB::AND, ['effect3Id', SpellList::EFFECTS_MODEL_OBJECT], ['effect3MiscValue', $this->typeId]]
        );

        // aowow - custom start: legacy scripts respawning one of its spawns; the command points at a spawn guid, not the entry
        $guids    = DB::Aowow()->selectCol('SELECT `guid` FROM ::objects_spawns WHERE `typeId` = %i AND `guid` > 0', $this->typeId) ?: [];
        $lsOwners = LegacyScript::getCommandOwners(LegacyScript::CMD_RESPAWN_GAMEOBJECT, array_map('intVal', $guids));
        if (!empty($lsOwners[Type::SPELL]))
            $conditions[] = ['id', $lsOwners[Type::SPELL]];
        // aowow - custom end

        $summons = new SpellList($conditions);
        if (!$summons->error)
        {
            $this->extendGlobalData($summons->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $summons->getListviewData(),
                'id'   => 'summoned-by',
                'name' => '$LANG.tab_summonedby'
            ), SpellList::$brickFile));
        }

        // aowow - custom start: tab: summoned by [Object] / [NPC]
        if (!empty($lsOwners[Type::OBJECT]) && !($sbGO = new GameObjectList(array(['id', $lsOwners[Type::OBJECT]])))->error)
        {
            $this->extendGlobalData($sbGO->getJSGlobals());

            $this->addDataLoader('zones');
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $sbGO->getListviewData(),
                'id'   => 'summoned-by-object',
                'name' => '$LANG.tab_summonedby'
            ), GameObjectList::$brickFile));
        }

        if (!empty($lsOwners[Type::NPC]) && !($sbNPC = new CreatureList(array(['id', $lsOwners[Type::NPC]])))->error)
        {
            $this->extendGlobalData($sbNPC->getJSGlobals());

            $this->addDataLoader('zones');
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $sbNPC->getListviewData(),
                'id'   => 'summoned-by-npc',
                'name' => '$LANG.tab_summonedby'
            ), CreatureList::$brickFile));
        }

        $tpJSG = [];
        if (!empty($lsOwners[LegacyScript::OWNER_TAXIPATH]) && ($tab = TaxiPath::getListview($lsOwners[LegacyScript::OWNER_TAXIPATH], '$LANG.tab_summonedby', 'summoned-by-taxipath', $tpJSG)))
        {
            $this->extendGlobalData($tpJSG);
            $this->lvTabs->addListviewTab($tab);
        }
        // aowow - custom end

        // tab: related spells
        // aowow - custom: also the spells its SmartAI casts, with a source column as on the npc abilities tab (upstream: template spells only)
        $tplSpells   = array_filter($this->subject->getField('spells') ?: []);
        $smartSpells = SmartAI::getSpellCastsForOwner($this->typeId, SmartAI::SRC_TYPE_OBJECT) ?: [];
        if ($_ = array_unique(array_merge(array_values($tplSpells), $smartSpells)))
        {
            $relSpells = new SpellList(array(['id', $_]));
            if (!$relSpells->error)
            {
                $this->extendGlobalData($relSpells->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));
                $data = $relSpells->getListviewData();

                foreach ($data as $relId => $d)
                {
                    $src = [];
                    if (in_array($relId, $tplSpells))
                    {
                        $data[$relId]['trigger'] = array_search($relId, $tplSpells);
                        $src[] = Lang::gameobject('srcTemplate');
                    }
                    if (in_array($relId, $smartSpells))
                        $src[] = Lang::npc('srcSmartai');

                    $data[$relId]['source'] = implode(', ', $src);
                }

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'       => $data,
                    'id'         => 'spells',
                    'name'       => '$LANG.tab_spells',
                    'hiddenCols' => ['skill'],
                    'extraCols'  => array(
                        "\$Listview.funcBox.createSimpleCol('trigger', 'Condition', '10%', 'trigger')",
                        "\$Listview.funcBox.createSimpleCol('source', '".Lang::gameobject('srcColumn')."', '15%', 'source')"
                    )
                ), SpellList::$brickFile));
            }
        }

        // tab: criteria of
        $acvs = new AchievementList(array(['ac.type', [ACHIEVEMENT_CRITERIA_TYPE_USE_GAMEOBJECT, ACHIEVEMENT_CRITERIA_TYPE_FISH_IN_GAMEOBJECT]], ['ac.value1', $this->typeId]));
        if (!$acvs->error)
        {
            $this->extendGlobalData($acvs->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $acvs->getListviewData(),
                'id'   => 'criteria-of',
                'name' => '$LANG.tab_criteriaof'
            ), AchievementList::$brickFile));
        }

        // tab: starts quest
        // tab: ends quest
        $startEnd = new QuestList(array(['qse.type', Type::OBJECT], ['qse.typeId', $this->typeId]));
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

        // tab: objective of quest (a gameobject objective is stored negated)
        $objectiveOf = new QuestList(array(
            DB::OR,
            [DB::AND, ['reqNpcOrGo1', -$this->typeId], ['reqNpcOrGoCount1', 0, '>']],
            [DB::AND, ['reqNpcOrGo2', -$this->typeId], ['reqNpcOrGoCount2', 0, '>']],
            [DB::AND, ['reqNpcOrGo3', -$this->typeId], ['reqNpcOrGoCount3', 0, '>']],
            [DB::AND, ['reqNpcOrGo4', -$this->typeId], ['reqNpcOrGoCount4', 0, '>']]
        ));
        if (!$objectiveOf->error)
        {
            $this->extendGlobalData($objectiveOf->getJSGlobals());

            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $objectiveOf->getListviewData(),
                'name' => '$LANG.tab_objectiveof',
                'id'   => 'objective-of'
            ), QuestList::$brickFile));
        }

        // tab: related quests
        if ($_ = $this->subject->getField('reqQuest'))
        {
            $relQuest = new QuestList(array(['id', $_]));
            if (!$relQuest->error)
            {
                $this->extendGlobalData($relQuest->getJSGlobals());

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $relQuest->getListviewData(),
                    'name' => '$LANG.tab_quests',
                    'id'   => 'quests'
                ), QuestList::$brickFile));
            }
        }

        // tab: contains
        if ($_ = $this->subject->getField('lootId'))
        {
            // check if loot_link entry exists (only difficulty: 1)
            if ($npcId = DB::Aowow()->selectCell('SELECT `npcId` FROM ::loot_link WHERE `objectId` = %i AND `difficulty` = 1', $this->typeId))
            {
                // get id set of npc
                $lootEntries = DB::Aowow()->selectCol(
                   'SELECT    ll.`difficulty` AS ARRAY_KEY, o.`lootId`
                    FROM      ::creature c
                    LEFT JOIN ::loot_link ll ON ll.`npcId` IN (c.`id`, c.`difficultyEntry1`, c.`difficultyEntry2`, c.`difficultyEntry3`)
                    LEFT JOIN ::objects o    ON o.`id` = ll.`objectId`
                    WHERE     c.`id` = %i
                    ORDER BY  ll.`difficulty` ASC',
                    $npcId
                );

                if ($this->mapType == 2 || count($lootEntries) > 2) // always raid
                    $lootEntries = array_combine(array_map(fn($x) => 1 << (2 + $x), array_keys($lootEntries)), array_values($lootEntries));
                else if ($this->mapType == 1 || count($lootEntries) == 2) // dungeon or raid, assume dungeon
                    $lootEntries = array_combine(array_map(fn($x) => 1 << (2 - $x), array_keys($lootEntries)), array_values($lootEntries));
            }
            else
                $lootEntries = [4 => $_];

            $goLoot = new LootByContainer(Loot::GAMEOBJECT, ...$lootEntries);
            if ($goLoot->formatListview($lootEntries))
            {
                $extraCols  = $goLoot->extraCols;
                array_push($extraCols, '$Listview.extraCols.count', '$Listview.extraCols.percent');
                if (count($lootEntries) > 1)
                    $extraCols[] = '$Listview.extraCols.mode';

                $hiddenCols = ['source', 'side', 'slot', 'reqlevel', 'count'];

                $this->extendGlobalData($goLoot->jsGlobals);
                $lootResult = $goLoot->getResult();

                foreach ($hiddenCols as $k => $str)
                {
                    if ($k == 1 && array_filter(array_column($lootResult, $str), fn ($x) => $x != SIDE_BOTH))
                        unset($hiddenCols[$k]);
                    else if ($k != 1 && !array_filter(array_column($lootResult, $str)))
                        unset($hiddenCols[$k]);
                }

                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'            => $lootResult,
                    'id'              => 'contains',
                    'name'            => '$LANG.tab_contains',
                    'sort'            => ['-percent', 'name'],
                    'extraCols'       => array_unique($extraCols),
                    'hiddenCols'      => $hiddenCols ?: null,
                    '_totalCount'     => 10000,
                    'computeDataFunc' => '$Listview.funcBox.initLootTable',
                    'onAfterCreate'   => '$Listview.funcBox.addModeIndicator',
                ), ItemList::$brickFile));
            }
        }

        // tab: Spell Focus for
        if ($sfId = $this->subject->getField('spellFocusId'))
        {
            $focusSpells = new SpellList(array(Listview::DEFAULT_SIZE, ['spellFocusObject', $sfId]), ['calcTotal' => true]);
            if (!$focusSpells->error)
            {
                $tabData = array(
                    'data' => $focusSpells->getListviewData(),
                    'name' => Lang::gameobject('focus'),
                    'id'   => 'focus-for'
                );

                $this->extendGlobalData($focusSpells->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));

                // create note if search limit was exceeded
                if ($focusSpells->getMatches() > Listview::DEFAULT_SIZE)
                {
                    $tabData['note'] = sprintf(Util::$tryNarrowingString, 'LANG.lvnote_spellsfound', $focusSpells->getMatches(), Listview::DEFAULT_SIZE);
                    $tabData['_truncated'] = 1;
                }

                $this->lvTabs->addListviewTab(new Listview($tabData, SpellList::$brickFile));
            }
        }

        // tab: trap for X
        $trigger = new GameObjectList(array(['linkedTrap', $this->typeId]));
        if (!$trigger->error)
        {
            $this->extendGlobalData($trigger->getJSGlobals());

            $this->addDataLoader('zones');
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $trigger->getListviewData(),
                'name' => Lang::gameobject('triggeredBy'),
                'id'   => 'triggerd-by',
                'note' => sprintf(Util::$filterResultString, '?objects=6')
            ), GameObjectList::$brickFile));
        }

        // tab: see also
        if ($this->difficulties)
        {
            $conditions = array(
                DB::AND,
                ['id', $this->difficulties],
                ['id', $this->typeId, '!']
            );

            $saObjects = new GameObjectList($conditions);
            if (!$saObjects->error)
            {
                $data = $saObjects->getListviewData();
                if ($this->difficulties)
                {
                    $saE = ['$Listview.extraCols.mode'];

                    foreach ($data as $id => &$d)
                    {
                        if (($modeBit = array_search($id, $this->difficulties)) !== false)
                        {
                            if ($this->mapType)
                                $d['modes'] = ['mode' => 1 << ($modeBit + 3)];
                            else
                                $d['modes'] = ['mode' => 2 - $modeBit];
                        }
                        else
                            $d['modes'] = ['mode' => 0];
                    }
                }

                $tabData = array(
                    'data'        => $data,
                    'id'          => 'see-also',
                    'name'        => '$LANG.tab_seealso',
                    'visibleCols' => ['level'],
                );

                if (isset($saE))
                    $tabData['extraCols'] = $saE;

                $this->lvTabs->addListviewTab(new Listview($tabData, GameObjectList::$brickFile));
            }
        }

        // tab: Same model as
        // aowow - custom: match the model file, not only the displayId (upstream: ['displayId', ...] only)
        if ($modelId = $this->subject->getField('modelId'))
            $sameModel = new GameObjectList(array(['modelId', $modelId], ['id', $this->typeId, '!']));
        else
            $sameModel = new GameObjectList(array(['displayId', $this->subject->getField('displayId')], ['id', $this->typeId, '!']));
        if (!$sameModel->error)
        {
            $this->extendGlobalData($sameModel->getJSGlobals());

            $this->addDataLoader('zones');
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $sameModel->getListviewData(),
                'name' => '$LANG.tab_samemodelas',
                'id'   => 'same-model-as'
            ), GameObjectList::$brickFile));
        }

        // aowow - custom start: spawn pools
        // a pooled spawn is not respawned in place: the pool keeps a fixed number of its spawn points live and
        // brings back a random one of them, so the map alone overstates how many of these are up at once
        if ($pools = Pool::getForEntry(Type::OBJECT, $this->typeId))
        {
            $this->addDataLoader('zones');
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $pools,
                'name' => Lang::pool('pools'),
                'id'   => 'spawn-pools',
                'sort' => ['-mine', 'name']
            ), 'spawnpool', 'spawnpool'));

            // what this entry competes with for the same slots
            foreach (Pool::getMembers(array_keys($pools), Type::OBJECT, $this->typeId) as $mType => $mIds)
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

        // tab: npc-passengers
        [$tMap, , , , ] = $this->subject->getField('transport');
        if ($_typeCat == OBJECT_MO_TRANSPORT && $tMap && $_ = DB::Aowow()->selectCol('SELECT DISTINCT `typeId` FROM ::creature_spawns WHERE `mapId` = %i', $tMap))
        {
            if (!($passengers = new CreatureList(array(['id', $_])))->error)
            {
                $this->extendGlobalData($passengers->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $passengers->getListviewData(),
                    'name' => Lang::gameobject('passengers'),
                    'id'   => 'npc-passengers'
                ), CreatureList::$brickFile));
            }
        }

        // tab: object-passengers
        if ($_typeCat == OBJECT_MO_TRANSPORT && $tMap && $_ = DB::Aowow()->selectCol('SELECT DISTINCT `typeId` FROM ::objects_spawns WHERE `mapId` = %i', $tMap))
        {
            if (!($passengers = new GameObjectList(array(['id', $_])))->error)
            {
                $this->extendGlobalData($passengers->getJSGlobals());

                $this->addDataLoader('zones');
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $passengers->getListviewData(),
                    'name' => Lang::gameobject('passengers'),
                    'id'   => 'object-passengers'
                ), GameObjectList::$brickFile));
            }
        }

        // tab: condition-for
        $cnd = new Conditions();
        $cnd->getByCondition(Type::OBJECT, $this->typeId)
            ->getByStringId(...$this->stringIds())          // aowow - custom
            ->prepare();
        if ($tab = $cnd->toListviewTab('condition-for', '$LANG.tab_condition_for'))
        {
            $this->extendGlobalData($cnd->getJSGlobals());
            $this->lvTabs->addDataTab(...$tab);
        }

        parent::generate();
    }

    // aowow - custom start: tab: spawns
    /**
     * what only an object spawn has, for SpawnTab - its state, rotation and addon
     *
     * `shared` is what the infobox states for the entry: the faction, reaction, flags and script a spawn ends up with -
     * GameObject::GetGameObjectOverride(): a `gameobject_overrides` row replaces both the template's faction and flags,
     * zeroes included; a spawn's own ScriptName replaces the template's script
     */
    private function spawnFacts() : \Closure
    {
        return function (array $rows, array $guids) : array
        {
            $has      = fn(string $t) : bool => (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $t);
            $addons   = $has('gameobject_addon')     ? (DB::World()->selectAssoc('SELECT `guid` AS ARRAY_KEY, ga.* FROM gameobject_addon ga WHERE `guid` IN %in', $guids) ?: []) : [];
            $overr    = $has('gameobject_overrides') ? (DB::World()->selectAssoc('SELECT `spawnId` AS ARRAY_KEY, `faction`, `flags` FROM gameobject_overrides WHERE `spawnId` IN %in', $guids) ?: []) : [];
            $tplFlags = $has('gameobject_template_addon') ? (int)DB::World()->selectCell('SELECT `flags` FROM gameobject_template_addon WHERE `entry` = %i', $this->typeId) : 0;
            $tplFact  = (int)$this->subject->getField('faction');
            $tplAI    = (string)$this->subject->getField('ScriptOrAI');
            $isStaff  = User::canSee(U_GROUP_EMPLOYEE);
            $quat     = fn(array $q) : string => '[small]'.implode(', ', array_map(fn($x) => Lang::nf((float)$x, 4), $q)).'[/small]';
            $out      = [];

            foreach ($rows as $r)
            {
                $guid   = (int)$r['guid'];
                $d      = [];
                $shared = [];

                // GOState: 0 active (a door open), 1 ready (closed), 2 destroyed
                $state = Lang::exist('spawns', 'goStates', (string)(int)$r['state']) ?? ('#'.(int)$r['state']);
                if (($anim = (int)$r['animprogress']) && $anim != 100)
                    $state .= ' ('.Lang::spawns('animProgress', [$anim]).')';

                // the quaternion only says more than `orientation` when the object is tilted
                if ((float)$r['rotation0'] || (float)$r['rotation1'])
                    $d[] = Lang::spawns('rotation').Lang::main('colon').$quat([$r['rotation0'], $r['rotation1'], $r['rotation2'], $r['rotation3']]);

                if ($a = $addons[$guid] ?? null)
                {
                    $lc = array_change_key_case($a, CASE_LOWER);
                    $pr = [$lc['parent_rotation0'] ?? 0, $lc['parent_rotation1'] ?? 0, $lc['parent_rotation2'] ?? 0, $lc['parent_rotation3'] ?? 1];
                    if ((float)$pr[0] || (float)$pr[1] || (float)$pr[2] || (float)$pr[3] != 1.0)
                        $d[] = Lang::spawns('parentRotation').Lang::main('colon').$quat($pr);

                    if ($iv = (int)($lc['invisibilityvalue'] ?? 0))
                        $d[] = Lang::spawns('invisibility').Lang::main('colon').(Lang::exist('spell', 'invisibilityType', (string)(int)($lc['invisibilitytype'] ?? 0)) ?? '#'.(int)($lc['invisibilitytype'] ?? 0)).' ('.$iv.')';
                }

                $o = $overr[$guid] ?? null;
                [$shared['faction'], $shared['react']] = self::factionLines($this, $o ? (int)$o['faction'] : $tplFact);
                $shared['flags'] = self::flagsLine($o ? (int)$o['flags'] : $tplFlags);

                if ($isStaff)
                    $shared['script'] = self::scriptLine(trim((string)($r['scriptname'] ?? '')) ?: $tplAI);

                $out[$guid] = ['state' => $state, 'details' => $d, 'shared' => array_filter($shared)];
            }

            return $out;
        };
    }

    /** [faction line, reaction line] of a faction template, as the infobox words them */
    private static function factionLines(self $resp, int $factionTemplate) : array
    {
        $ft = DB::Aowow()->selectRow('SELECT `factionId`, `A`, `H` FROM ::factiontemplate WHERE `id` = %i', $factionTemplate) ?: ['factionId' => 0, 'A' => 0, 'H' => 0];

        $faction = null;
        if ($_ = (int)$ft['factionId'])
        {
            $resp->extendGlobalIds(Type::FACTION, $_);
            $faction = Util::ucFirst(Lang::game('faction')).Lang::main('colon').'[faction='.$_.']';
        }

        $color = fn (int $r) : string => match($r)
        {
             1      => 'q2',                                // q2  green
            -1      => 'q10',                               // q10 red
            default => 'q'                                  // q   yellow
        };

        return [$faction, Lang::npc('react', ['[color='.$color((int)$ft['A']).']A[/color] [color='.$color((int)$ft['H']).']H[/color]'])];
    }

    /** the gameobject flags line of the infobox */
    private static function flagsLine(int $mask) : ?string
    {
        $flags = [];
        foreach (Lang::gameobject('goFlags') as $bit => $str)
            if ($mask & $bit)
                $flags[] = $str;
        if ($mask & 0x20)                                   // GO_FLAG_NODESPAWN
            $flags[] = Lang::gameobject('noDespawn');

        return $flags ? Lang::gameobject('flags').Lang::main('colon').implode(', ', $flags) : null;
    }

    /** the AI or script line of the infobox, as upstream words it */
    private static function scriptLine(string $name) : ?string
    {
        return $name !== '' ? ($name == 'SmartGameObjectAI' ? 'AI' : 'Script').Lang::main('colon').$name : null;
    }
    // aowow - custom end

    // aowow - custom start
    /** the StringIds of the template and of every spawn - CONDITION_STRING_ID matches either */
    private function stringIds() : array
    {
        $ids = DB::Aowow()->selectCol('SELECT DISTINCT `StringId` FROM ::objects_spawns WHERE `typeId` = %i AND `StringId` IS NOT NULL', $this->typeId) ?: [];
        if ($_ = $this->subject->getField('StringId'))
            $ids[] = $_;

        return array_map('strval', $ids);
    }
    // aowow - custom end

    protected function generateMetadata(bool $useArticle = true) : void
    {
        $title = UIText::unescapeUISequences($this->subject->getField('name', true), Lang::FMT_RAW);

        $this->metaTags[] = ['property' => 'og:title', 'content' => $title];
        $this->metaTags[] = ['property' => 'og:type',  'content' => 'article'];

        $keywords = [$title, Util::ucFirst(Lang::game('object'))];

        $desc = '';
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

                $desc = Lang::meta('objFoundIn', [$title, Lang::concat($zones)]);
            }
        }

        if (!$desc)
        {
            $desc  = Lang::meta('description', 'genPage', $keywords);
            $desc .= ' '.Lang::gameobject('unkPosition');
        }

        if ($this->metaReqSkill)
            $desc .= ' '.$this->metaReqSkill.'.';

        if ($_ = $this->subject->getField('typeCat'))
        {
            if ($_ = Lang::gameobject('cat', $_))
            {
                $keywords[] = $_;
                $desc .= ' '.Lang::meta('inCategory', [$_]);
            }
        }

        array_unshift($this->metaTags, ['name' => 'keywords', 'content' => [...$keywords, ...Lang::meta('tags', 'generic')]]);

        $this->buildBasicMetadata($desc);

        $this->buildLdJson();
    }

    // aowow - custom start
    /** read as GameObjectTemplate's union and its helpers (IsDespawnAtAction(), GetAutoCloseTime(), GetCooldown()) do */
    // aowow - custom
    /**
     * the stop frames TransportMgr::GeneratePath() builds from the TaxiPathNode.dbc path of a GAMEOBJECT_TYPE_MO_TRANSPORT:
     * a node flagged exactly 2 is a stop, waited at for its Delay in seconds; a node that teleports (flag 1 or a map change
     * to the next node) ends a segment, and the node right after it is skipped
     *
     * @return string[] one markup line per stop, in path order
     */
    private function transportStops(int $pathId) : array
    {
        if ($pathId <= 0 || !DB::Aowow()->selectCell('SHOW TABLES LIKE %s', 'dbc_taxipathnode'))
            return [];

        $nodes = array_values(DB::Aowow()->selectAssoc('SELECT `mapId`, `posX`, `posY`, `flags`, `delay` FROM dbc_taxipathnode WHERE `pathId` = %i ORDER BY `nodeIdx` ASC', $pathId) ?: []);

        $out       = [];
        $mapChange = false;
        foreach ($nodes as $i => $n)
        {
            if ($mapChange)
            {
                $mapChange = false;
                continue;
            }

            if ($i != count($nodes) - 1 && ($n['flags'] & 1 || $n['mapId'] != $nodes[$i + 1]['mapId']))
            {
                $mapChange = true;
                continue;
            }

            if ($n['flags'] != 2)
                continue;

            $where = '';
            if ($pos = WorldPosition::toZonePos((int)$n['mapId'], (float)$n['posX'], (float)$n['posY']))
            {
                $this->extendGlobalIds(Type::ZONE, $pos[0]['areaId']);
                $where = '[zone='.$pos[0]['areaId'].']';
            }

            $wait  = $n['delay'] ? DateTime::formatTimeElapsed($n['delay'] * 1000) : '0';
            $out[] = Lang::gameobject('transportStop', [$where ?: Lang::nf((float)$n['posX'], 1).', '.Lang::nf((float)$n['posY'], 1), $wait]);
        }

        return $out;
    }

    private function getTemplateDetails(bool $withFlags = true) : array
    {
        $r = DB::World()->selectRow(
           'SELECT    go.*,
                      IFNULL(goa.`flags`, 0) AS "flags", IFNULL(goa.`mingold`, 0) AS "mingold", IFNULL(goa.`maxgold`, 0) AS "maxgold",
                      IFNULL(goa.`artkit0`, 0) AS "artkit0", IFNULL(goa.`artkit1`, 0) AS "artkit1", IFNULL(goa.`artkit2`, 0) AS "artkit2", IFNULL(goa.`artkit3`, 0) AS "artkit3"
            FROM      gameobject_template go
            LEFT JOIN gameobject_template_addon goa ON goa.`entry` = go.`entry`
            WHERE     go.`entry` = %i', $this->typeId
        );
        if (!$r)
            return [];

        $out = [];

        // the template's flags; a spawn's override replaces them, so with spawns the page states the ones every spawn has
        if ($withFlags && ($_ = self::flagsLine((int)$r['flags'])))
            $out[] = $_;

        if ($_ = intVal(($r['mingold'] + $r['maxgold']) / 2))
            $out[] = Lang::npc('worth', ['[tooltip=tooltip_avgmoneydropped][money='.$_.'][/tooltip]']);

        // auto close times are in ms, cooldowns in s
        $autoClose = $cooldown = 0;
        switch ($r['type'])
        {
            case GO_TYPE_DOOR:
            case GO_TYPE_BUTTON:
                if ($r['data0'])
                    $out[] = Lang::gameobject('startsOpen');
                $autoClose = $r['data2'];
                break;
            case GO_TYPE_CHEST:
                if ($r['data3'])
                    $out[] = Lang::gameobject('despawnOnUse');
                break;
            case GO_TYPE_TRAP:
                if ($_ = Lang::exist('gameobject', 'trapTypes', (string)$r['data4']))
                    $out[] = $_;
                // GameObject::Update(): no diameter is a 3 yd battleground trap if its cooldown is 3, else never triggers by proximity
                if ($r['data2'])
                    $out[] = Lang::gameobject('trapRadius', [Lang::nf($r['data2'] / 2, 1)]);
                else if ($r['data5'] == 3)
                    $out[] = Lang::gameobject('trapRadius', [Lang::nf(3)]);
                // ...and falls back to 4s without one
                $cooldown  = $r['data5'] ?: 4;
                $autoClose = $r['data6'];
                if ($r['data9'])
                    $out[] = Lang::gameobject('stealthed');
                if ($r['data11'])
                    $out[] = Lang::gameobject('invisible');
                break;
            case GO_TYPE_GOOBER:
                if ($r['data5'])
                    $out[] = Lang::gameobject('despawnOnUse');
                $autoClose = $r['data3'];
                $cooldown  = $r['data6'];
                break;
        }

        if ($cooldown > 0)
            $out[] = Lang::gameobject('cooldown', [DateTime::formatTimeElapsed($cooldown * 1000)]);
        if ($autoClose > 0)
            $out[] = Lang::gameobject('autoClose', [DateTime::formatTimeElapsedFloat($autoClose)]);

        $t = (int)$r['type'];
        $d = fn(int $n) : int => (int)$r['data'.$n];

        switch ($t)
        {
            case GO_TYPE_CHEST:
                // Player::SendLoot() / GameObject::GetLootRecipient(): loot goes round robin, master looter, ...
                if ($d(15))
                    $out[] = Lang::gameobject('groupLoot');
                break;
            case GO_TYPE_TRAP:
                // GameObject::GetLevelForTarget()
                if ($d(1))
                    $out[] = Lang::gameobject('trapLevel', [$d(1)]);
                // GameObject::Update(): the first check is delayed by startDelay seconds
                if ($d(7))
                    $out[] = Lang::gameobject('startDelay', [DateTime::formatTimeElapsed($d(7) * 1000)]);
                break;
            case GO_TYPE_CHAIR:
                // GameObject::Use(): one seat per slot, sat on at UNIT_STAND_STATE_SIT_LOW_CHAIR + height
                if ($d(0))
                    $out[] = Lang::gameobject('chairSeats', [$d(0)]);
                if ($_ = Lang::unit('bytes1', 0, UNIT_STAND_STATE_SIT_LOW_CHAIR + $d(1)))
                    $out[] = Lang::npcExtra('standState').Lang::main('colon').$_;
                break;
            case GO_TYPE_BARBER_CHAIR:
                if ($_ = Lang::unit('bytes1', 0, UNIT_STAND_STATE_SIT_LOW_CHAIR + $d(0)))
                    $out[] = Lang::npcExtra('standState').Lang::main('colon').$_;
                break;
            case GO_TYPE_SPELL_FOCUS:
                // Trinity::GameObjectFocusCheck
                if ($d(1))
                    $out[] = Lang::gameobject('focusRadius', [$d(1)]);
                break;
            case GO_TYPE_CAMERA:
                if ($d(1))
                    $out[] = Lang::gameobject('cinematic', [$d(1)]);
                break;
            case GO_TYPE_MO_TRANSPORT:
                // TransportMgr::GeneratePath()
                if ($d(1))
                    $out[] = Lang::gameobject('transportSpeed', [$d(1), $d(2)]);
                if ($d(8))
                    $out[] = Lang::gameobject('canBeStopped');
                // aowow - custom: where it waits, and for how long
                if ($_ = $this->transportStops($d(0)))
                    $out[] = Lang::gameobject('transportStops').Lang::main('colon').'[ul][li]'.implode('[/li][li]', $_).'[/li][/ul]';
                break;
            case GO_TYPE_TRANSPORT:
                // aowow - custom: GameObject::GetTransportPeriod() - TransportMgr keeps the entry's last TransportAnimation.dbc TimeIndex
                if ($_ = (int)DB::Aowow()->selectCell('SELECT MAX(`timeIndex`) FROM ::transportanimation WHERE `transportId` = %i', $this->typeId))
                    $out[] = Lang::gameobject('transportPeriod', [DateTime::formatTimeElapsedFloat($_)]);
                break;
            case GO_TYPE_RITUAL:
                // GameObject::Use(): the spell goes off once this many players have clicked it
                if ($d(0))
                    $out[] = Lang::gameobject('ritualCasters', [$d(0)]);
                if ($d(6))
                    $out[] = Lang::gameobject('ritualGrouped');
                break;
            case GO_TYPE_SPELLCASTER:
                if ($d(2))
                    $out[] = Lang::gameobject('partyOnly');
                break;
            case GO_TYPE_FISHINGHOLE:
                // Trinity::NearestGameObjectFishingHole
                if ($d(0))
                    $out[] = Lang::gameobject('fishingRadius', [$d(0)]);
                break;
            case GO_TYPE_DESTRUCTIBLE_BUILDING:
                // GameObject::Create() / ModifyHealth(): damaged once health drops to damagedNumHits
                if ($d(0) + $d(5))
                    $out[] = Lang::gameobject('buildingHp', [$d(0) + $d(5), $d(5)]);
                break;
        }

        // GameObjectTemplate::GetCharges(): despawns after this many uses
        if (in_array($t, [GO_TYPE_GUARDPOST, GO_TYPE_SPELLCASTER]) && $d(1))
            $out[] = Lang::gameobject('charges', [$d(1)]);

        // GameObjectTemplate::GetServerOnly(): GameObject::IsNeverVisible() hides it from every client
        $serverOnly = [GO_TYPE_GENERIC => 2, GO_TYPE_TRAP => 8, GO_TYPE_SPELL_FOCUS => 3, GO_TYPE_AURA_GENERATOR => 6];
        if (isset($serverOnly[$t]) && $d($serverOnly[$t]))
            $out[] = Lang::gameobject('serverOnly');

        // GameObjectTemplate::IsUsableMounted()
        $mounted = [GO_TYPE_QUESTGIVER => 8, GO_TYPE_TEXT => 3, GO_TYPE_GOOBER => 17, GO_TYPE_SPELLCASTER => 3];
        if ($t == GO_TYPE_MAILBOX || (isset($mounted[$t]) && $d($mounted[$t])))
            $out[] = Lang::gameobject('usableMounted');

        // GameObject::ActivateToQuest(): a chest, goober or generic object sparkles for a player who has the quest in its template
        // in progress, or still needs the object for a quest objective (Player::HasQuestForGO())
        $tplQuest = [GO_TYPE_CHEST => 8, GO_TYPE_GOOBER => 1, GO_TYPE_GENERIC => 5];
        if (isset($tplQuest[$t]))
        {
            $tplQuestId = max(0, $d($tplQuest[$t]));
            $conditions = array(
                DB::OR,
                ['id', $tplQuestId],
                [DB::AND, ['reqNpcOrGo1', -$this->typeId], ['reqNpcOrGoCount1', 0, '>']],
                [DB::AND, ['reqNpcOrGo2', -$this->typeId], ['reqNpcOrGoCount2', 0, '>']],
                [DB::AND, ['reqNpcOrGo3', -$this->typeId], ['reqNpcOrGoCount3', 0, '>']],
                [DB::AND, ['reqNpcOrGo4', -$this->typeId], ['reqNpcOrGoCount4', 0, '>']]
            );

            // ...and a chest whose loot has a quest drop (ObjectMgr::LoadGameObjectForQuests()) also sparkles for a player
            // with a quest in progress that still needs any item of it (LootTemplate::HasQuestDropForPlayer(),
            // Player::HasQuestForItem())
            if ($t == GO_TYPE_CHEST && $d(1))
            {
                $loot = new LootByContainer(Loot::GAMEOBJECT, $d(1));
                if ($loot->hasQuestDrop() && ($items = array_values(array_unique($loot->getItems()))))
                {
                    for ($i = 1; $i < 7; $i++)
                        $conditions[] = ['reqItemId'.$i, $items];
                    for ($i = 1; $i < 5; $i++)
                        $conditions[] = ['reqSourceItemId'.$i, $items];
                }
            }

            $quests = new QuestList($conditions);
            if ($questIds = $quests->error ? [] : $quests->getFoundIDs())
            {
                $this->extendGlobalIds(Type::QUEST, ...$questIds);

                // GameObject::Use(): a goober with its quest not in progress only shows its page or gossip and starts its event;
                // it does not activate, cast its spell or give credit
                if ($t == GO_TYPE_GOOBER && in_array($tplQuestId, $questIds))
                    $out[] = Lang::gameobject('questOnly', ['[quest='.$tplQuestId.']']);

                $out[] = Lang::gameobject('questSparkle', [Lang::concat(array_map(fn($x) => '[quest='.$x.']', $questIds), Lang::CONCAT_OR)]);
            }
        }

        // GameObjectTemplate::CannotBeUsedUnderImmunity(); every chest is, which is not worth a line on each of them
        $noImmune = [GO_TYPE_DOOR => 3, GO_TYPE_BUTTON => 4, GO_TYPE_QUESTGIVER => 5, GO_TYPE_GOOBER => 11, GO_TYPE_FLAGSTAND => 5, GO_TYPE_FLAGDROP => 3];
        if (isset($noImmune[$t]) && $d($noImmune[$t]))
            $out[] = Lang::gameobject('noImmune');

        // GameObjectTemplate::IsIgnoringLOSChecks(): the spells it casts skip the line of sight check unless losOK is set
        $losOK = [GO_TYPE_BUTTON => 8, GO_TYPE_QUESTGIVER => 7, GO_TYPE_CHEST => 10, GO_TYPE_GOOBER => 16, GO_TYPE_FLAGSTAND => 7];
        if (isset($losOK[$t]) && $d($losOK[$t]))
            $out[] = Lang::gameobject('needsLos');

        if ($r['size'] > 0 && $r['size'] != 1)
            $out[] = Lang::npcExtra('scale', [Lang::nf($r['size'], 2)]);

        // the cast bar text while using it, and the cursor the client shows over it
        if ($r['castBarCaption'])
            $out[] = Lang::gameobject('castBar').Lang::main('colon').Util::htmlEscape($r['castBarCaption']);
        if ($r['IconName'])
            $out[] = Lang::npcExtra('cursor').Lang::main('colon').Util::htmlEscape($r['IconName']);

        // GameObject::ActivateObject(): the GameObjectArtKit.dbc ids a spell's "Use ArtKit <n>" action switches it to
        $kits = [];
        for ($i = 0; $i < 4; $i++)
            if ($r['artkit'.$i])
                $kits[] = Lang::gameobject('artKit', [$i, $r['artkit'.$i]]);
        if ($kits)
            $out[] = Lang::gameobject('artKits').Lang::main('colon').implode(', ', $kits);

        // GameObject::Create(): IsInfiniteGameObject() / IsLargeGameObject() override the map's visibility range
        if ($vis = GameObjectList::getVisibilityType($r))
            $out[] = Lang::npcExtra('visibility').Lang::main('colon').sprintf(Lang::npcExtra('visibilityTypes')[$vis], GameObjectList::VISIBILITY_YARDS[$vis]);

        return $out;
    }
    // aowow - custom end
}

?>
