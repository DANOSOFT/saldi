/* Stillads pages – small helpers for the stilladssystem.dk look (loaded by includes/stilladsAppbar.php).
 * 20261211 CL/ASR First version:
 *  - the page's own buttons from the menu (Medarbejdermappe, planning sort/view) move into the breadcrumb row;
 *  - list rows built from fixed-width spans share the full width in the same proportions;
 *  - the left menu marks "Opret ..." items and the item for the current view;
 *  - case statuses get a data-st key so the stylesheet can draw a coloured dot;
 *  - on the case page each section title gets its count and buttons, and long lists show their first 6 rows;
 *  - the user menu closes on a click outside it or on Escape;
 *  - the Løn list keeps its column header and filters right above the rows, and a slip's state is a dot;
 *  - on the menu pages (Planlægning, Certificering, Medarbejdermappe) a whole row opens its choice;
 *  - on a phone (body.st-m) the wage slip's tables show one labelled card per line.
 * 20261212 CL/ASR On a computer screen the head of a page stays in view while the rows scroll (owner's wish).
 *                 The breadcrumb row and the left menu stick by the stylesheet.
 *                 A list's own head sticks under them: the search box or toolbar, then the pager, column header and filter row in one block.
 *                 The search box is one row (owner's wish): the search button and the advanced search link stand right after the fields.
 *                 "Slet sortering" and "Vælg antal viste linjer" move to the pager row, next to "Viser 1-50 af 500".
 *                 On a list without a pager they stand at the right end of the search row instead.
 * 20261213 CL/ASR Where a list's longest texts no longer fit in Inter, the column takes width from one with room to spare.
 *                 On Løn, Type and Medarb. take it from the five dates, so "Akkord med dyrtid" and four initials fit.
 *                 On Sager and Kopi til sag, Kunde and Status take it from Ansvarlig, so the long customer names and "Ordrebekræftelse" fit.
 *                 A hidden part of a cell (the status choice under "Ret status") no longer counts in its width, so Sager's columns line up with "Ret status" on.
 *                 A heading in the toolbar ("Vælg sag som tilbud skal kopieres til!") stays in view when the toolbar's controls move to the pager row.
 *                 The line count moves to the pager row only where the page shows it (more than 500 rows).
 *                 A case's status dot follows a status changed in the list under "Ret status".
 * 20261214 CL/ASR Kopi til sag and a customer's list of cases get the status dots too (they print the status in the row link).
 *                 On a customer card Status takes width from Opstillingsadresse, so "Ordrebekræftelse" fits with its dot.
 *                 On Løn the Sum filter takes a little width from the five dates, so its field is not squeezed to a sliver beside Søg.
 *                 The planning charts' date bar stays in view under the top bar and the crumb trail, where the page pinned it over them.
 */
