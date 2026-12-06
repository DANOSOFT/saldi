<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Create a validated Danish SAF-T Financial 2.1 writer.

require_once __DIR__ . '/Inventory.php';

/**
 * Writes the financial export from server-owned, normalized accounting data.
 * Amounts are integer øre; no browser-supplied accounting values are accepted.
 */
final class SaftFinancialXml
{
    public const NS = 'urn:StandardAuditFile-Taxation-Financial:DK';
    private DOMDocument $document;

    /**
     * @param array<string,mixed> $data Normalized header, accounts, parties, taxes and journals.
     * @return DOMDocument Schema-validated export, or an exception describing invalid source data.
     */
    public function build(array $data): DOMDocument
    {
        $this->document = new DOMDocument('1.0', 'UTF-8');
        $this->document->formatOutput = true;
        $root = $this->document->createElementNS(self::NS, 'AuditFile');
        $this->document->appendChild($root);
        $header = $this->node($root, 'Header');
        $this->fields($header, [
            'AuditFileVersion' => '2.1', 'AuditFileCountry' => 'DK',
            'AuditFileDateCreated' => $data['created'], 'SoftwareCompanyName' => 'Danosoft ApS',
            'SoftwareID' => 'SALDI', 'SoftwareVersion' => $data['version'],
        ]);
        $this->company($this->node($header, 'Company'), $data['company'], true);
        $this->node($header, 'DefaultCurrencyCode', 'DKK');
        $this->fields($this->node($header, 'SelectionCriteria'), [
            'SelectionStartDate' => $data['start'], 'SelectionEndDate' => $data['end'],
        ]);
        $this->node($header, 'TaxAccountingBasis', 'Regnskab');
        $this->node($header, 'TaxEntity', $data['company']['name']);
        $this->optional($header, 'UserID', $data['user']);

        $master = $this->node($root, 'MasterFiles');
        $accounts = $this->node($master, 'GeneralLedgerAccounts');
        $this->fields($accounts, [
            'NameOfStandardAccount' => 'Standardkontoplanen',
            'VersionOfStandardAccount' => $data['standardVersion'],
        ]);
        $accountIds = [];
        foreach ($data['accounts'] as $account) {
            $id = (string) $account['id'];
            if (isset($accountIds[$id])) {
                throw new RuntimeException('Dubleret finanskonto: ' . $id);
            }
            $accountIds[$id] = $account;
            $node = $this->node($accounts, 'Account');
            $this->fields($node, ['AccountID' => $id, 'AccountDescription' => $account['description']]);
            $this->optional($node, 'StandardAccountID', $account['standard']);
            $this->node($node, 'AccountType', $account['type']);
            $this->balance($node, 'Opening', $account['opening']);
            $this->balance($node, 'Closing', $account['closing']);
        }
        foreach (['customers' => 'Customer', 'suppliers' => 'Supplier'] as $key => $type) {
            if (!$data[$key]) {
                continue;
            }
            $collection = $this->node($master, $type . 's');
            foreach ($data[$key] as $party) {
                if ($party['account'] !== '' && !isset($accountIds[$party['account']])) {
                    throw new RuntimeException('Debitor/kreditor ' . $party['id'] . ' henviser til en manglende finanskonto.');
                }
                $node = $this->node($collection, $type);
                $this->node($node, $type . 'ID', $party['id']);
                $this->company($node, $party, false);
                $this->optional($node, 'AccountID', $party['account']);
                $this->balance($node, 'Opening', $party['opening']);
                $this->balance($node, 'Closing', $party['closing']);
            }
        }
        $taxEntry = $this->node($this->node($master, 'TaxTable'), 'TaxTableEntry');
        $this->fields($taxEntry, ['TaxType' => 'VAT', 'Description' => 'VAT']);
        foreach ($data['taxes'] as $tax) {
            $node = $this->node($taxEntry, 'TaxCodeDetails');
            $this->node($node, 'TaxCode', $tax['id']);
            $this->optional($node, 'StandardTaxCode', $tax['standard']);
            $this->fields($node, [
                'EffectiveDate' => $tax['effective'], 'Description' => $tax['description'],
                'TaxPercentage' => $tax['rate'], 'Country' => $tax['country'],
            ]);
        }
        if ($data['units']) {
            $table = $this->node($master, 'UOMTable');
            foreach ($data['units'] as $id => $description) {
                $this->fields($this->node($table, 'UOMTableEntry'), ['UnitOfMeasure' => (string) $id, 'Description' => $description]);
            }
        }
        if ($data['analyses']) {
            $table = $this->node($master, 'AnalysisTypeTable');
            foreach ($data['analyses'] as $analysis) {
                $this->fields($this->node($table, 'AnalysisTypeTableEntry'), [
                    'AnalysisType' => $analysis['type'], 'AnalysisTypeDescription' => $analysis['typeDescription'],
                    'AnalysisID' => $analysis['id'], 'AnalysisIDDescription' => $analysis['description'],
                ]);
            }
        }
        if ($data['products']) {
            $products = $this->node($master, 'Products');
            foreach ($data['products'] as $product) {
                if ($product['unit'] !== '' && !isset($data['units'][$product['unit']])) {
                    throw new RuntimeException('Vare ' . $product['id'] . ' henviser til en manglende enhed.');
                }
                $node = $this->node($products, 'Product');
                $this->fields($node, ['ProductCode' => $product['id'], 'GoodsServicesID' => $product['kind'], 'ProductGroup' => $product['group'], 'Description' => $product['description']]);
                $this->optional($node, 'ProductNumberCode', $product['barcode']);
                $this->optional($node, 'ValuationMethod', $product['valuation']);
                $this->optional($node, 'UOMBase', $product['unit']);
                $this->optional($node, 'UOMStandard', $product['standardUnit']);
                if ($product['standardUnit'] !== '' && $product['unit'] !== '') {
                    $this->optional($node, 'UOMToUOMBaseConversionFactor', $product['conversion']);
                }
            }
        }
        if ($data['stock']) {
            $stock = $this->node($master, 'PhysicalStock');
            foreach ($data['stock'] as $item) {
                if (!isset($data['products'][$item['product']])) {
                    throw new RuntimeException('Lagerpost ' . $item['id'] . ' henviser til en manglende vare.');
                }
                $node = $this->node($stock, 'PhysicalStockEntry');
                $this->fields($node, ['WarehouseID' => $item['warehouse'], 'ProductCode' => $item['product'], 'StockAccountNo' => $item['id']]);
                $this->optional($node, 'UOMPhysicalStock', $item['unit']);
                $this->fields($node, ['OpeningStockQuantity' => SaftFinancialInventory::quantity($item['opening']), 'ClosingStockQuantity' => SaftFinancialInventory::quantity($item['closing'])]);
                if ($item['variant'] !== '0') {
                    $this->fields($this->node($node, 'StockCharacteristics'), ['StockCharacteristic' => 'Variant', 'StockCharacteristicValue' => $item['variant']]);
                }
            }
        }

        $entries = $this->node($root, 'GeneralLedgerEntries');
        $debit = 0;
        $credit = 0;
        $count = 0;
        $movements = [];
        $recordIds = [];
        foreach ($data['journals'] as $journal) {
            foreach ($journal['transactions'] as $transaction) {
                $count++;
                $transactionBalance = 0;
                foreach ($transaction['lines'] as $line) {
                    if (isset($recordIds[$line['id']])) {
                        throw new RuntimeException('Dubleret postering: ' . $line['id']);
                    }
                    $recordIds[$line['id']] = true;
                    if (!isset($accountIds[$line['account']])) {
                        throw new RuntimeException('Postering ' . $line['id'] . ' henviser til en manglende finanskonto.');
                    }
                    foreach (['customer' => 'customers', 'supplier' => 'suppliers'] as $reference => $collection) {
                        if ($line[$reference] !== '' && !isset($data[$collection][$line[$reference]])) {
                            throw new RuntimeException('Postering ' . $line['id'] . ' henviser til en manglende debitor/kreditor.');
                        }
                    }
                    if ($line['tax'] !== null && !isset($data['taxes'][$line['tax']['id']])) {
                        throw new RuntimeException('Postering ' . $line['id'] . ' henviser til en manglende momskode.');
                    }
                    foreach ($line['analyses'] as $analysis) {
                        if (!isset($data['analyses'][$analysis['type'] . ':' . $analysis['id']])) {
                            throw new RuntimeException('Postering ' . $line['id'] . ' henviser til en manglende dimension.');
                        }
                    }
                    $debit += $line['debit'];
                    $credit += $line['credit'];
                    $transactionBalance += $line['debit'] - $line['credit'];
                    $movements[$line['account']] = ($movements[$line['account']] ?? 0) + $line['debit'] - $line['credit'];
                }
                if ($transactionBalance !== 0) {
                    throw new RuntimeException('Transaktion ' . $journal['id'] . '/' . $transaction['id'] . ' balancerer ikke: ' . self::money($transactionBalance) . '.');
                }
            }
        }
        if ($debit !== $credit) {
            throw new RuntimeException('Posteringerne balancerer ikke: debet ' . self::money($debit) . ', kredit ' . self::money($credit) . '.');
        }
        foreach ($accountIds as $id => $account) {
            if ($account['opening'] + ($movements[$id] ?? 0) !== $account['closing']) {
                throw new RuntimeException('Primo, bevægelser og ultimo stemmer ikke for konto ' . $id . '.');
            }
        }
        $this->fields($entries, ['NumberOfEntries' => $count, 'TotalDebit' => self::money($debit), 'TotalCredit' => self::money($credit)]);
        foreach ($data['journals'] as $journal) {
            $node = $this->node($entries, 'Journal');
            $this->fields($node, ['JournalID' => $journal['id'], 'Description' => $journal['description'], 'Type' => 'GL']);
            foreach ($journal['transactions'] as $transaction) {
                $this->transaction($node, $transaction);
            }
        }
        // All elements share the root's default namespace. Resolve it in one parse
        // instead of libxml reconciling namespaces for every appended element, which
        // becomes quadratic on large ledgers. No external entities are loaded.
        $serialized = $this->document->saveXML();
        $this->document = new DOMDocument('1.0', 'UTF-8');
        if (!$this->document->loadXML($serialized, LIBXML_NONET)) {
            throw new RuntimeException('SAF-T kunne ikke danne XML-dokumentet.');
        }
        self::validate($this->document);
        return $this->document;
    }

