<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * GameTips.dbc - the hints the client shows on the loading screen. The server never reads them,
 * so they appeared nowhere; the whole file is a few hundred rows, filtered by the listview's
 * own search box.
 */
class GametipsBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'list-page-generic';
    protected  string $pageName          = 'gametips';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 129];

    public int $type = 0;                                   // no Type:: entry: the rows are a fixed client table

    // same shape as TrListPage's key, plus the page itself: there is no type or category to tell pages apart
    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName);
    }

    protected function generate() : void
    {
        $this->h1 = Lang::game('gameTips');

        array_unshift($this->title, $this->h1);

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $loc  = Lang::getLocale()->value;
        $data = [];
        foreach (DB::Aowow()->selectAssoc('SELECT `id`, `text_loc0`, `text_loc'.$loc.'` AS "text" FROM ::gametips ORDER BY `id` ASC') ?: [] as $r)
        {
            // the client's color escapes (|cAARRGGBB .. |r) carry no meaning off the loading screen
            $text = preg_replace('/\|c[0-9a-f]{8}|\|r/i', '', $r['text'] ?: $r['text_loc0']);
            if (trim($text) === '')
                continue;

            $data[] = ['id' => (int)$r['id'], 'text' => $text];
        }

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $this->lvTabs->addListviewTab(new Listview(array(
            'data' => $data,
            'name' => $this->h1
        ), 'gametip', 'gametip'));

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
