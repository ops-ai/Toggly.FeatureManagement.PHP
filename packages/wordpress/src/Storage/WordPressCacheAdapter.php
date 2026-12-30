<?php

namespace Toggly\WordPress\Storage;

use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;

/**
 * WordPress cache adapter implementing PSR-16.
 *
 * Untyped method signatures stay compatible with psr/simple-cache 1.x (and 2.x).
 * When simple-cache 3.x is installed, TogglyPlugin selects WordPressCacheAdapterV3
 * instead — PHP rejects adding parameter types to an untyped interface, so a single
 * typed class cannot satisfy 1.x and 3.x together.
 */
class WordPressCacheAdapter implements CacheInterface
{
    private int $defaultTtl;

    public function __construct(int $defaultTtl = 3600)
    {
        $this->defaultTtl = $defaultTtl;
    }

    public function get($key, $default = null)
    {
        $value = get_transient($key);
        return $value !== false ? $value : $default;
    }

    public function set($key, $value, $ttl = null): bool
    {
        return set_transient($key, $value, $this->normalizeTtl($ttl));
    }

    public function delete($key): bool
    {
        return delete_transient($key);
    }

    public function clear(): bool
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_transient_timeout_%'");
        return true;
    }

    public function getMultiple($keys, $default = null): iterable
    {
        $results = [];
        foreach ($keys as $key) {
            $results[$key] = $this->get($key, $default);
        }
        return $results;
    }

    public function setMultiple($values, $ttl = null): bool
    {
        $success = true;
        foreach ($values as $key => $value) {
            if (!$this->set($key, $value, $ttl)) {
                $success = false;
            }
        }
        return $success;
    }

    public function deleteMultiple($keys): bool
    {
        $success = true;
        foreach ($keys as $key) {
            if (!$this->delete($key)) {
                $success = false;
            }
        }
        return $success;
    }

    public function has($key): bool
    {
        return get_transient($key) !== false;
    }

    /**
     * @param null|int|DateInterval $ttl
     */
    private function normalizeTtl($ttl): int
    {
        if ($ttl === null) {
            return $this->defaultTtl;
        }

        if (is_int($ttl)) {
            return $ttl;
        }

        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable('@' . time());
            return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
        }

        return $this->defaultTtl;
    }
}
