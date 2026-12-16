<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * The four id spaces the core uses to name a character attribute. None of them is a table: they
 * are enums in TrinityCore that the game data stores as plain numbers somewhere else.
 *   - SpellSchools (SharedDefines.h)   0..6   a spell's SchoolMask bits, the MiscValue mask of the school auras,
 *                                             the resistance columns of items and creatures (school 0 = armor)
 *   - Stats (SharedDefines.h)          0..4   the MiscValue (or MiscValueB) of the stat auras
 *   - CombatRating (Unit.h)            0..24  bit N of SPELL_AURA_MOD_RATING's MiscValue, the rows of gtCombatRatings.dbc
 *   - ItemModType (ItemTemplate.h)     0..48  item_template.stat_typeN, the stat effects of SpellItemEnchantment.dbc
 *
 * What an ItemModType does once equipped is Player::_ApplyItemBonuses() / Player::ApplyEnchantment();
 * which auras read which MiscValue is AuraEffect / Unit / Player / StatSystem.
 */
class AttributeIndex
{
    public const int MAX_SCHOOL = 6;
    public const int MAX_STAT   = 4;
    public const int MAX_RATING = 24;

    // MiscValue is a SpellSchoolMask
    public const array SCHOOL_AURAS = array(
        SPELL_AURA_MOD_DAMAGE_DONE,                   SPELL_AURA_MOD_DAMAGE_TAKEN,                  SPELL_AURA_MOD_RESISTANCE,                    SPELL_AURA_SCHOOL_IMMUNITY,
        SPELL_AURA_DAMAGE_IMMUNITY,                   SPELL_AURA_SCHOOL_ABSORB,                     SPELL_AURA_MOD_SPELL_CRIT_CHANCE_SCHOOL,      SPELL_AURA_MOD_POWER_COST_SCHOOL_PCT,
        SPELL_AURA_MOD_POWER_COST_SCHOOL,             SPELL_AURA_REFLECT_SPELLS_SCHOOL,             SPELL_AURA_MOD_DAMAGE_PERCENT_DONE,           SPELL_AURA_MOD_BASE_RESISTANCE,
        SPELL_AURA_MOD_DAMAGE_PERCENT_TAKEN,          SPELL_AURA_SPLIT_DAMAGE_PCT,                  SPELL_AURA_MANA_SHIELD,                       SPELL_AURA_MOD_RESISTANCE_PCT,
        SPELL_AURA_MOD_THREAT,                        SPELL_AURA_MOD_HEALING,                       SPELL_AURA_MOD_HEALING_PCT,                   SPELL_AURA_MOD_TARGET_RESISTANCE,
        SPELL_AURA_MOD_HEALING_DONE,                  SPELL_AURA_MOD_HEALING_DONE_PERCENT,          SPELL_AURA_MOD_BASE_RESISTANCE_PCT,           SPELL_AURA_MOD_RESISTANCE_EXCLUSIVE,
        SPELL_AURA_SPLIT_DAMAGE_FLAT,                 SPELL_AURA_MOD_HOT_PCT,                       SPELL_AURA_REDUCE_PUSHBACK,                   SPELL_AURA_MOD_CRIT_DAMAGE_BONUS,
        SPELL_AURA_MOD_SPELL_DAMAGE_OF_STAT_PERCENT,  SPELL_AURA_MOD_RESISTANCE_OF_STAT_PERCENT,    SPELL_AURA_MOD_CRITICAL_THREAT,               SPELL_AURA_MOD_ATTACKER_SPELL_HIT_CHANCE,
        SPELL_AURA_MOD_SCHOOL_CRIT_DMG_TAKEN,         SPELL_AURA_MOD_INCREASES_SPELL_PCT_TO_HIT,    SPELL_AURA_MOD_SPELL_DAMAGE_OF_ATTACK_POWER,  SPELL_AURA_MOD_SPELL_HEALING_OF_ATTACK_POWER,
        SPELL_AURA_MOD_AOE_DAMAGE_AVOIDANCE,          SPELL_AURA_MOD_IMMUNE_AURA_APPLY_SCHOOL,      SPELL_AURA_MOD_IGNORE_TARGET_RESIST,          SPELL_AURA_MOD_SPELL_DAMAGE_FROM_HEALING,
        SPELL_AURA_MOD_TARGET_ABSORB_SCHOOL,          SPELL_AURA_MOD_TARGET_ABILITY_ABSORB_SCHOOL,  SPELL_AURA_MOD_ATTACK_POWER_OF_ARMOR,         SPELL_AURA_MOD_ATTACKER_SPELL_CRIT_CHANCE,
        SPELL_AURA_MOD_WEAPON_CRIT_PERCENT,           SPELL_AURA_MOD_CRITICAL_HEALING_AMOUNT,       SPELL_AURA_SHARE_DAMAGE_PCT,                  SPELL_AURA_MOD_DAMAGE_FROM_CASTER,
        SPELL_AURA_MOD_CREATURE_AOE_DAMAGE_AVOIDANCE, SPELL_AURA_SCHOOL_HEAL_ABSORB
    );

