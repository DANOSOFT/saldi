<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Reconstruct financial exports from posted tenant data.
// 20261212 CDX/AST Validate VAT mappings against the snapshot and resolve ISO countries.
// 20261212 CDX/AST Stream ledger rows in complete vouchers and keep mixed-date cash vouchers together.
//                  Fall back to TransactionDate for a missing entry date, skip POS cash-count markers and keep 'Primo' carry-forwards in opening balances.

require_once __DIR__ . '/Mapping.php';
require_once __DIR__ . '/Inventory.php';
require_once __DIR__ . '/Vat.php';
require_once __DIR__ . '/Invoices.php';
require_once __DIR__ . '/Payments.php';

/** Mapping of SALDI's persisted financial data to the Danish SAF-T 2.1 model. */
final class SaftFinancialData
{
    /**
     * The report picker uses day 31 for month end, including February. Resolve
     * that convention using the selected calendar year, including split years.
     * @param array<string,mixed> $request Report query parameters.
     * @param array{box1:mixed,box2:mixed,box3:mixed,box4:mixed} $fiscal Fiscal boundaries.
     * @return array{year:int,start:string,end:string,standardVersion:string}
     */
    public static function reportSelection(array $request, array $fiscal, int $year): array
    {
        $request['regnaar'] = $request['regnaar'] ?? $year;
        foreach (['fra' => ['box1', 'box2'], 'til' => ['box3', 'box4']] as $suffix => [$month, $calendarYear]) {
            foreach (['maaned_' . $suffix => $fiscal[$month], 'aar_' . $suffix => $fiscal[$calendarYear], 'dato_' . $suffix => ($suffix === 'fra' ? 1 : 31)] as $key => $default) {
                if (!isset($request[$key]) || $request[$key] === '' || $request[$key] === '0') {
                    $request[$key] = $default;
                }
            }
            // Validate month and year through the same parser as the download.
            $probe = self::selection([
                'regnaar' => $request['regnaar'],
                'aar_fra' => $request['aar_' . $suffix], 'aar_til' => $request['aar_' . $suffix],
                'maaned_fra' => $request['maaned_' . $suffix], 'maaned_til' => $request['maaned_' . $suffix],
                'dato_fra' => 1, 'dato_til' => 1,
            ]);
            if ($suffix === 'til' && in_array($request['dato_til'], [31, '31'], true)) {
                $request['dato_til'] = (new DateTimeImmutable($probe['end']))->format('t');
            }
        }
        return self::selection($request);
    }

