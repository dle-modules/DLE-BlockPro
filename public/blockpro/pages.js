(() => {
  if (window.blockProPages) return;
  window.blockProPages = true;
  const active = new Map();
  const emit = (root, name, detail) =>
    root.dispatchEvent(
      new CustomEvent('blockpro:' + name, { bubbles: true, cancelable: name === 'beforeload', detail }),
    );
  const observer =
    window.IntersectionObserver &&
    new IntersectionObserver(
      (entries) => {
        for (const { target, isIntersecting } of entries) if (isIntersecting) load(target, true);
      },
      { rootMargin: '240px' },
    );
  function watch(root) {
    if (root.dataset.mode === 'infinite')
      root.querySelectorAll('[data-bp-next]').forEach((a) => observer?.observe(a));
  }
  async function load(link, auto) {
    const root = link.closest('[data-blockpro]');
    if (
      typeof window.DLErequest !== 'function' ||
      !root?.isConnected ||
      active.has(root) ||
      root.dataset.fallback
    )
      return;
    const page = Number(link.dataset.bpPage);
    const { blockpro: key, mode, endpoint } = root.dataset;
    const append = ['more', 'infinite'].includes(mode);
    const detail = { page, mode, auto, action: append ? 'append' : 'replace' };
    if (!Number.isInteger(page) || page < 1 || page > 100 || !emit(root, 'beforeload', detail)) return;
    root.setAttribute('aria-busy', 'true');
    root.querySelectorAll('[data-bp-next]').forEach((a) => observer?.unobserve(a));
    try {
      if (new URL(endpoint, location.href).origin !== location.origin) throw Error();
      const request = DLErequest({
        url: endpoint,
        type: 'POST',
        dataType: 'json',
        timeout: 15000,
        data: { key, page, route: location.pathname + location.search },
      });
      active.set(root, request);
      const result = await request;
      if (!root.isConnected || active.get(root) !== request || !root.contains(link)) return;
      const tpl = document.createElement('template');
      tpl.innerHTML = result.html;
      const next = tpl.content.firstElementChild;
      if (
        result.page !== page ||
        tpl.content.childElementCount !== 1 ||
        next?.dataset.blockpro !== key ||
        next.dataset.mode !== mode
      )
        throw Error();
      let current = next;
      let items = [...next.querySelectorAll('[data-bp-item]')];
      if (append) {
        const [oldList, newList] = [root, next].map((el) => el.querySelectorAll('[data-bp-items]'));
        const [oldNav, newNav] = [root, next].map((el) => el.querySelectorAll('[data-bp-nav]'));
        if (
          oldList.length !== 1 ||
          newList.length !== 1 ||
          !oldNav.length ||
          oldNav.length !== newNav.length ||
          items.some((el) => el.parentNode !== newList[0]) ||
          (!items.length && result.hasMore)
        )
          throw Error();
        const shown = new Set([...oldList[0].children].map((el) => el.dataset.bpItem));
        items = items.filter((el) => {
          if (!el.dataset.bpItem || shown.has(el.dataset.bpItem)) return false;
          shown.add(el.dataset.bpItem);
          return true;
        });
        if (!items.length && result.hasMore) throw Error();
        oldList[0].append(...items);
        let live = root.querySelector('[data-bp-live]');
        if (!live) {
          live = document.createElement('span');
          live.dataset.bpLive = '';
          live.setAttribute('aria-live', 'polite');
          root.append(live);
        }
        live.textContent = 'Добавлено новостей: ' + items.length;
        oldNav.forEach((nav, i) => nav.replaceWith(newNav[i]));
        current = root;
        if (!auto && items.length) {
          items[0].tabIndex = -1;
          items[0].focus();
        }
      } else {
        root.replaceWith(next);
        next.tabIndex = -1;
        next.focus({ preventScroll: true });
      }
      if (auto && result.hasMore) {
        window.addEventListener(
          'scroll',
          () => {
            if (current.isConnected) watch(current);
          },
          { once: true, passive: true },
        );
      } else watch(current);
      emit(current, 'loaded', { ...detail, hasMore: result.hasMore, items });
    } catch (error) {
      if (!root.isConnected) return;
      root.dataset.fallback = '1';
      const status = document.createElement('p');
      status.role = 'status';
      status.textContent = 'Не удалось загрузить новости. Нажмите ссылку ещё раз для перехода на страницу.';
      root.append(status);
      let code = 'network';
      try {
        code = JSON.parse(error.responseText).error || code;
      } catch {}
      if (['snapshot_expired', 'expired'].includes(code) || error.status === 410)
        status.textContent = 'Срок действия списка истёк. Обновите страницу для получения новой выборки.';
      emit(root, 'error', { ...detail, code });
    } finally {
      active.delete(root);
      root.removeAttribute('aria-busy');
    }
  }
  document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-blockpro] a[data-bp-page]');
    if (
      !link ||
      event.defaultPrevented ||
      event.button ||
      event.ctrlKey ||
      event.shiftKey ||
      event.altKey ||
      event.metaKey ||
      !window.DLErequest ||
      link.closest('[data-fallback]') ||
      (!link.hasAttribute('data-bp-next') && link.closest('[data-mode="more"],[data-mode="infinite"]'))
    )
      return;
    event.preventDefault();
    load(link, false);
  });
  document.querySelectorAll('[data-blockpro]').forEach(watch);
  new MutationObserver((records) => {
    for (const [root, req] of active) if (!root.isConnected) req.abort?.();
    for (const record of records)
      for (const node of record.removedNodes) {
        if (!node.isConnected)
          node.querySelectorAll?.('[data-bp-next]').forEach((a) => observer?.unobserve(a));
      }
  }).observe(document.body, { subtree: true, childList: true });
})();
