# Справочник BlockPro 7

Путь вызова фиксирован. Пример с навигацией

    {include file="engine/modules/blockpro.php?template=simple&limit=5&sort=date&nav=pages"}

## Выборка

| Параметры | Значение |
|---|---|
| template | Имя без расширения и пути. По умолчанию default. В комплекте также simple и top |
| limit, offset | 1–50 и 0–5000. По умолчанию 10 и 0 |
| sort | top, date, id, views, rating, comments, votes, title, author, symbol, editdate, download, hit, random, ids, xf:имя, xfnum:имя |
| order | desc или asc. Для ids, random и related направление и fixed=first не задаются |
| fixed, main | any, only, without. Для fixed также first |
| ids, excludeIds | До 100 уникальных ID, например 42,7,10-12. sort=ids восстанавливает этот порядок |
| categories, excludeCategories | ID категорий. subCategories и excludeSubCategories расширяют свой список при значении 1 |
| categoryMode | any, all, only. Для only одна категория. Расширение включаемых категорий доступно в any |
| authors, tags, symbols | Имена авторов, теги, символьный каталог. Исключения через excludeAuthors, excludeTags, excludeSymbols |
| related | ID источника. Не совмещать с ids или sort. Значение related_ids=0 у источника означает пустой список |
| days, period, from, to | Один режим. Последние 1–3650 суток, today или yesterday, либо даты ДД-ММ-ГГГГ с включённым последним днём |
| comments | 1–50 при limit=1. Без параметра комментарии не загружаются |
| countMode | Только для nav=pages. По умолчанию auto возвращает точное количество. limited ограничивает подсчёт 100 страницами. |
| nav, page | 0, 1, pages, more или infinite. Страницы 1–100, без навигации только 1. random несовместим с навигацией |
| future | 1 включает афишу с будущей датой. По умолчанию 0. Действуют ограничения DLE на просмотр будущих публикаций |
| dayCount | От 1 до days. Выбирает календарные дни у дальней границы периода. При future=1&days=6&dayCount=4 выбираются дни от +2 до +5 включительно. Без dayCount параметр days задаёт число суток от текущего момента |
| ttl | Без параметра ID хранятся до очистки кеша DLE. 0 отключает кеш ID, 1–3600 задаёт срок в секундах. Кеш пропускается для обычного предпросмотра, random, days и related |

Повторяйте where[] для обязательных условий и any[] для одной группы альтернатив. Всего до 12 условий. Значения свободного текста кодируйте в UTF-8 для URL. Операнд до 200 байт.

- views, rating, comments, votes, user, fixed, main, allowComments, allowRate, noIndex поддерживают eq, ne, gt, gte, lt, lte.
- title, author, symbol поддерживают eq, ne, contains. tag поддерживает eq и ne.
- title, story, fullStory и xf:имя поддерживают exist и отрицание через ! перед именем. У exist нет операнда.
- Для xf:имя доступны текстовые сравнения, числовые границы, item и notItem для множественных полей. Например where[]=xf:price:gte:1000.

Значение this требует источника на странице. Для ID и related это новость, для категорий текущая категория, для authors профиль или автор новости, для tags тег или теги новости, для symbols символ каталога. xf:city:eq:this берёт скалярное значение поля city у новости. literal:this передаёт буквальный текст. Пропуск источника не снимает ограничение.

## Fenom

В шаблоне доступны $list, $site (url, title, skin), $user (id, name, group), $block (параметры), $pagination. По умолчанию HTML экранируется.

    <div data-bp-items>
    {foreach $list as $item}
      <article data-bp-item="{$item.id}">
        <a href="{$item.url}">{$item.title}</a>
        <p>{$item.story|excerpt:140}</p>
        <time>{$item.date|dateFormat:'d.m.Y'}</time>
      </article>
    {foreachelse}
      <p>Нет доступных новостей</p>
    {/foreach}
    </div>
    {include 'pagination.tpl'}

Элемент содержит id, title, url, slug, date, author, authorId, story, hasFullStory, categories, categoryId, tags, xfields, views, rating, votesCount, commentsCount, isFixed, isNew, isUpdated, comments. Дата в секундах Unix. Повторяемые поля возвращаются массивами. Для локальных изображений используются url, alt, thumb, medium.

Помощники author($item) и fullStory($item) загружают данные сразу для всей порции при первом обращении. Модификаторы доступны через |. Для текста есть plain, excerpt, limit, words, sentence. Для дат и чисел есть dateFormat, timeAgo, declension, number, isNumeric. Для коллекций есть groupBy, groupByDate, chunk, pluck, json, jsonDecode. Для изображений есть image, images и resize. Пример локального кадрирования из текста новости — {$item.story|image|resize:320:180:'fit'}.

## Навигация

У $pagination есть enabled, mode, page, limit, offset, count, prev, next, hasMore, total, pages, links, truncated. Итог и номера вычисляются только для pages. Ссылки содержат page и url. Сохраняйте единственный data-bp-items, его прямые дочерние data-bp-item и все панели data-bp-nav при добавлении порций.

