<?php
// tools/ci/check-skips.php - fail the CI job on a skipped test that is not
// on the allowlist below.
//
// Most DB-backed suites skip themselves when their settings are missing, and a
// skipped suite looks exactly like a passing one. Until 2026-10-28 the job ran
// without SALDI_CHAR_PGPASS, so every characterization suite skipped and seven
// of their tests had been failing unseen. This turns that state into a red job.
//
// Usage: php tools/ci/check-skips.php <phpunit --log-junit file>
//
// 20261119 CL/MMR SST-1017 Allow the Kassespor MySQL/MariaDB test to skip in CI, which has no MySQL server.
// 20261207 CL/LH Allow DbEscapeStringMysqlTest to skip: since master's Dockerfile installs mysqli (#1054) it no longer stands in for mysqli_real_escape_string() and needs a MySQL/MariaDB server, which CI has none of (review #1199, ZaynSaul).
// 20261209 CL/LH SST-1116: allow the POS cases that post a sale from before the active fiscal year to skip.
// 20261218 CL/MMR SD-916 Allow StatementInvoiceAttachmentsTest's unmakeable-subfolder case to skip as root, which ignores the folder's missing write access.
//
// Entries are Class::method for one test, or Class for a class skipped as a whole.
$allowed = [
	// The container runs as root, and root ignores directory permissions.
	'FileReservationTest::testReturnsNullForUnwritableDirectory',
	// Same reason: as root, chmod 0555 does not make the journal folder unwritable (SST-929).
	'JournalDocumentsDeleteRegressionTest::testDocumentInAFolderThatCanNotBeWrittenKeepsItsRow',
	// Same reason: as root, umask 0277 does not stop the statement's invoice subfolder from being made (SD-916).
	'StatementInvoiceAttachmentsTest::testInvoicesWhoseFolderCannotBeMadeAreNamedAndTheRunGoesOn',
	// CI has no MySQL/MariaDB server; the test runs where SALDI_TEST_MYSQL_SOCKET points at one (SST-1017).
	'KassesporSetCostTest::testSetHeadIsMatchedAsPhpDoesOnMysqlPadSpace',
	// Same reason, since mysqli is in the image (#1054): the test runs where SALDI_CHAR_MYSQL_HOST, _USER and _PASS name a server.
	'DbEscapeStringMysqlTest::test_escapes_on_the_mysqli_connection_db_connect_opened',	// SST-1116: the POS day close no longer posts sales from before the active fiscal year; these cases need it back.
	'PosTenderDayCloseTest::testWithoutASideskiftAccountASaleFromBeforeTheYearSwitchMovesTheOpeningByTheChange',
	'PosTenderDayCloseTest::testWithoutAnAccountForLastYearsResultASaleFromBeforeTheYearSwitchIsPostedAndListedForTheBookkeeper',
	'PosTenderDayCloseTest::testASideskiftAccountWhoseOverforTilIsNotInTheActiveYearsChartLetsTheCountThroughWithAWarning',
	'PosTenderDayCloseTest::testAStatusAccountThatCannotBeCarriedToTheActiveYearStopsTheCount',
	'PosTenderDayCloseTest::testACommissionAccountOnlyInTheActiveYearsChartStopsTheCountOfASaleFromBeforeTheYearSwitch',
	'PosTenderDayCloseTest::testASalesAccountOnlyInTheActiveYearsChartStopsTheCountOfASaleFromBeforeTheYearSwitch',
	'PosTenderDayCloseTest::testTheCommissionOfASaleFromBeforeTheYearSwitchIsMovedInItsOwnFiscalYear',
	'PosTenderDayCloseTest::testEuroCashOnASaleFromBeforeTheYearSwitchIsCountedAndPostedAsEuro',
	'PosTenderDayCloseTest::testAnEarlierYearsTillAccountThatTheCarryDoesNotTakeToTheTillsAccountIsListedForTheBookkeeper',
	'PosTenderDayCloseTest::testAJournalCarryIntoLastYearWaitsForTheDayClosesCarryAndKeepsIt',
	'PosTenderDayCloseTest::testADayCloseStartedWhileAJournalIntoLastYearCommitsWaitsForItAndPostsOnTopOfIt',
	'PosTenderDayCloseTest::testADayCloseWaitingForTheJournalPageIntoLastYearGetsTheLockOnlyAfterThePagesRecalculationsOfThatYear',
	'PosTenderDayCloseTest::testADayCloseWhileANewFiscalYearIsCreatedCarriesItsSaleIntoTheNewYearToo',
	'PosTenderDayCloseTest::testACarryThatReadsFromASnapshotAndWaitedForAnotherSessionsCarryIsRefused',
	'PosTenderDayCloseTest::testAJournalThatDeadlocksWithADayCloseHoldingTheCarrysLockIsRolledBackWithAMessage',
	'PosTenderDayCloseTest::testANewFiscalYearWhoseCarryLockIsRefusedCreatesNothingAndSaysSo',
	'PosTenderDayCloseTest::testASaleFromLastYearThatComesAfterTheClosesCheckIsNotCarriedWithoutTheLock',
	'PosTenderDayCloseTest::testAPostingIntoTheActiveYearDuringACloseThatCarriesALastYearSaleAsksTheClerkToApproveAgain',
	'CommissionYearConfigTest::testTheCommissionOfASaleFromBeforeTheYearSwitchIsMovedWithThatYearsItemGroup',
	'CommissionYearConfigTest::testWithoutARowOfItsOwnAnEarlierYearComesBeforeALaterYear',
];

