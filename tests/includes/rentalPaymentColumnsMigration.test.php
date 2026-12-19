<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-841: the rentalperiod payment-column block at the end of includes/betweenUpdates.php (payment_id, payment_url).
 * Review on PR #969: MySQL 8.0 returns information_schema columns in upper case (COLUMN_NAME) unless the query names
 * them, so the block saw both columns as missing on every login and "ALTER TABLE ... ADD COLUMN" failed with
 * "Duplicate column name". The database functions are doubles (rentalPaymentColumnsDb) that answer like MySQL 8.0
 * (upper-case keys unless the query says AS column_name) or like PostgreSQL (lower case); the block is the real file.
 *
 * History:
 * 20261202 CL/MMR Created (SST-841, review on PR #969).
 * 20261202 CL/MMR Codex round 31: the doubles keep their state in a class and read keys through ifset(), no $GLOBALS lookups.
 * 20261203 CL/MMR SST-913: the block after it adds payment_amount the same way; the logins run both blocks.
 */
final class rentalPaymentColumnsDb
{
    /** @var list<string> the columns rentalperiod has now */
    public static array $columns = [];
    /** @var list<string> the ALTER TABLE statements that added a column */
    public static array $alters = [];
    public static bool $mysql8 = false;

    /** Answers a SELECT with a queue of rows, used as the result handle. */
    public static function select(string $q): SplQueue
    {
        $rows = new SplQueue();
        if (stripos($q, 'information_schema.tables') !== false) {
            $rows->enqueue(['table_name' => 'rentalperiod']);
        } elseif (stripos($q, 'information_schema.columns') !== false) {
            // MySQL 8.0 answers COLUMN_NAME unless the query names the column; PostgreSQL answers lower case
            $key = (self::$mysql8 && stripos($q, 'AS column_name') === false) ? 'COLUMN_NAME' : 'column_name';
            foreach (array_merge(['id', 'order_id', 'expiry_time'], self::$columns) as $column) {
                $rows->enqueue([$key => $column]);
            }
        } elseif (stripos($q, 'GET_LOCK(') !== false) {
            $rows->enqueue(['acquired' => '1']);
        }
        return $rows;
    }

    /** Applies an ALTER TABLE ... ADD COLUMN like the database does: a column that exists already is an error without IF NOT EXISTS. */
    public static function modify(string $q): bool
    {
        if (!preg_match('/ALTER TABLE rentalperiod ADD COLUMN (?<ifNotExists>IF NOT EXISTS )?(?<column>\w+)/', $q, $match)) {
            return true;
        }
        $column = (string)ifset($match, 'column');
        if (in_array($column, self::$columns, true)) {
            if ((string)ifset($match, 'ifNotExists', '') === '') {
                throw new RuntimeException("Duplicate column name '$column'");
            }
            return true;
        }
        self::$columns[] = $column;
        self::$alters[] = $q;
        return true;
    }
}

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
        if (!function_exists('db_select')) {
            eval('
                function db_select($q, $where = "") { return rentalPaymentColumnsDb::select($q); }
                function db_fetch_array($rows) { return ($rows instanceof SplQueue && !$rows->isEmpty()) ? $rows->dequeue() : false; }
                function db_modify($q, $where = "") { return rentalPaymentColumnsDb::modify($q); }
            ');
            require_once __DIR__ . '/../../includes/std_func.php';
        }
        rentalPaymentColumnsDb::$columns = $columns;
        rentalPaymentColumnsDb::$alters = [];
        rentalPaymentColumnsDb::$mysql8 = $dbType === 'mysqli';
        $src = (string)file_get_contents(__DIR__ . '/../../includes/betweenUpdates.php');
        $start = strpos($src, '// 20261029 CL/MMR SST-841: rentalperiod.payment_id and payment_url hold');
        self::assertNotFalse($start, 'the rentalperiod block is in includes/betweenUpdates.php');
        $block = substr($src, $start, strrpos($src, '?>') - $start);
        (static function (string $block, string $db_type): void {
            $db = 'saldi_1';
            eval($block);
        })($block, $dbType);
        return rentalPaymentColumnsDb::$alters;
    }

    /** @return array<string, array{string}> */
    public static function databaseTypes(): array
    {
        return ['MySQL 8.0 (upper-case keys)' => ['mysqli'], 'PostgreSQL' => ['postgres']];
    }

    #[DataProvider('databaseTypes')]
    public function testAnExistingTenantGetsTheColumnsOnceAndLaterLoginsChangeNothing(string $dbType): void
    {
        $this->assertCount(3, self::login($dbType, []), 'the first login adds the three columns');
        $this->assertSame([], self::login($dbType, rentalPaymentColumnsDb::$columns), 'the second login changes nothing');
        $this->assertSame([], self::login($dbType, rentalPaymentColumnsDb::$columns), 'nor does the third');
    }

    #[DataProvider('databaseTypes')]
    public function testANewTenantWithTheColumnsChangesNothingAtItsFirstLogin(string $dbType): void
    {
        // includes/opretfunc.php creates rentalperiod with the three columns
        $this->assertSame([], self::login($dbType, ['payment_id', 'payment_url', 'payment_amount']));
    }

    #[DataProvider('databaseTypes')]
    public function testATenantWithOneColumnGetsOnlyTheOther(string $dbType): void
    {
        $alters = self::login($dbType, ['payment_id', 'payment_amount']);
        $this->assertCount(1, $alters);
        $this->assertStringContainsString('payment_url', (string)ifset($alters, 0));
    }

    #[DataProvider('databaseTypes')]
    public function testATenantWithTheSst841ColumnsGetsOnlyThePaymentAmount(string $dbType): void
    {
        // an account that logged in with PR #969 (SST-841) alone
        $alters = self::login($dbType, ['payment_id', 'payment_url']);
        $this->assertCount(1, $alters);
        $this->assertStringContainsString('payment_amount integer', (string)ifset($alters, 0));
        $this->assertSame([], self::login($dbType, rentalPaymentColumnsDb::$columns), 'a later login changes nothing');
    }
}