    // MiscValue is a Stats; a negative one means every stat (HandleAuraModStat: < 0, HandleModPercentStat / HandleModTotalPercentStat: -1)
    public const array STAT_AURAS     = [SPELL_AURA_MOD_STAT, SPELL_AURA_MOD_PERCENT_STAT, SPELL_AURA_MOD_TOTAL_STAT_PERCENTAGE];
    // MiscValue is a Stats, read as the source of something else
    public const array STAT_AURAS_SRC = [SPELL_AURA_MOD_SPELL_HEALING_OF_STAT_PERCENT, SPELL_AURA_MOD_MANA_REGEN_FROM_STAT, SPELL_AURA_MOD_RANGED_ATTACK_POWER_OF_STAT_PERCENT, SPELL_AURA_MOD_ATTACK_POWER_OF_STAT_PERCENT];
    // MiscValueB is a Stats ("stat used stored in miscValueB"), MiscValue the school / rating mask it feeds
    public const array STAT_AURAS_B   = [SPELL_AURA_MOD_SPELL_DAMAGE_OF_STAT_PERCENT, SPELL_AURA_MOD_RESISTANCE_OF_STAT_PERCENT, SPELL_AURA_MOD_RATING_FROM_STAT];

    // MiscValue is a mask of 1 << CombatRating
    public const array RATING_AURAS = [SPELL_AURA_MOD_RATING, SPELL_AURA_MOD_RATING_FROM_STAT];

    // ItemModType => what Player::_ApplyItemBonuses() does with it: ['stat' => Stats] | ['cr' => [CombatRating, ..]] | ['other' => key into Lang::attribute('other')]
    private const array ITEM_MODS = array(
        ITEM_MOD_MANA                      => ['other' => 'mana'],
        ITEM_MOD_HEALTH                    => ['other' => 'health'],
        ITEM_MOD_AGILITY                   => ['stat'  => STAT_AGILITY],
        ITEM_MOD_STRENGTH                  => ['stat'  => STAT_STRENGTH],
        ITEM_MOD_INTELLECT                 => ['stat'  => STAT_INTELLECT],
        ITEM_MOD_SPIRIT                    => ['stat'  => STAT_SPIRIT],
        ITEM_MOD_STAMINA                   => ['stat'  => STAT_STAMINA],
        ITEM_MOD_DEFENSE_SKILL_RATING      => ['cr'    => [CR_DEFENSE_SKILL]],
        ITEM_MOD_DODGE_RATING              => ['cr'    => [CR_DODGE]],
        ITEM_MOD_PARRY_RATING              => ['cr'    => [CR_PARRY]],
        ITEM_MOD_BLOCK_RATING              => ['cr'    => [CR_BLOCK]],
        ITEM_MOD_HIT_MELEE_RATING          => ['cr'    => [CR_HIT_MELEE]],
        ITEM_MOD_HIT_RANGED_RATING         => ['cr'    => [CR_HIT_RANGED]],
        ITEM_MOD_HIT_SPELL_RATING          => ['cr'    => [CR_HIT_SPELL]],
        ITEM_MOD_CRIT_MELEE_RATING         => ['cr'    => [CR_CRIT_MELEE]],
        ITEM_MOD_CRIT_RANGED_RATING        => ['cr'    => [CR_CRIT_RANGED]],
        ITEM_MOD_CRIT_SPELL_RATING         => ['cr'    => [CR_CRIT_SPELL]],
        ITEM_MOD_HIT_TAKEN_MELEE_RATING    => ['cr'    => [CR_HIT_TAKEN_MELEE]],
        ITEM_MOD_HIT_TAKEN_RANGED_RATING   => ['cr'    => [CR_HIT_TAKEN_RANGED]],
        ITEM_MOD_HIT_TAKEN_SPELL_RATING    => ['cr'    => [CR_HIT_TAKEN_SPELL]],
        ITEM_MOD_CRIT_TAKEN_MELEE_RATING   => ['cr'    => [CR_CRIT_TAKEN_MELEE]],
        ITEM_MOD_CRIT_TAKEN_RANGED_RATING  => ['cr'    => [CR_CRIT_TAKEN_RANGED]],
        ITEM_MOD_CRIT_TAKEN_SPELL_RATING   => ['cr'    => [CR_CRIT_TAKEN_SPELL]],
        ITEM_MOD_HASTE_MELEE_RATING        => ['cr'    => [CR_HASTE_MELEE]],
        ITEM_MOD_HASTE_RANGED_RATING       => ['cr'    => [CR_HASTE_RANGED]],
        ITEM_MOD_HASTE_SPELL_RATING        => ['cr'    => [CR_HASTE_SPELL]],
        ITEM_MOD_HIT_RATING                => ['cr'    => [CR_HIT_MELEE, CR_HIT_RANGED, CR_HIT_SPELL]],
        ITEM_MOD_CRIT_RATING               => ['cr'    => [CR_CRIT_MELEE, CR_CRIT_RANGED, CR_CRIT_SPELL]],
        ITEM_MOD_HIT_TAKEN_RATING          => ['cr'    => [CR_HIT_TAKEN_MELEE, CR_HIT_TAKEN_RANGED, CR_HIT_TAKEN_SPELL]],
        ITEM_MOD_CRIT_TAKEN_RATING         => ['cr'    => [CR_CRIT_TAKEN_MELEE, CR_CRIT_TAKEN_RANGED, CR_CRIT_TAKEN_SPELL]],
        ITEM_MOD_RESILIENCE_RATING         => ['cr'    => [CR_CRIT_TAKEN_MELEE, CR_CRIT_TAKEN_RANGED, CR_CRIT_TAKEN_SPELL]],
        ITEM_MOD_HASTE_RATING              => ['cr'    => [CR_HASTE_MELEE, CR_HASTE_RANGED, CR_HASTE_SPELL]],
        ITEM_MOD_EXPERTISE_RATING          => ['cr'    => [CR_EXPERTISE]],
        ITEM_MOD_ATTACK_POWER              => ['other' => 'attackPower'],
        ITEM_MOD_RANGED_ATTACK_POWER       => ['other' => 'rangedAttackPower'],
        ITEM_MOD_SPELL_HEALING_DONE        => ['other' => 'deprecated'],
        ITEM_MOD_SPELL_DAMAGE_DONE         => ['other' => 'deprecated'],
        ITEM_MOD_MANA_REGENERATION         => ['other' => 'manaRegen'],
        ITEM_MOD_ARMOR_PENETRATION_RATING  => ['cr'    => [CR_ARMOR_PENETRATION]],
        ITEM_MOD_SPELL_POWER               => ['other' => 'spellPower'],
        ITEM_MOD_HEALTH_REGEN              => ['other' => 'healthRegen'],
        ITEM_MOD_SPELL_PENETRATION         => ['other' => 'spellPenetration'],
        ITEM_MOD_BLOCK_VALUE               => ['other' => 'blockValue']
    );

