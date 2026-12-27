<?php
declare(strict_types=1);
namespace BlockPro;
defined('DATALIFEENGINE') || exit();

final class TemplateHelpers
{
    public static function category($id, string $key = 'name', int $parent = 0): string
    {
        $cats = $GLOBALS['cat_info'] ?? [];
        $id = (int) $id;
        if ($parent) {
            $id = (int) ($cats[$id]['parentid'] ?? 0);
        }
        if (!$id || !isset($cats[$id])) {
            return '';
        }
        $cat = $cats[$id];
        return match ($key) {
            'id' => (string) $id,
            'url' => \DLEUrl::BuildUrl('category', ['category' => get_url($id)]),
            'icon' => self::safeImage(
                str_replace(
                    '{THEME}',
                    rtrim($GLOBALS['config']['http_home_url'], '/') .
                        '/templates/' .
                        $GLOBALS['config']['skin'],
                    $cat['icon'] ?? '',
                ),
            ),
            'description' => strip_tags($cat['descr'] ?? ''),
            default => html_entity_decode($cat['name'] ?? '', ENT_QUOTES, 'UTF-8'),
        };
    }

    private static function safeImage(string $s): string
    {
        return preg_match('~^(?:https?://|/(?!/)|uploads/)[^\s\\\\]+$~iD', $s) ? $s : '';
    }

    public static function avatar(array $author): string
    {
        $photo = trim($author['foto'] ?? '');
        $base = rtrim($GLOBALS['config']['http_home_url'], '/');
        if ($url = self::safeImage($photo)) {
            return $url;
        }
        if (preg_match('~^[\w.-]+\.(?:png|webp|gif|jpe?g|avif)$~iD', $photo)) {
            return $base . '/uploads/fotos/' . $photo;
        }
        return $base . '/templates/' . $GLOBALS['config']['skin'] . '/dleimages/noavatar.png';
    }

    public static function field(array $item, string $name): array
    {
        $v = $item['xfields'][$name] ?? null;
        if ($v === null || $v === '') {
            return [];
        }
        return is_array($v) && array_is_list($v) ? $v : [$v];
    }

    public static function relative(int $ts): string
    {
        $now = $GLOBALS['_TIME'] ?? time();
        $delta = abs($ts - $now);
        if ($delta < 60) {
            return $ts > $now ? 'менее чем через минуту' : 'только что';
        }
        foreach ([86400 => 'дн.', 3600 => 'ч', 60 => 'мин'] as $seconds => $unit) {
            if ($delta >= $seconds) {
                $text = intdiv($delta, $seconds) . ' ' . $unit;
                return $ts > $now ? 'через ' . $text : $text . ' назад';
            }
        }
        return '';
    }

    public static function calendar(int $ts, string $mode = 'long'): string
    {
        $months = explode(
            ' ',
            'января февраля марта апреля мая июня июля августа сентября октября ноября декабря',
        );
        if ($mode === 'day') {
            $now = $GLOBALS['_TIME'] ?? time();
            foreach (
                ['yesterday' => 'Вчера', 'today' => 'Сегодня', 'tomorrow' => 'Завтра']
                as $when => $name
            ) {
                if (date('Ymd', $ts) === date('Ymd', strtotime($when, $now))) {
                    return $name . date(', H:i', $ts);
                }
            }
        }
        return date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . date(' Y', $ts);
    }
}
