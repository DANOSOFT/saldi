// --- tests/debitor/payments/flatpayPayment.test.mjs --- ver 5.1.1 --- 2026.12.14 ---
// Copyright (c) 2026 Danosoft ApS. Licensed under the GNU General Public License, version 2 or later.
//
// debitor/payments/flatpayPayment.js against a fake Flatpay (through flatpay_proxy.php) and a fake clock.
// Run on the host: node --test tests/debitor/payments/flatpayPayment.test.mjs
//
// 20261214 CL/MMR SST-1142 Created, so a failed status read in the middle of a payment cannot end a payment the terminal completes.
//                 It also covers 409 terminal.busy, the timeout and the page's own outcome texts.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const source = readFileSync(fileURLToPath(new URL('../../../debitor/payments/flatpayPayment.js', import.meta.url)), 'utf8');

/** A fresh copy of the script, as the page loads it. */
function load() {
	const context = vm.createContext({});
	vm.runInContext(source, context);
	return context.runFlatpayPayment;
}

/** A fetch-like answer. */
function answer(status, body) {
	const text = body === undefined ? '' : (typeof body === 'string' ? body : JSON.stringify(body));
	return { ok: status >= 200 && status < 300, status, text: async () => text };
}

/**
 * Run a payment against scripted answers per action. Each script entry is an answer, a function returning one,
 * or 'throw' for a lost connection. The last entry repeats.
 */
async function run(scripts, options = {}) {
	const runFlatpayPayment = load();
	const calls = [];
	const notes = [];
	let clock = 0;
	const used = { start: 0, response: 0, cancel: 0 };
	const api = async (action, params) => {
		calls.push(action);
		const list = scripts[action] || [answer(500)];
		const entry = list[Math.min(used[action]++, list.length - 1)];
		if (entry === 'throw') {
			throw new Error('Failed to fetch');
		}
		return typeof entry === 'function' ? entry(params) : entry;
	};
	const outcome = await runFlatpayPayment({
		api,
		sleep: async (ms) => { clock += ms; },
		now: () => clock,
		onWaiting: (note) => notes.push(note),
	}, Object.assign({ startParams: { transactionType: 'SALE', amount: '31900' }, timeoutMs: 120000, pollMs: 1000 }, options));
	return { outcome, calls, notes, seconds: clock / 1000 };
}

const started = answer(200, { transactionReference: 'x' });
const pending = answer(200, { status: 'STARTED' });
const completed = answer(200, { status: 'COMPLETED', cardScheme: 'VISA' });

test('a normal payment: started, pending, completed', async () => {
	const { outcome, calls } = await run({ start: [started], response: [pending, pending, completed] });
	assert.equal(outcome.result, 'COMPLETED');
	assert.equal(outcome.transaction.cardScheme, 'VISA');
	assert.deepEqual(calls, ['start', 'response', 'response', 'response']);
});

test('iHelp case: an empty error answer in the middle does not end a payment the terminal completes', async () => {
	const { outcome, calls } = await run({
		start: [started],
		response: [pending, answer(502, ''), answer(500), 'throw', answer(200, 'not json'), pending, completed],
	});
	assert.equal(outcome.result, 'COMPLETED');
	assert.equal(calls.filter((c) => c === 'cancel').length, 0);
});

test('failed reads show a waiting note with the HTTP status after three in a row, and clear it again', async () => {
	const { outcome, notes } = await run({
		start: [started],
		response: [answer(429, ''), answer(429, ''), answer(429, ''), pending, completed],
	});
	assert.equal(outcome.result, 'COMPLETED');
	assert.equal(notes.length, 2);
	assert.match(notes[0], /HTTP 429/);
	assert.equal(notes[1], null);
});

test('409 terminal.busy at the start: BUSY, and no status reads for a payment that never started', async () => {
	const busy = answer(409, { status: 409, developerCode: 'terminal.busy' });
	const { outcome, calls } = await run({ start: [busy] });
	assert.equal(outcome.result, 'BUSY');
	assert.match(outcome.message, /HTTP 409/);
	assert.deepEqual(calls, ['start']);
});

