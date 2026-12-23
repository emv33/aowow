<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * Browser over the world DB `conditions` table.
 *
 * Until now conditions were only reachable from the page of the entity they gate - there was no
 * way to ask the inverse question ("what is gated on this spell / item / quest?"), and no way to
 * see which source types carry conditions at all. This enumerates the distinct sources; rendering
 * the conditions of one source stays with Conditions::getBySource() on that entity's own page.
 */
class ConditionsBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'conditions';
    protected  string $pageName          = 'conditions';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 105];

    protected  array  $scripts           = [[SC_JS_FILE, 'js/filters.js']];   // fi_toggle(), used to (un)collapse the search form

    protected  array  $expectedGET       = array(
        'filter' => ['filter' => FILTER_CALLBACK,     'options' => [self::class, 'sanitizeFilter']],
        // the search form used to be plain GET parameters; kept so existing links keep working
        'src'    => ['filter' => FILTER_VALIDATE_INT, 'flags' => FILTER_REQUIRE_SCALAR],
        'cnd'    => ['filter' => FILTER_VALIDATE_INT, 'flags' => FILTER_REQUIRE_SCALAR],
        'val'    => ['filter' => FILTER_VALIDATE_INT, 'flags' => FILTER_REQUIRE_SCALAR],
        'ent'    => ['filter' => FILTER_VALIDATE_INT, 'flags' => FILTER_REQUIRE_SCALAR]
    );


    private const int SRC_OTHER = PHP_INT_MIN;

    // the listview id doubles as the tab's #anchor; named after the label rather than the source id
    private const array TAB_IDS = array(
        Conditions::SRC_CREATURE_LOOT_TEMPLATE      => 'creature-loot',
        Conditions::SRC_DISENCHANT_LOOT_TEMPLATE    => 'disenchant-loot',
        Conditions::SRC_FISHING_LOOT_TEMPLATE       => 'fishing-loot',
        Conditions::SRC_GAMEOBJECT_LOOT_TEMPLATE    => 'object-loot',
        Conditions::SRC_ITEM_LOOT_TEMPLATE          => 'item-loot',
        Conditions::SRC_MAIL_LOOT_TEMPLATE          => 'mail-loot',
        Conditions::SRC_MILLING_LOOT_TEMPLATE       => 'milling-loot',
        Conditions::SRC_PICKPOCKETING_LOOT_TEMPLATE => 'pickpocket-loot',
        Conditions::SRC_PROSPECTING_LOOT_TEMPLATE   => 'prospecting-loot',
        Conditions::SRC_REFERENCE_LOOT_TEMPLATE     => 'reference-loot',
        Conditions::SRC_SKINNING_LOOT_TEMPLATE      => 'skinning-loot',
        Conditions::SRC_SPELL_LOOT_TEMPLATE         => 'spell-loot',
        Conditions::SRC_SPELL_IMPLICIT_TARGET       => 'spell-implicit-target',
        Conditions::SRC_GOSSIP_MENU                 => 'gossip-menu',
        Conditions::SRC_GOSSIP_MENU_OPTION          => 'gossip-menu-option',
        Conditions::SRC_CREATURE_TEMPLATE_VEHICLE   => 'vehicle',
        Conditions::SRC_SPELL                       => 'spell',
        Conditions::SRC_SPELL_CLICK_EVENT           => 'spell-click-event',
        Conditions::SRC_QUEST_AVAILABLE             => 'quest-available',
        Conditions::SRC_QUEST_SHOW_MARK             => 'quest-marker',
        Conditions::SRC_VEHICLE_SPELL               => 'vehicle-spell',
        Conditions::SRC_SMART_EVENT                 => 'smartai-event',
        Conditions::SRC_NPC_VENDOR                  => 'vendor',
        Conditions::SRC_SPELL_PROC                  => 'spell-proc',
        Conditions::SRC_AREATRIGGER_CLIENT          => 'areatrigger'
    );

    public array $srcTypeList = [];                         // for the form in the template

    public function __construct(string $rawParam)
    {
        parent::__construct($rawParam);

        // old-style parameters: translate into the equivalent filter and continue there
        if (!isset($this->_get['filter']) && array_filter([$this->_get['src'] ?? 0, $this->_get['cnd'] ?? 0, $this->_get['val'] ?? 0, $this->_get['ent'] ?? 0]))
        {
            $legacy = [];
            if ($_ = (int)($this->_get['src'] ?? 0))
                $legacy[] = 'ty='.$_;

            $cr = [];
            if ($_ = (int)($this->_get['ent'] ?? 0))
                $cr[] = [ConditionsFilter::CR_SOURCE_GROUP_ENTRY, 3, $_];
            if ($_ = (int)($this->_get['cnd'] ?? 0))
                $cr[] = [ConditionsFilter::CR_CONDITION_TYPE, $_, 0];
            if ($_ = (int)($this->_get['val'] ?? 0))
                $cr[] = [ConditionsFilter::CR_CONDITION_VALUE, 3, $_];

            if ($cr)
                array_push($legacy, 'cr='.implode(':', array_column($cr, 0)), 'crs='.implode(':', array_column($cr, 1)), 'crv='.implode(':', array_column($cr, 2)));

            $this->forward('?conditions&filter='.implode(';', $legacy));
        }

        $this->filter = new ConditionsFilter($this->_get['filter'] ?? '');
        if ($this->filter->shouldReload)
        {
            $_SESSION['error']['fi'] = $this->filter::class;
            $get = $this->filter->buildGETParam();
            $this->forward('?' . $this->pageName . ($get ? '&filter=' . $get : ''));
        }
        $this->filterError = $this->filter->error;
    }

    // no single Type:: - a browser over `conditions`
    public function getCacheKeyComponents() : array
    {
        return array(-9, -1, User::$groups, md5($this->filter->buildGETParam()));
    }

    protected function generate() : void
    {
        $opts = $this->filter->getBrowseOpts();

        // filtered to one entity's own gating conditions - name the page after it when that entity
        // is a creature; getSourceTypes() is the same [group, entry] type mapping buildListviewData()
        // below already trusts to link a row, so this only ever fires where that same lookup would.
        // "source group or entry" matches either side, so either resolving to Type::NPC is enough -
        // SRC_SMART_EVENT is excluded since its owner type comes from SourceId, not from this mapping
        $this->h1 = Util::ucFirst(Lang::game('conditions'));

        $entCr = array_values(array_filter($opts['criteria'], fn($cr) => $cr['kind'] == ConditionsFilter::CR_SOURCE_GROUP_ENTRY && $cr['op'] == '='));
        if (count($opts['srcType']) == 1 && count($entCr) == 1 && $opts['srcType'][0] != Conditions::SRC_SMART_EVENT)
        {
            [$grpType, $entryType] = Conditions::getSourceTypes()[$opts['srcType'][0]] ?? [null, null, null];

            if (($grpType == Type::NPC || $entryType == Type::NPC) && ($npcName = CreatureList::getName($entCr[0]['value'])))
                $this->h1 = Lang::conditionBrowser('titleNpc', [(string)$npcName]);
        }


        /**************/
        /* Page Title */
        /**************/

        array_unshift($this->title, $this->h1);


        /****************/
        /* Main Content */
        /****************/

        $this->redButtons[BUTTON_WOWHEAD] = false;

        if ($fiQuery = $this->filter->buildGETParam())
            $this->fiMenuExtension = $fiQuery;

        $this->srcTypeList = Lang::conditionBrowser('srcTypes');

        $rows = Conditions::browse($opts + ['limit' => Listview::DEFAULT_SIZE], $cndGlobals);
        $this->extendGlobalData($cndGlobals);

        // one tab per known source type; types without a hit get no tab, but the page keeps one
        // (empty) so the listview's own "no results" state still shows. Anything the browser has
        // no label for (references with a negative id, ...) is collected in a trailing "Other" tab
        $bySrc = [];
        foreach ($rows as $r)
            $bySrc[isset(self::TAB_IDS[$r['srcType']]) ? $r['srcType'] : self::SRC_OTHER][] = $r;

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $first = true;
        foreach (self::TAB_IDS + [self::SRC_OTHER => 'other'] as $src => $anchor)
        {
            if (!$bySrc && $src != array_key_first(self::TAB_IDS))
                continue;
            if ($bySrc && empty($bySrc[$src]))
                continue;

            $this->lvTabs->addListviewTab(new Listview(array(
                'id'         => $anchor,
                'name'       => $src == self::SRC_OTHER ? Lang::item('tabOther') : $this->srcTypeList[$src],
                'data'       => $this->buildListviewData($bySrc[$src] ?? []),
                'hiddenCols' => $src == self::SRC_OTHER ? [] : ['srctype']   // the tab says it already, unless it mixes types
            ), 'condition', $first ? 'condition' : ''));    // the template only needs defining once
            $first = false;
        }

        parent::generate();
    }

    /** resolve group/entry to the entity they actually name, so the listing links instead of printing raw ids */
    private function buildListviewData(array $rows) : array
    {
        $srcTypes = Conditions::getSourceTypes();
        $jsg      = [];
        $data     = [];

        // CND_SRC_SMART_EVENT's entry is smart_scripts.entryorguid; a negative one is a spawn guid rather
        // than a template entry - resolve every one of them through the spawn tables up front, batched by type,
        // same as Conditions::smartEventOwner() does per-row for the entity's own Conditions tab
        $guidsByType = [];
        foreach ($rows as $r)
            if ($r['srcType'] == Conditions::SRC_SMART_EVENT && $r['entry'] < 0 && $r['srcId'] <= 1)
            {
                $type = $r['srcId'] == 0 ? Type::NPC : Type::OBJECT;
                $guidsByType[$type][-$r['entry']] = -$r['entry'];
            }

        $guidLookup = [];
        foreach ($guidsByType as $type => $guids)
            $guidLookup[$type] = DB::Aowow()->selectCol('SELECT `guid` AS ARRAY_KEY, `typeId` FROM %n WHERE `guid` IN %in', WorldPosition::getStorageByType($type), array_values($guids)) ?: [];

        // Conditions::GROUP_NEEDS_LOOKUP sources don't name their owner directly - SourceGroup is
        // an internal loot-template id, resolved only through Conditions::resolveGroupOwners()'s
        // own lookup (a raw id treated as e.g. a direct npc entry would as often as not resolve to
        // some unrelated real npc rather than fail outright - see ?condition's identical fix);
        // batched here by source type rather than run once per row
        $lookupGroups = [];
        foreach ($rows as $r)
            if (in_array($r['srcType'], Conditions::GROUP_NEEDS_LOOKUP, true) && $r['group'] > 0)
                $lookupGroups[$r['srcType']][] = $r['group'];

        $lookupOwners = [];                                     // srcType => [Type::, [group => ownerIds[]]]
        foreach ($lookupGroups as $srcType => $groups)
            $lookupOwners[$srcType] = Conditions::resolveGroupOwnersBatch($srcType, $groups);

        foreach ($rows as $r)
        {
            [$grpType, $entryType, ] = $srcTypes[$r['srcType']] ?? [null, null, null];

            // a condition source has no id column of its own, but the four raw key columns together
            // are one - same composite-id approach GameText::browse() already uses for its own
            // owner-less rows; taken from $r before 'entry' below is possibly overwritten for
            // display (SRC_SMART_EVENT), since the resolved, positive display value wouldn't look
            // up the right row (or any) once ?condition re-queries `conditions` with it
            $row = array(
                'id'          => $r['srcType'].':'.$r['group'].':'.$r['entry'].':'.$r['srcId'],
                'srctype'     => $r['srcType'],
                'group'       => $r['group'],
                'entry'       => $r['entry'],
                'srcid'       => $r['srcId'],
                'nconditions' => $r['nConditions'],
                'cndtypes'    => $r['cndTypes']
            );

            if (in_array($r['srcType'], Conditions::GROUP_NEEDS_LOOKUP, true))
            {
                // resolved server-side above, same as the gossip case below - there is no g_* lookup
                // to point the client at, since the id shown is never SourceGroup itself
                [$ownerType, $ownersByGroup] = $lookupOwners[$r['srcType']] ?? [0, []];
                $owners = $ownersByGroup[$r['group']] ?? [];

                $names = [];
                foreach (array_slice($owners, 0, 3) as $ownerId)
                    if ($name = Conditions::nameForType($ownerType, $ownerId))
                        $names[] = $name;

                if ($names)
                {
                    $row['groupname'] = implode(', ', $names) . (count($owners) > 3 ? ' '.Lang::condition('andMore', [count($owners) - 3]) : '');
                    $row['groupurl']  = Type::getFileString($ownerType);
                    $row['group']     = $owners[0];             // link target - the owner named first
                }
            }
            // the listview cannot map a Type to its g_* lookup on its own, so name both here
            else if (is_int($grpType) && $r['group'] > 0 && ($_ = Type::getJSGlobalString($grpType)))
            {
                $row['grouplookup'] = $_;
                $row['groupurl']    = Type::getFileString($grpType);
                $jsg[$grpType][$r['group']] = $r['group'];
            }

            // a loot template no owner resolves for (every reference loot one, or one nothing refers to)
            // still is a table of its own: name and link that instead of leaving the group out
            if (!isset($row['groupname']) && !isset($row['grouplookup']) && $r['group'] > 0 && ($kind = LootTable::kindForConditionSource($r['srcType'])))
            {
                $row['groupname'] = LootTable::name($kind, $r['group']);
                $row['groupurl']  = 'loot';
                $row['grouphref'] = $kind.'.'.$r['group'];
            }

            if ($r['srcType'] == Conditions::SRC_SMART_EVENT)
            {
                // SourceId names the owner's type (0 creature, 1 gameobject, 2 areatrigger); anything else
                // (action list, gossip, quest, spell, ...) has no entity page of its own to link
                $type = match ($r['srcId'])
                {
                    0       => Type::NPC,
                    1       => Type::OBJECT,
                    2       => Type::AREATRIGGER,
                    default => 0
                };

                $entry = $r['entry'] > 0 ? $r['entry'] : ($guidLookup[$type][-$r['entry']] ?? 0);
                if ($type && $entry > 0)
                {
                    $row['entry'] = $entry;                 // overwrite the raw guid with the entity it resolves to

                    // areatrigger has no g_* lookup (Type::getJSGlobalString() is empty for it) -
                    // resolve the name here instead, same as SmartaiBaseResponse::linkFields() already does
                    if ($type == Type::AREATRIGGER)
                    {
                        if ($name = (string)AreaTriggerList::getName($entry))
                        {
                            $row['entryname'] = $name;
                            $row['entryurl']  = Type::getFileString($type);
                        }
                    }
                    else if ($_ = Type::getJSGlobalString($type))
                    {
                        $row['entrylookup'] = $_;
                        $row['entryurl']    = Type::getFileString($type);
                        $jsg[$type][$entry] = $entry;
                    }
                }
            }
            // ditto - a bare CND_SRC_AREATRIGGER_CLIENT row hits the same gap the generic branch
            // below would otherwise fall into
            else if ($r['srcType'] == Conditions::SRC_AREATRIGGER_CLIENT && $r['entry'] > 0)
            {
                if ($name = (string)AreaTriggerList::getName($r['entry']))
                {
                    $row['entryname'] = $name;
                    $row['entryurl']  = Type::getFileString(Type::AREATRIGGER);
                }
            }
            else if (is_int($entryType) && $r['entry'] > 0 && ($_ = Type::getJSGlobalString($entryType)))
            {
                $row['entrylookup'] = $_;
                $row['entryurl']    = Type::getFileString($entryType);
                $jsg[$entryType][$r['entry']] = $r['entry'];
            }

            // a gossip menu has no name of its own and no g_* lookup, same as GameText::row() already handles it
            if (($r['srcType'] == Conditions::SRC_GOSSIP_MENU || $r['srcType'] == Conditions::SRC_GOSSIP_MENU_OPTION) && $r['group'] > 0)
            {
                $row['groupname'] = (string)Lang::gossip('menu', [$r['group']]);
                $row['groupurl']  = Type::getFileString(Type::GOSSIP);
            }

            // what the conditions themselves name; if some name nothing, just their count
            foreach ($r['targets'] as [$tType, $tId, $tNote])
                if ($tType == 'cnd')                        // worded like the detail page does, $tId is the prepared condition
                    $row['targets'][] = ['c' => $tId, 'g' => $tNote];
                else if (is_string($tType))                 // plain text, there is nothing to link to
                {
                    $op    = [Conditions::OP_E => '', Conditions::OP_GT => '>', Conditions::OP_LT => '<', Conditions::OP_GT_E => "\u{2265}", Conditions::OP_LT_E => "\u{2264}", Conditions::OP_NE => "\u{2260}"][$tNote] ?? '';
                    $label = $tType == 'level' ? Lang::game('level') : Lang::spell('powerTypes', -2);
                    $row['targets'][] = ['t' => trim($label.' '.$op.' '.$tId.($tType == 'health%' ? '%' : ''))];
                }
                else
                {
                    $row['targets'][] = ['l' => Type::getJSGlobalString($tType), 'u' => Type::getFileString($tType), 'i' => $tId, 'n' => $tNote];
                    $jsg[$tType][$tId] = $tId;
                }

            if (!$r['targets'])
                $row['ncondtext'] = Lang::condition($r['nConditions'] == 1 ? 'oneCondition' : 'nConditions', [$r['nConditions']]);
            else if ($r['nTargets'] > count($r['targets']))
                $row['moretargets'] = Lang::condition('andMore', [$r['nTargets'] - count($r['targets'])]);

            $data[] = $row;
        }

        $this->extendGlobalData($jsg);

        return $data;
    }
}

?>
