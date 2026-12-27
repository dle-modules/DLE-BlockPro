<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

// Loaded independently of Fenom, including in the admin and cron bootstraps.
final class CacheInvalidation
{
    public static function setMode(string $mode): array
    {
        if (
            !defined('DLELanguage::BP7_CACHE_MATCH') ||
            !in_array($mode, ['smart', 'native', 'clear'], true)
        ) {
            throw new \InvalidArgumentException('Проверьте установку XML-плагина BlockPro');
        }
        $file = ENGINE_DIR . '/data/blockpro.native';
        if ($mode === 'native') {
            $ok = is_file($file) || @file_put_contents($file, '1', LOCK_EX) !== false;
        } elseif ($mode === 'clear') {
            $ok = true;
        } else {
            $ok = !is_file($file) || @unlink($file);
        }
        if (!$ok) {
            throw new \InvalidArgumentException('Проверьте права записи в engine/data');
        }
        clear_cache(['news_bp7_']);
        return ['smart' => self::enabled()];
    }

    private const FLAGS = [
        'publication' => 1,
        'access' => 2,
        'date' => 4,
        'category' => 8,
        'author' => 16,
        'title' => 32,
        'symbol' => 64,
        'tag' => 128,
        'xfields' => 256,
        'rating' => 512,
        'votes' => 1024,
        'views' => 2048,
        'comments' => 4096,
        'fixed' => 8192,
        'main' => 16384,
        'editdate' => 32768,
        'user' => 65536,
        'allowComments' => 131072,
        'allowRate' => 262144,
        'noIndex' => 524288,
        'story' => 1048576,
        'fullStory' => 2097152,
        'download' => 4194304,
    ];
    private const ALL = 0x7fffff;
    private const HARD = 15;

    public static function enabled(): bool
    {
        return defined('DLELanguage::BP7_CACHE_MATCH') && !is_file(ENGINE_DIR . '/data/blockpro.native');
    }

    private static function flag(string $name): int
    {
        if (str_starts_with($name, 'xf:') || str_starts_with($name, 'xfnum:')) {
            return self::FLAGS['xfields'];
        }
        return self::FLAGS[$name] ?? self::ALL;
    }

    public static function dependencies(array $o): int
    {
        $mask = self::HARD;
        $mask |= match ($o['sort']) {
            'top', 'hit' => self::FLAGS['rating'] | self::FLAGS['comments'] | self::FLAGS['views'],
            'id', 'ids' => 0,
            default => self::flag($o['sort']),
        };
        foreach (['authors' => 'author', 'tags' => 'tag', 'symbols' => 'symbol'] as $k => $field) {
            if ($o[$k] || $o['exclude' . ucfirst($k)]) {
                $mask |= self::flag($field);
            }
        }
        foreach (['fixed', 'main'] as $k) {
            if ($o[$k] !== 'any') {
                $mask |= self::flag($k);
            }
        }
        foreach (['where', 'any'] as $k) {
            foreach ($o[$k] as [$name]) {
                $mask |= self::flag($name);
            }
        }
        return $mask;
    }

    public static function names(int $mask): array
    {
        return array_keys(array_filter(self::FLAGS, static fn($bit) => ($bit & $mask) !== 0));
    }

    // Only the specific clear_cache call carries this marker. No global state leaks into nested calls.
    public static function areas(array $areas, array $fields): array
    {
        $area = in_array('news_', $areas, true) ? 'news_' : 'news_bp7_';
        if (!self::enabled() || !in_array($area, $areas, true)) {
            return $areas;
        }
        $changed = 0;
        foreach ($fields as $field) {
            $changed |= self::flag($field);
        }
        if (!($changed & self::HARD)) {
            // Repeat an existing prefix. DLE must never see a new foreign prefix.
            $areas['bp7_event_' . dechex($changed)] = $area;
        }
        return $areas;
    }