(function () {
	'use strict';

	function px(el) {
		var w = el && el.style ? parseFloat(el.style.width) : NaN;
		return isNaN(w) ? 0 : w;
	}

	// The width a cell stands for: its own inline width, or the sum of its shown children's. A hidden child (Sager's
	// status choice under "Ret status") takes no room on the page, so it takes no share either.
	function cellWidth(el) {
		var w = px(el);
		if (w) return w;
		var sum = 0;
		for (var i = 0; i < el.children.length; i++) {
			if (el.children[i].style && el.children[i].style.display === 'none') continue;
			sum += cellWidth(el.children[i]);
		}
		return sum;
	}

	// Lay a row out as flex, each cell taking its old pixel width as a percentage of the row, so a header row and
	// its data rows (which nest their cells differently) line up exactly.
	function fluid(row) {
		var cells = row.children, total = 0, i, widths = [];
		for (i = 0; i < cells.length; i++) { widths[i] = cellWidth(cells[i]); total += widths[i]; }
		if (!total) return false;
		for (i = 0; i < cells.length; i++) {
			var c = cells[i];
			if (!widths[i]) continue;
			var nested = !px(c) && c.children.length;
			c.style.flex = '0 0 ' + (widths[i] / total * 100) + '%';
			c.style.width = 'auto';
			c.style.minWidth = '0';
			c.style.boxSizing = 'border-box';
			if (nested) fluid(c);
		}
		return true;
	}

	function slug(text) {
		return (text || '').toLowerCase().trim()
			.replace(/æ/g, 'ae').replace(/ø/g, 'oe').replace(/å/g, 'aa')
			.replace(/[^a-z0-9]+/g, '');
	}

	function lists() {
		var heads = document.querySelectorAll('.contentkundehead ul > li, .contentkundesearch ul > li');
		for (var i = 0; i < heads.length; i++) fluid(heads[i]);
		var rows = document.querySelectorAll('.contentkunde ul > li, .contentkundesager ul > li');
		for (var j = 0; j < rows.length; j++) {
			var li = rows[j];
			if (li.children.length > 1) {
				if (fluid(li)) li.classList.add('st-row');
			} else if (li.firstElementChild) {
				fluid(li.firstElementChild);
			}
		}
	}

	// Lists with a column filter row inside a form above the pager (Løn): put the column header and the filters
	// right above the rows, so "Slet sortering" and the pager no longer stand between them. The filters stay in
	// their form through the form attribute; the page's own scripts find them by id.
	function joinListHead() {
		var search = document.querySelector('.maincontent form .contentkundesearch');
		var pager = document.getElementById('paging_container');
		var head = document.querySelector('.maincontent > .contentkundehead');
		var list = pager ? pager.querySelector(':scope > .contentkunde') : null;
		var form = search ? search.closest('form') : null;
		if (!search || !head || !list || !form) return;
		if (!form.id) form.id = 'st-listform';
		var fields = search.querySelectorAll('input, select, textarea, button');
		for (var i = 0; i < fields.length; i++) fields[i].setAttribute('form', form.id);
		pager.insertBefore(head, list);
		pager.insertBefore(search, list);
	}

	// Give filter and data cells the header cell's proportion when they share its feltNN class, so the columns
	// line up even where the rows' own pixel widths differ from the header's. A right-aligned data column gets
	// a right-aligned header.
	function alignToHead() {
		var head = document.querySelector('.contentkundehead ul > li');
		if (!head) return;
		var basis = {}, align = {}, k;
		for (k = 0; k < head.children.length; k++) {
			var m = /\bfelt\d+\b/.exec(head.children[k].className);
			if (m && head.children[k].style.flex) basis[m[0]] = head.children[k];
		}
		var rows = document.querySelectorAll('.contentkundesearch ul > li, .contentkunde ul > li > a');
		for (var r = 0; r < rows.length; r++) {
			var cells = rows[r].children, ok = cells.length > 1;
			for (k = 0; k < cells.length && ok; k++) {
				var c = /\bfelt\d+\b/.exec(cells[k].className);
				ok = !!(c && basis[c[0]]);
			}
			if (!ok) continue;
			for (k = 0; k < cells.length; k++) {
				var key = /\bfelt\d+\b/.exec(cells[k].className)[0];
				cells[k].style.flex = basis[key].style.flex;
				if (cells[k].tagName === 'SPAN' && cells[k].style.textAlign === 'right') align[key] = true;
			}
		}
		for (k in align) basis[k].style.textAlign = 'right';
	}

	// The search box over a list is one row (owner 12/12). The advanced search link stands after the search button,
	// and "Slet sortering" and "Vælg antal viste linjer" move from their own row to the pager row. The line count
	// stays in its form through the form attribute, so its onchange (this.form.submit()) and Løn's Søg still send it.
	function listTools() {
		var pager = document.getElementById('paging_container');
		var main = pager ? pager.parentNode : null;
		if (!main || !main.classList || !main.classList.contains('maincontent')) return;
		var link = main.querySelector(':scope > .contentsoeg th.link a');
		var find = main.querySelector(':scope > .contentsoeg td input.button[type=submit]');
		if (link && find) {
			link.classList.add('st-searchlink');
			find.parentNode.appendChild(link);
		}
		var bar = main.querySelector(':scope > .contentsoeg > div[style*="height:25px"], :scope > .contentsoeg > form > div[style*="height:25px"], :scope > form > div[style*="height:25px"]');
		var info = pager.querySelector(':scope > .info_text');
		if (!bar || !info) return;
		var tools = document.createElement('div');
		tools.className = 'st-listtools';
		var reset = bar.querySelector('a[href*="unsetsort"]');
		if (reset) tools.appendChild(reset);
		var sel = bar.querySelector('select'), form = sel ? sel.form : null;
		// the page hides the line count when there are 500 rows or fewer; it stays hidden then
		for (var up = sel ? sel.parentNode : null; up && up !== bar; up = up.parentNode) {
			if (up.style && up.style.display === 'none') { sel = null; break; }
		}
		if (sel && form) {
			if (!form.id) form.id = 'st-linesform';
			sel.setAttribute('form', form.id);
			var label = document.createElement('label');
			var text = bar.querySelector('p');
			label.appendChild(document.createTextNode(text ? text.textContent.trim() : ''));
			label.appendChild(sel);
			tools.appendChild(label);
		}
		if (!tools.children.length) return;
		pager.insertBefore(tools, info.nextSibling);
		// a heading in the toolbar tells what the list is for (Kopi til sag, a note's Find sag), so it stays in view
		var holder = bar.parentNode;
		var note = bar.querySelector('h1, h2, h3, h4');
		if (note && note.textContent.trim()) holder.parentNode.insertBefore(note, holder);
		bar.style.display = 'none';
		if (holder.tagName === 'FORM' && !holder.querySelector('input:not([type=hidden]), select, textarea, button, a')) holder.style.display = 'none';
		// A list without a pager (Dagbog, or too few rows) would leave the tools alone on a row; then they stand at
		// the right end of the search row. Pajinate fills the pager in its ready handler, so look after that.
		var soeg = main.querySelector(':scope > .contentsoeg'), looked = false;
		if (!soeg) return;
		function settle() {
			if (info.textContent.trim() || pager.querySelector('.page_navigation a.page_link')) return;
			soeg.classList.add('st-tools-in');
			soeg.appendChild(tools);
			var nav = pager.querySelector('.page_navigation');
			if (nav) nav.style.display = 'none';
		}
		function soon() { if (!looked) { looked = true; setTimeout(settle, 0); } }
		if (document.readyState === 'complete') soon();
		document.addEventListener('DOMContentLoaded', soon);
		window.addEventListener('load', soon);
	}

	// Column shares measured in Inter at 1440 px (13/12): a column whose longest texts no longer fit takes width from
	// one with room to spare. The widths change before lists() turns them into shares, and only while the header still
	// has the widths they were measured on: [old, new] in the page's pixels.
	var SHARES = [
		// Løn: Type ("Akkord med dyrtid") and Medarb. (four initials) from the five dates
		{ list: 'funktion=loenliste', widths: { felt02: [69, 63], felt03: [69, 63], felt04: [69, 63], felt05: [69, 63], felt06: [69, 63], felt08: [80, 85], felt10: [70, 75], felt11: [57, 77] } },
	{ list: 'funktion=ret_kunde&nysort=udf_addr1', widths: { felt02: [315, 290], felt06: [75, 100] } },
		// Sager and Kopi til sag: Kunde (long customer names) and Status ("Ordrebekræftelse") from Ansvarlig
		{ list: 'nysort=udf_addr1', widths: { felt01: [65, 65], felt02: [205, 225], felt03: [315, 315], felt04: [145, 100], felt05: [75, 100] } }
	];

	function columnShares() {
		var head = document.querySelector('.contentkundehead ul > li');
		if (!head) return;
		for (var n = 0; n < SHARES.length; n++) {
			if (!head.querySelector(':scope > a[href*="' + SHARES[n].list + '"]')) continue;
			var widths = SHARES[n].widths, key, ok = true;
			for (key in widths) {
				var cell = head.querySelector(':scope > .' + key);
				if (!cell || px(cell) !== widths[key][0]) { ok = false; break; }
			}
			if (!ok) continue;
			// The header, the filter row and every data row: Sager's rows are not aligned to the header by alignToHead
			// (their status stands in a div of its own), so their own widths must change with it.
			var cells = document.querySelectorAll('.contentkundehead ul > li [class*="felt"], .contentkundesearch ul > li [class*="felt"], .contentkunde ul > li [class*="felt"], .contentkundesager ul > li [class*="felt"]');
			for (var i = 0; i < cells.length; i++) {
				var m = /\bfelt\d+\b/.exec(cells[i].className);
				if (m && widths[m[0]] && px(cells[i]) === widths[m[0]][0]) cells[i].style.width = widths[m[0]][1] + 'px';
			}
			return;
		}
	}

	// Løn list: the slip's state was the colour of the whole line (red = rejected, green = approved). Now a dot
	// before the number and the colour on the Godk./Afv. date only.
	function loenRows() {
		var spans = document.querySelectorAll('#things > li > a > span.felt01');
		for (var i = 0; i < spans.length; i++) {
			var colour = spans[i].style.color;
			if (!colour) continue; // only the Løn list colours its lines
			var state = colour === 'red' ? 'afvist' : colour === 'green' ? 'godkendt' : 'aaben';
			spans[i].parentNode.parentNode.setAttribute('data-loen', state);
		}
	}

	// Menu pages (Planlægning, Certificering, Medarbejdermappe): a row with one "Vælg" link opens on a click
	// anywhere in the row.
	function menuRows() {
		var rows = document.querySelectorAll('table.kontrolskema_liste .dataTableZebra tr');
		for (var i = 0; i < rows.length; i++) {
			var links = rows[i].querySelectorAll('a[href]');
			if (links.length !== 1) continue;
			rows[i].classList.add('st-link');
			rows[i].addEventListener('click', function (e) {
				if (e.target.closest('a, button, input, select, textarea')) return;
				this.querySelector('a[href]').click();
			});
		}
	}

	// The column labels of a table head with two rows (rowspan / colspan): "30%" over "Op" gives "30% Op".
	function headLabels(table) {
		var head = table.tHead, grid = [], labels = [], r, c, k;
		if (!head) return labels;
		for (r = 0; r < head.rows.length; r++) {
			grid[r] = grid[r] || [];
			for (c = 0, k = 0; c < head.rows[r].cells.length; c++) {
				var th = head.rows[r].cells[c];
				while (grid[r][k] !== undefined) k++;
				for (var rs = 0; rs < th.rowSpan; rs++) {
					grid[r + rs] = grid[r + rs] || [];
					for (var cs = 0; cs < th.colSpan; cs++) grid[r + rs][k + cs] = cellText(th);
				}
				k += th.colSpan;
			}
		}
		var parts = [];
		for (r = 0; r < grid.length; r++) {
			for (k = 0; k < grid[r].length; k++) {
				var t = grid[r][k] || '';
				parts[k] = parts[k] || [];
				if (t && parts[k].indexOf(t) < 0) parts[k].push(t);
			}
		}
		for (k = 0; k < parts.length; k++) labels[k] = parts[k].join(' ');
		return labels;
	}

	// Phone (body.st-m): the wage slip's tables (the employees, Andet, the akkord list) show one card per line,
	// each field under its column's label. A total row starts with its title.
	function cardTables() {
		if (!document.body.classList.contains('st-m')) return;
		// the slip's notes (e.g. "Dyrtidssedler uden dato") stand above the buttons, which stay at the bottom of the screen
		var bar = document.querySelector('form[name=loen] .content.printDisplayNone');
		var notes = bar ? bar.querySelectorAll('.contentA > p') : [];
		if (notes.length) {
			var box = document.createElement('div');
			box.className = 'content st-notes';
			for (var n = 0; n < notes.length; n++) box.appendChild(notes[n]);
			bar.parentNode.insertBefore(box, bar);
		}
		var tables = document.querySelectorAll('table.akkordTable, table.akkordTableListe');
		for (var t = 0; t < tables.length; t++) {
			var labels = headLabels(tables[t]);
			tables[t].classList.add('st-cards');
			// a column of words (a name, a description) takes the card's full width and comes first
			var textCols = {};
			for (var tb = 0; tb < tables[t].tBodies.length; tb++) {
				for (var tr = 0; tr < tables[t].tBodies[tb].rows.length; tr++) {
					var cells = tables[t].tBodies[tb].rows[tr].cells;
					if (cells.length < 3) continue;
					for (var tc = 0, at = 0; tc < cells.length; at += cells[tc].colSpan, tc++) {
						var words = cellText(cells[tc]);
						if (!cells[tc].querySelector('input, select, textarea') && /[A-Za-zÆØÅæøå]{3}/.test(words)) textCols[at] = true;
					}
				}
			}
			for (var b = 0; b < tables[t].tBodies.length; b++) {
				var body = tables[t].tBodies[b];
				var fields = !!body.querySelector('input[type=text], input[type=checkbox], select');
				for (var r = 0; r < body.rows.length; r++) {
					var row = body.rows[r], valued = [];
					if (!fields) row.classList.add('st-total');
					for (var c = 0, col = 0; c < row.cells.length; col += row.cells[c].colSpan, c++) {
						var cell = row.cells[c], text = cellText(cell);
						var field = cell.querySelector('input[type=text], input[type=checkbox], select, textarea');
						if (!field && !text) { cell.classList.add('st-blank'); continue; }
						if (row.cells.length === 1 || (!fields && c === 0)) { cell.classList.add('st-title'); continue; }
						var label = labels[col + cell.colSpan - 1];
						if (label) { cell.setAttribute('data-label', label); valued.push(cell); }
						var w = field ? px(field) : 0;
						if (fields && !field && textCols[col]) cell.classList.add('st-wide', 'st-name');
						else if (w > 120) cell.classList.add('st-wide');
						else if (w >= 50) cell.classList.add('st-half');
					}
					// a total with one amount ("Andet ialt: 0,00") needs no column label
					if (!fields && valued.length === 1) valued[0].removeAttribute('data-label');
				}
			}
		}
	}

	var STATUSES = ['beregning', 'tilbud', 'ordrebekraeftelse', 'montage', 'godkendt', 'afmeldt', 'drivgods', 'afsluttet'];
	function statuses() {
		var els = [].slice.call(document.querySelectorAll('.contentkundestatussager span, .st-status'));
		// lists that print the status in the row link (Kopi til sag, a customer's cases): the column whose head sorts by status
		var heads = document.querySelectorAll('.contentkundehead a[href*="nysort=status"]');
		for (var h = 0; h < heads.length; h++) {
			var f = (/\bfelt\d+\b/.exec(heads[h].className) || [])[0];
			var list = heads[h].closest('[id^="paging_container"]') || document;
			if (f) els = els.concat([].slice.call(list.querySelectorAll('#things > li > a > span.' + f)));
		}
		for (var i = 0; i < els.length; i++) {
			var key = slug(els[i].getAttribute('title') || els[i].textContent);
			els[i].setAttribute('data-st', STATUSES.indexOf(key) >= 0 ? key : 'tom');
		}
	}

	function cellText(el) { return (el.textContent || '').replace(/\u00a0/g, ' ').trim(); }

	// Case page: section titles get their buttons and a count, long lists show the first rows, status cells get a dot.
	function caseTables() {
		var bar = document.getElementById('st-appbar');
		var showAll = bar ? bar.getAttribute('data-show-all') : 'Vis alle %s linjer';
		var showFewer = bar ? bar.getAttribute('data-show-fewer') : 'Vis færre';
		var tables = document.querySelectorAll('table.tableSager');
		for (var t = 0; t < tables.length; t++) {
			var bodies = tables[t].tBodies, statusCol = -1;
			// the case head (customer, contact, status) gets more air between its rows
			var costs = tables[t].querySelector('tr.sagensomkostninger');
			if (costs && costs.parentNode.tagName === 'TBODY') costs.parentNode.classList.add('st-casehead');
			for (var b = 0; b < bodies.length; b++) {
				var body = bodies[b];
				// a title row: one cell spanning the table with <p><b>Title:</b></p>
				for (var r = 0; r < body.rows.length; r++) {
					var row = body.rows[r];
					if (row.cells.length === 1 && row.cells[0].colSpan >= 8 && row.cells[0].querySelector(':scope > p > b')) {
						row.classList.add('st-sec-title');
						row.setAttribute('data-sec', b);
					}
					if (row.classList.contains('tableSagerHead')) {
						statusCol = -1;
						for (var c = 0, col = 0; c < row.cells.length; col += row.cells[c].colSpan, c++) {
							if (/^status\.?$/i.test(cellText(row.cells[c]))) statusCol = col;
						}
					}
				}
				if (!body.classList.contains('tableSagerZebra')) continue;
				// status dots in the status column
				if (statusCol >= 0) {
					for (var z = 0; z < body.rows.length; z++) {
						for (var k = 0, at = 0; k < body.rows[z].cells.length; at += body.rows[z].cells[k].colSpan, k++) {
							if (at === statusCol) {
								var p = body.rows[z].cells[k].querySelector('p') || body.rows[z].cells[k];
								var key = slug(cellText(p));
								if (STATUSES.indexOf(key) >= 0) p.setAttribute('data-st', key);
							}
						}
					}
				}
				// the title row before this list: count + the buttons from the row after the list
				var title = null;
				for (var bb = b; bb >= 0 && !title; bb--) title = bodies[bb].querySelector('tr.st-sec-title');
				var actions = bodies[b + 1] ? bodies[b + 1].querySelectorAll('td.tableSagerBorder > a.button') : [];
				if (title && !title.querySelector('.st-sec-count')) {
					var n = document.createElement('span');
					n.className = 'st-sec-count';
					n.textContent = body.rows.length;
					title.cells[0].appendChild(n);
					if (actions.length) {
						var box = document.createElement('span');
						box.className = 'st-sec-actions';
						for (var a = 0; a < actions.length; a++) box.appendChild(actions[a]);
						title.cells[0].appendChild(box);
						var emptyRow = bodies[b + 1].querySelector('td.tableSagerBorder');
						if (emptyRow && !emptyRow.textContent.trim()) emptyRow.parentNode.style.display = 'none';
					}
				}
				// long lists: show 6 rows and a toggle
				if (body.rows.length > 8) {
					var total = body.rows.length;
					for (var h = 6; h < total; h++) body.rows[h].classList.add('st-hidden');
					var more = body.insertRow(-1);
					more.className = 'st-more';
					var cell = more.insertCell(0);
					cell.colSpan = 9;
					var btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'button';
					btn.textContent = showAll.replace('%s', total);
					btn.setAttribute('aria-expanded', 'false');
					btn.addEventListener('click', (function (tb, bt, count) {
						return function () {
							var open = bt.getAttribute('aria-expanded') !== 'true';
							for (var q = 6; q < tb.rows.length; q++) if (!tb.rows[q].classList.contains('st-more')) tb.rows[q].classList.toggle('st-hidden', !open);
							bt.setAttribute('aria-expanded', open ? 'true' : 'false');
							bt.textContent = open ? showFewer : showAll.replace('%s', count);
						};
					})(body, btn, total));
					cell.appendChild(btn);
				}
			}
			// "Status.:" in the case head
			var tds = tables[t].querySelectorAll('td');
			for (var d = 0; d < tds.length; d++) {
				if (/^status\.?:$/i.test(cellText(tds[d])) && tds[d].nextElementSibling) {
					var v = tds[d].nextElementSibling.querySelector('p') || tds[d].nextElementSibling;
					var k2 = slug(cellText(v));
					if (STATUSES.indexOf(k2) >= 0) v.setAttribute('data-st', k2);
				}
			}
		}
	}

	function leftmenu() {
		var here = location.pathname.split('/').pop() + location.search;
		var links = document.querySelectorAll('.leftmenu li a');
		for (var i = 0; i < links.length; i++) {
			var a = links[i], href = a.getAttribute('href') || '';
			if (/^(Opret|Ny|Nyt) /.test(a.textContent.trim())) a.classList.add('st-create');
			if (href && href === here) a.classList.add('st-on');
		}
	}

	function pageactions() {
		var src = document.querySelector('.st-pageactions');
		var crumbs = document.getElementById('breadcrumb');
		if (!src || !crumbs || !src.children.length) {
			if (src && !src.children.length) src.parentNode.removeChild(src);
			return;
		}
		var li = document.createElement('li');
		li.className = 'st-pa';
		while (src.firstChild) li.appendChild(src.firstChild);
		crumbs.insertBefore(li, crumbs.firstElementChild ? crumbs.firstElementChild.nextSibling : null);
		src.parentNode.removeChild(src);
	}

	// The head of a list stays in view while its rows scroll. The pieces above the rows sit at two levels: the search
	// box or toolbar in .maincontent, and the pager, column header and filter row in #paging_container. The latter go
	// into one block (pajinate finds its parts with find(), so they may sit deeper), and each piece gets its sticky top,
	// counted from the bottom of the breadcrumb row. A head that would take most of a short window does not stick.
	// It sticks only from 901 x 600 px (the stylesheet's rule too); below that, and in the phone layout, the tops are cleared.
	function freezeHead() {
		var root = document.documentElement;
		var bar = document.getElementById('st-appbar');
		var crumb = document.getElementById('breadcrumbbar');
		var menu = document.getElementById('leftmenuholder');
		var pager = document.getElementById('paging_container');
		var list = pager ? pager.querySelector(':scope > .contentkunde, :scope > .contentkundesager') : null;
		var main = pager ? pager.parentNode : null;
		var parts = [], head = null, el;
		if (list && main && main.classList && main.classList.contains('maincontent')) {
			for (el = main.firstElementChild; el && el !== pager; el = el.nextElementSibling) {
				if (!/^(INPUT|SCRIPT|STYLE|LINK)$/.test(el.tagName) && el.style.display !== 'none') parts.push(el);
			}
			if (list.previousElementSibling) {
				head = document.createElement('div');
				head.className = 'st-listhead';
				pager.insertBefore(head, pager.firstChild);
				while (head.nextSibling && head.nextSibling !== list) head.appendChild(head.nextSibling);
				parts.push(head);
			}
		}
		var wide = window.matchMedia ? window.matchMedia('(min-width:901px) and (min-height:600px)') : null;
		function place() {
			var on = !wide || wide.matches;
			var top = (bar ? bar.offsetHeight : 0) + (on && crumb ? crumb.offsetHeight : 0);
			var sum = 0, k;
			root.style.setProperty('--st-head-top', top + 'px');
			for (k = 0; k < parts.length; k++) sum += parts[k].offsetHeight;
			var stick = on && parts.length && top + sum < window.innerHeight * 0.55;
			for (k = 0; k < parts.length; k++) {
				parts[k].classList.toggle('st-sticky', !!stick);
				parts[k].classList.toggle('st-sticky-first', !!stick && k === 0);
				parts[k].style.top = stick ? top + 'px' : '';
				if (stick) top += parts[k].offsetHeight;
			}
			root.style.setProperty('--st-sticky-h', top + 'px');
			// a menu taller than the room under the head sticks with its bottom at the window's bottom instead
			if (menu) {
				var headTop = (bar ? bar.offsetHeight : 0) + (on && crumb ? crumb.offsetHeight : 0);
				var room = window.innerHeight - headTop - 12;
				menu.style.top = on && menu.offsetHeight > room ? (window.innerHeight - menu.offsetHeight - 12) + 'px' : '';
			}
		}
		// While the head is stuck its top corners are square, so no row shows through them.
		var first = parts.length ? parts[0] : null, stuck = false;
		function corners() {
			if (!first) return;
			var now = first.classList.contains('st-sticky') && first.getBoundingClientRect().top <= parseFloat(first.style.top) + 0.5;
			if (now !== stuck) { stuck = now; first.classList.toggle('st-stuck', now); }
		}
		place();
		corners();
		window.addEventListener('scroll', corners, { passive: true });
		window.addEventListener('resize', place);
		if (window.ResizeObserver) {
			var watch = new ResizeObserver(function () { place(); });
			for (var w = 0; w < parts.length; w++) watch.observe(parts[w]);
			if (crumb) watch.observe(crumb);
			if (menu) watch.observe(menu);
		}
	}

	// The planning charts (planlaeg_sager.php, planlaeg_opgaver.php) pin their date bar themselves: at the window's top, over
	// everything, and only once the window has passed the bar's first place. The chart is drawn when the page is ready
	// and its scroll script runs after this one, so the bar is looked up on the first scroll and set again just before
	// the window is drawn: stuck while the chart's top is under the top bar and the crumb trail, and placed just below them.
	function ganttHead() {
		var pins = [].some.call(document.scripts, function (sc) { return !sc.src && sc.text.indexOf('stuck3') > -1; });
		if (!pins || /(iPod|iPhone|iPad|Android)/.test(navigator.userAgent)) return;
		var root = document.documentElement, queued = false, hz = null, slide = null, pairs = [];
		function place() {
			queued = false;
			if (!hz) {
				hz = document.querySelector('.ganttview-hzheader');
				if (!hz) return;
				slide = hz.parentNode;
				pairs = [[hz, 'stuck'], [document.querySelector('.ganttview-grid'), 'stuck2'],
					[document.querySelector('.ganttview-vtheader-top'), 'stuck3'], [document.querySelector('.ganttview-vtheader'), 'stuck4']];
			}
			var top = parseFloat(getComputedStyle(root).getPropertyValue('--st-head-top')) || 0;
			var box = slide.getBoundingClientRect();
			var on = box.top < top && box.bottom - hz.offsetHeight > top;
			for (var k = 0; k < pairs.length; k++) if (pairs[k][0]) pairs[k][0].classList.toggle(pairs[k][1], on);
			hz.style.top = on ? (top - box.top - slide.clientTop + slide.scrollTop) + 'px' : '';
		}
		window.addEventListener('scroll', function () {
			if (!queued) { queued = true; requestAnimationFrame(place); }
		}, { passive: true });
	}

	function usermenu() {
		var d = document.querySelector('.st-user');
		if (!d) return;
		document.addEventListener('click', function (e) { if (d.open && !d.contains(e.target)) d.open = false; });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && d.open) { d.open = false; d.querySelector('summary').focus(); } });
	}

	function run() {
		pageactions();
		joinListHead();
		columnShares();
		lists();
		alignToHead();
		loenRows();
		statuses();
		// "Ret status" saves a case's status in the list by AJAX and rewrites its text; the dot follows
		if (window.jQuery) window.jQuery(document).ajaxSuccess(statuses);
		caseTables();
		leftmenu();
		menuRows();
		cardTables();
		usermenu();
		listTools();
		freezeHead();
		ganttHead();
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
