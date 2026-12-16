<?php
// 20261105 CL/LH Pins that Bogfør in Lageroptælling adds up an item's counts and demands a recount when its stock changed between them (testlab stock-count-import-recount).
//                The recount list runs the real vis_optalling() on sqlite, so an item number is looked up as text, also O'RING or 0.
// 20261105 CL/LH Pins that opening the final posting link again, with nothing left to post, writes nothing and does not die with a TypeError.
// 20261105 CL/LH Pins that zeroing an item with two lagerstatus rows for one variant and warehouse sets both to 0 and keeps their shelf locations.
//                A variant's count ends on one row through both bogfor() and opdat_behold(), also with a second warehouse, and the import sets one row.
// 20261216 CL/MMR SST-1105 Pins that the item lookup, the import and Bogfør with an earlier count date keep the current stock in lagerstatus.
//                 That is the stock on the count date plus the purchases and sales after it, for an item with and without variants.

namespace Saldi\Tests\StockCountRecount;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

function db_select($sql, $source = null) {
    $GLOBALS['stockCountSql'][] = $sql;
    return $GLOBALS['stockCountDb']->query($sql);
}

function db_fetch_array($statement) {
    if ($statement === false) {
        return false;
    }
    return $statement->fetch(PDO::FETCH_ASSOC);
}

function db_modify($sql, $source = null) {
    $GLOBALS['stockCountSql'][] = $sql;
    $GLOBALS['stockCountDb']->exec($sql);
    return "0\tquery accepted";
}

/** pg_escape_string() with standard_conforming_strings on, which is how sqlite quotes too. */
function db_escape_string($text) {
    return str_replace("'", "''", (string)$text);
}

function dkdecimal($tal, $decimaler = 2) {
    return is_numeric($tal) ? number_format((float)$tal, (int)$decimaler, ',', '.') : $tal;
}

function findtekst($textId, $languageID) {
    $parts = explode('|', (string)$textId, 2);
    return $parts[1] ?? $parts[0];
}

function usdate($date) {
    [$day, $month, $year] = explode('-', (string)$date);
    return "$year-$month-$day";
}

function dkdato($date) {
    [$year, $month, $day] = explode('-', (string)$date);
    return "$day-$month-$year";
}

function transaktion($action) {
    $GLOBALS['stockCountDb']->exec($action);
}

/** importer() moves the upload into ../temp/<db>/; the test's file is no upload, so it is copied. */
function move_uploaded_file($from, $to) {
    return copy($from, $to);
}

/**
 * bogfor() in lager/optalling.php used to open a new entry for every row of a variant-0 item. The
 * database returns variant_id 0 as the string '0', and in_array() never found it among the NULLs kept
 * for it. The last row then replaced the ones before, so after a sale and a second shelf count the
 * preview booked A at 1 - 20 = -19 and never asked for a recount. The recount list it never reached
 * also queried id='' for every item, and it hands the item number to vis_optalling(), which put it
 * into SQL unescaped and listed every item for a number PHP reads as false, such as "0".
 *
 * bogfor() is a page function that prints, posts and exits, so its grouping loop and recount list are
 * lifted from the shipped source, together with vis_optalling() and the page's own $vnr, and run on an
 * in-memory sqlite database that returns every value as a string, as pg_fetch_array() does.
 *
 * Opening the link for the final posting again, after it ran, left no unposted count. bogfor() filled
 * $reg_id only in its loop over those counts, so on PHP 8 in_array($id, $reg_id) died with a TypeError,
 * and without "nulstil" opdat_behold() died on count() the same way. On PHP 7 it went on and, with
 * "nulstil", set every item to 0, also the items just counted. bogfor() and opdat_behold() are lifted
 * whole for this and post on the sqlite database.
 *
 * The posting wrote an item's new stock to the first lagerstatus row the database returned for its
 * variant and warehouse. An item with two such rows kept its old stock on the other one, so zeroing
 * set its batches and varer to 0 while the warehouse still summed to -2. The other row may hold the
 * item's shelf location in lok1-lok5, so it is set to 0 and not deleted. opdat_behold(), which the
 * posting runs next for items with variants, wrote the stock again on the variant's last row on any
 * warehouse, so a count could end on two rows. The import set every row to the stock. All three now
 * write through set_warehouse_stock(), lifted with opdat_behold() and run with the real
 * stock_rows_condition() from includes/std_func.php, and importer() is lifted whole.
 *
 * A count with an earlier date is listed against the stock on that date, but the lookup, the import
 * and Bogfør also wrote that stock (or the count) to lagerstatus, which holds the stock now, so the
 * purchases and sales since were lost there (SST-1105). The page's item lookup is lifted from its
 * top-level code as lookup_item_stock().
 */
final class StockCountRecountTest extends TestCase
{
    private const OPTALLING = __DIR__ . '/../../../lager/optalling.php';
    private const STD_FUNC = __DIR__ . '/../../../includes/std_func.php';

