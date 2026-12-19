<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * db_select(), db_modify() and db_escape_string() (includes/db_query.php) when the connection failed.
 *
 * When PostgreSQL refuses a connection ("too many clients"), db_connect() leaves $connection false. The query helpers
 * passed that false on to pg_parameter_status(), pg_client_encoding() and the other driver functions, and PHP 8 ended
 * the request with an uncaught ArgumentCountError or TypeError (ssl3, 9-10 Dec 2026). They now report the failure
 * through their usual error handling: a RuntimeException when $db_throw_errors is set, otherwise the logged error,
 * the webservice return value or the error box.
 *
 * The PostgreSQL parity cases need a server (TestDatabase); the rest run without one.
 *
 * History:
 * 20261210 CL/LH Created.
 * 20261218 CL/SZ transaktion() throws in exception mode before it changes the transaction depth.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DbQueryDeadConnectionTest extends TestCase
{
    /** Sets the globals connect.php would set, with the connection that db_connect() left false. */
    private function deadConnection(string $dbType, string $encode = 'UTF8'): void
    {
        $dir = sys_get_temp_dir() . '/saldi-dead-connection-' . bin2hex(random_bytes(4));
        mkdir($dir . '/temp/tenant', 0777, true);
        chdir($dir);
        ini_set('error_log', $dir . '/php-error.log');   // the separate test process would report stderr as an error
        $_SERVER['REQUEST_URI'] = '/saldi/page.php';   // get_relative() then logs to ./temp/tenant
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $GLOBALS['db_type'] = $dbType;
        $GLOBALS['db_encode'] = $encode;
        $GLOBALS['db'] = 'tenant';
        $GLOBALS['sqdb'] = 'develop';                  // the error mail is echoed, not sent
        $GLOBALS['brugernavn'] = 'test';
        $GLOBALS['connection'] = false;
        require_once dirname(__DIR__, 3) . '/includes/db_query.php';
    }

    public static function drivers(): array
    {
        return ['PostgreSQL' => ['postgresql'], 'mysql' => ['mysql'], 'mysqli' => ['mysqli']];
    }

    #[DataProvider('drivers')]
    public function testASelectThrowsWhenTheCallerAsksForExceptions(string $dbType): void
    {
        $this->deadConnection($dbType);
        $GLOBALS['db_throw_errors'] = true;
        $this->expectException(RuntimeException::class);
        db_select("select 1", __FILE__ . " linje " . __LINE__);
    }

    #[DataProvider('drivers')]
    public function testASelectWithoutExceptionsReportsTheErrorAndReturnsFalse(string $dbType): void
    {
        $this->deadConnection($dbType);
        ob_start();
        $result = db_select("select 1", __FILE__ . " linje " . __LINE__);
        $output = (string) ob_get_clean();
        self::assertFalse($result);
        self::assertStringContainsString('No database connection', $output);   // the develop mail text
        self::assertStringContainsString('alert(', $output);                    // no browser session: the alert as before
    }

    #[DataProvider('drivers')]
    public function testAWriteThrowsWhenTheCallerAsksForExceptions(string $dbType): void
    {
        $this->deadConnection($dbType);
        $GLOBALS['db_throw_errors'] = true;
        $this->expectException(RuntimeException::class);
        db_modify("update varer set beskrivelse = 'x' where id = 1", __FILE__ . " linje " . __LINE__);
    }

    #[DataProvider('drivers')]
    public function testAWebserviceWriteReturnsTheFailureAndFlagsIt(string $dbType): void
    {
        $this->deadConnection($dbType);
        $GLOBALS['webservice'] = true;
        $GLOBALS['db_modify_fejl'] = false;
        ob_start();
        $status = db_modify("update varer set beskrivelse = 'x' where id = 1", __FILE__ . " linje " . __LINE__);
        $output = (string) ob_get_clean();
        self::assertStringStartsWith('1' . chr(9), $status);
        self::assertTrue($GLOBALS['db_modify_fejl']);
        self::assertStringContainsString('No database connection', $output);
        self::assertStringContainsString('db_modify: no database connection', (string) file_get_contents('php-error.log'));
    }

    #[DataProvider('drivers')]
    public function testAnUpdateWriteWithoutAConnectionStopsTheUpdate(string $dbType): void
    {
        // includes/opdat writes report a failed statement and go on; without a connection the update must stop, also in
        // webservice mode (index/globalSearch.php), and not record its version as if its statements had run.
        $this->deadConnection($dbType);
        $GLOBALS['webservice'] = true;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no database connection');
        db_modify("alter table varer add column x text", "includes/opdat_5.1.php linje 1");
    }

    #[DataProvider('drivers')]
    public function testATransactionAndTheErrorTextDoNotTouchTheDriver(string $dbType): void
    {
        $this->deadConnection($dbType);
        transaktion('begin');
        $this->expectOutputString("No database connection\n");
        db_error();
    }

    #[DataProvider('drivers')]
    public function testATransactionThrowsInExceptionModeBeforeChangingTheDepth(string $dbType): void
    {
        $this->deadConnection($dbType);
        $GLOBALS['db_throw_errors'] = true;
        $GLOBALS['db_transaktion_depth'] = 0;
        $GLOBALS['db_modify_fejl'] = true;
        $thrown = null;
        try {
            transaktion('begin');
        } catch (RuntimeException $e) {
            $thrown = $e;
        }
        self::assertNotNull($thrown, 'transaktion() returned without a connection in exception mode');
        self::assertStringContainsString('no database connection', $thrown->getMessage());
        self::assertSame(0, $GLOBALS['db_transaktion_depth']);
        self::assertTrue($GLOBALS['db_modify_fejl']);
    }

    public function testEscapingForPostgresDoublesQuotesAndKeepsTheConnectionEncoding(): void
    {
        $this->deadConnection('postgresql', 'UTF8');
        self::assertSame("O''Brien \\ Blåbær", db_escape_string("O'Brien \\ Blåbær"));
        self::assertSame("Blåbær €", db_escape_string("Bl\xe5b\xe6r \x80"));          // Windows-1252 read as on a UTF8 connection
    }

    public function testEscapingForALatin9PostgresInstallKeepsSingleByteText(): void
    {
        $this->deadConnection('postgresql', 'LATIN9');
        self::assertSame("Bl\xe5b\xe6r \xa4 O''Brien", db_escape_string("Bl\xe5b\xe6r \xa4 O'Brien"));
    }

    public static function mysqlDrivers(): array
    {
        return ['mysql' => ['mysql'], 'mysqli' => ['mysqli']];
    }

    #[DataProvider('mysqlDrivers')]
    public function testEscapingForMysqlMatchesMysqliRealEscapeString(string $dbType): void
    {
        $this->deadConnection($dbType);
        self::assertSame("x\\' OR \\'1\\'=\\'1 \\\\ \\\"q\\\" \\n\\r\\Z", db_escape_string("x' OR '1'='1 \\ \"q\" \n\r\x1a"));
    }

    public function testALivePostgresConnectionEscapesAndSelectsAsBefore(): void
    {
        if (!extension_loaded('pgsql')) {
            self::markTestSkipped('the pgsql extension is required for a live PostgreSQL connection.');
        }
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $this->deadConnection('postgresql', 'UTF8');
        $texts = ["O'Brien", "a\\b", "Blåbær €", "Bl\xe5b\xe6r \x80", "x' OR '1'='1"];
        $dead = array_map('db_escape_string', $texts);

        $live = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        pg_set_client_encoding($live, 'UTF8');
        $GLOBALS['connection'] = $live;
        self::assertSame($dead, array_map('db_escape_string', $texts));

        $result = db_select("select 'ok' as svar", __FILE__ . " linje " . __LINE__);
        self::assertInstanceOf(\PgSql\Result::class, $result);
        self::assertSame('ok', pg_fetch_result($result, 0, 0));
        self::assertSame('0' . chr(9) . 'query accepted', db_modify("select 1", __FILE__ . " linje " . __LINE__));
    }
}
