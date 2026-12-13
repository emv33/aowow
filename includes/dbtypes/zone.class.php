<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class ZoneList extends DBTypeList
{
    use listviewHelper;

    public static int    $type      = Type::ZONE;
    public static string $brickFile = 'zone';
    public static string $dataTable = '::zones';

    protected string $queryBase = 'SELECT z.*, z.`id` AS ARRAY_KEY FROM ::zones z';

    public function __construct(array $conditions = [], array $miscData = [])
    {
        parent::__construct($conditions, $miscData);

        foreach ($this->iterate() as &$_curTpl)
        {
            // unpack attunements
            $_curTpl['attunes'] = [];

            if ($_curTpl['attunementsN'])
            {
                foreach (explode(' ', $_curTpl['attunementsN']) as $req)
                {
                    $req = explode(':', $req);
                    if (!isset($_curTpl['attunes'][$req[0]]))
                        $_curTpl['attunes'][$req[0]] = [$req[1]];
                    else
                        $_curTpl['attunes'][$req[0]][] = $req[1];
                }
            }
            if ($_curTpl['attunementsH'])
            {
                foreach (explode(' ', $_curTpl['attunementsH']) as $req)
                {
                    $req = explode(':', $req);
                    if (!isset($_curTpl['attunes'][$req[0]]))
                        $_curTpl['attunes'][$req[0]] = [-$req[1]];
                    else
                        $_curTpl['attunes'][$req[0]][] = -$req[1];
                }
            }

            unset($_curTpl['attunementsN']);
            unset($_curTpl['attunementsH']);
        }
    }

    public function getListviewData() : array
    {
        $data = [];

        // aowow - custom: name the zone an area lies in
        $parentIds = array_filter(array_unique($this->getAllFields('parentArea')));
        $parents   = $parentIds ? (new ZoneList([['id', $parentIds]]))->getAllFields('name', true) : [];

        foreach ($this->iterate() as $__)
        {
            $data[$this->id] = array(
                'id'        => $this->id,
                'category'  => $this->curTpl['category'],
                'territory' => $this->curTpl['faction'],
                'minlevel'  => $this->curTpl['levelMin'],
                'maxlevel'  => $this->curTpl['levelMax'],
                'name'      => $this->getField('name', true)
            );

            if ($_ = $this->curTpl['expansion'])
                $data[$this->id]['expansion'] = $_;

            if ($_ = $this->curTpl['type'])
                $data[$this->id]['instance'] = $_;

            if ($_ = $this->curTpl['maxPlayer'])
                $data[$this->id]['nplayers'] = $_;

            if ($_ = $this->curTpl['levelReq'])
                $data[$this->id]['reqlevel'] = $_;

            if ($_ = $this->curTpl['levelReqLFG'])
                $data[$this->id]['lfgReqLevel'] = $_;

            if ($_ = $this->curTpl['levelHeroic'])
                $data[$this->id]['heroicLevel'] = $_;

            // aowow - custom start
            if (($_ = $this->curTpl['parentArea']) && isset($parents[$_]))
            {
                $data[$this->id]['parentArea'] = $_;
                $data[$this->id]['parentname'] = $parents[$_];
            }
            // aowow - custom end
        }

        return $data;
    }

    public function getJSGlobals(int $addMask = 0) : array
    {
        $data = [];

        foreach ($this->iterate() as $__)
            $data[Type::ZONE][$this->id] = ['name' => $this->getField('name', true)];

        return $data;
    }

    public function renderTooltip() : ?string { return null; }


    // aowow - custom start: area flag predicates the core derives from more than one bit
    public const int SPELL_COLD_WEATHER_FLYING = 54197;

    public const array FLYABLE_MAPS = [530, 571];          // the continents of an expansion, as SpellInfo::CheckLocation() asks of SPELL_ATTR4_CAST_ONLY_IN_OUTLAND

    /** SpellInfo::CheckLocation() for a flying mount: an expansion continent, and AreaTableEntry::IsFlyable() */
    public static function isFlyable(int $flags, int $mapId) : bool
    {
        return in_array($mapId, self::FLYABLE_MAPS) && ($flags & AREA_FLAG_OUTLAND) && !($flags & AREA_FLAG_NO_FLY_ZONE);
    }

    /** Map::GetFullTerrainStatusForPosition(): away from any WMO an area is outdoors unless it has AREA_FLAG_INSIDE without AREA_FLAG_OUTSIDE */
    public static function isIndoors(int $flags) : bool
    {
        return ($flags & (AREA_FLAG_INSIDE | AREA_FLAG_OUTSIDE)) == AREA_FLAG_INSIDE;
    }
    // aowow - custom end


    // aowow - custom start: exploration overlays
    // An exploration criterion names a WorldMapOverlay, not an area: the overlay is the piece of the
    // world map that is revealed on discovery, and the area it carries is the one it is named after.
    // Resolving the two is what lets "Explore <area>" link to `?zone=` and lets a zone name the
    // explorers of it. The table is written by the `img-maps` build step and stays in the aowow DB
    // unless setup ran with --delete, so it is probed before it is read.

    /** the area an overlay reveals, 0 if it cannot be resolved */
    public static function getAreaForOverlay(int $overlayId) : int
    {
        if ($overlayId <= 0 || !self::hasDBC('dbc_worldmapoverlay'))
            return 0;

        return (int)DB::Aowow()->selectCell('SELECT `areaTableId` FROM dbc_worldmapoverlay WHERE `id` = %i', $overlayId);
    }

    /** the overlays that reveal an area, empty if none or unknown */
    public static function getOverlaysForArea(int $areaId) : array
    {
        if ($areaId <= 0 || !self::hasDBC('dbc_worldmapoverlay'))
            return [];

        return DB::Aowow()->selectCol('SELECT `id` FROM dbc_worldmapoverlay WHERE `areaTableId` = %i', $areaId);
    }

    private static function hasDBC(string $tbl) : bool
    {
        static $known = [];

        return $known[$tbl] ??= (bool)DB::Aowow()->selectCell('SHOW TABLES LIKE %s', $tbl);
    }

    // aowow - custom end
}


