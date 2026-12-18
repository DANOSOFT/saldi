<?php
// 20261218 CL/MMR SST-982 Runs the «Opdatér» save of sager/sager.php ret_sag() against real PostgreSQL tables.
//
// Saving a case writes the case's Ansvarlig (ref) on its wage slips (loen.sag_ref). The old code ran
// «update loen set sag_ref ... where sag_id» once for every slip on the case, so a case with N slips gave N statements
// that each updated all N slips, also when nothing had changed; on large cases the save took many seconds and kept the
// slips locked. Pins: one statement per save, only slips whose sag_ref differs are written (NULL counts as
// different, also when Ansvarlig is cleared; Codex round 1), slips on other cases are untouched, and an escaped name with an apostrophe is stored as typed.
// The case, customer and contact ids are read as integers (Codex round 1 on the sister ticket SST-942: the SQL escaping
// convention covers every query of the edited function).
// sager.php is a page script, so the save block (from «update sager» to the end of the save branch) is lifted out and
// run in a private schema on the shared SQL fixture database.
namespace CaseResponsibleWageSlipSyncFixture {

    final class Rec
    {
        /** @var \PgSql\Connection|null */
        public static $connection = null;
        /** @var array<int, array{sql: string, rows: int}> */
        public static array $statements = array();
        /** Record the statements without running them (the MySQL dialect is not valid PostgreSQL). */
        public static bool $recordOnly = false;
    }

    function db_modify($qtxt, $spor = '')
    {
        if (Rec::$recordOnly) {
            Rec::$statements[] = array('sql' => (string)$qtxt, 'rows' => 0);
            return true;
        }
        $result = pg_query(Rec::$connection, (string)$qtxt);
        if ($result === false) {
            throw new \RuntimeException('query failed: ' . pg_last_error(Rec::$connection));
        }
        Rec::$statements[] = array('sql' => (string)$qtxt, 'rows' => pg_affected_rows($result));
        return $result;
    }

    function db_select($qtxt, $spor = '')
    {
        $result = pg_query(Rec::$connection, (string)$qtxt);
        if ($result === false) {
            throw new \RuntimeException('query failed: ' . pg_last_error(Rec::$connection));
        }
        return $result;
    }

    function db_fetch_array($result)
    {
        return pg_fetch_assoc($result);
    }
}

namespace Saldi\Tests\CaseResponsibleWageSlipSync {

    use CaseResponsibleWageSlipSyncFixture\Rec;
    use PHPUnit\Framework\TestCase;

    final class CaseResponsibleWageSlipSyncTest extends TestCase
    {
        private const SAGER = __DIR__ . '/../../../sager/sager.php';
        private const FIXTURE = 'CaseResponsibleWageSlipSyncFixture';

        protected function setUp(): void
        {
            require_once __DIR__ . '/../support/database/TestDatabase.php';
            require_once __DIR__ . '/../../../includes/std_func.php';
            $reason = \TestDatabase::unavailableReason();
            if ($reason !== null) {
                self::markTestSkipped($reason);
            }
            $connection = \TestDatabase::connect(\TestDatabase::sqlFixture(static::class)->name());
            $schema = 'sst982_' . bin2hex(random_bytes(6));
            pg_query($connection, 'CREATE SCHEMA ' . $schema);
            pg_query($connection, 'SET search_path TO ' . $schema);
            pg_query($connection, "SET statement_timeout = '15s'");
            $text = array('sagsnr', 'beskrivelse', 'omfang', 'udf_firmanavn', 'udf_addr1', 'udf_addr2', 'udf_postnr', 'udf_bynavn',
                'kontakt', 'status', 'ref', 'kunde_ref_nr', 'planfraop', 'plantilop', 'planfraned', 'plantilned', 'beregn_opret',
                'beregn_tilbud', 'beregner', 'beregn_beskrivelse');
            pg_query($connection, 'CREATE TABLE sager (id integer PRIMARY KEY, ' . implode(' text, ', $text) . ' text)');
            pg_query($connection, 'CREATE TABLE loen (id serial PRIMARY KEY, sag_id integer, sag_ref text)');
            pg_query($connection, "INSERT INTO sager (id, sagsnr, ref) VALUES (12, '100', 'Anne'), (13, '101', 'Anne')");
            Rec::$connection = $connection;
            Rec::$statements = array();
            Rec::$recordOnly = false;
        }

        /** The save branch of ret_sag() from «update sager» to its end, in the fixture namespace. */
        private static function saveBlock(): string
        {
            $src = str_replace("\r\n", "\n", (string)file_get_contents(self::SAGER));
            $function = strpos($src, 'function ret_sag() {');
            self::assertNotFalse($function, 'ret_sag() is gone from sager/sager.php');
            $start = strpos($src, 'db_modify("update sager set sagsnr=', $function);
            self::assertNotFalse($start, 'the case update is gone from ret_sag()');
            $end = strpos($src, "} elseif (isset(\$_POST['slet_sag'])", $start);
            self::assertNotFalse($end);
            $block = rtrim(substr($src, $start, $end - $start));
            self::assertStringEndsWith('}', $block, 'the save branch ends with its closing brace');
            return substr($block, 0, -1);
        }

