<?php
declare(strict_types=1);

namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class PageCount
{
    public string $strategy = 'none';
    public float $countMs = 0;
    public bool $separate = false;
    public ?string $fallback = null;

    public function __construct(
        private array $options,
        private string $normalSql,
        private ?string $existsSql,
        private ?string $groupOrder,
    ) {}

    // DLE exposes mysql_version as a numeric version without the vendor suffix.
    public static function supportsWindow(string $version): bool
    {
        if (!preg_match('/^(\d+)\.(\d+)/', $version, $m)) {
            return false;
        }
        return match ((int) $m[1]) {
            8, 9 => true,
            10 => (int) $m[2] >= 2,
            11, 12 => true,
            default => false,
        };
    }

    public static function groupedOrder(array $o, string $join, bool $dateIndex): ?string
    {
        if (
            $o['nav'] !== 'pages' ||
            $dateIndex ||
            trim($join) !== '' ||
            $o['related'] ||
            $o['ids'] ||
            $o['authors']
        ) {
            return null;
        }
        $fields = match ($o['sort']) {
            'top' => ['e.rating', 'p.comm_num', 'e.news_read'],
            'date' => ['p.date'],
            'rating' => ['e.rating'],
            'comments' => ['p.comm_num'],
            'views' => ['e.news_read'],
            'votes' => ['e.vote_num'],
            default => [],
        };
        if (!$fields) {
            return null;
        }
        $dir = $o['order'] === 'asc' ? 'ASC' : 'DESC';
        $parts = $o['fixed'] === 'first' ? ['MAX(p.fixed) DESC'] : [];
        foreach ($fields as $field) {
            $parts[] = "MAX($field) $dir";
        }
        $parts[] = 'p.id ' . ($o['sort'] === 'date' ? $dir : 'DESC');
        return 'GROUP BY p.id ORDER BY ' . implode(',', $parts);
    }

    public function exact(): int
    {
        global $db;
        $start = hrtime(true);
        $this->separate = true;
        $this->strategy = $this->existsSql ? 'exists' : 'distinct';
        $sql = $this->existsSql
            ? 'SELECT COUNT(*) AS amount ' . $this->existsSql
            : 'SELECT COUNT(DISTINCT p.id) AS amount ' . $this->normalSql;
        $row = $db->super_query($sql, false, false);
        if (!isset($row['amount'])) {
            throw new \RuntimeException('BlockPro count failed');
        }
        $this->countMs = round((hrtime(true) - $start) / 1e6, 3);
        return max(0, (int) $row['amount'] - $this->options['offset']);
    }

    // One row per publication before COUNT OVER. A page beyond the end has no
    // row carrying the total, so only that case needs an additional count.
    public function window(int $start, int $size): ?array
    {
        global $db;
        if (!$this->groupOrder) {
            return null;
        }
        if (!self::supportsWindow((string) ($db->mysql_version ?? ''))) {
            $this->fallback = 'server_version';
            return null;
        }
        $sql = "SELECT p.id,COUNT(*) OVER() AS amount $this->normalSql $this->groupOrder LIMIT $start,$size";
        $result = $db->query($sql, false);
        if (!$result) {
            $this->fallback = 'window_unavailable';
            return null;
        }
        $this->strategy = 'window_grouped';
        $ids = [];
        $amount = null;
        while ($row = $db->get_row($result)) {
            $amount ??= (int) $row['amount'];
            $ids[] = (int) $row['id'];
        }
        $db->free($result);
        if (!$ids && $start > $this->options['offset']) {
            $this->fallback = 'empty_page';
            return [[], $this->exact()];
        }
        return [$ids, max(0, ($amount ?? 0) - $this->options['offset'])];
    }

    public function snapshot(string $sql, string $ordering, int $capacity): array
    {
        global $db;
        $o = $this->options;
        $start = $o['offset'];
        $exact = $o['nav'] === 'pages' && $o['countMode'] === 'auto';
        if ($exact && ($result = $this->window($start, $capacity)) !== null) {
            return $result;
        }
        $size = $capacity + 1;
        $select = $this->existsSql ? "SELECT STRAIGHT_JOIN p.id $this->existsSql" : "SELECT p.id $sql";
        $tail = $this->groupOrder ?? $ordering;
        $rows = $db->super_query("$select $tail LIMIT $start,$size", true, false);
        $ids = array_map('intval', array_column($rows, 'id'));
        $this->strategy = 'list';
        if (count($ids) <= $capacity) {
            return [$ids, count($ids)];
        }
        array_pop($ids);
        $this->strategy = 'limited';
        return [$ids, $exact ? max($capacity + 1, $this->exact()) : null];
    }
}