    // SpellSchools => the Stat holding the matching resistance in ::item_stats and in the item / enchantment filters
    private const array SCHOOL_RESIST_STAT = array(
        SPELL_SCHOOL_NORMAL => Stat::ARMOR,             SPELL_SCHOOL_HOLY   => Stat::HOLY_RESISTANCE,   SPELL_SCHOOL_FIRE   => Stat::FIRE_RESISTANCE,
        SPELL_SCHOOL_NATURE => Stat::NATURE_RESISTANCE, SPELL_SCHOOL_FROST  => Stat::FROST_RESISTANCE,  SPELL_SCHOOL_SHADOW => Stat::SHADOW_RESISTANCE,
        SPELL_SCHOOL_ARCANE => Stat::ARCANE_RESISTANCE
    );

    // SpellSchools => the Stat holding the spell power for that school alone; physical has none
    private const array SCHOOL_POWER_STAT = array(
        SPELL_SCHOOL_HOLY   => Stat::HOLY_SPELL_POWER,   SPELL_SCHOOL_FIRE   => Stat::FIRE_SPELL_POWER,   SPELL_SCHOOL_NATURE => Stat::NATURE_SPELL_POWER,
        SPELL_SCHOOL_FROST  => Stat::FROST_SPELL_POWER,  SPELL_SCHOOL_SHADOW => Stat::SHADOW_SPELL_POWER, SPELL_SCHOOL_ARCANE => Stat::ARCANE_SPELL_POWER
    );

    // the item filter's damage type and the npc filter's melee school, both taking the school as crs
    public const int ITEM_FILTER_DMG_TYPE    = 35;
    public const int NPC_FILTER_MELEE_SCHOOL = 113;
    public const int ENCH_FILTER_WEAPON_DMG  = 34;  // dmg: +weapon damage

    // the npc filter's resistance criteria (holres .. arcres); armor has none, a creature's armor isn't a resistance column
    private const array SCHOOL_NPC_FILTER = [SPELL_SCHOOL_HOLY => 114, SPELL_SCHOOL_FIRE => 115, SPELL_SCHOOL_NATURE => 116, SPELL_SCHOOL_FROST => 117, SPELL_SCHOOL_SHADOW => 118, SPELL_SCHOOL_ARCANE => 119];

    // the spell filter criteria built on spellConditions()
    public const int FILTER_SCHOOL = 156;
    public const int FILTER_STAT   = 157;
    public const int FILTER_RATING = 158;

    public static function itemMods() : array
    {
        return self::ITEM_MODS;
    }

    public static function itemModsForRating(int $cr) : array
    {
        return array_keys(array_filter(self::ITEM_MODS, fn($x) => in_array($cr, $x['cr'] ?? [])));
    }

