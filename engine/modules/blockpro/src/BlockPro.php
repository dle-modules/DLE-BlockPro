<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class BlockPro
{
    public static function run(
        array $input,
        ?array $ctx = null,
        bool $preview = false,
        string $key = '',
        ?string $route = null,
        ?array $fragment = null,
        ?string $version = null,
        bool $testCache = false,
    ): array {
        global $config, $db;
        static $script = false;
        $queries = $db->query_num;
        $t = [hrtime(true)];
        $ctx ??= Context::current();
        $o = Context::resolve($input, $ctx);
        if (!$preview && !$key && $o['nav']) {
            $page = $_GET[Navigation::param($o)] ?? null;
            if (is_string($page) && ctype_digit($page) && $page >= 1 && $page <= 100) {
                $o['page'] = (int) $page;
                $candidate = $_GET[str_replace('bp_page_', 'bp_ver_', Navigation::param($o))] ?? '';
                if (is_string($candidate) && preg_match('/^[a-f0-9]{24}$/D', $candidate)) {
                    $version = $candidate;
                }
            }
        }
        $t[] = hrtime(true);
        $expired = false;
        try {
            [$rows, $more, $hit, $total, $cache] = NewsQuery::fetch(
                $o,
                $preview && !$testCache,
                requested: $version,
                diagnostic: $preview,
            );
        } catch (\UnderflowException $error) {
            if ($key) {
                throw $error;
            }
            // A full GET replaces the whole list; never append a different version over AJAX.
            $expired = true;
            [$rows, $more, $hit, $total, $cache] = NewsQuery::fetch($o);
        }
        $version = $cache['version'] ?? null;
        $t[] = hrtime(true);
        $data = new BlockData($rows, $o['comments']);
        $pagination = Navigation::state(
            $o,
            count($rows),
            $more,
            $total,
            $route ?? ($preview ? '/' : $_SERVER['REQUEST_URI'] ?? '/'),
            $version,
        );
        $t[] = hrtime(true);
        $html = Renderer::render($data, $o, $pagination, $preview ? $fragment : null);
        $t[] = hrtime(true);
        if ($expired) {
            $html = '<p role="status">Список обновился. Показана актуальная страница.</p>' . $html;
        }
        $timings = [];
        foreach (['context', 'selection', 'data', 'fenom'] as $i => $phase) {
            $timings[$phase] = round(($t[$i + 1] - $t[$i]) / 1e6, 3);
        }
        if (!$preview && $o['nav'] && $config['allow_cache'] && ($key || $more || $pagination['prev'])) {
            $ajax = $key !== '';
            if (!$ajax) {
                $key = NavigationCache::save($input, $ctx, $version);
            }
        } else {
            $key = '';
        }
        if ($key !== '') {
            $base = htmlspecialchars(rtrim($config['http_home_url'], '/'), ENT_QUOTES);
            $mode = $pagination['mode'];
            $html = "<section data-blockpro=\"$key\" data-mode=\"$mode\" data-endpoint=\"$base/index.php?controller=ajax&amp;mod=blockpro\">$html</section>";
            if (!$ajax && !$script) {
                $html .= "<script defer src=\"$base/public/blockpro/pages.js\"></script>";
                $script = true;
            }
        }
        return compact('html', 'pagination', 'timings', 'hit', 'cache') + [
            'ids' => array_column($data->list, 'id'),
            'options' => $o,
            'queries' => $db->query_num - $queries,
        ];
    }
}
