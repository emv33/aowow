<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum CombatRating (Unit.h): bit N of SPELL_AURA_MOD_RATING's MiscValue and row N of gtCombatRatings.dbc.
 * Items never name one: their ItemModType is turned into one or more ratings by
 * Player::_ApplyItemBonuses(). This lists the 25 ids with the item mods feeding each and the spells
 * naming each, every count leading on to the search that finds them.
 */
class CombatratingsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'combatratings';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 127];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('combatRatings');

        array_unshift($this->title, $this->h1);

        $auras = AttributeIndex::countSpells()[AttributeIndex::FILTER_RATING];

        $feeds = [];
        $cols  = [];
        for ($cr = 0; $cr <= AttributeIndex::MAX_RATING; $cr++)
        {
            $feeds[$cr] = AttributeIndex::itemModsForRating($cr);
            foreach ($feeds[$cr] as $mod)
                $cols[] = Stat::getJsonString(AttributeIndex::statForItemMod($mod));
        }

        $onItem = $this->countItems($feeds);

        $data = [];
        for ($cr = 0; $cr <= AttributeIndex::MAX_RATING; $cr++)
        {
            // the item / enchantment filters search the ones the client has a criterion for - the "taken" ratings have none
            $fiCr = array_filter(array_map(fn($m) => Stat::getFilterCriteriumId(AttributeIndex::statForItemMod($m)), $feeds[$cr]));

            $row = array(
                'id'    => $cr,
                'name'  => Lang::spell('combatRating', $cr),
                'mask'  => Util::asHex(1 << $cr),
                'auras' => self::countCell($auras[$cr] ?? 0, '?spells&filter=cr='.AttributeIndex::FILTER_RATING.';crs='.$cr.';crv=0')
            );

            if ($feeds[$cr])
            {
                $row['itemMods']     = array_map(fn($m) => [$m, Lang::attribute('itemMod', $m)], $feeds[$cr]);
                $row['items']        = self::countCell($onItem[Type::ITEM][$cr] ?? 0, $fiCr ? AttributeIndex::statFilter('items', ...$fiCr) : null);
                $row['enchantments'] = self::countCell($onItem[Type::ENCHANTMENT][$cr] ?? 0, $fiCr ? AttributeIndex::statFilter('enchantments', ...$fiCr) : null);
            }

            $data[] = $row;
        }

        $this->addAttributeTab($data, ['mask', 'itemmods', 'auras', 'items', 'enchantments']);

        parent::generate();
    }

    /**
     * items and enchantments carrying any of the item mods that feed a rating (the ones the filter can find, so the count matches the link)
     *
     * @return array [Type::ITEM | Type::ENCHANTMENT => [CombatRating => count]]
     */
    private function countItems(array $feeds) : array
    {
        $sel = [];
        foreach ($feeds as $cr => $mods)
        {
            $cols = [];
            foreach ($mods as $mod)
            {
                $stat = AttributeIndex::statForItemMod($mod);
                if (Stat::getFilterCriteriumId($stat))
                    $cols[] = '`'.Stat::getJsonString($stat).'` > 0';
            }

            if ($cols)
                $sel[] = 'SUM('.implode(' OR ', $cols).') AS `'.$cr.'`';
        }

        if (!$sel)
            return [];

        $result = [];
        foreach ([Type::ITEM, Type::ENCHANTMENT] as $type)
            $result[$type] = array_map('intval', DB::Aowow()->selectRow('SELECT '.implode(', ', $sel).' FROM ::item_stats WHERE `type` = %i', $type) ?: []);

        return $result;
    }
}

?>
