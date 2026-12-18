<?php
// 20261218 CL/MMR SST-1190 Kreditor > Ordrer: the Kontonr search runs against real PostgreSQL tables with a supplier order whose kontonr is empty or has letters.
//                 Ranges with account numbers above float precision and of 30 digits keep their bounds (Codex r1).
//                 Ranges round decimal and exponent accounts like the old search, and 0 is searched through the grid's real row and count queries (Codex r2).
//                 Exponents with leading zeros and a tiny 1e-10000 compare like PostgreSQL's numeric (Codex r3).
//
// Before, the fixed column was type number, so the grid searched round(ordrer.kontonr::numeric, 0) and the first such order stopped the whole search.
// ordrer is built in a private schema on the shared SQL fixture database, with kontonr as text as in a customer database.
namespace CreditorOrderKontonrSearchFixture {

    final class Rec
    {
        /** @var \PgSql\Connection|null */
        public static $connection = null;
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

    function db_escape_string($text)
    {
        return pg_escape_string(Rec::$connection, (string)$text);
    }

    function if_isset(&$var, $default = null)
    {
        return isset($var) ? $var : $default;
    }

    function findtekst($text, $sprogId = 1)
    {
        return substr((string)$text, strpos((string)$text, '|') + 1);
    }
}

namespace Saldi\Tests\CreditorOrderKontonrSearch {

