// 20261218 CDX/ASR Cases on separate CRM boards keep their own stages and never move sibling cases or customer status.
// 20261218 CDX/ASR Cover filtered keyboard navigation, outcome retries, cancellation and atomic stage/outcome undo.
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';

// Run the complete production script, including its click and drag handlers. Every request is
// intercepted: the fixture has no application server, credentials, tenant or database.
const source = readFileSync(new URL('../javascript/crm.js', import.meta.url), 'utf8');
const origin = 'http://crm-case-boards.test';
const clone = value => JSON.parse(JSON.stringify(value));

function dataset(overrides = {}) {
  const customer = { id: 10, n: 'Shared customer', nr: '1001', st: 'sales1', own: 2, by: 'Aarhus', ppl: [], docs: [], closed: false, stSince: '2026-12-01', since: '2026-01-01' };
  const deal = { cid: 10, state: 'open', own: 3, with: [], close: '2026-12-31', since: '2026-12-01', closed: '', reason: '' };
  return {
    today: '2026-12-18', lang: 1, me: 2, api: origin + '/crmApi.php', csrf: randomUUID(),
    statuses: [
      { id: 'sales1', n: 'Sales enquiry' }, { id: 'sales2', n: 'Sales proposal' },
      { id: 'support1', n: 'Support new' }, { id: 'support2', n: 'Support active' },
      { id: 'won', n: 'Customer' }, { id: 'lost', n: 'Lost' }
    ],
    groups: [
      { id: 1, n: 'Sales', s: ['sales1', 'sales2'], won: 'won', lost: 'lost' },
      { id: 2, n: 'Support', s: ['support1', 'support2'], won: 'won', lost: 'lost' }
    ],
    emps: [{ id: 2, n: 'Alice Owner', i: 'AO' }, { id: 3, n: 'Bob Colleague', i: 'BC' }], hist: [],
    customers: [customer, { ...customer, id: 20, n: 'Closed customer', closed: true }, { ...customer, id: 30, n: 'Customer without cases' }],
    deals: [
      { ...deal, id: 101, t: 'Sales installation', st: 'sales1', own: 2, v: 100 },
      { ...deal, id: 102, t: 'Support printer', st: 'support1', with: [2], v: 200 },
      { ...deal, id: 103, t: 'Sales upgrade', st: 'sales1', v: 300 },
      { ...deal, id: 104, t: 'Sales training', st: 'sales1', with: [2], v: 400 },
      { ...deal, id: 105, t: 'Finished sales case', st: 'sales1', state: 'won', v: 500 },
      { ...deal, id: 106, cid: 20, t: 'Closed customer case', st: 'support1', v: 600 }
    ],
    txt: {}, jobs: false, quick: false, canWrite: true, canOrder: false, canOrderRead: false,
    canDebtorRead: false, canDebtorWrite: false, canConvertLead: false,
    canRevenueRead: false, canBalanceRead: false, ...overrides
  };
}

function documentHtml(data) {
  return `<!doctype html><meta charset="utf-8"><style>
    [hidden], #scrim:not(.open), #drawer:not(.open), #panel:not(.open), #menu:not(.open), #toast:not(.show), #dscrim:not(.open) { display:none }
    body { font:16px sans-serif } button,input,select { font:inherit }
    .crm-board { display:flex; gap:20px } .crm-col { width:330px; min-height:220px; padding:10px; border:1px solid }
    .crm-card { display:block; width:100%; min-height:80px; margin:8px 0 } .crm-card > span { display:block }
    .crm-ends { display:flex; gap:20px; margin-top:20px } .crm-end { width:220px; min-height:50px; border:1px solid }
    #scrim { position:fixed; inset:0; background:#fff; z-index:10; padding:20px; overflow:auto }
    #dlg label { display:block; margin:10px } #toast { position:fixed; bottom:0; background:#fff; padding:12px; z-index:20 }
  </style>
  <div id="tabs"></div><input id="q"><select id="grpSel"></select>
  <div id="scope"><button data-scope="all">Alle</button><button data-scope="mine">Mine</button></div>
  <button id="newBtn"><span id="newLbl"></span></button>
  <div class="gear"><button id="gearBtn"></button><div id="panel"><div id="stList"></div><div id="sgList"></div><button id="stAdd"></button><button id="sgAdd"></button><button id="sgSave"></button><button id="sgCancel"></button></div></div>
  <div id="noteBar"></div><div id="v-follow"></div><div id="v-pipe"></div><div id="v-cal"></div><div id="v-cust"></div><div id="v-act"></div>
  <div id="dscrim"></div><div id="drawer" class="drawer"></div><div id="menu"></div>
  <div id="scrim"><div id="dlg"></div></div><div id="toast"><span id="toastT"></span><button id="toastU">Fortryd</button><button id="toastX"></button></div>
  <script id="crm-data" type="application/json">${JSON.stringify(data).replace(/</g, '\\u003c')}</script>`;
}

