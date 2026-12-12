<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST VAT codes for SAF-T ledger lines from posted VAT, the year's account VAT code and its group rate.

/**
 * Every code traces to stored data: the posted transaktioner.moms, the fiscal year's
 * kontoplan.moms and the grupper SM/KM/EM/YM rate. Keys never depend on read order,
 * so the same posting gets the same code in every batch.
 */
final class SaftFinancialVat
{
    /**
     * Tax for one posted ledger row, or null when the row carries no posted VAT.
     * The account's VAT code is used only when its group rate reproduces the posted VAT
     * to the øre; otherwise the row gets a local code for its effective rate, keyed by
     * that rate.
     *
     * @param array<string,mixed> $row Raw transaktioner row.
     * @param array<string,array> $rows Database snapshot (accounts of the exported fiscal year).
     * @param array<string,mixed> $data Export; receives tax table entries.
     * @param array{account:string,debit:int,credit:int} $line Ledger line in cents.
     * @return array<string,mixed>|null Tax entry plus signed posted 'amount' in cents.
     */
    public static function ledger(array $row, array $rows, array &$data, array $line): ?array
    {
        $vat = SaftFinancialData::cents($row['moms'] ?? 0);
        if ($vat === 0) {
            return null;
        }
        $base = abs($line['debit'] - $line['credit']);
        if ($base === 0) {
            throw new RuntimeException('Postering ' . $row['id'] . ' har moms uden et nettobeløb.');
        }
        if (!isset($data['vatAccounts'])) {
            $data['vatAccounts'] = [];
            foreach ($rows['accounts'] as $account) {
                $data['vatAccounts'][(string) $account['kontonr']] = strtoupper(trim((string) ($account['moms'] ?? '')));
            }
        }
        $code = $data['vatAccounts'][$line['account']] ?? '';
        if ($code !== '' && isset($data['taxes'][$code])) {
            $rate = (float) $data['taxes'][$code]['rate'];
            if ((int) round($base * $rate / 100) === abs($vat)
                || (!empty($row['kladde_id']) && empty($row['ordre_id']) && (int) round(($base + abs($vat)) * $rate / (100 + $rate)) === abs($vat))) {
                $data['taxes'][$code]['effective'] = min($data['taxes'][$code]['effective'], $row['transdate']);
                return $data['taxes'][$code] + ['amount' => $vat];
            }
        }
        return self::effective($data, $row['id'], $row['transdate'], $vat, $base);
    }

    /** Do not apply a current group to historical VAT without a corresponding control posting. */
    public static function checkVoucher(array &$transaction, array &$data): void
    {
        $posted = [];
        foreach ($transaction['lines'] as $line) {
            if ($line['debit'] !== $line['credit']) {
                $posted[$line['account']] = true;
            }
        }
        $acquisition = array_intersect($data['reverseInputs'] ?? [], array_keys($posted));
        $acquisition = array_intersect_key($acquisition, array_intersect($data['taxControls'] ?? [], array_keys($posted)));
        foreach ($transaction['lines'] as &$line) {
            $code = $line['tax']['id'] ?? '';
            $control = $data['taxControls'][$code] ?? null;
            if ($control !== null && (!isset($posted[$control])
                || ($code[0] === 'K' && in_array($control, $acquisition, true))
                || (isset($data['reverseInputs'][$code]) && !isset($acquisition[$code])))) {
                $line['tax'] = self::effective($data, $line['id'], $line['date'], $line['tax']['amount'], abs($line['debit'] - $line['credit']));
            }
        }
    }

    /** @return array<string,mixed> Local arithmetic ratio, not a nominal rate or standard tax treatment. */
    private static function effective(array &$data, string $record, string $date, int $vat, int $base): array
    {
        $rate = number_format(abs($vat) * 100 / $base, 4, '.', '');
        $id = 'P' . $rate;
        if (strlen($id) > 9) {
            throw new RuntimeException('Postering ' . $record . ': momsen er mere end ti gange nettobeløbet og kan ikke angives.');
        }
        if (!isset($data['taxes'][$id])) {
            $data['taxes'][$id] = [
                'id' => $id, 'standard' => '', 'description' => 'Bogført moms; effektiv sats beregnet af bogført moms/nettobeløb. Historisk momskode ikke gemt.',
                'rate' => $rate, 'effective' => $date, 'country' => 'DK',
            ];
        }
        $data['taxes'][$id]['effective'] = min($data['taxes'][$id]['effective'], $date);
        return $data['taxes'][$id] + ['amount' => $vat];
    }

    /**
     * The reverse-charge group (EM/YM) a purchase posting used, proven by its acquisition
     * VAT row on the group's box1 account. Null when the posting has none. When several
     * groups share that account, the fiscal year's supplier group (KG box1) must name one.
     *
     * @param array<int,array<string,mixed>> $groups grupper rows.
     * @param array<int,array{account:string}> $lines Posted ledger lines of one transaction.
     * @param string $supplierGroup The supplier group's VAT code (KG box1), '' if none.
     * @return string|null Group code such as E1 or Y2.
     */
    public static function reverseCharge(array $groups, array $lines, string $invoice, string $supplierGroup = ''): ?string
    {
        $posted = array_flip(array_column($lines, 'account'));
        $found = [];
        foreach ($groups as $group) {
            $account = trim((string) ($group['box1'] ?? ''));
            if (in_array($group['art'], ['EM', 'YM'], true) && $account !== '' && isset($posted[$account])) {
                $found[substr($group['art'], 0, 1) . $group['kodenr']] = true;
            }
        }
        if (count($found) > 1 && isset($found[$supplierGroup])) {
            return $supplierGroup;
        }
        if (count($found) > 1) {
            throw new RuntimeException('Faktura ' . $invoice . ': flere grupper for udenlandsk moms (' . implode(', ', array_keys($found)) . ') bruger samme bogførte momskonto; momskoden kan ikke afgøres.');
        }
        return $found ? (string) array_key_first($found) : null;
    }
}