    /**
     * Parse the existing report form without accepting its serialized amounts or account filters.
     *
     * @param array<string,mixed> $request Report selection.
     * @return array{year:int,start:string,end:string,standardVersion:string}
     */
    public static function selection(array $request): array
    {
        $year = filter_var($request['regnaar'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($year === false || $year === null) {
            throw new InvalidArgumentException('Vælg et gyldigt regnskabsår.');
        }
        $months = ['januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december'];
        $dates = [];
        foreach (['fra', 'til'] as $suffix) {
            $month = $request['maaned_' . $suffix] ?? '';
            if (!is_scalar($month)) {
                throw new InvalidArgumentException('Ugyldig måned.');
            }
            $index = array_search(mb_strtolower(trim((string) $month)), $months, true);
            $month = $index === false ? (string) $month : (string) ($index + 1);
            $calendarYear = $request['aar_' . $suffix] ?? '';
            $day = $request['dato_' . $suffix] ?? '';
            foreach ([$month, $calendarYear, $day] as $part) {
                if (!is_scalar($part) || !preg_match('/^[0-9]{1,4}$/D', (string) $part)) {
                    throw new InvalidArgumentException('Vælg en gyldig start- og slutdato.');
                }
            }
            if (!checkdate((int) $month, (int) $day, (int) $calendarYear) || $calendarYear < 1970 || $calendarYear > 2100) {
                throw new InvalidArgumentException('Vælg en gyldig start- og slutdato.');
            }
            $dates[] = sprintf('%04d-%02d-%02d', $calendarYear, $month, $day);
        }
        if ($dates[0] > $dates[1]) {
            throw new InvalidArgumentException('Startdatoen ligger efter slutdatoen.');
        }
        $standardVersion = $request['standard_version'] ?? '20230131';
        if (!in_array($standardVersion, ['20230131', '20260101'], true)) {
            throw new InvalidArgumentException('Ukendt version af standardkontoplanen.');
        }
        $selection = ['year' => $year, 'start' => $dates[0], 'end' => $dates[1], 'standardVersion' => $standardVersion];
        if (isset($request['vat_map'])) {
            if (!is_array($request['vat_map']) || !isset($request['vat_complete'])) {
                throw new InvalidArgumentException('Ufuldstændig kobling af momskoder. Åbn rapporten igen.');
            }
            $selection['vatMap'] = $request['vat_map'];
        }
        return $selection;
    }

    /**
     * @param array<string,array> $rows Database records; never values serialized by the browser.
     * @param array{year:int,start:string,end:string,standardVersion:string} $selection
     * @return array<string,mixed> Normalized export, with all monetary sums in integer øre.
     */
    public static function prepare(array $rows, array $selection, string $version, string $user, string $encoding = 'UTF-8'): array
    {
        $text = static function ($value) use ($encoding): string {
            $value = trim((string) ($value ?? ''));
            return in_array(strtoupper($encoding), ['UTF8', 'UTF-8'], true) ? $value : mb_convert_encoding($value, 'UTF-8', $encoding);
        };
        $fiscal = $rows['fiscal'][0] ?? null;
        if (!$fiscal || !checkdate((int) $fiscal['box1'], 1, (int) $fiscal['box2']) || !checkdate((int) $fiscal['box3'], 1, (int) $fiscal['box4'])) {
            throw new RuntimeException('Regnskabsårets datoer mangler eller er ugyldige.');
        }
        $fiscalStart = sprintf('%04d-%02d-01', $fiscal['box2'], $fiscal['box1']);
        $fiscalEnd = (new DateTimeImmutable(sprintf('%04d-%02d-01', $fiscal['box4'], $fiscal['box3'])))->format('Y-m-t');
        if ($selection['start'] < $fiscalStart || $selection['end'] > $fiscalEnd) {
            throw new RuntimeException('Eksportperioden skal ligge inden for det valgte regnskabsår. Eksportér hvert regnskabsår særskilt.');
        }
        $companyRows = array_values(array_filter($rows['addresses'], static fn($row) => $row['art'] === 'S'));
        if (count($companyRows) !== 1) {
            throw new RuntimeException('Der skal være præcis ét sæt firmastamdata.');
        }
        $company = self::company($companyRows[0], $text);
        if ($company['country'] !== 'DK') {
            throw new RuntimeException('Denne eksport understøtter danske regnskaber.');
        }
        $data = $selection + [
            'created' => date('Y-m-d'), 'version' => $version, 'user' => $user, 'company' => $company,
            'accounts' => [], 'customers' => [], 'suppliers' => [], 'taxes' => [], 'analyses' => [], 'journals' => [],
        ];
        $baseCurrencies = array_unique(array_map(static fn($row) => strtoupper($text($row['var_value'])), $rows['baseCurrency'] ?? []));
        if (count($baseCurrencies) > 1) {
            throw new RuntimeException('Regnskabet har modstridende basisvalutaer.');
        }
        $data['currency'] = self::currency($baseCurrencies ? reset($baseCurrencies) : '', []);
        $rawAccounts = [];
        foreach ($rows['accounts'] as $account) {
            if (!in_array($account['kontotype'], ['D', 'S'], true)) {
                continue;
            }
            $id = (string) $account['kontonr'];
            if (isset($rawAccounts[$id])) {
                throw new RuntimeException('Dubleret finanskonto: ' . $id);
            }
            $rawAccounts[$id] = $account;
            $opening = $account['kontotype'] === 'S' ? self::cents($account['primo']) : 0;
            $data['accounts'][$id] = [
                'id' => $id, 'description' => $text($account['beskrivelse']),
                'standard' => !empty($account['map_to']) ? (string) $account['map_to'] : '',
                // SALDI's D/S distinction does not identify Sale/Expense or Asset/Liability.
                'type' => 'Other', 'opening' => $opening, 'closing' => $opening,
            ];
        }
        $parties = [];
        $groups = [];
        $currencies = [];
        $sources = [];
        $dimensionNames = [];
        foreach ($rows['employees'] ?? [] as $employee) {
            $dimensionNames['Employee:' . $employee['id']] = $text($employee['navn']);
        }
        foreach ($rows['journals'] as $journal) {
            $sources[(string) $journal['id']] = [
                'user' => $text($journal['bogfort_af'] ?? ''), 'note' => $text($journal['kladdenote'] ?? ''),
            ];
        }
        foreach ($rows['groups'] as $group) {
            $art = $group['art'];
            $groups[$art . ':' . $group['kodenr']] = $group;
            if (in_array($art, ['AFD', 'PRJ'], true)) {
                $dimensionNames[($art === 'AFD' ? 'Dept:' : 'Project:') . $group['kodenr']] = $text($group['beskrivelse']);
            }
            if ($art === 'VK') {
                $currencies[(string) $group['kodenr']] = strtoupper($text($group['box1']));
            }
            if (in_array($art, ['SM', 'KM', 'EM', 'YM'], true)) {
                $id = substr($art, 0, 1) . $group['kodenr'];
                $rate = trim((string) $group['box2']);
                if (!is_numeric($rate) || (float) $rate < 0) {
                    throw new RuntimeException('Ugyldig momssats for ' . $id . '.');
                }
                $country = $art === 'SM' ? SaftFinancialMapping::country($text($group['box6'] ?? '')) : 'DK';
                if ($country === '' || isset($data['taxes'][$id])) {
                    throw new RuntimeException("Momskode $id er dubleret eller har ukendt OSS-land.");
                }
                $data['taxes'][$id] = ['id' => $id, 'standard' => '', 'description' => $text($group['beskrivelse']), 'rate' => $rate, 'effective' => $fiscalStart, 'country' => $country];
                $stored = strtoupper($text($group['box4'] ?? ''));
                $data['taxControls'][$id] = trim((string) ($group['box1'] ?? ''));
                if ($art === 'EM' || $art === 'YM') {
                    $data['reverseInputs'][$id] = trim((string) ($group['box3'] ?? ''));
                }
                if (($selection['vatMap'][$id] ?? '') === '' && isset(SaftFinancialMapping::codes()[$stored])) {
                    SaftFinancialMapping::apply($data['taxes'], [$id => $stored]);
                }
            }
        }
        SaftFinancialMapping::apply($data['taxes'], $selection['vatMap'] ?? []);
        // A tax table is mandatory even for a company with no VAT codes and no taxed postings.
        if (!$data['taxes']) {
            $data['taxes']['NONE'] = ['id' => 'NONE', 'standard' => '', 'description' => 'Ingen registrerede momskoder', 'rate' => '0', 'effective' => $fiscalStart, 'country' => 'DK'];
        }
        foreach ($rows['addresses'] as $row) {
            if (!in_array($row['art'], ['D', 'K'], true)) {
                continue;
            }
            $key = $row['art'] === 'D' ? 'customers' : 'suppliers';
            $id = $text($row['kontonr']);
            if ($id === '' || isset($data[$key][$id])) {
                throw new RuntimeException('Manglende eller dubleret debitornummer/kreditornummer ved adresse ' . $row['id'] . '.');
            }
            $party = self::company($row, $text) + ['id' => $id, 'account' => '', 'opening' => 0, 'closing' => 0];
            $group = $groups[($row['art'] === 'D' ? 'DG' : 'KG') . ':' . $row['gruppe']] ?? [];
            $account = trim((string) ($group['box2'] ?? ''));
            if ($account !== '' && isset($data['accounts'][$account])) {
                $party['account'] = $account;
            }
            $data[$key][$id] = $party;
            $parties[(string) $row['id']] = ['key' => $key, 'id' => $id];
        }
        $openpostParties = [];
        foreach ($rows['openposts'] as $row) {
            if ($row['transdate'] > $selection['end']) {
                continue;
            }
            $party = $parties[(string) $row['konto_id']] ?? null;
            if (!$party) {
                throw new RuntimeException('Åben post ' . $row['id'] . ' henviser til en manglende debitor/kreditor.');
            }
            $currency = self::currency($row['valuta'] ?? '', $currencies, $data['currency']);
            $rate = $currency === $data['currency'] ? 1.0 : (float) ($row['valutakurs'] ?? 0) / 100;
            if ($rate <= 0) {
                throw new RuntimeException('Valutakursen mangler på åben post ' . $row['id'] . '.');
            }
            $amount = self::cents((string) round((float) $row['amount'] * $rate, 2));
            // Fiscal-year closing moves unpaid items to a 'Primo' row on the next year's first day
            // (systemdata/fiscalYearInc/createAccountPrimo.php); that balance existed at opening.
            if ($row['transdate'] < $selection['start'] || ($row['transdate'] === $selection['start'] && trim((string) ($row['beskrivelse'] ?? '')) === 'Primo')) {
                $data[$party['key']][$party['id']]['opening'] += $amount;
            }
            $data[$party['key']][$party['id']]['closing'] += $amount;
            if (!empty($row['kladde_id']) && isset($row['refnr'])) {
                $key = implode('|', [$row['kladde_id'], $row['refnr'], $row['transdate'], $text($row['faktnr'] ?? '')]);
                $openpostParties[$key][(string) $row['konto_id']] = true;
            }
        }
        $context = [
            'fiscalStart' => $fiscalStart, 'selection' => $selection, 'text' => $text, 'parties' => $parties,
            'openpostParties' => $openpostParties, 'dimensionNames' => $dimensionNames, 'sources' => $sources, 'currencies' => $currencies,
        ];
        if ($rows['entries'] instanceof Closure) {
            // Streaming: this pass keeps only balances, master tables and the invoice-linked
            // transactions SaftFinancialInvoices reads and annotates. The writer replays the rest.
            $invoiceOrders = array_fill_keys(array_map(static fn($invoice) => (string) $invoice['id'], $rows['invoices'] ?? []), true);
            $receipts = array_fill_keys(array_column($rows['posPayments'] ?? [], 'ordre_id'), true);
            foreach (self::transactions($rows['entries'](), $rows, $data, $context) as [$journal, $key, $transaction]) {
                SaftFinancialPayments::settlement($transaction, $data);
                foreach ($transaction['lines'] as $line) {
                    if (isset($receipts[$line['order']])) {
                        $rows['receiptPostings'][$line['order']][$transaction['id']][$line['document']] = $line['document'];
                    }
                    if ($line['order'] !== '' && isset($invoiceOrders[$line['order']])) {
                        $data['journals'][$journal['id']] = ($data['journals'][$journal['id']] ?? $journal) + ['transactions' => []];
                        $data['journals'][$journal['id']]['transactions'][$key] = $transaction;
                        break;
                    }
                }
            }
        } else {
            $state = ['seen' => []];
            foreach ($rows['entries'] as $row) {
                $entry = self::entry($row, $rows, $data, $context, $state);
                if ($entry === null) {
                    continue;
                }
                [$journal, $key, $transaction, $line] = $entry;
                $data['journals'][$journal['id']] = $data['journals'][$journal['id']] ?? $journal + ['transactions' => []];
                $current = $data['journals'][$journal['id']]['transactions'][$key] ?? $transaction;
                $current['date'] = min($current['date'], $line['date']);
                $current['lines'][] = $line;
                $data['journals'][$journal['id']]['transactions'][$key] = $current;
            }
            foreach ($data['journals'] as &$grouped) {
                foreach ($grouped['transactions'] as &$voucher) {
                    SaftFinancialVat::checkVoucher($voucher, $data);
                    SaftFinancialPayments::settlement($voucher, $data);
                }
            }
            unset($grouped, $voucher);
            if (!$data['journals']) {
                $data['journals']['GL'] = self::EMPTY_JOURNAL + ['transactions' => []];
            }
        }
        SaftFinancialInventory::append($rows, $data, $text);
        SaftFinancialInvoices::append($rows, $data, $text, $parties, $currencies);
        SaftFinancialPayments::append($rows, $data, $text, $parties, $currencies);
        if ($rows['entries'] instanceof Closure) {
            $retained = $data['journals'];
            $rows = array_intersect_key($rows, array_flip(['entries', 'accounts']));
            $replay = array_intersect_key($data, array_flip(['accounts', 'taxes', 'taxControls', 'reverseInputs', 'vatAccounts', 'analyses', 'currency', 'customers', 'suppliers']));
            // Each call reads the snapshot again in the same order; balances accumulate in a copy.
            $data['journals'] = static function () use ($rows, $replay, $context, $retained): Generator {
                foreach (self::transactions($rows['entries'](), $rows, $replay, $context) as [$journal, $key, $transaction]) {
                    yield [$journal, $retained[$journal['id']]['transactions'][$key] ?? $transaction];
                }
            };
        }
        return $data;
    }

    /** Journal written when the period has no postings; the schema requires one. */
    public const EMPTY_JOURNAL = ['id' => 'GL', 'description' => 'Bogførte transaktioner'];

    /**
     * Group contiguous rows into complete vouchers. Rows must arrive ordered by the
     * transaction key (SaftFinancialRepository::ENTRY_ORDER); a key seen twice stops the export.
     *
     * @param iterable<array<string,mixed>> $entries
     * @return Generator<int,array{0:array{id:string,description:string},1:string,2:array<string,mixed>}>
     */
    private static function transactions(iterable $entries, array $rows, array &$data, array $context): Generator
    {
        $state = ['seen' => []];
        $done = [];
        $current = null;
        foreach ($entries as $row) {
            $entry = self::entry($row, $rows, $data, $context, $state);
            if ($entry === null) {
                continue;
            }
            [$journal, $key, $transaction, $line] = $entry;
            $id = $journal['id'] . "\n" . $key;
            if ($current === null || $current[3] !== $id) {
                if ($current !== null) {
                    SaftFinancialVat::checkVoucher($current[2], $data);
                    yield [$current[0], $current[1], $current[2]];
                }
                if (isset($done[$id])) {
                    throw new RuntimeException('Posteringerne for bilag ' . $transaction['id'] . ' kom ikke samlet fra databasen.');
                }
                $done[$id] = true;
                $current = [$journal, $key, $transaction, $id];
            }
            $current[2]['date'] = min($current[2]['date'], $line['date']);
            $current[2]['lines'][] = $line;
        }
        if ($current !== null) {
            SaftFinancialVat::checkVoucher($current[2], $data);
            yield [$current[0], $current[1], $current[2]];
        }
    }

    /**
     * Normalize one transaktioner row, adding its movement to the account balances.
     *
     * @param array<string,mixed> $row
     * @param array{seen:array<string,true>} $state Record IDs of this pass.
     * @return array{0:array{id:string,description:string},1:string,2:array<string,mixed>,3:array<string,mixed>}|null
     *   Journal, transaction key, transaction header and line; null for rows outside the period's lines.
     */
    private static function entry(array $row, array $rows, array &$data, array $context, array &$state): ?array
    {
        [
            'fiscalStart' => $fiscalStart, 'selection' => $selection, 'text' => $text, 'parties' => $parties,
            'openpostParties' => $openpostParties, 'dimensionNames' => $dimensionNames, 'sources' => $sources, 'currencies' => $currencies,
        ] = $context;
        $seen = &$state['seen'];
        $id = (string) $row['id'];
        if (isset($seen[$id])) {
            throw new RuntimeException('Dubleret postering: ' . $id);
        }
        $seen[$id] = true;
        if ($row['transdate'] < $fiscalStart || $row['transdate'] > $selection['end']) {
            return null;
        }
        $account = (string) $row['kontonr'];
        $debit = self::cents($row['debet']);
        $credit = self::cents($row['kredit']);
        // POS cash counts write an amount-free marker on account 0
        // (debitor/pos_ordre_includes/cashInventory/cashBoxAccounting.php); it moves nothing.
        if ($account === '0' && $debit === 0 && $credit === 0 && self::cents($row['moms'] ?? 0) === 0) {
            return null;
        }
        if (!isset($data['accounts'][$account])) {
            throw new RuntimeException('Postering ' . $id . ' henviser til ukendt konto ' . $account . '.');
        }
        // Legacy correction rows may carry negative amounts; keep their net movement.
        if ($debit < 0) { $credit -= $debit; $debit = 0; }
        if ($credit < 0) { $debit -= $credit; $credit = 0; }
        $data['accounts'][$account]['closing'] += $debit - $credit;
        if ($row['transdate'] < $selection['start']) {
            $data['accounts'][$account]['opening'] += $debit - $credit;
            return null;
        }
        // The schema documents TransactionDate as SystemEntryDate when no entry date was recorded.
        $entryDate = trim((string) ($row['logdate'] ?? ''));
        $entryDate = $entryDate === '' ? (string) $row['transdate'] : $entryDate;
        if (!self::isDate($entryDate)) {
            throw new RuntimeException('Registreringsdatoen er ugyldig på postering ' . $id . '.');
        }
        // Invoice posting stores base-currency amounts but sometimes leaves the transaction's
        // currency empty. The linked invoice retains the currency and posting rate.
        $useOrderCurrency = trim((string) ($row['valuta'] ?? '')) === '' && !empty($row['ordre_id']);
        $currencyCode = $useOrderCurrency ? ($row['order_currency'] ?? '') : ($row['valuta'] ?? '');
        if ((string) $currencyCode === '1' && (float) ($row['valutakurs'] ?? 0) === 100.0
            && empty($row['ordre_id']) && empty($row['kladde_id']) && str_starts_with($row['beskrivelse'], 'Lagerregulering varenr: ')) {
            $currencyCode = $data['currency'];
        }
        $currency = self::currency($currencyCode, $currencies, $data['currency']);
        $rate = $currency === $data['currency'] ? 1.0 : (float) ($useOrderCurrency ? ($row['order_rate'] ?? 0) : ($row['valutakurs'] ?? 0)) / 100;
        if ($rate <= 0) {
            throw new RuntimeException('Valutakursen mangler på postering ' . $id . '.');
        }
        $line = [
            'id' => $id, 'account' => $account, 'description' => $text($row['beskrivelse']),
            'document' => $text($row['faktura'] ?? ''), 'debit' => $debit, 'credit' => $credit,
            'currency' => $currency, 'rate' => $rate, 'customer' => '', 'supplier' => '', 'tax' => null, 'analyses' => [],
            'order' => empty($row['ordre_id']) ? '' : (string) $row['ordre_id'],
        ];
        $partyId = (string) (($row['adresser_id'] ?? 0) ?: ($row['order_account'] ?? 0));
        if ($partyId === '0' && !empty($row['kladde_id'])) {
            $key = implode('|', [$row['kladde_id'], $row['bilag'], $row['transdate'], $text($row['faktura'] ?? '')]);
            $candidates = array_keys($openpostParties[$key] ?? []);
            if (count($candidates) === 1) {
                $candidate = $parties[(string) $candidates[0]];
                // Attach only an unambiguous subledger reference, on its control account.
                if ($data[$candidate['key']][$candidate['id']]['account'] === $account) {
                    $partyId = (string) $candidates[0];
                }
            }
        }
        if ($partyId !== '0' && $partyId !== '') {
            $party = $parties[$partyId] ?? null;
            if (!$party) {
                throw new RuntimeException('Debitor/kreditor mangler på postering ' . $id . '.');
            }
            $line[$party['key'] === 'customers' ? 'customer' : 'supplier'] = $party['id'];
        }
        $line['tax'] = SaftFinancialVat::ledger($row, $rows, $data, $line);
        foreach (['afd' => 'Dept', 'projekt' => 'Project', 'ansat' => 'Employee', 'kasse_nr' => 'Register'] as $column => $type) {
            $value = $text($row[$column] ?? '');
            if ($value !== '' && $value !== '0') {
                $analysis = ['type' => $type, 'typeDescription' => $type, 'id' => $value, 'description' => $dimensionNames[$type . ':' . $value] ?? $value];
                $data['analyses'][$type . ':' . $value] = $analysis;
                $line['analyses'][] = $analysis;
            }
        }
        $journalId = !empty($row['kladde_id']) ? 'K' . $row['kladde_id'] : 'GL';
        $journalAnalysis = ['type' => 'Journal', 'typeDescription' => 'Journaltype', 'id' => 'GL', 'description' => 'Finansbogføring'];
        $data['analyses']['Journal:GL'] = $journalAnalysis;
        $line['analyses'][] = $journalAnalysis;
        $source = $sources[(string) ($row['kladde_id'] ?? '')] ?? [];
        $journal = $journalId === 'GL' ? self::EMPTY_JOURNAL : ['id' => $journalId, 'description' => ($source['note'] ?? '') ?: 'Kassekladde ' . $row['kladde_id']];
        // Voucher numbers repeat between years, journals and posting runs. Keep those runs separate.
        // A numbered cash-journal voucher is one posting run even when its lines carry different
        // dates (finans/bogfor.php keeps each line's date); every line keeps its own ValueDate.
        // Order postings keep the date in the key: an invoice and its later stock delivery stay apart.
        $mixedDates = !empty($row['kladde_id']) && (string) $row['bilag'] !== '0' && empty($row['ordre_id']);
        $transactionKey = implode('|', $mixedDates
            ? [$row['bilag'], $entryDate, $row['logtime'] ?? '']
            : [$row['bilag'], $row['transdate'], $entryDate, $row['logtime'] ?? '', $row['ordre_id'] ?? 0, $row['kasse_nr'] ?? 0]);
        $line['date'] = (string) $row['transdate'];
        $transaction = [
            'id' => (string) $row['bilag'] . '-' . $id, 'date' => $line['date'], 'entryDate' => $entryDate,
            'description' => $text($row['beskrivelse']), 'source' => $source['user'] ?? '',
            'batch' => !empty($row['kladde_id']) ? (string) $row['kladde_id'] : '', 'lines' => [],
        ];
        return [$journal, $transactionKey, $transaction, $line];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function company(array $row, Closure $text): array
    {
        foreach (['firmanavn' => 70, 'addr1' => 70, 'postnr' => 18, 'bynavn' => 35] as $field => $limit) {
            $value = $text($row[$field] ?? '');
            if ($value === '' || mb_strlen($value) > $limit) {
                throw new RuntimeException('Adresse ' . $row['id'] . ": $field mangler eller overstiger $limit tegn.");
            }
        }
        $countryText = $text($row['land'] ?? '');
        // The existing Danish company/address forms use an empty country for Denmark.
        $country = SaftFinancialMapping::country($countryText);
        if ($country === '') {
            throw new RuntimeException('Angiv et gyldigt land på adresse ' . $row['id'] . '.');
        }
        $registration = $text($row['cvrnr'] ?? '');
        if ($country === 'DK') {
            $registration = preg_replace('/^DK\s*/i', '', $registration);
            if (preg_match('/^\d[\d -]+$/D', $registration)) {
                $registration = str_replace([' ', '-'], '', $registration);
            }
        }
        $iban = strtoupper(str_replace(' ', '', $text($row['iban'] ?? '')));
        $account = $text($row['bank_konto'] ?? '');
        $reg = $text($row['bank_reg'] ?? '');
        if ($iban === '' && $account !== '' && $reg === '') {
            $candidate = strtoupper(str_replace(' ', '', $account));
            if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/D', $candidate)) {
                throw new RuntimeException('Bankkonto på adresse ' . $row['id'] . ' mangler registreringsnummer eller IBAN.');
            }
            $iban = $candidate;
        }
        return [
            'registration' => $registration, 'name' => $text($row['firmanavn']),
            'entity' => ['erhverv' => 'Company', 'privat' => 'Private'][strtolower($text($row['kontotype'] ?? ''))] ?? '',
            'street' => $text($row['addr1']), 'address2' => $text($row['addr2'] ?? ''),
            'city' => $text($row['bynavn']), 'postal' => $text($row['postnr']), 'country' => $country,
            'iban' => $iban, 'bic' => $text($row['swift'] ?? ''),
            'bankAccount' => $account, 'bankReg' => $reg, 'bankName' => $text($row['bank_navn'] ?? ''),
            'contact' => ['name' => $row['art'] === 'S' ? '' : $text($row['kontakt'] ?? ''), 'phone' => $text($row['tlf'] ?? ''), 'email' => $text($row['email'] ?? ''), 'web' => $text($row['web'] ?? ''), 'mobile' => $text($row['mobile'] ?? '')],
        ];
    }

    /** @return int Monetary values are rounded once, half away from zero, at the export's two-decimal precision. */
    public static function cents($amount): int
    {
        $amount = $amount === null || $amount === '' ? '0' : (string) $amount;
        if (!preg_match('/^(-?)([0-9]{1,13})(?:\.([0-9]+))?$/D', $amount, $match)) {
            throw new RuntimeException('Ugyldigt regnskabsbeløb.');
        }
        $fraction = str_pad($match[3] ?? '', 3, '0');
        $cents = (int) $match[2] * 100 + (int) substr($fraction, 0, 2) + ((int) $fraction[2] >= 5 ? 1 : 0);
        return $match[1] === '-' ? -$cents : $cents;
    }

    /** @return bool */
    private static function isDate(string $date): bool
    {
        return preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /** @param array<string,string> $currencies @return string */
    public static function currency($value, array $currencies, string $base = 'DKK'): string
    {
        $value = strtoupper(trim((string) $value));
        if (in_array($value, ['', '0', '-', '-1'], true)) {
            return $base;
        }
        $value = $currencies[$value] ?? $value;
        if (!preg_match('/^[A-Z]{3}$/D', $value)) {
            throw new RuntimeException('Ukendt valuta: ' . $value);
        }
        return $value;
    }
}
