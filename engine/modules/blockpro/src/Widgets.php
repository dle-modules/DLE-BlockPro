<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Widgets
{
    private static function selection(string $line): array
    {
        Options::check(
            (bool) preg_match(
                '~^\{include file="engine/modules/blockpro\.php(?:\?([^"]+))?"\}$~D',
                $line,
                $m,
            ),
            'include',
        );
        $o = Options::parse(Options::query($m[1] ?? ''));
        Options::check(!$o['future'], 'future');
        return $o;
    }

    // Only the authenticated, CSRF-checked admin route calls this method.
    public static function manage(array $post): array
    {
        global $db;
        $table = PREFIX . '_bp7_widgets';
        $action = $post['operation'] ?? 'list';
        if ($action === 'create') {
            $title = trim($post['title'] ?? '');
            Options::check($title !== '' && mb_strlen($title) <= 120, 'title');
            $line = trim($post['includeLine'] ?? '');
            self::selection($line);
            $id = bin2hex(random_bytes(16));
            $db->query(
                "INSERT INTO $table (id,title,params) VALUES ('$id'," .
                    Database::quote($title) .
                    ',' .
                    Database::quote($line) .
                    ')',
            );
        } elseif ($action !== 'list') {
            $id = $post['id'] ?? '';
            Options::check(is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id), 'id');
            $sql = match ($action) {
                'publish' => "UPDATE $table SET published=1",
                'hide' => "UPDATE $table SET published=0",
                'delete' => "DELETE FROM $table",
                default => throw new \InvalidArgumentException('Неизвестная операция'),
            };
            $db->query("$sql WHERE id='$id'");
        }
        return [
            'items' =>
                $db->super_query(
                    "SELECT id,title,params,published FROM $table ORDER BY created_at DESC,id",
                    true,
                    false,
                ) ?:
                [],
        ];
    }

    public static function output(string $id, string $format): void
    {
        global $db, $config, $member_id, $is_logged, $is_loged_in, $user_group;
        Options::check(
            preg_match('/^[a-f0-9]{32}$/D', $id) && in_array($format, ['html', 'rss', 'js'], true),
            'widget',
        );
        $widget = $db->super_query(
            'SELECT title,params FROM ' . PREFIX . "_bp7_widgets WHERE id='$id' AND published=1",
            false,
            false,
        );
        Options::check(!empty($widget) && isset($user_group[5]), 'widget');
        $base = rtrim($config['http_home_url'], '/') . '/';
        Options::check((bool) preg_match('~^https?://~i', $base), 'url');
        if ($format === 'js') {
            header('Content-Type: application/javascript; charset=utf-8');
            $src = json_encode(
                $base . 'index.php?controller=ajax&mod=blockpro&widget=' . $id,
                JSON_HEX_TAG | JSON_THROW_ON_ERROR,
            );
            echo "(()=>{const f=document.createElement('iframe');f.title='BlockPro';f.src=$src;f.style.width='100%';const s=document.currentScript;if(s.closest('head')){if(document.body)document.body.append(f);else document.addEventListener('DOMContentLoaded',()=>document.body.append(f),{once:true})}else s.replaceWith(f)})();";
            return;
        }
        // Never inherit a signed-in visitor's permissions, even for same-origin embeds.
        $before = [$member_id, $is_logged, $is_loged_in];
        try {
            $member_id = ['user_group' => 5, 'user_id' => 0, 'name' => ''];
            $is_logged = $is_loged_in = false;
            $o = self::selection($widget['params']);
            [$rows] = NewsQuery::fetch($o);
        } finally {
            [$member_id, $is_logged, $is_loged_in] = $before;
        }
        $rss = $format === 'rss';
        Options::check(!$rss || !empty($config['allow_rss']), 'rss');
        $escape = static fn(string $text) => htmlspecialchars(
            $text,
            ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED,
            'UTF-8',
        );
        $title = $escape($widget['title']);
        $out = $rss
            ? '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>' .
                $title .
                '</title><link>' .
                $escape($base) .
                '</link><description>' .
                $title .
                '</description>'
            : '<!doctype html><meta charset="UTF-8"><title>' . $title . '</title><ul>';
        foreach ($rows as $row) {
            if ($rss) {
                if (empty($row['allow_rss'])) {
                    continue;
                }
                foreach (explode(',', $row['category']) as $cat) {
                    if ((int) $cat && empty($GLOBALS['cat_info'][(int) $cat]['allow_rss'])) {
                        continue 2;
                    }
                }
            }
            $url = $escape($base . 'index.php?newsid=' . (int) $row['id']);
            $name = $escape(html_entity_decode(strip_tags($row['title']), ENT_QUOTES, 'UTF-8'));
            $out .= $rss
                ? "<item><title>$name</title><link>$url</link></item>"
                : '<li><a target="_blank" rel="noopener noreferrer" href="' .
                    $url .
                    '">' .
                    $name .
                    '</a></li>';
        }
        header("Content-Security-Policy: default-src 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: ' . ($rss ? 'application/rss+xml' : 'text/html') . '; charset=utf-8');
        echo $out . ($rss ? '</channel></rss>' : '</ul>');
    }
}
