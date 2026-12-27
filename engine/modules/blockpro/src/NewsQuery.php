<?php
declare(strict_types=1);

namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class NewsQuery
{
    public static function visible(array $row, bool $comments = false, bool $future = false): bool
    {
        if (function_exists('can_read_news') && function_exists('news_permission')) {
            return can_read_news($row, news_permission($row['access']) ?? [], $comments);
        }
        // The admin bootstrap has its own function set. SQL has already applied
        // publication, category, password, country and group restrictions.
        if (!defined('DLE_ADMIN') || (int) $GLOBALS['member_id']['user_group'] !== 1) {
            return false;
        }
        if ($comments) {
            foreach (explode(',', $row['category']) as $id) {
                if (!empty($GLOBALS['cat_info'][$id]['disable_comments'])) {
                    return false;
                }
            }
        }
        return !empty($row['approve']) &&
            ($future || strtotime($row['date']) <= ($GLOBALS['_TIME'] ?? time())) &&
            !in_array('1:3', explode('||', $row['access']), true);
    }

    private static function field(string $name): string
    {
        global $member_id;
        \DLEXFields::Init();
        $field = \DLEXFields::$fields['fields'][$name] ?? null;
        $groups = $field['allow_view_usergroups'] ?? '';
        if (!is_array($groups)) {
            $groups = explode(',', $groups);
        }
        Options::check($field && (empty($groups[0]) || in_array($member_id['user_group'], $groups)), 'field');
        $marker = Database::quote("||$name|");
        $extract = static function (string $source) use ($marker): string {
            // DLE writes repeated values consecutively with the same field name.
            $data = "REPLACE(CONCAT('||',$source,'||'),$marker,CHAR(1))";
            $value = "SUBSTRING_INDEX(SUBSTRING($data,LOCATE(CHAR(1),$data)+1),'||',1)";
            return "IF(LOCATE(CHAR(1),$data),REPLACE(REPLACE($value,'&#124;','|'),'__NEWL__',CHAR(10)),NULL)";
        };
        $original = $extract('p.xfields');
        if (
            !empty($field['multilingual']) &&
            in_array($field['type'], ['text', 'textarea', 'select'], true) &&
            str_contains(\DLELanguage::NewsSelect()['join'], '_post_lang l ')
        ) {
            return 'COALESCE(NULLIF(' . $extract('l.xfields') . ",''),$original)";
        }
        return $original;
    }

    private static function conditions(array $o, bool $exists = false): array
    {
        global $member_id, $user_group, $_TIME;
        $group = (int) $member_id['user_group'];
        $rights = $user_group[$group];
        $now = Database::quote(date('Y-m-d H:i:s', $_TIME ?? time()));
        $where = ['p.approve=1', $o['future'] ? "p.date>$now" : "p.date<=$now"];
        $access = [
            'e.need_pass=0',
            "e.allowed_country=''",
            "e.not_allowed_country=''",
            "LOCATE('||$group:3||',CONCAT('||',e.access,'||'))=0",
        ];
        if ($exists) {
            $where[] =
                'EXISTS (SELECT 1 FROM ' .
                PREFIX .
                '_post_extras e WHERE e.news_id=p.id AND ' .
                implode(' AND ', $access) .
                ')';
        } else {
            array_push($where, ...$access);
        }
        if ($rights['allow_cats'] !== 'all') {
            $allowed = implode('|', array_map('intval', explode(',', $rights['allow_cats'])));
            $where[] = "p.category REGEXP '^($allowed)(,($allowed))*$'";
        }
        if ($rights['not_allow_cats'] !== '') {
            $deny = implode('|', array_map('intval', explode(',', $rights['not_allow_cats'])));
            $where[] = "p.category NOT REGEXP '(^|,)($deny)(,|$)'";
        }
        foreach (['fixed' => 'p.fixed', 'main' => 'p.allow_main'] as $k => $column) {
            if (in_array($o[$k], ['only', 'without'], true)) {
                $where[] = $column . '=' . (int) ($o[$k] === 'only');
            }
        }
        if ($o['days']) {
            $days = $o['days'];
            if ($o['dayCount']) {
                $near = $days - $o['dayCount'];
                $start = $o['future'] ? $near : -$days;
                $end = $o['future'] ? $days : -$near;
                $where[] = "p.date>=DATE_ADD(DATE($now),INTERVAL $start DAY)";
                $where[] = "p.date<DATE_ADD(DATE($now),INTERVAL $end DAY)";
            } else {
                $where[] = $o['future']
                    ? "p.date<=DATE_ADD($now,INTERVAL $days DAY)"
                    : "p.date>=DATE_SUB($now,INTERVAL $days DAY)";
            }
        }
        if ($o['from']) {
            $where[] = 'p.date>=' . Database::quote($o['from']);
        }
        if ($o['to'] && $o['to'] !== '9999-12-31') {
            $where[] = 'p.date<DATE_ADD(' . Database::quote($o['to']) . ',INTERVAL 1 DAY)';
        }
        foreach (['' => '', 'exclude' => 'NOT '] as $prefix => $not) {
            $get = static fn($k) => $o[$prefix ? 'exclude' . ucfirst($k) : $k];
            foreach (['ids' => 'id', 'authors' => 'autor', 'symbols' => 'symbol'] as $k => $col) {
                if ($values = $get($k)) {
                    $where[] =
                        "p.$col {$not}IN (" .
                        implode(',', array_map([Database::class, 'quote'], $values)) .
                        ')';
                }
            }
            if ($cats = $get('categories')) {
                if ($get('subCategories')) {
                    foreach ($cats as $id) {
                        $cats = array_merge(
                            $cats,
                            array_filter(
                                array_map('intval', preg_split('/\D+/', (string) get_sub_cats($id))),
                            ),
                        );
                    }
                }
                $mode = $prefix ? 'any' : $o['categoryMode'];
                $matches = array_map(fn($id) => "FIND_IN_SET($id,p.category)>0", array_unique($cats));
                $where[] =
                    $mode === 'only'
                        ? "p.category='$cats[0]'"
                        : $not . '(' . implode($mode === 'all' ? ' AND ' : ' OR ', $matches) . ')';
            }
            $tags = [];
            foreach ($get('tags') as $tag) {
                $tags[] =
                    'EXISTS (SELECT 1 FROM ' .
                    \DLELanguage::TagsTable($tag) .
                    ' t WHERE t.news_id=p.id AND t.tag=' .
                    Database::quote($tag) .
                    ')';
            }
            if ($tags) {
                $where[] = $not . '(' . implode(' OR ', $tags) . ')';
            }
        }
        $join = \DLELanguage::NewsSelect()['join'];
        $columns = [
            'views' => 'e.news_read',
            'rating' => 'e.rating',
            'comments' => 'p.comm_num',
            'votes' => 'e.vote_num',
            'user' => 'e.user_id',
            'fixed' => 'p.fixed',
            'main' => 'p.allow_main',
            'allowComments' => 'p.allow_comm',
            'allowRate' => 'e.allow_rate',
            'noIndex' => 'e.disable_index',
            'title' => 'p.title',
            'author' => 'p.autor',
            'symbol' => 'p.symbol',
        ];
        $select = \DLELanguage::NewsSelect(false, true);
        if (str_contains($select['rating'], 'ls.vote_num')) {
            $columns['votes'] = 'COALESCE(ls.vote_num,0)';
        }
        $columns['story'] = preg_replace('/ AS short_story$/i', '', $select['short']);
        $columns['fullStory'] = preg_replace('/ AS full_story$/i', '', $select['full']);
        foreach (['where' => ' AND ', 'any' => ' OR '] as $key => $glue) {
            $parts = [];
            foreach ($o[$key] as [$name, $op, $value]) {
                $literal = in_array($name, Options::NUMBER, true) ? $value : Database::quote($value);
                if ($name === 'tag') {
                    $parts[] =
                        ($op === 'ne' ? 'NOT ' : '') .
                        'EXISTS (SELECT 1 FROM ' .
                        \DLELanguage::TagsTable($value) .
                        " t WHERE t.news_id=p.id AND t.tag=$literal)";
                    continue;
                }
                $xf = str_starts_with($name, 'xf:');
                $column = $xf
                    ? 'COALESCE(' . self::field(substr($name, 3)) . ",'')"
                    : \DLELanguage::NewsSort($columns[$name], $join);
                $cmp = ['lt' => '<', 'gt' => '>', 'lte' => '<=', 'gte' => '>=', 'eq' => '=', 'ne' => '<>'];
                if ($xf) {
                    $meta = \DLEXFields::$fields['fields'][substr($name, 3)];
                    if (in_array($op, ['item', 'notItem'])) {
                        Options::check(
                            !empty($meta['dynamic']) ||
                                !empty($meta['allow_multi']) ||
                                !empty($meta['use_as_links']),
                            $name,
                        );
                        if (!empty($meta['use_as_links']) || !empty($meta['allow_multi'])) {
                            $column = "REPLACE(REPLACE($column,', ',CHAR(1)),',',CHAR(1))";
                        }
                    } elseif (!in_array($op, ['exist', 'missing'])) {
                        Options::check(
                            in_array($meta['type'], ['text', 'textarea', 'select', 'yesorno', 'datetime']),
                            $name,
                        );
                    }
                }
                $parts[] = match ($op) {
                    'exist' => "TRIM(REPLACE($column,CHAR(1),''))<>''",
                    'missing' => "TRIM(REPLACE($column,CHAR(1),''))=''",
                    'contains' => "LOCATE($literal,$column)>0",
                    'item',
                    'notItem'
                        => "LOCATE(CONCAT(CHAR(1),$literal,CHAR(1)),CONCAT(CHAR(1),$column,CHAR(1)))" .
                        ($op === 'item' ? '>0' : '=0'),
                    default => $xf && !in_array($op, ['eq', 'ne'])
                        ? "($column REGEXP '^-?[0-9]+([.][0-9]+)?$' AND CAST($column AS DECIMAL(24,6)) {$cmp[$op]} $value)"
                        : "$column {$cmp[$op]} $literal",
                };
            }
            if ($parts) {
                $where[] = '(' . implode($glue, $parts) . ')';
            }
        }
        return $where;
    }

    private static function sort(array $o, array &$where, string &$join): string
    {
        $rating = \DLELanguage::NewsSort('e.rating', $join);
        $comments = \DLELanguage::NewsSort('p.comm_num', $join);
        $views = \DLELanguage::NewsSort('e.news_read', $join);
        $dir = strtoupper($o['order']);
        $sort = $o['sort'];
        if ($sort === 'hit') {
            $where[] = "$rating>0";
        }
        if ($sort === 'editdate') {
            $where[] = 'e.editdate>0';
        }
        if (str_contains($sort, ':')) {
            [$kind, $name] = explode(':', $sort);
            $field = self::field($name);
            return ($kind === 'xfnum' ? "CAST($field AS DECIMAL(24,6))" : $field) . " $dir";
        }
        return match ($sort) {
            'ids' => 'FIELD(p.id,' . implode(',', $o['ids']) . ')',
            'random' => 'RAND()',
            'download' => '(SELECT SUM(f.dcount) FROM ' . PREFIX . "_files f WHERE f.news_id=p.id) $dir",
            'top' => "$rating $dir,$comments $dir,$views $dir",
            'hit' => "($rating*100+$comments*10+$views) $dir",
            'rating' => "$rating $dir",
            'comments' => "$comments $dir",
            'views' => "$views $dir",
            'title' => \DLELanguage::NewsSort('p.title', $join) . " $dir",
            'author' => "p.autor $dir",
            'votes' => (str_contains(\DLELanguage::NewsSelect()['rating'], 'ls.vote_num')
                ? 'COALESCE(ls.vote_num,0)'
                : 'e.vote_num') . " $dir",
            'editdate' => "e.editdate $dir",
            'symbol', 'date', 'id' => "p.$sort $dir",
        };
    }

    public static function fetch(
        array $o,
        bool $preview = false,
        ?array $rejectedIds = null,
        ?string $requested = null,
        bool $diagnostic = false,
    ): array {
        global $db, $config;
        $page = $o['page'];
        $n = \DLELanguage::NewsSelect();
        $where = self::conditions($o);
        $order = self::sort($o, $where, $n['join']);
        $base = PREFIX . '_post p JOIN ' . PREFIX . '_post_extras e ON e.news_id=p.id ';
        if ($id = $o['related']) {
            $access = implode(' AND ', self::conditions(Options::defaults()));
            $source = $db->super_query(
                "SELECT {$n['title']},e.related_ids FROM $base {$n['join']} WHERE p.id=$id AND $access",
                false,
                false,
            );
            if (!$source || trim($source['related_ids']) === '0') {
                return [
                    [],
                    false,
                    false,
                    $o['nav'] === 'pages' ? 0 : null,
                    ['status' => 'bypass', 'reason' => 'related', 'sqlStrategy' => 'related'] +
                    SelectionLock::metrics(),
                ];
            }
            $where[] = "p.id<>$id";
            $ids = array_filter(array_map('intval', explode(',', $source['related_ids'])));
            if ($ids) {
                $list = implode(',', $ids);
                $where[] = "p.id IN ($list)";
                $order = "FIELD(p.id,$list)";
            } else {
                $match =
                    'MATCH(p.short_story,p.full_story,p.xfields,p.title) AGAINST (' .
                    Database::quote($source['title']) .
                    ')';
                $where[] = "$match>0";
                $order = "$match DESC";
            }
        }
        // Drive simple date ranges from post. Keep selective filters and COUNT free to choose join order.
        $rights = $GLOBALS['user_group'][$GLOBALS['member_id']['user_group']];
        $chronological =
            $o['sort'] === 'date' &&
            $o['fixed'] === 'any' &&
            !$o['ids'] &&
            !$o['excludeIds'] &&
            !$o['authors'] &&
            !$o['excludeAuthors'] &&
            !$o['categories'] &&
            !$o['excludeCategories'] &&
            !$o['symbols'] &&
            !$o['excludeSymbols'] &&
            !$o['excludeTags'] &&
            $o['main'] === 'any' &&
            $rights['allow_cats'] === 'all' &&
            $rights['not_allow_cats'] === '' &&
            trim($n['join']) === '' &&
            !$o['related'] &&
            !$o['tags'] &&
            !$o['where'] &&
            !$o['any'];
        $normalFrom = $base . $n['join'];
        $from = $chronological
            ? PREFIX . '_post p STRAIGHT_JOIN ' . PREFIX . '_post_extras e ON e.news_id=p.id '
            : $normalFrom;
        $filter = implode(' AND ', $where);
        $limit = $o['limit'] + (int) ($o['nav'] && $o['nav'] !== 'pages' && $page < 100);
        $skip = $o['offset'] + ($page - 1) * $o['limit'];
        $fixed = $o['fixed'] === 'first' && !$o['related'] && $o['sort'] !== 'ids' ? 'p.fixed DESC,' : '';
        $sql = "FROM $from WHERE $filter";
        $tie = $o['sort'] === 'date' && $o['order'] === 'asc' ? 'ASC' : 'DESC';
        $tail = "ORDER BY $fixed$order,p.id $tie LIMIT $skip,$limit";
        $total = $ids = $key = $snapshotKey = null;
        $ttl = $o['ttl'];
        $reason = match (true) {
            $preview => 'preview',
            !$config['allow_cache'] => 'dle_disabled',
            $ttl === 0 => 'ttl_zero',
            $o['sort'] === 'random' => 'random',
            !!$o['days'] => 'days',
            !!$o['related'] => 'related',
            default => null,
        };
        $metrics = SelectionLock::metrics() + [
            'status' => 'bypass',
            'strategy' => $o['nav'] ? 'snapshot' : 'single',
            'reason' => $reason,
            'ttl' => $ttl,
            'page' => $page,
            'limit' => $o['limit'],
        ];
        $generation = SelectionCache::scope($o, $metrics, !$reason);
        if ($generation === null) {
            $reason = $metrics['reason'] = 'generation_unavailable';
        }
        if ($requested !== null && $reason) {
            throw new \UnderflowException('snapshot_expired');
        }
        $phases = ['count' => 0.0, 'ordering' => 0.0];
        $numbered = $o['nav'] === 'pages';
        $limited = $numbered && $o['countMode'] === 'limited';
        $capacity = 100 * $o['limit'];
        $ordering = "ORDER BY $fixed$order,p.id $tie";
        $counter = new PageCount(
            $o,
            "FROM $normalFrom WHERE $filter",
            $chronological && $numbered
                ? 'FROM ' . PREFIX . '_post p WHERE ' . implode(' AND ', self::conditions($o, true))
                : null,
            PageCount::groupedOrder($o, $n['join'], $chronological),
        );
        $scope = $generation . ($diagnostic ? 'diagnostic_' : '');
        if (!$reason && $o['nav']) {
            $snapshotKey =
                $scope . 'snapshot_' . SelectionCache::key(array_diff_key($o, ['page' => true]), $ordering);
            $snapshot = SelectionCache::snapshot(
                $snapshotKey,
                $ttl,
                $capacity,
                $requested,
                static fn() => $counter->snapshot($sql, $ordering, $capacity),
                $numbered && !$limited,
                $metrics,
            );
            $ids = array_slice($snapshot['ids'], ($page - 1) * $o['limit'], $o['limit']);
            if ($o['nav'] === 'pages') {
                $total = $snapshot['total'];
            }
            $age = max(0, time() - $snapshot['created']);
            $metrics =
                [
                    'status' => $snapshot['status'],
                    'version' => $snapshot['version'],
                    'created' => $snapshot['created'],
                    'age' => $age,
                    'remaining' => $ttl === null ? null : max(0, $ttl - $age),
                    'cachedIds' => count($snapshot['ids']),
                    'truncated' => $snapshot['total'] === null || $snapshot['total'] > $capacity,
                    'total' => $snapshot['total'],
                ] + $metrics;
        } else {
            if ($limited) {
                [$list, $total] = $counter->snapshot($sql, $ordering, $capacity);
                $ids = array_slice($list, ($page - 1) * $o['limit'], $o['limit']);
            } elseif ($numbered) {
                $window = $counter->window($skip, $limit);
                if ($window !== null) {
                    [$ids, $total] = $window;
                } else {
                    $total = $counter->exact();
                }
            }
            $key = $reason ? null : $scope . SelectionCache::key($o, $tail);
            if ($key) {
                $lock = new SelectionLock();
                $ids = $lock->resolve(
                    $key,
                    static function (int $grace) use ($key, $ttl, $limit, $rejectedIds) {
                        $cached = SelectionCache::read($key, $ttl, $limit, $grace);
                        return $cached === $rejectedIds ? null : $cached;
                    },
                    $metrics,
                );
                $metrics['status'] = $ids === null ? 'miss' : 'hit';
            }
        }
        $hit = $metrics['status'] === 'hit';
        $metrics['selectionReused'] = $hit;
        if ($metrics['staleServed']) {
            $metrics['status'] = 'stale';
        }
        $phases['count'] = $counter->countMs;
        $metrics['count'] = [
            'strategy' => $numbered ? ($hit ? 'cache' : $counter->strategy) : 'none',
            'required' => $numbered,
            'mode' => $o['countMode'],
            'total' => $total,
            'exact' => $total !== null,
            'separateQuery' => $counter->separate,
            'truncated' => $numbered && ($total === null || $total > $capacity),
            'fallback' => $counter->fallback,
        ];
        $byIds = $ids !== null || (!$chronological && !$o['ids']);
        $metrics['sqlStrategy'] = $hit
            ? 'cached_ids'
            : ($chronological
                ? 'date_index'
                : ($byIds
                    ? 'ids_first'
                    : 'direct'));
        $metrics['phasesMs'] = &$phases;
        if ($byIds) {
            $ids ??= array_map(
                'intval',
                array_column($db->super_query("SELECT p.id $sql $tail", true, false), 'id'),
            );

            if (!$ids) {
                return [[], false, $hit, $total, $metrics];
            }
            $list = implode(',', $ids);
            $filter .= " AND p.id IN ($list)";
            $from = $normalFrom;
            $tail = '';
        }
        $columns = "p.id,p.autor,p.date,p.category,p.allow_comm,p.allow_main,p.approve,p.fixed,p.symbol,
            e.allow_rate,e.votes,e.view_edit,e.disable_index,e.editdate,e.editor,e.access,e.need_pass,
            e.allowed_country,e.not_allowed_country,e.allow_rss,e.user_id";
        foreach (
            [
                'short',
                'full',
                'xfields',
                'title',
                'meta',
                'slug',
                'comments',
                'tags',
                'views',
                'rating',
                'reason',
            ]
            as $k
        ) {
            $columns .= ',' . $n[$k];
        }
        $start = hrtime(true);
        $query = "SELECT $columns FROM $from WHERE $filter $tail";
        // Cache only identical hydration SQL within a web request. Always re-run visibility checks.
        static $memo = [];
        static $bytes = 0;
        $memoKey =
            $byIds && !$reason && $rejectedIds === null && PHP_SAPI !== 'cli'
                ? hash('sha256', serialize([$snapshotKey ?? $key, $query, spl_object_id($db)]))
                : null;
        if ($memoKey !== null && $hit && isset($memo[$memoKey])) {
            $rows = $memo[$memoKey];
            $metrics['dataReused'] = true;
            $metrics['queriesSaved'] = 1;
        } else {
            $rows = $db->super_query($query, true, false);
            if ($memoKey !== null && $rows && count($memo) < 32 && $bytes < 4194304) {
                $size = 0;
                foreach ($rows as $row) {
                    foreach ($row as $value) {
                        $size += strlen((string) $value) + 64;
                    }
                }
                if ($bytes + $size <= 4194304) {
                    $memo[$memoKey] = $rows;
                    $bytes += $size;
                }
            }
        }
        $phases[$byIds ? 'hydration' : 'direct'] = round((hrtime(true) - $start) / 1e6, 3);
        if ($byIds) {
            $start = hrtime(true);
            $indexed = array_column($rows, null, 'id');
            $rows = [];
            foreach ($ids as $id) {
                if (isset($indexed[$id])) {
                    $rows[] = $indexed[$id];
                }
            }
            $phases['ordering'] = round((hrtime(true) - $start) / 1e6, 3);
        }
        $selected = count($rows);
        $rows = array_values(
            array_filter($rows, static fn($row) => self::visible($row, false, (bool) $o['future'])),
        );
        if (
            $key &&
            $hit &&
            (count($rows) !== count($ids) ||
                ($total !== null && count($rows) !== min($limit, max(0, $total - ($page - 1) * $limit))))
        ) {
            unset($lock);
            return self::fetch($o, false, $ids, null, $diagnostic);
        }
        if ($snapshotKey && count($rows) !== count($ids) && $metrics['version']) {
            SelectionCache::retire($snapshotKey, $ttl, $metrics['version']);
            $metrics['retired'] = true;
        }
        if ($key && !$hit) {
            $metrics['rebuildMs'] = $lock->elapsed();
        }
        if ($key && !$hit && $metrics['lockAcquired'] && SelectionCache::current($key, $metrics)) {
            if ($rows && count($rows) === $selected) {
                SelectionCache::write($key, array_column($rows, 'id'), $o['ttl']);
            } elseif ($rejectedIds !== null) {
                SelectionCache::write($key, [], 0);
            }
        }
        $more =
            ($snapshotKey
                ? count($snapshot['ids']) > $page * $o['limit']
                : ($total === null
                    ? $limited || count($rows) > $o['limit']
                    : $total > $page * $o['limit'])) && $page < 100;
        return [array_slice($rows, 0, $o['limit']), $more, $hit, $total, $metrics];
    }
}
