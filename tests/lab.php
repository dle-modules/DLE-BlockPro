<?php
use BlockPro\BlockPro;
use BlockPro\Options;
if (PHP_SAPI !== 'cli' || getcwd() !== '/tmp/site') {
    exit(2);
}
register_shutdown_function(function () {
    if ((error_get_last()['type'] ?? 0) === 1) {
        print_r(error_get_last());
    }
});
define('DATALIFEENGINE', true);
define('ROOT_DIR', getcwd());
define('ENGINE_DIR', ROOT_DIR . '/engine');
define('PREFIX', 'lab');
define('USERPREFIX', 'lab');
define('COLLATE', 'utf8mb4');
define('SECURE_AUTH_KEY', 'local-only');
$_TIME = time();
$config = [
    'seo_type' => 1,
    'http_home_url' => 'http://localhost/',
    'skin' => 'Air',
    'langs' => 'Russian',
    'version_id' => '22.0',
    'allow_plugins' => 1,
    'no_date' => 1,
    'news_future' => 0,
    'allow_cache' => 1,
    'cache_type' => 0,
    'clear_cache' => 0,
    'allow_alt_url' => 0,
];
$user_group[5] = ['allow_cats' => 'all', 'not_allow_cats' => '', 'allow_all_edit' => 0];
$member_id = ['user_group' => 5, 'user_id' => 0];
$cat_info = [];
$is_logged = false;
$is_group_protected = false;
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/news/?cstart=2';
$zip = new ZipArchive();
if ($zip->open('/repo/dist/BlockPro-7.0.0.zip') !== true) {
    exit(3);
}
$xml = $zip->getFromName('blockpro.xml');
$files = [];
for ($i = 1; $i < $zip->numFiles; $i++) {
    $files[] = $zip->getNameIndex($i);
}
$zip->close();
@mkdir('engine/cache/system/plugins', 0755, true);
require_once 'engine/classes/plugins.class.php';
$db = new db();
$db->connect('root', '', 'lab', 'bp7-db');
$db->query("SET SESSION sql_mode=''");
if (file_exists('/tmp/schema.php')) {
    $sort_index = false;
    require '/tmp/schema.php';
    foreach ($tableSchema as $q) {
        if (str_starts_with($q, 'CREATE TABLE ')) {
            $db->query($q);
        }
    }
    for ($i = 1; $i <= 105; $i++) {
        $db->query(
            "INSERT INTO lab_post (id,autor,title,short_story,full_story,category,approve,date) VALUES ($i,'Иван','Тест $i','Story [hide]secret[/hide]','Full $i','1',1,NOW()-INTERVAL $i DAY)",
        );
        $db->query("INSERT INTO lab_post_extras (news_id,rating,news_read) VALUES ($i,$i,$i)");
    }
    unlink('/tmp/schema.php');
}
if (getenv('BP_ADMIN')) {
    define('DLE_ADMIN', true);
    $member_id['user_group'] = 1;
    $user_group[1] = $user_group[5];
    $is_loged_in = $admin_content = true;
    $dle_login_hash = 'local';
    require_once 'engine/inc/include/functions.inc.php';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = [
        'action' => 'preview',
        'user_hash' => 'local',
        'includeLine' => '{include file="engine/modules/blockpro.php?limit=2"}',
    ];
    register_shutdown_function(function () {
        global $admin_response;
        if (($admin_response['payload']['metrics']['ids'] ?? []) === [105, 104]) {
            echo "Administrator PASS\n";
        } else {
            print_r($admin_response);
        }
    });
    require 'engine/inc/blockpro.php';
    exit();
}
require_once 'engine/modules/functions.php';
require_once 'engine/classes/zipextract.class.php';
require '/tmp/installer.php';
$pluginCache = ENGINE_DIR . '/cache/system/plugins/' . md5(SECURE_AUTH_KEY . 'plugins_infos') . '.json';
if (is_file($pluginCache)) {
    unlink($pluginCache);
}
if (getenv('BP_DISABLED')) {
    verify(!require 'engine/modules/blockpro/bootstrap.php', 'disabled');
    verify(!class_exists('Fenom', false), 'autoload on disabled');
    echo "Disabled PASS\n";
    exit();
}
if (getenv('BP_COLLISION')) {
    class Fenom {}
    try {
        require 'engine/modules/blockpro/bootstrap.php';
    } catch (RuntimeException $e) {
        verify(str_contains($e->getMessage(), 'Fenom'), 'conflict');
        echo "Collision PASS\n";
        exit();
    }
    throw new Exception('collision ignored');
}
if (getenv('BP_THEME')) {
    $config['skin'] = 'Test';
    require 'engine/modules/blockpro/bootstrap.php';
    $html = BlockPro::run(['limit' => '1', 'nav' => '1'])['html'];
    if (getenv('BP_THEME') === '1' && str_contains($html, 'Overridden')) {
        echo "Override PASS\n";
    }
    if (getenv('BP_THEME') === '2' && str_contains($html, 'data-bp-next')) {
        echo "Restore PASS\n";
    }
    exit();
}
if (!getenv('BP_READY')) {
    $db->query("DELETE FROM lab_plugins WHERE name='BlockPro'");
    install_xml_plugin($xml, 0, $files);
    $id = $db->super_query("SELECT id FROM lab_plugins WHERE name='BlockPro'")['id'];
    install_xml_plugin($xml, $id, $files);
    $plugin = $db->super_query("SELECT * FROM lab_plugins WHERE id=$id");
    verify(count(explode(',', $plugin['filelist'])) === count($files), 'filelist');
    $fs = new dle_zip_extract('/repo/dist/BlockPro-7.0.0.zip');
    $fs->skip_index[] = 0;
    $fs->is_plugin = true;
    $fs->ExtractZipArchive();
    verify(!$fs->errors_list, 'extraction');
    foreach ($files as $file) {
        verify(is_file($file), $file);
    }
    // Simulate interrupted extraction, restore from the known archive.
    $missing = 'engine/modules/blockpro/vendor/autoload.php';
    unlink($missing);
    exec('BP_DISABLED=1 php /repo/tests/lab.php', $partial, $status);
    verify(!$status && in_array('Disabled PASS', $partial), 'incomplete installation');
    $restore = new dle_zip_extract('/repo/dist/BlockPro-7.0.0.zip');
    $restore->skip_index[] = 0;
    $restore->is_plugin = true;
    $restore->ExtractZipArchive();
    clearstatcache();
    verify(!$restore->errors_list && is_file($missing), 'restore');
    execute_query($id, $plugin['mysqldisable']);
    $db->query("UPDATE lab_plugins SET active=0 WHERE id=$id");
    install_xml_plugin($xml, $id, $files);
    verify(
        !(int) $db->super_query("SELECT active FROM lab_plugins WHERE id=$id")['active'],
        'disabled upgrade',
    );
    verify(
        !(int) $db->super_query("SELECT count(*) n FROM lab_admin_sections WHERE name='blockpro'")['n'],
        'disabled section',
    );
    exec('BP_DISABLED=1 php /repo/tests/lab.php', $disabled, $status);
    verify(!$status && in_array('Disabled PASS', $disabled), 'disabled entry');
    $db->query("UPDATE lab_plugins SET active=1 WHERE id=$id");
    $db->query("UPDATE lab_plugins_files SET active=1 WHERE plugin_id=$id");
    execute_query($id, $plugin['mysqlenable']);
    if (is_file($pluginCache)) {
        unlink($pluginCache);
    }
    verify(
        (int) $db->super_query("SELECT count(*) n FROM lab_admin_sections WHERE name='blockpro'")['n'] === 1,
        'admin registration',
    );
    exec('BP_COLLISION=1 php /repo/tests/lab.php', $collision, $status);
    verify(!$status && in_array('Collision PASS', $collision), 'Fenom collision');
    exec('BP_ADMIN=1 php /repo/tests/lab.php', $admin, $status);
    verify(!$status && in_array('Administrator PASS', $admin), 'admin ' . implode(' ', $admin));
    passthru('BP_READY=1 php /repo/tests/lab.php', $status);
    exit($status);
}
require_once 'engine/classes/templates.class.php';
if (!require 'engine/modules/blockpro/bootstrap.php') {
    throw new Exception('inactive');
}
$result = BlockPro::run(Options::query('limit=2&nav=pages&ttl=60'));
function verify($ok, $msg)
{
    if (!$ok) {
        throw new Exception($msg);
    }
}
verify($result['ids'] === [105, 104] && $result['pagination']['pages'] === 53, 'pages');
$second = BlockPro::run(Options::query('limit=2&nav=more&page=2&ttl=60'));
verify(
    $second['hit'] &&
        $second['cache']['version'] === $result['cache']['version'] &&
        $second['ids'] === [103, 102],
    'shared snapshot',
);
verify(BlockPro::run(['to' => '31-12-9999'])['ids'] !== [], 'last SQL date');
verify(!str_contains($result['html'], 'secret'), 'hide');
$defaultCache = ['limit' => '4', 'offset' => '2'];
verify(!BlockPro::run($defaultCache)['hit'] && BlockPro::run($defaultCache)['hit'], 'unlimited by default');
verify(
    !BlockPro::run($defaultCache + ['ttl' => '0'])['hit'] &&
        !BlockPro::run($defaultCache + ['ttl' => '0'])['hit'],
    'disabled ttl',
);
\BlockPro\SelectionCache::write('unlimited', [105], null);
verify(\BlockPro\SelectionCache::read('unlimited', null, 1) === [105], 'no expiration');
$oldDate = $db->super_query('SELECT date FROM lab_post WHERE id=105')['date'];
$db->query('UPDATE lab_post SET date=NOW()+INTERVAL 3 DAY WHERE id=105');
try {
    $event = ['future' => '1', 'days' => '6', 'dayCount' => '4'];
    verify(!BlockPro::run($event)['ids'], 'DLE forbids future articles');
    $config['news_future'] = 1;
    verify(BlockPro::run($event)['ids'] === [105], 'future window');
    verify(!BlockPro::run(['future' => '1', 'days' => '1'])['ids'], 'outside future window');
    verify(!in_array(105, BlockPro::run(['ttl' => '0'])['ids']), 'ordinary date');
} finally {
    $config['news_future'] = 0;
    $db->query("UPDATE lab_post SET date='$oldDate' WHERE id=105");
}
$tpl = new dle_template();
$tpl->include_mode = 'php';
$tpl->template = $tpl->copy_template = '{include file="engine/modules/blockpro.php"}';
foreach (
    [
        '' => 'Тест 105',
        '?limit=1&ids=42,7,10-12&sort=ids' => 'Тест 42',
        '?template=simple&where[]=title:contains:Тест&where[]=!story:exist' => 'Нет доступных',
        '?where[]=title:contains:Тест&where[]=views:gte:102&template=top' => 'Тест 105',
    ]
    as $query => $expected
) {
    $out = $tpl->load_file(['', 'engine/modules/blockpro.php' . $query]);
    verify(str_contains($out, $expected), "include $query $out");
}
foreach (['1', 'more', 'pages', 'infinite'] as $nav) {
    $params = Options::query("limit=1&nav=$nav&page=100&offset=2");
    $r = BlockPro::run($params);
    verify(!$r['pagination']['next'] && $r['ids'] === [4], 'bound');
}
preg_match('/data-blockpro="(\w+)"/', $result['html'], $match);
$_POST = ['key' => $match[1], 'page' => '2', 'route' => '/news/?cstart=2'];
ob_start();
require 'engine/ajax/blockpro.php';
$json = json_decode(ob_get_clean(), true);
verify($json['page'] === 2 && str_contains($json['html'], 'Тест 103'), 'ajax');
$cachePath = ENGINE_DIR . '/cache/' . dle_cache_key('bpnav', $match[1], false) . '.tmp';
verify(is_file($cachePath), 'navigation stored');
unlink($cachePath);
ob_start();
require 'engine/ajax/blockpro.php';
$expired = json_decode(ob_get_clean(), true);
verify($expired['error'] === 'expired', 'clear navigation cache');
$_POST['page'] = '101';
ob_start();
require 'engine/ajax/blockpro.php';
verify(json_decode(ob_get_clean(), true)['error'] === 'invalid_page', 'ajax bound');
$db->query("UPDATE lab_post_extras SET related_ids='103,102,105' WHERE news_id=105");
verify(BlockPro::run(['related' => 'this'], ['ids' => 105])['ids'] === [103, 102], 'related');
$db->query("UPDATE lab_post_extras SET related_ids='0' WHERE news_id=105");
verify(!BlockPro::run(['related' => '105'])['ids'], 'related empty');
$db->query("UPDATE lab_post_extras SET access='5:3' WHERE news_id=105");
try {
    verify(BlockPro::run(['limit' => '1'])['ids'] === [104], 'row group');
    $member_id['user_group'] = 2;
    $user_group[2] = $user_group[5];
    verify(BlockPro::run(['limit' => '1'])['ids'] === [105], 'other group');
} finally {
    $member_id['user_group'] = 5;
    $db->query("UPDATE lab_post_extras SET access='' WHERE news_id=105");
}
$cat_info = [1 => ['id' => 1, 'parentid' => 0], 2 => ['id' => 2, 'parentid' => 1]];
$db->query("UPDATE lab_post SET category='2' WHERE id=105");
try {
    verify(BlockPro::run(['limit' => '1', 'categories' => '1'])['ids'] === [104], 'category');
    verify(
        BlockPro::run(['limit' => '1', 'categories' => '1', 'subCategories' => '1'])['ids'] === [105],
        'children',
    );
    verify(
        BlockPro::run(['limit' => '1', 'categories' => '1', 'excludeCategories' => '2'])['ids'] === [104],
        'exclude',
    );
} finally {
    $db->query("UPDATE lab_post SET category='1' WHERE id=105");
}
$config['allow_cache'] = 0;
$r = BlockPro::run(['nav' => 'more', 'limit' => '1', 'ttl' => '75']);
verify(
    !$r['hit'] && str_contains($r['html'], 'bp_page_') && !str_contains($r['html'], 'data-blockpro'),
    'cache off',
);
$config['allow_cache'] = 1;
$hot = ['limit' => '1', 'ttl' => '75'];
BlockPro::run($hot);
$db->query('UPDATE lab_post SET approve=0 WHERE id=105');
try {
    verify(BlockPro::run($hot)['ids'] === [104], 'stale hit');
} finally {
    $db->query('UPDATE lab_post SET approve=1 WHERE id=105');
}
$user_group[5]['not_allow_cats'] = '1';
verify(!BlockPro::run(['nav' => 'pages'])['ids'], 'deny');
$user_group[5]['not_allow_cats'] = '';
DLEXFields::$fields = [
    'fields' => [
        'genre' => ['type' => 'text', 'dynamic' => 1],
        'price' => ['type' => 'text'],
        'secret' => ['type' => 'text', 'allow_view_usergroups' => '1'],
    ],
];
$db->query("UPDATE lab_post SET xfields='price|0||genre|rock||genre|jazz||secret|private' WHERE id=105");
try {
    $q =
        'where[]=xf:genre:item:rock&where[]=xf:price:exist&where[]=xf:price:lt:1&any[]=views:gt:104&any[]=author:eq:Other';
    verify(BlockPro::run(Options::query($q))['ids'] === [105], 'xfields');
    verify(
        BlockPro::run(Options::query('where[]=xf:price:eq:this'), ['ids' => 105])['ids'] === [105],
        'this',
    );
    try {
        BlockPro::run(Options::query('where[]=!xf:secret:exist'));
        throw new Exception('field access');
    } catch (InvalidArgumentException $expected) {
    }
} finally {
    $db->query("UPDATE lab_post SET xfields='' WHERE id=105");
}
foreach (glob('engine/cache/news*.tmp') as $file) {
    unlink($file);
}
foreach (['date', 'top'] as $sort) {
    foreach ([1, 10, 50] as $limit) {
        $p = Options::query("sort=$sort&limit=$limit&ttl=75&template=simple");
        $plain = BlockPro::run($p, ctx: []);
        $warm = BlockPro::run($p);
        $fresh = BlockPro::run($p, [], true);
        verify($warm['hit'] && $fresh['ids'] === $warm['ids'] && $plain['ids'] === $warm['ids'], 'cache');
        echo json_encode([
            $sort,
            $limit,
            $plain['queries'],
            $warm['queries'],
            $plain['timings'],
            $warm['timings'],
            memory_get_peak_usage(),
        ]) . "\n";
    }
}
$preview = \BlockPro\Admin\Preview::run([
    'includeLine' => '{include file="engine/modules/blockpro.php?limit=2"}',
]);
verify(
    $preview['metrics']['ids'] === [105, 104] && !str_contains($preview['displayHtml'], 'href='),
    'preview',
);
@mkdir('templates/Air/blockpro', 0755, true);
file_put_contents(
    'templates/Air/blockpro/test.tpl',
    '{foreach $list as $item}{fullStory($item)}{author($item)|json}{/foreach}',
);
$config['skin'] = 'Test';
@mkdir('templates/Test/blockpro', 0755, true);
copy('templates/Air/blockpro/test.tpl', 'templates/Test/blockpro/test.tpl');
file_put_contents(
    'templates/Test/blockpro/unsafe.tpl',
    '<script>alert(1)</script><img src="https://invalid/" onerror="alert(1)"><p onclick="go()">Safe</p>',
);
$unsafe = \BlockPro\Admin\Preview::run([
    'includeLine' => '{include file="engine/modules/blockpro.php?template=unsafe"}',
]);
verify(
    $unsafe['displayHtml'] === '<p>Safe</p>' && str_contains($unsafe['renderedHtml'], 'script'),
    'sanitizer',
);
$r = BlockPro::run(['template' => 'test', 'limit' => '10']);
verify(str_contains($r['html'], 'Full 105') && $r['queries'] === 4, 'lazy');
@mkdir('uploads/posts', 0755, true);
imagepng(imagecreatetruecolor(120, 80), 'uploads/posts/bp.png');
$url = \BlockPro\Images::resize('/uploads/posts/bp.png', 60, 40, 'fit');
verify($url && $url === \BlockPro\Images::resize('/uploads/posts/bp.png', 60, 40, 'fit'), 'resize');
$config['skin'] = 'Air';
ob_start();
\BlockPro\Admin\Generator::show();
$ui = ob_get_clean();
file_put_contents(
    '/tmp/ui.json',
    json_encode(['html' => $ui, 'schema' => \BlockPro\Admin\Generator::schema(), 'preview' => $preview]),
);
$config['skin'] = 'Air';
foreach (Options::SORT as $sort) {
    $query = ['sort' => $sort, 'limit' => '1'];
    if ($sort === 'ids') {
        $query['ids'] = '105';
    }
    $sample = BlockPro::run($query);
    verify(count($sample['ids']) === ($sort === 'editdate' ? 0 : 1), 'sort ' . $sort);
}
$languages = 'engine/cache/system/languages.php';
$originalLanguages = file_get_contents($languages);
$metadata = require $languages;
$metadata['languages']['en'] = [
    'code' => 'en',
    'enabled' => 1,
    'url' => 'en',
    'ratings' => 0,
    'comments' => 0,
    'views' => 0,
    'folder' => 'English',
];
file_put_contents($languages, '<?php return ' . var_export($metadata, true) . ';');
DLELanguage::Init(true);
$db->query("REPLACE INTO lab_post_lang (news_id,language,title) VALUES (105,'en','English title')");
try {
    verify(DLELanguage::Set('en'), 'language');
    $translated = BlockPro::run(['nav' => 'pages', 'ttl' => '0']);
    verify(
        $translated['cache']['count']['strategy'] === 'distinct' &&
            $translated['pagination']['total'] === 105,
        'translation count',
    );
    $english = BlockPro::run(['limit' => '1', 'ttl' => '75']);
    verify(str_contains($english['html'], 'English title') && !$english['hit'], 'translation');
} finally {
    DLELanguage::Set('');
    file_put_contents($languages, $originalLanguages);
    DLELanguage::Init(true);
}
// Check the installed XML interceptor, including language scoping and external clear_cache().
$smart = ['limit' => '2', 'sort' => 'date', 'nav' => 'pages', 'ttl' => '77'];
$date = BlockPro::run($smart);
verify($date['cache']['invalidationMode'] === 'smart', 'installed CacheMatch integration');
$titleSort = ['sort' => 'title'] + $smart;
BlockPro::run($titleSort);
$prior = \BlockPro\CacheInvalidation::capture(1, false);
verify($prior !== null, 'read dependency columns');
$db->query("UPDATE lab_post SET title='New title' WHERE id=1");
try {
    create_cache('news', 'ordinary', 'foreign', true);
    clear_cache(\BlockPro\CacheInvalidation::edited(['news_'], $prior, 1));
    $kept = BlockPro::run($smart);
    verify(
        $kept['hit'] &&
            $kept['cache']['version'] === $date['cache']['version'] &&
            str_contains($kept['html'], 'New title'),
        'title keeps date and refreshes content',
    );
    verify(!BlockPro::run($titleSort)['hit'], 'title invalidates title sort');
    verify(!dle_cache('news', 'foreign', true), 'ordinary DLE entries still removed');
} finally {
    $db->query("UPDATE lab_post SET title='" . $db->safesql($prior['title'][0]) . "' WHERE id=1");
}
$rank = ['sort' => 'top'] + $smart;
BlockPro::run($rank);
\BlockPro\CacheInvalidation::invalidate(['rating'], ['ratings' => 'en']);
verify(BlockPro::run($rank)['hit'], 'unrelated language');
\BlockPro\CacheInvalidation::invalidate(['rating']);
verify(!BlockPro::run($rank)['hit'] && BlockPro::run($smart)['hit'], 'ranking invalidation');
\BlockPro\CacheInvalidation::invalidate(['access']);
verify(!BlockPro::run($smart)['hit'], 'access clears snapshot');
clear_cache(['news_']);
verify(!BlockPro::run($smart)['hit'], 'foreign news purge');
$stats = \BlockPro\SelectionLock::metrics();
$gen = \BlockPro\SelectionCache::scope(Options::defaults(), $stats, true);
$late = \BlockPro\SelectionCache::snapshot(
    $gen . 'late',
    null,
    1,
    null,
    static function () {
        clear_cache(['news_']);
        return [[105], 1];
    },
    false,
    $stats,
);
verify($late['version'] === null && $stats['revisionConflict'], 'late writer rejected');
$entry = ['ids' => [105], 'version' => 1, 'until' => time() + 1];
create_cache('news', json_encode($entry), 'ttl-test', true, '2m');
verify(\BlockPro\SelectionCache::read('ttl-test', 75, 1) === [105], '74 seconds');
$entry['until'] = time();
create_cache('news', json_encode($entry), 'ttl-test', true, '2m');
verify(\BlockPro\SelectionCache::read('ttl-test', 75, 1) === null, '75 seconds');
verify(\BlockPro\SelectionCache::read('ttl-test', 75, 1, 30) === [105], 'single grace');
$entry['until'] = time() - 31;
create_cache('news', json_encode($entry), 'ttl-test', true, '2m');
verify(\BlockPro\SelectionCache::read('ttl-test', 75, 1, 30) === null, 'single grace bounded');
$loader = static function () {
    sleep(1);
    return [[105], 1];
};
$metrics = \BlockPro\SelectionLock::metrics();
$built = \BlockPro\SelectionCache::snapshot('slow', 1, 1, null, $loader, false, $metrics);
verify($built['created'] === time() && $metrics['rebuildMs'] >= 990, 'ttl begins on completion');
sleep(1);
$owner = new \BlockPro\SelectionLock();
$owner->resolve('slow', static fn() => null, $metrics);
verify($metrics['lockAcquired'], 'rebuild owner');
$reader = \BlockPro\SelectionLock::metrics();
$unexpected = static fn() => throw new RuntimeException('unexpected load');
$old = \BlockPro\SelectionCache::snapshot('slow', 1, 1, null, $unexpected, false, $reader);
verify($reader['staleServed'] && $old['ids'] === [105], 'stale only while locked');
unset($owner);
clear_cache(['news_']);
try {
    \BlockPro\SelectionCache::snapshot('slow', 1, 1, null, $unexpected);
    verify(false, 'cleared cache must not serve stale');
} catch (RuntimeException $error) {
    verify($error->getMessage() === 'unexpected load', 'loader failure');
}
$retry = new \BlockPro\SelectionLock();
$metrics = \BlockPro\SelectionLock::metrics();
$retry->resolve('slow', static fn() => null, $metrics);
verify($metrics['lockAcquired'], 'release on failure');
unset($retry);
$config['cache_type'] = 1;
$shared = new \BlockPro\SelectionLock();
$shared->resolve('shared', static fn() => null, $metrics);
verify($metrics['lockAcquired'], 'database lock');
unset($shared);
$config['cache_type'] = 0;
$test = 'templates/Test/blockpro/pagination.tpl';
file_put_contents($test, 'Overridden');
exec('BP_THEME=1 php /repo/tests/lab.php', $theme, $status);
verify(!$status && in_array('Override PASS', $theme), 'theme override');
unlink($test);
exec('BP_THEME=2 php /repo/tests/lab.php', $theme, $status);
verify(!$status && in_array('Restore PASS', $theme), 'restore');
// Benchmark only inside the disposable MariaDB lab. Distinct TTLs force cold ID lists.
$db->query("INSERT INTO lab_post (id,autor,title,short_story,full_story,category,approve,date)
 SELECT seq,'Иван',CONCAT('Тест ',seq),'Story','Full','1',1,NOW()-INTERVAL seq MINUTE FROM seq_106_to_10000");
$db->query('INSERT INTO lab_post_extras (news_id,rating,news_read) SELECT seq,seq,seq FROM seq_106_to_10000');
foreach (['top', 'date'] as $sort) {
    foreach (['0', '1', 'pages', 'more', 'infinite'] as $modeIndex => $nav) {
        $samples = [];
        for ($i = 0; $i <= 15; $i++) {
            $configQuery = ['nav' => $nav, 'limit' => '10', 'sort' => $sort, 'template' => 'simple'];
            if ($nav !== '0') {
                $configQuery['page'] = '2';
            }
            foreach (
                [
                    'off' => '0',
                    'cold' => (string) (500 + 20 * $modeIndex + $i),
                    'warm' => (string) (500 + 20 * $modeIndex + $i),
                ]
                as $mode => $ttl
            ) {
                $start = hrtime(true);
                $sample = BlockPro::run($configQuery + ['ttl' => $ttl], []);
                $elapsed = (hrtime(true) - $start) / 1e6;
                if ($mode === 'off') {
                    $expected = $sample['ids'];
                }
                verify(
                    count($expected) === 10 &&
                        $sample['ids'] === $expected &&
                        $sample['hit'] === ($mode === 'warm'),
                    "bench $sort $nav $mode",
                );
                if ($i) {
                    $samples[$mode][] = $elapsed;
                }
                $counts[$mode] = $sample['queries'];
            }
        }
        foreach ($samples as $mode => $times) {
            sort($times);
            $medians[$mode] = round($times[7], 3);
        }
        echo 'BENCH ' . json_encode([$sort, $nav, $medians, $counts]) . "\n";
    }
}
$stream = ['nav' => 'more', 'sort' => 'date', 'limit' => '10', 'ttl' => '901'];
$firstList = BlockPro::run($stream, []);
verify(
    $firstList['cache']['total'] === null && $firstList['cache']['truncated'] && $firstList['queries'] === 2,
    'skip count',
);
$numbered = BlockPro::run(['nav' => 'pages'] + $stream, []);
verify($numbered['pagination']['total'] === 10000 && $numbered['queries'] === 3, 'exact count on demand');
$pinned = BlockPro::run(['page' => '2'] + $stream, [], version: $firstList['cache']['version']);
verify(
    $pinned['hit'] && $pinned['pagination']['hasMore'] && !array_intersect($firstList['ids'], $pinned['ids']),
    'pinned after count',
);
verify(BlockPro::run($stream, [])['hit'], 'reuse numbered snapshot');
verify(
    BlockPro::run(['sort' => 'date', 'ids' => '1,5,7'], [])['cache']['sqlStrategy'] !== 'date_index',
    'filtered sort',
);
foreach (['top', 'date'] as $sort) {
    $pages = ['nav' => 'pages', 'sort' => $sort, 'limit' => '10'];
    foreach (['0', '904'] as $ttl) {
        $small = BlockPro::run(['ttl' => $ttl, 'page' => '100', 'countMode' => 'limited'] + $pages, []);
        verify(
            $small['pagination']['total'] === null &&
                $small['pagination']['truncated'] &&
                $small['pagination']['pages'] === 100 &&
                !$small['pagination']['hasMore'] &&
                count($small['ids']) === 10,
            'limited 100',
        );
        $exact = BlockPro::run(['ttl' => $ttl, 'offset' => '15'] + $pages, []);
        verify(
            $exact['pagination']['total'] === 9985 &&
                $exact['cache']['count']['strategy'] === ($sort === 'date' ? 'exists' : 'window_grouped'),
            'offset',
        );
    }
}
$emptyPage = BlockPro::run(['nav' => 'pages', 'page' => '100', 'ttl' => '0', 'where' => ['views:lt:10']], []);
verify(
    !$emptyPage['ids'] &&
        $emptyPage['pagination']['total'] === 9 &&
        $emptyPage['cache']['count']['fallback'] === 'empty_page',
    'empty page',
);
$db->query('INSERT INTO lab_post_extras(news_id,rating,news_read) VALUES(10000,10000,10000)');
try {
    foreach (['top', 'date'] as $sort) {
        $duplicate = BlockPro::run(['nav' => 'pages', 'ttl' => '912', 'sort' => $sort], []);
        verify(
            $duplicate['pagination']['total'] === 10000 && count(array_unique($duplicate['ids'])) === 10,
            'duplicate extras',
        );
    }
} finally {
    $db->query('DELETE FROM lab_post_extras WHERE news_id=10000 ORDER BY eid DESC LIMIT 1');
}
// The same workload is used for both release archives.
$db->query(
    "UPDATE lab_post SET category=IF(id%7=0,CONCAT(1+id%12,',',1+(id+3)%12),1+id%12),autor=CONCAT('user',id%50),approve=id%23<>0,xfields=CONCAT('price|',id%100,'||genre|',IF(id%3,'rock','jazz')),comm_num=id%17",
);
$db->query(
    "UPDATE lab_post_extras SET need_pass=news_id%29=0,allowed_country=IF(news_id%43=0,'RU',''),not_allowed_country=IF(news_id%47=0,'DE',''),access=CASE WHEN news_id%11=0 THEN '5:3||4:3' WHEN news_id%5=0 THEN '5:3' ELSE '' END,rating=(news_id*79)%999",
);
$db->query("INSERT INTO lab_tags(news_id,tag) SELECT id,'sport' FROM lab_post WHERE id%4=0");
foreach (
    [
        'guest' => '',
        'rights' => '',
        'category' => 'categories=4',
        'author' => 'authors=user7',
        'tag' => 'tags=sport',
        'xf' => 'where[]=xf:genre:eq:jazz',
    ]
    as $case => $query
) {
    $user_group[5]['allow_cats'] = $case === 'rights' ? '1,2,3,4,5,6' : 'all';
    $user_group[5]['not_allow_cats'] = $case === 'rights' ? '2' : '';
    $opts = Options::query($query) + [
        'nav' => 'pages',
        'limit' => '10',
        'template' => 'simple',
        'page' => '2',
    ];
    $samples = [];
    for ($i = 0; $i <= 11; $i++) {
        foreach (['off' => 0, 'cold' => 1100 + $i, 'warm' => 1100 + $i] as $mode => $ttl) {
            $start = hrtime(true);
            $result = BlockPro::run($opts + ['ttl' => (string) $ttl], []);
            $elapsed = (hrtime(true) - $start) / 1e6;
            $actual = [$result['ids'], $result['pagination']['total']];
            if (!$i && $mode === 'off') {
                $reference = $actual;
            }
            verify($actual === $reference && $result['hit'] === ($mode === 'warm'), "filtered $case $mode");
            if ($i) {
                $samples[$mode][] = $elapsed;
            }
        }
    }
    foreach ($samples as $mode => $times) {
        sort($times);
        $medians[$mode] = round($times[5], 3);
    }
    echo 'FILTER ' . json_encode([$case, $reference, $medians]) . "\n";
}
$user_group[5]['allow_cats'] = 'all';
$user_group[5]['not_allow_cats'] = '';
$db->query("UPDATE lab_plugins SET active=0 WHERE name='BlockPro'");
$record = $db->super_query("SELECT * FROM lab_plugins WHERE name='BlockPro'");
execute_query($record['id'], $record['mysqldelete']);
verify(
    !(int) $db->super_query("SELECT count(*) n FROM lab_admin_sections WHERE name='blockpro'")['n'],
    'delete',
);
verify(
    !str_contains($record['filelist'], 'templates/Test/') && is_file('templates/Test/blockpro/test.tpl'),
    'user template',
);
// Remove only the files recorded by the test plugin inside the disposable copy.
foreach (explode(',', $record['filelist']) as $path) {
    verify(
        in_array($path, $files, true) && !str_contains($path, '..') && !str_starts_with($path, '/'),
        'package path',
    );
    unlink($path);
}
verify(is_file('templates/Test/blockpro/test.tpl') && !is_file('engine/modules/blockpro.php'), 'uninstall');
echo "PASS\n";
