<?php
declare(strict_types=1);
namespace BlockPro\Admin;
use BlockPro\{Options, Templates, Database};

defined('DATALIFEENGINE') || exit();

final class Generator
{
    public static function lookup(array $input): array
    {
        $term = $input['term'] ?? '';
        if (!is_string($term) || trim($term) === '' || mb_strlen($term) > 100) {
            return [];
        }
        if ($input['lookup'] === 'news') {
            $search = Database::quote(
                '%' . strtr(trim($term), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%',
            );
            $id = (int) $term;
            $rows = $GLOBALS['db']->super_query(
                'SELECT id,title FROM ' .
                    PREFIX .
                    "_post WHERE approve=1 AND (id=$id OR title LIKE $search ESCAPE '!') ORDER BY (id=$id) DESC,id DESC LIMIT 15",
                true,
                false,
            );
            return array_map(
                static fn($r) => [
                    'label' =>
                        '#' .
                        $r['id'] .
                        ' ' .
                        html_entity_decode(strip_tags($r['title']), ENT_QUOTES, 'UTF-8'),
                    'value' => (string) $r['id'],
                ],
                $rows ?: [],
            );
        }
        $source = match ($input['lookup']) {
            'authors' => [PREFIX . '_post', 'autor'],
            'tags' => [\DLELanguage::TagsTable(), 'tag'],
            default => null,
        };
        if (!$source) {
            return [];
        }
        [$table, $column] = $source;
        $prefix = Database::quote(strtr(trim($term), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
        $rows = $GLOBALS['db']->super_query(
            "SELECT DISTINCT $column FROM $table bp_values WHERE $column LIKE $prefix ESCAPE '!' ORDER BY $column LIMIT 25",
            true,
            false,
        );
        return array_column($rows ?: [], $column);
    }

    public static function fields(): array
    {
        if (!class_exists(\DLEXFields::class)) {
            return [];
        }
        \DLEXFields::Init();
        $result = [];
        foreach (\DLEXFields::$fields['fields'] ?? [] as $key => $field) {
            $name = $field['name'] ?? $key;
            $groups = (array) ($field['allow_view_usergroups'] ?? []);
            if (is_string($field['allow_view_usergroups'] ?? null)) {
                $groups = explode(',', $field['allow_view_usergroups']);
            }
            if (!empty($groups[0]) && !in_array(1, $groups)) {
                continue;
            }
            $result[] = [
                'name' => $name,
                'multiple' =>
                    !empty($field['dynamic']) ||
                    !empty($field['allow_multi']) ||
                    !empty($field['use_as_links']),
                'label' => html_entity_decode(strip_tags($field['description'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'type' => $field['type'],
            ];
        }
        return $result;
    }

    public static function schema(): array
    {
        $templates = (new Templates($GLOBALS['config']['skin']))->sources;
        unset($templates['pagination']);
        $fields = self::fields();
        return [
            'smartCache' => \BlockPro\CacheInvalidation::enabled(),
            'cacheIntegration' => defined('DLELanguage::BP7_CACHE_MATCH'),
            'helpers' => Helpers::schema($fields),
            'xfields' => $fields,
            'categories' => array_map(static fn($cat) => $cat['name'], $GLOBALS['cat_info'] ?? []),
            'siteTime' => date('Y-m-d H:i', $GLOBALS['_TIME'] ?? time()),
            'defaults' => Options::defaults(),
            'ranges' => Options::RANGE,
            'choices' => Options::ENUM,
            'sorts' => Options::SORT,
            'numbers' => Options::NUMBER,
            'templates' => $templates,
        ];
    }

    public static function show(): void
    {
        echo <<<'HTML'
        <section class="bp-editor">
          <nav class="bp-actions" aria-label="BlockPro">
            <button type="button" class="btn" data-tab-name="params">Параметры</button>
            <button type="button" class="btn" data-tab-name="result">Результат</button>
            <button type="button" class="btn" data-tab-name="helpers">Хелперы</button>
            <button type="button" class="btn" data-tab-name="widgets">Виджеты</button>
            <button type="button" class="btn" data-tab-name="settings">Настройки</button>
            <a class="btn" href="https://blockpro.ru/" target="_blank" rel="noopener noreferrer">Документация</a>
          </nav>
          <section class="panel bp-pad" data-pane="widgets" hidden>
            <h2>Виджеты для других сайтов</h2>
            <p>Виджет показывает заголовки и ссылки для гостей без оформления шаблона, комментариев и навигации. Афиша и параметры, требующие контекста страницы, недоступны.</p>
            <div class="bp-actions">
              <input class="form-control" data-widget-name maxlength="120" placeholder="Название виджета" aria-label="Название виджета">
              <button type="button" class="btn btn--primary" data-widget-create>Сохранить текущую выборку как черновик</button>
            </div>
            <p role="status" data-widget-status></p>
            <div data-widget-list></div>
          </section>
          <section class="panel setgrp" data-pane="settings" hidden>
            <div class="panel__h"><h2>Настройки всех блоков сайта</h2></div>
            <div class="srows" data-settings></div>
          </section>
          <div role="alert" data-warning></div>
          <div class="panel bp-pad" data-output>
            <div class="bp-actions bp-output-head"><b>Строка подключения</b>
              <button class="btn" type="button" data-fold aria-expanded="true">Свернуть строку</button>
            <button class="btn" type="button" data-undo hidden>Отменить сброс</button>
              <button type="button" class="btn" data-act="import">Загрузить строку</button>
              <button type="button" class="btn" data-act="reset">Сбросить всё</button>
              <button type="button" class="btn" data-act="copy">Скопировать</button>
              <button type="button" class="btn btn--primary" data-act="preview">Предпросмотр</button>
            </div>
            <textarea aria-label="Строка подключения" class="form-control" readonly rows="2" dir="ltr" data-line></textarea>
            <div class="bp-actions" data-summary></div>
            <div role="status" data-status></div>
          </div>
          <div class="setwrap" data-pane="params">
            <aside class="setnav panel"><div class="bp-pad"><input type="search" class="form-control" data-search aria-label="Поиск параметров" placeholder="Поиск параметров"></div><nav class="sidenav" aria-label="Разделы параметров" data-menu></nav></aside>
            <div class="setbody article-form" data-fields></div>
          </div>
          <div data-pane="helpers" hidden>
            <div class="setwrap">
              <aside class="setnav panel"><nav class="sidenav" aria-label="Хелперы" data-helper-menu></nav></aside>
              <div class="setbody article-form"><div class="bp-helper-layout">
                <section class="panel setgrp">
                  <div class="panel__h"><h2 data-helper-title></h2></div>
                  <div class="bp-pad" data-helper-help></div>
                  <div class="bp-actions bp-pad" data-helper-presets></div>
                  <div class="srows" data-helper-fields></div>
                </section>
                <section class="panel bp-pad bp-helper-output">
                  <label><b>Код для шаблона Fenom</b><textarea class="form-control" readonly rows="4" dir="ltr" data-code></textarea></label>
                  <p data-helper-hint></p>
                  <div class="bp-actions">
                    <button class="btn" type="button" data-helper-reset>Сбросить</button>
                    <button class="btn" type="button" data-helper-copy>Скопировать</button>
                    <button class="btn btn--primary" type="button" data-helper-preview>Предпросмотр</button>
                  </div>
                  <p role="status" data-helper-status></p>
                  <div data-helper-result hidden>
                    <h3>Результат</h3><div data-helper-view></div>
                    <details><summary>Исходный HTML</summary><pre data-helper-source></pre></details>
                  </div>
                </section>
              </div></div>
            </div>
          </div>
          <div data-pane="result" hidden>
          <div class="bp-actions"><button type="button" class="btn" data-widget-open>Создать виджет</button>
          <button type="button" class="btn" data-edit>Изменить параметры</button></div>
          <div class="panel bp-pad"><label><input type="checkbox" class="switch" data-test-cache> Проверить с кешированием</label>
          <small>Отдельный кеш администратора. Нажмите «Обновить» повторно для проверки попадания.</small></div>
          <details class="panel bp-pad"><summary>Контекст предпросмотра</summary>
          <p>Значения для подстановки this. В строку подключения они не попадут.</p>
          <div class="bp-grid" data-context></div></details>
          <section class="panel bp-pad" data-result hidden>
            <h3>Предпросмотр от имени администратора</h3>
            <p data-stats></p><div data-view></div>
            <details><summary>Исходный HTML</summary><pre data-source></pre></details>
            <details data-diagnostics>
              <summary>Диагностика</summary>
              <div data-timings></div>
              <div data-cache-info></div>
              <div data-sql></div>
              <details><summary>Исходные данные JSON</summary><pre data-metrics></pre></details>
            </details>
          </section>
          </div>
        </section>
        HTML;
    }
}
