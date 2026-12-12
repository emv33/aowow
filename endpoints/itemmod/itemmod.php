<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * one ItemModType id - see AttributeIndex: what Player::_ApplyItemBonuses() turns it into, and the items and
 * enchantments carrying it
 */
class ItemmodBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeDetail;

    protected  string $pageName   = 'itemmod';
    protected  string $listTitle  = 'itemMods';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 128];

    public int $type = -23;     // no Type:: entry - an enum of the core

    private function attributeName() : string
    {
        return Lang::attribute('itemMod', $this->typeId);
    }

    private function attributeInfobox() : array
    {
        $does  = AttributeIndex::itemMods()[$this->typeId];
        $colon = Lang::main('colon');

        if (isset($does['stat']))
            $effect = '[url=?stat='.$does['stat'].']'.Lang::game('stats', $does['stat']).'[/url]';
        else if (isset($does['cr']))
            $effect = implode(', ', array_map(fn($cr) => '[url=?combatrating='.$cr.']'.Lang::spell('combatRating', $cr).'[/url]', $does['cr']));
        else
            $effect = Lang::attribute('effects', $does['other']);

        $infobox = [Lang::attribute('effect').$colon.$effect];

        if (($does['other'] ?? '') == 'deprecated')
            $infobox[] = Lang::attribute('ignored');

        return $infobox;
    }
}

?>
