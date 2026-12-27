<?php
declare(strict_types=1);

namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class SelectionLock
{
    private $file = null;
    private ?string $name = null;
    private int $started = 0;
    public const STALE = 30;

    public static function metrics(): array
    {
        return [
            'lockAcquired' => false,
            'lockWaitMs' => 0,
            'lockFallback' => null,
            'rebuildMs' => 0,
            'staleServed' => false,
            'selectionReused' => false,
            'dataReused' => false,
            'queriesSaved' => 0,
        ];
    }

    // Only the owner may publish. Missing lock support must not break rendering.
    public function resolve(string $key, callable $read, array &$metrics): ?array
    {
        if (($value = $read(0)) !== null) {
            return $value;
        }
        $start = hrtime(true);
        $name = hash('sha256', (defined('DBNAME') ? DBNAME : ENGINE_DIR) . ':' . PREFIX . ':' . $key);
        $shared = !empty($GLOBALS['config']['cache_type']);
        try {
            if ($shared) {
                $owned = $this->databaseLock($name, 0);
            } else {
                // Stable, bounded stripes. Never unlink a file while another worker can hold its inode.
                $dir = ENGINE_DIR . '/cache/system/bp-locks';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $this->file = @fopen($dir . '/' . substr($name, 0, 4) . '.lock', 'c');
                if (!$this->file) {
                    throw new \RuntimeException();
                }
                $owned = flock($this->file, LOCK_EX | LOCK_NB);
            }
            if (!$owned) {
                $value = $read(0);
                if ($value !== null) {
                    return $value;
                }
                if (($value = $read(self::STALE)) !== null) {
                    $metrics['staleServed'] = true;
                    return $value;
                }
                if ($shared) {
                    $owned = $this->databaseLock($name, 15);
                } else {
                    do {
                        usleep(20000);
                        if (($value = $read(0)) !== null) {
                            return $value;
                        }
                        $owned = flock($this->file, LOCK_EX | LOCK_NB);
                    } while (!$owned && hrtime(true) - $start < 15000000000);
                }
            }
            $metrics['lockAcquired'] = $owned;
            if (!$owned) {
                $metrics['lockFallback'] = 'timeout';
            }
        } catch (\Throwable) {
            $metrics['lockFallback'] = 'unavailable';
        } finally {
            $metrics['lockWaitMs'] = round((hrtime(true) - $start) / 1e6, 3);
        }
        $this->started = hrtime(true);
        return $read(0);
    }

    private function databaseLock(string $name, int $seconds): bool
    {
        $row = $GLOBALS['db']->super_query("SELECT GET_LOCK('$name',$seconds) AS acquired", false, false);
        if (!isset($row['acquired'])) {
            throw new \RuntimeException();
        }
        if (!$row['acquired']) {
            return false;
        }
        $this->name = $name;
        return true;
    }

    public function elapsed(): float
    {
        return round((hrtime(true) - $this->started) / 1e6, 3);
    }

    public function __destruct()
    {
        if (is_resource($this->file)) {
            fclose($this->file);
        }
        if ($this->name !== null) {
            try {
                $GLOBALS['db']->super_query("SELECT RELEASE_LOCK('$this->name')", false, false);
            } catch (\Throwable) {
                // Closing the DB session also releases named locks.
            }
        }
    }
}