    public static function itemModForStat(int $stat) : ?int
    {
        return array_find_key(self::ITEM_MODS, fn($x) => ($x['stat'] ?? -1) == $stat);
    }

    // the Stat (g_statToJson numbering) holding an ItemModType: the same number, but for mana
    public static function statForItemMod(int $mod) : int
    {
        return Stat::getIndexFrom(Stat::IDX_ITEM_MOD, (string)$mod);
    }

    public static function resistStat(int $school) : int
    {
        return self::SCHOOL_RESIST_STAT[$school];
    }

    public static function powerStat(int $school) : ?int
    {
        return self::SCHOOL_POWER_STAT[$school] ?? null;
    }

    public static function npcResistFilter(int $school) : ?int
    {
        return self::SCHOOL_NPC_FILTER[$school] ?? null;
    }

    /**
     * spells with an aura effect naming the attribute, as a DBTypeList condition
     *
     * @param  int $filter FILTER_SCHOOL | FILTER_STAT | FILTER_RATING
     * @param  int $id     SpellSchools | Stats | CombatRating
     */
    public static function spellConditions(int $filter, int $id) : array
    {
        $cnd = [DB::OR];
        for ($i = 1; $i <= 3; $i++)
        {
            $aura = 'effect'.$i.'AuraId';
            $mv   = 'effect'.$i.'MiscValue';
            $mvB  = 'effect'.$i.'MiscValueB';

            switch ($filter)
            {
                case self::FILTER_SCHOOL:
                    $cnd[] = [DB::AND, [$aura, self::SCHOOL_AURAS], [$mv, 1 << $id, '&']];
                    break;
                case self::FILTER_STAT:
                    $cnd[] = [DB::AND, [$aura, self::STAT_AURAS],     [DB::OR, [$mv, $id], [$mv, 0, '<']]];
                    $cnd[] = [DB::AND, [$aura, self::STAT_AURAS_SRC], [$mv, $id]];
                    $cnd[] = [DB::AND, [$aura, self::STAT_AURAS_B],   [$mvB, $id]];
                    break;
                case self::FILTER_RATING:
                    $cnd[] = [DB::AND, [$aura, self::RATING_AURAS], [$mv, 1 << $id, '&']];
                    break;
            }
        }

        return $cnd;
    }

    /**
     * one pass over every spell with an aura effect naming a school, stat or rating
     *
     * @return array [FILTER_* => [id => number of spells]]
     */
    public static function countSpells() : array
    {
        $auras = array_merge(self::SCHOOL_AURAS, self::STAT_AURAS, self::STAT_AURAS_SRC, self::STAT_AURAS_B, self::RATING_AURAS);

        $rows = DB::Aowow()->selectAssoc(
           'SELECT `id`, `effect1AuraId`, `effect1MiscValue`, `effect1MiscValueB`, `effect2AuraId`, `effect2MiscValue`, `effect2MiscValueB`, `effect3AuraId`, `effect3MiscValue`, `effect3MiscValueB`
            FROM   ::spell
            WHERE  `effect1AuraId` IN %in OR `effect2AuraId` IN %in OR `effect3AuraId` IN %in',
            $auras, $auras, $auras
        ) ?: [];

        $hits = [self::FILTER_SCHOOL => [], self::FILTER_STAT => [], self::FILTER_RATING => []];
        foreach ($rows as $r)
        {
            for ($i = 1; $i <= 3; $i++)
            {
                $aura = (int)$r['effect'.$i.'AuraId'];
                $mv   = (int)$r['effect'.$i.'MiscValue'];
                $mvB  = (int)$r['effect'.$i.'MiscValueB'];

                if (in_array($aura, self::SCHOOL_AURAS))
                    for ($s = 0; $s <= self::MAX_SCHOOL; $s++)
                        if ($mv & (1 << $s))
                            $hits[self::FILTER_SCHOOL][$s][$r['id']] = 1;

                if (in_array($aura, self::STAT_AURAS))
                {
                    for ($s = 0; $s <= self::MAX_STAT; $s++)
                        if ($mv == $s || $mv < 0)
                            $hits[self::FILTER_STAT][$s][$r['id']] = 1;
                }
                else if (in_array($aura, self::STAT_AURAS_SRC) && $mv >= 0 && $mv <= self::MAX_STAT)
                    $hits[self::FILTER_STAT][$mv][$r['id']] = 1;

                if (in_array($aura, self::STAT_AURAS_B) && $mvB >= 0 && $mvB <= self::MAX_STAT)
                    $hits[self::FILTER_STAT][$mvB][$r['id']] = 1;

                if (in_array($aura, self::RATING_AURAS))
                    for ($c = 0; $c <= self::MAX_RATING; $c++)
                        if ($mv & (1 << $c))
                            $hits[self::FILTER_RATING][$c][$r['id']] = 1;
            }
        }

        return array_map(fn($x) => array_map('count', $x), $hits);
    }