        /**
         * Saves case $id with responsible $ref (as ret_sag() has escaped it); returns the statements matching $table.
         *
         * @param array<int, string> $posnr posted position numbers per contact row
         * @param array<int, string> $ansId posted contact ids per contact row
         */
        private static function save(int $id, string $ref, string $table = 'update loen', array $posnr = array(), array $ansId = array(), string $dbType = 'postgresql'): array
        {
            $code = 'namespace ' . self::FIXTURE . '; return function ($id, $ref, $posnr, $ans_id, $db_type) {'
                . ' $sagsnr = "100"; $beskrivelse = $omfang = $udf_firmanavn = $udf_addr1 = $udf_addr2 = $udf_postnr = $udf_bynavn = "";'
                . ' $kontakt = $status = $kunde_ref_nr = $planfraop = $plantilop = $planfraned = $plantilned = "";'
                . ' $beregnopret = $beregntilbud = $beregner = $beregn_beskrivelse = ""; $sprog_id = 1; $ans_ant = count($posnr);'
                . self::saveBlock() . ' };';
            $run = eval($code);
            Rec::$statements = array();
            $run($id, pg_escape_string(Rec::$connection, $ref), $posnr, $ansId, $dbType);
            return array_values(array_filter(Rec::$statements, static fn (array $s): bool => stripos($s['sql'], $table) !== false));
        }

        private static function slips(string $sql, array $values): void
        {
            foreach ($values as $value) {
                pg_query_params(Rec::$connection, $sql, $value);
            }
        }

        /** @return array<int, string|null> sag_ref per slip id */
        private static function refs(): array
        {
            $refs = array();
            $result = pg_query(Rec::$connection, 'SELECT id, sag_ref FROM loen ORDER BY id');
            while ($row = pg_fetch_assoc($result)) {
                $refs[(int)$row['id']] = $row['sag_ref'];
            }
            return $refs;
        }

        public function testAnUnchangedResponsibleWritesNoSlips(): void
        {
            self::slips('INSERT INTO loen (sag_id, sag_ref) VALUES ($1, $2)', array_fill(0, 5, array(12, 'Anne')));

            $statements = self::save(12, 'Anne');

            self::assertLessThanOrEqual(1, count($statements), 'at most one wage-slip statement per save');
            self::assertSame(0, array_sum(array_column($statements, 'rows')), 'no slip is rewritten when nothing changed');
        }

        public function testANewResponsibleIsWrittenOnceOnEachSlipOfTheCase(): void
        {
            self::slips('INSERT INTO loen (sag_id, sag_ref) VALUES ($1, $2)', array(
                array(12, 'Anne'), array(12, 'Anne'), array(12, null), array(12, 'Bo'), array(13, 'Anne'),
            ));

            $statements = self::save(12, 'Bo');

            self::assertCount(1, $statements, 'one wage-slip statement per save');
            self::assertSame(3, $statements[0]['rows'], 'only the slips whose responsible differs are written');
            self::assertSame(array(1 => 'Bo', 2 => 'Bo', 3 => 'Bo', 4 => 'Bo', 5 => 'Anne'), self::refs(), 'the other case keeps its responsible');
        }

        public function testAResponsibleWithAnApostropheIsStoredAsTyped(): void
        {
            self::slips('INSERT INTO loen (sag_id, sag_ref) VALUES ($1, $2)', array(array(12, 'Anne'), array(12, "O'Hara")));

            $statements = self::save(12, "O'Hara");

            self::assertCount(1, $statements);
            self::assertSame(1, $statements[0]['rows']);
            self::assertSame(array(1 => "O'Hara", 2 => "O'Hara"), self::refs());
        }

        /** A contact row marked «-» is deleted by its id as an integer; a forged id reaches no other contact. */
        public function testAContactIsDeletedByItsIntegerId(): void
        {
            pg_query(Rec::$connection, 'CREATE TABLE ansatte (id integer PRIMARY KEY, posnr integer)');
            pg_query(Rec::$connection, 'INSERT INTO ansatte (id, posnr) VALUES (5, 1), (6, 2)');

            $statements = self::save(12, 'Anne', 'from ansatte', array(1 => '-'), array(1 => "5' OR '1'='1"));

            self::assertCount(1, $statements);
            self::assertStringContainsString("where id = '5'", $statements[0]['sql']);
            self::assertSame(1, $statements[0]['rows']);
            self::assertSame('6', pg_fetch_result(pg_query(Rec::$connection, 'SELECT string_agg(id::text, \',\') FROM ansatte'), 0, 0));
        }

