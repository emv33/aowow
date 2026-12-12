<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum ItemModType (ItemTemplate.h): item_template.stat_typeN and the stat effects of
 * SpellItemEnchantment.dbc. It is the one id space covering every attribute an item can carry, and
 * the only one for those no aura names by MiscValue (attack power, spell power, mp5, ..). This lists
 * its ids with what Player::_ApplyItemBonuses() turns each into, every count leading on to the
 * search that finds them.
 */
class ItemmodsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'itemmods';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 128];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('itemMods');

        array_unshift($this->title, $this->h1);

        $mods   = AttributeIndex::itemMods();
        $onItem = AttributeIndex::countItemStats(array_map(fn($m) => Stat::getJsonString(AttributeIndex::statForItemMod($m)), array_keys($mods)));

        $data = [];
        foreach ($mods as $mod => $does)
        {
            $stat = AttributeIndex::statForItemMod($mod);
            $json = Stat::getJsonString($stat);
            $fiCr = Stat::getFilterCriteriumId($stat);

            if (isset($does['stat']))
                $effect = Lang::game('stats', $does['stat']);
            else if (isset($does['cr']))
                $effect = Lang::concat(array_map(fn($cr) => Lang::spell('combatRating', $cr), $does['cr']), Lang::CONCAT_NONE);
            else
                $effect = Lang::attribute('effects', $does['other']);

            $data[] = array(
                'id'           => $mod,
                'name'         => Lang::attribute('itemMod', $mod),
                'effect'       => $effect,
                'ignored'      => ($does['other'] ?? '') == 'deprecated' ? 1 : 0,
                'items'        => self::countCell((int)($onItem[Type::ITEM][$json] ?? 0), $fiCr ? AttributeIndex::statFilter('items', $fiCr) : null),
                'enchantments' => self::countCell((int)($onItem[Type::ENCHANTMENT][$json] ?? 0), $fiCr ? AttributeIndex::statFilter('enchantments', $fiCr) : null)
            );
        }

        $this->addAttributeTab($data, ['effect', 'items', 'enchantments']);

        parent::generate();
    }
}

?>
