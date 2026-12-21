<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');

class Lang
{
    private static array $timeUnits;
    private static array $lang;
    private static array $main;
    private static array $account;
    private static array $user;
    private static array $game;
    private static array $maps;
    private static array $profiler;
    private static array $screenshot;
    private static array $video;
    private static array $privileges;
    private static array $smartAI;
    private static array $unit;
    private static array $meta;

    // types
    private static array $achievement;
    private static array $achievementCriteriaBrowser;
    private static array $areatrigger;
    private static array $chrClass;
    private static array $currency;
    private static array $event;
    private static array $faction;
    private static array $gameobject;
    private static array $icon;
    private static array $item;
    private static array $itemset;
    private static array $mail;
    private static array $npc;
    private static array $pet;
    private static array $quest;
    private static array $race;
    private static array $skill;
    private static array $sound;
    private static array $spell;
    private static array $title;
    private static array $zone;
    private static array $guide;
    private static array $emote;
    private static array $enchantment;
    private static array $gossip;
    private static array $legacyScript;
    private static array $condition;
    private static array $conditionBrowser;
    private static array $smartaiBrowser;
    private static array $encounter;
    private static array $transport;
    private static array $taxipath;
    private static array $waypointpath;
    private static array $pool;
    private static array $levelCurve;
    private static array $npcExtra;
    private static array $startOutfit;
    private static array $spellOverride;
    private static array $xRef;
    private static array $gameText;
    private static array $eventExtra;
    private static array $teleport;
    private static array $trainer;
    private static array $graveyard;
    private static array $weather;
    private static array $outdoorpvp;
    private static array $poi;
    private static array $factionchange;
    private static array $spellfocus;
    private static array $summongroup;
    private static array $warden;                          // aowow - custom
    private static array $form;                            // aowow - custom
    private static array $attribute;                       // aowow - custom
    private static array $loadingScreen;                   // aowow - custom
    private static array $itemSubClass;                    // aowow - custom
    private static array $lootTable;                       // aowow - custom
    private static array $serverString;                    // aowow - custom
    private static array $classLevelStats;                 // aowow - custom
    private static array $spawns;                          // aowow - custom
    private static array $rawRow;
    private static array $dataIntegrity;

    private static ?Locale $locale = null;

    public const int FMT_RAW    = 0;
    public const int FMT_HTML   = 1;
    public const int FMT_MARKUP = 2;

    public const int CONCAT_NONE = 0;
    public const int CONCAT_AND  = 1;
    public const int CONCAT_OR   = 2;

    public static function load(Locale $loc) : void
    {
        if (self::$locale == $loc)
            return;

        if (!file_exists('localization/locale_'.$loc->json().'.php'))
            throw new \Exception('File for locale '.$loc->name.' not found.');

        require 'localization/locale_'.$loc->json().'.php';

        foreach ($lang as $k => $v)
            self::$$k = $v;

        // *cough* .. reuse-hacks (because copy-pastaing text for 5 locales sucks)
        self::$item['cat'][2][1] = self::$spell['weaponSubClass'];
        self::$item['cat'][2][1][14] = self::main('parensFmt', [self::$item['cat'][2][1][14], self::$item['cat'][2][0]]);
        self::$main['moreTitles']['privilege'] = self::$privileges['_privileges'];

        self::$locale = $loc;
    }

    public static function getLocale() : Locale
    {
        return self::$locale;
    }

    public static function __callStatic(string $prop, ?array $args = []) : string|array|null
    {
        $vspfArgs = [];
        foreach ($args as $i => $arg)
        {
            if (!is_array($arg))
                continue;

            $vspfArgs = $arg;
            unset($args[$i]);
        }

        if (($x = self::exist($prop, ...$args)) !== null)
            return self::vspf($x, $vspfArgs);

        $dbt  = current(debug_backtrace(limit: 1));
        $file = explode(DIRECTORY_SEPARATOR, $dbt['file']);
        Log::warn('undefined property Lang::$'.$prop, $args, ', called in '.array_pop($file).':'.$dbt['line']);

        return null;
    }

