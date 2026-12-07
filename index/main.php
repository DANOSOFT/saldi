<!doctype html>
<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- index/main.php --- ver 5.1.1 --- 2026-12-07 ---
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
// Copyright (c) 2024-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 17042024 MMK - Added suport for reloading page, and keeping current URI, DELETED old system that didnt work
// 20250503 LOE reordered mix-up text_id from tekster.csv in findtekst()
// 20260630 CDX/NTR Fixed Lager/varer from refreshing once every time we try to access it.
//                  This possibly has changes across everything, but I have tested it, and it has also fixed rendering prematurely.
// 20260716 MJ      Tilfoejede Momsperioder-link i Finans-sidebar.
// 20260730 NTR - Added translation to momsperioder.
// 20260730 MJ Fjernede Momsperioder-link fra Finans-sidebaren; linket er nu en knap i regnskabsaar.php
// 20260902 CL/LH Indlejrede chaty_V2 support-chatbot (wuweiworkai.com/chaty-v2) i skallen
// 20260904 Sawaneh WP-1.6: update_iframe() tags iframe navigations with inframe=1 (context flag for hosted pages)
// 20260907 CDX/LH Fjernede gammel widget-loader, saa SALDI Assist kun indlaeses en gang
// 20260907 CDX/LH Preserve iframe navigation while merging the current shell integration.
// 20260907 CDX/LH Enable the saved-record bridge when the installation opts in.
// 20260910 Sawaneh JOB-128: hash sync raced its setTimeout(0) guard, so a page rendered on a POST
//                 response (kreditor split view, bare ordre.php URL) got reloaded from the hash as
//                 ordre.php?inframe=1 = empty new order. Track the shell-written hash explicitly and
//                 ignore the inframe flag when deciding whether the iframe already shows the target.
// 20260914 CDX/LH Removed the Guides sidebar entry and its popup.
// 20260916 Sawaneh Permanent topbar (variant A): user chip with personal settings, fiscal-year
//                  switch, who-is-online and log out, help (guides) and notification bell shell.
//                  Markup/data in mainIncludes/topbar.php, css/topbar.css.
// 20260916 Sawaneh Declared $permission_key (roles & permissions, phase 3)
// 20260917 CL/LH Debitor -> Ordre no longer forces the Ordrer tab; the list reopens the last used tab.
// 20260922 Sawaneh Topbar spec 2026-09-17 step 1a: global cluster (language, Assist, PoS, chip with
//                  dashboard hide/edit + print), no breadcrumb, widget's Assist entry hidden.
// 20260927 Sawaneh Step 1b: cluster placement top/sidebar (mount point + topbarApplyPlacement).
// 20260928 Sawaneh Phase 4: System → Settings opens systemdata/settings.php, shown per settings-group access.
// 20260928 Sawaneh After the page-change confirm, clear the iframe's docChange so its beforeunload does not ask twice.
// 20260930 Sawaneh check_permissions() moved to includes/std_func.php (roles spec §4.4).
// 20260930 Sawaneh Dashboard items in the user menu hidden, not greyed out, away from the dashboard (Adam).
// 20260930 LOE SST-836 Added the expiry report to the Lager menu where batch/expiry handling is in use.
// 20261002 Sawaneh Hand-over 2 Oct: sidebar "System" replaced by one entry "Indstillinger", breadcrumb in the topbar on settings pages (settings redesign §8.0, decision 16).
// 20261004 Sawaneh topbarSetGear(): the gear in the sub-bar opens the settings section that governs the page in the frame (§8.11).
// 20261005 Sawaneh Greeting on Oversigt (addendum 2026-09-30 §3).
// 20261005 Sawaneh Assist menu (addendum §7): ask about the page with its context, tour (#tutorial-help or page_help), shortcuts ('?'), guide.
// 20261005 Sawaneh Global search in the bar (addendum §6): sidebar pages, settings, records from globalSearch.php, recent pages.
// 20261005 Sawaneh Topbar addendum 2026-10-05: sidebar placement removed; breadcrumb from saldi:breadcrumb messages of any
//                  page (page_breadcrumb()), navigation through saldi:navigate with a 300 ms fallback, came-from chip,
//                  Alt+L; 44 px bar except Oversigt; avatar-only chip below 1240 px.
// 20261006 Sawaneh saldi:assist-ask from a settings section's "?": its guide, or Assist with the section as context.
// 20261008 Sawaneh saldi:guides-open from a settings section's "?" opens Guides (settings decision 21; replaces saldi:assist-ask).
// 20261008 Sawaneh Oversigt rebuilt (prototype_dashboard_tema v5): Skjul/Rediger oversigt act on the page in place (drawer).
// 20261009 Sawaneh css/saldi-fonts.css in the shell: Saldi Grotesk + Inter and the text-size base (front-page addendum 3 §3).
// 20261009 Sawaneh Se Oversigt (front-page addendum 4): the Oversigt entry and the landing page follow dashboard.view once enforcement is on.
// 20261012 CL/LH SALDI Assist Guide: SALDI_ASSIST_GUIDE loads the v2 widget (help and navigation, no access to the books).
// 20261013 Sawaneh Test pass: without Se Oversigt the chip menu shows no dashboard items and the greeting bar stays off.
// 20261014 Sawaneh Review: the shell's POSTs (top bar forms, bell) carry the session's CSRF token.
// 20261014 Sawaneh Review: the landing page without Se Oversigt is a page the role's own key allows.
// 20261016 Sawaneh Tester feedback (PR #803): the sidebar mark follows the page in the frame, not only sidebar clicks.
// 20261028 CL/LH SALDI Assist Guide is the default widget; SALDI_ASSIST_GUIDE=off brings back v1.
// 20261030 LOE MB-62 Read-only (2) counts as access in the menu, as it already does on the pages.
// 20261031 CL/ASR The sidebar mark changes on sidebar clicks only, as on master: sidebarFollow() and the Indstillinger mark on frame load are gone.
// 20261031 CL/ASR The Assist widget keeps its own sidebar entry, as on master (the sidebar differs from master only by the Indstillinger item).
// 20261101 CL/ASR Sidebar: Kontoplan under Finans (Finans also shown on right 0); Kontakt removed; the Assist
//                  widget's own sidebar entry is collapsed again (the topbar's Assist button opens the chat).
// 20261101 CL/ASR Sidebar in prototype D's fixed look for every user (css/sidebar_style.css): navy-to-purple gradient, white mark, text and icons, translucent hover/active pill.
//                 The personal colours ($buttonColor/$buttonTxtColor) no longer style the sidebar: the colour <style> block, the inline colour styles and brightenColor() are gone.
// 20261103 CL/ASR QA: css/topbar.css linked as ?v=23 ([hidden] items in the top bar's menus stay hidden).
// 20261103 CL/ASR QA round 2: Skjul oversigt and Rediger oversigt are hidden for a user without any dashboard block.
// 20261104 CL/ASR Lager » Udløbsrapport follows the report to Varerapport (right 15 and lager.rapporter instead of right 12, owner 4 Nov 2026).
// 20261104 LOE SST-922 The Print button loads a page's autoprint view when the page offers one.
// 20261104 CL/ASR Merge: the top bar's Print side goes through saldiPrintIframe() as well, so it also prints a page's autoprint view (SST-922).
// 20261107 CL/ASR Hjælp variant B: the topbar's Hjælp symbol opens one help panel docked beside the page (javascript/saldi-help.js), for now only for tenants with settings help/panel=on (SALDI_HELP_PANEL unset or pilot); everyone else keeps the Assist menu.
// 20261107 CL/ASR The Assist menu offers "Rundvisning af siden" wherever the page has a tour with visible steps, also without the old Hjælp button (the booking pages), and starts it through SaldiTour.start(). The help panel's css and scripts are linked as ?v=2 (review round 1).
// 20261107 CL/ASR The help panel's css and scripts are linked as ?v=3 (review round 2).
// 20261108 CL/ASR The help content for the finance module is its own file, javascript/saldi-help-finans.js, loaded after saldi-help-content.js (?v=4).
// 20261108 CL/ASR Round 2 of the bookkeeping help (saldi-help-finans.js ?v=5) and the pool re-read in saldi-help.js (?v=4).
// 20261108 CL/ASR The help panel asks first (spec §18): saldi-help.js ?v=5, saldi-help.css ?v=4, saldi-help-finans.js ?v=6.
// 20261108 CL/ASR Hjælp inside Saldi Assist (spec §19): javascript/saldi-help-state.js (?v=1) before saldi-help.js (?v=6).
// 20261108 CL/ASR Merge review of the page help in Saldi Assist (spec §19): saldi-help-state.js ?v=2, saldi-help.js ?v=7.
// 20261108 ASR Vis mig audit (spec §21): saldi-help-finans.js ?v=7 (the fixed targets), saldi-help.js ?v=8 (the callout's Ok).
// 20261108 CL/ASR Page help for Oversigt (spec §20): saldi-help-content.js ?v=5, saldi-help.js ?v=8.
// 20261108 CL/ASR Page help for Debitor and Kreditor: javascript/saldi-help-debitor.js and saldi-help-kreditor.js (?v=1) after saldi-help-finans.js.
// 20261108 CL/ASR Debitor and Kreditor page help integrated (spec §22): saldi-help-debitor.js and saldi-help-kreditor.js ?v=2.
// 20261108 CL/ASR Debitor and Kreditor help reviews merged: saldi-help-debitor.js and saldi-help-kreditor.js ?v=3.
// 20261108 CL/ASR Debitor and Kreditor help after the live check (spec §22.9): saldi-help-debitor.js and saldi-help-kreditor.js ?v=4.
// 20261108 ASR Saldi Assist in the shell (spec §23): with the help panel on, .home-content carries data-saldi-assist-page, the only area the chat narrows; topbar.css ?v=24 ("+ Ny chat"), saldi-help.js ?v=9 (Hjælp resumes the conversation).
// 20261108 CL/ASR css/saldi-theme.css linked as ?v=8 (--page in light is Saldi's classic page colour #eeeef0).
// 20261109 CL/ASR Page help for Lager and Indstillinger: javascript/saldi-help-lager.js and saldi-help-settings.js (?v=1) after saldi-help-kreditor.js; saldi-help-state.js ?v=3 and saldi-help.js ?v=10 (variants, spec §24).
// 20261109 CL/ASR Lager and Indstillinger page help integrated (spec §24.5): saldi-help-lager.js and saldi-help-settings.js ?v=2.
// 20261109 CL/ASR Lager and Indstillinger help reviews merged (spec §24.13, §24.14): saldi-help-lager.js and saldi-help-settings.js ?v=3.
// 20261109 CL/ASR Lager and Indstillinger help after the live check (spec §24.15): saldi-help-lager.js and saldi-help-settings.js ?v=4.
// 20261109 CL/ASR Integrationer help: till payments first only when a provider is set up (saldi-help-settings.js ?v=5).
// 20261109 CL/ASR Page questions in Saldi Assist (spec §25): saldi-help-state.js ?v=4, saldi-help.js ?v=11.
// 20261109 CL/ASR Finance and Oversigt questions on the chat's start screen reviewed (spec §25): saldi-help-content.js ?v=6, saldi-help-finans.js ?v=8.
// 20261109 CL/ASR Page questions reviews merged (spec §25): saldi-help-debitor.js, saldi-help-kreditor.js and saldi-help-lager.js ?v=5, saldi-help-settings.js ?v=6.
// 20261110 CDX/ASR CRM navigation follows its own permission, and restricted roles land on an accessible module.
// 20261110 CL/MMR SST-991 The System menu shows only "Sikkerhedskopi" (text 521, as the other menus use), so it is no longer cut off as "Sikkerhedskopi/Genda".
// 20261112 ASR Hjælp + Saldi AI merged into the CRM line: topbar.css ?v=27 (the merged file: this line's navy bar + "+ Ny chat").
// 20261112 CL/ASR Page help for the CRM, which replaced the customer history: saldi-help-debitor.js ?v=6.
// 20261112 CL/ASR CRM help review: the CRM is read again after a click or a key (saldi-help.js ?v=12), saldi-help-debitor.js ?v=7, saldi-help-settings.js ?v=7 (no ML3).
// 20261113 CL/ASR CRM help follow-up: the drawer opened after a fetch and typing in the search are read again, Mine is searchable (saldi-help.js ?v=13), saldi-help-debitor.js ?v=8, and the panel head wraps a long page name (saldi-help.css ?v=6).
// 20261113 ASR Sidebar head: a plain chevron (< open, > collapsed) instead of the arrow-to-bar, and the Saldi mark stays when the sidebar is collapsed (sidebar_style.css ?v=29); the mark centred on the menu icons, the chevron small at the edge, level with the mark (?v=32); the chevron under the mark, both on the icons' axis, the menu where it was (?v=34). The mark stands still on the icons' axis, the wordmark slides away, > on hover when collapsed (?v=35). The logo centred in the topbar's band, the chevron fixed under it, logo, chevron and icons on one axis (?v=36). Open: the chevron beside the logo, over the menu's arrows (?v=37). Collapsed: the chevron on top, the mark under it (?v=38), 4 px higher (?v=39). Open as originally; collapsed, the mark where the chevron was and the chevron above it (?v=40).
// 20261113 ASR Sidebar head: a tooltip and label that say what a click does (9500 Fold menuen sammen, 9501 Fold menuen ud), and Enter/space fold it from the keyboard.
// 20261113 ASR Open: a click on the sidebar's empty space folds it in as well (the chevron stays).
// 20261113 ASR The topbar's Hjælp symbol is a question mark that turns into the Saldi AI symbol as it flies into the chat (javascript/saldi-help-qmark.js ?v=1); the dot falls into the chat (variant C, ?v=2).
// 20261113 ASR Collapsed: no chevron, a click anywhere in the bar folds it out (sidebar_style.css ?v=41). The sidebar's Log ud and Print are gone (both are in the top bar); only the version is left at the bottom.
// 20261113 CDX/ASR Align the topbar and frame with the sidebar gradient while retaining the latest help, logo and sidebar changes (sidebar_style.css ?v=43, topbar.css ?v=28).
// 20261113 CL/ASR Sidebar scroll cue: an opened menu scrolls itself into view, and the edge with hidden items fades with a chevron that scrolls (texts sidebar.more_above/below, sidebar_style.css ?v=44).
// 20261113 CL/ASR The version moved from the bottom of the sidebar to the bottom of the user menu, with the database number (sidebar_style.css ?v=45, topbar.css ?v=29).
// 20261113 CL/ASR The chat loader's round button at the bottom left is hidden; Hjælp and "+ Ny chat" in the top bar open the chat (topbar.css ?v=30).
// 20261113 CL/ASR The sidebar is 190 px wide instead of 210 (sidebar_style.css ?v=46).
// 20261113 CL/ASR The chat's container in the frame's navy, without the loader's light border and ground (topbar.css ?v=32).
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261114 ASR Saldi AI: closing the chat ends the conversation, Hjælp on an open chat minimises it and a dot says one is waiting (saldi-help.js ?v=14, saldi-help-qmark.js ?v=3); no "+ Ny chat".
// 20261114 CL/ASR Page help for Brugere og roller (systemdata/usersRoles.php): saldi-help-settings.js ?v=8.
// 20261114 CL/ASR topbar.css ?v=34 for the Kassesystem label on the PoS shortcut.
// 20261207 CDX/ASR Show verified overdue billing notices only to the current ledger's administrators, controlled by the central admin panel.
@session_start();
if (!isset($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$s_id = session_id();

$css = "../css/sidebar_style.css?v=46";

/**
 * Injected by ../includes/connect.php and ../includes/online.php, included below:
 * @var string $db
 * @var string $version
 * @var string $brugernavn
 * @var int    $bruger_id
 * @var string $rettigheder
 * @var mixed  $revisor
 * @var mixed  $regnaar
 * @var int    $sprog_id
 * @var string $regnskab
 */

include("../includes/connect.php");
include("../includes/license_func.php");
include(__DIR__ . "/mainIncludes/topbar.php");
// Must run while the master connection is active (the `online` table lives there).
$topbarOnlineRows = topbar_online_rows($s_id);
$permission_key = 'any';
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/stdFunc/dkDecimal.php");
include_once("../includes/settings/SettingsService.php");
$topbar = topbar_context($topbarOnlineRows, (string) $brugernavn, (int) $bruger_id, (string) $rettigheder, $revisor, $regnaar, (int) $sprog_id, (string) $regnskab);
// the version line at the bottom of the user menu (it was at the bottom of the sidebar)
$topbar['appVersion'] = isset($version) ? (string) $version : '';
$topbar['dbNo'] = isset($db) ? (preg_match('/(\d+)$/', (string) $db, $dbMatch) ? $dbMatch[1] : (string) $db) : '';
require_once __DIR__ . '/../includes/saldi_help_panel.php';
$topbar['helpPanel'] = saldi_help_panel_enabled((string) getenv('SALDI_HELP_PANEL'), saldi_help_panel_needs_tenant((string) getenv('SALDI_HELP_PANEL')) ? saldi_help_panel_tenant_setting() : null);
$topbar['helpSupportSend'] = saldi_help_support_to() !== '';
$topbar['helpRecords'] = getenv('SALDI_ASSIST_RECORDS_ENABLED') === '1';
include_once(__DIR__ . "/../systemdata/settingsRegistry.php");
$settingsGroups = settings_accessible_groups();
require_once __DIR__ . '/../includes/billingNotice.php';
require_once __DIR__ . '/../includes/billingNoticeView.php';
$billingNoticeAdmin = billing_notice_is_admin((int)$bruger_id, (bool)$revisor);

if (substr($brugernavn, 0, 11) == "debitoripad") {
  header('Location: ../debitoripad/await.php');
}

?>

<script>
  // Simple cookie-based refresh listener
  function checkRefreshCookie() {
      const cookies = document.cookie.split(';');
      for (let cookie of cookies) {
          const [name, value] = cookie.trim().split('=');
          if (name === 'refresh_opener' && value === 'true') {
              // Clear the cookie and reload
              document.cookie = 'refresh_opener=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
              location.reload();
              return;
          }
      }
  }

  // Check every 1000ms for the cookie
  setInterval(checkRefreshCookie, 1000);
</script>

<meta charset="utf-8">
<title>Sidebar</title>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<link rel="icon" href="../img/saldiLogo.png">
<link href='../css/saldi-fonts.css?v=2' rel='stylesheet'>
<script>window.SALDI_CSRF = <?= json_encode($_SESSION['csrf_token']) ?>;</script>
<link href='../css/sidebar_style.css?v=46' rel='stylesheet'>
<link href='../css/topbar.css?v=34' rel='stylesheet'>
<link href='../css/saldi-theme.css?v=11' rel='stylesheet'>
<?php if ($billingNoticeAdmin) { ?><link href='../css/billing-notice.css?v=1' rel='stylesheet'><?php } ?>
<?php if (!empty($topbar['helpPanel'])) { ?><link href='../css/saldi-help.css?v=6' rel='stylesheet'><?php } ?>
<script>document.documentElement.classList.add('saldi-shell');</script>
<meta name="viewport" content="width=device-width, initial-scale=0.8">

<div class="modalbg" onclick="
    document.getElementsByClassName('sidebar')[0].style.width=''; 
    document.getElementsByClassName('modalbg')[0].style.display='none'; 
  "></div>
<div class="sidebar">

  <?php $sbFoldTxt = array('close' => topbar_utf8(findtekst('9500|Fold menuen sammen', $sprog_id)), 'open' => topbar_utf8(findtekst('9501|Fold menuen ud', $sprog_id))); ?>
  <div class="logo wide" role="button" tabindex="0" data-txt-close="<?= topbar_h($sbFoldTxt['close']) ?>" data-txt-open="<?= topbar_h($sbFoldTxt['open']) ?>" title="<?= topbar_h($sbFoldTxt['close']) ?>" aria-label="<?= topbar_h($sbFoldTxt['close']) ?>">
    <div class="logo-img"></div>
    <i id="icon-open" class="bx bx-chevron-left"></i>
  </div>

  <div class="logo small" onclick="
      document.getElementsByClassName('sidebar')[0].style.width=''; 
      document.getElementsByClassName('modalbg')[0].style.display='none'; 
    ">
    <img class="logo-img" src="../img/sidebar_logo.png">
    <i id="icon-open" class='bx bx-chevron-left'></i>
  </div>

  <ul class="nav-links top-links" style='margin-top: 1em;'>
    <!-- Finans -->
    <?php $dashView = !function_exists('perm_can') || perm_can('dashboard.view') || perm_enforcement_mode() !== 'deny'; // Se Oversigt (addendum 4) ?>
    <?php
    // Skjul / Rediger oversigt only when the user has a block to hide or arrange (the dashboard shows a note otherwise).
    $dashBlocks = !function_exists('perm_can');
    foreach (array('kpis', 'unpaid_invoices', 'small', 'revgraph', 'customergraph', 'revweek', 'varegrp_doughnut') as $dashBlockId) {
    	$dashBlocks = $dashBlocks || perm_can('dashboard.block.' . $dashBlockId);
    }
    ?>
    <li class="active"<?= $dashView ? '' : ' style="display:none"' ?>>
      <a href="#" id="dashboard" onclick='clear_sidebar(); this.parentElement.classList.add("active"); update_iframe("/index/dashboard.php")'>
        <i class='bx bxs-dashboard'></i>
        <span class="link_name"><?php print findtekst('2224|Oversigt', $sprog_id); ?></span>
      </a>
      <ul class="sub-menu blank">
        <li><a class="" href="#" onclick='clear_sidebar(); update_iframe("/index/dashboard.php")'><?php print findtekst('2224|Oversigt', $sprog_id); ?></a></li>
      </ul>
    </li>

    <li style="display: <?php if (check_permissions(array(0, 2, 3, 4))) {
                          echo 'block';
                        } else {
                          echo 'none';
                        } ?>">
      <div class="icon_link" id="finans">
        <a href="#">
          <i class='bx bx-coin-stack'></i>
          <span class="link_name"><?php print findtekst('600|Finans', $sprog_id); ?></span>
        </a>
        <i class='bx bx-chevron-down arrow'> </i>
      </div>
      <ul class="sub-menu">
        <li><span class="link_name"><?php print findtekst('600|Finans', $sprog_id); ?></span></li>
        <?php
        if (check_permissions(array(2))) {
          echo '<li><a href="#" id="kladdeliste" onclick=\'update_iframe("/finans/kladdeliste.php")\'>' . findtekst('601|Kassekladde', $sprog_id) . '</a></li>';
        }
        if (check_permissions(array(3))) {
          echo '<li><a href="#" id="regnskab" onclick=\'update_iframe("/finans/regnskab.php")\'>' . findtekst('602|Regnskab', $sprog_id) . '</a></li>';
        }
        if (check_permissions(array(4))) {
          echo '<li><a href="#" id="rapport" onclick=\'update_iframe("/finans/rapport.php")\'>' . findtekst('603|Rapporter', $sprog_id) . '</a></li>';
        }
        // 20261101 CL/ASR The chart of accounts sits under Finans (settings redesign decision 16), on its own right (0).
        if (check_permissions(array(0))) {
          echo '<li><a href="#" id="kontoplan" onclick=\'update_iframe("/systemdata/kontoplan.php")\'>' . findtekst('612|Kontoplan', $sprog_id) . '</a></li>';
        }
        ?>
      </ul>
    </li>

    <!-- Debitor -->
    <li style="display: <?php if (check_permissions(array(5, 6, 12)) || perm_can('crm.access')) {
                          echo 'block';
                        } else {
                          echo 'none';
                        } ?>">
      <div class="icon_link" id="debitor">
        <a href="#">
          <i class='bx bx-group'></i>
          <span class="link_name"><?php print findtekst('604|Debitor', $sprog_id); ?></span>
        </a>
        <i class='bx bx-chevron-down arrow'> </i>
      </div>
      <ul class="sub-menu">
        <li><span class="link_name"><?php print findtekst('604|Debitor', $sprog_id); ?></span></li>
        <?php
        if (check_permissions(array(5))) {
          echo '<li><a href="#" onclick=\'update_iframe("/debitor/ordreliste.php?menu_entry=1&reset_context=1")\'>' . findtekst('605|Ordre', $sprog_id) . '</a></li>';
        }
        if (check_permissions(array(6))) {
          echo '<li><a href="#" onclick=\'update_iframe("/debitor/debitor.php")\'>' . findtekst('606|Konti', $sprog_id) . '</a></li>';
        }
        if (check_permissions(array(12))) {
          echo '<li><a href="#" onclick=\'update_iframe("/debitor/rapport.php")\'>' . findtekst('603|Rapporter', $sprog_id) . '</a></li>';
        }
        if (perm_can('crm.access')) {
          echo '<li><a href="#" onclick=\'update_iframe("/debitor/crm.php")\'>CRM</a></li>';
        }
        ?>
      </ul>
    </li>
    <!-- Booking -->
    <?php
    if (is_feature_licensed('booking')) {
    ?>
      <li style="display: <?php if (check_permissions(array(6))) {
                            echo 'block';
                          } else {
                            echo 'none';
                          } ?>">
        <div class="icon_link">
          <a href="#">
            <i class='bx bx-calendar'></i>
            <span class="link_name"><?php print findtekst('1116|Booking', $sprog_id); ?></span>
          </a>
          <i class='bx bx-chevron-down arrow'> </i>
        </div>
        <ul class="sub-menu">
          <li><span class="link_name"><?php print findtekst('1116|Booking', $sprog_id); ?></span></li>
          <?php
          if (check_permissions(array(6))) {
            echo '<li><a href="#" onclick=\'update_iframe("/rental/index.php?vare")\'>' . findtekst('2137|Udlejningsoversigt', $sprog_id) . '</a></li>';
            echo '<li><a href="#" onclick=\'update_iframe("/rental/index.php")\'>' . findtekst('2138|Daglig oversigt', $sprog_id) . '</a></li>';
            echo '<li><a href="#" onclick=\'update_iframe("/rental/settings.php")\'>' . findtekst('122|Indstillinger', $sprog_id) . '</a></li>';
            echo '<li><a href="#" onclick=\'update_iframe("/rental/daysoff.php")\'>' . findtekst('2140|Lukkedage', $sprog_id) . '</a></li>';
            echo '<li><a href="#" onclick=\'update_iframe("/rental/items.php")\'>' . findtekst('2141|Udlejningsvare', $sprog_id) . '</a></li>';
            echo '<li><a href="#" onclick=\'update_iframe("/rental/remote.php")\'>' . findtekst('2143|Ekstern booking', $sprog_id) . '</a></li>';
            echo '<li><a href="#" onclick=\'update_iframe("/rental/lookupcust.php")\'>' . findtekst('2142|Søg kundehistorik', $sprog_id) . '</a></li>';
          }
          ?>
        </ul>
      <?php } ?>
      <!-- Kreditor -->
      <?php if (is_feature_licensed('kreditor')) { ?>
      <li style="display: <?php if (check_permissions(array(7, 8, 13))) {
                            echo 'block';
                          } else {
                            echo 'none';
                          } ?>">
        <div class="icon_link" id="kreditor">
          <a href="#">
            <i class='bx bx-archive-out'></i>
            <span class="link_name"><?php print findtekst('607|Kreditorer', $sprog_id); ?></span>
          </a>
          <i class='bx bx-chevron-down arrow'> </i>
        </div>
        <ul class="sub-menu">
          <li><span class="link_name"><?php print findtekst('607|Kreditorer', $sprog_id); ?></span></li>
          <?php
          if (check_permissions(array(7))) {
            echo '<li><a href="#" onclick=\'update_iframe("/kreditor/ordreliste.php")\'>' . findtekst('605|Ordre', $sprog_id) . '</a></li>';
          }
          if (check_permissions(array(8))) {
            echo '<li><a href="#" onclick=\'update_iframe("/kreditor/kreditor.php")\'>' . findtekst('606|Konti', $sprog_id) . '</a></li>';
          }
          if (check_permissions(array(13))) {
            echo '<li><a href="#" onclick=\'update_iframe("/kreditor/rapport.php")\'>' . findtekst('603|Rapporter', $sprog_id) . '</a></li>';
          }
          ?>
        </ul>
      </li>
      <?php } ?>

      <!-- Lager -->
      <?php if (is_feature_licensed('lager')) { ?>
      <li style="display: <?php if (check_permissions(array(9, 10, 15))) {
                            echo 'block';
                          } else {
                            echo 'none';
                          } ?>">
        <div class="icon_link" id="lager">
          <a href="#">
            <i class='bx bx-package'></i>
            <span class="link_name"><?php print findtekst('608|Lager', $sprog_id); ?></span>
          </a>
          <i class='bx bx-chevron-down arrow'> </i>
        </div>
        <ul class="sub-menu">
          <li><span class="link_name"><?php print findtekst('608|Lager', $sprog_id); ?></span></li>
          <?php
          if (check_permissions(array(9))) {
            echo '<li><a href="#" onclick=\'update_iframe("/lager/varer.php")\'>' . findtekst('609|Varer', $sprog_id) . '</a></li>';
          }
          if (check_permissions(array(10))) {
            echo '<li><a href="#" onclick=\'update_iframe("/lager/modtageliste.php")\'>' . findtekst('610|Varemodtagelse', $sprog_id) . '</a></li>';
          }
          if (check_permissions(array(15))) {
            echo '<li><a href="#" onclick=\'update_iframe("/lager/rapport.php")\'>' . findtekst('603|Rapporter', $sprog_id) . '</a></li>';
          }
          # The expiry report had no menu entry at all; only accounts that use batch/expiry
          # management see it, and only with the right the page itself requires (Varerapport, 15).
          if (check_permissions(array(15)) && batch_reports_allowed() && batch_expiry_in_use()) {
            echo '<li><a href="#" onclick=\'update_iframe("/lager/udlobsrapport.php")\'>' . findtekst('5014|Udl&oslash;bsrapport', $sprog_id) . '</a></li>';
          }
          ?>
        </ul>
      </li>
      <?php } ?>

      <!-- Indstillinger (settings redesign decision 16): one entry that opens the settings front page. Kontoplan,
           POS-menuer (Kasse) and Sikkerhedskopi (Import & eksport) are reached from there. -->
      <?php if ($settingsGroups) { ?>
      <li>
        <a href="#" id="indstillinger" onclick='clear_sidebar(); this.parentElement.classList.add("active"); update_iframe("/systemdata/settings.php")'>
          <i class='bx bx-cog'></i>
          <span class="link_name"><?php print findtekst('122|Indstillinger', $sprog_id); ?></span>
        </a>
        <ul class="sub-menu blank">
          <li><a class="" href="#" onclick='clear_sidebar(); update_iframe("/systemdata/settings.php")'><?php print findtekst('122|Indstillinger', $sprog_id); ?></a></li>
        </ul>
      </li>
      <?php } ?>
  </ul>
  <button type="button" class="sidebar-more sidebar-more-up-btn" aria-label="<?= htmlspecialchars(findtekst('sidebar.more_above|Vis menupunkterne ovenfor', $sprog_id), ENT_QUOTES) ?>" title="<?= htmlspecialchars(findtekst('sidebar.more_above|Vis menupunkterne ovenfor', $sprog_id), ENT_QUOTES) ?>" tabindex="-1"><i class='bx bx-chevron-up'></i></button>
  <button type="button" class="sidebar-more sidebar-more-down-btn" aria-label="<?= htmlspecialchars(findtekst('sidebar.more_below|Vis flere menupunkter', $sprog_id), ENT_QUOTES) ?>" title="<?= htmlspecialchars(findtekst('sidebar.more_below|Vis flere menupunkter', $sprog_id), ENT_QUOTES) ?>" tabindex="-1"><i class='bx bx-chevron-down'></i></button>