    use CreditorOrderKontonrSearchFixture\Rec;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class CreditorOrderKontonrSearchTest extends TestCase
    {
        private const LIST_PAGE = __DIR__ . '/../../../kreditor/ordreliste.php';
        private const HELPER = __DIR__ . '/../../../includes/kreditorOrderFuncIncludes/creditorOrderKontonrSearch.php';
        private const GRID = __DIR__ . '/../../../includes/kreditorOrderFuncIncludes/creditor_orderlist_grid.php';
        private const FIXTURE = 'CreditorOrderKontonrSearchFixture';

        private string $schema = '';

        protected function setUp(): void
        {
            require_once __DIR__ . '/../support/database/TestDatabase.php';
            $reason = \TestDatabase::unavailableReason();
            if ($reason !== null) {
                self::markTestSkipped($reason);
            }
            $connection = \TestDatabase::connect(\TestDatabase::sqlFixture(static::class)->name());
            $this->schema = 'kontonr_' . bin2hex(random_bytes(6));
            pg_query($connection, 'CREATE SCHEMA ' . $this->schema);
            pg_query($connection, 'SET search_path TO ' . $this->schema);
            pg_query($connection, "SET statement_timeout = '15s'");
            pg_query($connection, 'CREATE TABLE ordrer (id serial PRIMARY KEY, ordrenr integer, art varchar(2), status integer, kontonr varchar(30))');
            pg_query($connection, "INSERT INTO ordrer (ordrenr, art, status, kontonr) VALUES
                (1, 'KO', 1, '2000'), (2, 'KO', 1, '12000'), (3, 'KO', 1, 'K-77'), (4, 'KO', 1, ''), (5, 'KK', 2, '2000'),
                (6, 'KO', 2, '20001'), (7, 'KO', 1, NULL), (8, 'DO', 1, '1500'), (9, 'KO', 1, 'O''Hara'), (10, 'KO', 1, ' 1500 '),
                (11, 'KO', 1, '9007199254740992'), (12, 'KO', 1, '9007199254740993'), (13, 'KO', 1, '02000'),
                (14, 'KO', 1, '100000000000000000000000000000'), (15, 'KO', 1, '100000000000000000000000000001'), (16, 'KO', 1, '-5'), (17, 'KO', 1, '1500.5'),
                (18, 'KO', 1, '0'), (19, 'KO', 1, '1e3'), (20, 'KO', 1, '1999.5'), (21, 'KO', 1, '1000.4'),
                (22, 'KK', 2, '1e00003'), (23, 'KK', 2, '1e+00003'), (24, 'KK', 2, '1500e00000'), (25, 'KK', 2, '1e-10000')");
            Rec::$connection = $connection;
            if (!function_exists('\\' . self::FIXTURE . '\\creditorOrderKontonrSearch')) {
                $helper = file_get_contents(self::HELPER);
                self::assertNotFalse($helper);
                $helper = preg_replace('/^<\?php/', 'namespace ' . self::FIXTURE . ';', $helper);
                eval(str_replace('__DIR__', var_export(dirname(self::HELPER), true), $helper));
                // The grid's real row and count query builders and its column defaults.
                $grid = file_get_contents(self::GRID);
                self::assertNotFalse($grid);
                $code = '';
                foreach (array('normalize_columns', 'build_query', 'build_count_query') as $function) {
                    self::assertSame(1, preg_match('/^function ' . $function . '\(.*?^\}$/ms', $grid, $match), $function);
                    $code .= $match[0] . "\n";
                }
                self::assertSame(1, preg_match('/^\$defaultValues = \[.*?^\];$/ms', $grid, $match), 'defaultValues');
                $code .= 'function gridDefaults() { return ' . substr($match[0], strlen('$defaultValues = ')) . ' }';
                eval('namespace ' . self::FIXTURE . '; ' . $code);
            }
        }

        protected function tearDown(): void
        {
            if (Rec::$connection !== null) {
                pg_query(Rec::$connection, 'DROP SCHEMA IF EXISTS ' . $this->schema . ' CASCADE');
                pg_close(Rec::$connection);
                Rec::$connection = null;
            }
        }

        /** @return array<string, mixed> The fixed kontonr column as kreditor/ordreliste.php defines it. */
        private static function kontonrColumn(): array
        {
            $src = file_get_contents(self::LIST_PAGE);
            self::assertNotFalse($src);
            $start = strpos($src, '    "kontonr" => array(');
            self::assertNotFalse($start, 'the fixed kontonr column is gone');
            $end = strpos($src, "\n    ),\n", $start);
            $sprog_id = 1;
            $columns = eval('namespace ' . self::FIXTURE . '; return array(' . substr($src, $start, $end + 7 - $start) . ');');
            return $columns['kontonr'];
        }

        /** @return array<int, int> ordrenr of the supplier orders the list shows for the search term. */
        private static function search(string $term): array
        {
            $column = self::kontonrColumn();
            self::assertNotSame('number', $column['type'], 'kontonr is searched as a number (round(ordrer.kontonr::numeric, 0))');
            self::assertArrayHasKey('generateSearch', $column, 'kontonr falls back to the grid default search, which casts to numeric');
            // creditor_orderlist_grid.php passes the term through addslashes() first.
            $where = $column['generateSearch']($column, addslashes($term));
            $result = \CreditorOrderKontonrSearchFixture\db_select("SELECT ordrenr FROM ordrer WHERE (art = 'KO' OR art = 'KK') AND (status = 1 OR status = 2) AND $where ORDER BY ordrenr");
            return array_map('intval', array_column(pg_fetch_all($result) ?: array(), 'ordrenr'));
        }

        /** @return array<string, array{0: string, 1: array<int, int>}> */
        public static function searches(): array
        {
            return array(
                'one account, as pre-filled from the creditor card' => array('2000', array(1, 5)),
                'no near matches' => array('12000', array(2)),
                'letters' => array('K-77', array(3)),
                'apostrophe' => array("O'Hara", array(9)),
                'range: leading zeros, decimals and exponents rounded as round(kontonr::numeric, 0)' => array('1000:2000', array(1, 5, 10, 13, 17, 19, 20, 21, 22, 23, 24)),
                'range with semicolon (1999.5 rounds to 2000)' => array('2000;12000', array(1, 2, 5, 13, 20)),
                'range stops below a rounded-up decimal' => array('1000:1500', array(10, 19, 21, 22, 23, 24)),
                'range with a Danish decimal bound' => array('1500,5:1501', array(17)),
                'negative range' => array('-10:-1', array(16)),
                'exact zero' => array('0', array(18)),
                'exponent with leading zeros (Codex r3)' => array('1000:1000', array(19, 21, 22, 23)),
                'exact search stays text for an exponent' => array('1e00003', array(22)),
                'range above float precision (Codex r1)' => array('9007199254740991:9007199254740992', array(11)),
                'range above float precision, semicolon' => array('9007199254740993;9007199254740999', array(12)),
                'range of 30 digits' => array('100000000000000000000000000001:100000000000000000000000000009', array(15)),
                'range from zero (1e-10000 rounds to 0)' => array('0:1', array(18, 25)),
                'leading zeros are kept for an exact search' => array('02000', array(13)),
                'range with spaces' => array(' 12000 : 20001 ', array(2, 6)),
                'no match' => array('99', array()),
                'range without a match' => array('3:4', array()),
            );
        }

        /**
         * @param array<int, int> $expected
         */
        #[DataProvider('searches')]
        public function testTheSearchDoesNotFailOnAnEmptyOrLetterKontonr(string $term, array $expected): void
        {
            self::assertSame($expected, self::search($term));
        }

        /**
         * Runs the grid's real row and count builders for the search fields, as the page does.
         *
         * @param array<string, string> $searchTerms Search field => typed text.
         * @return array{rows: array<int, int>, count: int, sql: string}
         */
        private static function gridSearch(array $searchTerms): array
        {
            $other = array('field' => 'firmanavn', 'type' => 'text', 'searchable' => true,
                'generateSearch' => function ($column, $term) {
                    return "'firmanavn searched for " . $term . "' = ''";
                });
            $columns = \CreditorOrderKontonrSearchFixture\normalize_columns(array(self::kontonrColumn(), $other), \CreditorOrderKontonrSearchFixture\gridDefaults());
            $gridData = array('query' => "SELECT ordrenr FROM ordrer WHERE (art = 'KO' OR art = 'KK') AND (status = 1 OR status = 2) AND {{WHERE}} ORDER BY {{SORT}}");
            $rowsSql = \CreditorOrderKontonrSearchFixture\build_query('kredorliste_ordrer', $gridData, $columns, array(), $searchTerms, 'ordrenr', 100, 0);
            $countSql = \CreditorOrderKontonrSearchFixture\build_count_query($gridData, $columns, array(), $searchTerms, 'ordrenr');
            $rows = pg_fetch_all(\CreditorOrderKontonrSearchFixture\db_select($rowsSql)) ?: array();
            $count = pg_fetch_assoc(\CreditorOrderKontonrSearchFixture\db_select($countSql));
            return array('rows' => array_map('intval', array_column($rows, 'ordrenr')), 'count' => (int)$count['total_items'], 'sql' => $rowsSql . "\n" . $countSql);
        }

        public function testTheGridSearchesKontonrZeroInTheRowAndCountQueries(): void
        {
            $got = self::gridSearch(array('kontonr' => '0', 'firmanavn' => ''));
            self::assertSame(array(18), $got['rows']);
            self::assertSame(1, $got['count']);
        }

        public function testZeroInAnotherSearchFieldStillLeavesItUnfiltered(): void
        {
            $got = self::gridSearch(array('kontonr' => '2000', 'firmanavn' => '0'));
            self::assertSame(array(1, 5), $got['rows']);
            self::assertSame(2, $got['count']);
            self::assertStringNotContainsString('firmanavn searched for', $got['sql']);
        }

        public function testAnEmptyKontonrSearchLeavesTheListUnfiltered(): void
        {
            $got = self::gridSearch(array('kontonr' => '', 'firmanavn' => ''));
            self::assertCount(24, $got['rows'], 'all KO/KK orders with status 1 or 2');
            self::assertSame(24, $got['count']);
        }

        public function testANonMatchingKontonrFindsNothingInBothQueries(): void
        {
            $got = self::gridSearch(array('kontonr' => '99', 'firmanavn' => ''));
            self::assertSame(array(), $got['rows']);
            self::assertSame(0, $got['count']);
        }

        public function testTheColumnIsShownAsText(): void
        {
            $column = self::kontonrColumn();
            self::assertSame('text', $column['type']);
            self::assertSame('left', $column['align']);
            self::assertSame('K-77', $column['valueGetter']('K-77', array(), $column));
            self::assertTrue($column['searchZero']);
        }
    }
}
