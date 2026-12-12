<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- systemdata/settingsSection.php --- ver 5.1.1 --- 2026.12.11 ---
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
// 20260929 SS Settings redesign phase 4a: a settings section generated from the registry (spec §7.3, §8).
//             Controller: POST with CSRF -> validation -> conflict check -> transaction -> audit -> redirect.
//             View below.
//             No hand-written form.
// 20261002 SS Phase 4b: actions run through includes/settings/actions.php, sections gated by a module, on_save follow-ups.
// 20261002 SS Hand-over 2 Oct (A2, §8.0): a heading above each card, plain tab list, history as its own column, save bar only while something is unsaved, no Back button or in-page trail (the shell's topbar has the breadcrumb).
// 20261005 SS A field's own permission key is enforced on save and on actions (st_field_access).
// 20261005 SS 4d G1.2/G2.3: row actions (set a fiscal year active, delete an old year with its data behind the password), the create card of a table, a parent filter (the currency of the rates) kept in the URL, and a save that would post amounts first shows them and needs "Bogfør og gem" (audit V9).
// 20261005 SS Danger-zone actions ('danger_zone') run only with the user's password (§8.3); a refusal is audited.
// 20261005 SS Phase 4c: sections of 'kind' rows - tables through includes/settings/rows.php (validate first, then fields, then rows), actions row_delete / row_inactive / row_copy_year, year in the address.
// 20261004 SS §8.11: 'back' (a path inside Saldi) from the gear in the sub-bar shows "Tilbage" and survives saves.
// 20261004 SS List items with a 'feature' (bank) are hidden until the feature is on.
// 20261004 SS settings_after_section_save() runs once after all fields of a save (KDS colours).
// 20261004 SS Access follows the section's permission key only, not the old Indstillinger bit (decision 16).
// 20261004 SS A stored secret shows when it was set ("sat 12/9-2026") on form sections too.
// 20261004 SS G4.3: list items from the database ('items_from'), a one-off flash kept in the session.
// 20261004 SS G2.6: FTP test result flash.
// 20261003 SS G3.4: a run of fields may carry a heading ('group_label'), a card a help line ('sub_help').
// 20261003 SS G6.3: a section may carry its own permission key (settings.email).
// 20261002 SS Phase 4b batch 2 (G9): a section of 'kind' list renders includes/settings/listView.php - rows with a drawer per integration, each drawer its own form; an empty secret leaves the stored value (P8); item kept over redirects.
// 20261008 SS The Assist menu's guide is the section's installed guide (settings decision 21).
// 20261019 SS Review 2 (PR #803): row_copy_year takes from_year only when it is a fiscal year (RA) of this ledger other than the target year.
// 20261101 CL/ASR New design (prototype D, as index/dashboard.php): the head links css/saldi-theme.css, then css/saldi-kit.css and css/unified-components.css follow online.php, so the settings rules come after the kit's base rules.
//                 The page's root carries the kit's scope class sk (also in listView.php and rowsView.php).
// 20261101 CL/ASR Settings hub "C - Fold ud" (owner, 1 Nov 2026): the left menu shows the page's hub group as its sub-groups with their rows (settings_hub_menu(), drawn by settings_menu_html() in includes/settings/listView.php for all three views and the frame top.php), the current row marked, no zebra; a Tilbage button above the title on every section.
// 20261101 CL/ASR Review: an old address that sent the user here (moved=) leaves the navigation stack, so Tilbage does not lead back to it and round to this page again (and this page is kept without the one-off moved= notice).
//                 Tilbage carries Alt+L, as on the other settings pages.
// 20261101 CL/ASR Review: css/saldi-kit.css linked as ?v=20261101c, the version the other settings pages link (the kit's list rows lost their zebra).
// 20261102 CL/ASR Tilbage goes to the hub, or the module page the gear came from; settings_back_button() adds Alt+L itself.
//                 The kit is linked as ?v=20261102.
// 20261102 CL/ASR Brugere & ansatte (owner, 2 Nov 2026: one list of everyone, one card with Stamdata and Login og rolle): the one list is usersRoles.php.
//                 The employee section (organisation.employees) is now - embedded (embed=person, always with popup=1 so the navigation stack skips it): the Stamdata tab of the person card, only that employee's drawer; every redirect of a save or action stays embedded; framed by this site only (frame-ancestors); - Ekstra felter (sub=general, item=general, or the extra-fields field): its extra-fields block as a page of its own; - the list of a user who may not open usersRoles.php (employees only, "Tilføj person" adds one, as before).
//                 A plain GET of the employee list (an old address: ansatte.php, stamkort.php, a bookmark, a search hit, item=emp_N, field=...emp key) by a user who may open usersRoles.php goes there instead, to the list or the person's card, and leaves the navigation stack - not while a message is waiting or for a framed request.
//                 "Tilføj person" in usersRoles.php posts the existing add action here (people=1, with the name, initials and e-mail typed in the dialog, checked and capped in includes/settings/people.php); it then opens the new person's card, or the new login form linked to it (then=). css/unified-components.css?v=20261102b.
// 20261102 CL/ASR Review: Ekstra felter has no lead sentence of its own (it repeated the row's help word for word), only "Gælder for alle i".
// 20261103 CL/ASR QA: Gendan goes through the normal save (settings_section_save()): the field must be visible, writable and not locked, the old value is validated, and the follow-ups (on_save, settings_after_section_save) run; a value that was not set is restored as the default the readers used.
//                 Masked history rows (SettingsService::historyMasked(): secrets, CPR, bank, salary) offer no Gendan and are refused.
//                 A row error no longer saves the page's fields (dry run, spec §7.3).
// 20261105 CL/LH Every posted form carries thisDb again, as Stamdata did in stamkort.php, so a form drawn before the session moved to another regnskab is refused by online.php and saves nothing there.
//                The refusal shows online.php's message instead of the settings hub.
// 20261105 CL/LH online.php now ends a refused request itself, so the page's own check for it after the include is gone.
// 20261105 CL/LH A save fills an empty By from Postnr. again (st_fill_city_from_zip()), as stamkort.php and ansatte_save.php did: Stamdata and the employee card stored the code without its town.
// 20261105 CL/LH A section with 'cvr_lookup' (Stamdata) loads javascript/cvrapiopslag.js with its field names (cvrFeltNavne), so a CVR-nr. typed between *, + or / fills the company again, as on stamkort.php.
// 20261108 CL/ASR css/saldi-theme.css linked as ?v=8, css/saldi-kit.css and css/unified-components.css as ?v=20261108: the page ground is Saldi's classic page colour #eeeef0, the panels and fields stay white (owner, 8 Nov 2026).
// 20261113 CL/ASR css/saldi-kit.css ?v=20261113 (side margin 16 px, the same as the top).
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261114 CL/ASR The action ledger_reset is gone from the list of actions that write their own audit entry: the reset moved to the admin panel.
// 20261116 CL/MMR SST-1005 Regnskabsår shows, above the list, why a later year's opening balances could not be updated automatically, until a later update gets past it.
// 20261119 CL/ASR A save reads composite settings (two settings in one stored value, such as Omgående bogføring of sales and purchase orders in DIV/3 box5) again under a row lock inside its transaction and applies the lock rules to what is stored then, so a save of the other setting at the same time can no longer switch one that stays on off again (p1-settings-posting-F1). A refused Gendan shows its own message, also when it is a text key, and no longer says Gendannet. Under the row lock it also asks st_hent_first_error() again, so the last Omgående bogføring setting is not switched on when the other was switched on in between and invoices of its kind wait; then nothing is written and the field shows the message.
// 20261120 CL/ASR A stored value without a row is created under a named lock that is taken before the save's transaction and held until it has committed (SettingsService::lockCreationBeforeSave(), lockForSave(), releaseLocks()), so two first saves at the same time keep both parts, also under repeatable read, and a save whose locked read or named lock failed rolls back, writes nothing and says to try again (settings.save.lock_failed) (p1-settings-posting-F1r3). The same lock covers a setting of its own in a grupper row the page found missing, such as Hurtigfakturering (DIV/3 box4) saved at the same moment as Omgående bogføring, so the two saves end in one DIV/3 row (fix round 7, review round 1).
// 20261125 CDX/ASR Check the package before opening dedicated paid-feature settings.
// 20261130 CL/MMR SST-1052 settings_section_save(): an FTP field with a control character shows text 5211, also when it is only that character (secret) or otherwise equals the stored value.
//                 The FTP test reports a stored folder the voucher transfers refuse (ftp=folder, text 5211 with the folder labels).
// 20261211 CDX/ASR Preserve FTP validation alongside the dedicated-feature package checks.
/**
 * Injected by ../includes/connect.php and ../includes/online.php, included below:
 * @var int    $sprog_id
 * @var int    $bruger_id
 * @var string $db_encode
 * @var string $regnskab
 */

