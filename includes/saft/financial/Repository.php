<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Read one consistent tenant snapshot for SAF-T Financial.
// 20261214 CL/ASR Review of #1288: the order's type, the openpost text and the carry-forward's state are read in the snapshot.

/** Queries are kept separate so the export mapping can be exercised without a tenant. */
final class SaftFinancialRepository
{
    /**
     * The caller owns a repeatable-read transaction. The query callback throws on any SQL error.
     * No customer/account filter is applied: a financial export must retain every counterposting.
     *
     * @param Closure(string):array<int,array<string,mixed>> $query
     * @param array{year:int,start:string,end:string,standardVersion:string} $selection Validated selection.
     * @return array<string,array> Rows read from one tenant only.
     */
    public static function read(Closure $query, array $selection): array
    {
        $year = (int) $selection['year'];
        $fiscal = $query("SELECT box1, box2, box3, box4 FROM grupper WHERE art = 'RA' AND kodenr = $year");
        if (count($fiscal) !== 1) {
            throw new RuntimeException('Regnskabsåret findes ikke entydigt.');
        }
        $start = sprintf('%04d-%02d-01', (int) $fiscal[0]['box2'], (int) $fiscal[0]['box1']);
        $end = $selection['end'];
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $end)) {
            throw new InvalidArgumentException('Ugyldig slutdato.');
        }
        $from = $selection['start'];
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $from)) {
            throw new InvalidArgumentException('Ugyldig startdato.');
        }
        $invoices = "o.status >= 4 AND o.art IN ('DO', 'DK', 'KO', 'KK') AND o.fakturadate >= '$from' AND o.fakturadate <= '$end'";
        return [
            'openingCarry' => self::openingCarry($query),
            'fiscal' => $fiscal,
            'baseCurrency' => $query("SELECT var_value FROM settings WHERE var_name = 'baseCurrency'"),
            'addresses' => $query("SELECT * FROM adresser WHERE art IN ('S', 'D', 'K') ORDER BY id"),
            'accounts' => $query("SELECT * FROM kontoplan WHERE regnskabsaar = $year ORDER BY kontonr, id"),
            'groups' => $query("SELECT * FROM grupper WHERE (fiscal_year = $year AND art IN ('SM', 'KM', 'EM', 'YM', 'DG', 'KG', 'VG')) OR art IN ('VK', 'AFD', 'PRJ') OR (art = 'DIV' AND kodenr IN (3, 5)) ORDER BY id"),
            'journals' => $query("SELECT id, bogfort_af FROM kladdeliste ORDER BY id"),
            'employees' => $query('SELECT id, navn FROM ansatte ORDER BY id'),
            'openposts' => $query("SELECT id, konto_id, amount, valuta, valutakurs, transdate, kladde_id, bilag_id, faktnr, beskrivelse FROM openpost WHERE transdate <= '$end' ORDER BY id"),
            'entries' => $query("SELECT t.*, o.konto_id AS order_account, o.valuta AS order_currency, o.valutakurs AS order_rate, o.art AS order_art FROM transaktioner t LEFT JOIN ordrer o ON o.id = t.ordre_id WHERE t.transdate >= '$start' AND t.transdate <= '$end' ORDER BY t.id"),
            'invoices' => $query("SELECT o.*, original.fakturanr AS credited_invoice FROM ordrer o LEFT JOIN ordrer original ON original.id = o.kred_ord_id WHERE $invoices ORDER BY o.id"),
            'invoiceLines' => $query("SELECT l.* FROM ordrelinjer l JOIN ordrer o ON o.id = l.ordre_id WHERE $invoices ORDER BY l.ordre_id, l.posnr, l.id"),
            'posPayments' => $query("SELECT p.*, o.fakturadate, o.fakturanr, o.konto_id, o.hvem, o.sum AS order_net, o.moms AS order_tax, o.valuta AS order_currency, o.valutakurs AS order_rate FROM pos_betalinger p JOIN ordrer o ON o.id = p.ordre_id WHERE o.status >= 4 AND o.fakturadate >= '$from' AND o.fakturadate <= '$end' ORDER BY p.ordre_id, p.id"),
            'products' => $query('SELECT id, varenr, gruppe, beskrivelse, stregkode, enhed, enhed2, forhold FROM varer ORDER BY id'),
            'units' => $query('SELECT betegnelse, beskrivelse FROM enheder ORDER BY id'),
            'purchases' => $query("SELECT id, vare_id, variant_id, lager, antal, kobsdate FROM batch_kob WHERE kobsdate <= '$end' OR kobsdate IS NULL ORDER BY id"),
            'sales' => $query("SELECT id, vare_id, variant_id, lager, antal, salgsdate FROM batch_salg WHERE salgsdate <= '$end' OR salgsdate IS NULL ORDER BY id"),
        ];
    }

    /**
     * The carry-forward's own bookkeeping, read as includes/updateFollowingOpeningBalances.php reads it
     * (followingOpeningBalanceStateParts()): the waiting year ('openingBalancePending', first row, or the
     * pendingYear an earlier build kept in 'openingBalanceSync') and the earliest date of the postings after
     * the watermark ('openingBalanceSync' lastId), which no check has carried forward yet.
     *
     * @param Closure(string):array<int,array<string,mixed>> $query
     * @return array{pending:int,earliest:string} The lowest waiting year (0 when none) and a date or ''.
     */
    private static function openingCarry(Closure $query): array
    {
        $seen = [];
        $years = [];
        $lastId = null;
        foreach ($query("SELECT var_name, var_value FROM settings WHERE var_name IN ('openingBalancePending', 'openingBalanceSync') ORDER BY id") as $row) {
            if (isset($seen[$row['var_name']])) {
                continue;
            }
            $seen[$row['var_name']] = true;
            if ($row['var_name'] === 'openingBalancePending') {
                $years[] = (int) $row['var_value'];
                continue;
            }
            $state = json_decode((string) $row['var_value'], true);
            $parts = explode('|', (string) $row['var_value']);
            $lastId = is_array($state) ? (int) ($state['lastId'] ?? 0) : (int) $parts[0];
            $years[] = is_array($state) ? (int) ($state['pendingYear'] ?? 0) : (int) ($parts[1] ?? 0);
        }
        $years = array_filter($years, static fn($year) => $year > 0);
        $earliest = '';
        if ($lastId !== null) {
            $rows = $query('SELECT min(transdate) AS earliest FROM transaktioner WHERE id > ' . $lastId);
            $earliest = (string) ($rows[0]['earliest'] ?? '');
        }
        return ['pending' => $years ? min($years) : 0, 'earliest' => $earliest];
    }
}
