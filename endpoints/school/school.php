<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * one SpellSchools id - see AttributeIndex: the spells of the school and those naming it, the weapons and
 * creatures dealing it, what strengthens it and what resists it
 */
class SchoolBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeDetail;

    protected  string $pageName   = 'school';
    protected  string $listTitle  = 'schools';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 125];

    public int $type = -20;     // no Type:: entry - an enum of the core

    private function attributeName() : string
    {
        return Lang::game('sc', $this->typeId);
    }

    private function attributeInfobox() : array
    {
        $colon = Lang::main('colon');

        $infobox = [Lang::attribute('mask').$colon.Util::asHex(1 << $this->typeId)];

        // what holds the school's resistance: armor for physical (SPELL_SCHOOL_MASK_NORMAL), else the resistance of the same index
        $infobox[] = Lang::attribute('resistance').$colon.($this->typeId ? Lang::game('resistances', $this->typeId) : Lang::attribute('armor'));

        return $infobox;
    }
}

?>