@session_start();
$s_id = session_id();
// Every form this page posts carries the regnskab it was drawn in (thisDb), as Stamdata did in stamkort.php: includes/online.php refuses
// the post when the session has moved to another regnskab since (admin/aaben_regnskab.php keeps the session and its CSRF token).
// online.php sets $db below, so the field is added on output, as diverse.php adds its token.
ob_start(function ($buffer) {
	$thisDb = '<input type="hidden" name="thisDb" value="' . htmlspecialchars(isset($GLOBALS['db']) ? (string) $GLOBALS['db'] : '', ENT_QUOTES) . '">';
	return preg_replace_callback('/<form\b[^>]*\bmethod=["\']?post\b[^>]*>/i', function ($m) use ($thisDb) {
		return $m[0] . $thisDb;
	}, $buffer);
});

if (!isset($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$title = "Indstillinger";
$css = "../css/saldi-theme.css?v=11";
$modulnr = 0; // the section's own permission key is required below
$permission_key = 'any';
$permission_post_read = false;

include(__DIR__ . "/../includes/connect.php");
include(__DIR__ . "/../includes/online.php"); // a form from another regnskab (thisDb) ends there, with online.php's message
// The kit's tokens and base under .sk, then the settings components (.st-*), which build on them (prototype D).
print "<link rel='stylesheet' href='../css/saldi-kit.css?v=20261114'><link rel='stylesheet' href='../css/unified-components.css?v=20261108'>\n";
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . "/settingsRegistry.php");
include_once(__DIR__ . "/../includes/settings/components.php");
include_once(__DIR__ . "/../includes/settings/actions.php");
include_once(__DIR__ . "/../includes/settings/listView.php");
include_once(__DIR__ . "/../includes/settings/rowsView.php");
include_once(__DIR__ . "/../includes/settings/rowHooks.php");

$sections = getSettingsSections();
$sectionId = isset($_GET['s']) ? (string) $_GET['s'] : '';
if (!isset($sections[$sectionId])) {
	ob_end_clean();
	header('Location: settings.php');
	exit;
}
$section = $sections[$sectionId];
$packageFeature = ent_feature_for_settings($sectionId);
if ($packageFeature !== null && !ent_check($packageFeature)) ent_upgrade($packageFeature);
if (!empty($section['module']) && !settings_has_module($section['module'])) {
	ob_end_clean();
	header('Location: settings.php?err=module');
	exit;
}
$groups = getSettingsGroups();
$permission = isset($section['permission']) ? (string) $section['permission'] : $groups[$section['group']]['permission'];
require_permission($permission, 'read');
$canWrite = perm_can($permission, 'write');

$defs = settings_section_definitions($sectionId);
SettingsService::preload(array_keys($defs));
$sectionGuide = st_section_guide($section);
if ($sectionGuide !== '' && function_exists('page_help')) {
	page_help(array('guide' => $sectionGuide));
}
// Opened from a module page through the gear in the sub-bar (spec §8.11): a path inside Saldi only, kept through saves.
$returnTo = isset($_GET['back']) ? (string) $_GET['back'] : (isset($_POST['back']) ? (string) $_POST['back'] : '');
if (!preg_match('#^/[a-z_]+/[A-Za-z0-9_\-]+\.php(\?[A-Za-z0-9_\-=&%.+]*)?$#', $returnTo)) {
	$returnTo = '';
}
$section['return_to'] = $returnTo;
// The name of the page the gear came from, for the "came from" chip (topbar addendum 2026-10-05 §3.1).
$returnLabel = '';
if ($returnTo !== '') {
	$returnLabel = isset($_GET['back_label']) ? (string) $_GET['back_label'] : (isset($_POST['back_label']) ? (string) $_POST['back_label'] : '');
	$returnLabel = mb_substr(trim(preg_replace('/[\x00-\x1f<>]/u', '', strip_tags($returnLabel))), 0, 60);
	if (st_charset() !== 'UTF-8') {
		$returnLabel = mb_convert_encoding($returnLabel, st_charset(), 'UTF-8');
	}
}
$section['return_label'] = $returnLabel;
// An old address (diverse.php?sektion=ordre_valg, syssetup.php?valg=moms, ansatte.php ...) redirected here with moved=<its name>.
// It is not a page the user saw: it leaves the navigation stack, or Tilbage here (and on the next sections) would lead to it and
// straight back to this page. Only the entry just before this page, and only when it is that address (its file name starts
// with the moved name, or a query value is it): the stack may have been cut back to an older entry instead.
if (isset($_GET['moved']) && is_string($_GET['moved']) && $_GET['moved'] !== '' && $_SERVER['REQUEST_METHOD'] === 'GET'
	&& function_exists('_nav_read') && function_exists('_nav_write') && function_exists('_nav_page')) {
	$movedFrom = (string) $_GET['moved'];
	$navStack = _nav_read();
	$navCount = count($navStack);
	if ($navCount >= 1 && _nav_page((string) $navStack[$navCount - 1]) === _nav_page((string) $_SERVER['REQUEST_URI'])) {
		// This page without the one-off notice, so a Tilbage that leads back here does not show it again.
		$navStack[$navCount - 1] = rtrim((string) preg_replace('/([?&])moved=[^&#]*(?:&|$)/', '$1', (string) $navStack[$navCount - 1]), '?&');
		if ($navCount >= 2) {
			$stubUrl = (string) $navStack[$navCount - 2];
			$stubFile = basename((string) parse_url($stubUrl, PHP_URL_PATH));
			$stubQuery = array();
			parse_str((string) parse_url($stubUrl, PHP_URL_QUERY), $stubQuery);
			if (!in_array($stubFile, array('settings.php', 'settingsSection.php', 'settingsMoved.php'), true)
				&& (strpos($stubFile, $movedFrom) === 0 || in_array($movedFrom, array_filter($stubQuery, 'is_string'), true))) {
				array_splice($navStack, $navCount - 2, 1);
			}
		}
		_nav_write($navStack);
	}
}
$selfUrl = 'settingsSection.php?s=' . rawurlencode($sectionId) . ($returnTo !== '' ? '&back=' . rawurlencode($returnTo) . ($returnLabel !== '' ? '&back_label=' . rawurlencode(st_charset() !== 'UTF-8' ? mb_convert_encoding($returnLabel, 'UTF-8', st_charset()) : $returnLabel) : '') : '');
$isList = (!empty($section['kind']) && $section['kind'] === 'list');
$isRows = (!empty($section['kind']) && $section['kind'] === 'rows');
$tables = $isRows ? settings_rows_tables($section) : array();
$year = null;
$years = array();
foreach ($tables as $t) {
	if ($t['fiscal']) {
		$years = settings_rows_years();
		$year = (isset($_GET['year']) && in_array((int) $_GET['year'], $years, true)) ? (int) $_GET['year'] : (int) $regnaar;
		$GLOBALS['settings_rows_year'] = $year;
		break;
	}
}
if ($isRows && $year !== null && isset($_GET['year'])) {
	$selfUrl .= '&year=' . $year;
}
foreach ($tables as $tableId => $t) {
	if (is_array($t['filter'])) {
		$opts = settings_rows_filter_options((string) $t['filter']['options']);
		$param = (string) $t['filter']['param'];
		$want = isset($_GET[$param]) ? (int) $_GET[$param] : (isset($_POST[$param]) ? (int) $_POST[$param] : 0);
		$tables[$tableId]['filter']['options'] = $opts;
		$tables[$tableId]['filter']['value'] = isset($opts[$want]) ? $want : ($opts ? (int) key($opts) : 0);
		if ($opts) {
			$selfUrl .= '&' . $param . '=' . $tables[$tableId]['filter']['value'];
		}
	}
}
if ($isList && !empty($section['items_from'])) {
	$section['items'] = settings_list_dynamic_items((string) $section['items_from']);
}
if ($isList) {
	// An item tied to a feature that is not switched on in this installation is not shown at all (spec G2.7).
	foreach ($section['items'] as $itemId => $it) {
		if (!empty($it['feature']) && !settings_feature_enabled((string) $it['feature'])) {
			unset($section['items'][$itemId]);
		}
	}
}
$item = '';
if ($isList) {
	$item = isset($_POST['item']) ? (string) $_POST['item'] : (isset($_GET['item']) ? (string) $_GET['item'] : '');
	if (!isset($section['items'][$item])) {
		$item = '';
	}
}
// Brugere & ansatte (includes/settings/people.php): the employee section embedded in the person card, as Ekstra felter, or as the list of a
// user without usersRoles.php; a plain visit by anyone else goes on to usersRoles.php (the one list) or the person's card there.
$peopleEmbed = false;
if ($sectionId === 'organisation.employees') {
	include_once(__DIR__ . "/../includes/settings/people.php");
	$peopleEmbed = isset($_GET['embed']) && $_GET['embed'] === 'person';
	$peopleFields = !$peopleEmbed && ($item === 'general' || (isset($_GET['sub']) && $_GET['sub'] === 'general')
		|| (isset($_GET['field']) && $_GET['field'] === 'organisation.employees.extra_fields'));
	if (!$peopleEmbed && !$peopleFields && $_SERVER['REQUEST_METHOD'] === 'GET') {
		$peopleTarget = settings_people_list_target($_GET);
		if ($peopleTarget !== '') {
			settings_people_nav_drop();
			ob_end_clean();
			header('Location: ' . $peopleTarget);
			exit;
		}
	}
	if ($peopleEmbed) {
		if (!preg_match('/^emp_[1-9][0-9]{0,9}\z/', $item)) {
			$item = ''; // only an employee's card is embedded; anything else tells the card it is gone
		}
		header("Content-Security-Policy: frame-ancestors 'self'");
		$selfUrl .= '&embed=person&popup=1';
		$section['embed'] = true;
	} elseif ($peopleFields) {
		$selfUrl .= '&sub=general';
		$section += array('only_sub' => 'general', 'hub_at' => 'ekstra_felter', 'page_label' => 6611, 'page_lead' => '', 'no_add' => true);
	} else {
		$section += array('only_sub' => 'employees', 'add_label' => '7765|Tilføj person');
	}
}
$backUrl = $selfUrl . ($item !== '' ? '&item=' . rawurlencode($item) : '');

$state = array('errors' => array(), 'posted' => null, 'conflict' => null, 'flash' => array());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!isset($_POST['csrf_token']) || !hash_equals((string) $csrfToken, (string) $_POST['csrf_token'])) {
		audit_log('csrf', 'settingsSection.php?s=' . $sectionId);
		ob_end_clean();
		header('Location: ' . $selfUrl . '&err=csrf');
		exit;
	}
	require_permission($permission, 'write');
	$action = isset($_POST['action']) ? (string) $_POST['action'] : 'save';

	if ($action === 'revert') {
		$reverted = '&reverted=1';
		$entry = SettingsService::historyEntry(isset($_POST['entry']) ? (int) $_POST['entry'] : 0);
		if ($entry && $entry['section'] === $sectionId && isset($defs[$entry['setting_key']]) && !SettingsService::historyMasked($defs[$entry['setting_key']]) && st_field_access($defs[$entry['setting_key']]) === 'write') {
			// Through the normal save: visibility, locks, validation and the follow-ups apply as for Gem. A value that was not set
			// was read as the default, so that is what comes back.
			$revDef = $defs[$entry['setting_key']];
			$revRaw = (string) $entry['old_value'];
			if ($revRaw === '' && array_key_exists('default', $revDef)) {
				$revRaw = st_default_raw($revDef);
			}
			$revState = settings_section_save($sectionId, array($entry['setting_key'] => $revDef), array('f' => array($entry['setting_key'] => st_form_value($revDef, $revRaw)), 'version' => SettingsService::version($sectionId)), true, 'setting.reverted');
			if ($revState['errors']) {
				// A text id, or a text key (Omgående bogføring while invoices wait for Hent ordrer).
				$_SESSION['settings_error'] = st_txt(reset($revState['errors']));
				$reverted = '';
			}
		}
		ob_end_clean();
		header('Location: ' . $backUrl . $reverted . '#' . ($entry ? rawurlencode((string) $entry['setting_key']) : ''));
		exit;
	}

	if ($action === 'run') {
		$key = isset($_POST['key']) ? (string) $_POST['key'] : '';
		$target = $backUrl;
		if (isset($defs[$key]) && !empty($defs[$key]['danger_zone']) && !settings_verify_password(isset($_POST['password']) ? (string) $_POST['password'] : '')) {
			audit_log('setting.action_refused', 'password', 'indstilling', $key);
			$_SESSION['settings_error'] = st_txt(6545);
			ob_end_clean();
			header('Location: ' . $backUrl);
			exit;
		}
		if (isset($defs[$key]) && $defs[$key]['type'] === 'action' && st_visible($defs[$key], array()) && st_field_access($defs[$key]) === 'write') {
			// Till and price-list row actions write their own entry with before/after.
			if (!in_array(isset($defs[$key]['run']) ? $defs[$key]['run'] : '', array('till_add', 'till_remove', 'pricelist_create', 'pricelist_delete', 'card_add', 'card_up', 'card_down', 'card_remove', 'pickup_add', 'pickup_delete', 'gdpr_delete_inactive', 'employee_add', 'employee_up', 'employee_down', 'employee_delete', 'ledger_delete'), true)) {
				audit_log('setting.action', '', 'indstilling', $key);
			}
			$GLOBALS['settings_action_inputs'] = array();
			foreach (isset($defs[$key]['inputs']) ? array_keys($defs[$key]['inputs']) : array() as $in) {
				$GLOBALS['settings_action_inputs'][$in] = !empty($_POST['opt'][$in]);
			}
			// "Tilføj person" (usersRoles.php): the add action with the name, initials and e-mail of the dialog.
			$peopleAdd = ($sectionId === 'organisation.employees' && $key === 'organisation.employees.add' && !empty($_POST['people']));
			if ($peopleAdd) {
				$GLOBALS['settings_action_person'] = settings_people_person_input(isset($_POST['person']) && is_array($_POST['person']) ? $_POST['person'] : array());
			}
			$target = settings_run_action($defs[$key], $backUrl);
			if ($peopleAdd) {
				$target = settings_people_after_add($target, isset($_POST['then']) ? (string) $_POST['then'] : '');
			}
		}
		if ($peopleEmbed && strpos($target, 'settingsSection.php?s=organisation.employees') === 0 && strpos($target, 'embed=') === false) {
			$target .= '&embed=person&popup=1'; // move, delete or a refused delete: the card's Stamdata tab stays embedded
		}
		ob_end_clean();
		header('Location: ' . $target);
		exit;
	}

	if ($isRows && $action === 'row_action') {
		$tableId = isset($_POST['table']) ? (string) $_POST['table'] : '';
		$name = isset($_POST['value']) ? (string) $_POST['value'] : '';
		$target = $backUrl;
		if (isset($tables[$tableId]['row_actions'][$name])) {
			$t = $tables[$tableId];
			$rows = settings_rows_load($t, $year);
			$rid = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
			if (!empty($t['row_actions'][$name]['danger_zone']) && !settings_verify_password(isset($_POST['password']) ? (string) $_POST['password'] : '')) {
				audit_log('setting.action_refused', 'password', 'indstilling', $sectionId . '.' . $tableId . '.' . $name);
				$_SESSION['settings_error'] = st_txt(6545);
			} elseif (isset($rows[$rid])) {
				$GLOBALS['settings_row_action_arg'] = isset($_POST['arg']) ? trim((string) $_POST['arg']) : '';
				$res = settings_rows_row_action($sectionId, $tableId, $t, $rows[$rid], $name);
				$_SESSION['settings_flash'] = $res['flash'];
				if (!empty($res['reload_shell'])) {
					$_SESSION['settings_reload_shell'] = 1;
				}
			}
		}
		ob_end_clean();
		header('Location: ' . $target);
		exit;
	}

	if ($isRows && $action === 'row_create') {
		$tableId = isset($_POST['table']) ? (string) $_POST['table'] : '';
		$target = $backUrl . '#create';
		if (isset($tables[$tableId]) && $tables[$tableId]['create'] !== null) {
			$res = settings_rows_create_submit((string) $tables[$tableId]['create'], $_POST);
			$_SESSION['settings_flash'] = $res['flash'];
			if ($res['redirect'] !== '') {
				$target = $res['redirect'];
			}
		}
		ob_end_clean();
		header('Location: ' . $target);
		exit;
	}

	if ($isRows && in_array($action, array('row_delete', 'row_inactive', 'row_copy_year'), true)) {
		$tableId = isset($_POST['table']) ? (string) $_POST['table'] : '';
		if (isset($tables[$tableId])) {
			if ($action === 'row_delete') {
				$flash = settings_rows_delete($sectionId, $tableId, $tables[$tableId], (int) $_POST['id'], $year);
			} elseif ($action === 'row_inactive') {
				$to = !empty($_POST['value']);
				$flash = settings_rows_set_inactive($sectionId, $tableId, $tables[$tableId], (int) $_POST['id'], $to, $year);
				if ($flash[0] === 'ok') {
					// "Fortryd" in the flash flips it back (spec §8.12 soft delete with undo).
					$flash[] = array('table' => $tableId, 'id' => (int) $_POST['id'], 'value' => $to ? '0' : '1');
				}
			} else {
				$fromYear = isset($_POST['from_year']) ? (int) $_POST['from_year'] : 0;
				$fyExists = $fromYear > 0 && db_fetch_array(db_select("select id from grupper where art = 'RA' and " . db_cast('kodenr', 'text') . " = '$fromYear'", __FILE__ . " linje " . __LINE__));
				if (!$fyExists || $fromYear === (int) $year) {
					$flash = array('err', st_txt(5719));
				} else {
					$flash = settings_rows_copy_year($sectionId, $tableId, $tables[$tableId], $fromYear, (int) $year);
				}
			}
			$_SESSION['settings_flash'] = $flash;
		}
		ob_end_clean();
		header('Location: ' . $backUrl);
		exit;
	}

	// Rows are checked before anything is written, so a wrong cell leaves the fields unsaved too (spec §7.3).
	$rowsState = $isRows ? settings_rows_save($sectionId, $tables, $_POST, $year, true) : array('errors' => array(), 'posted' => array(), 'flash' => array(), 'confirm' => array());
	if (!$rowsState['errors'] && !empty($rowsState['confirm']) && empty($_POST['confirmed'])) {
		// Nothing is written until the amounts the save would post have been seen and confirmed.
		$state = array('errors' => array(), 'posted' => (isset($_POST['f']) && is_array($_POST['f'])) ? $_POST['f'] : array(), 'conflict' => null, 'flash' => array(), 'confirm' => $rowsState['confirm']);
	} elseif ($rowsState['errors']) {
		// Validate the fields too, so all errors show at once, but write nothing (dry run).
		$state = settings_section_save($sectionId, $defs, $_POST + array('f' => array()), false);
		$state['errors'] = $rowsState['errors'];
	} else {
		$state = settings_section_save($sectionId, $defs, $_POST);
		if (!$state['errors'] && !$state['conflict'] && $isRows) {
			$rowsState = settings_rows_save($sectionId, $tables, $_POST, $year, false);
		}
	}
	$state['rows_posted'] = $rowsState['posted'];
	if (!$state['errors'] && !$state['conflict'] && empty($state['confirm'])) {
		ob_end_clean();
		header('Location: ' . $backUrl . '&saved=' . date('Hi'));
		exit;
	}
}

