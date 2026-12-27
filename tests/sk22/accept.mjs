import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
const [web, db] = process.argv.slice(2);
assert.ok([web, db].every((id) => /^[a-f0-9]{64}$/.test(id)) && process.env.BP_PASS);
const base = 'http://127.0.0.1:' + (process.argv[4] || 18225) + '/',
  admin = base + 'skadmin.php?mod=',
  zip = 'dist/BlockPro-7.0.0.zip';
const shell = (cmd, input) =>
  execFileSync('docker', ['exec', '-i', web, 'sh', '-ec', cmd], { input, encoding: 'utf8' });
const sql = (q) =>
  execFileSync('docker', ['exec', db, 'mariadb', '-N', 'lab', '-e', q], { encoding: 'utf8' }).trim();
const browser = await chromium.launch();
const errors = [];
async function session(js = true) {
  const ctx = await browser.newContext({
    javaScriptEnabled: js,
    permissions: ['clipboard-read', 'clipboard-write'],
  });
  await ctx.route('**/*', (r) => (r.request().url().startsWith(base) ? r.continue() : r.abort()));
  const page = await ctx.newPage();
  page.setDefaultTimeout(6000);
  page.on('pageerror', (e) => errors.push(e.message));
  return page;
}
try {
  const p = await session(),
    g = await session();
  const row = p.locator('tr').filter({ hasText: 'BlockPro' });
  const action = async (name) => {
    await row.locator('[aria-label="-- Действие --"]').click();
    await p.locator('a:visible').filter({ hasText: name }).last().click();
  };
  async function install(update = false) {
    if (update) await action('Загрузить новую версию плагина');
    else await p.getByRole('button', { name: 'Загрузить плагин' }).click();
    await p.setInputFiles('[name=pluginfile]', zip);
    const done = p.waitForResponse((r) => r.url().includes('mod=plugins') && r.request().method() === 'POST');
    await p.getByRole('button', { name: 'Загрузить плагин' }).last().click();
    assert.ok((await done).ok());
    await p.waitForTimeout(900);
    await p.goto(admin + 'plugins');
    await row.waitFor();
    assert.equal(await row.count(), 1);
    assert.equal(sql("SELECT COUNT(*) FROM lab_plugins WHERE name='BlockPro'"), '1');
    assert.equal(
      shell('sha256sum public/blockpro/admin.js').split(' ')[0],
      (await import('node:crypto'))
        .createHash('sha256')
        .update(readFileSync('public/blockpro/admin.js'))
        .digest('hex'),
    );
  }
  await p.goto(admin + 'plugins');
  await p.fill('#auth-name', 'bpadmin');
  await p.fill('[name=password]', process.env.BP_PASS);
  await p.click('.auth-submit');
  await p.getByRole('button', { name: 'Загрузить плагин' }).waitFor();
  await install();
  console.log('ZIP install PASS');
  await g.goto(admin + 'blockpro');
  assert.equal(await g.locator('.bp-editor').count(), 0);
  await p.goto(admin + 'blockpro');
  const bp = p.locator('.bp-editor'),
    line = bp.locator('[data-line]');
  const click = (name) =>
    bp
      .locator('[data-act=' + name + ']')
      .first()
      .click();
  const load = async (query) => {
    await click('import');
    await p
      .locator('textarea[aria-label="Загрузить строку"]')
      .fill('{include file="engine/modules/blockpro.php?' + query + '"}');
    await p.getByRole('button', { name: 'Загрузить', exact: true }).click();
  };
  const preview = async (status = 200) => {
    const done = p.waitForResponse(
      (r) => r.url().includes('mod=blockpro') && r.request().postData()?.includes('action=preview'),
    );
    await click('preview');
    const response = await done;
    assert.equal(response.status(), status);
    await p.waitForFunction(
      () => !document.querySelector('.bp-editor [data-status]').textContent.includes('Загрузка'),
    );
    return (await response.json()).payload;
  };
  await bp.locator('[data-key=limit]').waitFor();
  await p.setViewportSize({ width: 1280, height: 720 });
  const noOverlap = async (left, right) => {
    const a = await left.boundingBox(),
      b = await right.boundingBox();
    assert.ok(
      a.y + a.height <= b.y + 1 ||
        b.y + b.height <= a.y + 1 ||
        a.x + a.width <= b.x + 1 ||
        b.x + b.width <= a.x + 1,
      JSON.stringify([a, b]),
    );
  };
  for (const width of [360, 1280, 1600]) {
    await p.setViewportSize({ width, height: 720 });
    await noOverlap(bp.locator('[data-output]'), bp.locator('[data-pane=params]'));
    await p.screenshot({ path: 'dist/check-output-' + width + '.png' });
    await bp.locator('[data-param=sort] summary').click();
    await noOverlap(bp.locator('[data-param=sort]'), bp.locator('[data-param=order]'));
    await p.screenshot({ path: 'dist/check-params-' + width + '.png' });
    await bp.locator('[data-param=sort] summary').click();
    await bp.locator('[data-tab-name=helpers]').click();
    await noOverlap(bp.locator('[data-helper-fields]'), bp.locator('.bp-helper-output'));
    await bp.locator('[data-helper-copy]:enabled').waitFor();
    await p.screenshot({ path: 'dist/check-helper-' + width + '.png' });
    await bp.locator('[data-tab-name=params]').click();
  }
  await p.setViewportSize({ width: 1280, height: 720 });
  const dock = await bp.locator('[data-act=copy]').boundingBox();
  assert.ok(dock.y + dock.height <= 720, JSON.stringify(dock));
  await bp.locator('[data-fold]').click();
  assert.ok(await line.isHidden());
  await bp.locator('[data-fold]').click();
  assert.ok(await line.isVisible());
  await bp.locator('[data-tab-name=settings]').click();
  const toggle = bp.locator('[data-settings] input');
  const saveMode = bp.locator('[data-settings] button.btn--primary');
  for (const enabled of [false, true]) {
    await toggle.setChecked(enabled);
    assert.ok(await saveMode.isEnabled());
    await saveMode.click();
    await bp.locator('[data-settings] small').filter({ hasText: 'Режим сохранён' }).waitFor();
    assert.equal(await toggle.isChecked(), enabled);
  }
  await bp.getByRole('button', { name: 'Очистить кеш ID всех блоков' }).click();
  await p.locator('.dle-dialog:visible').getByRole('button', { name: 'Очистить', exact: true }).click();
  await bp.locator('[data-settings] small').filter({ hasText: 'Кеш ID всех блоков очищен' }).waitFor();
  assert.ok(await toggle.isChecked());
  await bp.locator('[data-tab-name=params]').click();
  await p.setViewportSize({ width: 1280, height: 840 });
  await bp.locator('[data-key=sort]').selectOption('ids');
  assert.equal(await bp.locator('[data-act=copy]').isDisabled(), true);
  assert.equal(await line.inputValue(), '');
  await click('reset');
  assert.equal(await line.inputValue(), '{include file="engine/modules/blockpro.php"}');
  await bp.locator('[data-tab-name=widgets]').click();
  const widgets = bp.locator('[data-widget-list]');
  await bp.locator('[data-widget-name]').fill('Новости & тест');
  await bp.locator('[data-widget-create]').click();
  await widgets.getByText('Новости & тест · Черновик').waitFor();
  assert.equal(await widgets.locator('a').count(), 0);
  await widgets.getByText('Опубликовать для гостей').click();
  await widgets.locator('a').waitFor();
  const address = await widgets.locator('a').getAttribute('href');
  const embed = await session();
  const response = await embed.goto(address);
  assert.equal(response.status(), 200);
  assert.equal(await embed.locator('li').count(), 10);
  const feed = await embed.request.get(address + '&format=rss');
  assert.equal(feed.status(), 200);
  assert.equal(
    await embed.evaluate(
      (xml) => new DOMParser().parseFromString(xml, 'application/xml').querySelectorAll('rss item').length,
      await feed.text(),
    ),
    10,
  );
  sql("UPDATE lab_post_extras SET access='5:3' WHERE news_id=25");
  assert.doesNotMatch(await (await p.request.get(address)).text(), /newsid=25"/);
  sql("UPDATE lab_post_extras SET access='' WHERE news_id=25");
  shell(
    'cat >widget-host.html',
    '<!doctype html><meta charset="utf-8"><title>Widget</title><body>External page</body>',
  );
  const other = base.replace('127.0.0.1', 'localhost') + 'widget-host.html';
  await embed.route(other, (r) => r.continue());
  await embed.goto(other);
  assert.notEqual(new URL(embed.url()).origin, new URL(address).origin);
  await embed.addScriptTag({ url: address + '&format=js' });
  await embed.frameLocator('iframe[title=BlockPro]').locator('li').first().waitFor();
  await widgets.getByText('Снять с публикации').click();
  await widgets.getByText('Новости & тест · Черновик').waitFor();
  assert.equal((await embed.request.get(address)).status(), 404);
  await widgets.getByText('Опубликовать для гостей').click();
  await widgets.locator('a').waitFor();
  assert.equal((await embed.request.get(address)).status(), 200);
  await widgets.getByText('Удалить', { exact: true }).click();
  await p.locator('.dle-dialog:visible').getByRole('button', { name: 'Удалить', exact: true }).click();
  await bp.locator('[data-widget-status]').filter({ hasText: 'Виджетов пока нет' }).waitFor();
  assert.equal((await embed.request.get(address)).status(), 404);
  await bp.locator('[data-tab-name=params]').click();
  console.log('Widget draft, publish, HTML, RSS, JS iframe and unpublish PASS');
  const firstPreview = await preview();
  assert.equal(firstPreview.count, 10);
  assert.equal(firstPreview.sql.length, firstPreview.metrics.queries);
  assert.ok(firstPreview.sql.length > 0);
  const diagnostics = bp.locator('[data-diagnostics]');
  await diagnostics.locator(':scope > summary').click();
  assert.match(await bp.locator('[data-timings]').innerText(), /Fenom/);
  assert.match(await bp.locator('[data-cache-info]').innerText(), /Пропущен/);
  const statements = diagnostics.locator('[data-sql] pre');
  assert.deepEqual(
    await statements.allTextContents(),
    firstPreview.sql.map((entry) => entry.query),
  );
  for (const entry of firstPreview.sql) {
    assert.match(entry.query, /^SELECT .*lab_post/is);
    assert.ok(entry.ms >= 0);
  }
  assert.equal(firstPreview.metrics.strategy, 'ids_first');
  assert.doesNotMatch(firstPreview.sql.at(-1).query, /ORDER BY FIELD/i);
  const planButton = diagnostics.getByRole('button', { name: 'Показать план SQL-запроса' }).first();
  await planButton.click();
  assert.ok((await diagnostics.locator('.bp-plan:visible tbody tr').count()) >= 2);
  assert.match(await diagnostics.locator('.bp-plan:visible').innerText(), /EXPLAIN/);
  await diagnostics.getByRole('button', { name: 'Скрыть план SQL-запроса' }).click();
  await diagnostics.getByRole('button', { name: 'Скопировать SQL' }).first().click();
  assert.equal(
    (await p.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n'),
    firstPreview.sql[0].query.replaceAll('\r\n', '\n'),
  );
  await diagnostics.locator(':scope > summary').click();
  const context = bp.locator('[data-pane=result] > details');
  assert.ok((await context.boundingBox()).height < 80);
  await context.locator('summary').click();
  assert.ok((await context.boundingBox()).height > 80);
  await context.locator('summary').click();
  assert.ok((await context.boundingBox()).height < 80);
  const tab = (name) => bp.locator('[data-tab-name=' + name + ']').click();
  const group = (name) => bp.locator('[data-section=' + name + ']').click();
  await tab('params');
  await bp.locator('[data-key=limit]').fill('2');
  assert.equal(await bp.locator('.srow.bp-modified:visible').count(), 1);
  await tab('helpers');
  const hp = bp.locator('[data-pane=helpers]');
  const openHelper = (name) => hp.locator('[data-helper=' + name + ']').click();
  const settings = (k) => hp.locator('[data-option=' + k + ']');
  const runHelper = async () => {
    const done = p.waitForResponse((r) => r.request().postData()?.includes('render=1'));
    await hp.locator('[data-helper-preview]').click();
    const response = await done;
    const r = (await response.json()).payload;
    assert.equal(response.status(), 200, JSON.stringify(r));
    await hp.locator('[data-helper-result]').waitFor();
    assert.equal(await hp.locator('[data-code]').inputValue(), r.code);
    return r;
  };
  await hp.getByRole('button', { name: 'Из полной новости', exact: true }).click();
  assert.equal(await settings('source').inputValue(), 'full');
  await runHelper();
  await hp.locator('[data-helper-reset]').click();
  const names = await hp.locator('[data-helper]').evaluateAll((a) => a.map((e) => e.dataset.helper));
  assert.equal(names.length, 12);
  const fragments = [];
  for (const name of names) {
    await openHelper(name);
    const r = await runHelper();
    assert.ok(r.code.length > 0, name);
    fragments.push(
      ['group', 'navigation'].includes(name) ? r.code : '{foreach $list as $item}' + r.code + '{/foreach}',
    );
    if (name === 'image') assert.match(r.displayHtml, /bp-test.png/);
    if (name === 'category') assert.match(r.renderedHtml, /Спорт/);
    if (name === 'fields') assert.equal(r.renderedHtml.trim(), '50');
    if (name === 'tags') assert.match(r.renderedHtml, /спорт/);
    if (name === 'navigation') assert.match(r.renderedHtml, /data-bp-item="25"/);
    await p.setViewportSize({ width: 360, height: 800 });
    assert.ok(await bp.evaluate((el) => el.scrollWidth <= el.clientWidth), name);
    await p.setViewportSize({ width: 1280, height: 840 });
  }
  shell('cat > templates/Air/blockpro/combined.tpl', fragments.join('\n'));
  shell(
    'cat >/tmp/combined.tpl; sed "/<body/r /tmp/combined.tpl" /tmp/original.tpl >templates/Air/main.tpl',
    '<div id="helper-test">{include file="engine/modules/blockpro.php?template=combined&limit=2"}</div>',
  );
  await g.goto(base);
  assert.match(await g.locator('#helper-test').innerText(), /Sample 25/);
  assert.equal(await g.locator('#helper-test article[data-bp-item]').count(), 2);
  assert.match(await g.locator('#helper-test').innerText(), /Спорт/);
  shell('cp /tmp/original.tpl templates/Air/main.tpl');
  await openHelper('comments');
  await settings('value').selectOption('list');
  assert.match((await runHelper()).renderedHtml, /Helper comment/);
  await hp.locator('[data-helper-reset]').click();
  await openHelper('image');
  await settings('source').selectOption('full');
  assert.equal(await settings('alt').locator('[value=description]').isDisabled(), true);
  await settings('which').selectOption('all');
  await settings('fallback').selectOption('default');
  assert.match((await runHelper()).renderedHtml, /empty\.svg/);
  await hp.locator('[data-helper-reset]').click();
  await settings('source').selectOption('xf:poster');
  assert.equal(await settings('alt').locator('[value=description]').isDisabled(), false);
  await settings('process').selectOption('fit');
  assert.match((await runHelper()).displayHtml, /uploads\/posts\/blockpro/);
  await openHelper('fields');
  await settings('value').selectOption('exists');
  await settings('filled').fill('Есть цена');
  assert.equal((await runHelper()).renderedHtml.trim(), 'Есть цена');
  await openHelper('number');
  await settings('source').selectOption('xf:genre');
  assert.equal((await runHelper()).renderedHtml.trim(), '');
  await settings('source').selectOption('xf:price');
  await settings('loop').selectOption('yes');
  assert.match((await runHelper()).renderedHtml, /50 комментариев\s+0 комментариев/);
  await hp.locator('[data-helper-reset]').click();
  await openHelper('fields');
  await settings('value').selectOption('number');
  await settings('loop').selectOption('yes');
  await settings('variable').fill('news');
  const both = await runHelper();
  assert.match(both.renderedHtml, /50\s+0/);
  await hp.locator('[data-helper-copy]').click();
  assert.equal((await p.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n'), both.code);
  await p.reload();
  await hp.waitFor();
  assert.equal((await runHelper()).code, both.code);
  await hp.locator('.token-input').fill('Sample 24');
  await p.locator('.dle-token-option:visible').first().click();
  assert.equal((await runHelper()).renderedHtml.trim(), '0');
  await hp.locator('[data-helper-reset]').click();
  await openHelper('image');
  await hp.locator('[data-helper-reset]').click();
  await tab('params');
  assert.equal(await bp.locator('[data-key=limit]').inputValue(), '2');
  await click('reset');
  console.log('12 helpers, Fenom, mobile, article lookup, clipboard and URL PASS');
  await bp.locator('[data-key=sort]').selectOption('xfnum');
  await group('filters');
  await click('xf');
  assert.doesNotMatch(await line.inputValue(), /where/);
  assert.ok(await bp.locator('[data-act=copy]').isDisabled());
  await bp.locator('.bp-condition select[aria-label="Поле"]').selectOption('xf:price', { force: true });
  assert.match(await line.inputValue(), /sort=xfnum:price.*where\[\]=xf:price:exist/);
  assert.deepEqual((await preview()).metrics.ids, [25, 24]);
  await click('reset');
  await group('cache');
  await bp.locator('[data-key=ttl]').fill('0');
  assert.match(await line.inputValue(), /ttl=0/);
  await group('modes');
  const example = bp.locator('[data-day-example]');
  const daysMarked = () => example.locator('mark b').allTextContents();
  await example.locator('summary').click();
  assert.deepEqual(await daysMarked(), ['-6', '-5', '-4', '-3']);
  await bp.locator('[data-key=future]').check();
  assert.deepEqual(await daysMarked(), ['+2', '+3', '+4', '+5']);
  await group('dates');
  await bp.locator('[data-key=days]').fill('6');
  await bp.locator('[data-key=dayCount]').fill('4');
  assert.match(await line.inputValue(), /future=1&days=6&dayCount=4/);
  await click('reset');
  await bp.locator('[data-key=limit]').fill('7');
  await p.waitForURL(/limit=7/);
  await tab('result');
  await bp.locator('[data-stats]').filter({ hasText: 'Записей 7' }).waitFor();
  await p.reload();
  await bp.locator('[data-stats]').filter({ hasText: 'Записей 7' }).waitFor();
  await tab('params');
  await group('categories');
  await bp.locator('.dle-multi-choices').first().click();
  await bp.locator('.dle-multi-results li').first().click();
  assert.match(await line.inputValue(), /categories=1/);
  await bp.locator('[data-key=subCategories]').check();
  assert.match(await line.inputValue(), /subCategories=1/);
  await group('dates');
  await bp.locator('[data-key=from]').click();
  await p.locator('.xdsoft_datetimepicker:visible td.xdsoft_date').nth(10).click();
  const date = await bp.locator('[data-key=from]').inputValue();
  assert.ok(date && (await line.inputValue()).includes('from=' + date.split('-').reverse().join('-')));
  await group('authors');
  for (const [key, term, text] of [
    ['authors', 'bpa', 'bpadmin'],
    ['excludeAuthors', 'bpa', 'bpadmin'],
    ['tags', 'сп', 'спорт'],
    ['excludeTags', 'Те', 'Тест'],
  ]) {
    await bp
      .locator('[data-key=' + key + ']')
      .locator('..')
      .locator('.token-input')
      .fill(term);
    await p.locator('.dle-token-option:visible').filter({ hasText: text }).click();
    assert.ok((await line.inputValue()).includes(key + '=' + encodeURIComponent(text)));
  }
  assert.equal(await bp.locator('[data-section=authors] .bp-count').innerText(), '4');
  await group('cache');
  const saved = await line.inputValue();
  await p.reload();
  await bp.locator('[data-key=ttl]').waitFor();
  assert.equal(await line.inputValue(), saved);
  await tab('result');
  await p.goBack();
  await bp.locator('[data-key=ttl]').waitFor();
  await p.goForward();
  await bp.locator('[data-pane=result]').waitFor();
  await tab('params');
  await click('reset');
  await bp.locator('.dle-select button').first().click();
  await p
    .locator('a[role=option]:visible')
    .filter({ hasText: /^simple$/ })
    .click();
  assert.match(await line.inputValue(), /template=simple/);
  await load('nav=pages&page=2&fixed=first');
  await bp.locator('[data-key=sort]').selectOption('random');
  assert.equal(await bp.locator('[data-section=navigation] .bp-count').innerText(), '0');
  assert.equal(await bp.locator('[data-section=posts] .bp-count').innerText(), '0');
  assert.doesNotMatch(await line.inputValue(), /nav=|fixed=|page=/);
  await bp.locator('[data-key=sort]').selectOption('date');
  assert.match(await line.inputValue(), /nav=pages&page=2/);
  const oldLine = await line.inputValue(),
    oldUrl = p.url();
  await load('where[]=xf:price:item:50');
  await p.locator('textarea[aria-label="Загрузить строку"]').press('Escape');
  assert.equal(await line.inputValue(), oldLine);
  assert.equal(p.url(), oldUrl);
  await load('to=31-12-9999');
  assert.equal((await preview()).count, 10);
  await tab('params');
  await load('template=top&limit=2&where[]=views:gt:20');
  assert.match(await bp.locator('.dle-select button').first().innerText(), /^top$/);
  assert.deepEqual((await preview()).metrics.ids, [25, 24]);
  await tab('params');
  await group('filters');
  const previousURL = p.url();
  await bp.locator('.bp-condition input').last().fill('24');
  await p.waitForURL((url) => url.href !== previousURL);
  await p.reload();
  await bp.locator('.bp-condition input').last().waitFor();
  assert.match(await line.inputValue(), /views:gt:24/);
  assert.deepEqual((await preview()).metrics.ids, [25]);
  await tab('params');
  await click('remove');
  assert.doesNotMatch(await line.inputValue(), /where/);
  await click('add');
  await bp.locator('.bp-condition select[aria-label="Поле"]').selectOption('title', { force: true });
  await bp.locator('.bp-condition .dle-select button').last().click();
  await p
    .locator('a[role=option]:visible')
    .filter({ hasText: /⊃ Содержит/ })
    .click();
  await bp.locator('.bp-condition input').last().fill('Sample 23');
  assert.deepEqual((await preview()).metrics.ids, [23]);
  await load('template=custom&limit=1');
  assert.match((await preview()).renderedHtml, /Theme override/);
  await load('template=broken');
  assert.ok((await preview(422)).message);
  await load('categories=this');
  assert.match((await preview(422)).message, /this/);
  await load('ids=99');
  assert.equal((await preview()).count, 0);
  await click('reset');
  assert.equal(await line.inputValue(), '{include file="engine/modules/blockpro.php"}');
  const theme = await p.locator('html').getAttribute('data-theme');
  await p.click('#wb-theme-toggle');
  await p.waitForFunction((t) => document.documentElement.dataset.theme !== t, theme);
  assert.equal(await bp.locator('a[href="https://blockpro.ru/"]').count(), 1);
  await tab('params');
  await p.setViewportSize({ width: 360, height: 720 });
  for (const section of [
    'basic',
    'modes',
    'dates',
    'categories',
    'posts',
    'authors',
    'filters',
    'navigation',
    'cache',
  ]) {
    await group(section);
    if (section === 'filters') await click('xf');
    assert.ok(await bp.evaluate((el) => el.scrollWidth <= el.clientWidth), section);
  }
  await p.setViewportSize({ width: 1280, height: 840 });
  await load('sort=date&limit=3&nav=more');
  const dateQuery = await preview();
  assert.equal(dateQuery.metrics.strategy, 'date_index');
  assert.match(dateQuery.sql[0].query, /STRAIGHT_JOIN/);
  assert.equal(dateQuery.sql[0].plan[0].table, 'p');
  await tab('params');
  await load('sort=date&limit=3&nav=pages');
  const simpleCount = await preview();
  assert.equal(simpleCount.metrics.count.strategy, 'exists');
  assert.match(simpleCount.sql[0].query, /EXISTS/);
  assert.equal(simpleCount.metrics.count.total, 25);
  await tab('params');
  await group('navigation');
  await bp.locator('[data-key=countMode]').selectOption('limited');
  assert.match(await line.inputValue(), /countMode=limited/);
  const bounded = await preview();
  assert.equal(bounded.metrics.count.strategy, 'list');
  assert.equal(bounded.metrics.count.total, 25);
  assert.equal(bounded.metrics.count.separateQuery, false);
  await tab('params');
  await load('template=simple&limit=3&nav=pages&ttl=75');
  const expected = await preview();
  assert.equal(expected.metrics.cache.status, 'bypass');
  assert.equal(expected.metrics.count.strategy, 'window_grouped');
  assert.match(expected.sql[0].query, /COUNT\(\*\) OVER/);
  assert.ok(expected.sql[0].plan.length);
  assert.equal(expected.metrics.count.total, 25);
  await bp.locator('label').filter({ hasText: 'Проверить с кешированием' }).click();
  const cold = await preview(),
    warm = await preview();
  assert.equal(cold.metrics.cache.status, 'miss');
  assert.equal(warm.metrics.cache.status, 'hit');
  assert.equal(warm.metrics.cache.version, cold.metrics.cache.version);
  assert.equal(warm.metrics.cache.cachedIds, 25);
  assert.equal(warm.sql.length, 1);
  assert.equal(warm.metrics.count.strategy, 'cache');
  assert.deepEqual(warm.metrics.ids, expected.metrics.ids);
  await click('copy');
  const copied = await p.evaluate(() => navigator.clipboard.readText());
  assert.equal(copied, await line.inputValue());
  const blocks = readFileSync('tests/sk22/blocks.tpl', 'utf8').replace(
    /(<div id="b1">).*?(<\/div>)/,
    '$1' + copied + '$2',
  );
  shell(
    'cat >/tmp/blocks.tpl; sed "/<body/r /tmp/blocks.tpl" /tmp/original.tpl >templates/Air/main.tpl',
    blocks,
  );
  console.log('Generator, preview, theme, clipboard PASS');
  await g.goto(base);
  assert.equal(await g.locator('script[src*="blockpro/pages.js"]').count(), 1);
  const ids = async (page, n) =>
    page
      .locator('#b' + n + ' [data-bp-item]')
      .evaluateAll((els) => els.map((el) => Number(el.dataset.bpItem)));
  assert.equal(await g.locator('[data-blockpro]').count(), 6);
  assert.deepEqual(await ids(g, 1), expected.metrics.ids);
  await g.locator('#b4 [data-bp-next]').scrollIntoViewIfNeeded();
  await g.locator('#b4 [data-bp-item="20"]').waitFor();
  const next = async (n, id) => {
    await g.click('#b' + n + ' [data-bp-next]');
    await g.locator('#b' + n + ' [data-bp-item="' + id + '"]').waitFor();
  };
  await next(0, 22);
  assert.deepEqual(await ids(g, 0), [22, 21, 20]);
  await next(1, 22);
  await next(1, 19);
  assert.deepEqual(await ids(g, 1), [19, 18, 17]);
  await next(2, 22);
  assert.deepEqual(await ids(g, 2), [25, 24, 23, 22, 21, 20]);
  assert.deepEqual(await ids(g, 3), [25, 24, 23]);
  assert.equal(g.url(), base);
  assert.deepEqual(await ids(g, 6), [25, 24, 23]);
  assert.equal(await g.locator('#b6 [data-bp-next]').count(), 0);
  const oldLink = await g.locator('#b5 [data-bp-next]').getAttribute('href');
  assert.match(oldLink, /bp_ver_/);
  sql('UPDATE lab_post_extras SET news_read=999 WHERE news_id=22');
  await g.waitForTimeout(1100);
  const freshPage = await session(false);
  await freshPage.goto(base);
  assert.deepEqual(await ids(freshPage, 5), [22, 25, 24]);
  await freshPage.goto(new URL(oldLink, base).href);
  assert.deepEqual(await ids(freshPage, 5), [22, 21, 20]);
  await next(5, 22);
  assert.deepEqual(await ids(g, 5), [22, 21, 20]);
  sql('UPDATE lab_post_extras SET news_read=22 WHERE news_id=22');
  console.log('Navigation off, version pinned across TTL in GET and AJAX PASS');
  sql('UPDATE lab_post SET approve=0 WHERE id=22');
  await next(3, 20);
  assert.deepEqual(await ids(g, 3), [25, 24, 23, 21, 20]);
  sql('UPDATE lab_post SET approve=1 WHERE id=22');
  // Direct database updates bypass DLE's normal invalidation after publication.
  shell('find engine/cache -maxdepth 1 -name "news*.tmp" -delete');
  await g.click('#b5 [data-bp-next]');
  await g.locator('#b5 [data-fallback]').waitFor();
  assert.deepEqual(await ids(g, 5), [22, 21, 20]);
  shell('find engine/cache -maxdepth 1 -name "bpnav*.tmp" -delete');
  await g.click('#b0 [data-bp-next]');
  await g.locator('#b0 [data-fallback]').waitFor();
  assert.deepEqual(await ids(g, 0), [22, 21, 20]);
  await g.click('#b0 [data-bp-next]');
  await g.waitForURL(/bp_page_/);
  assert.deepEqual(await ids(g, 0), [19, 18, 17]);
  const no = await session(false);
  await no.goto(base);
  await no.click('#b2 [data-bp-next]');
  assert.deepEqual(await ids(no, 2), [22, 21, 20]);
  assert.deepEqual(await ids(no, 3), [22, 21, 20]);
  console.log('Public AJAX, permissions, cache loss, GET PASS');
  await p.goto(base);
  await p.click('#b0 [data-bp-next]');
  await p.locator('#b0 [data-bp-item="22"]').waitFor();
  assert.deepEqual(await ids(p, 0), [22, 21, 20]);
  await p.goto(admin + 'plugins');
  await install(true);
  await action('Отключить плагин');
  await row.locator('a').filter({ hasText: 'Включить плагин' }).waitFor({ state: 'attached' });
  await g.goto(base);
  assert.equal(await g.locator('[data-blockpro]').count(), 0);
  await install(true);
  assert.equal(sql("SELECT active FROM lab_plugins WHERE name='BlockPro'"), '0');
  await action('Включить плагин');
  await row.locator('a').filter({ hasText: 'Отключить плагин' }).waitFor({ state: 'attached' });
  await g.goto(base);
  assert.equal(await g.locator('[data-blockpro]').count(), 6);
  await action('Удалить');
  await p.getByRole('button', { name: 'Удалить', exact: true }).last().click();
  await row.waitFor({ state: 'detached' });
  assert.equal(sql("SELECT COUNT(*) FROM lab_admin_sections WHERE name='blockpro'"), '0');
  shell('test -f templates/Air/blockpro/custom.tpl && test ! -f engine/modules/blockpro.php');
  assert.deepEqual(errors, []);
  console.log('Active and disabled upgrade, re-enable, uninstall PASS');
} finally {
  await browser.close();
}
