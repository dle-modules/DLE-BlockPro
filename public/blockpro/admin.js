DLEWorkspace.register('blockpro', (owner, cfg) => {
  const root = owner.root.querySelector('.bp-editor');
  const get = (name) => root.querySelector('[data-' + name + ']');
  const status = get('status');
  const fields = new Map(),
    context = new Map();
  const labels = {
    template: 'Шаблон',
    limit: 'Количество',
    sort: 'Сортировка',
    order: 'Направление',
    categories: 'Категории',
    subCategories: 'С подкатегориями',
    categoryMode: 'Совпадение',
    excludeCategories: 'Исключить категории',
    excludeSubCategories: 'Исключить подкатегории',
    ids: 'Публикации',
    excludeIds: 'Исключить публикации',
    offset: 'Пропустить',
    fixed: 'Закреплённые',
    main: 'На главной',
    authors: 'Авторы',
    excludeAuthors: 'Исключить авторов',
    tags: 'Теги',
    excludeTags: 'Исключить теги',
    symbols: 'Символы',
    excludeSymbols: 'Исключить символы',
    days: 'Количество дней',
    period: 'Период',
    from: 'С даты',
    to: 'По дату',
    related: 'Режим вывода похожих новостей',
    future: 'Режим афиши',
    dayCount: 'Длина интервала',
    comments: 'Комментарии',
    countMode: 'Подсчёт публикаций',
    nav: 'Навигация',
    page: 'Страница',
    ttl: 'Кеш ID в секундах',
  };
  const names = {
    id: 'ID публикации',
    xf: 'Допполе (текст)',
    xfnum: 'Допполе (число)',
    top: 'Топ',
    date: 'По дате',
    asc: 'По возрастанию',
    desc: 'По убыванию',
    any: 'Любые',
    only: 'Только',
    without: 'Без них',
    first: 'Сначала',
    all: 'Все',
    today: 'Сегодня',
    yesterday: 'Вчера',
    auto: 'Точное количество',
    limited: 'Только доступные страницы',
    pages: 'Номера страниц',
    more: 'Показать ещё',
    infinite: 'Прокрутка',
    0: 'Нет',
    1: 'Да',
    random: 'Случайно',
    rating: 'Рейтинг',
    views: 'Просмотры',
    votes: 'Голоса',
    comments: 'Комментарии',
    title: 'Заголовок',
    author: 'Автор',
    symbol: 'Символ',
    ids: 'Порядок ID',
    editdate: 'Дата правки',
    download: 'Скачивания',
    hit: 'Популярность',
  };
  const groups = {
    basic: ['Основные параметры', 'template limit offset sort order'],
    modes: ['Режимы вывода', 'related future comments'],
    dates: ['Период публикации', 'days dayCount period from to'],
    categories: ['Категории', 'categories categoryMode subCategories excludeCategories excludeSubCategories'],
    posts: ['Публикации', 'ids excludeIds fixed main'],
    authors: ['Авторы и теги', 'authors excludeAuthors tags excludeTags symbols excludeSymbols'],
    filters: ['Условия и допполя', ''],
    navigation: ['Навигация', 'nav page countMode'],
    cache: ['Кеширование', 'ttl'],
  };
  const hints = {
    template: 'Файл из папки blockpro. Шаблон темы имеет приоритет.',
    limit: 'От 1 до 50 публикаций. Для вывода комментариев выберите 1.',
    offset: 'Сколько публикаций пропустить в начале выборки (до 5000).',
    sort: 'Топ учитывает рейтинг, комментарии и просмотры. Для сортировки по допполю выберите тип сравнения и поле.',
    order: 'Направление сортировки публикаций.',
    related: 'ID исходной новости или this. Заменяет сортировку и список ID.',
    comments: 'До 50 комментариев. Доступно для одной публикации.',
    future:
      'Показывать только новости с будущей датой. В разделе «Период публикации» дни отсчитываются вперёд. Действуют права доступа DLE.',
    days: 'От 1 до 3650 суток назад или вперёд в режиме афиши. Очистите для выбора дат.',
    dayCount: 'Число календарных дней у дальней границы периода. Не больше значения days.',
    period: 'Сегодня или вчера. Очистите для ввода диапазона.',
    from: 'Первый день включительно.',
    to: 'Последний день включительно.',
    categories: 'Выберите категории или задайте ID, диапазон 2-5 либо this.',
    categoryMode: 'Любая из выбранных, все сразу или только одна категория.',
    subCategories: 'Расширить выборку дочерними категориями.',
    excludeCategories: 'Исключить категории по ID или текущую через this.',
    excludeSubCategories: 'Исключить также дочерние категории.',
    ids: 'Например, 5,8,11-15 или this. До 100 публикаций.',
    excludeIds: 'Список исключений, например 7,12-16.',
    fixed: 'Учитывать закрепление при отборе или сортировке.',
    main: 'Отбор по разрешению на вывод на главной странице.',
    authors: 'Логины через запятую или this для текущего автора.',
    tags: 'Теги через запятую или this для текущего тега.',
    symbols: 'Символы каталога через запятую или this.',
    countMode:
      'В ограниченном режиме доступны до 100 страниц. Если публикаций больше, total останется пустым.',
    nav: 'Выберите способ перехода между страницами. Для случайной сортировки недоступно.',
    page: 'Стартовая страница от 1 до 100.',
    ttl: 'Срок хранения списка ID в секундах. Пустое поле — без ограничения срока до очистки кеша DLE. 0 отключает кеш. Максимум 3600 секунд. Все страницы используют одну версию списка ID.',
  };
  const pickers = new Map();
  function syncPicker(k) {
    const picker = pickers.get(k);
    if (!picker) return;
    const ids = fields
      .get(k)
      .value.split(',')
      .map((v) => v.trim());
    for (const option of picker.options) option.selected = ids.includes(option.value);
    window.DLEmultiSelect(picker, 'refresh');
  }
  function node(parent, tag, text = '') {
    const el = document.createElement(tag);
    el.textContent = text;
    if (tag === 'input') el.className = 'form-control';
    if (tag === 'select') {
      el.className = 'uniform';
      el.dataset.dleSelect = 'single';
    }
    if (tag === 'button') {
      el.className = 'btn';
      el.type = 'button';
    }
    parent.append(el);
    return el;
  }
  function select(parent, items) {
    const el = node(parent, 'select');
    for (const value of items) el.add(new Option(names[value] || value || '-', value));
    return el;
  }
  function renderQueries(queries) {
    const list = get('sql');
    list.replaceChildren();
    const total = queries.reduce((sum, entry) => sum + entry.ms, 0);
    node(list, 'h4', 'SQL-запросы (' + queries.length + ') · ' + total.toFixed(3) + ' мс');
    queries.forEach(({ query, ms, plan }, i) => {
      const header = node(list, 'div');
      header.className = 'bp-actions';
      node(header, 'strong', 'Запрос ' + (i + 1) + ' · ' + ms.toFixed(3) + ' мс');
      if (navigator.clipboard) {
        const copy = node(header, 'button', 'Скопировать SQL');
        copy.addEventListener('click', async () => {
          try {
            await navigator.clipboard.writeText(query);
            copy.textContent = 'Скопировано';
          } catch {
            copy.textContent = 'Скопируйте запрос вручную';
          }
        });
      }
      node(list, 'pre', query);
      if (!Array.isArray(plan)) return;
      const toggle = node(header, 'button', 'Показать план SQL-запроса');
      const panel = node(list, 'div');
      panel.id = prefix + 'plan-' + i;
      panel.hidden = true;
      panel.className = 'bp-plan';
      toggle.setAttribute('aria-controls', panel.id);
      toggle.setAttribute('aria-expanded', 'false');
      toggle.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        toggle.setAttribute('aria-expanded', String(!panel.hidden));
        toggle.textContent = panel.hidden ? 'Показать план SQL-запроса' : 'Скрыть план SQL-запроса';
      });
      if (!plan.length) {
        node(panel, 'p', 'Сервер не вернул план выполнения.');
        return;
      }
      const table = node(panel, 'table');
      table.className = 'table';
      node(table, 'caption', 'EXPLAIN · Запрос ' + (i + 1) + '. Строки — оценка оптимизатора.');
      const head = node(node(table, 'thead'), 'tr');
      const columns = {
        id: 'ID',
        select_type: 'Выборка',
        table: 'Таблица',
        type: 'Доступ',
        key: 'Индекс',
        rows: 'Строки',
        Extra: 'Операции',
        possible_keys: 'Доступные индексы',
        ref: 'Связь',
        key_len: 'Длина ключа',
      };
      for (const title of Object.values(columns)) node(head, 'th', title).scope = 'col';
      const body = node(table, 'tbody');
      for (const item of plan) {
        const tr = node(body, 'tr');
        for (const key of Object.keys(columns)) node(tr, 'td', item[key] ?? '—');
      }
    });
  }
  const initial = (k) => String(cfg.defaults[k] || '');
  const prefix = 'bp-' + Math.random().toString(36).slice(2);
  const captions = {
    fixed: ['Показывать вместе с обычными', 'Только закреплённые', 'Только обычные', 'Вначале закреплённые'],
    main: [
      'Показывать все',
      'Показывать только опубликованные на главной',
      'Показывать только неопубликованные на главной',
    ],
  };
  const filterLabels = {
    title: 'Заголовок',
    author: 'Автор',
    tag: 'Тег',
    symbol: 'Символ',
    story: 'Краткая новость',
    fullStory: 'Полная новость',
    views: 'Просмотры',
    rating: 'Рейтинг',
    comments: 'Комментарии',
    votes: 'Голоса',
    user: 'ID автора',
    fixed: 'Закрепление',
    main: 'На главной',
    allowComments: 'Разрешены комментарии',
    allowRate: 'Разрешена оценка',
    noIndex: 'Запрет индексации',
  };
  const xfields = cfg.xfields.filter((field) =>
    ['text', 'textarea', 'select', 'yesorno', 'datetime'].includes(field.type),
  );
  function fieldSelect(parent, list, prefix = '') {
    const el = select(parent, []);
    for (const { name, label } of list)
      el.add(new Option(label ? label + ' (' + name + ')' : name, prefix + name));
    return el;
  }
  function choose(el, value) {
    if (value && !Array.from(el.options).some((o) => o.value === value))
      el.add(new Option(value + ' (недоступно)', value));
    el.value = value;
  }
  const counters = new Map();
  const tokens = new Set();
  const search = get('search');
  const views = { all: 'Все параметры', modified: 'Изменённые' };
  for (const [id, title] of Object.entries(views)) {
    const link = node(get('menu'), 'a', title);
    link.href = '#' + prefix + id;
    link.dataset.section = id;
    if (id === 'modified') node(link, 'span').className = 'bp-count bp-changed';
  }
  const empty = node(get('fields'), 'p');
  empty.hidden = true;
  const jump = (parent, text, fn) => {
    const btn = node(parent, 'button', text);
    btn.type = 'button';
    btn.className = 'btn';
    btn.onclick = fn;
    return btn;
  };
  for (const [id, [title, keys]] of Object.entries(groups)) {
    const link = node(get('menu'), 'a');
    node(link, 'span', title);
    const count = node(link, 'span', '0');
    count.className = 'bp-count';
    counters.set(id, count);
    link.href = '#' + prefix + id;
    link.dataset.section = id;
    const box = node(get('fields'), 'section');
    box.className = 'panel setgrp';
    box.id = prefix + id;
    box.dataset.group = id;
    node(node(box, 'div'), 'h2', title).parentNode.className = 'panel__h';
    const reset = jump(box.firstChild, 'Сбросить раздел', () => resetKeys(id));
    reset.dataset.resetGroup = id;
    const grid = node(box, 'div');
    grid.className = 'srows';
    if (id === 'cache' && typeof cfg.smartCache === 'boolean') {
      const row = node(get('settings'), 'div');
      row.className = 'srow';
      const desc = node(row, 'div');
      desc.className = 'srow__t';
      const label = node(desc, 'label', 'Умная очистка кеша ID');
      const field = node(row, 'div');
      field.className = 'srow__f';
      const toggle = node(field, 'input');
      toggle.id = label.htmlFor = prefix + 'smart-cache';
      toggle.type = 'checkbox';
      toggle.className = 'switch';
      toggle.checked = cfg.smartCache;
      toggle.disabled = !cfg.cacheIntegration;
      const hint = node(
        desc,
        'small',
        cfg.cacheIntegration
          ? 'Для всех блоков сайта. Сохранение очистит кеш ID BlockPro. В строку подключения не входит.'
          : 'Действует штатная очистка DLE. Проверьте установку XML-плагина.',
      );
      const save = node(field, 'button', 'Сохранить и очистить кеш ID');
      const purge = node(field, 'button', 'Очистить кеш ID всех блоков');
      purge.disabled = !cfg.cacheIntegration;
      save.type = 'button';
      save.className = 'btn btn--primary';
      save.disabled = true;
      const description = hint.textContent;
      owner.listen(toggle, 'change', () => {
        save.disabled = toggle.checked === cfg.smartCache;
        hint.textContent = description;
      });
      owner.listen(purge, 'click', () =>
        window.DLEconfirm(
          'Сбросить кеш ID всех блоков сайта?',
          'Очистка кеша',
          () => saveMode(true),
          purge,
          'Очистить',
        ),
      );
      owner.listen(save, 'click', () => saveMode(false));
      async function saveMode(clearOnly) {
        if (toggle.disabled) return;
        purge.disabled = true;
        save.disabled = true;
        const enabled = clearOnly ? cfg.smartCache : toggle.checked;
        toggle.disabled = true;
        try {
          const result = await owner.request(new URL('?mod=blockpro', owner.url).href, {
            method: 'POST',
            body: new URLSearchParams({
              action: 'cachemode',
              mode: clearOnly ? 'clear' : enabled ? 'smart' : 'native',
              user_hash: window.dle_login_hash,
            }),
          });
          if (result?.status !== 'success' || result.payload.smart !== enabled)
            throw Error(result?.payload?.message || 'Не удалось сохранить режим');
          cfg.smartCache = enabled;
          hint.textContent = clearOnly
            ? 'Кеш ID всех блоков очищен.'
            : 'Режим сохранён для всех блоков сайта. Кеш ID BlockPro очищен.';
          get('result').hidden = true;
        } catch (error) {
          toggle.checked = cfg.smartCache;
          hint.textContent = error.message;
        } finally {
          toggle.disabled = purge.disabled = false;
          save.disabled = toggle.checked === cfg.smartCache;
        }
      }
    }
    for (const k of keys.split(' ').filter(Boolean)) {
      const row = node(grid, 'div');
      row.className = 'srow';
      const desc = node(row, 'div');
      desc.className = 'srow__t';
      const titleLabel = node(desc, 'label', labels[k] + ' (' + k + ')');
      titleLabel.htmlFor = prefix + k;
      row.dataset.param = k;
      const revert = jump(desc, '↶', () => resetKeys(id, k));
      revert.dataset.revert = k;
      revert.setAttribute('aria-label', 'Сбросить ' + labels[k]);
      const hint = node(desc, 'small', (hints[k] || 'Исключаемые значения через запятую.') + ' ');
      hint.id = prefix + k + '-hint';

      const label = node(row, 'div');
      label.className = 'srow__f';
      const toggle = ['subCategories', 'excludeSubCategories', 'future'].includes(k);
      const choices = toggle ? null : k === 'sort' ? [...cfg.sorts, 'xf', 'xfnum'] : cfg.choices[k];
      const el = choices
        ? select(label, choices)
        : k === 'template'
          ? select(label, [])
          : node(label, 'input');
      if (toggle) {
        el.type = 'checkbox';
        el.className = 'switch';
      }
      if (captions[k]) Array.from(el.options).forEach((option, i) => (option.text = captions[k][i]));
      if (k === 'template') for (const name of Object.keys(cfg.templates)) el.add(new Option(name, name));
      if (k === 'sort') {
        const wrap = node(label, 'div');
        wrap.dataset.sortWrap = '';
        const name = fieldSelect(wrap, xfields);
        name.dataset.sortField = '';
        name.setAttribute('aria-label', 'Допполе сортировки');
        if (!xfields.length) {
          for (const opt of el.options) if (['xf', 'xfnum'].includes(opt.value)) opt.disabled = true;
          node(label, 'small', 'В DLE нет доступных допполей для сортировки.');
        }
      }
      if (k === 'future') {
        const example = node(desc, 'details');
        node(example, 'summary', 'Как отсчитываются дни');
        example.dataset.dayExample = '';
        node(example, 'p');
        node(example, 'div').className = 'bp-days';
        node(example, 'small');
      }
      if (cfg.ranges[k] && k !== 'related') {
        el.type = 'number';
        el.min = cfg.ranges[k][1];
        el.max = cfg.ranges[k][2];
      }
      el.id = titleLabel.htmlFor;
      el.setAttribute('aria-describedby', hint.id);
      if (['from', 'to'].includes(k)) {
        el.dataset.rel = 'calendardate';
        el.placeholder = 'ГГГГ-ММ-ДД';
        el.autocomplete = 'off';
        window.DLEUI?.calendar(el);
      }
      if (
        ['categories', 'excludeCategories'].includes(k) &&
        Object.keys(cfg.categories).length &&
        window.DLEmultiSelect
      ) {
        const picker = node(label, 'select');
        picker.multiple = true;
        picker.dataset.placeholder = 'Выберите категории';
        picker.dataset.dleSelect = 'multi';
        picker.setAttribute('aria-label', labels[k]);
        for (const [id, title] of Object.entries(cfg.categories))
          picker.add(new Option(title + ' (' + id + ')', id));
        pickers.set(k, picker);
        window.DLEmultiSelect(picker, { width: '100%' });
        owner.listen(picker, 'change', () => {
          el.value = Array.from(picker.selectedOptions, (o) => o.value).join(',');
        });
        owner.cleanups.add(() => window.DLEmultiSelect(picker, 'destroy'));
      }
      el.value = toggle ? '1' : initial(k);
      el.dataset.key = k;
      fields.set(k, el);
      if (window.DLEtokens && ['authors', 'excludeAuthors', 'tags', 'excludeTags'].includes(k)) {
        const lookup = k.toLowerCase().endsWith('tags') ? 'tags' : 'authors';
        const source = new URL('?mod=blockpro&lookup=' + lookup, owner.url);
        window.DLEtokens(el, { source: source.href, delay: 180, createTokensOnBlur: true });
        const input = window.DLEtokens(el, 'instance').input;
        titleLabel.htmlFor = input.id;
        input.setAttribute('aria-describedby', hint.id);
        input.placeholder = 'Начните вводить ' + (lookup === 'tags' ? 'тег' : 'логин');
        tokens.add(el);
        owner.cleanups.add(() => window.DLEtokens(el, 'destroy'));
      }
    }
  }
  for (const k of ['ids', 'categories', 'authors', 'tags', 'symbols']) {
    const label = node(get('context'), 'label', (k === 'ids' ? 'ID новости' : labels[k]) + ' (' + k + ')');
    context.set(k, node(label, 'input'));
  }
  // Keep the original controls and their DLE bindings when switching views.
  for (const [first, second] of [
    ['limit', 'offset'],
    ['sort', 'order'],
    ['days', 'dayCount'],
    ['from', 'to'],
  ]) {
    const left = fields.get(first).closest('.srow'),
      right = fields.get(second).closest('.srow');
    const pair = document.createElement('div');
    pair.className = 'bp-pair';
    left.before(pair);
    pair.append(left, right);
  }
  for (const [k, text] of Object.entries({
    sort: 'Для цены и года выбирайте числовое допполе, для фамилии — текстовое. Пустые значения можно исключить условием «Заполнено».',
    days: 'Для семи календарных дней до последней недели задайте 14 и 7. В режиме афиши отсчёт идёт вперёд.',
    ids: 'Чтобы сохранить последовательность 42, 7, 18, выберите сортировку «Порядок ID».',
    ttl: 'Для проверки без кеша введите 0. Для обновления каждые пять минут укажите 300.',
  })) {
    const help = node(fields.get(k).closest('.srow').querySelector('.srow__t'), 'details');
    node(help, 'summary', 'Пример использования');
    node(help, 'p', text);
  }
  const goDates = jump(
    fields.get('future').closest('.srow').querySelector('.srow__t'),
    'Настроить период →',
    () => show('params', 'dates', 'push'),
  );
  const calendar = get('day-example').cloneNode(true);
  calendar.removeAttribute('data-day-example');
  calendar.dataset.calendar = '';
  fields.get('days').closest('.srow').querySelector('.srow__t').append(calendar);
  const filters = node(root.querySelector('[data-group=filters]'), 'div');
  filters.className = 'bp-pad';
  node(
    filters,
    'p',
    'До 12 условий. Обязательные условия действуют вместе. В группе «Хотя бы одно» достаточно одного совпадения.',
  );
  if (!cfg.xfields.length) node(filters, 'p', 'Для условий по допполям сначала создайте их в DLE.');
  const rows = node(filters, 'div');
  const conditionGroups = new Map();
  for (const [value, title] of [
    ['where[]', 'Все условия должны выполняться'],
    ['any[]', 'Достаточно одного совпадения'],
  ]) {
    const block = node(rows, 'section');
    block.hidden = true;
    node(block, 'h3', title);
    conditionGroups.set(value, block);
  }
  const conditionsList = () => Array.from(rows.querySelectorAll('.bp-condition'));
  const buttons = node(filters, 'div');
  buttons.className = 'bp-actions';
  const add = node(buttons, 'button', 'Добавить условие');
  add.type = 'button';
  add.dataset.act = 'add';
  const ops = ['eq', 'ne', 'contains', 'gt', 'gte', 'lt', 'lte', 'item', 'notItem', 'exist', '!exist'];
  const addXf = node(buttons, 'button', 'Добавить условие по допполю');
  addXf.dataset.act = 'xf';
  Object.assign(
    names,
    Object.fromEntries(
      ops.map((op, i) => [
        op,
        [
          '== Равно',
          '≠ Не равно',
          '⊃ Содержит',
          '> Больше',
          '≥ Больше или равно',
          '< Меньше',
          '≤ Меньше или равно',
          '∋ Включает',
          '∌ Не включает',
          '≠ ∅ Заполнено',
          '= ∅ Не заполнено',
        ][i],
      ]),
    ),
  );
  const conditionFields = new WeakMap();
  function allowedOps(field) {
    const meta = cfg.xfields.find((item) => 'xf:' + item.name === field);
    const xf = field.startsWith('xf:');
    const scalar = xf ? xfields.includes(meta) : !['story', 'fullStory'].includes(field);
    return ops.filter((item) => {
      if (xf && !meta) return false;
      if (item.endsWith('exist')) return xf || ['title', 'story', 'fullStory'].includes(field);
      if (['item', 'notItem'].includes(item)) return xf && meta.multiple;
      if (!scalar) return false;
      if (item === 'contains') return xf || ['author', 'title', 'symbol'].includes(field);
      return ['eq', 'ne'].includes(item) || xf || cfg.numbers.includes(field);
    });
  }
  function condition(group = 'where[]', name = '', op = 'exist', value = '') {
    const row = node(conditionGroups.get(group), 'div');
    row.className = 'bp-condition bp-modified';
    const mode = select(row, ['where[]', 'any[]']);
    mode.options[0].text = 'Все условия';
    mode.options[1].text = 'Хотя бы одно';
    mode.value = group;
    mode.addEventListener('change', () => conditionGroups.get(mode.value).append(row));
    const key = name.startsWith('xf:')
      ? fieldSelect(row, cfg.xfields, 'xf:')
      : fieldSelect(
          row,
          Object.entries(filterLabels).map(([name, label]) => ({ name, label })),
        );
    if (!name || name === 'xf:') {
      key.add(new Option('Выберите поле', ''), 0);
      key.value = '';
      row.dataset.draft = name;
    } else choose(key, name);
    const test = select(row, ops);
    test.value = op;
    const arg = node(row, 'input');
    arg.placeholder = 'Значение';
    const choices = node(row, 'datalist');
    choices.id = prefix + 'arg' + Math.random().toString(36).slice(2);
    arg.setAttribute('list', choices.id);
    function adapt() {
      const numeric = cfg.numbers.includes(key.value) || ['gt', 'gte', 'lt', 'lte'].includes(test.value);
      arg.inputMode = numeric ? 'decimal' : 'text';
      const binary = ['fixed', 'main', 'allowComments', 'allowRate', 'noIndex'].includes(key.value);
      choices.replaceChildren();
      if (binary) choices.append(new Option('Да', '1'), new Option('Нет', '0'));
      arg.placeholder = binary ? '1 — да, 0 — нет' : numeric ? 'Число' : 'Значение';
    }
    test.addEventListener('change', adapt);
    arg.value = value;
    const remove = node(row, 'button', 'Удалить');
    remove.type = 'button';
    remove.dataset.act = 'remove';
    [mode, key, test, arg].forEach((el, i) =>
      el.setAttribute('aria-label', ['Группа', 'Поле', 'Сравнение', 'Значение'][i]),
    );
    function operators() {
      const field = key.value;
      const allowed = field ? allowedOps(field) : ['exist'];
      const previous = test.value;
      test.replaceChildren(...allowed.map((item) => new Option(names[item], item)));
      if (allowed.includes(previous)) test.value = previous;
      adapt();
      window.DLEFields?.init(test);
    }
    operators();
    key.addEventListener('change', operators);
    conditionFields.set(row, [mode, key, test, arg]);
    window.DLEFields?.init(row);
  }
  const dateValue = (k, v) => (['from', 'to'].includes(k) ? v.split('-').reverse().join('-') : v);
  function val(k) {
    const el = fields.get(k);
    if (el.type === 'checkbox') return el.checked ? '1' : '0';
    const value = el.value.trim();
    if (k === 'sort' && ['xf', 'xfnum'].includes(value)) return value + ':' + get('sort-field').value.trim();
    return dateValue(k, value);
  }
  function setField(k, value) {
    const el = fields.get(k);
    if (el.type === 'checkbox') el.checked = value === '1';
    else if (k === 'sort') {
      const [sort, name = ''] = value.split(':');
      el.value = sort;
      const picker = get('sort-field');
      choose(picker, name || xfields[0]?.name || '');
      window.DLEFields?.init(picker);
    } else if (tokens.has(el)) window.DLEtokens(el, 'instance').setTokens(value, false, false);
    else el.value = dateValue(k, value);
  }
  const path = 'engine/modules/blockpro.php';
  let revision = 0,
    pending = -1,
    timer,
    tab = 'params',
    section = 'basic';
  owner.cleanups.add(() => clearTimeout(timer));
  function mark(row, changed, original) {
    row.classList.toggle('bp-modified', changed);
    let badge = row.querySelector('.bp-modified-label');
    if (!badge) {
      badge = node(row.querySelector('.srow__t label'), 'span', 'Изменено');
      badge.className = 'bp-modified-label';
    }
    badge.hidden = !changed;
    badge.title = 'По умолчанию: ' + (original || 'пусто');
  }
  const helpers = window.BlockProHelpers(owner, cfg, root, mark, sync, () =>
    Object.fromEntries([...context].filter(([, el]) => el.value).map(([k, el]) => [k, el.value.trim()])),
  );
  function sync(mode = 'replace') {
    clearTimeout(timer);
    const url = new URL(owner.url);
    const q = new URLSearchParams();
    if (tab !== 'params') q.set('tab', tab);
    if (section !== 'basic') q.set('section', section);
    // DLE accepts unique scalar params up to 512 bytes and routes up to 4096 bytes.
    const extra = {};
    helpers.save(q, extra, tab);
    for (const k of fields.keys()) {
      const v = val(k);
      if (!v || v === initial(k)) continue;
      if (/^[a-zA-Z0-9,:_{}-]{1,512}$/.test(v)) q.set(k, v);
      else (extra.values ??= {})[k] = v;
    }
    if (conditionsList().length) extra.filters = conditionsList().map(draftValues);
    const ctx = [...context].filter(([, el]) => el.value).map(([k, el]) => [k, el.value]);
    if (ctx.length) extra.context = Object.fromEntries(ctx);
    if (Object.keys(extra).length) {
      const bytes = new TextEncoder().encode(JSON.stringify(extra));
      const data = btoa(Array.from(bytes, (b) => String.fromCharCode(b)).join(''))
        .replaceAll('+', '-')
        .replaceAll('/', '_')
        .replace(/=+$/, '');
      data.match(/.{1,512}/g).forEach((part, i) => q.set('bp' + i, part));
    }
    q.sort();
    url.search = 'mod=blockpro' + (q.size ? '&' + q : '');
    get('warning').textContent =
      url.href.length > 4096 ? 'Адрес слишком длинный для DLE. Сохраните строку подключения.' : '';
    if (url.href.length > 4096) {
      return;
    }
    if (url.href !== owner.url && !window.DLEShell.bind(owner, url.href, mode))
      status.textContent = 'Не удалось обновить адрес';
  }
  const fold = get('fold');
  fold.onclick = () => {
    const folded = get('output').classList.toggle('bp-folded');
    fold.textContent = folded ? 'Показать строку' : 'Свернуть строку';
    fold.setAttribute('aria-expanded', String(!folded));
  };
  let widgetsBusy = false;
  get('widget-open').onclick = () => show('widgets', section, 'push');
  get('widget-create').onclick = () => widgets('create');
  async function widgets(operation, id = '') {
    if (widgetsBusy) return;
    const message = get('widget-status'),
      title = get('widget-name'),
      create = get('widget-create');
    if (
      operation === 'create' &&
      (!title.value.trim() || !get('line').value || root.querySelector('[data-act=copy]').disabled)
    ) {
      message.textContent = 'Укажите название и проверьте параметры блока.';
      return;
    }
    widgetsBusy = true;
    create.disabled = true;
    message.textContent = 'Загрузка…';
    try {
      const response = await owner.request(new URL('?mod=blockpro', owner.url).href, {
        method: 'POST',
        body: new URLSearchParams({
          action: 'widgets',
          operation,
          id,
          title: title.value,
          includeLine: get('line').value,
          user_hash: window.dle_login_hash,
        }),
      });
      if (owner.dead) return;
      if (response.status !== 'success')
        throw Error(response.payload?.message || 'Проверьте параметры виджета');
      const list = get('widget-list');
      list.replaceChildren();
      if (operation === 'create') title.value = '';
      message.textContent = response.payload.items.length ? '' : 'Виджетов пока нет';
      for (const item of response.payload.items) {
        const published = Number(item.published) === 1;
        const card = node(list, 'section');
        card.className = 'panel bp-pad';
        node(card, 'h3', item.title + ' · ' + (published ? 'Опубликован' : 'Черновик'));
        const code = (label, text) => {
          const field = node(node(card, 'label', label), 'textarea');
          field.className = 'form-control';
          field.readOnly = true;
          field.dir = 'ltr';
          field.value = text;
          field.onclick = () => field.select();
        };
        code('Строка подключения', item.params);
        const actions = node(card, 'div');
        actions.className = 'bp-actions';
        jump(actions, 'Открыть в генераторе', () => {
          try {
            remember();
            restore(item.params);
            show('params', 'modified', 'push');
          } catch (error) {
            message.textContent = error.message;
          }
        });
        jump(actions, published ? 'Снять с публикации' : 'Опубликовать для гостей', () =>
          widgets(published ? 'hide' : 'publish', item.id),
        );
        jump(actions, 'Удалить', (e) =>
          window.DLEconfirmDelete(
            'Удалить виджет и отключить внешние ссылки?',
            'Удаление',
            () => widgets('delete', item.id),
            e.currentTarget,
          ),
        );
        if (!published) continue;
        const url = new URL('index.php?controller=ajax&mod=blockpro&widget=' + item.id, owner.url);
        const link = node(actions, 'a', 'Предпросмотр');
        link.href = url.href;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        const embed = url.href.replaceAll('&', '&amp;');
        code('JavaScript', '<script defer src="' + embed + '&amp;format=js"></script>');
        code('RSS', url.href + '&format=rss');
        code('iframe', '<iframe title="BlockPro" src="' + embed + '"></iframe>');
      }
    } catch (error) {
      if (!owner.dead) message.textContent = error.message;
    } finally {
      widgetsBusy = false;
      create.disabled = false;
    }
  }
  function show(next, group, mode) {
    if (next === 'result' && get('output').classList.contains('bp-folded')) fold.click();
    get('output').hidden = ['helpers', 'settings', 'widgets'].includes(next);
    tab = next;
    if (tab === 'widgets') widgets('list');
    section = group;
    for (const el of root.querySelectorAll('[data-pane]')) el.hidden = el.dataset.pane !== tab;
    for (const el of root.querySelectorAll('[data-tab-name]')) {
      const active = el.dataset.tabName === tab;
      el.classList.toggle('btn--primary', active);
      el.setAttribute('aria-pressed', String(active));
    }
    for (const el of get('menu').children) {
      if (el.dataset.section === section) el.setAttribute('aria-current', 'page');
      else el.removeAttribute('aria-current');
    }
    search.value = '';
    filterView();
    get('output').classList.toggle('bp-dock', tab === 'params');

    root.querySelector('[data-act=preview]').textContent = tab === 'result' ? 'Обновить' : 'Предпросмотр';
    helpers.activate(tab === 'helpers');
    if (mode) sync(mode);
  }
  function filterView() {
    const term = search.value.trim().toLowerCase();
    let visible = false;
    for (const box of get('fields').querySelectorAll('[data-group]')) {
      const id = box.dataset.group;
      const match = (text) => text.toLowerCase().includes(term);
      const groupMatch = match(groups[id][0]);
      let any = false;
      for (const row of box.querySelectorAll('[data-param]')) {
        const k = row.dataset.param;
        row.hidden =
          fields.get(k).disabled ||
          (term
            ? !groupMatch &&
              !match(
                [labels[k], k, hints[k], { ttl: 'кэш кеш', fixed: 'закрепление', nav: 'пагинация' }[k]].join(
                  ' ',
                ),
              )
            : section === 'modified' && !row.classList.contains('bp-modified'));
        any ||= !row.hidden;
      }
      if (id === 'filters')
        any = term
          ? groupMatch || match('where any фильтры')
          : section !== 'modified' || conditionsList().length > 0;
      box.hidden = term || Object.hasOwn(views, section) ? !any : id !== section;
      visible ||= !box.hidden;
    }
    empty.hidden = visible;
    empty.textContent = term ? 'Ничего не найдено' : 'Изменённых параметров нет';
  }
  owner.listen(search, 'input', filterView);
  let snapshot;
  function draftValues(row) {
    return conditionFields
      .get(row)
      .map((el, i) => (i === 1 && !el.value ? row.dataset.draft || '' : el.value));
  }
  function forget() {
    snapshot = null;
    get('undo').hidden = true;
  }
  function remember() {
    snapshot = {
      values: [...fields.keys()].map((k) => [k, val(k)]),
      filters: conditionsList().map(draftValues),
      ctx: [...context.values()].map((el) => el.value),
      section,
    };
    get('undo').hidden = false;
  }
  function assign(k, v) {
    setField(k, v);
    syncPicker(k);
    if (fields.get(k).matches('select')) window.DLEFields?.init(fields.get(k));
  }
  function clearRows() {
    for (const row of conditionsList()) {
      window.DLEFields?.destroy(row);
      row.remove();
    }
  }
  function resetKeys(id, k) {
    remember();
    if (id === 'filters') clearRows();
    else for (const key of k ? [k] : groups[id][1].split(' ')) assign(key, initial(key));
    update();
  }
  get('undo').onclick = () => {
    if (!snapshot) return;
    for (const [k, v] of snapshot.values) assign(k, v);
    clearRows();
    snapshot.filters.forEach((args) => condition(...args));
    [...context.values()].forEach((el, i) => (el.value = snapshot.ctx[i]));
    show('params', snapshot.section, 'replace');
    get('undo').hidden = true;
    snapshot = null;
    update();
  };
  function hydrate() {
    const q = new URL(owner.url).searchParams;
    const data = Array.from({ length: 8 }, (_, i) => q.get('bp' + i) || '')
      .join('')
      .replaceAll('-', '+')
      .replaceAll('_', '/');
    const extra = data
      ? JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(data), (c) => c.charCodeAt(0))))
      : {};
    helpers.load(q, extra);
    const conditions = extra.filters ?? [];
    const ctx = extra.context ?? {};
    for (const k of fields.keys()) if (typeof extra.values?.[k] === 'string') q.set(k, extra.values[k]);
    if (
      !Array.isArray(conditions) ||
      conditions.length > 12 ||
      !ctx ||
      typeof ctx !== 'object' ||
      conditions.some(
        (a) =>
          !Array.isArray(a) ||
          a.length !== 4 ||
          !a.every((v) => typeof v === 'string') ||
          !['where[]', 'any[]'].includes(a[0]) ||
          (!['', 'xf:'].includes(a[1]) && !allowedOps(a[1]).includes(a[2])),
      )
    )
      throw Error('Проверьте параметры ссылки');
    for (const [k, el] of fields)
      if (q.has(k)) {
        setField(k, q.get(k));
        if (!el.value) invalid(k, 'Проверьте параметр ' + k);
      }
    for (const [k, el] of context) if (typeof ctx[k] === 'string') el.value = ctx[k];
    conditions.forEach((a) => condition(...a));
    for (const k of pickers.keys()) syncPicker(k);
    show(
      ['helpers', 'settings', 'widgets', 'result'].includes(q.get('tab')) ? q.get('tab') : 'params',
      Object.hasOwn(views, q.get('section')) || Object.hasOwn(groups, q.get('section'))
        ? q.get('section')
        : 'basic',
    );
    update();
    if (tab === 'result') root.querySelector('[data-act=preview]').click();
  }
  // Use the site's calendar date, independent of the administrator's time zone.
  const [siteDate, clock] = cfg.siteTime.split(' ');
  const midnight = Date.parse(siteDate + 'T00:00:00Z');
  const dateAt = (offset) =>
    new Date(midnight + offset * 86400000).toISOString().slice(0, 10).split('-').reverse().join('.');
  function updateDays(future) {
    const example = get('day-example');
    const days = Number(val('days') || 6);
    const count = val('days') ? Number(val('dayCount')) : 4;
    const caption = example.querySelector('p'),
      timeline = example.querySelector('.bp-days'),
      note = example.querySelector('small');
    timeline.replaceChildren();
    note.textContent = '';
    if (
      !Number.isInteger(days) ||
      days < 1 ||
      days > 3650 ||
      !Number.isInteger(count) ||
      count < 0 ||
      count > days ||
      val('dayCount') === '0'
    ) {
      caption.textContent = 'Укажите от 1 до 3650 дней. Длина интервала должна быть от 1 до количества дней.';
      return;
    }
    const start = future ? (count ? days - count : 0) : -days;
    const last = future ? (count ? days - 1 : days) : count ? count - days - 1 : 0;
    caption.textContent =
      (val('days') ? 'Выбранный период' : 'Пример') +
      ' (' +
      (future ? 'афиша' : 'обычный режим') +
      ', days=' +
      days +
      (count ? ', dayCount=' + count : '') +
      ').';
    // Keep both boundaries visible even for multi-year selections.
    const left = future ? 0 : -days,
      right = future ? days : 0;
    const points = new Set([left, right, start, last, start - 1, last + 1, start + 1, last - 1]);
    if (days <= 7) for (let i = left; i <= right; i++) points.add(i);
    let previous = left - 1;
    for (const i of [...points].filter((n) => n >= left && n <= right).sort((a, b) => a - b)) {
      if (i > previous + 1) node(timeline, previous >= start && i <= last ? 'mark' : 'span', '…');
      const cell = node(timeline, i >= start && i <= last ? 'mark' : 'span');
      node(cell, 'b', i === 0 ? 'Сегодня' : (i > 0 ? '+' : '') + i);
      node(cell, 'span', dateAt(i).slice(0, 5));
      cell.title = dateAt(i);
      previous = i;
    }
    const from = start === 0 ? 'текущего момента' : dateAt(start) + (count ? '' : ' ' + clock);
    const to =
      last === 0 && !future ? 'текущего момента' : dateAt(last) + (count ? ' включительно' : ' ' + clock);
    note.textContent =
      (start === 0 ? 'От ' : 'С ') +
      from +
      (last === 0 && !future ? ' до ' : ' по ') +
      to +
      '. ' +
      (count ? 'Выделены календарные дни.' : 'Без dayCount период измеряется в сутках от текущего времени.');
  }
  function update() {
    clearTimeout(timer);
    timer = setTimeout(() => sync(), 250);
    revision++;
    status.textContent = '';
    get('result').hidden = true;
    const query = [];
    const related = !!val('related');
    const sort = related ? '' : val('sort');
    get('sort-wrap').hidden = !sort.includes(':');
    const yesterday = fields.get('period').querySelector('[value=yesterday]');
    const future = val('future') === '1';
    updateDays(future);
    const example = get('day-example');
    calendar.hidden = !val('days');
    if (!calendar.hidden) {
      calendar.replaceChildren(...Array.from(example.children, (e) => e.cloneNode(true)));
      calendar.querySelector('summary').textContent =
        (future ? 'Афиша · ' : 'Публикации · ') +
        (example.querySelector('small').textContent || 'Проверьте период');
      calendar.querySelector('small').remove();
    }
    goDates.hidden = !future;
    goDates.textContent = val('days') ? 'Изменить период →' : 'Настроить период →';
    if (yesterday.disabled !== future) {
      yesterday.disabled = future;
      if (future && val('period') === 'yesterday') fields.get('period').value = '';
      window.DLEFields?.init(fields.get('period'));
    }
    fields.get('dayCount').max = val('days') || cfg.ranges.dayCount[2];
    const disabled = {
      sort: related,
      ids: related,
      order: related || ['ids', 'random'].includes(sort),
      subCategories: !val('categories') || val('categoryMode') !== 'any',
      excludeSubCategories: !val('excludeCategories'),
      comments: val('limit') !== '1',
      nav: sort === 'random',
      countMode: sort === 'random' || val('nav') !== 'pages',
      page: sort === 'random' || val('nav') === '0',
      dayCount: !val('days'),
      period: !!val('days'),
      from: !!(val('days') || val('period')),
      to: !!(val('days') || val('period')),
    };
    const changedKeys = new Set();
    const summary = get('summary');
    summary.replaceChildren();
    function chip(text, id, row, remove) {
      const pair = node(summary, 'span');
      jump(pair, text, () => {
        show('params', id, 'push');
        row.scrollIntoView({ block: 'center' });
        row
          .querySelector('input:not([type=hidden]),.dle-select button,select')
          ?.focus({ preventScroll: true });
      });
      jump(pair, '×', remove).setAttribute('aria-label', 'Убрать ' + text);
    }
    const encode = (v) =>
      encodeURIComponent(v)
        .replaceAll('%3A', ':')
        .replaceAll('%2C', ',')
        .replaceAll('..', '%2E%2E')
        .replaceAll('_', '%5F');
    for (const [k, el] of fields) {
      const row = el.closest('.srow');
      row.hidden = !!disabled[k];
      const original = initial(k);
      const active = !disabled[k] && !(k === 'fixed' && val(k) === 'first' && disabled.order);
      if (active && val(k) && val(k) !== original) changedKeys.add(k);
      mark(
        row,
        changedKeys.has(k),
        el.type === 'checkbox'
          ? 'Выключено'
          : el.options
            ? Array.from(el.options).find((o) => o.value === original)?.text
            : original,
      );
      if (el.disabled !== !!disabled[k]) {
        el.disabled = !!disabled[k];
        if (el.matches('select')) window.DLEFields?.init(el);
      }
      const revert = row.querySelector('[data-revert]');
      revert.hidden = !changedKeys.has(k);
      revert.title = row.querySelector('.bp-modified-label').title;
      if (!changedKeys.has(k)) continue;
      const id = row.closest('[data-group]').dataset.group;
      const value = pickers.has(k)
        ? val(k)
            .split(',')
            .map((n) => cfg.categories[n] || n)
            .join(', ')
        : el.options && !val(k).includes(':')
          ? el.selectedOptions[0]?.text
          : val(k);
      chip(labels[k] + (el.type === 'checkbox' ? '' : ' · ' + value), id, row, () => resetKeys(id, k));
      const placeholder =
        (['ids', 'excludeIds', 'related'].includes(k) && val(k) === '{news-id}') ||
        (['categories', 'excludeCategories'].includes(k) && val(k) === '{category-id}');
      query.push(k + '=' + (placeholder ? val(k) : encode(val(k))));
    }
    let incomplete = false,
      validRows = 0;
    for (const block of conditionGroups.values()) block.hidden = !block.querySelector('.bp-condition');
    for (const row of conditionsList()) {
      const [group, key, op, arg] = conditionFields.get(row);
      arg.hidden = op.value.endsWith('exist');
      if (!key.value || (!arg.hidden && !arg.value.trim())) {
        incomplete = true;
        continue;
      }
      validRows++;
      chip(
        (group.value === 'any[]' ? 'ИЛИ · ' : '') +
          key.selectedOptions[0].text +
          ' ' +
          names[op.value] +
          (arg.hidden ? '' : ' ' + arg.value),
        'filters',
        row,
        () => {
          remember();
          window.DLEFields?.destroy(row);
          row.remove();
          update();
        },
      );
      const expr =
        (op.value.startsWith('!') ? '!' : '') +
        key.value +
        ':' +
        op.value.replace('!', '') +
        (arg.hidden ? '' : ':' + arg.value);
      query.push(group.value + '=' + encode(expr));
    }
    add.disabled = conditionsList().length >= 12;
    addXf.disabled = add.disabled || !cfg.xfields.length;
    for (const [id, count] of counters) {
      const changed =
        id === 'filters' ? validRows : groups[id][1].split(' ').filter((k) => changedKeys.has(k)).length;
      count.textContent = String(changed);
      count.hidden = !changed;
      root.querySelector('[data-reset-group=' + id + ']').hidden =
        !changed && !(id === 'filters' && incomplete);
      count.classList.toggle('bp-changed', changed > 0);
      count.setAttribute('aria-label', 'Изменено настроек: ' + changed);
    }
    const total = get('menu').querySelector('[data-section=modified] span');
    total.textContent = String(query.length);
    total.hidden = !query.length;
    if (!query.length) summary.textContent = 'Параметры по умолчанию';
    filterView();
    const line = '{include file="' + path + (query.length ? '?' + query.join('&') : '') + '"}';
    const copy = root.querySelector('[data-act=copy]');
    const preview = root.querySelector('[data-act=preview]');
    root.querySelector('[data-validation]')?.remove();
    root.querySelector('[aria-invalid=true][data-key]')?.removeAttribute('aria-invalid');
    try {
      parseLine(line);
      copy.disabled = preview.disabled = false;
      get('line').value = line;
    } catch (error) {
      copy.disabled = preview.disabled = true;
      if (error.field) {
        const input = fields.get(error.field);
        input.setAttribute('aria-invalid', 'true');
        const hint = input.closest('.srow').querySelector('.srow__t small');
        const message = node(hint, 'strong', ' ' + error.message);
        message.dataset.validation = '';
      }
      get('line').value = '';
      get('summary').textContent = '';
      status.textContent = error.message;
      return;
    }
    if (incomplete) {
      copy.disabled = preview.disabled = true;
      status.textContent = 'Заполните или удалите незавершённое условие.';
    }
  }
  function invalid(field, message) {
    throw Object.assign(Error(message), { field });
  }
  function parseLine(line) {
    const match = line.trim().match(/^\{include file="engine\/modules\/blockpro\.php(?:\?([^"]+))?"\}$/);
    if (
      !match ||
      /%(?![0-9a-f]{2})|%00|\0/i.test(line) ||
      new TextEncoder().encode(match[1] || '').length > 8192
    )
      throw Error('Проверьте строку подключения');
    const values = new Map(),
      conditions = [];
    for (const [k, v] of new URLSearchParams(match[1] || '')) {
      if (['where[]', 'any[]'].includes(k)) {
        const parts = v.match(/^(!?)(xf:[\p{L}\d_-]+|\w+):(\w+)(?::(.+))?$/u);
        if (
          !parts ||
          !ops.includes(parts[1] + parts[3]) ||
          (parts[3] === 'exist') === !!parts[4] ||
          conditions.length >= 12
        )
          throw Error('Проверьте условие');
        conditions.push([k, parts[2], parts[1] + parts[3], parts[4]]);
      } else {
        const range = cfg.ranges[k];
        if (
          !fields.has(k) ||
          !v ||
          values.has(k) ||
          (cfg.choices[k] && !cfg.choices[k].includes(v)) ||
          (k === 'template' && !Object.hasOwn(cfg.templates, v)) ||
          (range && k !== 'related' && (!/^\d+$/.test(v) || +v < range[1] || +v > range[2]))
        )
          invalid(k, 'Проверьте параметр ' + k);
        values.set(k, v);
      }
    }
    const read = (k) => values.get(k) ?? initial(k);
    const sort = read('sort');
    if (sort === 'ids' && !read('ids')) invalid('sort', 'Публикации — укажите ID для сортировки по списку.');
    if (read('categoryMode') !== 'any' && !read('categories'))
      invalid('categoryMode', 'Категории — выберите категории для этого режима.');
    const iso = (k) => read(k).split('-').reverse().join('-');
    if (read('from') && read('to') && iso('from') > iso('to'))
      invalid('to', 'Период публикации — начальная дата позже конечной.');
    for (const k of ['authors', 'excludeAuthors', 'tags', 'excludeTags', 'symbols', 'excludeSymbols']) {
      const items = read(k).split(',');
      if (read(k) && (items.length > 100 || items.some((v) => !v.trim().replace(/^literal:/, ''))))
        invalid(k, 'Проверьте параметр ' + k);
    }
    if (
      (!cfg.sorts.includes(sort) &&
        !xfields.some((f) => ['xf:' + f.name, 'xfnum:' + f.name].includes(sort))) ||
      (read('related') && (values.has('sort') || read('ids'))) ||
      ((read('related') || ['random', 'ids'].includes(sort)) &&
        (values.has('order') || read('fixed') === 'first')) ||
      (sort === 'random' && read('nav') !== '0') ||
      (read('countMode') === 'limited' && read('nav') !== 'pages') ||
      (read('nav') === '0' && +read('page') > 1) ||
      +read('dayCount') > +read('days') ||
      (read('future') === '1' && read('period') === 'yesterday') ||
      (+read('comments') && +read('limit') !== 1) ||
      [read('period'), read('days'), read('from') || read('to')].filter(Boolean).length > 1 ||
      (read('subCategories') === '1' && (!read('categories') || read('categoryMode') !== 'any')) ||
      (read('excludeSubCategories') === '1' && !read('excludeCategories'))
    )
      throw Error('Несовместимые параметры');
    for (const k of ['from', 'to'])
      if (read(k)) {
        const [d, m, y] = read(k).split('-');
        const date = new Date(y + '-' + m + '-' + d + 'T00:00:00Z');
        if (
          +y < 1000 ||
          !Number.isFinite(date.getTime()) ||
          date.toISOString().slice(0, 10) !== y + '-' + m + '-' + d
        )
          throw Error('Проверьте дату');
      }
    for (const k of ['ids', 'excludeIds', 'categories', 'excludeCategories', 'related']) {
      const value = read(k);
      if (
        !value ||
        value === 'this' ||
        value === (k.toLowerCase().includes('categories') ? '{category-id}' : '{news-id}')
      )
        continue;
      if (k === 'related' && !/^[1-9]\d{0,9}$/.test(value))
        invalid('related', 'Режимы вывода — укажите один ID новости или this.');
      const seen = new Set();
      for (const item of value.split(',')) {
        const match = item.trim().match(/^([1-9]\d{0,9})(?:-([1-9]\d{0,9}))?$/);
        if (!match) invalid(k, 'Проверьте параметр ' + k);
        const a = +match[1],
          b = +(match[2] || match[1]);
        if (b > 2147483647 || b < a || b - a >= 100) throw Error('Проверьте диапазон ' + k);
        for (let i = a; i <= b; i++) seen.add(i);
      }
      if (
        seen.size > 100 ||
        ((k === 'related' || (k === 'categories' && read('categoryMode') === 'only')) && seen.size !== 1)
      )
        throw Error('Проверьте количество ID');
    }
    for (const [, name, op, value] of conditions) {
      const xf = name.startsWith('xf:'),
        number = cfg.numbers.includes(name);
      const valid = (xf || Object.hasOwn(filterLabels, name)) && allowedOps(name).includes(op);
      if (
        !valid ||
        value === 'literal:' ||
        new TextEncoder().encode(value || '').length > 200 ||
        ((number || ['gt', 'gte', 'lt', 'lte'].includes(op)) &&
          !(xf && value === 'this') &&
          !/^-?\d{1,18}(?:\.\d{1,6})?$/.test(value))
      )
        throw Error('Проверьте условие ' + name);
    }
    return { values, conditions };
  }
  function restore(line) {
    const { values, conditions } = parseLine(line);
    for (const k of fields.keys()) setField(k, values.get(k) ?? initial(k));
    for (const el of context.values()) el.value = '';
    clearRows();
    for (const el of fields.values()) if (el.matches('select')) window.DLEFields?.init(el);
    conditions.forEach((args) => condition(...args));
    for (const k of pickers.keys()) syncPicker(k);
    update();
  }
  // Local to this editor. Never persist URLs, filters or article context to shared storage.
  let recent = [];
  function track(line) {
    if (line && line !== '{include file="' + path + '"}')
      recent = [line, ...recent.filter((item) => item !== line)].slice(0, 5);
  }
  function openImport(trigger) {
    const popup = node(root, 'div');
    node(popup, 'p', 'Загрузка заменит текущие параметры и контекст предпросмотра.');
    const input = node(popup, 'textarea');
    input.className = 'form-control';
    input.rows = 5;
    input.dir = 'ltr';
    input.setAttribute('aria-label', 'Загрузить строку');
    const info = node(popup, 'p');
    info.setAttribute('role', 'status');
    function inspect() {
      try {
        const { values, conditions } = parseLine(input.value.trim());
        info.textContent =
          'Параметры: ' +
          ([...values.keys()].join(', ') || 'по умолчанию') +
          '. Условий: ' +
          conditions.length;
        return true;
      } catch (error) {
        info.textContent = error.message;
        return false;
      }
    }
    input.oninput = inspect;
    if (recent.length) {
      const list = node(popup, 'details');
      node(list, 'summary', 'Последние строки в этой вкладке');
      for (const item of recent)
        jump(list, item, () => {
          input.value = item;
          inspect();
          input.focus();
        }).style.cssText = 'max-width:100%;white-space:normal;overflow-wrap:anywhere;height:auto';
      jump(list, 'Очистить историю', () => {
        recent = [];
        list.remove();
      });
    }
    const destroy = () => {
      owner.cleanups.delete(destroy);
      window.DLEdialog(popup, 'destroy');
      popup.remove();
    };
    owner.cleanups.add(destroy);
    const close = () => window.DLEdialog(popup, 'close');
    window.DLEdialog(popup, {
      title: 'Загрузить строку',
      width: 640,
      buttons: [
        { text: 'Отмена', click: close },
        {
          text: 'Загрузить',
          click: () => {
            if (!inspect()) return;
            track(get('line').value);
            restore(input.value.trim());
            forget();
            track(get('line').value);
            show('params', 'basic', 'replace');
            close();
          },
        },
      ],
      close: () => {
        destroy();
        trigger.focus();
      },
    });
    input.focus();
  }
  function metricsTable(target, title, entries) {
    target.replaceChildren();
    node(target, 'h4', title);
    const table = node(target, 'table');
    table.className = 'table';
    for (const [name, value] of entries) {
      if (value == null || typeof value === 'object') continue;
      const tr = node(table, 'tr');
      node(tr, 'th', name).scope = 'row';
      node(tr, 'td', String(value));
    }
  }
  function diagnostics({ ms = {}, cache = {} }) {
    const phases = { context: 'Контекст', selection: 'Выборка ID', data: 'Данные', fenom: 'Шаблон Fenom' };
    metricsTable(
      get('timings'),
      'Время выполнения',
      Object.entries(ms)
        .filter(([, v]) => typeof v === 'number')
        .map(([key, v]) => [phases[key] || key, v + ' мс']),
    );
    metricsTable(get('cache-info'), 'Кеш ID', [
      [
        'Состояние',
        { hit: 'Попадание', miss: 'Промах', bypass: 'Пропущен', stale: 'Предыдущая версия' }[cache.status] ||
          cache.status,
      ],
      ['Очистка на сайте', cfg.smartCache ? 'Умная' : 'Штатная DLE'],
      [
        'Срок хранения',
        cache.ttl === null
          ? 'Без ограничения'
          : cache.ttl === 0
            ? 'Отключён'
            : cache.ttl === undefined
              ? null
              : cache.ttl + ' с',
      ],
      ['Версия', cache.version],
      ['ID в кеше', cache.cachedIds],
      ['Осталось, с', cache.remaining],
      ['Причина', cache.reason],
    ]);
  }
  get('edit').onclick = () => show('params', section, 'push');
  owner.listen(root, 'input', (event) => {
    if (
      event.target.matches('input[data-key],input[data-sort-field],.bp-condition input,[data-context] input')
    ) {
      forget();
      syncPicker(event.target.dataset.key);
      update();
    }
  });
  owner.listen(root, 'change', (event) => {
    if (event.target.closest('[data-pane=helpers]') || event.target.id === prefix + 'smart-cache') return;
    if (tokens.has(event.target) || event.target.matches('select,[data-rel=calendardate],input.switch')) {
      forget();
      update();
      sync();
    }
  });
  owner.listen(root, 'click', async (event) => {
    const link = event.target.closest('[data-section]');
    if (link) {
      event.preventDefault();
      show('params', link.dataset.section, 'push');
      return;
    }
    const next = event.target.closest('[data-tab-name]')?.dataset.tabName;
    if (next === 'result' && root.querySelector('[data-act=preview]').disabled) {
      show('params', conditionsList().length ? 'filters' : section, 'push');
      status.scrollIntoView({ block: 'center' });
      return;
    }
    if (next) {
      show(next, section, 'push');
      if (next === 'result' && get('result').hidden) root.querySelector('[data-act=preview]').click();
      return;
    }
    const action = event.target.closest('[data-act]')?.dataset.act;
    if (!action) return;
    try {
      if (action === 'reset') {
        remember();
        restore('{include file="' + path + '"}');
        show('params', 'basic', 'replace');
      }
      if (action === 'add' || action === 'xf') {
        forget();
        condition('where[]', action === 'xf' ? 'xf:' : '');
        update();
      }
      if (action === 'remove') {
        remember();
        window.DLEFields?.destroy(event.target.parentNode);
        event.target.parentNode.remove();
        update();
      }
      if (action === 'import') openImport(event.target);
      if (action === 'copy') {
        if (!navigator.clipboard && get('output').classList.contains('bp-folded')) fold.click();
        get('line').select();
        if (navigator.clipboard) await navigator.clipboard.writeText(get('line').value);
        else if (!document.execCommand('copy')) throw Error('Скопируйте выделенную строку вручную');
        track(get('line').value);
        status.textContent = 'Строка скопирована';
      }
      if (action !== 'preview' || !get('line').value || pending === revision) return;
      show('result', section, tab === 'result' ? 'replace' : 'push');
      const version = revision;
      get('result').setAttribute('aria-busy', 'true');
      pending = version;
      status.textContent = 'Загрузка…';
      const ctx = Object.fromEntries(
        [...context].filter(([, el]) => el.value).map(([k, el]) => [k, el.value.trim()]),
      );
      const body = new URLSearchParams({
        action: 'preview',
        testCache: get('test-cache').checked ? '1' : '0',
        user_hash: window.dle_login_hash,
        includeLine: get('line').value,
        previewContext: JSON.stringify(ctx),
      });
      try {
        const result = await owner.request(new URL('?mod=blockpro', owner.url).href, {
          method: 'POST',
          body,
        });
        if (owner.dead || version !== revision) return;
        if (result?.status !== 'success')
          throw Error(result?.payload?.message || 'Проверьте сессию и параметры');
        const r = result.payload;
        const strategies = {
          date_index: 'Сначала публикации по дате',
          cached_ids: 'ID из кеша',
          ids_first: 'Сначала список ID',
          direct: 'Прямая выборка',
          related: 'Похожие новости',
        };
        const counts = {
          exists: 'EXISTS',
          window_grouped: 'COUNT OVER с группировкой',
          distinct: 'COUNT DISTINCT',
          cache: 'из кеша',
          list: 'по списку ID',
          limited: 'до 100 страниц',
        };
        const count = r.metrics.count;
        get('stats').textContent =
          'Записей ' +
          r.count +
          ' · Страница ' +
          r.page +
          ' · ' +
          r.theme +
          ' · ' +
          r.language +
          ' · Кеш ID — ' +
          ({
            hit: 'попадание',
            miss: 'промах',
            stale: 'предыдущая версия во время обновления',
            bypass: 'пропущен',
            unavailable: 'недоступен',
          }[r.metrics.cache?.status] || 'пропущен') +
          ' · SQL ' +
          r.metrics.queries +
          ' · ' +
          (strategies[r.metrics.strategy] || 'Выборка') +
          (count?.required
            ? ' · Подсчёт — ' +
              counts[count.strategy] +
              (count.exact ? ' · Всего ' + count.total : ' · Всего более ' + 100 * r.metrics.cache.limit)
            : '') +
          ' ' +
          r.warnings.join(' ');
        get('source').textContent = r.renderedHtml;
        get('view').innerHTML = r.displayHtml;
        renderQueries(r.sql ?? []);
        diagnostics(r.metrics);
        track(get('line').value);
        get('metrics').textContent = JSON.stringify(r.metrics, null, 2);
        get('result').hidden = false;
        status.textContent = r.renderedHtml ? 'Предпросмотр обновлён' : 'Шаблон вернул пустой HTML';
      } catch (error) {
        if (!owner.dead && version === revision) throw error;
      } finally {
        if (pending === version) {
          pending = -1;
          get('result').removeAttribute('aria-busy');
        }
      }
    } catch (e) {
      status.textContent = e.message || 'Повторите запрос';
    }
  });
  try {
    hydrate();
  } catch (e) {
    show('params', 'basic');
    update();
    clearTimeout(timer);
    status.textContent = e.message;
  }
});
