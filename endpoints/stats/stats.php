<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum Stats (SharedDefines.h): the five base stats, named only as the MiscValue (or MiscValueB) of the
 * stat auras and, on items, through their own ItemModType. This lists the five ids with what refers
 * to each; every count leads on to the tab listing them on ?stat.
 */
class StatsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'stats';
    protected  string $detailPage = AttributeIndex::PAGE_STAT;
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 126];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('stats');

        array_unshift($this->title, $this->h1);

        $mods   = array_map(AttributeIndex::itemModForStat(...), range(0, AttributeIndex::MAX_STAT));
        $auras  = AttributeIndex::countSpells()[AttributeIndex::FILTER_STAT];
        $onItem = AttributeIndex::countItemStats(array_map(AttributeIndex::itemModColumn(...), $mods));

        $data = [];
        foreach ($mods as $s => $mod)
        {
            $col = AttributeIndex::itemModColumn($mod);

            $data[] = array(
                'id'           => $s,
                'name'         => Lang::game('stats', $s),
                'link'         => '?'.$this->detailPage.'='.$s,
                'itemMods'     => [[$mod, Lang::attribute('itemMod', $mod)]],
                'auras'        => $this->countCell($auras[$s] ?? 0, $s, 'auras'),
                'items'        => $this->countCell((int)($onItem[Type::ITEM][$col] ?? 0), $s, 'items'),
                'enchantments' => $this->countCell((int)($onItem[Type::ENCHANTMENT][$col] ?? 0), $s, 'enchantments')
            );
        }

        $this->addAttributeTab($data, ['itemmods', 'auras', 'items', 'enchantments']);

        parent::generate();
    }
}

?>
