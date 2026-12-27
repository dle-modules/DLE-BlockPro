<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

try {
    if (
        is_file(ENGINE_DIR . '/modules/blockpro/bootstrap.php') &&
        (require ENGINE_DIR . '/modules/blockpro/bootstrap.php')
    ) {
        $bpResult = BlockPro::run(Options::query($url['query'] ?? ''));
        echo str_replace(['{', '['], ['_&#123;_', '_&#91;_'], $bpResult['html']);
    }
} catch (\Throwable $error) {
    error_log('BlockPro: ' . get_class($error));
}
