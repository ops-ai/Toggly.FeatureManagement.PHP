<?php

/**
 * Direct WordPressCacheAdapter coverage for Sonar.
 *
 * WordPressCacheAdapter cannot be loaded when psr/simple-cache 3.x is installed
 * (untyped methods vs typed CacheInterface). This suite is excluded from the
 * default PHPUnit config and is run only after CI pins simple-cache 1.x.
 */

namespace Toggly\FeatureManagement\Tests\Coverage;

use DateInterval;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use ReflectionMethod;
use Toggly\WordPress\Storage\WordPressCacheAdapter;

final class WordPressCacheAdapterSimpleCache1Test extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['toggly_wordpress_cache_values'] = [];
        $GLOBALS['toggly_wordpress_cache_adapter_calls'] = [];
        $GLOBALS['toggly_wordpress_cache_set_results'] = [];
        $GLOBALS['toggly_wordpress_cache_delete_calls'] = [];
        $GLOBALS['toggly_wordpress_cache_delete_results'] = [];
        $GLOBALS['wpdb'] = new class {
            public string $options = 'wp_options';
            /** @var list<string> */
            public array $queries = [];

            public function query(string $query): int
            {
                $this->queries[] = $query;

                return 1;
            }
        };
    }

    public function testAdapterImplementsCacheInterfaceWithoutSelectingByInstalledMajor(): void
    {
        $adapter = new WordPressCacheAdapter();
        $this->assertInstanceOf(CacheInterface::class, $adapter);
        $this->assertSame(WordPressCacheAdapter::class, $adapter::class);
    }

    #[RunInSeparateProcess]
    public function testGetSetDeleteAndHasAgainstTransientStubs(): void
    {
        $adapter = new WordPressCacheAdapter(600);

        $this->assertSame('fallback', $adapter->get('missing', 'fallback'));
        $this->assertFalse($adapter->has('missing'));

        $this->assertTrue($adapter->set('flag', 'on'));
        $this->assertTrue($adapter->set('flag-custom', 'on', 45));
        $this->assertSame('on', $adapter->get('flag'));
        $this->assertTrue($adapter->has('flag-custom'));
        $this->assertSame([600, 45], array_column($GLOBALS['toggly_wordpress_cache_adapter_calls'], 'expiration'));

        $this->assertTrue($adapter->delete('flag'));
        $this->assertSame(['flag'], $GLOBALS['toggly_wordpress_cache_delete_calls']);
        $this->assertFalse($adapter->has('flag'));
        $this->assertSame('fallback', $adapter->get('flag', 'fallback'));
    }

    #[RunInSeparateProcess]
    public function testNormalizeTtlAcceptsNullIntNegativeAndDateInterval(): void
    {
        $adapter = new WordPressCacheAdapter(3600);
        $normalize = new ReflectionMethod(WordPressCacheAdapter::class, 'normalizeTtl');
        $normalize->setAccessible(true);

        $this->assertSame(3600, $normalize->invoke($adapter, null));
        $this->assertSame(45, $normalize->invoke($adapter, 45));
        $this->assertSame(-5, $normalize->invoke($adapter, -5));
        $this->assertSame(90, $normalize->invoke($adapter, new DateInterval('PT90S')));
        $this->assertSame(3600, $normalize->invoke($adapter, 'not-a-ttl'));
    }

    #[RunInSeparateProcess]
    public function testSetAndSetMultipleApplyNormalizedTtlToTransients(): void
    {
        $adapter = new WordPressCacheAdapter(1200);

        $this->assertTrue($adapter->set('null-ttl', 'a'));
        $this->assertTrue($adapter->set('int-ttl', 'b', 30));
        $this->assertTrue($adapter->set('neg-ttl', 'c', -10));
        $this->assertTrue($adapter->set('interval-ttl', 'd', new DateInterval('PT2M')));
        $this->assertTrue($adapter->setMultiple(
            ['batch-a' => '1', 'batch-b' => '2'],
            new DateInterval('PT15S')
        ));

        $this->assertSame(
            [1200, 30, -10, 120, 15, 15],
            array_column($GLOBALS['toggly_wordpress_cache_adapter_calls'], 'expiration')
        );
        $this->assertSame('a', $adapter->get('null-ttl'));
        $this->assertSame(
            ['batch-a' => '1', 'batch-b' => '2', 'missing' => 'x'],
            $adapter->getMultiple(['batch-a', 'batch-b', 'missing'], 'x')
        );
    }

    #[RunInSeparateProcess]
    public function testDeleteMultipleAndClearUseTransientAndOptionsStubs(): void
    {
        $adapter = new WordPressCacheAdapter();
        $GLOBALS['toggly_wordpress_cache_values'] = [
            'keep' => 'yes',
            'drop' => 'no',
        ];

        $this->assertTrue($adapter->deleteMultiple(['drop', 'missing']));
        $this->assertSame(['drop', 'missing'], $GLOBALS['toggly_wordpress_cache_delete_calls']);
        $this->assertTrue($adapter->has('keep'));
        $this->assertFalse($adapter->has('drop'));

        $this->assertTrue($adapter->clear());
        $this->assertStringContainsString('_transient_%', $GLOBALS['wpdb']->queries[0]);
        $this->assertStringContainsString('_transient_timeout_%', $GLOBALS['wpdb']->queries[0]);
    }

    #[RunInSeparateProcess]
    public function testSetMultipleAndDeleteMultipleReportPartialFailures(): void
    {
        $adapter = new WordPressCacheAdapter();
        $GLOBALS['toggly_wordpress_cache_set_results']['blocked'] = false;
        $GLOBALS['toggly_wordpress_cache_delete_results']['blocked'] = false;
        $GLOBALS['toggly_wordpress_cache_values'] = ['blocked' => 'old'];

        $this->assertFalse($adapter->setMultiple(['blocked' => 'new', 'ok' => 'yes'], 20));
        $this->assertTrue($adapter->has('ok'));
        $this->assertFalse($adapter->deleteMultiple(['blocked', 'ok']));
        $this->assertTrue($adapter->has('blocked'));
        $this->assertFalse($adapter->has('ok'));
    }
}
