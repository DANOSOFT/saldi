<?php
// 20261130 CDX/NTR Cover result metadata, rows, connection errors and close with both MySQL driver settings.

namespace DbQueryDriverFixture {
    function mysqli_fetch_field_direct($result, $index) { return $result->fields[$index] ?? false; }
    function mysqli_fetch_row($result) { return array_shift($result->rows); }
    function mysqli_num_rows($result) { return $result->rowCount; }
    function mysqli_num_fields($result) { return count($result->fields); }
    function mysqli_error($connection) { return $connection->error; }
    function mysqli_close($connection) { $connection->closed = true; }

    function pg_field_name($result, $index) { return $result->fields[$index]->name; }
    function pg_field_type($result, $index) { return $result->fields[$index]->pgType; }
    function pg_fetch_row($result) { return array_shift($result->rows); }
    function pg_num_rows($result) { return $result->rowCount; }
    function pg_num_fields($result) { return count($result->fields); }
    function pg_last_error($connection) { return $connection->error; }
    function pg_close($connection) { $connection->closed = true; }
}

namespace {
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    require_once __DIR__ . '/../../../includes/db_query.php';

    final class DbQueryDriverHelpersTest extends TestCase
    {
        private array $globals = [];

        /** Load the production helper bodies unchanged, replacing only the external driver boundary. */
        public static function setUpBeforeClass(): void
        {
            $source = file(__DIR__ . '/../../../includes/db_query.php');
            foreach (['db_error', 'db_close', 'db_field_name', 'db_field_type', 'db_fetch_row', 'db_num_rows', 'db_num_fields'] as $name) {
                $function = new ReflectionFunction($name);
                $body = implode('', array_slice($source, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
                eval('namespace DbQueryDriverFixture;' . $body);
            }
        }

        protected function setUp(): void
        {
            foreach (['db_type', 'connection'] as $name) {
                if (array_key_exists($name, $GLOBALS)) {
                    $this->globals[$name] = $GLOBALS[$name];
                }
            }
        }

        protected function tearDown(): void
        {
            foreach (['db_type', 'connection'] as $name) {
                unset($GLOBALS[$name]);
                if (array_key_exists($name, $this->globals)) {
                    $GLOBALS[$name] = $this->globals[$name];
                }
            }
        }

        public static function drivers(): array
        {
            return ['legacy mysql' => ['mysql'], 'mysqli' => ['mysqli'], 'PostgreSQL' => ['postgresql']];
        }

        #[DataProvider('drivers')]
        public function testRowsCountsAndFieldNamesKeepTheirScalarValues(string $driver): void
        {
            $GLOBALS['db_type'] = $driver;
            $result = (object) [
                'fields' => [(object) ['name' => 'id'], (object) ['name' => 'customer_name']],
                'rows' => [['1', 'Søren'], ['2', null]],
                'rowCount' => 2,
            ];
            self::assertSame(2, DbQueryDriverFixture\db_num_rows($result));
            self::assertSame(2, DbQueryDriverFixture\db_num_fields($result));
            self::assertSame('id', DbQueryDriverFixture\db_field_name($result, 0));
            self::assertSame('customer_name', DbQueryDriverFixture\db_field_name($result, 1));
            self::assertSame(['1', 'Søren'], DbQueryDriverFixture\db_fetch_row($result));
            self::assertSame(['2', null], DbQueryDriverFixture\db_fetch_row($result));
            self::assertNull(DbQueryDriverFixture\db_fetch_row($result));
        }

        #[DataProvider('drivers')]
        public function testErrorsAndCloseUseTheSuppliedConnection(string $driver): void
        {
            $GLOBALS['db_type'] = $driver;
            $GLOBALS['connection'] = (object) ['error' => 'fixture query error', 'closed' => false];
            $this->expectOutputString("fixture query error\n");
            DbQueryDriverFixture\db_error();
            DbQueryDriverFixture\db_close($GLOBALS['connection']);
            self::assertTrue($GLOBALS['connection']->closed);
        }

        #[DataProvider('drivers')]
        public function testFieldTypesRemainStringsForExportHeaders(string $driver): void
        {
            if (!extension_loaded('mysqli')) {
                self::markTestSkipped('MySQLi type constants are unavailable');
            }
            $GLOBALS['db_type'] = $driver;
            $fields = [
                [MYSQLI_TYPE_LONG, 'int', 'int4'],
                [MYSQLI_TYPE_LONGLONG, 'int', 'int8'],
                [MYSQLI_TYPE_BIT, 'int', 'bit'],
                [MYSQLI_TYPE_NEWDECIMAL, 'real', 'numeric'],
                [MYSQLI_TYPE_DOUBLE, 'real', 'float8'],
                [MYSQLI_TYPE_VAR_STRING, 'string', 'varchar'],
                [MYSQLI_TYPE_STRING, 'string', 'bpchar'],
                [MYSQLI_TYPE_BLOB, 'blob', 'text'],
                [MYSQLI_TYPE_DATE, 'date', 'date'],
                [MYSQLI_TYPE_DATETIME, 'datetime', 'timestamp'],
                [MYSQLI_TYPE_TIME, 'time', 'time'],
                [MYSQLI_TYPE_TIMESTAMP, 'timestamp', 'timestamp'],
                [MYSQLI_TYPE_YEAR, 'year', 'int2'],
                [MYSQLI_TYPE_NULL, 'null', 'text'],
                [MYSQLI_TYPE_ENUM, 'enum', 'text'],
                [MYSQLI_TYPE_SET, 'set', 'text'],
                [MYSQLI_TYPE_GEOMETRY, 'geometry', 'point'],
                [-1, 'unknown', 'text'],
            ];
            foreach ($fields as [$type, $mysqlType, $pgType]) {
                $result = (object) ['fields' => [(object) ['type' => $type, 'pgType' => $pgType]]];
                $label = DbQueryDriverFixture\db_field_type($result, 0);
                self::assertSame($driver === 'postgresql' ? $pgType : $mysqlType, $label);
                self::assertSame('id(' . ($driver === 'postgresql' ? $pgType : $mysqlType) . ')', 'id(' . $label . ')');
            }
        }

        public function testMissingMysqlFieldMetadataReturnsFalse(): void
        {
            foreach (['mysql', 'mysqli'] as $driver) {
                $GLOBALS['db_type'] = $driver;
                $result = (object) ['fields' => []];
                self::assertFalse(DbQueryDriverFixture\db_field_name($result, 0));
                self::assertFalse(DbQueryDriverFixture\db_field_type($result, 0));
            }
        }
    }
}