    public static function exist(string $prop, string ...$args) : string|array|null
    {
        if (!isset(self::$$prop))
            return null;

        $ref = self::$$prop;
        foreach ($args as $a)
        {
            if (!isset($ref[$a]))
                return null;

            $ref = $ref[$a];
        }

        return $ref;
    }

    public static function concat(array $args, int $concat = self::CONCAT_AND, ?callable $callback = null) : string
    {
        $buff       = '';
        $callback ??= fn($x) => $x;

        reset($args);

        if (count($args) < 2)
            return $args ? $callback(current($args), key($args)) : '';

        do
        {
            $item = $callback(current($args), key($args));
            $arg  = next($args);

            if (!$buff)
                $buff .= $item;
            else if ($arg !== false || $concat == self::CONCAT_NONE)
                $buff .= self::main('comma').$item;
            else if ($concat == self::CONCAT_AND)
                $buff .= self::main('and').$item;
            else
                $buff .= self::main('or').$item;
        }
        while ($arg !== false);

        return $buff;
    }

    /**
     * truncate string after $len chars. If $len is inside a word truncate behind it.
     *
     * @param   string  $text
     * @param   int     $len    minimum string length
     * @return  string          the truncated string + ellipsis (…)
     */
    public static function trimTextClean(string $text, int $len = 100) : string
    {
        // remove line breaks
        $text = strtr($text, ["\n" => ' ', "\r" => ' ']);

        // limit whitespaces to one at a time
        $text = preg_replace('/\s+/', ' ', trim($text));

        if ($len <= 0 || mb_strlen($text) <= $len)
            return $text;

        $n = 0;
        $b = [];
        $parts = explode(' ', $text);
        while ($n < $len && $parts)
        {
            $_   = array_shift($parts);
            $n  += mb_strlen($_);
            $b[] = $_;
        }

        return implode(' ', $b).'…';
    }

    /**
     * strip existing line breaks and add new line breaks every $len chars. If $len is inside a word break behind it.
     *
     * @param   string  $text
     * @param   int     $len    minimum line length
     * @param   int     $fmt    [RAW: \n, HTML: \<br />, MARKUP: [br]]
     * @return  string          the newly chunked string
     */
    public static function breakTextClean(string $text, int $len = 30, int $fmt = self::FMT_HTML) : string
    {
        // remove line breaks
        $text = strtr($text, ["\n" => ' ', "\r" => ' ']);

        // limit whitespaces to one at a time
        $text = preg_replace('/\s+/', ' ', trim($text));

        if ($len <= 0 || mb_strlen($text) <= $len)
            return $text;

        $row = [];
        $i   = 0;
        $n   = 0;
        foreach (explode(' ', $text) as $p)
        {
            $row[$i][] = $p;
            $n += (mb_strlen($p) + 1);

            if ($n < $len)
                continue;

            $n = 0;
            $i++;
        }
        foreach ($row as &$r)
            $r = implode(' ', $r);

        $separator = match ($fmt)
        {
            self::FMT_HTML   => '<br />',
            self::FMT_MARKUP => '[br]',
            self::FMT_RAW    => "\n",
            default          => "\n"
        };

        return implode($separator, $row);
    }

    public static function sort(string $prop, string $group, int $method = SORT_NATURAL) : void
    {

        if (!isset(self::$$prop))
        {
            Log::warn('tried to use undefined property Lang::$'.$prop);
            return;
        }

        $var = &self::$$prop;
        if (!isset($var[$group]))
        {
            Log::warn("tried to use undefined property Lang::$".$prop."['".$group."']");
            return;
        }

        asort($var[$group], $method);
    }

