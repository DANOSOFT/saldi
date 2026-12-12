<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Share synthetic financial records across export tests.
// 20261212 CDX/AST Use synthetic VAT and voucher evidence in SAF-T tests.

final class SaftFinancialFixture
{
    /** @return array<string,mixed> A posted sales invoice matching the journal fixture. */
    public static function invoiceRows(): array
    {
        $rows = self::rows();
        $rows['invoices'] = [array_replace(array_intersect_key($rows['addresses'][1], array_flip(['firmanavn', 'addr1', 'addr2', 'bynavn', 'postnr', 'land', 'cvrnr'])), [
            'id' => 20, 'konto_id' => 2, 'art' => 'DO', 'status' => 4, 'fakturanr' => 'F1',
            'fakturadate' => '2026-02-01', 'sum' => '100', 'moms' => '25', 'valuta' => 'DKK', 'valutakurs' => 100,
            'hvem' => 'tester', 'betalingsbet' => 'Netto', 'betalingsdage' => 30,
        ])];
        $rows['invoiceLines'] = [[
            'id' => 30, 'ordre_id' => 20, 'bogf_konto' => 1000, 'pris' => '100', 'antal' => '1',
            'rabat' => '0', 'rabatart' => '', 'procent' => null, 'momssats' => '25', 'momsfri' => '',
            'varenr' => '', 'beskrivelse' => 'Ydelse fra faktura & <test>', 'enhed' => 'stk',
        ]];
        return $rows;
    }

    /** @return array<string,mixed> Synthetic accounting records; no production tenant is read. */
    public static function rows(): array
    {
        $company = [
            'id' => 1, 'art' => 'S', 'firmanavn' => 'Test & Søn <ApS>', 'cvrnr' => '12345678',
            'addr1' => 'Testvej 1', 'addr2' => '', 'bynavn' => 'København', 'postnr' => '2100',
            'land' => 'Danmark', 'bank_konto' => '1234567890', 'bank_reg' => '1234',
        ];
        $customer = array_replace($company, ['id' => 2, 'art' => 'D', 'kontonr' => '100', 'gruppe' => 1]);
        $supplier = array_replace($company, ['id' => 3, 'art' => 'K', 'kontonr' => '100', 'gruppe' => 1]);
        $accounts = [];
        foreach (['1000', '1100', '2610', '5500'] as $id) {
            $accounts[] = ['kontonr' => $id, 'kontotype' => 'D', 'beskrivelse' => 'Konto ' . $id, 'map_to' => '1010', 'primo' => '0.000', 'moms' => $id === '1000' ? 'S1' : ''];
        }
        $accounts[3]['kontotype'] = 'S';
        $entry = [
            'id' => '10', 'kontonr' => '1000', 'bilag' => '1', 'transdate' => '2026-02-01',
            'logdate' => '2026-02-02', 'logtime' => '12:00:00', 'beskrivelse' => 'Faktura & kredit',
            'kladde_id' => 1, 'ordre_id' => 20, 'order_account' => 2, 'adresser_id' => 0,
            'debet' => '0', 'kredit' => '100.00', 'moms' => '-25', 'valuta' => 'DKK', 'valutakurs' => 100,
            'faktura' => 'F1', 'afd' => 2, 'projekt' => 'Projekt & A', 'ansat' => 0,
        ];
        return [
            'fiscal' => [['box1' => '1', 'box2' => '2026', 'box3' => '12', 'box4' => '2026']],
            'addresses' => [$company, $customer, $supplier], 'accounts' => $accounts,
            'groups' => [
                ['art' => 'SM', 'kodenr' => 1, 'box1' => '2610', 'box2' => '25', 'beskrivelse' => 'Salgsmoms'],
                ['art' => 'DG', 'kodenr' => 1, 'box2' => '5500'], ['art' => 'KG', 'kodenr' => 1, 'box2' => '5500'],
            ],
            'journals' => [['id' => 1, 'bogfort_af' => 'tester']],
            'openposts' => [['id' => 1, 'konto_id' => 2, 'amount' => '125', 'valutakurs' => '100', 'transdate' => '2026-02-01']],
            'entries' => [
                $entry,
                array_replace($entry, ['id' => '11', 'kontonr' => '2610', 'kredit' => '25.00', 'moms' => '0']),
                array_replace($entry, ['id' => '12', 'kontonr' => '5500', 'debet' => '125.00', 'kredit' => '0', 'moms' => '0']),
            ],
        ];
    }

}