test('a refused start (401) fails at once', async () => {
	const { outcome, calls } = await run({ start: [answer(401, { developerCode: 'access.denied' })] });
	assert.equal(outcome.result, 'START_FAILED');
	assert.match(outcome.message, /HTTP 401/);
	assert.deepEqual(calls, ['start']);
});

test('an unclear start (502) that the terminal did start goes on to the receipt', async () => {
	const { outcome } = await run({ start: [answer(502, { error: 'Flatpay did not answer' })], response: [pending, completed] });
	assert.equal(outcome.result, 'COMPLETED');
});

test('an unclear start that Flatpay never knew is followed to the deadline and ends UNKNOWN, never as a refusal', async () => {
	const notFound = answer(404, { message: 'not found' });
	const { outcome, calls, seconds } = await run({ start: ['throw'], response: [notFound], cancel: [notFound] });
	assert.equal(outcome.result, 'UNKNOWN');
	assert.equal(seconds, 120);
	assert.equal(calls.filter((c) => c === 'cancel').length, 1);
});

test('an unclear start followed by "not found" reads still ends COMPLETED when the terminal starts it late', async () => {
	const notFound = answer(404, { message: 'not found' });
	const { outcome } = await run({ start: [answer(502, '')], response: [...Array(19).fill(notFound), pending, completed] });
	assert.equal(outcome.result, 'COMPLETED');
});

test('the terminal declines: FAILED with the transaction, so the page saves and prints it', async () => {
	const declined = answer(200, { status: 'DECLINED', errorText: 'Afvist' });
	const { outcome } = await run({ start: [started], response: [pending, declined] });
	assert.equal(outcome.result, 'FAILED');
	assert.equal(outcome.transaction.errorText, 'Afvist');
});

test('timeout: cancel, and a cancel answer that says COMPLETED still gives the receipt', async () => {
	const { outcome, calls, seconds } = await run({ start: [started], response: [answer(503, '')], cancel: [completed] });
	assert.equal(outcome.result, 'COMPLETED');
	assert.equal(seconds, 120);
	assert.equal(calls.filter((c) => c === 'cancel').length, 1);
});

test('timeout: a final status read after the cancel finds a completed payment', async () => {
	const { outcome } = await run({
		start: [started],
		response: [...Array(120).fill(pending), completed],
		cancel: [answer(408, '')],
	});
	assert.equal(outcome.result, 'COMPLETED');
});

test('timeout: cancelled on the terminal gives TIMEOUT with the transaction', async () => {
	const cancelled = answer(200, { status: 'CANCELLED' });
	const { outcome } = await run({ start: [started], response: [...Array(120).fill(pending), cancelled], cancel: [cancelled] });
	assert.equal(outcome.result, 'TIMEOUT');
	assert.equal(outcome.transaction.status, 'CANCELLED');
});

test('timeout with no answer at all is UNKNOWN and asks the till to check the terminal', async () => {
	const { outcome } = await run({ start: [started], response: ['throw'], cancel: ['throw'] });
	assert.equal(outcome.result, 'UNKNOWN');
	assert.equal(outcome.transaction, null);
	assert.match(outcome.message, /Tjek terminalen/);
});

test('timeout: a cancel answer that says CANCELLED is a confirmed TIMEOUT without another read', async () => {
	const cancelled = answer(200, { status: 'CANCELLED' });
	const { outcome, calls } = await run({ start: [started], response: [pending], cancel: [cancelled] });
	assert.equal(outcome.result, 'TIMEOUT');
	assert.equal(outcome.transaction.status, 'CANCELLED');
	assert.equal(calls[calls.length - 1], 'cancel');
});

test('timeout: cancel 408 and a final 503 is UNKNOWN, not a cancellation', async () => {
	const { outcome } = await run({ start: [started], response: [...Array(120).fill(pending), answer(503, '')], cancel: [answer(408, '')] });
	assert.equal(outcome.result, 'UNKNOWN');
});

test('timeout: a payment still pending after the cancel is UNKNOWN', async () => {
	const { outcome } = await run({ start: [started], response: [pending], cancel: [answer(408, '')] });
	assert.equal(outcome.result, 'UNKNOWN');
	assert.equal(outcome.transaction.status, 'STARTED');
});
