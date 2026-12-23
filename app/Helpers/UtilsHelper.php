<?php

use App\Info;
use App\Subscription;
use App\Workers\AvatarHandler\AvatarHandler;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogHandler;
use Monolog\Logger;
use Movim\Daemon\Linker;
use Movim\i18n\Locale;
use Movim\Image;
use Movim\ImageSize;
use Movim\Librairies\SSRFSafeConnector;
use Movim\Route;
use React\Dns\Config\Config;
use React\Http\Browser;
use React\Http\Message\Response;
use React\Promise\PromiseInterface;
use React\Socket\Connector;
use React\Socket\FixedUriConnector;
use React\Socket\TcpConnector;
use React\Socket\UnixConnector;

use function React\Async\await;

/**
 * Log an error
 */
function logError(string|Stringable $logs, ?array $context = [])
{
    $log = new Logger('movim');
    $log->pushHandler(new SyslogHandler('movim'));

    $stream = new StreamHandler(config('paths.log') . '/errors.log');
    $stream->setFormatter(new LineFormatter(null, null, true, true));
    $log->pushHandler($stream);

    $log->error($logs, $context);
}

/**
 * Log an info
 */
function logInfo(string|Stringable $logs)
{
    if (config('daemon.verbose')) {
        $log = new Logger('movim');
        $log->pushHandler(new SyslogHandler('movim'));

        $stream = new StreamHandler(config('paths.log') . '/info.log');
        $stream->setFormatter(new LineFormatter(null, null, true));
        $log->pushHandler($stream);

        $log->info($logs);
    }
}

/**
 * Log a string, only used for debug purposes
 */
function logDebug($logs)
{
    $log = new Logger('movim');
    $log->pushHandler(new StreamHandler(config('paths.log') . '/debug.log'));
    if (is_array($logs)) {
        $log->debug('', $logs);
    } else {
        $log->debug($logs);
    }
}

/**
 * Resolve the linker
 */
function linker(string $sid): ?Linker
{
    global $linkersManager;
    if ($linkersManager == null) {
        return null;
    }

    return $linkersManager->linker($sid);
}

/**
 * Return a configuration variable
 */
function config(string $key, $default = null)
{
    $path = explode('.', $key);
    $config = require CONFIG_PATH . $path[0] . '.php';

    if (! isset($path[1])) {
        return $config;
    }

    if (array_key_exists($path[1], $config) && ! empty($config[$path[1]])) {
        $casted = null;

        switch ($config[$path[1]]) {
            case 'true':
                $casted = true;
                break;

            case 'false':
                $casted = false;
                break;

            default:
                $casted = $config[$path[1]];
                break;
        }

        return $casted;
    }

    return $default;
}

/**
 * Return a SSRF safe connector, that blocks local IPs
 */
function SSRFSafeConnector(array|bool $tlsContext = true, ?array $domainsWhitelist = []): Connector
{
    $config = Config::loadSystemConfigBlocking();
    $resolver = $config->nameservers ? reset($config->nameservers) : '8.8.8.8';
    $safeTcp = new SSRFSafeConnector(new TcpConnector, $domainsWhitelist);

    return new Connector([
        'tcp' => $safeTcp,
        'dns' => $resolver,
        'tls' => $tlsContext,
    ]);
}

/**
 * Check if Opcache is enabled
 */
function isOpcacheEnabled(): bool
{
    return is_array(opcache_get_status());
}

/**
 * List compilable Opcache files
 */
function listOpcacheCompilableFiles(): array
{
    $files = [];

    foreach (['vendor', 'app', 'src'] as $dir) {
        $directory = new RecursiveDirectoryIterator(DOCUMENT_ROOT . '/' . $dir);
        $iterator = new RecursiveIteratorIterator($directory);
        $regex = new RegexIterator($iterator, '/^.+\.php$/i', RecursiveRegexIterator::GET_MATCH);

        foreach ($regex as $key => $file) {
            array_push($files, $file[0]);
        }
    }

    return $files;
}

/**
 * Compile main files in Opcache
 */
function compileOpcache()
{
    error_reporting(0);
    foreach (listOpcacheCompilableFiles() as $file) {
        if (opcache_is_script_cached($file)) {
            yield @opcache_invalidate($file, true);
        } else {
            yield @opcache_compile_file($file);
        }
    }
    error_reporting(1);
}

/**
 * Return the list of client types
 */
function getClientTypes()
{
    return [
        'bot' => __('client.bot'),
        'console' => __('client.console'),
        'pc' => __('client.desktop'),
        'phone' => __('client.phone'),
        'gateway' => __('client.gateway'),
        'handheld' => __('client.phone'),
        'web' => __('client.web'),
        'registered' => __('client.registered'),
        'im' => __('client.im'),
    ];
}

/**
 * Resolve infos from a Posts collection
 */
function resolveInfos($postCollection)
{
    $serverNodes = $postCollection->map(function ($item) {
        return ['server' => $item->server, 'node' => $item->node];
    })->unique(fn ($item) => $item['server'] . $item['node']);

    if ($serverNodes->isNotEmpty()) {
        $first = $serverNodes->first();
        $infos = Info::where([
            'server' => $first['server'],
            'node' => $first['node'],
        ]);

        $serverNodes->skip(1)->each(function ($serverNode) use ($infos) {
            $infos->orWhere([
                'server' => $serverNode['server'],
                'node' => $serverNode['node'],
            ]);
        });

        $infos = $infos->get()->keyBy(fn ($item) => $item['server'] . $item['node']);

        $postCollection->map(function ($item) use ($infos) {
            $item->info = $infos->get($item->server . $item->node);

            return $item;
        });

        return $postCollection;
    }
}

/**
 * Get required PHP extensions
 */
function requiredExtensions(): array
{
    $extensions = [
        'dom',
        'imagick',
        'intl',
        'mbstring',
        'openssl',
        'pdo',
        'simplexml',
        'xml',
    ];

    // These are included in PHP on most platforms,
    // but FreeBSD provides them as extensions still
    if (php_uname('s') == 'FreeBSD') {
        array_push($extensions, 'filter');
        array_push($extensions, 'zlib');
        array_push($extensions, 'zip');
    }
    // ext-json is included in PHP since 8.0
    if (version_compare(PHP_VERSION, '8.0.0') < 0) {
        array_push($extensions, 'json');
    }

    if (config('database.driver') == 'mysql') {
        array_push($extensions, 'mysqlnd');
        array_push($extensions, 'mysqli');
        array_push($extensions, 'pdo_mysql');
    } else {
        array_push($extensions, 'pdo_pgsql');
    }

    // Optional extension
    if (extension_loaded('bcmath')) {
        array_push($extensions, 'bcmath');
    }

    return $extensions;
}

/**
 *  Form to array
 */
function formToArray(stdClass $form): array
{
    $values = [];

    foreach ($form as $key => $value) {
        if ($key != 'isDirty') {
            $values[$key] = $value->value;
        }
    }

    return $values;
}

/**
 * Return the picture or fallback to the placeholder
 */
function getPicture(?string $key, string $placeholder, ImageSize $size = ImageSize::M): string
{
    [$width, $height] = match ($size) {
        ImageSize::XXL => [1280, 300],
        ImageSize::XL => [512, false],
        ImageSize::L => [210, false],
        ImageSize::M => [120, false],
        ImageSize::S => [50, false],
        ImageSize::B => [1280, 640],
        ImageSize::O => [false, false],
    };

    return (! empty($key) && $url = Image::getOrCreate($key, $width, $height))
        ? $url
        : avatarPlaceholder($placeholder);
}

/**
 * Return a XEP to namespace association
 */
