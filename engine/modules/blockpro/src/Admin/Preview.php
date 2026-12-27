<?php
declare(strict_types=1);
namespace BlockPro\Admin;
use BlockPro\{Options, BlockPro, Templates};

defined('DATALIFEENGINE') || exit();

final class Preview
{
    private static function clean(\DOMNode $node, bool $images = false): string
    {
        if ($node instanceof \DOMText) {
            return htmlspecialchars($node->nodeValue, ENT_QUOTES);
        }
        $tag = $node->nodeName;
        if (in_array($tag, ['script', 'style', 'iframe', 'svg', 'object', 'form', 'template', 'math'])) {
            return '';
        }
        if ($tag === 'img') {
            $alt = htmlspecialchars($node->getAttribute('alt'), ENT_QUOTES);
            $src = $node->getAttribute('src');
            $base = rtrim($GLOBALS['config']['http_home_url'], '/');
            if (str_starts_with($src, $base . '/')) {
                $src = substr($src, strlen($base));
            }
            if (
                $images &&
                !str_contains($src, '..') &&
                preg_match(
                    '~^/(?:uploads/(?:posts|fotos)/[\w./-]+\.(?:png|webp|gif|jpe?g)|public/blockpro/empty\.svg|templates/[\w-]+/dleimages/noavatar\.png)$~iD',
                    $src,
                )
            ) {
                return '<img src="' . htmlspecialchars($base . $src, ENT_QUOTES) . '" alt="' . $alt . '">';
            }
            return $alt;
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::clean($child, $images);
        }
        return in_array($tag, [
            'article',
            'section',
            'div',
            'p',
            'strong',
            'em',
            'span',
            'b',
            'i',
            'br',
            'ul',
            'li',
            'ol',
            'h2',
            'h3',
            'time',
            'nav',
        ])
            ? "<$tag>$text</$tag>"
            : $text;
    }

    // Explain the exact server-generated SELECT, including cold-cache queries.
    // Never accept SQL from a request, or run the block twice to reproduce its plan.
    private static function explain(string $query): ?array
    {
        if (!preg_match('/^\s*SELECT\b/i', $query)) {
            return null;
        }
        try {
            return $GLOBALS['db']->super_query('EXPLAIN ' . $query, true, false, false) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    public static function run(array $post, ?array $fragment = null): array
    {
        $line = $post['includeLine'] ?? '';
        Options::check(
            is_string($line) &&
                preg_match(
                    '~^\{include file="engine/modules/blockpro\.php(?:\?([^"]+))?"\}$~D',
                    trim($line),
                    $m,
                ),
            'include',
        );
        $ctx = json_decode($post['previewContext'] ?? '{}', true, 4);
        Options::check(is_array($ctx) && !array_diff_key($ctx, array_flip(Options::LISTS)), 'this');
        foreach ($ctx as $v) {
            Options::check(is_string($v) && strlen($v) <= 256, 'this');
        }
        foreach (['ids', 'categories'] as $k) {
            if (isset($ctx[$k])) {
                Options::check(ctype_digit($ctx[$k]) && (int) $ctx[$k] > 0, $k);
            }
        }
        $input = Options::query($m[1] ?? '');
        foreach (['ids', 'excludeIds', 'related', 'categories', 'excludeCategories'] as $k) {
            $type = str_contains(strtolower($k), 'categories') ? 'categories' : 'ids';
            if (($input[$k] ?? '') === ($type === 'ids' ? '{news-id}' : '{category-id}')) {
                $input[$k] = 'this';
            }
        }
        if ($fragment) {
            if ($fragment['id']) {
                $input = ['ids' => $fragment['id'], 'limit' => '1'];
            }
            if ($fragment['comments']) {
                $input['limit'] = '1';
                $input['comments'] = $fragment['comments'];
            }
            if ($fragment['nav'] !== null) {
                $input['nav'] = $fragment['nav'];
                if ($fragment['nav'] !== 'pages') {
                    unset($input['countMode']);
                }
                unset($input['page']);
            }
        }
        $db = $GLOBALS['db'];
        $offset = count($db->query_list);
        $r = BlockPro::run(
            $input,
            $ctx,
            true,
            fragment: $fragment,
            testCache: !$fragment && ($post['testCache'] ?? '') === '1',
        );
        // Only the block preview needs SQL, never the surrounding admin requests.
        $sql =
            $fragment === null
                ? array_map(
                    static fn($entry) => [
                        'query' => $entry['query'],
                        'plan' => self::explain($entry['query']),
                        'ms' => round($entry['time'] * 1000, 3),
                    ],
                    array_slice($db->query_list, $offset),
                )
                : [];
        $strategy = $r['cache']['sqlStrategy'];
        $count = $r['cache']['count'] ?? ['strategy' => 'none', 'total' => $r['pagination']['total']];
        unset($r['cache']['count']);
        $phases = $r['cache']['phasesMs'] ?? [];
        unset($r['cache']['sqlStrategy'], $r['cache']['phasesMs']);
        $html = $r['html'];
        Options::check(strlen($html) <= 1048576, 'размера HTML (до 1 МиБ)');
        $safe = '';
        if (class_exists(\DOMDocument::class) && $html !== '') {
            $dom = new \DOMDocument();
            if (@$dom->loadHTML('<meta charset="utf-8"><body>' . $html . '</body>', LIBXML_NONET)) {
                $safe = self::clean($dom, $fragment !== null);
            }
        }
        return [
            'template' => $r['options']['template'],
            'page' => $r['pagination']['page'],
            'count' => count($r['ids']),
            'more' => $r['pagination']['hasMore'],
            'theme' => $GLOBALS['config']['skin'],
            'language' => \DLELanguage::Get()['code'] ?? '',
            'audience' => 'admin',
            'renderedHtml' => $html,
            'displayHtml' => $safe,
            'warnings' =>
                $safe !== $html
                    ? ['Для просмотра часть разметки отключена. Полный результат доступен в исходном HTML.']
                    : [],
            'sql' => $sql,
            'metrics' => [
                'ids' => $r['ids'],
                'queries' => $r['queries'],
                'strategy' => $strategy,
                'count' => $count,
                'ms' => $r['timings'] + ['selectionDetails' => $phases],
                'cache' => $r['cache'],
            ],
        ];
    }
}
