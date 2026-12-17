<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * A single row of LoadingScreens.dbc - see loadingscreens.php. Shows the image and lists the zones on
 * every map whose Map.dbc LoadingScreenID names it: entering any of them shows this screen.
 */
class LoadingscreenBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'detail-page-generic';
    protected  string $pageName          = 'loadingscreen';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 130];

    public int $type   = -24;   // no Type:: entry - no DBTypeList backs this client table
    public int $typeId = 0;

    private bool    $valid = false;                         // 0 is the entry for the maps without a loading screen, not an empty param
    private ?string $file  = null;                          // an image no LoadingScreens.dbc row names, addressed by its file name

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId = intVal($id);
        $this->valid  = $id !== '' && ctype_digit($id);

        if (!$this->valid && preg_match('/^[a-z0-9_\-]+$/i', $id))
            $this->file = Util::lower($id);
    }

    // the typeId of a file name page is 0 like the one of the maps without a screen: the file tells them apart
    public function getCacheKeyComponents() : array
    {
        return array($this->type, $this->typeId, User::$groups, $this->file ?? '');
    }

    protected function generate() : void
    {
        if ($this->file !== null)
            $ls = LoadingScreen::getUnreferenced()[$this->file] ?? null;
        else if ($this->valid)
            $ls = $this->typeId ? LoadingScreen::get($this->typeId) : LoadingScreen::none();
        else
            $ls = null;

        if (!$ls)
            $this->generateNotFound(Lang::loadingScreen('singular'), Lang::loadingScreen('notFound'));

        $this->h1 = LoadingScreen::name($ls);

        array_unshift($this->title, $this->h1, Lang::loadingScreen('singular'));

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];


        /***********/
        /* Infobox */
        /***********/

        $maps = $this->file === null ? LoadingScreen::getMaps($this->typeId)[$this->typeId] ?? [] : [];

        $infobox = [];
        if ($this->file !== null)
            $infobox[] = Lang::loadingScreen('unreferenced');
        if ($maps)
            $infobox[] = Lang::loadingScreen('maps').Lang::main('colon').Lang::concat(array_map(fn($x) => str_replace('[', '\\[', $x), $maps), Lang::CONCAT_NONE, fn($x) => "\n".$x);
        if ($ls['hasWideScreen'])
            $infobox[] = Lang::loadingScreen('wide');
        if ($ls['fileName'])
            $infobox[] = Lang::loadingScreen('file').Lang::main('colon').'[copy button=false]'.str_replace('[', '\\[', $ls['fileName']).'[/copy]';
        if ($this->typeId)
            $infobox[] = Lang::loadingScreen('id').Lang::main('colon').$this->typeId;

        $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /****************/
        /* Main Content */
        /****************/

        // the image itself and its widescreen version if it has one, each opening full size in the screenshot viewer,
        // stretched as the client shows them
        $text = '';
        foreach ([false, true] as $wide)
        {
            if (!($url = LoadingScreen::imageUrl($ls, $wide)))
                continue;

            [$w, $h] = $wide ? LoadingScreen::ASPECT_WIDE : LoadingScreen::ASPECT;
            $caption = Lang::loadingScreen($wide ? 'versionWide' : 'versionStd');

            $text .= '[h3]'.$caption.'[/h3][lightbox=screenshot url='.$url.' aspect='.$w.':'.$h.'][img src='.$url.' width=512 height='.round(512 * $h / $w).'][/lightbox]';
        }

        if (!$this->typeId && $this->file === null)
            $text = Lang::loadingScreen('noneText');
        else if (!$text)
            $text = '[i]'.Lang::loadingScreen('noImage').'[/i]';

        $this->extraText = new Markup($text, ['dbpage' => true, 'allow' => Markup::CLASS_ADMIN], 'text-generic');


        /**************/
        /* Extra Tabs */
        /**************/

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        if ($maps)
        {
            $zones = new ZoneList(LoadingScreen::zoneConditions(array_keys($maps)));
            if (!$zones->error)
            {
                $this->extendGlobalData($zones->getJSGlobals());
                $this->lvTabs->addListviewTab(new Listview(['data' => $zones->getListviewData()], ZoneList::$brickFile));
            }
        }

        parent::generate();
    }
}

?>
