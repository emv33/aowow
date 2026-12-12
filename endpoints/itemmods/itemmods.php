<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum ItemModType (ItemTemplate.h): item_template.stat_typeN and the stat effects of
 * SpellItemEnchantment.dbc. It is the one id space covering every attribute an item can carry, and
 * the only one for those no aura names by MiscValue (attack power, spell power, mp5, ..). This lists
 * its ids with what Player::_ApplyItemBonuses() turns each into and how many items and enchantments
 * carry each; every count leads on to the tab listing them on ?itemmod.
 */
class ItemmodsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'itemmods';
    protected  string $detailPage = AttributeIndex::PAGE_ITEM_MOD;
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 128];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('itemMods');

        array_unshift($this->title, $this->h1);

        [$items, $enchantments] = $this->countCarriers();

        $data = [];
        foreach (AttributeIndex::itemMods() as $mod => $does)
        {
            // [[text, link]]: the stat or ratings it raises link to their own page
            if (isset($does['stat']))
                $effect = [[Lang::game('stats', $does['stat']), '?'.AttributeIndex::PAGE_STAT.'='.$does['stat']]];
            else if (isset($does['cr']))
                $effect = array_map(fn($cr) => [Lang::spell('combatRating', $cr), '?'.AttributeIndex::PAGE_RATING.'='.$cr], $does['cr']);
            else
                $effect = [[Lang::attribute('effects', $does['other']), null]];

            $data[] = array(
                'id'           => $mod,
                'name'         => Lang::attribute('itemMod', $mod),
                'link'         => '?'.$this->detailPage.'='.$mod,
                'effect'       => $effect,
                'ignored'      => ($does['other'] ?? '') == 'deprecated' ? 1 : 0,
                'items'        => $this->countCell(count($items[$mod] ?? []), $mod, 'items'),
                'enchantments' => $this->countCell(count($enchantments[$mod] ?? []), $mod, 'enchantments')
            );
        }

        $this->addAttributeTab($data, ['effect', 'items', 'enchantments']);

        parent::generate();
    }

    /**
     * the items and enchantments carrying each ItemModType, as AttributeIndex::itemModItemConditions() / itemModEnchantmentConditions() find them
     *
     * @return array [[ItemModType => [itemId => 1]], [ItemModType => [enchantmentId => 1]]]
     */
    private function countCarriers() : array
    {
        $cols = [];
        for ($i = 1; $i <= 10; $i++)
            $cols[] = '`statType'.$i.'`, `statValue'.$i.'`';

        $items = [];
        foreach (DB::Aowow()->selectAssoc('SELECT `id`, '.implode(', ', $cols).' FROM ::items') ?: [] as $r)
            for ($i = 1; $i <= 10; $i++)
                if ($r['statValue'.$i])
                    $items[$r['statType'.$i]][$r['id']] = 1;

        // heirlooms: their ScalingStatDistribution names the stat types, when there is a ScalingStatValue to scale them by (only a positive statMod is read)
        $ssdItems = [];
        foreach (DB::Aowow()->selectAssoc('SELECT `id`, `scalingStatDistribution` FROM ::items WHERE `scalingStatDistribution` > 0 AND `scalingStatValue` > 0') ?: [] as $r)
            $ssdItems[$r['scalingStatDistribution']][] = $r['id'];

        foreach (AttributeIndex::itemMods() as $mod => $_)
            if ($mod > 0)
                foreach (AttributeIndex::ssdIdsFor($mod) as $ssd)
                    foreach ($ssdItems[$ssd] ?? [] as $itemId)
                        $items[$mod][$itemId] = 1;

        $enchantments = [];
        foreach (DB::Aowow()->selectAssoc('SELECT `id`, `type1`, `object1`, `type2`, `object2`, `type3`, `object3` FROM ::itemenchantment') ?: [] as $r)
            for ($i = 1; $i <= 3; $i++)
                if ($r['type'.$i] == ENCHANTMENT_TYPE_STAT)
                    $enchantments[$r['object'.$i]][$r['id']] = 1;

        return [$items, $enchantments];
    }
}

?>