</div>

<div class="guide-overlay" id="guideOverlay" onclick="if (event.target === this) { this.classList.remove('active'); }">
  <div class="guide-modal">
    <div class="guide-modal-head"><span><i class='bx bx-book-open'></i> <?php print findtekst('5504|Guides', $sprog_id); ?></span><button type="button" onclick="document.getElementById('guideOverlay').classList.remove('active')">&times;</button></div>
    <div class="topbar-pop-body">
      <a class="topbar-pop-item" href="../guides/pdf/finance_guide_da.pdf" target="_blank" rel="noopener"><i class='bx bx-coin-stack'></i><?php print findtekst('5505|Regnskabsguide', $sprog_id); ?><i class='bx bx-link-external topbar-pop-trail'></i></a>
      <a class="topbar-pop-item" href="../guides/pdf/scaffolding_guide_da.pdf" target="_blank" rel="noopener"><i class='bx bx-layer'></i><?php print findtekst('5506|Stilladsguide', $sprog_id); ?><i class='bx bx-link-external topbar-pop-trail'></i></a>
    </div>
  </div>
</div>

<section class="home-section">
  <?php topbar_render($topbar, (int) $sprog_id); ?>
  <?php if ($billingNoticeAdmin) { billing_notice_banner((int)$sprog_id); } ?>

  <div class="home-content"<?= empty($topbar['helpPanel']) ? '' : ' data-saldi-assist-page' ?>>
    <iframe
      onLoad="
      document.title = 'Saldi - ' + this.contentWindow.document.title; 
      topbarSetDashState(this.contentWindow.location.pathname);
      topbarFrameLoaded(this.contentWindow);
      topbarSearchBindFrame(this.contentWindow);
      topbarSetGear(this.contentWindow);
      console.log('Locaiton', this.contentWindow.document.location.href);
      trigger_iframe_load();
      stopLoading();
      content_finished_loading(this);"
      id="iframe_a" src="-"
      name="iframe_a"
      title="Site"
      class="content-iframe"></iframe>
    <?php if (!empty($topbar['helpPanel'])) { topbar_help_host($topbar, (int) $sprog_id); } ?>
  </div>
  <div id="loadingBar">
    <div></div>
  </div>
