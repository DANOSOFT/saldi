<?php
namespace Sst876DeliveryFixture;
// Copyright (c) 2026 Danosoft ApS
// 20261027 CDX/MJ SST-876 Execute the delivery page with transaction doubles to verify post-commit retries and rollback isolation.
// 20261028 CDX/MJ SST-876 Relocate this isolated fixture under the CI-discovered regression suite.
// 20261116 CL/MMR SD-827 Stubs order_lines_on_removed_warehouse(), which levering.php now calls first.
//                 No line is on a removed warehouse here, so the transaction order under test is unchanged.
//                 The bootstrap includes are also left out in their __DIR__ form.
// 20261115 CL/ASR Integration: strip the page's __DIR__-anchored includes as well as the relative ones (the owner's include-paths form).
require_once dirname(__DIR__, 5) . '/includes/std_func.php';
$events = array();
$depth = 0;
$result = 'OK';
$regnaar = 10; // online.php sets it on the real page
function session_start() { return true; }
function session_id() { return 'fixture'; }
function if_isset($value) { return $value; }
function transaktion($command) {
	$GLOBALS['events'][] = $command;
	$GLOBALS['depth'] += $command === 'begin' ? 1 : -1;
}
function levering(...$arguments) {
	$GLOBALS['events'][] = 'document';
	return $GLOBALS['result'];
}
function shopSyncDrainQueue() {
	if ($GLOBALS['depth'] !== 0) {
		throw new \RuntimeException('Backlog attempted before commit');
	}
	$GLOBALS['events'][] = 'backlog';
}
function shopSyncAlertFailedItems() { $GLOBALS['events'][] = 'warning'; }
function order_lines_on_removed_warehouse(...$arguments) { return array(); }
function shopSyncClearFailedItems() { $GLOBALS['events'][] = 'clear'; }
$src = file_get_contents(dirname(__DIR__, 5) . '/debitor/levering.php');
$src = preg_replace("/^[\\t ]*include(?:_once)?\\((?:\"\\.\\.\\/includes\\/[^\"\\n]+\"|__DIR__ \\. '\\/\\.\\.\\/includes\\/[^'\\n]+')\\);[\\t ]*$/m", '', $src);
$src = preg_replace("/^[\\t ]*include_once\\(__DIR__ \\. '\\/orderIncludes\\/[^'\\n]+'\\);[\\t ]*$/m", '', $src);
$src = substr($src, strlen('<?php'));
foreach (array('OK', 'Failed delivery') as $result) {
	$events = array();
	$depth = 0;
	$_GET = array('id' => 41, 'hurtigfakt' => '', 'genfakt' => '', 'pbs' => '', 'mail_fakt' => '', 'oioubl' => '');
	ob_start();
	try {
		eval('namespace Sst876DeliveryFixture;' . $src);
	} finally {
		$html = ob_get_clean();
	}
	$expected = $result === 'OK' ? array('begin', 'document', 'commit', 'backlog', 'warning')
		: array('begin', 'document', 'rollback', 'clear');
	if ($events !== $expected || $depth !== 0) {
		throw new \RuntimeException('Delivery transaction ordering differs: ' . json_encode($events));
	}
	if ($result === 'OK' && strpos($html, 'ordre.php?id=41') === false) {
		throw new \RuntimeException('The delivery redirect was lost');
	}
	echo 'PASS: ', $result === 'OK' ? 'Delivery commits before retries and warning' : 'Rolled-back delivery never drains retries or shows sync warnings', "\n";
}
