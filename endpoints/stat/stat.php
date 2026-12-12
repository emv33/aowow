<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * one Stats id - see AttributeIndex: the spells naming it in an aura and the items and enchantments granting it
 */
class StatBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeDetail;

    protected  string $pageName   = 'stat';
    protected  string $listTitle  = 'stats';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 126];

    public int $type = -21;     // no Type:: entry - an enum of the core

    private function attributeName() : string
    {
        return Lang::game('stats', $this->typeId);
    }

    private function attributeInfobox() : array
    {
        $mod = AttributeIndex::itemModForStat($this->typeId);

        return [Lang::attribute('itemModSingle').Lang::main('colon').'[url=?itemmod='.$mod.']'.Lang::attribute('itemMod', $mod).'[/url]'];
    }
}

?>