    /**
     * items and enchantments carrying a stat, as the item / enchantment stat filters see them: ::item_stats folds the
     * stats of equip / use spells and of enchantments' spells in with the item's own
     *
     * @return array [Type::ITEM | Type::ENCHANTMENT => [json column => count]]
     */
    public static function countItemStats(array $columns) : array
    {
        $columns = array_values(array_unique(array_filter($columns)));
        if (!$columns)
            return [];

        $sel = implode(', ', array_map(fn($c) => 'SUM(`'.$c.'` > 0) AS `'.$c.'`', $columns));

        $result = [];
        foreach ([Type::ITEM, Type::ENCHANTMENT] as $type)
            $result[$type] = DB::Aowow()->selectRow('SELECT '.$sel.' FROM ::item_stats WHERE `type` = %i', $type) ?: [];

        return $result;
    }

    public const string PAGE_SCHOOL   = 'school';
    public const string PAGE_STAT     = 'stat';
    public const string PAGE_RATING   = 'combatrating';
    public const string PAGE_ITEM_MOD = 'itemmod';

    public static function isValid(string $page, int $id) : bool
    {
        return match ($page)
        {
            self::PAGE_SCHOOL   => $id >= 0 && $id <= self::MAX_SCHOOL,
            self::PAGE_STAT     => $id >= 0 && $id <= self::MAX_STAT,
            self::PAGE_RATING   => $id >= 0 && $id <= self::MAX_RATING,
            self::PAGE_ITEM_MOD => isset(self::ITEM_MODS[$id]),
            default             => false
        };
    }

    // the item / enchantment stat column (::item_stats) an ItemModType is kept in
    public static function itemModColumn(int $mod) : string
    {
        return Stat::getJsonString(self::statForItemMod($mod));
    }

    /**
     * items carrying an ItemModType themselves: one of their stat_typeN with a value, or a ScalingStatDistribution (heirlooms) naming it
     *
     * @return array DBTypeList condition for ItemList
     */
    public static function itemModItemConditions(int $mod) : array
    {
        $cnd = [DB::OR];
        for ($i = 1; $i <= 10; $i++)
            $cnd[] = [DB::AND, ['statType'.$i, $mod], ['statValue'.$i, 0, '!']];

        // ItemList::__construct(): scaling needs both a distribution and a value; initScalingStats() only reads a positive statMod
        if ($mod > 0 && ($ssd = self::ssdIdsFor($mod)))
            $cnd[] = [DB::AND, ['scalingStatDistribution', $ssd], ['scalingStatValue', 0, '>']];

        return $cnd;
    }

    // enchantments with an ENCHANTMENT_TYPE_STAT effect of this ItemModType
    public static function itemModEnchantmentConditions(int $mod) : array
    {
        $cnd = [DB::OR];
        for ($i = 1; $i <= 3; $i++)
            $cnd[] = [DB::AND, ['type'.$i, ENCHANTMENT_TYPE_STAT], ['object'.$i, $mod]];

        return $cnd;
    }

    public static function ssdIdsFor(int $mod) : array
    {
        static $ssd = null;

        if ($ssd === null)
        {
            $ssd = [];
            foreach (DB::Aowow()->selectAssoc('SELECT * FROM ::scalingstatdistribution') ?: [] as $row)
                for ($i = 1; $i <= 10; $i++)
                    if (($row['statMod'.$i] ?? 0) > 0)
                        $ssd[$row['statMod'.$i]][$row['id']] = $row['id'];
        }

        return array_values($ssd[$mod] ?? []);
    }

    /**
     * the [min, max] damage a weapon deals of one school: its main damage (tplDmg*1, scaled for heirlooms) and its bonus damage
     * (dmg*2), each counted when its dmgType is the school
     */
    private static function weaponDamage(ItemList $list, int $school) : ?array
    {
        $min = $max = 0;
        if ($list->getField('dmgType1') == $school)
        {
            $min += $list->getField('tplDmgMin1');
            $max += $list->getField('tplDmgMax1');
        }
        if ($list->getField('dmgType2') == $school)
        {
            $min += $list->getField('dmgMin2');
            $max += $list->getField('dmgMax2');
        }

        return $max > 0 ? [(int)$min, (int)$max] : null;
    }

