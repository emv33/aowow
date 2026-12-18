<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * player_classlevelstats - see ClassLevelStats: the base health and mana of every class at every level, with
 * the experience to the next level, one tab per class. Each row leads on to ?classlevelstat=<class>.<level>,
 * which adds the attributes of every race.
 */
class ClasslevelstatsBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'list-page-generic';
    protected  string $pageName          = 'classlevelstats';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 134];

    public int $type = 0;                                   // no Type:: entry: the rows are a world DB table

    // same shape as TrListPage's key, plus the page itself: there is no type or category to tell pages apart
    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName);
    }

    protected function generate() : void
    {
        $this->h1 = Lang::classLevelStats('title');

        array_unshift($this->title, $this->h1);

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $xp = ClassLevelStats::xp();

        $byClass = [];
        foreach (ClassLevelStats::getAll() as [$class, $level, $hp, $mana])
            $byClass[$class][] = array(
                'id'       => ($class << 8) | $level,       // listview rows need one id; the page goes by class and level
                'classId'  => $class,
                'level'    => $level,
                'basehp'   => $hp,
                'basemana' => $mana,
                'xp'       => $xp[$level] ?? 0
            );

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $addIn = 'classlevelstat';                          // the template is inlined once, with the first tab
        foreach ($byClass as $class => $data)
        {
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $data,
                'id'   => 'class-'.$class,
                'name' => Lang::game('cl', $class)
            ), 'classlevelstat', $addIn));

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
