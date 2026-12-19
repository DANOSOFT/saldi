// 20261218 CDX/ASR CRM contact creation works for leads and customers without debtor access, including cached customers outside the dataset.
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';

// Exercise the full production script and real event handlers. Every request is intercepted;
// these tests do not connect to an application, a tenant or a database.
const source = readFileSync(new URL('../javascript/crm.js', import.meta.url), 'utf8');
const origin = 'http://crm-contacts.test';
const clone = value => JSON.parse(JSON.stringify(value));

function html(data) {
  return `<!doctype html><meta charset="utf-8"><style>
    [hidden],#scrim:not(.open),#drawer:not(.open),#panel:not(.open),#menu:not(.open),#toast:not(.show),#dscrim:not(.open){display:none}
    body,button,input,select{font:16px sans-serif} #scrim{position:fixed;inset:0;background:white;z-index:10;padding:20px;overflow:auto}
    #dlg label{display:block;margin:10px} #toast{position:fixed;bottom:0;background:white;z-index:20}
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

async function fixture(page, options = {}, control = {}) {
  const customer = { id: 10, n: 'CRM contact customer', nr: options.lead ? '' : '1001', lead: !!options.lead, st: '', own: 2, by: 'Aarhus', ppl: [], docs: [], closed: false, since: '2026-01-01' };
  const outside = { ...clone(customer), id: 20, n: 'Customer outside initial dataset', lead: true, nr: '', ppl: [{ id: 401, n: 'Existing person', tlf: '', mail: '' }] };
  const customers = new Map([[10, customer], [20, outside]]);
  const data = {
    today: '2026-12-18', lang: 1, me: 2, api: origin + '/crmApi.php', csrf: randomUUID(),
    statuses: [], groups: [], emps: [{ id: 2, n: 'Alice Demo', i: 'AD' }], hist: [], deals: [], customers: [customer],
    txt: {}, jobs: false, quick: false, canWrite: options.canWrite !== false, canOrder: false, canOrderRead: false,
    canDebtorRead: false, canDebtorWrite: !!options.canDebtorWrite, canConvertLead: false,
    canRevenueRead: false, canBalanceRead: false, truncated: !!options.outside, max: 1
  };
  const requests = [], errors = [], external = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', async route => {
    const request = route.request();
    if (request.url().startsWith(origin + '/crm.php') && request.isNavigationRequest()) {
      await route.fulfill({ contentType: 'text/html; charset=utf-8', body: html(data) });
      return;
    }
    if (request.url() !== data.api || request.method() !== 'POST') {
      external.push(request.url());
      await route.abort();
      return;
    }
    const payload = request.postDataJSON();
    requests.push(payload);
    if (control.beforeRequest) {
      const response = await control.beforeRequest(payload, customers);
      if (response) {
        await route.fulfill({ json: response });
        return;
      }
    }
    let result = {}, includeData = false;
    switch (payload.action) {
      case 'place': break;
      case 'search': result = Array.from(customers.values()); break;
      case 'busy': result = { conflicts: [], free: '' }; break;
      case 'customer': result = { customer: customers.get(payload.id), hist: data.hist.filter(row => row.cid === payload.id), deals: [] }; break;
      case 'add_contact': {
        const contact = { id: 500, n: payload.n, tlf: payload.tlf, mail: payload.mail };
        const target = customers.get(payload.cid);
        target.ppl.push(contact);
        result = { id: contact.id, customer: clone(target) };
        includeData = true;
        break;
      }
      case 'add_entry':
        data.hist.push({ id: 900, cid: payload.cid, to: payload.to, by: 2, date: data.today, due: payload.due, done: false, type: payload.type, note: payload.note, with: [] });
        result = { id: 900, closed: [] };
        includeData = true;
        break;
      default:
        errors.push('Unexpected CRM action: ' + payload.action);
        await route.fulfill({ json: { ok: false, error: 'unexpected_action' } });
        return;
    }
    await route.fulfill({ json: { ok: true, result, ...(includeData ? { data: clone(data) } : {}) } });
  });
  const cid = options.outside ? 20 : 10;
  await page.goto(origin + `/crm.php?tab=cust&drawer=${cid}&dtab=ppl`);
  await page.addScriptTag({ content: source });
  await expect(page.locator('#drawer')).toHaveClass(/open/);
  await expect.poll(() => requests.filter(row => row.action === 'customer').length).toBe(1);
  return {
    data, customers, requests, cid,
    mutations: () => requests.filter(row => !['place', 'search', 'customer', 'busy'].includes(row.action)),
    healthy: () => { expect(errors).toEqual([]); expect(external).toEqual([]); }
  };
}

const field = (page, name) => page.locator(`#contactForm [name="${name}"]`);
async function openContact(page, cid, fromHeader = false) {
  const buttons = page.locator(`#drawer [data-addcontact="${cid}"]`);
  await expect(buttons).toHaveCount(2);
  await (fromHeader ? buttons.first() : buttons.last()).click();
  await expect(page.locator('#contactForm')).toBeVisible();
}
async function fillContact(page, name = 'Anne <Support>') {
  await field(page, 'n').fill(name);
  await field(page, 'tlf').fill('+45 1234 5678');
  await field(page, 'mail').fill('anne@example.test');
}
function deferred() {
  let resolve;
  const promise = new Promise(done => { resolve = done; });
  return { promise, resolve };
}

for (const lead of [true, false]) {
  test(`CRM write adds the first contact to a ${lead ? 'lead' : 'debtor'} without debtor rights`, async ({ page }) => {
    const harness = await fixture(page, { lead }), before = clone(harness.customers.get(10));
    await expect(page.locator('#drawer')).toContainText('Ingen kontaktpersoner');
    await expect(page.locator('#drawer a[href*="debitorkort.php"]')).toHaveCount(0);
    await openContact(page, 10, lead);
    await fillContact(page);
    await page.locator('#contactSave').click();
    await expect(page.locator('#scrim')).not.toHaveClass(/open/);
    await expect(page.locator('#drawer [data-dtab="ppl"]')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('#drawer .crm-p')).toContainText('Anne <Support>');
    await expect(page.locator('#drawer a[href="mailto:anne@example.test"]')).toBeVisible();
    expect(harness.mutations()).toEqual([{ action: 'add_contact', cid: 10, n: 'Anne <Support>', tlf: '+45 1234 5678', mail: 'anne@example.test' }]);
    const saved = clone(harness.customers.get(10));
    saved.ppl = [];
    expect(saved).toEqual(before);
    if (lead) await expect(page.locator('#drawer')).toContainText('Lead · ikke oprettet som debitor');

    await page.locator('#drawer [data-call="500"]').click();
    await expect(page.locator('#cto')).toHaveValue('500');
    await page.locator('#cNote').fill('Spoke to the new contact');
    await page.locator('#csave').click();
    await expect.poll(() => harness.data.hist.length).toBe(1);
    expect(harness.mutations()[1]).toMatchObject({ action: 'add_entry', cid: 10, to: 500, note: 'Spoke to the new contact' });
    await page.locator('#drawer [data-addmeet]').click();
    await expect(page.locator('#mK option[value="500"]')).toHaveText('Anne <Support>');
    await page.locator('#mK').selectOption('500');
    await expect(page.locator('#mK')).toHaveValue('500');
    await expect(page.locator('#mN')).toBeFocused();
    await page.locator('#mNo').click();
    harness.healthy();
  });
}

test('the returned full customer updates cached contacts outside the dataset before another fetch completes', async ({ page }) => {
  const release = deferred();
  const harness = await fixture(page, { outside: true }, { beforeRequest: async (payload, customers) => {
    if (payload.action === 'customer' && customers.get(20).ppl.length > 1) await release.promise;
  } });
  try {
    await expect(page.locator('#drawer')).toContainText('Existing person');
    await openContact(page, 20);
    await fillContact(page, 'New outside contact');
    await page.locator('#contactSave').click();
    await expect(page.locator('#drawer .crm-p')).toHaveCount(2);
    await expect(page.locator('#drawer')).toContainText('New outside contact');
    expect(harness.data.customers.map(row => row.id)).toEqual([10]);
    expect(harness.customers.get(20)).toMatchObject({ id: 20, lead: true, nr: '' });
    await page.locator('#drawer [data-call="500"]').click();
    await expect(page.locator('#cto')).toHaveValue('500');
    await expect(page.locator('#cto option[value="401"]')).toHaveText('Existing person');
    expect(harness.mutations()).toHaveLength(1);
    harness.healthy();
  } finally {
    release.resolve();
  }
});

test('missing names and malformed email are rejected without sending a contact write', async ({ page }) => {
  const harness = await fixture(page);
  await openContact(page, 10);
  await expect(field(page, 'n')).toHaveAttribute('required', '');
  await expect(field(page, 'mail')).toHaveAttribute('type', 'email');
  await page.locator('#contactSave').click();
  expect(harness.mutations()).toEqual([]);
  await field(page, 'n').fill('   ');
  await page.locator('#contactSave').click();
  expect(harness.mutations()).toEqual([]);
  await field(page, 'n').fill('Valid name');
  await field(page, 'mail').fill('not-an-email');
  await page.locator('#contactSave').click();
  expect(await field(page, 'mail').evaluate(input => input.validity.valid)).toBe(false);
  expect(harness.mutations()).toEqual([]);
  await expect(page.locator('#contactForm')).toBeVisible();
  harness.healthy();
});

test('a contact can be created with only the required name', async ({ page }) => {
  const harness = await fixture(page);
  await openContact(page, 10);
  await field(page, 'n').fill('Name-only contact');
  await page.locator('#contactSave').click();
  await expect(page.locator('#scrim')).not.toHaveClass(/open/);
  await expect(page.locator('#drawer .crm-p')).toContainText('Name-only contact');
  expect(harness.mutations()).toEqual([{ action: 'add_contact', cid: 10, n: 'Name-only contact', tlf: '', mail: '' }]);
  harness.healthy();
});

test('a failed save retains all contact fields and permits a successful retry', async ({ page }) => {
  let failed = false;
  const harness = await fixture(page, {}, { beforeRequest: payload => {
    if (payload.action === 'add_contact' && !failed) {
      failed = true;
      return { ok: false, error: 'fields' };
    }
  } });
  await openContact(page, 10);
  await fillContact(page, 'Retry contact');
  await page.locator('#contactSave').click();
  await expect(page.locator('#contactError')).toBeVisible();
  await expect(page.locator('#contactError')).not.toHaveText('');
  await expect(page.locator('#contactSave')).toBeEnabled();
  await expect(field(page, 'n')).toHaveValue('Retry contact');
  await expect(field(page, 'tlf')).toHaveValue('+45 1234 5678');
  await expect(field(page, 'mail')).toHaveValue('anne@example.test');
  expect(harness.customers.get(10).ppl).toEqual([]);
  await page.locator('#contactSave').click();
  await expect(page.locator('#drawer')).toContainText('Retry contact');
  await expect(page.locator('#scrim')).not.toHaveClass(/open/);
  expect(harness.mutations()).toHaveLength(2);
  expect(harness.customers.get(10).ppl).toHaveLength(1);
  harness.healthy();
});

test('an in-flight contact save blocks duplicate submission and closing the form', async ({ page }) => {
  const entered = deferred(), release = deferred();
  const harness = await fixture(page, {}, { beforeRequest: async payload => {
    if (payload.action === 'add_contact') {
      entered.resolve();
      await release.promise;
    }
  } });
  await openContact(page, 10);
  await fillContact(page);
  try {
    await page.locator('#contactSave').click();
    await entered.promise;
    await expect(page.locator('#contactSave')).toBeDisabled();
    await expect(page.locator('#contactCancel')).toBeDisabled();
    await page.locator('#contactForm').dispatchEvent('submit');
    await page.evaluate(() => document.getElementById('contactSave').click());
    await page.keyboard.press('Escape');
    await page.locator('#scrim').dispatchEvent('click');
    await expect(page.locator('#contactForm')).toBeVisible();
  } finally {
    release.resolve();
  }
  await expect(page.locator('#scrim')).not.toHaveClass(/open/);
  expect(harness.mutations()).toHaveLength(1);
  expect(harness.customers.get(10).ppl).toHaveLength(1);
  harness.healthy();
});

for (const cancel of ['button', 'Escape']) {
  test(`cancelling contact creation with ${cancel} makes no write`, async ({ page }) => {
    const harness = await fixture(page), before = clone(harness.customers.get(10));
    await openContact(page, 10);
    await fillContact(page);
    page.once('dialog', dialog => dialog.dismiss());
    if (cancel === 'button') await page.locator('#contactCancel').click();
    else await page.keyboard.press('Escape');
    await expect(page.locator('#contactForm')).toBeVisible();
    await expect(field(page, 'n')).toHaveValue('Anne <Support>');
    expect(harness.mutations()).toEqual([]);
    page.once('dialog', dialog => dialog.accept());
    if (cancel === 'button') await page.locator('#contactCancel').click();
    else await page.keyboard.press('Escape');
    await expect(page.locator('#scrim')).not.toHaveClass(/open/);
    expect(harness.mutations()).toEqual([]);
    expect(harness.customers.get(10)).toEqual(before);
    harness.healthy();
  });
}

test('read-only CRM hides creation and rejects a stale add-contact control even with debtor write', async ({ page }) => {
  const harness = await fixture(page, { canWrite: false, canDebtorWrite: true });
  await expect(page.locator('#drawer [data-addcontact]')).toHaveCount(0);
  // Simulate a stale control from an earlier writable view; the production handler must recheck access.
  await page.evaluate(() => {
    const button = document.createElement('button');
    button.dataset.addcontact = '10';
    document.getElementById('drawer').append(button);
    button.click();
    button.remove();
  });
  await expect(page.locator('#contactForm')).toHaveCount(0);
  expect(harness.mutations()).toEqual([]);
  harness.healthy();
});
