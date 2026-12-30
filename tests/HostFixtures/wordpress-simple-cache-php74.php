<?php

/**
 * PHP 7.4-safe WordPress stub boot + flag evaluation for the simple-cache CI matrix.
 *
 * Mirrors WordPressSimpleCacheCompatibilityTest without PHP 8.0+ stub syntax.
 * Usage: php tests/HostFixtures/wordpress-simple-cache-php74.php
 *
 * Bracketed namespaces only: unbracketed top-level code then a later
 * `namespace Foo {` is a fatal on PHP 7.4 ("must be the very first statement").
 */

namespace {
if (PHP_VERSION_ID >= 80000) {
    fwrite(STDERR, "Use PHPUnit WordPressSimpleCacheCompatibilityTest on PHP 8.0+.\n");
    exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$GLOBALS['toggly_wordpress_admin_options'] = [
    'toggly_settings' => [
        'app_key' => 'simple-cache-app',
        'environment' => 'Production',
        'base_url' => 'http://127.0.0.1:9/',
        'use_signed_definitions' => false,
    ],
    'toggly_snapshot_provider' => 'transient',
];
$GLOBALS['toggly_wordpress_admin_actions'] = [];
$GLOBALS['toggly_wordpress_admin_filters'] = [];
$GLOBALS['toggly_wp_actions'] = [];
$GLOBALS['toggly_wp_filters'] = [];
$GLOBALS['toggly_wordpress_admin_shortcodes'] = [];
$GLOBALS['toggly_wordpress_admin_scheduled'] = [];
$GLOBALS['toggly_wordpress_admin_schedule_calls'] = [];
$GLOBALS['toggly_wordpress_cache_values'] = [];
$GLOBALS['toggly_wordpress_cache_adapter_calls'] = [];
$GLOBALS['toggly_wordpress_cache_set_results'] = [];
$GLOBALS['toggly_wordpress_cache_delete_calls'] = [];
$GLOBALS['toggly_wordpress_cache_delete_results'] = [];
$GLOBALS['toggly_wordpress_current_user'] = null;
$GLOBALS['toggly_wordpress_http_handler'] = null;
$GLOBALS['toggly_wordpress_http_response'] = null;
$GLOBALS['toggly_wordpress_http_request'] = null;
$GLOBALS['wpdb'] = new class {
    public $options = 'wp_options';
    public $queries = [];

    public function query($query)
    {
        $this->queries[] = $query;
        return 1;
    }
};

if (!class_exists('WP_Error', false)) {
    class WP_Error
    {
        private $message;

        public function __construct($message = '')
        {
            $this->message = $message;
        }

        public function get_error_message()
        {
            return (string) $this->message;
        }
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false)
    {
        return $GLOBALS['toggly_wordpress_admin_options'][$option] ?? $default;
    }
}
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $acceptedArgs = 1)
    {
        $entry = compact('hook', 'callback', 'priority', 'acceptedArgs');
        $GLOBALS['toggly_wordpress_admin_actions'][] = $entry;
        $GLOBALS['toggly_wp_actions'][$hook][] = $entry;
    }
}
if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10, $acceptedArgs = 1)
    {
        $entry = compact('hook', 'callback', 'priority', 'acceptedArgs');
        $GLOBALS['toggly_wordpress_admin_filters'][] = $entry;
        $GLOBALS['toggly_wp_filters'][$hook][] = $entry;
    }
}
if (!function_exists('do_action')) {
    function do_action($hook, ...$args)
    {
        foreach ($GLOBALS['toggly_wp_actions'][$hook] ?? [] as $entry) {
            call_user_func_array($entry['callback'], array_slice($args, 0, $entry['acceptedArgs']));
        }
    }
}
if (!function_exists('get_transient')) {
    function get_transient($key)
    {
        return $GLOBALS['toggly_wordpress_cache_values'][$key] ?? false;
    }
}
if (!function_exists('set_transient')) {
    function set_transient($key, $value, $expiration = 0)
    {
        $GLOBALS['toggly_wordpress_cache_adapter_calls'][] = compact('key', 'value', 'expiration');
        $GLOBALS['toggly_wordpress_cache_values'][$key] = $value;
        return true;
    }
}
if (!function_exists('delete_transient')) {
    function delete_transient($key)
    {
        unset($GLOBALS['toggly_wordpress_cache_values'][$key]);
        return true;
    }
}
if (!function_exists('add_shortcode')) {
    function add_shortcode($tag, $callback)
    {
        $GLOBALS['toggly_wordpress_admin_shortcodes'][$tag] = $callback;
    }
}
if (!function_exists('wp_next_scheduled')) {
    function wp_next_scheduled($hook)
    {
        return $GLOBALS['toggly_wordpress_admin_scheduled'][$hook] ?? false;
    }
}
if (!function_exists('wp_schedule_event')) {
    function wp_schedule_event($timestamp, $recurrence, $hook)
    {
        $GLOBALS['toggly_wordpress_admin_scheduled'][$hook] = $timestamp;
    }
}
if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user()
    {
        return $GLOBALS['toggly_wordpress_current_user'] ?? null;
    }
}
} // namespace

