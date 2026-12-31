<?php

namespace {
    if (!function_exists('get_transient')) {
        function get_transient(string $key): mixed
        {
            return $GLOBALS['toggly_wordpress_cache_values'][$key] ?? false;
        }
    }

    if (!function_exists('set_transient')) {
        function set_transient(string $key, mixed $value, int $expiration = 0): bool
        {
            $GLOBALS['toggly_wordpress_cache_adapter_calls'][] = compact('key', 'value', 'expiration');
            $result = $GLOBALS['toggly_wordpress_cache_set_results'][$key] ?? true;
            if ($result) {
                $GLOBALS['toggly_wordpress_cache_values'][$key] = $value;
            }

            return $result;
        }
    }

    if (!function_exists('delete_transient')) {
        function delete_transient(string $key): bool
        {
            $GLOBALS['toggly_wordpress_cache_delete_calls'][] = $key;
            $result = $GLOBALS['toggly_wordpress_cache_delete_results'][$key] ?? true;
            if ($result) {
                unset($GLOBALS['toggly_wordpress_cache_values'][$key]);
            }

            return $result;
        }
    }
}

namespace Toggly\FeatureManagement\Tests\Unit\WordPress\Storage {
    use DateInterval;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\TestCase;
    use Psr\SimpleCache\CacheInterface;
    use Toggly\WordPress\Storage\WordPressCacheAdapter;
    use Toggly\WordPress\Storage\WordPressCacheAdapterV3;

    final class WordPressCacheAdapterTest extends TestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['toggly_wordpress_cache_values'] = [];
            $GLOBALS['toggly_wordpress_cache_adapter_calls'] = [];
            $GLOBALS['toggly_wordpress_cache_set_results'] = [];
            $GLOBALS['toggly_wordpress_cache_delete_calls'] = [];
            $GLOBALS['toggly_wordpress_cache_delete_results'] = [];
            $GLOBALS['wpdb'] = new RecordingWordPressDatabase();
        }

        public function testSelectedAdapterImplementsInstalledCacheInterface(): void
        {
            $adapter = $this->adapterForInstalledSimpleCache();
            $this->assertInstanceOf(CacheInterface::class, $adapter);
        }

        #[RunInSeparateProcess]
        public function testAdapterReadsWritesAndUsesConfiguredExpiry(): void
        {
            $adapter = $this->adapterForInstalledSimpleCache(600);

            $this->assertSame('fallback', $adapter->get('missing', 'fallback'));
            $this->assertFalse($adapter->has('missing'));
            $this->assertTrue($adapter->set('default', 'value'));
            $this->assertTrue($adapter->set('custom', 'value', 45));

            $this->assertSame('value', $adapter->get('default'));
            $this->assertTrue($adapter->has('custom'));
            $this->assertSame([600, 45], array_column($GLOBALS['toggly_wordpress_cache_adapter_calls'], 'expiration'));
        }

        #[RunInSeparateProcess]
        public function testAdapterReportsBulkWriteAndDeletionFailuresWhileContinuing(): void
        {
            $adapter = $this->adapterForInstalledSimpleCache();
            $GLOBALS['toggly_wordpress_cache_set_results']['blocked'] = false;
            $GLOBALS['toggly_wordpress_cache_delete_results']['blocked'] = false;
            $GLOBALS['toggly_wordpress_cache_values'] = ['blocked' => 'old-value'];

            $this->assertFalse($adapter->setMultiple(['blocked' => 'value', 'stored' => 'value'], 30));
            $this->assertSame([30, 30], array_column($GLOBALS['toggly_wordpress_cache_adapter_calls'], 'expiration'));
            $this->assertSame(['blocked', 'stored'], array_column($GLOBALS['toggly_wordpress_cache_adapter_calls'], 'key'));
            $this->assertTrue($adapter->has('stored'));
            $this->assertFalse($adapter->deleteMultiple(['blocked', 'stored']));
            $this->assertSame(['blocked', 'stored'], $GLOBALS['toggly_wordpress_cache_delete_calls']);
            $this->assertTrue($adapter->has('blocked'));
            $this->assertFalse($adapter->has('stored'));
        }

        #[RunInSeparateProcess]
        public function testAdapterReadsMultipleValuesAndClearsTransientRows(): void
        {
            $adapter = $this->adapterForInstalledSimpleCache();
            $GLOBALS['toggly_wordpress_cache_values'] = ['present' => 'value'];

            $this->assertSame(['present' => 'value', 'missing' => 'fallback'], $adapter->getMultiple(['present', 'missing'], 'fallback'));
            $this->assertTrue($adapter->clear());
            $this->assertStringContainsString('_transient_%', $GLOBALS['wpdb']->queries[0]);
            $this->assertStringContainsString('_transient_timeout_%', $GLOBALS['wpdb']->queries[0]);
        }

        #[RunInSeparateProcess]
        public function testSetConvertsDateIntervalToTransientExpirationSeconds(): void
        {
            $adapter = $this->adapterForInstalledSimpleCache();

            $adapter->set('definition', 'value', new DateInterval('PT90S'));

            $this->assertSame(90, $GLOBALS['toggly_wordpress_cache_adapter_calls'][0]['expiration']);
        }

        #[RunInSeparateProcess]
        public function testSetMultipleConvertsDateIntervalForEveryTransient(): void
        {
            $adapter = $this->adapterForInstalledSimpleCache();

            $adapter->setMultiple(['first' => 'one', 'second' => 'two'], new DateInterval('PT2M'));

            $this->assertSame([120, 120], array_column($GLOBALS['toggly_wordpress_cache_adapter_calls'], 'expiration'));
        }

        private function adapterForInstalledSimpleCache(int $defaultTtl = 3600): CacheInterface
        {
            // Mirror TogglyPlugin selection: v3 needs typed adapter; v1/v2 use untyped.
            if ((new \ReflectionMethod(CacheInterface::class, 'get'))->hasReturnType()) {
                return new WordPressCacheAdapterV3($defaultTtl);
            }

            return new WordPressCacheAdapter($defaultTtl);
        }
    }

    final class RecordingWordPressDatabase
    {
        public string $options = 'wp_options';

        /** @var list<string> */
        public array $queries = [];

        public function query(string $query): int
        {
            $this->queries[] = $query;

            return 1;
        }
    }
}