При nav=pages и countMode=auto точное количество вычисляется после offset. Если подходящих публикаций больше 100 страниц, ссылки ограничены 100 страницами. В режиме countMode=limited модуль запрашивает максимум 100 × limit + 1 ID. Когда последняя запись подтверждает превышение лимита, pages равно 100, truncated равно true, total равно null. Иначе total остаётся точным. Режим limited использует отдельный ключ кеша. Пример для шаблона, который не выводит точное количество публикаций

```html
{include file="engine/modules/blockpro.php?nav=pages&limit=10&sort=date&countMode=limited"}
```

При включённой навигации кеш хранит упорядоченные ID первых 100 страниц после offset (до 5000 ID) и, если оно известно, общее количество. При превышении 100 страниц режимы 1, more и infinite сохраняют truncated=true и total=null без отдельного COUNT. Если затем понадобятся номера страниц, модуль сформирует новую версию с точным количеством. Старая останется доступной в пределах срока и глубины истории. Режимы 1, pages, more и infinite делят одну выборку при одинаковых параметрах, пользователе, правах, языке и теме. Шаблон, комментарии и номер страницы на ключ не влияют. Данные и права проверяются заново при каждом выводе. Если публикация стала недоступной, страница может стать короче. Новые обращения без версии перестроят такой список.

Версия зависит от порядка ID, их состава, общего количества и ключа выборки. AJAX получает её из bpnav, обычные ссылки передают bp_ver_… рядом с bp_page_…. В одной записи news помещаются текущая и до трёх предыдущих версий. После истечения ttl или снятия версии продолжить просмотр можно до 15 минут, пока версия не вытеснена или кеш не очищен. Истёкшие записи отбрасываются при следующей записи. При потере версии AJAX возвращает HTTP 410, карточки остаются на месте. Полный GET показывает актуальную страницу с уведомлением.

На вкладке «Результат» включите «Проверить с кешированием» и нажмите «Обновить» дважды. Диагностический кеш администратора отделён от публичного. В metrics.cache смотрите status (bypass, miss, hit, unavailable), reason, strategy, ttl, page и limit. Для сохранённого списка с навигацией доступны version, created (Unix), age и remaining в секундах, cachedIds и total. Пустой remaining означает отсутствие ограничения по ttl.

В «Диагностике» кнопка «Показать план SQL-запроса» раскрывает EXPLAIN конкретного SELECT. Сервер получает планы после замера блока только для административного предпросмотра. Строки в EXPLAIN отражают оценку оптимизатора. В metrics.strategy значение date_index означает обход от таблицы публикаций через STRAIGHT_JOIN, фактический индекс выбирает СУБД. Остальные варианты — ids_first (сначала ID), direct (полные строки), cached_ids (готовый список) и related (нет исходной публикации для похожих). В ms.selectionDetails указаны затраты на отдельные этапы выборки в миллисекундах. Эти значения входят в selection.

В metrics.count поле strategy показывает способ подсчёта. exists проверяет доступность через подзапрос к post_extras для простой сортировки по дате. window_grouped считает публикации после группировки по ID для поддерживаемых сортировок без дополнительных языковых соединений. distinct означает отдельный COUNT(DISTINCT p.id), list — длину полного списка ID, limited — превышение 100 страниц, cache — чтение готовой версии, none — подсчёт не требуется. Отдельно указаны точность exact, значение total, наличие отдельного запроса separateQuery, превышение лимита truncated и причина резервного подсчёта fallback. Для оконного запроса время подсчёта входит в получение ID, отдельного замера COUNT нет.

AJAX использует временную конфигурацию bpnav на сутки независимо от ttl. При выключенном кеше DLE остаются обычные ссылки. События blockpro:beforeload, blockpro:loaded и blockpro:error всплывают от корня. В detail есть page, mode и action. Перед загрузкой можно вызвать preventDefault(). После успеха доступны items и hasMore, при ошибке code. История браузера не меняется.


## Модификаторы хелперов

Выражения для вставки внутри {foreach $list as $item}.

    {$item.categoryId|category:'name'}
    {$item.categoryId|category:'url':1}
    {$item.author|profileUrl}
    {$item|author|avatar}
    {$item.date|calendar:'day'}
    {$item.date|relative}
    {$item.story|excerpt:140:'…'}
    {$item|fieldText:'price'|fallback:'Цена не указана'}
    {foreach $item|fieldValues:'genre' as $genre}<span>{$genre}</span>{/foreach}
    {foreach $item.tags as $tag}<a href="{$tag|tagUrl}">{$tag}</a>{/foreach}

category принимает id, name, url, icon или description. Последний аргумент 1 выбирает родителя. calendar выводит дату с русским названием месяца, режим day заменяет ближайшие даты словами. relative показывает интервал до события или после него. fallback заменяет пустую строку и null, сохраняя ноль. fieldImage принимает имя поля и индекс с нуля, возвращает url, thumb, medium, alt. Комментарии содержат author, text и date.

Генератор на вкладке "Хелперы" строит код по серверной схеме. В условиях вводится обычный текст, разметку и дополнительные выражения добавляйте в файл шаблона. Настройки сохраняются в адресе админки. Учитывайте ограничение длины адреса DLE в 4096 байт.