    public static function preserve(string $key, array $areas): bool
    {
        if (
            !preg_match('/^bp7_event_([0-9a-f]{1,6})$/D', (string) array_key_last($areas), $event) ||
            !self::enabled() ||
            !preg_match('/^news_bp7_v2_([0-9a-f]{6})_/D', $key, $selection)
        ) {
            return false;
        }
        $mask = hexdec($selection[1]);
        return ($mask & self::HARD) === self::HARD && ($mask & hexdec($event[1])) === 0;
    }

    // Caller supplies the complete set of changed selection fields. Unknown changes invalidate all.
    public static function invalidate(array $fields = ['publication'], array|string|null $scope = null): void
    {
        clear_cache(self::areas(['news_bp7_'], $fields ?: ['publication']), $scope);
    }

    public static function capture(int $id, bool $lock = true): ?array
    {
        if (!self::enabled() || $id < 1) {
            return null;
        }
        global $db;
        $p = PREFIX;
        $errors = count($db->query_errors_list);
        try {
            $rows = $db->super_query(
                "SELECT p.id,p.approve,p.category,p.date,p.autor AS author,
                p.title,p.symbol,p.fixed,p.allow_main AS main,p.allow_comm AS allowComments,
                p.comm_num AS comments,p.tags AS tag,SHA2(p.xfields,256) AS xfields,
                SHA2(p.short_story,256) AS story,SHA2(p.full_story,256) AS fullStory,
                e.access,e.need_pass,e.allowed_country,e.not_allowed_country,e.editdate,
                e.user_id AS user,e.allow_rate AS allowRate,e.disable_index AS noIndex,
                e.rating,e.vote_num AS votes,e.news_read AS views
                FROM {$p}_post p JOIN {$p}_post_extras e ON e.news_id=p.id WHERE p.id=$id" .
                    ($lock ? ' FOR UPDATE' : ''),
                true,
                false,
            );
            if (!is_array($rows) || count($rows) !== 1) {
                return null;
            }
            $state = $rows[0];
            $langs = $db->super_query(
                "SELECT language,title,SHA2(short_story,256) AS story,
                SHA2(full_story,256) AS fullStory,SHA2(xfields,256) AS xfields,tags AS tag
                FROM {$p}_post_lang WHERE news_id=$id ORDER BY language",
                true,
                false,
            );
            if (!is_array($langs)) {
                return null;
            }
            $tags = $db->super_query("SELECT tag FROM {$p}_tags WHERE news_id=$id ORDER BY tag", true, false);
            $translated = $db->super_query(
                "SELECT language,tag FROM {$p}_tags_lang WHERE news_id=$id ORDER BY language,tag",
                true,
                false,
            );
            $stats = $db->super_query(
                "SELECT language,rating,vote_num AS votes,news_read AS views,comm_num AS comments FROM {$p}_post_stats WHERE news_id=$id ORDER BY language",
                true,
                false,
            );
            $downloads = $db->super_query(
                "SELECT SUM(dcount) AS downloads FROM {$p}_files WHERE news_id=$id",
                false,
                false,
            );
            if (
                !is_array($tags) ||
                !is_array($translated) ||
                !is_array($stats) ||
                !$downloads ||
                count($db->query_errors_list) !== $errors
            ) {
                return null;
            }
            $state['download'] = $downloads['downloads'];
            foreach (['rating', 'votes', 'views', 'comments'] as $field) {
                $state[$field] = [$state[$field], array_column($stats, $field, 'language')];
            }
            $state['tag'] = [$state['tag'], $tags, $translated];
            foreach (['title', 'story', 'fullStory', 'xfields', 'tag'] as $field) {
                $state[$field] = [$state[$field], array_column($langs, $field, 'language')];
            }
            return $state;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function edited(array $areas, ?array $before, int $id): array
    {
        if (!$before || (int) $before['id'] !== $id || !($after = self::capture($id, false))) {
            return $areas;
        }
        $changed = [];
        foreach ($before as $name => $value) {
            if ($after[$name] !== $value) {
                $changed[] = $name;
            }
        }
        return self::areas($areas, $changed);
    }
}