    // todo: expand
    public static function getInfoBoxForFlags(int $cuFlags) : array
    {
        $tmp = [];

        if ($cuFlags & CUSTOM_DISABLED)
            $tmp[] = '[tooltip name=disabledHint]'.self::main('disabledHint').'[/tooltip][span class=tip tooltip=disabledHint]'.self::main('disabled').'[/span]';

        if ($cuFlags & CUSTOM_SERVERSIDE)
            $tmp[] = '[tooltip name=serversideHint]'.self::main('serversideHint').'[/tooltip][span class=tip tooltip=serversideHint]'.self::main('serverside').'[/span]';

        if ($cuFlags & CUSTOM_UNAVAILABLE)
            $tmp[] = self::main('unavailable');

        if ($cuFlags & CUSTOM_EXCLUDE_FOR_LISTVIEW && User::canSee(U_GROUP_STAFF))
            $tmp[] = '[tooltip name=excludedHint]This entry is excluded from lists and is not searchable.[/tooltip][span tooltip=excludedHint class="tip q10"]Hidden[/span]';

        return $tmp;
    }

    /**
     * Preformat lock information from Lock.dbc.
     *
     * @param int       $lockId         lock entry
     * @param ?array    $ids            js global ids referenced by the lock
     * @param ?bool     $isEncrypted    sets whether the entity is encrypted (Inscription) or locked (everything else)
     * @param bool      $interactive    whether to generate interactive links for HTML/markup output
     * @param int       $fmt            set output format
     *
     * @return array{int, int, string, array|int}[]  [lockType, lockProperty, label, miscInfo]
     *  miscInfo per type:
     *  * `Type::SKILL` - required skill value
     *  * `Type::SPELL` - required reagents as `[itemId, qty]` pairs
     *  * `Type::ITEM`  - 0
     */
    public static function getLocks(int $lockId, ?array &$ids = [], ?bool &$isEncrypted = false, bool $interactive = false, int $fmt = self::FMT_HTML) : array
    {
        $locks = [];
        $ids   = [];

        if (!$lockId || !($lock  = DB::Aowow()->selectRow('SELECT * FROM ::lock WHERE `id` = %i', $lockId)))
            return [];

        for ($i = 1; $i <= 5; $i++)                         // cols 6-8 are empty in default dbc and have been left out
        {
            $prop = $lock['properties'.$i];

            switch ($lock['type'.$i])
            {
                case LOCK_TYPE_ITEM:
                    if (!($name = ItemList::getName($prop)))
                        continue 2;

                    if ($fmt == self::FMT_HTML)
                        $name = $interactive ? '<a class="q1" href="?item='.$prop.'">'.$name.'</a>' : '<span class="q1">'.$name.'</span>';
                    else if ($interactive && $fmt == self::FMT_MARKUP)
                    {
                        $name = '[item='.$prop.']';
                        $ids[Type::ITEM][] = $prop;
                    }

                    $locks[] = [LOCK_TYPE_ITEM, $prop, $name, 0];
                    break;
                case LOCK_TYPE_SKILL:
                    if (!($name = self::spell('lockType', $prop)))
                        continue 2;

                    $skills = array(
                         1 => SKILL_LOCKPICKING,
                         2 => SKILL_HERBALISM,
                         3 => SKILL_MINING,
                        20 => SKILL_INSCRIPTION
                    );

                    if ($prop == 20)
                        $isEncrypted = true;

                    // resolve as skill
                    if (isset($skills[$prop]))
                    {
                        if ($fmt == self::FMT_HTML)
                            $name = $interactive ? '<a class="q1" href="?skill='.$skills[$prop].'">'.$name.'</a>' : '<span class="q1">'.$name.'</span>';
                        else if ($interactive && $fmt == self::FMT_MARKUP)
                        {
                            $name = '[skill='.$skills[$prop].']';
                            $ids[Type::SKILL][] = $skills[$prop];
                        }
                        else
                            $name = SkillList::getName($skills[$prop]) ?? $name;
                    }
                    // any other skill-type lock: resolve the actual spell(s) whose Open Lock
                    // effect targets this LockType.dbc id - the same reverse lookup
                    // Spell::tabUnlocks() already does from the spell's own detail page
                    // (skillLine1 <> 0 excludes non-player spells that share the misc value -
                    // upstream a004ce00)
                    else
                    {
                        $spellIds = DB::Aowow()->selectCol(
                            'SELECT `id` FROM ::spell WHERE
                                ((`effect1Id` = %i AND `effect1MiscValue` = %i) OR
                                 (`effect2Id` = %i AND `effect2MiscValue` = %i) OR
                                 (`effect3Id` = %i AND `effect3MiscValue` = %i)) AND `skillLine1` <> 0
                             ORDER BY `id` ASC',
                            SPELL_EFFECT_OPEN_LOCK, $prop, SPELL_EFFECT_OPEN_LOCK, $prop, SPELL_EFFECT_OPEN_LOCK, $prop
                        );

                        $links = [];
                        foreach ($spellIds as $sId)
                        {
                            $sName = SpellList::getName($sId);
                            if (!$sName)
                                continue;

                            if ($fmt == self::FMT_HTML)
                                $links[] = $interactive ? '<a class="q1" href="?spell='.$sId.'">'.$sName.'</a>' : '<span class="q1">'.$sName.'</span>';
                            else if ($interactive && $fmt == self::FMT_MARKUP)
                            {
                                $links[] = '[spell='.$sId.']';
                                $ids[Type::SPELL][] = $sId;
                            }
                            else
                                $links[] = $sName;
                        }

                        // exclude unusual stuff with no resolvable spell
                        if (!$links)
                            break;

                        $name = implode(self::main('comma'), $links);
                    }

                    $locks[] = [LOCK_TYPE_SKILL, $prop, $name, $lock['reqSkill'.$i]];
                    break;
                case LOCK_TYPE_SPELL:
                    if (($spell = new SpellList(array(['id', $prop])))->error)
                        continue 2;

                    $name = $spell->getField('name', true);

                    if ($fmt == self::FMT_HTML)
                        $name = $interactive ? '<a class="q1" href="?spell='.$prop.'">'.$name.'</a>' : '<span class="q1">'.$name.'</span>';
                    else if ($interactive && $fmt == self::FMT_MARKUP)
                    {
                        $name = '[spell='.$prop.']';
                        $ids[Type::SPELL][] = $prop;
                    }

                    $locks[] = [LOCK_TYPE_SPELL, $prop, $name, $spell->getReagentsForCurrent()];
                    break;
            }

            // return first result for regular users
            if (!User::canSee(U_GROUP_STAFF) && $locks)
                return $locks;
        }

        return $locks;
    }

