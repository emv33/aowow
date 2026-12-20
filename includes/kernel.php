<?php

namespace Aowow;


mb_internal_encoding('UTF-8');
mb_substitute_character('none');                            // drop invalid chars entirely instead of replacing them with '?'
error_reporting(E_ALL);
mysqli_report(MYSQLI_REPORT_ERROR);

define('AOWOW_REVISION', 56);
define('OS_WIN', substr(PHP_OS, 0, 3) == 'WIN');            // OS_WIN as per compile info of php
define('CLI', PHP_SAPI === 'cli');


$reqExt = ['SimpleXML', 'gd', 'mysqli', 'mbstring', 'fileinfo', 'intl', 'zlib'/*, 'gmp'*/];
$badExt = [];
$error  = '';
if ($ext = array_filter($reqExt, fn($x) => !extension_loaded($x)))
    $error .= 'Required Extension <b>'.implode(', ', $ext).'</b> was not found. Please check if it should exist, using "<pre>php -m</pre>"'.PHP_EOL.PHP_EOL;

if ($ext = array_filter($badExt, fn($x) => extension_loaded($x)))
    $error .= 'Loaded Extension <b>'.implode(', ', $ext).'</b> is incompatible and must be disabled.'.PHP_EOL.PHP_EOL;

if (version_compare(PHP_VERSION, '8.4.0') < 0)
    $error .= 'PHP Version <b>8.4</b> or higher required! Your version is <b>'.PHP_VERSION.'</b>.'.PHP_EOL.'Core functions are unavailable!'.PHP_EOL.PHP_EOL;

if ($error && CLI)
{
    fwrite(STDERR, strip_tags($error));
    exit(EXIT_ERR);
}
else if ($error)
    exit('<div style="white-space: pre-wrap;">'.$error.'</div>');


############
# Includes #
############

require_once 'includes/defines.php';
require_once 'includes/log.class.php';
require_once 'includes/locale.class.php';
require_once 'localization/lang.class.php';
require_once 'localization/datetime.class.php';
require_once 'includes/libs/autoload.php';                  // Composer libraries
require_once 'includes/database.php';                       // wrap dg/dibi (https://https://dibi.nette.org/)
require_once 'includes/utilities.php';                      // helper functions
require_once 'includes/type.class.php';                     // DB types storage and factory
require_once 'includes/cfg.class.php';                      // Config holder
require_once 'includes/user.class.php';                     // Session handling (could be skipped for CLI context except for username and password validation used in account creation)
require_once 'includes/game/misc.php';                      // Misc game related data & functions

if (CLI)
{
    require_once 'includes/setup/cli.class.php';
    CLI::init();
}


// game client data interfaces
spl_autoload_register(function (string $class) : void
{
    if ($i = strrpos($class, '\\'))
        $class = substr($class, $i + 1);

    if (preg_match('/[^\w]/i', $class))
        return;

    if ($class == 'Stat' || $class == 'StatsContainer')     // entity statistics conversion
        require_once 'includes/game/chrstatistics.php';
    else if (file_exists('includes/game/'.strtolower($class).'.class.php'))
        require_once 'includes/game/'.strtolower($class).'.class.php';
    else if (file_exists('includes/game/loot/'.strtolower($class).'.class.php'))
        require_once 'includes/game/loot/'.strtolower($class).'.class.php';
});

// our site components
spl_autoload_register(function (string $class) : void
{
    if ($i = strrpos($class, '\\'))
        $class = substr($class, $i + 1);

    if (preg_match('/[^\w]/i', $class))
        return;

    if (file_exists('includes/components/'.strtolower($class).'.class.php'))
        require_once 'includes/components/'.strtolower($class).'.class.php';
    else if (file_exists('includes/components/frontend/'.strtolower($class).'.class.php'))
        require_once 'includes/components/frontend/'.strtolower($class).'.class.php';
    else if (file_exists('includes/components/response/'.strtolower($class).'.class.php'))
        require_once 'includes/components/response/'.strtolower($class).'.class.php';
});

