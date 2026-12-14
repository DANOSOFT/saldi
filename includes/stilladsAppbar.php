<?php
// ------ includes/stilladsAppbar.php-------ver 5.1.1 ------2026-12-12------20:00---------
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg.
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
//
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med DANOSOFT ApS eller anden rettighedshaver til programmet.
//
// Programmet er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// En dansk oversaettelse af licensen kan laeses her:
// http://www.fundanemt.com/gpl_da.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261211 CL/ASR The stillads pages' top bar in the stilladssystem.dk look: brand, the seven tabs and a user menu with Log ud.
//                 sagsmenu.php and top_sagsmenu.php print it instead of the grey tab bar and the "Du er logget ind som" row.
//                 A tab the user has no right to is left out instead of showing "------".
//                 Certificering opens the list of control forms directly.
//                 Pages outside sager/ (the offer screen) get the bar but keep their own field sizes (st-ext).
//                 A page with a device-width viewport (the Løn list and the wage slip) gets the phone layout (st-m).
// 20261212 CL/ASR New version of the stylesheet, so browsers fetch the note form and button fixes.
//                 New version again for the head that stays in view and the lower rows.
//                 New version again for the zebra rows and the new Saldi design rules.
//                 New version again for the panel margin that keeps Firefox's search box inside the panel.
//                 New version again for the search box in one row and the list controls in the pager row.
// 20261213 CL/ASR New version of the stylesheet for Inter on the data and Outfit on what orients.
//                 New version again for the fixes from the review before the pull request.
// 20261214 CL/ASR New version of the stylesheet and script for the fixes found on the demo regnskab.
//                 New version again for the planning charts' date bar under the top bar.
//                 New version again for darker lines, cards at the panel's width and the list filter.
//                 The filter's count and hint texts ride on the top bar like the case page's "Vis alle" texts.

/**
 * Tells which top-bar tab a stillads page belongs to, from the page's $menu_* flags.
 *
 * Each page sets one $menu_* variable to 'id="menuActive"' and the rest to NULL before it includes the menu.
 *
 * @param array<string, mixed> $flags The page's $menu_* values keyed by tab: sager, planlaeg, dagbog, kunder,
 *                                    loen, ansatte, medarbejdermappe, certificering.
 * @return string The active tab key ('sager', 'planlaeg', 'dagbog', 'kunder', 'loen', 'certificering') or '' for none.
 */
function stillads_active_tab(array $flags): string {
	foreach (['sager', 'planlaeg', 'dagbog', 'kunder'] as $tab) {
		if (!empty($flags[$tab])) return $tab;
	}
	if (!empty($flags['loen']) || !empty($flags['ansatte']) || !empty($flags['medarbejdermappe'])) return 'loen';
	if (!empty($flags['certificering'])) return 'certificering';
	return '';
}

/**
 * Prints the stillads top bar and loads the stillads stylesheet and script.
 *
 * The bar goes where the old #menubarholder and #header were printed. The rights checks are the ones the old tab bar used:
 * position 2 of the user group's sag rights opens Sager, Planlægning and Certificering, 3 Regnskab, 4 Kunder and 5 Dagbog;
 * Løn is always shown.
 *
 * @param string|null $sagRettigheder The user group's sag rights string (grupper.box2), from online.php.
 * @param int|string  $sprogId        The user's language id.
 * @param string|null $ansatNavn      The logged-in employee's name, from online.php.
 * @param string      $activeTab      The tab to mark as the current page, from stillads_active_tab().
 * @return void
 */