    /**
     * the lists a page shows for one id, in tab order
     *
     * @return array key => [Type::*, DBTypeList conditions, search url or null, amount columns or null]
     *               amount columns: [row field => [column name, ?getter]]; without a getter the field is read off the list,
     *               a getter returns the amount for the list's current row, a number or a [min, max] range
     */
    public static function tabs(string $page, int $id) : array
    {
        $gt0    = fn(string $col) => [$col, 0, '>'];
        $amount = [Lang::attribute('amount')];

        switch ($page)
        {
            case self::PAGE_SCHOOL:
                $res  = self::resistStat($id);
                $tabs = array(
                    'ofSchool' => [Type::SPELL,       [['schoolMask', 1 << $id, '&']],                                          '?spells&filter=sc='.$id, null],
                    'auras'    => [Type::SPELL,       [self::spellConditions(self::FILTER_SCHOOL, $id)],                         '?spells&filter=cr='.self::FILTER_SCHOOL.';crs='.$id.';crv=0', null],
                    'weapons'  => [Type::ITEM,        [[DB::OR, [DB::AND, ['dmgType1', $id], $gt0('dmgMax1')], [DB::AND, ['dmgType2', $id], $gt0('dmgMax2')]]], '?items&filter=cr='.self::ITEM_FILTER_DMG_TYPE.';crs='.$id.';crv=0', ['schooldmg' => [Lang::attribute('damage'), fn($l) => self::weaponDamage($l, $id)]]]
                );

                if ($pow = self::powerStat($id))
                {
                    $col = Stat::getJsonString($pow);
                    $fi  = Stat::getFilterCriteriumId($pow);
                    $tabs['powItems']        = [Type::ITEM,        [$gt0('is.'.$col)], self::statFilter('items', $fi),        [$col => $amount]];
                    $tabs['powEnchantments'] = [Type::ENCHANTMENT, [$gt0('is.'.$col)], self::statFilter('enchantments', $fi), [$col => $amount]];
                }
                else                                        // physical: +weapon damage, only the enchantment filter searches it
                {
                    $col = Stat::getJsonString(Stat::WEAPON_DAMAGE);
                    $tabs['powEnchantments'] = [Type::ENCHANTMENT, [$gt0('is.'.$col)], self::statFilter('enchantments', self::ENCH_FILTER_WEAPON_DMG), [$col => $amount]];
                }

                $tabs['meleeNpcs'] = [Type::NPC, [['dmgSchool', $id]], '?npcs&filter=cr='.self::NPC_FILTER_MELEE_SCHOOL.';crs='.$id.';crv=0', ['meleedmg' => [Lang::attribute('damage'), fn($l) => array_map(fn($x) => (int)round($x), $l->getBaseStats('melee'))]]];

                $col = Stat::getJsonString($res);
                $fi  = Stat::getFilterCriteriumId($res);
                $tabs['resItems']        = [Type::ITEM,        [$gt0('is.'.$col)], self::statFilter('items', $fi),        [$col => $amount]];
                $tabs['resEnchantments'] = [Type::ENCHANTMENT, [$gt0('is.'.$col)], self::statFilter('enchantments', $fi), [$col => $amount]];

                if ($fi = self::npcResistFilter($id))
                    $tabs['resNpcs'] = [Type::NPC, [$gt0('resistance'.$id)], self::statFilter('npcs', $fi), ['resistance'.$id => $amount]];

                return $tabs;
            case self::PAGE_STAT:
                $mod = self::itemModForStat($id);
                $col = self::itemModColumn($mod);
                $fi  = Stat::getFilterCriteriumId(self::statForItemMod($mod));
                return array(
                    'auras'        => [Type::SPELL,       [self::spellConditions(self::FILTER_STAT, $id)], '?spells&filter=cr='.self::FILTER_STAT.';crs='.$id.';crv=0', null],
                    'items'        => [Type::ITEM,        [$gt0('is.'.$col)],                              self::statFilter('items', $fi),        [$col => $amount]],
                    'enchantments' => [Type::ENCHANTMENT, [$gt0('is.'.$col)],                              self::statFilter('enchantments', $fi), [$col => $amount]]
                );
            case self::PAGE_RATING:
                $tabs = ['auras' => [Type::SPELL, [self::spellConditions(self::FILTER_RATING, $id)], '?spells&filter=cr='.self::FILTER_RATING.';crs='.$id.';crv=0', null]];
                if (!($mods = self::itemModsForRating($id)))
                    return $tabs;

                $cnd  = [DB::OR];
                $fi   = [];
                $cols = [];
                foreach ($mods as $mod)
                {
                    $col   = self::itemModColumn($mod);
                    $cnd[] = $gt0('is.'.$col);
                    $fi[]  = Stat::getFilterCriteriumId(self::statForItemMod($mod));
                    $cols[$col] ??= [Lang::attribute('itemMod', $mod)];
                }

                // a rating raised by one stat type alone needs no name for it
                if (count($cols) == 1)
                    $cols = [key($cols) => $amount];

                // the search only reaches the ratings the client has a criterion for - the "taken" ones have none
                $search = !in_array(null, $fi, true);
                $tabs['items']        = [Type::ITEM,        [$cnd], $search ? self::statFilter('items', ...$fi) : null,        $cols];
                $tabs['enchantments'] = [Type::ENCHANTMENT, [$cnd], $search ? self::statFilter('enchantments', ...$fi) : null, $cols];
                return $tabs;
            case self::PAGE_ITEM_MOD:
                return array(
                    'items'        => [Type::ITEM,        [self::itemModItemConditions($id)],        null, [self::itemModColumn($id) => $amount]],
                    'enchantments' => [Type::ENCHANTMENT, [self::itemModEnchantmentConditions($id)], null, [self::itemModColumn($id) => $amount]]
                );
        }

        return [];
    }