function getXepNamespace()
{
    return [
        '0004' => ['name' => 'Data Forms',             'category' => 'client',     'ns' => 'jabber:x:data'],
        '0012' => ['name' => 'Last Activity',          'category' => 'chat',       'ns' => 'jabber:iq:last'],
        '0030' => ['name' => 'Service Discovery',      'category' => 'client',     'ns' => 'http://jabber.org/protocol/disco#info'],
        '0045' => ['name' => 'Multi-User Chat',        'category' => 'chat',       'ns' => 'http://jabber.org/protocol/muc'],
        '0050' => ['name' => 'Ad-Hoc Commands',        'category' => 'client',     'ns' => 'http://jabber.org/protocol/commands'],
        '0054' => ['name' => 'vcard-temp',             'category' => 'client',     'ns' => 'vcard-temp'],
        '0071' => ['name' => 'XHTML-IM',               'category' => 'chat',       'ns' => 'http://jabber.org/protocol/xhtml-im'],
        '0080' => ['name' => 'User Location',          'category' => 'profile',    'ns' => 'http://jabber.org/protocol/geoloc'],
        '0084' => ['name' => 'User Avatar',            'category' => 'profile',    'ns' => 'urn:xmpp:avatar:data'],
        '0085' => ['name' => 'Chat State Notifications', 'category' => 'chat',     'ns' => 'http://jabber.org/protocol/chatstates'],
        '0092' => ['name' => 'Software Version',       'category' => 'client',     'ns' => 'jabber:iq:version'],
        '0107' => ['name' => 'User Mood',              'category' => 'profile',    'ns' => 'http://jabber.org/protocol/mood'],
        '0108' => ['name' => 'User Activity',          'category' => 'profile',    'ns' => 'http://jabber.org/protocol/activity'],
        '0115' => ['name' => 'Entity Capabilities',    'category' => 'client',     'ns' => 'http://jabber.org/protocol/caps'],
        '0118' => ['name' => 'User Tune',              'category' => 'profile',    'ns' => 'http://jabber.org/protocol/tune'],
        '0124' => ['name' => 'Bidirectional-streams Over Synchronous HTTP (BOSH]', 'category' => 'client',    'ns' => 'http://jabber.org/protocol/httpbind'],
        '0152' => ['name' => 'Reachability Addresses', 'category' => 'client',     'ns' => 'urn:xmpp:reach:0'],
        '0166' => ['name' => 'Jingle',                 'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:1'],
        '0167' => ['name' => 'Jingle RTP Sessions',    'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:apps:rtp:1'],
        '0172' => ['name' => 'User Nickname',          'category' => 'profile',    'ns' => 'http://jabber.org/protocol/nick'],
        '0176' => ['name' => 'Jingle ICE-UDP Transport Method', 'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:transports:ice-udp:1'],
        '0177' => ['name' => 'Jingle Raw UDP Transport Method', 'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:transports:raw-udp:1'],
        '0184' => ['name' => 'Message Delivery Receipts', 'category' => 'chat',    'ns' => 'urn:xmpp:receipts'],
        '0186' => ['name' => 'Invisible Command',      'category' => 'chat',       'ns' => 'urn:xmpp:invisible:0'],
        '0199' => ['name' => 'XMPP Ping',              'category' => 'client',     'ns' => 'urn:xmpp:ping'],
        '0202' => ['name' => 'Entity Time',            'category' => 'client',     'ns' => 'urn:xmpp:time'],
        '0224' => ['name' => 'Attention',              'category' => 'chat',       'ns' => 'urn:xmpp:attention:0'],
        '0231' => ['name' => 'Bits of Binary',         'category' => 'chat',       'ns' => 'urn:xmpp:bob'],
        '0234' => ['name' => 'Jingle File Transfer',   'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:apps:file-transfer:4'],
        '0249' => ['name' => 'Direct MUC Invitations', 'category' => 'chat',       'ns' => 'jabber:x:conference'],
        '0277' => ['name' => 'Microblogging over XMPP', 'category' => 'social',    'ns' => 'urn:xmpp:microblog:0'],
        '0280' => ['name' => 'Message Carbons',        'category' => 'chat',       'ns' => 'urn:xmpp:carbons:2'],
        '0292' => ['name' => 'vCard4 Over XMPP',       'category' => 'profile',    'ns' => 'urn:xmpp:vcard4'],
        '0301' => ['name' => 'In-Band Real Time Text', 'category' => 'chat',       'ns' => 'urn:xmpp:rtt:0'],
        '0308' => ['name' => 'Last Message Correction', 'category' => 'chat',      'ns' => 'urn:xmpp:message-correct:0'],
        '0320' => ['name' => 'Use of DTLS-SRTP in Jingle Sessions', 'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:apps:dtls:0'],
        '0327' => ['name' => 'Rayo', 'category' => 'rayo',       'ns' => 'urn:xmpp:rayo:0'],
        '0330' => ['name' => 'Pubsub Subscription',    'category' => 'social',     'ns' => Subscription::PUBLIC_NODE],
        '0332' => ['name' => 'HTTP over XMPP transport', 'category' => 'client',   'ns' => 'urn:xmpp:http'],
        '0333' => ['name' => 'Chat Markers', 'category' => 'chat', 'ns' => 'urn:xmpp:chat-markers:0'],
        '0337' => ['name' => 'Event Logging over XMPP', 'category' => 'client',    'ns' => 'urn:xmpp:eventlog'],
        '0338' => ['name' => 'Jingle Grouping Framework', 'category' => 'jingle',  'ns' => 'urn:ietf:rfc:5888'],
        '0339' => ['name' => 'Source-Specific Media Attributes in Jingle', 'category' => 'jingle',     'ns' => 'urn:ietf:rfc:5576'],
        '0340' => ['name' => 'COnferences with LIghtweight BRIdging (COLIBRI]', 'category' => 'jingle',     'ns' => 'http://jitsi.org/protocol/colibri'],
        '0341' => ['name' => 'Rayo CPA', 'category' => 'rayo',       'ns' => 'urn:xmpp:rayo:cpa:0'],
        '0342' => ['name' => 'Rayo Fax', 'category' => 'rayo',       'ns' => 'urn:xmpp:rayo:fax:1'],
        '0348' => ['name' => 'Signing Forms', 'category' => 'client',     'ns' => 'urn:xmpp:xdata:signature:oauth1'],
        '0390' => ['name' => 'Entity Capabilities 2.0', 'category' => 'client',     'ns' => 'urn:xmpp:caps:optimize'],
        '0391' => ['name' => 'Jingle Encrypted Transports', 'category' => 'jingle',     'ns' => 'urn:xmpp:jingle:jet:0'],
    ];
}

/**
 * Return a list of all the country
 */
