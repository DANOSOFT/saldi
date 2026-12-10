<?php
// 20261124 CL/LH MB-177 Runs the contact update of the order pages against real PostgreSQL.
//
// Choosing a contact in the order's contact list opens the page by GET with kontakt and id, and the page writes
// that name on the order. The name and the id are outside values: the update must set this order's contact to
// the text as typed and leave every other order alone, whatever the text or id holds.
// The block is lifted from kreditor/ordre.php, finans/ordre.php and debitor/ordre.php and run with the real
// query on an ordrer table in a private schema on the shared SQL fixture database.
// Codex review: a malformed id changes no order at all, the debtor e-mail follows the same rules, and each page
// checks the order id from the link before it opens the database.
// 20261210 LH MB-177 The connect check accepts the __DIR__ include form from #1199 and reads PHP tokens, not text.
//             The block runs with the page's $sag_workflow_case_id set to 0, as outside a case, so it adds no warning.
namespace OrderContactUpdateSqlFixture {

    final class Rec
    {
        /** @var \PgSql\Connection|null */
        public static $connection = null;
    }

    function db_modify($qtxt, $spor = '')
    {
        $result = pg_query(Rec::$connection, (string)$qtxt);
        if ($result === false) {
            throw new \RuntimeException('query failed: ' . pg_last_error(Rec::$connection));
        }
        return $result;
    }

    /** Same as includes/db_query.php db_escape_string() for PostgreSQL. */
    function db_escape_string($qtext)
    {
        return pg_escape_string(Rec::$connection, str_replace("\0", '', (string)$qtext));
    }

    /** Same contract as includes/std_func.php if_isset() for the two forms the pages use. */
    function if_isset($arrayOrVar, $default = null, $key = null)
    {
        if ($key === null) {
            return isset($arrayOrVar) ? $arrayOrVar : $default;
        }
        return is_array($arrayOrVar) && array_key_exists($key, $arrayOrVar) && $arrayOrVar[$key] !== null ? $arrayOrVar[$key] : $default;
    }
}

namespace Saldi\Tests\OrderContactUpdateSql {

    use OrderContactUpdateSqlFixture\Rec;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class OrderContactUpdateSqlTest extends TestCase
    {
        private const FIXTURE = 'OrderContactUpdateSqlFixture';

        private string $schema = '';

        protected function setUp(): void
        {
            require_once __DIR__ . '/../support/database/TestDatabase.php';
            $reason = \TestDatabase::unavailableReason();
            if ($reason !== null) {
                self::markTestSkipped($reason);
            }
            $connection = \TestDatabase::connect(\TestDatabase::sqlFixture(static::class)->name());
            $this->schema = 'mb177_' . bin2hex(random_bytes(6));
            pg_query($connection, 'CREATE SCHEMA ' . $this->schema);
            pg_query($connection, 'SET search_path TO ' . $this->schema);
            pg_query($connection, "SET statement_timeout = '15s'");
            pg_query($connection, 'CREATE TABLE ordrer (id serial PRIMARY KEY, kontakt varchar(150), email varchar(150))');
            pg_query($connection, "INSERT INTO ordrer (id, kontakt, email) VALUES (1, 'Første', 'a@x.dk'), (2, 'Anden', 'b@x.dk'), (3, 'Tredje', 'c@x.dk')");
            Rec::$connection = $connection;
        }

        protected function tearDown(): void
        {
            if (Rec::$connection !== null) {
                pg_query(Rec::$connection, 'DROP SCHEMA IF EXISTS ' . $this->schema . ' CASCADE');
                pg_close(Rec::$connection);
                Rec::$connection = null;
            }
        }

        /** @return array<string, array{0: string}> */
        public static function pages(): array
        {
            return array(
                'kreditor' => array('kreditor/ordre.php'),
                'finans' => array('finans/ordre.php'),
                'debitor' => array('debitor/ordre.php'),
            );
        }

        /** The statement around the page's "update ordrer set kontakt=", from its "if" to the end of its body. */
        private static function block(string $page): string
        {
            $src = file_get_contents(__DIR__ . '/../../../' . $page);
            self::assertNotFalse($src);
            $sink = strpos($src, 'update ordrer set kontakt=');
            self::assertNotFalse($sink, $page . ': the contact update is gone');
            $start = strrpos(substr($src, 0, $sink), "\nif");
            self::assertNotFalse($start);
            $start++;
            $depth = 0;
            $len = strlen($src);
            for ($i = $start; $i < $len; $i++) {
                $c = $src[$i];
                if ($c === '{') {
                    $depth++;
                } elseif ($c === '}') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                } elseif ($c === ';' && $depth === 0 && $i > $sink) {
                    break;
                }
            }
            $block = substr($src, $start, $i + 1 - $start);
            foreach (array('db_modify', 'db_escape_string', 'if_isset') as $fn) {
                $block = preg_replace('/(?<![\w\\\\>$])' . $fn . '\(/', '\\' . self::FIXTURE . '\\' . $fn . '(', $block);
            }
            return $block;
        }