    /** @param array<string,mixed> $transaction @return void */
    private function transaction(DOMElement $journal, array $transaction): void
    {
        $node = $this->node($journal, 'Transaction');
        $this->fields($node, [
            'TransactionID' => $transaction['id'], 'Period' => (int) substr($transaction['date'], 5, 2),
            'PeriodYear' => substr($transaction['date'], 0, 4), 'TransactionDate' => $transaction['date'],
        ]);
        $this->optional($node, 'SourceID', $transaction['source']);
        $this->node($node, 'Description', $transaction['description']);
        $this->optional($node, 'BatchID', $transaction['batch']);
        $this->fields($node, ['SystemEntryDate' => $transaction['entryDate'], 'GLPostingDate' => $transaction['entryDate']]);
        foreach ($transaction['lines'] as $line) {
            $this->node($node, 'SystemID', $line['id']);
        }
        foreach ($transaction['lines'] as $line) {
            $child = $this->node($node, 'Line');
            $this->fields($child, ['RecordID' => $line['id'], 'AccountID' => $line['account']]);
            foreach ($line['analyses'] as $analysis) {
                $a = $this->node($child, 'Analysis');
                $this->fields($a, ['AnalysisType' => $analysis['type'], 'AnalysisID' => $analysis['id']]);
                $this->amount($a, 'AnalysisAmount', $line['debit'] - $line['credit'], $line);
            }
            $this->optional($child, 'SourceDocumentID', $line['document']);
            $this->optional($child, 'CustomerID', $line['customer']);
            $this->optional($child, 'SupplierID', $line['supplier']);
            $this->node($child, 'Description', $line['description']);
            if ($line['debit'] < 0 || $line['credit'] < 0 || ($line['debit'] && $line['credit'])) {
                throw new RuntimeException('Postering ' . $line['id'] . ' har ugyldige debet-/kreditbeløb.');
            }
            $this->amount($child, $line['credit'] ? 'CreditAmount' : 'DebitAmount', $line['credit'] ?: $line['debit'], $line);
            if ($line['tax'] !== null) {
                $tax = $line['tax'];
                $t = $this->node($child, 'TaxInformation');
                $this->fields($t, ['TaxType' => 'VAT', 'TaxCode' => $tax['id']]);
                $this->optional($t, 'StandardTaxCode', $tax['standard']);
                $this->fields($t, ['Country' => $tax['country'], 'TaxPercentage' => $tax['rate']]);
                $this->amount($t, 'TaxAmount', abs($tax['amount']), $line);
            }
        }
    }