// aowow - custom start: zones had no filter
class ZoneListFilter extends Filter
{
    protected string $type = 'zones';

    // every flag of AreaTable.dbc as TrinityCore 3.3.5 knows it (DBCEnums.h AreaFlags); those the core reads come first,
    // with predicates for the ones it derives from more than one bit or from the map
    protected static array $genericFilter = array(
         2 => [parent::CR_NUMERIC,  'id',       NUM_CAST_INT                ], // id
         3 => [parent::CR_NUMERIC,  'mapIdBak', NUM_CAST_INT                ], // mapid
         4 => [parent::CR_BOOLEAN,  'parentArea'                            ], // subzone
        10 => [parent::CR_FLAG,     'flags',    AREA_FLAG_ALLOW_DUELS       ], // allowsduels [yn]
        11 => [parent::CR_FLAG,     'flags',    AREA_FLAG_ARENA             ], // ffapvp [yn]
        12 => [parent::CR_CALLBACK, 'cbSanctuary'                           ], // sanctuary [yn]
        13 => [parent::CR_FLAG,     'flags',    AREA_FLAG_CAPITAL           ], // capital [yn]
        14 => [parent::CR_FLAG,     'flags',    AREA_FLAG_REST_ZONE_ALLIANCE], // restalliance [yn]
        15 => [parent::CR_FLAG,     'flags',    AREA_FLAG_REST_ZONE_HORDE   ], // resthorde [yn]
        16 => [parent::CR_CALLBACK, 'cbFlyable'                             ], // flyable [yn]
        17 => [parent::CR_FLAG,     'flags',    AREA_FLAG_NO_FLY_ZONE       ], // noflyzone [yn]
        18 => [parent::CR_CALLBACK, 'cbIndoors'                             ], // indoors [yn]
        19 => [parent::CR_FLAG,     'flags',    AREA_FLAG_NEED_FLY          ], // autorez [yn]
        20 => [parent::CR_FLAG,     'flags',    AREA_FLAG_WINTERGRASP_2     ], // hearthandrez [yn]
        21 => [parent::CR_FLAG,     'flags',    AREA_FLAG_WINTERGRASP       ], // wintergrasp [yn]
        22 => [parent::CR_FLAG,     'flags',    AREA_FLAG_SLAVE_CAPITAL     ], // cityflag [yn]
        23 => [parent::CR_FLAG,     'flags',    AREA_FLAG_ARENA_INSTANCE    ], // nozonechannels [yn]
        24 => [parent::CR_FLAG,     'flags',    AREA_FLAG_OUTLAND           ], // expansionarea [yn]
        25 => [parent::CR_FLAG,     'flags',    AREA_FLAG_INSIDE            ], // flaginside [yn]
        26 => [parent::CR_FLAG,     'flags',    AREA_FLAG_OUTSIDE           ], // flagoutside [yn]
        30 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNK0              ], // flagunk0 [yn]
        31 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNK1              ], // flagunk1 [yn]
        32 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNK2              ], // flagunk2 [yn]
        33 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNK3              ], // flagunk3 [yn]
        34 => [parent::CR_FLAG,     'flags',    AREA_FLAG_SLAVE_CAPITAL2    ], // flagslavecapital2 [yn]
        35 => [parent::CR_FLAG,     'flags',    AREA_FLAG_CITY              ], // flagcity [yn]
        36 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNUSED1           ], // flagunused1 [yn]
        37 => [parent::CR_FLAG,     'flags',    AREA_FLAG_OUTLAND2          ], // flagoutland2 [yn]
        38 => [parent::CR_FLAG,     'flags',    AREA_FLAG_OUTDOOR_PVP       ], // flagoutdoorpvp [yn]
        39 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNUSED2           ], // flagunused2 [yn]
        40 => [parent::CR_FLAG,     'flags',    AREA_FLAG_CONTESTED_AREA    ], // flagcontested [yn]
        41 => [parent::CR_FLAG,     'flags',    AREA_FLAG_UNK4              ], // flagunk4 [yn]
        42 => [parent::CR_FLAG,     'flags',    AREA_FLAG_LOWLEVEL          ], // flaglowlevel [yn]
        43 => [parent::CR_FLAG,     'flags',    AREA_FLAG_TOWN              ], // flagtown [yn]
        50 => [parent::CR_STAFFFLAG, 'flags'                                ]  // flags [flags]
    );

    // fieldId => [checkType, checkValue[, fieldIsArray]]
    protected static array $inputFields = array(
        'cr'  => [parent::V_LIST,  [2, 3, 4, [10, 26], [30, 43], 50], true ], // criteria ids
        'crs' => [parent::V_RANGE, [1, 32],                           true ], // criteria operators
        'crv' => [parent::V_REGEX, parent::PATTERN_INT,               true ], // criteria values - all criteria are numeric here
        'na'  => [parent::V_NAME,  false,                             false], // name - only printable chars, no delimiter
        'ma'  => [parent::V_EQUAL, 1,                                 false]  // match any / all filter
    );

    protected function createSQLForValues() : array
    {
        $parts = [];
        $_v    = &$this->values;

        // name [str]
        if ($_v['na'])
            if ($_ = $this->buildLikeLookup([['na', 'name_loc'.Lang::getLocale()->value]]))
                $parts[] = $_;

        return $parts;
    }

    // AreaTableEntry::IsSanctuary() - the flag, and all of map 609 (Acherus: The Ebon Hold)
    protected function cbSanctuary(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [DB::OR, ['flags', AREA_FLAG_SANCTUARY, '&'], ['mapIdBak', 609]];

        return [DB::AND, [['flags', AREA_FLAG_SANCTUARY, '&'], 0], ['mapIdBak', 609, '!']];
    }

    // ZoneList::isFlyable()
    protected function cbFlyable(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [DB::AND, ['mapIdBak', ZoneList::FLYABLE_MAPS], ['flags', AREA_FLAG_OUTLAND, '&'], [['flags', AREA_FLAG_NO_FLY_ZONE, '&'], 0]];

        return [DB::OR, ['mapIdBak', ZoneList::FLYABLE_MAPS, '!'], [['flags', AREA_FLAG_OUTLAND, '&'], 0], ['flags', AREA_FLAG_NO_FLY_ZONE, '&']];
    }

    // ZoneList::isIndoors()
    protected function cbIndoors(int $cr, int $crs, string $crv) : ?array
    {
        if (!$this->int2Bool($crs))
            return null;

        if ($crs)
            return [['flags', AREA_FLAG_INSIDE | AREA_FLAG_OUTSIDE, '&'], AREA_FLAG_INSIDE];

        return [['flags', AREA_FLAG_INSIDE | AREA_FLAG_OUTSIDE, '&'], AREA_FLAG_INSIDE, '!'];
    }
}
// aowow - custom end

?>
