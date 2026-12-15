<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- systemdata/remoteSupport.php --- ver 5.1.1 --- 2026.12.15 ---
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
// 20261215 CL/MMR Fjernsupport (SaldiDesk), opened from the user menu in the top bar.
//                 The customer gets SaldiDesk (a RustDesk client), opens it through the rustdesk:// link and gives Saldi support the ID and password it shows.
//                 Nothing is stored: the page only explains the steps and links to the program.

/**
 * Injected by ../includes/connect.php and ../includes/online.php, included below:
 * @var int    $sprog_id
 * @var string $db_encode
 */

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}
$s_id = session_id();

$title = "Fjernsupport";
$css = "";
$permission_key = 'any';

include(__DIR__ . "/../includes/connect.php");
include(__DIR__ . "/../includes/online.php");
include(__DIR__ . "/../includes/std_func.php");

// Where the customer downloads SaldiDesk: RustDesk's own download page until Danosoft hosts its own SaldiDesk build (SD-884).
$saldiDeskDownloadUrl = 'https://rustdesk.com/download';

$charset = ($db_encode === 'UTF8') ? 'UTF-8' : 'ISO-8859-1';
$h = function ($s) use ($charset): string {
	return htmlspecialchars((string) $s, ENT_QUOTES, $charset);
};
$t = function (string $text) use ($sprog_id, $h): string {
	return $h(findtekst($text, (int) $sprog_id));
};
$steps = array(
	array('icon' => 'bx-download', 'title' => '8534|Hent og installér SaldiDesk', 'text' => '8535|Kun første gang. Har du allerede SaldiDesk på computeren, så spring dette trin over.',
		'button' => '8536|Hent SaldiDesk', 'href' => $saldiDeskDownloadUrl, 'blank' => true),
	array('icon' => 'bx-desktop', 'title' => '8537|Åbn SaldiDesk', 'text' => '8538|Programmet viser dit ID og en adgangskode.',
		'button' => '8539|Åbn SaldiDesk', 'href' => 'rustdesk://', 'primary' => true),
	array('icon' => 'bx-phone', 'title' => '8540|Giv ID og adgangskode til Saldi-support', 'text' => '8541|Læs dem op for Saldi-support, fx i telefonen. Giv dem aldrig til andre.'),
	array('icon' => 'bx-x-circle', 'title' => '8542|Afbryd når I er færdige', 'text' => '8543|Du kan altid stoppe forbindelsen i SaldiDesk-vinduet. Så kan vi ikke længere se din skærm.'),
);
?>
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<link rel='stylesheet' href='../css/saldi-kit.css?v=20261114'>
<style>
.sk .rs-steps { max-width: 44rem; }
.sk .rs-num { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: 50%;
	background: var(--sk-row-sel); color: var(--sk-link); font-weight: 600; flex: none; }
.sk .rs-step { display: flex; gap: 12px; align-items: center; padding: 12px var(--sk-pad); border-top: 1px solid var(--sk-border); }
.sk .rs-step:first-of-type { border-top: 0; }
.sk .rs-tx { flex: 1; min-width: 0; }
.sk .rs-t { font-weight: 600; color: var(--sk-text); }
.sk .rs-d { color: var(--sk-text-2); font-size: var(--sk-fs-s); margin-top: 2px; }
</style>
<div class="sk sk-page">
  <header class="sk-head">
    <div class="sk-head-tx">
      <h1 class="sk-title"><i class='bx bx-support'></i> <?= $t('8532|Fjernsupport (SaldiDesk)') ?></h1>
      <p class="sk-lead"><?= $t('8533|Med SaldiDesk kan Saldi-support se din skærm og hjælpe dig. Vi kan kun forbinde, når du selv giver os dit ID og din adgangskode.') ?></p>
    </div>
  </header>
  <section class="sk-panel rs-steps">
    <?php foreach ($steps as $i => $s) { ?>
    <div class="rs-step">
      <span class="rs-num"><?= $i + 1 ?></span>
      <div class="rs-tx">
        <div class="rs-t"><?= $t($s['title']) ?></div>
        <div class="rs-d"><?= $t($s['text']) ?></div>
      </div>
      <?php if (isset($s['button'])) { ?>
      <a class="sk-btn<?= !empty($s['primary']) ? ' sk-btn-primary' : '' ?>" href="<?= $h($s['href']) ?>"<?= !empty($s['blank']) ? ' target="_blank" rel="noopener"' : '' ?>><i class='bx <?= $s['icon'] ?>'></i> <?= $t($s['button']) ?></a>
      <?php } ?>
    </div>
    <?php } ?>
  </section>
</div>
</body></html>