$file = $argv[1] ?? '';
if ($file === '' || !is_readable($file)) {
	fwrite(STDERR, "check-skips: cannot read the JUnit file '$file'\n");
	exit(2);
}
$xml = simplexml_load_file($file);
if ($xml === false) {
	fwrite(STDERR, "check-skips: $file is not valid XML\n");
	exit(2);
}

// A report with no test cases means discovery ran nothing; that is not a pass.
$cases = count($xml->xpath('//testcase'));
if ($cases === 0) {
	fwrite(STDERR, "check-skips: $file has no test cases\n");
	exit(1);
}

$skipped = 0;
$unexpected = [];
foreach ($xml->xpath('//testcase[skipped]') as $case) {
	$skipped++;
	$name = (string) $case['class'] . '::' . (string) $case['name'];
	// A data-provider case is named "<method> with data set <name>".
	$method = preg_replace('/ with data set .*$/', '', $name);
	if (!in_array($method, $allowed, true)) {
		$unexpected[] = "$name ({$case['file']})";
	}
}

// A class whose setUpBeforeClass() skips (CharacterizationTestCase does this when
// SALDI_CHAR_PGPASS is missing) gets no <testcase> elements, so the loop above never
// sees its tests. PHPUnit 11 also never closes that class's <testsuite> properly: it
// has no tests="" count, and in a full run the next classes' test cases end up nested
// inside it. The missing count is the reliable sign; every class that ran has one.
foreach ($xml->xpath('//testsuite[@file][not(@tests)]') as $suite) {
	$class = (string) $suite['name'];
	if (!in_array($class, $allowed, true)) {
		$unexpected[] = "$class, the whole class ({$suite['file']})";
	}
}

if ($unexpected) {
	fwrite(STDERR, count($unexpected) . " test(s) skipped that are expected to run:\n");
	foreach ($unexpected as $line) {
		fwrite(STDERR, "  $line\n");
	}
	fwrite(STDERR, "Pass the settings they need in .github/workflows/tests.yml, or add them to the allowlist in tools/ci/check-skips.php with the reason.\n");
	exit(1);
}
echo "check-skips: $cases tests, $skipped skipped, all on the allowlist\n";