if (!empty($_SESSION['settings_reload_shell']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
	// A new active fiscal year: the shell draws the year in the top bar, so it reloads (with this page in its hash).
	unset($_SESSION['settings_reload_shell']);
	ob_end_clean();
	echo '<!doctype html><script>if (window.top !== window) { window.top.location.reload(); } else { window.location.reload(); }</script>';
	exit;
}
$settingsRowsContext = array('tables' => $tables, 'year' => $year, 'years' => $years);
settings_section_view($sectionId, $section, $defs, $state, $canWrite, $csrfToken, $selfUrl, $item);

// ---------------------------------------------------------------- controller

/**
 * Validate everything first; save only when nothing is wrong and nobody else saved in between.
 *
 * @param array<string, array<string, mixed>> $defs
 * @return array{errors: array<string, int|string>, posted: array<string, string>, conflict: array<string, mixed>|null, flash: array<int, mixed>}
 */
function settings_section_save(string $sectionId, array $defs, array $post, bool $write = true, string $handling = 'setting.changed'): array
{
	$posted = array();
	$originals = array();
	foreach ((isset($post['f']) && is_array($post['f'])) ? $post['f'] : array() as $key => $value) {
		if (isset($defs[$key]) && is_string($value)) {
			$posted[$key] = $value;
		}
	}
	foreach ((isset($post['o']) && is_array($post['o'])) ? $post['o'] : array() as $key => $value) {
		if (isset($defs[$key]) && is_string($value)) {
			$originals[$key] = $value;
		}
	}
	// By left empty next to a Postnr. is filled in before the comparison below, so it is saved even when it was empty already.
	$posted = st_fill_city_from_zip($defs, $posted);

	// Only fields that were rendered, may be changed and are visible take part (P6, R17).
	$errors = array();
	$toSave = array();
	$wanted = array();
	foreach ($defs as $key => $def) {
		if (in_array($def['type'], array('action', 'info', 'link', 'mini'), true) || !isset($posted[$key]) || st_locked($def, null, trim((string) $posted[$key])) || !st_visible($def, $posted) || st_field_access($def) !== 'write') {
			continue;
		}
		// An empty secret keeps the stored one; a control character alone is refused below (SST-1052).
		if ($def['type'] === 'secret' && trim($posted[$key]) === '' && !st_refuses_control_chars($def, $posted[$key])) {
			continue;
		}
		$res = st_posted_to_raw($def, $posted[$key], $posted);
		$unchanged = (st_current_form_value($def) === trim($posted[$key]));
		if ($res['error'] !== null) {
			// A value that was already stored and is left untouched is not this user's error.
			// A control character is, even when the rest matches the stored value (SST-1052).
			if (!$unchanged || (is_array($def['validate']) && $def['validate'][0] === 'requires') || st_refuses_control_chars($def, $posted[$key])) {
				$errors[$key] = $res['error'];
			}
			continue;
		}
		if (!$unchanged) {
			$toSave[$key] = $res['raw'];
			$wanted[$key] = trim($posted[$key]);
		}
	}

	$conflict = null;
	$version = isset($post['version']) ? (int) $post['version'] : 0;
	$currentVersion = SettingsService::version($sectionId);
	if ($currentVersion > $version) {
		$latest = SettingsService::history($sectionId, 1);
		$mine = array();
		foreach ($posted as $key => $value) {
			if (isset($originals[$key]) && trim($value) !== trim($originals[$key])) {
				$mine[$key] = $value;
			}
		}
		$conflict = array('by' => $latest ? (string) $latest[0]['brugernavn'] : '', 'at' => $latest ? (string) $latest[0]['tidspunkt'] : '', 'mine' => $mine);
	}

	if ($write && !$errors && !$conflict && $toSave) {
		// A stored value without a row is created under a named lock that holds until the commit, so a save at the same time
		// adds its part to that row (F1r3); that includes a grupper row a setting of its own creates (DIV/3 box4
		// Hurtigfakturering next to box5). The lock is taken before the transaction, so once it is given, the transaction
		// sees the row the other save created, also under repeatable read.
		if (!SettingsService::lockCreationBeforeSave(array_keys($toSave))) {
			SettingsService::releaseLocks();
			return array('errors' => array_fill_keys(array_keys($toSave), 'settings.save.lock_failed'), 'posted' => $posted, 'conflict' => null, 'flash' => array());
		}
		transaktion('begin');
		// Settings that share one stored value (composites, such as DIV/3 box5 "<sales>;<purchases>") are read again under a
		// row lock, and the lock rules decide on what is stored now: the other setting may have been saved since this page
		// read the row. The checks above read the row as it was then (p1-settings-posting-F1).
		if (!SettingsService::lockForSave(array_keys($toSave))) {
			// A row was not read under its lock (lock wait timeout, deadlock): nothing is written.
			transaktion('rollback');
			SettingsService::releaseLocks();
			return array('errors' => array_fill_keys(array_keys($toSave), 'settings.save.lock_failed'), 'posted' => $posted, 'conflict' => null, 'flash' => array());
		}
		foreach ($toSave as $key => $raw) {
			if (st_locked($defs[$key], null, $wanted[$key])) {
				unset($toSave[$key]);
				continue;
			}
			// Omgående bogføring: the other setting may have been switched on since, so waiting invoices of its kind count now.
			$hentFirst = st_hent_first_error($defs[$key], $wanted[$key]);
			if ($hentFirst !== null) {
				$errors[$key] = $hentFirst;
			}
		}
		if ($errors) {
			// Nothing is written, as when the checks above refuse a field.
			transaktion('rollback');
			SettingsService::releaseLocks();
			return array('errors' => $errors, 'posted' => $posted, 'conflict' => null, 'flash' => array());
		}
		foreach ($toSave as $key => $raw) {
			SettingsService::saveRaw($key, $raw, null, $handling);
		}
		if (SettingsService::lockFailed()) {
			// saveRaw() reads a composite again under its lock; when that read failed, it wrote nothing, and nothing else stays.
			transaktion('rollback');
			SettingsService::releaseLocks();
			return array('errors' => array_fill_keys(array_keys($toSave), 'settings.save.lock_failed'), 'posted' => $posted, 'conflict' => null, 'flash' => array());
		}
		transaktion('commit');
		SettingsService::releaseLocks();
		foreach ($toSave as $key => $raw) {
			if (!empty($defs[$key]['on_save'])) {
				settings_after_save($defs[$key], $raw);
			}
		}
		settings_after_section_save();
	}
	return array('errors' => $errors, 'posted' => $posted, 'conflict' => $conflict, 'flash' => array());
}

// ---------------------------------------------------------------- view

/**
 * @param array<string, mixed>                 $section
 * @param array<string, array<string, mixed>> $defs
 * @param array<string, mixed>                 $state
 */
function settings_section_view(string $sectionId, array $section, array $defs, array $state, bool $canWrite, string $csrfToken, string $selfUrl, string $item = ''): void
{
	global $sprog_id, $regnskab, $buttonColor, $buttonTxtColor;
	$sprogId = (int) $sprog_id;
	$charset = st_charset();
	$groups = getSettingsGroups();
	$group = $groups[$section['group']];
	$accent = !empty($buttonColor) ? $buttonColor : '#114691';
	$accentTxt = !empty($buttonTxtColor) ? $buttonTxtColor : '#ffffff';

	// Form values: stored values, or after a refused save what the user typed.
	$values = array();
	$originals = array();
	foreach ($defs as $key => $def) {
		if (in_array($def['type'], array('action', 'info', 'link', 'mini'), true)) {
			continue;
		}
		$stored = st_current_form_value($def);
		$values[$key] = $stored;
		$originals[$key] = $stored;
		if ($state['conflict']) {
			if (isset($state['conflict']['mine'][$key])) {
				$values[$key] = $state['conflict']['mine'][$key];
			}
		} elseif ($state['errors'] && isset($state['posted'][$key])) {
			$values[$key] = $state['posted'][$key];
		}
	}

	$flash = array();
	if (isset($_GET['err']) && $_GET['err'] === 'csrf') {
		$flash[] = array('err', st_txt(5754));
	}
	if ($state['errors']) {
		$flash[] = array('err', st_txt(5731));
	}
	if ($state['conflict']) {
		$when = $state['conflict']['at'] !== '' ? st_local_time($state['conflict']['at'], 'H:i') : '';
		$flash[] = array('warn', $state['conflict']['by'] . ' ' . st_txt(5728) . ' ' . $when . '. ' . st_txt(5744));
	}
	if (!empty($_GET['reverted'])) {
		$flash[] = array('ok', st_txt(5752));
	}
	if (isset($_GET['converted'])) {
		$flash[] = array('ok', sprintf(st_txt(6013), (int) $_GET['converted']));
	}
	if (!empty($_GET['newkey']) && !empty($_SESSION['settings_newkey'])) {
		// The new API key is shown this once and then forgotten (P8).
		$flash[] = array('key', $_SESSION['settings_newkey']);
		unset($_SESSION['settings_newkey']);
	}
	if (isset($_GET['ftp'])) {
		if ($_GET['ftp'] === 'ok') {
			$flash[] = array('ok', st_txt(6212));
		} elseif ($_GET['ftp'] === 'folder') {
			// SST-1052: a stored folder holds a character the voucher transfers refuse; named by the two folder labels.
			$flash[] = array('err', st_txt(5211) . ': ' . st_txt(1350) . ' / ' . st_txt(1351));
		} else {
			$flash[] = array('err', st_txt(6213));
		}
	}
	if (isset($_GET['qr'])) {
		$flash[] = array('ok', sprintf(st_txt(6133), (int) $_GET['qr']));
	}
	if (isset($_GET['webhook'])) {
		$flash[] = ($_GET['webhook'] === 'ok') ? array('ok', st_txt(6131)) : array('err', st_txt(6132));
	}
	if (!empty($_SESSION['settings_flash']) && is_array($_SESSION['settings_flash'])) {
		$flash[] = $_SESSION['settings_flash'];
		unset($_SESSION['settings_flash']);
	}
	if (!empty($_SESSION['settings_error'])) {
		$flash[] = array('err', (string) $_SESSION['settings_error']);
		unset($_SESSION['settings_error']);
	}
	if ($sectionId === 'company.fiscal_years') {
		// SST-1005: a transfer into a later year's opening balances that could not be made (the old year list's red line).
		include_once(__DIR__ . '/../includes/updateFollowingOpeningBalances.php');
		$openingStop = followingOpeningBalanceStop();
		if ($openingStop) {
			$flash[] = array('err', html_entity_decode(followingOpeningBalanceStopText($openingStop, $sprogId), ENT_QUOTES | ENT_HTML5, $charset));
		}
	}
	if (!$canWrite) {
		$flash[] = array('info', st_txt(5755));
	}
	if (isset($_GET['saved']) && preg_match('/^[0-9]{4}$/', (string) $_GET['saved'])) {
		$flash[] = array('ok', st_txt(5709) . ' ' . substr($_GET['saved'], 0, 2) . ':' . substr($_GET['saved'], 2));
	}
	$moved = isset($_GET['moved']) ? (string) $_GET['moved'] : '';
	$movedText = '';
	if ($moved !== '' && isset($section['old'][$moved])) {
		$movedText = st_txt(5720) . ' ' . settings_legacy_text($section['old'][$moved], $sprogId) . '. ' . st_txt(5721);
	}

	$menu = settings_hub_menu($sprogId, isset($section['hub_at']) ? (string) $section['hub_at'] : $sectionId);
	$history = SettingsService::history($sectionId, 20);
	$setAt = SettingsService::lastChanged($sectionId);
	$version = SettingsService::version($sectionId);
	$config = array(
		'unsavedN' => st_txt(6043), 'unsaved1' => st_txt(6044),
		'copied' => st_txt(5718), 'notFound' => st_txt(5719), 'cancel' => st_txt(5), 'lookupUrl' => 'settingsLookup.php',
		'restoreTitle' => st_txt(5747), 'restoreBody' => st_txt(5748), 'restoreVerb' => st_txt(5711),
	);
	foreach ($config as $k => $v) {
		$config[$k] = mb_convert_encoding($v, 'UTF-8', $charset);
	}
	if (!empty($section['kind']) && $section['kind'] === 'rows') {
		global $settingsRowsContext;
		settings_rows_render(array(
			'sectionId' => $sectionId, 'section' => $section, 'defs' => $defs, 'state' => $state, 'canWrite' => $canWrite,
			'csrfToken' => $csrfToken, 'selfUrl' => $selfUrl, 'values' => $values, 'originals' => $originals, 'flash' => $flash,
			'movedText' => $movedText, 'menu' => $menu, 'version' => $version, 'config' => $config, 'accent' => $accent,
			'accentTxt' => $accentTxt, 'group' => $group, 'sprogId' => $sprogId, 'charset' => $charset,
			'tables' => $settingsRowsContext['tables'], 'year' => $settingsRowsContext['year'], 'years' => $settingsRowsContext['years'],
			'rowsPosted' => isset($state['rows_posted']) ? $state['rows_posted'] : array(),
			'confirm' => isset($state['confirm']) ? $state['confirm'] : array(),
		));
		return;
	}
	if (!empty($section['kind']) && $section['kind'] === 'list') {
		settings_list_render(array(
			'sectionId' => $sectionId, 'section' => $section, 'defs' => $defs, 'state' => $state, 'canWrite' => $canWrite,
			'csrfToken' => $csrfToken, 'selfUrl' => $selfUrl, 'values' => $values, 'originals' => $originals, 'flash' => $flash,
			'movedText' => $movedText, 'menu' => $menu, 'version' => $version, 'config' => $config, 'accent' => $accent,
			'accentTxt' => $accentTxt, 'group' => $group, 'sprogId' => $sprogId, 'charset' => $charset, 'item' => $item,
		));
		return;
	}
	?>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<script>document.title = <?= json_encode(mb_convert_encoding(st_txt($section['label']), 'UTF-8', $charset)) ?>;</script>
<?= settings_breadcrumb_script(settings_breadcrumb((string) $section['group'], st_txt($section['label']), $sprogId), $charset, isset($section['return_to']) ? (string) $section['return_to'] : '', isset($section['return_label']) ? (string) $section['return_label'] : '') ?>
<div class="sk st-page" style="<?= st_h(st_accent_style((string) $accent, (string) $accentTxt)) ?>">
  <a class="st-skip" href="#st-form"><?= st_t(5751) ?></a>
  <section class="st-phead">
    <div>
      <?= settings_back_button($section['return_to'] !== '' ? '..' . $section['return_to'] : '') ?>
      <h1><?= st_t($section['label']) ?><?= st_section_help($section) ?></h1>
      <p class="st-lead"><?= st_t(5706) ?> <?= st_h(st_company()) ?>.</p>
    </div>
  </section>

	<?php if ($movedText !== '' || $flash) { ?>
  <div class="st-notes">
		<?php if ($movedText !== '') { ?>
    <div class="st-toast" role="status"><i class="st-dotw st-dot-acc" aria-hidden="true"></i><span><?= st_h($movedText) ?> <a href="settingsMoved.php"><?= st_t(5722) ?></a></span><button type="button" class="st-toast-close" aria-label="<?= st_t(2172) ?>" data-dismiss><i class='bx bx-x'></i></button></div>
		<?php } ?>
		<?php foreach ($flash as $f) { ?>
		<?php if ($f[0] === 'key') { ?>
    <div class="st-flash st-flash-ok st-flash-key" role="status"><i class='bx bx-key' aria-hidden="true"></i><span><b><?= st_t(6129) ?>:</b> <code><?= st_h($f[1]) ?></code><br><?= st_t(6130) ?></span></div>
		<?php continue; } ?>
    <div class="st-flash st-flash-<?= $f[0] ?>" role="<?= $f[0] === 'err' ? 'alert' : 'status' ?>"><?php if ($f[0] === 'info') { ?><i class='bx bx-lock-alt' aria-hidden="true"></i><?php } else { ?><i class="st-dotw st-dot-<?= $f[0] ?>" aria-hidden="true"></i><?php } ?><span><?= st_h($f[1]) ?></span></div>
		<?php } ?>
  </div>
	<?php } ?>

  <div class="st-layout">
    <?= settings_menu_html($menu, $sprogId, array('dot' => true, 'label' => st_txt($section['label']))) ?>

    <form class="st-form" id="st-form" method="post" action="<?= st_h($selfUrl) ?>" autocomplete="off" novalidate>
      <input type="hidden" name="csrf_token" value="<?= st_h($csrfToken) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="version" value="<?= (int) $version ?>">

		<?php if ($state['errors']) { ?>
      <ul class="st-errorlist" aria-label="<?= st_t(5731) ?>">
			<?php foreach ($state['errors'] as $key => $textId) { ?>
        <li><a href="#<?= st_h($key) ?>"><?= st_t($defs[$key]['label']) ?>: <?= st_t($textId) ?></a></li>
			<?php } ?>
      </ul>
		<?php } ?>

		<?php
		$actions = array();
		$danger = array();
		foreach ($section['subsections'] as $sub => $subLabel) {
			$fields = array();
			foreach ($defs as $key => $def) {
				if ($def['sub'] !== $sub) {
					continue;
				}
				if ($def['type'] === 'action') {
					if (!empty($def['danger'])) {
						$danger[$key] = $def;
					} else {
						$actions[$key] = $def;
					}
					continue;
				}
				if ($def['visible_if'] && $def['visible_if'][0] === 'module' && !st_visible($def, $values)) {
					continue;
				}
				$fields[$key] = $def;
			}
			if (!$fields) {
				continue;
			}
			// A sub-section whose fields are all hidden (dependents of a switch that is off) is hidden with them.
			$anyVisible = false;
			foreach ($fields as $key => $def) {
				if (st_visible($def, $values)) {
					$anyVisible = true;
					break;
				}
			}
			?>
      <section class="st-sect" id="sub-<?= st_h($sub) ?>"<?= $anyVisible ? '' : ' hidden' ?>>
        <h2><?= st_t($subLabel) ?></h2>
			<?php if (isset($section['sub_help'][$sub])) { ?>
        <p><?= st_t($section['sub_help'][$sub]) ?></p>
			<?php } ?>
        <div class="st-card">
			<?php $lastGroup = null; foreach ($fields as $key => $def) {
				// A run of fields can carry a heading ("Rykker 1"), repeated per language when the fields are.
				$groupHeading = '';
				if (isset($def['group_label'])) {
					$g = sprintf(st_txt($def['group_label'][0]), $def['group_label'][1]) . (isset($def['label_suffix']) ? ' · ' . $def['label_suffix'] : '');
					if ($g !== $lastGroup) {
						$groupHeading = $g;
						$lastGroup = $g;
					}
				}
				st_render_field($def, array(
					'group_heading' => $groupHeading,
					'in_group'      => isset($def['group_label']),
					'set_at'        => isset($setAt[$key]) ? $setAt[$key] : '',
					'value'    => isset($values[$key]) ? $values[$key] : '',
					'original' => isset($originals[$key]) ? $originals[$key] : '',
					'error'    => isset($state['errors'][$key]) ? $state['errors'][$key] : null,
					'readonly' => !$canWrite,
					'locked'   => st_locked($def, isset($values[$key]) ? (string) $values[$key] : null),
					'visible'  => st_visible($def, $values),
					'mine'     => ($state['conflict'] && isset($state['conflict']['mine'][$key])),
				));
			} ?>
        </div>
      </section>
		<?php } ?>

		<?php if ($actions && $canWrite) { ?>
      <section class="st-sect" id="sub-actions">
        <h2><?= st_t(3285) ?></h2>
        <p><?= st_t(6047) ?></p>
        <div class="st-card">
			<?php foreach ($actions as $def) {
				st_render_action($def, $canWrite, st_visible($def, $values));
			} ?>
        </div>
      </section>
		<?php } ?>
		<?php if ($danger && $canWrite) { ?>
      <section class="st-sect st-sect-danger" id="sub-danger">
        <h2><?= st_t(6048) ?></h2>
        <div class="st-card st-card-danger">
			<?php foreach ($danger as $def) {
				st_render_action($def, $canWrite, st_visible($def, $values));
			} ?>
        </div>
      </section>
		<?php } ?>

		<?php if ($canWrite) { ?>
      <footer class="st-savebar" id="st-savebar" hidden>
        <div class="st-savebar-in">
          <span class="st-status"><i class="st-dotw st-dot-warn" aria-hidden="true"></i><span id="st-status" role="status"></span></span>
          <span class="st-savebar-btns">
            <kbd aria-hidden="true">Ctrl S</kbd>
            <button type="button" class="st-btn st-btn-quiet" id="st-undo" disabled><?= st_t(159) ?></button>
            <button type="submit" class="st-btn st-btn-primary" id="st-save"><?= st_t(6045) ?></button>
          </span>
        </div>
      </footer>
		<?php } ?>
    </form>

    <aside class="st-hist" aria-labelledby="st-hist-title">
      <h2 id="st-hist-title"><?= st_t(5710) ?></h2>
      <div class="st-card">
			<?php
			$shown = 0;
			foreach ($history as $row) {
				$key = (string) $row['setting_key'];
				if (!isset($defs[$key])) {
					continue;
				}
				$shown++;
				$def = $defs[$key];
				$secret = (SettingsService::historyMasked($def) || st_field_access($def) === 'none');
				$oldText = st_display_value($def, (string) $row['old_value']);
				?>
        <div class="st-h">
          <a class="st-h-field" href="#<?= st_h($key) ?>"><?= st_t($def['label']) ?></a>
          <span class="st-h-ch"><?php if ($secret) { ?><?= st_t(5713) ?><?php } else { ?><s><?= st_h($oldText) ?></s> → <?= st_h(st_display_value($def, (string) $row['new_value'])) ?><?php } ?></span>
          <span class="st-h-m"><span><?= st_h($row['brugernavn']) ?> · <?= st_h(st_local_time((string) $row['tidspunkt'], 'j/n H:i')) ?></span><?php if (!$secret && $canWrite && st_field_access($def) === 'write' && !st_locked($def, null, st_form_value($def, (string) $row['old_value']))) { ?><button type="button" class="st-tl" data-restore="<?= (int) $row['id'] ?>" data-value="<?= st_h($oldText) ?>"><?= st_t(5711) ?></button><?php } ?></span>
        </div>
			<?php } ?>
			<?php if (!$shown) { ?>
        <p class="st-h-empty"><?= st_t(5712) ?></p>
			<?php } ?>
			<?php if (function_exists('perm_can') && perm_can('settings.audit.read', 'read')) { ?>
        <div class="st-h-foot"><a class="st-tl" href="usersRoles.php?tab=log"><?= st_t(6046) ?></a></div>
			<?php } ?>
      </div>
    </aside>
  </div>

  <div class="st-backdrop" id="st-backdrop" hidden></div>
  <div class="st-dialog" id="st-dialog" role="dialog" aria-modal="true" aria-labelledby="st-dialog-title" hidden>
    <h3 id="st-dialog-title"></h3>
    <p id="st-dialog-body"></p>
    <form method="post" action="<?= st_h($selfUrl) ?>" id="st-dialog-form">
      <input type="hidden" name="csrf_token" value="<?= st_h($csrfToken) ?>">
      <input type="hidden" name="action" value="">
      <input type="hidden" name="key" value="">
      <input type="hidden" name="entry" value="">
      <div class="st-dialog-opts" id="st-dialog-opts" hidden></div>
      <label class="st-dialog-pw" id="st-dialog-pw" hidden><span><?= st_t(6546) ?></span><input class="st-input" type="password" name="password" autocomplete="current-password" aria-label="<?= st_t(6544) ?>"></label>
      <div class="st-dialog-btns">
        <button type="button" class="st-btn st-btn-quiet" id="st-dialog-cancel"><?= st_t(5) ?></button>
        <button type="submit" class="st-btn st-btn-primary" id="st-dialog-ok"></button>
      </div>
    </form>
  </div>
  <div class="st-snack" id="st-snack" role="status" hidden></div>
</div>
<script>window.SALDI_SETTINGS = <?= json_encode($config) ?>;</script>
<script src="../javascript/settingsSection.js?v=9"></script>
	<?php if (!empty($section['cvr_lookup']) && $canWrite) {
		// Stamdata: a CVR-nr. (or phone number) typed between *, + or / fills the company from cvrapi.dk, as on stamkort.php.
		// The lookup knows the fields by adresser's column names; cvrFeltNavne gives it their names in this form.
		$cvrNames = array();
		foreach ($section['cvr_lookup'] as $cvrName => $cvrKey) {
			$cvrNames[$cvrName] = 'f[' . $cvrKey . ']';
		}
		?>
<script>var cvrFeltNavne = <?= json_encode($cvrNames, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="../javascript/cvrapiopslag.js?v=20261105"></script>
	<?php } ?>
	<?php
}

/**
 * The sections of a group: generated ones first as registered, then the pages that have not
 * landed yet, so nothing of the group is out of reach from the tab list.
 *
 * @return array<int, array{id: string, label: string, url: string}>
 */
