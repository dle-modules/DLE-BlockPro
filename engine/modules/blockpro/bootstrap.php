<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

if (
    PHP_VERSION_ID < 80200 ||
    !extension_loaded('tokenizer') ||
    !extension_loaded('mbstring') ||
    !class_exists(\DLEPlugins::class) ||
    !\DLEPlugins::CheckIfActive('BlockPro')
) {
    return false;
}
foreach (
    [
        'vendor/autoload.php',
        'vendor/fenom/fenom/src/Fenom.php',
        'src/BlockPro.php',
        'vendor/composer/autoload_real.php',
        'src/Renderer.php',
    ]
    as $file
) {
    if (!is_readable(__DIR__ . '/' . $file)) {
        return false;
    }
}
require_once __DIR__ . '/vendor/autoload.php';
// Fenom 3.1.1 reports VERSION = 3.0. Compare the actual implementation.
if (
    realpath((new \ReflectionClass(\Fenom::class))->getFileName()) !==
    realpath(__DIR__ . '/vendor/fenom/fenom/src/Fenom.php')
) {
    throw new \RuntimeException('Конфликт версий Fenom');
}
return true;
