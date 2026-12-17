<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * LoadingScreens.dbc - every loading screen, the maps that show it (Map.dbc LoadingScreenID) and how
 * many zones lie on those maps. Each one has its own ?loadingscreen= page listing the zones.
 */
class LoadingscreensBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'list-page-generic';
    protected  string $pageName          = 'loadingscreens';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 130];

    public int $type = 0;                                   // no Type:: entry: the rows are a fixed client table

    // same shape as TrListPage's key, plus the page itself: there is no type or category to tell pages apart
    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName);
    }

    protected function generate() : void
    {
        $this->h1 = Lang::loadingScreen('title');

        array_unshift($this->title, $this->h1);

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $maps   = LoadingScreen::getMaps();
        $counts = LoadingScreen::zoneCounts();

        $data = [];
        $all  = LoadingScreen::getAll();
        if (!empty($maps[0]))                               // the maps without one, first
            $all = [0 => LoadingScreen::none()] + $all;

        foreach ($all as $id => $ls)
        {
            $row = array(
                'id'    => (int)$id,
                'name'  => LoadingScreen::name($ls),
                'maps'  => array_values($maps[$id] ?? []),
                'zones' => array_sum(array_map(fn($m) => (int)($counts[$m] ?? 0), array_keys($maps[$id] ?? [])))
            );

            if ($ls['hasWideScreen'])
                $row['wide'] = 1;

            // each with the width:height the viewer stretches it to
            if ($url = LoadingScreen::imageUrl($ls))
                $row['image'] = [$url, ...LoadingScreen::ASPECT];

            if ($url = LoadingScreen::imageUrl($ls, true))
                $row['imageWide'] = [$url, ...LoadingScreen::ASPECT_WIDE];

            $data[] = $row;
        }

        // images the client ships that no row names: no map shows them; their pages go by file name
        $i = 0;
        foreach (LoadingScreen::getUnreferenced() as $ls)
        {
            $row = array(
                'id'    => --$i,                            // listview rows need an id; a negative one marks the unreferenced
                'name'  => LoadingScreen::name($ls),
                'file'  => $ls['fileName'],                 // its page is addressed by it
                'maps'  => [],
                'zones' => 0
            );

            if ($url = LoadingScreen::imageUrl($ls))
                $row['image'] = [$url, ...LoadingScreen::ASPECT];

            if ($url = LoadingScreen::imageUrl($ls, true))
                $row['imageWide'] = [$url, ...LoadingScreen::ASPECT_WIDE];

            $data[] = $row;
        }

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $this->lvTabs->addListviewTab(new Listview(array(
            'data' => $data,
            'name' => $this->h1
        ), 'loadingscreen', 'loadingscreen'));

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