// TC systems in components
spl_autoload_register(function (string $class) : void
{
    switch ($class)
    {
        case __NAMESPACE__.'\SmartAI':
        case __NAMESPACE__.'\SmartEvent':
        case __NAMESPACE__.'\SmartAction':
        case __NAMESPACE__.'\SmartTarget':
            require_once 'includes/components/SmartAI/SmartAI.class.php';
            require_once 'includes/components/SmartAI/SmartEvent.class.php';
            require_once 'includes/components/SmartAI/SmartAction.class.php';
            require_once 'includes/components/SmartAI/SmartTarget.class.php';
            break;
        case __NAMESPACE__.'\Conditions':
            require_once 'includes/components/Conditions/Conditions.class.php';
            break;
        case __NAMESPACE__.'\Gossip':
            require_once 'includes/components/Gossip/Gossip.class.php';
            break;
        case __NAMESPACE__.'\LegacyScript':
            require_once 'includes/components/LegacyScript/LegacyScript.class.php';
            break;
        case __NAMESPACE__.'\StartOutfit':
            require_once 'includes/components/StartOutfit/StartOutfit.class.php';
            break;
        case __NAMESPACE__.'\SpellOverride':
            require_once 'includes/components/SpellOverride/SpellOverride.class.php';
            break;
        case __NAMESPACE__.'\TaxiPath':
            require_once 'includes/components/TaxiPath/TaxiPath.class.php';
            break;
        case __NAMESPACE__.'\Pool':
            require_once 'includes/components/Pool/Pool.class.php';
            break;
        case __NAMESPACE__.'\XRef':
            require_once 'includes/components/XRef/XRef.class.php';
            break;
        case __NAMESPACE__.'\GameText':
            require_once 'includes/components/GameText/GameText.class.php';
            break;
        case __NAMESPACE__.'\RawRow':
            require_once 'includes/components/RawRow/RawRow.class.php';
            break;
        case __NAMESPACE__.'\WardenCheck':                  // aowow - custom
            require_once 'includes/components/WardenCheck/WardenCheck.class.php';
            break;
        case __NAMESPACE__.'\LoadingScreen':                // aowow - custom
            require_once 'includes/components/LoadingScreen/LoadingScreen.class.php';
            break;
        case __NAMESPACE__.'\ItemSubClass':                 // aowow - custom
            require_once 'includes/components/ItemSubClass/ItemSubClass.class.php';
            break;
        case __NAMESPACE__.'\LootTable':                    // aowow - custom
            require_once 'includes/components/LootTable/LootTable.class.php';
            break;
        case __NAMESPACE__.'\ServerString':                 // aowow - custom
            require_once 'includes/components/ServerString/ServerString.class.php';
            break;
        case __NAMESPACE__.'\ClassLevelStats':              // aowow - custom
            require_once 'includes/components/ClassLevelStats/ClassLevelStats.class.php';
            break;
        case __NAMESPACE__.'\ShapeshiftForm':               // aowow - custom
            require_once 'includes/components/ShapeshiftForm/ShapeshiftForm.class.php';
            break;
        case __NAMESPACE__.'\AttributeIndex':               // aowow - custom
        case __NAMESPACE__.'\TrAttributeList':
        case __NAMESPACE__.'\TrAttributeDetail':
            require_once 'includes/components/AttributeIndex/AttributeIndex.class.php';
            break;
        case __NAMESPACE__.'\SpawnTab':                     // aowow - custom
            require_once 'includes/components/SpawnTab/SpawnTab.class.php';
            break;
    }
});

// autoload List-classes, associated filters
spl_autoload_register(function (string $class) : void
{
    if ($i = strrpos($class, '\\'))
        $class = substr($class, $i + 1);

    if (preg_match('/[^\w]/i', $class))
        return;

    if (!stripos($class, 'list'))
        return;

    $class = strtolower(str_replace('ListFilter', 'List', $class));

    $cl = match ($class)
    {
        'localprofilelist',
        'remoteprofilelist'   => 'profile',
        'localarenateamlist',
        'remotearenateamlist' => 'arenateam',
        'localguildlist',
        'remoteguildlist'     => 'guild',
        default               => strtr($class, ['list' => ''])
    };

    if (file_exists('includes/dbtypes/'.$cl.'.class.php'))
        require_once 'includes/dbtypes/'.$cl.'.class.php';
    else
        throw new \Exception('could not register type class: '.$cl);
});


#################
# Error Handler #
#################

