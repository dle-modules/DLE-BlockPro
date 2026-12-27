<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class BlockData
{
    private ?array $authors = null;
    private ?array $stories = null;
    public array $list = [];

    public static function clean(string $value): string
    {
        $value = removeHiddenDleBlocks($value);
        return preg_match('/\[hide|<dlehide|\[attachment|<!--dle_hide/i', $value) ? '' : $value;
    }

    public static function fields(array $row): array
    {
        if (!$row['xfields'] && empty($row['lang_xfields'])) {
            return [];
        }
        \DLEXFields::Init();
        $out = [];
        foreach (\DLEXFields::Merge($row['xfields'], $row['lang_xfields'] ?? '') as $name => $value) {
            $field = \DLEXFields::$fields['fields'][$name] ?? null;
            $groups = $field['allow_view_usergroups'] ?? '';
            if (!is_array($groups)) {
                $groups = explode(',', $groups);
            }
            if (!$field || (!empty($groups[0]) && !in_array($GLOBALS['member_id']['user_group'], $groups))) {
                continue;
            }
            $value = self::clean((string) $value);
            if (in_array($field['type'], ['image', 'imagegalery'])) {
                $values = [];
                foreach (explode(chr(1), $value) as $entry) {
                    foreach ($field['type'] === 'imagegalery' ? explode(',', $entry) : [$entry] as $encoded) {
                        $parts = explode('|', $encoded);
                        $alt = in_array(count($parts), [1, 5]) ? '' : array_shift($parts);
                        if (
                            !preg_match('~^[\w./-]+\.(?:png|webp|jpe?g)$~iD', $parts[0]) ||
                            str_contains($parts[0], '..')
                        ) {
                            continue;
                        }
                        $info = get_uploaded_image_info(implode('|', $parts));
                        if ($info->exists) {
                            $values[] = [
                                'url' => $info->url,
                                'alt' => $alt,
                                'thumb' => $info->thumb,
                                'medium' => $info->medium,
                            ];
                        }
                    }
                }
                $out[$name] = count($values) === 1 && $field['type'] === 'image' ? $values[0] : $values;
                continue;
            }
            $out[$name] = str_contains($value, chr(1)) ? explode(chr(1), $value) : $value;
        }
        return $out;
    }

    public function __construct(array $rows, int $comments)
    {
        foreach ($rows as $r) {
            $date = strtotime($r['date']);
            $category = array_map('intval', explode(',', $r['category']));
            $url = \DLEUrl::BuildUrl('showfull', [
                'category' => get_url($r['category']),
                'year' => date('Y', $date),
                'month' => date('m', $date),
                'day' => date('d', $date),
                'news_name' => $r['alt_name'],
                'newsid' => $r['id'],
            ]);
            $item = [
                'id' => (int) $r['id'],
                'url' => $url,
                'date' => $date,
                'slug' => $r['alt_name'],
                'title' => self::clean($r['title']),
                'author' => $r['autor'],
                'authorId' => (int) $r['user_id'],
                'story' => self::clean($r['short_story']),
                'hasFullStory' => (bool) $r['full_story'],
                'categories' => $category,
                'categoryId' => $category[0],
                'tags' => array_values(array_filter(array_map('trim', explode(',', $r['tags'])), 'strlen')),
                'xfields' => self::fields($r),
                'views' => (int) $r['news_read'],
                'rating' => (int) $r['rating'],
                'votesCount' => (int) $r['vote_num'],
                'commentsCount' => (int) $r['comm_num'],
                'isFixed' => (bool) $r['fixed'],
                'isNew' => $date > ($GLOBALS['_TIME'] ?? time()) - 86400,
                'isUpdated' => (int) $r['editdate'] > $date,
                'comments' => [],
            ];
            if ($comments && $r['allow_comm'] && NewsQuery::visible($r, true)) {
                require_once ENGINE_DIR . '/api/api.class.php';
                $items = (new \DLE_API())->take_comments(
                    $item['id'],
                    0,
                    $comments,
                    true,
                    \DLELanguage::Get()['code'] ?? null,
                );
                foreach ($items ?: [] as $c) {
                    $item['comments'][] = [
                        'author' => $c['autor'],
                        'date' => strtotime($c['date']) ?: 0,
                        'text' => self::clean($c['text']),
                    ];
                }
            }
            $this->list[] = $item;
        }
    }

    public function author(array $item): array
    {
        if (!$this->list) {
            return [];
        }
        if ($this->authors === null) {
            $ids = implode(',', array_column($this->list, 'authorId'));
            $rows = $GLOBALS['db']->super_query(
                'SELECT user_id,name,fullname,foto FROM ' . USERPREFIX . "_users WHERE user_id IN ($ids)",
                true,
                false,
            );
            $this->authors = array_column($rows, null, 'user_id');
        }
        return $this->authors[$item['authorId']] ?? [];
    }

    public function fullStory(array $item): string
    {
        if (!$this->list) {
            return '';
        }
        if ($this->stories === null) {
            $ids = implode(',', array_column($this->list, 'id'));
            $n = \DLELanguage::NewsSelect(false, true);
            $rows = $GLOBALS['db']->super_query(
                "SELECT p.id,{$n['full']} FROM " . PREFIX . "_post p {$n['join']} WHERE p.id IN ($ids)",
                true,
                false,
            );
            $this->stories = array_map([self::class, 'clean'], array_column($rows, 'full_story', 'id'));
        }
        return $this->stories[$item['id']] ?? '';
    }
}
