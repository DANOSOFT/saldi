<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Export recorded POS tenders and cash change, excluding account-credit tenders.
// 20261212 CDX/AST Mirror the till cash the POS posting writes (no change or øre-rounding lines) and link per-receipt postings.
// 20261212 CDX/AST Include posted two-sided settlements against the mapped 2026 Bankkonto.

/**
 * Payment proposals in betalinger are not evidence of payment; posted POS receipts record actual tenders.
 *
 * Amounts follow salesInvoicePosting.php (art PO): each non-cash tender is debited at its own amount, and the
 * till gets the order total less those tenders (less the Konto part when a customer carries it), converted once
 * at the order rate. Cash handed back and øre rounding never reach the receipt's ledger rows; the cash count
 * settles them later. A till that posts at the day-end count writes its rows with ordre_id 0, so those
 * receipts carry no TransactionID.
 */
final class SaftFinancialPayments
{
    /** A single journal settlement with a mapped bank and an identified subledger counterparty. */
    public static function settlement(array $transaction, array &$data): void
    {
        if ($transaction['batch'] === '' || $data['standardVersion'] !== '20260101' || count($transaction['lines']) !== 2) {
            return;
        }
        [$bank, $party] = $transaction['lines'];
        if ($data['accounts'][$bank['account']]['standard'] !== '6480') {
            [$party, $bank] = [$bank, $party];
        }
        $amount = $bank['debit'] - $bank['credit'];
        if (!$amount || $data['accounts'][$bank['account']]['standard'] !== '6480'
            || $data['accounts'][$party['account']]['standard'] === '6480'
            || $bank['order'] !== '' || $party['order'] !== '' || $bank['date'] !== $party['date']
            || $bank['currency'] !== $data['currency'] || $bank['customer'] !== '' || $bank['supplier'] !== ''
            || ($party['customer'] === '' && $party['supplier'] === '')) {
            return;
        }
        $data['payments'][] = [
            'id' => 'Bank' . $bank['id'], 'date' => $bank['date'], 'document' => $party['document'],
            'customer' => $party['customer'], 'supplier' => $party['supplier'], 'account' => $bank['account'],
            'source' => $transaction['source'], 'transaction' => $transaction['id'],
            'method' => 'Bank', 'description' => $bank['description'],
            'lines' => [self::line($bank['id'], $bank['description'], $amount, $data['currency'])],
        ];
    }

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
        $data['payments'] ??= [];
        $postings = $rows['receiptPostings'] ?? [];
        foreach ($data['journals'] ?? [] as $journal) {
            foreach ($journal['transactions'] as $transaction) {
                foreach ($transaction['lines'] as $line) {
                    if (($line['order'] ?? '') !== '') {
                        $postings[$line['order']][$transaction['id']][$line['document']] = $line['document'];
                    }
                }
            }
        }
        $receipts = [];
        foreach ($rows['posPayments'] ?? [] as $row) {
            $id = (string) $row['ordre_id'];
            if (!isset($receipts[$id])) {
                $orderCurrency = SaftFinancialData::currency($row['order_currency'] ?? '', $currencies, $data['currency']);
                $orderRate = $orderCurrency === $data['currency'] ? 1.0 : (float) ($row['order_rate'] ?? 0) / 100;
                if ($orderRate <= 0) {
                    throw new RuntimeException('Valutakursen mangler på POS-kvittering ' . $id . '.');
                }
                $party = $parties[(string) $row['konto_id']] ?? null;
                if (!empty($row['konto_id']) && $party === null) {
                    throw new RuntimeException('Debitor/kreditor mangler på POS-kvittering ' . $id . '.');
                }
                $document = $text($row['fakturanr']);
                $matches = $postings[$id] ?? [];
                if (count($matches) > 1) {
                    $matches = array_filter($matches, static fn(array $documents) => in_array($document, $documents, true));
                }
                $receipts[$id] = [
                    'id' => 'POS' . $id, 'date' => $row['fakturadate'], 'document' => $document,
                    'customer' => ($party['key'] ?? '') === 'customers' ? $party['id'] : '',
                    'supplier' => ($party['key'] ?? '') === 'suppliers' ? $party['id'] : '',
                    'source' => $text($row['hvem'] ?? ''), 'lines' => [],
                    'transaction' => count($matches) === 1 ? (string) array_key_first($matches) : '',
                    // The posting zeroes konto_id for cash terms, so the till then also takes the Konto part.
                    'debtor' => !empty($row['konto_id']) && ($row['betalingsbet'] ?? '') !== 'Kontant',
                    'rate' => $orderRate, 'residual' => (float) $row['order_net'] + (float) $row['order_tax'],
                    'account' => 0.0, 'otherTender' => false, 'cash' => 'Cash',
                ];
            }
            $receipt = &$receipts[$id];
            $method = $text($row['betalingstype']);
            // SALDI uses ! for cancelled/non-payment lines. Konto creates a receivable.
            if ($method === '!' || $method === '') {
                unset($receipt);
                continue;
            }
            if (mb_strtolower($method) === 'konto') {
                $receipt['account'] += (float) $row['amount'];
            } elseif (in_array(mb_strtolower($method), ['kontant', 'cash', 'cash on amount', 'kontant på beløb'], true)) {
                $receipt['otherTender'] = $receipt['otherTender'] || round((float) $row['amount'], 2) != 0;
                $receipt['cash'] = $receipt['cash'] === 'Cash' ? (string) $row['id'] : $receipt['cash'];
            } else {
                $currency = SaftFinancialData::currency($row['valuta'] ?? '', $currencies, $data['currency']);
                // The posting debits a card at its stored amount without conversion; that is only a ledger amount in the base currency.
                if ($currency !== $data['currency'] || $receipt['rate'] !== 1.0) {
                    throw new RuntimeException('POS-kvittering ' . $id . ' har ' . $method . ' i fremmed valuta; beløbet kan ikke eksporteres entydigt.');
                }
                $amount = SaftFinancialData::cents($row['amount']);
                $receipt['residual'] -= (float) $row['amount'];
                $receipt['otherTender'] = $receipt['otherTender'] || $amount !== 0;
                if ($amount !== 0) {
                    $receipt['lines'][] = self::line((string) $row['id'], $method, $amount, $data['currency']);
                }
            }
            unset($receipt);
        }
        foreach ($receipts as $receipt) {
            $cash = $receipt['residual'];
            if ($receipt['debtor'] && round($receipt['account'], 2) != 0) {
                // Konto only: the debtor takes the whole rest. Konto beside another tender: the till takes what is left.
                $cash = $receipt['otherTender'] ? $cash - round($receipt['account'], 2) : 0.0;
            }
            $amount = (int) round(round(round($cash, 3) * $receipt['rate'], 3) * 100);
            if ($amount !== 0) {
                $receipt['lines'][] = self::line($receipt['cash'], 'Kontant', $amount, $data['currency']);
            }
            if ($receipt['lines']) {
                unset($receipt['debtor'], $receipt['rate'], $receipt['residual'], $receipt['account'], $receipt['otherTender'], $receipt['cash']);
                $data['payments'][] = $receipt;
            }
        }
    }

    /** @return array{id:string,description:string,amount:int,currency:string,rate:float,currencyAmount:int,side:string} */
    private static function line(string $id, string $description, int $cents, string $currency): array
    {
        return ['id' => $id, 'description' => $description, 'amount' => abs($cents), 'currency' => $currency, 'rate' => 1.0, 'currencyAmount' => abs($cents), 'side' => $cents < 0 ? 'C' : 'D'];
    }
}