    /** The testlab's items A, B and C (varenr, kostpris), and an item with variants. */
    private const ITEMS = [
        13 => ['5744004902131', 'CaMaRose Snefnug - 7312 Mellemgrå', 30.4],
        18 => ['5744004902193', 'CaMaRose Snefnug - 7325 Sort', 30.4],
        102 => ['cmr2028', 'CaMaRose Økologisk Sommeruld - 2028 Mint Lyspetrol', 16.8],
        50 => ['VAR-50', 'Item with variants', 10.0],
    ];

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required for the isolated stock count database.');
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $db->exec("CREATE TABLE regulering (id INTEGER PRIMARY KEY, vare_id INTEGER, variant_id INTEGER, lager INTEGER,
            beholdning TEXT, optalt TEXT, tidspkt TEXT, bogfort TEXT)");
        $db->exec("CREATE TABLE varer (id INTEGER PRIMARY KEY, varenr TEXT, stregkode TEXT, beskrivelse TEXT, kostpris TEXT,
            gruppe INTEGER, lukket TEXT, beholdning NUMERIC DEFAULT 0)");
        $db->exec("CREATE TABLE lagerstatus (id INTEGER PRIMARY KEY AUTOINCREMENT, lager INTEGER, vare_id INTEGER,
            variant_id INTEGER, beholdning TEXT, lok1 TEXT, lok2 TEXT, lok3 TEXT, lok4 TEXT, lok5 TEXT)");
        $db->exec("CREATE TABLE variant_varer (id INTEGER PRIMARY KEY, vare_id INTEGER, variant_stregkode TEXT,
            variant_beholdning NUMERIC DEFAULT 0)");
        $db->exec("CREATE TABLE grupper (id INTEGER PRIMARY KEY AUTOINCREMENT, art TEXT, kodenr TEXT, box2 TEXT,
            box5 TEXT, box8 TEXT, fiscal_year TEXT)");
        $db->exec("CREATE TABLE batch_kob (id INTEGER PRIMARY KEY AUTOINCREMENT, vare_id INTEGER, linje_id INTEGER,
            kobsdate TEXT, fakturadate TEXT, ordre_id INTEGER, antal NUMERIC, pris NUMERIC, rest NUMERIC,
            lager INTEGER, variant_id INTEGER)");
        $db->exec("CREATE TABLE batch_salg (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_kob_id INTEGER,
            vare_id INTEGER, linje_id INTEGER, salgsdate TEXT, fakturadate TEXT, ordre_id INTEGER, antal NUMERIC,
            pris NUMERIC, lev_nr INTEGER, lager INTEGER, variant_id INTEGER)");
        $db->exec("INSERT INTO grupper (art,kodenr,box2) VALUES ('RA','1','2025')");
        $db->exec("INSERT INTO grupper (art,kodenr,box8,fiscal_year) VALUES ('VG','2','on','1')");
        $db->exec("INSERT INTO variant_varer (id,vare_id,variant_stregkode) VALUES (7,50,'VAR-50-7'),(70,50,'VAR-50-70'),
            (8,50,'VAR-50-8')");
        $db->exec("INSERT INTO lagerstatus (lager,vare_id,variant_id,beholdning) VALUES (1,13,0,'20.000'),(1,18,0,'8.000'),
            (1,102,0,'15.000'),(1,50,7,'4.000'),(1,50,70,'4.000'),(1,50,8,'5.000')");
        foreach (self::ITEMS as $id => [$varenr, $beskrivelse, $kostpris]) {
            self::addItem($db, $id, $varenr, $beskrivelse, $kostpris);
        }
        $GLOBALS['stockCountDb'] = $db;
        $GLOBALS['stockCountSql'] = [];
        $GLOBALS['bgcolor'] = '#eeeeee';
        $GLOBALS['bgcolor2'] = '#ffffff';
        $GLOBALS['regnaar'] = 1;
        $GLOBALS['dato'] = '31-12-2025';
        $GLOBALS['sprog_id'] = 1;
        self::lift();
    }

    private static function addItem(PDO $db, int $id, ?string $varenr, string $beskrivelse, float $kostpris): void
    {
        $insert = $db->prepare("INSERT INTO varer (id,varenr,beskrivelse,kostpris,gruppe,lukket) VALUES (?,?,?,?,2,'')");
        $insert->execute([$id, $varenr, $beskrivelse, number_format($kostpris, 3, '.', '')]);
    }

    private static function renumber(int $id, ?string $varenr): void
    {
        $GLOBALS['stockCountDb']->prepare("UPDATE varer SET varenr = ? WHERE id = ?")->execute([$varenr, $id]);
    }

    /**
     * Evaluates vis_optalling(), the page's "$vnr = ...;" as page_vnr($varenr), and bogfor()'s
     * grouping loop and recount list, from "$x = -1;" up to the accept link, as
     * recount_check($lager, $godkend_regdif). bogfor() and opdat_behold() are evaluated whole, the latter
     * with the functions up to gentael(), set_warehouse_stock() among them, and importer() and
     * stock_rows_condition() too.
     */
    private static function lift(): void
    {
        static $lifted = false;
        if ($lifted) {
            return;
        }
        $src = file_get_contents(self::OPTALLING);
        self::assertNotFalse($src, 'could not read lager/optalling.php');

        $from = strpos($src, 'function vis_optalling(');
        $to = strpos($src, '} # vis_optalling', (int)$from);
        self::assertNotFalse($from, 'vis_optalling() is no longer in lager/optalling.php');
        self::assertNotFalse($to, 'vis_optalling() no longer ends with "} # vis_optalling"');
        $renderer = substr($src, $from, $to + 1 - $from);

        self::assertSame(1, preg_match('/^\$vnr = [^\n]*;$/m', $src, $page), 'the page no longer sets $vnr on a line of its own');

        $from = strpos($src, '$x = -1;');
        self::assertNotFalse($from, 'bogfor() no longer starts its grouping with $x = -1;');
        $recount = strpos($src, 'if ($y) {', $from);
        self::assertNotFalse($recount, 'bogfor() no longer tests $y for a recount');
        $to = strpos($src, 'print "<tr><td colspan=8>Klik <a href=optalling.php?nulstil_ej_optalt=', $recount);
        self::assertNotFalse($to, 'the recount list no longer ends with the accept link');
        $code = substr($src, $from, $to - $from);

        $from = strpos($src, 'function bogfor(');
        $to = strpos($src, '} # endfunc bogfor', (int)$from);
        self::assertNotFalse($from, 'bogfor() is no longer in lager/optalling.php');
        self::assertNotFalse($to, 'bogfor() no longer ends with "} # endfunc bogfor"');
        $posting = substr($src, $from, $to + 1 - $from);
        $from = strpos($src, 'function opdat_behold(');
        $to = strpos($src, "\nfunction gentael(", (int)$from);
        self::assertNotFalse($from, 'opdat_behold() is no longer in lager/optalling.php');
        self::assertNotFalse($to, 'gentael() no longer follows opdat_behold()');
        $posting .= "\n" . substr($src, $from, $to - $from);
        $from = strpos($src, 'function importer(');
        $to = strpos($src, "\n}\n?>", (int)$from);
        self::assertNotFalse($from, 'importer() is no longer in lager/optalling.php');
        self::assertNotFalse($to, 'importer() is no longer the last function of lager/optalling.php');
        $posting .= "\n" . substr($src, $from, $to + 2 - $from);

        $std = file_get_contents(self::STD_FUNC);
        self::assertNotFalse($std, 'could not read includes/std_func.php');
        $from = strpos($std, 'function stock_rows_condition(');
        $to = strpos($std, "\n\t}\n", (int)$from);
        self::assertNotFalse($from, 'stock_rows_condition() is no longer in includes/std_func.php');
        self::assertNotFalse($to, 'stock_rows_condition() no longer ends with a brace on one tab');
        $posting .= "\n" . substr($std, $from, $to + 3 - $from);

        // The page's item lookup, top-level code from "if ($r['id']) {" up to "# <-20140625", as lookup_item_stock().
        $from = strpos($src, "if (\$r['id']) { # 20140717 + 20161031");
        $to = strpos($src, '# <-20140625', (int)$from);
        self::assertNotFalse($from, 'the item lookup no longer starts with "if ($r[\'id\']) { # 20140717 + 20161031"');
        self::assertNotFalse($to, 'the item lookup no longer ends with "# <-20140625"');
        $lookup = "function lookup_item_stock(\$r, \$date, \$lager, \$lagernr) { \$beholdning = 0;\n"
            . substr($src, $from, $to - $from) . "\n }\n return \$beholdning; }";

        eval('namespace ' . __NAMESPACE__ . '; ' . $renderer
            . "\nfunction page_vnr(\$varenr) { " . $page[0] . " return \$vnr; }"
            . "\nfunction recount_check(\$lager, \$godkend_regdif) { \$y = 0; "
            . $code . "\n }\n return array('y' => \$y, 'reg_id' => \$reg_id, 'reg_diff' => \$reg_diff,"
            . " 'reg_variant_id' => \$reg_variant_id, 'reguleres' => \$reguleres); }");
        eval('namespace ' . __NAMESPACE__ . '; ' . $posting);
        eval('namespace ' . __NAMESPACE__ . '; ' . $lookup);
        $lifted = true;
    }

    /** @param list<array{int, int, int, float, float}> $rows id, vare_id, variant_id, beholdning, optalt */
    private static function counted(array $rows): void
    {
        $insert = $GLOBALS['stockCountDb']->prepare("INSERT INTO regulering VALUES (?,?,?,1,?,?,'202512312359','0')");
        foreach ($rows as [$id, $item, $variant, $stock, $counted]) {
            $insert->execute([$id, $item, $variant, number_format($stock, 3, '.', ''), number_format($counted, 3, '.', '')]);
        }
    }

    /**
     * @param list<array{int, int, int, float, float}> $rows
     * @return array{state: array{y: int, reg_id: array<int, string>, reg_diff: array<int|string, int>,
     *     reg_variant_id: array<int, ?string>, reguleres: array<int|string, float>}, output: string}
     */
    private function check(array $rows, $godkend_regdif = ''): array
    {
        self::counted($rows);
        ob_start();
        try {
            $state = recount_check('1', $godkend_regdif);
        } finally {
            $output = (string)ob_get_clean();
        }
        return ['state' => $state, 'output' => $output];
    }

    /** @return array{count: int, output: string} */
    private function render($vnr, int $gentael = 0): array
    {
        ob_start();
        try {
            $count = vis_optalling('1', $vnr, $gentael);
        } finally {
            $output = (string)ob_get_clean();
        }
        return ['count' => $count, 'output' => $output];
    }

    /** The cells vis_optalling() prints an item's number in. */
    private static function itemCells(string $output): array
    {
        preg_match_all('#<td><b>([^<]*)</b></td><td><b>#', $output, $matches);
        return $matches[1];
    }

    /** The testlab's rows: A counted 21 at stock 21, one A sold, A counted 1 more at stock 20; B and C once. */
    private static function afterASaleAndASecondCount(): array
    {
        return [[2855, 13, 0, 21, 21], [2856, 18, 0, 8, 7], [2857, 102, 0, 15, 17], [2858, 13, 0, 20, 1]];
    }

    /** Buys $antal of an item into warehouse 1 before the count date, so it has that stock. */
    private static function bought(int $item, float $antal): void
    {
        $db = $GLOBALS['stockCountDb'];
        $db->prepare("INSERT INTO batch_kob (vare_id,linje_id,kobsdate,fakturadate,ordre_id,antal,pris,rest,lager,variant_id)
            VALUES (?,0,'2025-12-01','2025-12-01',0,?,10,?,1,0)")->execute([$item, $antal, $antal]);
        $db->prepare("UPDATE varer SET beholdning = beholdning + ? WHERE id = ?")->execute([$antal, $item]);
        $db->prepare("UPDATE lagerstatus SET beholdning = ? WHERE vare_id = ? AND variant_id = 0 AND lager = 1")
            ->execute([$antal, $item]);
    }

    /** Runs bogfor() for warehouse 1 on 31-12-2025, as the page does for its posting links, and returns what it printed. */
    private function post(string $nulstil_ej_optalt, string $bogfor): string
    {
        $GLOBALS['nulstil_ej_optalt'] = $nulstil_ej_optalt; // opdat_behold() reads the page's variable
        $GLOBALS['stockCountSql'] = [];
        ob_start();
        try {
            bogfor('1', $nulstil_ej_optalt, '31-12-2025', $bogfor, '');
        } finally {
            $output = (string)ob_get_clean();
        }
        return $output;
    }

    /** @return array{varer: string, lagerstatus: string, batch_salg: string} */
    private static function stockOf(int $item): array
    {
        $db = $GLOBALS['stockCountDb'];
        $one = static function (string $sql) use ($db, $item): string {
            $statement = $db->prepare($sql);
            $statement->execute([$item]);
            return (string)$statement->fetchColumn();
        };
        return [
            'varer' => $one("SELECT beholdning FROM varer WHERE id = ?"),
            'lagerstatus' => $one("SELECT beholdning FROM lagerstatus WHERE vare_id = ? AND variant_id = 0 AND lager = 1"),
            'batch_salg' => $one("SELECT count(*) || ':' || coalesce(sum(antal), 0) FROM batch_salg WHERE vare_id = ?"),
        ];
    }

    /** @return array<string, array{string, string}> nulstil_ej_optalt, bogfor */
    public static function replays(): array
    {
        return [
            'final posting with zeroing' => ['on', '2'],
            'final posting' => ['', '2'],
            'preview with zeroing' => ['on', '1'],
        ];
    }

    /**
     * The testlab's replay: A and B were counted and posted, A at 21 and B at 7, and the link for the
     * final posting is opened again.
     */
    #[DataProvider('replays')]
    public function testOpeningThePostingAgainWithNothingCountedPostsNothing(string $nulstil_ej_optalt, string $bogfor): void
    {
        self::bought(13, 21);
        self::bought(18, 7);
        $GLOBALS['stockCountDb']->exec("INSERT INTO regulering VALUES (1,13,0,1,'21.000','21.000','202512312359','1'),
            (2,18,0,1,'8.000','7.000','202512312359','1')");
        $before = [self::stockOf(13), self::stockOf(18)];

        $output = $this->post($nulstil_ej_optalt, $bogfor);

        self::assertStringContainsString('Der er ingen optalte varer at bogføre.', $output);
        self::assertSame([], preg_grep('/^\s*(insert|update|delete)\b/i', $GLOBALS['stockCountSql']), 'nothing is written');
        self::assertSame($before, [self::stockOf(13), self::stockOf(18)], 'A and B keep the stock they were counted at');
        self::assertStringNotContainsString('Lagerregulering udført', $output);
        self::assertStringNotContainsString('endelig lagerregulering', $output, 'no link to post an empty count');
    }

    /**
     * @return array<string, array{list<array{int, ?int, int, ?string}>}> item 4064's lagerstatus rows on
     *     warehouse 1, oldest first: id, variant_id, beholdning, the shelf location in lok1-lok5
     */
    public static function stockRowsOfAnItemAtMinusTwo(): array
    {
        return [
            'as in the golden: the old stock on a row without a variant' => [[[4312, null, -2, null], [4313, 0, 0, null]]],
            'the only location on the newer row' => [[[4312, null, -2, null], [4313, 0, 0, 'A-01-03']]],
            'the old stock and the only location on the newer row' => [[[4312, 0, 0, null], [4313, 0, -2, 'A-01-03']]],
            'a location on each row' => [[[4312, 0, -2, 'A-01-03'], [4313, 0, 0, 'B-02-01']]],
            'one row, without a variant' => [[[4312, null, -2, 'A-01-03']]],
        ];
    }

    /**
     * The testlab's item 4064: sold 2 it never had, so its batches add up to -2, and it has two
     * lagerstatus rows on warehouse 1, 4312 with the -2 and variant NULL, and 4313 with 0 and variant 0.
     * Zeroing the uncounted items set the batches and varer to 0 but wrote the 0 to whichever variant-0
     * row the database returned first, so the other row kept its -2 and the warehouse still summed to -2.
     * A row with variant NULL was not found at all unless an item lookup on the page had set it to 0.
     * Product cards and labels read lok1 from any of the item's rows on the warehouse, so a row that
     * goes to 0 keeps its shelf location.
     *
     * @param list<array{int, ?int, int, ?string}> $stockRows
     */
    #[DataProvider('stockRowsOfAnItemAtMinusTwo')]
    public function testZeroingAnItemSetsEachOfItsStockRowsToZeroAndKeepsTheirLocations(array $stockRows): void
    {
        $db = $GLOBALS['stockCountDb'];
        self::addItem($db, 4064, '5702855125352', 'Hjerteophæng rød 35 cm', 35.0);
        $db->exec("UPDATE varer SET beholdning = -2 WHERE id = 4064");
        $db->exec("INSERT INTO batch_salg (batch_kob_id,vare_id,linje_id,salgsdate,fakturadate,ordre_id,antal,pris,lev_nr,lager,variant_id)
            VALUES (0,4064,1,'2025-10-16','2025-10-16',1,2,35,1,1,0)");
        $insert = $db->prepare("INSERT INTO lagerstatus (id,lager,vare_id,variant_id,beholdning,lok1,lok2,lok3,lok4,lok5)
            VALUES (?,1,4064,?,?,?,?,?,?,?)");
        $expected = [];
        foreach ($stockRows as $n => [$id, $variant, $stock, $location]) {
            $locations = $location === null ? ['', null, null, null, null] : [$location, "$location/2", "$location/3", "$location/4", "$location/5"];
            $insert->execute([$id, $variant, number_format($stock, 3, '.', ''), ...$locations]);
            $expected[] = [(string)$id, $n === 0 || $variant !== null ? '0' : null, 0.0, ...$locations];
        }
        self::bought(13, 21);
        self::counted([[1, 13, 0, 21, 21]]);

        $output = $this->post('on', '2');

        self::assertStringContainsString('Lagerregulering udført.', $output);
        $rows = array_map(
            static fn(array $row): array => [$row[0], $row[1], (float)$row[2], ...array_slice($row, 3)],
            $db->query("SELECT id, variant_id, beholdning, lok1, lok2, lok3, lok4, lok5 FROM lagerstatus WHERE vare_id = 4064 ORDER BY id")
                ->fetchAll(PDO::FETCH_NUM)
        );
        self::assertSame($expected, $rows, 'every row is kept at 0 with its locations, the oldest as variant 0, so no row keeps the old -2');
        self::assertEqualsWithDelta(0.0, (float)$db->query("SELECT beholdning FROM varer WHERE id = 4064")->fetchColumn(), .000001);
        self::assertSame(['varer' => '21', 'lagerstatus' => '21', 'batch_salg' => '0:0'], self::stockOf(13), 'A counted at its stock is left alone');
    }

    /**
     * @return array<string, array{list<array{int, int, int, string}>, array<int, int>}> item 50's lagerstatus rows
     *     for variant 7, oldest first (id, warehouse, beholdning, shelf location in lok1), and each row's stock after
     *     6 are counted on warehouse 1
     */
    public static function stockRowsOfAVariant(): array
    {
        return [
            'the stock on the newer row' => [[[4312, 1, 0, 'A-01-03'], [4313, 1, 4, 'B-02-01']], [4312 => 6, 4313 => 0]],
            'the stock on the older row' => [[[4312, 1, 4, 'A-01-03'], [4313, 1, 0, 'B-02-01']], [4312 => 6, 4313 => 0]],
            'one row' => [[[4312, 1, 4, 'A-01-03']], [4312 => 6]],
            'and a row on warehouse 2' => [
                [[4312, 1, 0, 'A-01-03'], [4313, 1, 4, 'B-02-01'], [4314, 2, 3, 'C-03-02']],
                [4312 => 6, 4313 => 0, 4314 => 3],
            ],
            'and two rows on warehouse 2' => [
                [[4312, 1, 4, 'A-01-03'], [4314, 2, 0, 'C-03-02'], [4315, 2, 3, 'D-04-01']],
                [4312 => 6, 4314 => 3, 4315 => 0],
            ],
        ];
    }

    /**
     * Variant 7 of item 50 has 4 on warehouse 1 in its batches, and 6 are counted there. Bogfør put the 6 on the
     * variant's row it found first. opdat_behold(), which the posting runs next and which sets an item with variants
     * from its batches, kept only the variant's last row on any warehouse and put the warehouse's stock on that one,
     * and it added a row for each other warehouse with stock. With two rows on warehouse 1 both ended at 6, and the
     * warehouse at 12 while the batches and the item had 6. Both stages now put the stock on the oldest row of the
     * variant and warehouse and set the others to 0, so no row is added and each keeps its warehouse and location.
     *
     * @param list<array{int, int, int, string}> $stockRows
     * @param array<int, int> $after
     */
    #[DataProvider('stockRowsOfAVariant')]
    public function testACountOfAVariantEndsOnOneRowAfterBothPostingStages(array $stockRows, array $after): void
    {
        $db = $GLOBALS['stockCountDb'];
        $db->exec("INSERT INTO grupper (art,kodenr) VALUES ('LG','1'),('LG','2')");
        $db->exec("DELETE FROM lagerstatus WHERE vare_id = 50 AND variant_id = 7");
        $insert = $db->prepare("INSERT INTO lagerstatus (id,lager,vare_id,variant_id,beholdning,lok1) VALUES (?,?,50,7,?,?)");
        $perWarehouse = [];
        foreach ($stockRows as [$id, $lager, $stock, $location]) {
            $insert->execute([$id, $lager, number_format($stock, 3, '.', ''), $location]);
            $perWarehouse[$lager] = ($perWarehouse[$lager] ?? 0) + $stock;
        }
        $buy = $db->prepare("INSERT INTO batch_kob (vare_id,linje_id,kobsdate,fakturadate,ordre_id,antal,pris,rest,lager,variant_id)
            VALUES (50,0,'2025-12-01','2025-12-01',0,?,10,?,?,?)");
        foreach ($perWarehouse as $lager => $stock) {
            $buy->execute([$stock, $stock, $lager, 7]);
        }
        $buy->execute([4, 4, 1, 70]);
        $buy->execute([5, 5, 1, 8]);
        $db->exec("UPDATE variant_varer SET variant_beholdning = CASE id WHEN 7 THEN " . array_sum($perWarehouse) . " WHEN 70 THEN 4 ELSE 5 END");
        $db->exec("UPDATE varer SET beholdning = " . (array_sum($perWarehouse) + 9) . " WHERE id = 50");
        self::counted([[1, 50, 7, $perWarehouse[1], 6]]);

        $output = $this->post('', '2');

        self::assertStringContainsString('Lagerregulering udført.', $output);
        $rows = $db->query("SELECT id, lager, beholdning, lok1 FROM lagerstatus WHERE vare_id = 50 AND variant_id = 7 ORDER BY id")
            ->fetchAll(PDO::FETCH_NUM);
        self::assertSame(
            array_map(static fn(array $row): array => [(string)$row[0], (string)$row[1], (float)$after[$row[0]], $row[3]], $stockRows),
            array_map(static fn(array $row): array => [$row[0], $row[1], (float)$row[2], $row[3]], $rows),
            'the count is on the oldest row of warehouse 1, the other rows keep their warehouse and location, and no row is added'
        );
        $one = static fn(string $sql): float => (float)$db->query($sql)->fetchColumn();
        $batches = $one("SELECT sum(antal) FROM batch_kob WHERE vare_id = 50 AND variant_id = 7")
            - $one("SELECT coalesce(sum(antal), 0) FROM batch_salg WHERE vare_id = 50 AND variant_id = 7");
        self::assertEqualsWithDelta(6 + ($perWarehouse[2] ?? 0), $batches, .000001, '2 bought in on warehouse 1');
        self::assertEqualsWithDelta($batches, (float)array_sum($after), .000001, 'the variant\'s rows add up to its batches');
        self::assertEqualsWithDelta($batches, $one("SELECT variant_beholdning FROM variant_varer WHERE id = 7"), .000001);
        self::assertEqualsWithDelta($batches + 9, $one("SELECT beholdning FROM varer WHERE id = 50"), .000001);
        self::assertEqualsWithDelta($batches + 9, $one("SELECT sum(beholdning) FROM lagerstatus WHERE vare_id = 50"), .000001, 'the item\'s rows add up to its stock');
    }

    /**
     * @return array<string, array{list<array{int, ?int, int, string}>}> item 4064's lagerstatus rows on warehouse 1,
     *     oldest first: id, variant_id, beholdning, shelf location in lok1
     */
    public static function stockRowsAtTheImport(): array
    {
        return [
            'as in the golden: the stock on a row without a variant' => [[[4312, null, -2, 'A-01-03'], [4313, 0, 0, 'B-02-01']]],
            'the stock on the newer row' => [[[4312, 0, 0, 'A-01-03'], [4313, 0, -2, 'B-02-01']]],
        ];
    }

    /**
     * Importing a count file writes each item's stock on the count date to lagerstatus. It set every variant-0 row
     * of the item on the warehouse to it, so item 4064, at -2 in its batches with two rows, summed to -4 there. It now
     * writes as the posting does: -2 on the oldest row, 0 on the other, both kept with their location.
     *
     * @param list<array{int, ?int, int, string}> $stockRows
     */
    #[DataProvider('stockRowsAtTheImport')]
    public function testTheImportPutsAnItemsStockOnOneRow(array $stockRows): void
    {
        $db = $GLOBALS['stockCountDb'];
        self::addItem($db, 4064, '5702855125352', 'Hjerteophæng rød 35 cm', 35.0);
        $db->exec("INSERT INTO batch_salg (batch_kob_id,vare_id,linje_id,salgsdate,fakturadate,ordre_id,antal,pris,lev_nr,lager,variant_id)
            VALUES (0,4064,1,'2025-10-16','2025-10-16',1,2,35,1,1,0)");
        $insert = $db->prepare("INSERT INTO lagerstatus (id,lager,vare_id,variant_id,beholdning,lok1) VALUES (?,1,4064,?,?,?)");
        foreach ($stockRows as [$id, $variant, $stock, $location]) {
            $insert->execute([$id, $variant, number_format($stock, 3, '.', ''), $location]);
        }

        // importer() moves the upload to ../temp/<db>/<bruger_id>.csv and lists unknown items next to it.
        $work = sys_get_temp_dir() . '/stock-count-import-' . bin2hex(random_bytes(4));
        mkdir("$work/temp/test_39", 0700, true);
        mkdir("$work/lager");
        file_put_contents("$work/optaelling.csv", "5702855125352;0\n");
        $globals = ['db' => $GLOBALS['db'] ?? null, 'bruger_id' => $GLOBALS['bruger_id'] ?? null];
        $GLOBALS['db'] = 'test_39';
        $GLOBALS['bruger_id'] = 1;
        $_POST['dato'] = '31-12-2025';
        $_FILES['uploadfile'] = ['name' => 'optaelling.csv', 'tmp_name' => "$work/optaelling.csv", 'error' => 0];
        $cwd = getcwd();
        chdir("$work/lager");
        ob_start();
        try {
            importer('1', '31-12-2025');
        } finally {
            $output = (string)ob_get_clean();
            chdir((string)$cwd);
            unset($_POST['dato'], $_FILES['uploadfile']);
            $GLOBALS['db'] = $globals['db'];
            $GLOBALS['bruger_id'] = $globals['bruger_id'];
            array_map('unlink', array_merge(glob("$work/temp/test_39/*") ?: [], ["$work/optaelling.csv"]));
            array_map('rmdir', ["$work/temp/test_39", "$work/temp", "$work/lager", $work]);
        }

        self::assertStringContainsString('1 varenumre importeret i liste', $output);
        $counts = array_map(
            static fn(array $row): array => [$row[0], $row[1], (float)$row[2], (float)$row[3], $row[4]],
            $db->query("SELECT vare_id, variant_id, optalt, beholdning, bogfort FROM regulering")->fetchAll(PDO::FETCH_NUM)
        );
        self::assertSame([['4064', '0', 0.0, -2.0, '0']], $counts, 'the count of 0 is listed against the -2 in the batches');
        $rows = array_map(
            static fn(array $row): array => [$row[0], $row[1], (float)$row[2], $row[3]],
            $db->query("SELECT id, variant_id, beholdning, lok1 FROM lagerstatus WHERE vare_id = 4064 ORDER BY id")->fetchAll(PDO::FETCH_NUM)
        );
        self::assertSame([['4312', '0', -2.0, 'A-01-03'], ['4313', '0', 0.0, 'B-02-01']], $rows, 'the -2 is on the oldest row, as variant 0, and the other row is 0');
    }

    public function testACountIsStillPosted(): void
    {
        self::bought(13, 21);
        self::counted([[1, 13, 0, 21, 20]]);

        $output = $this->post('', '2');

        self::assertStringContainsString('Lagerregulering udført.', $output);
        self::assertStringNotContainsString('Der er ingen optalte varer', $output);
        self::assertSame(['varer' => '20', 'lagerstatus' => '20', 'batch_salg' => '1:1'], self::stockOf(13), 'A is adjusted from 21 to the 20 counted');
        $unposted = $GLOBALS['stockCountDb']->query("SELECT count(*) FROM regulering WHERE bogfort = '0'")->fetchColumn();
        self::assertSame('0', (string)$unposted, 'the count is posted');
    }

    /** @param array{state: array<string, mixed>, output: string} $result */
    private static function assertRecountOfOnly(string $varenr, array $result): void
    {
        self::assertGreaterThan(0, $result['state']['y'], 'the stock changed between the item\'s two counts, so Bogfør must ask for a recount');
        self::assertStringContainsString('skal optælles igen', $result['output']);
        self::assertSame([$varenr], self::itemCells($result['output']), 'the recount list shows that item and nothing else');
        self::assertStringNotContainsString('Optalt i alt', $result['output'], 'a recount list has no totals of the whole count');
    }

    public function testASaleBetweenTwoCountsOfAnItemDemandsARecountOfThatItem(): void
    {
        $result = $this->check(self::afterASaleAndASecondCount());
        $state = $result['state'];

        self::assertSame(['13', '18', '102'], array_values($state['reg_id']), 'one entry per item, not one per count');
        self::assertSame(1, $state['reg_diff'][13]);
        self::assertSame(0, $state['reg_diff'][18]);
        self::assertSame(0, $state['reg_diff'][102]);
        self::assertRecountOfOnly('5744004902131', $result);
        self::assertContains("select varenr from varer where id = 13", $GLOBALS['stockCountSql']);
        foreach ($GLOBALS['stockCountSql'] as $sql) {
            self::assertStringNotContainsString("id=''", $sql, 'an item id is never empty in SQL');
        }
    }

    public function testAnItemNumberWithAQuoteIsLookedUpAsText(): void
    {
        self::renumber(13, "O'RING");
        $result = $this->check(self::afterASaleAndASecondCount());

        self::assertRecountOfOnly("O'RING", $result);
        self::assertSame(1, count(preg_grep("/varer\.varenr='O''RING'/", $GLOBALS['stockCountSql'])));
    }

    public function testItemNumberZeroIsAnItemNumberAndNotEveryItem(): void
    {
        self::renumber(13, '0');
        $result = $this->check(self::afterASaleAndASecondCount());

        self::assertRecountOfOnly('0', $result);
    }

    public function testAnItemWithoutANumberDoesNotListEveryCount(): void
    {
        self::renumber(13, null);
        $result = $this->check(self::afterASaleAndASecondCount());

        self::assertGreaterThan(0, $result['state']['y']);
        self::assertSame([], self::itemCells($result['output']), 'B and C are not part of the recount');
    }

    public function testARecountForAnItemThatNoLongerExistsListsNothingElse(): void
    {
        $GLOBALS['stockCountDb']->exec('DELETE FROM varer WHERE id = 13');
        $result = $this->check(self::afterASaleAndASecondCount());

        self::assertGreaterThan(0, $result['state']['y']);
        self::assertSame([], self::itemCells($result['output']), 'an empty item number would list every count');
    }

    public function testCountsOfAnItemOnSeveralShelvesAddUp(): void
    {
        $result = $this->check([[1, 13, 0, 21, 15], [2, 13, 0, 21, 6]]);
        $state = $result['state'];

        self::assertSame(0, $state['y'], 'the stock did not change between the counts');
        self::assertSame(['13'], array_values($state['reg_id']));
        self::assertEqualsWithDelta(0.0, $state['reguleres'][13], .000001, '15 + 6 counted against 21 in stock needs no adjustment');
        self::assertSame('', $result['output']);
    }

    public function testAcceptingTheLatestStockAddsTheCountsUpAgainstIt(): void
    {
        $state = $this->check(self::afterASaleAndASecondCount(), '1')['state'];

        self::assertSame(0, $state['y'], 'godkend_regdif accepts the latest stock instead of asking again');
        self::assertEqualsWithDelta(2.0, $state['reguleres'][13], .000001, '21 + 1 counted against the latest stock 20');
        self::assertEqualsWithDelta(-1.0, $state['reguleres'][18], .000001);
        self::assertEqualsWithDelta(2.0, $state['reguleres'][102], .000001);
    }

    public function testAnItemCountedOnceIsAdjustedByItsCountAsBefore(): void
    {
        $state = $this->check([[2856, 18, 0, 8, 7], [2857, 102, 0, 15, 17]])['state'];

        self::assertSame(0, $state['y']);
        self::assertSame([null, null], array_values($state['reg_variant_id']));
        self::assertEqualsWithDelta(-1.0, $state['reguleres'][18], .000001);
        self::assertEqualsWithDelta(2.0, $state['reguleres'][102], .000001);
    }

    public function testVariantCountsAreGroupedPerVariant(): void
    {
        // Variants 7 and 70 of item 50: "50.7" and "50.70" are equal numbers, so they must not be compared as such.
        $state = $this->check([[1, 50, 7, 5, 3], [2, 50, 7, 5, 2], [3, 50, 70, 4, 4]])['state'];

        self::assertSame(0, $state['y']);
        self::assertSame(['50.7', '50.70'], array_values($state['reg_id']));
        self::assertSame(['50.7', '50.70'], array_values($state['reg_variant_id']));
        self::assertEqualsWithDelta(0.0, $state['reguleres']['50.7'], .000001, '3 + 2 counted against 5 in stock');
        self::assertEqualsWithDelta(0.0, $state['reguleres']['50.70'], .000001);
    }

    public function testAVariantWhoseStockChangedListsItsItemOnce(): void
    {
        $result = $this->check([[1, 50, 7, 5, 3], [2, 50, 7, 4, 1], [3, 50, 8, 6, 6], [4, 50, 8, 5, 1], [5, 18, 0, 8, 7]]);

        self::assertGreaterThan(0, $result['state']['y']);
        self::assertSame(1, $result['state']['reg_diff']['50.7']);
        self::assertSame(1, $result['state']['reg_diff']['50.8']);
        self::assertSame(1, count(preg_grep("/varer\.varenr='VAR-50'/", $GLOBALS['stockCountSql'])), 'the item is listed by its number, once');
        self::assertStringContainsString('VAR-50-7', $result['output']);
        self::assertStringContainsString('VAR-50-8', $result['output']);
        self::assertStringNotContainsString('5744004902193', $result['output'], 'B did not change');
    }

    public function testThePageListsEveryCountWhenNoItemIsLookedUp(): void
    {
        self::renumber(13, '0');
        self::counted(self::afterASaleAndASecondCount());

        // The page looks up no item for an empty or "0" input (if ($varenr)), so it lists every count then.
        foreach (['', null, '0'] as $varenr) {
            $page = $this->render(page_vnr($varenr));
            self::assertSame(4, $page['count'], 'varenr ' . var_export($varenr, true));
            self::assertSame(['0', '5744004902193', 'cmr2028'], self::itemCells($page['output']));
            self::assertStringContainsString('Optalt i alt 4', $page['output']);
        }
        self::assertSame('cmr2028', page_vnr('cmr2028'));
    }

    public function testTheListOfOneItemShowsThatItemAlone(): void
    {
        self::renumber(13, '0');
        self::counted(self::afterASaleAndASecondCount());

        $item = $this->render('0');
        self::assertSame(2, $item['count'], 'both counts of item 0');
        self::assertSame(['0'], self::itemCells($item['output']));
        self::assertStringNotContainsString('Optalt i alt', $item['output']);

        $none = $this->render("O'RING");
        self::assertSame(0, $none['count']);
        self::assertSame([], self::itemCells($none['output']));
    }

    /** Adds a dated purchase or sale of an item on warehouse 1 and keeps varer, variant_varer and lagerstatus with it. */
    private static function moved(int $item, int $variant, string $date, float $antal): void
    {
        $db = $GLOBALS['stockCountDb'];
        if ($antal > 0) {
            $db->prepare("INSERT INTO batch_kob (vare_id,linje_id,kobsdate,fakturadate,ordre_id,antal,pris,rest,lager,variant_id)
                VALUES (?,0,?,?,0,?,10,?,1,?)")->execute([$item, $date, $date, $antal, $antal, $variant]);
        } else {
            $db->prepare("INSERT INTO batch_salg (batch_kob_id,vare_id,linje_id,salgsdate,fakturadate,ordre_id,antal,pris,lev_nr,lager,variant_id)
                VALUES (0,?,1,?,?,1,?,10,1,1,?)")->execute([$item, $date, $date, -$antal, $variant]);
        }
        $db->prepare("UPDATE varer SET beholdning = beholdning + ? WHERE id = ?")->execute([$antal, $item]);
        $db->prepare("UPDATE variant_varer SET variant_beholdning = variant_beholdning + ? WHERE id = ?")->execute([$antal, $variant]);
        $db->prepare("UPDATE lagerstatus SET beholdning = beholdning + ? WHERE vare_id = ? AND variant_id = ? AND lager = 1")
            ->execute([$antal, $item, $variant]);
    }

    /** Imports a count file for warehouse 1 dated 31-12-2025, as the page's «Importér» does, and returns what it printed. */
    private function import(string $file): string
    {
        $work = sys_get_temp_dir() . '/stock-count-import-' . bin2hex(random_bytes(4));
        mkdir("$work/temp/test_39", 0700, true);
        mkdir("$work/lager");
        file_put_contents("$work/optaelling.csv", $file);
        $globals = ['db' => $GLOBALS['db'] ?? null, 'bruger_id' => $GLOBALS['bruger_id'] ?? null];
        $GLOBALS['db'] = 'test_39';
        $GLOBALS['bruger_id'] = 1;
        $_POST['dato'] = '31-12-2025';
        $_FILES['uploadfile'] = ['name' => 'optaelling.csv', 'tmp_name' => "$work/optaelling.csv", 'error' => 0];
        $cwd = getcwd();
        chdir("$work/lager");
        ob_start();
        try {
            importer('1', '31-12-2025');
        } finally {
            $output = (string)ob_get_clean();
            chdir((string)$cwd);
            unset($_POST['dato'], $_FILES['uploadfile']);
            $GLOBALS['db'] = $globals['db'];
            $GLOBALS['bruger_id'] = $globals['bruger_id'];
            array_map('unlink', array_merge(glob("$work/temp/test_39/*") ?: [], ["$work/optaelling.csv"]));
            array_map('rmdir', ["$work/temp/test_39", "$work/temp", "$work/lager", $work]);
        }
        return $output;
    }

    /** The item's stock on warehouse 1 in lagerstatus, and in all of lagerstatus as the webshop stock sync sums it. */
    private static function stockRows(int $item, int $variant): array
    {
        $db = $GLOBALS['stockCountDb'];
        $one = static function (string $sql, array $args) use ($db): float {
            $statement = $db->prepare($sql);
            $statement->execute($args);
            return (float)$statement->fetchColumn();
        };
        return [
            'lagerstatus' => $one("SELECT sum(beholdning) FROM lagerstatus WHERE vare_id = ? AND variant_id = ? AND lager = 1", [$item, $variant]),
            'shop total' => $one("SELECT sum(beholdning) AS total_stock FROM lagerstatus WHERE vare_id = ?", [$item]),
        ];
    }

    /**
     * B has 8 on the count date 31-12-2025; 2 are bought and 1 sold after it, so its stock now is 9. A count of 7
     * on that date is imported and posted. The import listed the count against the 8 but also wrote the 8 to
     * lagerstatus, and Bogfør wrote the 7 counted there, so the item card, the lists and the webshop lost the
     * purchase and the sale while the batches and varer kept them. lagerstatus now keeps the stock now: 9 after
     * the import and 7 + 2 - 1 = 8 after Bogfør, as varer.
     */
    public function testAnImportAndPostingOnAnEarlierDateKeepTheMovementsSinceInTheStock(): void
    {
        self::bought(18, 8);
        self::moved(18, 0, '2026-01-05', 2);
        self::moved(18, 0, '2026-01-06', -1);
        self::assertSame(['lagerstatus' => 9.0, 'shop total' => 9.0], self::stockRows(18, 0));

        $output = $this->import("5744004902193;7\n");

        self::assertStringContainsString('1 varenumre importeret i liste', $output);
        $counts = $GLOBALS['stockCountDb']->query("SELECT optalt, beholdning FROM regulering")->fetchAll(PDO::FETCH_NUM);
        self::assertSame([[7.0, 8.0]], array_map(static fn(array $row): array => [(float)$row[0], (float)$row[1]], $counts), 'the count is listed against the stock on the count date');
        self::assertSame(['lagerstatus' => 9.0, 'shop total' => 9.0], self::stockRows(18, 0), 'the import leaves the stock now in lagerstatus');

        $output = $this->post('', '2');

        self::assertStringContainsString('Lagerregulering udført.', $output);
        self::assertSame(['lagerstatus' => 8.0, 'shop total' => 8.0], self::stockRows(18, 0), 'the count of 7 on the count date plus the 2 bought and 1 sold since');
        self::assertSame('8', self::stockOf(18)['varer']);
    }

    /**
     * Variant 7 of item 50 has 4 on the count date and 3 bought after it, so 7 now. A count of 5 on that date is
     * imported and posted. The import wrote the 4 to the variant's lagerstatus row; it now keeps the 7, and after
     * Bogfør the variant has 5 + 3 = 8 in lagerstatus, in variant_varer and in its batches.
     */
    public function testAnImportOfAVariantOnAnEarlierDateKeepsTheMovementsSinceInTheStock(): void
    {
        $db = $GLOBALS['stockCountDb'];
        $db->exec("UPDATE lagerstatus SET beholdning = 0 WHERE vare_id = 50 AND variant_id = 7");
        self::moved(50, 7, '2025-12-01', 4);
        self::moved(50, 7, '2026-01-05', 3);

        $output = $this->import("VAR-50-7;5\n");

        self::assertStringContainsString('1 varenumre importeret i liste', $output);
        $counts = $db->query("SELECT variant_id, optalt, beholdning FROM regulering")->fetchAll(PDO::FETCH_NUM);
        self::assertSame([['7', 5.0, 4.0]], array_map(static fn(array $row): array => [$row[0], (float)$row[1], (float)$row[2]], $counts));
        self::assertSame(7.0, self::stockRows(50, 7)['lagerstatus'], 'the import leaves the variant\'s stock now in lagerstatus');

        $output = $this->post('', '2');

        self::assertStringContainsString('Lagerregulering udført.', $output);
        self::assertSame(8.0, self::stockRows(50, 7)['lagerstatus']);
        self::assertSame(8.0, (float)$db->query("SELECT variant_beholdning FROM variant_varer WHERE id = 7")->fetchColumn());
    }

    /**
     * Looking B up in the count form on 31-12-2025, without counting it, shows its 8 on that date. The lookup also
     * wrote the 8 to lagerstatus; it now keeps the 10 B has after the 2 bought since. On today's date the lookup
     * shows and keeps the stock now, as before.
     */
    public function testLookingAnItemUpOnAnEarlierDateShowsThatDaysStockAndKeepsTheStockNow(): void
    {
        self::bought(18, 8);
        self::moved(18, 0, '2026-01-05', 2);
        $item = ['id' => '18'];

        self::assertSame(8.0, (float)lookup_item_stock($item, '2025-12-31', '1', ['1', '2']), 'the form shows the stock on the count date');
        self::assertSame(['lagerstatus' => 10.0, 'shop total' => 10.0], self::stockRows(18, 0), 'lagerstatus keeps the stock now');

        self::assertSame(10.0, (float)lookup_item_stock($item, date('Y-m-d'), '1', ['1', '2']));
        self::assertSame(['lagerstatus' => 10.0, 'shop total' => 10.0], self::stockRows(18, 0));
    }
}
