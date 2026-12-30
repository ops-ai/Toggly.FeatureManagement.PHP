<?php

namespace Toggly\WordPress\Storage;

use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;

/**
 * WordPress cache adapter for PSR-16 v3 hosts.
 *
 * Loaded when the installed CacheInterface::get() declares a return type
 * (psr/simple-cache 3.x). Typed signatures also satisfy simple-cache 2.x;
 * they cannot implement 1.x because PHP forbids adding parameter types to an
 * untyped interface method.
 */
class WordPressCacheAdapterV3 implements CacheInterface
{
    private int $defaultTtl;

    public function __construct(int $defaultTtl = 3600)
    {
        $this->defaultTtl = $defaultTtl;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = get_transient($key);
        return $value !== false ? $value : $default;
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        return set_transient($key, $value, $this->normalizeTtl($ttl));
    }

    public function delete(string $key): bool
    {
        return delete_transient($key);
    }

    public function clear(): bool
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_transient_timeout_%'");
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $results = [];
        foreach ($keys as $key) {
            $results[$key] = $this->get($key, $default);
        }
        return $results;
    }

    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        $success = true;
        foreach ($values as $key => $value) {
            if (!$this->set($key, $value, $ttl)) {
                $success = false;
            }
        }
        return $success;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        $success = true;
        foreach ($keys as $key) {
            if (!$this->delete($key)) {
                $success = false;
            }
        }
        return $success;
    }

    public function has(string $key): bool
    {
        return get_transient($key) !== false;
    }

    private function normalizeTtl(null|int|DateInterval $ttl): int
    {
        if ($ttl === null) {
            return $this->defaultTtl;
        }

        if (is_int($ttl)) {
            return $ttl;
        }

        $now = new DateTimeImmutable('@' . time());
        return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
    }
}
