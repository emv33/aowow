<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * ItemSubClass.dbc - every item class / subclass pair (see ItemSubClass), with the skill spells granting the
 * weapon and armor types, the classes able to learn them and how many items there are of each. Each one has
 * its own ?itemsubclass=<class>.<subclass> page.
 */
class ItemsubclassesBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'list-page-generic';
    protected  string $pageName          = 'itemsubclasses';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 131];

    public int $type = 0;                                   // no Type:: entry: the rows are a fixed client table

    // same shape as TrListPage's key, plus the page itself: there is no type or category to tell pages apart
    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName);
    }

    protected function generate() : void
    {
        $this->h1 = Lang::itemSubClass('title');

        array_unshift($this->title, $this->h1);

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $counts  = ItemSubClass::itemCounts();
        $profs   = ItemSubClass::proficiencies();
        $classes = ItemSubClass::charClasses();

        $data = [];
        foreach (ItemSubClass::getAll() as $class => $subs)
        {
            foreach ($subs as $sub => $name)
            {
                $data[] = array(
                    'id'        => ($class << 8) | $sub,       // a "2.10" would go out as the number 2.1: the json encoder checks for numbers
                    'name'      => $name,
                    'itemClass' => $class,
                    'subClass'  => $sub,
                    'className' => ItemSubClass::className($class),
                    'items'     => $counts[$class][$sub] ?? 0,
                    'skills'    => array_map(fn($id, $n) => [$id, $n], array_keys($profs[$class][$sub] ?? []), $profs[$class][$sub] ?? []),
                    'classes'   => array_map(fn($id) => [$id, Lang::game('cl', $id)], array_keys($classes[$class][$sub] ?? []))
                );
            }
        }

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $this->lvTabs->addListviewTab(new Listview(array(
            'data' => $data,
            'name' => $this->h1
        ), 'itemsubclass', 'itemsubclass'));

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
