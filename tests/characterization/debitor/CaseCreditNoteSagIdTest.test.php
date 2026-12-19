<?php
// tests/characterization/debitor/CaseCreditNoteSagIdTest.test.php
//
// SST-1132 (part 1): a user admitted to debitor/ordre.php only through a case (the SST-967 exception, no Ordre right)
// pressed Kredit on an invoiced order of the case. The page cleared the order id and inserted the credit note with the
// insert «Opretter ny ordre fra konto id», which wrote no sag_id. The credit note did not stand on the case, and the
// case gate (sag_workflow_order_ok()) refused it with 403 the next time the same user opened it.
//
// The page prints on include, so its insert and its case check are lifted from the source and run against the test
// tenant: the statement the page builds is the one stored. With the case exception the credit note gets the case's
// sag_id and the gate lets the same case open it; without the exception (a user with the Ordre right) the insert is
// as before, with no sag_id.
//
// The case page (sager/sager.php vis_sag) lists the case's orders by datotid, shows the date from it, names them by nr and
// tilbudnr, and looks for an invoice with the same tilbudnr; so the credit note also gets its creation time and the credited
// order's nr and tilbudnr, as a copy on the case does.
//
// History:
// 20261219 CL/MMR SST-1132 Created.
// 20261219 CL/MMR SST-1132 Codex round 1: the credit note also gets datotid and the credited order's nr and tilbudnr; the case page's queries read it.
// 20261219 CL/MMR SST-1132 Codex round 2: on an upgraded regnskab tilbudnr is text («81-04», includes/opdat_3.3.php); the credit note keeps it whole and the case page finds the credited invoice by it.

declare(strict_types=1);

namespace SST1132Fixture {

    final class Db
    {
        /** @var resource|\PgSql\Connection|null The test tenant. */
        public static $conn = null;
        /** @var list<string> Statements the lifted code sent to db_modify(). */
        public static array $writes = [];
    }

    /** @return bool true when the statement ran on the tenant, as the real db_modify() does. */
    function db_modify($qtxt, $spor = '')
    {
        Db::$writes[] = (string) $qtxt;
        $r = pg_query(Db::$conn, (string) $qtxt);
        \PHPUnit\Framework\Assert::assertNotFalse($r, 'the page\'s statement must run: ' . pg_last_error(Db::$conn) . "\n" . $qtxt);
        return true;
    }

    /** @return resource|\PgSql\Result|false the result of the query on the tenant. */
    function db_select($qtxt, $spor = '')
    {
        return pg_query(Db::$conn, (string) $qtxt);
    }

    /** @return array<string, mixed>|false the next row. */
    function db_fetch_array($q)
    {
        return $q ? pg_fetch_assoc($q) : false;
    }

    /** @return string the value escaped for a quoted SQL string. */
    function db_escape_string($value)
    {
        return pg_escape_string(Db::$conn, (string) $value);
    }
}

namespace {

    require_once __DIR__ . '/../support/CharacterizationTestCase.php';

    use SST1132Fixture\Db;

    final class CaseCreditNoteSagIdTest extends CharacterizationTestCase
    {
        private const ORDRE = __DIR__ . '/../../../debitor/ordre.php';
        private const CASE_ID = 913201;

        /** @var \Closure(array<string, mixed>): void|null */
        private static ?\Closure $insert = null;

        public static function setUpBeforeClass(): void
        {
            parent::setUpBeforeClass();
            Db::$conn = self::$tenant;
            $src = (string) file_get_contents(self::ORDRE);

            // The credit note's insert: from the case columns of the block that inserts it to its db_modify().
            $block = strpos($src, '# Opretter ny ordre fra konto id');
            self::assertNotFalse($block, 'the page still has the block that inserts a credit note');
            $from = strpos($src, '$caseColumns = $caseValues = \'\';', $block);
            $call = 'db_modify($qtxt, __FILE__ . " linje " . __LINE__);';
            $to = strpos($src, $call, (int) $from);
            self::assertNotFalse($from, 'the insert starts in that block');
            self::assertNotFalse($to, 'the insert ends with its db_modify()');
            $insert = substr($src, (int) $from, (int) $to + strlen($call) - (int) $from);
            if (!function_exists('ifset')) {
                require_once __DIR__ . '/../../../includes/std_func.php'; // ifset(), as the page has it
            }
            self::$insert = eval('namespace SST1132Fixture; return function (array $vars): void { extract($vars); ' . $insert . ' };');

            // The case gate, as the page defines it.
            if (!function_exists('SST1132Fixture\sag_workflow_order_ok')) {
                preg_match('/^function sag_workflow_order_ok\(\$order_id\) \{.*?^\}/ms', $src, $m);
                self::assertNotEmpty($m, 'the page defines sag_workflow_order_ok()');
                eval('namespace SST1132Fixture; ' . $m[0]);
            }
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['sag_workflow_case_id'], $GLOBALS['sst967_created_order']);
            Db::$writes = [];
        }