    /** @param array<string,mixed> $company @return void */
    private function company(DOMElement $node, array $company, bool $header): void
    {
        if ($company['registration'] !== '') {
            $this->node($node, $company['country'] === 'DK' && preg_match('/^[0-9]{8}$/D', $company['registration']) ? 'CVR' : 'RegistrationNumber', $company['registration']);
        } elseif ($header) {
            throw new RuntimeException('Firmaets CVR-/registreringsnummer mangler.');
        }
        $this->node($node, 'Name', $company['name']);
        $address = $this->node($node, 'Address');
        $this->node($address, 'StreetName', $company['street']);
        $this->optional($address, 'AdditionalAddressDetail', $company['address2']);
        $this->fields($address, ['City' => $company['city'], 'PostalCode' => $company['postal'], 'Country' => $company['country']]);
        if (array_filter($company['contact'])) {
            $contact = $this->node($node, 'Contact');
            if ($company['contact']['name'] !== '') {
                // SALDI stores a free-text full name, not reliable first/last-name components.
                $this->node($this->node($contact, 'ContactPerson'), 'LastName', $company['contact']['name']);
            }
            foreach (['phone' => 'Telephone', 'email' => 'Email', 'web' => 'Website', 'mobile' => 'MobilePhone'] as $key => $name) {
                $this->optional($contact, $name, $company['contact'][$key]);
            }
        }
        if ($company['iban'] !== '' || $company['bankAccount'] !== '') {
            $bank = $this->node($node, 'BankAccount');
            if ($company['iban'] !== '') {
                $this->node($bank, 'IBANNumber', $company['iban']);
            } else {
                $this->node($bank, 'BankAccountNumber', $company['bankAccount']);
                $this->optional($bank, 'BankAccountName', $company['bankName']);
                $this->node($bank, 'SortCode', $company['bankReg']);
            }
            $this->optional($bank, 'BIC', $company['bic']);
        } elseif ($header) {
            throw new RuntimeException('Firmaets bankkonto mangler. Angiv IBAN eller registrerings- og kontonummer.');
        }
    }

