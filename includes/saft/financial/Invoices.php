<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Include posted sales/purchase invoices and their saved line VAT rates.
// 20261212 CDX/AST Resolve ISO countries for both billing and delivery.
// 20261212 CDX/AST Stable VAT codes from the account's VAT group, purchase and reverse-charge VAT.

require_once __DIR__ . '/Vat.php';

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
        $accountCodes = [];
        foreach ($rows['accounts'] ?? [] as $account) {
            $accountCodes[(string) $account['kontonr']] = strtoupper(trim((string) ($account['moms'] ?? '')));
        }
        $supplierCodes = $vatAccounts = $inputAccounts = [];
        foreach ($rows['groups'] ?? [] as $group) {
            if (in_array($group['art'], ['SM', 'KM', 'EM', 'YM'], true)) {
                $vatAccounts[substr($group['art'], 0, 1) . $group['kodenr']] = trim((string) ($group['box1'] ?? ''));
            }
            if (in_array($group['art'], ['EM', 'YM'], true)) {
                $inputAccounts[$group['art'][0] . $group['kodenr']] = trim((string) ($group['box3'] ?? ''));
            }
            if ($group['art'] === 'KG') {
                $supplierCodes[(string) $group['kodenr']] = strtoupper(trim((string) ($group['box1'] ?? '')));
            }
        }
        $addressGroups = array_column($rows['addresses'] ?? [], 'gruppe', 'id');
        $posOrders = array_fill_keys(array_column($rows['posPayments'] ?? [], 'ordre_id'), true);
        $productCodes = array_column($rows['products'] ?? [], 'varenr', 'id');
        foreach ($rows['invoices'] ?? [] as $invoice) {
            $id = (string) $invoice['id'];
            foreach (['ordredate', 'levdate'] as $date) {
                if (($invoice[$date] ?? '') === '0000-00-00') {
                    $invoice[$date] = '';
                }
            }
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
            if ($invoice['art'] === 'KO' && empty($lines[$id]) && isset($posOrders[$id])
                && str_starts_with($transaction['description'], 'Indbetaling konto: ')) {
                continue;
            }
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
            $country = $text($invoice['land'] ?? '');
            $country = SaftFinancialMapping::country($country);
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
                if ($text($invoice['lev_bynavn'] ?? '') === '' || $text($invoice['lev_postnr'] ?? '') === '') {
                    throw new RuntimeException("Faktura $id: by eller postnummer mangler på leveringsadressen.");
                }
                $shippingCountry = $text($invoice['lev_land'] ?? '') ?: $country;
                if ($shippingCountry !== '') {
                    $shippingCountry = SaftFinancialMapping::country($shippingCountry);
                    if ($shippingCountry === '') {
                        throw new RuntimeException('Ukendt leveringsland på faktura ' . $id . '.');
                    }
                }
                $document['shipping'] = ['date' => $text($invoice['levdate'] ?? ''), 'street' => $text($invoice['lev_addr1']), 'detail' => $text($invoice['lev_addr2'] ?? ''), 'city' => $text($invoice['lev_bynavn'] ?? ''), 'postal' => $text($invoice['lev_postnr'] ?? ''), 'country' => $shippingCountry];
            }
            // Reverse-charge purchases save 0 % on their lines; the posting computes the VAT
            // from the EM/YM group and leaves its acquisition VAT row as the evidence.
            $supplier = $supplierCodes[(string) ($addressGroups[$invoice['konto_id']] ?? '')] ?? '';
            $supplier = substr($supplier, 0, 1) . (int) substr($supplier, 1, 1);
            $reverse = $sale ? null : SaftFinancialVat::reverseCharge($rows['groups'] ?? [], $transaction['lines'], $id, $supplier);
            if ($reverse !== null && ($reverse !== $supplier || $tax !== 0)) {
                throw new RuntimeException("Faktura $id: bogført erhvervelsesmoms $reverse strider mod leverandørgruppe eller fakturamoms.");
            }
            if (!$sale && in_array($supplier[0], ['E', 'Y'], true) && $reverse !== $supplier && $net !== 0
                && (float) ($data['taxes'][$supplier]['rate'] ?? -1) !== 0.0) {
                throw new RuntimeException("Faktura $id: bogført udenlandsk moms svarer ikke til $supplier.");
            }
            $input = null;
            $postedAccounts = [];
            $postedLines = [];
            foreach ($transaction['lines'] as $lineIndex => $line) {
                $postedAccounts[$line['account']] = ($postedAccounts[$line['account']] ?? 0) + $line['debit'] - $line['credit'];
                $postedLines[$line['account']][] = $lineIndex;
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
                if (!$sale) {
                    $unitNet = $price * (1 - $discount / 100);
                }
                $rawNet = round($unitNet * $quantity, $sale ? 3 : 2);
                $lineNet = SaftFinancialData::cents(number_format($rawNet, 3, '.', ''));
                $exempt = trim((string) ($line['momsfri'] ?? '')) !== '';
                if (!$exempt && (!isset($line['momssats']) || !is_numeric($line['momssats']))) {
                    throw new RuntimeException('Den gemte momssats mangler på fakturalinje ' . $line['id'] . '.');
                }
                $percentage = $exempt ? 0.0 : (float) $line['momssats'];
                if ($percentage < 0 || $percentage > 100) {
                    throw new RuntimeException('Ugyldig momssats på fakturalinje ' . $line['id'] . '.');
                }
                if (!empty($line['omvbet'])) {
                    throw new RuntimeException("Faktura $id: indenlandsk omvendt betalingspligt på linje " . $line['id'] . ' kræver manuel afklaring.');
                }
                $reverseLine = $reverse !== null;
                $accountCode = $sale ? ($accountCodes[$account] ?? '') : $supplier;
                if ($sale && !empty($line['vat_account'])) {
                    $matches = array_filter(array_keys($vatAccounts, (string) $line['vat_account'], true), static fn(string $key): bool => $key[0] === 'S');
                    $accountCode = count($matches) === 1 ? reset($matches) : '';
                }
                if ($sale && (!str_starts_with($accountCode, 'S') || ($percentage > 0 && empty($postedAccounts[$vatAccounts[$accountCode] ?? ''])))) {
                    $accountCode = '';
                }
                if ($reverseLine) {
                    $code = $reverse;
                    $percentage = (float) $data['taxes'][$code]['rate'];
                } elseif (!$exempt && $accountCode !== '' && isset($data['taxes'][$accountCode]) && (float) $data['taxes'][$accountCode]['rate'] == $percentage) {
                    // The saved line rate equals the year's VAT group of the line's account.
                    $code = $accountCode;
                } else {
                    // Keyed by the saved rate, so the code is the same in every export batch.
                    $code = $exempt ? 'IF' : 'I' . number_format($percentage, 3, '.', '');
                    if (!isset($data['taxes'][$code])) {
                        $data['taxes'][$code] = ['id' => $code, 'standard' => '', 'description' => $exempt ? 'Momsfri ifølge gemt fakturalinje' : 'Momssats fra gemt fakturalinje', 'rate' => number_format($percentage, 3, '.', ''), 'effective' => $invoice['fakturadate'], 'country' => 'DK'];
                    }
                }
                $rawTax = round($unitNet * $quantity * $percentage / 100, 3);
                $lineTax = SaftFinancialData::cents(number_format($rawTax, 3, '.', ''));
                $data['taxes'][$code]['effective'] = min($data['taxes'][$code]['effective'], $invoice['fakturadate']);
                $product = $text($productCodes[$line['vare_id'] ?? ''] ?? $line['varenr'] ?? '');
                if ($product !== '' && !isset($data['products'][$product])) {
                    throw new RuntimeException('Fakturalinje ' . $line['id'] . ' henviser til manglende vare ' . $product . '.');
                }
                $unit = $text($line['enhed'] ?? '');
                if (mb_strlen($unit) > 9) {
                    throw new RuntimeException('Fakturalinje ' . $line['id'] . ': enheden er længere end ni tegn.');
                }
                if ($unit !== '' && !isset($data['units'][$unit])) {
                    $data['units'][$unit] = $unit;
                }
                $document['lines'][] = [
                    'id' => (string) $line['id'], 'account' => $account, 'product' => $product,
                    // SAF-T accepts a local code here; free-text/rounding lines have no goods/service classification.
                    'kind' => $product === '' ? 'Other' : $data['products'][$product]['kind'],
                    'description' => $text($line['beskrivelse']), 'quantity' => number_format(abs($quantity), 3, '.', ''), 'unit' => $unit,
                    'price' => (int) round(abs($unitNet) * $rate * 100),
                    'amount' => (int) round(round(abs($rawNet) * $rate, 3) * 100), 'currencyAmount' => abs($lineNet),
                    'side' => ($lineNet < 0) === $sale ? 'D' : 'C',
                    'orderNumber' => $text($invoice['ordrenr'] ?? ''), 'orderDate' => $text($invoice['ordredate'] ?? ''),
                    'creditReference' => $text($invoice['credited_invoice'] ?? ''),
                    // VAT is rounded in the invoice currency before conversion, as the posting does.
                    'tax' => $data['taxes'][$code] + ['amount' => self::convert(abs($lineTax), $rate), 'currencyAmount' => abs($lineTax)],
                ];
                $document['taxTotals'][$code] = ($document['taxTotals'][$code] ?? 0) + $lineTax;
                $netSum += $lineNet;
                // Reverse-charge VAT is not part of the invoice's saved VAT total.
                $taxSum += $reverseLine ? 0 : $lineTax;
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
            foreach ($document['lines'] as $line) {
                $sign = $line['side'] === 'D' ? 1 : -1;
                $sourceAccounts[$line['account']] = ($sourceAccounts[$line['account']] ?? 0) + $sign * ($sale ? $line['amount'] : $line['currencyAmount']);
                $sourceTaxes[$line['account']][$line['tax']['id']] = ($sourceTaxes[$line['account']][$line['tax']['id']] ?? 0) + $sign * $line['tax']['amount'];
            }
            if (!$sale && ($reverse !== null || $tax !== 0)) {
                $input = $reverse !== null ? $inputAccounts[$reverse] : ($vatAccounts[$supplier] ?? '');
                $expected = $reverse !== null ? (int) round($net * $rate * (float) $data['taxes'][$reverse]['rate'] / 100) : self::convert($tax, $rate);
                if ($input === '' || !isset($postedAccounts[$input]) || abs($postedAccounts[$input] - $expected) > 1
                    || ($reverse !== null && $postedAccounts[$vatAccounts[$reverse]] !== -$postedAccounts[$input])) {
                    throw new RuntimeException("Faktura $id: købsmoms stemmer ikke med bogført momskonto $input.");
                }
            }
            foreach ($sourceAccounts as $account => $amount) {
                if (!$sale) {
                    $amount = (int) round(round($amount * $rate, 1));
                }
                if (abs($amount - ($postedAccounts[$account] ?? 0)) > $tolerance) {
                    throw new RuntimeException('Faktura ' . $id . ': fakturalinjer stemmer ikke med bogført konto ' . $account . '.');
                }
                if (!$sale && count($sourceTaxes[$account]) === 1 && count($postedLines[$account] ?? []) > 1) {
                    $code = array_key_first($sourceTaxes[$account]);
                    $allocated = 0;
                    foreach ($postedLines[$account] as $index) {
                        $posted = $transaction['lines'][$index];
                        $portion = (int) round(($posted['debit'] - $posted['credit']) * (float) $data['taxes'][$code]['rate'] / 100);
                        $allocated += $portion;
                        $data['journals'][$reference['journal']]['transactions'][$reference['key']]['lines'][$index]['tax'] = $data['taxes'][$code] + ['amount' => $portion];
                    }
                    if ($allocated !== $sourceTaxes[$account][$code] || (count($sourceAccounts) === 1 && isset($input) && $allocated !== $postedAccounts[$input])) {
                        throw new RuntimeException("Faktura $id: moms kan ikke fordeles på projekter for konto $account.");
                    }
                    continue;
                }
                if (count($sourceTaxes[$account]) !== 1 || count($postedLines[$account] ?? []) !== 1) {
                    if (!$sale && array_filter($sourceTaxes[$account])) {
                        throw new RuntimeException("Faktura $id: købsmoms kan ikke fordeles entydigt på konto $account.");
                    }
                    continue;
                }
                $code = array_key_first($sourceTaxes[$account]);
                $lineIndex = $postedLines[$account][0];
                $postedTax = $transaction['lines'][$lineIndex]['tax']['amount'] ?? null;
                $sourceTax = $sourceTaxes[$account][$code];
                if (!$sale && count($sourceAccounts) === 1 && isset($input)) {
                    $postedTax = $postedAccounts[$input];
                }
                if ($postedTax !== null && abs($sourceTax - $postedTax) > $tolerance) {
                    throw new RuntimeException("Faktura $id: moms afviger fra postering på konto $account.");
                }
                $data['journals'][$reference['journal']]['transactions'][$reference['key']]['lines'][$lineIndex]['tax'] = $data['taxes'][$code] + ['amount' => $postedTax ?? $sourceTax];
            }
            // Allocate only the proven rounding remainder to the largest VAT group.
            $own = array_map('abs', array_filter($document['taxTotals'], static fn($code) => $code !== $reverse && (float) $data['taxes'][$code]['rate'] > 0, ARRAY_FILTER_USE_KEY));
            if ($tax !== $taxSum && !$own) {
                throw new RuntimeException('Faktura ' . $id . ': den gemte moms har ingen fakturalinje med egen moms.');
            }
            if ($tax !== $taxSum) {
                $document['taxTotals'][array_search(max($own), $own, true)] += $tax - $taxSum;
            }
            foreach ($document['taxTotals'] as $code => $amount) {
                if (($net >= 0 && $amount < 0) || ($net < 0 && $amount > 0)) {
                    throw new RuntimeException("Faktura $id: modsat fortegn på momsgruppe $code kan ikke vises entydigt.");
                }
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
