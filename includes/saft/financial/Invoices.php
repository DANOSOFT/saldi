<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Include posted sales/purchase invoices and their saved line VAT rates.
// 20261214 CL/ASR Review of #1288 (CodeRabbit): a reverse-charge sales line has no VAT, as invoice posting books it (includes/salesInvoicePosting.php); a purchase line is rounded to whole cents before conversion, as includes/purchaseInvoicePosting.php does; a line's side follows its unrounded amount; countries use the full ISO list.

/** Source invoices retain their own prices, VAT rates and addresses, independent of today's master data. */
final class SaftFinancialInvoices
{
    /**
     * @param array<string,array> $rows Database snapshot.
     * @param array<string,mixed> $data Export receiving source documents and local tax codes.
     * @param Closure(mixed):string $text Connection-encoding conversion.
     * @param array<string,array{key:string,id:string}> $parties Address ID to subledger ID.
     * @param array<string,string> $currencies Currency code lookup.
     * @return void
     */
    public static function append(array $rows, array &$data, Closure $text, array $parties, array $currencies): void
    {
        $data['invoices'] = ['sales' => [], 'purchases' => []];
        if (empty($rows['invoices'])) {
            return;
        }
        $transactions = [];
        foreach ($data['journals'] as $journalKey => $journal) {
            foreach ($journal['transactions'] as $transactionKey => $transaction) {
                foreach ($transaction['lines'] as $line) {
                    if ($line['order'] !== '') {
                        $transactions[$line['order']][$transaction['id']] = ['journal' => $journalKey, 'key' => $transactionKey, 'transaction' => $transaction];
                    }
                }
            }
        }
        $lines = [];
        foreach ($rows['invoiceLines'] ?? [] as $line) {
            $lines[(string) $line['ordre_id']][] = $line;
        }
        $taxCodes = [];
        foreach ($rows['invoices'] ?? [] as $invoice) {
            $id = (string) $invoice['id'];
            $references = $transactions[$id] ?? [];
            // Stock delivery postings also carry ordre_id, with faktura = '--'.
            // Prefer the actual invoice posting when one order has several runs.
            if (count($references) > 1) {
                $number = $text($invoice['fakturanr']);
                $references = array_filter($references, static fn($candidate) => in_array($number, array_column($candidate['transaction']['lines'], 'document'), true));
            }
            if (count($references) !== 1) {
                throw new RuntimeException('Faktura ' . $id . ' har ikke én entydig bogført transaktion i eksportperioden.');
            }
            $reference = reset($references);
            $transaction = $reference['transaction'];
            $sale = in_array($invoice['art'], ['DO', 'DK'], true);
            $party = $parties[(string) $invoice['konto_id']] ?? null;
            if ($party === null || $party['key'] !== ($sale ? 'customers' : 'suppliers')) {
                throw new RuntimeException('Debitor/kreditor mangler på faktura ' . $id . '.');
            }
            $currency = SaftFinancialData::currency($invoice['valuta'] ?? '', $currencies, $data['currency']);
            $rate = $currency === $data['currency'] ? 1.0 : (float) ($invoice['valutakurs'] ?? 0) / 100;
            if ($rate <= 0) {
                throw new RuntimeException('Valutakursen mangler på faktura ' . $id . '.');
            }
            $number = $text($invoice['fakturanr']);
            if ($number === '') {
                throw new RuntimeException('Fakturanummer mangler på ordre ' . $id . '.');
            }
            $net = SaftFinancialData::cents($invoice['sum']);
            $tax = SaftFinancialData::cents($invoice['moms']);
            $country = SaftFinancialData::countryCode($text($invoice['land'] ?? ''));
            if ($country === '') {
                throw new RuntimeException('Land mangler eller er ukendt på faktura ' . $id . '.');
            }
            $document = [
                'id' => $id, 'number' => $number, 'party' => $party['id'], 'sale' => $sale,
                'date' => $invoice['fakturadate'], 'postingDate' => $transaction['entryDate'], 'transaction' => $transaction['id'],
                'source' => $text($invoice['hvem'] ?? ''), 'type' => in_array($invoice['art'], ['DK', 'KK'], true) || $net + $tax < 0 ? 'Credit' : 'Invoice',
                'account' => $data[$party['key']][$party['id']]['account'],
                'currency' => $currency, 'rate' => $rate, 'net' => self::convert($net, $rate), 'gross' => self::convert($net + $tax, $rate),
                'terms' => trim($text($invoice['betalingsbet'] ?? '') . ' ' . $text($invoice['betalingsdage'] ?? '')),
                'address' => ['street' => $text($invoice['addr1'] ?? ''), 'detail' => $text($invoice['addr2'] ?? ''), 'city' => $text($invoice['bynavn'] ?? ''), 'postal' => $text($invoice['postnr'] ?? ''), 'country' => $country],
                'shipping' => [],
                'lines' => [], 'taxTotals' => [],
            ];
            if ($text($invoice['lev_addr1'] ?? '') !== '') {
                $shippingCountry = $text($invoice['lev_land'] ?? '');
                if ($shippingCountry !== '') {
                    $shippingCountry = SaftFinancialData::countryCode($shippingCountry);
                    if ($shippingCountry === '') {
                        throw new RuntimeException('Ukendt leveringsland på faktura ' . $id . '.');
                    }
                }
                $document['shipping'] = ['date' => $text($invoice['levdate'] ?? ''), 'street' => $text($invoice['lev_addr1']), 'detail' => $text($invoice['lev_addr2'] ?? ''), 'city' => $text($invoice['lev_bynavn'] ?? ''), 'postal' => $text($invoice['lev_postnr'] ?? ''), 'country' => $shippingCountry];
            }
            $netSum = $taxSum = 0;
            foreach ($lines[$id] ?? [] as $line) {
                // Lines without an account and amount are printed comments, not accounting lines.
                if (empty($line['bogf_konto']) && (float) ($line['pris'] ?? 0) * (float) ($line['antal'] ?? 0) == 0) {
                    continue;
                }
                $account = (string) $line['bogf_konto'];
                if (!isset($data['accounts'][$account])) {
                    throw new RuntimeException('Fakturalinje ' . $line['id'] . ' henviser til ukendt finanskonto ' . $account . '.');
                }
                $quantity = (float) $line['antal'];
                $price = (float) $line['pris'];
                $discount = (float) ($line['rabat'] ?? 0);
                $unitNet = ($line['rabatart'] ?? '') === 'amount' ? $price - $discount : $price * (1 - $discount / 100);
                $percent = $line['procent'] ?? null;
                if ($percent !== null && $percent !== '') {
                    $unitNet *= (float) $percent / 100;
                }
                // Purchase posting books each line rounded to whole cents in the invoice's currency before it converts.
                $rawNet = round($unitNet * $quantity, $sale ? 3 : 2);
                $lineNet = SaftFinancialData::cents(number_format($rawNet, 3, '.', ''));
                $exempt = trim((string) ($line['momsfri'] ?? '')) !== '';
                // A reverse-charge sales line keeps its saved rate, but invoice posting books no VAT on it.
                $reverseCharge = $sale && !$exempt && trim((string) ($line['omvbet'] ?? '')) !== '';
                if (!$exempt && !$reverseCharge && (!isset($line['momssats']) || !is_numeric($line['momssats']))) {
                    throw new RuntimeException('Den gemte momssats mangler på fakturalinje ' . $line['id'] . '.');
                }
                $percentage = $exempt || $reverseCharge ? 0.0 : (float) $line['momssats'];
                if ($percentage < 0) {
                    throw new RuntimeException('Ugyldig momssats på fakturalinje ' . $line['id'] . '.');
                }
                $rawTax = round($unitNet * $quantity * $percentage / 100, 3);
                $lineTax = SaftFinancialData::cents(number_format($rawTax, 3, '.', ''));
                $taxKey = number_format($percentage, 3, '.', '') . ($exempt ? ':exempt' : ($reverseCharge ? ':reverse' : ''));
                if (!isset($taxCodes[$taxKey])) {
                    $code = 'I' . (count($taxCodes) + 1);
                    $taxCodes[$taxKey] = $code;
                    $data['taxes'][$code] = ['id' => $code, 'standard' => '', 'description' => $exempt ? 'Momsfri ifølge gemt fakturalinje' : ($reverseCharge ? 'Omvendt betalingspligt ifølge gemt fakturalinje' : 'Momssats fra gemt fakturalinje'), 'rate' => number_format($percentage, 3, '.', ''), 'effective' => $invoice['fakturadate'], 'country' => 'DK'];
                }
                $code = $taxCodes[$taxKey];
                $data['taxes'][$code]['effective'] = min($data['taxes'][$code]['effective'], $invoice['fakturadate']);
                $product = $text($line['varenr'] ?? '');
                if ($product !== '') {
                    SaftFinancialInventory::requireKind($data, $product);
                }
                if ($product !== '' && !isset($data['products'][$product])) {
                    throw new RuntimeException('Fakturalinje ' . $line['id'] . ' henviser til manglende vare ' . $product . '.');
                }
                $unit = $text($line['enhed'] ?? '');
                if ($unit !== '' && !isset($data['units'][$unit])) {
                    $data['units'][$unit] = $unit;
                }
                $document['lines'][] = [
                    'id' => (string) $line['id'], 'account' => $account, 'product' => $product,
                    // SAF-T accepts a local code here; free-text/rounding lines have no goods/service classification.
                    'kind' => $product === '' ? 'Other' : $data['products'][$product]['kind'],
                    'description' => $text($line['beskrivelse']), 'quantity' => number_format(abs($quantity), 3, '.', ''), 'unit' => $unit,
                    'price' => (int) round(abs($unitNet) * $rate * 100),
                    'amount' => (int) round(abs($rawNet) * $rate * 100), 'currencyAmount' => abs($lineNet),
                    // From the unrounded amount: a negative line under half a cent still has its own direction.
                    'side' => ($rawNet < 0) === $sale ? 'D' : 'C',
                    'orderNumber' => $text($invoice['ordrenr'] ?? ''), 'orderDate' => $text($invoice['ordredate'] ?? ''),
                    'creditReference' => $text($invoice['credited_invoice'] ?? ''),
                    'tax' => $data['taxes'][$code] + ['amount' => (int) round(abs($rawTax) * $rate * 100), 'currencyAmount' => abs($lineTax)],
                ];
                $document['taxTotals'][$code] = ($document['taxTotals'][$code] ?? 0) + $lineTax;
                $netSum += $lineNet;
                $taxSum += $lineTax;
            }
            if (!$document['lines']) {
                throw new RuntimeException('Faktura ' . $id . ' mangler bogførte fakturalinjer.');
            }
            // Source precision is three decimals; individual rounded lines can differ
            // from rounded document totals by at most half an øre per line plus header rounding.
            $tolerance = (int) ceil((count($document['lines']) + 1) / 2);
            if (abs($netSum - $net) > $tolerance || abs($taxSum - $tax) > $tolerance) {
                throw new RuntimeException('Faktura ' . $id . ': gemte totaler stemmer ikke med fakturalinjerne.');
            }
            $sourceAccounts = [];
            $sourceTaxes = [];
            $postedAccounts = [];
            $postedLines = [];
            foreach ($document['lines'] as $line) {
                $sign = $line['side'] === 'D' ? 1 : -1;
                $sourceAccounts[$line['account']] = ($sourceAccounts[$line['account']] ?? 0) + $sign * $line['amount'];
                $sourceTaxes[$line['account']][$line['tax']['id']] = ($sourceTaxes[$line['account']][$line['tax']['id']] ?? 0) + $sign * $line['tax']['amount'];
            }
            foreach ($transaction['lines'] as $lineIndex => $line) {
                $postedAccounts[$line['account']] = ($postedAccounts[$line['account']] ?? 0) + $line['debit'] - $line['credit'];
                $postedLines[$line['account']][] = $lineIndex;
            }
            foreach ($sourceAccounts as $account => $amount) {
                if (abs($amount - ($postedAccounts[$account] ?? 0)) > $tolerance) {
                    throw new RuntimeException('Faktura ' . $id . ': fakturalinjer stemmer ikke med bogført konto ' . $account . '.');
                }
                // Reuse a saved nominal invoice rate only when it proves the exact
                // posted VAT on one ledger row. Mixed rates/dimensions retain the
                // explicit effective-rate fallback; today's account code is never evidence.
                if (count($sourceTaxes[$account]) === 1 && count($postedLines[$account] ?? []) === 1) {
                    $code = array_key_first($sourceTaxes[$account]);
                    $lineIndex = $postedLines[$account][0];
                    $postedTax = $transaction['lines'][$lineIndex]['tax']['amount'] ?? 0;
                    if ($sourceTaxes[$account][$code] === $postedTax) {
                        $data['journals'][$reference['journal']]['transactions'][$reference['key']]['lines'][$lineIndex]['tax'] = $data['taxes'][$code] + ['amount' => $postedTax];
                    }
                }
            }
            // Allocate only the proven rounding remainder to the largest VAT group.
            $largest = array_search(max(array_map('abs', $document['taxTotals'])), array_map('abs', $document['taxTotals']), true);
            $document['taxTotals'][$largest] += $tax - $taxSum;
            foreach ($document['taxTotals'] as $code => $amount) {
                $document['taxTotals'][$code] = $data['taxes'][$code] + ['amount' => self::convert(abs($amount), $rate), 'currencyAmount' => abs($amount)];
            }
            $data['invoices'][$sale ? 'sales' : 'purchases'][] = $document;
        }
    }

    /** @return int Convert integer currency cents to base-currency cents without accumulating floats. */
    private static function convert(int $amount, float $rate): int
    {
        return (int) round($amount * $rate);
    }
}
