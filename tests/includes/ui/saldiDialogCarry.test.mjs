// 20261206 CL/ASR Created: a message Saldi's box carries to the next page keeps the time it first left its page, so one nobody reads goes along a redirect but not to every later page.
//
// javascript/saldi-dialog.js shows an alert() that is still open when the page moves on again on the next page (sessionStorage
// 'saldi_dialog_carry'). It stamped the message anew on every pagehide, so one nobody pressed OK on followed the tab for ever:
// Provisionsrapport's "no rates" box stood over every finance page the screenshot run opened after it (6 Dec 2026).
// Each test runs the script as a page would, in its own context, with one sessionStorage for the tab and a clock it sets.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import vm from 'node:vm';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
const src = readFileSync(join(root, 'javascript', 'saldi-dialog.js'), 'utf8');
const CARRY = 'saldi_dialog_carry';

function makeTab() {
	const data = {};
	return {
		clock: { t: 1_000_000_000_000 },
		storage: {
			getItem: (k) => (k in data ? data[k] : null),
			setItem: (k, v) => { data[k] = String(v); },
			removeItem: (k) => { delete data[k]; },
		},
		read: () => (CARRY in data ? JSON.parse(data[CARRY]) : null),
	};
}

// One page of the tab: the script runs as it does in a page's head, after the page has loaded (it shows carried messages
// at once). Returns the messages its box showed and a way to leave the page (pagehide).
function openPage(tab) {
	const shown = [];
	const listeners = {};
	class El {
		constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.style = {}; this.found = {}; this.parentNode = null; }
		appendChild(c) {
			this.children.push(c); c.parentNode = this;
			if (c.id === 'sdlg-root') shown.push(c.found['.sdlg-msg'].textContent);
			return c;
		}
		removeChild(c) { this.children = this.children.filter((x) => x !== c); c.parentNode = null; return c; }
		set innerHTML(v) { this.html = v; this.found['.sdlg-msg'] = new El('p'); this.found['.sdlg-foot'] = new El('div'); }
		get innerHTML() { return this.html || ''; }
		querySelector(sel) { return this.found[sel] || null; }
		addEventListener() {}
		focus() {}
		contains() { return false; }
	}
	const document = {
		readyState: 'complete', body: new El('body'), head: new El('head'), documentElement: new El('html'), activeElement: null,
		createElement: (t) => new El(t), createTextNode: (t) => ({ nodeValue: t }), getElementById: () => null, addEventListener() {},
		contains: () => true,
	};
	const clock = tab.clock;
	const ctx = {
		document, sessionStorage: tab.storage, JSON, String, Array, Object, Promise,
		Date: class extends Date { static now() { return clock.t; } },
		setTimeout: () => 0, clearTimeout: () => {},
		alert() {}, confirm() { return true; }, prompt() { return null; }, close() {},
		addEventListener(type, fn) { (listeners[type] ||= []).push(fn); },
		removeEventListener() {},
	};
	ctx.window = ctx;
	vm.createContext(ctx);
	vm.runInContext(src, ctx);
	return {
		shown,
		alert: (m) => ctx.alert(m),
		leave: () => (listeners.pagehide || []).forEach((fn) => fn({ type: 'pagehide' })),
	};
}

test('an alert still open when the page moves on is shown on the next page', () => {
	const tab = makeTab();
	const a = openPage(tab);
	a.alert('Der er ikke angivet provisionssats for nogen ansatte.');
	tab.clock.t += 300;
	a.leave();
	tab.clock.t += 700;
	const b = openPage(tab);
	assert.deepEqual(b.shown, ['Der er ikke angivet provisionssats for nogen ansatte.']);
	assert.equal(tab.read(), null, 'the carried message is taken out of the tab\'s storage');
});

test('carried on unread, a message keeps the time it first left its page', () => {
	const tab = makeTab();
	const a = openPage(tab);
	a.alert('Besked');
	a.leave();
	const first = tab.clock.t;
	tab.clock.t += 5000;
	const b = openPage(tab);
	assert.deepEqual(b.shown, ['Besked']);
	tab.clock.t += 5000;
	b.leave();
	const c = tab.read();
	assert.deepEqual(c.msgs, ['Besked']);
	assert.deepEqual(c.since, [first], 'not stamped anew when it leaves the second page');
	assert.equal(c.at, tab.clock.t);
});

test('a redirect that redirects again still brings the message along within 20 s', () => {
	const tab = makeTab();
	const a = openPage(tab);
	a.alert('Besked');
	a.leave();
	tab.clock.t += 400;
	const b = openPage(tab);
	tab.clock.t += 400;
	b.leave();
	tab.clock.t += 400;
	assert.deepEqual(openPage(tab).shown, ['Besked']);
});

test('an unread message no longer follows the tab to every later page', () => {
	const tab = makeTab();
	const a = openPage(tab);
	a.alert('Besked');
	a.leave();
	let page = openPage(tab);
	assert.deepEqual(page.shown, ['Besked']);
	// the tab moves on every 8 s and nobody presses OK: the message goes along until 20 s after it first left its page
	const seen = [];
	for (let i = 0; i < 5; i++) {
		tab.clock.t += 8000;
		page.leave();
		page = openPage(tab);
		seen.push(page.shown.length);
	}
	assert.deepEqual(seen, [1, 1, 0, 0, 0]);
});

test('a carry written by the previous version (no since) is shown as before', () => {
	const tab = makeTab();
	tab.storage.setItem(CARRY, JSON.stringify({ at: tab.clock.t - 1000, msgs: ['Gammel'] }));
	assert.deepEqual(openPage(tab).shown, ['Gammel']);
	tab.storage.setItem(CARRY, JSON.stringify({ at: tab.clock.t - 21000, msgs: ['For gammel'] }));
	assert.deepEqual(openPage(tab).shown, []);
});

test('a new message on the second page has its own time', () => {
	const tab = makeTab();
	const a = openPage(tab);
	a.alert('Først');
	a.leave();
	const first = tab.clock.t;
	tab.clock.t += 15000;
	const b = openPage(tab);
	b.alert('Ny');
	tab.clock.t += 10000;
	b.leave();
	assert.deepEqual(tab.read().since, [first, tab.clock.t]);
	tab.clock.t += 500;
	assert.deepEqual(openPage(tab).shown, ['Ny'], 'the old one is dropped (25 s), the new one is shown');
});
