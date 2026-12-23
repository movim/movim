<?php

/*
 * SPDX-FileCopyrightText: 2010 Jaussoin Timothée
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Movim;

define('DOCUMENT_ROOT', dirname(__FILE__, 3));

use App\Configuration;
use App\Session;
use Dotenv\Dotenv;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;
use Movim\i18n\Locale;

$language = null;
$translations = [];

class Bootstrap
{
    public function boot(?bool $dbOnly = false): ?Session
    {
        $this->loadHelpers();
        $this->setLogs();

        if (! defined('APP_TITLE')) {
            $this->setConstants();
        }

        mb_internal_encoding('UTF-8');
        date_default_timezone_set('UTC');

        $this->loadCapsule();

        if ($dbOnly) {
            return null;
        }

        $session = $this->checkSession();
        $this->loadTimezone($session);
        $this->loadLanguage($session);

        return $session;
    }

    private function setConstants()
    {
        if (file_exists(DOCUMENT_ROOT . '/.env')) {
            (Dotenv::createUnsafeImmutable(DOCUMENT_ROOT))->safeLoad();
        }

        define('APP_TITLE', 'Movim');
        define('APP_NAME', 'movim');
        define('APP_VERSION', $this->getVersion());
        define('SMALL_PICTURE_LIMIT', 768000);

        if (isset($_SERVER['HTTP_HOST'])) {
            define('BASE_HOST', $_SERVER['HTTP_HOST']);
        }

        if (isset($_SERVER['SERVER_NAME'])) {
            define('BASE_DOMAIN', $_SERVER['SERVER_NAME']);
        }

        define('BASE_URI', $this->getBaseUri());
        define('APP_PATH', DOCUMENT_ROOT . '/app/');
        define('CONFIG_PATH', DOCUMENT_ROOT . '/config/');
        define('LOCALES_PATH', DOCUMENT_ROOT . '/locales/');
        define('PUBLIC_PATH', DOCUMENT_ROOT . '/public/');
        define('CACHE_DIR', 'cache/');
        define('IMAGES_DIR', 'images/');
        define('VRM_DIR', 'vrms/');
        define('PUBLIC_CACHE_PATH', PUBLIC_PATH . CACHE_DIR);
        define('PUBLIC_IMAGES_PATH', PUBLIC_PATH . IMAGES_DIR);
        define('PUBLIC_VRMS_PATH', PUBLIC_PATH . VRM_DIR);
        define('PUBLIC_EMOJIS_PATH', PUBLIC_PATH . 'emojis/');
        define('PUBLIC_STICKERS_PATH', PUBLIC_PATH . 'stickers/');
        define('VIEWS_PATH', DOCUMENT_ROOT . '/app/Views/');
        define('WIDGETS_PATH', DOCUMENT_ROOT . '/app/Widgets/');
        define('WORKERS_PATH', DOCUMENT_ROOT . '/workers/');

        define('CACHE_PATH', config('paths.cache'));

        define('MOVIM_SQL_DATE', 'Y-m-d H:i:s');

        define('DEFAULT_PICTURE_FORMAT', 'webp');
        define('DEFAULT_PICTURE_QUALITY', 95);

        define('API_SOCKET', CACHE_PATH . 'socketapi.sock');
        define('GALENER_API_SOCKET', CACHE_PATH . 'galenersocketapi.sock');
        define('AVATAR_HANDLER_SOCKET', CACHE_PATH . 'avatarhandler.sock');
        define('PUSHER_SOCKET', CACHE_PATH . 'pusher.sock');
        define('RESOLVER_SOCKET', CACHE_PATH . 'resolver.sock');
    }

    private function getVersion()
    {
        if ($f = fopen(DOCUMENT_ROOT . '/VERSION', 'r')) {
            return trim(fgets($f));
        }
    }

    private function getBaseUri()
    {
        if (getenv('baseuri') != null) {
            return getenv('baseuri');
        }

        $dirname = dirname($_SERVER['PHP_SELF']);

        if (strstr($dirname, 'index.php')) {
            $dirname = substr($dirname, 0, strrpos($dirname, 'index.php'));
        }

        $path = (($dirname == DIRECTORY_SEPARATOR) ? '' : $dirname) . '/';

        $uri = '//';
        $uri .= (array_key_exists('HTTP_HOST', $_SERVER))
            ? str_replace('//', '/', $_SERVER['HTTP_HOST'] . $path)
            : $path;

        if (substr($uri, -8, 8) == 'picture/') {
            $uri = substr($uri, 0, strlen($uri) - 8);
        }

        return $uri;
    }

    private function loadTimezone(?Session $session)
    {
        if ($session) {
            define('SESSION_TIMEZONE', $session->timezone);
        }
    }

    private function loadCapsule()
    {
        $capsule = new Capsule;
        $capsule->addConnection([
            'driver' => config('database.driver'),
            'host' => config('database.host'),
            'port' => config('database.port'),
            'database' => config('database.database'),
            'username' => config('database.username'),
            'password' => config('database.password'),
            'charset' => (config('database.driver') == 'mysql') ? 'utf8mb4' : 'utf8',
            'collation' => (config('database.driver') == 'mysql') ? 'utf8mb4_bin' : 'utf8_unicode_ci',
        ]);

        /**
         * If no SQL request is executed after a few seconds, we close the connection.
         * Eloquent is taking care of reconnecting automatically when a new request is made
         */
        global $loop;

        if ($loop) {
            global $sqlQueryExecuted;

            $loop->addPeriodicTimer(1, function () use ($capsule, &$sqlQueryExecuted) {
                if (
                    $sqlQueryExecuted < time() - 3 /* 3sec */
                    && $capsule->getConnection()->getRawPdo() != null
                ) {
                    $capsule->getConnection()->disconnect();
                }
            });

            $dispatcher = new Dispatcher(new Container);
            $dispatcher->listen('Illuminate\Database\Events\QueryExecuted', function ($query) use (&$sqlQueryExecuted) {
                $sqlQueryExecuted = time();

                // \logInfo('SQL: ' . $query->sql . ' | values: ' . implode(', ', $query->bindings) . ' | time: ' . $query->time);
            });

            $capsule->setEventDispatcher($dispatcher);
        }

        $capsule->bootEloquent();
        $capsule->setAsGlobal();
    }

    private function loadHelpers()
    {
        foreach (glob(DOCUMENT_ROOT . '/app/Helpers/*Helper.php') as $file) {
            require_once $file;
        }
    }

    /**
     * Loads up the language, either from the User or default.
     */
    public function loadLanguage(?Session $session)
    {
        $locale = Locale::start();

        global $translations;
        global $language;

        if ($session?->user->language) {
            $language = $session->user->language;
        } elseif (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $language = $locale->detect($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        } else {
            $language = Configuration::get()->locale;
        }

        $translations = $locale->load($language);
    }

    private function setLogs()
    {
        set_error_handler([$this, 'systemErrorHandler'], E_ALL);
        set_exception_handler([$this, 'exceptionHandler']);
        register_shutdown_function([$this, 'fatalErrorShutdownHandler']);
    }

    private function checkSession(): ?Session
    {
        if (array_key_exists('MOVIM_SESSION_ID', $_COOKIE)) {
            $sessionId = $_COOKIE['MOVIM_SESSION_ID'];

            $process = (bool) requestAPI('exists', post: ['sid' => $sessionId]);
            $session = Session::find($sessionId);

            if ($session) {
                // There a session in the DB but no process
                if (! $process) {
                    $session->delete();

                    return null;
                }

                return $session;
            } elseif ($process) {
                // A process but no session in the db
                requestAPI('disconnect', post: ['sid' => $sessionId]);
            }
        }

        return null;
    }

    public function getWidgets()
    {
        // Return a list of interesting widgets to load (to save memory)
        return [
            'Account',
            'AdHoc',
            'Avatar',
            'Blocked',
            'BottomNavigation',
            'Chat',
            'ChatActions',
            'ChatOmemo',
            'Chats',
            'Communities',
            'CommunitiesServer',
            'CommunitiesServers',
            'CommunityAffiliations',
            'CommunityConfig',
            'CommunityData',
            'CommunityHeader',
            'CommunityPosts',
            'Config',
            'Confirm',
            'ContactActions',
            'ContactBlogConfig',
            'ContactData',
            'ContactHeader',
            'ContactsSuggestions',
            'ContactSubscriptions',
            'Dialog',
            'Drawer',
            'EmojisConfig',
            'LiveAvatars',
            'Login',
            'Menu',
            'Navigation',
            'NewsNav',
            'Notif',
            'Notifications',
            'Post',
            'PostActions',
            'Presence',
            'Publish',
            'PublishStories',
            'Register',
            'Rooms',
            'RoomsExplore',
            'RoomsUtils',
            'Shortcuts',
            'SpacesMenu',
            'SpaceInfo',
            'SpaceRooms',
            'Stickers',
            'Stories',
            'Toast',
            'Upload',
            'Vcard4',
            'Visio',
        ];
    }

    /**
     * Error Handlers…
     */
    public function systemErrorHandler($errno, string $errstr, string $errfile = '', int $errline = 0, ?string $trace = null)
    {
        if (\is_array($trace)) {
            $trace = '';
        }

        $error = $errstr . ' in ' . $errfile . ' (line ' . $errline . ")\n";

        $serializedTrace = $trace;

        if ($serializedTrace == null) {
            $backtrace = debug_backtrace();

            $i = 0;

            foreach ($backtrace as $step) {
                $arguments = '';

                if (array_key_exists('args', $step)) {
                    $arguments = '(';

                    $j = 0;
                    foreach ($step['args'] as $value) {
                        $arguments .= match (gettype($value)) {
                            'boolean' => $value ? 'true' : 'false',
                            'integer', 'double' => $value,
                            'string' => "'" . substr($value, 0, 120) . "'",
                            'object' => 'Object(' . get_class($value) . ')',
                            'NULL' => 'NULL',
                            'array' => 'Array',
                            default => 'unknown',
                        };

                        if ($j < count($step['args']) - 1) {
                            $arguments .= ', ';
                        }

                        $j++;
                    }

                    $arguments .= ')';
                }

                $serializedTrace .= '#' . $i . ' ' . $step['file'] . '(' . $step['line'] . '): ' . $step['function'] . $arguments . "\n";
                $i++;
            }
        }

        $fullError = $error . 'Trace:' . "\n" . $serializedTrace;

        if (php_sapi_name() != 'cli' && ob_get_contents() == '') {
            echo 'An error occured during the Movim boot check the ' . config('paths.log') . 'errors.log file' . "\n";
        }

        logError($fullError);

        return false;
    }

    public function exceptionHandler($exception)
    {
        $this->systemErrorHandler(
            E_ERROR,
            get_class($exception) . ': ' . $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );
    }

    public function fatalErrorShutdownHandler()
    {
        $lastError = error_get_last();
        if ($lastError && $lastError['type'] === E_ERROR) {
            $this->systemErrorHandler(
                E_ERROR,
                $lastError['message'],
                $lastError['file'],
                $lastError['line']
            );
        }
    }
}
