<?php
declare(strict_types=1);

namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class SelectionCache
{
    // Only IDs are shared. Access predicates run again when hydrating a hit.
    public static function key(array $options, string $order): string
    {
        global $config, $member_id, $user_group;

        if (($options['countMode'] ?? 'auto') === 'auto') {
            unset($options['countMode']);
        }
        $group = $member_id['user_group'];
        $context = [
            7,
            $group,
            $user_group[$group],
            $config['skin'],
            \DLELanguage::Get()['code'] ?? '',
            date_default_timezone_get(),
            $member_id['user_id'] ?? 0,
            rtrim((string) parse_url($config['http_home_url'], PHP_URL_PATH), '/'),
            $order,
            array_diff_key($options, array_flip(['template', 'comments', 'nav'])),
        ];
        return 'blockpro7_v1_' . hash('sha256', json_encode($context, JSON_THROW_ON_ERROR));
    }

    // The generation marker has the same DLE host, language and dependency prefix
    // as its selections. Late writers can only publish under their old nonce.
    public static function scope(array $o, array &$metrics, bool $cacheable): ?string
    {
        $mask = CacheInvalidation::dependencies($o);
        $hex = sprintf('%06x', $mask);
        $smart = CacheInvalidation::enabled();
        $metrics += [
            'dependencies' => CacheInvalidation::names($mask),
            'dependencyMask' => $hex,
            'invalidationMode' => $smart ? 'smart' : 'native',
            'invalidationScope' => \DLELanguage::Get()['code'] ?? '',
            'revision' => null,
            'revisionConflict' => false,
            'fallbackReason' => $smart
                ? null
                : (defined('DLELanguage::BP7_CACHE_MATCH')
                    ? 'disabled'
                    : 'integration_missing'),
        ];
        if (!$cacheable) {
            return '';
        }
        $prefix = ($smart ? 'news_bp7_v2_' : 'news_bp7_native_') . $hex;
        $read = static function () use ($prefix): ?array {
            $value = dle_cache($prefix, 'generation', false);
            return is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) ? [$value] : null;
        };
        try {
            $value = $read();
            if ($value === null) {
                $guard = new SelectionLock();
                $stats = SelectionLock::metrics();
                $value = $guard->resolve('generation_' . $prefix, $read, $stats);
                if ($value === null && $stats['lockAcquired']) {
                    create_cache($prefix, bin2hex(random_bytes(16)), 'generation', false);
                    $value = $read();
                }
            }
            if ($value !== null) {
                $metrics['revision'] = $value[0];
                return $prefix . ':' . $value[0] . ':';
            }
        } catch (\Throwable) {
            // Never reuse an earlier generation on backend failure.
        }
        $metrics['fallbackReason'] = 'generation_unavailable';
        return null;
    }

    private static function prefix(string $key): string
    {
        return preg_match('/^(news_bp7_(?:v2|native)_[a-f0-9]{6}):/D', $key, $m) ? $m[1] : 'news';
    }

    public static function current(string $key, array &$metrics): bool
    {
        if (!isset($metrics['revision'])) {
            return true;
        }
        try {
            $current = dle_cache(self::prefix($key), 'generation', false);
            if ($current === $metrics['revision']) {
                return true;
            }
        } catch (\Throwable) {
            // Never publish against an unknown generation.
        }
        $metrics['revisionConflict'] = true;
        return false;
    }

    // Keep history in a single bounded DLE entry, including on file caches without a sweeper.
    private const GRACE = 900;
    private const VERSIONS = 4;

    private static function history(string $key, ?int $ttl): array
    {
        try {
            $age = $ttl === null ? false : ceil(($ttl + self::GRACE) / 60) . 'm';
            $data = json_decode((string) dle_cache(self::prefix($key), $key, true, $age), true);
            return is_array($data) && count($data) <= self::VERSIONS ? $data : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function persist(string $key, ?int $ttl, array $history): bool
    {
        try {
            $age = $ttl === null ? false : ceil(($ttl + self::GRACE) / 60) . 'm';
            create_cache(self::prefix($key), json_encode($history, JSON_THROW_ON_ERROR), $key, true, $age);
            return self::history($key, $ttl) === $history;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function snapshot(
        string $key,
        ?int $ttl,
        int $capacity,
        ?string $requested,
        callable $load,
        bool $needTotal = false,
        array &$metrics = [],
    ): array {
        $read = static function (int $grace) use ($key, $ttl, $capacity, $requested, $needTotal): ?array {
            $history = self::history($key, $ttl);
            $now = time();
            $version = $requested ?? array_key_first($history);
            $entry = $history[$version] ?? null;
            if (
                is_array($entry) &&
                is_int($entry['created'] ?? null) &&
                array_key_exists('total', $entry) &&
                (is_int($entry['total']) || (!$needTotal && $entry['total'] === null)) &&
                is_array($entry['ids'] ?? null) &&
                array_is_list($entry['ids']) &&
                count($entry['ids']) === min($capacity, $entry['total'] ?? $capacity) &&
                ($ttl === null || $entry['created'] + $ttl + ($requested ? self::GRACE : $grace) > $now) &&
                (!$entry['retired'] || ($requested && $entry['retired'] + self::GRACE > $now))
            ) {
                foreach ($entry['ids'] as $id) {
                    if (!is_int($id) || $id < 1) {
                        $entry = null;
                        break;
                    }
                }
                if ($entry !== null) {
                    return $entry + ['version' => $version, 'status' => 'hit'];
                }
            }
            if ($requested !== null) {
                throw new \UnderflowException('snapshot_expired');
            }
            return null;
        };
        if ($requested !== null) {
            return $read(0);
        }
        $lock = new SelectionLock();
        $cached = $lock->resolve($key, $read, $metrics);
        if ($cached !== null) {
            return $cached;
        }
        $history = self::history($key, $ttl);
        [$ids, $total] = $load();
        $now = time();
        $metrics['rebuildMs'] = $lock->elapsed();
        $version = substr(hash('sha256', serialize([$key, $ids, $total])), 0, 24);
        $entry = ['created' => $now, 'retired' => 0, 'ids' => $ids, 'total' => $total];
        $next = [$version => $entry];
        foreach ($history as $id => $old) {
            if ($id === $version || !is_array($old) || count($next) >= self::VERSIONS) {
                continue;
            }
            $old['retired'] = $old['retired'] ?? 0 ?: $now;
            if (
                $old['retired'] + self::GRACE > $now &&
                ($ttl === null || ($old['created'] ?? 0) + $ttl + self::GRACE > $now)
            ) {
                $next[$id] = $old;
            }
        }
        $stored =
            $metrics['lockAcquired'] && self::current($key, $metrics) && self::persist($key, $ttl, $next);
        return $entry + [
            'version' => $stored ? $version : null,
            'status' => $stored ? 'miss' : 'unavailable',
        ];
    }

    public static function retire(string $key, ?int $ttl, string $version): void
    {
        $history = self::history($key, $ttl);
        if (array_key_first($history) === $version && empty($history[$version]['retired'])) {
            $history[$version]['retired'] = time();
            self::persist($key, $ttl, $history);
        }
    }

    public static function read(string $key, ?int $ttl, int $limit, int $grace = 0): ?array
    {
        try {
            $entry = json_decode(
                (string) dle_cache(
                    self::prefix($key),
                    $key,
                    true,
                    $ttl === null ? false : ceil(($ttl + SelectionLock::STALE) / 60) . 'm',
                ),
                true,
            );
        } catch (\Throwable) {
            return null;
        }
        $ids = $entry['ids'] ?? null;
        $until = $entry['until'] ?? null;
        if (
            ($entry['version'] ?? null) !== 1 ||
            !is_int($until) ||
            ($ttl === null ? $until !== 0 : $until + $grace <= time() || $until > time() + $ttl) ||
            !is_array($ids) ||
            !$ids ||
            !array_is_list($ids) ||
            count($ids) > $limit
        ) {
            return null;
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) {
                return null;
            }
        }
        return count(array_unique($ids)) === count($ids) ? $ids : null;
    }

    public static function write(string $key, array $ids, ?int $ttl): void
    {
        $entry = [
            'version' => 1,
            'until' => $ttl === null ? 0 : time() + $ttl,
            'ids' => array_map('intval', $ids),
        ];
        try {
            create_cache(
                self::prefix($key),
                json_encode($entry),
                $key,
                true,
                $ttl === null ? false : max(1, ceil(($ttl + SelectionLock::STALE) / 60)) . 'm',
            );
        } catch (\Throwable) {
            /* A transient cache failure must not suppress the block. */
        }
    }
}