        /** An invoiced order on the case, with the case's numbers ($tilbudnr, $nr; null: none); its id. */
        private static function invoiced(int|string|null $tilbudnr, ?int $nr): int
        {
            return (int) self::one(
                "INSERT INTO ordrer (ordrenr, konto_id, kontonr, firmanavn, art, status, ordredate, sag_id, tilbudnr, nr, datotid)"
                . " VALUES ($1, 1, '91132', 'Opdigtet Kunde ApS', 'DO', 3, '2026-12-01', $2, $3, $4, '1764590400') RETURNING id",
                [random_int(7000000, 7999999), self::CASE_ID, $tilbudnr, $nr]
            )['id'];
        }

        /**
         * Runs the page's insert of a credit note of order $credited for order number $ordrenr, the way Kredit
         * reaches it: art DK, status 0, kred_ord_id the credited order, the header from the case's customer card.
         *
         * @return array<string, mixed> the stored credit note.
         */
        private static function credit(int $ordrenr, bool $throughTheCase, int $credited = 0): array
        {
            $vars = [
                'ordrenr' => $ordrenr, 'konto_id' => 1, 'kontonr' => '91132', 'kundeordnr' => '', 'firmanavn' => 'Opdigtet Kunde ApS',
                'addr1' => 'Testvej 1', 'addr2' => '', 'postnr' => '1000', 'bynavn' => 'Testby', 'land' => 'Danmark', 'kontakt' => '',
                'lev_firmanavn' => '', 'lev_addr1' => '', 'lev_addr2' => '', 'lev_postnr' => '', 'lev_bynavn' => '', 'lev_kontakt' => '',
                'lev_land' => '', 'lev_email' => '', 'betalingsdage' => 8, 'betalingsbet' => 'Netto', 'cvrnr' => '', 'ean' => '',
                'institution' => '', 'email' => '', 'mail_fakt' => '', 'phone' => '11111111', 'notes' => '', 'art' => 'DK',
                'ordredate' => '2026-12-19', 'momssats' => 25, 'status' => 0, 'ref' => '', 'performed_by' => '', 'lev_adr' => '',
                'valuta' => 'DKK', 'masterprojekt' => '', 'formularsprog' => 'Dansk', 'pbs' => '', 'afd' => 0,
                'felt_1' => '', 'felt_2' => '', 'felt_3' => '', 'felt_4' => '', 'felt_5' => '', 'vis_lev_addr' => '', 'nyOmvbet' => '',
                // debitor/ordre.php: $sst967_inherit_header = $sag_workflow_case_id && (Kopi || Kred)
                'sag_workflow_case_id' => $throughTheCase ? self::CASE_ID : 0,
                'sst967_inherit_header' => $throughTheCase,
                'kred_ord_id' => $credited,
            ];
            (self::$insert)($vars);
            $row = self::one("SELECT id, sag_id, art, tilbudnr, nr, datotid FROM ordrer WHERE ordrenr = $1 AND art = 'DK'", [$ordrenr]);
            self::assertNotNull($row, 'the credit note is stored');
            return $row;
        }