async function fixture(page, overrides = {}, control = {}) {
  const data = dataset(overrides), requests = [], errors = [], externalRequests = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', async route => {
    const request = route.request();
    if (request.url().startsWith(origin + '/crm.php') && request.isNavigationRequest()) {
      await route.fulfill({ contentType: 'text/html; charset=utf-8', body: documentHtml(data) });
      return;
    }
    if (request.url() !== data.api || request.method() !== 'POST') {
      externalRequests.push(request.url());
      await route.abort();
      return;
    }
    const payload = request.postDataJSON();
    requests.push(payload);
    if (control.beforeRequest) {
      const response = await control.beforeRequest(payload);
      if (response) {
        await route.fulfill({ json: response });
        return;
      }
    }
    let result = {}, includeData = false;
    const item = data.deals.find(row => row.id === payload.id);
    switch (payload.action) {
      case 'place': break;
      case 'search': result = data.customers.filter(row => !row.closed); break;
      case 'data': includeData = true; break;
      case 'customer':
        result = { customer: data.customers.find(row => row.id === payload.id), hist: [], deals: data.deals.filter(row => row.cid === payload.id) };
        break;
      case 'move_deal': {
        const sameStage = payload.st === undefined || payload.st === item.st;
        const sameState = !payload.state || payload.state === item.state;
        if (sameStage && sameState) {
          result = { id: item.id, unchanged: true };
          includeData = true;
          break;
        }
        result = { id: item.id, hid: requests.length, before: { stage: item.st, state: item.state, stage_since: item.since, closed: item.closed, lost_reason: item.reason } };
        // The API applies a stage and outcome together and returns one snapshot for undo.
        if (payload.st !== undefined && payload.st !== item.st) {
          item.st = payload.st;
          item.since = data.today;
        }
        if (payload.state) {
          item.state = payload.state;
          item.closed = payload.state === 'open' ? '' : data.today;
          item.reason = payload.reason || '';
        }
        includeData = true;
        break;
      }
      case 'restore_deal':
        Object.assign(item, { st: payload.before.stage, state: payload.before.state, since: payload.before.stage_since, closed: payload.before.closed, reason: payload.before.lost_reason });
        result = { id: item.id };
        includeData = true;
        break;
      case 'delete_deal':
        if (item.state === 'deleted') result = { id: item.id, unchanged: true };
        else {
          result = { id: item.id, hid: requests.length, before: { stage: item.st, state: item.state, stage_since: item.since, closed: item.closed, lost_reason: item.reason } };
          item.state = 'deleted';
          item.closed = data.today;
        }
        includeData = true;
        break;
      case 'save_deal': {
        const fields = { cid: payload.cid, t: payload.t, v: +payload.v, close: payload.close, own: payload.own, with: payload.with };
        // Existing save_deal updates case details; changing its stage requires move_deal.
        if (item) Object.assign(item, fields);
        else data.deals.push({ ...fields, id: 200, st: payload.st, state: 'open', since: data.today, closed: '', reason: '' });
        result = { id: item ? item.id : 200 };
        includeData = true;
        break;
      }
      case 'set_status': {
        const customer = data.customers.find(row => row.id === payload.cid);
        result = { from: customer.st, id: requests.length };
        customer.st = payload.status;
        includeData = true;
        break;
      }
      default:
        errors.push('Unexpected CRM action: ' + payload.action);
        await route.fulfill({ json: { ok: false, error: 'unexpected_action' } });
        return;
    }
    await route.fulfill({ json: { ok: true, result, ...(includeData ? { data: clone(data) } : {}) } });
  });
  await page.goto(origin + '/crm.php?tab=pipe&bgrp=1');
  await page.addScriptTag({ content: source });
  expect(errors).toEqual([]);
  return {
    data,
    requests,
    mutations: () => requests.filter(row => !['place', 'search', 'data', 'customer'].includes(row.action)),
    healthy: () => { expect(errors).toEqual([]); expect(externalRequests).toEqual([]); }
  };
}

