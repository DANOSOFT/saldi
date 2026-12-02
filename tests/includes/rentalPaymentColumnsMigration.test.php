<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-841: the rentalperiod payment-column block at the end of includes/betweenUpdates.php (payment_id, payment_url).
 * Review on PR #969: MySQL 8.0 returns information_schema columns in upper case (COLUMN_NAME) unless the query names
 * them, so the block saw both columns as missing on every login and "ALTER TABLE ... ADD COLUMN" failed with
 * "Duplicate column name". The database functions are doubles that answer like MySQL 8.0 does (upper-case keys
 * unless the query says AS column_name) or like PostgreSQL (lower case); the block itself is the real file.
 *
 * History:
 * 20261202 CL/MMR Created (SST-841, review on PR #969).
 */
#[RunTestsInSeparateProcesses]
final class rentalPaymentColumnsMigration extends TestCase
{
    /**
     * Runs the real block once with the given database type and the columns rentalperiod already has.
     *
     * @param list<string> $columns
     * @return list<string> the statements that changed the schema (ALTER TABLE)
     */
    private static function login(string $dbType, array $columns): array
    {
        $GLOBALS['__columns'] = $columns;
        $GLOBALS['__alters'] = [];
        $GLOBALS['__results'] = [];
        if (!function_exists('db_select')) {
            eval('
                function db_select($q, $where = "") {
                    $rows = [];
                    if (stripos($q, "information_schema.tables") !== false) {
                        $rows = [["table_name" => "rentalperiod"]];
                    } elseif (stripos($q, "information_schema.columns") !== false) {
                        // MySQL 8.0 answers COLUMN_NAME unless the query names the column; PostgreSQL answers lower case
                        $key = ($GLOBALS["__mysql8"] && stripos($q, "AS column_name") === false) ? "COLUMN_NAME" : "column_name";
                        foreach (array_merge(["id", "order_id", "expiry_time"], $GLOBALS["__columns"]) as $c) {
                            $rows[] = [$key => $c];
                        }
                    } elseif (stripos($q, "GET_LOCK(") !== false) {
                        $rows = [["acquired" => "1"]];
                    }
                    $GLOBALS["__results"][] = $rows;
                    return count($GLOBALS["__results"]);
                }
                function db_fetch_array($h) { return $h ? (array_shift($GLOBALS["__results"][$h - 1]) ?: false) : false; }
                function db_modify($q, $where = "") {
                    if (!preg_match("/ALTER TABLE rentalperiod ADD COLUMN (IF NOT EXISTS )?(\\\\w+)/", $q, $m)) {
                        return true;
                    }
                    if (in_array($m[2], $GLOBALS["__columns"], true)) {
                        if ($m[1] === "") {
                            throw new RuntimeException("Duplicate column name \'" . $m[2] . "\'");
                        }
                        return true;
                    }
                    $GLOBALS["__columns"][] = $m[2];
                    $GLOBALS["__alters"][] = $q;
                    return true;
                }
            ');
            require_once __DIR__ . '/../../includes/std_func.php';
        }
        $GLOBALS['__mysql8'] = $dbType === 'mysqli';
        $src = (string)file_get_contents(__DIR__ . '/../../includes/betweenUpdates.php');
        $start = strpos($src, '// 20261029 CL/MMR SST-841: rentalperiod.payment_id and payment_url hold');
        self::assertNotFalse($start, 'the rentalperiod block is in includes/betweenUpdates.php');
        $block = substr($src, $start, strrpos($src, '?>') - $start);
        (static function (string $block, string $db_type): void {
            $db = 'saldi_1';
            eval($block);
        })($block, $dbType);
        return $GLOBALS['__alters'];
    }

    /** @return array<string, array{string}> */
    public static function databaseTypes(): array
    {
        return ['MySQL 8.0 (upper-case keys)' => ['mysqli'], 'PostgreSQL' => ['postgres']];
    }

    #[DataProvider('databaseTypes')]
    public function testAnExistingTenantGetsTheColumnsOnceAndLaterLoginsChangeNothing(string $dbType): void
    {
        $this->assertCount(2, self::login($dbType, []), 'the first login adds both columns');
        $this->assertSame([], self::login($dbType, $GLOBALS['__columns']), 'the second login changes nothing');
        $this->assertSame([], self::login($dbType, $GLOBALS['__columns']), 'nor does the third');
    }

    #[DataProvider('databaseTypes')]
    public function testANewTenantWithTheColumnsChangesNothingAtItsFirstLogin(string $dbType): void
    {
        // includes/opretfunc.php creates rentalperiod with both columns
        $this->assertSame([], self::login($dbType, ['payment_id', 'payment_url']));
    }

    #[DataProvider('databaseTypes')]
    public function testATenantWithOneColumnGetsOnlyTheOther(string $dbType): void
    {
        $alters = self::login($dbType, ['payment_id']);
        $this->assertCount(1, $alters);
        $this->assertStringContainsString('payment_url', $alters[0]);
    }
}
