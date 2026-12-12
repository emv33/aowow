<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum CombatRating (Unit.h): bit N of SPELL_AURA_MOD_RATING's MiscValue and row N of gtCombatRatings.dbc.
 * Items never name one: their ItemModType is turned into one or more ratings by
 * Player::_ApplyItemBonuses(). This lists the 25 ids with the item stat types feeding each and the
 * spells naming each; every count leads on to the tab listing them on ?combatrating.
 */
class CombatratingsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'combatratings';
    protected  string $detailPage = AttributeIndex::PAGE_RATING;
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 127];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('combatRatings');

        array_unshift($this->title, $this->h1);

        $auras = AttributeIndex::countSpells()[AttributeIndex::FILTER_RATING];

        $feeds = [];
        for ($cr = 0; $cr <= AttributeIndex::MAX_RATING; $cr++)
            $feeds[$cr] = AttributeIndex::itemModsForRating($cr);

        $onItem = $this->countItems($feeds);

        $data = [];
        for ($cr = 0; $cr <= AttributeIndex::MAX_RATING; $cr++)
        {
            $row = array(
                'id'    => $cr,
                'name'  => Lang::spell('combatRating', $cr),
                'link'  => '?'.$this->detailPage.'='.$cr,
                'mask'  => Util::asHex(1 << $cr),
                'auras' => $this->countCell($auras[$cr] ?? 0, $cr, 'auras')
            );

            if ($feeds[$cr])
            {
                $row['itemMods']     = array_map(fn($m) => [$m, Lang::attribute('itemMod', $m)], $feeds[$cr]);
                $row['items']        = $this->countCell($onItem[Type::ITEM][$cr] ?? 0, $cr, 'items');
                $row['enchantments'] = $this->countCell($onItem[Type::ENCHANTMENT][$cr] ?? 0, $cr, 'enchantments');
            }

            $data[] = $row;
        }

        $this->addAttributeTab($data, ['mask', 'itemmods', 'auras', 'items', 'enchantments']);

        parent::generate();
    }

    /**
     * items and enchantments carrying any of the item stat types that feed a rating, as AttributeIndex::tabs() lists them
     *
     * @return array [Type::ITEM | Type::ENCHANTMENT => [CombatRating => count]]
     */
    private function countItems(array $feeds) : array
    {
        $sel = [];
        foreach ($feeds as $cr => $mods)
            if ($mods)
                $sel[] = 'SUM('.implode(' OR ', array_map(fn($m) => '`'.AttributeIndex::itemModColumn($m).'` > 0', $mods)).') AS `'.$cr.'`';

        if (!$sel)
            return [];

        $result = [];
        foreach ([Type::ITEM, Type::ENCHANTMENT] as $type)
            $result[$type] = array_map('intval', DB::Aowow()->selectRow('SELECT '.implode(', ', $sel).' FROM ::item_stats WHERE `type` = %i', $type) ?: []);

        return $result;
    }
}

?>
