<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * enum SpellSchools (SharedDefines.h): no table holds the schools, every user stores them as bits of a
 * SpellSchoolMask, a damage type or a resistance column. This lists the seven ids with what deals,
 * strengthens or resists each, every count leading on to the search that finds them.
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

        $spell = [];
        $items = [];
        $npcs  = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $spell[] = 'SUM((`schoolMask` & '.(1 << $s).') <> 0) AS `'.$s.'`';
            // the item filter's damage type: a damage range that is set, of this school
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

        $stats = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $stats[] = Stat::getJsonString(AttributeIndex::resistStat($s));
            if ($p = AttributeIndex::powerStat($s))
                $stats[] = Stat::getJsonString($p);
        }
        $stats[] = Stat::getJsonString(Stat::WEAPON_DAMAGE);
        $onItem = AttributeIndex::countItemStats($stats);

        $data = [];
        for ($s = 0; $s <= AttributeIndex::MAX_SCHOOL; $s++)
        {
            $res     = AttributeIndex::resistStat($s);
            $resJson = Stat::getJsonString($res);
            $resCr   = Stat::getFilterCriteriumId($res);

            $row = array(
                'id'              => $s,
                'name'            => Lang::game('sc', $s),
                'mask'            => Util::asHex(1 << $s),
                'ofSchool'        => self::countCell((int)($ofSchool[$s] ?? 0), '?spells&filter=sc='.$s),
                'auras'           => self::countCell($auras[$s] ?? 0, '?spells&filter=cr='.AttributeIndex::FILTER_SCHOOL.';crs='.$s.';crv=0'),
                'weapons'         => self::countCell((int)($weapons[$s] ?? 0), '?items&filter=cr='.AttributeIndex::ITEM_FILTER_DMG_TYPE.';crs='.$s.';crv=0'),
                'meleeNpcs'       => self::countCell((int)($npcs['m'.$s] ?? 0), '?npcs&filter=cr='.AttributeIndex::NPC_FILTER_MELEE_SCHOOL.';crs='.$s.';crv=0'),
                'resItems'        => self::countCell((int)($onItem[Type::ITEM][$resJson] ?? 0), AttributeIndex::statFilter('items', $resCr)),
                'resEnchantments' => self::countCell((int)($onItem[Type::ENCHANTMENT][$resJson] ?? 0), AttributeIndex::statFilter('enchantments', $resCr))
            );

            // physical: +weapon damage (ENCHANTMENT_TYPE_DAMAGE, SPELL_AURA_MOD_DAMAGE_DONE on the physical bit); only the enchantment filter searches it
            if (!$s)
                $row['powEnchantments'] = self::countCell((int)($onItem[Type::ENCHANTMENT][Stat::getJsonString(Stat::WEAPON_DAMAGE)] ?? 0), '?enchantments&filter=cr='.AttributeIndex::ENCH_FILTER_WEAPON_DMG.';crs=1;crv=0');
            else if ($pow = AttributeIndex::powerStat($s))
            {
                $powJson = Stat::getJsonString($pow);
                $powCr   = Stat::getFilterCriteriumId($pow);

                $row['powItems']        = self::countCell((int)($onItem[Type::ITEM][$powJson] ?? 0), AttributeIndex::statFilter('items', $powCr));
                $row['powEnchantments'] = self::countCell((int)($onItem[Type::ENCHANTMENT][$powJson] ?? 0), AttributeIndex::statFilter('enchantments', $powCr));
            }

            if ($npcCr = AttributeIndex::npcResistFilter($s))
                $row['resNpcs'] = self::countCell((int)($npcs['r'.$s] ?? 0), AttributeIndex::statFilter('npcs', $npcCr));

            $data[] = $row;
        }

        $this->addAttributeTab($data, ['mask', 'ofschool', 'auras', 'weapons', 'powitems', 'powenchantments', 'meleenpcs', 'resitems', 'resenchantments', 'resnpcs']);

        parent::generate();
    }
}

?>