    /** @return void */
    private function balance(DOMElement $node, string $prefix, int $amount): void
    {
        $this->node($node, $prefix . ($amount < 0 ? 'CreditBalance' : 'DebitBalance'), self::money(abs($amount)));
    }

    /** @param array{currency:string,rate:float} $currency @return void */
    private function amount(DOMElement $parent, string $name, int $amount, array $currency): void
    {
        if ($currency['rate'] <= 0) {
            throw new RuntimeException('Valutakursen skal være positiv.');
        }
        $node = $this->node($parent, $name);
        $this->fields($node, [
            'Amount' => self::money($amount), 'CurrencyCode' => $currency['currency'],
            'CurrencyAmount' => self::money((int) round($amount / $currency['rate'])),
            'ExchangeRate' => number_format($currency['rate'], 8, '.', ''),
        ]);
    }

    /** @param array<string,scalar> $values @return void */
    private function fields(DOMElement $parent, array $values): void
    {
        foreach ($values as $name => $value) {
            $this->node($parent, $name, (string) $value);
        }
    }

    /** @return void */
    private function optional(DOMElement $parent, string $name, string $value): void
    {
        if ($value !== '') {
            $this->node($parent, $name, $value);
        }
    }

    /** @return DOMElement Text is always escaped by DOM, including ampersands and markup. */
    private function node(DOMElement $parent, string $name, ?string $value = null): DOMElement
    {
        $node = $this->document->createElement($name);
        if ($value !== null) {
            if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                throw new RuntimeException('Ugyldige tegn i ' . $name . '.');
            }
            $node->appendChild($this->document->createTextNode($value));
        }
        $parent->appendChild($node);
        return $node;
    }

    /** @return string A decimal without binary-float summation or locale formatting. */
    public static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The official schema's unprefixed identity-constraint XPath expressions do not
     * resolve this namespace under libxml. build() therefore checks references itself.
     * @return void Validates structure and values against the unmodified ERST schema.
     */
    public static function validate(DOMDocument $document): void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!$document->schemaValidate(__DIR__ . '/Danish_SAF-T_Financial_Schema_v_2_1.xsd')) {
                $errors = array_map(static fn($error) => trim($error->message), libxml_get_errors());
                throw new RuntimeException('SAF-T 2.1-validering fejlede: ' . implode(' ', array_slice($errors, 0, 8)));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