    public static function getReputationLevelForPoints(int $pts) : string
    {
        return self::game('rep', Game::getReputationLevelForPoints($pts));
    }

    public static function getRequiredItems(int $class, int $mask, bool $short = true, ?callable $callback = null) : string   // aowow - custom: $callback, to link each subclass (upstream: no callback)
    {
        if (!in_array($class, [ITEM_CLASS_MISC, ITEM_CLASS_ARMOR, ITEM_CLASS_WEAPON]))
            return '';

        // not checking weapon / armor here. It's highly unlikely that they overlap
        if ($short)
        {
            // misc - Mounts
            if ($class == ITEM_CLASS_MISC)
                return '';

            // all basic armor classes
            if ($class == ITEM_CLASS_ARMOR && ($mask & 0x1E) == 0x1E)
                return '';

            // all weapon classes
            if ($class == ITEM_CLASS_WEAPON && ($mask & 0x1DE5FF) == 0x1DE5FF)
                return '';

            foreach (self::spell('subClassMasks') as $m => $str)
                if ($mask == $m)
                    return $str;
        }

        if ($class == ITEM_CLASS_MISC)
            return self::spell('cat', -5, 0);

        // use long-form strings as base and merge short form strings on top for missing (unused/obsolete) entries
        $strs = self::spell($class == ITEM_CLASS_ARMOR ? 'armorSubClass' : 'weaponSubClass');
        if (!$short)
            $strs += self::item('subClass', $class, 1);

        $tmp = array_filter(array_intersect_key($strs, Util::mask2bits($mask)));

        if (!$tmp && $class == ITEM_CLASS_ARMOR)
            return self::spell('cat', -11, 1, 8);

        if (!$tmp && $class == ITEM_CLASS_WEAPON)
            return self::spell('cat', -11, 1, 6);

        return self::concat($tmp, self::CONCAT_NONE, $callback);
    }

