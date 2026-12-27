<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$fail = static function (string $code, int $status) {
    http_response_code($status);
    echo json_encode(['error' => $code]);
};
try {
    if (
        !is_file(ENGINE_DIR . '/modules/blockpro/bootstrap.php') ||
        !require ENGINE_DIR . '/modules/blockpro/bootstrap.php'
    ) {
        return $fail('unavailable', 403);
    }
    $_TIME ??= time();
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['widget'])) {
        try {
            Widgets::output($_GET['widget'], $_GET['format'] ?? 'html');
        } catch (\Throwable) {
            $fail('unavailable', 404);
        }
        return;
    }
    $key = $_POST['key'] ?? '';
    $page = $_POST['page'] ?? '';
    if (!is_string($page) || !ctype_digit($page) || $page < 1 || $page > 100) {
        return $fail('invalid_page', 400);
    }
    $saved = is_string($key) ? NavigationCache::read($key) : null;
    if (!$saved) {
        return $fail('expired', 410);
    }
    $result = BlockPro::run(
        ['page' => $page] + $saved['input'],
        $saved['ctx'],
        false,
        $key,
        (string) ($_POST['route'] ?? '/'),
        version: $saved['version'] ?? null,
    );
    echo json_encode(
        ['page' => (int) $page, 'hasMore' => $result['pagination']['hasMore'], 'html' => $result['html']],
        JSON_THROW_ON_ERROR,
    );
} catch (\UnderflowException $error) {
    $fail('snapshot_expired', 410);
} catch (\Throwable $error) {
    $fail('render_failed', 500);
}