const card = (page, id) => page.locator(`[data-card="${id}"]`);
const column = (page, id) => page.locator(`[data-col="${id}"]`);
const caseIds = page => page.locator('#v-pipe [data-card]').evaluateAll(rows => rows.map(row => +row.dataset.card).sort((a, b) => a - b));

async function drag(page, id, target) {
  await card(page, id).dragTo(page.locator(target));
}

function expectOnlySelectedChanged(harness, before, id) {
  expect(harness.data.customers).toEqual(before.customers);
  expect(harness.data.deals.filter(row => row.id !== id)).toEqual(before.deals.filter(row => row.id !== id));
  expect(harness.mutations().every(row => ['move_deal', 'restore_deal', 'save_deal', 'delete_deal'].includes(row.action) && row.id === id)).toBe(true);
}

test('one customer has independent sales and support cases with board-specific totals', async ({ page }) => {
  const harness = await fixture(page);
  expect(await caseIds(page)).toEqual([101, 103, 104]);
  await expect(column(page, 'sales1').locator('.sk-n')).toHaveText('3');
  await expect(column(page, 'sales1').locator('.crm-colsum')).toHaveText('800 kr');
  await expect(page.locator('.crm-psum')).toContainText('800 kr');
  await expect(card(page, 101)).toContainText('Shared customer');
  await expect(card(page, 101)).toContainText('Sales installation');
  await page.locator('[data-bgrp="2"]').click();
  expect(await caseIds(page)).toEqual([102]);
  await expect(card(page, 102)).toContainText('Shared customer');
  await expect(card(page, 102)).toContainText('Support printer');
  await expect(column(page, 'support1').locator('.sk-n')).toHaveText('1');
  await expect(column(page, 'support1').locator('.crm-colsum')).toHaveText('200 kr');
  await expect(page.locator('.crm-psum')).toContainText('200 kr');
  expect(harness.mutations()).toEqual([]);
  harness.healthy();
});

test('Mine uses each case owner and colleagues; search also finds the case title', async ({ page }) => {
  const harness = await fixture(page);
  await page.locator('[data-scope="mine"]').click();
  expect(await caseIds(page)).toEqual([101, 104]);
  await expect(column(page, 'sales1').locator('.crm-colsum')).toHaveText('500 kr');
  await page.locator('[data-bgrp="2"]').click();
  expect(await caseIds(page)).toEqual([102]);
  await page.locator('[data-bgrp="1"]').click();
  await page.locator('#q').fill('training');
  expect(await caseIds(page)).toEqual([104]);
  await page.locator('#q').fill('Shared customer');
  expect(await caseIds(page)).toEqual([101, 104]);
  await page.locator('[data-scope="all"]').click();
  expect(await caseIds(page)).toEqual([101, 103, 104]);
  harness.healthy();
});

test('dragging a case to a stage and undoing changes only that case', async ({ page }) => {
  const harness = await fixture(page), before = clone(harness.data);
  await drag(page, 101, '[data-col="sales2"]');
  await expect(column(page, 'sales2').locator('[data-card="101"]')).toBeVisible();
  expect(harness.mutations()).toEqual([{ action: 'move_deal', id: 101, st: 'sales2' }]);
  expectOnlySelectedChanged(harness, before, 101);
  await page.locator('#toastU').click();
  await expect(column(page, 'sales1').locator('[data-card="101"]')).toBeVisible();
  expect(harness.mutations()[1]).toMatchObject({ action: 'restore_deal', id: 101, before: { stage: 'sales1', state: 'open' } });
  expect(harness.data).toEqual(before);
  harness.healthy();
});

test('winning a sales case leaves support and customer status intact, including undo', async ({ page }) => {
  const harness = await fixture(page), before = clone(harness.data);
  await drag(page, 101, '[data-end="won"]');
  await expect(card(page, 101)).toHaveCount(0);
  expect(harness.mutations()).toEqual([{ action: 'move_deal', id: 101, state: 'won' }]);
  expectOnlySelectedChanged(harness, before, 101);
  await page.locator('[data-bgrp="2"]').click();
  await expect(card(page, 102)).toBeVisible();
  await page.locator('#toastU').click();
  await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe('open');
  expect(harness.mutations()[1]).toMatchObject({ action: 'restore_deal', id: 101 });
  expect(harness.data).toEqual(before);
  harness.healthy();
});

