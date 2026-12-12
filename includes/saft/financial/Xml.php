<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Create a validated Danish SAF-T Financial 2.1 writer.
// 20261212 CDX/AST Keep downloads outside the web root and carry standard VAT codes to document lines.
// 20261212 CDX/AST Write streamed journals, count ledger lines in NumberOfEntries and keep each line's own date.

require_once __DIR__ . '/Inventory.php';

/** A lightweight writer position; it never retains child nodes or accounting data. */
final class SaftFinancialXmlElement
{
}

/**
 * Writes the financial export from server-owned, normalized accounting data.
 * Amounts are integer øre; no browser-supplied accounting values are accepted.
 */
final class SaftFinancialXml
{
    public const NS = 'urn:StandardAuditFile-Taxation-Financial:DK';
    private XMLWriter $writer;
    /** @var list<SaftFinancialXmlElement> Open XML elements, bounded by schema depth. */
    private array $stack = [];

    /**
     * @param array<string,mixed> $data Normalized header, accounts, parties, taxes and journals.
     * @return DOMDocument Schema-validated export, or an exception describing invalid source data.
     */
    public function build(array $data): DOMDocument
    {
        $path = $this->writeFile($data);
        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            if (!$document->load($path, LIBXML_NONET)) {
                throw new RuntimeException('SAF-T kunne ikke læse XML-dokumentet.');
            }
            return $document;
        } finally {
            unlink($path);
        }
    }

    /**
     * @param array<string,mixed> $data Normalized export.
     * @return string Private, validated temporary file. The caller must unlink it in finally.
     */
    public function writeFile(array $data): string
    {
        $directory = realpath(getenv('SALDI_SAFT_TMPDIR') ?: sys_get_temp_dir());
        $root = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__, 3));
        if (!$directory || !$root || !is_writable($directory) || str_starts_with($directory . '/', $root . '/')
            || str_starts_with($directory . '/', dirname(__DIR__, 3) . '/')) {
            throw new RuntimeException('SAF-T kræver en skrivbar privat mappe uden for webroden. Kontakt support.');
        }
        $path = tempnam($directory, 'saldi-saft-');
        if ($path === false || dirname($path) !== $directory) {
            if ($path !== false) {
                unlink($path);
            }
            throw new RuntimeException('SAF-T kunne ikke oprette en midlertidig fil.');
        }
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) {
                unlink($path);
            }
        });
        try {
            $this->writer = new XMLWriter();
            $this->stack = [];
            if (!$this->writer->openUri($path)) {
                throw new RuntimeException('SAF-T kunne ikke skrive den midlertidige fil.');
            }
            $this->write($data);
            unset($this->writer);
            self::validateFile($path);
            return $path;
        } catch (Throwable $error) {
            unset($this->writer);
            unlink($path);
            throw $error;
        }
    }

    /** @param array<string,mixed> $data @return void Write directly to disk, without a DOM tree or full XML string. */
    private function write(array $data): void
    {
        $this->writer->startDocument('1.0', 'UTF-8');
        $this->writer->startElementNS(null, 'AuditFile', self::NS);
        $root = new SaftFinancialXmlElement();
        $this->stack[] = $root;
        $header = $this->node($root, 'Header');
        $this->fields($header, [
            'AuditFileVersion' => '2.1', 'AuditFileCountry' => 'DK',
            'AuditFileDateCreated' => $data['created'], 'SoftwareCompanyName' => 'Danosoft ApS',
            'SoftwareID' => 'SALDI', 'SoftwareVersion' => $data['version'],
        ]);
        $this->company($this->node($header, 'Company'), $data['company'], true);
        $this->node($header, 'DefaultCurrencyCode', $data['currency']);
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
                    'AnalysisID' => $analysis['type'] . ':' . $analysis['id'], 'AnalysisIDDescription' => $analysis['description'],
                ]);
            }
        }
        if ($data['stockMovements']) {
            $table = $this->node($master, 'MovementTypeTable');
            foreach (['Receipt' => 'Lagertilgang', 'Issue' => 'Lagerafgang', 'Normal' => 'Almindelig', 'Return' => 'Retur'] as $type => $description) {
                $this->fields($this->node($table, 'MovementTypeTableEntry'), ['MovementType' => $type, 'Description' => $description]);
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
                $this->node($node, 'WarehouseID', $item['warehouse']);
                $this->optional($node, 'LocationID', $item['location']);
                $this->fields($node, ['ProductCode' => $item['product'], 'StockAccountNo' => $item['id']]);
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
        foreach (self::journalTransactions($data['journals']) as [$journal, $transaction]) {
            if ($transaction !== null) {
                $transactionBalance = 0;
                foreach ($transaction['lines'] as $line) {
                    // ERST's example counts ledger lines here (13 entries in 3 transactions).
                    $count++;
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
        unset($recordIds);
        $this->fields($entries, ['NumberOfEntries' => $count, 'TotalDebit' => self::money($debit), 'TotalCredit' => self::money($credit)]);
        $journalId = null;
        $written = 0;
        foreach (self::journalTransactions($data['journals']) as [$journal, $transaction]) {
            if ($journal['id'] !== $journalId) {
                $journalId = $journal['id'];
                $node = $this->node($entries, 'Journal');
                $this->fields($node, ['JournalID' => $journal['id'], 'Description' => $journal['description'], 'Type' => 'GL']);
            }
            if ($transaction !== null) {
                $written += count($transaction['lines']);
                $this->transaction($node, $transaction);
            }
        }
        // The replayed snapshot must match the totals already written in the header.
        if ($written !== $count) {
            throw new RuntimeException('Posteringerne ændrede sig under eksporten. Prøv igen.');
        }
        if (!empty($data['invoices']['sales']) || !empty($data['invoices']['purchases']) || $data['payments'] || $data['stockMovements']) {
            $source = $this->node($root, 'SourceDocuments');
            $this->invoices($source, $data);
            $this->payments($source, $data);
            $this->stockMovements($source, $data);
        }
        while ($this->stack) {
            $this->writer->endElement();
            array_pop($this->stack);
        }
        $this->writer->endDocument();
        $this->writer->flush();
    }

    /**
     * Journals as built by SaftFinancialData: an array of journals with their transactions, or a
     * replay callable yielding [journal, transaction] pairs in journal order.
     *
     * @param array<string,array>|Closure $journals
     * @return Generator<int,array{0:array{id:string,description:string},1:array<string,mixed>|null}> A null transaction marks an empty journal.
     */
    private static function journalTransactions($journals): Generator
    {
        if ($journals instanceof Closure) {
            $any = false;
            foreach ($journals() as $pair) {
                $any = true;
                yield $pair;
            }
            if (!$any) {
                yield [SaftFinancialData::EMPTY_JOURNAL, null];
            }
            return;
        }
        foreach ($journals as $journal) {
            if (!$journal['transactions']) {
                yield [$journal, null];
            }
            foreach ($journal['transactions'] as $transaction) {
                yield [$journal, $transaction];
            }
        }
    }

    /** @param array<string,mixed> $transaction @return void */
    private function transaction(SaftFinancialXmlElement $journal, array $transaction): void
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
        foreach (['customer' => 'CustomerID', 'supplier' => 'SupplierID'] as $field => $element) {
            $ids = array_unique(array_diff(array_column($transaction['lines'], $field), ['']));
            if (count($ids) === 1) {
                $this->node($node, $element, reset($ids));
            }
        }
        foreach ($transaction['lines'] as $line) {
            $this->node($node, 'SystemID', $line['id']);
        }
        foreach ($transaction['lines'] as $line) {
            $child = $this->node($node, 'Line');
            $this->fields($child, ['RecordID' => $line['id'], 'AccountID' => $line['account']]);
            foreach ($line['analyses'] as $analysis) {
                $a = $this->node($child, 'Analysis');
                $this->fields($a, ['AnalysisType' => $analysis['type'], 'AnalysisID' => $analysis['type'] . ':' . $analysis['id']]);
                $this->amount($a, 'AnalysisAmount', abs($line['debit'] - $line['credit']), $line);
            }
            // A mixed-date cash voucher keeps each posted line date.
            if (($line['date'] ?? $transaction['date']) !== $transaction['date']) {
                $this->node($child, 'ValueDate', $line['date']);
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
                $this->standardTax($t, $tax['standard']);
                $this->fields($t, ['Country' => $tax['country'], 'TaxPercentage' => $tax['rate']]);
                $this->amount($t, 'TaxAmount', abs($tax['amount']), $line);
            }
        }
    }

    /** @param array<string,mixed> $data @return void */
    private function invoices(SaftFinancialXmlElement $source, array $data): void
    {
        foreach (['sales' => 'SalesInvoices', 'purchases' => 'PurchaseInvoices'] as $key => $name) {
            $invoices = $data['invoices'][$key];
            if (!$invoices) {
                continue;
            }
            $totals = ['D' => 0, 'C' => 0];
            foreach ($invoices as $invoice) {
                foreach ($invoice['lines'] as $line) {
                    $totals[$line['side']] += $line['amount'];
                }
            }
            $collection = $this->node($source, $name);
            $this->fields($collection, ['NumberOfEntries' => count($invoices), 'TotalDebit' => self::money($totals['D']), 'TotalCredit' => self::money($totals['C'])]);
            foreach ($invoices as $invoice) {
                $partyType = $invoice['sale'] ? 'Customer' : 'Supplier';
                if (!isset($data[$invoice['sale'] ? 'customers' : 'suppliers'][$invoice['party']])) {
                    throw new RuntimeException('Faktura ' . $invoice['id'] . ' henviser til manglende debitor/kreditor.');
                }
                $node = $this->node($collection, 'Invoice');
                $this->node($node, 'InvoiceNo', $invoice['number']);
                $party = $this->node($node, $partyType . 'Info');
                $this->node($party, $partyType . 'ID', $invoice['party']);
                $address = $this->node($party, 'BillingAddress');
                $this->node($address, 'StreetName', $invoice['address']['street']);
                $this->optional($address, 'AdditionalAddressDetail', $invoice['address']['detail']);
                $this->fields($address, ['City' => $invoice['address']['city'], 'PostalCode' => $invoice['address']['postal'], 'Country' => $invoice['address']['country']]);
                $this->optional($node, 'AccountID', $invoice['account']);
                $this->fields($node, ['Period' => (int) substr($invoice['date'], 5, 2), 'PeriodYear' => substr($invoice['date'], 0, 4), 'InvoiceDate' => $invoice['date'], 'InvoiceType' => $invoice['type']]);
                if ($invoice['shipping']) {
                    $shipping = $this->node($node, 'ShipTo');
                    $this->optional($shipping, 'DeliveryDate', $invoice['shipping']['date']);
                    $shippingAddress = $this->node($shipping, 'Address');
                    foreach (['street' => 'StreetName', 'detail' => 'AdditionalAddressDetail', 'city' => 'City', 'postal' => 'PostalCode', 'country' => 'Country'] as $field => $element) {
                        $this->optional($shippingAddress, $element, $invoice['shipping'][$field]);
                    }
                }
                $this->optional($node, 'PaymentTerms', $invoice['terms']);
                $this->optional($node, 'SourceID', $invoice['source']);
                $this->fields($node, ['GLPostingDate' => $invoice['postingDate'], 'SystemID' => $invoice['id'], 'TransactionID' => $invoice['transaction']]);
                foreach ($invoice['lines'] as $line) {
                    if (!isset($data['accounts'][$line['account']]) || ($line['product'] !== '' && !isset($data['products'][$line['product']]))) {
                        throw new RuntimeException('Fakturalinje ' . $line['id'] . ' henviser til manglende konto/vare.');
                    }
                    $child = $this->node($node, 'Line');
                    $this->fields($child, ['LineNumber' => $line['id'], 'AccountID' => $line['account']]);
                    if ($line['orderNumber'] !== '' || $line['orderDate'] !== '') {
                        $reference = $this->node($child, 'OrderReferences');
                        $this->optional($reference, 'OriginatingON', $line['orderNumber']);
                        $this->optional($reference, 'OrderDate', $line['orderDate']);
                    }
                    $this->node($child, 'GoodsServicesID', $line['kind']);
                    $this->optional($child, 'ProductCode', $line['product']);
                    if ($line['product'] !== '') {
                        $this->node($child, 'ProductDescription', $line['description']);
                    }
                    $this->node($child, 'Quantity', $line['quantity']);
                    $this->optional($child, 'InvoiceUOM', $line['unit']);
                    $this->node($child, 'UnitPrice', self::money($line['price']));
                    if ($line['creditReference'] !== '') {
                        $this->node($this->node($this->node($child, 'References'), 'CreditNote'), 'Reference', $line['creditReference']);
                    }
                    $this->node($child, 'Description', $line['description']);
                    $this->amount($child, 'InvoiceLineAmount', $line['amount'], $invoice, $line['currencyAmount']);
                    $this->node($child, 'DebitCreditIndicator', $line['side']);
                    $this->invoiceTax($child, 'TaxInformation', $line['tax'] + ['base' => $line['amount']], $invoice, $data['taxes']);
                }
                $totalsNode = $this->node($node, 'DocumentTotals');
                foreach ($invoice['taxTotals'] as $tax) {
                    $this->invoiceTax($totalsNode, 'TaxInformationTotals', $tax, $invoice, $data['taxes']);
                }
                $this->fields($totalsNode, ['NetTotal' => self::money(abs($invoice['net'])), 'GrossTotal' => self::money(abs($invoice['gross']))]);
            }
        }
    }

    /** @param array<string,mixed> $tax @param array<string,mixed> $invoice @param array<string,array> $taxes @return void */
    private function invoiceTax(SaftFinancialXmlElement $parent, string $name, array $tax, array $invoice, array $taxes): void
    {
        if (!isset($taxes[$tax['id']])) {
            throw new RuntimeException('Faktura ' . $invoice['id'] . ' henviser til manglende momskode.');
        }
        $node = $this->node($parent, $name);
        $this->fields($node, ['TaxType' => 'VAT', 'TaxCode' => $tax['id']]);
        $this->standardTax($node, $tax['standard']);
        $this->fields($node, ['Country' => $tax['country'], 'TaxPercentage' => $tax['rate']]);
        if (isset($tax['base'])) {
            $this->node($node, 'TaxBase', self::money($tax['base']));
        }
        $this->amount($node, 'TaxAmount', $tax['amount'], $invoice, $tax['currencyAmount']);
    }

    /** @return void */
    private function standardTax(SaftFinancialXmlElement $node, string $code): void
    {
        if ($code !== '') {
            $this->node($node, 'StandardTaxCode', $code);
            $this->node($node, 'StandardTaxCodeDescription', SaftFinancialMapping::codes()[$code][0]);
        }
    }

    /** @param array<string,mixed> $data @return void */
    private function stockMovements(SaftFinancialXmlElement $source, array $data): void
    {
        if (!$data['stockMovements']) {
            return;
        }
        $received = $issued = 0;
        foreach ($data['stockMovements'] as $movement) {
            if ($movement['type'] === 'Receipt') {
                $received += $movement['quantity'];
            } else {
                $issued += $movement['quantity'];
            }
        }
        $collection = $this->node($source, 'MovementOfGoods');
        $this->fields($collection, ['NumberOfMovementLines' => count($data['stockMovements']), 'TotalQuantityReceived' => SaftFinancialInventory::quantity($received), 'TotalQuantityIssued' => SaftFinancialInventory::quantity($issued)]);
        foreach ($data['stockMovements'] as $movement) {
            if (!isset($data['stock'][$movement['stock']]) || !isset($data['products'][$movement['product']])) {
                throw new RuntimeException('Lagerbevægelse ' . $movement['id'] . ' henviser til manglende vare/lagerkonto.');
            }
            $node = $this->node($collection, 'StockMovement');
            $this->fields($node, ['MovementReference' => $movement['id'], 'MovementDate' => $movement['date'], 'MovementType' => $movement['type'], 'SystemID' => $movement['id']]);
            $line = $this->node($node, 'Line');
            $this->fields($line, ['LineNumber' => $movement['id'], 'ProductCode' => $movement['product'], 'StockAccountNo' => $movement['stock'], 'Quantity' => SaftFinancialInventory::quantity($movement['quantity'])]);
            $this->optional($line, 'UnitOfMeasure', $movement['unit']);
            $this->node($line, 'MovementSubType', $movement['subtype']);
        }
    }

    /** @param array<string,mixed> $data @return void */
    private function payments(SaftFinancialXmlElement $source, array $data): void
    {
        if (!$data['payments']) {
            return;
        }
        $totals = ['D' => 0, 'C' => 0];
        foreach ($data['payments'] as $payment) {
            foreach ($payment['lines'] as $line) {
                $totals[$line['side']] += $line['amount'];
            }
        }
        $collection = $this->node($source, 'Payments');
        $this->fields($collection, ['NumberOfEntries' => count($data['payments']), 'TotalDebit' => self::money($totals['D']), 'TotalCredit' => self::money($totals['C'])]);
        foreach ($data['payments'] as $payment) {
            if ($payment['customer'] !== '' && !isset($data['customers'][$payment['customer']])) {
                throw new RuntimeException('POS-betaling ' . $payment['id'] . ' henviser til manglende debitor.');
            }
            $node = $this->node($collection, 'Payment');
            $this->fields($node, ['PaymentRefNo' => $payment['id'], 'Period' => (int) substr($payment['date'], 5, 2), 'PeriodYear' => substr($payment['date'], 0, 4)]);
            $this->optional($node, 'TransactionID', $payment['transaction']);
            $this->fields($node, ['TransactionDate' => $payment['date'], 'PaymentMethod' => $payment['method'] ?? 'POS', 'Description' => $payment['description'] ?? 'POS-kvittering ' . $payment['document'], 'SystemID' => $payment['id']]);
            $this->optional($node, 'SourceID', $payment['source']);
            foreach ($payment['lines'] as $line) {
                $child = $this->node($node, 'Line');
                $this->node($child, 'LineNumber', $line['id']);
                $this->optional($child, 'SourceDocumentID', $payment['document']);
                $this->optional($child, 'AccountID', $payment['account'] ?? '');
                $this->optional($child, 'CustomerID', $payment['customer']);
                $this->optional($child, 'SupplierID', $payment['supplier'] ?? '');
                $this->fields($child, ['Description' => $line['description'], 'DebitCreditIndicator' => $line['side'] === 'D' ? 'Debit' : 'Credit']);
                $this->amount($child, 'PaymentLineAmount', $line['amount'], $line, $line['currencyAmount']);
            }
        }
    }

    /** @param array<string,mixed> $company @return void */
    private function company(SaftFinancialXmlElement $node, array $company, bool $header): void
    {
        if ($company['registration'] !== '') {
            $this->node($node, $company['country'] === 'DK' && preg_match('/^[1-9][0-9]{7}$/D', $company['registration']) ? 'CVR' : 'RegistrationNumber', $company['registration']);
        } elseif ($header) {
            throw new RuntimeException('Firmaets CVR-/registreringsnummer mangler.');
        }
        if (!$header) {
            $this->optional($node, 'EntityType', $company['entity'] ?? '');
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
    private function balance(SaftFinancialXmlElement $node, string $prefix, int $amount): void
    {
        $this->node($node, $prefix . ($amount < 0 ? 'CreditBalance' : 'DebitBalance'), self::money(abs($amount)));
    }

    /** @param array{currency:string,rate:float} $currency @return void */
    private function amount(SaftFinancialXmlElement $parent, string $name, int $amount, array $currency, ?int $currencyAmount = null): void
    {
        if ($currency['rate'] <= 0) {
            throw new RuntimeException('Valutakursen skal være positiv.');
        }
        $node = $this->node($parent, $name);
        $this->fields($node, [
            'Amount' => self::money($amount), 'CurrencyCode' => $currency['currency'],
            'CurrencyAmount' => self::money($currencyAmount ?? (int) round($amount / $currency['rate'])),
            'ExchangeRate' => number_format($currency['rate'], 8, '.', ''),
        ]);
    }

    /** @param array<string,scalar> $values @return void */
    private function fields(SaftFinancialXmlElement $parent, array $values): void
    {
        foreach ($values as $name => $value) {
            $this->node($parent, $name, (string) $value);
        }
    }

    /** @return void */
    private function optional(SaftFinancialXmlElement $parent, string $name, string $value): void
    {
        if ($value !== '') {
            $this->node($parent, $name, $value);
        }
    }

    /** @return SaftFinancialXmlElement XMLWriter escapes text; only the currently open ancestors are retained. */
    private function node(SaftFinancialXmlElement $parent, string $name, ?string $value = null): SaftFinancialXmlElement
    {
        while ($this->stack && end($this->stack) !== $parent) {
            $this->writer->endElement();
            array_pop($this->stack);
        }
        if (!$this->stack) {
            throw new LogicException('SAF-T XML parent has already been closed.');
        }
        $node = new SaftFinancialXmlElement();
        $this->writer->startElement($name);
        if ($value !== null) {
            if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                throw new RuntimeException('Ugyldige tegn i ' . $name . '.');
            }
            $this->writer->text($value);
            $this->writer->endElement();
        } else {
            $this->stack[] = $node;
        }
        return $node;
    }

    /** @return void Validate incrementally, before any download headers or file bytes are sent. */
    public static function validateFile(string $path): void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();
        try {
            if (!$reader->open($path, null, LIBXML_NONET) || !$reader->setSchema(__DIR__ . '/Danish_SAF-T_Financial_Schema_v_2_1.xsd')) {
                throw new RuntimeException('SAF-T kunne ikke starte XML-valideringen.');
            }
            while ($reader->read()) {
                if (libxml_get_last_error() !== false) {
                    break;
                }
            }
            if (!$reader->isValid() || libxml_get_last_error() !== false) {
                $errors = array_map(static fn($error) => trim($error->message), libxml_get_errors());
                throw new RuntimeException('SAF-T 2.1-validering fejlede: ' . implode(' ', array_slice($errors, 0, 8)));
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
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