</section>
<?php if ($billingNoticeAdmin) { ?><script src="../javascript/billing-notice.js?v=1" defer></script><?php } ?>

<script>
  // ---- topbar (mainIncludes/topbar.php) ----
  function topbarCloseAll() {
    topbarSearchClose();
    document.querySelectorAll('.topbar-pop.open').forEach((el) => el.classList.remove('open'));
    document.querySelectorAll('.topbar [aria-expanded="true"]:not(#topbar-help-btn)').forEach((el) => el.setAttribute('aria-expanded', 'false'));
  }

  function topbarToggle(event, popId) {
    event.stopPropagation();
    const pop = document.getElementById(popId);
    const wasOpen = pop.classList.contains('open');
    topbarCloseAll();
    if (!wasOpen) {
      pop.classList.add('open');
      event.currentTarget.setAttribute('aria-expanded', 'true');
    }
  }

  function topbarToggleSub(event, subId) {
    event.stopPropagation();
    const sub = document.getElementById(subId);
    const open = sub.classList.toggle('open');
    event.currentTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      const active = sub.querySelector('.active');
      if (active) {
        active.scrollIntoView({ block: 'nearest' });
      }
    }
  }

  // Hamburger: collapse/expand the sidebar on desktop, open it as an overlay on phones.
  function topbarMenu() {
    topbarCloseAll();
    if (window.innerWidth <= 780) {
      document.getElementsByClassName('sidebar')[0].setAttribute('style', 'width: 190px !important; height: ' + (window.screen.availHeight + 1) + 'px');
      document.getElementsByClassName('modalbg')[0].style.display = 'block';
      return;
    }
    document.querySelector('.logo.wide').click();
  }

  // Carry the current in-app location through a topbar action (year, language) so
  // the user lands back on the same page (topbarAction.php redirects to main.php#<path>).
  function topbarSubmitReturn(form) {
    form.querySelector('input[name="return_hash"]').value = window.location.hash.replace(/^#/, '');
    return true;
  }

  // Dashboard items in the chip (Skjul/Rediger oversigt) only act on the dashboard itself.
  // Breadcrumb (topbar addendum 2026-10-05 §3/§4): a page that uses page_breadcrumb() posts saldi:breadcrumb;
  // the shell asks for it after every load, so a page that sends nothing leaves the left side empty.
  let topbarCrumbMsg = null;
  let topbarNavTimer = null;
  function topbarFrameLoaded(win) {
    topbarCrumbMsg = null;
    topbarRenderCrumb(null);
    try { win.postMessage({ type: 'saldi:breadcrumb-request' }, location.origin); } catch (e) { /* page from another origin */ }
  }
  // A level's href as a path from the Saldi root ('/finans/kladdeliste.php?...'): absolute ones as given, relative
  // ones resolved against the page in the frame.
  function topbarShellPath(href) {
    if (!href) return '';
    if (href.charAt(0) === '/') return href;
    const root = window.location.pathname.replace(/\/index\/main\.php$/, '');
    try {
      const frame = document.querySelector('.content-iframe').contentWindow.location.href;
      const url = new URL(href, frame);
      if (url.origin !== location.origin || url.pathname.indexOf(root + '/') !== 0) return '';
      return url.pathname.slice(root.length) + url.search;
    } catch (e) { return ''; }
  }
  function topbarRenderCrumb(msg) {
    const nav = document.getElementById('topbar-crumb');
    if (!nav) return;
    nav.textContent = '';
    if (!msg || !Array.isArray(msg.items) || !msg.items.length) { nav.hidden = true; return; }
    if (msg.back && msg.back.href && topbarShellPath(msg.back.href)) {
      const chip = document.createElement('a');
      chip.className = 'topbar-from';
      chip.href = '#';
      chip.title = 'Alt+L';
      chip.textContent = '‹ ' + String(msg.back.label || '');
      chip.addEventListener('click', (e) => { e.preventDefault(); topbarNavigate(topbarShellPath(msg.back.href)); });
      nav.appendChild(chip);
    }
    const items = [{ label: nav.dataset.company || '', href: '/index/dashboard.php' }].concat(msg.items);
    let shown = 0;
    items.forEach((item, i) => {
      if (!item || !item.label) return;
      if (shown) {
        const sep = document.createElement('i');
        sep.textContent = '/';
        sep.setAttribute('aria-hidden', 'true');
        nav.appendChild(sep);
      }
      const last = (i === items.length - 1);
      const path = last ? '' : topbarShellPath(item.href || '');
      const el = document.createElement(last ? 'b' : (path ? 'a' : 'span'));
      el.className = 'c' + i;
      el.textContent = String(item.label);
      if (last) {
        el.setAttribute('aria-current', 'page');
      } else if (path) {
        el.href = '#';
        el.addEventListener('click', (e) => { e.preventDefault(); topbarNavigate(path); });
      }
      nav.appendChild(el);
      shown++;
    });
    if (msg.tag) {
      const tag = document.createElement('small');
      tag.className = 'topbar-crumb-tag';
      tag.textContent = String(msg.tag);
      nav.appendChild(tag);
    }
    nav.hidden = false;
  }
  // Navigation from the bar goes through the page (§4.2): it leaves the way its own Luk did (locks, unsaved
  // changes). A page that does not answer within 300 ms is not migrated and is navigated by the shell.
  function topbarNavigate(path) {
    if (!path) return;
    const iframe = document.querySelector('.content-iframe');
    const baseUrl = (location + '').split('/').splice(0, 4).join('/');
    const url = new URL(baseUrl + (path.startsWith('/') ? path : '/' + path));
    if (!url.searchParams.has('inframe')) url.searchParams.set('inframe', '1');
    clearTimeout(topbarNavTimer);
    if (!topbarCrumbMsg) { update_iframe(path); return; }
    topbarNavTimer = setTimeout(() => { update_iframe(path); }, 300);
    try {
      iframe.contentWindow.postMessage({ type: 'saldi:navigate', href: url.href, confirm: 'Er du sikker på du gerne vil ændre side? Dine ændringer vil ikke blive gemt' }, location.origin);
    } catch (e) { clearTimeout(topbarNavTimer); update_iframe(path); }
  }
  // Alt+L (§3.2): the came-from target when shown, otherwise the parent level.
  function topbarGoBack() {
    const msg = topbarCrumbMsg;
    if (!msg) return;
    if (msg.back && msg.back.href && topbarShellPath(msg.back.href)) { topbarNavigate(topbarShellPath(msg.back.href)); return; }
    const items = [{ href: '/index/dashboard.php' }].concat(msg.items || []);
    for (let i = items.length - 2; i >= 0; i--) {
      const path = topbarShellPath(items[i].href || '');
      if (path) { topbarNavigate(path); return; }
    }
  }
  window.addEventListener('message', (e) => {
    const iframe = document.querySelector('.content-iframe');
    if (e.origin !== location.origin || !e.data || !iframe || e.source !== iframe.contentWindow) return;
    if (e.data.type === 'saldi:breadcrumb') { topbarCrumbMsg = e.data; topbarRenderCrumb(e.data); }
    if (e.data.type === 'saldi:navigate-ack') { clearTimeout(topbarNavTimer); }
    if (e.data.type === 'saldi:back') { topbarGoBack(); }
    if (e.data.type === 'saldi:guides-open') {
      // The Guides link in a settings section's "?" (settings spec §8.14, decision 21).
      const overlay = document.getElementById('guideOverlay');
      if (overlay) { topbarCloseAll(); overlay.classList.add('active'); }
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.altKey && !e.ctrlKey && !e.metaKey && (e.key === 'l' || e.key === 'L')) { e.preventDefault(); topbarGoBack(); }
  });
  // The user chip shows only the avatar when the bar is narrower than about 1240 px (§2a).
  (function () {
    const bar = document.getElementById('topbar');
    if (!bar || !window.ResizeObserver) return;
    new ResizeObserver(() => {
      bar.classList.toggle('topbar-narrow', bar.clientWidth < 1240);
      bar.classList.toggle('topbar-tight', bar.clientWidth < 1000);
      bar.classList.toggle('topbar-xtight', bar.clientWidth < 760);
    }).observe(bar);
  })();
  // Global search (topbar addendum 2026-10-05 §6): magnifier, Ctrl+K or '/'. Pages come from the sidebar the user
  // sees, settings from settingsSearch.php, records from globalSearch.php; at most 4 per group and 9 in all; names
  // are inserted as text; a result opens through topbarNavigate (the page's own unsaved-changes handling).
  let topbarSearchTimer = null, topbarSearchSeq = 0, topbarSearchHits = [], topbarSearchSel = -1, topbarSearchPageList = null;
  function topbarSearchTxt() {
    const box = document.getElementById('topbar-search');
    try { return JSON.parse(box.dataset.txt || '{}'); } catch (e) { return {}; }
  }
  function topbarSearchPages() {
    if (topbarSearchPageList) return topbarSearchPageList;
    topbarSearchPageList = [];
    document.querySelectorAll('.sidebar .nav-links > li').forEach((li) => {
      if (li.style.display === 'none') return;
      const head = li.querySelector('.link_name');
      const module = head ? head.textContent.trim() : '';
      li.querySelectorAll('.sub-menu a[onclick*="update_iframe"]').forEach((a) => {
        const m = /update_iframe\(["']([^"']+)["']\)/.exec(a.getAttribute('onclick') || '');
        const label = a.textContent.trim();
        if (!m || !label) return;
        topbarSearchPageList.push({ label: label, sub: module && module !== label ? module + ' / ' + label : '', href: m[1] });
      });
    });
    return topbarSearchPageList;
  }
  function topbarSearchPageLabel(path) {
    const hit = topbarSearchPages().find((p) => p.href.split('?')[0] === path);
    return hit ? hit.label : path.split('/').pop().replace(/\.php$/, '');
  }
  function topbarSearchOpen() {
    const box = document.getElementById('topbar-search');
    if (box.classList.contains('open')) { document.getElementById('topbar-search-in').focus(); return; }
    topbarCloseAll();
    box.classList.add('open');
    document.getElementById('topbar-search-btn').setAttribute('aria-expanded', 'true');
    const input = document.getElementById('topbar-search-in');
    input.tabIndex = 0;
    input.value = '';
    input.focus();
    topbarSearchRun('');
  }
  function topbarSearchClose() {
    const box = document.getElementById('topbar-search');
    if (!box || !box.classList.contains('open')) return;
    box.classList.remove('open');
    document.getElementById('topbar-search-btn').setAttribute('aria-expanded', 'false');
    const input = document.getElementById('topbar-search-in');
    input.tabIndex = -1;
    input.setAttribute('aria-expanded', 'false');
    document.getElementById('topbar-search-res').classList.remove('open');
    clearTimeout(topbarSearchTimer);
  }
  function topbarSearchToggle(e) {
    e.stopPropagation();
    const box = document.getElementById('topbar-search');
    if (box.classList.contains('open') && document.getElementById('topbar-search-in').value.trim() === '') { topbarSearchClose(); return; }
    topbarSearchOpen();
  }
  function topbarSearchMark(parent, text, q) {
    const i = q ? text.toLowerCase().indexOf(q.toLowerCase()) : -1;
    if (i < 0) { parent.appendChild(document.createTextNode(text)); return; }
    parent.appendChild(document.createTextNode(text.slice(0, i)));
    const m = document.createElement('mark');
    m.textContent = text.slice(i, i + q.length);
    parent.appendChild(m);
    parent.appendChild(document.createTextNode(text.slice(i + q.length)));
  }
  function topbarSearchRender(groups, q) {
    const res = document.getElementById('topbar-search-res');
    const txt = topbarSearchTxt();
    res.textContent = '';
    topbarSearchHits = [];
    topbarSearchSel = -1;
    let total = 0;
    groups.forEach((g) => {
      const items = (g.items || []).slice(0, Math.min(4, 9 - total));
      if (!items.length) return;
      const head = document.createElement('div');
      head.className = 'topbar-search-grp';
      head.textContent = g.label;
      res.appendChild(head);
      items.forEach((it) => {
        const a = document.createElement('a');
        a.href = '#';
        a.className = 'topbar-search-it';
        a.id = 'topbar-search-it-' + topbarSearchHits.length;
        a.setAttribute('role', 'option');
        const b = document.createElement('b');
        topbarSearchMark(b, String(it.label || ''), q);
        a.appendChild(b);
        if (it.sub) {
          const sub = document.createElement('span');
          topbarSearchMark(sub, String(it.sub), q);
          a.appendChild(sub);
        }
        const href = it.href;
        a.addEventListener('mousedown', (e) => { e.preventDefault(); });
        a.addEventListener('click', (e) => { e.preventDefault(); topbarSearchGo(href); });
        res.appendChild(a);
        topbarSearchHits.push(href);
        total++;
      });
    });
    if (!total && q) {
      const none = document.createElement('div');
      none.className = 'topbar-search-none';
      none.textContent = txt.none || '';
      res.appendChild(none);
    }
    const open = total > 0 || !!q;
    res.classList.toggle('open', open);
    document.getElementById('topbar-search-in').setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  function topbarSearchGo(href) {
    topbarSearchClose();
    topbarNavigate(href.charAt(0) === '/' ? href : '/' + href);
  }
  function topbarSearchSettingsPath(url) {
    if (!url) return '';
    if (url.indexOf('../') === 0) return url.slice(2);
    return '/systemdata/' + url;
  }
  function topbarSearchRun(q) {
    clearTimeout(topbarSearchTimer);
    const seq = ++topbarSearchSeq;
    const txt = topbarSearchTxt();
    if (q.length < 2) {
      fetch('globalSearch.php?recent=1', { credentials: 'same-origin' })
        .then((r) => r.ok ? r.json() : { recent: [] })
        .then((data) => {
          if (seq !== topbarSearchSeq) return;
          const items = (data.recent || []).map((r) => ({ label: r.label || topbarSearchPageLabel(r.path), sub: '', href: r.href }));
          topbarSearchRender(items.length ? [{ label: txt.recent || '', items: items }] : [], '');
        })
        .catch(() => {});
      return;
    }
    topbarSearchTimer = setTimeout(() => {
      const lc = q.toLowerCase();
      const pages = topbarSearchPages().filter((p) => p.label.toLowerCase().indexOf(lc) >= 0 || (p.sub || '').toLowerCase().indexOf(lc) >= 0);
      const settings = fetch('../systemdata/settingsSearch.php?search=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then((r) => r.ok ? r.json() : {}).catch(() => ({}));
      const records = fetch('globalSearch.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then((r) => r.ok ? r.json() : {}).catch(() => ({}));
      Promise.all([settings, records]).then(([s, rec]) => {
        if (seq !== topbarSearchSeq) return;
        const setItems = (s.results || []).map((r) => ({ label: r.label, sub: r.group || '', href: topbarSearchSettingsPath(r.url) }))
          .concat((s.fields || []).map((f) => ({ label: f.label, sub: f.group + (f.section ? ' / ' + f.section : ''), href: topbarSearchSettingsPath(f.url) })))
          .filter((x) => x.href);
        const groups = [{ label: txt.pages || '', items: pages }, { label: txt.settings || '', items: setItems }].concat(rec.groups || []);
        topbarSearchRender(groups, q);
      });
    }, 200);
  }
  (function () {
    const input = document.getElementById('topbar-search-in');
    if (!input) return;
    input.addEventListener('input', () => topbarSearchRun(input.value.trim()));
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); topbarSearchClose(); return; }
      if (!topbarSearchHits.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        topbarSearchSel = Math.max(0, Math.min(topbarSearchHits.length - 1, topbarSearchSel + (e.key === 'ArrowDown' ? 1 : -1)));
        document.querySelectorAll('.topbar-search-it').forEach((a, i) => a.classList.toggle('sel', i === topbarSearchSel));
        input.setAttribute('aria-activedescendant', 'topbar-search-it-' + topbarSearchSel);
        const cur = document.getElementById('topbar-search-it-' + topbarSearchSel);
        if (cur) cur.scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') {
        e.preventDefault();
        topbarSearchGo(topbarSearchHits[topbarSearchSel >= 0 ? topbarSearchSel : 0]);
      }
    });
  })();
  // Ctrl+K / Cmd+K anywhere, '/' when the caret is not in a field - in the shell and in the page in the frame
  // (a page that handles '/' itself, like the settings front page, keeps it).
  function topbarSearchKeys(e) {
    if (e.defaultPrevented) return;
    const t = e.target, typing = t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable);
    if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); topbarSearchOpen(); return; }
    if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); topbarSearchOpen(); }
  }
  document.addEventListener('keydown', topbarSearchKeys);
  function topbarSearchBindFrame(win) {
    try { win.document.addEventListener('keydown', topbarSearchKeys); win.document.addEventListener('keydown', topbarAssistKeys); } catch (e) { /* page from another origin */ }
  }
  // Assist menu (topbar addendum 2026-10-05 §7). A page registers its tour, shortcut list and guide with page_help();
  // a page not migrated yet still offers its tour when it has one with visible steps (window.SaldiTour, includes/tutorial.php):
  // through the old Hjælp button (#tutorial-help) where the page has it, else ('saldi:tour') through SaldiTour.start(),
  // as on the booking pages, which have a tour but no Hjælp button.
  // Any other value is a selector clicked in the page ('[data-keys]') or an address opened in a new tab.
  function topbarAssistPage() {
    const iframe = document.querySelector('.content-iframe');
    const help = (topbarCrumbMsg && topbarCrumbMsg.help) ? Object.assign({}, topbarCrumbMsg.help) : {};
    let doc = null;
    try { doc = iframe.contentWindow.document; } catch (e) { doc = null; }
    if (!help.tour && doc) {
      let n = 0;
      try { n = (iframe.contentWindow.SaldiTour && iframe.contentWindow.SaldiTour.count()) || 0; } catch (e) { n = 0; }
      if (n > 0) help.tour = doc.getElementById('tutorial-help') ? '#tutorial-help' : 'saldi:tour';
    }
    let label = '';
    if (topbarCrumbMsg && Array.isArray(topbarCrumbMsg.items) && topbarCrumbMsg.items.length) {
      label = String(topbarCrumbMsg.items[topbarCrumbMsg.items.length - 1].label || '');
    } else if (doc) {
      label = String(doc.title || '').replace(/^Saldi\s*-\s*/, '').trim();
    }
    let path = '';
    try { path = iframe.contentWindow.location.pathname + iframe.contentWindow.location.search; } catch (e) { path = ''; }
    return { help: help, label: label, path: path, doc: doc };
  }
  function topbarAssistMenu(e) {
    const page = topbarAssistPage();
    const pop = document.getElementById('topbar-assist-pop');
    const ask = document.getElementById('topbar-assist-ask').querySelector('span');
    ask.textContent = page.label ? (pop.dataset.ask || '').replace('%s', page.label) : (pop.dataset.askPlain || '');
    ['tour', 'shortcuts', 'guide'].forEach((k) => { document.getElementById('topbar-assist-' + k).hidden = !page.help[k]; });
    topbarToggle(e, 'topbar-assist-pop');
  }
  // Context for the chat: the page and its shortcut list (Assist must be able to answer about shortcuts).
  function topbarAssistContext() {
    const page = topbarAssistPage();
    return { page: page.path, title: page.label, breadcrumb: topbarCrumbMsg ? topbarCrumbMsg.items : [], shortcuts: page.help.shortcuts || null, guide: page.help.guide || null };
  }
  function topbarAssistAsk() {
    if (window.SaldiAssist) { window.SaldiAssist.pageContext = topbarAssistContext(); }
    topbarOpenAssist();
  }
  function topbarAssistRun(kind) {
    topbarCloseAll();
    const page = topbarAssistPage();
    const target = page.help[kind];
    if (!target) return;
    if (target === 'saldi:tour') {
      try { page.doc.defaultView.SaldiTour.start({ focus: true }); } catch (e) { /* the page went away */ }
      return;
    }
    if (/^[#\[.]/.test(target)) {
      const el = page.doc ? page.doc.querySelector(target) : null;
      if (el) { el.click(); }
      return;
    }
    if (kind === 'guide' && !/^(https?:)?\/\/|\.pdf(\?|$)/i.test(target)) {
      const overlay = document.getElementById('guideOverlay');
      if (overlay) { overlay.classList.add('active'); return; }
    }
    window.open(target, '_blank', 'noopener');
  }
  // '?' when the caret is not in a field opens the page's shortcut list.
  function topbarAssistKeys(e) {
    if (window.SaldiHelp && window.SaldiHelp.enabled) return;
    if (e.defaultPrevented || e.key !== '?' || e.ctrlKey || e.metaKey || e.altKey) return;
    const t = e.target;
    if (t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable)) return;
    if (topbarAssistPage().help.shortcuts) { e.preventDefault(); topbarAssistRun('shortcuts'); }
  }
  document.addEventListener('keydown', topbarAssistKeys);
  // Gear in the sub-bar (settings redesign §8.11): shown when a settings section names the page in the frame
  // (data-map from the registry, already filtered by the user's permissions); opens it with a way back.
  function topbarSetGear(win) {
    const gear = document.getElementById('topbar-gear');
    if (!gear) return;
    let map = {};
    try { map = JSON.parse(gear.dataset.map || '{}'); } catch (e) { map = {}; }
    const root = window.location.pathname.replace(/\/index\/main\.php$/, '');
    let page = '', search = '';
    try { page = win.location.pathname; search = win.location.search || ''; } catch (e) { page = ''; }
    if (page.indexOf(root + '/') === 0) { page = page.slice(root.length + 1); }
    const links = map[page];
    if (!links || !links.length) { gear.hidden = true; return; }
    gear.hidden = false;
    gear.title = links[0].label;
    let title = '';
    try { title = String(win.document.title || '').replace(/^Saldi\s*-\s*/, '').trim().slice(0, 60); } catch (e) { title = ''; }
    gear.onclick = (e) => { e.preventDefault(); update_iframe(links[0].url + '&back=' + encodeURIComponent('/' + page + search) + (title ? '&back_label=' + encodeURIComponent(title) : '')); };
  }
  // Greeting on Oversigt (topbar addendum 2026-09-30 §3): only on the front page; "opdateret" counts from when the
  // front page was loaded. Line 2 goes first when space is short, then the whole greeting (CSS).
  let topbarHelloLoaded = 0, topbarHelloTimer = null;
  function topbarHello(onDash) {
    const el = document.getElementById('topbar-hello');
    if (!el) return;
    el.hidden = !onDash;
    clearInterval(topbarHelloTimer);
    if (!onDash) return;
    let txt = {};
    try { txt = JSON.parse(el.dataset.txt || '{}'); } catch (e) { txt = {}; }
    const hr = new Date().getHours();
    const g = hr < 5 ? txt.night : hr < 10 ? txt.morning : hr < 12 ? txt.forenoon : hr < 18 ? txt.afternoon : txt.evening;
    document.getElementById('topbar-hello-greet').textContent = (g || '') + (el.dataset.name ? ', ' + el.dataset.name : '');
    let d = '';
    try { d = new Date().toLocaleDateString(el.dataset.lang || 'da', { weekday: 'long', day: 'numeric', month: 'long' }); } catch (e) { d = new Date().toDateString(); }
    document.getElementById('topbar-hello-date').textContent = d.charAt(0).toUpperCase() + d.slice(1);
    topbarHelloLoaded = Date.now();
    const upd = () => {
      const min = Math.floor((Date.now() - topbarHelloLoaded) / 60000);
      document.getElementById('topbar-hello-upd').textContent = min < 1 ? (txt.now || '') : String(txt.min || '').replace('%s', min);
    };
    upd();
    topbarHelloTimer = setInterval(upd, 30000);
  }
  function topbarSetDashState(path) {
    const onDash = /\/index\/dashboard\.php$/.test(path || '') && <?= $dashView ? 'true' : 'false' ?>;
    const dashTools = onDash && <?= $dashBlocks ? 'true' : 'false' ?>;
    document.querySelectorAll('.topbar-dash').forEach((el) => { el.hidden = !dashTools; });
    document.documentElement.classList.toggle('topbar-tall', onDash);
    topbarHello(onDash);
  }
  function topbarDashHide() {
    const iframe = document.querySelector('.content-iframe');
    const hidden = document.querySelector('.topbar-dash [class*="bx-show"]') !== null;
    topbarCloseAll();
    // The rebuilt Oversigt hides itself in place (prototype_dashboard_tema v5); older copies reload through ?hidden=.
    try { const w = iframe.contentWindow; if (w && typeof w.saldiDashSetHidden === 'function') { w.saldiDashSetHidden(!hidden); topbarDashIcon(!hidden); return; } } catch (e) { /* other origin */ }
    iframe.src = (location + '').split('/').splice(0, 4).join('/') + '/index/dashboard.php?inframe=1&hidden=' + (hidden ? '0' : '1');
    setTimeout(() => location.reload(), 600);
  }
  function topbarDashIcon(hidden) {
    const ic = document.querySelector('.topbar-dash[data-dash-hide] i');
    if (ic) { ic.className = 'bx ' + (hidden ? 'bx-show' : 'bx-hide'); }
    const lab = document.querySelector('.topbar-dash[data-dash-hide] .topbar-dash-hide-label');
    if (lab && lab.dataset.show && lab.dataset.hide) { lab.textContent = hidden ? lab.dataset.show : lab.dataset.hide; }
  }
  window.addEventListener('message', (e) => {
    if (e.origin !== location.origin || !e.data || e.data.type !== 'saldi:dash-hidden') return;
    topbarDashIcon(!!e.data.hidden);
  });
  function topbarDashEdit() {
    const iframe = document.querySelector('.content-iframe');
    topbarCloseAll();
    try { const w = iframe.contentWindow; if (w && typeof w.saldiDashDrawer === 'function') { w.saldiDashDrawer(true); return; } } catch (e) { /* other origin */ }
    try {
      const popup = iframe.contentWindow.document.getElementById('settingpopup');
      if (popup) { popup.style.display = 'block'; }
    } catch (e) { /* cross-document access blocked */ }
  }
  function topbarPrint() {
    topbarCloseAll();
    // SST-922: same path as the Print link, so a page's autoprint view is printed instead of the visible screen.
    saldiPrintIframe();
  }

  // Notification center (spec §3): polled from the shell every 60 s, rendered client-side.
  const topbarNotifIcons = { news: 'bx-news', warning: 'bx-error', suggestion: 'bx-bulb', system: 'bx-plug', crm: 'bx-calendar-check' };
  function topbarNotifLoad() {
    fetch('notifications.php', { credentials: 'same-origin' })
      .then((r) => r.ok ? r.json() : null)
      .then((data) => { if (data) { topbarNotifRender(data); } })
      .catch(() => {});
  }
  function topbarNotifRender(data) {
    const list = document.getElementById('topbar-notif-list');
    const btn = document.getElementById('topbar-bell-btn');
    const pop = document.getElementById('topbar-bell-pop');
    if (!list || !btn) { return; }
    let badge = btn.querySelector('.topbar-badge');
    if (data.unread > 0) {
      if (!badge) { badge = document.createElement('span'); badge.className = 'topbar-badge'; btn.appendChild(badge); }
      badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
    } else if (badge) {
      badge.remove();
    }
    document.getElementById('topbar-notif-all').hidden = data.unread === 0;
    list.textContent = '';
    if (!data.items.length) {
      const empty = document.createElement('div');
      empty.className = 'topbar-empty';
      empty.innerHTML = "<i class='bx bx-bell-off'></i>";
      const span = document.createElement('span'); span.textContent = pop.dataset.empty; empty.appendChild(span);
      list.appendChild(empty);
      return;
    }
    data.items.forEach((n) => {
      const item = document.createElement('div');
      item.className = 'topbar-notif' + (n.unread ? ' unread' : '');
      item.addEventListener('click', () => topbarNotifRead(n.id, n.link));
      const ic = document.createElement('div');
      ic.className = 'topbar-notif-ic topbar-notif-' + n.type;
      ic.innerHTML = "<i class='bx " + (topbarNotifIcons[n.type] || 'bx-bell') + "'></i>";
      const txt = document.createElement('div');
      const t = document.createElement('div'); t.className = 'topbar-notif-t'; t.textContent = n.title;
      const b = document.createElement('div'); b.className = 'topbar-notif-b'; b.textContent = n.body;
      const a = document.createElement('div'); a.className = 'topbar-notif-time'; a.textContent = n.ago;
      txt.appendChild(t); if (n.body) { txt.appendChild(b); } txt.appendChild(a);
      item.appendChild(ic); item.appendChild(txt);
      list.appendChild(item);
    });
  }
  function topbarNotifRead(id, link) {
    const body = new URLSearchParams({ action: 'read', id: String(id), csrf_token: window.SALDI_CSRF || '' });
    fetch('notifications.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(() => topbarNotifLoad())
      .catch(() => {});
    if (link) {
      topbarCloseAll();
      update_iframe(link);
    }
  }
  topbarNotifLoad();
  setInterval(topbarNotifLoad, 60000);

  // SALDI Assist: the widget (chaty-v2) exposes window.SALDI_CHAT and mounts its own
  // launcher as a <li> in the lower sidebar menu. The cluster button opens the chat
  // directly (spec 2.1); the injected entry is collapsed, not removed, so the widget's
  // layout observer keeps working.
  function topbarOpenAssist() {
    topbarCloseAll();
    if (window.SALDI_CHAT && typeof window.SALDI_CHAT.open === 'function') {
      window.SALDI_CHAT.open();
      return;
    }
    const launcher = document.getElementById('saldi-chat-launcher');
    if (launcher) { launcher.click(); }
  }
  function topbarHideAssistEntry() {
    const launcher = document.getElementById('saldi-chat-launcher');
    const li = launcher ? launcher.closest('li') : null;
    if (li && !li.classList.contains('topbar-assist-hidden')) { li.classList.add('topbar-assist-hidden'); }
  }
  topbarHideAssistEntry();
  new MutationObserver(topbarHideAssistEntry).observe(document.querySelector('.sidebar'), { childList: true, subtree: true });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.topbar-pop, .topbar-item, .topbar-search')) {
      topbarCloseAll();
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      topbarCloseAll();
    }
  });
  // A click inside the content iframe never reaches this document, but it does
  // move focus into the frame - close the panels on that instead.
  window.addEventListener('blur', topbarCloseAll);

  function setCookie(cname, cvalue, exdays) {
    console.log(cname, cvalue);
    const d = new Date();
    d.setTime(d.getTime() + (exdays * 24 * 60 * 60 * 1000));
    let expires = "expires=" + d.toUTCString();
    document.cookie = cname + "=" + cvalue;
  }

  function getCookie(cname) {
    let name = cname + "=";
    let decodedCookie = decodeURIComponent(document.cookie);
    let ca = decodedCookie.split(';');
    for (let i = 0; i < ca.length; i++) {
      let c = ca[i];
      while (c.charAt(0) == ' ') {
        c = c.substring(1);
      }
      if (c.indexOf(name) == 0) {
        return c.substring(name.length, c.length);
      }
    }
    return "";
  }

  let arrow = document.querySelectorAll(".icon_link");

  for (var i = 0; i < arrow.length; i++) {
    arrow[i].addEventListener("click", (e) => {
      let arrowParent = e.target.parentElement;
      console.log(e);
      arrowParent.classList.toggle("showMenu");
    });
  }

  let sidebar = document.querySelector(".sidebar");
  let sidebarBtn = document.querySelector(".logo.wide");
  // the head's tooltip and label say what a click does: fold the menu in, or out again
  const sidebarFoldLabel = () => {
    const t = sidebar.classList.contains("closed") ? sidebarBtn.dataset.txtOpen : sidebarBtn.dataset.txtClose;
    sidebarBtn.title = t;
    sidebarBtn.setAttribute("aria-label", t);
  };
  sidebarBtn.addEventListener("click", () => {
    sidebar.classList.toggle("closed");
    document.cookie = `isSidebarOpen=${sidebar.classList.contains("closed")}`
    sidebarFoldLabel();
  });
  // a click anywhere in the bar folds it: collapsed (no chevron) anywhere except a link in a fly-out menu folds it out;
  // open, a click on the bar's empty space (not a menu item) folds it in
  sidebar.addEventListener("click", (e) => {
    if (sidebarBtn.contains(e.target) || e.target.closest(".sidebar-more")) return;
    const closed = sidebar.classList.contains("closed");
    if (closed ? e.target.closest(".sub-menu") : e.target.closest("li, a")) return;
    sidebar.classList.toggle("closed");
    document.cookie = `isSidebarOpen=${sidebar.classList.contains("closed")}`
    sidebarFoldLabel();
  });
  sidebarBtn.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") { e.preventDefault(); sidebarBtn.click(); }
  });

  // the scroll cue (sidebar_style.css ?v=44): the edge with hidden menu items fades and shows a chevron that scrolls,
  // and a menu folded out near the bottom scrolls itself into view (its head never leaves the top)
  const sidebarList = sidebar.querySelector("ul.top-links");
  const sidebarUp = sidebar.querySelector(".sidebar-more-up-btn");
  const sidebarDown = sidebar.querySelector(".sidebar-more-down-btn");
  const sidebarStill = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  const sidebarEdges = () => {
    const open = !sidebar.classList.contains("closed");
    sidebar.classList.toggle("sidebar-more-up", open && sidebarList.scrollTop > 2);
    sidebar.classList.toggle("sidebar-more-down", open && sidebarList.scrollTop + sidebarList.clientHeight < sidebarList.scrollHeight - 2);
    sidebarUp.style.top = (sidebarList.offsetTop + 6) + "px";
  };
  const sidebarScroll = (dy) => sidebarList.scrollBy({ top: dy, behavior: sidebarStill ? "auto" : "smooth" });
  sidebarUp.addEventListener("click", () => sidebarScroll(-Math.max(80, sidebarList.clientHeight * 0.6)));
  sidebarDown.addEventListener("click", () => sidebarScroll(Math.max(80, sidebarList.clientHeight * 0.6)));
  sidebarList.querySelectorAll(".icon_link").forEach((link) => link.addEventListener("click", () => {
    const li = link.parentElement;
    if (!li.classList.contains("showMenu") || sidebar.classList.contains("closed")) return;
    requestAnimationFrame(() => {
      const lr = li.getBoundingClientRect(), cr = sidebarList.getBoundingClientRect(), pad = 16;
      const dy = Math.min(lr.bottom - (cr.bottom - pad), lr.top - cr.top - pad);
      if (dy > 0) sidebarScroll(dy);
      sidebarEdges();
    });
  }));
  sidebarList.addEventListener("scroll", sidebarEdges, { passive: true });
  new ResizeObserver(sidebarEdges).observe(sidebarList);
  new MutationObserver(sidebarEdges).observe(sidebar, { attributes: true, attributeFilter: ["class"] });

  console.log(getCookie("isSidebarOpen"));
  if (getCookie("isSidebarOpen") === "true") {
    sidebar.classList.toggle("closed");
  }
  sidebarFoldLabel();

  const get_iframe_path = () => {
    const iframe = document.querySelector(".content-iframe")
    if (!iframe || !iframe.contentWindow) return "";

    try {
      const url = new URL(iframe.contentWindow.location.href);
      return url.pathname + url.search;
    } catch (e) {
      return "";
    }
  }

  // Compare shell paths without the inframe flag: a page reached by an in-frame
  // redirect (ordre.php?id=X) has no inframe=1 yet still is the requested page.
  const strip_inframe = (path) => {
    try {
      const url = new URL(path, location.origin);
      url.searchParams.delete('inframe');
      return url.pathname + url.search;
    } catch (e) {
      return path;
    }
  }

  const update_iframe = (uri) => {
    const iframe = document.querySelector(".content-iframe")
    const baseUrl = (location + "").split("/").splice(0, 4).join("/");
    const targetUrl = baseUrl + (uri.startsWith("/") ? uri : "/" + uri);
    const parsedTargetUrl = new URL(targetUrl);
    // Context flag for the loaded page: it runs inside the shell's iframe, so
    // window.close()-based flows (luk.php) can't work and back targets must stay
    // in-frame. Set centrally here instead of on every menu link.
    if (!parsedTargetUrl.searchParams.has('inframe')) {
      parsedTargetUrl.searchParams.set('inframe', '1');
    }
    const targetPath = parsedTargetUrl.pathname + parsedTargetUrl.search;

    if (strip_inframe(get_iframe_path()) === strip_inframe(targetPath)) {
      return;
    }

    if (iframe.contentWindow?.docChange) {
      if (!window.confirm("Er du sikker på du gerne vil ændre side? Dine ændringer vil ikke blive gemt")) {
        return;
      }
      // Already confirmed: stop the page's own beforeunload dialog from asking again.
      iframe.contentWindow.docChange = false;
    }

    iframe.src = parsedTargetUrl.href
  }

  // SST-922 - pages with a fixed-height grid print only the visible screen. Such a page hands the
  // shell the URL of its own print view (window.saldiPrintAutoprint); the shell loads that view into a
  // separate, off-screen frame, prints it once it has really loaded, and removes the frame again. The
  // visible iframe is never navigated, so what the user typed in the search boxes and how far the list
  // is scrolled are untouched. A page without the property is printed exactly as before.
  let saldiPrintPending = false;
  const saldiPrintIframe = () => {
    const frame = document.getElementById('iframe_a');
    const win = frame && frame.contentWindow;
    if (!win || saldiPrintPending) return;
    let printUrl = '';
    try { printUrl = win.saldiPrintAutoprint || ''; } catch (e) { printUrl = ''; }
    if (typeof printUrl !== 'string' || printUrl === '') {
      win.focus();
      win.print();
      return;
    }
    // The page hands over its own relative URL (lagerstatus.php?...), so resolve it against the report's
    // address, not the shell's - otherwise the new frame asks the shell's directory for the page.
    try {
      printUrl = new URL(printUrl, win.location.href).href;
    } catch (e) {
      win.focus();
      win.print();
      return;
    }
    saldiPrintPending = true;
    const printFrame = document.createElement('iframe');
    printFrame.setAttribute('aria-hidden', 'true');
    printFrame.tabIndex = -1;
    // Off-screen rather than display:none: some browsers refuse to print a frame that is not laid out.
    printFrame.style.cssText = 'position:fixed;left:-10000px;top:0;width:1024px;height:768px;border:0;';
    let loadTimeout = null;
    const cleanup = () => {
      saldiPrintPending = false;
      if (loadTimeout) { clearTimeout(loadTimeout); loadTimeout = null; }
      if (printFrame.parentNode) printFrame.parentNode.removeChild(printFrame);
    };
    // If the frame never loads (a dead request, or a redirect the browser drops), the pending flag
    // must not stay set - otherwise the Print button would be dead until the shell is reloaded.
    loadTimeout = setTimeout(cleanup, 20000);
    printFrame.addEventListener('load', () => {
      let loadedView = false;
      try { loadedView = printFrame.contentWindow.saldiPrintAutoprintView === true; } catch (e) { loadedView = false; }
      if (!loadedView) {
        // session expired, or anything else replaced the print view - never print that
        cleanup();
        return;
      }
      try {
        printFrame.contentWindow.focus();
        printFrame.contentWindow.print();
      } catch (e) { /* the browser refused the dialog */ }
      // print() returns after the dialog is closed in Chrome and Firefox; give the print job a moment
      // before the document it printed disappears with the frame.
      setTimeout(cleanup, 1000);
    }, { once: true });
    printFrame.src = printUrl;
    document.body.appendChild(printFrame);
  };

  const redirect_uri = (uri) => {
    window.location = (location + "").split("/").splice(0, 4).join("/") + uri
  }

  // Check for page reloads and manage inital load of iframe
  <?php
  // Without Se Oversigt the user lands on the first module in the sidebar they may use (addendum 4 §2.1).
  $landing = '/index/dashboard.php';
  if (!$dashView) {
    $landing = $settingsGroups ? '/systemdata/settings.php' : '/systemdata/personalSettings.php';
    $landingPages = array(
        'finans.kassekladde' => '/finans/kladdeliste.php',
        'finans.regnskab' => '/finans/regnskab.php',
        'finans.rapporter' => '/finans/rapport.php',
        'system.kontoplan' => '/systemdata/kontoplan.php',
        'debitor.ordre' => '/debitor/ordreliste.php',
        'debitor.konti' => '/debitor/debitor.php',
        'debitor.rapporter' => '/debitor/rapport.php',
        'crm.access' => '/debitor/crm.php',
    );
    if (is_feature_licensed('kreditor')) {
        $landingPages += array(
            'kreditor.ordre' => '/kreditor/ordreliste.php',
            'kreditor.konti' => '/kreditor/kreditor.php',
            'kreditor.rapporter' => '/kreditor/rapport.php',
        );
    }
    if (is_feature_licensed('lager')) {
        $landingPages += array(
            'lager.varer' => '/lager/varer.php',
            'lager.varemodtagelse' => '/lager/modtageliste.php',
            'lager.rapporter' => '/lager/rapport.php',
        );
    }
    foreach ($landingPages as $landingKey => $landingPage) {
        if (perm_can($landingKey)) {
            $landing = $landingPage;
            break;
        }
    }
  }
  ?>
  update_iframe(window.location.hash == "" ? <?= json_encode($landing) ?> : window.location.hash.replace("#", ""));

  // Hash the shell wrote itself from an iframe load. hashchange is dispatched
  // asynchronously, so a timer-based flag could reset before the event arrived
  // and the shell would then reload the iframe from the hash - fatal for pages
  // rendered straight on a POST response (e.g. kreditor split view), whose URL
  // carries no id and reloads as an empty form.
  let shellWrittenHash = null;
  addEventListener("hashchange", (event) => {
    const newHash = event.newURL.split("#")[1];
    if (shellWrittenHash !== null && newHash === shellWrittenHash) {
      shellWrittenHash = null;
      return;
    }
    if (newHash && newHash !== "/") {
      update_iframe(newHash);
    }
  });

  function trigger_iframe_load() {
    const iframe = document.querySelector(".content-iframe");
    const path = "/" + iframe.contentWindow.document.location.href.split("/").slice(4).join("/");

    if (window.location.hash !== "#" + path) {
      shellWrittenHash = path;
      window.location.hash = path;
    }

    setCookie('last-sidebar-location', path, 1);
  }

  document.addEventListener('DOMContentLoaded', function() {
    const refs = document.querySelectorAll(".sidebar ul.nav-links li ul.sub-menu li a");
    for (let i = 0; i < refs.length; i++) {
      refs[i].addEventListener('click', function() {
        clear_sidebar();
        this.classList.toggle('active');
      });
    }
  });

  function clear_sidebar() {
    const refs = document.querySelectorAll(".sidebar ul.nav-links li ul.sub-menu li a, ul.nav-links li");
    for (let i = 0; i < refs.length; i++) {
      refs[i].classList.remove('active');
    }
  }

  function startLoading() {
    var loadingBar = document.getElementById('loadingBar');
    loadingBar.style.display = 'block'; // Show the loading bar
  }

  function stopLoading() {
    var loadingBar = document.getElementById('loadingBar');
    loadingBar.style.display = 'none'; // Hide the loading bar
  }

  var content_finished_loading = function(iframe) {
    // inject the start loading handler when content finished loading
    iframe.contentWindow.onbeforeunload = startLoading;
  };

