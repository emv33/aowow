<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * `spellshapeshiftform.dbc` - the shapeshift forms and stances (enum ShapeshiftForm), as read into
 * ::shapeshiftforms by the sqlgen step of the same name.
 *
 * A form is never named on its own anywhere in the game data: a spell enters it through
 * SPELL_AURA_MOD_SHAPESHIFT with the form as MiscValue, and every other spell refers to it only as
 * bit (form - 1) of its Stances / StancesNot masks. What the core does with a form beyond the dbc
 * row lives in a handful of places in TrinityCore, mirrored here so the pages can say it:
 *   - SpellInfo::CheckShapeshift()          flags 0x1 and 0x400, Stances / StancesNot, SPELL_ATTR0_NOT_SHAPESHIFT
 *   - AuraEffect::HandleAuraModShapeshift() the power type a form switches to, the forms that shed
 *                                           movement impairing effects and polymorph, the preset spells
 *   - AuraEffect::HandleShapeshiftBoosts()  the spells cast on the shifter on entering the form
 *   - Player::InitDataForForm()             CombatRoundTime as the melee attack time
 *   - Unit::GetCreatureType()               CreatureType > 0 replaces the race's creature type
 */
class ShapeshiftForm
{
    public const int MAX_FORM = 32;                         // Stances is read as a 64 bit mask, but enum ShapeshiftForm ends at FORM_SPIRITOFREDEMPTION (0x20)

    // SpellShapeshiftFormEntry::Flags - only these two are read by the 3.3.5 core
    public const int FLAG_STANCE           = 0x001;         // "shapeshift acts as normal form for spells" - not treated as shifted
    public const int FLAG_ONLY_FORM_SPELLS = 0x400;         // "stance disables cast of not-stance spells" - e.g. Ghoul, Zombie
    public const int FLAGS_KNOWN           = self::FLAG_STANCE | self::FLAG_ONLY_FORM_SPELLS;

    public const int AURA_ID = SPELL_AURA_MOD_SHAPESHIFT;

    // AuraEffect::HandleAuraModShapeshift(): the power type set on entering; every other form leaves it as is
    private const array POWER_TYPES = array(
         1 => POWER_ENERGY,  7 => POWER_ENERGY,                                  // FORM_CAT, FORM_GHOUL
         5 => POWER_RAGE,    8 => POWER_RAGE,                                    // FORM_BEAR, FORM_DIREBEAR
        17 => POWER_RAGE,   18 => POWER_RAGE,   19 => POWER_RAGE                 // FORM_BATTLESTANCE, FORM_DEFENSIVESTANCE, FORM_BERSERKERSTANCE
    );

    // AuraEffect::HandleAuraModShapeshift(): RemoveAurasByShapeShift() and the polymorph removal on entering
    private const array SHEDS_MOVEMENT_IMPAIR = [1, 2, 3, 4, 5, 8, 27, 29, 31];  // CAT, TREE, TRAVEL, AQUA, BEAR, DIREBEAR, FLIGHT_EPIC, FLIGHT, MOONKIN

    // AuraEffect::HandleShapeshiftBoosts(): spellId / spellId2, cast unconditionally on entering, removed on leaving
    private const array BOOST_SPELLS = array(
         1 => [3025],                                       // FORM_CAT
         2 => [34123],                                      // FORM_TREE
         3 => [5419],                                       // FORM_TRAVEL
         4 => [5421],                                       // FORM_AQUA
         5 => [1178,  21178],                               // FORM_BEAR
         8 => [9635,  21178],                               // FORM_DIREBEAR
        16 => [67116],                                      // FORM_GHOSTWOLF
        17 => [21156],                                      // FORM_BATTLESTANCE
        18 => [7376],                                       // FORM_DEFENSIVESTANCE
        19 => [7381],                                       // FORM_BERSERKERSTANCE
        22 => [54817, 54879],                               // FORM_METAMORPHOSIS
        27 => [40122, 40121],                               // FORM_FLIGHT_EPIC
        28 => [49868, 71167],                               // FORM_SHADOW
        29 => [33948, 34764],                               // FORM_FLIGHT
        31 => [24905, 69366],                               // FORM_MOONKIN
        32 => [27792, 27795]                                // FORM_SPIRITOFREDEMPTION
    );

    // AuraEffect::HandleShapeshiftBoosts(): HotWSpellId, cast only while a Heart of the Wild rank is known
    private const array HOTW_SPELLS = [1 => 24900, 5 => 24899, 8 => 24899];

    private static ?array $rows = null;

    public static function hasTable() : bool
    {
        static $has = null;

        // the localized names come with update 1797112791_01; without them there is nothing to title a page with
        return $has ??= (bool)DB::Aowow()->selectCell('SHOW COLUMNS FROM ::shapeshiftforms LIKE %s', 'name_loc0');
    }

