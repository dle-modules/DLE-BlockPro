import { chromium } from 'playwright-core';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
const fixture = JSON.parse(readFileSync('dist/ui.json', 'utf8'));
const browser = await chromium.launch();
try {
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.setDefaultTimeout(3000);
  await page.route('http://localhost/**', (route) =>
    route.fulfill({ contentType: 'text/html', body: '<!doctype html>' + fixture.html }),
  );
  await page.goto('http://localhost/');
  await page.addStyleTag({ path: 'public/blockpro/admin.css' });
  await page.evaluate(
    ({ schema, preview }) => {
      window.DLEShell = {
        bind(owner, url) {
          owner.url = url;
          history.replaceState(null, '', url);
          return true;
        },
      };
      window.DLEdialog = (el, options) => {
        if (options === 'close') return el.closeDialog();
        if (options === 'destroy') return;
        el.closeDialog = options.close;
        for (const item of options.buttons) {
          const btn = document.createElement('button');
          btn.textContent = item.text;
          btn.onclick = item.click;
          el.append(btn);
        }
      };
      window.calls = 0;
      window.DLEWorkspace = {
        register: (mod, init) =>
          init(
            {
              root: document,
              cleanups: new Set(),
              url: location.href,
              listen: (el, type, fn) => el.addEventListener(type, fn),
              request: async () => {
                calls++;
                return { status: 'success', payload: preview };
              },
            },
            schema,
          ),
      };
    },
    {
      ...fixture,
      schema: {
        ...fixture.schema,
        xfields: [
          { name: 'poster', type: 'image' },
          { name: 'price', type: 'text' },
        ],
      },
    },
  );
  await page.addScriptTag({ path: 'public/blockpro/helpers.js' });
  await page.addScriptTag({ path: 'public/blockpro/admin.js' });
  assert.deepEqual(errors, []);
  const line = page.locator('[data-line]');
  assert.equal(await line.inputValue(), '{include file="engine/modules/blockpro.php"}');
  await page.fill('[data-key="limit"]', '5');
  await page.selectOption('[data-key="sort"]', 'date');
  assert.equal(await line.inputValue(), '{include file="engine/modules/blockpro.php?limit=5&sort=date"}');
  assert.equal(await page.locator('[data-summary] span').count(), 2);
  await page.click('[data-section=modified]');
  assert.equal(await page.locator('[data-param]:visible').count(), 2);
  await page.click('[data-revert=limit]');
  assert.doesNotMatch(await line.inputValue(), /limit/);
  await page.click('[data-undo]');
  assert.match(await line.inputValue(), /limit=5/);
  await page.fill('[data-search]', 'закреп');
  assert.ok(await page.locator('[data-key=fixed]').isVisible());
  await page.click('[data-section=all]');
  await page.click('[data-reset-group=basic]');
  assert.doesNotMatch(await line.inputValue(), /sort/);
  await page.click('[data-act=add]');
  assert.ok(await page.locator('[data-act=copy]').isDisabled());
  assert.doesNotMatch(await line.inputValue(), /where/);
  await page.selectOption('.bp-condition select[aria-label="Поле"]', 'title');
  await page.selectOption('.bp-condition select[aria-label="Группа"]', 'any[]');
  assert.match(await line.inputValue(), /any\[\]=title:exist/);
  await page.click('[data-act=remove]');
  await page.fill('[data-key=days]', '6');
  await page.fill('[data-key=dayCount]', '4');
  assert.equal(await page.locator('[data-calendar] mark').count(), 4);
  await page.check('[data-key=future]');
  assert.equal(await page.locator('[data-calendar] mark b').first().textContent(), '+2');
  await page.click('[data-act=reset]');
  await page.click('[data-tab-name=settings]');
  assert.ok(await page.locator('[data-output]').isHidden());
  await page.click('[data-tab-name=params]');
  async function restore(query) {
    await page.click('[data-act="import"]');
    await page.fill(
      'textarea[aria-label="Загрузить строку"]',
      '{include file="engine/modules/blockpro.php?' + query + '"}',
    );
    await page.getByRole('button', { name: 'Загрузить', exact: true }).click();
    const cancel = page.getByRole('button', { name: 'Отмена', exact: true });
    if (await cancel.count()) await cancel.click();
  }
  await restore('ids=42,7,10-12&sort=ids&where[]=!xf:poster:exist&any[]=title:contains:Тест');
  const good = await line.inputValue();
  assert.match(good, /ids=42,7,10-12/);
  assert.match(good, /!xf:poster:exist/);
  for (const invalid of [
    'limit=5&limit=3',
    'where[]=xf:price:item:50',
    'related=1-1',
    'categoryMode=only',
    'from=31-12-2026&to=01-12-2026',
  ]) {
    await restore(invalid);
    assert.equal(await line.inputValue(), good);
  }
  assert.equal(await line.inputValue(), good);
  assert.equal(await page.evaluate(() => calls), 0);
  await page.click('[data-act="preview"]');
  assert.equal(await page.evaluate(() => calls), 1);
  assert.match(await page.textContent('[data-view]'), /Тест 105/);
  assert.equal(new URL(page.url()).searchParams.get('tab'), 'result');
  await page.setViewportSize({ width: 360, height: 720 });
  assert.equal(await page.evaluate(() => document.body.scrollWidth <= 360), true);
  const root = (id, mode = 'more') =>
    '<section data-blockpro="abc" data-mode="' +
    mode +
    '" data-endpoint="/index.php"><div data-bp-items><article data-bp-item="' +
    id +
    '">story</article></div><nav data-bp-nav><a href="/news" data-bp-next data-bp-page="2">Next</a></nav></section>';
  await page.setContent(root(1) + root(1));
  await page.evaluate(
    (html) => {
      window.calls = 0;
      window.DLErequest = async () => {
        calls++;
        await new Promise((r) => setTimeout(r, 80));
        return { html, page: 2, hasMore: false };
      };
    },
    root(2).replace(/<a href=.*?<\/a>/, ''),
  );
  await page.addScriptTag({ path: 'public/blockpro/pages.js' });
  await page.evaluate(() => {
    const a = document.querySelector('a');
    a.click();
    a.click();
  });
  await page.waitForSelector('[data-bp-item="2"]');
  assert.equal(await page.evaluate(() => calls), 1);
  assert.equal(await page.locator('section').last().locator('article').count(), 1);
  await page.evaluate(() => {
    window.DLErequest = async () => {
      throw Error();
    };
  });
  await page.click('a');
  await page.waitForSelector('[data-fallback]');
  assert.equal(await page.locator('article').count(), 3);
  assert.deepEqual(errors, []);
  for (const mode of ['arrows', 'pages', 'infinite']) {
    const nextPage = await browser.newPage();
    nextPage.setDefaultTimeout(3000);
    await nextPage.route('http://localhost/**', (route) =>
      route.fulfill({ contentType: 'text/html', body: root(1, mode) }),
    );
    await nextPage.goto('http://localhost/');
    await nextPage.evaluate(
      (html) => {
        window.calls = 0;
        window.events = [];
        for (const name of ['beforeload', 'loaded', 'error'])
          document.addEventListener('blockpro:' + name, () => events.push(name));
        window.DLErequest = async () => {
          calls++;
          return { page: 2, hasMore: true, html };
        };
      },
      root(2, mode).replace('data-bp-page="2"', 'data-bp-page="3"'),
    );
    await nextPage.addScriptTag({ path: 'public/blockpro/pages.js' });
    if (mode !== 'infinite') await nextPage.click('a');
    await nextPage.waitForSelector('[data-bp-item="2"]');
    await nextPage.evaluate(
      () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))),
    );
    assert.equal(await nextPage.evaluate(() => calls), 1);
    assert.equal(await nextPage.locator('article').count(), mode === 'infinite' ? 2 : 1);
    assert.deepEqual(await nextPage.evaluate(() => events), ['beforeload', 'loaded']);
    assert.equal(nextPage.url(), 'http://localhost/');
    await nextPage.close();
  }
  const plain = await browser.newPage();
  await plain.setContent(root(1, 'infinite'));
  await plain.addScriptTag({ path: 'public/blockpro/pages.js' });
  await plain.evaluate(
    () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))),
  );
  assert.equal(await plain.locator('[data-fallback]').count(), 0);
  assert.equal(await plain.locator('a').getAttribute('href'), '/news');
  await plain.close();
  console.log('Browser fixtures PASS');
} finally {
  await browser.close();
}