function getCountries()
{
    return [
        'AF' => 'Afghanistan',
        'AX' => 'Aland Islands',
        'AL' => 'Albania',
        'DZ' => 'Algeria',
        'AS' => 'American Samoa',
        'AD' => 'Andorra',
        'AO' => 'Angola',
        'AI' => 'Anguilla',
        'AQ' => 'Antarctica',
        'AG' => 'Antigua and Barbuda',
        'AR' => 'Argentina',
        'AM' => 'Armenia',
        'AW' => 'Aruba',
        'AU' => 'Australia',
        'AT' => 'Austria',
        'AZ' => 'Azerbaijan',
        'BS' => 'Bahamas The',
        'BH' => 'Bahrain',
        'BD' => 'Bangladesh',
        'BB' => 'Barbados',
        'BY' => 'Belarus',
        'BE' => 'Belgium',
        'BZ' => 'Belize',
        'BJ' => 'Benin',
        'BM' => 'Bermuda',
        'BT' => 'Bhutan',
        'BO' => 'Bolivia',
        'BA' => 'Bosnia and Herzegovina',
        'BW' => 'Botswana',
        'BV' => 'Bouvet Island (Bouvetoya)',
        'BR' => 'Brazil',
        'IO' => 'British Indian Ocean Territory (Chagos Archipelago)',
        'VG' => 'British Virgin Islands',
        'BN' => 'Brunei Darussalam',
        'BG' => 'Bulgaria',
        'BF' => 'Burkina Faso',
        'BI' => 'Burundi',
        'KH' => 'Cambodia',
        'CM' => 'Cameroon',
        'CA' => 'Canada',
        'CV' => 'Cape Verde',
        'KY' => 'Cayman Islands',
        'CF' => 'Central African Republic',
        'TD' => 'Chad',
        'CL' => 'Chile',
        'CN' => 'China',
        'CX' => 'Christmas Island',
        'CC' => 'Cocos (Keeling) Islands',
        'CO' => 'Colombia',
        'KM' => 'Comoros The',
        'CD' => 'Congo',
        'CG' => 'Congo The',
        'CK' => 'Cook Islands',
        'CR' => 'Costa Rica',
        'CI' => 'Cote d\'Ivoire',
        'HR' => 'Croatia',
        'CU' => 'Cuba',
        'CY' => 'Cyprus',
        'CZ' => 'Czech Republic',
        'DK' => 'Denmark',
        'DJ' => 'Djibouti',
        'DM' => 'Dominica',
        'DO' => 'Dominican Republic',
        'EC' => 'Ecuador',
        'EG' => 'Egypt',
        'SV' => 'El Salvador',
        'GQ' => 'Equatorial Guinea',
        'ER' => 'Eritrea',
        'EE' => 'Estonia',
        'ET' => 'Ethiopia',
        'FO' => 'Faroe Islands',
        'FK' => 'Falkland Islands (Malvinas)',
        'FJ' => 'Fiji The Fiji Islands',
        'FI' => 'Finland',
        'FR' => 'France, French Republic',
        'GF' => 'French Guiana',
        'PF' => 'French Polynesia',
        'TF' => 'French Southern Territories',
        'GA' => 'Gabon',
        'GM' => 'Gambia The',
        'GE' => 'Georgia',
        'DE' => 'Germany',
        'GH' => 'Ghana',
        'GI' => 'Gibraltar',
        'GR' => 'Greece',
        'GL' => 'Greenland',
        'GD' => 'Grenada',
        'GP' => 'Guadeloupe',
        'GU' => 'Guam',
        'GT' => 'Guatemala',
        'GG' => 'Guernsey',
        'GN' => 'Guinea',
        'GW' => 'Guinea-Bissau',
        'GY' => 'Guyana',
        'HT' => 'Haiti',
        'HM' => 'Heard Island and McDonald Islands',
        'VA' => 'Holy See (Vatican City State)',
        'HN' => 'Honduras',
        'HK' => 'Hong Kong',
        'HU' => 'Hungary',
        'IS' => 'Iceland',
        'IN' => 'India',
        'ID' => 'Indonesia',
        'IR' => 'Iran',
        'IQ' => 'Iraq',
        'IE' => 'Ireland',
        'IM' => 'Isle of Man',
        'IL' => 'Israel',
        'IT' => 'Italy',
        'JM' => 'Jamaica',
        'JP' => 'Japan',
        'JE' => 'Jersey',
        'JO' => 'Jordan',
        'KZ' => 'Kazakhstan',
        'KE' => 'Kenya',
        'KI' => 'Kiribati',
        'KP' => 'Korea',
        'KR' => 'Korea',
        'KW' => 'Kuwait',
        'KG' => 'Kyrgyz Republic',
        'LA' => 'Lao',
        'LV' => 'Latvia',
        'LB' => 'Lebanon',
        'LS' => 'Lesotho',
        'LR' => 'Liberia',
        'LY' => 'Libyan Arab Jamahiriya',
        'LI' => 'Liechtenstein',
        'LT' => 'Lithuania',
        'LU' => 'Luxembourg',
        'MO' => 'Macao',
        'MK' => 'Macedonia',
        'MG' => 'Madagascar',
        'MW' => 'Malawi',
        'MY' => 'Malaysia',
        'MV' => 'Maldives',
        'ML' => 'Mali',
        'MT' => 'Malta',
        'MH' => 'Marshall Islands',
        'MQ' => 'Martinique',
        'MR' => 'Mauritania',
        'MU' => 'Mauritius',
        'YT' => 'Mayotte',
        'MX' => 'Mexico',
        'FM' => 'Micronesia',
        'MD' => 'Moldova',
        'MC' => 'Monaco',
        'MN' => 'Mongolia',
        'ME' => 'Montenegro',
        'MS' => 'Montserrat',
        'MA' => 'Morocco',
        'MZ' => 'Mozambique',
        'MM' => 'Myanmar',
        'NA' => 'Namibia',
        'NR' => 'Nauru',
        'NP' => 'Nepal',
        'AN' => 'Netherlands Antilles',
        'NL' => 'Netherlands The',
        'NC' => 'New Caledonia',
        'NZ' => 'New Zealand',
        'NI' => 'Nicaragua',
        'NE' => 'Niger',
        'NG' => 'Nigeria',
        'NU' => 'Niue',
        'NF' => 'Norfolk Island',
        'MP' => 'Northern Mariana Islands',
        'NO' => 'Norway',
        'OM' => 'Oman',
        'PK' => 'Pakistan',
        'PW' => 'Palau',
        'PS' => 'Palestinian Territory',
        'PA' => 'Panama',
        'PG' => 'Papua New Guinea',
        'PY' => 'Paraguay',
        'PE' => 'Peru',
        'PH' => 'Philippines',
        'PN' => 'Pitcairn Islands',
        'PL' => 'Poland',
        'PT' => 'Portugal, Portuguese Republic',
        'PR' => 'Puerto Rico',
        'QA' => 'Qatar',
        'RE' => 'Reunion',
        'RO' => 'Romania',
        'RU' => 'Russian Federation',
        'RW' => 'Rwanda',
        'BL' => 'Saint Barthelemy',
        'SH' => 'Saint Helena',
        'KN' => 'Saint Kitts and Nevis',
        'LC' => 'Saint Lucia',
        'MF' => 'Saint Martin',
        'PM' => 'Saint Pierre and Miquelon',
        'VC' => 'Saint Vincent and The Grenadines',
        'WS' => 'Samoa',
        'SM' => 'San Marino',
        'ST' => 'Sao Tome and Principe',
        'SA' => 'Saudi Arabia',
        'SN' => 'Senegal',
        'RS' => 'Serbia',
        'SC' => 'Seychelles',
        'SL' => 'Sierra Leone',
        'SG' => 'Singapore',
        'SK' => 'Slovakia (Slovak Republic)',
        'SI' => 'Slovenia',
        'SB' => 'Solomon Islands',
        'SO' => 'Somalia, Somali Republic',
        'ZA' => 'South Africa',
        'GS' => 'South Georgia and The South Sandwich Islands',
        'ES' => 'Spain',
        'LK' => 'Sri Lanka',
        'SD' => 'Sudan',
        'SR' => 'Suriname',
        'SJ' => 'Svalbard & Jan Mayen Islands',
        'SZ' => 'Swaziland',
        'SE' => 'Sweden',
        'CH' => 'Switzerland, Swiss Confederation',
        'SY' => 'Syrian Arab Republic',
        'TW' => 'Taiwan',
        'TJ' => 'Tajikistan',
        'TZ' => 'Tanzania',
        'TH' => 'Thailand',
        'TL' => 'Timor-Leste',
        'TG' => 'Togo',
        'TK' => 'Tokelau',
        'TO' => 'Tonga',
        'TT' => 'Trinidad and Tobago',
        'TN' => 'Tunisia',
        'TR' => 'Turkey',
        'TM' => 'Turkmenistan',
        'TC' => 'Turks and Caicos Islands',
        'TV' => 'Tuvalu',
        'UG' => 'Uganda',
        'UA' => 'Ukraine',
        'AE' => 'United Arab Emirates',
        'GB' => 'United Kingdom',
        'US' => 'United States of America',
        'UM' => 'United States Minor Outlying Islands',
        'VI' => 'United States Virgin Islands',
        'UY' => 'Uruguay, Eastern Republic of',
        'UZ' => 'Uzbekistan',
        'VU' => 'Vanuatu',
        'VE' => 'Venezuela',
        'VN' => 'Vietnam',
        'WF' => 'Wallis and Futuna',
        'EH' => 'Western Sahara',
        'YE' => 'Yemen',
        'ZM' => 'Zambia',
        'ZW' => 'Zimbabwe',
    ];
}

function getImgurThumbnail(string $uri)
{
    $matches = [];
    preg_match('/https?:\/\/i.imgur.com\/([a-zA-Z0-9]{7})(.*)/', $uri, $matches);

    if (! empty($matches)) {
        return 'https://i.imgur.com/' . $matches[1] . 'g' . $matches[2];
    }
}

function getPresences()
{
    return [
        1 => __('presence.online'),
        2 => __('presence.away'),
        3 => __('presence.dnd'),
        4 => __('presence.xa'),
        5 => __('presence.offline'),
        6 => __('presence.error'),
    ];
}

function getPresencesTxt()
{
    return [
        1 => 'online',
        2 => 'away',
        3 => 'dnd',
        4 => 'xa',
        5 => 'offline',
        6 => 'server_error',
    ];
}

function getPresenceAffiliations()
{
    return [
        'owner' => __('room.affiliation_owners'),
        'admin' => __('room.affiliation_admins'),
        'member' => __('chatrooms.members'),
    ];
}

function getAffiliations()
{
    return [
        'owner' => __('affiliation.owner'),
        'admin' => __('affiliation.admin'),
        'publisher' => __('affiliation.publisher'),
        'publisher-only' => __('affiliation.publish-only'),
        'member' => __('affiliation.member'),
        'outcast' => __('affiliation.outcast'),
    ];
}

/**
 * Map the XMPP form vars to Material Symbols
 */
function varToIcons(string $var)
{
    $icons = [
        // Pubsub
        'pubsub#deliver_payloads' => 'add_box',
        'pubsub#deliver_notifications' => 'notifications',
        'pubsub#notify_config' => 'notifications',
        'pubsub#notify_delete' => 'delete',
        'pubsub#notify_retract' => 'delete_sweep',
        'pubsub#persist_items' => 'save',
        'pubsub#presence_based_delivery' => 'notifications_active',
        'pubsub#purge_offline' => 'delete_forever',
        'pubsub#subscribe' => 'how_to_reg',
        'pubsub#type' => 'space_dashboard',

        // Muc
        'muc#roomconfig_persistentroom' => 'save',
        'muc#roomconfig_publicroom' => 'wifi_tethering',
        'muc#roomconfig_passwordprotectedroom' => 'lock',
        'muc#roomconfig_membersonly' => 'playlist_add_check',
        'muc#roomconfig_moderatedroom' => 'stars',
        'muc#roomconfig_changesubject' => 'title',
        'muc#roomconfig_allowinvites' => 'mail',
        'allow_private_messages' => 'message',
        'allow_query_users' => 'portrait',
        'allow_visitor_nickchange' => '3p',
        'allow_visitor_status' => 'description',
        'allow_voice_requests' => 'voice_selection',
        'allow_subscription' => 'how_to_reg',
        'enable_hats' => 'badge',
        'mam' => 'archive',
        'members_by_default' => 'remember_me',
        'public_list' => 'public',
    ];

    if (array_key_exists($var, $icons)) {
        return $icons[$var];
    }

    return 'tune';
}

/**
 * Generate a standard UUID
 */
