<?php
// 20261110 CDX/NTR SST-980 Exercise malformed targets, stored authorization, lifecycle and safe controller writes.
// 20261125 CDX/NTR Rejection copies piecework lines only for stored piecework slip types.
// 20261210 CDX/NTR Cover saved hour types, case and task form values, and LATIN9 refusals.
// 20261210 CDX/NTR Cover large case numbers and refuse destinations that resolve after locking the slip.
// 20261211 CDX/NTR Cover read access after case deletion and blank-case saves.
//                  Cover signed case numbers, explicit zero, full-width slip numbers and failed rejection copies.
// 20261215 CDX/NTR Cover a failed rejection commit and refuse transfer when a Dyrtid roster changed.
// 20261217 CDX/NTR Exercise first saves and transfers after a concurrent login rename.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class WageSlipAccessTest extends TestCase {
	private function boot(array $changes = array()): void {
		require_once(__DIR__ . '/support/WageSlipHarness.php');
		require_once(__DIR__ . '/../../../includes/std_func.php');
		require_once(__DIR__ . '/../../../sager/loenIncludes/retLoen.php');
		WageSlipHarness::$slip = array_replace(array(
			'id' => 52, 'nummer' => 12, 'sag_id' => 7, 'opg_id' => 8, 'art' => 'timer',
			'oprettet_af' => 'installer', 'oprettet' => '1700000000',
			'afsluttet' => '', 'godkendt' => '', 'afregnet' => '', 'afvist' => '',
			'afsluttet_af' => '', 'godkendt_af' => '', 'afvist_af' => ''
		), $changes);
		$GLOBALS['brugernavn'] = 'installer';
		$GLOBALS['bruger_id'] = 11;
		$GLOBALS['sag_rettigheder'] = '0000000';
		$GLOBALS['overtid_50pct'] = $GLOBALS['overtid_100pct'] = 0;
		$GLOBALS['sprog_id'] = 1;
		$GLOBALS['db_encode'] = 'UTF8';
		$_GET = array('id' => '52');
		$_POST = array();
	}

	private function request(array $post): string {
		$_POST = $post;
		http_response_code(200);
		ob_start();
		try {
			ret_loen();
			return (string)ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	public function testMalformedTargetsAreRejectedBeforeAnyWageSlipDatabaseOperation(): void {
		$this->boot();
		foreach (array("52' or id='53", '52abc', '1e2', '-1', '52.0', array('52'), '2147483648') as $id) {
			foreach (array('gem', 'afslut', 'godkend', 'afvis', 'slet') as $action) {
				$this->request(array('id' => $id, $action => 'Submit'));
				self::assertSame(400, http_response_code());
				self::assertSame(array(), WageSlipHarness::$queries);
				self::assertSame(array(), WageSlipHarness::$writes);
			}
		}
		$_GET['id'] = "52' or id='53";
		$this->request(array());
		self::assertSame(400, http_response_code());
	}

	public function testConflictingActionsCannotSelectADifferentAuthorizationPath(): void {
		$this->boot();
		$this->request(array('id' => '52', 'gem' => 'Gem', 'slet' => 'Slet'));
		self::assertSame(400, http_response_code());
		self::assertSame(array(), WageSlipHarness::$queries);
		self::assertSame(array(), WageSlipHarness::$writes);
	}

	public function testOtherOwnersAndFinalizedSlipsCannotBeChanged(): void {
		$this->boot();
		foreach (array(array('oprettet_af' => 'another'), array('afsluttet' => '123'), array('godkendt' => '123'), array('afregnet' => '123'), array('afvist' => '123')) as $state) {
			WageSlipHarness::$slip = array_replace(WageSlipHarness::$slip, array('oprettet_af' => 'installer', 'afsluttet' => '', 'godkendt' => '', 'afregnet' => '', 'afvist' => ''), $state);
			foreach (array('gem', 'afslut', 'godkend', 'afvis', 'slet') as $action) {
				$this->request(array('id' => '52', $action => 'Submit', 'loendato' => '10-11-2026', 'oprettet_af' => 'installer', 'afsluttet' => '', 'afregnet' => ''));
				self::assertSame(403, http_response_code(), json_encode(array($state, $action)));
				self::assertSame(array(), WageSlipHarness::$writes);
			}
		}
	}

	public function testAnOwnerCanDeleteOnlyTheSubmittedOpenSlip(): void {
		$this->boot();
		$_GET['id'] = '53';
		$this->request(array('id' => '52', 'slet' => 'Slet'));
		self::assertSame(200, http_response_code());
		self::assertSame(array("delete from loen where id='52'", "delete from loen_enheder where loen_id='52'"), WageSlipHarness::$writes);
		self::assertSame(array('begin', 'commit'), WageSlipHarness::$transactions);
	}

	public function testApprovalUsesStoredCaseAndTaskAndRequiresTheApprovalRight(): void {
		$this->boot(array('afsluttet' => '123', 'oprettet_af' => 'another'));
		$GLOBALS['sag_rettigheder'] = '0000001';
		$this->request(array('id' => '52', 'godkend' => 'Godkend', 'sag_id' => '90', 'opg_id' => '91'));
		self::assertCount(3, WageSlipHarness::$writes);
		self::assertStringContainsString("master_id='52' and sag_id='7' and opg_id ='8'", WageSlipHarness::$writes[1]);
		self::assertStringContainsString("coalesce(afregnet,'')=''", WageSlipHarness::$writes[1]);
		self::assertStringNotContainsString("sag_id='90'", implode('\n', WageSlipHarness::$writes));
	}

	public function testEvenApproversCannotEditDeleteOrRejectPaidSlips(): void {
		$this->boot(array('afregnet' => '123', 'afsluttet' => '123', 'godkendt' => '123'));
		$GLOBALS['sag_rettigheder'] = '0000001';
		foreach (array('gem', 'afslut', 'godkend', 'afvis', 'slet') as $action) {
			$this->request(array('id' => '52', $action => 'Submit', 'loendato' => '10-11-2026', 'afvist_pga' => 'Reason'));
			self::assertSame(403, http_response_code());
			self::assertSame(array(), WageSlipHarness::$writes);
		}
	}

	public function testRejectionCopiesStoredRowsAndIgnoresForgedContent(): void {
		$this->boot(array('art' => 'akkord', 'afsluttet' => '123', 'oprettet_af' => 'another'));
		$GLOBALS['sag_rettigheder'] = '0000001';
		$this->request(array('id' => '52', 'afvis' => 'Afvis', 'afvist_pga' => "Wrong person's hours", 'sum' => "0' where id='53' --", 'sag_id' => '90', 'opg_id' => '91'));
		self::assertCount(4, WageSlipHarness::$writes);
		self::assertStringContainsString("Wrong person''s hours", WageSlipHarness::$writes[0]);
		self::assertStringContainsString("from loen where id='52'", WageSlipHarness::$writes[1]);
		self::assertStringContainsString("from loen_enheder where loen_id='52'", WageSlipHarness::$writes[2]);
		self::assertStringContainsString("select '99',", WageSlipHarness::$writes[2]);
		self::assertStringEndsWith(' RETURNING id', WageSlipHarness::$writes[1]);
		self::assertStringNotContainsString("where id='53'", implode('\n', WageSlipHarness::$writes));
	}

	public function testHourlyRejectionDoesNotAttemptAPieceworkCopyEvenWhenTheFormForgesItsType(): void {
		$this->boot(array('afsluttet' => '123', 'oprettet_af' => 'another'));
		$GLOBALS['sag_rettigheder'] = '0000001';
		$output = $this->request(array('id' => '52', 'afvis' => 'Afvis', 'afvist_pga' => 'Wrong hours', 'loen_art' => 'akkord'));
		self::assertSame(200, http_response_code());
		self::assertCount(3, WageSlipHarness::$writes);
		self::assertStringNotContainsString('loen_enheder', implode('\n', WageSlipHarness::$writes));
		self::assertSame(array('begin', 'commit'), WageSlipHarness::$transactions);
		self::assertStringContainsString('loen.php?funktion=loenliste', $output);
	}

	public function testRejectionRollsBackWhenThereIsNoReplacementId(): void {
		$this->boot(array('art' => 'akkord', 'afsluttet' => '123'));
		$GLOBALS['sag_rettigheder'] = '0000001';
		WageSlipHarness::$insertedSlipId = null;
		$output = $this->request(array('id' => '52', 'afvis' => 'Afvis', 'afvist_pga' => 'Wrong hours'));
		self::assertSame(500, http_response_code());
		self::assertCount(2, WageSlipHarness::$writes);
		self::assertSame(array('begin', 'rollback'), WageSlipHarness::$transactions);
		self::assertStringNotContainsString('http-equiv="refresh"', $output);
	}

	public function testRejectionWithAFailedCommitDoesNotRefreshTheList(): void {
		$this->boot(array('afsluttet' => '123'));
		$GLOBALS['sag_rettigheder'] = '0000001';
		WageSlipHarness::$commitSucceeds = false;
		$output = $this->request(array('id' => '52', 'afvis' => 'Afvis', 'afvist_pga' => 'Wrong hours'));
		self::assertSame(500, http_response_code());
		self::assertSame(array('begin', 'commit'), WageSlipHarness::$transactions);
		self::assertStringContainsString('Lønsedlen kunne ikke afvises', $output);
		self::assertStringNotContainsString('http-equiv="refresh"', $output);
	}

	public function testTransferFromAStaleDyrtidRosterStopsBeforeWriting(): void {
		$this->boot(array('art' => 'akk_afr'));
		WageSlipHarness::$caseZero = 7;
		$form = $this->saveForm();
		unset($form['gem']);
		$output = $this->request(array_replace($form, array(
			'afslut' => 'Overfør', 'afs' => '2', 'loen_art' => 'akk_afr',
			'sag_nr' => '0', 'opg_id' => '8', 'opg_nr' => '8', 'dyrtid_roster' => 'stale',
		)));
		self::assertSame(409, http_response_code());
		self::assertSame(array('begin', 'rollback'), WageSlipHarness::$transactions);
		self::assertSame(array(), WageSlipHarness::$writes);
		self::assertStringContainsString('Dyrtidssedlerne er ændret', $output);
	}

	public function testAConcurrentCaseMoveIsRefusedBeforeAnyWrite(): void {
		$this->boot(array('sag_id' => 9));
		WageSlipHarness::$initialCase = 7;
		$this->request(array('id' => '52', 'slet' => 'Slet'));
		self::assertSame(403, http_response_code());
		self::assertSame(array(), WageSlipHarness::$writes);
		self::assertStringContainsString("sager where id='7' for update", WageSlipHarness::$queries[1]);
	}

	public function testSlipWithDeletedCaseCanBeViewedButCannotBeChanged(): void {
		$this->boot();
		WageSlipHarness::$deletedCase = 7;

		$this->request($this->saveForm());
		self::assertSame(403, http_response_code());
		self::assertSame(array(), WageSlipHarness::$writes);
		self::assertSame(array('begin', 'rollback'), WageSlipHarness::$transactions);

		WageSlipHarness::$transactions = array();
		WageSlipHarness::$stopBeforeRender = true;
		$this->expectException(WageSlipRenderReached::class);
		$this->request(array());
	}

	public function testBlankCaseDoesNotResolveToAnExistingCaseNumberedZero(): void {
		$this->boot(array('sag_id' => 0));
		WageSlipHarness::$lateDestination = 9;
		WageSlipHarness::$stopBeforeRender = true;
		$form = $this->saveForm();
		$form['sag_nr'] = '';
		try {
			$this->request($form);
			self::fail('The draft did not reach rendering');
		} catch (WageSlipRenderReached $render) {
			self::assertCount(1, WageSlipHarness::$writes);
			self::assertStringContainsString("sag_id='0'", WageSlipHarness::$writes[0]);
			self::assertNotContains("select id,ref from SAGER where sagsnr='0'", WageSlipHarness::$queries);
		}
	}

	public function testExplicitCaseZeroIsLockedAndSavedWithAFullWidthSlipNumber(): void {
		$this->boot(array('sag_id' => 0));
		WageSlipHarness::$caseZero = 9;
		WageSlipHarness::$stopBeforeRender = true;
		$form = $this->saveForm();
		$form['sag_nr'] = '0';
		$form['loen_nr'] = '2147483648';
		try {
			$this->request($form);
			self::fail('The draft did not reach rendering');
		} catch (WageSlipRenderReached $render) {
			self::assertSame("select id from sager where id='9' for update", WageSlipHarness::$queries[2]);
			self::assertSame("select * from loen where id='52' for update", WageSlipHarness::$queries[3]);
			self::assertStringContainsString("nummer='2147483648',sag_id='9'", WageSlipHarness::$writes[0]);
		}
	}

	public function testCaseNumbersUseTheCaseFieldRange(): void {
		$this->boot();
		$post = array('sag_nr' => ' 2147483648 ');
		loenRequest(array('id' => '52'), $post);
		self::assertSame(2147483648, $post['sag_nr']);
		$post = array('sag_nr' => ' -17 ');
		loenRequest(array('id' => '52'), $post);
		self::assertSame(-17, $post['sag_nr']);
		$post = array('sag_nr' => ' ');
		loenRequest(array('id' => '52'), $post);
		self::assertNull($post['sag_nr']);
		$post = array('sag_nr' => '1000000000000000');
		$this->expectException(InvalidArgumentException::class);
		loenRequest(array('id' => '52'), $post);
	}

	public function testASaveRefusesADestinationThatAppearsAfterLockingTheSlip(): void {
		$this->boot();
		WageSlipHarness::$lateDestination = 9;
		$form = $this->saveForm();
		$form['sag_nr'] = '2147483648';
		$this->request($form);
		self::assertSame(409, http_response_code());
		self::assertSame(array(), WageSlipHarness::$writes);
		self::assertSame(array('begin', 'rollback'), WageSlipHarness::$transactions);
		self::assertContains("select id from sager where sagsnr='2147483648'", WageSlipHarness::$queries);
		self::assertNotContains("select id from sager where id='9' for update", WageSlipHarness::$queries);
	}

	/** @return array<string, mixed> A complete empty draft form, as submitted by Gem. */
	private function saveForm(): array {
		$form = array('id' => '52', 'gem' => 'Gem', 'gemt' => '1', 'loen_art' => 'timer', 'loendato' => '10-11-2026', 'loen_tekst' => "Installer's draft", 'loen_nr' => '12', 'sum' => '12', 'tr_antal' => '0', 'telt_antal' => '0');
		foreach (array('medarb_nr', 'medarb_navn', 'ansat_id', 'loen_date', 'hourType', 'a_id', 'a_stk', 'a_txt', 'a_pris', 'vare_tekst', 'op', 'ned', 'enhed_id') as $key) {
			$form[$key] = array();
		}
		return $form;
	}

	public function testFirstSaveUsesTheLockedLoginNameAfterARename(): void {
		$this->boot();
		WageSlipHarness::$currentLogin = "new'name";
		$form = $this->saveForm();
		$form['id'] = '0';

		try {
			$this->request($form);
			self::fail('The new slip did not reach rendering');
		} catch (WageSlipRenderReached) {
			self::assertSame("select brugernavn from brugere where id='11' for update", WageSlipHarness::$queries[0]);
			self::assertStringContainsString("'','','','','new''name'", WageSlipHarness::$writes[0]);
		}
	}

	public function testFirstSettlementTransferInsertsItsOwnTransferState(): void {
		$this->boot();
		WageSlipHarness::$currentLogin = 'renamed';
		WageSlipHarness::$caseZero = 9;
		$form = $this->saveForm();
		unset($form['gem']);
		$form['id'] = '0';
		$form['afslut'] = 'Overfør';
		$form['afs'] = '2';
		$form['loen_art'] = 'akk_afr';
		$form['sag_nr'] = '0';
		$form['dyrtid_roster'] = akkDyrtidRosterRevision(9, 0, array());

		try {
			$this->request($form);
			self::fail('The transferred settlement did not reach rendering');
		} catch (WageSlipRenderReached) {
			self::assertStringContainsString('oprettet,afsluttet,afsluttet_af', WageSlipHarness::$writes[0]);
			self::assertMatchesRegularExpression("/'[0-9]+','renamed','','','renamed'/", WageSlipHarness::$writes[0]);
			self::assertStringContainsString("master_id='99'", WageSlipHarness::$writes[1]);
		}
	}

	public function testAnOwnerCanSaveButCannotInjectAnotherTargetThroughSum(): void {
		$this->boot();
		WageSlipHarness::$stopBeforeRender = true;
		$form = $this->saveForm();
		$form['sum'] = "0' where id='53'; --";
		try {
			$this->request($form);
			self::fail('The draft did not reach rendering');
		} catch (WageSlipRenderReached $render) {
			self::assertCount(1, WageSlipHarness::$writes);
			self::assertStringContainsString("sum='0'", WageSlipHarness::$writes[0]);
			self::assertStringContainsString("tekst='Installer''s draft'", WageSlipHarness::$writes[0]);
			self::assertStringEndsWith("where id='52'", WageSlipHarness::$writes[0]);
			self::assertStringNotContainsString("id='53'", WageSlipHarness::$writes[0]);
		}
	}

	public function testHourlySaveKeepsTheSelectedRatesInRowOrder(): void {
		$this->boot();
		WageSlipHarness::$stopBeforeRender = true;
		$form = array_replace($this->saveForm(), array(
			'sag_nr' => ' 123 ', 'opg_id' => '0',
			'medarb_nr' => array('11', '11', '11'), 'medarb_navn' => array('', '', ''),
			'loen_date' => array('10-11-2026', '10-11-2026', '10-11-2026'),
			'hourType' => array('hourTypes0', '', 'hourTypes1')
		));
		foreach (array('skur1', 'skur2', 'loen_timer', 'loen_50pct', 'loen_100pct', 'loen_km', 'loen_mentor') as $field) {
			$form[$field] = array_fill(0, 3, '0');
		}
		try {
			$this->request($form);
			self::fail('The draft did not reach rendering');
		} catch (WageSlipRenderReached $render) {
			self::assertStringContainsString("hourType='hourTypes0\t\thourTypes1'", WageSlipHarness::$writes[0]);
			self::assertStringContainsString("opg_id='0'", WageSlipHarness::$writes[0]);
			self::assertContains("select id,ref from SAGER where sagsnr='123'", WageSlipHarness::$queries);
		}
	}

	public function testLatin9RefusalsDisplayTheirMessages(): void {
		$this->boot(array('oprettet_af' => 'another'));
		$GLOBALS['db_encode'] = 'LATIN9';
		$malformed = $this->request(array('id' => 'invalid', 'gem' => 'Gem'));
		self::assertSame(400, http_response_code());
		self::assertSame('Ugyldig lønseddel eller handling', $malformed);
		$denied = $this->request(array('id' => '52', 'gem' => 'Gem'));
		self::assertSame(403, http_response_code());
		self::assertSame('Du må ikke ændre denne lønseddel', $denied);
	}

	public function testPieceworkWritesRemainBoundToTheAuthorizedSlipWithQuotedText(): void {
		$this->boot();
		WageSlipHarness::$stopBeforeRender = true;
		$form = array_replace($this->saveForm(), array('loen_art' => 'akkord', 'vare_id' => array('5'), 'enhed_id' => array('99'), 'op' => array('1'), 'ned' => array('0'), 'vare_tekst' => array("forged' where id='99'; --"), 'varenr' => array("item's code"), 'pris_op' => array('1'), 'pris_ned' => array('0')));
		foreach (array('op_25', 'ned_25', 'op_30', 'ned_30', 'op_40', 'ned_40', 'op_60', 'ned_60', 'op_70', 'ned_70', 'op_100', 'ned_100', 'op_160', 'ned_160', 'op_30m', 'ned_30m') as $field) {
			$form[$field] = array('0');
		}
		try {
			$this->request($form);
			self::fail('The draft did not reach rendering');
		} catch (WageSlipRenderReached $render) {
			self::assertCount(2, WageSlipHarness::$writes);
			self::assertStringContainsString("tekst='forged'' where id=''99''; --'", WageSlipHarness::$writes[1]);
			self::assertStringEndsWith("where id='99' and loen_id='52'", WageSlipHarness::$writes[1]);
		}
	}

	public function testMalformedChildIdsAreRefusedBeforeTheSaveStarts(): void {
		$this->boot();
		foreach (array('enhed_id', 'a_id', 'tr_id', 'telt_id') as $field) {
			$value = "5' or id='99";
			$form = $this->saveForm();
			$form[$field] = in_array($field, array('enhed_id', 'a_id'), true) ? array($value) : $value;
			$this->request($form);
			self::assertSame(400, http_response_code());
			self::assertSame(array(), WageSlipHarness::$queries);
		}
	}
}
