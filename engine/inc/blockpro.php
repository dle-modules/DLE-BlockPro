<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

if (!defined('DLE_ADMIN') || empty($is_loged_in) || (int) $member_id['user_group'] !== 1) {
    http_response_code(403);
    return;
}
try {
    if (
        !is_file(ENGINE_DIR . '/modules/blockpro/bootstrap.php') ||
        !require ENGINE_DIR . '/modules/blockpro/bootstrap.php'
    ) {
        http_response_code(403);
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['lookup'])) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(Admin\Generator::lookup($_GET), JSON_THROW_ON_ERROR);
        exit();
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (
            empty($admin_content) ||
            !in_array($_POST['action'] ?? '', ['preview', 'helper', 'cachemode', 'widgets'], true) ||
            !is_string($_POST['user_hash'] ?? null) ||
            !hash_equals($dle_login_hash, $_POST['user_hash'])
        ) {
            admin_reply('forbidden', [], 403);
        }
        admin_reply(
            'success',
            match ($_POST['action']) {
                'widgets' => Widgets::manage($_POST),
                'helper' => Admin\Helpers::run($_POST),
                'cachemode' => CacheInvalidation::setMode($_POST['mode'] ?? ''),
                default => Admin\Preview::run($_POST),
            },
        );
    }
    $js_array[] = 'public/blockpro/helpers.js';
    $js_array[] = 'public/blockpro/admin.js';
    $css_array[] = 'public/blockpro/admin.css';
    echoheader('BlockPro', 'Генератор', [
        'get' => [''],
        'post' => ['preview', 'helper', 'cachemode', 'widgets'],
        'params' => array_merge(
            array_diff(array_keys(Options::defaults()), ['where', 'any']),
            ['tab', 'section', 'helper'],
            array_map(static fn($i) => 'bp' . $i, range(0, 7)),
        ),
        'data' => Admin\Generator::schema(),
    ]);
    Admin\Generator::show();
    echofooter();
} catch (\Throwable $e) {
    $message =
        $e instanceof \InvalidArgumentException || $e->getMessage() === 'Конфликт версий Fenom'
            ? $e->getMessage()
            : 'Проверьте установку модуля и синтаксис шаблона';
    if ($e instanceof \Fenom\Error\CompileException) {
        $message = 'Ошибка Fenom. Проверьте шаблон';
        if (preg_match('/\bline\s+(\d+)/i', $e->getMessage(), $match)) {
            $message .= ', строка ' . $match[1];
        }
    }
    if (!empty($admin_content)) {
        admin_reply('validation', ['message' => $message], 422);
    } else {
        echo htmlspecialchars($message, ENT_QUOTES);
    }
}
