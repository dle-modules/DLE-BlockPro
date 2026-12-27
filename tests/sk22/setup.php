<?php
if (
    PHP_SAPI !== 'cli' ||
    getcwd() !== '/tmp/web' ||
    !getenv('BP_PASS') ||
    is_file('engine/data/dbconfig.php')
) {
    exit(2);
}
define('DATALIFEENGINE', true);
define('ROOT_DIR', getcwd());
define('ENGINE_DIR', ROOT_DIR . '/engine');
$timezone = 'UTC';
$read_meta = '';
$url = 'http://127.0.0.1:' . (int) (getenv('BP_PORT') ?: 18225) . '/';
$admin_mail = "'lab@example.test'";
$allow_alt_url = 0;
$selected_language = 'Russian';
$lang = array_fill_keys(array_map(fn($i) => "install_$i", range(1, 100)), 'Test');
include '/tmp/base.php';
file_put_contents(
    'engine/data/config.php',
    str_replace(["'admin.php'", "'allow_cache' => '0'"], ["'skadmin.php'", "'allow_cache' => '1'"], $config),
);
file_put_contents('engine/data/socialconfig.php', $social_config);
file_put_contents('engine/data/videoconfig.php', $video_config);
file_put_contents(
    'engine/data/dbconfig.php',
    '<?php
define("DBHOST","bp-maria"); define("DBNAME","lab"); define("DBUSER","root");define("DBPASS","");
define("PREFIX","lab");define("USERPREFIX","lab");define("COLLATE","utf8mb4");define("SECURE_AUTH_KEY","' .
        bin2hex(random_bytes(32)) .
        '");$db=new db;',
);
require 'engine/data/config.php';
require 'engine/classes/plugins.class.php';
$db->connect('root', '', 'lab', 'bp-maria');
$sort_index = false;
require '/tmp/schema.php';
foreach ($tableSchema as $q) {
    if (!str_starts_with($q, 'DROP')) {
        $db->query($q);
    }
}
$db->query("INSERT INTO lab_category(name,alt_name) VALUES ('Спорт','sport'),('Новости','news')");
$pw = password_hash(getenv('BP_PASS'), PASSWORD_DEFAULT);
$db->query(
    "INSERT INTO lab_users (name,password,email,reg_date,lastdate,user_group,logged_ip) VALUES ('bpadmin','$pw','lab@example.test',UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),1,'127.0.0.1')",
);
for ($i = 1; $i <= 25; $i++) {
    $db->query(
        "INSERT INTO lab_post (id,autor,title,short_story,full_story,category,approve,date,alt_name) VALUES ($i,'bpadmin','Sample $i','Story [hide]secret[/hide]','Full $i','0',1,NOW()-INTERVAL $i DAY,'sample-$i')",
    );
    $db->query("INSERT INTO lab_post_extras (news_id,rating,news_read,user_id) VALUES ($i,$i,$i,1)");
}
file_put_contents(
    'engine/data/xfields.json',
    '{"fields":{"price":{"name":"price","description":"Цена","type":"text"},"genre":{"name":"genre","description":"Жанр","type":"text","dynamic":1}}}',
);
$db->query("INSERT INTO lab_tags(news_id,tag) VALUES (25,'спорт'),(24,'Тест')");
$xf = json_decode(file_get_contents('engine/data/xfields.json'), true);
$xf['fields']['poster'] = ['name' => 'poster', 'type' => 'image', 'description' => 'Обложка'];
file_put_contents('engine/data/xfields.json', json_encode($xf));
copy('templates/Air/images/touch-icon-ipad-retina.png', 'uploads/posts/bp-test.png');
$db->query(
    "UPDATE lab_post SET category='1', tags='спорт', short_story='<img src=\"/uploads/posts/bp-test.png\" alt=\"Air\">Story [hide]secret[/hide]',xfields='price|50||genre|rock||genre|jazz||poster|bp-test.png' WHERE id=25",
);
$db->query("UPDATE lab_post SET tags='Тест', xfields='price|0||genre|jazz' WHERE id=24");
$db->query(
    "INSERT INTO lab_comments(post_id,user_id,date,autor,text,approve) VALUES(25,1,NOW(),'bpadmin','Helper comment',1)",
);
$theme = 'templates/Air/main.tpl';
$main = file_get_contents($theme);
if (!str_contains($main, '<body')) {
    exit(3);
}
file_put_contents('/tmp/original.tpl', $main);
mkdir('templates/Air/blockpro', 0755, true);
file_put_contents(
    'templates/Air/blockpro/custom.tpl',
    '<strong>Theme override</strong>{foreach $list as $item}{$item.title}{/foreach}',
);
file_put_contents('templates/Air/blockpro/broken.tpl', '{if $list}');
echo 'SETUP OK';