    /**
     * infobox lines leading from an item or enchantment to every ?stat, ?combatrating and ?school tab listing it,
     * read off its ::item_stats row the way AttributeIndex::tabs() reads them
     *
     * @param  int $type Type::ITEM | Type::ENCHANTMENT
     * @return array markup lines
     */
    public static function infoboxBacklinks(int $type, int $typeId) : array
    {
        $row = DB::Aowow()->selectRow('SELECT * FROM ::item_stats WHERE `type` = %i AND `typeId` = %i', $type, $typeId);
        if (!$row)
            return [];

        $has   = fn(string $col) => ($row[$col] ?? 0) > 0;
        $colon = Lang::main('colon');
        $lines = [];

        $stats = [];
        for ($s = 0; $s <= self::MAX_STAT; $s++)
            if ($has(self::itemModColumn(self::itemModForStat($s))))
                $stats[] = '[url=?'.self::PAGE_STAT.'='.$s.']'.Lang::game('stats', $s).'[/url]';

        if ($stats)
            $lines[] = Lang::attribute('stats').$colon.implode(', ', $stats);

        $ratings = [];
        for ($cr = 0; $cr <= self::MAX_RATING; $cr++)
            foreach (self::itemModsForRating($cr) as $mod)
                if ($has(self::itemModColumn($mod)))
                {
                    $ratings[] = '[url=?'.self::PAGE_RATING.'='.$cr.']'.Lang::spell('combatRating', $cr).'[/url]';
                    break;
                }

        if ($ratings)
            $lines[] = Lang::attribute('combatRatings').$colon.implode(', ', $ratings);

        $power = [];
        $res   = [];
        for ($s = 0; $s <= self::MAX_SCHOOL; $s++)
        {
            $link = '[url=?'.self::PAGE_SCHOOL.'='.$s.']'.Lang::game('sc', $s).'[/url]';

            // physical: + weapon damage, which only enchantments are listed for
            $pow = self::powerStat($s) ?? ($type == Type::ENCHANTMENT ? Stat::WEAPON_DAMAGE : null);
            if ($pow && $has(Stat::getJsonString($pow)))
                $power[] = $link;

            if ($has(Stat::getJsonString(self::resistStat($s))))
                $res[] = $link;
        }

        if ($power)
            $lines[] = Lang::attribute('strengthens').$colon.implode(', ', $power);

        if ($res)
            $lines[] = Lang::attribute('resists').$colon.implode(', ', $res);

        return $lines;
    }

    // a filter link for a numeric stat criterion: any value above 0
    public static function statFilter(string $page, int ...$criteria) : string
    {
        $n = count($criteria);
        $url = '?'.$page.'&filter=cr='.implode(':', $criteria).';crs='.implode(':', array_fill(0, $n, 1)).';crv='.implode(':', array_fill(0, $n, 0));

        return $n > 1 ? $url.';ma=1' : $url;
    }
}

trait TrAttributeList
{
    use TrListPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  string $template          = 'list-page-generic';
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    public int $type = 0;                                   // no Type:: entry: the rows are an enum of the core

    // same shape as TrListPage's key, plus the page itself: there is no type or category to tell the pages apart
    public function getCacheKeyComponents() : array
    {
        return array(0, -1, User::$groups, $this->pageName);
    }

    private function addAttributeTab(array $data, array $visibleCols) : void
    {
        $this->redButtons[BUTTON_WOWHEAD] = false;

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $this->lvTabs->addListviewTab(new Listview(array(
            'data'        => $data,
            'id'          => $this->pageName,
            'name'        => $this->h1,
            'visibleCols' => $visibleCols
        ), 'attribute', 'attribute'));
    }

    // [count, link to the tab listing them on the id's own page]
    private function countCell(int $n, int $id, string $key) : array
    {
        return $n ? [$n, '?'.$this->detailPage.'='.$id.'#'.strtolower($key)] : [0];
    }

    protected function generateMetadata(bool $useArticle = true) : void
    {
        $this->metaTags[] = ['property' => 'og:title', 'content' => $this->h1];
        $this->metaTags[] = ['property' => 'og:type',  'content' => 'website'];

        array_unshift($this->metaTags, ['name' => 'keywords', 'content' => [$this->h1, ...Lang::meta('tags', 'generic')]]);

        $this->buildBasicMetadata(Lang::meta('description', 'genList', [$this->h1]));

        $this->buildLdJson();
    }
}

/*
 * one id of one of the four enums: an infobox from the endpoint, then a tab for every list AttributeIndex::tabs() knows for it
 */
