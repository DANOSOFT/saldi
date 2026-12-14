<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Reconstruct financial exports from posted tenant data.
// 20261214 CL/ASR Review of #1288 (CodeRabbit): a POS cash count marker is skipped, a missing system entry date falls back to the transaction date, a cash journal voucher posted on several dates is one transaction, a fiscal-year Primo openpost and an exchange-difference openpost ('-') count as they were written, only an invoice's own order lends its currency to a posting, and a country name outside the e-invoicing area is read from the full ISO list.
//                 Opening balances that wait for a carry-forward from an earlier year stop the export.

require_once __DIR__ . '/../../stdFunc/countryCode.php';
require_once __DIR__ . '/Countries.php';
require_once __DIR__ . '/Inventory.php';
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
        return ['year' => $year, 'start' => $dates[0], 'end' => $dates[1], 'standardVersion' => $standardVersion];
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
        self::checkOpeningCarry($rows['openingCarry'] ?? null, (int) $selection['year'], $fiscalStart);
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
            $opening = self::cents($account['primo']);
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
            $sources[(string) $journal['id']] = $text($journal['bogfort_af'] ?? '');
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
                $data['taxes'][$id] = ['id' => $id, 'standard' => '', 'description' => $text($group['beskrivelse']), 'rate' => $rate, 'effective' => $fiscalStart, 'country' => 'DK'];
            }
        }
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
            // includes/ret_valutadiff.php writes an exchange difference with valuta '-' and rate 0; its amount is in base currency.
            if (trim((string) ($row['valuta'] ?? '')) === '-') {
                $currency = $data['currency'];
            } else {
                $currency = self::currency($row['valuta'] ?? '', $currencies, $data['currency']);
            }
            $rate = $currency === $data['currency'] ? 1.0 : (float) ($row['valutakurs'] ?? 0) / 100;
            if ($rate <= 0) {
                throw new RuntimeException('Valutakursen mangler på åben post ' . $row['id'] . '.');
            }
            $amount = self::cents((string) round((float) $row['amount'] * $rate, 2));
            // Deleting a fiscal year folds its open items into one 'Primo' row dated the first day of the next year
            // (systemdata/fiscalYearInc/createAccountPrimo.php). It was owed before that day, so it is opening balance.
            $carried = $text($row['beskrivelse'] ?? '') === 'Primo' && $row['transdate'] === $fiscalStart;
            if ($row['transdate'] < $selection['start'] || ($carried && $row['transdate'] === $selection['start'])) {
                $data[$party['key']][$party['id']]['opening'] += $amount;
            }
            $data[$party['key']][$party['id']]['closing'] += $amount;
            if (!$carried && !empty($row['kladde_id'])) {
                $key = implode('|', [$row['kladde_id'], $row['bilag_id'] ?? '', $row['transdate'], $text($row['faktnr'] ?? '')]);
                $openpostParties[$key][(string) $row['konto_id']] = true;
            }
        }
        $seen = [];
        $postedTaxCodes = [];
        foreach ($rows['entries'] as $row) {
            $id = (string) $row['id'];
            if (isset($seen[$id])) {
                throw new RuntimeException('Dubleret postering: ' . $id);
            }
            $seen[$id] = true;
            if ($row['transdate'] < $fiscalStart || $row['transdate'] > $selection['end']) {
                continue;
            }
            // A POS cash count leaves a marker row on account 0 with no amount (debitor/pos_ordre_includes/boxCountMethods/findBoxSale.php).
            if ((string) $row['kontonr'] === '0' && self::cents($row['debet']) === 0 && self::cents($row['kredit']) === 0
                && strpos($text($row['beskrivelse'] ?? ''), 'Kasseoptaelling') === 0) {
                continue;
            }
            $account = (string) $row['kontonr'];
            if (!isset($data['accounts'][$account])) {
                throw new RuntimeException('Postering ' . $id . ' henviser til ukendt konto ' . $account . '.');
            }
            $debit = self::cents($row['debet']);
            $credit = self::cents($row['kredit']);
            // Legacy correction rows may carry negative amounts; keep their net movement.
            if ($debit < 0) { $credit -= $debit; $debit = 0; }
            if ($credit < 0) { $debit -= $credit; $credit = 0; }
            $data['accounts'][$account]['closing'] += $debit - $credit;
            if ($row['transdate'] < $selection['start']) {
                $data['accounts'][$account]['opening'] += $debit - $credit;
                continue;
            }
            // SystemEntryDate: the schema says to use the transaction date when the entry date is not recorded.
            $entryDate = trim((string) ($row['logdate'] ?? ''));
            if ($entryDate === '') {
                $entryDate = (string) $row['transdate'];
            } elseif (!self::isDate($entryDate)) {
                throw new RuntimeException('Registreringsdatoen er ugyldig på postering ' . $id . '.');
            }
            // Invoice posting stores base-currency amounts but sometimes leaves the transaction's
            // currency empty. The linked invoice retains the currency and posting rate. A reminder
            // (R1-R3) also carries ordre_id, but its order's currency can be changed afterwards.
            $useOrderCurrency = trim((string) ($row['valuta'] ?? '')) === '' && !empty($row['ordre_id'])
                && in_array((string) ($row['order_art'] ?? ''), ['DO', 'DK', 'KO', 'KK', 'PO'], true);
            $currency = self::currency($useOrderCurrency ? ($row['order_currency'] ?? '') : ($row['valuta'] ?? ''), $currencies, $data['currency']);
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
            $vat = self::cents($row['moms'] ?? 0);
            if ($vat !== 0) {
                $base = abs($debit - $credit);
                if ($base === 0) {
                    throw new RuntimeException('Postering ' . $id . ' har moms uden et nettobeløb.');
                }
                // There is no persisted historical tax code on transaktioner. Never
                // pretend today's kontoplan.moms was used then. Export a clearly named
                // local code for the effective rate, retaining the exact posted tax.
                $effectiveRate = number_format(abs($vat) * 100 / $base, 8, '.', '');
                if (!isset($postedTaxCodes[$effectiveRate])) {
                    $taxId = 'P' . (count($postedTaxCodes) + 1);
                    $postedTaxCodes[$effectiveRate] = $taxId;
                    $data['taxes'][$taxId] = [
                        'id' => $taxId, 'standard' => '', 'description' => 'Bogført moms; effektiv sats beregnet af bogført moms/nettobeløb. Historisk momskode ikke gemt.',
                        'rate' => $effectiveRate, 'effective' => $row['transdate'], 'country' => 'DK',
                    ];
                }
                $taxId = $postedTaxCodes[$effectiveRate];
                $data['taxes'][$taxId]['effective'] = min($data['taxes'][$taxId]['effective'], $row['transdate']);
                $line['tax'] = $data['taxes'][$taxId] + ['amount' => $vat];
            }
            foreach (['afd' => 'Dept', 'projekt' => 'Project', 'ansat' => 'Employee'] as $column => $type) {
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
            $data['journals'][$journalId] = $data['journals'][$journalId] ?? ['id' => $journalId, 'description' => $journalId === 'GL' ? 'Bogførte transaktioner' : 'Kassekladde ' . $row['kladde_id'], 'transactions' => []];
            // Voucher numbers repeat between years, journals and posting runs. Keep those runs separate.
            // A cash journal voucher may have lines on different dates (finans/kassekladde.php only warns);
            // the posting run and voucher keep it together, dated by its earliest line.
            $transactionKey = implode('|', [$row['bilag'], !empty($row['kladde_id']) ? '' : $row['transdate'], $entryDate, $row['logtime'] ?? '', $row['ordre_id'] ?? 0]);
            if (!isset($data['journals'][$journalId]['transactions'][$transactionKey])) {
                $data['journals'][$journalId]['transactions'][$transactionKey] = [
                    'id' => (string) $row['bilag'] . '-' . $id, 'date' => $row['transdate'], 'entryDate' => $entryDate,
                    'description' => $text($row['beskrivelse']), 'source' => $sources[(string) ($row['kladde_id'] ?? '')] ?? '',
                    'batch' => !empty($row['kladde_id']) ? (string) $row['kladde_id'] : '', 'lines' => [],
                ];
            }
            $transaction = &$data['journals'][$journalId]['transactions'][$transactionKey];
            $transaction['date'] = min($transaction['date'], $row['transdate']);
            $transaction['lines'][] = $line;
            unset($transaction);
        }
        if (!$data['journals']) {
            $data['journals']['GL'] = ['id' => 'GL', 'description' => 'Bogførte transaktioner', 'transactions' => []];
        }
        SaftFinancialInventory::append($rows, $data, $text);
        SaftFinancialInvoices::append($rows, $data, $text, $parties, $currencies);
        SaftFinancialPayments::append($rows, $data, $text, $parties, $currencies);
        return $data;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function company(array $row, Closure $text): array
    {
        $country = self::countryCode($text($row['land'] ?? ''));
        if ($country === '') {
            throw new RuntimeException('Angiv et gyldigt land på adresse ' . $row['id'] . '.');
        }
        $registration = $text($row['cvrnr'] ?? '');
        if ($country === 'DK') {
            $registration = preg_replace('/^DK\s*/i', '', $registration);
        }
        return [
            'registration' => $registration, 'name' => $text($row['firmanavn']),
            'street' => $text($row['addr1']), 'address2' => $text($row['addr2'] ?? ''),
            'city' => $text($row['bynavn']), 'postal' => $text($row['postnr']), 'country' => $country,
            'iban' => str_replace(' ', '', $text($row['iban'] ?? '')), 'bic' => $text($row['swift'] ?? ''),
            'bankAccount' => $text($row['bank_konto'] ?? ''), 'bankReg' => $text($row['bank_reg'] ?? ''), 'bankName' => $text($row['bank_navn'] ?? ''),
            'contact' => ['name' => $text($row['kontakt'] ?? ''), 'phone' => $text($row['tlf'] ?? ''), 'email' => $text($row['email'] ?? ''), 'web' => $text($row['web'] ?? ''), 'mobile' => $text($row['mobile'] ?? '')],
        ];
    }

    /**
     * A free-text country field as an ISO 3166-1 alpha-2 code. The existing Danish company/address forms
     * use an empty country for Denmark.
     *
     * @return string The code, or '' when the text names no country.
     */
    public static function countryCode(string $value): string
    {
        if ($value === '') {
            return 'DK';
        }
        if (preg_match('/^[A-Za-z]{2}$/D', $value) && in_array(strtoupper($value), SAFT_FINANCIAL_ISO_COUNTRIES, true)) {
            return strtoupper($value);
        }
        $code = countryCodeIso2($value);
        if ($code !== '') {
            return $code;
        }
        return SAFT_FINANCIAL_COUNTRY_NAMES[preg_replace('/[^a-z0-9]/', '', strtolower($value))] ?? '';
    }

    /**
     * Opening balances come from kontoplan.primo, which a posting in an earlier year changes only once the
     * carry-forward has run (includes/updateFollowingOpeningBalances.php). Read inside the snapshot, so a
     * stale primo cannot be exported with ledger rows that no longer add up to it.
     *
     * @param array{pending:int,earliest:string}|null $carry The lowest waiting year and the earliest unchecked posting date (SaftFinancialRepository).
     * @return void
     */
    private static function checkOpeningCarry(?array $carry, int $year, string $fiscalStart): void
    {
        if ($carry === null) {
            return;
        }
        $pending = (int) ($carry['pending'] ?? 0);
        $earliest = (string) ($carry['earliest'] ?? '');
        if (($pending > 0 && $pending < $year) || ($earliest !== '' && $earliest < $fiscalStart)) {
            throw new RuntimeException('Primosaldi for regnskabsåret er ikke opdateret efter en postering i et tidligere regnskabsår. Hent filen igen om lidt. '
                . 'Sker det igen, så åbn det tidligere regnskabsår under Indstillinger › Regnskabsår og tryk Gem/opdatér.');
        }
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
        if ($value === '' || $value === '0') {
            return $base;
        }
        $value = $currencies[$value] ?? $value;
        if (!preg_match('/^[A-Z]{3}$/D', $value)) {
            throw new RuntimeException('Ukendt valuta: ' . $value);
        }
        return $value;
    }
}