        /**
         * Runs the page's contact update for one GET request.
         * @param array<string, mixed> $get
         */
        private function runContactUpdate(string $page, array $get): void
        {
            $block = self::block($page);
            $_GET = $get;
            // The pages have read these from $_GET by the time the block runs.
            $id = $get['id'] ?? null;
            $kontakt = $get['kontakt'] ?? null;
            // debitor/ordre.php has set this to an int before the block; 0 means the page was not opened through a case.
            $sag_workflow_case_id = 0;
            eval($block);
        }

        /** @return array<int, string> kontakt by order id */
        private function contacts(): array
        {
            $rows = pg_fetch_all(pg_query(Rec::$connection, 'SELECT id, kontakt FROM ordrer ORDER BY id')) ?: array();
            $out = array();
            foreach ($rows as $row) {
                $out[(int)$row['id']] = (string)$row['kontakt'];
            }
            return $out;
        }

        #[DataProvider('pages')]
        public function testAPlainNameIsSetOnThisOrderOnly(string $page): void
        {
            $this->runContactUpdate($page, array('id' => '2', 'kontakt' => 'Hanne Holm'));
            self::assertSame(array(1 => 'Første', 2 => 'Hanne Holm', 3 => 'Tredje'), $this->contacts());
        }

        #[DataProvider('pages')]
        public function testANameWithAnApostropheIsStoredAsTyped(string $page): void
        {
            $this->runContactUpdate($page, array('id' => '2', 'kontakt' => "Sean O'Brien"));
            self::assertSame(array(1 => 'Første', 2 => "Sean O'Brien", 3 => 'Tredje'), $this->contacts());
        }

        /** A name that closes the quote and comments out the rest must not reach the other orders. */
        #[DataProvider('pages')]
        public function testANameThatClosesTheQuoteDoesNotChangeOtherOrders(string $page): void
        {
            $name = "Hanne' --";
            $this->runContactUpdate($page, array('id' => '2', 'kontakt' => $name));
            self::assertSame(array(1 => 'Første', 2 => $name, 3 => 'Tredje'), $this->contacts());
        }

        /** A name is text, never an SQL expression: string concatenation in it is stored as typed. */
        #[DataProvider('pages')]
        public function testANameIsNeverEvaluatedAsSql(string $page): void
        {
            $name = "A' || 'B";
            $this->runContactUpdate($page, array('id' => '2', 'kontakt' => $name));
            self::assertSame(array(1 => 'Første', 2 => $name, 3 => 'Tredje'), $this->contacts());
        }

        /** An id that is not a whole number changes no order at all. */
        #[DataProvider('pages')]
        public function testAnIdThatIsNotAWholeNumberChangesNoOrder(string $page): void
        {
            foreach (array('1 or id > 0', "1' or '1'='1") as $id) {
                try {
                    $this->runContactUpdate($page, array('id' => $id, 'kontakt' => 'Hanne Holm'));
                } catch (\RuntimeException $e) {
                    // A refused statement changes nothing; only a change to an order fails this test.
                }
                self::assertSame(array(1 => 'Første', 2 => 'Anden', 3 => 'Tredje'), $this->contacts(), 'id ' . $id . ' changed an order');
            }
        }