test('losing a support case records its reason and undo never alters sibling cases', async ({ page }) => {
  const harness = await fixture(page), before = clone(harness.data);
  await page.locator('[data-bgrp="2"]').click();
  await drag(page, 102, '[data-end="lost"]');
  await expect(page.locator('#dlg')).toContainText('Support printer');
  expect(harness.mutations()).toEqual([]);
  await page.locator('[data-r="Intet behov"]').click();
  await page.locator('#rTxt').fill('Printer replaced');
  await page.locator('#rOk').click();
  await expect(card(page, 102)).toHaveCount(0);
  expect(harness.mutations()).toEqual([{ action: 'move_deal', id: 102, state: 'lost', reason: 'Intet behov: Printer replaced' }]);
  expectOnlySelectedChanged(harness, before, 102);
  await page.locator('#toastU').click();
  await expect(card(page, 102)).toBeVisible();
  expect(harness.data).toEqual(before);
  harness.healthy();
});

test('Ny sag starts on the selected support board regardless of the customer status', async ({ page }) => {
  const harness = await fixture(page), before = clone(harness.data);
  await page.locator('[data-bgrp="2"]').click();
  await page.locator('#newBtn').click();
  await page.locator('[data-pick="10"]').click();
  await expect(page.locator('#dS')).toHaveValue('support1');
  await page.locator('#dT').fill('New support case');
  await page.locator('#dYes').click();
  await expect(card(page, 200)).toBeVisible();
  expect(harness.mutations()).toHaveLength(1);
  expect(harness.mutations()[0]).toMatchObject({ action: 'save_deal', id: 0, cid: 10, st: 'support1', t: 'New support case' });
  expect(harness.data.customers).toEqual(before.customers);
  expect(harness.data.deals.filter(row => row.id !== 200)).toEqual(before.deals);
  harness.healthy();
});

test('opening a card edits that case and can move it to a stage on another board', async ({ page }) => {
  const harness = await fixture(page), before = clone(harness.data);
  await card(page, 101).click();
  await expect(page.locator('#dT')).toHaveValue('Sales installation');
  expect(await page.locator('#dS optgroup').evaluateAll(rows => rows.map(row => row.label))).toEqual(['Sales', 'Support']);
  await page.locator('#dS').selectOption('support2');
  await page.locator('#dYes').click();
  await expect(card(page, 101)).toHaveCount(0);
  expect(harness.mutations().filter(row => row.action === 'move_deal')).toEqual([{ action: 'move_deal', id: 101, st: 'support2' }]);
  expectOnlySelectedChanged(harness, before, 101);
  await page.locator('[data-bgrp="2"]').click();
  await expect(column(page, 'support2').locator('[data-card="101"]')).toBeVisible();
  await expect(column(page, 'support1').locator('[data-card="102"]')).toBeVisible();
  harness.healthy();
});

for (const state of ['won', 'lost']) {
  test(`changing stage and marking ${state} is one move; undo restores both original values`, async ({ page }) => {
    const harness = await fixture(page), before = clone(harness.data);
    await card(page, 101).click();
    await page.locator('#dS').selectOption('support2');
    await page.locator(state === 'won' ? '#dWon' : '#dLost').click();
    if (state === 'lost') {
      expect(harness.mutations()).toEqual([]);
      await page.locator('#rTxt').fill('No longer needed');
      await page.locator('#rOk').click();
    }
    await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe(state);
    const expected = { action: 'move_deal', id: 101, st: 'support2', state };
    if (state === 'lost') expected.reason = 'No longer needed';
    expect(harness.mutations()).toHaveLength(1);
    expect(harness.mutations()[0]).toMatchObject(expected);
    expect(harness.data.deals.find(row => row.id === 101)).toMatchObject({ st: 'support2', state });
    expectOnlySelectedChanged(harness, before, 101);
    await page.locator('#toastU').click();
    await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe('open');
    expect(harness.data).toEqual(before);
    harness.healthy();
  });
}