trait TrAttributeDetail
{
    use TrDetailPage, TrCache;

    protected  int    $cacheType         = CACHE_TYPE_DETAIL_PAGE;
    protected  int    $requiredViewGroup = U_GROUP_STAFF;
    protected  string $template          = 'detail-page-generic';

    public int $typeId = 0;

    public function __construct(string $id)
    {
        parent::__construct($id);

        $this->typeId = intVal($id);
    }

    abstract private function attributeName() : string;
    abstract private function attributeInfobox() : array;

    protected function generate() : void
    {
        if (!AttributeIndex::isValid($this->pageName, $this->typeId))
            $this->generateNotFound(Lang::attribute($this->listTitle), Lang::attribute('notFound'));

        $this->h1 = $this->attributeName();

        array_unshift($this->title, $this->h1, Lang::attribute($this->listTitle));

        $this->redButtons = [BUTTON_LINKS => false, BUTTON_WOWHEAD => false];

        $colon   = Lang::main('colon');
        $infobox = [Lang::attribute('id').$colon.$this->typeId, ...$this->attributeInfobox()];

        $this->infobox = new InfoboxMarkup($infobox, ['allow' => Markup::CLASS_STAFF, 'dbpage' => true], 'infobox-contents0');

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"], 'tabsRelated', true);

        foreach (AttributeIndex::tabs($this->pageName, $this->typeId) as $key => [$type, $conditions, $search, $amounts])
            $this->addAttributeListTab($key, $type, $conditions, $search, $amounts);

        parent::generate();
    }

    private function addAttributeListTab(string $key, int $type, array $conditions, ?string $search, ?array $amounts) : void
    {
        $list = match ($type)
        {
            Type::SPELL       => new SpellList($conditions),
            Type::ITEM        => new ItemList($conditions),
            Type::ENCHANTMENT => new EnchantmentList($conditions),
            Type::NPC         => new CreatureList($conditions)
        };

        if ($list->error)
            return;

        $note = Lang::exist('attribute', 'notes', $this->pageName.'_'.$key) ?? Lang::attribute('notes', $key);
        if ($search)
            $note .= ' <a href="'.$search.'">'.Lang::attribute('search').'</a>';

        $opts = array(
            'data' => $list->getListviewData(),
            'id'   => strtolower($key),
            'name' => Lang::exist('attribute', 'tabs', $this->pageName.'_'.$key) ?? Lang::attribute('tabs', $key),
            'note' => $note
        );

        // the amount of the attribute each row carries, as a sortable column, largest first
        if ($amounts)
        {
            // a range sorts by its average and shows as "min - max" from <field>Range
            $ranges = [];
            foreach ($list->iterate() as $id => $__)
            {
                foreach ($amounts as $field => $spec)
                {
                    $n = isset($spec[1]) ? $spec[1]($list) : $list->getField($field);
                    if (is_array($n))
                    {
                        $ranges[$field] = true;
                        $opts['data'][$id][$field.'Range'] = $n[0] == $n[1] ? (string)$n[0] : $n[0].' - '.$n[1];
                        $n = ($n[0] + $n[1]) / 2;
                    }

                    if ($n)
                        $opts['data'][$id][$field] = $n;
                }
            }

            $colIds = [];
            foreach ($amounts as $field => [$colName])
            {
                $colId = 'amount-'.$field;

                // the item template has an armor column of its own, hidden by default
                if ($type == Type::ITEM && $field == 'armor')
                    $opts['visibleCols'][] = $colIds[] = 'armor';
                else if (isset($ranges[$field]))
                    $opts['extraCols'][] = '${id: '.Util::toJSON($colIds[] = $colId).', name: '.Util::toJSON($colName).", width: '10%', value: ".Util::toJSON($field).', compute: function(row) { return row['.Util::toJSON($field.'Range').'] || \'\'; }}';
                else
                    $opts['extraCols'][] = '$Listview.funcBox.createSimpleCol('.Util::toJSON($colIds[] = $colId).', '.Util::toJSON($colName).", '10%', ".Util::toJSON($field).')';
            }

            $opts['sort'] = ['-'.$colIds[0], 'name'];
        }

        $addIn = '';
        switch ($type)
        {
            case Type::SPELL:
                $this->extendGlobalData($list->getJSGlobals(GLOBALINFO_SELF | GLOBALINFO_RELATED));
                if (!$list->hasSetFields('skillLines'))
                    $opts['hiddenCols'] = ['skill'];
                break;
            case Type::ENCHANTMENT:
                $this->extendGlobalData($list->getJSGlobals());
                $addIn = 'enchantment';
                break;
            case Type::NPC:
                $this->addDataLoader('zones');
                // no break
            default:
                $this->extendGlobalData($list->getJSGlobals(GLOBALINFO_SELF));
        }

        $this->lvTabs->addListviewTab(new Listview($opts, $list::$brickFile, $addIn));
    }
}

?>