    public static function getStances(int $stanceMask, ?callable $callback = null) : string   // aowow - custom: $callback, to link each form (upstream: no callback)
    {
        $stanceMask &= 0xFF37F6FF;                          // clamp to available stances/forms..

        return self::concat(array_intersect_key(self::game('st'), Util::mask2bits($stanceMask, 1)), self::CONCAT_NONE, $callback);
    }

    public static function getMagicSchools(int $schoolMask, bool $short = false, ?callable $callback = null) : string   // aowow - custom: $callback, to link each school (upstream: no callback)
    {
        $schoolMask &= SPELL_ALL_SCHOOLS;                   // clamp to available schools..

        if ($short && $schoolMask == SPELL_ALL_SCHOOLS)
            return self::main('all');

        if ($short && $schoolMask == SPELL_MAGIC_SCHOOLS)
            return self::main('parensFmt', [self::main('all'), self::game('dt', 1)]);;

        return self::concat(array_intersect_key(self::game('sc'), Util::mask2bits($schoolMask)), self::CONCAT_NONE, $callback);
    }

    // aowow - custom: each school of a mask linked to its ?school page
    public static function getMagicSchoolLinks(int $schoolMask) : string
    {
        return self::getMagicSchools($schoolMask, false, fn($name, $school) => '<a href="?school='.$school.'">'.$name.'</a>');
    }

    public static function getClassString(int $classMask, array &$ids = [], int $fmt = self::FMT_HTML) : string
    {
        $classMask &= ChrClass::MASK_ALL;                   // clamp to available classes..

        if (!$classMask || $classMask == ChrClass::MASK_ALL)// available to all classes
            return '';

        [$base, $br] = match ($fmt)
        {
            self::FMT_HTML   => ['<a href="?class=%1$d" class="c%1$d">%2$s</a>', ''],
            self::FMT_MARKUP => ['[class=%1$d]', '[br]'],
            self::FMT_RAW    => ['%2$s', ''],
            default          => ['%2$s', '']
        };

        $tmp = [];
        foreach (ChrClass::fromMask($classMask) as $c)
            $tmp[$c] = (!fMod(count($tmp) + 1, 3) ? $br : '').sprintf($base, $c, self::game('cl', $c));

        $ids = array_keys($tmp);

        return self::concat($tmp, self::CONCAT_NONE);
    }

    public static function getRaceString(int $raceMask, array &$ids = [], int $fmt = self::FMT_HTML) : string
    {
        $raceMask &= ChrRace::MASK_ALL;                     // clamp to available races..

        if (!$raceMask || $raceMask == ChrRace::MASK_ALL)   // available to all races (we don't display 'both factions')
            return '';

        if ($raceMask == ChrRace::MASK_HORDE)
            return self::game('ra', -2);

        if ($raceMask == ChrRace::MASK_ALLIANCE)
            return self::game('ra', -1);

        [$base, $br] = match ($fmt)
        {
            self::FMT_HTML   => ['<a href="?race=%1$d" class="q1">%2$s</a>', ''],
            self::FMT_MARKUP => ['[race=%1$d]', '[br]'],
            self::FMT_RAW    => ['%2$s', ''],
            default          => ['%2$s', '']
        };

        $tmp = [];
        foreach (ChrRace::fromMask($raceMask) as $r)
            $tmp[$r] = (!fMod(count($tmp) + 1, 3) ? $br : '').sprintf($base, $r, self::game('ra', $r));

        $ids = array_keys($tmp);

        return self::concat($tmp, self::CONCAT_NONE);
    }

