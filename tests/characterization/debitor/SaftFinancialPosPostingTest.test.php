<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST SAF-T POS payments equal the till and card amounts the real POS posting writes, per receipt.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';
require_once __DIR__ . '/../../../includes/saft/financial/Data.php';
require_once __DIR__ . '/../../../includes/saft/financial/Payments.php';

final class SaftFinancialPosPostingTest extends TestCase
{
    private const CASH_ACCOUNT = 58200;
    private const CARD_ACCOUNT = 58050;

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $itemId;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        $t = self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $year = (int)CharacterizationEnv::one($t, "SELECT max(kodenr) AS ra FROM grupper WHERE art = 'RA'")['ra'];
        foreach ([self::CASH_ACCOUNT => 'Kasse', self::CARD_ACCOUNT => 'Dankort'] as $account => $name) {
            if (!CharacterizationEnv::one($t, 'SELECT id FROM kontoplan WHERE kontonr = $1 AND regnskabsaar = $2', [$account, $year])) {
                pg_query_params($t, "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, moms, saldo) VALUES ($1, $2, 'S', $3, '', 0)", [$account, $name, $year]);
            }
        }
        pg_query_params($t, "DELETE FROM grupper WHERE art = 'POS' AND kodenr IN ('1', '2') AND fiscal_year = $1", [$year]);
        pg_query_params($t, "INSERT INTO grupper (beskrivelse, art, kodenr, fiscal_year, box1, box2, box4, box5, box6, box7, box9)
            VALUES ('POS', 'POS', '1', $1, '1', $2, '1', 'Dankort', $3, '1', 'on')", [$year, (string)self::CASH_ACCOUNT, (string)self::CARD_ACCOUNT]);
        pg_query_params($t, "INSERT INTO grupper (beskrivelse, art, kodenr, fiscal_year, box6) VALUES ('POS', 'POS', '2', $1, '')", [$year]);
        $vg = CharacterizationEnv::one($t, "SELECT kodenr FROM grupper WHERE art = 'VG' AND fiscal_year = $1 AND box4 != '' ORDER BY kodenr LIMIT 1", [$year]);
        self::$itemId = CharacterizationEnv::nextId($t, 'varer');
        pg_query_params($t, "INSERT INTO varer (id, varenr, beskrivelse, enhed, salgspris, kostpris, gruppe) VALUES ($1, 'p', 'POS-vare', 'stk', 0, 0, $2)", [self::$itemId, $vg['kodenr']]);
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    /** @return iterable<string,array{0:string,1:list<array{0:string,1:float}>,2:int}> price ex VAT, tenders, expected payment lines */
    public static function receipts(): iterable
    {
        yield 'cash above the total' => ['100', [['Kontant', 150.0]], 1];
        yield 'øre rounding' => ['80.208', [['Kontant', 100.50]], 1];
        yield 'card and cash split' => ['100', [['Dankort', 50.0], ['Kontant', 100.0]], 2];
        yield 'cash withdrawal on a card' => ['0', [['Dankort', 400.0]], 2];
    }

    /** @param list<array{0:string,1:float}> $tenders */
    #[\PHPUnit\Framework\Attributes\DataProvider('receipts')]
    public function testPaymentEqualsTheTillAndCardRowsThePostingWrote(string $price, array $tenders, int $lines): void
    {
        $id = self::sale($price, $tenders);
        $res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_pos_card_posting.php', [CharacterizationEnv::testDb(), (string)$id]);
        $output = array_filter(explode("\n", trim($res['stdout'])));
        $out = json_decode((string)end($output), true);
        self::assertSame('OK', $out['bogfor'] ?? null, "runner: {$res['stdout']} {$res['stderr']}");
        $t = self::$tenant;
        $posted = 0;
        $journal = [];
        foreach (CharacterizationEnv::rows($t, 'SELECT kontonr, debet, kredit, faktura FROM transaktioner WHERE ordre_id = $1', [$id]) as $row) {
            if (in_array((int)$row['kontonr'], [self::CASH_ACCOUNT, self::CARD_ACCOUNT], true)) {
                $posted += (int)round(((float)$row['debet'] - (float)$row['kredit']) * 100);
            }
            $journal[] = ['order' => (string)$id, 'document' => (string)$row['faktura']];
        }
        // The Repository's posPayments query, for this receipt.
        $tenderRows = CharacterizationEnv::rows($t, "SELECT p.*, o.fakturadate, o.fakturanr, o.konto_id, o.hvem, o.betalingsbet, o.sum AS order_net, o.moms AS order_tax,
            o.valuta AS order_currency, o.valutakurs AS order_rate FROM pos_betalinger p JOIN ordrer o ON o.id = p.ordre_id WHERE o.status >= 4 AND o.id = $1 ORDER BY p.ordre_id, p.id", [$id]);
        $data = ['currency' => 'DKK', 'journals' => ['GL' => ['transactions' => [['id' => 'T' . $id, 'lines' => $journal]]]]];
        SaftFinancialPayments::append(['posPayments' => $tenderRows], $data, static fn($value): string => (string)$value, [], []);
        self::assertCount(1, $data['payments']);
        $payment = $data['payments'][0];
        $exported = 0;
        foreach ($payment['lines'] as $line) {
            $exported += $line['side'] === 'D' ? $line['amount'] : -$line['amount'];
        }
        self::assertSame($posted, $exported, 'payment lines equal the till and card rows');
        self::assertCount($lines, $payment['lines']);
        self::assertSame('T' . $id, $payment['transaction'], 'the posted rows carry the receipt number');
    }

    /** @param list<array{0:string,1:float}> $tenders A settled sale as settlePOS.php leaves it before posting. */
    private static function sale(string $price, array $tenders): int
    {
        $t = self::$tenant;
        $id = CharacterizationEnv::nextId($t, 'ordrer');
        $nr = (int)CharacterizationEnv::one($t, "SELECT coalesce(max(ordrenr), 0) + 1 AS nr FROM ordrer WHERE art = 'PO'")['nr'];
        $today = date('Y-m-d');
        $vat = round((float)$price * 0.25, 3);
        pg_query_params($t, "INSERT INTO ordrer (id, art, status, ordrenr, ordredate, levdate, fakturadate, sum, moms, betalt, felt_1, felt_2, felt_3, felt_4,
            felt_5, ref, tidspkt, valuta, momssats, konto_id, kontonr, firmanavn, betalingsbet)
            VALUES ($1, 'PO', 2, $2, $3, $3, $3, $4, $5, $6, $7, $8, '', '0', '1', '', '12:00', 'DKK', 25, 0, '', '', 'Kontant')",
            [$id, $nr, $today, $price, $vat, $tenders[0][1], $tenders[0][0], (string)$tenders[0][1]]);
        pg_query_params($t, "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, antal, pris, rabat, posnr, momsfri, momssats, kostpris, leveres)
            VALUES ($1, $2, 'p', 'POS-vare', 1, $3, 0, 1, '', 25, 0, 1)", [$id, self::$itemId, $price]);
        foreach ($tenders as [$type, $paid]) {
            pg_query_params($t, "INSERT INTO pos_betalinger (ordre_id, betalingstype, amount, valuta, valutakurs) VALUES ($1, $2, $3, 'DKK', 100)", [$id, $type, $paid]);
        }
        return $id;
    }
}