</script>

<style>
  /* The loading bar container */
  #loadingBar {
    position: fixed;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 5px;
    background-color: #f3f3f3;
    z-index: 9999;
    display: none;
    /* Initially hidden */
    overflow: hidden;
  }

  /* The loading bar itself, with cool back-and-forth animation */
  #loadingBar div {
    position: fixed;
    height: 100%;
    width: 0;
    background-color: #4caf50;
    animation: loadingAnimation 2s infinite ease-in-out;
  }

  /* Keyframes for back-and-forth animation */
  @keyframes loadingAnimation {
    0% {
      width: 0;
      left: 0;
    }

    50% {
      width: 100%;
      left: 0;
    }

    100% {
      width: 0;
      left: 100%;
    }
  }
</style>

<?php
/* SALDI Assist (support-chatbot). Loaderen hentes fra chatbottens server; token-
   endpointet ligger i includes/saldi_assist_token.php. SALDI_ASSIST_WIDGET_URL
   kan saettes i webserverens miljoe til en test-instans; standard er produktion. */
$assistVersion = isset($version) ? (string)$version : '';
// Guide (v2-widgeten uden adgang til regnskabets tal), se includes/saldi_assist_guide.php.
require_once __DIR__ . '/../includes/saldi_assist_guide.php';
$assistGuideMode = (string)getenv('SALDI_ASSIST_GUIDE');
$assistGuide = saldi_assist_guide_enabled(
  $assistGuideMode,
  $assistGuideMode === 'pilot' ? saldi_assist_guide_tenant_setting() : null
);
$assistWidgetUrl = saldi_assist_widget_url((string)getenv('SALDI_ASSIST_WIDGET_URL'), $assistGuide);
?>
<script src="../javascript/saldi-assist-navigate.js"></script>
<script>
  // update_iframe er en const i sidens script; goer den tilgaengelig for
  // navigate-hook'en, saa "Gaa dertil" gaar gennem SALDIs egen navigation
  // (inkl. advarslen om ugemte aendringer).
  if (typeof update_iframe === 'function') { window.update_iframe = update_iframe; }
