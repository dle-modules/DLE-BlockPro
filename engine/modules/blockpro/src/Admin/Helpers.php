<?php
declare(strict_types=1);
namespace BlockPro\Admin;
use BlockPro\Options;
defined('DATALIFEENGINE') || exit();

final class Helpers
{
    public static function schema(array $fields): array
    {
        $images = $texts = [];
        foreach ($fields as $f) {
            if (!preg_match('/^[\w-]+$/uD', $f['name'])) {
                continue;
            }
            $key = 'xf:' . $f['name'];
            $label = ($f['label'] ?: $f['name']) . ' (' . $f['name'] . ')';
            if (in_array($f['type'], ['image', 'imagegalery'])) {
                $images[$key] = $label;
            } else {
                $texts[$key] = $label;
            }
        }
        $stories = ['story' => 'Краткая новость', 'full' => 'Полная новость'];
        $counters = [
            'commentsCount' => 'Комментарии',
            'views' => 'Просмотры',
            'votesCount' => 'Голоса',
            'rating' => 'Рейтинг',
        ];
        $yes = ['no' => 'Нет', 'yes' => 'Да'];
        $separator = ['separator' => ['Разделитель', ', ']];
        $fallback = [
            'fallback' => [
                'Заглушка',
                ['none' => 'Не использовать', 'default' => 'Стандартная', 'custom' => 'Свой URL'],
            ],
            'path' => ['URL заглушки', '/images/noimage.png', 'fallback=custom'],
        ];
        $forms = [
            'one' => ['Форма для 1', 'комментарий'],
            'few' => ['Форма для 2–4', 'комментария'],
            'many' => ['Форма для 5–20', 'комментариев'],
        ];
        $dates = [
            'd.m.Y' => '27.12.2026',
            'd.m.Y H:i' => '27.12.2026 14:35',
            'd/m/Y' => '27/12/2026',
            'Y-m-d' => '2026-12-27',
            'H:i' => '14:35',
            'long' => '27 декабря 2026',
            'day' => 'Сегодня, вчера, завтра',
            'relative' => 'Сколько прошло или осталось',
            'custom' => 'Свой формат',
        ];
        $sections = [
            'image' => [
                'Изображения',
                [
                    'source' => ['Источник', $stories + $images],
                    'size' => [
                        'Версия файла',
                        ['url' => 'Оригинал', 'medium' => 'Средняя копия', 'thumb' => 'Миниатюра'],
                        'source=xf:',
                    ],
                    'which' => [
                        'Вывести',
                        ['first' => 'Первое', 'index' => 'По номеру', 'all' => 'Все изображения'],
                    ],
                    'index' => ['Номер с единицы', [1, 1, 100], 'which=index'],
                    'process' => [
                        'Обработка',
                        ['none' => 'Без обработки', 'resize' => 'Пропорционально', 'fit' => 'Кадрировать'],
                    ],
                    'width' => ['Ширина, px', [320, 1, 1600], 'process=resize,fit'],
                    'height' => ['Высота, px', [180, 1, 1600], 'process=resize,fit'],
                    'position' => [
                        'Позиция',
                        [
                            'center' => 'Центр',
                            'top' => 'Сверху',
                            'bottom' => 'Снизу',
                            'left' => 'Слева',
                            'right' => 'Справа',
                        ],
                        'process=fit',
                    ],
                    'wrap' => [
                        'Результат',
                        ['img' => 'Изображение', 'url' => 'Только URL', 'link' => 'Ссылка с изображением'],
                    ],
                    'lazy' => ['Ленивая загрузка', array_reverse($yes, true), 'wrap=img,link'],
                    'alt' => [
                        'Текст alt',
                        [
                            'title' => 'Заголовок',
                            'description' => 'Описание или заголовок',
                            'custom' => 'Свой текст',
                        ],
                        'wrap=img,link',
                    ],
                    'altText' => ['Свой текст alt', '', 'alt=custom'],
                ] + $fallback,
                'Размер меняется только у локальных файлов uploads/posts. Для внешних изображений выберите «Без обработки».',
            ],
            'text' => [
                'Текст',
                [
                    'source' => ['Источник', $stories + ['title' => 'Заголовок'] + $texts],
                    'process' => [
                        'Обработка',
                        [
                            'excerpt' => 'Анонс без HTML',
                            'plain' => 'Очистить HTML',
                            'limit' => 'Ограничить символы',
                            'words' => 'Первые слова',
                            'sentence' => 'Первое предложение',
                            'none' => 'Без обработки',
                        ],
                    ],
                    'length' => ['Длина', [140, 1, 5000], 'process=excerpt,limit,words'],
                    'suffix' => ['Окончание анонса', '…', 'process=excerpt'],
                    'wrap' => [
                        'Обёртка',
                        [
                            'none' => 'Без обёртки',
                            'p' => 'Абзац',
                            'h2' => 'Заголовок',
                            'link' => 'Ссылка на новость',
                        ],
                    ],
                ],
                'Полный текст загружается для всей порции при первом обращении. HTML по умолчанию экранируется.',
            ],
            'date' => [
                'Дата и время',
                ['style' => ['Формат', $dates], 'pattern' => ['Формат PHP', 'd.m.Y H:i', 'style=custom']],
                'Относительное время подходит и для афиши.',
            ],
            'number' => [
                'Числа и склонения',
                [
                    'source' => ['Значение', $counters + $texts],
                    'format' => ['Разделять разряды', array_reverse($yes, true)],
                    'digits' => ['Знаков после запятой', [0, 0, 6], 'format=yes'],
                    'noun' => [
                        'Склонение',
                        [
                            'comments' => 'Комментарий',
                            'views' => 'Просмотр',
                            'votes' => 'Голос',
                            'news' => 'Новость',
                            'rubles' => 'Рубль',
                            'days' => 'День',
                            'hours' => 'Час',
                            'minutes' => 'Минута',
                            'custom' => 'Своё слово',
                            'none' => 'Без слова',
                        ],
                    ],
                ] + array_map(fn($v) => [...$v, 'noun=custom'], $forms),
                'Для склонения используется целая часть числа.',
            ],
            'category' => [
                'Категории',
                [
                    'which' => [
                        'Категория',
                        ['first' => 'Основная', 'all' => 'Все категории', 'index' => 'По номеру'],
                    ],
                    'index' => ['Номер', [1, 1, 100], 'which=index'],
                    'parent' => ['Родительская категория', $yes],
                    'value' => [
                        'Вывести',
                        [
                            'link' => 'Ссылка',
                            'name' => 'Название',
                            'id' => 'ID',
                            'url' => 'URL',
                            'icon' => 'Иконка',
                            'description' => 'Описание',
                        ],
                    ],
                ] +
                $separator +
                $fallback,
                'Для родительской категории используются данные DLE. Заглушка применяется к иконке.',
            ],
            'author' => [
                'Автор',
                [
                    'value' => [
                        'Вывести',
                        [
                            'name' => 'Логин',
                            'id' => 'ID',
                            'fullname' => 'Полное имя',
                            'url' => 'Адрес профиля',
                            'link' => 'Ссылка на профиль',
                            'avatar' => 'Аватар',
                            'card' => 'Аватар и имя',
                        ],
                    ],
                ],
                'Имя и фото профиля загружаются одним запросом для всей порции.',
            ],
            'fields' => [
                'Дополнительные поля',
                [
                    'source' => ['Поле DLE', $texts + $images],
                    'value' => [
                        'Вывести',
                        [
                            'text' => 'Значение',
                            'number' => 'Число',
                            'list' => 'Список',
                            'image' => 'Изображение',
                            'url' => 'URL изображения',
                            'exists' => 'Проверка заполненности',
                        ],
                    ],
                    'filled' => ['Если поле заполнено', 'Заполнено', 'value=exists'],
                    'empty' => ['Если поле пустое', ''],
                ] + $separator,
                'Для повторяемых полей можно вывести список. Ноль считается заполненным значением.',
            ],
            'tags' => [
                'Теги',
                [
                    'value' => [
                        'Вывести',
                        ['link' => 'Ссылки', 'span' => 'Элементы span', 'text' => 'Текст'],
                    ],
                    'limit' => ['Количество, 0 — все', [0, 0, 100]],
                ] + $separator,
                'Адреса формируются маршрутизатором DLE.',
            ],
            'comments' => [
                'Комментарии',
                [
                    'value' => [
                        'Вывести',
                        [
                            'count' => 'Счётчик со склонением',
                            'list' => 'Список с авторами и датами',
                            'author' => 'Авторы',
                            'text' => 'Тексты',
                            'date' => 'Даты',
                        ],
                    ],
                    'limit' => ['Количество', [5, 1, 50], 'value=list,author,text,date'],
                ],
                'Для списка укажите limit=1 и comments в параметрах блока. Предпросмотр применит эти настройки временно.',
            ],
            'condition' => [
                'Условия',
                [
                    'source' => [
                        'Условие',
                        [
                            'isFixed' => 'Закреплено',
                            'isNew' => 'Новая публикация',
                            'isUpdated' => 'Изменена',
                            'hasFullStory' => 'Есть полный текст',
                            'logged' => 'Пользователь авторизован',
                        ] +
                        $counters +
                        $texts +
                        $images,
                    ],
                    'operator' => [
                        'Сравнение',
                        [
                            'gt' => '> Больше',
                            'gte' => '≥ Не меньше',
                            'eq' => '== Равно',
                            'ne' => '≠ Не равно',
                            'lt' => '< Меньше',
                            'lte' => '≤ Не больше',
                        ],
                        'source=views,commentsCount,rating,votesCount',
                    ],
                    'compare' => [
                        'Число',
                        [0, -999999, 999999],
                        'source=views,commentsCount,rating,votesCount',
                    ],
                    'then' => ['Если да', 'Да'],
                    'otherwise' => ['Иначе', ''],
                ],
                'Условие меняет отображение. Текст веток экранируется. Произвольный код добавляйте уже в шаблоне.',
            ],
            'group' => [
                'Группировка',
                [
                    'key' => [
                        'Группировать по',
                        [
                            'day' => 'Дням',
                            'month' => 'Месяцам',
                            'year' => 'Годам',
                            'author' => 'Автору',
                            'categoryId' => 'Основной категории',
                            'chunk' => 'Размеру группы',
                        ],
                    ],
                    'count' => ['В группе', [3, 1, 50], 'key=chunk'],
                ],
                'Заменяет цикл вывода публикаций. Группировка действует в пределах текущей страницы.',
            ],
            'navigation' => [
                'Навигация',
                [
                    'mode' => [
                        'Режим',
                        [
                            'off' => 'Обычный список',
                            'pages' => 'Страницы',
                            'arrows' => 'Стрелки',
                            'more' => 'Показать ещё',
                            'infinite' => 'Бесконечная прокрутка',
                        ],
                    ],
                ],
                'Скопируйте каркас в шаблон целиком. Режим задаётся параметром nav в строке подключения.',
            ],
        ];
        return $sections;
    }

