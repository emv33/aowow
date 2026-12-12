<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * one CombatRating id - see AttributeIndex: the item stat types feeding it, the spells naming it in an aura
 * and the items and enchantments granting it
 */
class CombatratingBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeDetail;

    protected  string $pageName   = 'combatrating';
    protected  string $listTitle  = 'combatRatings';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 127];

    public int $type = -22;     // no Type:: entry - an enum of the core

    private function attributeName() : string
    {
        return Lang::spell('combatRating', $this->typeId);
    }

    private function attributeInfobox() : array
    {
        $colon   = Lang::main('colon');
        $infobox = [Lang::attribute('mask').$colon.Util::asHex(1 << $this->typeId)];

        // Player::_ApplyItemBonuses(): the item stat types raising this rating
        if ($mods = AttributeIndex::itemModsForRating($this->typeId))
            $infobox[] = Lang::attribute('itemModsFeeding').$colon.implode(', ', array_map(fn($m) => '[url=?itemmod='.$m.']'.Lang::attribute('itemMod', $m).'[/url]', $mods));
        else
            $infobox[] = Lang::attribute('noItemMod');

        return $infobox;
    }
}

?>
