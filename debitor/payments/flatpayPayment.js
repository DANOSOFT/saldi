// --- debitor/payments/flatpayPayment.js --- ver 5.1.1 --- 2026.12.14 ---
// Copyright (c) 2026 Danosoft ApS. Licensed under the GNU General Public License, version 2 or later.
//
// One Flatpay card payment from start to final answer, used by debitor/payments/flatpay.php.
// The page gives it the calls (through flatpay_proxy.php) and a clock; it gives back how the payment ended.
// Kept apart from the page so tests/debitor/payments/flatpayPayment.test.mjs can drive it with a fake Flatpay.
//
// 20261214 CL/MMR SST-1142 Created, so one failed status read no longer ends a payment the terminal completes.
//                 It keeps reading until the terminal answers or the time runs out, and reads the status once more after the timeout cancel.
//                 An outcome the terminal never confirmed is UNKNOWN, not a cancellation.
//                 Every call has a time limit, so a request that hangs in the browser cannot hold the payment past its deadline.
(function (root) {
	'use strict';

	/** Flatpay statuses that end a transaction without payment. */
	var FAILED_STATUSES = ['CANCELLED', 'DECLINED', 'FAILED_CREATING'];

	/** Start answers that mean the terminal certainly did not start this payment. */
	var START_REFUSED = [400, 401, 403, 404];

	/** Status reads in a row that may fail before the page says it is still waiting for an answer. */
	var QUIET_FAILURES = 3;

	/** "Not found" reads in a row after an unclear start before the start counts as failed. */
	var NOT_STARTED_READS = 5;

	/**
	 * Read one answer from the proxy without throwing.
	 *
	 * @param {Promise<Response>} request fetch() promise.
	 * @return {Promise<{ok: boolean, status: number, data: ?Object, text: string}>} status 0 = no connection.
	 */
	async function readAnswer(request) {
		try {
			var response = await request;
			var text = await response.text();
			var data = null;
			try {
				data = text ? JSON.parse(text) : null;
			} catch (parseError) {
				data = null;
			}
			return { ok: response.ok, status: response.status, data: data, text: text };
		} catch (error) {
			return { ok: false, status: 0, data: null, text: String(error && error.message ? error.message : error) };
		}
	}

	/**
	 * A short text for an answer that was not usable, with its HTTP status, for the screen.
	 *
	 * @param {{status: number, text: string}} answer
	 * @return {string}
	 */
	function describe(answer) {
		if (!answer.status) {
			return 'ingen forbindelse' + (answer.text ? ' (' + answer.text + ')' : '');
		}
		return 'HTTP ' + answer.status + (answer.text ? ': ' + answer.text : '');
	}

	/**
	 * The transaction in a status answer, or null when the answer does not carry one.
	 *
	 * @param {{ok: boolean, data: ?Object}} answer
	 * @return {?Object}
	 */
	function transactionOf(answer) {
		return answer.ok && answer.data && typeof answer.data.status === 'string' ? answer.data : null;
	}

	/**
	 * Run one payment: start it, read its status until it ends, cancel at the timeout.
	 *
	 * @param {Object} deps
	 * @param {function(string, Object): Promise<Response>} deps.api   Calls flatpay_proxy.php with an action.
	 * @param {function(number): Promise<void>}             deps.sleep Waits the given milliseconds.
	 * @param {function(): number}                           deps.now   Milliseconds clock.
	 * @param {function(?string): void}                      [deps.onWaiting] Gets a note while status reads fail, null when they work again.
	 * @param {function(number): Promise<void>}             [deps.after] Resolves after the given milliseconds; bounds each call (without it calls are not bounded).
	 * @param {Object} options
	 * @param {Object} options.startParams Sent with the start action.
	 * @param {number} [options.timeoutMs=120000]
	 * @param {number} [options.pollMs=1000]
	 * @param {number} [options.requestMs=15000] Time limit for the start, cancel and final status calls.
	 * @return {Promise<{result: string, transaction: ?Object, message: string}>}
	 *         result COMPLETED | FAILED (terminal ended it) | BUSY (terminal has another payment) | START_FAILED
	 *         | TIMEOUT (cancel confirmed by the terminal) | UNKNOWN (no confirmed outcome: check the terminal).
	 */
	async function runFlatpayPayment(deps, options) {
		var timeoutMs = options.timeoutMs || 120000;
		var pollMs = options.pollMs || 1000;
		var onWaiting = deps.onWaiting || function () {};
		var requestMs = options.requestMs || 15000;
		var after = deps.after || function () {
			return new Promise(function () {});
		};
		var deadline = deps.now() + timeoutMs;

		// One call, given up as "no connection" when it has not answered within ms; a late answer is ignored
		function call(action, params, ms) {
			var limit = after(ms).then(function () {
				return { ok: false, status: 0, data: null, text: 'intet svar inden for ' + Math.ceil(ms / 1000) + ' sekunder' };
			});
			return Promise.race([readAnswer(deps.api(action, params)), limit]);
		}

		var start = await call('start', options.startParams, requestMs);
		if (start.status === 409) {
			return { result: 'BUSY', transaction: null, message: describe(start) };
		}
		if (!start.ok && START_REFUSED.indexOf(start.status) !== -1) {
			return { result: 'START_FAILED', transaction: null, message: describe(start) };
		}
		// No answer or a server error: the terminal may have started anyway, so read the status before giving up
		var startUnclear = !start.ok;

		var failures = 0;
		var notFound = 0;
		while (deps.now() < deadline) {
			var answer = await call('response', {}, Math.max(1, Math.min(requestMs, deadline - deps.now())));
			var transaction = transactionOf(answer);
			if (transaction) {
				startUnclear = false;
				if (failures >= QUIET_FAILURES) {
					onWaiting(null);
				}
				failures = 0;
				if (transaction.status === 'COMPLETED') {
					return { result: 'COMPLETED', transaction: transaction, message: '' };
				}
				if (FAILED_STATUSES.indexOf(transaction.status) !== -1) {
					return { result: 'FAILED', transaction: transaction, message: '' };
				}
			} else {
				if (startUnclear) {
					notFound = answer.status === 404 ? notFound + 1 : 0;
					if (notFound >= NOT_STARTED_READS) {
						return { result: 'START_FAILED', transaction: null, message: describe(start) };
					}
				}
				failures++;
				if (failures >= QUIET_FAILURES) {
					onWaiting('Venter stadig p\u00e5 svar fra terminalen (' + describe(answer) + ')');
				}
			}
			await deps.sleep(pollMs);
		}

		// Time is up: cancel, then read the final status, since the card may have been paid at the last moment
		var cancel = await call('cancel', {}, requestMs);
		var cancelled = transactionOf(cancel);
		if (cancelled && cancelled.status === 'COMPLETED') {
			return { result: 'COMPLETED', transaction: cancelled, message: '' };
		}
		if (cancelled && FAILED_STATUSES.indexOf(cancelled.status) !== -1) {
			return { result: 'TIMEOUT', transaction: cancelled, message: '' };
		}
		var last = transactionOf(await call('response', {}, requestMs));
		if (last && last.status === 'COMPLETED') {
			return { result: 'COMPLETED', transaction: last, message: '' };
		}
		if (last && FAILED_STATUSES.indexOf(last.status) !== -1) {
			return { result: 'TIMEOUT', transaction: last, message: '' };
		}
		return { result: 'UNKNOWN', transaction: last, message: 'Tjek terminalen, f\u00f8r der pr\u00f8ves igen' };
	}

	root.runFlatpayPayment = runFlatpayPayment;
})(typeof window !== 'undefined' ? window : globalThis);