</script>
<script src="<?= htmlspecialchars($assistWidgetUrl, ENT_QUOTES, 'UTF-8') ?>" data-widget-id="saldi" data-brand="SALDI" data-lang="da" data-app-version="<?= htmlspecialchars($assistVersion, ENT_QUOTES, 'UTF-8') ?>"<?= $assistGuide ? ' data-assistant="v2"' : '' ?> defer></script>
<script>window.SaldiAssist = { appVersion: <?= json_encode($assistVersion) ?>, correlationId: <?= json_encode($assist_correlation_id ?? null) ?>, errorCategory: <?= json_encode($assist_error_category ?? null) ?>, getContextToken: function (sessionHash) { return fetch('../includes/saldi_assist_token.php?embed_session=' + encodeURIComponent(sessionHash), {credentials:'same-origin'}).then(function (r) { return r.ok ? r.json() : null }).then(function (j) { return j && j.token ? j.token : null }) }, navigate: window.SaldiAssistNavigate, getPageContext: function () { return typeof topbarAssistContext === 'function' ? topbarAssistContext() : null; } };</script>
<?php if (getenv('SALDI_ASSIST_RECORDS_ENABLED') === '1') { ?>
<script src="../javascript/saldi-assist-records.js"></script>
<script>
  window.SaldiAssist.getRecordContext = window.SaldiAssistRecords.getRecordContext;
  window.SaldiAssist.highlightRows = window.SaldiAssistRecords.highlightRows;
</script>
<?php } ?>
<?php if (!empty($topbar['helpPanel'])) { ?>
<script src="../javascript/saldi-help-content.js?v=6"></script>
<script src="../javascript/saldi-help-finans.js?v=8"></script>
<script src="../javascript/saldi-help-debitor.js?v=8"></script>
<script src="../javascript/saldi-help-kreditor.js?v=5"></script>
<script src="../javascript/saldi-help-lager.js?v=5"></script>
<script src="../javascript/saldi-help-settings.js?v=8"></script>
<script src="../javascript/saldi-help-state.js?v=4"></script>
<script src="../javascript/saldi-help.js?v=14"></script>
<script src="../javascript/saldi-help-qmark.js?v=3"></script>
<?php } ?>
</html>
