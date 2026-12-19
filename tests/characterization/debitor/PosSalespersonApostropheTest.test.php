<?php
// 20261217 CL/MMR SST-1137 The salesperson name ($ref) reaches the item lookup unescaped and is escaped once where it goes into SQL.
//                 A name with an apostrophe (O'Neil) or æøå finds its employee and department, and the session name is not escaped twice.
//
// vareopslag() (includes/orderFuncIncludes/productLookup.php) and the salesperson lookup in varescan()
// (debitor/func/pos_ordre_itemscan.php) are lifted from the shipped source and run against sqlite
// (support/pos_call_sites_database.php), which rejects an unescaped apostrophe the way Postgres does.

namespace Saldi\Tests\PosSalespersonApostrophe;

use PDO;
use PHPUnit\Framework\TestCase;

use function Saldi\Tests\PosCallSites\liftBlock;
use function Saldi\Tests\PosCallSites\shipped;

final class StopLookup extends \RuntimeException {}

/** Runs the statement, so a syntax error surfaces; stops vareopslag() before it renders the item list. */
function db_select($sql, $source = null)
{
    $statement = \Saldi\Tests\PosCallSites\db_select($sql, $source);
    if (preg_match('/^select afd from ansatte where navn = /', $sql)) {
        $GLOBALS['sst1137LookupRow'] = $statement->fetch(PDO::FETCH_ASSOC);
        throw new StopLookup();
    }
    return $statement;
}

function db_fetch_array($statement)
{
    return \Saldi\Tests\PosCallSites\db_fetch_array($statement);
}

function db_modify($sql, $source = null)
{
    return \Saldi\Tests\PosCallSites\db_modify($sql, $source);
}

function db_escape_string($qtext)
{
    return \Saldi\Tests\PosCallSites\db_escape_string($qtext);
}

function findtekst($id, $sprog_id)
{
    return 'tekst';
}

/** vareopslag() logs its call to ../temp/<db>/; nothing is written in the test. */
function file_put_contents($file, $data, $flags = 0)
{
    return strlen((string)$data);
}

final class PosSalespersonApostropheTest extends TestCase
{
    private const ORDER = 51;

    private PDO $db;

    private array $savedGlobals = [];

