<?php

/**
 * Proves the WordPress plugin boots and evaluates flags under each supported
 * psr/simple-cache major (pinned by the wordpress-simple-cache CI job).
 *
 * Cases: AlwaysOn → true, AlwaysOff → false, Percentage 100 → true, missing → false.
 */

namespace Toggly\FeatureManagement\Tests\Unit\WordPress\Contract;

use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use Toggly\WordPress\Storage\WordPressCacheAdapter;
use Toggly\WordPress\TogglyPlugin;

final class WordPressSimpleCacheCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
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
        $GLOBALS['toggly_wordpress_current_user'] = null;
        $GLOBALS['toggly_wordpress_http_handler'] = null;
        $GLOBALS['toggly_wordpress_http_response'] = null;
        $GLOBALS['toggly_wordpress_http_request'] = null;

        $this->resetPluginSingleton();
    }

    protected function tearDown(): void
    {
        $this->resetPluginSingleton();
        $GLOBALS['toggly_wordpress_http_handler'] = null;
    }

    public function testCacheAdapterIsCompatibleWithInstalledSimpleCacheInterface(): void
    {
        $get = new \ReflectionMethod(CacheInterface::class, 'get');
        $adapter = $get->hasReturnType()
            ? new \Toggly\WordPress\Storage\WordPressCacheAdapterV3()
            : new WordPressCacheAdapter();

        $this->assertInstanceOf(CacheInterface::class, $adapter);

        $adapterGet = new \ReflectionMethod($adapter, 'get');
        $this->assertSame($get->getNumberOfParameters(), $adapterGet->getNumberOfParameters());

        // simple-cache 3.x requires a typed return; 1.x forbids adding parameter types.
        if ($get->hasReturnType()) {
            $this->assertTrue($adapterGet->hasReturnType(), 'Adapter must declare return types for simple-cache 3.x');
            $this->assertInstanceOf(\Toggly\WordPress\Storage\WordPressCacheAdapterV3::class, $adapter);
        } else {
            $this->assertInstanceOf(WordPressCacheAdapter::class, $adapter);
        }
    }

    public function testPluginEvaluatesOnOffPercentageAndMissingFlags(): void
    {
        $definitions = [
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
        ];

        $this->bootPluginWithDefinitionsJson(json_encode($definitions, JSON_THROW_ON_ERROR));

        $this->assertTrue(toggly_is_enabled('flag-on'));
        $this->assertFalse(toggly_is_enabled('flag-off'));
        $this->assertTrue(toggly_is_enabled('flag-percentage-100'));
        $this->assertFalse(toggly_is_enabled('missing-flag'));

        $plugin = TogglyPlugin::getInstance();
        $this->assertTrue($plugin->isEnabled('flag-on'));
        $this->assertFalse($plugin->isEnabled('flag-off'));
        $this->assertTrue($plugin->isEnabled('flag-percentage-100'));
        $this->assertFalse($plugin->isEnabled('missing-flag'));
    }

    private function bootPluginWithDefinitionsJson(string $definitionsJson): void
    {
        $GLOBALS['toggly_wordpress_http_handler'] = static function (string $url, array $args) use ($definitionsJson): array {
            if (str_contains($url, 'definitions/simple-cache-app/Production')) {
                return [
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'headers' => ['Content-Type' => 'application/json', 'ETag' => '"simple-cache-v1"'],
                    'body' => $definitionsJson,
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

        $pluginRef = new \ReflectionClass($plugin);
        $providerProp = $pluginRef->getProperty('featureProvider');
        if (PHP_VERSION_ID < 80100) {
            $providerProp->setAccessible(true);
        }
        $provider = $providerProp->getValue($plugin);
        $this->assertNotNull($provider);

        $providerRef = new \ReflectionClass($provider);
        $settingsProp = $providerRef->getProperty('settings');
        if (PHP_VERSION_ID < 80100) {
            $settingsProp->setAccessible(true);
        }
        $settings = $settingsProp->getValue($provider);
        $settings->enableLiveUpdates = false;

        do_action('toggly_refresh_features');
    }

    private function resetPluginSingleton(): void
    {
        $ref = new \ReflectionClass(TogglyPlugin::class);
        $instance = $ref->getProperty('instance');
        if (PHP_VERSION_ID < 80100) {
            $instance->setAccessible(true);
        }
        $instance->setValue(null, null);
    }
}
