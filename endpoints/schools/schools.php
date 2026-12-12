<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum SpellSchools (SharedDefines.h): no table holds the schools, every user stores them as bits of a
 * SpellSchoolMask, a damage type or a resistance column. This lists the seven ids with what deals,
 * strengthens or resists each; every count leads on to the tab listing them on ?school.
 */
class SchoolsBaseResponse extends TemplateResponse implements ICache
{
    use TrAttributeList;

    protected  string $pageName   = 'schools';
    protected  string $detailPage = AttributeIndex::PAGE_SCHOOL;
    protected ?int    $activeTab  = parent::TAB_DATABASE;
    protected  array  $breadcrumb = [0, 125];

    protected function generate() : void
    {
        $this->h1 = Lang::attribute('schools');

        array_unshift($this->title, $this->h1);

        $spell = [];
        $items = [];
        $npcs  = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $spell[] = 'SUM((`schoolMask` & '.(1 << $s).') <> 0) AS `'.$s.'`';
            // a damage range that is set, of this school
            $items[] = 'SUM((`dmgType1` = '.$s.' AND `dmgMax1` > 0) OR (`dmgType2` = '.$s.' AND `dmgMax2` > 0)) AS `'.$s.'`';
            // Creature::dmgSchool, the school of its melee swings
            $npcs[]  = 'SUM(`dmgSchool` = '.$s.') AS `m'.$s.'`';
            if ($s)
                $npcs[] = 'SUM(`resistance'.$s.'` > 0) AS `r'.$s.'`';
        }

        $ofSchool = DB::Aowow()->selectRow('SELECT '.implode(', ', $spell).' FROM ::spell') ?: [];
        $weapons  = DB::Aowow()->selectRow('SELECT '.implode(', ', $items).' FROM ::items') ?: [];
        $npcs     = DB::Aowow()->selectRow('SELECT '.implode(', ', $npcs).' FROM ::creature') ?: [];
        $auras    = AttributeIndex::countSpells()[AttributeIndex::FILTER_SCHOOL];

        $stats = [Stat::getJsonString(Stat::WEAPON_DAMAGE)];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $stats[] = Stat::getJsonString(AttributeIndex::resistStat($s));
            if ($p = AttributeIndex::powerStat($s))
                $stats[] = Stat::getJsonString($p);
        }
        $onItem = AttributeIndex::countItemStats($stats);

        $data = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $res = Stat::getJsonString(AttributeIndex::resistStat($s));
            // physical: +weapon damage in place of spell power
            $pow = Stat::getJsonString(AttributeIndex::powerStat($s) ?? Stat::WEAPON_DAMAGE);

            $row = array(
                'id'              => $s,
                'name'            => Lang::game('sc', $s),
                'link'            => '?'.$this->detailPage.'='.$s,
                'mask'            => Util::asHex(1 << $s),
                'ofSchool'        => $this->countCell((int)($ofSchool[$s] ?? 0), $s, 'ofSchool'),
                'auras'           => $this->countCell($auras[$s] ?? 0, $s, 'auras'),
                'weapons'         => $this->countCell((int)($weapons[$s] ?? 0), $s, 'weapons'),
                'powEnchantments' => $this->countCell((int)($onItem[Type::ENCHANTMENT][$pow] ?? 0), $s, 'powEnchantments'),
                'meleeNpcs'       => $this->countCell((int)($npcs['m'.$s] ?? 0), $s, 'meleeNpcs'),
                'resItems'        => $this->countCell((int)($onItem[Type::ITEM][$res] ?? 0), $s, 'resItems'),
                'resEnchantments' => $this->countCell((int)($onItem[Type::ENCHANTMENT][$res] ?? 0), $s, 'resEnchantments')
            );

            if (AttributeIndex::powerStat($s))
                $row['powItems'] = $this->countCell((int)($onItem[Type::ITEM][$pow] ?? 0), $s, 'powItems');

            if (AttributeIndex::npcResistFilter($s))
                $row['resNpcs'] = $this->countCell((int)($npcs['r'.$s] ?? 0), $s, 'resNpcs');

            $data[] = $row;
        }

        $this->addAttributeTab($data, ['mask', 'ofschool', 'auras', 'weapons', 'powitems', 'powenchantments', 'meleenpcs', 'resitems', 'resenchantments', 'resnpcs']);

        parent::generate();
    }
}

?>
