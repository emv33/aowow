<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * One class at one level - see ClassLevelStats, addressed as ?classlevelstat=<class>.<level>: its base health
 * and mana, the experience to the next level and the attributes player_levelstats gives every race of it.
 */
class ClasslevelstatBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'detail-page-generic';
    protected  string $pageName          = 'classlevelstat';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 134];

    public int $type   = -28;   // no Type:: entry - no DBTypeList backs player_classlevelstats
    public int $typeId = 0;

    private ?array $pair = null;                            // [class, level]

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->pair = ClassLevelStats::parse($id);
        if ($this->pair)
            $this->typeId = ($this->pair[0] << 8) | $this->pair[1];
    }

    protected function generate() : void
    {
        if (!$this->pair)
            $this->generateNotFound(Lang::classLevelStats('singular'), Lang::classLevelStats('notFound'));

        [$class, $level] = $this->pair;
        [$hp, $mana]     = ClassLevelStats::get($class, $level);
        [$min, $max]     = ClassLevelStats::levelRange($class);

        $this->h1 = Lang::game('cl', $class).' - '.Lang::game('level').' '.$level;

        array_unshift($this->title, $this->h1, Lang::classLevelStats('singular'));

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];


        /***********/
        /* Infobox */
        /***********/

        $colon = Lang::main('colon');
        $xp    = ClassLevelStats::xp()[$level] ?? 0;

        $this->extendGlobalIds(Type::CHR_CLASS, $class);

        $infobox   = [];
        $infobox[] = Util::ucFirst(Lang::game('class')).$colon.'[class='.$class.']';
        $infobox[] = Lang::game('level').$colon.$level;
        $infobox[] = Lang::levelCurve('baseHp').$colon.Lang::nf($hp);
        if ($mana)
            $infobox[] = Lang::levelCurve('baseMana').$colon.Lang::nf($mana);
        if ($xp)
            $infobox[] = Lang::levelCurve('xpToNext').$colon.Lang::nf($xp);

        // on to the levels around it
        $nav = [];
        if ($level > $min)
            $nav[] = '[url='.ClassLevelStats::url($class, $level - 1).']'.Lang::classLevelStats('prev').'[/url]';
        if ($level < $max)
            $nav[] = '[url='.ClassLevelStats::url($class, $level + 1).']'.Lang::classLevelStats('next').'[/url]';
        if ($nav)
            $infobox[] = implode(' | ', $nav);

        $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /****************/
        /* Main Content */
        /****************/

        // the attributes of every race of the class at this level
        if ($attribs = ClassLevelStats::attributes($class, $level))
        {
            $tbl = '[tr][td header]'.Util::ucFirst(Lang::game('race')).'[/td]';
            foreach ([STAT_STRENGTH, STAT_AGILITY, STAT_STAMINA, STAT_INTELLECT, STAT_SPIRIT] as $stat)
                $tbl .= '[td header][url=?stat='.$stat.']'.Lang::game('stats', $stat).'[/url][/td]';
            $tbl .= '[/tr]';

            foreach ($attribs as $race => $values)
            {
                $this->extendGlobalIds(Type::CHR_RACE, $race);
                $tbl .= '[tr][td][race='.$race.'][/td][td]'.implode('[/td][td]', $values).'[/td][/tr]';
            }

            $this->extraText = new Markup('[h3]'.Lang::classLevelStats('attributes').'[/h3][table class=grid]'.$tbl.'[/table]', ['dbpage' => true, 'allow' => Markup::CLASS_ADMIN], 'text-generic');
        }

        parent::generate();
    }
}

?>
