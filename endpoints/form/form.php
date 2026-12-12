<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * A single row of `spellshapeshiftform.dbc` - see ShapeshiftForm for the table's story.
 *
 * Gathers everything that points at one form: the spells entering it, the spells the dbc and the
 * core hand out while it lasts, the spells that name it in Stances / StancesNot, the spells it rules
 * out by being a shapeshift at all, and the items and creatures that use it.
 */
class FormBaseResponse extends TemplateResponse implements ICache
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected  string $template          = 'detail-page-generic';
    protected  string $pageName          = 'form';
    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 124];

    public int $type   = -19;    // no Type:: entry - no DBTypeList backs this ad hoc table read; shared sentinel with FormsBaseResponse
    public int $typeId = 0;

    private array $form = [];

    private static function hasTable(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId = intVal($id);
    }

    protected function generate() : void
    {
        if (!($this->form = ShapeshiftForm::getOne($this->typeId) ?? []))
            $this->generateNotFound(Lang::form('title'), Lang::form('notFound'));


        /**************/
        /* Page Title */
        /**************/

        $this->h1 = $this->form['name'];

        array_unshift($this->title, $this->h1, Util::ucFirst(Lang::form('title')));


        /****************/
        /* Main Content */
        /****************/

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        // the spells entering the form come first - the infobox and the head icon are read off them
        $applying = new SpellList(ShapeshiftForm::applyingConditions($this->typeId));
        $applyIds = $applying->error ? [] : $applying->getFoundIDs();

        $this->infobox = new InfoboxMarkup($this->buildInfobox($applying), ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');


        /**************/
        /* Extra Tabs */
        /**************/

        $bit     = ShapeshiftForm::stanceBit($this->typeId);
        $passive = SPELL_ATTR0_PASSIVE | SPELL_ATTR0_HIDDEN_CLIENTSIDE;

        // AuraEffect::HandleAuraModShapeshift() - SPELL_AURA_MOD_SHAPESHIFT, MiscValue: this form
        if (!$applying->error)
            $this->addSpellTab($applying, 'appliedBy');

        // SpellShapeshiftFormEntry::PresetSpellID - AddTemporarySpell() for as long as the aura lasts
        if ($preset = ShapeshiftForm::presetSpells($this->form))
            $this->addSpellTab(new SpellList(array(['id', $preset])), 'abilities');

        // AuraEffect::HandleShapeshiftBoosts()
        $boosts = ShapeshiftForm::boostSpells($this->typeId);
        if ($_ = ShapeshiftForm::hotwSpell($this->typeId))
            $boosts[] = $_;
        if ($boosts)
            $this->addSpellTab(new SpellList(array(['id', $boosts])), 'boosts');

        // SpellInfo::CheckShapeshift(): a set Stances bit allows the cast, whatever else applies
        $this->addSpellTab(new SpellList(array(
            ['s.stanceMask', $bit, '&'],
            [['s.attributes0', $passive, '&'], 0],
            [['s.attributes2', SPELL_ATTR2_NOT_NEED_SHAPESHIFT, '&'], 0]
        )), 'requires');

        $this->addSpellTab(new SpellList(array(
            ['s.stanceMask', $bit, '&'],
            [['s.attributes0', $passive, '&'], 0],
            ['s.attributes2', SPELL_ATTR2_NOT_NEED_SHAPESHIFT, '&']
        )), 'alsoUsable');

        // AuraEffect::HandleShapeshiftBoosts(): every known passive / hidden spell naming the form is cast on entering it
        $this->addSpellTab(new SpellList(array(
            ['s.stanceMask', $bit, '&'],
            ['s.attributes0', $passive, '&']
        )), 'passives');

        // SpellInfo::CheckShapeshift(): StancesNot is checked first and always wins
        $this->addSpellTab(new SpellList(array(['s.stanceMaskNot', $bit, '&'])), 'notUsable');

        // SpellInfo::CheckShapeshift(): a form without flag 0x1 counts as shifted, which SPELL_ATTR0_NOT_SHAPESHIFT rules out
        // limited to spells a player can learn (not npc, gm or uncategorized), the way the tab's note says
        if (!ShapeshiftForm::isStance($this->form))
            $this->addSpellTab(new SpellList(array(
                ['s.attributes0', SPELL_ATTR0_NOT_SHAPESHIFT, '&'],
                [['s.stanceMask', $bit, '&'], 0],
                ['s.typeCat', [0, -8, -9], '!']
            )), 'blocked');

        if ($applyIds)
        {
            $this->addItemTab($applyIds);
            $this->addNpcTab($applyIds);
        }

        parent::generate();
    }

    private function buildInfobox(SpellList $applying) : array
    {
        $f       = $this->form;
        $colon   = Lang::main('colon');
        $infobox = [];

        $infobox[] = Lang::form('id').$colon.$this->typeId;

        // SpellInfo::CheckShapeshift(): actAsShifted = !(Flags & 1)
        $stance    = ShapeshiftForm::isStance($f);
        $infobox[] = Lang::form('kind').$colon.'[tooltip name=kind]'.Lang::form('kindTip', (int)$stance).'[/tooltip][span class=tip tooltip=kind]'.Lang::form($stance ? 'stance' : 'shapeshift').'[/span]';

        if ($f['flags'] & ShapeshiftForm::FLAG_ONLY_FORM_SPELLS)
            $infobox[] = Lang::form('onlyFormSpells');

        // which classes learn a spell entering the form, and the icon to head the page with
        $classMask = 0;
        foreach ($applying->iterate() as $__)
        {
            if (!in_array($applying->getField('typeCat'), [7, -2]))
                continue;

            $classMask |= $applying->getField('reqClassMask');
            if (!$this->headIcons)
                $this->headIcons = [$applying->getField('iconString')];
        }

        if (!$this->headIcons && !$applying->error)
        {
            $applying->reset();
            $this->headIcons = [$applying->getField('iconString')];
        }

        $cIds = [];
        if ($classMask && ($_ = Lang::getClassString($classMask, $cIds, Lang::FMT_MARKUP)))
        {
            $this->extendGlobalIds(Type::CHR_CLASS, ...$cIds);
            $infobox[] = Util::ucFirst(Lang::form('classes')).$colon.$_;
        }

        // AuraEffect::HandleAuraModShapeshift(): SetPowerType() on entering
        if (($pt = ShapeshiftForm::powerType($this->typeId)) !== null)
            $infobox[] = Lang::form('power').$colon.Lang::spell('powerTypes', $pt);

        // Player::InitDataForForm(): CombatRoundTime replaces the main and off hand attack time
        $infobox[] = Lang::form('attackSpeed').$colon.($f['combatRoundTime'] ? DateTime::formatTimeElapsedFloat((int)$f['combatRoundTime']) : Lang::form('weaponSpeed'));

        // Unit::GetCreatureType(): only a positive CreatureType replaces the race's
        if ($f['creatureType'] > 0)
            $infobox[] = Lang::form('creatureType').$colon.'[url=?npcs='.$f['creatureType'].']'.(Lang::game('ct', (int)$f['creatureType']) ?? '#'.$f['creatureType']).'[/url]';
        else
            $infobox[] = Lang::form('creatureType').$colon.Lang::form('raceType');

        if (ShapeshiftForm::shedsMovementImpair($this->typeId))
            $infobox[] = Lang::form('shedsImpair');

        // Unit::GetModelForForm(): Horde falls back to the Alliance model when it has none of its own
        if ($f['displayIdA'] || $f['displayIdH'])
        {
            $m = [];
            if ($f['displayIdA'])
                $m[] = Lang::form('modelA').$colon.$f['displayIdA'];
            if ($f['displayIdH'] && $f['displayIdH'] != $f['displayIdA'])
                $m[] = Lang::form('modelH').$colon.$f['displayIdH'];

            $infobox[] = Lang::form('models').$colon.implode(', ', $m);
        }

        if ($f['bonusActionBar'])
            $infobox[] = Lang::form('actionBar').$colon.$f['bonusActionBar'];

        if ($f['flags'])
        {
            $fl = '';
            foreach (Util::mask2bits((int)$f['flags']) as $b)
            {
                $v    = 1 << $b;
                $name = Lang::exist('form', 'flagNames', $v) ?? '[span class=q0]'.Lang::form('flagUnused').'[/span]';
                $fl  .= '[li]'.Util::asHex($v).' - '.$name.'[/li]';
            }

            $infobox[] = Lang::form('flags').$colon.Util::asHex((int)$f['flags']).'[ul]'.$fl.'[/ul]';
        }

        return $infobox;
    }

    private function addSpellTab(SpellList $spells, string $key) : void
    {
        if ($spells->error)
            return;

        $this->extendGlobalData($spells->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));

        $this->lvTabs->addListviewTab(new Listview(array(
            'data'       => $spells->getListviewData(),
            'id'         => strtolower($key),
            'name'       => Lang::form($key),
            'note'       => Lang::form('notes', $key),
            'hiddenCols' => $spells->hasSetFields('skillLines') ? null : ['skill']
        ), SpellList::$brickFile));
    }

    private function addItemTab(array $spellIds) : void
    {
        $conditions = [DB::OR];
        for ($i = 1; $i <= 5; $i++)
            $conditions[] = [DB::AND, ['spellTrigger'.$i, SPELL_TRIGGER_LEARN, '!'], ['spellId'.$i, $spellIds]];

        if (($items = new ItemList($conditions))->error)
            return;

        $this->extendGlobalData($items->getJSGlobals(GLOBALINFO_SELF));

        $this->lvTabs->addListviewTab(new Listview(array(
            'data' => $items->getListviewData(),
            'id'   => 'items',
            'name' => Lang::form('items'),
            'note' => Lang::form('notes', 'items')
        ), ItemList::$brickFile));
    }

    // the same sources the spell page's own "Used by" npc tab reads, over every spell entering the form
    private function addNpcTab(array $spellIds) : void
    {
        $conditions = [DB::OR];
        for ($i = 1; $i <= 8; $i++)
            $conditions[] = ['spell'.$i, $spellIds];

        $regex = '\\b('.implode('|', $spellIds).')\\b';

        if ($auras = DB::World()->selectCol('SELECT `entry` FROM creature_template_addon WHERE `auras` REGEXP %s', $regex))
            $conditions[] = ['id', $auras];

        if (self::hasTable('creature_addon') && $spawnAuras = DB::World()->selectCol(
               'SELECT DISTINCT c.`id`
                FROM   creature_addon ca
                JOIN   creature c ON c.`guid` = ca.`guid`
                WHERE  ca.`auras` REGEXP %s',
                $regex
            ))
            $conditions[] = ['id', $spawnAuras];

        $casters = [];
        foreach ($spellIds as $sId)
        {
            foreach (SmartAI::getOwnerOfSpellCast($sId, Type::NPC)[Type::NPC] ?? [] as $npc)
                $casters[$npc] = $npc;

            foreach (LegacyScript::getCommandOwners(LegacyScript::CMD_CAST_SPELL, $sId)[Type::NPC] ?? [] as $npc)
                $casters[$npc] = $npc;
        }

        if ($casters)
            $conditions[] = ['id', array_values($casters)];

        if (($npcs = new CreatureList($conditions))->error)
            return;

        $this->addDataLoader('zones');
        $this->extendGlobalData($npcs->getJSGlobals(GLOBALINFO_SELF));

        $this->lvTabs->addListviewTab(new Listview(array(
            'data' => $npcs->getListviewData(),
            'id'   => 'npcs',
            'name' => Lang::form('npcs'),
            'note' => Lang::form('notes', 'npcs')
        ), CreatureList::$brickFile));
    }
}

?>
