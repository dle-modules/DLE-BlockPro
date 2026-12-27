<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Images
{
    public static function images(string $text): array
    {
        preg_match_all('~<img\b[^>]*?\bsrc=["\']([^"\']+)~i', BlockData::clean($text), $m);
        return array_values(
            array_filter($m[1], fn($v) => preg_match('~^(?:https?://|/(?!/)|uploads/)~i', $v)),
        );
    }

    public static function resize(
        string $src,
        int $w,
        int $h = 0,
        string $mode = 'resize',
        string $position = 'center',
    ): string {
        static $budget = 32000000;
        $base = rtrim($GLOBALS['config']['http_home_url'], '/');
        $path = str_starts_with($src, $base . '/') ? substr($src, strlen($base)) : $src;
        if (
            str_contains($path, '..') ||
            !in_array($mode, ['resize', 'fit'], true) ||
            $w < 1 ||
            $w > 1600 ||
            $h < 0 ||
            $h > 1600 ||
            !preg_match('~^/?uploads/posts/([\w./-]+\.(?:jpg|jpeg|png|webp))$~iD', $path, $m)
        ) {
            return '';
        }
        $root = realpath(ROOT_DIR . '/uploads/posts');
        $file = realpath($root . '/' . $m[1]);
        if (
            !$root ||
            !$file ||
            !str_starts_with($file, $root . DIRECTORY_SEPARATOR) ||
            filesize($file) > 5242880
        ) {
            return '';
        }
        $meta = get_uploaded_image_info($m[1]);
        foreach ([$meta->thumb, $meta->medium, $meta->url] as $variant) {
            if (!$variant || !str_starts_with($variant, $base . '/uploads/posts/')) {
                continue;
            }
            $local = realpath(ROOT_DIR . substr($variant, strlen($base)));
            if (
                !$local ||
                !str_starts_with($local, $root . DIRECTORY_SEPARATOR) ||
                filemtime($local) < filemtime($file)
            ) {
                continue;
            }
            $size = @getimagesize($local);
            if ($size && $size[0] === $w && (!$h || $size[1] === $h)) {
                return $variant;
            }
        }
        $ext = function_exists('imagewebp') ? 'webp' : 'png';
        $name =
            hash(
                'sha256',
                serialize([$file, filemtime($file), filesize($file), $w, $h, $mode, $position, $ext, 1]),
            ) .
            '.' .
            $ext;
        $shard = substr($name, 0, 2);
        foreach ([$root . '/blockpro', $root . '/blockpro/' . $shard] as $dir) {
            if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0755) && !is_dir($dir))) {
                return '';
            }
        }
        $target = $dir . '/' . $name;
        $url = $base . '/uploads/posts/blockpro/' . $shard . '/' . $name;
        if (is_file($target)) {
            return $url;
        }
        $lock = fopen($target . '.lock', 'c');
        if (!$lock) {
            return '';
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                return '';
            }
            clearstatcache(true, $target);
            if (is_file($target)) {
                return $url;
            }
            $info = @getimagesize($file);
            if (
                !$info ||
                !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP]) ||
                $info[0] * $info[1] > min($budget, 8000000)
            ) {
                return '';
            }
            $budget -= $info[0] * $info[1];
            require_once ENGINE_DIR . '/classes/images/images.php';
            $im = \DleImages\ImageManagerStatic::make($file)->orientate();
            if ($mode === 'fit' && $h) {
                $im->fit($w, $h, true, $position);
            } else {
                $im->resize($w, $h ?: null, true, true);
            }
            $tmp = tempnam($dir, 'bp');
            $im->save($tmp, 82, $ext);
            $encoded = @getimagesize($tmp);
            if (!$encoded || $encoded['mime'] !== 'image/' . $ext) {
                return '';
            }
            return filesize($tmp) && chmod($tmp, 0644) && rename($tmp, $target) ? $url : '';
        } catch (\Throwable) {
            return '';
        } finally {
            if (!empty($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            fclose($lock);
        }
    }
}
