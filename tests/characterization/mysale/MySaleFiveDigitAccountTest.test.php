<?php
// tests/characterization/mysale/MySaleFiveDigitAccountTest.test.php
//
// Regression test for SST-1020: kommission customers with account numbers of other lengths than 4 digits.
//
// A kommission item number is «kb» (used) or «kn» (new), a 3-character shop code and the customer's account
// number: kbsil4999 belongs to customer 4999. Mit salg (mysale/showMySale.php) found the customer's items with
// varenr like 'kb%<account>', which only looks at the end of the number, so customer 1000 also saw the sales of
// kbsil11000 and customer 999 those of kbsil9999 and kbsil19999. «Mine labels» (mysale/mylabel.php) stopped with
// «fejl i varenr» for every item number that was not exactly 9 characters (customers below 1000 and from 10000).
//
// The test seeds neighbouring customers 999, 1000, 9999, 10000, 11000 and 19999, each with its own kb and kn
// item and one sale of each, opens every customer's Mit salg page (used and new) and «Mine labels» page, and
// checks that each customer sees exactly their own sales and gets their labels page.
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created (SST-1020).

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class MySaleFiveDigitAccountTest extends CharacterizationTestCase
{
    /** Neighbouring account numbers: each one's number ends with a shorter one's. */
    private const ACCOUNTS = ['999', '1000', '9999', '10000', '11000', '19999'];

    /** @var array<string, array{id:int, kontonr:string}> account number => debtor */
    private static array $debtors = [];

    /** @var list<string> sessions the test opened pages with, whose online rows it removes */
    private static array $sessions = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // A fresh installation has no adresser.password: Mit salg adds it the first time it is opened.
        self::rows('ALTER TABLE adresser ADD COLUMN IF NOT EXISTS password varchar(50)');
        foreach (self::ACCOUNTS as $account) {
            // No e-mail: Mit salg then signs the customer in from the link alone (no password is set).
            $debtor = self::$fx->debtor(['kontonr' => $account, 'email' => '', 'firmanavn' => "Kommissionskunde $account"]);
            self::rows("UPDATE adresser SET mysale = '1' WHERE id = $1", [$debtor['id']]);
            self::$debtors[$account] = $debtor;
            foreach (['kb' => 'brugt', 'kn' => 'nyt'] as $prefix => $condition) {
                $item = self::$fx->item([
                    'varenr' => $prefix . 'sil' . $account,
                    'beskrivelse' => "Kommission $condition $account",
                    'salgspris' => 0,
                    'kostpris' => 0.6,
                    'stocked' => false,
                ]);
                $order = self::$fx->order($debtor, [[
                    'item' => $item,
                    'pris' => 100,
                    'kostpris' => 60,
                    'beskrivelse' => self::saleText($prefix, $account),
                ]], ['status' => 3]);
                $line = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [$order['id']]);
                self::rows(
                    'INSERT INTO batch_salg (vare_id, linje_id, ordre_id, salgsdate, fakturadate, antal, pris)
                     VALUES ($1, $2, $3, CURRENT_DATE, CURRENT_DATE, 1, 100)',
                    [$item['id'], $line['id'], $order['id']]
                );
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$sessions !== []) {
            $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
            try {
                CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = ANY($1)', ['{' . implode(',', self::$sessions) . '}']);
                CharacterizationEnv::rows($master, 'DELETE FROM mysale WHERE db = $1', [CharacterizationEnv::testDb()]);
            } finally {
                pg_close($master);
            }
        }
        parent::tearDownAfterClass();
    }

    /** @return array<string, array{string, string}> case => [account number, kb|kn] */
    public static function accountsAndConditions(): array
    {
        $cases = [];
        foreach (self::ACCOUNTS as $account) {
            $cases["$account used"] = [$account, 'kb'];
            $cases["$account new"] = [$account, 'kn'];
        }
        return $cases;
    }

    #[DataProvider('accountsAndConditions')]
    public function test_mit_salg_shows_only_the_customers_own_sales(string $account, string $prefix): void
    {
        $html = $this->openPage($account, 'mysale.php', $prefix === 'kn' ? '&condition=new' : '');

        $this->assertStringContainsString("Velkommen Kommissionskunde $account", $html, 'the customer is signed in');
        $this->assertStringContainsString(self::saleText($prefix, $account), $html, "the customer's own sale is listed");
        foreach (self::ACCOUNTS as $other) {
            if ($other !== $account) {
                $this->assertStringNotContainsString(self::saleText($prefix, $other), $html, "customer $account does not see customer $other's sale");
            }
            $this->assertStringNotContainsString(self::saleText($prefix === 'kb' ? 'kn' : 'kb', $other), $html, 'the other condition is not listed');
        }
    }

    #[DataProvider('accountsAndConditions')]
    public function test_mine_labels_opens_for_the_customer(string $account, string $prefix): void
    {
        $html = $this->openPage($account, 'mylabel.php', '&condition=' . ($prefix === 'kn' ? 'new' : 'used'));

        $this->assertStringNotContainsString('fejl i varenr', $html);
        $this->assertStringContainsString("name='itemNo' value='{$prefix}sil$account'", $html, "the labels page works on the customer's own item");
    }

    public function test_mine_labels_still_stops_when_the_customer_has_no_item(): void
    {
        // Customer 1100 has no item of its own; kbsil11000 (customer 11000) has 1100 at the same place.
        $debtor = self::$fx->debtor(['kontonr' => '1100', 'email' => '']);
        self::rows("UPDATE adresser SET mysale = '1' WHERE id = $1", [$debtor['id']]);
        self::$debtors['1100'] = $debtor;

        $html = $this->openPage('1100', 'mylabel.php', '&condition=used');

        $this->assertStringContainsString('fejl i varenr', $html);
        $this->assertStringNotContainsString('kbsil11000', $html);
    }

    private static function saleText(string $prefix, string $account): string
    {
        return "CHARTEST-SALG-$prefix-$account-";
    }

    /** A Mit salg page opened from the customer's link (?id=hex of id|kontonr@db@host) with a fresh session. */
    private function openPage(string $account, string $page, string $extra): string
    {
        $debtor = self::$debtors[$account];
        $id = bin2hex($debtor['id'] . '|' . $debtor['kontonr'] . '@' . CharacterizationEnv::testDb() . '@localhost');
        $sid = 'chartest1020' . bin2hex(random_bytes(8));
        self::$sessions[] = $sid;
        $res = $page === 'mylabel.php'
            ? $this->runChildJson('run_mylabel_page.php', ["id=$id$extra", $sid])
            : $this->runChildJson('run_mysale_page.php', ["id=$id$extra", $sid]);
        return (string)$res['html'];
    }
}