    private static function literal(string $v): string
    {
        Options::check(
            !preg_match('/[{}\\\\\x00-\x1f]/u', $v),
            'текста без фигурных скобок и обратной косой черты',
        );
        return "'" . str_replace("'", "\\'", $v) . "'";
    }
    private static function html(string $s): string
    {
        return strtr(htmlspecialchars($s, ENT_QUOTES), ['{' => '&#123;', '}' => '&#125;']);
    }
    public static function run(array $post): array
    {
        $schema = self::schema(Generator::fields());
        $key = $post['helper'] ?? '';
        Options::check(is_string($key) && isset($schema[$key]), 'хелпера');
        $input = json_decode((string) ($post['settings'] ?? ''), true, 8);
        Options::check(is_array($input), 'настроек');
        $v = [];
        foreach ($schema[$key][1] as $name => [$title, $spec]) {
            $number = is_array($spec) && array_is_list($spec);
            Options::check($spec !== [], 'допполей в DLE');
            $value =
                $input[$name] ??
                (is_string($spec) ? $spec : ($number ? (string) $spec[0] : array_key_first($spec)));
            Options::check(is_string($value) && mb_strlen($value) <= 180, $title);
            if ($number) {
                Options::check(
                    preg_match('/^-?\d+$/D', $value) && $value >= $spec[1] && $value <= $spec[2],
                    $title,
                );
                $value = (int) $value;
            } elseif (is_array($spec)) {
                Options::check(isset($spec[$value]), $title);
            }
            $v[$name] = $value;
        }
        $variable = $input['variable'] ?? 'item';
        Options::check(
            is_string($variable) &&
                preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,30}$/D', $variable) &&
                !in_array($variable, [
                    'list',
                    'site',
                    'user',
                    'block',
                    'pagination',
                    'bpGroup',
                    'bpRow',
                    'bpKey',
                    'bpImage',
                    'bpSrc',
                    'bpValue',
                    'bpAuthor',
                    'bpComment',
                    'bpIndex',
                    'bpValues',
                    'bpId',
                ]),
            'имени переменной',
        );
        $id = $input['id'] ?? '';
        Options::check(is_string($id) && ($id === '' || preg_match('/^[1-9]\d{0,9}$/D', $id)), 'ID');
        $item = '$' . $variable;
        $examples = '';
        $code = self::build($key, $v, $item, $examples);
        $whole = in_array($key, ['group', 'navigation']);
        if (!$whole && ($input['loop'] ?? '') === 'yes') {
            $code =
                '{foreach $list as ' . $item . "}\n  " . str_replace("\n", "\n  ", $code) . "\n{/foreach}";
            $whole = true;
        }
        $comments = $key === 'comments' && $v['value'] !== 'count' ? (string) $v['limit'] : '';
        $nav =
            $key === 'navigation'
                ? match ($v['mode']) {
                    'off' => '0',
                    'arrows' => '1',
                    default => $v['mode'],
                }
                : null;
        $result = [
            'code' => $code,
            'examples' => $examples,
            'hint' => $comments ? "limit=1&comments=$comments" : ($nav !== null ? "nav=$nav" : ''),
        ];
        if (($post['render'] ?? '') === '1') {
            $result += Preview::run($post, compact('variable', 'code', 'whole', 'id', 'comments', 'nav'));
        }
        return $result;
    }

    private static function build(string $key, array $v, string $item, string &$examples): string
    {
        $source = $v['source'] ?? '';
        $xf = str_starts_with($source, 'xf:');
        $field = self::literal(substr($source, 3));
        $expr = $xf
            ? "$item|fieldText:$field"
            : ($source === 'full'
                ? "$item|fullStory"
                : $item . '.' . $source);
        $values = "$item|fieldValues:$field";
        $value = $v['value'] ?? '';
        $url = '{' . $item . '.url}';
        $title = '{' . $item . '.title}';
        $link = '<a href="' . $url . '">' . $title . '</a>';
        $sep = '{if $bpIndex}' . self::html($v['separator'] ?? '') . '{/if}';
        $fallback = '';
        if (($v['fallback'] ?? 'none') !== 'none') {
            $path =
                $v['fallback'] === 'custom'
                    ? $v['path']
                    : rtrim($GLOBALS['config']['http_home_url'], '/') . '/public/blockpro/empty.svg';
            Options::check((bool) preg_match('~^(?:/(?!/)|https?://)[^\s]+$~D', $path), 'URL заглушки');
            $fallback = '|fallback:' . self::literal($path);
        }
        switch ($key) {
            case 'image':
                $all = $v['which'] === 'all';
                $index = $v['which'] === 'index' ? $v['index'] - 1 : 0;
                $start = '';
                $end = '';
                if ($all) {
                    $start = '{foreach ' . ($xf ? $values : $expr . '|images') . " as \$bpImage}\n";
                    $end = "\n{/foreach}";
                } elseif ($xf) {
                    $start = '{var $bpImage = ' . $item . "|fieldImage:$field:$index}\n";
                }
                $src = $xf
                    ? '$bpImage.' . $v['size'] . '|fallback:$bpImage.url'
                    : ($all
                        ? '$bpImage'
                        : $expr . '|image:' . $index);
                if ($v['process'] !== 'none') {
                    $src .= "|resize:{$v['width']}:{$v['height']}:'{$v['process']}':'{$v['position']}'";
                }
                $src .= $fallback;
                if ($v['wrap'] === 'url') {
                    $empty = $all && $fallback ? '{foreachelse}' . self::html($path) : '';
                    return $start . '{' . $src . '}' . $empty . $end;
                }
                $alt = match ($v['alt']) {
                    'custom' => self::html($v['altText']),
                    'description' => $xf ? '{' . '$bpImage.alt|fallback:' . $item . '.title}' : $title,
                    default => $title,
                };
                $imageTag = static function (string $src, string $alt) use ($v, $url): string {
                    $lazy = $v['lazy'] === 'yes' ? ' loading="lazy"' : '';
                    $img = '<img src="' . $src . '" alt="' . $alt . '"' . $lazy . '>';
                    return $v['wrap'] === 'link' ? '<a href="' . $url . '">' . $img . '</a>' : $img;
                };
                $img = $imageTag('{$bpSrc}', $alt);
                if ($all && $fallback) {
                    $empty = $imageTag(self::html($path), $v['alt'] === 'description' ? $title : $alt);
                    $end = '{foreachelse}' . $empty . $end;
                }
                return $start . '{var $bpSrc = ' . $src . "}\n" . '{if $bpSrc}' . $img . '{/if}' . $end;
            case 'text':
                $mod = match ($v['process']) {
                    'none' => '',
                    'plain' => '|plain',
                    'sentence' => '|sentence',
                    'excerpt' => '|excerpt:' . $v['length'] . ':' . self::literal($v['suffix']),
                    default => '|' . $v['process'] . ':' . $v['length'],
                };
                $text = '{' . $expr . $mod . '}';
                return match ($v['wrap']) {
                    'link' => '<a href="' . $url . '">' . $text . '</a>',
                    'none' => $text,
                    default => '<' . $v['wrap'] . '>' . $text . '</' . $v['wrap'] . '>',
                };
            case 'date':
                $mod = match ($v['style']) {
                    'long', 'day' => "calendar:'{$v['style']}'",
                    'relative' => 'relative',
                    default => 'dateFormat:' .
                        self::literal($v['style'] === 'custom' ? $v['pattern'] : $v['style']),
                };
                return '{' . $item . '.date|' . $mod . '}';
            case 'number':
                $start = $xf ? '{if ' . $expr . '|isNumeric}' : '';
                $end = $xf ? '{/if}' : '';
                $number = '{' . $expr . ($v['format'] === 'yes' ? '|number:' . $v['digits'] : '') . '}';
                if ($v['noun'] === 'none') {
                    return $start . $number . $end;
                }
                $forms = match ($v['noun']) {
                    'comments' => ['комментарий', 'комментария', 'комментариев'],
                    'views' => ['просмотр', 'просмотра', 'просмотров'],
                    'votes' => ['голос', 'голоса', 'голосов'],
                    'news' => ['новость', 'новости', 'новостей'],
                    'rubles' => ['рубль', 'рубля', 'рублей'],
                    'days' => ['день', 'дня', 'дней'],
                    'hours' => ['час', 'часа', 'часов'],
                    'minutes' => ['минута', 'минуты', 'минут'],
                    default => [$v['one'], $v['few'], $v['many']],
                };
                $examples = "1 $forms[0] · 2 $forms[1] · 5 $forms[2] · 21 $forms[0]";
                return $start .
                    $number .
                    ' {' .
                    $expr .
                    '|declension:' .
                    implode(':', array_map(self::literal(...), $forms)) .
                    '}' .
                    $end;
            case 'category':
                $all = $v['which'] === 'all';
                $id = match ($v['which']) {
                    'all' => '$bpId',
                    'index' => $item . '.categories[' . ($v['index'] - 1) . ']',
                    default => $item . '.categoryId',
                };
                $cat = fn($property) => '{' .
                    $id .
                    "|category:'$property':" .
                    (int) ($v['parent'] === 'yes') .
                    ($property === 'icon' ? $fallback : '') .
                    '}';
                $body = match ($value) {
                    'link' => '<a href="' . $cat('url') . '">' . $cat('name') . '</a>',
                    'icon' => '<img src="' . $cat('icon') . '" alt="' . $cat('name') . '">',
                    default => $cat($value),
                };
                $body = '{if ' . $id . '}' . $body . '{/if}';
                return $all
                    ? '{foreach ' . $item . '.categories as $bpIndex => $bpId}' . $sep . $body . '{/foreach}'
                    : $body;
            case 'author':
                $profile = '{' . $item . '.author|profileUrl}';
                $img = '<img src="{$bpAuthor|avatar}" alt="{' . $item . '.author}">';
                $fullname = '{$bpAuthor.fullname|fallback:' . $item . '.author}';
                $start = '{var $bpAuthor = ' . $item . "|author}\n";
                return match ($value) {
                    'name' => '{' . $item . '.author}',
                    'id' => '{' . $item . '.authorId}',
                    'url' => $profile,
                    'link' => '<a href="' . $profile . '">{' . $item . '.author}</a>',
                    'avatar' => $start . $img,
                    'card' => $start . '<a href="' . $profile . '">' . $img . ' ' . $fullname . '</a>',
                    default => $start . $fullname,
                };
            case 'fields':
                $image = false;
                foreach (Generator::fields() as $f) {
                    if ('xf:' . $f['name'] === $source) {
                        $image = in_array($f['type'], ['image', 'imagegalery']);
                    }
                }
                $part = $image ? '$bpValue.url' : '$bpValue';
                $body = match ($value) {
                    'exists' => self::html($v['filled']),
                    'image' => '<img src="{$bpValue.url}" alt="{$bpValue.alt}">',
                    'number' => '{$bpValue|number}',
                    'list' => '<span>{' . $part . '}</span>',
                    default => '{' . $part . '}',
                };
                if ($value === 'exists') {
                    return '{if ' . $values . '}' . $body . '{else}' . self::html($v['empty']) . '{/if}';
                }
                Options::check($image || !in_array($value, ['image', 'url']), 'типа поля изображения');
                Options::check(!$image || $value !== 'number', 'числового поля');
                return '{foreach ' .
                    $values .
                    ' as $bpIndex => $bpValue}' .
                    $sep .
                    $body .
                    '{foreachelse}' .
                    self::html($v['empty']) .
                    '{/foreach}';
            case 'tags':
                $body = match ($value) {
                    'link' => '<a href="{$bpValue|tagUrl}">{$bpValue}</a>',
                    'span' => '<span>{$bpValue}</span>',
                    default => '{$bpValue}',
                };
                return '{foreach ' .
                    $item .
                    '.tags' .
                    ($v['limit'] ? '|limit:' . $v['limit'] : '') .
                    ' as $bpIndex => $bpValue}' .
                    $sep .
                    $body .
                    '{/foreach}';
            case 'comments':
                if ($value === 'count') {
                    return '{' .
                        $item .
                        '.commentsCount} {' .
                        $item .
                        ".commentsCount|declension:'комментарий':'комментария':'комментариев'}";
                }
                $date = "{\$bpComment.date|dateFormat:'d.m.Y H:i'}";
                $body = match ($value) {
                    'date' => $date,
                    'text' => '{$bpComment.text}',
                    'author' => '{$bpComment.author}',
                    default => '<strong>{$bpComment.author}</strong> ' . $date . '<p>{$bpComment.text}</p>',
                };
                return '{foreach ' .
                    $item .
                    '.comments|limit:' .
                    $v['limit'] .
                    ' as $bpComment}<div>' .
                    $body .
                    '</div>{foreachelse}Нет комментариев{/foreach}';
            case 'condition':
                $test = $xf ? $values : ($source === 'logged' ? '$user.id' : $expr);
                if (in_array($source, ['rating', 'commentsCount', 'votesCount', 'views'])) {
                    $op = [
                        'gt' => '>',
                        'gte' => '>=',
                        'eq' => '==',
                        'ne' => '!=',
                        'lt' => '<',
                        'lte' => '<=',
                    ][$v['operator']];
                    $test .= " $op " . $v['compare'];
                }
                return '{if ' .
                    $test .
                    '}' .
                    self::html($v['then']) .
                    ($v['otherwise'] !== '' ? '{else}' . self::html($v['otherwise']) : '') .
                    '{/if}';
            case 'group':
                $by = match ($v['key']) {
                    'chunk' => 'chunk:' . $v['count'],
                    'day' => "groupByDate:'d.m.Y'",
                    'month' => "groupByDate:'m.Y'",
                    'year' => "groupByDate:'Y'",
                    default => "groupBy:'{$v['key']}'",
                };
                $heading = match ($v['key']) {
                    'chunk' => '',
                    'categoryId' => "<h3>{\$bpKey|category:'name'}</h3>",
                    default => '<h3>{$bpKey}</h3>',
                };
                return '{foreach $list|' .
                    $by .
                    " as \$bpKey => \$bpGroup}\n<section>$heading\n  {foreach \$bpGroup as $item}\n    <article>$link</article>\n  {/foreach}\n</section>\n{/foreach}";
            case 'navigation':
                return "<div data-bp-items>\n{foreach \$list as $item}\n  <article data-bp-item=\"{" .
                    $item .
                    ".id}\">$link</article>\n{foreachelse}\n  <p>Нет доступных новостей</p>\n{/foreach}\n</div>" .
                    ($v['mode'] === 'off' ? '' : "\n{include 'pagination.tpl'}");
        }
        throw new \InvalidArgumentException('Неизвестный хелпер');
    }
}