namespace Toggly\WordPress\Http {
    if (!function_exists(__NAMESPACE__ . '\\wp_get_current_user')) {
        function wp_get_current_user()
        {
            return $GLOBALS['toggly_wordpress_current_user'] ?? null;
        }
    }
    if (!function_exists(__NAMESPACE__ . '\\wp_remote_request')) {
        function wp_remote_request($url, $args)
        {
            $GLOBALS['toggly_wordpress_http_request'] = compact('url', 'args');
            $handler = $GLOBALS['toggly_wordpress_http_handler'] ?? null;
            if (is_callable($handler)) {
                return $handler($url, $args);
            }
            return $GLOBALS['toggly_wordpress_http_response'] ?? [
                'response' => ['code' => 500, 'message' => 'No mock response'],
                'headers' => [],
                'body' => '',
            ];
        }
    }
    if (!function_exists(__NAMESPACE__ . '\\is_wp_error')) {
        function is_wp_error($response)
        {
            return $response instanceof \WP_Error;
        }
    }
    if (!function_exists(__NAMESPACE__ . '\\wp_remote_retrieve_response_code')) {
        function wp_remote_retrieve_response_code($response)
        {
            return (int) ($response['response']['code'] ?? 0);
        }
    }
    if (!function_exists(__NAMESPACE__ . '\\wp_remote_retrieve_response_message')) {
        function wp_remote_retrieve_response_message($response)
        {
            return (string) ($response['response']['message'] ?? '');
        }
    }
    if (!function_exists(__NAMESPACE__ . '\\wp_remote_retrieve_body')) {
        function wp_remote_retrieve_body($response)
        {
            return (string) ($response['body'] ?? '');
        }
    }
    if (!function_exists(__NAMESPACE__ . '\\wp_remote_retrieve_headers')) {
        function wp_remote_retrieve_headers($response)
        {
            $headers = $response['headers'] ?? [];
            return is_array($headers) ? $headers : [];
        }
    }
}

namespace {
    use Composer\InstalledVersions;
    use Psr\SimpleCache\CacheInterface;
    use ReflectionClass;
    use Toggly\WordPress\Storage\WordPressCacheAdapter;
    use Toggly\WordPress\TogglyPlugin;

    $adapter = new WordPressCacheAdapter();
    if (!$adapter instanceof CacheInterface) {
        fwrite(STDERR, "WordPressCacheAdapter does not implement CacheInterface\n");
        exit(1);
    }

    $definitions = json_encode([
        [
            'featureKey' => 'flag-on',
            'filters' => [['name' => 'AlwaysOn']],
        ],
        [
            'featureKey' => 'flag-off',
            'filters' => [['name' => 'AlwaysOff']],
        ],
        [
            'featureKey' => 'flag-percentage-100',
            'filters' => [[
                'name' => 'Percentage',
                'parameters' => ['Value' => 100],
            ]],
        ],
    ]);

    $GLOBALS['toggly_wordpress_http_handler'] = static function ($url, $args) use ($definitions) {
        if (strpos($url, 'definitions/simple-cache-app/Production') !== false) {
            return [
                'response' => ['code' => 200, 'message' => 'OK'],
                'headers' => ['Content-Type' => 'application/json', 'ETag' => '"simple-cache-v1"'],
                'body' => $definitions,
            ];
        }

        return [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{}',
        ];
    };

    $plugin = TogglyPlugin::getInstance();
    $plugin->init();

    $pluginRef = new ReflectionClass($plugin);
    $providerProp = $pluginRef->getProperty('featureProvider');
    $providerProp->setAccessible(true);
    $provider = $providerProp->getValue($plugin);
    if ($provider === null) {
        fwrite(STDERR, "FeatureProvider was not initialized\n");
        exit(1);
    }
    $providerRef = new ReflectionClass($provider);
    $settingsProp = $providerRef->getProperty('settings');
    $settingsProp->setAccessible(true);
    $settings = $settingsProp->getValue($provider);
    $settings->enableLiveUpdates = false;

    do_action('toggly_refresh_features');

    $cases = [
        'flag-on' => true,
        'flag-off' => false,
        'flag-percentage-100' => true,
        'missing-flag' => false,
    ];

    foreach ($cases as $featureKey => $expected) {
        $actual = toggly_is_enabled($featureKey);
        if ($actual !== $expected) {
            fwrite(STDERR, sprintf(
                "toggly_is_enabled(%s) expected %s, got %s\n",
                $featureKey,
                $expected ? 'true' : 'false',
                $actual ? 'true' : 'false'
            ));
            exit(1);
        }
        $pluginActual = $plugin->isEnabled($featureKey);
        if ($pluginActual !== $expected) {
            fwrite(STDERR, sprintf(
                "TogglyPlugin::isEnabled(%s) expected %s, got %s\n",
                $featureKey,
                $expected ? 'true' : 'false',
                $pluginActual ? 'true' : 'false'
            ));
            exit(1);
        }
    }

    $simpleCache = class_exists(InstalledVersions::class)
        ? (string) InstalledVersions::getVersion('psr/simple-cache')
        : 'unknown';
    fwrite(STDOUT, "PHP 7.4 simple-cache compatibility passed (psr/simple-cache {$simpleCache}).\n");
}