set_error_handler(function(int $errNo, string $errStr, string $errFile, int $errLine) : bool
{
    // either from test function or handled separately
    if (strstr($errStr, 'mysqli_connect') && $errNo == E_WARNING)
        return true;

    // do not log XDebug shenanigans
    if (strstr($errFile, 'xdebug://'))
        return true;

    // we do not log deprecation notices
    if ($errNo & (E_DEPRECATED | E_USER_DEPRECATED))
        return true;

    Log::diagnostic($errNo, $errStr, $errFile, $errLine);

    return true;
}, E_ALL);

// handle exceptions
set_exception_handler(function (\Throwable $e) : void
{
    Log::exception($e);

    if (!CLI)
        (new TemplateResponse())->generateError();
    else
        exit(EXIT_ERR);
});

register_shutdown_function(function() : void
{
    // defer undisplayed error/exception notes
    if (!CLI && ([$msg, $severity] = Util::getNotes()))
        $_SESSION['notes'][] = [$msg, $severity, 'Deferred issues from previous request'];

    // catches E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR
    if ($e = error_get_last())
    {
        Log::diagnostic($e['type'], $e['message'], $e['file'], $e['line']);
        if (CLI)
            exit(EXIT_ERR);
    }
});


#################
# DB Connection #
#################

if (file_exists('config/config.php'))
    require_once 'config/config.php';

$AoWoWconf ??= [];

if (!empty($AoWoWconf['aowow']['db']))
    DB::load(DB_AOWOW, $AoWoWconf['aowow']);

if (!empty($AoWoWconf['world']['db']))
    DB::load(DB_WORLD, $AoWoWconf['world']);

if (!empty($AoWoWconf['auth']['db']))
    DB::load(DB_AUTH, $AoWoWconf['auth']);

foreach (array_filter($AoWoWconf['characters'] ?? []) as $realm => $charDBInfo)
    DB::load(DB_CHARACTERS . $realm, $charDBInfo);

$AoWoWconf = null;                                          // empty auths


################################
# Setup Base Language + Config #
################################

try
{
    // for CLI and early errors in web context
    Lang::load(Locale::EN);

    // load config from DB
    Cfg::load();
}
catch (\Exception $e)
{
    Log::exception($e);
    exit(EXIT_ERR);
}


########################
# Setup User + Session #
########################

if (!CLI)
{
    // aowow - custom: expose the deployed commit as a response header, so a deploy can be verified with `curl -I`
    if ($rev = (function() : string
    {
        $git = __DIR__.'/../.git';
        $ref = trim(@file_get_contents($git.'/HEAD') ?: '');
        if (str_starts_with($ref, 'ref: '))                 // branch checked out: resolve loose ref, then packed-refs
        {
            $ref = substr($ref, 5);
            if ($sha = trim(@file_get_contents($git.'/'.$ref) ?: ''))
                return $sha;

            foreach (explode("\n", @file_get_contents($git.'/packed-refs') ?: '') as $l)
                if (str_ends_with($l, ' '.$ref))
                    return substr($l, 0, 40);

            return '';
        }

        return $ref;                                        // detached HEAD: already a sha
    })())
        header('X-Aowow-Rev: '.substr($rev, 0, 8));

    // not displaying the brb gnomes as static_host is missing, but eh...
    if (!DB::isConnected(DB_AOWOW) || !DB::isConnected(DB_WORLD) || !Cfg::get('HOST_URL') || !Cfg::get('STATIC_URL'))
        (new TemplateResponse())->generateMaintenance();

    // Setup Session
    $cacheDir = Cfg::get('SESSION_CACHE_DIR');
    if ($cacheDir && Util::writeDir($cacheDir))
        session_save_path(getcwd().'/'.$cacheDir);

    session_set_cookie_params(15 * YEAR, '/', '', (($_SERVER['HTTPS'] ?? 'off') != 'off') || Cfg::get('FORCE_SSL'), true);
    session_cache_limiter('private');
    if (!session_start())
    {
        Log::error('failed to start session');
        (new TemplateResponse())->generateError();
    }

    if (User::init())
        User::save();                                       // save user-variables in session

    try
    {
        // hard override locale for this call (should this be here..?)
        if (isset($_GET['locale']) && ($loc = Locale::tryFrom((int)$_GET['locale'])))
            Lang::load($loc);
        else
            Lang::load(User::$preferedLoc);
    }
    catch (\Exception $e)
    {
        Log::exception($e);
        (new TemplateResponse())->generateError();
    }
}

?>