    public static function formatSkillBreakpoints(array $bp, int $fmt = self::FMT_MARKUP) : string
    {
        $buff = [];

        [$base, $spacer] = match ($fmt)
        {
            self::FMT_HTML   => ['<span class="%1$s">%2$s</span>', '<small> &nbsp;</small>'],
            self::FMT_MARKUP => ['[color=%1$s]%2$s[/color]', '[small] &nbsp;[/small]'],
            self::FMT_RAW    => ['%2$s', ' '],
            default          => ['%2$s', ' ']
        };

        for ($i = 0; $i < 5; $i++)
            if (isset($bp[$i]))
                $buff[] = sprintf($base, $i ? 'r'.$i : 'q10', $bp[$i]);

        return self::game('difficulty').implode($spacer, $buff);
    }

    public static function makeLink(int $type, int $typeId, string $name, int $fmt = self::FMT_HTML, string $cssClass = '') : string
    {
        return match ($fmt)
        {
            self::FMT_HTML   => '<a href="?'.Type::getFileString($type).'='.$typeId.'"'.($cssClass ? ' class="'.$cssClass.'"' : '').'>'.$name.'</a>',
            self::FMT_MARKUP => '[url=?'.Type::getFileString($type).'='.$typeId.($cssClass ? ' class='.$cssClass : '').']'.$name.'[/url]',
            self::FMT_RAW    => $name,
            default          => $name
        };
    }

    public static function zoneFromMap(int $mapId) : string
    {
        return match($mapId)
        {
            0       => self::maps('EasternKingdoms'),
            1       => self::maps('Kalimdor'),
            530     => self::maps('Outland'),
            571     => self::maps('Northrend'),
            default => (function(int $mapId) {
                $z = DB::Aowow()->selectRow('SELECT `id`, `name_loc0`, `name_loc2`, `name_loc3`, `name_loc4`, `name_loc6`, `name_loc8` FROM ::zones WHERE `mapId` = %i', $mapId);
                return $z ? '<a href="?zone='.$z['id'].'">'.Util::localizedString($z, 'name', true).'</a>' : '';
            })($mapId)
        };
    }

    public static function nf(float $number, int $decimals = 0, bool $no1k = false) : string
    {
        return number_format($number, $decimals, self::main('nfSeparators', 1), $no1k ? '' : self::main('nfSeparators', 0));
    }

    public static function typeName(int $type) : string
    {
        if (!Type::exists($type))
            return '';

        return Util::ucFirst(self::game(Type::getFileString($type)));
    }

    public static function formatTime(int $msec, string $prop = 'game', string $src = 'timeAbbrev', bool $concat = false) : string
    {
        if ($msec < 0)
            $msec = 0;

        $time   = DateTime::parse($msec);                   // [$ms, $s, $m, $h, $d]
        $mult   = [0, 1000, 60, 60, 24];
        $total  = 0;
        $ref    = [];
        $result = [];

        if (is_array(self::$$prop[$src]))
            $ref = &self::$$prop[$src];
        else
        {
            Log::warn('tried to access undefined property Lang::$'.$prop);
            return '';
        }

        if (!$msec)
            return self::vspf($ref[0], [0]);

        for ($i = 4; $i > 0; $i--)
        {
            $total += $time[$i];
            if (isset($ref[$i]) && ($total || ($i == 1 && !$result)))
            {
                if (!$concat)
                    return self::vspf($ref[$i], [$total + ($time[$i-1] ?? 0) / $mult[$i]]);

                $result[] = self::vspf($ref[$i], [$total]);
                $total = 0;
            }
            else
                $total *= $mult[$i];
        }

        return implode(self::main('comma'), $result);
    }

    private static function vspf(null|array|string $var, array $args = []) : null|array|string
    {
        if (is_array($var))
        {
            foreach ($var as &$v)
                $v = self::vspf($v, $args);

            return $var;
        }

        if (!$var)                                          // may be null or empty. Handled differently depending on context
            return $var;

        $var = Cfg::applyToString($var);

        if ($args)
            $var = vsprintf($var, $args);

        return UIText::unescapeUISequences($var);
    }
}

?>
