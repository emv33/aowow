<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class SpellList extends DBTypeList
{
    use listviewHelper, sourceHelper;

    public const int INTERACTIVE_NONE     = 0;
    public const int INTERACTIVE_EMBEDDED = 1;              // parse combat ratings to %
    public const int INTERACTIVE_FULL     = 2;              // additionaly allow links and hover tooltips

    private const int TOOLTIP_SCALING_NONE    = 0;          // no scaling
    private const int TOOLTIP_SCALING_GENERIC = 1;          // buff duration or cast time scaling
    private const int TOOLTIP_SCALING_LDC     = 2;          // use Level Damage Calculation from gtNPCManaCostScaler.dbc
    private const int TOOLTIP_SCALING_RPPL    = 3;          // use Effect Real Points Per Level for scaling

    public static  int      $type       = Type::SPELL;
    public static  string   $brickFile  = 'spell';
    public static  string   $dataTable  = '::spell';
    public         array    $ranks      = [];
    public        ?ItemList $relItems   = null;
    public static  array    $skillLines = array(
         6 => [ 43,  44,  45,  46,  54,  55,  95, 118, 136, 160, 162, 172, 173, 176, 226, 228, 229, 473], // Weapons
         8 => [293, 413, 414, 415, 433],                                                                  // Armor
         9 => SKILLS_TRADE_SECONDARY,                                                                     // sec. Professions
        10 => [ 98, 109, 111, 113, 115, 137, 138, 139, 140, 141, 313, 315, 673, 759],                     // Languages
        11 => SKILLS_TRADE_PRIMARY                                                                        // prim. Professions
    );

    public const array POWER_DISPLAY_MOD = [1, 10, 1, 1, 1000, 1, 10]; // client magic numbers

    public const array MOD_AURAS                = array(
        SPELL_AURA_ADD_FLAT_MODIFIER,      SPELL_AURA_ADD_PCT_MODIFIER,                 SPELL_AURA_NO_REAGENT_USE,
        SPELL_AURA_ABILITY_PERIODIC_CRIT,  SPELL_AURA_MOD_TARGET_ABILITY_ABSORB_SCHOOL, SPELL_AURA_ABILITY_IGNORE_AURASTATE,
        SPELL_AURA_ALLOW_ONLY_ABILITY,     SPELL_AURA_IGNORE_MELEE_RESET,               SPELL_AURA_ABILITY_CONSUME_NO_AMMO,
        SPELL_AURA_MOD_IGNORE_SHAPESHIFT,  SPELL_AURA_PERIODIC_HASTE,                   SPELL_AURA_OVERRIDE_CLASS_SCRIPTS,
        SPELL_AURA_MOD_DAMAGE_FROM_CASTER, SPELL_AURA_ADD_TARGET_TRIGGER,               SPELL_AURA_IGNORE_COMBAT_RESULT,     /* SPELL_AURA_DUMMY ? */
    );

    public const array SPELLMOD_MSEC            = array(    // a flat modifier of these is a number of milliseconds
        SPELLMOD_DURATION,                  SPELLMOD_CASTING_TIME,                          SPELLMOD_COOLDOWN,                              SPELLMOD_ACTIVATION_TIME,
        SPELLMOD_GLOBAL_COOLDOWN
    );
    public const array SPELLMOD_PCT_POINTS      = array(    // a flat modifier of these adds percentage points (crit / hit / proc / dispel resist chance, sp coefficient)
        SPELLMOD_CRITICAL_CHANCE,           SPELLMOD_RESIST_MISS_CHANCE,                    SPELLMOD_CHANCE_OF_SUCCESS,                     SPELLMOD_RESIST_DISPEL_CHANCE,
        SPELLMOD_BONUS_MULTIPLIER
    );
    public const array SPELLMOD_YARDS           = array(    // a flat modifier of these is a distance
        SPELLMOD_RANGE,                     SPELLMOD_RADIUS
    );

    public const array EFFECTS_SCALING_HEAL     = array(    // as per Unit::SpellHealingBonusDone() calls in TC
        SPELL_EFFECT_HEAL,                  SPELL_EFFECT_HEAL_PCT,                          SPELL_EFFECT_HEAL_MECHANICAL,                   SPELL_EFFECT_HEALTH_LEECH
    );
    public const array EFFECTS_SCALING_DAMAGE   = array(    // as per Unit::SpellDamageBonusDone() calls in TC
        SPELL_EFFECT_SCHOOL_DAMAGE,         SPELL_EFFECT_HEALTH_LEECH,                      SPELL_EFFECT_POWER_BURN
    );
    public const array EFFECTS_LDC_SCALING      = array(
        SPELL_EFFECT_SCHOOL_DAMAGE,         SPELL_EFFECT_DUMMY,                             SPELL_EFFECT_POWER_DRAIN,                       SPELL_EFFECT_HEALTH_LEECH,                      SPELL_EFFECT_HEAL,
        SPELL_EFFECT_WEAPON_DAMAGE,         SPELL_EFFECT_POWER_BURN,                        SPELL_EFFECT_SCRIPT_EFFECT,                     SPELL_EFFECT_NORMALIZED_WEAPON_DMG,             SPELL_EFFECT_FORCE_CAST_WITH_VALUE,
        SPELL_EFFECT_TRIGGER_SPELL_WITH_VALUE,                                              SPELL_EFFECT_TRIGGER_MISSILE_SPELL_WITH_VALUE
    );
    public const array EFFECTS_ITEM_CREATE      = array(
        SPELL_EFFECT_CREATE_ITEM,           SPELL_EFFECT_SUMMON_CHANGE_ITEM,                SPELL_EFFECT_CREATE_RANDOM_ITEM,                SPELL_EFFECT_CREATE_MANA_GEM,                   SPELL_EFFECT_CREATE_ITEM_2
    );
    public const array EFFECTS_TRIGGER          = array(
        SPELL_EFFECT_DUMMY,                 SPELL_EFFECT_TRIGGER_MISSILE,                   SPELL_EFFECT_TRIGGER_SPELL,                     SPELL_EFFECT_FEED_PET,                          SPELL_EFFECT_FORCE_CAST,
        SPELL_EFFECT_FORCE_CAST_WITH_VALUE, SPELL_EFFECT_TRIGGER_SPELL_WITH_VALUE,          SPELL_EFFECT_TRIGGER_MISSILE_SPELL_WITH_VALUE,  SPELL_EFFECT_TRIGGER_SPELL_2,                   SPELL_EFFECT_SUMMON_RAF_FRIEND,
        SPELL_EFFECT_TITAN_GRIP,            SPELL_EFFECT_FORCE_CAST_2,                      SPELL_EFFECT_REMOVE_AURA
    );
    public const array EFFECTS_TEACH            = array(
        SPELL_EFFECT_LEARN_SPELL,           SPELL_EFFECT_LEARN_PET_SPELL                    /*SPELL_EFFECT_UNLEARN_SPECIALIZATION*/
    );
    public const array EFFECTS_MODEL_OBJECT     = array(
        SPELL_EFFECT_TRANS_DOOR,            SPELL_EFFECT_SUMMON_OBJECT_WILD,                SPELL_EFFECT_SUMMON_OBJECT_SLOT1,               SPELL_EFFECT_SUMMON_OBJECT_SLOT2,               SPELL_EFFECT_SUMMON_OBJECT_SLOT3,
        SPELL_EFFECT_SUMMON_OBJECT_SLOT4,   SPELL_EFFECT_DUEL  // aowow - custom: + SPELL_EFFECT_DUEL (upstream PR pending)
    );
    public const array EFFECTS_MODEL_NPC        = array(
        SPELL_EFFECT_SUMMON,                SPELL_EFFECT_SUMMON_PET,                        SPELL_EFFECT_SUMMON_DEMON,                      SPELL_EFFECT_KILL_CREDIT,                       SPELL_EFFECT_KILL_CREDIT2
    );
    public const array EFFECTS_DIRECT_SCALING   = array(    // as per Unit::GetCastingTimeForBonus()
        SPELL_EFFECT_SCHOOL_DAMAGE,         SPELL_EFFECT_ENVIRONMENTAL_DAMAGE,              SPELL_EFFECT_POWER_DRAIN,                       SPELL_EFFECT_HEALTH_LEECH,                      SPELL_EFFECT_POWER_BURN,
        SPELL_EFFECT_HEAL
    );
    public const array EFFECTS_ENCHANTMENT      = array(
        SPELL_EFFECT_ENCHANT_ITEM,          SPELL_EFFECT_ENCHANT_ITEM_TEMPORARY,            SPELL_EFFECT_ENCHANT_HELD_ITEM,                 SPELL_EFFECT_ENCHANT_ITEM_PRISMATIC
    );
    public const array EFFECTS_APPLY_AURA       = array(
        SPELL_EFFECT_APPLY_AURA,            SPELL_EFFECT_PERSISTENT_AREA_AURA,              SPELL_EFFECT_APPLY_AREA_AURA_PARTY,             SPELL_EFFECT_APPLY_AREA_AURA_RAID,
        SPELL_EFFECT_APPLY_AREA_AURA_PET,   SPELL_EFFECT_APPLY_AREA_AURA_FRIEND,            SPELL_EFFECT_APPLY_AREA_AURA_ENEMY,             SPELL_EFFECT_APPLY_AREA_AURA_OWNER
    );

    public const array AURAS_SCALING_HEAL       = array(    // as per Unit::SpellHealingBonusDone() calls in TC (SPELL_AURA_SCHOOL_ABSORB + SPELL_AURA_MANA_SHIELD priest/mage cases are scripted)
        SPELL_AURA_PERIODIC_HEAL,           SPELL_AURA_PERIODIC_LEECH,                      SPELL_AURA_OBS_MOD_HEALTH
    );
    public const array AURAS_SCALING_DAMAGE     = array(    // as per Unit::SpellDamageBonusDone() calls in TC
        SPELL_AURA_PERIODIC_DAMAGE,         SPELL_AURA_PERIODIC_LEECH,                      SPELL_AURA_DAMAGE_SHIELD,                       SPELL_AURA_PROC_TRIGGER_DAMAGE
    );
    public const array AURAS_LDC_SCALING      = array(
        SPELL_AURA_PERIODIC_DAMAGE,         SPELL_AURA_DUMMY,                               SPELL_AURA_PERIODIC_HEAL,                       SPELL_AURA_DAMAGE_SHIELD,                       SPELL_AURA_PROC_TRIGGER_DAMAGE,
        SPELL_AURA_PERIODIC_LEECH,          SPELL_AURA_PERIODIC_MANA_LEECH,                 SPELL_AURA_SCHOOL_ABSORB,                       SPELL_AURA_PERIODIC_TRIGGER_SPELL_WITH_VALUE
    );
    public const array AURAS_ITEM_CREATE        = array(
        SPELL_AURA_CHANNEL_DEATH_ITEM
    );
    public const array AURAS_TRIGGER            = array(
        SPELL_AURA_DUMMY,                   SPELL_AURA_PERIODIC_TRIGGER_SPELL,              SPELL_AURA_PROC_TRIGGER_SPELL,                  SPELL_AURA_PERIODIC_TRIGGER_SPELL_FROM_CLIENT,  SPELL_AURA_ADD_TARGET_TRIGGER,
        SPELL_AURA_PERIODIC_DUMMY,          SPELL_AURA_PERIODIC_TRIGGER_SPELL_WITH_VALUE,   SPELL_AURA_PROC_TRIGGER_SPELL_WITH_VALUE,       SPELL_AURA_CONTROL_VEHICLE,                     SPELL_AURA_LINKED
    );
    public const array AURAS_MODEL_NPC          = array(
        SPELL_AURA_TRANSFORM,               SPELL_AURA_MOUNTED,                             SPELL_AURA_CHANGE_MODEL_FOR_ALL_HUMANOIDS,      SPELL_AURA_X_RAY,
        SPELL_AURA_MOD_FAKE_INEBRIATE
    );
    public const array AURAS_PERIODIC_SCALING   = array(    // as per Unit::GetCastingTimeForBonus()
        SPELL_AURA_PERIODIC_DAMAGE,         SPELL_AURA_PERIODIC_HEAL,                       SPELL_AURA_PERIODIC_LEECH
    );
    public const array AURAS_CAN_PROC           = array(    // as per AuraEffect::HandleProc()
        SPELL_AURA_MOD_CONFUSE,             SPELL_AURA_MOD_FEAR,                            SPELL_AURA_MOD_STUN,                            SPELL_AURA_MOD_ROOT,                            SPELL_AURA_TRANSFORM,
        SPELL_AURA_DUMMY,                   SPELL_AURA_PROC_TRIGGER_SPELL,                  SPELL_AURA_PROC_TRIGGER_SPELL_WITH_VALUE,       SPELL_AURA_PROC_TRIGGER_DAMAGE,                 SPELL_AURA_RAID_PROC_FROM_CHARGE,
        SPELL_AURA_RAID_PROC_FROM_CHARGE_WITH_VALUE
    );

    private array $spellVars   = [];
    private array $refSpells   = [];
    private array $tools       = [];
    private int   $interactive = self::INTERACTIVE_EMBEDDED;
    private int   $charLevel   = MAX_LEVEL;
    private array $scaling     = [];
    private array $parsedText  = [];

    private static array $spellTypes = array(
         6 => 1,
         8 => 2,
        10 => 4
    );

    protected string $queryBase = 'SELECT s.*, s.`id` AS ARRAY_KEY FROM ::spell s';
    protected array  $queryOpts = array(
                        's'   => [['src', 'sr', 'sd', 'sct', 'ic', 'ica']],  //  6: Type::SPELL
                        'nml' => ['j' => ['::spell_search nml ON nml.`id` = s.`id` AND nml.`locale` = DB_LOC_I']],
                        'ic'  => ['j' => ['::icons ic  ON ic.`id`  = s.`iconId`',    true], 's' => ', ic.`name` AS "iconString"'],
                        'ica' => ['j' => ['::icons ica ON ica.`id` = s.`iconIdAlt`', true], 's' => ', ica.`name` AS "iconStringAlt"'],
                        'sr'  => ['j' => ['::spellrange sr ON sr.`id` = s.`rangeId`', true], 's' => ', sr.`rangeMinHostile`, sr.`rangeMinFriend`, sr.`rangeMaxHostile`, sr.`rangeMaxFriend`, sr.`rangeType`, sr.`name_loc0` AS "rangeText_loc0", sr.`name_loc2` AS "rangeText_loc2", sr.`name_loc3` AS "rangeText_loc3", sr.`name_loc4` AS "rangeText_loc4", sr.`name_loc6` AS "rangeText_loc6", sr.`name_loc8` AS "rangeText_loc8"'],
                        'sd'  => ['j' => ['::spellduration sd ON sd.`id` = s.`durationId`', true], 's' => ', IFNULL(sd.`duration`, 0) AS "duration", IFNULL(sd.`durationPerLevel`, 0) AS "durationPerLevel", IFNULL(sd.`maxDuration`, 0) AS "maxDuration"'],
                        'sct' => ['j' => ['::spellcasttimes sct ON sct.`id` = s.`castTimeId`', true], 's' => ', sct.`castTime`, sct.`castTimePerLevel`, sct.`minCastTime`'],
                        'src' => ['j' => ['::source src ON `type` = 6 AND `typeId` = s.`id`', true], 's' => ', `moreType`, `moreTypeId`, `moreZoneId`, `moreMask`, `src1`, `src2`, `src3`, `src4`, `src5`, `src6`, `src7`, `src8`, `src9`, `src10`, `src11`, `src12`, `src13`, `src14`, `src15`, `src16`, `src17`, `src18`, `src19`, `src20`, `src21`, `src22`, `src23`, `src24`']
                    );

    public function __construct(array $conditions = [], array $miscData = [])
    {
        parent::__construct($conditions, $miscData);

        if ($this->error)
            return;

        if (isset($miscData['interactive']))
            $this->interactive = $miscData['interactive'];

        if (isset($miscData['charLevel']))
            $this->charLevel = $miscData['charLevel'];

        // post processing
        $foo = DB::World()->selectCol('SELECT `perfectItemType` FROM skill_perfect_item_template WHERE `spellId` IN %in', $this->getFoundIDs());
        foreach ($this->iterate() as &$_curTpl)
        {
            // required for globals
            if ($idx = $this->canCreateItem())
                foreach ($idx as $i)
                    $foo[] = (int)$_curTpl['effect'.$i.'CreateItemId'];

            for ($i = 1; $i <= 8; $i++)
                if ($_curTpl['reagent'.$i] > 0)
                    $foo[] = (int)$_curTpl['reagent'.$i];

            for ($i = 1; $i <= 2; $i++)
                if ($_curTpl['tool'.$i] > 0)
                    $foo[] = (int)$_curTpl['tool'.$i];

            // ranks
            $this->ranks[$this->id] = $this->getField('rank', true);

            // sources
            for ($i = 1; $i < 25; $i++)
            {
                if ($_ = $_curTpl['src'.$i])
                    $this->sources[$this->id][$i][] = $_;

                unset($_curTpl['src'.$i]);
            }

            // set full masks to 0
            $_curTpl['reqClassMask'] &= ChrClass::MASK_ALL;
            if ($_curTpl['reqClassMask'] == ChrClass::MASK_ALL)
                $_curTpl['reqClassMask'] = 0;

            $_curTpl['reqRaceMask'] &= ChrRace::MASK_ALL;
            if ($_curTpl['reqRaceMask'] == ChrRace::MASK_ALL)
                $_curTpl['reqRaceMask'] = 0;

            // unpack skillLines
            $_curTpl['skillLines'] = [];
            if ($_curTpl['skillLine1'] < 0)
            {
                foreach (Game::$skillLineMask[$_curTpl['skillLine1']] as $idx => [, $skillLineId])
                    if ($_curTpl['skillLine2OrMask'] & (1 << $idx))
                        $_curTpl['skillLines'][] = $skillLineId;
            }
            else if ($sec = $_curTpl['skillLine2OrMask'])
            {
                if ($this->id == 818)                       // and another hack .. basic Campfire (818) has deprecated skill Survival (142) as first skillLine
                    $_curTpl['skillLines'] = [$sec, $_curTpl['skillLine1']];
                else
                    $_curTpl['skillLines'] = [$_curTpl['skillLine1'], $sec];
            }
            else if ($prim = $_curTpl['skillLine1'])
                $_curTpl['skillLines'] = [$prim];

            unset($_curTpl['skillLine1']);
            unset($_curTpl['skillLine2OrMask']);

            // fix missing icons
            $_curTpl['iconString'] = $_curTpl['iconString'] ?: DEFAULT_ICON;

            $this->scaling[$this->id] = self::TOOLTIP_SCALING_NONE;
        }

        if ($foo)
            $this->relItems = new ItemList(array(['i.id', array_unique($foo)]));
    }

    // required for item-comparison
    public function getStatGain() : array
    {
        $data = [];

        foreach ($this->iterate() as $__)
        {
            $data[$this->id] = new StatsContainer();

            foreach ($this->canEnchantmentItem() as $i)
                $data[$this->id]->fromDB(Type::ENCHANTMENT, $this->curTpl['effect'.$i.'MiscValue']);

            // todo: should enchantments be included here...?
            $data[$this->id]->fromSpell($this->curTpl);
        }

        return $data;
    }

    public function getProfilerMods() : array
    {
        // weapon hand check: param: slot, class, subclass, value
        $whCheck = '$function() { var j, w = _inventory.getInventory()[%d]; if (!w[0] || !g_items[w[0]]) { return 0; } j = g_items[w[0]].jsonequip; return (j.classs == %d && (%d & (1 << (j.subclass)))) ? %d : 0; }';

        $data = [];                       // flat gains
        foreach ($this->getStatGain() as $id => $spellData)
        {
            $data[$id] = $spellData->toJson(STAT::FLAG_ITEM | STAT::FLAG_PROFILER, false);

            // apply weapon restrictions
            $this->getEntry($id);
            $class    = $this->getField('equippedItemClass');
            $subClass = $this->getField('equippedItemSubClassMask');
            $slot     = $subClass & 0x5000C ? 18 : 16;
            if ($class != ITEM_CLASS_WEAPON || !$subClass)
                continue;

            foreach ($data[$id] as $key => $amt)
                $data[$id][$key] = [1, 'functionOf', sprintf($whCheck, $slot, $class, $subClass, $amt)];
        }

        // 4 possible modifiers found
        // <statistic> => [0.15, 'functionOf', <funcName:int>]
        // <statistic> => [0.33, 'percentOf', <statistic>]
        // <statistic> => [123, 'add']
        // <statistic> => <value>  ...  as from getStatGain()

        $modXByStat = function (array &$arr, int $srcStat, ?string $destStat, int $pts) : void
        {
            match ($srcStat)
            {
                STAT_STRENGTH  => $arr[$destStat ?: 'str'] = [$pts / 100, 'percentOf', 'str'],
                STAT_AGILITY   => $arr[$destStat ?: 'agi'] = [$pts / 100, 'percentOf', 'agi'],
                STAT_STAMINA   => $arr[$destStat ?: 'sta'] = [$pts / 100, 'percentOf', 'sta'],
                STAT_INTELLECT => $arr[$destStat ?: 'int'] = [$pts / 100, 'percentOf', 'int'],
                STAT_SPIRIT    => $arr[$destStat ?: 'spi'] = [$pts / 100, 'percentOf', 'spi']
            };
        };

        $modXBySchool = function (array &$arr, int $srcStat, string $destStat, array|int $val) : void
        {
            if ($srcStat & (1 << SPELL_SCHOOL_HOLY))
                $arr['hol'.$destStat] = is_array($val) ? $val : [$val / 100, 'percentOf', 'hol'.$destStat];
            if ($srcStat & (1 << SPELL_SCHOOL_FIRE))
                $arr['fir'.$destStat] = is_array($val) ? $val : [$val / 100, 'percentOf', 'fir'.$destStat];
            if ($srcStat & (1 << SPELL_SCHOOL_NATURE))
                $arr['nat'.$destStat] = is_array($val) ? $val : [$val / 100, 'percentOf', 'nat'.$destStat];
            if ($srcStat & (1 << SPELL_SCHOOL_FROST))
                $arr['fro'.$destStat] = is_array($val) ? $val : [$val / 100, 'percentOf', 'fro'.$destStat];
            if ($srcStat & (1 << SPELL_SCHOOL_SHADOW))
                $arr['sha'.$destStat] = is_array($val) ? $val : [$val / 100, 'percentOf', 'sha'.$destStat];
            if ($srcStat & (1 << SPELL_SCHOOL_ARCANE))
                $arr['arc'.$destStat] = is_array($val) ? $val : [$val / 100, 'percentOf', 'arc'.$destStat];
        };

        $jsonStat = function (int $statId) : string
        {
            return match ($statId)
            {
                STAT_STRENGTH  => Stat::getJsonString(Stat::STRENGTH),
                STAT_AGILITY   => Stat::getJsonString(Stat::AGILITY),
                STAT_STAMINA   => Stat::getJsonString(Stat::STAMINA),
                STAT_INTELLECT => Stat::getJsonString(Stat::INTELLECT),
                STAT_SPIRIT    => Stat::getJsonString(Stat::SPIRIT)
            };
        };

        foreach ($this->iterate() as $id => $__)
        {
            // Shaman - Spirit Weapons (16268) (parry is normaly stored in g_statistics)
            // i should recurse into SPELL_EFFECT_LEARN_SPELL and apply SPELL_EFFECT_PARRY from there
            if ($id == 16268)
            {
                $data[$id]['parrypct'] = [5, 'add'];
                continue;
            }

            if (!($this->getField('attributes0') & SPELL_ATTR0_PASSIVE))
                continue;

            for ($i = 1; $i < 4; $i++)
            {
                $pts      = $this->calculateAmountForCurrent($i)[1];
                $mv       = $this->getField('effect'.$i.'MiscValue');
                $mvB      = $this->getField('effect'.$i.'MiscValueB');
                $au       = $this->getField('effect'.$i.'AuraId');
                $class    = $this->getField('equippedItemClass');
                $subClass = $this->getField('equippedItemSubClassMask');


                /*  ISSUE!
                    mods formated like ['<statName>' => [<points>, 'percentOf', '<statName>']] are applied as multiplier and not
                    as a flat value (that is equal to the percentage, like they should be). So the stats-table won't show the actual deficit
                */

                switch ($au)
                {
                    case SPELL_AURA_MOD_RESISTANCE_PCT:
                    case SPELL_AURA_MOD_BASE_RESISTANCE_PCT:
                        // Armor only if explicitly specified only affects armor from equippment
                        if ($mv == (1 << SPELL_SCHOOL_NORMAL))
                            $data[$id]['armor'] = [$pts / 100, 'percentOf', ['armor', 0]];
                        else if ($mv)
                            $modXBySchool($data[$id], $mv, 'res', $pts);
                        break;
                    case SPELL_AURA_MOD_RESISTANCE_OF_STAT_PERCENT:
                        // Armor only if explicitly specified
                        if ($mv == (1 << SPELL_SCHOOL_NORMAL))
                            $data[$id]['armor'] = [$pts / 100, 'percentOf', $jsonStat($mvB)];
                        else if ($mv)
                            $modXBySchool($data[$id], $mv, 'res', [$pts / 100, 'percentOf', $jsonStat($mvB)]);
                        break;
                    case SPELL_AURA_MOD_TOTAL_STAT_PERCENTAGE:
                        if ($mv > -1)                       // one stat
                            $modXByStat($data[$id], $mv, null, $pts);
                        else if ($mv < 0)                   // all stats
                            for ($iMod = ITEM_MOD_AGILITY; $iMod <= ITEM_MOD_STAMINA; $iMod++)
                                if ($idx = Stat::getIndexFrom(Stat::IDX_ITEM_MOD, $iMod))
                                    if ($key = Stat::getJsonString($idx))
                                        $data[$id][$key] = [$pts / 100, 'percentOf', $key];
                        break;
                    case SPELL_AURA_MOD_SPELL_DAMAGE_OF_STAT_PERCENT:
                        $mv = $mv ?: SPELL_MAGIC_SCHOOLS;
                        $modXBySchool($data[$id], $mv, 'spldmg', [$pts / 100, 'percentOf', $jsonStat($mvB)]);
                        break;
                    case SPELL_AURA_MOD_RANGED_ATTACK_POWER_OF_STAT_PERCENT:
                        $modXByStat($data[$id], $mv, 'rgdatkpwr', $pts);
                        break;
                    case SPELL_AURA_MOD_ATTACK_POWER_OF_STAT_PERCENT:
                        $modXByStat($data[$id], $mv, 'mleatkpwr', $pts);
                        break;
                    case SPELL_AURA_MOD_SPELL_HEALING_OF_STAT_PERCENT:
                        $modXByStat($data[$id], $mv, 'splheal', $pts);
                        break;
                    case SPELL_AURA_MOD_MANA_REGEN_FROM_STAT:
                        $modXByStat($data[$id], $mv, 'manargn', $pts);
                        break;
                    case SPELL_AURA_MOD_MANA_REGEN_INTERRUPT:
                        $data[$id]['icmanargn'] = [$pts / 100, 'percentOf', 'oocmanargn'];
                        break;
                    case SPELL_AURA_MOD_SPELL_CRIT_CHANCE:
                    case SPELL_AURA_MOD_SPELL_CRIT_CHANCE_SCHOOL:
                        $mv = $mv ?: SPELL_MAGIC_SCHOOLS;
                        $modXBySchool($data[$id], $mv, 'splcritstrkpct', [$pts, 'add']);
                        if (($mv & SPELL_MAGIC_SCHOOLS) == SPELL_MAGIC_SCHOOLS)
                            $data[$id]['splcritstrkpct'] = [$pts, 'add'];
                        break;
                    case SPELL_AURA_MOD_ATTACK_POWER_OF_ARMOR:
                        $data[$id]['mleatkpwr'] = [1 / $pts, 'percentOf', 'fullarmor'];
                        $data[$id]['rgdatkpwr'] = [1 / $pts, 'percentOf', 'fullarmor'];
                        break;
                    case SPELL_AURA_MOD_WEAPON_CRIT_PERCENT:
                        if ($class < 1 || ($class == ITEM_CLASS_WEAPON && ($subClass & 0x5000C)))
                            $data[$id]['rgdcritstrkpct'] = [1, 'functionOf', sprintf($whCheck, 18, $class, $subClass, $pts)];
                            // $data[$id]['rgdcritstrkpct'] = [$pts, 'add'];
                        if ($class < 1 || ($class == ITEM_CLASS_WEAPON && ($subClass & 0xA5F3)))
                            $data[$id]['mlecritstrkpct'] = [1, 'functionOf', sprintf($whCheck, 16, $class, $subClass, $pts)];
                            // $data[$id]['mlecritstrkpct'] = [$pts, 'add'];
                        break;
                    case SPELL_AURA_MOD_PARRY_PERCENT:
                        $data[$id]['parrypct'] = [$pts, 'add'];
                        break;
                    case SPELL_AURA_MOD_DODGE_PERCENT:
                        $data[$id]['dodgepct'] = [$pts, 'add'];
                        break;
                    case SPELL_AURA_MOD_BLOCK_PERCENT:
                        $data[$id]['blockpct'] = [$pts, 'add'];
                        break;
                    case SPELL_AURA_MOD_INCREASE_ENERGY_PERCENT:
                        if ($mv == POWER_HEALTH)
                            $data[$id]['health'] = [$pts / 100, 'percentOf', 'health'];
                        else if ($mv == POWER_ENERGY)
                            $data[$id]['energy'] = [$pts / 100, 'percentOf', 'energy'];
                        else if ($mv == POWER_MANA)
                            $data[$id]['mana']   = [$pts / 100, 'percentOf', 'mana'];
                        else if ($mv == POWER_RAGE)
                            $data[$id]['rage']   = [$pts / 100, 'percentOf', 'rage'];
                        else if ($mv == POWER_RUNIC_POWER)
                            $data[$id]['runic']  = [$pts / 100, 'percentOf', 'runic'];
                        break;
                    case SPELL_AURA_MOD_INCREASE_HEALTH_PERCENT:
                        $data[$id]['health'] = [$pts / 100, 'percentOf', 'health'];
                        break;
                    case SPELL_AURA_MOD_BASE_HEALTH_PCT:    // only Tauren - Endurance (20550) ... if you are looking for something elegant, look away!
                        $data[$id]['health'] = [$pts / 100, 'functionOf', '$(x) => g_statistics.combo[x.classs][x.level][5]'];
                        break;
                    case SPELL_AURA_MOD_SHIELD_BLOCKVALUE_PCT:
                        $data[$id]['block'] = [$pts / 100, 'percentOf', 'block'];
                        break;
                    case SPELL_AURA_MOD_CRIT_PCT:
                        $data[$id]['mlecritstrkpct'] = [$pts, 'add'];
                        $data[$id]['rgdcritstrkpct'] = [$pts, 'add'];
                        $data[$id]['splcritstrkpct'] = [$pts, 'add'];
                        break;
                    case SPELL_AURA_MOD_SPELL_DAMAGE_OF_ATTACK_POWER:
                        $mv = $mv ?: SPELL_MAGIC_SCHOOLS;
                        $modXBySchool($data[$id], $mv, 'spldmg', [$pts / 100, 'percentOf', 'mleatkpwr']);
                        break;
                    case SPELL_AURA_MOD_SPELL_HEALING_OF_ATTACK_POWER:
                        $data[$id]['splheal'] = [$pts / 100, 'percentOf', 'mleatkpwr'];
                        break;
                    case SPELL_AURA_MOD_ATTACK_POWER_PCT:   // ingame only melee..?
                        $data[$id]['mleatkpwr'] = [$pts / 100, 'percentOf', 'mleatkpwr'];
                        break;
                    case SPELL_AURA_MOD_HEALTH_REGEN_PERCENT:
                        $data[$id]['healthrgn'] = [$pts / 100, 'percentOf', 'healthrgn'];
                        break;
                }
            }
        }

        return $data;
    }

    // halper
    public function getReagentsForCurrent() : array
    {
        $data = [];

        for ($i = 1; $i <= 8; $i++)
            if ($this->curTpl['reagent'.$i] > 0 && $this->curTpl['reagentCount'.$i])
                $data[$this->curTpl['reagent'.$i]] = [$this->curTpl['reagent'.$i], $this->curTpl['reagentCount'.$i]];

        return $data;
    }

    public function getToolsForCurrent() : array
    {
        if ($this->tools)
            return $this->tools;

        $tools = [];
        for ($i = 1; $i <= 2; $i++)
        {
            // TotemCategory
            if ($_ = $this->curTpl['toolCategory'.$i])
            {
                $tc = DB::Aowow()->selectRow('SELECT * FROM ::totemcategory WHERE `id` = %i', $_);
                $tools[$i + 2] = array(
                    'id'   => $_,
                    'name' => Util::localizedString($tc, 'name'));
            }

            // Tools
            if (($iId = $this->curTpl['tool'.$i]) && $this->relItems?->getEntry($iId))
                $tools[$i] = array(
                    'itemId'  => $iId,
                    'name'    => $this->relItems->getField('name', true),
                    'quality' => $this->relItems->getField('quality')
                );
        }

        return $this->tools = array_values($tools);
    }

    public function getModelInfo(int $spellId = 0, int $effIdx = 0) : array
    {
        $displays = $results = [];

        foreach ($this->iterate() as $id => $__)
        {
            if ($spellId && $spellId != $id)
                continue;

            for ($i = 1; $i < 4; $i++)
            {
                if ($spellId && $effIdx && $effIdx != $i)
                    continue;

                $effMV = $this->curTpl['effect'.$i.'MiscValue'];
                if (!$effMV)
                    continue;

                // GO Model from MiscVal
                if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_MODEL_OBJECT))
                {
                    if (isset($displays[Type::OBJECT][$id]))
                        $displays[Type::OBJECT][$id][0][] = $i;
                    else
                        $displays[Type::OBJECT][$id] = [[$i], $effMV];
                }
                // NPC Model from MiscVal
                else if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_MODEL_NPC) || in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_MODEL_NPC))
                {
                    if (isset($displays[Type::NPC][$id]))
                        $displays[Type::NPC][$id][0][] = $i;
                    else
                        $displays[Type::NPC][$id] = [[$i], $effMV];
                }
                // Shapeshift
                else if ($this->curTpl['effect'.$i.'AuraId'] == SPELL_AURA_MOD_SHAPESHIFT)
                {
                    $subForms = array(
                        892  => [892,  29407, 29406, 29408, 29405],         // Cat - NE
                        8571 => [8571, 29410, 29411, 29412],                // Cat - Tauren
                        2281 => [2281, 29413, 29414, 29416, 29417],         // Bear - NE
                        2289 => [2289, 29415, 29418, 29419, 29420, 29421]   // Bear - Tauren
                    );

                    if ($st = DB::Aowow()->selectRow('SELECT *, `displayIdA` AS "model1", `displayIdH` AS "model2" FROM ::shapeshiftforms WHERE `id` = %i', $effMV))
                    {
                        foreach ([1, 2] as $j)
                            if (isset($subForms[$st['model'.$j]]))
                                $st['model'.$j] = $subForms[$st['model'.$j]][array_rand($subForms[$st['model'.$j]])];

                        $results[$id][$i] = array(
                            'type'         => Type::NPC,
                            'creatureType' => $st['creatureType'],
                            'displayId'    => $st['model2'] ? $st['model'.rand(1, 2)] : $st['model1'],
                            'displayName'  => Lang::game('st', $effMV)
                        );
                    }
                }
            }
        }

        if (!empty($displays[Type::NPC]))
        {
            $nModels = new CreatureList(array(['id', array_column($displays[Type::NPC], 1)]));
            foreach ($nModels->iterate() as $nId => $__)
            {
                foreach ($displays[Type::NPC] as $srcId => [$indizes, $npcId])
                {
                    if ($npcId == $nId)
                    {
                        foreach ($indizes as $idx)
                        {
                            $res = array(
                                'type'        => Type::NPC,
                                'typeId'      => $nId,
                                'displayId'   => $nModels->getRandomModelId(),
                                'displayName' => $nModels->getField('name', true)
                            );

                            if ($nModels->getField('humanoid'))
                                $res['humanoid'] = 1;

                            $results[$srcId][$idx] = $res;
                        }
                    }
                }
            }
        }

        if (!empty($displays[Type::OBJECT]))
        {
            $oModels = new GameObjectList(array(['id', array_column($displays[Type::OBJECT], 1)]));
            foreach ($oModels->iterate() as $oId => $__)
            {
                foreach ($displays[Type::OBJECT] as $srcId => [$indizes, $objId])
                {
                    if ($objId == $oId)
                    {
                        foreach ($indizes as $idx)
                        {
                            $results[$srcId][$idx] = array(
                                'type'        => Type::OBJECT,
                                'typeId'      => $oId,
                                'displayId'   => $oModels->getField('displayId'),
                                'displayName' => $oModels->getField('name', true)
                            );
                        }
                    }
                }
            }
        }

        if ($spellId && $effIdx)
            return $results[$spellId][$effIdx] ?? [];

        if ($spellId)
            return $results[$spellId] ?? [];

        return $results;
    }

    private function createRangesForCurrent() : string
    {
        if (!$this->curTpl['rangeMaxHostile'])
            return '';

        if (($this->curTpl['attributes3'] & SPELL_ATTR3_DONT_DISPLAY_RANGE) || $this->replacesAutohit())
            return '';

        if ($this->curTpl['rangeType'] == SPELL_RANGE_MELEE)
            return Lang::spell('meleeRange');

        if ($this->curTpl['rangeMaxHostile'] >= 50000)
            return Lang::spell('unlimRange');

        $enemyMin    = $this->curTpl['rangeMinHostile'];
        $enemyMax    = $this->curTpl['rangeMaxHostile'];
        $friendlyMax = $this->curTpl['rangeMaxFriend'];

        if ($this->curTpl['rangeType'] == SPELL_RANGE_RANGED)
            $enemyMin += 5;                                 // MELEE_RANGE_MIN

        // minRange exists; show as range
        if ($enemyMin)
            return Lang::spell('range', [$enemyMin.'-'.$enemyMax]);

        // friend and hostile differ; do color - single-line display non-standard. keep for now
        if ($enemyMax != $friendlyMax)
            return Lang::spell('range', ['<span class="q10">'.$enemyMax.'</span>-<span class="q2">'.$friendlyMax. '</span>']);

        // <empty>      SPELL_RANGE_DUAL(ENEMY, ranges)
        // <cost>       SPELL_RANGE_DUAL(FRIEND, ranges)

        // default case
        return Lang::spell('range', [$enemyMax]);
    }

    public function createPowerCostForCurrent() : string
    {
        $str = '';

        $pt   = $this->curTpl['powerType'];
        $pc   = $this->curTpl['powerCost'] / (self::POWER_DISPLAY_MOD[$pt] ?? 1);
        $pcp  = $this->curTpl['powerCostPercent'];
        $pps  = $this->curTpl['powerPerSecond'] / (self::POWER_DISPLAY_MOD[$pt] ?? 1);
        $pcpl = $this->curTpl['powerCostPerLevel'];

        // some potion effects have this set, but it's not displayed by client (or enforced by core)
        // decomp client doesn't explicitly check for POWER_HAPPINESS
        if ($pt == POWER_HAPPINESS)
            return '';

        if ($pt == POWER_RUNE && ($rCost = ($this->curTpl['powerCostRunes'] & 0x333)))
        {   // Blood 2|1 - Unholy 2|1 - Frost 2|1
            $runes = [];

            for ($i = 0; $i < 3; $i++)
            {
                if ($rCost & 0x3)
                    $runes[] = Lang::spell('powerCostRunes', $i, [$rCost & 0x3]);

                $rCost >>= 4;
            }

            return implode(' ', $runes);
        }

        // one spell (62522) has both set and seems to treat them both as flat values added together..?
        if ($pcp > 0)                                       // power cost: pct over static
            $str .= $pcp."% ".Lang::spell('pctCostOf', [mb_strtolower(Lang::spell('powerTypes', $pt))]);
        else if ($pc > 0 || $pps > 0 || $pcpl > 0)
        {
            if ($this->curTpl['attributes0'] & SPELL_ATTR0_LEVEL_DAMAGE_CALCULATION)
            {
                $str .= '<!--pts'.$this->curTpl['baseLevel'].':'.$pc.'-->';
                if ($this->scaling[$this->id] < self::TOOLTIP_SCALING_LDC)
                    $this->scaling[$this->id] = self::TOOLTIP_SCALING_LDC;
            }

            if (Lang::exist('spell', 'powerCost', $pt))
                $str .= Lang::spell('powerCost', $pt,   intVal($pps > 0), [$pc, $pps]);
            else
                $str .= Lang::spell('powerDisplayCost', intVal($pps > 0), [$pc, Lang::spell('powerTypes', $pt), $pps]);
        }

        // append level cost (todo (low): work in as scaling cost)
        if ($pcpl > 0)
            $str .= Lang::spell('costPerLevel', [$pcpl]);

        return $str;
    }

    public function createCastTimeForCurrent(bool $forTooltip = true) : string
    {
        if ($forTooltip && ($this->curTpl['effect1Id'] == SPELL_EFFECT_TRADE_SKILL || ($this->curTpl['attributes0'] & SPELL_ATTR0_PASSIVE)))
            return '';

        if ($forTooltip && ($this->curTpl['effect1Id'] == SPELL_EFFECT_ATTACK))
            return '';

        $ct   = $this->curTpl['castTime'];
        $mct  = $this->curTpl['minCastTime'];
        $ctpl = $this->curTpl['castTimePerLevel'];
        $max  = $this->curTpl['maxLevel'] ?: MAX_LEVEL;
        $base = $this->curTpl['baseLevel'];
        $lvl  = clamp($this->charLevel, $base, $max);

        $time = $this->curTpl['castTime'] + ($ctpl * (min($max, $lvl) - $base));
        if ($time < $this->curTpl['minCastTime'])
            $time = $this->curTpl['minCastTime'];

        if ($this->curTpl['attributes0'] & SPELL_ATTR0_REQ_AMMO)
            $time += 500;                                   // SPELL_RANGED_CAST_TIME_EXTRA_MS

        // enable modifying cast time via js
        if ($time > 0)
        {
            if (!$forTooltip)
                return DateTime::formatTimeElapsedFloat($time);

            $timeStr = Lang::formatTime($time, 'spell', 'castTime');

            if ($ctpl && $ct > $mct && $max > $base)
            {
                $ctMax   = intval(($ct - $mct) / $ctpl) + $base;
                $modStr  = '<!--ppl'.$base.':'.abs($ctMax).':'.($this->curTpl['castTime'] / 1000).':'.floor($ctpl / 10).'-->$1';
                $timeStr = preg_replace('/\b(\d)/', $modStr, $timeStr);

                if ($this->scaling[$this->id] < self::TOOLTIP_SCALING_GENERIC)
                    $this->scaling[$this->id] = self::TOOLTIP_SCALING_GENERIC;
            }

            return $timeStr;
        }

        if ($this->isChanneledSpell())
            return Lang::spell('channeled');

        if ($time < 0)
            return Lang::spell('castTime', 0);

        if ($this->replacesAutoHit())
            return Lang::spell('onNextMelee');

        // not possible? Would require a SpellCastTimesEntry with -500ms
        if ($this->curTpl['attributes0'] & SPELL_ATTR0_REQ_AMMO)
            return Lang::spell('onNextRanged');

        if (!$this->curTpl['powerType'] && $this->curTpl['powerCost'] > 0)
            return Lang::spell('castTime', 0);              // SPELL_CAST_TIME_INSTANT

        return Lang::spell('instantPhys');
    }

    private function createCooldownForCurrent() : string
    {
        if ($this->curTpl['attributes6'] & SPELL_ATTR6_DONT_DISPLAY_COOLDOWN)
            return '';

        if ($cd = max($this->curTpl['recoveryTime'], $this->curTpl['recoveryCategory']))
            return Lang::formatTime($cd, 'spell', 'cooldown');

        return '';
    }

    // formulae base from TC
    private function calculateAmountForCurrent(int $effIdx, ?string $op = null, ?int $oparg = null, int $nTicks = 1) : array
    {
        $level    = $this->charLevel;
        $maxBase  = 0;
        $rppl     = $this->getField('effect'.$effIdx.'RealPointsPerLevel');
        $maxLvl   = $this->getField('maxLevel');
        $baseLvl  = $this->getField('baseLevel');
        $spellLvl = $this->getField('spellLevel');
        $LDCEffs  = $this->canLevelDamageScale();
        $modMin   =
        $modMax   = null;
        $scaling  = self::TOOLTIP_SCALING_NONE;

        [$min, $max] = $this->getEffectAmount($effIdx);

        $min *= $nTicks;
        $max *= $nTicks;

        if ($op !== null && $oparg !== null)
        {
            eval("\$min  = $min  $op $oparg;");
            eval("\$max  = $max  $op $oparg;");
            eval("\$rppl = $rppl $op $oparg;");
        }

        // note: on TC RPPL scaling takes precedence over Level Damage Scaling
        if ($rppl)
        {
            if ($level > $maxLvl && $maxLvl > 0)
                $level = $maxLvl;
            else if ($level < $baseLvl)
                $level = $baseLvl;

            if (!$this->getField('attributes0') & SPELL_ATTR0_PASSIVE)
                $level -= $spellLvl;

            $maxBase += (int)(($level - $baseLvl) * $rppl);
            $maxBase *= $nTicks;

            // since the number in the tooltip is always(?) positive, depending on the sign of the base amount, the rppl may need to be inverted
            $pplTotal = floor($rppl * 100 * $nTicks);
            if ($pplTotal < 0 && $min < 0)
                $pplTotal *= -1;

            $modMin = '<!--ppl'.$baseLvl.':'.($maxLvl ?: $level).':'.abs(floor($min)).':'.$pplTotal.'-->';
            $modMax = '<!--ppl'.$baseLvl.':'.($maxLvl ?: $level).':'.abs(ceil($max)).':'.$pplTotal.'-->';

            $scaling = self::TOOLTIP_SCALING_RPPL;
        }
        else if ($this->getField('attributes0') & SPELL_ATTR0_LEVEL_DAMAGE_CALCULATION && in_array($effIdx, $LDCEffs) && $spellLvl)
        {
            $modMin = '<!--pts'.$spellLvl.':'.abs(floor($min)).'-->';
            $modMax = '<!--pts'.$spellLvl.':'.abs(ceil($max)).'-->';

            $scaling = self::TOOLTIP_SCALING_LDC;
        }

        return [$min + $maxBase, $max + $maxBase, $modMin, $modMax, $scaling];
    }


    public function getEffectAmount(int $effIdx) : ?array
    {
        $base = $this->getField('effect'.$effIdx.'BasePoints');
        $add  = $this->getField('effect'.$effIdx.'DieSides');

        return array(
            $add ? $base + 1 : $base,
            $add + $base
        );
    }


    public function canCreateItem() : array
    {
        $idx = [];
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_ITEM_CREATE) || in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_ITEM_CREATE))
                if ($this->curTpl['effect'.$i.'CreateItemId'] > 0)
                    $idx[] = $i;

        return $idx;
    }

    public function canTriggerSpell() : array
    {
        $idx = [];
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_TRIGGER) || in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_TRIGGER))
                if ($this->curTpl['effect'.$i.'AuraId'] == SPELL_AURA_DUMMY || $this->curTpl['effect'.$i.'TriggerSpell'] > 0 || ($this->curTpl['effect'.$i.'Id'] == SPELL_EFFECT_TITAN_GRIP && $this->curTpl['effect'.$i.'MiscValue'] > 0))
                    $idx[] = $i;

        return $idx;
    }

    public function canProc() : array
    {
        $idx = [];
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_CAN_PROC))
                $idx[] = $i;

        return $idx;
    }

    public function canTeachSpell() : array
    {
        $idx = [];
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_TEACH))
                if ($this->curTpl['effect'.$i.'TriggerSpell'] > 0)
                    $idx[] = $i;

        return $idx;
    }

    public function canEnchantmentItem() : array
    {
        $idx = [];
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_ENCHANTMENT))
                $idx[] = $i;

        return $idx;
    }

    public function canLevelDamageScale() : array
    {
        $idx = [];
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_LDC_SCALING) || in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_LDC_SCALING))
                $idx[] = $i;

        return $idx;
    }

    public function isChanneledSpell() : bool
    {
        return $this->curTpl['attributes1'] & (SPELL_ATTR1_CHANNELED_1 | SPELL_ATTR1_CHANNELED_2);
    }

    public function replacesAutoHit() : bool
    {
        return $this->curTpl['attributes0'] & (SPELL_ATTR0_ON_NEXT_SWING | SPELL_ATTR0_ON_NEXT_SWING_2);
    }

    public function isScalableHealingSpell() : bool
    {
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_SCALING_HEAL) || in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_SCALING_HEAL))
                return true;

        return false;
    }

    public function isScalableDamagingSpell() : bool
    {
        for ($i = 1; $i < 4; $i++)
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellList::EFFECTS_SCALING_DAMAGE) || in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_SCALING_DAMAGE))
                return true;

        return false;
    }

    public function periodicEffectsMask() : int
    {
        $effMask = 0x0;

        for ($i = 1; $i < 4; $i++)
            if ($this->curTpl['effect'.$i.'Periode'] > 0)
                $effMask |= 1 << ($i - 1);

        return $effMask;
    }


    /**********************/
    /* SpellText renderer */
    /**********************/

    // oooo..kaaayy.. parsing text in 6 or 7 easy steps
    public function parseText(string $property = 'description', int $level = MAX_LEVEL, ?int $interactive = null) : array
    {
        /*
            documentation .. sort of .. updated with https://docs.google.com/spreadsheets/d/1B8clv9zgnXij_spRhRArj7MdRotl0QpD3AjcQ-CCPFA
            generally everything is case insensitive (unless stated otherwise)

            precedence:
                ${}.x - formulas; .x is optional; x:[0-9] .. max-precision of a floatpoint-result; default: 0
                ()    - regular use for function-like calls
                $<>   - variables
                $?[]  - conditionals ... like $?condition[true][false];

            operations:
                $abs(a)            -
                $ceil(a)           -
                $floor(a)          -
                $min(a, b)         -
                $max(a, b)         -
                $gt(a, b)          - a > b
                $lt(a, b)          - a < b
                $gte(a, b)         - a >= b
                $lte(a, b)         - a <= b
                $eq(a, b)          - a == b
                $cond(a, b, c)     - a ? b : c
                $clamp(a, low, hi) -

            variables: (rounding... >5 up?)
                $str        - Strength Attribute
                $agi        - Agility Attribute
                $sta        - Stamina Attribute
                $int        - Intellect Attribute
                $spi        - Spirit Attribute
                $m|M[1-3]   - BasePoints + (m:1 / M:DieSides) (updated with spell mods)
                $a[1-3]     - Spell_C_GetSpellRadius
                $d          - Spell_C_GetSpellDuration; appended timeShorthand; interpret "0" as "until canceled"
                $c          - Spell_C_GetManaCost
                $p          - Spell_C_GetManaCostPerSecond
                $x[1-3]     - m_effectChainTargets; (aka MaxAffectedTargets)
                $t[1-3]     - m_effectAuraPeriod
                $h          - m_procChance
                $n          - m_procCharges
                $b[1-3]     - m_effectPointsPerCombo
                $u          - m_cumulativeAura; (aka StackAmount)
                $v          - m_maxTargetLevel
                $e[1-3]     - m_effectAmplitude; (aka EffectValueMultiplier)
                $i          - m_maxTargets; (aka MaxAffectedTargets)
                $f[1-3]     - m_effectChainAmplitude; (aka DamageMultiplier)
                $q[1-3]     - m_effectMiscValue
                $ap / $AP   - atkpwr (base / total) (UNIT_FIELD_ATTACK_POWER / += UNIT_FIELD_ATTACK_POWER_MODS[0] + UNIT_FIELD_ATTACK_POWER_MODS[1] * (UNIT_FIELD_ATTACK_POWER_MULTIPLIER + 1.0))
                $rap / $RAP - rngatkpwr (base / total) (UNIT_FIELD_RANGED_ATTACK_POWER / += UNIT_FIELD_RANGED_ATTACK_POWER_MODS[0] + UNIT_FIELD_RANGED_ATTACK_POWER_MODS[1] * (UNIT_FIELD_RANGED_ATTACK_POWER_MULTIPLIER + 1.0))
                $mwb / $MWB - raw equipped mainhand weapon damage (min / max)
                $owb / $OWB - raw equipped offhand weapon damage (min / max)
                $rwb / $RWB - raw equipped ranged weapon damage (min / max)
                $mw / $MW   - effective mainhand weapon damage (min / max) (as per UNIT_FIELD_*)
                $ow / $OW   - effective offhand weapon damage (min / max) (as per UNIT_FIELD_*)
                $rw / $RW   - effective ranged weapon damage (min / max) (as per UNIT_FIELD_*)
                $ar         - armor value
                $mws        - effective mainhand weapon swing time (as per UNIT_FIELD_*)
                $ows        - effective offhand weapon swing time (as per UNIT_FIELD_*)
                $rws        - effective ranged weapon swing time (as per UNIT_FIELD_*)
                $pl         - PlayerLevel (UNIT_FIELD_LEVEL)
                $hnd        - CGUnit_C__IsTwoHanded ? 2.0 : 1.0;
                $sp         - GetModDamageDonePos
                $sph        - > Holy
                $spfi       - > Fire
                $spn        - > Nature
                $spfr       - > Frost
                $sps        - > Shadow
                $spa        - > Arcane
                $bh         - Bonus Healing
                $ph         - GetModDamageDonePct PHYSICAL + HOLY (as float; tested as broken?)
                $pfi        - > + FIRE (as float; tested as broken?)
                $pn         - > + NATURE (as float; tested as broken?)
                $pfr        - > + FROST (as float; tested as broken?)
                $ps         - > + SHADOW (as float; tested as broken?)
                $pa         - > + ARCANE (as float; tested as broken?)
                $pbh        - %-HealingBonus (as float; tested as broken?)
                $pbhd       - %-Healing Done (as float; tested as broken?)
                $bc[1-3]    - m_effectBonusCoefficient; (aka BonusMultiplier)

            replacements
                $g          - QuestParserGenderConditional $Gmale:female;
                $l          - SpellParserPluralConditional LastValue-Switch; last value as condition $ltrue:false;
                $o[1-3]     - TotalAmount (for periodic auras)
                $s[1-3]     - BasePoints + DieSides (static value); (display as Range, if applicable?)
                $r[1-3]     - SpellRange (hostile)
                $z          - GetHomebindAreaId

            not mentioned in google sheet but still present
                $PlayerName - <caster name>

            deviations from standard procedures
                division    - example: $/10;2687s1 => $2687s1/10
                            - also:    $61829/5;s1 => $61829s1/5
        */

        // required by meta tag generator: page wants interactive elements, but meta tags shouldn't contain interactive strings. Both are sourced from the same spell instance
        if (is_int($interactive))
            $this->interactive = $interactive;

        $this->charLevel = $level;

        // step -1: already handled?
        if (isset($this->parsedText[$this->id][$property][Lang::getLocale()->value][$this->charLevel][$this->interactive]))
            return $this->parsedText[$this->id][$property][Lang::getLocale()->value][$this->charLevel][$this->interactive];

        // step 0: get text
        $data = $this->getField($property, true);
        if (empty($data) || $data == "[]")                  // empty tooltip shouldn't be displayed anyway
            return ['', [], false];

        // step 1: if the text is supplemented with text-variables, get and replace them
        if ($this->prepareDescriptionVariables())
            foreach ($this->spellVars[$this->id] as $k => $sv)
                $data = str_replace('$<'.$k.'>', $sv, $data);

        // step 2: resolving conditions
        // aura- or spell-conditions cant be resolved for our purposes, so force them to false for now (todo (low): strg+f "know" in aowowPower.js ^.^)

        $relSpells = [];
        $data = $this->handleConditions($data, $relSpells, true);

        // step 3: unpack formulas ${ .. }.X
        $data = $this->handleFormulas($data, true);

        // step 4: find and eliminate regular variables
        $data = $this->handleVariables($data, true);

        // step 5: variable-dependent variable-text
        // special case $lONE:ELSE[:ELSE2]; or $|ONE:ELSE[:ELSE2];
        while (preg_match('/([\d\.]+)([^\d]*)(\$[l|]:*)([^:]*):([^;]*);/i', $data, $m))
        {
            $plurals = explode(':', $m[5]);
            $replace = '';

            if (count($plurals) == 2)                       // special case: ruRU
            {
                switch (substr($m[1], -1))                  // check last digit of number
                {
                    case 1:
                        // but not 11 (teen number)
                        if (!in_array($m[1], [11]))
                        {
                            $replace = $m[4];
                            break;
                        }
                    case 2:
                    case 3:
                    case 4:
                        // but not 12, 13, 14 (teen number) [11 is passthrough]
                        if (!in_array($m[1], [11, 12, 13, 14]))
                        {
                            $replace = $plurals[0];
                            break;
                        }
                        break;
                    default:
                        $replace = $plurals[1];
                }

            }
            else
                $replace = ($m[1] == 1 ? $m[4] : $plurals[0]);

            $data = str_ireplace($m[1].$m[2].$m[3].$m[4].':'.$m[5].';', $m[1].$m[2].$replace, $data);
        }

        // step 6: HTMLize
        // colors
        $data = preg_replace('/\|cff([a-f0-9]{6})(.+?)\|r/i', '<span style="color: #$1;">$2</span>', $data);

        // line endings
        $data = strtr($data, ["\r" => '', "\n" => '<br />']);

        // cache result
        $this->parsedText[$this->id][$property][Lang::getLocale()->value][$this->charLevel][$this->interactive] = [$data, $relSpells, $this->scaling[$this->id]];

        return [$data, $relSpells, $this->scaling[$this->id]];
    }

    private function dfnText(string $tooltip, string $text) : string
    {
        if ($this->interactive < self::INTERACTIVE_EMBEDDED)
            return $text;

        return sprintf(Util::$dfnString, $tooltip, $text);
    }

    private function prepareDescriptionVariables() : bool
    {
        if ($this->curTpl['spellDescriptionVariableId'] <= 0)
            return false;

        if (!empty($this->spellVars[$this->id]))
            return true;

        $spellVars = DB::Aowow()->SelectCell('SELECT `vars` FROM ::spellvariables WHERE `id` = %i', $this->curTpl['spellDescriptionVariableId']);
        foreach (explode("\n", $spellVars) as $sv)
            if (preg_match('/\$(\w*\d*)=(.*)/i', trim($sv), $m))
                $this->spellVars[$this->id][$m[1]] = $m[2];

            // replace self-references
            do
            {
                $finished = true;
                foreach ($this->spellVars[$this->id] as $k => $sv)
                {
                    if (!preg_match('/\$<(\w*\d*)>/i', $sv, $m))
                        continue;

                    $this->spellVars[$this->id][$k] = str_replace('$<'.$m[1].'>', '${'.$this->spellVars[$this->id][$m[1]].'}', $sv);
                    $finished = false;
                }
            }
            while (!$finished);

            return true;
    }

    private function resolveEvaluation(string $formula) : string
    {
        // see Traits in javascript locales

        $PlayerName     = Lang::main('name');
        $pl    = $PL    = /* playerLevel set manually ? $this->charLevel : */ $this->dfnText('LANG.level', Lang::game('level'));
        $ap    = $AP    = $this->dfnText('LANG.traits.atkpwr[0]',    Lang::spell('traitShort', 'atkpwr'));
        $rap   = $RAP   = $this->dfnText('LANG.traits.rgdatkpwr[0]', Lang::spell('traitShort', 'rgdatkpwr'));
        $sp    = $SP    = $this->dfnText('LANG.traits.splpwr[0]',    Lang::spell('traitShort', 'splpwr'));
        $spa   = $SPA   = $this->dfnText('LANG.traits.arcsplpwr[0]', Lang::spell('traitShort', 'arcsplpwr'));
        $spfi  = $SPFI  = $this->dfnText('LANG.traits.firsplpwr[0]', Lang::spell('traitShort', 'firsplpwr'));
        $spfr  = $SPFR  = $this->dfnText('LANG.traits.frosplpwr[0]', Lang::spell('traitShort', 'frosplpwr'));
        $sph   = $SPH   = $this->dfnText('LANG.traits.holsplpwr[0]', Lang::spell('traitShort', 'holsplpwr'));
        $spn   = $SPN   = $this->dfnText('LANG.traits.natsplpwr[0]', Lang::spell('traitShort', 'natsplpwr'));
        $sps   = $SPS   = $this->dfnText('LANG.traits.shasplpwr[0]', Lang::spell('traitShort', 'shasplpwr'));
        $bh    = $BH    = $this->dfnText('LANG.traits.splheal[0]',   Lang::spell('traitShort', 'splheal'));
        $spi   = $SPI   = $this->dfnText('LANG.traits.spi[0]',       Lang::spell('traitShort', 'spi'));
        $sta   = $STA   = $this->dfnText('LANG.traits.sta[0]',       Lang::spell('traitShort', 'sta'));
        $str   = $STR   = $this->dfnText('LANG.traits.str[0]',       Lang::spell('traitShort', 'str'));
        $agi   = $AGI   = $this->dfnText('LANG.traits.agi[0]',       Lang::spell('traitShort', 'agi'));
        $int   = $INT   = $this->dfnText('LANG.traits.int[0]',       Lang::spell('traitShort', 'int'));
        $ar    = $AR    = $this->dfnText('LANG.traits.armor[0]',     Lang::item('cat', ITEM_CLASS_ARMOR, 0));

        $ph    = $PH    = $this->dfnText('Pct Holy Damage',            'PH');
        $pfi   = $PFI   = $this->dfnText('Pct Fire Damage',            'PFI');
        $pn    = $PN    = $this->dfnText('Pct Nature Damage',          'PN');
        $pfr   = $PFR   = $this->dfnText('Pct Frost Damage',           'PFR');
        $ps    = $PS    = $this->dfnText('Pct Shadow Damage',          'PS');
        $pa    = $PA    = $this->dfnText('Pct Arcane Damage',          'PA');
        $pbh   = $PBH   = $this->dfnText('LANG.traits.splheal[0]',     'PBH');
        $pbhd  = $PBHD  = $this->dfnText('Pct Healing Done',           'PBHD');

        $HND   = $hnd   = $this->dfnText('[Hands required by weapon]', 'HND'); // todo (med): localize this one
        $MWS   = $mws   = $this->dfnText('LANG.traits.mlespeed[0]',    'MWS');
        $OWS   = $ows   = $this->dfnText('LANG.traits.mlespeed[0]',    'OWS'); // todo (med): denote offhand
        $RWS   = $rws   = $this->dfnText('LANG.traits.rgdspeed[0]',    'RWS');
        // final character dmg
        $mw             = $this->dfnText('LANG.traits.mledmgmin[0]',   'mw');
        $MW             = $this->dfnText('LANG.traits.mledmgmax[0]',   'MW');
        $ow             = $this->dfnText('LANG.traits.mledmgmin[0]',   'ow'); // todo (med): denote offhand
        $OW             = $this->dfnText('LANG.traits.mledmgmax[0]',   'OW'); // todo (med): denote offhand
        $rw             = $this->dfnText('LANG.traits.rgddmgmin[0]',   'rw');
        $RW             = $this->dfnText('LANG.traits.rgddmgmax[0]',   'RW');
        // raw weapon dmg
        $mwb            = $this->dfnText('LANG.traits.mledmgmin[0]',   'mwb');
        $MWB            = $this->dfnText('LANG.traits.mledmgmax[0]',   'MWB');
        $owb            = $this->dfnText('LANG.traits.mledmgmin[0]',   'owb'); // todo (med): denote offhand
        $OWB            = $this->dfnText('LANG.traits.mledmgmax[0]',   'OWB'); // todo (med): denote offhand
        $rwb            = $this->dfnText('LANG.traits.rgddmgmin[0]',   'rwb');
        $RWB            = $this->dfnText('LANG.traits.rgddmgmax[0]',   'RWB');

        $abs   = $ABS   = fn($a)         => abs($a);
        $ceil  = $CEIL  = fn($a)         => ceil($a);
        $floor = $FLOOR = fn($a)         => floor($a);
        $min   = $MIN   = fn($a, $b)     => min($a, $b);
        $max   = $MAX   = fn($a, $b)     => max($a, $b);
        $gt    = $GT    = fn($a, $b)     => $a > $b;
        $lt    = $LT    = fn($a, $b)     => $a < $b;
        $gte   = $GTE   = fn($a, $b)     => $a >= $b;
        $lte   = $LTE   = fn($a, $b)     => $a <= $b;
        $eq    = $EQ    = fn($a, $b)     => $a == $b;
        $cond  = $COND  = fn($a, $b, $c) => $a ? $b : $c;
        $clamp = $CLAMP = fn($a, $b, $c) => clamp($a, $b, $c);

        if (preg_match_all('/\$\w+\b/i', $formula, $vars))
        {

            $evalable = true;

            foreach ($vars[0] as $var)                      // oh lord, forgive me this sin .. but is_callable seems to bug out and function_exists doesn't find lambda-functions >.<
            {
                $var = substr($var, 1);

                if (isset($$var))
                {
                    $eval = eval('return @$'.$var.';');     // attention: error suppression active here (will be logged anyway)
                    if (getType($eval) == 'object')
                        continue;
                    else if (is_numeric($eval))
                        continue;
                }
                else
                    $$var = '<UNK: $'.$var.'>';

                $evalable = false;
                break;
            }

            if (!$evalable)
            {
                // can't eval constructs because of strings present. replace constructs with strings
                $abs   = $ABS   = $this->dfnText('ABS(<span class=\'q1\'>a</span>)', 'ABS');
                $ceil  = $CEIL  = $this->dfnText('CEIL(<span class=\'q1\'>a</span>)', 'CEIL');
                $floor = $FLOOR = $this->dfnText('FLOOR(<span class=\'q1\'>a</span>)', 'FLOOR');
                $min   = $MIN   = $this->dfnText('MIN(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)', 'MIN');
                $max   = $MAX   = $this->dfnText('MAX(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)', 'MAX');
                $cond  = $COND  = $this->dfnText('COND(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>, <span class=\'q1\'>c</span>)<br /> <span class=\'q1\'>a</span> ? <span class=\'q1\'>b</span> : <span class=\'q1\'>c</span>', 'COND');
                $gt    = $GT    = $this->dfnText('GT(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)<br /> <span class=\'q1\'>a</span> > <span class=\'q1\'>b</span>', 'GT');
                $lt    = $LT    = $this->dfnText('LT(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)<br /> <span class=\'q1\'>a</span> < <span class=\'q1\'>b</span>', 'LT');
                $gte   = $GTE   = $this->dfnText('GTE(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)<br /> <span class=\'q1\'>a</span> >= <span class=\'q1\'>b</span>', 'GTE');
                $lte   = $LTE   = $this->dfnText('LTE(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)<br /> <span class=\'q1\'>a</span> <= <span class=\'q1\'>b</span>', 'LTE');
                $eq    = $EQ    = $this->dfnText('EQ(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>)<br /> <span class=\'q1\'>a</span> == <span class=\'q1\'>b</span>', 'EQ');
                $cond  = $COND  = $this->dfnText('COND(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>, <span class=\'q1\'>c</span>)<br /> <span class=\'q1\'>a</span> ? <span class=\'q1\'>b</span> : <span class=\'q1\'>c</span>', 'COND');
                $clamp = $CLAMP = $this->dfnText('CLAMP(<span class=\'q1\'>a</span>, <span class=\'q1\'>b</span>, <span class=\'q1\'>c</span>)', 'CLAMP');
             // $pl    = $PL    = $this->dfnText('LANG.level', 'PL');

                // space out operators for better readability
                $formula = preg_replace('/(\+|-|\*|\/)/', ' \1 ', $formula);

                // note the " !
                return eval('return "('.$formula.')";');
            }
            else
                return eval('return '.$formula.';');
        }

        // since this function may be called recursively, there are cases, where the already evaluated string is tried to be evaled again, throwing parse errors
        // todo (med): also quit, if we replaced vars with non-interactive text
        if (strstr($formula, '</dfn>') || strstr($formula, '<!--'))
            return $formula;

        // hm, minor eval-issue. eval doesnt understand two operators without a space between them (eg. spelll: 18126)
        $formula = preg_replace('/(\+|-|\*|\/)(\+|-|\*|\/)/i', '\1 \2', $formula);

        // there should not be any letters without a leading $
        try { $formula =  eval('return '.$formula.';'); }
        // but there can be if we are non-interactive
        catch (\Throwable $e) { }

        return $formula;
    }

    // a variables structure is pretty .. flexile. match in steps
    private function matchVariableString(string $varString, ?int &$len = 0) : ?array
    {
        $op     = null;
        $oparg  = null;
        $lookup = null;
        $var    = null;
        $effIdx = null;
        $switch = null;

        // last value or gender -switch                 $[lg]ifText:elseText;
        if (preg_match('/^([lg])([^:]*:[^;]*);/i', $varString, $m, PREG_UNMATCHED_AS_NULL))
        {
            $len    = strlen($m[0]);
            $var    = $m[1];
            $switch = explode(':', $m[2]);
        }
        // basic variable ref (most common case)        $(refSpell)?(var)(effIdx)?
        else if (preg_match('/^(\d+)?([a-z]|bc)([123])?\b/i', $varString, $m, PREG_UNMATCHED_AS_NULL))
        {
            $len    = strlen($m[0]);
            $lookup = $m[1];
            $var    = $m[2];
            $effIdx = $m[3];
        }
        // variable ref /w formula                      $( (op) (oparg); )? (refSpell) ( (var) (effIdx) )   OR   $(refSpell) ( (op) (oparg); )? ( (var) (effIdx) )
        else if (preg_match('/^(([\+\-\*\/])(\d+);)?(\d+)?(([\+\-\*\/])(\d+);)?([a-z]|bc)([123])?\b/i', $varString, $m, PREG_UNMATCHED_AS_NULL))
        {
            $len    = strlen($m[0]);
            $lookup = $m[4];
            $var    = $m[8];
            $effIdx = $m[9];
            $op     = $m[6] ?: $m[2];
            $oparg  = $m[7] ?: $m[3];
        }
        // something .. else?
        else
            return null;

        return [$op, $oparg, $lookup, $var, $effIdx, $switch];
    }

    private function resolveVariableString(?string $op, ?string $oparg, ?int $lookup, ?string $var, ?int $effIdx, ?array $switch) : array
    {
        $signs  = ['+', '-', '/', '*', '%', '^'];

        // returns
        $minPoints    = null;
        $maxPoints    = null;
        $fmtStringMin = null;
        $fmtStringMax = null;
        $statId       = null;

        if (!$var)
            return [null, null, null, null, null];

        $effIdx     ??= 1;                                  // if EffectIdx is omitted, assume EffectIdx: 1
        $outputFmtMin =
        $outputFmtMax = '%d';

        // cache at least some lookups.. should be moved to single spellList :/
        if ($lookup && $lookup != $this->id && !isset($this->refSpells[$lookup]))
            $this->refSpells[$lookup] = new SpellList(array(['s.id', $lookup]));

        $srcSpell = $lookup && $lookup != $this->id ? $this->refSpells[$lookup] : $this;
        if ($srcSpell->error)
            return [null, null, null, null, null];

        switch ($var)
        {
            case 'z':                                       // homeAreaId
                $fmtStringMin = Lang::spell('home');
                break;
            case 'g':                                       // boolean choice with casters gender as condition $gX:Y;
            case 'G':
                $fmtStringMin = '&lt;'.$switch[0].'/'.$switch[1].'&gt;';
                break;
            // resolve later by backtracking
            case 'l':                                       // boolean choice with last value as condition $lX:Y;
            case 'L':
                $fmtStringMin = '$l'.$switch[0].':'.$switch[1].';';
                break;
            // simple cases
            case 'e':                                       // EffectValueMultiplier
            case 'E':
                $base ??= $srcSpell->getField('effect'.$effIdx.'ValueMultiplier');
                $outputFmtMin = '%.1f';
            case 'f':                                       // EffectDamageMultiplier
            case 'F':
                $base ??= $srcSpell->getField('effect'.$effIdx.'DamageMultiplier');
                $outputFmtMin = '%.1f';
            case 'a':                                       // EffectRadiusMin
            case 'A':                                       // EffectRadiusMax
                $base ??= $srcSpell->getField('effect'.$effIdx.'RadiusMax');
            case 'b':                                       // PointsPerComboPoint
            case 'B':
                $base ??= $srcSpell->getField('effect'.$effIdx.'PointsPerComboPoint');
            case 'c':                                       // powerCost
            case 'C':
                $base ??= $srcSpell->getField('powerCost');
            case 'h':                                       // ProcChance
            case 'H':
                $base ??= $srcSpell->getField('procChance');
            case 'i':                                       // MaxAffectedTargets
            case 'I':
                $base ??= $srcSpell->getField('maxAffectedTargets');
            case 'n':                                       // ProcCharges
            case 'N':
                $base ??= $srcSpell->getField('procCharges');
            case 'p':                                       // powerCostPercent
            case 'P':
                $base ??= $srcSpell->getField('powerCostPercent');
            case 'q':                                       // EffectMiscValue
            case 'Q':
                $base ??= $srcSpell->getField('effect'.$effIdx.'MiscValue');
            case 'r':                                       // SpellRange
            case 'R':
                $base ??= $srcSpell->getField('rangeMaxHostile');
            case 't':                                       // Periode
            case 'T':
                // note: periode = (procFlags & 0x1) ? 5000 : getField('effectXPeriode');
                $base ??= $srcSpell->getField('effect'.$effIdx.'Periode') / 1000;
                // if ($base fraction < 0.01f) ? %d : %.2f
            case 'u':                                       // StackCount
            case 'U':
                $base ??= $srcSpell->getField('stackAmount');
            case 'v':                                       // MaxTargetLevel
            case 'V':
                $base ??= $srcSpell->getField('MaxTargetLevel');
            case 'x':                                       // ChainTargetCount
            case 'X':
                $base ??= $srcSpell->getField('effect'.$effIdx.'ChainTarget');
            case 'bc':                                      // BonusMultiplier
            case 'BC':
                $base ??= $srcSpell->getField('effect'.$effIdx.'BonusMultiplier');

                if (in_array($op, $signs) && is_numeric($oparg) && is_numeric($base))
                    eval("\$base = $base $op $oparg;");

                $minPoints = $base;
                break;
            case 'd':                                       // SpellDuration
            case 'D':
                $base = $srcSpell->getField('duration');

                $fmtStringMin = Lang::formatTime($base, 'spell', 'duration');

                if (in_array($op, $signs) && is_numeric($oparg) && is_numeric($base))
                    eval("\$base = $base $op $oparg;");

                $minPoints = max(0, $base);
                break;
            case 'm':                                       // BasePoints (minValue)
            case 'M':                                       // BasePoints (maxValue)
                if (!in_array($op, $signs) || !is_numeric($oparg))
                    $op = $oparg = null;

                [$min, $max, $modStrMin, $modStrMax, $scalingType] = $srcSpell->calculateAmountForCurrent($effIdx, $op, $oparg);

                $mv   = $srcSpell->getField('effect'.$effIdx.'MiscValue');
                $aura = $srcSpell->getField('effect'.$effIdx.'AuraId');

                // Aura giving combat ratings
                $stats = [];
                if ($aura == SPELL_AURA_MOD_RATING)
                    if ($stats = StatsContainer::convertCombatRating($mv))
                        $scalingType = max($scalingType, self::TOOLTIP_SCALING_GENERIC);
                // Aura end

                if ($this->scaling[$this->id] < $scalingType)
                    $this->scaling[$this->id] = $scalingType;

                if ($stats && $this->interactive >= self::INTERACTIVE_EMBEDDED)
                {
                    $fmtStringMin = '<!--rtg%s-->'.$modStrMin.'%s&nbsp;<small>(%s)</small>';
                    $statId = $stats[0];                    // could be multiple ratings in theory, but not expected to be
                }
                /*
                    todo: export to and solve formulas in javascript e.g.: spell 10187 - ${$42213m1*8*$<mult>} with $mult = ${${$?s31678[${1.05}][${${$?s31677[${1.04}][${${$?s31676[${1.03}][${${$?s31675[${1.02}][${${$?s31674[${1.01}][${1}]}}]}}]}}]}}]}*${$?s12953[${1.06}][${${$?s12952[${1.04}][${${$?s11151[${1.02}][${1}]}}]}}]}}
                    else if ($this->interactive == self::INTERACTIVE_FULL && ($modStrMin || $modStrMax))
                        $fmtStringMin = $modStrMin.'%s';
                */
                $minPoints = ctype_lower($var) ? $min : $max;
                break;
            case 'o':                                       // TotalAmount for periodic auras (with variance)
            case 'O':
                $periode  = $srcSpell->getField('effect'.$effIdx.'Periode') ?: 5000;
                $duration = $srcSpell->getField('duration');

                if (!in_array($op, $signs) || !is_numeric($oparg))
                    $op = $oparg = null;

                [$min, $max, $modStrMin, $modStrMax, $scalingType] = $srcSpell->calculateAmountForCurrent($effIdx, $op, $oparg, intVal($duration / $periode));

                if ($this->scaling[$this->id] < $scalingType)
                    $this->scaling[$this->id] = $scalingType;

                if ($this->interactive >= self::INTERACTIVE_EMBEDDED && ($modStrMin || $modStrMax))
                {
                    $fmtStringMin = $modStrMin.'%s';
                    $fmtStringMax = $modStrMax.'%s';
                }

                $minPoints = $min;
                $maxPoints = $max;
                break;
            case 's':                                       // BasePoints (with variance)
            case 'S':
                $mv   = $srcSpell->getField('effect'.$effIdx.'MiscValue');
                $aura = $srcSpell->getField('effect'.$effIdx.'AuraId');

                if (!in_array($op, $signs) || !is_numeric($oparg))
                    $op = $oparg = null;

                [$min, $max, $modStrMin, $modStrMax, $scalingType] = $srcSpell->calculateAmountForCurrent($effIdx, $op, $oparg);

                // Aura giving combat ratings
                $stats = [];
                if ($aura == SPELL_AURA_MOD_RATING)
                    if ($stats = StatsContainer::convertCombatRating($mv))
                        $scalingType = max($scalingType, self::TOOLTIP_SCALING_GENERIC);
                // Aura end

                if ($this->scaling[$this->id] < $scalingType)
                    $this->scaling[$this->id] = $scalingType;

                if ($stats && $this->interactive >= self::INTERACTIVE_EMBEDDED)
                {
                    $fmtStringMin = '<!--rtg%s-->'.$modStrMin.'%s&nbsp;<small>(%s)</small>';
                    $statId = $stats[0];                    // could be multiple ratings in theory, but not expected to be
                }
                else if (($modStrMin || $modStrMax) && $this->interactive == self::INTERACTIVE_FULL)
                {
                    $fmtStringMin = $modStrMin.'%s';
                    $fmtStringMax = $modStrMax.'%s';
                }

                if (ctype_upper($var))
                    $outputFmtMax = $outputFmtMin = '%.1f';

                $minPoints = $min;
                $maxPoints = $max;
                break;
        }

        if ($minPoints !== null)
            $minPoints = sprintf($outputFmtMin, $minPoints);
        if ($maxPoints !== null)
            $maxPoints = sprintf($outputFmtMax, $maxPoints);

        return [$minPoints, $maxPoints, $fmtStringMin, $fmtStringMax, $statId];
    }

    private function resolveFormulaString(string $formula, int $precision = 0) : array
    {
        $fSuffix = '%s';
        $fStat   = 0;

        // step 1: formula unpacking redux
        while (($formStartPos = strpos($formula, '${')) !== false)
        {
            $formBrktCnt   = 0;
            $formPrecision = 0;
            $formCurPos    = $formStartPos;

            $formOutStr    = '';

            while ($formCurPos < strlen($formula))
            {
                $char = $formula[$formCurPos];

                if ($char == '}')
                    $formBrktCnt--;

                if ($formBrktCnt)
                    $formOutStr .= $char;

                if ($char == '{')
                    $formBrktCnt++;

                if (!$formBrktCnt && $formCurPos != $formStartPos)
                    break;

                $formCurPos++;
            }

            if (isset($formula[++$formCurPos]) && $formula[$formCurPos] == '.')
            {
                $formPrecision = (int)$formula[++$formCurPos];
                ++$formCurPos;                              // for some odd reason the precision decimal survives if we dont increment further..
            }

            [$formOutStr, $fSuffix, $fStat] = $this->resolveFormulaString($formOutStr, $formPrecision);

            $formula = substr_replace($formula, $formOutStr, $formStartPos, ($formCurPos - $formStartPos));
        }

        // note: broken tooltip on this one
        // ${58644m1/-10} gets matched as a formula (ok), 58644m1 has no $ prefixed (not ok)
        // the client scraps the m1 and prints -5864
        if ($this->id == 58644)
            $formula = '$'.$formula;

        // step 2: resolve variables
        $pos    = 0;                                        // continue strpos-search from this offset
        $str    = '';
        while (($npos = strpos($formula, '$', $pos)) !== false)
        {
            if ($npos != $pos)
                $str .= substr($formula, $pos, $npos - $pos);

            $pos = $npos++;

            if ($formula[$pos] == '$')
                $pos++;

            $varParts = $this->matchVariableString(substr($formula, $pos), $len);
            if (!$varParts)
            {
                $str .= '#';                                // mark as done, reset below
                continue;
            }

            $pos += $len;

            // we are resolving a formula -> omit ranges
            [$minPoints, , $fmtStringMin, , $statId] = $this->resolveVariableString(...$varParts);

            // time within formula -> rebase to seconds and omit timeUnit
            if (strtolower($varParts[3]) == 'd')            // old $varParts['var']
            {
               $minPoints /= 1000;
               unset($fmtStringMin);
            }

            $str .= $minPoints;

            // overwrite eventually inherited strings
            if (isset($fmtStringMin))
                $fSuffix = $fmtStringMin;

            // overwrite eventually inherited stat
            if (isset($statId))
                $fStat = $statId;
        }
        $str .= substr($formula, $pos);
        $str  = str_replace('#', '$', $str);                // reset markers

        // step 3: try to evaluate result
        $evaled = $this->resolveEvaluation($str);

        $return = is_numeric($evaled) ? round($evaled, $precision) : $evaled;

        return [$return, $fSuffix, $fStat];
    }

    private function handleFormulas(string $data, bool $topLevel = false) : string
    {
        // they are stacked recursively but should be balanced .. hf
        while (($formStartPos = strpos($data, '${')) !== false)
        {
            $formBrktCnt   = 0;
            $formPrecision = 0;
            $formCurPos    = $formStartPos;

            $formOutStr    = '';

            while ($formCurPos < strlen($data))             // only hard-exit condition, we'll hit those breaks eventually^^
            {
                $char = $data[$formCurPos];

                if ($char == '}')
                    $formBrktCnt--;

                if ($formBrktCnt)
                    $formOutStr .= $char;

                if ($char == '{')
                    $formBrktCnt++;

                if (!$formBrktCnt && $formCurPos != $formStartPos)
                    break;

                // advance position
                $formCurPos++;
            }

            $formCurPos++;

            // check for precision-modifiers
            if ($formCurPos + 1 < strlen($data) && $data[$formCurPos] == '.' && is_numeric($data[$formCurPos + 1]))
            {
                $formPrecision = $data[$formCurPos + 1];
                $formCurPos += 2;
            }
            [$formOutVal, $formOutStr, $statId] = $this->resolveFormulaString($formOutStr, $formPrecision ?: ($topLevel ? 0 : 10));

            if ($statId && Util::checkNumeric($formOutVal))
                $resolved = sprintf($formOutStr, $statId, abs($formOutVal), Util::setRatingLevel($this->charLevel, $statId, abs($formOutVal), $this->interactive == self::INTERACTIVE_FULL));
            else
                $resolved = sprintf($formOutStr, Util::checkNumeric($formOutVal) ? abs($formOutVal) : $formOutVal);

            $data = substr_replace($data, $resolved, $formStartPos, ($formCurPos - $formStartPos));
        }

        return $data;
    }

    private function handleVariables(string $data, bool $topLevel = false) : string
    {
        $pos = 0;                                           // continue strpos-search from this offset
        $str = '';
        while (($npos = strpos($data, '$', $pos)) !== false)
        {
            if ($npos != $pos)
                $str .= substr($data, $pos, $npos - $pos);

            $pos = $npos++;

            if ($data[$pos] == '$')
                $pos++;

            $varParts = $this->matchVariableString(substr($data, $pos), $len);
            if (!$varParts)
            {
                $str .= '#';                                // mark as done, reset below
                continue;
            }

            $pos += $len;

            [$minPoints, $maxPoints, $fmtStringMin, $fmtStringMax, $statId] = $this->resolveVariableString(...$varParts);
            $resolved = is_numeric($minPoints) ? abs($minPoints) : $minPoints;
            if (isset($fmtStringMin))
            {
                if (isset($statId))
                    $resolved = sprintf($fmtStringMin, $statId, abs($minPoints), Util::setRatingLevel($this->charLevel, $statId, abs($minPoints), $this->interactive == self::INTERACTIVE_FULL));
                else
                    $resolved = sprintf($fmtStringMin, $resolved);
            }

            if (isset($maxPoints) && $minPoints != $maxPoints && !isset($statId))
                $str .= Lang::spell('pointsSpread', [$resolved, sprintf($fmtStringMax ?? '%s', abs($maxPoints))]);
            else
                $str .= $resolved;
        }
        $str .= substr($data, $pos);
        $str = str_replace('#', '$', $str);                 // reset marker

        return $str;
    }

    private function handleConditions(string $data, array &$relSpells, bool $topLevel = false) : string
    {
        /*
         * a) simple    - $?cond[A][B]                      // simple case of b)
         * b) elseif    - $?cond[A]?cond[B]..[C]            // can probably be repeated as often as you wanted
         * c) recursive - $?cond[A][$?cond[B][..]]          // can probably be stacked as deep as you wanted
         * d) bonkers   - $?!(cond1&!(cond2|cond3))[true]$?cond4[elseTrue][false];
         *
         * conditionals are /[as]\d+/i where:
         *  a: CGUnit_C::HasAuraBySpellId
         *  s: CGUnit_C::IsSpellKnown
         *
         * only case a) is currently used for KNOW-parameter
         */

        while (($condStartPos = strpos($data, '$?')) !== false)
        {
            $condBrktCnt = 0;
            $condCurPos  = $condStartPos + 2;               // after the '$?'
            $targetPart  = 3;                               // we usually want the second pair of brackets
            $curPart     = 0;                               // parts: $? 0 [ 1 ] 2 [ 3 ] 4 ...
            $condParts   = [];
            $isLastElse  = false;

            while ($condCurPos < strlen($data))             // only hard-exit condition, we'll hit those breaks eventually^^
            {
                $char = $data[$condCurPos];

                // advance position
                $condCurPos++;

                if ($char == '[')
                {
                    $condBrktCnt++;

                    if ($condBrktCnt == 1)
                        $curPart++;

                    // previously there was no condition -> last else
                    if ($condBrktCnt == 1)
                        if (($curPart && ($curPart % 2)) && (!isset($condParts[$curPart - 1]) || empty(trim($condParts[$curPart - 1]))))
                            $isLastElse = true;

                    if (empty($condParts[$curPart]))
                        continue;
                }

                if (empty($condParts[$curPart]))
                    $condParts[$curPart] = $char;
                else
                    $condParts[$curPart] .= $char;

                if ($char == ']')
                {
                    $condBrktCnt--;

                    if (!$condBrktCnt)
                    {
                        $condParts[$curPart] = substr($condParts[$curPart], 0, -1);
                        $curPart++;
                    }

                    if ($condBrktCnt)
                        continue;

                    if ($isLastElse)
                        break;
                }
            }

            // this should be 0 if all went well
            if ($condBrktCnt > 0)
            {
                Log::info('string contains unbalanced condition');
                $condParts[3] = $condParts[3] ?? '';
            }

            // check if it is know-compatible
            $know = 0;
            if (preg_match('/\(?(\!?)[as](\d+)\)?$/i', $condParts[0], $m))
            {
                if (!strstr($condParts[1], '$?'))
                    if (!strstr($condParts[3], '$?'))
                        if (!isset($condParts[5]))
                            $know = $m[2];

                // found a negation -> switching condition target
                if ($m[1] == '!')
                    $targetPart = 1;
            }
            // if not, what part of the condition should be used?
            else if (preg_match('/(([\W\D]*[as]\d+)|([^\[]*))/i', $condParts[0], $m) && !empty($m[3]))
            {
                $cnd = $this->resolveEvaluation($m[3]);
                if ((is_numeric($cnd) || is_bool($cnd)) && $cnd) // only case, deviating from normal; positive result -> use [true]
                    $targetPart = 1;
            }

            // recursive conditions
            if (strstr($condParts[$targetPart], '$?'))
                $condParts[$targetPart] = $this->handleConditions($condParts[$targetPart], $relSpells);

            if ($know && $topLevel)
            {
                foreach ([1, 3] as $pos)
                {
                    if (strstr($condParts[$pos], '${'))
                        $condParts[$pos] = $this->handleFormulas($condParts[$pos]);

                    if (strstr($condParts[$pos], '$'))
                        $condParts[$pos] = $this->handleVariables($condParts[$pos]);
                }

                // false condition first
                if (!isset($relSpells[$know]))
                    $relSpells[$know] = [];

                $relSpells[$know][] = [$condParts[3], $condParts[1]];

                $data = substr_replace($data, '<!--sp'.$know.':0-->'.$condParts[$targetPart].'<!--sp'.$know.'-->', $condStartPos, ($condCurPos - $condStartPos));
            }
            else
                $data = substr_replace($data, $condParts[$targetPart], $condStartPos, ($condCurPos - $condStartPos));
        }

        return $data;
    }

    public function renderBuff(int $level = MAX_LEVEL, int $interactive = self::INTERACTIVE_EMBEDDED, ?array &$buffSpells = []) : ?string
    {
        if (!$this->curTpl)
            return null;

        // doesn't have a buff
        if (!$this->getField('buff', true))
            return null;

        $baseLevel = $this->curTpl['baseLevel'] ?: 1;
        $maxLevel  = $this->curTpl['maxLevel']  ?: MAX_LEVEL;

        $this->charLevel   = clamp($level, $baseLevel, $maxLevel);
        $this->interactive = $interactive;

        $x = '<table><tr>';

        # Name + Dispel #

        $x .= '<td><b class="q">'.$this->getField('name', true).'</b></td>';

        if ($this->curTpl['dispelType'])
            if ($dispel = Lang::game('dt', $this->curTpl['dispelType']))
                $x .= '<th><b class="q">'.$dispel.'</b></th>';

        $x .= '</tr></table>';

        $x .= '<table><tr><td>';

        # Aura Description #

        [$buffTT, $buffSpells, ] = $this->parseText('buff');

        array_walk_recursive($buffSpells, fn(&$x) => $x = UIText::format($x, Lang::FMT_HTML));

        $x .= $buffTT.'<br />';

        # Duration #

        // client checks AFLAG_DURATION, which is set by TC based on SPELL_ATTR5_HIDE_DURATION
        if (!($this->curTpl['attributes5'] & SPELL_ATTR5_HIDE_DURATION))
        {
            $dpl = $this->curTpl['durationPerLevel'];
            $d   = $this->curTpl['duration'];
            $md  = $this->curTpl['maxDuration'];

            $time = $d + ($dpl * (min($maxLevel, $this->charLevel) - $baseLevel));
            if ($time > $md)
                $time = $md;

            // enable modifying duration via js (only spell 15007 will ever trigger this)
            if ($dpl && $md > $d)
            {
                $div  = $md > 60000 ? 60000 : 1000;         // buff text shows minutes or seconds. JS only sees the final result.
                $dMax = intval(($d - $md) / $dpl) + $baseLevel;
                $dMin = intval($d / $dpl) + $baseLevel;
                $modStr = '<!--ppl'.abs($dMin).':'.abs($dMax).':'.max(0, $d / $div).':'.floor(($dpl * 100) / $div).'-->$1';

                $x .= '<span class="q">'.preg_replace('/\b(\d)/', $modStr, Lang::formatTime($time, 'spell', 'timeRemaining')).'<span>';

                if ($this->scaling[$this->id] < self::TOOLTIP_SCALING_GENERIC)
                    $this->scaling[$this->id] = self::TOOLTIP_SCALING_GENERIC;
            }
            else if ($md > 0)
                $x .= '<span class="q">'.($modStr ?? '').Lang::formatTime($md, 'spell', 'timeRemaining').'<span>';
        }

        $x .= '</td></tr></table>';

        // scaling information - spellId:min:max:curr[:scalingDistribution:ScalingFlags]
        $min = $this->scaling[$this->id] ? $baseLevel : 1;
        $max = $this->scaling[$this->id] ? $maxLevel  : 1;

        $scalingInfo = array(
            $this->id,
            $min,
            $max,
            clamp($this->charLevel, $min, $max)
        );

        // in 4.x+ proper scaling information; for us just to flag a npc spell as level damage scaling
        // also; we're only exposing npcmanacostscaler to js, so calculated values are always at base level
        if ($this->scaling[$this->id] == self::TOOLTIP_SCALING_LDC)
            array_splice($scalingInfo, 3, replacement: [$baseLevel, 1, 1]);

        $x .= '<!--?'.implode(':', $scalingInfo).'-->';

        return $x;
    }

    public function renderTooltip(int $level = MAX_LEVEL, int $interactive = self::INTERACTIVE_EMBEDDED, ?array &$ttSpells = []) : ?string
    {
        if (!$this->curTpl)
            return null;

        $baseLevel = $this->curTpl['baseLevel'] ?: 1;
        $maxLevel  = $this->curTpl['maxLevel']  ?: MAX_LEVEL;

        $this->charLevel   = clamp($level, $baseLevel, $maxLevel);
        $this->interactive = $interactive;

        $tradeSkill  = false;
        $createsItem = 0;

        if ($this->curTpl['attributes0'] & SPELL_ATTR0_TRADESPELL)
        {
            for ($i = 1; $i <= 3; $i++)
            {
                if ($this->curTpl['effect'.$i.'Id'] == SPELL_EFFECT_ENCHANT_ITEM)
                {
                    $tradeSkill = true;
                    break;
                }

                if ($this->curTpl['effect'.$i.'Id'] == SPELL_EFFECT_CREATE_ITEM || $this->curTpl['effect'.$i.'Id'] == SPELL_EFFECT_CREATE_ITEM_2 || $this->curTpl['effect'.$i.'Id'] == SPELL_EFFECT_CREATE_RANDOM_ITEM)
                {
                    $tradeSkill = true;
                    $createsItem = $i;
                    break;
                }
            }
        }

        $x = '<table><tr><td>';

        # Name #

        $name = $this->getField('name', true);
        $rank = $this->getField('rank', true);

        if ($tradeSkill && ($sk = $this->curTpl['skillLines'][0] ?? 0) > 0)
            $x .= '<b>'.SkillList::getName($sk).Lang::main('colon').$name.'</b><br />';
        else if ($rank)
            $x .= '<table width="100%"><tr><td><b>'.$name.'</b></td><th><b class="q0">'.$rank.'</b></th></tr></table>';
        else
            $x .= '<b>'.$name.'</b><br />';


        ######################
        # AddSpellRangeLines #
        ######################

        $cost  = $this->createPowerCostForCurrent();
        $range = $this->createRangesForCurrent();

        if ($range && $cost)
            $x .= '<table width="100%"><tr><td>'.$cost.'</td><th>'.$range.'</th></tr></table>';
        else if ($cost || $range)
            $x .= $range.$cost.'<br />';


        ########################
        # AddSpellCastTimeLine #
        ########################

        $cool = $this->createCooldownForCurrent();
        $cast = $this->createCastTimeForCurrent();

        if ($cast && $cool)                                 // tabled layout
            $x .= '<table width="100%"><tr><td>'.$cast.'</td><th>'.$cool.'</th></tr></table>';
        else if ($cast || $cool)                            // line-break layout
            $x .= $cast.$cool;

        $x .= '</td></tr></table>';


        ####################
        # AddSpellToolLine #
        ####################

        $xTmp = [];

        if ($tools = $this->getToolsForCurrent())
        {
            array_walk($tools, function (&$x)
            {
                if (isset($x['itemId']))
                    $x = '<a href="?item='.$x['itemId'].'">'.$x['name'].'</a>';
                else if (isset($x['id']))
                    $x = '<a href="?items&filter=cr=91;crs='.$x['id'].';crv=0">'.$x['name'].'</a>';
                else
                    $x = $x['name'];
            });

            $xTmp[] = Lang::spell('tools').Lang::main('colon').'<br/><div class="indent q1">'.Lang::concat($tools, Lang::CONCAT_NONE).'</div>';
        }


        ############################
        # AddSpellEquippedItemLine #
        ############################

        $class = $this->getField('equippedItemClass');
        $mask  = $this->getField('equippedItemSubClassMask');

        // SPELL_TARGET_TYPE::TARGET_FLAG_ITEM
        if (!($this->curTpl['targets'] & 0x10) && $class >= 0 && $mask)
            if ($ri = Lang::getRequiredItems($class, $mask))
                $xTmp[] = '<div>'.Lang::spell('reqEquipItem', [$ri]).'</div>';


        ####################
        # AddSpellFormLine #
        ####################

        if ($this->curTpl['stanceMask'] && !($this->curTpl['attributes2'] & SPELL_ATTR2_NOT_NEED_SHAPESHIFT))
            if ($fo = Lang::getStances($this->curTpl['stanceMask']))
                $xTmp[] = '<div>'.Lang::spell('reqForm', [$fo]).'</div>';


        ##########################
        # AddSpellReputationLine #
        ##########################

        if ($reqFac = $this->curTpl['minFactionId'])
            $xTmp[] = '<div>'.Lang::item('reqReputation', ['<a class="q1" href="?faction='.$reqFac.'">'.FactionList::getName($reqFac).'</a>', Lang::game('rep', $this->curTpl['minReputation'])]).'</div>';

        # Required Level #

        $passiveOrTradeSkill = $this->curTpl['effect1Id'] == SPELL_EFFECT_TRADE_SKILL || ($this->curTpl['attributes0'] & SPELL_ATTR0_PASSIVE);
        // if passiveortradeskill && playLevel < baseLevel
        // ITEM_MIN_LEVEL(baseLevel)


        #######################
        # AddSpellReagentLine #
        #######################

        $reagents = $this->getReagentsForCurrent();
        foreach ($reagents as $k => [$iId, $qty])
        {
            if ($item = $this->relItems->getEntry($iId))
                $_ = '<a href="?item='.$iId.'">'.new LocString($item).'</a>';
            else
                $_ = 'Item #'.$iId;

            $reagents[$k] = ($qty > 1) ? Lang::main('parensFmt', [$_, $qty]) : $_;
        }

        if ($reagents)
            $xTmp[] = Lang::spell('reagents').Lang::main('colon').'<br/><div class="indent q1">'.Lang::concat($reagents, Lang::CONCAT_NONE).'</div>';

        # Remaining Cooldown #

        // not applicable


        ############################
        # AddSpellEffectChanceLine #
        ############################

        if ($this->curTpl['effect1Id'] == SPELL_EFFECT_ATTACK || ($passiveOrTradeSkill && ($this->curTpl['effect1Id'] == SPELL_EFFECT_DODGE || $this->curTpl['effect1Id'] == SPELL_EFFECT_BLOCK || $this->curTpl['effect1Id'] == SPELL_EFFECT_PARRY)))
        {
            $line = match($this->curTpl['effect1Id'])
            {
                SPELL_EFFECT_DODGE  => Lang::spell('chanceToDodge', [0.0]),
                SPELL_EFFECT_PARRY  => Lang::spell('chanceToParry', [0.0]),
                SPELL_EFFECT_BLOCK  => Lang::spell('chanceToBlock', [0.0]),
                SPELL_EFFECT_ATTACK => Lang::spell('chanceToCrit',  [0.0]),
                default             => null
            };

            if ($line)
                $xTmp[] = '<div>'.$line.'</div>';
        }


        ############################
        # AddSpellUseAllPowerLine #
        ############################

        if ($this->curTpl['attributes1'] & SPELL_ATTR1_DRAIN_ALL_POWER)
        {
            $pt = $this->curTpl['powerType'];
            if (Lang::exist('spell', 'powerCost', $pt))
                $xTmp[] = '<div>'.Lang::spell('powerCost', $pt,   2).'</div>';
            else
                $xTmp[] = '<div>'.Lang::spell('powerDisplayCost', 2, [Lang::spell('powerTypes', $pt)]).'</div>';
        }

        # Description #

        [$desc, $ttSpells, ] = $this->parseText('description');
        array_walk_recursive($ttSpells, fn(&$x) => $x = UIText::format($x, Lang::FMT_HTML));

        if ($desc)
            $xTmp[] = '<div class="q">'.$desc.'</div>';

        # Item Tooltip #

        $itemTTEnh = [];
        if ($createsItem && $this->relItems->getEntry($this->curTpl['effect'.$createsItem.'CreateItemId']))
        {
            $xTmp[] = '<br />';
            $xTmp[] = $this->relItems->renderTooltip(true, $this->id, $itemTTEnh);
        }

        if ($xTmp)
            $x .= '<table><tr><td>'.implode('', $xTmp).'</td></tr></table>';

        // scaling information - spellId:min:max:curr[:scalingDistribution:ScalingFlags]
        $min = $this->scaling[$this->id] ? $baseLevel : 1;
        $max = $this->scaling[$this->id] ? $maxLevel  : 1;

        $scalingInfo = array(
            $this->id,
            $min,
            $itemTTEnh['x'][2] ?? $max,
            $itemTTEnh['x'][3] ?? clamp($this->charLevel, $min, $max)
        );

        // in 4.x+ proper scaling information; for us just to flag a npc spell as level damage scaling
        // also; we're only exposing npcmanacostscaler to js, so calculated values are always at base level
        if ($this->scaling[$this->id] == self::TOOLTIP_SCALING_LDC)
            array_splice($scalingInfo, 3, replacement: [$baseLevel, 1, 1]);

        $x .= '<!--?'.implode(':', $scalingInfo).'-->';

        return $x;
    }

    public function getTalentHeadForCurrent() : string
    {
        // power cost: pct over static
        $cost = $this->createPowerCostForCurrent();

        // ranges
        $range = $this->createRangesForCurrent();

        // cast times
        $cast = $this->createCastTimeForCurrent();

        // cooldown or categorycooldown
        $cool = $this->createCooldownForCurrent();

        // assemble parts
        // upper: cost :: range
        // lower: time :: cooldown
        $x = '';

        // upper
        if ($cost && $range)
            $x .= '<table width="100%"><tr><td>'.$cost.'</td><th>'.$range.'</th></tr></table>';
        else
            $x .= $cost.$range;

        if (($cost xor $range) && ($cast xor $cool))
            $x .= '<br />';

        // lower
        if ($cast && $cool)
            $x .= '<table width="100%"><tr><td>'.$cast.'</td><th>'.$cool.'</th></tr></table>';
        else
            $x .= $cast.$cool;

        return $x;
    }

    public function getColorsForCurrent() : array
    {
        $gry = $this->curTpl['skillLevelGrey'];
        $ylw = $this->curTpl['skillLevelYellow'];
        $grn = (int)(($ylw + $gry) / 2);
        $org = $this->curTpl['learnedAt'];

        if ($ylw < $org)
            $ylw = null;

        if ($grn < $org || $grn < $ylw)
            $grn = null;

        if ($org >= $ylw || $org >= $grn || $org >= $gry)
            $org = null;

        return $gry > 1 ? [null, $org, $ylw, $grn, $gry] : [];
    }

    /**
     * @param int $addInfoMask
     * * `0x0080 - LISTVIEWINFO_MODEL`:
     */
    public function getListviewData(int $addInfoMask = 0x0) : array
    {
        $data = [];

        if ($addInfoMask & LISTVIEWINFO_MODEL)
            $modelInfo = $this->getModelInfo();

        foreach ($this->iterate() as $__)
        {
            $quality = ($this->curTpl['cuFlags'] & SPELL_CU_QUALITY_MASK) >> 8;
            $talent  = $this->curTpl['cuFlags'] & (SPELL_CU_TALENT | SPELL_CU_TALENTSPELL) && $this->curTpl['spellLevel'] <= 1;

            $data[$this->id] = array(
                'id'           => $this->id,
                'name'         => ($quality ?: '@').$this->getField('name', true),
                'icon'         => $this->curTpl['iconStringAlt'] ?: $this->curTpl['iconString'],
                'level'        => $talent ? $this->curTpl['talentLevel'] : $this->curTpl['spellLevel'],
                'school'       => $this->curTpl['schoolMask'],
                'cat'          => $this->curTpl['typeCat'],
                'trainingcost' => $this->curTpl['trainingCost'],
                'skill'        => count($this->curTpl['skillLines']) > 4 ? array_merge(array_splice($this->curTpl['skillLines'], 0, 4), [-1]): $this->curTpl['skillLines'], // display max 4 skillLines (fills max three lines in listview)
                'reagents'     => array_values($this->getReagentsForCurrent()),
                'source'       => []
             // 'talentspec'   => $this->curTpl['skillLines'][0]      not used: g_chr_specs has the wrong structure for it; also setting .cat and .type does the same
             // 'nskillup'     => 1,                        // not sure what that was used for. At least as old as 3.3.0, but back then skillups where always 1 point? Also sent whith all spells not just trandeskills.
            );

            // Sources
            if ($this->getSources($s, $sm))
            {
                $data[$this->id]['source'] = $s;
                if ($sm)
                    $data[$this->id]['sourcemore'] = $sm;
            }

            // Proficiencies
            if ($this->curTpl['typeCat'] == -11)
                foreach (self::$spellTypes as $cat => $type)
                    if (in_array($this->curTpl['skillLines'][0], self::$skillLines[$cat]))
                        $data[$this->id]['type'] = $type;

            // creates item
            foreach ($this->canCreateItem() as $idx)
            {
                $max = $this->curTpl['effect'.$idx.'DieSides'] + $this->curTpl['effect'.$idx.'BasePoints'];
                $min = $this->curTpl['effect'.$idx.'DieSides'] > 1 ? 1 : $max;

                $data[$this->id]['creates'] = [$this->curTpl['effect'.$idx.'CreateItemId'], $min, $max];
                break;
            }

            // Profession
            if (in_array($this->curTpl['typeCat'], [9, 11]))
            {
                if ($la = $this->curTpl['learnedAt'])
                    $data[$this->id]['learnedat'] = $la;
                else if (($la = $this->curTpl['reqSkillLevel']) > 1)
                    $data[$this->id]['learnedat'] = $la;

                $data[$this->id]['colors'] = array_slice($this->getColorsForCurrent(), 1);
            }

            // pet types
            if ($this->curTpl['typeCat'] == -7)
            {
                $data[$this->id]['pettype'] = [];
                if ($this->curTpl['cuFlags'] & SPELL_CU_PET_TALENT_TYPE0)
                    $data[$this->id]['pettype'][] = PET_TALENT_TYPE_FEROCITY;
                if ($this->curTpl['cuFlags'] & SPELL_CU_PET_TALENT_TYPE1)
                    $data[$this->id]['pettype'][] = PET_TALENT_TYPE_TENACITY;
                if ($this->curTpl['cuFlags'] & SPELL_CU_PET_TALENT_TYPE2)
                    $data[$this->id]['pettype'][] = PET_TALENT_TYPE_CUNNING;
            }

            // glyph
            if ($this->curTpl['typeCat'] == -13)
                $data[$this->id]['glyphtype'] = $this->curTpl['cuFlags'] & SPELL_CU_GLYPH_MAJOR ? 1 : 2;

            if ($r = $this->getField('rank', true))
                $data[$this->id]['rank'] = $r;

            if ($mask = $this->curTpl['reqClassMask'])
                $data[$this->id]['reqclass'] = $mask;

            if ($mask = $this->curTpl['reqRaceMask'])
                $data[$this->id]['reqrace'] = $mask;

            if ($addInfoMask & LISTVIEWINFO_MODEL)
            {
                // may have multiple models set, in this case i've no idea what should be picked
                for ($i = 1; $i < 4; $i++)
                {
                    if (!empty($modelInfo[$this->id][$i]))
                    {
                        $data[$this->id]['npcId']       = $modelInfo[$this->id][$i]['typeId'];
                        $data[$this->id]['displayId']   = $modelInfo[$this->id][$i]['displayId'];
                        $data[$this->id]['displayName'] = $modelInfo[$this->id][$i]['displayName'];
                        break;
                    }
                }
            }
        }

        return $data;
    }

    public function getJSGlobals(int $addMask = GLOBALINFO_SELF, ?array &$extra = []) : array
    {
        $data  = [];

        if ($this->relItems && ($addMask & GLOBALINFO_RELATED))
            $data = $this->relItems->getJSGlobals();

        foreach ($this->iterate() as $id => $__)
        {
            if ($addMask & GLOBALINFO_RELATED)
            {
                foreach (ChrClass::fromMask($this->curTpl['reqClassMask']) as $cId)
                    $data[Type::CHR_CLASS][$cId] = $cId;

                foreach (ChrRace::fromMask($this->curTpl['reqRaceMask']) as $rId)
                    $data[Type::CHR_RACE][$rId] = $rId;

                // play sound effect
                for ($i = 1; $i < 4; $i++)
                    if ($this->getField('effect'.$i.'Id') == SPELL_EFFECT_PLAY_SOUND || $this->getField('effect'.$i.'Id') == SPELL_EFFECT_PLAY_MUSIC)
                        $data[Type::SOUND][$this->getField('effect'.$i.'MiscValue')] = $this->getField('effect'.$i.'MiscValue');
            }

            if ($addMask & GLOBALINFO_SELF)
            {
                $data[Type::SPELL][$id] = array(
                    'icon' => $this->curTpl['iconStringAlt'] ?: $this->curTpl['iconString'],
                    'name' => $this->getField('name', true)
                );

                if (($_ = $this->curTpl['typeCat']) && in_array($_, [-5, -6, 9, 11]))
                    $data[Type::SPELL][$id]['completion_category'] = $_;
            }

            if ($addMask & GLOBALINFO_EXTRA)
            {
                $spells = $buffSpells = [];

                $buff = $this->renderBuff(MAX_LEVEL, SpellList::INTERACTIVE_FULL, $buffSpells);
                $tTip = $this->renderTooltip(MAX_LEVEL, SpellList::INTERACTIVE_FULL, $spells);

                foreach ($spells as $relId => $_)
                    if (empty($data[Type::SPELL][$relId]))
                        $data[Type::SPELL][$relId] = $relId;

                foreach ($buffSpells as $relId => $_)
                    if (empty($data[Type::SPELL][$relId]))
                        $data[Type::SPELL][$relId] = $relId;

                $extra[$id] = array(
                 // 'id'         => $id,
                    'tooltip'    => $tTip,
                    'buff'       => $buff ?: null,
                    'spells'     => $spells,
                    'buffspells' => $buffSpells ?: null
                );
            }
        }

        return $data;
    }

    // mostly similar to TC
    public function getCastingTimeForBonus(bool $asDOT = false) : int
    {
        $areaTargets = [7, 8, 15, 16, 20, 24, 30, 31, 33, 34, 37, 54, 56, 59, 104, 108];
        $castingTime = $this->IsChanneledSpell() ? $this->curTpl['duration'] : ($this->curTpl['castTime'] * 1000);

        if (!$castingTime)
            return 3500;

        if ($castingTime > 7000)
            $castingTime = 7000;

        if ($castingTime < 1500)
            $castingTime = 1500;

        if ($asDOT && !$this->isChanneledSpell())
            $castingTime = 3500;

        $overTime = 0;
        $nEffects = 0;
        $isDirect = false;
        $isArea   = false;

        for ($i = 1; $i <= 3; $i++)
        {
            if (in_array($this->curTpl['effect'.$i.'Id'], SpellLIst::EFFECTS_DIRECT_SCALING))
                $isDirect = true;
            else if (in_array($this->curTpl['effect'.$i.'AuraId'], SpellList::AURAS_PERIODIC_SCALING))
                if ($_ = $this->curTpl['duration'])
                    $overTime = $_;
            else if ($this->curTpl['effect'.$i.'AuraId'])
                $nEffects++;

            if (in_array($this->curTpl['effect'.$i.'ImplicitTargetA'], $areaTargets) || in_array($this->curTpl['effect'.$i.'ImplicitTargetB'], $areaTargets))
                $isArea = true;
        }

        // Combined Spells with Both Over Time and Direct Damage
        if ($overTime > 0 && $castingTime > 0 && $isDirect)
        {
            // mainly for DoTs which are 3500 here otherwise
            $originalCastTime = $this->curTpl['castTime'] * 1000;
            if ($this->curTpl['attributes0'] & SPELL_ATTR0_REQ_AMMO)
                $originalCastTime += 500;

            if ($originalCastTime > 7000)
                $originalCastTime = 7000;

            if ($originalCastTime < 1500)
                $originalCastTime = 1500;

            // Portion to Over Time
            $PtOT = ($overTime / 15000) / (($overTime / 15000) + ($originalCastTime / 3500));

            if ($asDOT)
                $castingTime = $castingTime * $PtOT;
            else if ($PtOT < 1)
                $castingTime  = $castingTime * (1 - $PtOT);
            else
                $castingTime = 0;
        }

        // Area Effect Spells receive only half of bonus
        if ($isArea)
            $castingTime /= 2;

        // -5% of total per any additional effect
        $castingTime -= ($nEffects * 175);
        if ($castingTime < 0)
            $castingTime = 0;

        return $castingTime;
    }

    public function getSourceData(int $id = 0) : array
    {
        $data = [];

        foreach ($this->iterate() as $__)
        {
            if ($id && $id != $this->id)
                continue;

            $data[$this->id] = array(
                'n'    => $this->getField('name', true),
                't'    => Type::SPELL,
                'ti'   => $this->id,
                's'    => empty($this->curTpl['skillLines']) ? 0 : $this->curTpl['skillLines'][0],
                'c'    => $this->curTpl['typeCat'],
                'icon' => $this->curTpl['iconStringAlt'] ?: $this->curTpl['iconString'],
            );
        }

        return $data;
    }
}


