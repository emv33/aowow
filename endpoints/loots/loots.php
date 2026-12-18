<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * The world DB's loot tables - see LootTable. ?loots has a tab per *_loot_template table listing its entries,
 * each leading on to its ?loot=<kind>.<entry> page; the tab's id is the kind, so ?loots#reference opens one.
 * ?loots=<kind> forwards there.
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

    private bool $badKind = false;

    public function __construct(string $param)
    {
        parent::__construct($param);

        if ($param === '')
            return;

        if (LootTable::isAvailable($param))
            $this->forward('?loots#'.$param);

        $this->badKind = true;
    }

    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName);
    }

    protected function generate() : void
    {
        if ($this->badKind)
            $this->generateNotFound(Lang::lootTable('title'), Lang::lootTable('notFound'));

        $this->h1 = Lang::lootTable('title');

        array_unshift($this->title, $this->h1);

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);

        $addIn = 'loottable';                               // the template is inlined once, with the first tab
        foreach (LootTable::KINDS as $kind => $tbl)
        {
            if (!LootTable::isAvailable($kind))
                continue;

            $data = [];
            foreach (LootTable::getEntries($kind) as $entry => $counts)
                $data[] = LootTable::lvRow($kind, $entry, $counts);

            $this->lvTabs->addListviewTab(new Listview(array(
                'data'       => $data,
                'id'         => $kind,
                'name'       => LootTable::kindName($kind),
                'hiddenCols' => ['chance', 'maxcount', 'group']
            ), 'loottable', $addIn));

            $addIn = '';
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
