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

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId = intVal($id);
    }

    protected function generate() : void
    {
        if (!$this->typeId || !($ls = LoadingScreen::get($this->typeId)))
            $this->generateNotFound(Lang::loadingScreen('singular'), Lang::loadingScreen('notFound'));

        $this->h1 = LoadingScreen::name($ls);

        array_unshift($this->title, $this->h1, Lang::loadingScreen('singular'));

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];


        /***********/
        /* Infobox */
        /***********/

        $maps = LoadingScreen::getMaps($this->typeId)[$this->typeId] ?? [];

        $infobox = [];
        if ($maps)
            $infobox[] = Lang::loadingScreen('maps').Lang::main('colon').Lang::concat(array_map(fn($x) => str_replace('[', '\\[', $x), $maps), Lang::CONCAT_NONE, fn($x) => "\n".$x);
        if ($ls['hasWideScreen'])
            $infobox[] = Lang::loadingScreen('wide');
        $infobox[] = Lang::loadingScreen('file').Lang::main('colon').'[copy button=false]'.str_replace('[', '\\[', $ls['fileName']).'[/copy]';
        $infobox[] = Lang::loadingScreen('id').Lang::main('colon').$this->typeId;

        $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /****************/
        /* Main Content */
        /****************/

        // the image itself, opening full size in the screenshot viewer; the client stretches every screen to 4:3
        if ($url = LoadingScreen::imageUrl($ls))
            $text = '[lightbox=screenshot url='.$url.' aspect=4:3][img src='.$url.' width=512 height=384][/lightbox]';
        else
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
