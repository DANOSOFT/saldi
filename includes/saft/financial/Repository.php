<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Read one consistent tenant snapshot for SAF-T Financial.
// 20261212 CDX/AST Fail closed on outstanding carry-forward without refreshing or locking the books.
// 20261212 CDX/AST Optionally stream ledger rows in voucher order and read the carry-forward marker of open items.

/** Queries are kept separate so the export mapping can be exercised without a tenant. */
final class SaftFinancialRepository
{
    /**
     * Rows of one SaftFinancialData transaction key arrive together: every key part sorts before
     * transdate and id, and NULL/0 variants that the key treats alike are coalesced.
     */
    public const ENTRY_ORDER = 'COALESCE(t.kladde_id, 0), t.bilag, COALESCE(t.logdate, t.transdate), t.logtime, COALESCE(t.ordre_id, 0), COALESCE(t.kasse_nr, 0), t.transdate, t.id';

    /**
     * The caller owns a repeatable-read transaction. The query callback throws on any SQL error.
     * No customer/account filter is applied: a financial export must retain every counterposting.
     *
     * @param Closure(string):array<int,array<string,mixed>> $query
     * @param array{year:int,start:string,end:string,standardVersion:string} $selection Validated selection.
     * @param (Closure(string):iterable<array<string,mixed>>)|null $stream Reads ledger rows lazily; entries then
     *   becomes a callable re-reading them in ENTRY_ORDER, once per pass inside the caller's snapshot.
     * @return array<string,array|Closure> Rows read from one tenant only.
     */
    public static function read(Closure $query, array $selection, ?Closure $stream = null): array
    {
        $year = (int) $selection['year'];
        $fiscal = $query("SELECT box1, box2, box3, box4 FROM grupper WHERE art = 'RA' AND kodenr = $year");
        if (count($fiscal) !== 1) {
            throw new RuntimeException('Regnskabsåret findes ikke entydigt.');
        }
        $start = sprintf('%04d-%02d-01', (int) $fiscal[0]['box2'], (int) $fiscal[0]['box1']);
        self::checkOpening($query, $year, $start);
        $end = $selection['end'];
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $end)) {
            throw new InvalidArgumentException('Ugyldig slutdato.');
        }
        $from = $selection['start'];
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $from)) {
            throw new InvalidArgumentException('Ugyldig startdato.');
        }
        $entries = "SELECT t.*, o.konto_id AS order_account, o.valuta AS order_currency, o.valutakurs AS order_rate FROM transaktioner t LEFT JOIN ordrer o ON o.id = t.ordre_id WHERE t.transdate >= '$start' AND t.transdate <= '$end' ORDER BY ";
        $invoices = "o.status >= 4 AND o.art IN ('DO', 'DK', 'KO', 'KK') AND o.fakturadate >= '$from' AND o.fakturadate <= '$end'";
        return [
            'fiscal' => $fiscal,
            'baseCurrency' => $query("SELECT var_value FROM settings WHERE var_name = 'baseCurrency'"),
            'addresses' => $query("SELECT * FROM adresser WHERE art IN ('S', 'D', 'K') ORDER BY id"),
            'accounts' => $query("SELECT * FROM kontoplan WHERE regnskabsaar = $year ORDER BY kontonr, id"),
            'groups' => $query("SELECT * FROM grupper WHERE (fiscal_year = $year AND art IN ('SM', 'KM', 'EM', 'YM', 'DG', 'KG', 'VG')) OR art IN ('VK', 'AFD', 'PRJ') OR (art = 'DIV' AND kodenr IN (3, 5)) ORDER BY id"),
            'journals' => $query("SELECT id, bogfort_af, kladdenote FROM kladdeliste ORDER BY id"),
            'employees' => $query('SELECT id, navn FROM ansatte ORDER BY id'),
            'openposts' => $query("SELECT id, konto_id, amount, valuta, valutakurs, transdate, kladde_id, refnr, faktnr, beskrivelse FROM openpost WHERE transdate <= '$end' ORDER BY id"),
            'entries' => $stream ? static fn() => $stream($entries . self::ENTRY_ORDER) : $query($entries . 't.id'),
            'invoices' => $query("SELECT o.*, original.fakturanr AS credited_invoice FROM ordrer o LEFT JOIN ordrer original ON original.id = o.kred_ord_id WHERE $invoices ORDER BY o.id"),
            'invoiceLines' => $query("SELECT l.* FROM ordrelinjer l JOIN ordrer o ON o.id = l.ordre_id WHERE $invoices ORDER BY l.ordre_id, l.posnr, l.id"),
            'posPayments' => $query("SELECT p.*, o.fakturadate, o.fakturanr, o.konto_id, o.betalingsbet, o.hvem, o.sum AS order_net, o.moms AS order_tax, o.valuta AS order_currency, o.valutakurs AS order_rate FROM pos_betalinger p JOIN ordrer o ON o.id = p.ordre_id WHERE o.status >= 4 AND o.fakturadate >= '$from' AND o.fakturadate <= '$end' ORDER BY p.ordre_id, p.id"),
            'products' => $query('SELECT id, varenr, gruppe, beskrivelse, stregkode, enhed, enhed2, forhold FROM varer ORDER BY id'),
            'units' => $query('SELECT betegnelse, beskrivelse FROM enheder ORDER BY id'),
            'locations' => $query("SELECT vare_id, lager, variant_id, lok1 FROM lagerstatus WHERE TRIM(lok1) <> '' ORDER BY id"),
            'purchases' => $query("SELECT id, vare_id, variant_id, lager, antal, kobsdate FROM batch_kob WHERE kobsdate <= '$end' OR kobsdate IS NULL ORDER BY id"),
            'sales' => $query("SELECT id, vare_id, variant_id, lager, antal, salgsdate FROM batch_salg WHERE salgsdate <= '$end' OR salgsdate IS NULL ORDER BY id"),
        ];
    }

    /** @param Closure(string):array $query Read in the same snapshot as the ledger. */
    private static function checkOpening(Closure $query, int $year, string $start): void
    {
        if ($year <= 1) {
            return;
        }
        require_once __DIR__ . '/../../updateFollowingOpeningBalances.php';
        $settings = array_column($query("SELECT var_name, var_value FROM settings WHERE var_name IN ('openingBalanceSync','openingBalancePending','openingBalanceStop') ORDER BY id DESC"), 'var_value', 'var_name');
        $state = followingOpeningBalanceStateParts($settings['openingBalanceSync'] ?? '');
        $stop = followingOpeningBalanceParseStop($settings['openingBalanceStop'] ?? '');
        $message = "Primosaldi for regnskabsår $year kan være forældede. Åbn saldobalancen, kontrollér primo og prøv igen.";
        foreach ([$settings['openingBalancePending'] ?? 0, $state['pendingYear'], $stop['sourceYear'] ?? 0] as $pending) {
            if ((int) $pending > 0 && (int) $pending < $year) {
                throw new RuntimeException($message);
            }
        }
        if (!$query("SELECT id FROM grupper WHERE art = 'RA' AND kodenr < $year AND COALESCE(TRIM(box10),'') = '' LIMIT 1")) {
            return;
        }
        $lastId = (int) $state['lastId'];
        if ($query("SELECT id FROM transaktioner WHERE id > $lastId AND transdate < '$start' LIMIT 1")) {
            throw new RuntimeException($message);
        }
        foreach (followingOpeningBalanceFingerprint() as $prior => $fingerprint) {
            if ($prior < $year && ($state['fingerprint'][$prior] ?? null) !== $fingerprint) {
                throw new RuntimeException($message);
            }
        }
    }
}
