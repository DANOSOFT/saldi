// --- javascript/scrollCue.js --- ver 5.1.1 --- 2026-11-14 ---
// 20261114 CL/ASR A scroll cue for a list in a module, like the sidebar's (css/sidebar_style.css): a small round chevron
//                 on the edge where more lines are hidden, at the top (more above) and at the bottom (more below).
//                 A click scrolls most of a page. Nothing shows when every line fits.
//                 saldiScrollCue(rootSelector, {up: 'label', down: 'label'}): the cue follows the root itself when it
//                 scrolls, otherwise the first element inside it that does. A sticky table head or foot inside the
//                 scrolling element is kept clear: the cue sits on its inner edge.
//                 The buttons are position: fixed and outside the page's forms, so nothing in the layout moves.
// 20261114 CL/ASR The cue looks exactly like the sidebar's (28 px dark glass circle, white chevron, inside the edge).
//                 opts.contentEnd(scroller) may return the last element that counts as content (the cash journal's
//                 blank entry rows do not): the bottom cue then only shows while that element is below the view.
//                 A 4 px tolerance, so a zoomed browser's fractional scroll still reaches "the end".
//                 Without opts.contentEnd the last table row that is not the grid's filler row ends the content.
(function () {
	'use strict';
	// the sidebar's .sidebar-more (css/sidebar_style.css), one to one
	var STYLE = '.saldi-scroll-cue{position:fixed;z-index:60;display:grid;place-items:center;box-sizing:border-box;width:28px;height:28px;margin:0;padding:0;' +
		'border:1px solid rgba(255,255,255,.22);border-radius:50%;background:rgba(18,20,44,.6);color:rgba(255,255,255,.9);' +
		'-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px);cursor:pointer;opacity:0;visibility:hidden;' +
		'transition:opacity .2s ease,visibility .2s,background-color .14s}' +
		'.saldi-scroll-cue.on{opacity:1;visibility:visible}' +
		'.saldi-scroll-cue:hover{background:rgba(40,44,84,.75)}' +
		'.saldi-scroll-cue:focus-visible{outline:2px solid #4FA0EE;outline-offset:2px}' +
		'.saldi-scroll-cue svg{display:block;width:20px;height:20px;fill:currentColor}' +
		'@media (prefers-reduced-motion:reduce){.saldi-scroll-cue{transition:none}}' +
		'@media print{.saldi-scroll-cue{display:none}}';
	var UP = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6.293 13.293 1.414 1.414L12 10.414l4.293 4.293 1.414-1.414L12 7.586z"/></svg>';
	var DOWN = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16.293 9.293 12 13.586 7.707 9.293l-1.414 1.414L12 16.414l5.707-5.707z"/></svg>';

	function scrolls(el) {
		var oy = getComputedStyle(el).overflowY;
		return (oy === 'auto' || oy === 'scroll') && el.scrollHeight > el.clientHeight + 2;
	}
	function findScroller(root) {
		if (scrolls(root)) { return root; }
		var all = root.querySelectorAll('div, section, main, form, tbody');
		for (var i = 0; i < all.length; i++) { if (scrolls(all[i])) { return all[i]; } }
		return null;
	}
	function stickyHeight(scroller, tag) {
		var part = scroller.querySelector(tag);
		if (!part) { return 0; }
		var cell = part.querySelector('th, td');
		var sticky = getComputedStyle(part).position === 'sticky' || (cell && getComputedStyle(cell).position === 'sticky');
		return sticky ? part.getBoundingClientRect().height : 0;
	}

	// the last table row that is not the shared grid's filler row (includes/grid.php): empty space is not "more lines"
	function lastRealRow(scroller) {
		var rows = scroller.querySelectorAll('tbody > tr:not(.filler-row)');
		return rows.length ? rows[rows.length - 1] : null;
	}

	window.saldiScrollCue = function (rootSelector, labels, opts) {
		function start() {
			var root = document.querySelector(rootSelector);
			if (!root) { return; }
			if (!document.getElementById('saldi-scroll-cue-style')) {
				var st = document.createElement('style');
				st.id = 'saldi-scroll-cue-style';
				st.textContent = STYLE;
				document.head.appendChild(st);
			}
			labels = labels || {}; opts = opts || {};
			function button(html, label) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'saldi-scroll-cue';
				b.tabIndex = -1;   // a pointer aid: the keyboard scrolls the list itself
				b.innerHTML = html;
				if (label) { b.title = label; b.setAttribute('aria-label', label); }
				document.body.appendChild(b);
				return b;
			}
			var up = button(UP, labels.up), down = button(DOWN, labels.down);
			var scroller = null, queued = false;

			function place() {
				queued = false;
				if (!scroller || !scroller.isConnected || !scrolls(scroller)) {
					if (scroller) { scroller.removeEventListener('scroll', queue); }
					scroller = root.isConnected ? findScroller(root) : null;
					if (scroller) { scroller.addEventListener('scroll', queue, { passive: true }); }
				}
				if (!scroller) { up.classList.remove('on'); down.classList.remove('on'); return; }
				var r = scroller.getBoundingClientRect();
				var top = r.top + stickyHeight(scroller, 'thead'), bottom = r.bottom - stickyHeight(scroller, 'tfoot');
				var x = Math.round(r.left + scroller.clientWidth / 2 - 14);
				up.style.left = down.style.left = x + 'px';
				up.style.top = Math.round(top + 6) + 'px';          // inside the edge, as the sidebar's
				down.style.top = Math.round(bottom - 34) + 'px';
				var room = bottom - top > 90;
				var more = scroller.scrollTop + scroller.clientHeight < scroller.scrollHeight - 4;
				var end = more ? (opts.contentEnd ? opts.contentEnd(scroller) : lastRealRow(scroller)) : null;
				if (end) { more = end.getBoundingClientRect().bottom > bottom + 4; }
				up.classList.toggle('on', room && scroller.scrollTop > 4);
				down.classList.toggle('on', room && more);
			}
			function queue() { if (!queued) { queued = true; requestAnimationFrame(place); } }
			function page(dir) {
				if (!scroller) { return; }
				var step = Math.max(80, (scroller.clientHeight - stickyHeight(scroller, 'thead') - stickyHeight(scroller, 'tfoot')) * 0.8);
				scroller.scrollBy({ top: dir * step, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
			}
			up.addEventListener('click', function () { page(-1); });
			down.addEventListener('click', function () { page(1); });
			// a click on the cue must not take the focus from the field the user is typing in
			[up, down].forEach(function (b) { b.addEventListener('mousedown', function (e) { e.preventDefault(); }); });
			window.addEventListener('resize', queue);
			window.addEventListener('scroll', queue, { passive: true, capture: true });
			if (window.ResizeObserver) { new ResizeObserver(queue).observe(root); }
			if (window.MutationObserver) { new MutationObserver(queue).observe(root, { childList: true, subtree: true }); }
			place();
			setTimeout(place, 600);   // after scripts that restore the scroll position or move rows
		}
		if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
	};
})();
