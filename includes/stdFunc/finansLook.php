<?php
// ---- includes/stdFunc/finansLook.php --- ver 5.1.1 --- 2026-12-09 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261203 CL/ASR Created: a finance page opts in to the module's shared look (css/finans.css) with one call, finans_look().
// 20261205 CL/ASR finans_look_embed(): a page that stands in another layout (the chart of accounts under Indstillinger) borrows the grid block and its own page rules.
// 20261205 CL/ASR The page stays hidden until css/finans.css has loaded, so it is no longer drawn first in the old look and then again in the new.
//                 The owner saw the old design flash and the page freeze after it (Firefox paints a page before a stylesheet in its body has loaded).
//                 Should the stylesheet not load, the page shows after 2 s all the same.
// 20261206 CL/ASR finans_head_line(): a report's first heading line carries its bar's Tilbage and actions in the shell (owner, 6 Dec 2026).
//                 It is a class on the element that holds both, so no control moves and print and the page on its own stay as they were.
// 20261209 CL/ASR A head-row button printed as a link around a <button> (Tilbage, Ny, CSV, a tab) is one Tab stop, not two.
//                 The inner button leaves the Tab order when the page has been read, and the link keeps its href, access key and Enter.
if (!function_exists('finans_look')) {
	/**
	 * Opts a finance page in to the shared finance look (css/finans.css, finans-design/BASE_API.md).
	 *
	 * Prints a script that puts fn-page, fn-<page> and $extra on <html>, plus fn-in-shell when the shell frames the page,
	 * and links the fonts, the tokens, css/finans.css and, with $pageCss, css/finans/<page>.css. Call it once, after
	 * includes/online.php has printed <head> and before the page prints its old navy bar, so nothing flashes.
	 * A second script makes a head-row button that is a link around a <button> one Tab stop (BASE_API.md 3.3).
	 * The stylesheets carry their file time as ?v=, so a changed file is fetched again without a version to bump.
	 * The old top-menu design ($menu 'T') has its own chrome and is left as it is.
	 *
	 * @param string $page    the page's name for its html class fn-<page> (letters, digits, - and _)
	 * @param string $extra   more html classes, e.g. 'fn-fill' when the page's module fills the frame and scrolls inside
	 * @param bool   $pageCss link css/finans/<page>.css as well (the page's own rules, so pages never edit css/finans.css together)
	 */
	function finans_look(string $page, string $extra = '', bool $pageCss = false): void
	{
		global $menu;
		static $done = false;
		if ($done || (isset($menu) && $menu === 'T')) {
			return;
		}
		$done = true;
		$page = preg_replace('/[^a-z0-9_-]/', '', strtolower($page));
		$classes = trim('fn-page fn-' . $page . ' ' . preg_replace('/[^a-z0-9_ -]/', '', strtolower($extra)));
		print "<script>(function (d) { d.className = (d.className ? d.className + ' ' : '') + '$classes'; "
			. "try { if (window.self !== window.top) { d.classList.add('fn-in-shell'); } } catch (e) { d.classList.add('fn-in-shell'); } "
			. "})(document.documentElement);</script>\n";
		// The old bars print a head-row button as a link around a <button> (Tilbage, Ny, CSV, a tab): two Tab stops for one control.
		// When the page has been read, the inner button leaves the Tab order and the link, which holds the href and the access key,
		// is the one stop; a click still reaches it. One query for the head rows' few buttons, nothing per line of a report.
		// A button with a handler of its own (onclick) keeps its stop, and so does one in a link without an href.
		print "<script>document.addEventListener('DOMContentLoaded', function () { "
			. "var b = document.querySelectorAll('.fn-bar a[href] > button:not([onclick])'), i; "
			. "for (i = 0; i < b.length; i++) { b[i].tabIndex = -1; } });</script>\n";
		// Hidden until css/finans.css shows it (its last rule): the stylesheets stand in <body>, and a browser that paints before
		// they arrive (Firefox) drew the whole page in the old look first and then again in the new one. The grey ground shows
		// meanwhile; should the stylesheet not load, the animation shows the page after 2 s.
		print "<style>html.fn-page { background: #eeeef0; } html.fn-page > body { opacity: 0; animation: fn-reveal 0s 2s forwards; } "
			. "@keyframes fn-reveal { to { opacity: 1; } }</style>\n";
		$css = __DIR__ . '/../../css/';
		$sheets = array('saldi-fonts.css' => 2, 'saldi-theme.css' => 10, 'finans.css' => 0);
		if ($pageCss && is_file($css . 'finans/' . $page . '.css')) {
			$sheets['finans/' . $page . '.css'] = 0;
		}
		foreach ($sheets as $file => $v) {
			if (!$v) {
				$v = @filemtime($css . $file) ?: 1;
			}
			print "<link rel='stylesheet' type='text/css' href='../css/$file?v=$v'>\n";
		}
	}
}

