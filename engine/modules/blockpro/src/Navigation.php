<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Navigation
{
    public static function param(array $o): string
    {
        unset($o['page']);
        if (($o['countMode'] ?? 'auto') === 'auto') {
            unset($o['countMode']);
        }
        if (!empty($o['period'])) {
            unset($o['from'], $o['to']);
        }
        return 'bp_page_' . substr(hash('sha256', serialize($o)), 0, 16);
    }

    public static function state(
        array $o,
        int $count,
        bool $more,
        ?int $total,
        string $route,
        ?string $version = null,
    ): array {
        $mode = match ($o['nav']) {
            '0' => 'off',
            '1' => 'arrows',
            default => $o['nav'],
        };
        $page = $o['page'];
        $limited = $mode === 'pages' && $total === null && ($o['countMode'] ?? '') === 'limited';
        $pages = $total === null ? null : min(100, (int) ceil($total / $o['limit']));
        if ($limited) {
            $pages = 100;
        }
        $path = parse_url($route, PHP_URL_PATH) ?: '/';
        if (!preg_match('~^/(?!/)[\w./%+-]*$~uD', $path)) {
            $path = '/';
        }
        parse_str(parse_url($route, PHP_URL_QUERY) ?: '', $params);
        foreach ($params as $key => $v) {
            if (
                !is_string($v) ||
                !preg_match(
                    '/^(bp_(?:page|ver)_[a-f0-9]{16}|do|subaction|newsid|category|cat|cstart|page|news_page|tags|catalog|user|year|month|day|story|xfsearch|lang|filter_\w+)$/D',
                    $key,
                )
            ) {
                unset($params[$key]);
            }
        }
        $param = self::param($o);
        $versionParam = str_replace('bp_page_', 'bp_ver_', $param);
        unset($params[$versionParam]);
        if ($version) {
            $params[$versionParam] = $version;
        }
        $link = fn($n) => ['page' => $n, 'url' => $path . '?' . http_build_query([$param => $n] + $params)];
        $links = [];
        if ($pages) {
            $last = 0;
            for ($n = 1; $n <= $pages; $n++) {
                if ($n !== 1 && $n !== $pages && abs($page - $n) > 2) {
                    continue;
                }
                if ($n - $last === 2) {
                    $links[] = $link($last + 1) + ['type' => 'page', 'current' => false];
                } elseif ($n - $last > 2) {
                    $links[] = ['type' => 'gap'];
                }
                $links[] = $link($n) + ['type' => 'page', 'current' => $page === $n];
                $last = $n;
            }
        }
        return compact('mode', 'page', 'count', 'total', 'pages', 'links') + [
            'enabled' => $mode !== 'off',
            'limit' => $o['limit'],
            'offset' => $o['offset'],
            'truncated' => $limited || $total > 100 * $o['limit'],
            'hasMore' => $more,
            'prev' => $page > 1 ? $link($page - 1) : null,
            'next' => $more ? $link($page + 1) : null,
        ];
    }
}
