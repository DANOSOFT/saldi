// --- tests/debitor/payments/flatpayPage.test.mjs --- ver 5.1.1 --- 2026.12.14 ---
// Copyright (c) 2026 Danosoft ApS. Licensed under the GNU General Public License, version 2 or later.
//
// The script debitor/payments/flatpay.php prints, run with flatpayPayment.js on a fake page, a fake Flatpay
// (through flatpay_proxy.php), a fake save_receipt.php and a fake clock: what the till sees and where it goes.
// Run on the host: node --test tests/debitor/payments/flatpayPage.test.mjs
//
// 20261214 CL/MMR SST-1142 Created, so the cashier is never stuck after a paid card payment and an unconfirmed timeout is not called a cancellation.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');
const library = read('../../../debitor/payments/flatpayPayment.js');
const page = read('../../../debitor/payments/flatpay.php');

/** The inline script of the page, with the PHP variables filled in the way PHP's double-quoted string does. */
function pageScript(values) {
	const start = page.indexOf('print "\n<script src=');
	const end = page.lastIndexOf('";\n?>');
	assert.ok(start > 0 && end > start, 'the print block of flatpay.php was not found');
	const block = page.slice(start + 'print "'.length, end);
	const filled = block
		.replace(/\\\$/g, '\u0000')
		.replace(/\$([a-z_]+)/gi, (whole, name) => (name in values ? values[name] : whole))
		.replace(/\\"/g, '"')
		.replace(/\u0000/g, '$');
	const inline = /<script>([\s\S]*?)<\/script>/.exec(filled);
	assert.ok(inline, 'no inline script');
	return inline[1];
}

const values = {
	type: 'SALE', amount: '31900', ordre_id: '101', indbetaling: '', raw_amount: '319', csrf_token_js: '"token"',
	terminal_id: '1000000001', printfile: 'https://example.test/temp/db/receipt_1.txt', printserver: '127.0.0.1',
};

/** A fetch-like answer, or 'throw' for a lost connection. */
const answer = (status, body = '') => ({ status, body: typeof body === 'string' ? body : JSON.stringify(body) });
const pending = answer(200, { status: 'STARTED' });
const completed = answer(200, { status: 'COMPLETED', cardScheme: 'VISA' });

/**
 * Run the page until it has redirected or nothing is scheduled any more.
 * scripts: { start: [...], response: [...], cancel: [...], receipt: [...] }; the last entry repeats.
 */
async function runPage(scripts, printfile = values.printfile) {
	const elements = {};
	const element = (id) => (elements[id] ||= { id, style: {}, innerText: id === 'timestatus' ? '120' : '', textContent: '', disabled: id === 'continue' });
	const calls = [];
	const opened = [];
	let redirect = null;
	let clock = 0;
	const timers = [];
	const used = {};
	const next = (name) => {
		const list = scripts[name] || [answer(500)];
		used[name] = (used[name] || 0) + 1;
		return list[Math.min(used[name] - 1, list.length - 1)];
	};
	const fetch = async (url, options) => {
		const body = JSON.parse(options.body);
		const name = url === 'save_receipt.php' ? 'receipt' : body.action;
		calls.push(name);
		const entry = next(name);
		if (entry === 'throw') {
			throw new Error('Failed to fetch');
		}
		return { ok: entry.status >= 200 && entry.status < 300, status: entry.status, text: async () => entry.body, json: async () => JSON.parse(entry.body) };
	};
	// In a browser window is the global object, so flatpayPayment.js and the page meet on it
	const context = vm.createContext({
		console: { log() {}, error() {} },
		setTimeout: (fn, ms) => timers.push({ at: clock + ms, fn }),
		Date: { now: () => clock },
		Math, JSON, Object, Promise, Array, String, Error, fetch,
		document: { getElementById: element },
		open: (url) => opened.push(url),
		location: { replace: (url) => { redirect = url; } },
	});
	context.window = context;
	vm.runInContext(library, context);
	vm.runInContext(pageScript(Object.assign({}, values, { printfile })), context);

	const settle = () => new Promise((resolve) => setImmediate(resolve));
	for (let step = 0; step < 5000 && redirect === null; step++) {
		await settle();
		await settle();
		if (!timers.length) {
			break;
		}
		timers.sort((a, b) => a.at - b.at);
		const timer = timers.shift();
		clock = Math.max(clock, timer.at);
		timer.fn();
	}
	await settle();
	return {
		calls, opened, redirect,
		status: elements.status ? elements.status.innerText : '',
		backEnabled: elements.continue ? !elements.continue.disabled : false,
	};
}

test('iHelp case: an empty error answer mid-payment, the terminal completes, the order gets the payment and the receipt', async () => {
	const result = await runPage({ start: [answer(200, '{}')], response: [answer(502), answer(429), completed], receipt: [answer(200)] });
	assert.deepEqual(result.calls, ['start', 'response', 'response', 'response', 'receipt']);
	assert.equal(result.opened.length, 1);
	assert.equal(result.redirect, '../pos_ordre.php?id=101&godkendt=OK&indbetaling=&amount=319&cardscheme=VISA');
});

test('paid, but save_receipt.php cannot be reached: the order still gets the payment, nothing is printed, no second save', async () => {
	const result = await runPage({ start: [answer(200, '{}')], response: [completed], receipt: ['throw'] });
	assert.deepEqual(result.calls.filter((c) => c === 'receipt'), ['receipt']);
	assert.equal(result.opened.length, 0);
	assert.match(result.status, /Kortkvitteringen kunne ikke gemmes/);
	assert.match(result.redirect, /godkendt=OK/);
});

test('paid, but save_receipt.php answers 500: the order still gets the payment, nothing is printed', async () => {
	const result = await runPage({ start: [answer(200, '{}')], response: [completed], receipt: [answer(500)] });
	assert.equal(result.opened.length, 0);
	assert.match(result.status, /Kortkvitteringen kunne ikke gemmes/);
	assert.match(result.redirect, /godkendt=OK/);
});

test('declined and the receipt cannot be saved: the failure shows and Tilbage works', async () => {
	const result = await runPage({ start: [answer(200, '{}')], response: [answer(200, { status: 'DECLINED', errorText: 'Afvist' })], receipt: ['throw'] });
	assert.equal(result.redirect, null);
	assert.match(result.status, /DECLINED - Afvist/);
	assert.ok(result.backEnabled);
});

test('timeout with no confirmed outcome says so and asks to check the terminal, not «annulleret»', async () => {
	const result = await runPage({ start: [answer(200, '{}')], response: [answer(503)], cancel: [answer(408)] });
	assert.equal(result.redirect, null);
	assert.match(result.status, /Intet svar fra terminalen/);
	assert.match(result.status, /Tjek terminalen/);
	assert.doesNotMatch(result.status, /annulleret/);
	assert.ok(result.backEnabled);
});

test('timeout the terminal confirms as cancelled shows «Transaktion annulleret»', async () => {
	const cancelled = answer(200, { status: 'CANCELLED' });
	const result = await runPage({ start: [answer(200, '{}')], response: [pending], cancel: [cancelled] });
	assert.equal(result.redirect, null);
	assert.match(result.status, /Transaktion annulleret/);
	assert.ok(result.backEnabled);
});

test('409 terminal.busy shows the busy message with the HTTP status and Tilbage works', async () => {
	const result = await runPage({ start: [answer(409, { status: 409, developerCode: 'terminal.busy' })] });
	assert.deepEqual(result.calls, ['start']);
	assert.match(result.status, /tidligere betaling/);
	assert.match(result.status, /HTTP 409/);
	assert.ok(result.backEnabled);
});

test('without Saldi printing the card receipt nothing is opened', async () => {
	const result = await runPage({ start: [answer(200, '{}')], response: [completed], receipt: [answer(200)] }, '');
	assert.equal(result.opened.length, 0);
	assert.match(result.redirect, /godkendt=OK/);
});