test('read-only CRM shows cases without draggable cards or writable case controls', async ({ page }) => {
  const harness = await fixture(page, { canWrite: false });
  expect(await caseIds(page)).toEqual([101, 103, 104]);
  await expect(page.locator('#v-pipe [draggable="true"]')).toHaveCount(0);
  await expect(card(page, 101)).toHaveAttribute('draggable', 'false');
  await card(page, 101).click();
  await expect(page.locator('#dT')).toHaveValue('Sales installation');
  await expect(page.locator('#dT')).toBeDisabled();
  await expect(page.locator('#dS')).toBeDisabled();
  await expect(page.locator('#dYes, #dWon, #dLost, #dDel')).toHaveCount(0);
  await page.locator('#dNo').click();
  await drag(page, 101, '[data-col="sales2"]');
  expect(harness.mutations()).toEqual([]);
  harness.healthy();
});

test('customers without cases remain reachable from the board despite an earlier status-group filter', async ({ page }) => {
  const harness = await fixture(page);
  await page.locator('#tabs [data-tab="cust"]').click();
  await page.locator('#grpSel').selectOption('2');
  await expect(page.locator('#v-cust')).not.toContainText('Customer without cases');
  await page.locator('#tabs [data-tab="pipe"]').click();
  await page.locator('[data-board-customers]').click();
  await expect(page.locator('#v-cust')).toBeVisible();
  await expect(page.locator('#v-cust')).toContainText('Customer without cases');
  expect(harness.mutations()).toEqual([]);
  harness.healthy();
});

test('editing a historical case preserves its stage when that stage is outside every board', async ({ page }) => {
  const historical = dataset().deals;
  historical[0].st = 'retired-stage';
  const harness = await fixture(page, { deals: historical }), before = clone(harness.data);
  await page.locator('#tabs [data-tab="cust"]').click();
  await page.locator('#v-cust [data-open="10"]').first().click();
  await page.locator('#drawer [data-dtab="deals"]').click();
  await page.locator('#drawer [data-editdeal="101"]').click();
  await expect(page.locator('#dS')).toHaveValue('retired-stage');
  await page.locator('#dT').fill('Renamed historical case');
  await page.locator('#dYes').click();
  await expect(page.locator('#scrim')).not.toHaveClass(/open/);
  expect(harness.mutations()).toHaveLength(1);
  expect(harness.mutations()[0]).toMatchObject({ action: 'save_deal', id: 101, st: 'retired-stage' });
  expect(harness.data.deals.find(row => row.id === 101)).toMatchObject({ st: 'retired-stage', t: 'Renamed historical case' });
  expectOnlySelectedChanged(harness, before, 101);
  harness.healthy();
});

test('Enter on Sager opens the single case matching its title', async ({ page }) => {
  const harness = await fixture(page);
  await page.locator('#q').fill('training');
  expect(await caseIds(page)).toEqual([104]);
  await page.locator('#q').press('Enter');
  await expect(page.locator('#dT')).toHaveValue('Sales training');
  expect(harness.requests.filter(row => row.action === 'search')).toEqual([]);
  expect(harness.mutations()).toEqual([]);
  harness.healthy();
});

for (const filter of ['Mine', 'board', 'no follow-up', 'multiple matches']) {
  test(`Enter on Sager respects ${filter} and never falls back to customer search`, async ({ page }) => {
    const data = dataset();
    if (filter === 'no follow-up') {
      data.hist = [{ id: 901, cid: 10, by: 2, to: 0, date: '2026-12-18', due: '2026-12-19', done: false, type: 'note', note: 'Scheduled call', with: [] }];
      data.deals.push({ ...data.deals[0], id: 107, cid: 30, t: 'Unrelated case' });
    }
    const harness = await fixture(page, data);
    let query = 'Sales';
    if (filter === 'Mine') {
      await page.locator('[data-scope="mine"]').click();
      query = 'Sales upgrade';
    } else if (filter === 'board') {
      await page.locator('[data-bgrp="2"]').click();
      query = 'Sales installation';
    } else if (filter === 'no follow-up') {
      await page.locator('[data-nofu]').click();
      query = 'Shared customer';
    }
    await page.locator('#q').fill(query);
    expect(await caseIds(page)).toEqual(filter === 'multiple matches' ? [101, 103, 104] : []);
    await page.locator('#q').press('Enter');
    await expect(page.locator('#scrim')).not.toHaveClass(/open/);
    await expect(page.locator('#drawer')).not.toHaveClass(/open/);
    expect(harness.requests.filter(row => ['search', 'customer'].includes(row.action))).toEqual([]);
    expect(harness.mutations()).toEqual([]);
    harness.healthy();
  });
}

