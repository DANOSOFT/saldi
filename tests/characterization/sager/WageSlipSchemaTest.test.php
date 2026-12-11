<?php
// 20261125 CDX/NTR Exercise piecework rejection on a fresh tenant and repeatable repair of the old tenant schema.
// 20261210 CDX/NTR Cover reopening approved Dyrtid and saving a recalculated total before transfer commits.
// 20261210 CDX/NTR Exercise the transferred piecework list with no stored items.
// 20261211 CDX/NTR Check that a previous rejection reason is displayed separately from the fresh form.

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WageSlipSchemaTest extends TestCase {
	private ?TestDatabase $database = null;
	private $connection;
	private const MISSING_COLUMNS = array('procent', 'op_30', 'ned_30', 'op_70', 'ned_70', 'op_100', 'ned_100', 'op_160', 'ned_160');

	protected function setUp(): void {
		$reason = TestDatabase::unavailableReason();
		if ($reason !== null) {
			self::markTestSkipped($reason);
		}
		$this->database = TestDatabase::create(static::class);
		$this->connection = TestDatabase::connect($this->database->name());
		$GLOBALS['wageSlipSchemaConnection'] = $this->connection;
		$GLOBALS['db_type'] = 'postgresql';
		$GLOBALS['sqdb'] = TestDatabase::masterDb();
		if (!function_exists('db_select')) {
			function db_select($sql, $location = '') {
				return TestDatabase::query($GLOBALS['wageSlipSchemaConnection'], $sql);
			}
			function db_modify($sql, $location = '') {
				return db_select($sql, $location);
			}
			function db_fetch_array($result) {
				return pg_fetch_assoc($result);
			}
			function db_escape_string($value) {
				return pg_escape_string($GLOBALS['wageSlipSchemaConnection'], (string)$value);
			}
		}
	}

	protected function tearDown(): void {
		if ($this->connection) {
			pg_close($this->connection);
		}
		$this->database?->release();
		unset($GLOBALS['wageSlipSchemaConnection'], $GLOBALS['db_type'], $GLOBALS['sqdb']);
	}

	#[TestWith(['akkord'])]
	#[TestWith(['akk_afr'])]
	public function testFreshTenantCanRejectPieceworkAndKeepEveryPercentageAndSurcharge(string $type): void {
		require_once __DIR__ . '/../../../sager/loenIncludes/loenAccess.php';
		$slip = db_fetch_array(db_select("INSERT INTO loen (nummer, art, afsluttet) VALUES (12, '$type', '123') RETURNING *"));
		$id = (int)$slip['id'];
		db_modify("INSERT INTO loen_enheder (loen_id, vare_id, tekst, procent, op_30, ned_30, op_70, ned_70, op_100, ned_100, op_160, ned_160) VALUES ($id, 5, 'Piecework', 87.500, 1.250, 2.500, 3.750, 4.125, 5.500, 6.750, 7.125, 8.500)");
		$original = db_fetch_array(db_select("SELECT * FROM loen_enheder WHERE loen_id=$id"));
		db_modify('BEGIN');
		loenRejectSlip($slip, 'Correct the quantities', 'reviewer');
		db_modify('COMMIT');
		$rejected = db_fetch_array(db_select("SELECT * FROM loen WHERE id=$id"));
		self::assertNotEmpty($rejected['afvist']);
		$copy = db_fetch_array(db_select("SELECT * FROM loen WHERE nummer=12 AND id!=$id"));
		self::assertSame('', $copy['afsluttet']);
		self::assertSame('Correct the quantities', $copy['afvist_pga']);
		$copyId = (int)$copy['id'];
		$line = db_fetch_array(db_select("SELECT * FROM loen_enheder WHERE loen_id=$copyId"));
		unset($original['id'], $original['loen_id'], $line['id'], $line['loen_id']);
		self::assertSame($original, $line);
	}

	public function testRejectingAnApprovedSettlementReopensOnlyItsUnpaidChildren(): void {
		require_once __DIR__ . '/../../../sager/loenIncludes/loenAccess.php';
		$parent = db_fetch_array(db_select("INSERT INTO loen (nummer, art, afsluttet, godkendt) VALUES (12, 'akk_afr', '123', '456') RETURNING *"));
		$parentId = (int)$parent['id'];
		$children = array();
		foreach (array('', '789') as $paidStamp) {
			$children[] = db_fetch_array(db_select("INSERT INTO loen (art, master_id, afsluttet, afsluttet_af, godkendt, godkendt_af, afregnet) VALUES ('akktimer', $parentId, '123', 'foreman', '456', 'approver', '$paidStamp') RETURNING *"));
		}
		db_modify('BEGIN');
		loenRejectSlip($parent, 'Correct the hours', 'reviewer');
		db_modify('COMMIT');
		$unpaidId = (int)$children[0]['id'];
		$paidId = (int)$children[1]['id'];
		$reopened = db_fetch_array(db_select("SELECT * FROM loen WHERE id=$unpaidId"));
		self::assertTrue(loenMayChange($reopened, true, false, 'gem'));
		self::assertSame('', $reopened['godkendt_af']);
		self::assertSame('0', $reopened['master_id']);
		self::assertSame($children[1], db_fetch_array(db_select("SELECT * FROM loen WHERE id=$paidId")));
	}

	public function testFinalTransferPersistsTheRecalculatedTotalBeforeItsFirstCommit(): void {
		require_once __DIR__ . '/../../../includes/std_func.php';
		require_once __DIR__ . '/../../../sager/loenIncludes/retLoen.php';

		db_modify("INSERT INTO loen (id, nummer, art, sag_id, opg_id, master_id, kategori, oprettet, oprettet_af, afsluttet, godkendt, afvist, afregnet, sum) VALUES (52, 12, 'timer', 0, 0, 0, 0, '1700000000', 'installer', '', '', '', '', 125)");
		db_modify("INSERT INTO ansatte (id, nummer, navn, loen, extraloen, trainee) VALUES (11, '11', 'Installer', '125', '125', '0')");
		$GLOBALS['brugernavn'] = 'installer';
		$GLOBALS['sag_rettigheder'] = '0000000';
		$GLOBALS['sprog_id'] = 1;
		$GLOBALS['db_encode'] = 'UTF8';
		$GLOBALS['db'] = $this->database->name();
		$GLOBALS['regnaar'] = 1;
		$GLOBALS['overtid_50pct'] = $GLOBALS['overtid_100pct'] = 0;
		$_GET = array('id' => '52');
		$_POST = array(
			'id' => '52', 'afslut' => 'Overfør', 'afs' => '2', 'loen_art' => 'timer',
			'loendato' => '10-11-2026', 'loen_nr' => '12', 'loen_tekst' => 'Changed hours', 'sum' => '125',
			'medarb_nr' => array('11'), 'medarb_navn' => array('Installer'), 'ansat_id' => array('11'),
			'loen_date' => array('10-11-2026'), 'loen_timer' => array('2'), 'loen_loen' => array('125'),
		);
		foreach (array('skur1', 'skur2', 'loen_50pct', 'loen_100pct', 'loen_km', 'loen_mentor') as $field) {
			$_POST[$field] = array('0');
		}
		foreach (array('hourType', 'a_id', 'a_stk', 'a_txt', 'a_pris', 'vare_tekst', 'op', 'ned', 'enhed_id') as $field) {
			$_POST[$field] = array();
		}
		function transaktion($action) {
			if ($action === 'commit') {
				$GLOBALS['wageSlipCommitRows'][] = db_fetch_array(db_select("SELECT afsluttet, sum FROM loen WHERE id=52"));
			}
			db_modify($action);
		}
		ob_start();
		try {
			ret_loen();
		} finally {
			ob_end_clean();
		}
		$commits = $GLOBALS['wageSlipCommitRows'];
		self::assertNotEmpty($commits[0]['afsluttet']);
		self::assertSame(250.0, (float)$commits[0]['sum']);
		self::assertCount(1, $commits);

		db_modify("UPDATE loen SET afvist_pga='Earlier correction' WHERE id=52");
		$GLOBALS['sag_rettigheder'] = '0000001';
		$_POST = array('id' => '52', 'afvis' => 'Afvis', 'afvist_pga' => '');
		ob_start();
		try {
			ret_loen();
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		self::assertStringContainsString('name="afvist_pga" cols="78" rows="3"></textarea>', $html);
		self::assertStringContainsString('Earlier correction</i>', $html);
		self::assertStringContainsString('Skriv årsag til afvisning og klik afvis igen', $html);
		self::assertSame('', db_fetch_array(db_select("SELECT afvist FROM loen WHERE id=52"))['afvist']);
	}

	public function testTransferredPieceworkListWithNoStoredItemsRenders(): void {
		require_once __DIR__ . '/../../../includes/std_func.php';
		require_once __DIR__ . '/../../../sager/loenIncludes/visListe.php';
		ob_start();
		try {
			$total = vis_liste(52, 1, '1700000000', '', 0);
		} finally {
			ob_end_clean();
		}
		self::assertEquals(0, $total);
	}

	public function testRepairOfAnOldTenantCanRunTwiceWithoutChangingStoredValues(): void {
		foreach (self::MISSING_COLUMNS as $column) {
			db_modify("ALTER TABLE loen_enheder DROP COLUMN $column");
		}
		db_modify("INSERT INTO loen_enheder (loen_id, op, pris_op, tekst) VALUES (52, 1.250, 1250.500, 'Keep this line')");
		require_once __DIR__ . '/../../../includes/structure/loenEnhederSchema.php';
		loen_enheder_schema();
		db_modify('UPDATE loen_enheder SET procent=87.500, op_70=0.005');
		$original = db_fetch_array(db_select('SELECT * FROM loen_enheder'));
		loen_enheder_schema();
		self::assertSame($original, db_fetch_array(db_select('SELECT * FROM loen_enheder')));
		self::assertSame('1.250', $original['op']);
		self::assertSame('1250.500', $original['pris_op']);
		foreach (self::MISSING_COLUMNS as $column) {
			self::assertArrayHasKey($column, $original);
		}
		self::assertSame('87.500', $original['procent']);
		self::assertSame('0.005', $original['op_70']);
	}
}