        /** The case and customer ids are read as integers at the top of ret_sag(). */
        public function testTheCaseAndCustomerIdsAreReadAsIntegers(): void
        {
            $src = str_replace("\r\n", "\n", (string)file_get_contents(self::SAGER));
            $start = strpos($src, "\n", (int)strpos($src, 'function ret_sag() {'));
            $end = strpos($src, 'if (!$konto_id)', $start);
            self::assertNotFalse($end, 'the customer check is gone from ret_sag()');
            $read = substr($src, $start, $end - $start);
            $run = eval('namespace ' . self::FIXTURE . '; return function () { ' . preg_replace('/global [^;]*;/', '', $read) . ' return array($id, $konto_id); };');

            $_GET = array('sag_id' => "12' OR '1'='1", 'konto_id' => '7 OR 1=1');
            $_POST = array();
            self::assertSame(array(12, 7), $run());
            $_POST = array('konto_id' => "8'--");
            self::assertSame(array(12, 8), $run());
        }

        /** Clearing Ansvarlig writes '' on NULL and named slips, as the old code did; a second save writes nothing. */
        public function testAClearedResponsibleIsWrittenOnNullSlipsToo(): void
        {
            self::slips('INSERT INTO loen (sag_id, sag_ref) VALUES ($1, $2)', array(
                array(12, null), array(12, ''), array(12, 'Anne'), array(13, null),
            ));

            $statements = self::save(12, '');

            self::assertCount(1, $statements);
            self::assertSame(2, $statements[0]['rows'], 'the NULL and the named slip');
            self::assertSame(array(1 => '', 2 => '', 3 => '', 4 => null), self::refs(), 'the other case keeps its NULL');
            self::assertSame(0, array_sum(array_column(self::save(12, ''), 'rows')), 'nothing left to write');
        }

        /** A contact's position number is stored as an integer. */
        public function testAContactPositionIsStoredAsAnInteger(): void
        {
            pg_query(Rec::$connection, 'CREATE TABLE ansatte (id integer PRIMARY KEY, posnr integer)');
            pg_query(Rec::$connection, 'INSERT INTO ansatte (id, posnr) VALUES (5, 1)');

            $statements = self::save(12, 'Anne', 'ansatte set posnr', array(1 => ' 3 '), array(1 => '5'));

            self::assertCount(1, $statements);
            self::assertStringContainsString("posnr = '3' where id = '5'", $statements[0]['sql']);
            self::assertSame('3', pg_fetch_result(pg_query(Rec::$connection, 'SELECT posnr FROM ansatte WHERE id = 5'), 0, 0));
        }

        /**
         * MySQL's default utf8mb4 collation ignores letter case and accents, so the comparison is binary there and a
         * correction from «anne» or «Anné» to «Anne» reaches the slips (Codex round 2). PostgreSQL compares exactly.
         *
         * @return array<string, array{string, string}>
         */
        public static function dialects(): array
        {
            return array(
                'postgresql' => array('postgresql', "(sag_ref is null or sag_ref != 'Anne')"),
                'mysql' => array('mysql', "(sag_ref is null or cast(sag_ref as binary) != cast('Anne' as binary))"),
                'mysqli' => array('mysqli', "(sag_ref is null or cast(sag_ref as binary) != cast('Anne' as binary))"),
            );
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('dialects')]
        public function testTheComparisonIsExactOnEachDatabase(string $dbType, string $condition): void
        {
            Rec::$recordOnly = true;

            $statements = self::save(12, 'Anne', 'update loen', array(), array(), $dbType);

            self::assertCount(1, $statements);
            self::assertStringEndsWith("where sag_id = '12' and $condition", $statements[0]['sql']);
        }

        /** On PostgreSQL a correction of letter case or accents is written; a repeat writes nothing. */
        public function testACaseOrAccentCorrectionIsWritten(): void
        {
            self::slips('INSERT INTO loen (sag_id, sag_ref) VALUES ($1, $2)', array(
                array(12, 'anne'), array(12, 'Anné'), array(12, null), array(12, 'Anne'), array(13, 'anne'),
            ));

            $statements = self::save(12, 'Anne');

            self::assertSame(3, $statements[0]['rows']);
            self::assertSame(array(1 => 'Anne', 2 => 'Anne', 3 => 'Anne', 4 => 'Anne', 5 => 'anne'), self::refs());
            self::assertSame(0, array_sum(array_column(self::save(12, 'Anne'), 'rows')));
        }

        public function testACaseWithoutSlipsSavesWithoutError(): void
        {
            $statements = self::save(12, 'Bo');

            self::assertLessThanOrEqual(1, count($statements));
            self::assertSame(0, array_sum(array_column($statements, 'rows')));
        }
    }
}
