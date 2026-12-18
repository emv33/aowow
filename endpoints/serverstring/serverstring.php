<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * A single row of trinity_string - see serverstrings.php: the text in every locale the table holds it in.
 */
class ServerstringBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'detail-page-generic';
    protected  string $pageName          = 'serverstring';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 133];

    public int $type   = -27;   // no Type:: entry - no DBTypeList backs trinity_string
    public int $typeId = 0;

    private bool $valid = false;                            // entry 0 is a row like any other

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId = intVal($id);
        $this->valid  = $id !== '' && ctype_digit($id);
    }

    protected function generate() : void
    {
        if (!$this->valid || !($texts = ServerString::get($this->typeId)))
            $this->generateNotFound(Lang::serverString('singular'), Lang::serverString('notFound'));

        $this->h1 = Lang::serverString('singular').' #'.$this->typeId;

        array_unshift($this->title, $this->h1);

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];

        $this->infobox = new InfoboxMarkup(
            [Lang::serverString('id').Lang::main('colon').$this->typeId, Lang::serverString('locales').Lang::main('colon').count($texts)],
            ['allow' => Markup::CLASS_STAFF, 'dbpage' => true],
            'infobox-contents0'
        );

        // every translation, the default first
        $tbl = '[tr][td header]'.Lang::serverString('locale').'[/td][td header]'.Lang::serverString('text').'[/td][/tr]';
        foreach ($texts as $loc => $text)
            $tbl .= '[tr][td]'.($loc ? ServerString::LOCALES[$loc] : Lang::serverString('default')).'[/td][td]'.str_replace('[', '\\[', $text).'[/td][/tr]';

        $this->extraText = new Markup('[table class=grid]'.$tbl.'[/table]', ['dbpage' => true, 'allow' => Markup::CLASS_ADMIN], 'text-generic');

        parent::generate();
    }
}

?>