if (!function_exists('finans_head_line')) {
	/**
	 * The class that puts a report's bar buttons on the report's own first heading line in the shell (css/finans.css, .fn-hl;
	 * BASE_API.md 3.2a). The owner decided on 6 Dec 2026 that a report whose head row holds only buttons gets no head row:
	 * Tilbage/Luk stands left of the report's title and csv, Udskriv, ... at the right end of the same line, after the period,
	 * and the heading starts 16 px under the top bar (DESIGN_RULES 1.10).
	 *
	 * Put it on one element that holds both the marked bar (.fn-bar with .fn-bar-back / .fn-bar-act) and the heading line
	 * (.fn-rtitle and .fn-rmeta), with nothing else before the heading: the report's own table around both (#tableA in
	 * kontokort.php), or a <div> opened before the bar and closed after the heading's tables are closed (regnskab.php).
	 * In the shell its tables, rows and cells have no box, so the cells line up as one flex row; the markup does not change,
	 * so every control keeps its element, form, access key and Tab order, print is as before (the bar prints where it did)
	 * and the page opened on its own keeps its navy bar. Nothing runs in the browser, so nothing can flash or jump.
	 * Not for a bar with tabs (.fn-bar-tab): that head row stays (DESIGN_RULES 1.10).
	 *
	 * @return string the class name, fn-hl
	 */
	function finans_head_line(): string
	{
		return 'fn-hl';
	}
}

if (!function_exists('finans_look_embed')) {
	/**
	 * Lets a page that stands in another layout borrow parts of the finance look: the grid block of css/finans.css (.fn-dt,
	 * section 12) and the page's own css/finans/<page>.css. kontoplan.php and kontokort.php opened from Indstillinger use it
	 * inside the settings layout, which keeps its frame, menu, fields and buttons: every other rule of css/finans.css needs
	 * html.fn-page, which this does not set.
	 *
	 * Prints a script that puts fn-embed and fn-<page> on <html> and links css/finans.css and, when it exists,
	 * css/finans/<page>.css, each with its file time as ?v=. Not the fonts and the tokens: the layout links its own fonts,
	 * and the rules carry their light values as fallbacks. Call it once, before the content it styles.
	 *
	 * @param string $page the page's name, as for finans_look() (BASE_API.md 2.1)
	 */
	function finans_look_embed(string $page): void
	{
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		$page = preg_replace('/[^a-z0-9_-]/', '', strtolower($page));
		print "<script>document.documentElement.classList.add('fn-embed', 'fn-$page');</script>\n";
		$css = __DIR__ . '/../../css/';
		foreach (array('finans.css', 'finans/' . $page . '.css') as $file) {
			if (is_file($css . $file)) {
				$v = @filemtime($css . $file) ?: 1;
				print "<link rel='stylesheet' type='text/css' href='../css/$file?v=$v'>\n";
			}
		}
	}
}
