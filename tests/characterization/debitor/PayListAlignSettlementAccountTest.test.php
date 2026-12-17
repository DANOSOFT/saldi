<?php
// tests/characterization/debitor/PayListAlignSettlementAccountTest.test.php
//
// SST-1020: «Udlign modtagere» on a debtor payment list aligns each payment on the debtor in its own reference.
//
// A kommission settlement payment carries «Afr: <account> - <name>» as its own reference (debitor/betalinger.php).
// «Udlign modtagere» (alignAccounts() in includes/payListFunc.php) read the account as the 4 characters after
// «Afr: », so a payment to customer 10000 was aligned on customer 1000 and one to customer 11000 on customer 1100.
// It now reads all digits after «Afr:».
//
// The test makes a payment list with payments to neighbouring customers 999, 1000, 9999, 10000 and 11000 (and
// customers 1100 and 1000 exist, so a 4-character reading finds a real, wrong customer), aligns it and checks
// which debtor each new open post belongs to.
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created (SST-1020).

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class PayListAlignSettlementAccountTest extends CharacterizationTestCase
{
    private const ACCOUNTS = ['999', '1000', '1100', '9999', '10000', '11000'];

    /** @var array<string, array{id:int, kontonr:string}> account number => debtor */
    private static array $debtors = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (self::ACCOUNTS as $account) {
            self::$debtors[$account] = self::$fx->debtor(['kontonr' => $account, 'firmanavn' => "Kommissionskunde $account"]);
        }
    }

    /** @return array<string, array{list<string>}> case => [the customers that get a payment on the list] */
    public static function paymentLists(): array
    {
        return [
            // A 4-character reading aligns 10000 on the existing customer 1000 and 11000 on 1100.
            '4 and 5 digits' => [['1000', '10000', '11000']],
            // A 4-character reading of «Afr: 999 - ...» is «999 », no customer, so nothing was aligned.
            'neighbours from 3 to 5 digits' => [['999', '1000', '9999', '10000', '11000']],
        ];
    }

    /** @param list<string> $paid */
    #[DataProvider('paymentLists')]
    public function test_udlign_modtagere_aligns_each_payment_on_the_debtor_in_its_reference(array $paid): void
    {
        $debtors = self::$debtors;
        $group = self::one('SELECT gruppe FROM adresser WHERE id = $1', [$debtors['1000']['id']]);
        $collective = self::one(
            "SELECT box2 FROM grupper WHERE art = 'DG' AND kodenr = $1 AND fiscal_year = $2",
            [$group['gruppe'], self::$regnaar]
        );
        $this->assertNotEmpty($collective['box2'] ?? '', "the debtors' group has a collective account in the active year");
        $offset = self::one(
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = $1 AND kontotype = 'D' AND (moms IS NULL OR moms = '')
             ORDER BY kontonr LIMIT 1",
            [self::$regnaar]
        );

        self::rows("DELETE FROM openpost WHERE beskrivelse LIKE 'Overførsel konto %'"); // the previous case's
        $list = self::one(
            "INSERT INTO betalingsliste (listedate, listenote, oprettet_af, hvem, tidspkt, bogfort)
             VALUES (CURRENT_DATE, 'chartest', 'chartest', 'chartest', '0', '-') RETURNING id"
        );
        $date = date('d-m-Y');
        foreach ($paid as $account) {
            self::rows(
                "INSERT INTO betalinger (bet_type, fra_kto, egen_ref, til_kto, modt_navn, belob, betalingsdato, valuta, kort_ref, liste_id)
                 VALUES ('ERH356', '12345678901234', $1, '98765432109876', $2, '500,00', $3, 'DKK', 'Afregning', $4)",
                ["Afr: $account - Kommissionskunde $account", "Kommissionskunde $account", $date, $list['id']]
            );
        }

        $run = self::runChild('run_betalinger_page.php', [
            CharacterizationEnv::sessionId(),
            json_encode([
                'get' => ['liste_id' => (string)$list['id']],
                'post' => ['align' => 'Udlign', 'offsetAccount' => (string)$offset['kontonr']],
            ]),
        ]);

        $this->assertSame(1, preg_match('/^CHARTEST_DIAGNOSTICS (.*)$/m', $run['stdout'], $m), 'the runner reports its diagnostics');
        $diagnostics = (array)json_decode($m[1], true);
        $new = array_values(array_filter(
            $diagnostics,
            static fn (string $d): bool => stripos($d, 'pg_query') !== false || str_contains($d, 'commissionAccountNo.php')
                || str_contains($d, 'custAccountNo')
        ));
        $this->assertSame([], $new, "query errors or diagnostics from the changed code.\nAll diagnostics:\n" . implode("\n", $diagnostics));

        $posts = self::rows(
            "SELECT konto_id, konto_nr, beskrivelse FROM openpost WHERE beskrivelse LIKE 'Overførsel konto %' ORDER BY id"
        );
        $this->assertCount(count($paid), $posts, "every payment is aligned.\n" . $run['stdout']);
        foreach ($posts as $i => $post) {
            $account = $paid[$i];
            $this->assertSame($account, (string)$post['konto_nr'], "payment «Afr: {$account}»");
            $this->assertSame($debtors[$account]['id'], (int)$post['konto_id'], "payment «Afr: {$account}» is on debtor $account");
            $this->assertSame("Overførsel konto $account", $post['beskrivelse']);
        }
        $listRow = self::one('SELECT bogfort FROM betalingsliste WHERE id = $1', [$list['id']]);
        $this->assertSame('V', $listRow['bogfort'], 'the list is marked aligned');
    }
}
