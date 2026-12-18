<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * One loot table - an Entry of one of the world DB's *_loot_template tables, see LootTable - addressed as
 * ?loot=<kind>.<entry>. Lists what it drops, references resolved as LootByContainer resolves them, the
 * reference entries it names, and what uses it.
 */
class LootBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'detail-page-generic';
    protected  string $pageName          = 'loot';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 132];

    public int $type   = -26;   // no Type:: entry - no DBTypeList backs the world DB loot tables
    public int $typeId = 0;

    private ?array $loot = null;                            // [kind, entry]

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->loot = LootTable::parse($id);
        if ($this->loot)
            $this->typeId = $this->loot[1];
    }

    // the entry alone does not tell the tables apart
    public function getCacheKeyComponents() : array
    {
        return array($this->type, $this->typeId, User::$groups, $this->loot[0] ?? '');
    }

    protected function generate() : void
    {
        if (!$this->loot || !($counts = LootTable::getEntry(...$this->loot)))
            $this->generateNotFound(Lang::lootTable('singular'), Lang::lootTable('notFound'));

        [$kind, $entry] = $this->loot;

        $this->h1 = LootTable::name($kind, $entry);

        array_unshift($this->title, $this->h1, Lang::lootTable('singular'));

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];


        /***********/
        /* Infobox */
        /***********/

        $colon = Lang::main('colon');

        $infobox   = [];
        $infobox[] = Lang::lootTable('table').$colon.'[url=?loots='.$kind.']'.LootTable::KINDS[$kind].'[/url]';
        $infobox[] = Lang::lootTable('entry').$colon.$entry;
        $infobox[] = Lang::lootTable('rows').$colon.$counts['rows'];
        if (!$counts['owners'])
            $infobox[] = '[span class=q10]'.Lang::lootTable('unused').'[/span]';

        $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /**************/
        /* Extra Tabs */
        /**************/

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        // what it drops, references resolved
        $loot = new LootByContainer(LootTable::KINDS[$kind], $entry);
        if ($loot->formatListview())
        {
            $this->extendGlobalData($loot->jsGlobals);

            $tabData = array(
                'data'            => $loot->getResult(),
                'id'              => 'contains',
                'name'            => '$LANG.tab_contains',
                'sort'            => ['-percent', 'name'],
                'extraCols'       => array_unique(array_merge($loot->extraCols, ['$Listview.extraCols.count', '$Listview.extraCols.percent'])),
                'hiddenCols'      => ['count'],
                '_totalCount'     => 10000,
                'computeDataFunc' => '$Listview.funcBox.initLootTable'
            );

            $this->lvTabs->addListviewTab(new Listview($tabData, ItemList::$brickFile));
        }

        // the reference entries it names
        if ($refs = LootTable::getReferences($kind, $entry))
        {
            $data = [];
            foreach ($refs as [$ref, $chance, $maxCount, $group])
                $data[] = LootTable::lvRow('reference', $ref, [], ['chance' => $chance, 'maxcount' => $maxCount, 'group' => $group]);

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'       => $data,
                'id'         => 'references',
                'name'       => Lang::lootTable('references'),
                'hiddenCols' => ['table', 'entries', 'rows', 'items', 'references', 'owners']
            ), 'loottable', 'loottable'));
        }

        // what uses it: the loot tables naming a reference entry, or the npcs, objects, .. naming any other
        if ($kind == 'reference')
        {
            $data = [];
            foreach (LootTable::getParents($entry) as [$pKind, $pEntry, $chance, $maxCount, $group])
                $data[] = LootTable::lvRow($pKind, $pEntry, [], ['chance' => $chance, 'maxcount' => $maxCount, 'group' => $group]);

            if ($data)
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data'       => $data,
                    'id'         => 'referenced-by',
                    'name'       => Lang::lootTable('referencedBy'),
                    'hiddenCols' => ['table', 'entries', 'rows', 'items', 'references', 'owners']
                ), 'loottable', 'loottable'));
        }
        else if ([$type, $conditions] = LootTable::ownerConditions($kind, $entry))
        {
            $owners = Type::newList($type, $conditions);
            if ($owners && !$owners->error)
            {
                $this->extendGlobalData($owners->getJSGlobals());

                $brick = $owners::$brickFile;
                $this->lvTabs->addListviewTab(new Listview(array(
                    'data' => $owners->getListviewData(),
                    'id'   => 'used-by',
                    'name' => Lang::lootTable('usedBy')
                ), $brick, $type == Type::MAIL ? $brick : ''));
            }
        }

        parent::generate();
    }
}

?>
