<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Renderer
{
    private static array $engines = [];
    private static array $stack = [];

    private static function engine(string $skin): \Fenom
    {
        $source = new Templates($skin);
        $key = hash('sha256', serialize([ROOT_DIR, $skin, $source->sources, '7.0.0']));
        $dir = sys_get_temp_dir() . '/blockpro-' . $key;
        if (
            is_link($dir) ||
            (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) ||
            (function_exists('posix_geteuid') &&
                (fileowner($dir) !== posix_geteuid() || fileperms($dir) & 0022))
        ) {
            throw new \RuntimeException('Недоступен каталог компиляции');
        }
        $f = \Fenom::factory(
            $source,
            $dir,
            \Fenom::AUTO_ESCAPE |
                \Fenom::AUTO_RELOAD |
                \Fenom::DENY_ACCESSOR |
                \Fenom::DENY_NATIVE_FUNCS |
                \Fenom::DENY_PHP_CALLS |
                \Fenom::DENY_METHODS,
        );
        $f->setCompileId($source->fingerprint());
        $plain = fn($s) => trim(html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8'));
        $group = static function ($list, $key, $format = null) {
            $out = [];
            foreach ($list as $item) {
                $out[$format ? date($format, $item[$key]) : $item[$key]][] = $item;
            }
            return $out;
        };
        $modifiers = [
            'category' => [TemplateHelpers::class, 'category'],
            'avatar' => [TemplateHelpers::class, 'avatar'],
            'fieldImage' => fn($item, $key, $index) => TemplateHelpers::field($item, $key)[$index] ?? [
                'url' => '',
                'thumb' => '',
                'medium' => '',
                'alt' => '',
            ],
            'fieldValues' => [TemplateHelpers::class, 'field'],
            'fieldText' => fn($item, $key) => implode(
                ', ',
                array_filter(TemplateHelpers::field($item, $key), 'is_scalar'),
            ),
            'calendar' => [TemplateHelpers::class, 'calendar'],
            'relative' => [TemplateHelpers::class, 'relative'],
            'profileUrl' => fn($name) => \DLEUrl::BuildUrl('user', ['user' => urlencode($name)]),
            'tagUrl' => fn($name) => \DLEUrl::BuildUrl('tags', ['tag' => rawurlencode(mb_strtolower($name))]),
            'fallback' => fn($value, $alt) => $value === null || $value === '' ? $alt : $value,
            'author' => fn($item) => end(self::$stack)->author($item),
            'fullStory' => fn($item) => end(self::$stack)->fullStory($item),
            'plain' => $plain,
            'excerpt' => fn($s, $n = 160, $suffix = '…') => mb_strimwidth($plain($s), 0, $n, $suffix),
            'limit' => fn($s, $n) => is_array($s) ? array_slice($s, 0, $n) : mb_substr($s, 0, $n),
            'words' => fn($s, $n) => implode(' ', array_slice(preg_split('/\s+/u', $plain($s)), 0, $n)),
            'sentence' => fn($s) => preg_split('/(?<=[.!?])\s+/u', $plain($s))[0],
            'dateFormat' => fn($ts, $format = 'd.m.Y') => date($format, $ts),
            'timeAgo' => fn($ts) => max(0, (int) ((time() - $ts) / 60)) . ' мин назад',
            'declension' => fn($n, $one, $few, $many) => abs((int) $n) % 100 >= 11 &&
            abs((int) $n) % 100 <= 14
                ? $many
                : match (abs((int) $n) % 10) {
                    1 => $one,
                    2, 3, 4 => $few,
                    default => $many,
                },
            'isNumeric' => 'is_numeric',
            'number' => fn($v, $digits = 0) => is_numeric($v)
                ? number_format((float) $v, $digits, ',', ' ')
                : '',
            'image' => fn($s, $i = 0) => Images::images($s)[$i] ?? '',
            'images' => [Images::class, 'images'],
            'resize' => [Images::class, 'resize'],
            'groupBy' => $group,
            'groupByDate' => fn($a, $fmt = 'Y-m-d') => $group($a, 'date', $fmt),
            'chunk' => 'array_chunk',
            'pluck' => 'array_column',
            'json' => fn($v) => json_encode($v, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE),
            'jsonDecode' => fn($s) => json_decode($s, true),
        ];
        foreach ($modifiers as $name => $handler) {
            $f->addModifier($name, $handler);
        }
        return $f;
    }

    public static function render(
        BlockData $data,
        array $o,
        array $pagination,
        ?array $fragment = null,
    ): string {
        global $config, $member_id;
        $skin = $config['skin'];
        $engine = self::$engines[$skin] ??= self::engine($skin);
        $level = ob_get_level();
        self::$stack[] = $data;
        try {
            $vars = [
                'list' => $data->list,
                'pagination' => $pagination,
                'block' => $o,
                'site' => [
                    'url' => $config['http_home_url'],
                    'title' => $config['home_title'] ?? '',
                    'skin' => $skin,
                ],
                'user' => [
                    'id' => (int) ($member_id['user_id'] ?? 0),
                    'group' => (int) $member_id['user_group'],
                    'name' => $member_id['name'] ?? '',
                ],
            ];
            if ($fragment !== null) {
                $template = $engine->compileCode($fragment['code']);
                if (!$fragment['whole']) {
                    if (!$data->list) {
                        return '';
                    }
                    $vars[$fragment['variable']] = $data->list[0];
                }
                return $template->fetch($vars);
            }
            return $engine->fetch($o['template'] . '.tpl', $vars);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            array_pop(self::$stack);
        }
    }
}
