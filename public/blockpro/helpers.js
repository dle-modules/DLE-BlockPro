window.BlockProHelpers = function (owner, cfg, root, mark, sync, context) {
  const panel = root.querySelector('[data-pane=helpers]');
  const get = (k) => panel.querySelector('[data-helper-' + k + ']');
  const menu = get('menu'),
    fields = get('fields'),
    code = panel.querySelector('[data-code]'),
    status = get('status');
  const schema = cfg.helpers,
    controls = new Map(),
    saved = new Map(),
    prefix = 'bph-' + Math.random().toString(36).slice(2);
  let key = 'image',
    active = false,
    timer,
    revision = 0,
    news;
  function create(parent, tag, cls, text) {
    const el = document.createElement(tag);
    el.className = cls || '';
    if (text) el.textContent = text;
    parent.append(el);
    return el;
  }
  for (const [name, [title]] of Object.entries(schema)) {
    const a = create(menu, 'a');
    a.href = '#' + prefix + name;
    a.dataset.helper = name;
    create(a, 'span', '', title);
  }
  function dispose() {
    clearTimeout(timer);
    revision++;
    if (news) window.DLEtokens(news, 'destroy');
    news = null;
    window.DLEFields?.destroy(fields);
    fields.replaceChildren();
    controls.clear();
  }
  owner.cleanups.add(dispose);
  const presets = {
    image: {
      'Из краткой новости': { source: 'story', which: 'first' },
      'Из полной новости': { source: 'full', which: 'first' },
      'Миниатюра 300 × 200': { process: 'fit', width: '300', height: '200', which: 'first' },
      'С заглушкой': { fallback: 'default', which: 'first' },
      Галерея: { which: 'all' },
    },
    navigation: {
      Страницы: { mode: 'pages' },
      'Показать ещё': { mode: 'more' },
      'Бесконечная прокрутка': { mode: 'infinite' },
    },
  };
  function draw() {
    dispose();
    const [title, specs, help] = schema[key];
    get('title').textContent = title;
    get('help').textContent = help;
    const toolbar = get('presets');
    toolbar.replaceChildren();
    toolbar.hidden = !presets[key];
    if (presets[key]) {
      create(toolbar, 'b', '', 'Примеры');
      for (const [label, options] of Object.entries(presets[key])) {
        const btn = create(toolbar, 'button', 'btn', label);
        btn.type = 'button';
        btn.onclick = () => {
          saved.set(key, { ...saved.get(key), ...options });
          draw();
          sync();
        };
      }
    }
    if (key === 'comments') {
      const change = create(get('help'), 'button', 'btn', 'К настройкам комментариев');
      change.type = 'button';
      change.onclick = () => {
        root.querySelector('[data-tab-name=params]').click();
        root
          .querySelector(
            '[data-section=' +
              (root.querySelector('[data-key=limit]').value === '1' ? 'modes' : 'basic') +
              ']',
          )
          .click();
      };
    }
    for (const a of menu.children) {
      if (a.dataset.helper === key) a.setAttribute('aria-current', 'page');
      else a.removeAttribute('aria-current');
    }
    const form = { ...specs, variable: ['Переменная публикации', 'item'] };
    if (!['group', 'navigation'].includes(key))
      form.loop = ['Код для вставки', { no: 'Фрагмент внутри цикла', yes: 'Полный цикл по публикациям' }];
    form.id = ['Публикация для проверки', ''];
    for (const [name, [caption, spec, when]] of Object.entries(form)) {
      const row = create(fields, 'div', 'srow'),
        desc = create(row, 'div', 'srow__t'),
        label = create(desc, 'label', '', caption);
      const box = create(row, 'div', 'srow__f');
      const number = Array.isArray(spec) && spec.length === 3 && typeof spec[0] === 'number';
      const select = typeof spec === 'object' && !number;
      const el = create(box, select ? 'select' : 'input', select ? 'uniform' : 'form-control');
      el.id = label.htmlFor = prefix + name;
      el.dataset.option = name;
      if (select) {
        el.dataset.dleSelect = 'single';
        for (const [value, title] of Object.entries(spec)) el.add(new Option(title, value));
        if (!el.length) {
          el.add(new Option('Нет доступных полей', ''));
          el.disabled = true;
        }
      } else if (number) {
        el.type = 'number';
        el.min = spec[1];
        el.max = spec[2];
      } else el.maxLength = 180;
      const initial = select ? el.value : number ? String(spec[0]) : spec;
      const value = saved.get(key)?.[name];
      el.value = typeof value === 'string' && (!select || Object.hasOwn(spec, value)) ? value : initial;
      controls.set(name, { el, initial, when, row });
      if (name === 'variable') create(desc, 'small', '', 'Без знака $. Например, item или news.');
      if (name === 'id') {
        create(
          desc,
          'small',
          '',
          'Оставьте пустым для текущей выборки или найдите новость по ID или заголовку.',
        );
        if (window.DLEtokens) {
          news = el;
          window.DLEtokens(el, {
            source: new URL('?mod=blockpro&lookup=news', owner.url).href,
            single: true,
            createTokensOnBlur: true,
          });
          label.htmlFor = window.DLEtokens(el, 'instance').input.id;
        }
      }
    }
    window.DLEFields?.init(fields);
    refresh();
  }
  function refresh() {
    const data = {};
    for (const [name, { el, initial, when, row }] of controls) {
      if (when) {
        const [parent, values] = when.split('='),
          source = controls.get(parent);
        row.hidden =
          source.row.hidden ||
          !values
            .split(',')
            .some((v) => (v === 'xf:' ? source.el.value.startsWith(v) : source.el.value === v));
      }
      if (
        key === 'category' &&
        ['fallback', 'path'].includes(name) &&
        controls.get('value').el.value !== 'icon'
      )
        row.hidden = true;
      if (key === 'category' && name === 'separator') row.hidden = controls.get('which').el.value !== 'all';
      if (key === 'category' && name === 'fallback' && controls.get('value').el.value === 'icon')
        row.hidden = false;
      if (key === 'image' && name === 'alt') {
        const description = el.querySelector('[value=description]');
        description.disabled = !controls.get('source').el.value.startsWith('xf:');
        if (description.disabled && el.value === 'description') el.value = 'title';
        window.DLEFields?.init(el);
      }
      if (key === 'fields' && name === 'value') {
        const field = cfg.xfields.find((f) => 'xf:' + f.name === controls.get('source').el.value);
        const image = ['image', 'imagegalery'].includes(field?.type);
        for (const o of el.options)
          o.disabled = image ? o.value === 'number' : ['url', 'image'].includes(o.value);
        if (el.selectedOptions[0]?.disabled) el.value = 'text';
        window.DLEFields?.init(el);
      }
      mark(
        row,
        el.value !== initial,
        el.options ? Array.from(el.options).find((o) => o.value === initial)?.text : initial,
      );
      if (!row.hidden && el.value !== initial) data[name] = el.value;
    }
    saved.set(key, data);
    clearTimeout(timer);
    revision++;
    get('result').hidden = true;
    code.value = '';
    get('copy').disabled = true;
    get('hint').textContent = '';
    status.textContent = 'Подготовка кода…';
    timer = setTimeout(() => request(false), 180);
  }
  async function request(render) {
    clearTimeout(timer);
    const version = ++revision;
    const body = new URLSearchParams({
      action: 'helper',
      helper: key,
      settings: JSON.stringify(saved.get(key)),
      render: render ? '1' : '0',
      user_hash: window.dle_login_hash,
      includeLine: root.querySelector('[data-line]').value,
      previewContext: JSON.stringify(context()),
    });
    status.textContent = render ? 'Предпросмотр…' : 'Подготовка кода…';
    get('result').hidden = true;
    try {
      const result = await owner.request(new URL('?mod=blockpro', owner.url).href, { method: 'POST', body });
      if (version !== revision || owner.dead) return;
      const r = result?.payload;
      if (result?.status !== 'success') throw Error(r?.message || 'Проверьте параметры');
      code.value = r.code;
      code.rows = Math.min(14, Math.max(3, r.code.split('\n').length + 1));
      get('copy').disabled = false;
      get('hint').textContent = r.hint ? 'Для строки подключения: ' + r.hint : '';
      if (r.examples) get('hint').textContent = r.examples;
      status.textContent = '';
      if (render) {
        get('view').innerHTML = r.displayHtml;
        get('source').textContent = r.renderedHtml;
        get('result').hidden = false;
        status.textContent = !r.count
          ? 'В выборке нет публикаций'
          : !r.renderedHtml.trim()
            ? 'Нет данных для этого фрагмента'
            : 'Проверено в Fenom. Публикаций в выборке: ' + r.count;
      }
    } catch (e) {
      if (version === revision && !owner.dead) status.textContent = e.message;
    }
  }
  function changed(event) {
    if (!event.target.matches('[data-option]')) return;
    refresh();
    sync();
  }
  owner.listen(fields, 'input', changed);
  owner.listen(fields, 'change', changed);
  owner.listen(menu, 'click', (event) => {
    const a = event.target.closest('[data-helper]');
    if (!a) return;
    event.preventDefault();
    key = a.dataset.helper;
    draw();
    sync('push');
  });
  owner.listen(get('reset'), 'click', () => {
    saved.delete(key);
    draw();
    sync();
  });
  owner.listen(get('preview'), 'click', () => request(true));
  owner.listen(get('copy'), 'click', async () => {
    code.select();
    try {
      if (navigator.clipboard) await navigator.clipboard.writeText(code.value);
      else if (!document.execCommand('copy')) throw Error();
      status.textContent = 'Код скопирован';
    } catch {
      status.textContent = 'Скопируйте выделенный код вручную';
    }
  });
  return {
    activate(on) {
      if (on && !active) draw();
      if (!on && active) dispose();
      active = on;
    },
    load(q, extra) {
      if (Object.hasOwn(schema, q.get('helper'))) key = q.get('helper');
      for (const [name, v] of Object.entries(extra.helpers || {}))
        if (Object.hasOwn(schema, name) && v && typeof v === 'object') saved.set(name, v);
    },
    save(q, extra, tab) {
      if (tab === 'helpers' || key !== 'image') q.set('helper', key);
      const entries = [...saved].filter(([, obj]) => Object.keys(obj).length);
      if (entries.length) extra.helpers = Object.fromEntries(entries);
    },
  };
};
