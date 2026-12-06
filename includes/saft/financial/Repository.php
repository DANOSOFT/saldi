<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Read one consistent tenant snapshot for SAF-T Financial.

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
        return [
            'fiscal' => $fiscal,
            'addresses' => $query("SELECT * FROM adresser WHERE art IN ('S', 'D', 'K') ORDER BY id"),
            'accounts' => $query("SELECT * FROM kontoplan WHERE regnskabsaar = $year ORDER BY kontonr, id"),
            'groups' => $query("SELECT * FROM grupper WHERE (fiscal_year = $year AND art IN ('SM', 'KM', 'EM', 'YM', 'DG', 'KG', 'VG')) OR art IN ('VK', 'AFD', 'PRJ') OR (art = 'DIV' AND kodenr IN (3, 5)) ORDER BY id"),
            'journals' => $query("SELECT id, bogfort_af FROM kladdeliste ORDER BY id"),
            'employees' => $query('SELECT id, navn FROM ansatte ORDER BY id'),
            'openposts' => $query("SELECT id, konto_id, amount, valuta, valutakurs, transdate, kladde_id, bilag_id, faktnr FROM openpost WHERE transdate <= '$end' ORDER BY id"),
            'entries' => $query("SELECT t.*, o.konto_id AS order_account, o.valuta AS order_currency, o.valutakurs AS order_rate FROM transaktioner t LEFT JOIN ordrer o ON o.id = t.ordre_id WHERE t.transdate >= '$start' AND t.transdate <= '$end' ORDER BY t.id"),
            'products' => $query('SELECT id, varenr, gruppe, beskrivelse, stregkode, enhed, enhed2, forhold FROM varer ORDER BY id'),
            'units' => $query('SELECT betegnelse, beskrivelse FROM enheder ORDER BY id'),
            'purchases' => $query("SELECT id, vare_id, variant_id, lager, antal, kobsdate FROM batch_kob WHERE kobsdate <= '$end' OR kobsdate IS NULL ORDER BY id"),
            'sales' => $query("SELECT id, vare_id, variant_id, lager, antal, salgsdate FROM batch_salg WHERE salgsdate <= '$end' OR salgsdate IS NULL ORDER BY id"),
        ];
    }
}