test('Enter on Kunder still opens a matching customer and searches remotely when none match', async ({ page }) => {
  const harness = await fixture(page);
  await page.locator('#tabs [data-tab="cust"]').click();
  await page.locator('#q').fill('Shared customer');
  await page.locator('#q').press('Enter');
  await expect(page.locator('#drawer')).toHaveClass(/open/);
  await expect(page.locator('#drawer')).toContainText('Shared customer');
  await page.keyboard.press('Escape');
  await page.locator('#q').fill('Missing company');
  await page.locator('#q').press('Enter');
  await expect(page.locator('#dq')).toHaveValue('Missing company');
  await expect.poll(() => harness.requests.filter(row => row.action === 'search').length).toBe(1);
  expect(harness.mutations()).toEqual([]);
  harness.healthy();
});

for (const entry of ['board', 'editor']) {
  test(`winning a shared-stage case from the Support ${entry} suggests Support's customer status`, async ({ page }) => {
    const data = dataset();
    data.statuses.push({ id: 'shared', n: 'Shared stage' }, { id: 'supportWon', n: 'Support resolved' });
    data.groups.forEach(group => group.s.push('shared'));
    data.groups[1].won = 'supportWon';
    data.deals.find(row => row.id === 102).st = 'shared';
    const harness = await fixture(page, data), before = clone(harness.data);
    await page.locator('[data-bgrp="2"]').click();
    if (entry === 'board') await drag(page, 102, '[data-end="won"]');
    else {
      await card(page, 102).click();
      await page.locator('#dWon').click();
    }
    await expect(page.locator('#toastX')).toContainText('Support resolved');
    expect(harness.data.customers).toEqual(before.customers);
    expect(harness.mutations().filter(row => row.action === 'set_status')).toEqual([]);
    await page.locator('#toastX').click();
    await expect.poll(() => harness.data.customers[0].st).toBe('supportWon');
    expect(harness.mutations().filter(row => row.action === 'set_status')).toEqual([
      { action: 'set_status', cid: 10, status: 'supportWon', how: 'vundet sag' }
    ]);
    expect(harness.data.deals.filter(row => row.id !== 102)).toEqual(before.deals.filter(row => row.id !== 102));
    harness.healthy();
  });
}

function deferred() {
  let resolve;
  const promise = new Promise(done => { resolve = done; });
  return { promise, resolve };
}

for (const outcome of ['won', 'invoiced won', 'lost']) {
  test(`a delayed save prevents duplicate ${outcome} actions and competing editor buttons`, async ({ page }) => {
    const entered = deferred(), release = deferred(), data = dataset();
    data.canOrderRead = true;
    data.deals[0].doc = { id: 90, nr: '90001', st: 3, sum: 100 };
    let held = false;
    const harness = await fixture(page, data, { beforeRequest: async payload => {
      if (payload.action === 'save_deal' && !held) {
        held = true;
        entered.resolve();
        await release.promise;
      }
    } });
    await card(page, 101).click();
    await page.locator('#dT').fill('Edited before closing');
    const first = outcome === 'lost' ? '#dLost' : outcome === 'invoiced won' ? '#dWonDoc' : '#dWon';
    try {
      await page.locator(first).click();
      if (outcome === 'lost') {
        expect(harness.mutations()).toEqual([]);
        await page.locator('#rOk').click();
      }
      await entered.promise;
      const buttons = outcome === 'lost' ? ['#rOk', '#rSkip', '#rCancel'] : ['#dYes', '#dWon', '#dLost', '#dWonDoc'];
      for (const selector of buttons) await expect(page.locator(selector)).toBeDisabled();
      await page.evaluate(selectors => selectors.forEach(selector => document.querySelector(selector).click()), buttons);
      if (outcome !== 'lost') {
        await page.keyboard.press('Escape');
        await expect(page.locator('#scrim')).toHaveClass(/open/);
      }
    } finally {
      release.resolve();
    }
    await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe(outcome === 'lost' ? 'lost' : 'won');
    await expect(page.locator('#scrim')).not.toHaveClass(/open/);
    expect(harness.mutations().filter(row => row.action === 'save_deal')).toHaveLength(1);
    expect(harness.mutations().filter(row => row.action === 'move_deal')).toHaveLength(1);
    expect(harness.mutations().every(row => row.id === 101)).toBe(true);
    harness.healthy();
  });
}

