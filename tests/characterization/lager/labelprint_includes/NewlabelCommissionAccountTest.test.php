<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../support/database/TestDatabase.php';

/**
 * SST-1020: a label printed from an item card (lager/labelprint.php without account and condition) takes the
 * kommission customer from the item number, or from the barcode when there is no item number.
 *
 * A kommission item number is «kb»/«kn», a 3-character shop code and the customer's account number. newlabel.php
 * read the account as the 4 bytes from position 5, so kbsil10000 gave customer 1000, and a shop code with a
 * multibyte character (ø) moved the start: kbsø110000 gave 110000 and kbsøl10000 no customer at all. It now reads the
 * account with commissionItemNoAccount(), so the customer's saved label (mylabel) is printed.
 *
 * Drives newlabel.php the way NewlabelCharacterizationTest and lager/labelprint.php do, against this class's own
 * fresh tenant, and reads the account and condition newlabel.php settled on next to the printed HTML.
 *
 * History:
 * 20261217 CL/MMR Created (SST-1020, Codex round 1: consumer test for newlabel.php).
 */
final class NewlabelCommissionAccountTest extends TestCase
{
    private static ?TestDatabase $database = null;
    private static string $repoRoot;
    private static string $originalCwd;
    private static bool $connected = false;

    /** @var array<string, int> account number => adresser.id */
    private static array $debtors = [];

    /** @var array<string, int> account number => id of the customer's saved label */
    private static array $labels = [];

    public static function setUpBeforeClass(): void
    {
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        self::$database = TestDatabase::create(static::class);

        // Before the require below, so connect.php's assignments land in the global scope (see NewlabelCharacterizationTest).
        global $sqhost, $squser, $sqpass, $sqdb, $db_type, $db_encode, $connection, $db;

        self::$repoRoot = dirname(__DIR__, 4);
        self::$originalCwd = getcwd();
        $_SERVER['REQUEST_URI'] = '/saldi/lager/labelprint.php';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        chdir(self::$repoRoot . '/lager');
        ob_start();
        require_once self::$repoRoot . '/includes/connect.php';
        require_once self::$repoRoot . '/includes/std_func.php';
        ob_end_clean();

        $db = self::$database->name();
        $db_type = 'postgresql';
        $connection = TestDatabase::connect($db);
        self::$connected = true;

        // 1000 and 110000 are what a 4-byte or byte-offset reading of the item numbers below gives.
        foreach (['1000', '10000', '110000'] as $account) {
            db_modify("insert into adresser (kontonr, art, firmanavn) values ('$account', 'D', 'Kommissionskunde $account')", __FILE__ . ' linje ' . __LINE__);
            $r = db_fetch_array(db_select("select id from adresser where kontonr = '$account' and art = 'D'", __FILE__ . ' linje ' . __LINE__));
            self::$debtors[$account] = (int)$r['id'];
            db_modify(
                'insert into mylabel (account_id, price, description, barcode, hidden, created) values ' .
                '(' . self::$debtors[$account] . ", 75, 'LABEL-$account-', 'BC$account', FALSE, '010126')",
                __FILE__ . ' linje ' . __LINE__
            );
            $r = db_fetch_array(db_select('select id from mylabel where account_id = ' . self::$debtors[$account], __FILE__ . ' linje ' . __LINE__));
            self::$labels[$account] = (int)$r['id'];
        }
        foreach (['kbsil10000', 'knsil10000', 'kbsø110000', 'kbsøl10000', 'kbab110000', 'kbsil99999'] as $varenr) {
            db_modify(
                "insert into varer (varenr, beskrivelse, gruppe, salgspris, kostpris) values ('$varenr', 'Kommission $varenr', 0, '0', '0.6')",
                __FILE__ . ' linje ' . __LINE__
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (!self::$connected) {
            return;
        }
        global $connection;
        pg_close($connection);
        $connection = null;
        self::$connected = false;
        self::$database->release();
        self::$database = null;
        chdir(self::$originalCwd);
    }

    /** @return array<string, array{?string, ?string, string, string}> case => [varenr, stregkode, account, condition] */
    public static function itemNumbers(): array
    {
        return [
            'used, 5 digits'                  => ['kbsil10000', null, '10000', 'b'],
            'new, 5 digits'                   => ['knsil10000', null, '10000', 'n'],
            'shop code ending in a digit'     => ['kbab110000', null, '10000', 'b'],
            'multibyte shop code with digit'  => ['kbsø110000', null, '10000', 'b'],
            'multibyte shop code'             => ['kbsøl10000', null, '10000', 'b'],
            'barcode when no item number'     => [null, 'kbsø110000', '10000', 'b'],
        ];
    }

    #[DataProvider('itemNumbers')]
    public function test_the_label_is_printed_for_the_customer_in_the_item_number(?string $varenr, ?string $stregkode, string $account, string $condition): void
    {
        $out = $this->render($varenr, $stregkode, (string)self::$labels[$account]);

        $this->assertSame($account, $out['account']);
        $this->assertSame($condition, $out['condition']);
        $this->assertStringContainsString("LABEL-$account-", $out['html'], "customer $account's saved label is printed");
        $this->assertStringNotContainsString('LABEL-1000-', $out['html']);
        $this->assertStringNotContainsString('LABEL-110000-', $out['html']);
    }

    public function test_an_item_number_for_a_customer_that_does_not_exist_prints_no_saved_label(): void
    {
        $out = $this->render('kbsil99999', null, (string)self::$labels['10000']);

        $this->assertSame('99999', $out['account']);
        $this->assertStringNotContainsString('LABEL-', $out['html']);
    }

    public function test_an_item_number_that_is_not_a_kommission_item_leaves_the_account_empty(): void
    {
        $out = $this->render('VARE10000', null, '');

        $this->assertSame('', $out['account']);
        $this->assertSame('', $out['condition']);
    }

    /**
     * newlabel.php as lager/labelprint.php includes it for one label, without account and condition.
     *
     * @return array{html: string, account: string, condition: string}
     */
    private function render(?string $varenr, ?string $stregkode, string $printIds): array
    {
        $txt = "<top>\n<div id=\"main\">\n</top>\n\n<p>\n\$minbeskrivelse<br>\n</p>\n\n<bottom>\n</div>\n/bottom;";
        $account = '';
        $condition = '';
        $id = null;
        $labelId = null;
        $img = null;
        $page = null;
        $single = 1;
        $qty = null;
        $brotherTD = 0;
        $filename = tempnam(sys_get_temp_dir(), 'sst1020_label_');
        self::assertNotFalse($filename);
        try {
            include self::$repoRoot . '/lager/labelprint_includes/newlabel.php';
            $html = (string)file_get_contents($filename);
        } finally {
            unlink($filename);
        }

        return ['html' => $html, 'account' => (string)$account, 'condition' => (string)$condition];
    }
}