function generateUUID($string = false)
{
    $data = ($string != false) ? $string : openssl_random_pseudo_bytes(16);

    $data[6] = chr(ord($data[6]) & 0x0F | 0x40); // set version to 0010
    $data[8] = chr(ord($data[8]) & 0x3F | 0x80); // set bits 6-7 to 10

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * @desc Generate a simple random key
 *
 * @params The size of the key
 */
function generateKey(?int $size = 16, bool $withCapitals = true): string
{
    $hashChars = 'abcdefghijklmnopqrstuvwxyz';
    if ($withCapitals) {
        $hashChars .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    }

    $hash = '';

    for ($i = 0; $i < $size; $i++) {
        $hash .= $hashChars[random_int(0, strlen($hashChars) - 1)];
    }

    return $hash;
}

define('DEFAULT_HTTP_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64; rv:154.0) Gecko/20100101 Firefox/154.00');

/**
 * @desc Request a url async
 */
function requestAsyncURL(string $url, int $timeout = 10, array $headers = []): PromiseInterface
{
    $browser = new Browser;

    return $browser->withTimeout($timeout)->get($url, $headers);
}

/**
 * @desc Request the Resolver Worker
 */
function requestResolverWorker(string $url, int $timeout = 30): PromiseInterface
{
    $connector = new FixedUriConnector(
        'unix://' . RESOLVER_SOCKET,
        new UnixConnector
    );

    $browser = new Browser($connector);
    $data['url'] = $url;

    return $browser
        ->withTimeout($timeout)
        ->post($url, [], json_encode($data))
        ->then(function (Response $response) {
            return json_decode($response->getBody());
        });
}

/**
 * @desc Handle an Avatar to the AvatarHandler
 */
function requestAvatarUrl(
    string $jid,
    string $url,
    ?string $node = null,
    ?bool $banner = false
): PromiseInterface {
    $connector = new FixedUriConnector(
        'unix://' . AVATAR_HANDLER_SOCKET,
        new UnixConnector
    );

    $browser = new Browser($connector);
    $data = [
        'url' => $url,
        'jid' => $jid,
        'node' => $node,
        'banner' => $banner,
    ];

    return $browser
        ->withTimeout(10)
        ->post('http://avatarhandler/url', [], json_encode($data));
}

function requestAvatarBase64(
    string $jid,
    string $base64,
    string $type
): PromiseInterface {
    $connector = new FixedUriConnector(
        'unix://' . AVATAR_HANDLER_SOCKET,
        new UnixConnector
    );

    $browser = new Browser($connector);
    $token = bin2hex(random_bytes(16));
    $data = [
        'jid' => $jid,
        'type' => $type,
        'token' => $token,
    ];

    $path = AvatarHandler::getAvatarCachePath($token);
    file_put_contents($path, base64_decode($base64));

    return $browser
        ->withTimeout(10)
        ->post('http://avatarhandler/base64', [], json_encode($data))
        ->always(fn () => @unlink($path));
}

/**
 * @desc Send a Push through the Pusher worker
 */
function requestPusher(
    string $userId,
    array $linkerPushEndpoints,
    string $tag,
    string $title,
    string $body,
    ?string $picture = null,
    ?array $actions = [],
    ?array $data = [],
): PromiseInterface {
    $connector = new FixedUriConnector(
        'unix://' . PUSHER_SOCKET,
        new UnixConnector
    );

    $browser = new Browser($connector);

    return $browser->post('http://pusher', [], json_encode([
        'user_id' => $userId,
        'tag' => $tag,
        'title' => $title,
        'body' => $body,
        'picture' => $picture,
        'actions' => $actions,
        'data' => $data,
        'linker_push_endpoints' => $linkerPushEndpoints,
    ]));
}

/*
 * @desc Request a simple url
 */
function requestURL(string $url, int $timeout = 10, array $headers = []): PromiseInterface
{
    $connector = null;

    // Disable SSL if the host requested is the local one
    if (parse_url(config('daemon.url'), PHP_URL_HOST) == parse_url($url, PHP_URL_HOST)) {
        $connector = new Connector([
            'tls' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);
    }

    $browser = (new Browser($connector))
        ->withTimeout($timeout)
        ->withHeader('User-Agent', DEFAULT_HTTP_USER_AGENT)
        ->withFollowRedirects(true);

    return $browser->get($url, $headers);
}

/**
 * Request the internal API
 */
function requestAPI(
    string $action,
    int $timeout = 2,
    ?array $post = null,
    ?bool $await = true,
    ?string $socket = API_SOCKET
): string|false {
    if (! file_exists($socket)) {
        return false;
    }

    $browser = (new Browser(
        new FixedUriConnector(
            $socket,
            new UnixConnector
        )
    ))->withTimeout($timeout)
        ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
        ->withHeader('Host', $action);

    $url = 'http:/' . $action;

    try {
        $query = $post
            ? $browser->post($url, body: http_build_query($post))
            : $browser->get($url);

        if ($await) {
            $response = await($query);

            return (string) $response->getBody();
        }

        return false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Get the motification time of the API socket file
 */
function socketAPITime(): int
{
    if (! file_exists(API_SOCKET)) {
        return 0;
    }

    return filemtime(API_SOCKET);
}

/**
 * @desc Return the url of an avatar placeholder
 */
function avatarPlaceholder(string $id): string
{
    return Route::urlize('picture', get: ['type' => 'avatar', 'id' => $id]);
}

/*
 * @desc Protect a picture URL by using the internal Proxy
 */
function protectPicture(string $url)
{
    $emptyPicture = Route::urlize('picture');
    $emptyPicture = preg_replace('(^//)', 'https://', $emptyPicture);

    // The picture is already protected
    if (substr($url, 0, strlen($emptyPicture)) === $emptyPicture) {
        return $url;
    }

    return Route::urlize('picture', get: ['type' => 'picture', 'url' => $url]);
}

/*
 * @desc Translate something
 */
function __()
{
    $locale = Locale::start();

    $args = func_get_args();
    $string = array_shift($args);

    global $translations;
    global $language;

    return $locale->translate($language, $translations, $string, $args);
}

/*
 * @desc Get the browser name from a user agent
 */
function getBrowser(string $userAgent): ?string
{
    $t = strtolower($userAgent);
    $t = ' ' . $t;

    if (strpos($t, 'opera')) {
        return 'Opera';
    } elseif (strpos($t, 'edge')) {
        return 'Edge';
    } elseif (strpos($t, 'chrome')) {
        return 'Chrome';
    } elseif (strpos($t, 'safari')) {
        return 'Safari';
    } elseif (strpos($t, 'firefox')) {
        return 'Firefox';
    }

    return null;
}

/*
 * @desc Get the platform from the user agent
 */
function getPlatform(string $userAgent): ?string
{
    $oses = [
        '/windows nt 10/i' => 'Windows 10',
        '/windows nt 6.3/i' => 'Windows 8.1',
        '/windows nt 6.2/i' => 'Windows 8',
        '/windows nt 6.1/i' => 'Windows 7',
        '/windows nt 6.0/i' => 'Windows Vista',
        '/macintosh|mac os x/i' => 'Mac OS X',
        '/mac_powerpc/i' => 'Mac OS 9',
        '/linux/i' => 'Linux',
        '/ubuntu/i' => 'Ubuntu',
        '/iphone/i' => 'iPhone',
        '/ipod/i' => 'iPod',
        '/ipad/i' => 'iPad',
        '/android/i' => 'Android',
        '/blackberry/i' => 'BlackBerry',
        '/webos/i' => 'Mobile',
    ];

    foreach ($oses as $regex => $value) {
        if (preg_match($regex, $userAgent)) {
            return $value;
        }
    }

    return null;
}

/**
 * @desc Get PHP hash to IANA hashes conversion
 * https://www.iana.org/assignments/hash-function-text-names/hash-function-text-names.xhtml
 * https://www.php.net/manual/en/function.hash-algos.php
 */
function phpToIANAHash(): array
{
    return [
        'md2' => 'md2',
        'md5' => 'md5',
        'sha1' => 'sha1',
        'sha224' => 'sha-224',
        'sha256' => 'sha-256',
        'sha384' => 'sha-384',
        'sha512' => 'sha-512',
    ];
}

function IANAHashToPhp(): array
{
    return [
        'md2' => 'md2',
        'md5' => 'md5',
        'sha1' => 'sha1', // https://xmpp.org/extensions/xep-0231.html#algo
        'sha-224' => 'sha224',
        'sha256' => 'sha256', // retro-compatibility
        'sha-256' => 'sha256',
        'sha-384' => 'sha384',
        'sha-512' => 'sha512',
    ];
}

/**
 * @desc Get OMEMO fingerprint from base64
 */
function base64ToFingerPrint(string $base64): string
{
    $buffer = base64_decode($base64);
    $hex = unpack('H*', $buffer);

    return implode(' ', str_split(substr($hex[1], 2), 8));
}

/**
 * @desc Return a Material Symbols icon name for a given mimetype
 */
function mimeToIcon(string $type): string
{
    return match (true) {
        $type === 'application/pdf' => 'picture_as_pdf',
        (bool) preg_match('/^application\/(zip|x-zip|x-tar|x-rar|x-7z|gzip|x-bzip)/', $type) => 'folder_zip',
        (bool) preg_match('/^application\/(msword|vnd\.oasis\.opendocument\.text|vnd\.openxmlformats-officedocument\.wordprocessingml)/', $type) => 'description',
        (bool) preg_match('/^application\/(vnd\.ms-excel|vnd\.oasis\.opendocument\.spreadsheet|vnd\.openxmlformats-officedocument\.spreadsheetml)/', $type) => 'table_chart',
        (bool) preg_match('/^application\/(vnd\.ms-powerpoint|vnd\.oasis\.opendocument\.presentation|vnd\.openxmlformats-officedocument\.presentationml)/', $type) => 'slideshow',
        (bool) preg_match('/^text\/(html|xml|css|javascript)/', $type),
        (bool) preg_match('/^application\/(json|xml|javascript)/', $type) => 'code',
        (bool) preg_match('/^text\//', $type) => 'article',
        typeIsAudio($type) => 'audio_file',
        typeIsVideo($type) => 'video_file',
        typeIsPicture($type) => 'image',
        default => 'insert_drive_file',
    };
}

/**
 * @desc Return a short uppercase label from a mimetype (such as 'application/pdf' -> 'PDF')
 */
function mimeToLabel(string $type): string
{
    $subtype = explode('/', $type)[1] ?? '';

    return strtoupper(match (true) {
        $type === 'application/pdf' => 'pdf',
        str_starts_with($subtype, 'vnd.openxmlformats-officedocument.wordprocessingml') => 'docx',
        str_starts_with($subtype, 'vnd.openxmlformats-officedocument.spreadsheetml') => 'xlsx',
        str_starts_with($subtype, 'vnd.openxmlformats-officedocument.presentationml') => 'pptx',
        str_starts_with($subtype, 'vnd.oasis.opendocument.text') => 'odt',
        str_starts_with($subtype, 'vnd.oasis.opendocument.spreadsheet') => 'ods',
        str_starts_with($subtype, 'vnd.oasis.opendocument.presentation') => 'odp',
        str_starts_with($subtype, 'vnd.ms-excel') => 'xls',
        str_starts_with($subtype, 'vnd.ms-powerpoint') => 'ppt',
        $subtype === 'x-tar' => 'tar',
        $subtype === 'x-7z-compressed' => '7z',
        $subtype === 'x-bzip2' => 'bz2',
        $subtype === 'x-rar' => 'rar',
        $subtype === 'x-zip' => 'zip',
        $subtype === 'msword' => 'doc',
        default => $subtype,
    });
}

/**
 * @desc Emoji to what a VRM avatar should show.
 *
 * Returns, or null for an unknown emoji:
 *   [
 *     'label' => 'stressed',
 *     'mix'   => ['sad' => 0.5, 'blink' => 0.7],  // face expressions: happy angry sad relaxed surprised blink blinkLeft blinkRight
 *     'mouth' => [],                              // mouth shapes: aa ih ou ee oh
 *     'eyes'  => [0, -1],                         // where the eyes look: [x, y] from -1 to 1 (right, up), null follows the pointer
 *     'head'  => [0, -0.5],                       // where the head turns: [yaw, pitch] from -1 to 1 (right, up), null follows the pointer
 *     'hold'  => 0,                               // ms before going back to neutral, 0 keeps it until the next one
 *   ]
 * Entries below only list the keys they need; the others get the defaults shown above.
 * Keys have no variation selector (U+FE0F); the function removes it, and skin tones, from its input.
 */
function emojiToVRM(string $emoji): ?array
{
    static $emojis = [
        // Happy, playful
        '😀' => ['label' => 'happy', 'mix' => ['happy' => 0.8], 'mouth' => ['aa' => 0.3]],
        '😃' => ['label' => 'happy', 'mix' => ['happy' => 0.9], 'mouth' => ['aa' => 0.4]],
        '😄' => ['label' => 'happy', 'mix' => ['happy' => 1], 'mouth' => ['aa' => 0.4]],
        '😁' => ['label' => 'happy', 'mix' => ['happy' => 1], 'mouth' => ['ih' => 0.6]],
        '😊' => ['label' => 'happy', 'mix' => ['happy' => 0.6, 'blink' => 0.3]],
        '🙂' => ['label' => 'contented', 'mix' => ['happy' => 0.3, 'relaxed' => 0.3]],
        '😆' => ['label' => 'excited', 'mix' => ['happy' => 1, 'blink' => 0.6], 'mouth' => ['aa' => 0.6]],
        '🥳' => ['label' => 'excited', 'mix' => ['happy' => 1, 'surprised' => 0.2], 'mouth' => ['aa' => 0.5], 'head' => [0, 0.3]],
        '🎉' => ['label' => 'excited', 'mix' => ['happy' => 1], 'mouth' => ['aa' => 0.5], 'eyes' => [0, 0.5], 'head' => [0, 0.3]],
        '🙌' => ['label' => 'excited', 'mix' => ['happy' => 1, 'surprised' => 0.2], 'mouth' => ['aa' => 0.4], 'head' => [0, 0.3]],
        '😂' => ['label' => 'playful', 'mix' => ['happy' => 1, 'blink' => 0.5], 'mouth' => ['aa' => 0.9]],
        '🤣' => ['label' => 'playful', 'mix' => ['happy' => 1, 'blink' => 0.7], 'mouth' => ['aa' => 1], 'head' => [0, 0.4]],
        '😹' => ['label' => 'playful', 'mix' => ['happy' => 1, 'blink' => 0.5], 'mouth' => ['aa' => 0.8]],
        '😛' => ['label' => 'playful', 'mix' => ['happy' => 0.6], 'mouth' => ['oh' => 0.4]],
        '😜' => ['label' => 'playful', 'mix' => ['happy' => 0.6, 'blinkRight' => 1], 'mouth' => ['oh' => 0.4], 'head' => [0.2, 0], 'hold' => 1200],
        '😝' => ['label' => 'playful', 'mix' => ['happy' => 0.6, 'blink' => 0.8], 'mouth' => ['oh' => 0.4]],
        '🤪' => ['label' => 'crazy', 'mix' => ['happy' => 0.8, 'surprised' => 0.3], 'mouth' => ['oh' => 0.4], 'eyes' => [0.8, 0.5]],
        '🙃' => ['label' => 'sarcastic', 'mix' => ['happy' => 0.4, 'relaxed' => 0.3], 'head' => [0.3, 0]],
        '😏' => ['label' => 'sarcastic', 'mix' => ['happy' => 0.4, 'relaxed' => 0.4, 'blink' => 0.3], 'eyes' => [1, 0], 'head' => [0.4, 0]],
        '😎' => ['label' => 'confident', 'mix' => ['happy' => 0.4, 'relaxed' => 0.5, 'blink' => 0.2], 'head' => [0, 0.3]],
        '🍀' => ['label' => 'lucky', 'mix' => ['happy' => 0.8, 'surprised' => 0.2]],
        '🏆' => ['label' => 'proud', 'mix' => ['happy' => 0.7, 'relaxed' => 0.3, 'blink' => 0.2], 'head' => [0, 0.5]],
        '🏅' => ['label' => 'proud', 'mix' => ['happy' => 0.6, 'relaxed' => 0.3], 'head' => [0, 0.4]],
        '👍' => ['label' => 'satisfied', 'mix' => ['happy' => 0.6, 'relaxed' => 0.3]],
        '🦁' => ['label' => 'brave', 'mix' => ['happy' => 0.3, 'angry' => 0.3], 'head' => [0, 0.4]],
        '💪' => ['label' => 'strong', 'mix' => ['happy' => 0.4, 'angry' => 0.3], 'head' => [0, 0.3]],
        '🦸' => ['label' => 'invincible', 'mix' => ['happy' => 0.5, 'angry' => 0.2], 'head' => [0, 0.5]],

        // Love, affection, thanks
        '🥰' => ['label' => 'in_love', 'mix' => ['happy' => 0.8, 'relaxed' => 0.6, 'blink' => 0.4]],
        '😍' => ['label' => 'in_love', 'mix' => ['happy' => 0.8, 'relaxed' => 0.3, 'surprised' => 0.2]],
        '😻' => ['label' => 'in_love', 'mix' => ['happy' => 0.8, 'relaxed' => 0.3, 'surprised' => 0.2]],
        '❤' => ['label' => 'in_love', 'mix' => ['happy' => 0.8, 'relaxed' => 0.6]],
        '😘' => ['label' => 'amorous', 'mix' => ['happy' => 0.5, 'blinkRight' => 1], 'mouth' => ['ou' => 0.9], 'hold' => 1500],
        '😗' => ['label' => 'amorous', 'mix' => ['relaxed' => 0.3], 'mouth' => ['ou' => 0.9], 'hold' => 1500],
        '😚' => ['label' => 'amorous', 'mix' => ['happy' => 0.4, 'blink' => 1], 'mouth' => ['ou' => 0.9], 'hold' => 1500],
        '😉' => ['label' => 'flirtatious', 'mix' => ['happy' => 0.5, 'blinkRight' => 1], 'head' => [0.2, 0], 'hold' => 1200],
        '🤗' => ['label' => 'grateful', 'mix' => ['happy' => 0.8, 'relaxed' => 0.4]],
        '🥹' => ['label' => 'grateful', 'mix' => ['happy' => 0.4, 'sad' => 0.3, 'surprised' => 0.2], 'eyes' => [0, 0.5]],
        '🙏' => ['label' => 'thankful', 'mix' => ['happy' => 0.3, 'relaxed' => 0.6, 'blink' => 0.7], 'head' => [0, -0.5]],
        '🤩' => ['label' => 'impressed', 'mix' => ['happy' => 1, 'surprised' => 0.5], 'mouth' => ['oh' => 0.4]],
        '👏' => ['label' => 'impressed', 'mix' => ['happy' => 0.6, 'surprised' => 0.3]],
        '🤞' => ['label' => 'hopeful', 'mix' => ['happy' => 0.4, 'surprised' => 0.2], 'eyes' => [0, 0.6], 'head' => [0, 0.2]],
        '💚' => ['label' => 'jealous', 'mix' => ['angry' => 0.3, 'sad' => 0.3], 'eyes' => [1, 0]],

        // Calm, tired
        '😌' => ['label' => 'relieved', 'mix' => ['happy' => 0.2, 'relaxed' => 0.8, 'blink' => 0.8], 'head' => [0, 0.2]],
        '🧘' => ['label' => 'calm', 'mix' => ['relaxed' => 1, 'blink' => 0.9]],
        '🛀' => ['label' => 'relaxed', 'mix' => ['relaxed' => 1, 'blink' => 0.6]],
        '😴' => ['label' => 'sleepy', 'mix' => ['relaxed' => 0.6, 'blink' => 1], 'head' => [0, -0.8]],
        '😪' => ['label' => 'sleepy', 'mix' => ['sad' => 0.2, 'relaxed' => 0.5, 'blink' => 0.8], 'head' => [0, -0.6]],
        '😫' => ['label' => 'tired', 'mix' => ['sad' => 0.4, 'relaxed' => 0.3, 'blink' => 0.8], 'mouth' => ['aa' => 0.3], 'head' => [0, -0.4]],
        '😑' => ['label' => 'bored', 'mix' => ['relaxed' => 0.5, 'blink' => 0.5]],
        '🥱' => ['label' => 'bored', 'mix' => ['relaxed' => 0.6, 'blink' => 0.8], 'mouth' => ['aa' => 1], 'head' => [0, 0.4]],
        '😐' => ['label' => 'neutral', 'mix' => []],
        '🤐' => ['label' => 'serious', 'mix' => ['angry' => 0.15]],

        // Thinking, curious
        '🤔' => ['label' => 'contemplative', 'mix' => ['sad' => 0.1, 'relaxed' => 0.3], 'mouth' => ['ou' => 0.3], 'eyes' => [0.8, 0.8], 'head' => [0.2, 0.2]],
        '🧐' => ['label' => 'curious', 'mix' => ['surprised' => 0.3], 'eyes' => [0.5, 0], 'head' => [0.3, 0]],
        '🤓' => ['label' => 'interested', 'mix' => ['happy' => 0.3, 'surprised' => 0.2]],
        '🤫' => ['label' => 'cautious', 'mix' => ['sad' => 0.1], 'mouth' => ['ou' => 0.5], 'eyes' => [1, 0], 'head' => [0.4, 0]],
        '🤨' => ['label' => 'cautious', 'mix' => ['angry' => 0.2, 'surprised' => 0.2], 'eyes' => [1, 0.3], 'head' => [0.2, 0]],
        '💡' => ['label' => 'creative', 'mix' => ['happy' => 0.6, 'surprised' => 0.4], 'eyes' => [0, 1], 'head' => [0, 0.4]],
        '🎨' => ['label' => 'creative', 'mix' => ['happy' => 0.4, 'relaxed' => 0.3], 'eyes' => [0.5, 0.5]],
        '😕' => ['label' => 'confused', 'mix' => ['sad' => 0.2, 'surprised' => 0.2], 'mouth' => ['ou' => 0.3], 'eyes' => [0.6, -0.2], 'head' => [0.3, 0]],
        '😵' => ['label' => 'confused', 'mix' => ['sad' => 0.3, 'surprised' => 0.4, 'blink' => 1], 'mouth' => ['aa' => 0.3]],
        '🧭' => ['label' => 'lost', 'mix' => ['sad' => 0.2, 'surprised' => 0.3], 'eyes' => [1, 0], 'head' => [0.5, 0]],

        // Shy, embarrassed
        '🤭' => ['label' => 'shy', 'mix' => ['happy' => 0.5, 'surprised' => 0.2, 'blink' => 0.3], 'eyes' => [0.5, -0.5], 'head' => [0, -0.2], 'hold' => 2500],
        '😶' => ['label' => 'shy', 'mix' => ['relaxed' => 0.2], 'eyes' => [0.8, -0.5], 'head' => [0.2, -0.2]],
        '🙈' => ['label' => 'ashamed', 'mix' => ['sad' => 0.4, 'blink' => 1], 'head' => [0, -0.5]],
        '😳' => ['label' => 'embarrassed', 'mix' => ['happy' => 0.2, 'sad' => 0.2, 'surprised' => 0.6], 'eyes' => [0.8, -0.6], 'head' => [0.2, -0.3], 'hold' => 3000],

        // Sad, hurt
        '😢' => ['label' => 'sad', 'mix' => ['sad' => 0.8], 'eyes' => [0, -0.6], 'head' => [0, -0.3]],
        '😭' => ['label' => 'sad', 'mix' => ['sad' => 1, 'blink' => 0.6], 'mouth' => ['aa' => 0.8], 'head' => [0, -0.4]],
        '😿' => ['label' => 'sad', 'mix' => ['sad' => 0.8, 'blink' => 0.3]],
        '😞' => ['label' => 'disappointed', 'mix' => ['sad' => 0.6], 'eyes' => [0, -1], 'head' => [0, -0.5]],
        '👎' => ['label' => 'disappointed', 'mix' => ['sad' => 0.5, 'angry' => 0.1]],
        '😔' => ['label' => 'dejected', 'mix' => ['sad' => 0.7, 'relaxed' => 0.2], 'eyes' => [0, -1], 'head' => [0, -0.4]],
        '🙁' => ['label' => 'dejected', 'mix' => ['sad' => 0.5], 'mouth' => ['ee' => 0.2]],
        '💔' => ['label' => 'grieving', 'mix' => ['sad' => 1], 'eyes' => [0, -0.8], 'head' => [0, -0.4]],
        '🥀' => ['label' => 'lonely', 'mix' => ['sad' => 0.7, 'relaxed' => 0.2], 'eyes' => [0.6, -0.6], 'head' => [0.3, -0.3]],
        '🥺' => ['label' => 'hurt', 'mix' => ['sad' => 0.6, 'surprised' => 0.3], 'eyes' => [0, 0.3], 'head' => [0, -0.2]],
        '🤕' => ['label' => 'hurt', 'mix' => ['sad' => 0.5, 'blink' => 0.3]],

        // Angry, annoyed
        '😠' => ['label' => 'angry', 'mix' => ['angry' => 0.8]],
        '😡' => ['label' => 'angry', 'mix' => ['angry' => 1], 'mouth' => ['ih' => 0.4]],
        '😾' => ['label' => 'angry', 'mix' => ['angry' => 0.8]],
        '🤬' => ['label' => 'outraged', 'mix' => ['angry' => 1, 'surprised' => 0.2], 'mouth' => ['ee' => 0.6]],
        '😒' => ['label' => 'annoyed', 'mix' => ['angry' => 0.3, 'relaxed' => 0.3, 'blink' => 0.3], 'eyes' => [1, 0], 'head' => [0.5, 0]],
        '🙄' => ['label' => 'annoyed', 'mix' => ['angry' => 0.25, 'relaxed' => 0.2], 'eyes' => [0, 1], 'head' => [0, 0.4], 'hold' => 2000],
        '😖' => ['label' => 'frustrated', 'mix' => ['angry' => 0.4, 'sad' => 0.3, 'blink' => 0.9], 'mouth' => ['ee' => 0.5]],
        '😩' => ['label' => 'frustrated', 'mix' => ['sad' => 0.5, 'angry' => 0.2, 'blink' => 0.7], 'mouth' => ['aa' => 0.6], 'head' => [0, 0.3]],
        '😤' => ['label' => 'frustrated', 'mix' => ['angry' => 0.6, 'happy' => 0.1], 'mouth' => ['ou' => 0.4], 'head' => [0, 0.3]],
        '😈' => ['label' => 'mean', 'mix' => ['angry' => 0.5, 'happy' => 0.5]],
        '👿' => ['label' => 'mean', 'mix' => ['angry' => 0.7, 'happy' => 0.3]],

        // Surprised, afraid, worried
        '😮' => ['label' => 'surprised', 'mix' => ['surprised' => 1], 'mouth' => ['oh' => 0.6]],
        '😯' => ['label' => 'surprised', 'mix' => ['surprised' => 0.7], 'mouth' => ['oh' => 0.3]],
        '😲' => ['label' => 'amazed', 'mix' => ['surprised' => 1], 'mouth' => ['aa' => 0.7]],
        '🤯' => ['label' => 'in_awe', 'mix' => ['surprised' => 1], 'mouth' => ['aa' => 0.8], 'eyes' => [0, 1], 'head' => [0, 0.5], 'hold' => 3000],
        '😱' => ['label' => 'shocked', 'mix' => ['surprised' => 1, 'sad' => 0.2], 'mouth' => ['aa' => 1], 'head' => [0, 0.3], 'hold' => 3000],
        '😨' => ['label' => 'afraid', 'mix' => ['surprised' => 0.5, 'sad' => 0.5], 'mouth' => ['ee' => 0.3], 'eyes' => [0.6, 0.2]],
        '😰' => ['label' => 'anxious', 'mix' => ['sad' => 0.5, 'surprised' => 0.3, 'blink' => 0.3], 'mouth' => ['ee' => 0.3], 'eyes' => [0.5, -0.3]],
        '😓' => ['label' => 'stressed', 'mix' => ['sad' => 0.5, 'blink' => 0.7], 'eyes' => [0, -1], 'head' => [0, -0.5]],
        '😣' => ['label' => 'stressed', 'mix' => ['sad' => 0.3, 'angry' => 0.3, 'blink' => 1], 'mouth' => ['ee' => 0.5]],
        '😟' => ['label' => 'worried', 'mix' => ['sad' => 0.5, 'surprised' => 0.2], 'eyes' => [0, -0.3]],
        '😅' => ['label' => 'nervous', 'mix' => ['happy' => 0.5, 'sad' => 0.2], 'mouth' => ['ee' => 0.4], 'eyes' => [1, 0], 'head' => [0.3, 0]],
        '😬' => ['label' => 'nervous', 'mix' => ['happy' => 0.1, 'surprised' => 0.3], 'mouth' => ['ee' => 1], 'eyes' => [1, 0]],
        '😦' => ['label' => 'dismayed', 'mix' => ['sad' => 0.5, 'surprised' => 0.4], 'mouth' => ['oh' => 0.5]],
        '😧' => ['label' => 'dismayed', 'mix' => ['sad' => 0.5, 'surprised' => 0.5], 'mouth' => ['oh' => 0.5]],

        // Body
        '🤢' => ['label' => 'disgusted', 'mix' => ['angry' => 0.3, 'sad' => 0.3, 'blink' => 0.5], 'mouth' => ['ih' => 0.5], 'head' => [0, -0.3]],
        '🤮' => ['label' => 'sick', 'mix' => ['sad' => 0.5, 'angry' => 0.2, 'blink' => 0.8], 'mouth' => ['aa' => 1], 'head' => [0, -0.6]],
        '🤧' => ['label' => 'sick', 'mix' => ['sad' => 0.4, 'blink' => 1], 'mouth' => ['oh' => 0.4], 'head' => [0, -0.5]],
        '🤒' => ['label' => 'sick', 'mix' => ['sad' => 0.5, 'blink' => 0.5], 'eyes' => [0, -0.5], 'head' => [0, -0.2]],
        '😷' => ['label' => 'sick', 'mix' => ['sad' => 0.3, 'relaxed' => 0.3, 'blink' => 0.3]],
        '🥵' => ['label' => 'hot', 'mix' => ['sad' => 0.3, 'relaxed' => 0.2, 'blink' => 0.4], 'mouth' => ['aa' => 0.4], 'head' => [0, 0.2]],
        '🥶' => ['label' => 'cold', 'mix' => ['sad' => 0.3, 'blink' => 0.4], 'mouth' => ['ee' => 0.6], 'head' => [0, -0.2]],
        '😋' => ['label' => 'hungry', 'mix' => ['happy' => 0.7], 'mouth' => ['oh' => 0.3], 'eyes' => [0.5, 0.3]],
        '🤤' => ['label' => 'hungry', 'mix' => ['happy' => 0.3, 'relaxed' => 0.4, 'blink' => 0.3], 'mouth' => ['aa' => 0.3], 'eyes' => [0, -0.3]],
        '🍕' => ['label' => 'hungry', 'mix' => ['happy' => 0.5], 'mouth' => ['aa' => 0.4], 'eyes' => [0, -0.4]],
        '🥤' => ['label' => 'thirsty', 'mix' => ['relaxed' => 0.3], 'mouth' => ['ou' => 0.4], 'eyes' => [1, 0.2]],
        '🍺' => ['label' => 'intoxicated', 'mix' => ['happy' => 0.5, 'relaxed' => 0.7, 'blink' => 0.4], 'head' => [0, 0.3]],
        '🥴' => ['label' => 'intoxicated', 'mix' => ['happy' => 0.3, 'sad' => 0.1, 'relaxed' => 0.6, 'blink' => 0.6], 'eyes' => [0.7, 0.3], 'head' => [0.3, 0]],
        '🤷' => ['label' => 'undefined', 'mix' => ['relaxed' => 0.3], 'eyes' => [0, 0.5], 'head' => [0, 0.2]],

        // More faces
        '😥' => ['label' => 'disappointed', 'mix' => ['sad' => 0.5, 'relaxed' => 0.2, 'blink' => 0.3], 'eyes' => [0, -0.8], 'head' => [0, -0.3]],
        '😙' => ['label' => 'amorous', 'mix' => ['happy' => 0.4], 'mouth' => ['ou' => 0.9], 'hold' => 1500],
        '☺' => ['label' => 'happy', 'mix' => ['happy' => 0.6, 'relaxed' => 0.3, 'blink' => 0.2]],
        '😇' => ['label' => 'humbled', 'mix' => ['happy' => 0.5, 'relaxed' => 0.4], 'eyes' => [0, 0.4], 'head' => [0, 0.3]],
        '🥲' => ['label' => 'happy', 'mix' => ['happy' => 0.5, 'sad' => 0.4, 'blink' => 0.2]],
        '🤑' => ['label' => 'excited', 'mix' => ['happy' => 0.8, 'surprised' => 0.3], 'mouth' => ['aa' => 0.3], 'eyes' => [0, 0.3]],
        '😺' => ['label' => 'happy', 'mix' => ['happy' => 0.9], 'mouth' => ['aa' => 0.3]],
        '😸' => ['label' => 'happy', 'mix' => ['happy' => 1, 'blink' => 0.4], 'mouth' => ['ih' => 0.5]],
        '😼' => ['label' => 'sarcastic', 'mix' => ['happy' => 0.4, 'angry' => 0.2, 'relaxed' => 0.2], 'eyes' => [1, 0], 'head' => [0.3, 0]],
        '😽' => ['label' => 'amorous', 'mix' => ['happy' => 0.3, 'blink' => 1], 'mouth' => ['ou' => 0.8], 'hold' => 1500],
        '🙀' => ['label' => 'shocked', 'mix' => ['surprised' => 1, 'sad' => 0.2], 'mouth' => ['aa' => 1], 'head' => [0, 0.3], 'hold' => 3000],
        '🫠' => ['label' => 'melting', 'mix' => ['relaxed' => 0.6, 'sad' => 0.3, 'blink' => 0.4], 'head' => [0, -0.3]],
        '🫡' => ['label' => 'respect', 'mix' => ['relaxed' => 0.3, 'happy' => 0.2, 'angry' => 0.1], 'head' => [0, 0.1]],
        '🥸' => ['label' => 'playful', 'mix' => ['happy' => 0.4, 'surprised' => 0.2]],
        '🤥' => ['label' => 'sarcastic', 'mix' => ['happy' => 0.3, 'sad' => 0.1], 'eyes' => [1, 0]],
        '🤡' => ['label' => 'playful', 'mix' => ['happy' => 1], 'mouth' => ['aa' => 0.4]],
        '👻' => ['label' => 'surprised', 'mix' => ['surprised' => 0.6, 'happy' => 0.4], 'mouth' => ['oh' => 0.6]],
        '💀' => ['label' => 'laughing', 'mix' => ['happy' => 0.5, 'blink' => 0.8], 'mouth' => ['aa' => 0.5], 'head' => [0, -0.2]],
        '☠' => ['label' => 'laughing', 'mix' => ['happy' => 0.5, 'blink' => 0.8], 'mouth' => ['aa' => 0.5], 'head' => [0, -0.2]],
        '🤖' => ['label' => 'robot', 'mix' => ['relaxed' => 0.3]],
        '😮‍💨' => ['label' => 'relieved', 'mix' => ['sad' => 0.1, 'relaxed' => 0.7, 'blink' => 0.7], 'mouth' => ['ou' => 0.6], 'head' => [0, -0.2]],
        '😵‍💫' => ['label' => 'dizzy', 'mix' => ['sad' => 0.2, 'surprised' => 0.3, 'blink' => 0.8], 'eyes' => [0.7, 0.5]],
        '😶‍🌫' => ['label' => 'foggy', 'mix' => ['relaxed' => 0.2], 'eyes' => [0, -0.3], 'head' => [0, -0.2]],
        '☹' => ['label' => 'sad', 'mix' => ['sad' => 0.5], 'mouth' => ['ee' => 0.2]],

        // Gestures
        '🤦' => ['label' => 'facepalm', 'mix' => ['sad' => 0.4, 'angry' => 0.1, 'blink' => 1], 'head' => [0, -1]],
        '🙇' => ['label' => 'bow', 'mix' => ['relaxed' => 0.5, 'blink' => 0.6], 'head' => [0, -1]],
        '🙅' => ['label' => 'no', 'mix' => ['angry' => 0.2, 'sad' => 0.2], 'head' => [0.6, 0]],
        '🙆' => ['label' => 'ok', 'mix' => ['happy' => 0.5, 'relaxed' => 0.3]],
        '🙋' => ['label' => 'raised hand', 'mix' => ['happy' => 0.8], 'mouth' => ['aa' => 0.3], 'eyes' => [0, 0.3], 'head' => [0, 0.3]],
        '💁' => ['label' => 'casual', 'mix' => ['happy' => 0.3, 'relaxed' => 0.4], 'head' => [0.3, 0.2]],
        '🤝' => ['label' => 'agree', 'mix' => ['happy' => 0.5, 'relaxed' => 0.3]],
        '👋' => ['label' => 'hello', 'mix' => ['happy' => 0.7], 'mouth' => ['aa' => 0.2]],
        '🤌' => ['label' => 'italian', 'mix' => ['happy' => 0.2, 'angry' => 0.2], 'mouth' => ['ou' => 0.2]],
        '✌' => ['label' => 'peace', 'mix' => ['happy' => 0.7, 'blink' => 0.2]],
        '🤙' => ['label' => 'chill', 'mix' => ['happy' => 0.5, 'relaxed' => 0.4]],
        '👌' => ['label' => 'ok', 'mix' => ['happy' => 0.5, 'relaxed' => 0.3]],
        '✊' => ['label' => 'determined', 'mix' => ['happy' => 0.3, 'angry' => 0.3], 'head' => [0, 0.3]],
        '👊' => ['label' => 'determined', 'mix' => ['happy' => 0.3, 'angry' => 0.3], 'head' => [0, 0.3]],
        '🫶' => ['label' => 'affection', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '💃' => ['label' => 'dancing', 'mix' => ['happy' => 1], 'mouth' => ['aa' => 0.4], 'head' => [0, 0.3]],
        '🕺' => ['label' => 'dancing', 'mix' => ['happy' => 1], 'mouth' => ['aa' => 0.4], 'head' => [0, 0.3]],
        '🫂' => ['label' => 'hug', 'mix' => ['happy' => 0.3, 'relaxed' => 0.5, 'sad' => 0.2, 'blink' => 0.5]],

        // Symbols, hearts, things
        '💤' => ['label' => 'sleepy', 'mix' => ['relaxed' => 0.6, 'blink' => 1], 'head' => [0, -0.7]],
        '💢' => ['label' => 'angry', 'mix' => ['angry' => 1], 'mouth' => ['ih' => 0.3]],
        '💦' => ['label' => 'sweat', 'mix' => ['sad' => 0.2]],
        '💯' => ['label' => 'great', 'mix' => ['happy' => 0.8, 'surprised' => 0.2], 'head' => [0, 0.3]],
        '🔥' => ['label' => 'lit', 'mix' => ['happy' => 0.8], 'head' => [0, 0.3]],
        '✨' => ['label' => 'sparkle', 'mix' => ['happy' => 0.6, 'surprised' => 0.2], 'eyes' => [0, 0.5]],
        '⭐' => ['label' => 'sparkle', 'mix' => ['happy' => 0.7, 'surprised' => 0.2], 'eyes' => [0, 0.5]],
        '🌟' => ['label' => 'sparkle', 'mix' => ['happy' => 0.7, 'surprised' => 0.2], 'eyes' => [0, 0.5]],
        '💕' => ['label' => 'in_love', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '💖' => ['label' => 'in_love', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '💗' => ['label' => 'in_love', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '💓' => ['label' => 'in_love', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '💞' => ['label' => 'in_love', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '💘' => ['label' => 'in_love', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5]],
        '🧡' => ['label' => 'affection', 'mix' => ['happy' => 0.6, 'relaxed' => 0.5]],
        '💛' => ['label' => 'affection', 'mix' => ['happy' => 0.6, 'relaxed' => 0.5]],
        '💙' => ['label' => 'affection', 'mix' => ['happy' => 0.6, 'relaxed' => 0.5]],
        '💜' => ['label' => 'affection', 'mix' => ['happy' => 0.6, 'relaxed' => 0.5]],
        '🤍' => ['label' => 'affection', 'mix' => ['happy' => 0.6, 'relaxed' => 0.5]],
        '🤎' => ['label' => 'affection', 'mix' => ['happy' => 0.6, 'relaxed' => 0.5]],
        '🖤' => ['label' => 'dark', 'mix' => ['sad' => 0.3, 'relaxed' => 0.3]],
        '☕' => ['label' => 'coffee', 'mix' => ['happy' => 0.2, 'relaxed' => 0.6]],
        '🍻' => ['label' => 'cheers', 'mix' => ['happy' => 0.7, 'relaxed' => 0.5, 'blink' => 0.3], 'head' => [0, 0.3]],
        '🥂' => ['label' => 'cheers', 'mix' => ['happy' => 0.6, 'relaxed' => 0.4], 'head' => [0, 0.2]],
        '🍷' => ['label' => 'relaxed', 'mix' => ['happy' => 0.3, 'relaxed' => 0.6]],
        '🎂' => ['label' => 'celebrating', 'mix' => ['happy' => 0.9], 'mouth' => ['aa' => 0.3]],
        '🎁' => ['label' => 'celebrating', 'mix' => ['happy' => 0.8, 'surprised' => 0.3]],
        '🎶' => ['label' => 'music', 'mix' => ['happy' => 0.6, 'relaxed' => 0.4, 'blink' => 0.4]],
        '🎵' => ['label' => 'music', 'mix' => ['happy' => 0.6, 'relaxed' => 0.4, 'blink' => 0.4]],
        '💻' => ['label' => 'focused', 'mix' => ['angry' => 0.15, 'blink' => 0.25], 'eyes' => [0, -0.8], 'head' => [0, -1]],
        '⌨' => ['label' => 'focused', 'mix' => ['angry' => 0.15, 'blink' => 0.25], 'eyes' => [0, -0.8], 'head' => [0, -1]],
        '📱' => ['label' => 'focused', 'mix' => ['angry' => 0.1, 'blink' => 0.25], 'eyes' => [0, -0.8], 'head' => [0, -0.8]],
        '📚' => ['label' => 'reading', 'mix' => ['relaxed' => 0.2, 'blink' => 0.2], 'eyes' => [0, -0.8], 'head' => [0, -0.8]],
        '📖' => ['label' => 'reading', 'mix' => ['relaxed' => 0.2, 'blink' => 0.2], 'eyes' => [0, -0.8], 'head' => [0, -0.8]],
        '💩' => ['label' => 'silly', 'mix' => ['happy' => 0.7], 'mouth' => ['aa' => 0.3]],
        '✅' => ['label' => 'yes', 'mix' => ['happy' => 0.5, 'relaxed' => 0.3]],
        '✔' => ['label' => 'yes', 'mix' => ['happy' => 0.5, 'relaxed' => 0.3]],
        '❌' => ['label' => 'no', 'mix' => ['angry' => 0.3, 'sad' => 0.2]],
        '❓' => ['label' => 'question', 'mix' => ['surprised' => 0.3], 'mouth' => ['ou' => 0.3], 'eyes' => [0.6, 0.5], 'head' => [0.2, 0.2]],
        '❔' => ['label' => 'question', 'mix' => ['surprised' => 0.3], 'mouth' => ['ou' => 0.3], 'eyes' => [0.6, 0.5], 'head' => [0.2, 0.2]],
        '❗' => ['label' => 'exclamation', 'mix' => ['surprised' => 0.6], 'mouth' => ['oh' => 0.4]],
        '‼' => ['label' => 'exclamation', 'mix' => ['surprised' => 0.6], 'mouth' => ['oh' => 0.4]],
    ];

    // Variation selectors (❤ and ❤️ are the same emoji) and skin tones (👍🏽 is 👍) do not change the expression
    $emoji = preg_replace('/[\x{FE0F}\x{1F3FB}-\x{1F3FF}]/u', '', $emoji);

    if (!isset($emojis[$emoji])) {
        return null;
    }

    return $emojis[$emoji] + ['mouth' => [], 'eyes' => null, 'head' => null, 'hold' => 0];
}
