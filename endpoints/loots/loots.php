<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * The world DB's loot tables - see LootTable. Bare ?loots lists the *_loot_template tables with how many
 * entries each holds; ?loots=<kind> lists the entries of one, each leading on to its ?loot=<kind>.<entry> page.
 */
class LootsBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'list-page-generic';
    protected  string $pageName          = 'loots';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 132];

    public int $type = 0;                                   // no Type:: entry: the rows are world DB tables

    private ?string $kind = null;
    private  bool   $badKind = false;

    public function __construct(string $param)
    {
        parent::__construct($param);

        if ($param === '')
            return;

        if (LootTable::isAvailable($param))
            $this->kind = $param;
        else
            $this->badKind = true;
    }

    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName.'.'.($this->kind ?? ''));
    }

    protected function generate() : void
    {
        if ($this->badKind)
            $this->generateNotFound(Lang::lootTable('title'), Lang::lootTable('notFound'));

        $this->h1 = $this->kind ? LootTable::kindName($this->kind) : Lang::lootTable('title');

        array_unshift($this->title, $this->h1);
        if ($this->kind)
            $this->title[] = Lang::lootTable('title');

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);

        // the tables themselves
        if (!$this->kind)
        {
            $data = [];
            foreach (LootTable::entryCounts() as $kind => $n)
                $data[] = array(
                    'id'      => count($data) + 1,
                    'kind'    => $kind,
                    'name'    => LootTable::kindName($kind),
                    'table'   => LootTable::KINDS[$kind],
                    'entries' => $n
                );

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'       => $data,
                'name'       => $this->h1,
                'hiddenCols' => ['rows', 'items', 'references', 'owners', 'chance', 'maxcount', 'group']
            ), 'loottable', 'loottable'));
        }
        // the entries of one
        else
        {
            $data = [];
            foreach (LootTable::getEntries($this->kind) as $entry => $counts)
                $data[] = LootTable::lvRow($this->kind, $entry, $counts);

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'       => $data,
                'name'       => $this->h1,
                'hiddenCols' => ['table', 'entries', 'chance', 'maxcount', 'group']
            ), 'loottable', 'loottable'));
        }

        parent::generate();
    }

    protected function generateMetadata(bool $useArticle = true) : void
    {
        $this->metaTags[] = ['property' => 'og:title', 'content' => $this->h1];
        $this->metaTags[] = ['property' => 'og:type',  'content' => 'website'];

        array_unshift($this->metaTags, ['name' => 'keywords', 'content' => [$this->h1, ...Lang::meta('tags', 'generic')]]);

        $this->buildBasicMetadata(Lang::meta('description', 'genList', [$this->h1]));

        $this->buildLdJson();
    }
}

?>