function stillads_appbar($sagRettigheder, $sprogId, $ansatNavn, string $activeTab): void {
	$rights = (string)$sagRettigheder;
	$may = function (int $position) use ($rights): bool {
		return substr($rights, $position, 1) === '1';
	};
	$tabs = [];
	if ($may(2)) $tabs[] = ['sager', '../sager/sager.php', findtekst('2774|Sager', $sprogId)];
	if ($may(2)) $tabs[] = ['planlaeg', '../sager/planlaeg.php', findtekst('2775|Planlægning', $sprogId)];
	if ($may(5)) $tabs[] = ['dagbog', '../sager/notat.php', findtekst('2776|Dagbog', $sprogId)];
	if ($may(4)) $tabs[] = ['kunder', '../sager/kunder.php', findtekst('991|Kunder', $sprogId)];
	$tabs[] = ['loen', '../sager/loen.php', findtekst('2784|Løn', $sprogId)];
	if ($may(2)) $tabs[] = ['certificering', '../sager/kontrolskemaer.php?funktion=kontrolskemaliste', findtekst('2777|Certificering', $sprogId)];
	if ($may(3)) $tabs[] = ['regnskab', '../index/menu.php', findtekst('2778|Regnskab', $sprogId)];

	$name = trim((string)$ansatNavn);
	$parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
	$initials = '';
	if ($parts) {
		$initials = mb_substr($parts[0], 0, 1);
		if (count($parts) > 1) $initials .= mb_substr(end($parts), 0, 1);
	}
	$initials = mb_strtoupper($initials);
	$home = $may(2) ? '../sager/sager.php' : '../sager/loen.php';

	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/stillads.css?v=20261214e\">\n";
	print "<header class=\"st-appbar\" id=\"st-appbar\" data-show-all=\"" . htmlspecialchars(findtekst('stillads.show_rows|Vis alle %s linjer', $sprogId)) . "\" data-show-fewer=\"" . htmlspecialchars(findtekst('stillads.show_fewer|Vis færre', $sprogId)) . "\" data-filter-count=\"" . htmlspecialchars(findtekst('stillads.filter_count|Viser %s af %s', $sprogId)) . "\" data-filter-more=\"" . htmlspecialchars(findtekst('stillads.filter_more|pil ned: forslag uden for listen', $sprogId)) . "\"><div class=\"st-appbar-in\">\n";
	print "<a class=\"st-brand\" href=\"$home\"><img src=\"../img/stilladssystem-logo-hvid.png\" alt=\"Stilladssystem\" width=\"138\" height=\"24\"></a>\n";
	print "<nav class=\"st-tabs\" aria-label=\"" . htmlspecialchars(findtekst('stillads.nav.main|Hovedmenu', $sprogId)) . "\">";
	foreach ($tabs as $tab) {
		$current = ($tab[0] === $activeTab) ? ' aria-current="page"' : '';
		print "<a class=\"st-tab st-tab-$tab[0]\" href=\"$tab[1]\"$current>" . htmlspecialchars($tab[2]) . "</a>";
	}
	print "</nav>\n";
	print "<details class=\"st-user\"><summary aria-label=\"" . htmlspecialchars(findtekst('stillads.user.menu|Brugermenu', $sprogId)) . "\">";
	print "<span class=\"st-avatar\" aria-hidden=\"true\">" . htmlspecialchars($initials) . "</span><span class=\"st-user-name\">" . htmlspecialchars($name) . "</span></summary>";
	print "<div class=\"st-user-menu\"><div class=\"st-user-who\">" . findtekst('2780|Du er logget ind som', $sprogId) . " <b>" . htmlspecialchars($name) . "</b></div>";
	print "<a class=\"st-logout\" href=\"../index/logud.php\">" . findtekst('93|Log ud', $sprogId) . "</a></div></details>\n";
	print "</div></header>\n";
	// The bar is printed inside #wrapper; move it to the top of <body> so it spans the window, and mark the page as a stillads page.
	// A page with a device-width viewport (the Løn list and the wage slip) also gets the phone layout (st-m).
	# A page outside sager/ (the offer and order screen in debitor/) is Saldi's shared screen: it gets the bar,
	# the breadcrumb and the font, but keeps its own field sizes (st-ext).
	$bodyClass = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'sager' ? ' st' : ' st st-ext';
	print "<script>(function(){var b=document.getElementById('st-appbar');document.body.className+='$bodyClass'+(document.querySelector('meta[name=viewport][content*=device-width]')?' st-m':'');if(b&&b.parentNode!==document.body)document.body.insertBefore(b,document.body.firstChild);})();</script>\n";
	print "<script src=\"../javascript/stillads.js?v=20261214e\" defer></script>\n";
}