class SpellListFilter extends Filter
{
    private const array AURA_STATES = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23]; // aowow - custom: AuraStateType values, labels in LANG.fidropdowns.aurastate

    const int MAX_SPELL_EFFECT = 167;
    const int MAX_SPELL_AURA   = 316;

    public static array $attributesFilter = array(          // attrFieldId => [attrBit => cr, ...]; if cr < 0 ? filter is negated
        0 => array(
            SPELL_ATTR0_REQ_AMMO                      =>  48,
            SPELL_ATTR0_ON_NEXT_SWING                 =>  49,
            SPELL_ATTR0_PASSIVE                       =>  50,
            SPELL_ATTR0_HIDE_IN_COMBAT_LOG            =>  84,
            SPELL_ATTR0_ON_NEXT_SWING_2               =>  52,
            SPELL_ATTR0_DAYTIME_ONLY                  =>  53,
            SPELL_ATTR0_NIGHT_ONLY                    =>  54,
            SPELL_ATTR0_INDOORS_ONLY                  =>  55,
            SPELL_ATTR0_OUTDOORS_ONLY                 =>  56,
            SPELL_ATTR0_NOT_SHAPESHIFT                => -31,
            SPELL_ATTR0_ONLY_STEALTHED                =>  38,
            SPELL_ATTR0_LEVEL_DAMAGE_CALCULATION      =>  58,
            SPELL_ATTR0_STOP_ATTACK_TARGET            =>  59,
            SPELL_ATTR0_IMPOSSIBLE_DODGE_PARRY_BLOCK  =>  60,
            SPELL_ATTR0_CASTABLE_WHILE_DEAD           =>  61,
            SPELL_ATTR0_CASTABLE_WHILE_MOUNTED        =>  62,
            SPELL_ATTR0_DISABLED_WHILE_ACTIVE         =>  63,
            SPELL_ATTR0_NEGATIVE_1                    =>  69,
            SPELL_ATTR0_CASTABLE_WHILE_SITTING        =>  64,
            SPELL_ATTR0_CANT_USED_IN_COMBAT           => -33,
            SPELL_ATTR0_UNAFFECTED_BY_INVULNERABILITY =>  46,
            SPELL_ATTR0_CANT_CANCEL                   =>  57,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR0_PROC_FAILURE_BURNS_CHARGE => 1000,
            SPELL_ATTR0_IS_REPLENISHMENT          => 1003,
            SPELL_ATTR0_ABILITY                   => 1004,
            SPELL_ATTR0_TRADESPELL                => 1005,
            SPELL_ATTR0_HIDDEN_CLIENTSIDE         => 1007,
            SPELL_ATTR0_TARGET_MAINHAND_ITEM      => 1009,
            SPELL_ATTR0_WEARER_CASTS_PROC_TRIGGER => 1011,
            SPELL_ATTR0_DONT_AFFECT_SHEATH_STATE  => 1018,
            SPELL_ATTR0_CAST_TRACK_TARGET         => 1022,
            SPELL_ATTR0_HEARTBEAT_RESIST_CHECK    => 1030
            // aowow - custom end
        ),
        1 => array(
            SPELL_ATTR1_DRAIN_ALL_POWER             => 65,
            SPELL_ATTR1_CHANNELED_1                 => 27,  // general filter
            SPELL_ATTR1_NOT_BREAK_STEALTH           => 68,
            SPELL_ATTR1_CHANNELED_2                 => 66,  // attributes filter
            SPELL_ATTR1_CANT_BE_REFLECTED           => 67,  // WH - 69: all effects are harmful points here
            SPELL_ATTR1_CANT_TARGET_IN_COMBAT       => 70,
            SPELL_ATTR1_NO_THREAT                   => 71,
            SPELL_ATTR1_IS_PICKPOCKET               => 72,
            SPELL_ATTR1_DISPEL_AURAS_ON_IMMUNITY    => 73,
            SPELL_ATTR1_UNAFFECTED_BY_SCHOOL_IMMUNE => 47,
            SPELL_ATTR1_IS_FISHING                  => 74,
            SPELL_ATTR1_DONT_DISPLAY_IN_AURA_BAR        =>   51,  // aowow - custom: upstream maps cr 51 onto SPELL_ATTR0_HIDDEN_CLIENTSIDE
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR1_DISMISS_PET                     => 1032,
            SPELL_ATTR1_CANT_BE_REDIRECTED              => 1035,
            SPELL_ATTR1_NO_SKILL_INCREASE               => 1036,
            SPELL_ATTR1_MELEE_COMBAT_START              => 1041,
            SPELL_ATTR1_DONT_REFRESH_DURATION_ON_RECAST => 1043,
            SPELL_ATTR1_FARSIGHT                        => 1045,
            SPELL_ATTR1_CHANNEL_TRACK_TARGET            => 1046,
            SPELL_ATTR1_UNAUTOCASTABLE_BY_PET           => 1049,
            SPELL_ATTR1_PREVENTS_ANIM                   => 1050,
            SPELL_ATTR1_CANT_TARGET_SELF                => 1051,
            SPELL_ATTR1_FINISHING_MOVE_DAMAGE           => 1052,
            SPELL_ATTR1_THREAT_ONLY_ON_MISS             => 1053,
            SPELL_ATTR1_FINISHING_MOVE_DURATION         => 1054,
            SPELL_ATTR1_IGNORE_OWNERS_DEATH             => 1055,
            SPELL_ATTR1_AURA_STAYS_AFTER_COMBAT         => 1057,
            SPELL_ATTR1_REQUIRE_ALL_TARGETS             => 1058,
            SPELL_ATTR1_DISCOUNT_POWER_ON_MISS          => 1059,
            SPELL_ATTR1_CHANNEL_DISPLAY_SPELL_NAME      => 1061,
            SPELL_ATTR1_ENABLE_AT_DODGE                 => 1062,
            SPELL_ATTR1_CAST_WHEN_LEARNED               => 1063
            // aowow - custom end
        ),
        2 => array(
            SPELL_ATTR2_CANT_TARGET_TAPPED        =>  75,
            SPELL_ATTR2_PRESERVE_ENCHANT_IN_ARENA =>  76,
            SPELL_ATTR2_NOT_NEED_SHAPESHIFT       =>  77,
            SPELL_ATTR2_CANT_CRIT                 => -34,
            SPELL_ATTR2_FOOD_BUFF                 =>  78,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR2_CAN_TARGET_DEAD                               => 1064,
            SPELL_ATTR2_NO_SHAPESHIFT_UI                              => 1065,
            SPELL_ATTR2_CAN_TARGET_NOT_IN_LOS                         => 1066,
            SPELL_ATTR2_ALLOW_LOW_LEVEL_BUFF                          => 1067,
            SPELL_ATTR2_DISPLAY_IN_STANCE_BAR                         => 1068,
            SPELL_ATTR2_AUTOREPEAT_FLAG                               => 1069,
            SPELL_ATTR2_DO_NOT_REPORT_SPELL_FAILURE                   => 1071,
            SPELL_ATTR2_ALWAYS_CAST_AS_UNIT                           => 1073,
            SPELL_ATTR2_SPECIAL_TAMING_FLAG                           => 1074,
            SPELL_ATTR2_HEALTH_FUNNEL                                 => 1075,
            SPELL_ATTR2_CHAIN_FROM_CASTER                             => 1076,
            SPELL_ATTR2_ALLOW_WHILE_INVISIBLE                         => 1078,
            SPELL_ATTR2_DO_NOT_CONSUME_IF_GAINED_DURING_CAST          => 1079,
            SPELL_ATTR2_TAME_BEAST                                    => 1080,
            SPELL_ATTR2_NOT_RESET_AUTO_ACTIONS                        => 1081,
            SPELL_ATTR2_REQ_DEAD_PET                                  => 1082,
            SPELL_ATTR2_INITIATE_COMBAT_POST_CAST_ENABLES_AUTO_ATTACK => 1084,
            SPELL_ATTR2_FAIL_ON_ALL_TARGETS_IMMUNE                    => 1085,
            SPELL_ATTR2_NO_INITIAL_THREAT                             => 1086,
            SPELL_ATTR2_IS_ARCANE_CONCENTRATION                       => 1087,
            SPELL_ATTR2_ITEM_CAST_WITH_OWNER_SKILL                    => 1088,
            SPELL_ATTR2_DONT_BLOCK_MANA_REGEN                         => 1089,
            SPELL_ATTR2_UNAFFECTED_BY_AURA_SCHOOL_IMMUNE              => 1090,
            SPELL_ATTR2_IGNORE_WEAPONSKILL                            => 1091,
            SPELL_ATTR2_NOT_AN_ACTION                                 => 1092,
            SPELL_ATTR2_ACTIVE_THREAT                                 => 1094
            // aowow - custom end
        ),
        3 => array(
            SPELL_ATTR3_ONLY_TARGET_PLAYERS =>  79,
            SPELL_ATTR3_MAIN_HAND           =>  80,
            SPELL_ATTR3_BATTLEGROUND        =>  43,
            SPELL_ATTR3_NO_INITIAL_AGGRO    =>  81,
            SPELL_ATTR3_DEATH_PERSISTENT    =>  36,
            SPELL_ATTR3_IGNORE_HIT_RESULT   => -35,
            SPELL_ATTR3_REQ_WAND            =>  82,         // unused attribute
            SPELL_ATTR3_REQ_OFFHAND         =>  83,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR3_PVP_ENABLING                          => 1096,
            SPELL_ATTR3_IGNORE_PROC_SUBCLASS_MASK             => 1097,
            SPELL_ATTR3_NO_CASTING_BAR_TEXT                   => 1098,
            SPELL_ATTR3_COMPLETELY_BLOCKED                    => 1099,
            SPELL_ATTR3_IGNORE_RESURRECTION_TIMER             => 1100,
            SPELL_ATTR3_NO_DURABILTIY_LOSS                    => 1101,
            SPELL_ATTR3_NO_AVOIDANCE                          => 1102,
            SPELL_ATTR3_STACK_FOR_DIFF_CASTERS                => 1103,
            SPELL_ATTR3_NOT_A_PROC                            => 1105,
            SPELL_ATTR3_ONLY_TARGET_GHOSTS                    => 1108,
            SPELL_ATTR3_DONT_DISPLAY_CHANNEL_BAR              => 1109,
            SPELL_ATTR3_IS_HONORLESS_TARGET                   => 1110,
            SPELL_ATTR3_NORMAL_RANGED_ATTACK                  => 1111,
            SPELL_ATTR3_CANT_TRIGGER_PROC                     => 1112,
            SPELL_ATTR3_DISABLE_PROC                          => 1115,
            SPELL_ATTR3_ONLY_PROC_OUTDOORS                    => 1117,
            SPELL_ATTR3_NO_DAMAGE_HISTORY                     => 1119,
            SPELL_ATTR3_TREAT_AS_PERIODIC                     => 1121,
            SPELL_ATTR3_CAN_PROC_FROM_PROCS                   => 1122,
            SPELL_ATTR3_DRAIN_SOUL                            => 1123,
            SPELL_ATTR3_IGNORE_CASTER_AND_TARGET_RESTRICTIONS => 1124,
            SPELL_ATTR3_NO_DONE_BONUS                         => 1125,
            SPELL_ATTR3_DONT_DISPLAY_RANGE                    => 1126,
            SPELL_ATTR3_NOT_ON_AOE_IMMUNE                     => 1127
            // aowow - custom end
        ),
        4 => array(
            SPELL_ATTR4_FADES_WHILE_LOGGED_OUT =>  85,
            SPELL_ATTR4_NOT_STEALABLE          => -39,
            SPELL_ATTR4_NOT_USABLE_IN_ARENA    => -44,
            SPELL_ATTR4_USABLE_IN_ARENA        =>  44,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR4_IGNORE_RESISTANCES        => 1128,
            SPELL_ATTR4_PROC_ONLY_ON_CASTER       => 1129,
            SPELL_ATTR4_NO_HELPFUL_THREAT         => 1131,
            SPELL_ATTR4_NO_HARMFUL_THREAT         => 1132,
            SPELL_ATTR4_ALLOW_CLIENT_TARGETING    => 1133,
            SPELL_ATTR4_CAN_CAST_WHILE_CASTING    => 1135,
            SPELL_ATTR4_FIXED_DAMAGE              => 1136,
            SPELL_ATTR4_TRIGGER_ACTIVATE          => 1137,
            SPELL_ATTR4_SPELL_VS_EXTEND_COST      => 1138,
            SPELL_ATTR4_NO_PARTIAL_IMMUNITY       => 1139,
            SPELL_ATTR4_AURA_IS_BUFF              => 1140,
            SPELL_ATTR4_DO_NOT_LOG_CASTER         => 1141,
            SPELL_ATTR4_DAMAGE_DOESNT_BREAK_AURAS => 1142,
            SPELL_ATTR4_NOT_IN_SPELLBOOK          => 1143,
            SPELL_ATTR4_AREA_TARGET_CHAIN         => 1146,
            SPELL_ATTR4_ALLOW_PROC_WHILE_SITTING  => 1147,
            SPELL_ATTR4_NOT_CHECK_SELFCAST_POWER  => 1148,
            SPELL_ATTR4_DONT_REMOVE_IN_ARENA      => 1149,
            SPELL_ATTR4_PROC_SUPPRESS_SWING_ANIM  => 1150,
            SPELL_ATTR4_CANT_TRIGGER_ITEM_SPELLS  => 1151,
            SPELL_ATTR4_AUTO_RANGED_COMBAT        => 1152,
            SPELL_ATTR4_IS_PET_SCALING            => 1153,
            SPELL_ATTR4_CAST_ONLY_IN_OUTLAND      => 1154,
            SPELL_ATTR4_FORCE_DISPLAY_CASTBAR     => 1155,
            SPELL_ATTR4_IGNORE_COMBAT_TIMER       => 1156,
            SPELL_ATTR4_AURA_BOUNCE_FAILS_SPELL   => 1157,
            SPELL_ATTR4_USE_FACING_FROM_SPELL     => 1159
            // aowow - custom end
        ),
        5 => array(
            SPELL_ATTR5_USABLE_WHILE_STUNNED    => 42,
            SPELL_ATTR5_SINGLE_TARGET_SPELL     => 86,
            SPELL_ATTR5_START_PERIODIC_AT_APPLY => 87,
            SPELL_ATTR5_USABLE_WHILE_FEARED     => 89,
            SPELL_ATTR5_USABLE_WHILE_CONFUSED   => 88,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR5_CAN_CHANNEL_WHEN_MOVING                        => 1160,
            SPELL_ATTR5_NO_REAGENT_WHILE_PREP                          => 1161,
            SPELL_ATTR5_REMOVE_ON_ARENA_ENTER                          => 1162,
            SPELL_ATTR5_TRIGGERS_CHANNELING                            => 1164,
            SPELL_ATTR5_IGNORE_AREA_EFFECT_PVP_CHECK                   => 1166,
            SPELL_ATTR5_NOT_ON_PLAYER                                  => 1167,
            SPELL_ATTR5_CANT_TARGET_PLAYER_CONTROLLED                  => 1168,
            SPELL_ATTR5_HIDE_DURATION                                  => 1170,
            SPELL_ATTR5_ALLOW_TARGET_OF_TARGET_AS_TARGET               => 1171,
            SPELL_ATTR5_MELEE_CHAIN_TARGETING                          => 1172,
            SPELL_ATTR5_HASTE_AFFECT_DURATION                          => 1173,
            SPELL_ATTR5_NOT_USABLE_WHILE_CHARMED                       => 1174,
            SPELL_ATTR5_TREAT_AS_AREA_EFFECT                           => 1175,
            SPELL_ATTR5_AURA_AFFECTS_NOT_JUST_REQ_EQUIPPED_ITEM        => 1176,
            SPELL_ATTR5_DONT_TURN_DURING_CAST                          => 1179,
            SPELL_ATTR5_DO_NOT_ATTEMPT_A_PET_RESUMMON_WHEN_DISMOUNTING => 1180,
            SPELL_ATTR5_IGNORE_TARGET_REQUIREMENTS                     => 1181,
            SPELL_ATTR5_NOT_ON_TRIVIAL                                 => 1182,
            SPELL_ATTR5_NO_PARTIAL_RESISTS                             => 1183,
            SPELL_ATTR5_IGNORE_CASTER_REQUIREMENTS                     => 1184,
            SPELL_ATTR5_ALWAYS_LINE_OF_SIGHT                           => 1185,
            SPELL_ATTR5_SKIP_CHECKCAST_LOS_CHECK                       => 1186,
            SPELL_ATTR5_DONT_SHOW_AURA_IF_SELF_CAST                    => 1187,
            SPELL_ATTR5_DONT_SHOW_AURA_IF_NOT_SELF_CAST                => 1188,
            SPELL_ATTR5_AURA_UNIQUE_PER_CASTER                         => 1189,
            SPELL_ATTR5_ALWAYS_SHOW_GROUND_TEXTURE                     => 1190,
            SPELL_ATTR5_ADD_MELEE_HIT_RATING                           => 1191
            // aowow - custom end
        ),
        6 => array(
            SPELL_ATTR6_ONLY_IN_ARENA        => 90,         // unused attribute
            SPELL_ATTR6_NOT_IN_RAID_INSTANCE => 91,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR6_DONT_DISPLAY_COOLDOWN                           => 1192,
            SPELL_ATTR6_IGNORE_CASTER_AURAS                             => 1194,
            SPELL_ATTR6_ASSIST_IGNORE_IMMUNE_FLAG                       => 1195,
            SPELL_ATTR6_IGNORE_FOR_MOD_TIME_RATE                        => 1196,
            SPELL_ATTR6_DONT_CONSUME_PROC_CHARGES                       => 1197,
            SPELL_ATTR6_USE_SPELL_CAST_EVENT                            => 1198,
            SPELL_ATTR6_AURA_IS_WEAPON_PROC                             => 1199,
            SPELL_ATTR6_CANT_TARGET_CROWD_CONTROLLED                    => 1200,
            SPELL_ATTR6_ALLOW_ON_CHARMED_TARGETS                        => 1201,
            SPELL_ATTR6_CAN_TARGET_POSSESSED_FRIENDS                    => 1202,
            SPELL_ATTR6_CASTABLE_WHILE_ON_VEHICLE                       => 1204,
            SPELL_ATTR6_CAN_TARGET_INVISIBLE                            => 1205,
            SPELL_ATTR6_AI_PRIMARY_RANGED_ATTACK                        => 1206,
            SPELL_ATTR6_NO_PUSHBACK                                     => 1207,
            SPELL_ATTR6_NO_JUMP_PATHING                                 => 1208,
            SPELL_ATTR6_ALLOW_EQUIP_WHILE_CASTING                       => 1209,
            SPELL_ATTR6_CAST_BY_CHARMER                                 => 1210,
            SPELL_ATTR6_DELAY_COMBAT_TIMER_DURING_CAST                  => 1211,
            SPELL_ATTR6_ONLY_VISIBLE_TO_CASTER                          => 1212,
            SPELL_ATTR6_ABSORB_CANNOT_BE_IGNORE                         => 1214,
            SPELL_ATTR6_TAPS_IMMEDIATELY                                => 1215,
            SPELL_ATTR6_CAN_TARGET_UNTARGETABLE                         => 1216,
            SPELL_ATTR6_NOT_RESET_SWING_IF_INSTANT                      => 1217,
            SPELL_ATTR6_VEHICLE_IMMUNITY_CATEGORY                       => 1218,
            SPELL_ATTR6_LIMIT_PCT_HEALING_MODS                          => 1219,
            SPELL_ATTR6_DO_NOT_AUTO_SELECT_TARGET_WITH_INITIATES_COMBAT => 1220,
            SPELL_ATTR6_LIMIT_PCT_DAMAGE_MODS                           => 1221,
            SPELL_ATTR6_DISABLE_TIED_EFFECT_POINTS                      => 1222,
            SPELL_ATTR6_IGNORE_CATEGORY_COOLDOWN_MODS                   => 1223
            // aowow - custom end
        ),
        7 => array(
            SPELL_ATTR7_DISABLE_AURA_WHILE_DEAD => 92,      // aka Paladin Aura
            SPELL_ATTR7_SUMMON_PLAYER_TOTEM     => 93,
            // aowow - custom start: one filter per attribute bit
            SPELL_ATTR7_IGNORE_DURATION_MODS                          => 1225,
            SPELL_ATTR7_IS_CHEAT_SPELL                                => 1227,
            SPELL_ATTR7_TREAT_AS_RAID_BUFF                            => 1228,
            SPELL_ATTR7_NO_PUSHBACK_ON_DAMAGE                         => 1230,
            SPELL_ATTR7_PREPARE_FOR_VEHICLE_CONTROL_END               => 1231,
            SPELL_ATTR7_HORDE_ONLY                                    => 1232,
            SPELL_ATTR7_ALLIANCE_ONLY                                 => 1233,
            SPELL_ATTR7_DISPEL_CHARGES                                => 1234,
            SPELL_ATTR7_INTERRUPT_ONLY_NONPLAYER                      => 1235,
            SPELL_ATTR7_CAN_CAUSE_SILENCE                             => 1236,
            SPELL_ATTR7_NO_UI_NOT_INTERRUPTIBLE                       => 1237,
            SPELL_ATTR7_RECAST_ON_RESUMMON                            => 1238,
            SPELL_ATTR7_RESET_SWING_TIMER_AT_SPELL_START              => 1239,
            SPELL_ATTR7_CAN_RESTORE_SECONDARY_POWER                   => 1240,
            SPELL_ATTR7_DO_NOT_LOG_PVP_KILL                           => 1241,
            SPELL_ATTR7_HAS_CHARGE_EFFECT                             => 1242,
            SPELL_ATTR7_ZONE_TELEPORT                                 => 1243,
            SPELL_ATTR7_NO_CLIENT_FAIL_WHILE_STUNNED_FLEEING_CONFUSED => 1244,
            SPELL_ATTR7_RETAIN_COOLDOWN_THROUGH_LOAD                  => 1245,
            SPELL_ATTR7_IGNORE_COLD_WEATHER_FLYING                    => 1246,
            SPELL_ATTR7_CANT_DODGE                                    => 1247,
            SPELL_ATTR7_CANT_PARRY                                    => 1248,
            SPELL_ATTR7_CANT_MISS                                     => 1249,
            SPELL_ATTR7_TREAT_AS_NPC_AOE                              => 1250,
            SPELL_ATTR7_BYPASS_NO_RESURRECT_AURA                      => 1251,
            SPELL_ATTR7_CONSOLIDATED_RAID_BUFF                        => 1252,
            SPELL_ATTR7_REFLECTION_ONLY_DEFENDS                       => 1253,
            SPELL_ATTR7_CAN_PROC_FROM_SUPPRESSED_TARGET_PROCS         => 1254,
            SPELL_ATTR7_CLIENT_INDICATOR                              => 1255
            // aowow - custom end
        )
    );

    // aowow - custom: TrinityCore SpellCustomAttributes (spell_custom_attr.attributes; see includes/defines.php) => cr
    public static array $customAttrFilter = array(
        SPELL_ATTR0_CU_ENCHANT_PROC                  => 130,
        SPELL_ATTR0_CU_CONE_BACK                     => 131,
        SPELL_ATTR0_CU_CONE_LINE                     => 132,
        SPELL_ATTR0_CU_SHARE_DAMAGE                  => 133,
        SPELL_ATTR0_CU_NO_INITIAL_THREAT             => 134,
        SPELL_ATTR0_CU_AURA_CC                       => 135,
        SPELL_ATTR0_CU_DONT_BREAK_STEALTH             => 136,
        SPELL_ATTR0_CU_CAN_CRIT                       => 137,
        SPELL_ATTR0_CU_DIRECT_DAMAGE                  => 138,
        SPELL_ATTR0_CU_CHARGE                         => 139,
        SPELL_ATTR0_CU_PICKPOCKET                     => 140,
        SPELL_ATTR0_CU_ROLLING_PERIODIC               => 141,
        SPELL_ATTR0_CU_NEGATIVE_EFF0                  => 142,
        SPELL_ATTR0_CU_NEGATIVE_EFF1                  => 143,
        SPELL_ATTR0_CU_NEGATIVE_EFF2                  => 144,
        SPELL_ATTR0_CU_IGNORE_ARMOR                   => 145,
        SPELL_ATTR0_CU_REQ_TARGET_FACING_CASTER       => 146,
        SPELL_ATTR0_CU_REQ_CASTER_BEHIND_TARGET       => 147,
        SPELL_ATTR0_CU_ALLOW_INFLIGHT_TARGET          => 148,
        SPELL_ATTR0_CU_NEEDS_AMMO_DATA                => 149,
        SPELL_ATTR0_CU_BINARY_SPELL                   => 150,
        SPELL_ATTR0_CU_SCHOOLMASK_NORMAL_WITH_MAGIC   => 151,
        SPELL_ATTR0_CU_DEPRECATED_LIQUID_AURA         => 152,
        SPELL_ATTR0_CU_IS_TALENT                      => 153,
        SPELL_ATTR0_CU_AURA_CANNOT_BE_SAVED           => 154,
        SPELL_ATTR0_CU_CAN_TARGET_ANY_PRIVATE_OBJECT  => 155
    );

    protected string $type  = 'spells';
    protected static array $enums = array(
        204 => self::AURA_STATES,                           // aowow - custom: Spell.dbc aura states, crs is the state itself
        205 => self::AURA_STATES,
        206 => self::AURA_STATES,
        207 => self::AURA_STATES,
        9 => array(                                         // sources index
            1  => true,                                     // Any
            2  => false,                                    // None
            3  =>  SRC_CRAFTED,
            4  =>  SRC_DROP,
            6  =>  SRC_QUEST,
            7  =>  SRC_VENDOR,
            8  =>  SRC_TRAINER,
            9  =>  SRC_DISCOVERY,
            10 =>  SRC_TALENT
        ),
        22 => array(
            1 => true,                                      // Weapons
            2 => true,                                      // Armor
            3 => true,                                      // Armor Proficiencies
            4 => true,                                      // Armor Specializations
            5 => true                                       // Languages
        ),
        40 => array(                                        // damage class index
            1 => 0,                                         // none
            2 => 1,                                         // magic
            3 => 2,                                         // melee
            4 => 3                                          // ranged
        ),
        45 => array(                                        // power type index (in the future will be PowerType.db2/powerTypeEnum values, hardcoded in 335a)
          // 1 => ??,                                       // burning embers
          // 2 => ??,                                       // chi
          // 3 => ??,                                       // demonic fury
             4 => POWER_ENERGY,                             // energy
             5 => POWER_FOCUS,                              // focus
             6 => POWER_HEALTH,                             // health
          // 7 => ??,                                       // holy power
             8 => POWER_MANA,                               // mana
             9 => POWER_RAGE,                               // rage
            10 => POWER_RUNE,                               // runes
            11 => POWER_RUNIC_POWER,                        // runic power
         // 12 => ??,                                       // shadow orbs
         // 13 => ??,                                       // soul shard
            14 => POWER_HAPPINESS,                          // happiness        v custom v
            15 => -1,                                       // ammo
            16 => -41,                                      // pyrite
            17 => -61,                                      // steam pressure
            18 => -101,                                     // heat
            19 => -121,                                     // ooze
            20 => -141,                                     // blood power
            21 => -142                                      // wrath
        )
    );

    protected static array $genericFilter = array(
         1  => [parent::CR_CALLBACK,  'cbCost',                                                                                   ], // costAbs [op] [int]
         2  => [parent::CR_NUMERIC,   'powerCostPercent', NUM_CAST_INT                                                            ], // prcntbasemanarequired
         3  => [parent::CR_BOOLEAN,   'spellFocusObject'                                                                          ], // requiresnearbyobject
         4  => [parent::CR_NUMERIC,   'trainingcost',     NUM_CAST_INT                                                            ], // trainingcost
         5  => [parent::CR_BOOLEAN,   'reqSpellId'                                                                                ], // requiresprofspec
         6  => [parent::CR_FLAG,      'cuFlags',          CUSTOM_DISABLED                                                         ], // disabled [yn]
         8  => [parent::CR_FLAG,      'cuFlags',          CUSTOM_HAS_SCREENSHOT                                                   ], // hasscreenshots
         9  => [parent::CR_CALLBACK,  'cbSource',                                                                                 ], // source [enum]
        10  => [parent::CR_FLAG,      'cuFlags',          SPELL_CU_FIRST_RANK                                                     ], // firstrank
        11  => [parent::CR_FLAG,      'cuFlags',          CUSTOM_HAS_COMMENT                                                      ], // hascomments
        12  => [parent::CR_FLAG,      'cuFlags',          SPELL_CU_LAST_RANK                                                      ], // lastrank
        13  => [parent::CR_NUMERIC,   'rankNo',           NUM_CAST_INT                                                            ], // rankno
        14  => [parent::CR_NUMERIC,   'id',               NUM_CAST_INT,                            true                           ], // id
        15  => [parent::CR_STRING,    'ic.name',                                                                                  ], // icon
        17  => [parent::CR_FLAG,      'cuFlags',          CUSTOM_HAS_VIDEO                                                        ], // hasvideos
        19  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_LEVEL_DAMAGE_CALCULATION                                    ], // scaling
        20  => [parent::CR_CALLBACK,  'cbReagents',                                                                               ], // has Reagents [yn]
        22  => [parent::CR_CALLBACK,  'cbProficiency',   null,                                     null                           ], // proficiencytype [proficiencytype]
        25  => [parent::CR_BOOLEAN,   'skillLevelYellow'                                                                          ], // rewardsskillups
        26  => [parent::CR_NUMSTRING, 'startRecoveryCategory', NUM_CAST_INT                                                       ], // gcd-cat [str]
        27  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_CHANNELED_1,                 true                           ], // channeled [yn]
        28  => [parent::CR_NUMERIC,   'castTime',         NUM_CAST_FLOAT                                                          ], // casttime [num]
        29  => [parent::CR_CALLBACK,  'cbAuraNames',                                                                              ], // appliesaura [effectauranames]
        31  => [parent::CR_CALLBACK,  'cbInverseFlag',    'attributes0',                           SPELL_ATTR0_NOT_SHAPESHIFT     ], // usablewhenshapeshifted [yn]
        33  => [parent::CR_CALLBACK,  'cbInverseFlag',    'attributes0',                           SPELL_ATTR0_CANT_USED_IN_COMBAT], // combatcastable [yn]
        34  => [parent::CR_CALLBACK,  'cbInverseFlag',    'attributes2',                           SPELL_ATTR2_CANT_CRIT          ], // chancetocrit [yn]
        35  => [parent::CR_CALLBACK,  'cbInverseFlag',    'attributes3',                           SPELL_ATTR3_IGNORE_HIT_RESULT  ], // chancetomiss [yn]
        36  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_DEATH_PERSISTENT                                            ], // persiststhroughdeath [yn]
        38  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_ONLY_STEALTHED                                              ], // requiresstealth [yn]
        39  => [parent::CR_FLAG,      'attributes4',      SPELL_ATTR4_NOT_STEALABLE                                               ], // spellstealable [yn]
        40  => [parent::CR_ENUM,      'damageClass'                                                                               ], // damagetype [damagetype]
        41  => [parent::CR_FLAG,      'stanceMask',       (1 << (22 - 1))                                                         ], // requiresmetamorphosis [yn]
        42  => [parent::CR_FLAG,      'attributes5',      SPELL_ATTR5_USABLE_WHILE_STUNNED                                        ], // usablewhenstunned [yn]
        43  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_BATTLEGROUND                                                ], // usableinbgs [yn]
        44  => [parent::CR_FLAG,      'attributes4',      SPELL_ATTR4_USABLE_IN_ARENA                                             ], // usableinarenas [yn]
        45  => [parent::CR_ENUM,      'powerType'                                                                                 ], // resourcetype [resourcetype]
        46  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_UNAFFECTED_BY_INVULNERABILITY                               ], // disregardimmunity [yn]
        47  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_UNAFFECTED_BY_SCHOOL_IMMUNE                                 ], // disregardschoolimmunity [yn]
        48  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_REQ_AMMO                                                    ], // reqrangedweapon [yn]
        49  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_ON_NEXT_SWING                                               ], // onnextswingplayers [yn]
        50  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_PASSIVE                                                     ], // passivespell [yn]
        51  => [parent::CR_CALLBACK,  'cbHiddenAura'                                                                              ], // hiddenaura [yn]
        52  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_ON_NEXT_SWING_2                                             ], // onnextswingnpcs [yn]
        53  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_DAYTIME_ONLY                                                ], // daytimeonly [yn]
        54  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_NIGHT_ONLY                                                  ], // nighttimeonly [yn]
        55  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_INDOORS_ONLY                                                ], // indoorsonly [yn]
        56  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_OUTDOORS_ONLY                                               ], // outdoorsonly [yn]
        57  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_CANT_CANCEL                                                 ], // uncancellableaura [yn]
        58  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_LEVEL_DAMAGE_CALCULATION                                    ], // damagedependsonlevel [yn]
        59  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_STOP_ATTACK_TARGET                                          ], // stopsautoattack [yn]
        60  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_IMPOSSIBLE_DODGE_PARRY_BLOCK                                ], // cannotavoid [yn]
        61  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_CASTABLE_WHILE_DEAD                                         ], // usabledead [yn]
        62  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_CASTABLE_WHILE_MOUNTED                                      ], // usablemounted [yn]
        63  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_DISABLED_WHILE_ACTIVE                                       ], // delayedrecoverystarttime [yn]
        64  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_CASTABLE_WHILE_SITTING                                      ], // usablesitting [yn]
        65  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_DRAIN_ALL_POWER                                             ], // usesallpower [yn]
        66  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_CHANNELED_2                                                 ], // channeled [yn]
        67  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_CANT_BE_REFLECTED                                           ], // cannotreflect [yn]
        68  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_NOT_BREAK_STEALTH                                           ], // usablestealthed [yn]
        69  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_NEGATIVE_1                                                  ], // harmful [yn]  -  WH interprets attributes1 0x80 as "all effects are harmful", but it really is CANT_BE_REFLECTED. So here is an approximation.
        70  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_CANT_TARGET_IN_COMBAT                                       ], // targetnotincombat [yn]
        71  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_NO_THREAT                                                   ], // nothreat [yn]
        72  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_IS_PICKPOCKET                                               ], // pickpocket [yn]
        73  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_DISPEL_AURAS_ON_IMMUNITY                                    ], // dispelauraonimmunity [yn]
        74  => [parent::CR_FLAG,      'attributes1',      SPELL_ATTR1_IS_FISHING                                                  ], // reqfishingpole [yn]
        75  => [parent::CR_FLAG,      'attributes2',      SPELL_ATTR2_CANT_TARGET_TAPPED                                          ], // requntappedtarget [yn]
        76  => [parent::CR_FLAG,      'attributes2',      SPELL_ATTR2_PRESERVE_ENCHANT_IN_ARENA                                   ], // targetownitem [yn
        77  => [parent::CR_FLAG,      'attributes2',      SPELL_ATTR2_NOT_NEED_SHAPESHIFT                                         ], // doesntreqshapeshift [yn]
        78  => [parent::CR_FLAG,      'attributes2',      SPELL_ATTR2_FOOD_BUFF                                                   ], // foodbuff [yn]
        79  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_ONLY_TARGET_PLAYERS                                         ], // targetonlyplayer [yn]
        80  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_MAIN_HAND                                                   ], // reqmainhand [yn]
        81  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_NO_INITIAL_AGGRO                                            ], // doesntengagetarget [yn]
        82  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_REQ_WAND                                                    ], // reqwand [yn]
        83  => [parent::CR_FLAG,      'attributes3',      SPELL_ATTR3_REQ_OFFHAND                                                 ], // reqoffhand [yn]
        84  => [parent::CR_FLAG,      'attributes0',      SPELL_ATTR0_HIDE_IN_COMBAT_LOG                                          ], // nolog [yn]
        85  => [parent::CR_FLAG,      'attributes4',      SPELL_ATTR4_FADES_WHILE_LOGGED_OUT                                      ], // auratickswhileloggedout [yn]
        86  => [parent::CR_FLAG,      'attributes5',      SPELL_ATTR5_SINGLE_TARGET_SPELL                                         ], // onlyaffectsonetarget [yn]
        87  => [parent::CR_FLAG,      'attributes5',      SPELL_ATTR5_START_PERIODIC_AT_APPLY                                     ], // startstickingatapplication [yn]
        88  => [parent::CR_FLAG,      'attributes5',      SPELL_ATTR5_USABLE_WHILE_CONFUSED                                       ], // usableconfused [yn]
        89  => [parent::CR_FLAG,      'attributes5',      SPELL_ATTR5_USABLE_WHILE_FEARED                                         ], // usablefeared [yn]
        90  => [parent::CR_FLAG,      'attributes6',      SPELL_ATTR6_ONLY_IN_ARENA                                               ], // onlyarena [yn]
        91  => [parent::CR_FLAG,      'attributes6',      SPELL_ATTR6_NOT_IN_RAID_INSTANCE                                        ], // notinraid [yn]
        92  => [parent::CR_FLAG,      'attributes7',      SPELL_ATTR7_DISABLE_AURA_WHILE_DEAD                                     ], // paladinaura [yn]
        93  => [parent::CR_FLAG,      'attributes7',      SPELL_ATTR7_SUMMON_PLAYER_TOTEM                                         ], // totemspell [yn]
        95  => [parent::CR_CALLBACK,  'cbBandageSpell'                                                                            ], // bandagespell [yn]  -  was that an attribute at one point?
        96  => [parent::CR_STAFFFLAG, 'attributes0'                                                                               ], // flags1 [flags]
        97  => [parent::CR_STAFFFLAG, 'attributes1'                                                                               ], // flags2 [flags]
        98  => [parent::CR_STAFFFLAG, 'attributes2'                                                                               ], // flags3 [flags]
        99  => [parent::CR_STAFFFLAG, 'attributes3'                                                                               ], // flags4 [flags]
        100 => [parent::CR_STAFFFLAG, 'attributes4'                                                                               ], // flags5 [flags]
        101 => [parent::CR_STAFFFLAG, 'attributes5'                                                                               ], // flags6 [flags]
        102 => [parent::CR_STAFFFLAG, 'attributes6'                                                                               ], // flags7 [flags]
        103 => [parent::CR_STAFFFLAG, 'attributes7'                                                                               ], // flags8 [flags]
        104 => [parent::CR_STAFFFLAG, 'targets'                                                                                   ], // flags9 [flags]
        105 => [parent::CR_STAFFFLAG, 'stanceMaskNot'                                                                             ], // flags10 [flags]
        106 => [parent::CR_STAFFFLAG, 'spellFamilyFlags1'                                                                         ], // flags11 [flags]
        107 => [parent::CR_STAFFFLAG, 'spellFamilyFlags2'                                                                         ], // flags12 [flags]
        108 => [parent::CR_STAFFFLAG, 'spellFamilyFlags3'                                                                         ], // flags13 [flags]
        109 => [parent::CR_CALLBACK,  'cbEffectNames'                                                                             ], // effecttype [effecttype]
     // 110 => [parent::CR_NYI_PH,    null,               null,                                    null                           ], // scalingap [yn]  // unreasonably complex for now
     // 111 => [parent::CR_NYI_PH,    null,               null,                                    null                           ], // scalingsp [yn]  // unreasonably complex for now
        114 => [parent::CR_CALLBACK,  'cbReqFaction'                                                                              ], // requiresfaction [side]
        116 => [parent::CR_BOOLEAN,   'startRecoveryTime'                                                                         ], // onGlobalCooldown [yn]
        117 => [parent::CR_NUMERIC,   'sr.rangeMaxHostile', NUM_CAST_INT                                                          ], // maximumRange_stc [num]
        118 => [parent::CR_NUMERIC,   'sr.rangeMinHostile', NUM_CAST_INT                                                          ], // minimumRange_stc [num]
        120 => [parent::CR_CALLBACK,  'cbModifiesSpell'                                                                           ], // modifiesSpell_filter [str]
     // 121 => [parent::CR_NYI_PH,    null                                                                                        ], // inMyFavorites_stc [yn]
        129 => [parent::CR_CALLBACK,  'cbGivePower'                                                                               ], // givesResourceType_stc [resourcetype]
        // aowow - custom start: TrinityCore SpellCustomAttributes (spell_custom_attr.attributes); not baked into ::spell, so
        // each is resolved live against DB::World() rather than through a column on this table (see cbCustomAttr())
        130 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_ENCHANT_PROC                                           ], // customattrenchantproc [yn]
        131 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_CONE_BACK                                              ], // customattrconeback [yn]
        132 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_CONE_LINE                                              ], // customattrconeline [yn]
        133 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_SHARE_DAMAGE                                           ], // customattrsharedamage [yn]
        134 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_NO_INITIAL_THREAT                                      ], // customattrnoinitialthreat [yn]
        135 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_AURA_CC                                                ], // customattrauracc [yn]
        136 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_DONT_BREAK_STEALTH                                     ], // customattrdontbreakstealth [yn]
        137 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_CAN_CRIT                                               ], // customattrcancrit [yn]
        138 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_DIRECT_DAMAGE                                          ], // customattrdirectdamage [yn]
        139 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_CHARGE                                                 ], // customattrcharge [yn]
        140 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_PICKPOCKET                                             ], // customattrpickpocket [yn]
        141 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_ROLLING_PERIODIC                                       ], // customattrrollingperiodic [yn]
        142 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_NEGATIVE_EFF0                                          ], // customattrnegativeeff0 [yn]
        143 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_NEGATIVE_EFF1                                          ], // customattrnegativeeff1 [yn]
        144 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_NEGATIVE_EFF2                                          ], // customattrnegativeeff2 [yn]
        145 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_IGNORE_ARMOR                                           ], // customattrignorearmor [yn]
        146 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_REQ_TARGET_FACING_CASTER                               ], // customattrreqtargetfacingcaster [yn]
        147 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_REQ_CASTER_BEHIND_TARGET                               ], // customattrreqcasterbehindtarget [yn]
        148 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_ALLOW_INFLIGHT_TARGET                                  ], // customattrallowinflighttarget [yn]
        149 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_NEEDS_AMMO_DATA                                        ], // customattrneedsammodata [yn]
        150 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_BINARY_SPELL                                           ], // customattrbinaryspell [yn]
        151 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_SCHOOLMASK_NORMAL_WITH_MAGIC                           ], // customattrschoolmasknormalwithmagic [yn]
        152 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_DEPRECATED_LIQUID_AURA                                 ], // customattrdeprecatedliquidaura [yn]
        153 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_IS_TALENT                                              ], // customattristalent [yn]
        154 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_AURA_CANNOT_BE_SAVED                                   ], // customattrauracannotbesaved [yn]
        155 => [parent::CR_CALLBACK,  'cbCustomAttr',       SPELL_ATTR0_CU_CAN_TARGET_ANY_PRIVATE_OBJECT                          ], // customattrcantargetanyprivateobject [yn]
        156 => [parent::CR_CALLBACK,  'cbAttributeAura',    AttributeIndex::FILTER_SCHOOL,           AttributeIndex::MAX_SCHOOL    ], // aurabyschool [resistance] // aowow - custom
        157 => [parent::CR_CALLBACK,  'cbAttributeAura',    AttributeIndex::FILTER_STAT,             AttributeIndex::MAX_STAT      ], // aurabystat [stat] // aowow - custom
        158 => [parent::CR_CALLBACK,  'cbAttributeAura',    AttributeIndex::FILTER_RATING,           AttributeIndex::MAX_RATING    ], // aurabyrating [combatrating] // aowow - custom
        // aowow - custom end
        // aowow - custom start: one [yn] criterion per Spell.dbc attribute bit without a named criterion above;
        // cr = 1000 + 32 * attributes field + bit (see $attributesFilter)
        1000 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_PROC_FAILURE_BURNS_CHARGE                                 ], // attr0_0 [yn]
        1003 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_IS_REPLENISHMENT                                          ], // attr0_3 [yn]
        1004 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_ABILITY                                                   ], // attr0_4 [yn]
        1005 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_TRADESPELL                                                ], // attr0_5 [yn]
        1007 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_HIDDEN_CLIENTSIDE                                         ], // attr0_7 [yn]
        1009 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_TARGET_MAINHAND_ITEM                                      ], // attr0_9 [yn]
        1011 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_WEARER_CASTS_PROC_TRIGGER                                 ], // attr0_11 [yn]
        1018 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_DONT_AFFECT_SHEATH_STATE                                  ], // attr0_18 [yn]
        1022 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_CAST_TRACK_TARGET                                         ], // attr0_22 [yn]
        1030 => [parent::CR_FLAG,      'attributes0',     SPELL_ATTR0_HEARTBEAT_RESIST_CHECK                                    ], // attr0_30 [yn]
        1032 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_DISMISS_PET                                               ], // attr1_0 [yn]
        1035 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_CANT_BE_REDIRECTED                                        ], // attr1_3 [yn]
        1036 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_NO_SKILL_INCREASE                                         ], // attr1_4 [yn]
        1041 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_MELEE_COMBAT_START                                        ], // attr1_9 [yn]
        1043 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_DONT_REFRESH_DURATION_ON_RECAST                           ], // attr1_11 [yn]
        1045 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_FARSIGHT                                                  ], // attr1_13 [yn]
        1046 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_CHANNEL_TRACK_TARGET                                      ], // attr1_14 [yn]
        1049 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_UNAUTOCASTABLE_BY_PET                                     ], // attr1_17 [yn]
        1050 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_PREVENTS_ANIM                                             ], // attr1_18 [yn]
        1051 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_CANT_TARGET_SELF                                          ], // attr1_19 [yn]
        1052 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_FINISHING_MOVE_DAMAGE                                     ], // attr1_20 [yn]
        1053 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_THREAT_ONLY_ON_MISS                                       ], // attr1_21 [yn]
        1054 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_FINISHING_MOVE_DURATION                                   ], // attr1_22 [yn]
        1055 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_IGNORE_OWNERS_DEATH                                       ], // attr1_23 [yn]
        1057 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_AURA_STAYS_AFTER_COMBAT                                   ], // attr1_25 [yn]
        1058 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_REQUIRE_ALL_TARGETS                                       ], // attr1_26 [yn]
        1059 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_DISCOUNT_POWER_ON_MISS                                    ], // attr1_27 [yn]
        1061 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_CHANNEL_DISPLAY_SPELL_NAME                                ], // attr1_29 [yn]
        1062 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_ENABLE_AT_DODGE                                           ], // attr1_30 [yn]
        1063 => [parent::CR_FLAG,      'attributes1',     SPELL_ATTR1_CAST_WHEN_LEARNED                                         ], // attr1_31 [yn]
        1064 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_CAN_TARGET_DEAD                                           ], // attr2_0 [yn]
        1065 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_NO_SHAPESHIFT_UI                                          ], // attr2_1 [yn]
        1066 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_CAN_TARGET_NOT_IN_LOS                                     ], // attr2_2 [yn]
        1067 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_ALLOW_LOW_LEVEL_BUFF                                      ], // attr2_3 [yn]
        1068 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_DISPLAY_IN_STANCE_BAR                                     ], // attr2_4 [yn]
        1069 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_AUTOREPEAT_FLAG                                           ], // attr2_5 [yn]
        1071 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_DO_NOT_REPORT_SPELL_FAILURE                               ], // attr2_7 [yn]
        1073 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_ALWAYS_CAST_AS_UNIT                                       ], // attr2_9 [yn]
        1074 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_SPECIAL_TAMING_FLAG                                       ], // attr2_10 [yn]
        1075 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_HEALTH_FUNNEL                                             ], // attr2_11 [yn]
        1076 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_CHAIN_FROM_CASTER                                         ], // attr2_12 [yn]
        1078 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_ALLOW_WHILE_INVISIBLE                                     ], // attr2_14 [yn]
        1079 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_DO_NOT_CONSUME_IF_GAINED_DURING_CAST                      ], // attr2_15 [yn]
        1080 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_TAME_BEAST                                                ], // attr2_16 [yn]
        1081 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_NOT_RESET_AUTO_ACTIONS                                    ], // attr2_17 [yn]
        1082 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_REQ_DEAD_PET                                              ], // attr2_18 [yn]
        1084 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_INITIATE_COMBAT_POST_CAST_ENABLES_AUTO_ATTACK             ], // attr2_20 [yn]
        1085 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_FAIL_ON_ALL_TARGETS_IMMUNE                                ], // attr2_21 [yn]
        1086 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_NO_INITIAL_THREAT                                         ], // attr2_22 [yn]
        1087 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_IS_ARCANE_CONCENTRATION                                   ], // attr2_23 [yn]
        1088 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_ITEM_CAST_WITH_OWNER_SKILL                                ], // attr2_24 [yn]
        1089 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_DONT_BLOCK_MANA_REGEN                                     ], // attr2_25 [yn]
        1090 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_UNAFFECTED_BY_AURA_SCHOOL_IMMUNE                          ], // attr2_26 [yn]
        1091 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_IGNORE_WEAPONSKILL                                        ], // attr2_27 [yn]
        1092 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_NOT_AN_ACTION                                             ], // attr2_28 [yn]
        1094 => [parent::CR_FLAG,      'attributes2',     SPELL_ATTR2_ACTIVE_THREAT                                             ], // attr2_30 [yn]
        1096 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_PVP_ENABLING                                              ], // attr3_0 [yn]
        1097 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_IGNORE_PROC_SUBCLASS_MASK                                 ], // attr3_1 [yn]
        1098 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NO_CASTING_BAR_TEXT                                       ], // attr3_2 [yn]
        1099 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_COMPLETELY_BLOCKED                                        ], // attr3_3 [yn]
        1100 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_IGNORE_RESURRECTION_TIMER                                 ], // attr3_4 [yn]
        1101 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NO_DURABILTIY_LOSS                                        ], // attr3_5 [yn]
        1102 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NO_AVOIDANCE                                              ], // attr3_6 [yn]
        1103 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_STACK_FOR_DIFF_CASTERS                                    ], // attr3_7 [yn]
        1105 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NOT_A_PROC                                                ], // attr3_9 [yn]
        1108 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_ONLY_TARGET_GHOSTS                                        ], // attr3_12 [yn]
        1109 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_DONT_DISPLAY_CHANNEL_BAR                                  ], // attr3_13 [yn]
        1110 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_IS_HONORLESS_TARGET                                       ], // attr3_14 [yn]
        1111 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NORMAL_RANGED_ATTACK                                      ], // attr3_15 [yn]
        1112 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_CANT_TRIGGER_PROC                                         ], // attr3_16 [yn]
        1115 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_DISABLE_PROC                                              ], // attr3_19 [yn]
        1117 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_ONLY_PROC_OUTDOORS                                        ], // attr3_21 [yn]
        1119 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NO_DAMAGE_HISTORY                                         ], // attr3_23 [yn]
        1121 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_TREAT_AS_PERIODIC                                         ], // attr3_25 [yn]
        1122 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_CAN_PROC_FROM_PROCS                                       ], // attr3_26 [yn]
        1123 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_DRAIN_SOUL                                                ], // attr3_27 [yn]
        1124 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_IGNORE_CASTER_AND_TARGET_RESTRICTIONS                     ], // attr3_28 [yn]
        1125 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NO_DONE_BONUS                                             ], // attr3_29 [yn]
        1126 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_DONT_DISPLAY_RANGE                                        ], // attr3_30 [yn]
        1127 => [parent::CR_FLAG,      'attributes3',     SPELL_ATTR3_NOT_ON_AOE_IMMUNE                                         ], // attr3_31 [yn]
        1128 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_IGNORE_RESISTANCES                                        ], // attr4_0 [yn]
        1129 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_PROC_ONLY_ON_CASTER                                       ], // attr4_1 [yn]
        1131 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_NO_HELPFUL_THREAT                                         ], // attr4_3 [yn]
        1132 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_NO_HARMFUL_THREAT                                         ], // attr4_4 [yn]
        1133 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_ALLOW_CLIENT_TARGETING                                    ], // attr4_5 [yn]
        1135 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_CAN_CAST_WHILE_CASTING                                    ], // attr4_7 [yn]
        1136 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_FIXED_DAMAGE                                              ], // attr4_8 [yn]
        1137 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_TRIGGER_ACTIVATE                                          ], // attr4_9 [yn]
        1138 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_SPELL_VS_EXTEND_COST                                      ], // attr4_10 [yn]
        1139 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_NO_PARTIAL_IMMUNITY                                       ], // attr4_11 [yn]
        1140 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_AURA_IS_BUFF                                              ], // attr4_12 [yn]
        1141 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_DO_NOT_LOG_CASTER                                         ], // attr4_13 [yn]
        1142 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_DAMAGE_DOESNT_BREAK_AURAS                                 ], // attr4_14 [yn]
        1143 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_NOT_IN_SPELLBOOK                                          ], // attr4_15 [yn]
        1146 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_AREA_TARGET_CHAIN                                         ], // attr4_18 [yn]
        1147 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_ALLOW_PROC_WHILE_SITTING                                  ], // attr4_19 [yn]
        1148 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_NOT_CHECK_SELFCAST_POWER                                  ], // attr4_20 [yn]
        1149 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_DONT_REMOVE_IN_ARENA                                      ], // attr4_21 [yn]
        1150 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_PROC_SUPPRESS_SWING_ANIM                                  ], // attr4_22 [yn]
        1151 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_CANT_TRIGGER_ITEM_SPELLS                                  ], // attr4_23 [yn]
        1152 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_AUTO_RANGED_COMBAT                                        ], // attr4_24 [yn]
        1153 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_IS_PET_SCALING                                            ], // attr4_25 [yn]
        1154 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_CAST_ONLY_IN_OUTLAND                                      ], // attr4_26 [yn]
        1155 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_FORCE_DISPLAY_CASTBAR                                     ], // attr4_27 [yn]
        1156 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_IGNORE_COMBAT_TIMER                                       ], // attr4_28 [yn]
        1157 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_AURA_BOUNCE_FAILS_SPELL                                   ], // attr4_29 [yn]
        1159 => [parent::CR_FLAG,      'attributes4',     SPELL_ATTR4_USE_FACING_FROM_SPELL                                     ], // attr4_31 [yn]
        1160 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_CAN_CHANNEL_WHEN_MOVING                                   ], // attr5_0 [yn]
        1161 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_NO_REAGENT_WHILE_PREP                                     ], // attr5_1 [yn]
        1162 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_REMOVE_ON_ARENA_ENTER                                     ], // attr5_2 [yn]
        1164 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_TRIGGERS_CHANNELING                                       ], // attr5_4 [yn]
        1166 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_IGNORE_AREA_EFFECT_PVP_CHECK                              ], // attr5_6 [yn]
        1167 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_NOT_ON_PLAYER                                             ], // attr5_7 [yn]
        1168 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_CANT_TARGET_PLAYER_CONTROLLED                             ], // attr5_8 [yn]
        1170 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_HIDE_DURATION                                             ], // attr5_10 [yn]
        1171 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_ALLOW_TARGET_OF_TARGET_AS_TARGET                          ], // attr5_11 [yn]
        1172 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_MELEE_CHAIN_TARGETING                                     ], // attr5_12 [yn]
        1173 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_HASTE_AFFECT_DURATION                                     ], // attr5_13 [yn]
        1174 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_NOT_USABLE_WHILE_CHARMED                                  ], // attr5_14 [yn]
        1175 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_TREAT_AS_AREA_EFFECT                                      ], // attr5_15 [yn]
        1176 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_AURA_AFFECTS_NOT_JUST_REQ_EQUIPPED_ITEM                   ], // attr5_16 [yn]
        1179 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_DONT_TURN_DURING_CAST                                     ], // attr5_19 [yn]
        1180 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_DO_NOT_ATTEMPT_A_PET_RESUMMON_WHEN_DISMOUNTING            ], // attr5_20 [yn]
        1181 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_IGNORE_TARGET_REQUIREMENTS                                ], // attr5_21 [yn]
        1182 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_NOT_ON_TRIVIAL                                            ], // attr5_22 [yn]
        1183 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_NO_PARTIAL_RESISTS                                        ], // attr5_23 [yn]
        1184 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_IGNORE_CASTER_REQUIREMENTS                                ], // attr5_24 [yn]
        1185 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_ALWAYS_LINE_OF_SIGHT                                      ], // attr5_25 [yn]
        1186 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_SKIP_CHECKCAST_LOS_CHECK                                  ], // attr5_26 [yn]
        1187 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_DONT_SHOW_AURA_IF_SELF_CAST                               ], // attr5_27 [yn]
        1188 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_DONT_SHOW_AURA_IF_NOT_SELF_CAST                           ], // attr5_28 [yn]
        1189 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_AURA_UNIQUE_PER_CASTER                                    ], // attr5_29 [yn]
        1190 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_ALWAYS_SHOW_GROUND_TEXTURE                                ], // attr5_30 [yn]
        1191 => [parent::CR_FLAG,      'attributes5',     SPELL_ATTR5_ADD_MELEE_HIT_RATING                                      ], // attr5_31 [yn]
        1192 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_DONT_DISPLAY_COOLDOWN                                     ], // attr6_0 [yn]
        1194 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_IGNORE_CASTER_AURAS                                       ], // attr6_2 [yn]
        1195 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_ASSIST_IGNORE_IMMUNE_FLAG                                 ], // attr6_3 [yn]
        1196 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_IGNORE_FOR_MOD_TIME_RATE                                  ], // attr6_4 [yn]
        1197 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_DONT_CONSUME_PROC_CHARGES                                 ], // attr6_5 [yn]
        1198 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_USE_SPELL_CAST_EVENT                                      ], // attr6_6 [yn]
        1199 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_AURA_IS_WEAPON_PROC                                       ], // attr6_7 [yn]
        1200 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_CANT_TARGET_CROWD_CONTROLLED                              ], // attr6_8 [yn]
        1201 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_ALLOW_ON_CHARMED_TARGETS                                  ], // attr6_9 [yn]
        1202 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_CAN_TARGET_POSSESSED_FRIENDS                              ], // attr6_10 [yn]
        1204 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_CASTABLE_WHILE_ON_VEHICLE                                 ], // attr6_12 [yn]
        1205 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_CAN_TARGET_INVISIBLE                                      ], // attr6_13 [yn]
        1206 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_AI_PRIMARY_RANGED_ATTACK                                  ], // attr6_14 [yn]
        1207 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_NO_PUSHBACK                                               ], // attr6_15 [yn]
        1208 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_NO_JUMP_PATHING                                           ], // attr6_16 [yn]
        1209 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_ALLOW_EQUIP_WHILE_CASTING                                 ], // attr6_17 [yn]
        1210 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_CAST_BY_CHARMER                                           ], // attr6_18 [yn]
        1211 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_DELAY_COMBAT_TIMER_DURING_CAST                            ], // attr6_19 [yn]
        1212 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_ONLY_VISIBLE_TO_CASTER                                    ], // attr6_20 [yn]
        1214 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_ABSORB_CANNOT_BE_IGNORE                                   ], // attr6_22 [yn]
        1215 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_TAPS_IMMEDIATELY                                          ], // attr6_23 [yn]
        1216 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_CAN_TARGET_UNTARGETABLE                                   ], // attr6_24 [yn]
        1217 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_NOT_RESET_SWING_IF_INSTANT                                ], // attr6_25 [yn]
        1218 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_VEHICLE_IMMUNITY_CATEGORY                                 ], // attr6_26 [yn]
        1219 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_LIMIT_PCT_HEALING_MODS                                    ], // attr6_27 [yn]
        1220 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_DO_NOT_AUTO_SELECT_TARGET_WITH_INITIATES_COMBAT           ], // attr6_28 [yn]
        1221 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_LIMIT_PCT_DAMAGE_MODS                                     ], // attr6_29 [yn]
        1222 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_DISABLE_TIED_EFFECT_POINTS                                ], // attr6_30 [yn]
        1223 => [parent::CR_FLAG,      'attributes6',     SPELL_ATTR6_IGNORE_CATEGORY_COOLDOWN_MODS                             ], // attr6_31 [yn]
        1225 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_IGNORE_DURATION_MODS                                      ], // attr7_1 [yn]
        1227 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_IS_CHEAT_SPELL                                            ], // attr7_3 [yn]
        1228 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_TREAT_AS_RAID_BUFF                                        ], // attr7_4 [yn]
        1230 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_NO_PUSHBACK_ON_DAMAGE                                     ], // attr7_6 [yn]
        1231 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_PREPARE_FOR_VEHICLE_CONTROL_END                           ], // attr7_7 [yn]
        1232 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_HORDE_ONLY                                                ], // attr7_8 [yn]
        1233 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_ALLIANCE_ONLY                                             ], // attr7_9 [yn]
        1234 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_DISPEL_CHARGES                                            ], // attr7_10 [yn]
        1235 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_INTERRUPT_ONLY_NONPLAYER                                  ], // attr7_11 [yn]
        1236 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CAN_CAUSE_SILENCE                                         ], // attr7_12 [yn]
        1237 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_NO_UI_NOT_INTERRUPTIBLE                                   ], // attr7_13 [yn]
        1238 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_RECAST_ON_RESUMMON                                        ], // attr7_14 [yn]
        1239 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_RESET_SWING_TIMER_AT_SPELL_START                          ], // attr7_15 [yn]
        1240 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CAN_RESTORE_SECONDARY_POWER                               ], // attr7_16 [yn]
        1241 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_DO_NOT_LOG_PVP_KILL                                       ], // attr7_17 [yn]
        1242 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_HAS_CHARGE_EFFECT                                         ], // attr7_18 [yn]
        1243 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_ZONE_TELEPORT                                             ], // attr7_19 [yn]
        1244 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_NO_CLIENT_FAIL_WHILE_STUNNED_FLEEING_CONFUSED             ], // attr7_20 [yn]
        1245 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_RETAIN_COOLDOWN_THROUGH_LOAD                              ], // attr7_21 [yn]
        1246 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_IGNORE_COLD_WEATHER_FLYING                                ], // attr7_22 [yn]
        1247 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CANT_DODGE                                                ], // attr7_23 [yn]
        1248 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CANT_PARRY                                                ], // attr7_24 [yn]
        1249 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CANT_MISS                                                 ], // attr7_25 [yn]
        1250 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_TREAT_AS_NPC_AOE                                          ], // attr7_26 [yn]
        1251 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_BYPASS_NO_RESURRECT_AURA                                  ], // attr7_27 [yn]
        1252 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CONSOLIDATED_RAID_BUFF                                    ], // attr7_28 [yn]
        1253 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_REFLECTION_ONLY_DEFENDS                                   ], // attr7_29 [yn]
        1254 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CAN_PROC_FROM_SUPPRESSED_TARGET_PROCS                     ], // attr7_30 [yn]
        1255 => [parent::CR_FLAG,      'attributes7',     SPELL_ATTR7_CLIENT_INDICATOR                                          ], // attr7_31 [yn]
        // aowow - custom end
        200 => [parent::CR_CALLBACK,  'cbSecToMsec',        'recoveryTime'                                                        ], // cooldown [num] (custom)
        201 => [parent::CR_CALLBACK,  'cbSecToMsec',        'sd.maxDuration'                                                      ], // duration [num] (custom)
        // aowow - custom start: Spell.dbc fields extracted for the spell page
        202 => [parent::CR_CALLBACK,  'cbMaskBit',          'targetCreatureType'                                                  ], // targetcreaturetype [num]
        203 => [parent::CR_FLAG,      'facingCasterFlags',  0x1                                                                   ], // reqfacing [yn]
        204 => [parent::CR_ENUM,      'casterAuraState',            false, true                                           ], // casteraurastate [aurastate]
        205 => [parent::CR_ENUM,      'targetAuraState',            false, true                                           ], // targetaurastate [aurastate]
        206 => [parent::CR_ENUM,      'casterAuraStateNot',         false, true                                           ], // casteraurastatenot [aurastate]
        207 => [parent::CR_ENUM,      'targetAuraStateNot',         false, true                                           ], // targetaurastatenot [aurastate]
        208 => [parent::CR_FLAG,      'interruptFlags',     0x01                                                                  ], // castinterruptedbymove [yn]
        209 => [parent::CR_FLAG,      'interruptFlags',     0x02                                                                  ], // castpushback [yn]
        210 => [parent::CR_FLAG,      'interruptFlags',     0x08                                                                  ], // castinterruptible [yn]
        211 => [parent::CR_FLAG,      'auraInterruptFlags', 0x02                                                                  ], // aurabrokenbydamage [yn]
        212 => [parent::CR_FLAG,      'auraInterruptFlags', 0x08                                                                  ], // aurabrokenbymove [yn]
        213 => [parent::CR_STAFFFLAG, 'interruptFlags'                                                                            ], // interruptflags [flags] [staff]
        214 => [parent::CR_STAFFFLAG, 'auraInterruptFlags'                                                                        ], // aurainterruptflags [flags] [staff]
        215 => [parent::CR_STAFFFLAG, 'channelInterruptFlags'                                                                     ], // channelinterruptflags [flags] [staff]
        216 => [parent::CR_NUMERIC,   'speed',              NUM_CAST_FLOAT                                                        ], // missilespeed [num]
        217 => [parent::CR_CALLBACK,  'cbRunicPowerGain'                                                                          ], // runicpowergain [num]
        // the world tables the spell page reads
        218 => [parent::CR_CALLBACK,  'cbWorldIds',         'proc'                                                                ], // hasprocentry [yn]
        219 => [parent::CR_CALLBACK,  'cbWorldIds',         'linked'                                                              ], // linkedspells [yn]
        220 => [parent::CR_CALLBACK,  'cbWorldIds',         'group'                                                               ], // spellgroup [yn]
        221 => [parent::CR_CALLBACK,  'cbWorldIds',         'bonus'                                                               ], // bonusdata [yn]
        222 => [parent::CR_CALLBACK,  'cbWorldIds',         'position'                                                            ], // targetposition [yn]
        223 => [parent::CR_CALLBACK,  'cbWorldIds',         'petauras'                                                            ], // petauras [yn]
        224 => [parent::CR_CALLBACK,  'cbWorldIds',         'threat'                                                              ], // threatmod [yn]
        225 => [parent::CR_CALLBACK,  'cbWorldIds',         'required'                                                            ], // requiresspell [yn]
        226 => [parent::CR_CALLBACK,  'cbWorldIds',         'area'                                                                ], // areaspell [yn]
        227 => [parent::CR_CALLBACK,  'cbWorldIds',         'difficulty'                                                          ], // difficultyversions [yn]
        228 => [parent::CR_CALLBACK,  'cbWorldIds',         'extraitems'                                                          ], // extraitems [yn]
        229 => [parent::CR_CALLBACK,  'cbWorldIds',         'perfectitems'                                                        ], // perfectitems [yn]
        230 => [parent::CR_CALLBACK,  'cbScriptName'                                                                              ], // scriptname [str] [staff]
        231 => [parent::CR_CALLBACK,  'cbWorldIds',         'legacyscript'                                                        ], // haslegacyscript [yn] [staff]
        // Unit::RemoveAurasWithInterruptFlags(): the other aura interrupt bits, next to 211 / 212
        232 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000001                                                            ], // aurabrokenbyhitbyspell [yn]
        233 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000004                                                            ], // aurabrokenbycast [yn]
        234 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000010                                                            ], // aurabrokenbyturn [yn]
        235 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000020                                                            ], // aurabrokenbyjump [yn]
        236 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000040                                                            ], // aurabrokenbydismount [yn]
        237 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000080                                                            ], // aurabrokenbyenterwater [yn]
        238 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000100                                                            ], // aurabrokenbyleavewater [yn]
        239 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000200                                                            ], // aurabrokenbyunsheathe [yn]
        240 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000400                                                            ], // aurabrokenbytalk [yn]
        241 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00000800                                                            ], // aurabrokenbyloot [yn]
        242 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00001000                                                            ], // aurabrokenbymelee [yn]
        243 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00002000                                                            ], // aurabrokenbyspellattack [yn]
        244 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00008000                                                            ], // aurabrokenbyshapeshift [yn]
        245 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00020000                                                            ], // aurabrokenbymount [yn]
        246 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00040000                                                            ], // aurabrokenbystandup [yn]
        247 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00080000                                                            ], // aurabrokenbychangemap [yn]
        248 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00100000                                                            ], // aurabrokenbyimmune [yn]
        249 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00400000                                                            ], // aurabrokenbyteleport [yn]
        250 => [parent::CR_FLAG,      'auraInterruptFlags', 0x00800000                                                            ], // aurabrokenbypvpcombat [yn]
        251 => [parent::CR_FLAG,      'auraInterruptFlags', 0x01000000                                                            ], // aurabrokenbydirectdamage [yn]
        252 => [parent::CR_FLAG,      'auraInterruptFlags', 0x02000000                                                            ], // aurabrokenbylanding [yn]
        253 => [parent::CR_FLAG,      'auraInterruptFlags', 0x80000000                                                            ], // aurabrokenbyleavecombat [yn]
        254 => [parent::CR_FLAG,      'interruptFlags',     0x10                                                                  ], // castabortedbydamage [yn]
        // Spell::cast(): a channel adds its flags to the caster's interrupt mask; 0x4000 lets damage push it back
        255 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000001                                                         ], // channelbrokenbyhitbyspell [yn]
        256 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000002                                                         ], // channelbrokenbydamage [yn]
        257 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000004                                                         ], // channelbrokenbycast [yn]
        258 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000008                                                         ], // channelbrokenbymove [yn]
        259 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000010                                                         ], // channelbrokenbyturn [yn]
        260 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000020                                                         ], // channelbrokenbyjump [yn]
        261 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000040                                                         ], // channelbrokenbydismount [yn]
        262 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000080                                                         ], // channelbrokenbyenterwater [yn]
        263 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000100                                                         ], // channelbrokenbyleavewater [yn]
        264 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000200                                                         ], // channelbrokenbyunsheathe [yn]
        265 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000400                                                         ], // channelbrokenbytalk [yn]
        266 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00000800                                                         ], // channelbrokenbyloot [yn]
        267 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00001000                                                         ], // channelbrokenbymelee [yn]
        268 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00002000                                                         ], // channelbrokenbyspellattack [yn]
        269 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00004000                                                         ], // channelbrokenbypushback [yn]
        270 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00008000                                                         ], // channelbrokenbyshapeshift [yn]
        271 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00020000                                                         ], // channelbrokenbymount [yn]
        272 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00040000                                                         ], // channelbrokenbystandup [yn]
        273 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00080000                                                         ], // channelbrokenbychangemap [yn]
        274 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00100000                                                         ], // channelbrokenbyimmune [yn]
        275 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00400000                                                         ], // channelbrokenbyteleport [yn]
        276 => [parent::CR_FLAG,      'channelInterruptFlags', 0x00800000                                                         ], // channelbrokenbypvpcombat [yn]
        277 => [parent::CR_FLAG,      'channelInterruptFlags', 0x01000000                                                         ], // channelbrokenbydirectdamage [yn]
        278 => [parent::CR_FLAG,      'channelInterruptFlags', 0x02000000                                                         ], // channelbrokenbylanding [yn]
        279 => [parent::CR_FLAG,      'channelInterruptFlags', 0x80000000                                                         ]  // channelbrokenbyleavecombat [yn]
        // aowow - custom end
    );

    protected static array $inputFields = array(
        'cr'    => [parent::V_RANGE,    [1, 1255],                                         true ], // criteria ids // aowow - custom: upstream: [1, 201]
        'crs'   => [parent::V_LIST,     [parent::ENUM_NONE, parent::ENUM_ANY, [0, 99999]], true ], // criteria operators
        'crv'   => [parent::V_REGEX,    parent::PATTERN_CRV,                               true ], // criteria values - only printable chars, no delimiters
        'na'    => [parent::V_NAME,     false,                                             false], // name / text - only printable chars, no delimiter
        'ex'    => [parent::V_EQUAL,    'on',                                              false], // extended name search
        'ma'    => [parent::V_EQUAL,    1,                                                 false], // match any / all filter
        'minle' => [parent::V_RANGE,    [0, 99],                                           false], // spell level min
        'maxle' => [parent::V_RANGE,    [0, 99],                                           false], // spell level max
        'minrs' => [parent::V_RANGE,    [0, 999],                                          false], // required skill level min
        'maxrs' => [parent::V_RANGE,    [0, 999],                                          false], // required skill level max
        'ra'    => [parent::V_LIST,     [[1, 8], 10, 11],                                  false], // races
        'cl'    => [parent::V_CALLBACK, 'cbClasses',                                       true ], // classes
        'gl'    => [parent::V_CALLBACK, 'cbGlyphs',                                        true ], // glyph type
        'sc'    => [parent::V_RANGE,    [0, 6],                                            true ], // magic schools
        'dt'    => [parent::V_LIST,     [[1, 6], 9],                                       false], // dispel types
        'me'    => [parent::V_RANGE,    [1, 31],                                           false]  // mechanics
    );

    protected function createSQLForValues() : array
    {
        $parts = [];
        $_v    = &$this->values;

        // string (extended)
        if ($_v['na'])
        {
            $f = [['na', ['nml.nName', 'nml.nBuff', 'nml.nDescription']]];
            if ($_v['ex'] != 'on')
                $f = [['na', 'nml.nName']];

            if ($_ = $this->buildMatchLookup($f))
                $parts[] = $_;
            else
            {
                $f = [['na', 'name_loc'.Lang::getLocale()->value], ['na', 'buff_loc'.Lang::getLocale()->value], ['na', 'description_loc'.Lang::getLocale()->value]];
                if ($_v['ex'] != 'on')
                    $f = [$f[0]];

                if ($_ = $this->buildLikeLookup($f))
                    $parts[] = $_;
            }
        }

        // spellLevel min                                   todo (low): talentSpells (typeCat -2) commonly have spellLevel 1 (and talentLevel >1) -> query is inaccurate
        if ($_v['minle'])
            $parts[] = ['spellLevel', $_v['minle'], '>='];

        // spellLevel max
        if ($_v['maxle'])
            $parts[] = ['spellLevel', $_v['maxle'], '<='];

        // skillLevel min
        if ($_v['minrs'])
            $parts[] = ['learnedAt', $_v['minrs'], '>='];

        // skillLevel max
        if ($_v['maxrs'])
            $parts[] = ['learnedAt', $_v['maxrs'], '<='];

        // race
        if ($_v['ra'])
            $parts[] = [DB::AND, [['reqRaceMask', ChrRace::MASK_ALL, '&'], ChrRace::MASK_ALL, '!'], ['reqRaceMask', $this->list2Mask([$_v['ra']]), '&']];

        // class [list]
        if ($_v['cl'])
            $parts[] = ['reqClassMask', $this->list2Mask($_v['cl']), '&'];

        // school [list]
        if ($_v['sc'])
            $parts[] = ['schoolMask', $this->list2Mask($_v['sc'], true), '&'];

        // glyph type [list]                                wonky, admittedly, but consult SPELL_CU_* in defines and it makes sense
        if ($_v['gl'])
            $parts[] = ['cuFlags', ($this->list2Mask($_v['gl']) << 6), '&'];

        // dispel type
        if ($_v['dt'])
            $parts[] = ['dispelType', $_v['dt']];

        // mechanic
        if ($_v['me'])
            $parts[] = [DB::OR, ['mechanic', $_v['me']], ['effect1Mechanic', $_v['me']], ['effect2Mechanic', $_v['me']], ['effect3Mechanic', $_v['me']]];

        return $parts;
    }

    protected function cbClasses(string &$val) : bool
    {
        if (!$this->parentCats || !in_array($this->parentCats[0], [-13, -2, 7]))
            return false;

        if (!Util::checkNumeric($val, NUM_CAST_INT))
            return false;

        $type  = parent::V_LIST;
        $valid = ChrClass::fromMask(ChrClass::MASK_ALL);

        return $this->checkInput($type, $valid, $val);
    }

    protected function cbGlyphs(string &$val) : bool
    {
        if (!$this->parentCats || $this->parentCats[0] != -13)
            return false;

        if (!Util::checkNumeric($val, NUM_CAST_INT))
            return false;

        $type  = parent::V_LIST;
        $valid = [1, 2];

        return $this->checkInput($type, $valid, $val);
    }

    protected function cbCost(int $cr, int $crs, string $crv) : ?array
    {
        if (!Util::checkNumeric($crv, NUM_CAST_INT) || !$this->int2Op($crs))
            return null;

        return [DB::OR,
            [DB::AND, ['powerType', [POWER_RAGE, POWER_RUNIC_POWER]],                       ['powerCost', (10   * $crv), $crs]],
            [DB::AND, ['powerType', [POWER_HAPPINESS]],                                     ['powerCost', (1000 * $crv), $crs]],
            [DB::AND, ['powerType', [POWER_RAGE, POWER_RUNIC_POWER, POWER_HAPPINESS], '!'], ['powerCost',         $crv,  $crs]]
        ];
    }

    protected function cbSource(int $cr, int $crs, string $crv) : ?array
    {
        if (!isset(self::$enums[$cr][$crs]))
            return null;

        $_ = self::$enums[$cr][$crs];
        if (is_int($_))                                     // specific
            return ['src.src'.$_, null, '!'];
        else if ($_)                                        // any
        {
            $foo = [DB::OR];
            foreach (self::$enums[$cr] as $bar)
                if (is_int($bar))
                    $foo[] = ['src.src'.$bar, null, '!'];

            return $foo;
        }
        else                                                // none
            return ['src.typeId', null];

        return null;
    }

    protected function cbReagents(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [DB::OR, ['reagent1', 0, '>'], ['reagent2', 0, '>'], ['reagent3', 0, '>'], ['reagent4', 0, '>'], ['reagent5', 0, '>'], ['reagent6', 0, '>'], ['reagent7', 0, '>'], ['reagent8', 0, '>']];
        else
            return [DB::AND, ['reagent1', 0], ['reagent2', 0], ['reagent3', 0], ['reagent4', 0], ['reagent5', 0], ['reagent6', 0], ['reagent7', 0], ['reagent8', 0]];
    }

    protected function cbAuraNames(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->checkInput(parent::V_RANGE, [1, self::MAX_SPELL_AURA], $crs))
            return null;

        // aowow - custom: for stealth / invisibility auras crv is the misc value (the channel hider and detector share); negative = any
        if (in_array($crs, [SPELL_AURA_MOD_STEALTH, SPELL_AURA_MOD_STEALTH_DETECT, SPELL_AURA_MOD_INVISIBILITY, SPELL_AURA_MOD_INVISIBILITY_DETECT]) && Util::checkNumeric($crv, NUM_CAST_INT) && $crv >= 0)
            return [DB::OR,
                [DB::AND, ['effect1AuraId', $crs], ['effect1MiscValue', $crv]],
                [DB::AND, ['effect2AuraId', $crs], ['effect2MiscValue', $crv]],
                [DB::AND, ['effect3AuraId', $crs], ['effect3MiscValue', $crv]]
            ];

        return [DB::OR, ['effect1AuraId', $crs], ['effect2AuraId', $crs], ['effect3AuraId', $crs]];
    }

    // aowow - custom: an aura effect naming the school / stat / combat rating in crs through its MiscValue(B)
    protected function cbAttributeAura(int $cr, int $crs, string $crv, int $filter, int $max) : ?array
    {
        if (!$this->checkInput(parent::V_RANGE, [0, $max], $crs))
            return null;

        return AttributeIndex::spellConditions($filter, $crs);
    }

    protected function cbEffectNames(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->checkInput(parent::V_RANGE, [1, self::MAX_SPELL_EFFECT], $crs))
            return null;

        return [DB::OR, ['effect1Id', $crs], ['effect2Id', $crs], ['effect3Id', $crs]];
    }

    protected function cbInverseFlag(int $cr, int $crs, string $crv, string $field, int $flag) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [[$field, $flag, '&'], 0];
        else
            return [$field, $flag, '&'];
    }

    protected function cbSpellstealable(int $cr, int $crs, string $crv, string $field, int $flag) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [DB::AND, [[$field, $flag, '&'], 0], ['dispelType', SPELL_DAMAGE_CLASS_MAGIC]];
        else
            return [DB::OR, [$field, $flag, '&'], ['dispelType', SPELL_DAMAGE_CLASS_MAGIC, '!']];
    }

    protected function cbReqFaction(int $cr, int $crs, string $crv) : ?array
    {
        return match ($crs)
        {
            // yes
            1 => ['reqRaceMask', 0, '!'],
            // alliance
            2 => [DB::AND, [['reqRaceMask', ChrRace::MASK_HORDE, '&'], 0], ['reqRaceMask', ChrRace::MASK_ALLIANCE, '&']],
            // horde
            3 => [DB::AND, [['reqRaceMask', ChrRace::MASK_ALLIANCE, '&'], 0], ['reqRaceMask', ChrRace::MASK_HORDE, '&']],
            // both
            4 => [DB::AND, ['reqRaceMask', ChrRace::MASK_ALLIANCE, '&'], ['reqRaceMask', ChrRace::MASK_HORDE, '&']],
            // no
            5 => ['reqRaceMask', 0],
            default => null
        };
    }

    /* unused - for reference: attribute flag or item class mask */
    protected function cbEquippedWeapon(int $cr, int $crs, string $crv, int $mask, bool $useInvType) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        $field = $useInvType ? 'equippedItemInventoryTypeMask' : 'equippedItemSubClassMask';

        if ($crs)
            return [DB::AND, ['equippedItemClass', ITEM_CLASS_WEAPON], [$field, $mask, '&']];
        else
            return [DB::OR, ['equippedItemClass', ITEM_CLASS_WEAPON, '!'], [[$field, $mask, '&'], 0]];
    }

    /* unused - for reference: attribute flag or cooldown time constraint */
    protected function cbUsableInArena(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return  [DB::AND,
                        [['attributes4', SPELL_ATTR4_NOT_USABLE_IN_ARENA, '&'], 0],
                        [DB::OR, ['recoveryTime', 10 * MINUTE * 1000, '<='], ['attributes4', SPELL_ATTR4_USABLE_IN_ARENA, '&']]
                    ];
        else
            return  [DB::OR,
                        ['attributes4', SPELL_ATTR4_NOT_USABLE_IN_ARENA, '&'],
                        [DB::AND, ['recoveryTime', 10 * MINUTE * 1000, '>'], [['attributes4', SPELL_ATTR4_USABLE_IN_ARENA, '&'], 0]]
                    ];
    }

    protected function cbHiddenAura(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [DB::OR, ['attributes0', SPELL_ATTR0_HIDDEN_CLIENTSIDE, '&'], ['attributes1', SPELL_ATTR1_DONT_DISPLAY_IN_AURA_BAR, '&']];
        else
            return [DB::AND, [['attributes0', SPELL_ATTR0_HIDDEN_CLIENTSIDE, '&'], 0], [['attributes1', SPELL_ATTR1_DONT_DISPLAY_IN_AURA_BAR, '&'], 0]];
    }

    protected function cbBandageSpell(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)                                           // match exact, not as flag
            return [DB::AND, ['attributes1', SPELL_ATTR1_CHANNELED_1 | SPELL_ATTR1_CHANNELED_2 | SPELL_ATTR1_CHANNEL_TRACK_TARGET], ['effect1ImplicitTargetA', 21]];
        else
            return [DB::OR, ['attributes1', SPELL_ATTR1_CHANNELED_1 | SPELL_ATTR1_CHANNELED_2 | SPELL_ATTR1_CHANNEL_TRACK_TARGET, '!'], ['effect1ImplicitTargetA', 21, '!']];
    }

    protected function cbProficiency(int $cr, int $crs, string $crv) : ?array
    {
        if (!isset(self::$enums[$cr][$crs]))
            return null;

        $skill1Ids  = [];
        $skill2Mask = 0x0;

        switch($crs)
        {
            case 1:                                         // Weapons
                foreach (Game::$skillLineMask[-3] as $bit => $_)
                    $skill2Mask |= (1 << $bit);
                $skill1Ids = DB::Aowow()->selectCol('SELECT `id` FROM ::skillline WHERE `typeCat` = 6');
                break;
            case 2:                                         // Armor (Proficiencies + Specializations: so for us it's the same)
            case 3:                                         // Armor Proficiencies
                $skill1Ids = DB::Aowow()->selectCol('SELECT `id` FROM ::skillline WHERE `typeCat` = 8');
                break;
            case 4:                                         // Armor Specializations
                return [0];                                 // 4.x+ feature where using purely one type of armor increases your primary stat
            case 5:                                         // Languages
                $skill1Ids = DB::Aowow()->selectCol('SELECT `id` FROM ::skillline WHERE `typeCat` = 10');
                break;
        }

        if (!$skill1Ids)
            return [0];

        $cnd = ['skillLine1', $skill1Ids];
        if ($skill2Mask)
            $cnd = [DB::OR, $cnd, [DB::AND, ['skillLine1', -3], ['skillLine2OrMask', $skill2Mask, '&']]];

        return $cnd;
    }

    protected function cbGivePower(int $cr, int $crs, string $crv) : ?array
    {
        if (!isset(self::$enums[45][$crs]))
            return null;

        // wh only checks against SPELL_EFFECT_ENERGIZE as this effect got updated to handle any resource in the modern wow client
        // 335a has a separate effect for runes and we ignore hardcoded combo points
        $pt = self::$enums[45][$crs];
        if ($pt == POWER_RUNE)
            return [DB::OR, ['effect1Id', SPELL_EFFECT_ACTIVATE_RUNE], ['effect2Id', SPELL_EFFECT_ACTIVATE_RUNE], ['effect3Id', SPELL_EFFECT_ACTIVATE_RUNE]];
        else if ($pt >= 0)
            return [DB::OR,
                [DB::AND, ['effect1Id', SPELL_EFFECT_ENERGIZE], ['effect1MiscValue', $pt]],
                [DB::AND, ['effect2Id', SPELL_EFFECT_ENERGIZE], ['effect2MiscValue', $pt]],
                [DB::AND, ['effect3Id', SPELL_EFFECT_ENERGIZE], ['effect3MiscValue', $pt]]
            ];

        return [0];                                         // dont even try resolving powerDisplayCost or health shenanigans
    }

    // prompted for sec, stored as msec
    // aowow - custom start
    // the criterion value is the 1-based bit of a mask column (CreatureType n is bit n-1 of targetCreatureType)
    protected function cbMaskBit(int $cr, int $crs, string $crv, string $field) : ?array
    {
        if (!Util::checkNumeric($crv, NUM_CAST_INT) || $crv < 1 || $crv > 32)
            return null;

        $bit = 1 << ($crv - 1);

        return [[$field, $bit, '&'], $bit];
    }

    private static function worldHasTable(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    // every rank chained to one of these first ranks; talents chain from Talent.dbc, the rest from spell_ranks (SpellMgr::LoadSpellTalentRanks / LoadSpellRanks)
    private static function laterRanks(array $firstIds) : array
    {
        if (!$firstIds)
            return [];

        $out = self::worldHasTable('spell_ranks') ? (DB::World()->selectCol('SELECT `spell_id` FROM spell_ranks WHERE `first_spell_id` IN %in', $firstIds) ?: []) : [];
        $tal = DB::Aowow()->selectCol('SELECT rnk.`spell` FROM ::talents rnk JOIN ::talents r1 ON r1.`id` = rnk.`id` AND r1.`rank` = 1 WHERE r1.`spell` IN %in', $firstIds) ?: [];

        return array_merge($out, $tal);
    }

    // a negative id in spell_proc / spell_script_names stands for every rank of that first rank
    private static function withRanks(array $ids) : array
    {
        $out = $first = [];
        foreach ($ids as $id)
        {
            $out[] = abs((int)$id);
            if ((int)$id < 0)
                $first[] = -(int)$id;
        }

        return array_merge($out, self::laterRanks($first));
    }

    // spell_group lists first ranks only and spell_threat / spell_bonus_data fall back to the first rank's row, so a row on a first rank covers all its ranks
    private static function withLaterRanks(array $ids) : array
    {
        return array_merge($ids, self::laterRanks(array_values(array_unique(array_map('intVal', $ids)))));
    }

    // [yn] criteria answered by a list of spell ids from the world tables the spell page reads
    protected function cbWorldIds(int $cr, int $crs, string $crv, string $what) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        // legacy scripts are staff only on the spell page
        if ($what == 'legacyscript' && !User::canSee(U_GROUP_STAFF))
            return [1];

        $col = fn(string $tbl, string $qry) : array => self::worldHasTable($tbl) ? (DB::World()->selectCol($qry) ?: []) : [];

        $ids = match ($what)
        {
            'proc'         => self::withRanks($col('spell_proc', 'SELECT `SpellId` FROM spell_proc')),
            // a negative trigger fires on aura removal, a negative effect removes that aura; either way the spell takes part
            'linked'       => array_merge($col('spell_linked_spell', 'SELECT ABS(`spell_trigger`) FROM spell_linked_spell'), $col('spell_linked_spell', 'SELECT ABS(`spell_effect`) FROM spell_linked_spell')),
            'group'        => self::withLaterRanks($col('spell_group', 'SELECT `spell_id` FROM spell_group WHERE `spell_id` > 0')),
            'bonus'        => self::withLaterRanks($col('spell_bonus_data', 'SELECT `entry` FROM spell_bonus_data')),
            'position'     => $col('spell_target_position', 'SELECT `ID` FROM spell_target_position'),
            'petauras'     => $col('spell_pet_auras', 'SELECT `spell` FROM spell_pet_auras'),
            'threat'       => self::withLaterRanks($col('spell_threat', 'SELECT `entry` FROM spell_threat')),
            'required'     => $col('spell_required', 'SELECT `spell_id` FROM spell_required'),
            'area'         => $col('spell_area', 'SELECT `spell` FROM spell_area'),
            'difficulty'   => array_merge(...array_map(fn($c) => DB::Aowow()->selectCol('SELECT %n FROM ::spelldifficulty WHERE %n > 0', $c, $c) ?: [], ['normal10', 'normal25', 'heroic10', 'heroic25'])),
            'extraitems'   => $col('skill_extra_item_template', 'SELECT `spellId` FROM skill_extra_item_template'),
            'perfectitems' => $col('skill_perfect_item_template', 'SELECT `spellId` FROM skill_perfect_item_template'),
            'legacyscript' => $col('spell_scripts', 'SELECT `id` FROM spell_scripts'),
            default        => null
        };

        if ($ids === null)
            return null;

        $ids = array_values(array_unique(array_map('intVal', $ids)));

        if ($crs)
            return $ids ? ['id', $ids] : [0];

        return $ids ? ['id', $ids, '!'] : [1];
    }

    // spell_script_names is only shown to staff on the spell page
    protected function cbScriptName(int $cr, int $crs, string $crv) : ?array
    {
        if (!User::canSee(U_GROUP_STAFF))
            return [1];

        $crv = trim($crv);
        if ($crv === '' || !self::worldHasTable('spell_script_names'))
            return null;

        $ids = self::withRanks(DB::World()->selectCol('SELECT `spell_id` FROM spell_script_names WHERE `ScriptName` LIKE %~like~', $crv) ?: []);

        return $ids ? ['id', array_values(array_unique($ids))] : [0];
    }

    // RuneCost.dbc keeps runic power in tenths
    protected function cbRunicPowerGain(int $cr, int $crs, string $crv) : ?array
    {
        if (!Util::checkNumeric($crv, NUM_CAST_FLOAT) || !$this->int2Op($crs))
            return null;

        return ['powerGainRunicPower', (int)round($crv * 10), $crs];
    }
    // aowow - custom end

    protected function cbSecToMsec(int $cr, int $crs, string $crv, string $field) : ?array
    {
        if (!Util::checkNumeric($crv, NUM_CAST_FLOAT) || !$this->int2Op($crs))
            return null;

        return [$field, $crv * 1000, $crs];
    }

    protected function cbModifiesSpell(int $cr, int $crs, string $crv) : ?array
    {
        if (!Util::checkNumeric($crv, NUM_CAST_INT))
            return null;

        if (!($refSpell = DB::Aowow()->selectRow('SELECT `spellFamilyId` AS "0", `spellFamilyFlags1` AS "1", `spellFamilyFlags2` AS "2", `spellFamilyFlags3` AS "3" FROM ::spell WHERE `id` = %i', $crv)))
            return [0];

        [$fam, $m1, $m2, $m3] = $refSpell;

        return array(
            DB::OR,
            [DB::AND, ['s.effect1AuraId', SpellList::MOD_AURAS], ['spellFamilyId', $fam], [DB::OR, ['s.effect1SpellClassMaskA', $m1, '&'], ['s.effect1SpellClassMaskB', $m2, '&'], ['s.effect1SpellClassMaskC', $m3, '&']]],
            [DB::AND, ['s.effect2AuraId', SpellList::MOD_AURAS], ['spellFamilyId', $fam], [DB::OR, ['s.effect2SpellClassMaskA', $m1, '&'], ['s.effect2SpellClassMaskB', $m2, '&'], ['s.effect2SpellClassMaskC', $m3, '&']]],
            [DB::AND, ['s.effect3AuraId', SpellList::MOD_AURAS], ['spellFamilyId', $fam], [DB::OR, ['s.effect3SpellClassMaskA', $m1, '&'], ['s.effect3SpellClassMaskB', $m2, '&'], ['s.effect3SpellClassMaskC', $m3, '&']]]
        );
    }

    // aowow - custom start
    private static function hasTable(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::World()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    /* spell_custom_attr is not part of ::spell, so this is resolved live against DB::World() rather
     * than as a column lookup; not every world DB ships that table, hence the hasTable() guard */
    protected function cbCustomAttr(int $cr, int $crs, string $crv, int $bit) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        $ids = self::hasTable('spell_custom_attr')
             ? (DB::World()->selectCol('SELECT `entry` FROM spell_custom_attr WHERE `attributes` & %i', $bit) ?: [])
             : [];

        if (!$ids)
            return $crs ? [0] : null;        // crs=no && nothing is flagged -> matches everything, no condition needed

        return $crs ? ['s.id', $ids] : ['s.id', $ids, '!'];
    }
    // aowow - custom end
}

?>