test('invalid outcome fields do not write and can be corrected before retrying', async ({ page }) => {
  const harness = await fixture(page);
  await card(page, 101).click();
  await page.locator('#dT').fill('');
  await page.locator('#dWon').click();
  await expect(page.locator('#dT')).toBeFocused();
  await expect(page.locator('#dWon')).toBeEnabled();
  expect(harness.mutations()).toEqual([]);
  await page.locator('#dT').fill('Sales installation');
  await page.locator('#dV').fill('invalid amount');
  await page.locator('#dWon').click();
  await expect(page.locator('#dV')).toBeFocused();
  await expect(page.locator('#dWon')).toBeEnabled();
  expect(harness.mutations()).toEqual([]);
  await page.locator('#dV').fill('100');
  await page.locator('#dWon').click();
  await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe('won');
  expect(harness.mutations()).toHaveLength(1);
  expect(harness.mutations()[0]).toMatchObject({ action: 'move_deal', id: 101, state: 'won' });
  harness.healthy();
});

for (const failedAction of ['save_deal', 'move_deal']) {
  test(`an outcome failure in ${failedAction} leaves the editor retryable`, async ({ page }) => {
    let failed = false;
    const harness = await fixture(page, {}, { beforeRequest: payload => {
      if (payload.action === failedAction && !failed) {
        failed = true;
        return { ok: false, error: 'fields' };
      }
    } });
    await card(page, 101).click();
    await page.locator('#dT').fill('Retry outcome');
    await page.locator('#dWon').click();
    await expect(page.locator('#toastT')).toContainText('Kunne ikke gemme');
    await expect(page.locator('#dWon')).toBeEnabled();
    await expect(page.locator('#dT')).toHaveValue('Retry outcome');
    await expect(page.locator('#scrim')).toHaveClass(/open/);
    expect(harness.data.deals.find(row => row.id === 101).state).toBe('open');
    await page.locator('#dWon').click();
    await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe('won');
    await expect(page.locator('#scrim')).not.toHaveClass(/open/);
    expect(harness.mutations().filter(row => row.action === failedAction)).toHaveLength(2);
    harness.healthy();
  });
}

test('cancelling the Lost prompt keeps edited fields and sends no mutation', async ({ page }) => {
  const harness = await fixture(page), before = clone(harness.data);
  await card(page, 101).click();
  await page.locator('#dT').fill('Unsaved case edits');
  await page.locator('#dS').selectOption('support2');
  for (const cancel of ['button', 'Escape']) {
    await page.locator('#dLost').click();
    await expect(page.locator('#rTxt')).toBeVisible();
    expect(harness.mutations()).toEqual([]);
    if (cancel === 'button') await page.locator('#rCancel').click();
    else await page.keyboard.press('Escape');
    await expect(page.locator('#dT')).toHaveValue('Unsaved case edits');
    await expect(page.locator('#dS')).toHaveValue('support2');
    expect(harness.mutations()).toEqual([]);
    expect(harness.data).toEqual(before);
  }
  harness.healthy();
});

test('a failed Lost confirmation preserves the reason and permits retry', async ({ page }) => {
  let failed = false;
  const harness = await fixture(page, {}, { beforeRequest: payload => {
    if (payload.action === 'move_deal' && !failed) {
      failed = true;
      return { ok: false, error: 'fields' };
    }
  } });
  await card(page, 101).click();
  await page.locator('#dS').selectOption('support2');
  await page.locator('#dLost').click();
  await page.locator('#rTxt').fill('Reason retained after failure');
  await page.locator('#rOk').click();
  await expect(page.locator('#toastT')).toContainText('Kunne ikke gemme');
  await expect(page.locator('#rOk')).toBeEnabled();
  await expect(page.locator('#rTxt')).toHaveValue('Reason retained after failure');
  expect(harness.data.deals.find(row => row.id === 101)).toMatchObject({ st: 'sales1', state: 'open' });
  await page.locator('#rOk').click();
  await expect.poll(() => harness.data.deals.find(row => row.id === 101).state).toBe('lost');
  await expect(page.locator('#scrim')).not.toHaveClass(/open/);
  expect(harness.mutations()).toEqual(Array(2).fill({ action: 'move_deal', id: 101, st: 'support2', state: 'lost', reason: 'Reason retained after failure' }));
  harness.healthy();
});