    private ?string $savedPhpSelf = null;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required for the isolated POS fixtures.');
        }
        require_once __DIR__ . '/support/pos_call_sites_database.php';

        foreach (['afd', 'brugernavn', 'brugernavn_raw', 'bruger_id', 'db', 'menu', 'regnaar', 'sprog_id'] as $name) {
            $this->savedGlobals[$name] = [array_key_exists($name, $GLOBALS), $GLOBALS[$name] ?? null];
        }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $GLOBALS['posCallSitesDb'] = $this->db;
        $GLOBALS['posCallSitesSql'] = [];
        $GLOBALS['sst1137LookupRow'] = null;
        $GLOBALS['afd'] = 0;
        $GLOBALS['bruger_id'] = 0;
        $GLOBALS['db'] = 'fixture_1';
        $GLOBALS['menu'] = '';
        $GLOBALS['regnaar'] = 1;
        $GLOBALS['sprog_id'] = 1;
        $this->savedPhpSelf = $_SERVER['PHP_SELF'] ?? null;
        $_SERVER['PHP_SELF'] = '/debitor/pos_ordre.php';

        $this->db->exec("CREATE TABLE ordrer (id INTEGER PRIMARY KEY, art TEXT, ref TEXT, afd INTEGER)");
        $this->db->exec("CREATE TABLE ansatte (id INTEGER PRIMARY KEY, navn TEXT, initialer TEXT, afd INTEGER)");
        $this->db->exec("CREATE TABLE brugere (id INTEGER PRIMARY KEY, brugernavn TEXT, ansat_id INTEGER)");
        $this->db->exec("CREATE TABLE grupper (id INTEGER PRIMARY KEY, art TEXT, kodenr TEXT, beskrivelse TEXT, box1 TEXT, box7 TEXT, fiscal_year INTEGER)");
        $this->db->exec("INSERT INTO ordrer (id, art, ref, afd) VALUES (" . self::ORDER . ", 'PO', '', 0)");
        // Made-up staff: an employee whose name has an apostrophe, and logins with and without a link to an employee.
        $this->db->exec("INSERT INTO ansatte (id, navn, initialer, afd) VALUES (1, 'O''Neil', 'ON', 4), (2, 'Søren Ærø', 'SÆ', 5), (3, 'Kasse Ånd', 'KÅ', 6)");
        $this->db->exec("INSERT INTO brugere (id, brugernavn, ansat_id) VALUES (1, 'O''Neil', 3), (2, 'Bø''s kasse', 2), (3, 'D''Arcy', NULL)");

        self::liftFunctions();
    }

    protected function tearDown(): void
    {
        if ($this->savedPhpSelf === null) {
            unset($_SERVER['PHP_SELF']);
        } else {
            $_SERVER['PHP_SELF'] = $this->savedPhpSelf;
        }
        foreach ($this->savedGlobals as $name => [$exists, $value]) {
            if ($exists) {
                $GLOBALS[$name] = $value;
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }

    private static function liftFunctions(): void
    {
        static $lifted = false;
        if ($lifted) {
            return;
        }
        $lookup = liftBlock(shipped('includes/orderFuncIncludes/productLookup.php'), 'function vareopslag(');
        $scan = liftBlock(shipped('debitor/func/pos_ordre_itemscan.php'), "if (\$ref) {\n\t\t\tif (\$r=db_fetch_array(db_select(\"select ansat_id from brugere");
        eval('namespace ' . __NAMESPACE__ . '; ' . $lookup
            . ' function scan_salesperson($ref) { ' . $scan . "\n return \$ref; }");
        $lifted = true;
    }

    /** Logs in as $userName the way includes/online.php sets the session globals. */
    private static function logIn(string $userName): void
    {
        $GLOBALS['brugernavn'] = str_replace("'", "''", $userName);
        $GLOBALS['brugernavn_raw'] = $userName;
    }

    /** Opens the POS item lookup on the open order with $ref and returns the department the order got. */
    private function lookUp(string $ref): int
    {
        ob_start();
        try {
            vareopslag('PO', '', 'varenr', self::ORDER, '', $ref, '');
            self::fail('the salesperson lookup before the item list was not reached');
        } catch (StopLookup $stop) {
        } finally {
            ob_end_clean();
        }
        return (int)$this->db->query("SELECT afd FROM ordrer WHERE id = " . self::ORDER)->fetchColumn();
    }

    public function testARawEmployeeNameWithAnApostropheGivesTheOrderItsDepartment(): void
    {
        // varescan() passes the employee name it read from ansatte, finans/ordre.php the posted «Vor ref.»: both unescaped.
        self::logIn('O\'Neil');
        self::assertSame(4, $this->lookUp('O\'Neil'));
        self::assertSame(['afd' => 4], $GLOBALS['sst1137LookupRow'], 'the employee lookup before the item list finds O\'Neil');
    }

    public function testAnEmptyRefUsesTheLoggedInUserEscapedOnce(): void
    {
        // pos_ordre.php, rental.php and ordrefunc.php pass no reference: the logged-in user is used.
        // vareopslag() first looks for an employee with the user's name: «O'Neil» (department 4), not «O''Neil».
        self::logIn('O\'Neil');
        self::assertSame(4, $this->lookUp(''));
    }

    public function testALoginLinkedToAnEmployeeWithAnApostropheAndDanishLetters(): void
    {
        self::logIn('Bø\'s kasse');
        self::assertSame(5, $this->lookUp(''), 'the login is found and its employee Søren Ærø gives department 5');
    }

    public function testALoginWithAnApostropheThatIsNoEmployeeGivesNoDepartmentAndNoError(): void
    {
        self::logIn('D\'Arcy');
        self::assertSame(0, $this->lookUp(''));
        self::assertFalse($GLOBALS['sst1137LookupRow']);
    }

    public function testTheScanFindsTheEmployeeOfAnUnescapedLoginName(): void
    {
        self::assertSame('Søren Ærø', scan_salesperson('Bø\'s kasse'));
        self::assertSame('D\'Arcy', scan_salesperson('D\'Arcy'), 'a login without an employee keeps its own name');
    }

    public function testTheScanStartsFromTheUnescapedSessionName(): void
    {
        $src = shipped('debitor/func/pos_ordre_itemscan.php');
        self::assertMatchesRegularExpression('/\} else \$ref = isset\(\$brugernavn_raw\) \? \(string\) \$brugernavn_raw : \$brugernavn;/', $src,
            'an open order starts from the unescaped user name, which vareopslag() escapes itself');
    }
}
