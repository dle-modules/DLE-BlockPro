<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Context
{
    public static function current(): array
    {
        global $dle_module, $category_id, $newsid, $_CLOUDSTAG;
        return array_filter(
            [
                'ids' => $dle_module === 'showfull' ? (int) ($newsid ?? ($_GET['newsid'] ?? 0)) : 0,
                'categories' => (int) $category_id,
                'authors' => $dle_module === 'userinfo' ? $_GET['user'] ?? null : null,
                'symbols' => $dle_module === 'catalog' ? $_GET['catalog'] ?? null : null,
                'tags' => $dle_module === 'tags' ? $_CLOUDSTAG ?? null : null,
            ],
            fn($v) => is_scalar($v) && ($v || $v === '0'),
        );
    }

    public static function resolve(array $input, array $ctx): array
    {
        if (!empty($ctx['ids']) && preg_match('/"this"|:this"/', json_encode($input))) {
            $source = Options::parse(['ids' => (string) $ctx['ids'], 'limit' => '1']);
            [$rows] = NewsQuery::fetch($source, true);
            Options::check(isset($rows[0]), 'this');
            $row = $rows[0];
            $ctx['authors'] = $row['autor'];
            $ctx['tags'] = array_filter(array_map('trim', explode(',', $row['tags'])), 'strlen');
            $ctx['xfields'] = BlockData::fields($row);
        }
        return Options::parse($input, $ctx);
    }
}
