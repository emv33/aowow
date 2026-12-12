<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum Stats (SharedDefines.h): the five base stats, named only as the MiscValue (or MiscValueB) of the
 * stat auras and, on items, through their own ItemModType. This lists the five ids with what refers
 * to each, every count leading on to the search that finds them.
 */
class StatsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'stats';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 126];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('stats');

        array_unshift($this->title, $this->h1);

        $mods   = array_map(AttributeIndex::itemModForStat(...), range(0, AttributeIndex::MAX_STAT));
        $auras  = AttributeIndex::countSpells()[AttributeIndex::FILTER_STAT];
        $onItem = AttributeIndex::countItemStats(array_map(fn($m) => Stat::getJsonString(AttributeIndex::statForItemMod($m)), $mods));

        $data = [];
        foreach ($mods as $s => $mod)
        {
            $json = Stat::getJsonString(AttributeIndex::statForItemMod($mod));
            $fiCr = Stat::getFilterCriteriumId(AttributeIndex::statForItemMod($mod));

            $data[] = array(
                'id'           => $s,
                'name'         => Lang::game('stats', $s),
                'itemMods'     => [[$mod, Lang::attribute('itemMod', $mod)]],
                'auras'        => self::countCell($auras[$s] ?? 0, '?spells&filter=cr='.AttributeIndex::FILTER_STAT.';crs='.$s.';crv=0'),
                'items'        => self::countCell((int)($onItem[Type::ITEM][$json] ?? 0), AttributeIndex::statFilter('items', $fiCr)),
                'enchantments' => self::countCell((int)($onItem[Type::ENCHANTMENT][$json] ?? 0), AttributeIndex::statFilter('enchantments', $fiCr))
            );
        }

        $this->addAttributeTab($data, ['itemmods', 'auras', 'items', 'enchantments']);

        parent::generate();
    }
}

?>