    /**
     * @return array id => dbc row, with 'name' resolved for the current locale
     */
    public static function getRows() : array
    {
        if (self::$rows !== null)
            return self::$rows;

        self::$rows = [];
        if (!self::hasTable())
            return self::$rows;

        foreach (DB::Aowow()->selectAssoc('SELECT *, `id` AS ARRAY_KEY FROM ::shapeshiftforms ORDER BY `id` ASC') ?: [] as $id => $r)
        {
            $r['name'] = Util::localizedString($r, 'name') ?: ($r['comment'] ?: 'Form #'.$id);
            self::$rows[(int)$id] = $r;
        }

        return self::$rows;
    }

    public static function getOne(int $id) : ?array
    {
        return self::getRows()[$id] ?? null;
    }

    public static function getName(int $id) : ?string
    {
        return self::getOne($id)['name'] ?? null;
    }

    public static function stanceBit(int $id) : int
    {
        return $id > 0 && $id <= self::MAX_FORM ? 1 << ($id - 1) : 0;
    }

    public static function presetSpells(array $row) : array
    {
        $spells = [];
        for ($i = 1; $i <= 8; $i++)
            if ($s = (int)$row['spellId'.$i])
                $spells[] = $s;

        return $spells;
    }

    public static function isStance(array $row) : bool
    {
        return (bool)($row['flags'] & self::FLAG_STANCE);
    }

    public static function powerType(int $id) : ?int
    {
        return self::POWER_TYPES[$id] ?? null;
    }

    public static function shedsMovementImpair(int $id) : bool
    {
        return in_array($id, self::SHEDS_MOVEMENT_IMPAIR);
    }

    public static function boostSpells(int $id) : array
    {
        return self::BOOST_SPELLS[$id] ?? [];
    }

    public static function hotwSpell(int $id) : ?int
    {
        return self::HOTW_SPELLS[$id] ?? null;
    }

    /** markup link to a form's page */
    public static function link(int $id) : string
    {
        return '[url=?form='.$id.']'.(self::getName($id) ?? '#'.$id).'[/url]';
    }

    /** forms whose dbc row hands out $spellId as one of its PresetSpellID */
    public static function formsWithAbility(int $spellId) : array
    {
        return array_keys(array_filter(self::getRows(), fn($r) => in_array($spellId, self::presetSpells($r))));
    }

    /** forms whose entry casts $spellId - HandleShapeshiftBoosts(); [formId => conditional (Heart of the Wild)] */
    public static function formsWithBoost(int $spellId) : array
    {
        $forms = [];
        foreach (self::BOOST_SPELLS as $form => $spells)
            if (in_array($spellId, $spells))
                $forms[$form] = false;

        foreach (self::HOTW_SPELLS as $form => $spell)
            if ($spell == $spellId)
                $forms[$form] ??= true;

        return $forms;
    }

    /** forms the given spells enter - SPELL_AURA_MOD_SHAPESHIFT, MiscValue: form */
    public static function formsEnteredBy(array $spellIds) : array
    {
        if (!($spellIds = array_values(array_filter(array_map('intVal', $spellIds)))))
            return [];

        $forms = [];
        for ($i = 1; $i <= 3; $i++)
            foreach (DB::Aowow()->selectCol('SELECT DISTINCT %n FROM ::spell WHERE %n = %i AND `id` IN %in', 'effect'.$i.'MiscValue', 'effect'.$i.'AuraId', self::AURA_ID, $spellIds) ?: [] as $f)
                $forms[(int)$f] = (int)$f;

        ksort($forms);
        return array_values($forms);
    }

    /** forms a class learns to enter, through a class ability or talent (typeCat 7, -2) */
    public static function formsOfClass(int $classId) : array
    {
        if ($classId < 1 || $classId > 31)
            return [];

        $forms = [];
        for ($i = 1; $i <= 3; $i++)
            foreach (DB::Aowow()->selectCol('SELECT DISTINCT %n FROM ::spell WHERE %n = %i AND `typeCat` IN %in AND `reqClassMask` & %i', 'effect'.$i.'MiscValue', 'effect'.$i.'AuraId', self::AURA_ID, [7, -2], 1 << ($classId - 1)) ?: [] as $f)
                $forms[(int)$f] = (int)$f;

        ksort($forms);
        return array_values($forms);
    }

    /**
     * the conditions SpellList needs for spells that enter $formId
     */
    public static function applyingConditions(int $formId) : array
    {
        $cnd = [DB::OR];
        for ($i = 1; $i <= 3; $i++)
            $cnd[] = [DB::AND, ['effect'.$i.'AuraId', self::AURA_ID], ['effect'.$i.'MiscValue', $formId]];

        return $cnd;
    }
}

?>
