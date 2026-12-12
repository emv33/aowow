<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum SpellSchools (SharedDefines.h): no table holds the schools, every user stores them as bits of a
 * SpellSchoolMask or as a resistance column. This lists the seven ids with what refers to each, every
 * count leading on to the search that finds them.
 */
class SchoolsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'schools';
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 125];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('schools');

        array_unshift($this->title, $this->h1);

        $bits = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
            $bits[] = 'SUM((`schoolMask` & '.(1 << $s).') <> 0) AS `'.$s.'`';

        $ofSchool = DB::Aowow()->selectRow('SELECT '.implode(', ', $bits).' FROM ::spell') ?: [];
        $auras    = AttributeIndex::countSpells()[AttributeIndex::FILTER_SCHOOL];
        $resists  = AttributeIndex::countItemStats(array_map(fn($s) => Stat::getJsonString(AttributeIndex::resistStat($s)), range(0, AttributeIndex::MAX_SCHOOL)));

        $npcs = [];
        foreach (range(1, AttributeIndex::MAX_SCHOOL) as $s)
            $npcs[$s] = 'SUM(`resistance'.$s.'` > 0) AS `'.$s.'`';
        $npcs = DB::Aowow()->selectRow('SELECT '.implode(', ', $npcs).' FROM ::creature') ?: [];

        $data = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $stat = AttributeIndex::resistStat($s);
            $json = Stat::getJsonString($stat);
            $fiCr = Stat::getFilterCriteriumId($stat);

            $row = array(
                'id'           => $s,
                'name'         => Lang::game('sc', $s),
                'mask'         => Util::asHex(1 << $s),
                'ofSchool'     => self::countCell((int)($ofSchool[$s] ?? 0), '?spells&filter=sc='.$s),
                'auras'        => self::countCell($auras[$s] ?? 0, '?spells&filter=cr='.AttributeIndex::FILTER_SCHOOL.';crs='.$s.';crv=0'),
                'items'        => self::countCell((int)($resists[Type::ITEM][$json] ?? 0), AttributeIndex::statFilter('items', $fiCr)),
                'enchantments' => self::countCell((int)($resists[Type::ENCHANTMENT][$json] ?? 0), AttributeIndex::statFilter('enchantments', $fiCr))
            );

            if ($npcCr = AttributeIndex::npcResistFilter($s))
                $row['npcs'] = self::countCell((int)($npcs[$s] ?? 0), AttributeIndex::statFilter('npcs', $npcCr));

            $data[] = $row;
        }

        $this->addAttributeTab($data, ['mask', 'ofschool', 'auras', 'items', 'enchantments', 'npcs']);

        parent::generate();
    }
}

?>