        public function test_a_credit_note_made_through_the_case_gets_the_case_and_the_same_case_opens_it(): void
        {
            $invoice = self::invoiced(21, 3);
            $before = time();
            $note = $this->credit(random_int(8000000, 8999999), true, $invoice);

            $this->assertSame((string) self::CASE_ID, (string) $note['sag_id'], 'the credit note stands on the case');
            $this->assertSame(['21', '3'], [(string) $note['tilbudnr'], (string) $note['nr']], "the credited order's numbers, as a copy on the case gets");
            $this->assertGreaterThanOrEqual($before, (int) $note['datotid'], 'its creation time, which the case page shows (not 01-01-1970)');
            $this->assertLessThanOrEqual(time(), (int) $note['datotid']);
            // The next request of the same user: admitted through the case, and the order was not created by that request.
            $GLOBALS['sag_workflow_case_id'] = self::CASE_ID;
            $GLOBALS['sst967_created_order'] = 0;
            $this->assertTrue(\SST1132Fixture\sag_workflow_order_ok((int) $note['id']), 'the case gate lets the same case open the credit note (no 403)');
            $GLOBALS['sag_workflow_case_id'] = self::CASE_ID + 1;
            $this->assertFalse(\SST1132Fixture\sag_workflow_order_ok((int) $note['id']), 'another case still cannot open it');
        }

        public function test_the_case_page_reads_the_credit_note(): void
        {
            foreach ([[21, 3], [null, null]] as [$tilbudnr, $nr]) {
                $invoice = self::invoiced($tilbudnr, $nr);
                $note = $this->credit(random_int(8000000, 8999999), true, $invoice);
                $this->assertSame([(string) (int) $tilbudnr, (string) (int) $nr], [(string) $note['tilbudnr'], (string) $note['nr']], 'numbers of a credited order without them are 0, as a copy gets');
                // sager/sager.php vis_sag: the case's open orders by datotid, then an invoice with the same tilbudnr
                $listed = self::rows("select id from ordrer where sag_id = '" . self::CASE_ID . "' and status <= '2' and (art = 'DO' or art = 'DK') order by datotid");
                $this->assertContains((string) $note['id'], array_map('strval', array_column($listed, 'id')), 'the case page lists the credit note');
                $copy = pg_query(self::$tenant, "select * from ordrer where sag_id='" . self::CASE_ID . "' and status >= '3' and tilbudnr = '" . $note['tilbudnr'] . "'");
                $this->assertNotFalse($copy, 'the case page\'s look for an invoice with the same tilbudnr runs: ' . pg_last_error(self::$tenant));
                if ($tilbudnr !== null) {
                    $this->assertContains((string) $invoice, array_map('strval', array_column(pg_fetch_all($copy) ?: [], 'id')), 'and finds the credited invoice');
                }
            }
        }

        public function test_a_text_tilbudnr_of_an_upgraded_regnskab_is_kept_whole(): void
        {
            // includes/opdat_3.3.php makes the column text, and opret_ordre() (includes/ordrefunc.php) numbers a case's quotes «81-04»;
            // a fresh regnskab (includes/opretfunc.php) has it numeric. The change of type is undone with the transaction.
            pg_query(self::$tenant, 'BEGIN');
            try {
                self::rows('ALTER TABLE ordrer ALTER COLUMN tilbudnr SET DATA TYPE text');
                $invoice = self::invoiced('81-04', 4);
                $note = $this->credit(random_int(8000000, 8999999), true, $invoice);

                $this->assertSame(['81-04', '4'], [(string) $note['tilbudnr'], (string) $note['nr']], "the credited order's quote number, whole");
                // sager/sager.php vis_sag: the invoice with the same tilbudnr is the credited one
                $same = self::rows("select id from ordrer where sag_id = $1 and status >= '3' and tilbudnr = $2", [self::CASE_ID, $note['tilbudnr']]);
                $this->assertSame([(string) $invoice], array_map('strval', array_column($same, 'id')));
            } finally {
                pg_query(self::$tenant, 'ROLLBACK');
            }
        }

        public function test_a_credit_note_made_with_the_ordre_right_is_inserted_as_before(): void
        {
            $note = $this->credit(random_int(8000000, 8999999), false, self::invoiced(21, 3));

            $this->assertNull($note['sag_id'], 'no case exception: no sag_id, as before');
            $this->assertSame([null, null, null], [$note['tilbudnr'], $note['nr'], $note['datotid']], 'nor the case numbers or time, as before');
            $this->assertStringNotContainsString('sag_id', Db::$writes[0], 'the insert names the same columns as before');
            $this->assertStringNotContainsString('datotid', Db::$writes[0]);
        }
    }
}
