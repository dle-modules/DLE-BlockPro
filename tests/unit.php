<?php
use BlockPro\Options;
use BlockPro\Navigation;
if (PHP_SAPI !== 'cli') {
    exit();
}
define('DATALIFEENGINE', true);
require __DIR__ . '/../engine/modules/blockpro/src/Options.php';
require __DIR__ . '/../engine/modules/blockpro/src/CacheInvalidation.php';
require __DIR__ . '/../engine/modules/blockpro/src/Navigation.php';
function parseCall(string $query): array
{
    return Options::parse(Options::query($query));
}
function check(bool $valid, string $label): void
{
    if (!$valid) {
        throw new Exception($label);
    }
}
foreach (
    [
        'countMode=limited',
        'nav=pages&countMode=unknown',
        'limit=0',
        'limit=51',
        'offset=5001',
        'ttl=3601',
        'dayCount=1',
        'days=1&dayCount=2',
        'future=1&period=yesterday',
        'foo=1',
        'limit=2&limit=3',
        'limit[]=2',
        'where=title:exist',
        'where[0]=title:exist',
        'where[]=title:exist:x',
        'any[]=!views:lt:1',
        'where[]=xf:test:lt:0%20OR%201',
        'where[]=story:eq:1',
        'where[]=title:contains:' . str_repeat('a', 201),
        'ids=1-101',
        'ids=0',
        'ids=9-3',
        'ids=1-9999999999',
        'ids=this',
        'categories=this',
        'authors=this',
        'categoryMode=only&categories=2,3',
        'subCategories=1',
        'excludeSubCategories=1',
        'related=2&sort=date',
        'sort=ids',
        'ids=42&sort=ids&order=asc',
        'sort=random&nav=1',
        'page=2',
        'nav=pages&page=101',
        'from=29-02-2025',
        'from=15-03-2025&to=14-03-2025',
        'days=1&period=today',
        'from=2025-01-01',
        'comments=1',
        'template=../secret',
        'sort=bad',
        'where[]=bad:exist',
        'where[]=title:eq:%FF',
        implode('&', array_fill(0, 13, 'where[]=title:exist')),
    ]
    as $q
) {
    try {
        parseCall($q);
        throw new Exception("Accepted $q");
    } catch (InvalidArgumentException $expected) {
    }
}
check(parseCall('')['sort'] === 'top', 'default');
check(parseCall('ids=42,7,10-12,7&sort=ids')['ids'] === [42, 7, 10, 11, 12], 'manual');
check(parseCall('from=29-02-2024')['from'] === '2024-02-29', 'leap year');
check(parseCall('authors=literal:this')['authors'] === ['this'], 'literal');
check(
    parseCall('where[]=title:contains:a%3Ab%26c&where[]=!xf:poster:exist')['where'][0][2] === 'a:b&c',
    'decode',
);
$o = parseCall('nav=pages&limit=5&page=8');
$p = Navigation::state($o, 5, true, 100, '/ru/news/?cstart=3&user_hash=secret');
check(
    count($p['links']) === 9 &&
        !str_contains($p['next']['url'], 'secret') &&
        str_contains($p['prev']['url'], 'cstart=3'),
    'links',
);
check(Navigation::param($o) === Navigation::param(['page' => 1] + $o), 'stable');
$relative = parseCall('period=today&nav=pages');
check(
    Navigation::param($relative) ===
        Navigation::param(['from' => '2027-01-01', 'to' => '2027-01-01'] + $relative),
    'midnight',
);
$route = Navigation::state($o, 5, true, 100, '/index.php?do=static&page=about&news_page=3')['next']['url'];
check(str_contains($route, 'page=about') && str_contains($route, 'news_page=3'), 'route');
check(Options::parse(['tags' => 'this'], ['tags' => '0'])['tags'] === ['0'], 'zero tag');
foreach (
    [
        'sort=date' => [],
        'sort=top' => ['rating', 'views', 'comments'],
        'sort=hit&fixed=first' => ['rating', 'views', 'comments', 'fixed'],
        'sort=date&where[]=rating:gt:10&any[]=title:contains:abc' => ['rating', 'title'],
        'sort=date&where[]=xf:genre:eq:rock' => ['xfields'],
        'sort=xfnum:price&excludeAuthors=Admin&excludeTags=rock&main=only' => [
            'xfields',
            'author',
            'tag',
            'main',
        ],
    ]
    as $query => $extra
) {
    $deps = \BlockPro\CacheInvalidation::names(\BlockPro\CacheInvalidation::dependencies(parseCall($query)));
    $expected = array_merge(['publication', 'access', 'date', 'category'], $extra);
    sort($deps);
    sort($expected);
    check($deps === $expected, 'dependencies ' . $query);
}
echo "Unit PASS\n";
