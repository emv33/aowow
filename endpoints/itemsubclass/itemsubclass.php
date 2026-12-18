<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * A single row of ItemSubClass.dbc - see itemsubclasses.php, addressed as ?itemsubclass=<class>.<subclass>.
 * Lists the items of that subclass and the spells needing one equipped, as Item::IsFitToSpellRequirements()
 * matches them.
 */
class ItemsubclassBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'detail-page-generic';
    protected  string $pageName          = 'itemsubclass';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 131];

    public int $type   = -25;   // no Type:: entry - no DBTypeList backs this client table
    public int $typeId = 0;

    private ?array $pair = null;                            // [class, subClass]

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->pair = ItemSubClass::parse($id);
        if ($this->pair)
            $this->typeId = ($this->pair[0] << 8) | $this->pair[1];
    }

    protected function generate() : void
    {
        if (!$this->pair)
            $this->generateNotFound(Lang::itemSubClass('singular'), Lang::itemSubClass('notFound'));

        [$class, $sub] = $this->pair;

        $this->h1 = ItemSubClass::name($class, $sub);

        array_unshift($this->title, $this->h1, Lang::itemSubClass('singular'));

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];


        /***********/
        /* Infobox */
        /***********/

        $colon   = Lang::main('colon');
        $nItems  = ItemSubClass::itemCounts()[$class][$sub] ?? 0;
        $skills  = ItemSubClass::proficiencies()[$class][$sub] ?? [];
        $classes = ItemSubClass::charClasses()[$class][$sub] ?? [];

        $infobox   = [];
        $infobox[] = Lang::itemSubClass('itemClass').$colon.'[url=?items='.$class.']'.ItemSubClass::className($class).'[/url]';
        if (($short = Lang::item('subClass', $class, 1)[$sub] ?? '') && $short != $this->h1)
            $infobox[] = Lang::itemSubClass('tooltipName').$colon.$short;
        if ($skills)
        {
            $this->extendGlobalIds(Type::SPELL, ...array_keys($skills));
            $infobox[] = Lang::itemSubClass('skill').$colon.implode(', ', array_map(fn($id) => '[spell='.$id.']', array_keys($skills)));
        }
        if ($classes)
        {
            $this->extendGlobalIds(Type::CHR_CLASS, ...array_keys($classes));
            $infobox[] = Lang::itemSubClass('classes').$colon.implode(', ', array_map(fn($id) => '[class='.$id.']', array_keys($classes)));
        }
        $infobox[] = Lang::itemSubClass('items').$colon.($nItems ? '[url=?items='.$class.'.'.$sub.']'.$nItems.'[/url]' : 0);
        $infobox[] = Lang::itemSubClass('id').$colon.$class.'.'.$sub;

        $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /**************/
        /* Extra Tabs */
        /**************/

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        // the items of the subclass
        if ($nItems)
        {
            $items = new ItemList(ItemSubClass::itemConditions($class, $sub));
            if (!$items->error)
            {
                $this->extendGlobalData($items->getJSGlobals(GLOBALINFO_SELF));
                $this->lvTabs->addListviewTab(new Listview(['data' => $items->getListviewData()], ItemList::$brickFile));
            }
        }

        // the spells needing one equipped
        $spells = new SpellList(ItemSubClass::spellConditions($class, $sub));
        if (!$spells->error)
        {
            $this->extendGlobalData($spells->getJSGlobals(GLOBALINFO_SELF));
            $this->lvTabs->addListviewTab(new Listview(array(
                'data' => $spells->getListviewData(),
                'id'   => 'required-by',
                'name' => '$LANG.tab_requiredby'
            ), SpellList::$brickFile));
        }

        parent::generate();
    }
}

?>