        /** debitor/ordre.php also takes the contact's e-mail from the link, with the same rules. */
        public function testTheDebtorEmailIsSetOnThisOrderOnlyAndStoredAsTyped(): void
        {
            $email = "o'brien@x.dk' --";
            $this->runContactUpdate('debitor/ordre.php', array('id' => '2', 'kontakt' => 'Sean', 'email' => $email));
            $rows = pg_fetch_all(pg_query(Rec::$connection, 'SELECT id, email FROM ordrer ORDER BY id')) ?: array();
            self::assertSame(array('a@x.dk', $email, 'c@x.dk'), array_column($rows, 'email'));
        }

        /**
         * The page refuses a link whose order id is not a whole number before it opens the database,
         * so every query on the page that reads the id gets a whole number.
         */
        #[DataProvider('pages')]
        public function testThePageChecksTheOrderIdBeforeItConnects(string $page): void
        {
            [$guard, $connect, $call] = self::guardAndConnect((string)file_get_contents(__DIR__ . '/../../../' . $page));
            self::assertNotNull($guard, $page . ' does not check the order id from the link');
            self::assertNotNull($connect, $page . ' does not include connect.php');
            self::assertLessThan($connect, $guard, $page . ' checks the order id after it connects');
            $keys = $page === 'debitor/ordre.php' ? "array('id','ordre_id')" : "array('id','tjek')";
            self::assertStringStartsWith('order_ids_from_link_are_whole_numbers($_GET,' . $keys . ')', $call);
        }

        /**
         * Finds the guard and the connect include as PHP tokens, so comments, strings and spacing cannot stand in for them.
         * @return array{0: ?int, 1: ?int, 2: string} token index of the guard's "if", of the first include or require of
         *         includes/connect.php, and the guard's call from its function name to the "{", without spaces
         */
        private static function guardAndConnect(string $src): array
        {
            $tokens = array();
            foreach (token_get_all($src) as $token) {
                $token = is_array($token) ? array($token[0], $token[1]) : array(null, $token);
                if (!in_array($token[0], array(T_COMMENT, T_DOC_COMMENT, T_WHITESPACE), true)) {
                    $tokens[] = $token;
                }
            }
            $guard = null;
            $connect = null;
            $call = '';
            $includes = array(T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE);
            foreach ($tokens as $i => [$type, $text]) {
                if ($guard === null && $type === T_IF && ($tokens[$i + 1][1] ?? '') === '(' && ($tokens[$i + 2][1] ?? '') === '!'
                    && ($tokens[$i + 3][0] ?? null) === T_STRING && $tokens[$i + 3][1] === 'order_ids_from_link_are_whole_numbers') {
                    $guard = $i;
                    for ($j = $i + 3; isset($tokens[$j]) && $tokens[$j][1] !== '{'; $j++) {
                        $call .= $tokens[$j][1];
                    }
                }
                if ($connect === null && in_array($type, $includes, true)) {
                    for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j][1] !== ';'; $j++) {
                        if ($tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING && preg_match('~\.\./includes/connect\.php["\']$~', $tokens[$j][1])) {
                            $connect = $i;
                        }
                    }
                }
            }
            return array($guard, $connect, $call);
        }

        /** kontakt[]= in the link sends an array; the page must not write it. */
        #[DataProvider('pages')]
        public function testAnArrayAsTheNameChangesNothing(string $page): void
        {
            try {
                $this->runContactUpdate($page, array('id' => '2', 'kontakt' => array('x')));
            } catch (\Throwable $e) {
                // Refused is fine; a write is not.
            }
            self::assertSame(array(1 => 'Første', 2 => 'Anden', 3 => 'Tredje'), $this->contacts());
        }
    }
}
