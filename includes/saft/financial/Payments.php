<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Export recorded POS tenders and cash change, excluding account-credit tenders.

/** Payment proposals in betalinger are not evidence of payment; posted POS receipts record actual tenders. */
final class SaftFinancialPayments
{
    /**
     * @param array<string,array> $rows Database snapshot.
     * @param array<string,mixed> $data Export receiving payment source documents.
     * @param Closure(mixed):string $text Connection-encoding conversion.
     * @param array<string,array{key:string,id:string}> $parties Address ID to subledger ID.
     * @param array<string,string> $currencies Currency code lookup.
     * @return void
     */
    public static function append(array $rows, array &$data, Closure $text, array $parties, array $currencies): void
    {
        $data['payments'] = [];
        $receipts = [];
        foreach ($rows['posPayments'] ?? [] as $row) {
            $id = (string) $row['ordre_id'];
            $method = $text($row['betalingstype']);
            // SALDI uses ! for cancelled/non-payment lines. Konto creates a receivable.
            if ($method === '!' || $method === '') {
                continue;
            }
            $currency = SaftFinancialData::currency($row['valuta'] ?? '', $currencies, $data['currency']);
            $rate = $currency === $data['currency'] ? 1.0 : (float) ($row['valutakurs'] ?? 0) / 100;
            if ($rate <= 0) {
                throw new RuntimeException('Valutakursen mangler på POS-betaling ' . $row['id'] . '.');
            }
            $currencyAmount = SaftFinancialData::cents($row['amount']);
            $amount = (int) round((float) $row['amount'] * $rate * 100);
            if (!isset($receipts[$id])) {
                $orderCurrency = SaftFinancialData::currency($row['order_currency'] ?? '', $currencies, $data['currency']);
                $orderRate = $orderCurrency === $data['currency'] ? 1.0 : (float) ($row['order_rate'] ?? 0) / 100;
                if ($orderRate <= 0) {
                    throw new RuntimeException('Valutakursen mangler på POS-kvittering ' . $id . '.');
                }
                $party = $parties[(string) $row['konto_id']] ?? null;
                if (!empty($row['konto_id']) && ($party === null || $party['key'] !== 'customers')) {
                    throw new RuntimeException('Debitor mangler på POS-kvittering ' . $id . '.');
                }
                $receipts[$id] = [
                    'id' => 'POS' . $id, 'date' => $row['fakturadate'], 'document' => $text($row['fakturanr']),
                    'customer' => $party !== null && $party['key'] === 'customers' ? $party['id'] : '',
                    'source' => $text($row['hvem'] ?? ''), 'lines' => [], 'tendered' => 0,
                    'gross' => (int) round(((float) $row['order_net'] + (float) $row['order_tax']) * $orderRate * 100),
                ];
            }
            $receipts[$id]['tendered'] += $amount;
            if (mb_strtolower($method) === 'konto' || $amount === 0) {
                continue;
            }
            $receipts[$id]['lines'][] = [
                'id' => (string) $row['id'], 'description' => $method, 'amount' => abs($amount),
                'currency' => $currency, 'rate' => $rate, 'currencyAmount' => abs($currencyAmount),
                'side' => $amount < 0 ? 'C' : 'D',
            ];
        }
        foreach ($receipts as $receipt) {
            // bogfor_nu() returns surplus tenders through the cash account, including
            // cash withdrawals. Keep both incoming tenders and outgoing cash visible.
            $change = $receipt['tendered'] - $receipt['gross'];
            if ($change > 0) {
                $receipt['lines'][] = ['id' => 'Change', 'description' => 'Kontant returbeløb', 'amount' => $change, 'currency' => $data['currency'], 'rate' => 1.0, 'currencyAmount' => $change, 'side' => 'C'];
            }
            if ($receipt['lines']) {
                $data['payments'][] = $receipt;
            }
        }
    }
}
