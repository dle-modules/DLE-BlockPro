<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Options
{
    const ENUM = [
        'order' => ['desc', 'asc'],
        'main' => ['any', 'only', 'without'],
        'fixed' => ['any', 'only', 'without', 'first'],
        'categoryMode' => ['any', 'all', 'only'],
        'future' => ['0', '1'],
        'period' => ['', 'today', 'yesterday'],
        'countMode' => ['auto', 'limited'],
        'nav' => ['0', '1', 'pages', 'more', 'infinite'],
        'subCategories' => ['0', '1'],
        'excludeSubCategories' => ['0', '1'],
    ];
    const RANGE = [
        'limit' => [10, 1, 50],
        'offset' => [0, 0, 5000],
        'page' => [1, 1, 100],
        'ttl' => [null, 0, 3600],
        'comments' => [0, 0, 50],
        'dayCount' => [0, 1, 3650],
        'days' => [0, 1, 3650],
        'related' => [0, 1, 2147483647],
    ];
    const SORT = [
        'top',
        'date',
        'id',
        'views',
        'rating',
        'comments',
        'votes',
        'title',
        'author',
        'symbol',
        'editdate',
        'download',
        'hit',
        'random',
        'ids',
    ];
    const LISTS = ['ids', 'categories', 'tags', 'authors', 'symbols'];
    const NUMBER = [
        'views',
        'rating',
        'comments',
        'votes',
        'user',
        'fixed',
        'main',
        'allowComments',
        'allowRate',
        'noIndex',
    ];

    public static function defaults(): array
    {
        $o = ['template' => 'default', 'sort' => 'top', 'from' => '', 'to' => '', 'where' => [], 'any' => []];
        foreach (self::ENUM + self::RANGE as $key => $values) {
            $o[$key] = $values[0];
        }
        foreach (self::LISTS as $key) {
            $o[$key] = $o['exclude' . ucfirst($key)] = [];
        }
        return $o;
    }

    public static function check(bool $ok, string $key): void
    {
        if (!$ok) {
            throw new \InvalidArgumentException("Проверьте параметр $key");
        }
    }

    public static function query(string $query): array
    {
        if ($query === '') {
            return [];
        }
        self::check(strlen($query) <= 8192 && !preg_match('/%(?![a-f0-9]{2})/i', $query), 'include');
        $out = [];
        foreach (explode('&', $query) as $pair) {
            [$key, $value] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']);
            self::check(
                $value !== '' && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0"),
                $key,
            );
            if (in_array($key, ['where[]', 'any[]'], true)) {
                $out[substr($key, 0, -2)][] = $value;
            } else {
                self::check(!isset($out[$key]) && !in_array($key, ['where', 'any']), $key);
                $out[$key] = $value;
            }
        }
        return $out;
    }

    private static function values(string $key, string $value, array $ctx): array
    {
        $type = lcfirst(preg_replace('/^exclude/', '', $key));
        if ($value === 'this') {
            self::check(!empty($ctx[$type]) || ($ctx[$type] ?? null) === '0', $key . '=this');
            $items = (array) $ctx[$type];
        } else {
            $items = explode(',', $value);
        }
        $result = [];
        foreach ($items as $item) {
            $item = trim((string) $item);
            self::check($item !== '', $key);
            if (in_array($type, ['ids', 'categories'])) {
                self::check((bool) preg_match('/^([1-9]\d{0,9})(?:-([1-9]\d{0,9}))?$/D', $item, $m), $key);
                $a = (int) $m[1];
                $b = (int) ($m[2] ?? $a);
                self::check($a <= $b && $b <= 2147483647 && $b - $a < 100, $key);
                for ($i = $a; $i <= $b; $i++) {
                    $result[$i] = $i;
                }
            } else {
                if ($value !== 'this') {
                    $item = preg_replace('/^literal:/', '', $item);
                }
                self::check($item !== '', $key);
                $result[] = $item;
            }
            self::check(count($result) <= 100, $key);
        }
        return array_values($result);
    }

    private static function condition(string $text, array $ctx): array
    {
        self::check((bool) preg_match('/^(!?)(xf:[\w-]+|\w+):(\w+)(?::(.*))?$/usD', $text, $m), 'where');
        [, $neg, $name, $op] = $m;
        $xf = str_starts_with($name, 'xf:');
        $numeric = in_array($name, self::NUMBER, true);
        $value = $m[4] ?? '';
        if ($op === 'exist') {
            self::check(!isset($m[4]) && ($xf || in_array($name, ['title', 'story', 'fullStory'])), $name);
            return [$name, $neg ? 'missing' : 'exist', ''];
        }
        $bounds = in_array($op, ['lt', 'lte', 'gt', 'gte']);
        self::check(strlen($value) <= 200, $name);
        $valid = match ($op) {
            'eq', 'ne' => $numeric || $xf || in_array($name, ['title', 'author', 'symbol', 'tag']),
            'contains' => $xf || in_array($name, ['title', 'author', 'symbol']),
            'item', 'notItem' => $xf,
            default => $bounds && ($numeric || $xf),
        };
        self::check(!$neg && $valid && $value !== '', $name);
        if ($xf && $value === 'this') {
            $value = $ctx['xfields'][substr($name, 3)] ?? null;
            self::check(is_scalar($value) && (string) $value !== '', $name . '=this');
        } else {
            $value = preg_replace('/^literal:/', '', $value);
        }
        self::check((string) $value !== '', $name);
        if ($numeric || $bounds) {
            self::check((bool) preg_match('/^-?\d{1,18}(?:\.\d{1,6})?$/D', (string) $value), $name);
        }
        return [$name, $op, (string) $value];
    }

    public static function parse(array $input, array $ctx = []): array
    {
        $o = self::defaults();
        foreach ($input as $k => $v) {
            self::check(is_string($k) && array_key_exists($k, $o), (string) $k);
            if (in_array($k, ['where', 'any'], true)) {
                self::check(is_array($v) && array_is_list($v), $k);
                foreach ($v as $c) {
                    $o[$k][] = self::condition($c, $ctx);
                }
                continue;
            }
            self::check(is_string($v) && $v !== '', $k);
            if ($k === 'related' && $v === 'this') {
                $v = (string) ($ctx['ids'] ?? '');
            }
            if (isset(self::RANGE[$k])) {
                [, $min, $max] = self::RANGE[$k];
                self::check(ctype_digit($v) && $v >= $min && $v <= $max, $k);
                $v = (int) $v;
            } elseif (isset(self::ENUM[$k])) {
                self::check(in_array($v, self::ENUM[$k], true), $k);
            } elseif (is_array($o[$k])) {
                $v = self::values($k, $v, $ctx);
            } elseif ($k === 'template') {
                self::check((bool) preg_match('/^[\w-]+$/uD', $v), $k);
            } elseif ($k === 'sort') {
                self::check(in_array($v, self::SORT, true) || preg_match('/^xf(num)?:[\w-]+$/uD', $v), $k);
            } else {
                $date = \DateTimeImmutable::createFromFormat('!d-m-Y', $v);
                self::check($date && $date->format('d-m-Y') === $v && $date->format('Y') >= 1000, $k);
                $v = $date->format('Y-m-d');
            }
            $o[$k] = $v;
        }
        self::check(count($o['where']) + count($o['any']) <= 12, 'where/any');
        self::check(
            (int) !!$o['days'] + (int) !!$o['period'] + (int) ($o['from'] || $o['to']) <= 1,
            'period',
        );
        self::check($o['dayCount'] <= $o['days'], 'dayCount');
        self::check(!$o['future'] || $o['period'] !== 'yesterday', 'future');
        self::check(!$o['to'] || $o['from'] <= $o['to'], 'from/to');
        if ($o['period']) {
            $o['from'] = $o['to'] = date('Y-m-d', strtotime($o['period'], $GLOBALS['_TIME'] ?? time()));
        }
        self::check(!$o['comments'] || $o['limit'] === 1, 'comments');
        self::check($o['nav'] || $o['page'] === 1, 'page');
        self::check($o['countMode'] === 'auto' || $o['nav'] === 'pages', 'countMode');
        self::check(!$o['nav'] || $o['sort'] !== 'random', 'random');
        self::check($o['sort'] !== 'ids' || !empty($o['ids']), 'ids');
        self::check(!$o['related'] || (!isset($input['sort']) && !$o['ids']), 'related');
        if ($o['related'] || in_array($o['sort'], ['ids', 'random'])) {
            self::check(!isset($input['order']) && $o['fixed'] !== 'first', 'order/fixed');
        }
        self::check(!isset($input['subCategories']) || !empty($o['categories']), 'subCategories');
        self::check(
            !isset($input['excludeSubCategories']) || !empty($o['excludeCategories']),
            'excludeSubCategories',
        );
        self::check(
            !$o['subCategories'] || ($o['categories'] && $o['categoryMode'] === 'any'),
            'subCategories',
        );
        self::check(!$o['excludeSubCategories'] || !empty($o['excludeCategories']), 'excludeSubCategories');
        self::check(
            match ($o['categoryMode']) {
                'only' => count($o['categories']) === 1,
                'all' => !!$o['categories'],
                default => true,
            },
            'categoryMode',
        );
        return $o;
    }
}