test('a concurrent outcome already applied by the server does not offer a misleading undo', async ({ page }) => {
  const harness = await fixture(page, {}, { beforeRequest: payload => {
    if (payload.action === 'move_deal' && payload.state === 'won') {
      harness.data.deals.find(row => row.id === 101).state = 'won';
    }
  } });
  await drag(page, 101, '[data-col="sales2"]');
  await expect(page.locator('#toastU')).toBeVisible();
  await drag(page, 101, '[data-end="won"]');
  await expect(card(page, 101)).toHaveCount(0);
  await expect(page.locator('#toastU')).toBeHidden();
  expect(harness.mutations().filter(row => row.action === 'restore_deal')).toEqual([]);
  harness.healthy();
});

test('deleting from the case editor requires confirmation and undo restores only that case', async ({ page }) => {
  const data = dataset();
  data.deals[0].rev = randomUUID();
  data.deals[0].doc = { id: 90, nr: '90001', st: 1, sum: 100 };
  const harness = await fixture(page, data), before = clone(harness.data);
  await card(page, 101).click();
  await page.locator('#dDel').click();
  await expect(page.locator('#dlg')).toContainText('Sales installation');
  expect(harness.mutations()).toEqual([]);
  await page.locator('#cNo').click();
  await expect(page.locator('#dT')).toHaveValue('Sales installation');
  expect(harness.mutations()).toEqual([]);
  await page.locator('#dDel').click();
  await page.locator('#cYes').click();
  await expect(card(page, 101)).toHaveCount(0);
  expect(harness.mutations()).toEqual([{ action: 'delete_deal', id: 101, expected: before.deals[0].rev }]);
  expectOnlySelectedChanged(harness, before, 101);
  await page.locator('#toastU').click();
  await expect(card(page, 101)).toBeVisible();
  expect(harness.mutations()[1]).toMatchObject({ action: 'restore_deal', id: 101, before: { stage: 'sales1', state: 'open' } });
  expect(harness.data).toEqual(before);
  harness.healthy();
});

test('a case already deleted by another user does not offer undo for that other deletion', async ({ page }) => {
  const data = dataset();
  data.deals[0].rev = randomUUID();
  const harness = await fixture(page, data, { beforeRequest: payload => {
    if (payload.action === 'delete_deal') {
      Object.assign(harness.data.deals.find(row => row.id === 101), { state: 'deleted', closed: harness.data.today });
    }
  } });
  const before = clone(harness.data);
  await card(page, 101).click();
  await page.locator('#dDel').click();
  await page.locator('#cYes').click();
  await expect(card(page, 101)).toHaveCount(0);
  await expect(page.locator('#toastT')).toContainText('slettet');
  await expect(page.locator('#toastU')).toBeHidden();
  expect(harness.mutations()).toEqual([{ action: 'delete_deal', id: 101, expected: before.deals[0].rev }]);
  expectOnlySelectedChanged(harness, before, 101);
  harness.healthy();
});

for (const destination of ['delete confirmation', 'Lost prompt', 'closed editor', 'another case']) {
  test(`delayed case-title focus is safe after switching to ${destination}`, async ({ page }) => {
    await page.clock.install({ time: new Date('2026-12-18T12:00:00Z') });
    await page.clock.pauseAt(new Date('2026-12-18T12:00:01Z'));
    const harness = await fixture(page);
    // Dispatch without actionability waits so all transitions precede the 30 ms focus timer.
    await card(page, 101).dispatchEvent('click');
    let active;
    if (destination === 'delete confirmation') {
      await page.locator('#dDel').dispatchEvent('click');
      active = page.locator('#cNo');
    } else if (destination === 'Lost prompt') {
      await page.locator('#dLost').dispatchEvent('click');
      active = page.locator('#rTxt');
    } else if (destination === 'closed editor') {
      await page.locator('#dNo').dispatchEvent('click');
      active = page.locator('#q');
    } else {
      await page.clock.runFor(15);
      await page.locator('#dNo').dispatchEvent('click');
      await card(page, 104).dispatchEvent('click');
      active = page.locator('#dV');
    }
    await active.focus();
    await page.clock.runFor(destination === 'another case' ? 16 : 31);
    await expect(active).toBeFocused();
    harness.healthy();
    if (destination === 'another case') {
      await page.clock.runFor(15);
      await expect(page.locator('#dT')).toHaveValue('Sales training');
      await expect(page.locator('#dT')).toBeFocused();
    }
    expect(harness.mutations()).toEqual([]);
    harness.healthy();
  });
}
