<?php
// --- includes/saftImport/SaftReader.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Implement streaming Danish SAF-T 1.0/2.0/2.1 reader with XSD validation.
// 20261129 CL/LH Stream individual Transaction Line elements without expanding whole Transactions into DOM so RSS stays flat on 100k-line single transactions.
// 20261212 CDX/AST Report the non-empty sections the import does not read (not_imported) instead of dropping them silently.

require_once __DIR__ . '/SaftValidationException.php';

/**
 * Streaming reader and XSD validator for Danish SAF-T Financial XML files (versions 1.0, 2.0, 2.1).
 *
 * Uses PHP's XMLReader to:
 * 1. Detect the root namespace and AuditFileVersion without loading the document into memory.
 * 2. Stream-validate the full XML file against the matching ERST XSD schema.
 * 3. Stream Header, MasterFiles (accounts, customers, suppliers, tax codes) and GeneralLedgerEntries
 *    (journals, transactions and individual lines) one small leaf subtree at a time so total process
 *    memory stays flat even on a single 100k-line transaction.
 */
final class SaftReader
{
    public const SAFT_NAMESPACE = 'urn:StandardAuditFile-Taxation-Financial:DK';

    public const DEFAULT_MAX_ERRORS = 10;

    /** @var array<string, string> */
    private const SCHEMA_FILES = array(
        '1.0' => 'Danish_SAF-T_Financial_Schema_v_1_0.xsd',
        '2.0' => 'Danish_SAF-T_Financial_Schema_v_2_0.xsd',
        '2.1' => 'Danish_SAF-T_Financial_Schema_v_2_1.xsd',
    );

    /** @var array<string, bool> */
    private const SKIPPED_PATHS = array(
        'AuditFile/MasterFiles/Taxonomies' => true,
        'AuditFile/MasterFiles/UOMTable' => true,
        'AuditFile/MasterFiles/AnalysisTypeTable' => true,
        'AuditFile/MasterFiles/Products' => true,
        'AuditFile/MasterFiles/PhysicalStock' => true,
        'AuditFile/MasterFiles/Owners' => true,
        'AuditFile/MasterFiles/Assets' => true,
        'AuditFile/SourceDocuments' => true,
    );

    private string $xsdDirectory;

    /**
     * @param string|null $xsdDirectory Optional override for the directory holding the ERST XSD files.
     */
    public function __construct(?string $xsdDirectory = null)
    {
        $this->xsdDirectory = $xsdDirectory !== null ? rtrim($xsdDirectory, '/\\') : (__DIR__ . '/xsd');
    }

    /**
     * List the Danish SAF-T versions supported by this reader.
     *
     * @return list<string>
     */
    public static function supportedVersions(): array
    {
        return array_keys(self::SCHEMA_FILES);
    }

    /**
     * Resolve the local XSD file path for a SAF-T version, or null if unsupported.
     */
    public function schemaPathForVersion(string $version): ?string
    {
        if (!isset(self::SCHEMA_FILES[$version])) {
            return null;
        }
        return $this->xsdDirectory . '/' . self::SCHEMA_FILES[$version];
    }

    /**
     * Inspect the root element, namespace, and Header/AuditFileVersion without reading the whole file.
     *
     * @return array{
     *   valid: bool,           True when the file has the expected root, namespace, and supported version.
     *   version: string|null,  Detected AuditFileVersion text, or null if missing/unreadable.
     *   namespace: string|null, Root element namespace URI, or null if unreadable.
     *   schema: string|null,   Resolved XSD path when version is supported, else null.
     *   errors: list<array{
     *     line: int,
     *     column: int,
     *     code: int,
     *     message: string,
     *   }>,
     * }
     */
    public function detectVersion(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return $this->detectionFailure(
                null,
                null,
                sprintf('SAF-T file does not exist or is not readable: %s', $filePath)
            );
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();

        try {
            if (!$reader->open($filePath, null, LIBXML_NONET | LIBXML_COMPACT)) {
                return $this->detectionFailure(
                    null,
                    null,
                    $this->formatFirstLibxmlOrFallback('Unable to open SAF-T XML file.')
                );
            }

            $rootSeen = false;
            $namespace = null;
            $version = null;
            $path = array();

            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    return $this->detectionFailure(
                        null,
                        $namespace,
                        'XML DOCTYPE declarations are not permitted in SAF-T files.'
                    );
                }

                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                $depth = $reader->depth;
                $path = array_slice($path, 0, $depth);
                $path[$depth] = $reader->localName;

                if (!$rootSeen) {
                    $rootSeen = true;
                    $namespace = $reader->namespaceURI !== '' ? $reader->namespaceURI : null;

                    if ($reader->localName !== 'AuditFile') {
                        return $this->detectionFailure(
                            null,
                            $namespace,
                            sprintf('Unexpected root element <%s>; expected <AuditFile>.', $reader->localName)
                        );
                    }
                    if ($namespace !== self::SAFT_NAMESPACE) {
                        return $this->detectionFailure(
                            null,
                            $namespace,
                            sprintf(
                                'Unsupported SAF-T namespace "%s"; expected "%s".',
                                $namespace ?? '(none)',
                                self::SAFT_NAMESPACE
                            )
                        );
                    }
                    continue;
                }

                if ($reader->namespaceURI !== self::SAFT_NAMESPACE) {
                    continue;
                }

                $fullPath = implode('/', $path);
                if ($fullPath === 'AuditFile/Header/AuditFileVersion') {
                    $version = trim($reader->readString());
                    break;
                }
                if ($depth === 1 && $reader->localName !== 'Header') {
                    break;
                }
            }

            $xmlErrors = $this->collectLibxmlErrors(self::DEFAULT_MAX_ERRORS);
            if ($xmlErrors['total'] > 0 && $version === null) {
                return array(
                    'valid' => false,
                    'version' => null,
                    'namespace' => $namespace,
                    'schema' => null,
                    'errors' => $xmlErrors['errors'],
                );
            }

            if (!$rootSeen) {
                return $this->detectionFailure(null, null, 'Empty or invalid XML file: no root element found.');
            }

            if ($version === null || $version === '') {
                return $this->detectionFailure(
                    null,
                    $namespace,
                    'Missing required Header/AuditFileVersion element.'
                );
            }

            $schemaPath = $this->schemaPathForVersion($version);
            if ($schemaPath === null) {
                return $this->detectionFailure(
                    $version,
                    $namespace,
                    sprintf(
                        'Unsupported Danish SAF-T version "%s"; supported versions are: %s.',
                        $version,
                        implode(', ', self::supportedVersions())
                    )
                );
            }

            if (!is_file($schemaPath) || !is_readable($schemaPath)) {
                return $this->detectionFailure(
                    $version,
                    $namespace,
                    sprintf('XSD schema file for SAF-T %s is missing: %s', $version, $schemaPath)
                );
            }

            return array(
                'valid' => true,
                'version' => $version,
                'namespace' => $namespace,
                'schema' => $schemaPath,
                'errors' => array(),
            );
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    /**
     * Detect the SAF-T version and stream-validate the entire XML file against its matching XSD.
     *
     * @param string $filePath Path to the SAF-T XML file.
     * @param int $maxErrors Maximum number of validation errors to return (default 10).
     *
     * @return array{
     *   valid: bool,            True only when version detection and full XSD validation pass.
     *   version: string|null,   Detected SAF-T version ('1.0', '2.0', '2.1'), or null.
     *   namespace: string|null, Root element namespace URI, or null.
     *   schema: string|null,    Absolute path to the XSD used for validation, or null.
     *   errors: list<array{
     *     line: int,
     *     column: int,
     *     code: int,
     *     message: string,
     *   }>,
     *   total_errors: int,      Total number of errors observed before capping.
     * }
     */
    public function validate(string $filePath, int $maxErrors = self::DEFAULT_MAX_ERRORS): array
    {
        $maxErrors = max(1, $maxErrors);
        $detected = $this->detectVersion($filePath);
        if (!$detected['valid']) {
            return array(
                'valid' => false,
                'version' => $detected['version'],
                'namespace' => $detected['namespace'],
                'schema' => $detected['schema'],
                'errors' => array_slice($detected['errors'], 0, $maxErrors),
                'total_errors' => count($detected['errors']),
            );
        }

        $schemaPath = (string) $detected['schema'];
        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();

        try {
            if (!$reader->open($filePath, null, LIBXML_NONET | LIBXML_COMPACT)) {
                $err = $this->makeError(0, 0, 0, $this->formatFirstLibxmlOrFallback('Unable to open SAF-T XML file.'));
                return array(
                    'valid' => false,
                    'version' => $detected['version'],
                    'namespace' => $detected['namespace'],
                    'schema' => $schemaPath,
                    'errors' => array($err),
                    'total_errors' => 1,
                );
            }

            if (!$reader->setSchema($schemaPath)) {
                $collected = $this->collectLibxmlErrors($maxErrors);
                $errors = $collected['errors'];
                if ($errors === array()) {
                    $errors[] = $this->makeError(0, 0, 0, sprintf('Failed to load XSD schema: %s', $schemaPath));
                }
                return array(
                    'valid' => false,
                    'version' => $detected['version'],
                    'namespace' => $detected['namespace'],
                    'schema' => $schemaPath,
                    'errors' => $errors,
                    'total_errors' => max(count($errors), $collected['total']),
                );
            }

            $allNodesValid = true;
            $doctypeFound = false;
            $errors = array();
            $totalErrors = 0;
            $errorScanCap = max($maxErrors, 100);

            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    $doctypeFound = true;
                    break;
                }
                if (!$reader->isValid()) {
                    $allNodesValid = false;
                }
                if (libxml_get_last_error() !== false) {
                    $batch = $this->collectLibxmlErrors(max(0, $maxErrors - count($errors)));
                    foreach ($batch['errors'] as $batchError) {
                        $errors[] = $batchError;
                    }
                    $totalErrors += $batch['total'];
                    if ($totalErrors >= $errorScanCap) {
                        break;
                    }
                }
            }

            if ($doctypeFound) {
                $err = $this->makeError(0, 0, 0, 'XML DOCTYPE declarations are not permitted in SAF-T files.');
                return array(
                    'valid' => false,
                    'version' => $detected['version'],
                    'namespace' => $detected['namespace'],
                    'schema' => $schemaPath,
                    'errors' => array($err),
                    'total_errors' => 1,
                );
            }

            $remaining = $this->collectLibxmlErrors(max(0, $maxErrors - count($errors)));
            foreach ($remaining['errors'] as $batchError) {
                $errors[] = $batchError;
            }
            $totalErrors += $remaining['total'];

            if ($totalErrors > 0 || !$allNodesValid) {
                if ($errors === array()) {
                    $errors[] = $this->makeError(0, 0, 0, 'SAF-T XML document failed XSD validation.');
                }
                return array(
                    'valid' => false,
                    'version' => $detected['version'],
                    'namespace' => $detected['namespace'],
                    'schema' => $schemaPath,
                    'errors' => $errors,
                    'total_errors' => max(count($errors), $totalErrors),
                );
            }

            return array(
                'valid' => true,
                'version' => $detected['version'],
                'namespace' => $detected['namespace'],
                'schema' => $schemaPath,
                'errors' => array(),
                'total_errors' => 0,
            );
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    /**
     * Stream SAF-T records one at a time as a Generator without ever expanding a full Transaction into DOM.
     *
     * Yields associative arrays of shape `['type' => string, 'data' => array<string, mixed>]` with types:
     * - 'header'              AuditFile/Header (company, selection_criteria, metadata)
     * - 'accounts_meta'       AuditFile/MasterFiles/GeneralLedgerAccounts metadata
     * - 'account'             AuditFile/MasterFiles/GeneralLedgerAccounts/Account
     * - 'customer'            AuditFile/MasterFiles/Customers/Customer
     * - 'supplier'            AuditFile/MasterFiles/Suppliers/Supplier
     * - 'tax_code'            AuditFile/MasterFiles/TaxTable/TaxTableEntry/TaxCodeDetails (with parent TaxType)
     * - 'general_ledger_meta' AuditFile/GeneralLedgerEntries summary (NumberOfEntries, TotalDebit, TotalCredit)
     * - 'journal'             AuditFile/GeneralLedgerEntries/Journal metadata (emitted once before its transactions)
     * - 'transaction_start'   Transaction header metadata (with parent journal metadata), emitted before its lines
     * - 'transaction_line'    One Line element (expanded individually) with parent transaction metadata
     * - 'transaction_end'     Closing summary for the transaction (`transaction` header + `line_count`)
     * - 'not_imported'        A non-empty section the import does not read (SKIPPED_PATHS), e.g. SourceDocuments
     *
     * @param string $filePath Path to the SAF-T XML file.
     * @param bool $validateFirst Validate against the matching XSD before streaming (default true).
     * @param int $maxErrors Maximum errors to include if validation fails.
     *
     * @return Generator<int, array{type: string, data: array<string, mixed>}>
     * @throws SaftValidationException When validation or version detection fails.
     */
    public function iterate(
        string $filePath,
        bool $validateFirst = true,
        int $maxErrors = self::DEFAULT_MAX_ERRORS
    ): Generator {
        if ($validateFirst) {
            $validation = $this->validate($filePath, $maxErrors);
            if (!$validation['valid']) {
                throw new SaftValidationException(
                    $this->buildValidationMessage($validation['errors'], $validation['total_errors']),
                    $validation['errors'],
                    $validation['total_errors'],
                    $validation['version']
                );
            }
            $version = (string) $validation['version'];
        } else {
            $detected = $this->detectVersion($filePath);
            if (!$detected['valid']) {
                throw new SaftValidationException(
                    $this->buildValidationMessage($detected['errors'], count($detected['errors'])),
                    $detected['errors'],
                    count($detected['errors']),
                    $detected['version']
                );
            }
            $version = (string) $detected['version'];
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();

        try {
            if (!$reader->open($filePath, null, LIBXML_NONET | LIBXML_COMPACT)) {
                $err = $this->makeError(0, 0, 0, $this->formatFirstLibxmlOrFallback('Unable to open SAF-T XML file.'));
                throw new SaftValidationException($err['message'], array($err), 1, $version);
            }

            $path = array();

            $accountsMeta = array(
                'name_of_standard_account' => null,
                'version_of_standard_account' => null,
            );
            $accountsMetaEmitted = false;

            $gleMeta = array(
                'number_of_entries' => null,
                'total_debit' => null,
                'total_credit' => null,
            );
            $gleMetaEmitted = false;

            $currentJournal = array(
                'journal_id' => '',
                'description' => '',
                'type' => '',
            );
            $journalEmitted = false;

            $currentTx = null;
            $txStarted = false;
            $txLineCount = 0;

            $hasNode = $reader->read();
            while ($hasNode) {
                $nodeType = $reader->nodeType;
                $depth = $reader->depth;

                if ($nodeType === XMLReader::DOC_TYPE) {
                    $err = $this->makeError(0, 0, 0, 'XML DOCTYPE declarations are not permitted in SAF-T files.');
                    throw new SaftValidationException($err['message'], array($err), 1, $version);
                }

                if ($nodeType === XMLReader::END_ELEMENT) {
                    $path = array_slice($path, 0, $depth + 1);
                    $endPath = implode('/', $path);

                    if ($endPath === 'AuditFile/MasterFiles/GeneralLedgerAccounts' && !$accountsMetaEmitted) {
                        $accountsMetaEmitted = true;
                        yield array('type' => 'accounts_meta', 'data' => $accountsMeta);
                    } elseif ($endPath === 'AuditFile/GeneralLedgerEntries' && !$gleMetaEmitted) {
                        $gleMetaEmitted = true;
                        yield array('type' => 'general_ledger_meta', 'data' => $gleMeta);
                    } elseif ($endPath === 'AuditFile/GeneralLedgerEntries/Journal' && !$journalEmitted) {
                        $journalEmitted = true;
                        yield array('type' => 'journal', 'data' => $currentJournal);
                    } elseif ($endPath === 'AuditFile/GeneralLedgerEntries/Journal/Transaction' && $currentTx !== null) {
                        if (!$txStarted) {
                            $txStarted = true;
                            yield array('type' => 'transaction_start', 'data' => $currentTx);
                        }
                        yield array(
                            'type' => 'transaction_end',
                            'data' => array(
                                'transaction' => $currentTx,
                                'line_count' => $txLineCount,
                            ),
                        );
                        $currentTx = null;
                        $txStarted = false;
                        $txLineCount = 0;
                    }

                    $path = array_slice($path, 0, $depth);
                    $hasNode = $reader->read();
                    continue;
                }

                if ($nodeType !== XMLReader::ELEMENT) {
                    $hasNode = $reader->read();
                    continue;
                }

                $path = array_slice($path, 0, $depth);
                $path[$depth] = $reader->localName;
                $fullPath = implode('/', $path);
                $isEmpty = $reader->isEmptyElement;

                if ($reader->namespaceURI !== self::SAFT_NAMESPACE) {
                    $hasNode = $reader->next();
                    continue;
                }

                if (isset(self::SKIPPED_PATHS[$fullPath])) {
                    if (!$isEmpty) {
                        yield array('type' => 'not_imported', 'data' => array('section' => $fullPath));
                    }
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/Header') {
                    $header = $this->expandAndParse($reader, function (DOMElement $node) use ($version): array {
                        return $this->parseHeaderElement($node, $version);
                    });
                    if ($header !== null) {
                        yield array('type' => 'header', 'data' => $header);
                    }
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/GeneralLedgerAccounts') {
                    $accountsMeta = array(
                        'name_of_standard_account' => null,
                        'version_of_standard_account' => null,
                    );
                    $accountsMetaEmitted = false;
                    if ($isEmpty) {
                        $accountsMetaEmitted = true;
                        yield array('type' => 'accounts_meta', 'data' => $accountsMeta);
                    }
                    $hasNode = $reader->read();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/GeneralLedgerAccounts/NameOfStandardAccount') {
                    $accountsMeta['name_of_standard_account'] = $this->nullableTrim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/GeneralLedgerAccounts/VersionOfStandardAccount') {
                    $accountsMeta['version_of_standard_account'] = $this->nullableTrim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/GeneralLedgerAccounts/Account') {
                    if (!$accountsMetaEmitted) {
                        $accountsMetaEmitted = true;
                        yield array('type' => 'accounts_meta', 'data' => $accountsMeta);
                    }
                    $account = $this->expandAndParse($reader, function (DOMElement $node): array {
                        return $this->parseAccountElement($node);
                    });
                    if ($account !== null) {
                        yield array('type' => 'account', 'data' => $account);
                    }
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/Customers/Customer') {
                    $customer = $this->expandAndParse($reader, function (DOMElement $node) use ($version): array {
                        return $this->parsePartyElement($node, 'customer_id', 'CustomerID', $version);
                    });
                    if ($customer !== null) {
                        yield array('type' => 'customer', 'data' => $customer);
                    }
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/Suppliers/Supplier') {
                    $supplier = $this->expandAndParse($reader, function (DOMElement $node) use ($version): array {
                        return $this->parsePartyElement($node, 'supplier_id', 'SupplierID', $version);
                    });
                    if ($supplier !== null) {
                        yield array('type' => 'supplier', 'data' => $supplier);
                    }
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/MasterFiles/TaxTable/TaxTableEntry') {
                    $taxCodes = $this->expandAndParse($reader, function (DOMElement $node): array {
                        return $this->parseTaxTableEntryElement($node);
                    });
                    if ($taxCodes !== null) {
                        foreach ($taxCodes as $taxCode) {
                            yield array('type' => 'tax_code', 'data' => $taxCode);
                        }
                    }
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries') {
                    $gleMeta = array(
                        'number_of_entries' => null,
                        'total_debit' => null,
                        'total_credit' => null,
                    );
                    $gleMetaEmitted = false;
                    if ($isEmpty) {
                        $gleMetaEmitted = true;
                        yield array('type' => 'general_ledger_meta', 'data' => $gleMeta);
                    }
                    $hasNode = $reader->read();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/NumberOfEntries') {
                    $rawCount = trim($reader->readString());
                    $gleMeta['number_of_entries'] = $rawCount !== '' ? (int) $rawCount : null;
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/TotalDebit') {
                    $gleMeta['total_debit'] = $this->nullableTrim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/TotalCredit') {
                    $gleMeta['total_credit'] = $this->nullableTrim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/Journal') {
                    if (!$gleMetaEmitted) {
                        $gleMetaEmitted = true;
                        yield array('type' => 'general_ledger_meta', 'data' => $gleMeta);
                    }
                    $currentJournal = array(
                        'journal_id' => '',
                        'description' => '',
                        'type' => '',
                    );
                    $journalEmitted = false;
                    if ($isEmpty) {
                        $journalEmitted = true;
                        yield array('type' => 'journal', 'data' => $currentJournal);
                    }
                    $hasNode = $reader->read();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/Journal/JournalID') {
                    $currentJournal['journal_id'] = trim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/Journal/Description') {
                    $currentJournal['description'] = trim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/Journal/Type') {
                    $currentJournal['type'] = trim($reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                if ($fullPath === 'AuditFile/GeneralLedgerEntries/Journal/Transaction') {
                    if (!$journalEmitted) {
                        $journalEmitted = true;
                        yield array('type' => 'journal', 'data' => $currentJournal);
                    }
                    $currentTx = $this->emptyTransactionHeader($currentJournal);
                    $txStarted = false;
                    $txLineCount = 0;
                    if ($isEmpty) {
                        $txStarted = true;
                        yield array('type' => 'transaction_start', 'data' => $currentTx);
                        yield array('type' => 'transaction_end', 'data' => array('transaction' => $currentTx, 'line_count' => 0));
                        $currentTx = null;
                        $txStarted = false;
                    }
                    $hasNode = $reader->read();
                    continue;
                }

                if ($currentTx !== null && $depth === 4 && str_starts_with($fullPath, 'AuditFile/GeneralLedgerEntries/Journal/Transaction/')) {
                    $childName = $reader->localName;
                    if ($childName === 'Line') {
                        if (!$txStarted) {
                            $txStarted = true;
                            yield array('type' => 'transaction_start', 'data' => $currentTx);
                        }
                        $line = $this->expandAndParse($reader, function (DOMElement $node): array {
                            return $this->parseLineElement($node);
                        });
                        if ($line !== null) {
                            $txLineCount++;
                            yield array(
                                'type' => 'transaction_line',
                                'data' => array(
                                    'transaction' => $currentTx,
                                    'line' => $line,
                                ),
                            );
                        }
                        $hasNode = $reader->next();
                        continue;
                    }

                    $this->readTransactionScalarChild($currentTx, $childName, $reader->readString());
                    $hasNode = $reader->next();
                    continue;
                }

                $hasNode = $reader->read();
            }

            $collected = $this->collectLibxmlErrors($maxErrors);
            if ($collected['total'] > 0) {
                throw new SaftValidationException(
                    $this->buildValidationMessage($collected['errors'], $collected['total']),
                    $collected['errors'],
                    $collected['total'],
                    $version
                );
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    /**
     * Stream a SAF-T file with optional per-record callbacks and return aggregate counts and metadata.
     *
     * Supported keys in `$handlers`:
     * - `onHeader`            callable(array): void
     * - `onAccountsMeta`      callable(array): void
     * - `onAccount`           callable(array): void
     * - `onCustomer`          callable(array): void
     * - `onSupplier`          callable(array): void
     * - `onTaxCode`           callable(array): void
     * - `onGeneralLedgerMeta` callable(array): void
     * - `onJournal`           callable(array): void
     * - `onTransactionStart`  callable(array): void              Streaming (no line buffering)
     * - `onTransactionLine`   callable(array, array): void       Streaming: ($line, $transactionHeader)
     * - `onTransactionEnd`    callable(array, int): void         Streaming: ($transactionHeader, $lineCount)
     * - `onTransaction`       callable(array): void              Convenience: buffers lines for one transaction
     *
     * @param string $filePath Path to the SAF-T XML file.
     * @param array<string, callable> $handlers Optional callbacks invoked as each record streams.
     * @param bool $validateFirst Validate against the matching XSD before streaming (default true).
     * @param int $maxErrors Maximum errors to include if validation fails.
     *
     * @return array{
     *   version: string,
     *   header: array<string, mixed>|null,
     *   accounts_meta: array{
     *     name_of_standard_account: string|null,
     *     version_of_standard_account: string|null,
     *   }|null,
     *   general_ledger_meta: array{
     *     number_of_entries: int|null,
     *     total_debit: string|null,
     *     total_credit: string|null,
     *   }|null,
     *   counts: array{
     *     accounts: int,
     *     customers: int,
     *     suppliers: int,
     *     tax_codes: int,
     *     journals: int,
     *     transactions: int,
     *     lines: int,
     *   },
     *   not_imported: list<string>,  Non-empty file sections the import does not read.
     * }
     * @throws SaftValidationException When validation or version detection fails.
     */
    public function stream(
        string $filePath,
        array $handlers = array(),
        bool $validateFirst = true,
        int $maxErrors = self::DEFAULT_MAX_ERRORS
    ): array {
        $header = null;
        $accountsMeta = null;
        $gleMeta = null;
        $counts = array(
            'accounts' => 0,
            'customers' => 0,
            'suppliers' => 0,
            'tax_codes' => 0,
            'journals' => 0,
            'transactions' => 0,
            'lines' => 0,
        );

        $notImported = array();
        $bufferTxLines = isset($handlers['onTransaction']);
        $bufferedLines = array();

        foreach ($this->iterate($filePath, $validateFirst, $maxErrors) as $event) {
            $type = $event['type'];
            $data = $event['data'];

            if ($type === 'header') {
                $header = $data;
                if (isset($handlers['onHeader'])) {
                    $handlers['onHeader']($data);
                }
            } elseif ($type === 'accounts_meta') {
                $accountsMeta = $data;
                if (isset($handlers['onAccountsMeta'])) {
                    $handlers['onAccountsMeta']($data);
                }
            } elseif ($type === 'account') {
                $counts['accounts']++;
                if (isset($handlers['onAccount'])) {
                    $handlers['onAccount']($data);
                }
            } elseif ($type === 'customer') {
                $counts['customers']++;
                if (isset($handlers['onCustomer'])) {
                    $handlers['onCustomer']($data);
                }
            } elseif ($type === 'supplier') {
                $counts['suppliers']++;
                if (isset($handlers['onSupplier'])) {
                    $handlers['onSupplier']($data);
                }
            } elseif ($type === 'tax_code') {
                $counts['tax_codes']++;
                if (isset($handlers['onTaxCode'])) {
                    $handlers['onTaxCode']($data);
                }
            } elseif ($type === 'general_ledger_meta') {
                $gleMeta = $data;
                if (isset($handlers['onGeneralLedgerMeta'])) {
                    $handlers['onGeneralLedgerMeta']($data);
                }
            } elseif ($type === 'journal') {
                $counts['journals']++;
                if (isset($handlers['onJournal'])) {
                    $handlers['onJournal']($data);
                }
            } elseif ($type === 'transaction_start') {
                $counts['transactions']++;
                $bufferedLines = array();
                if (isset($handlers['onTransactionStart'])) {
                    $handlers['onTransactionStart']($data);
                }
            } elseif ($type === 'transaction_line') {
                $counts['lines']++;
                if ($bufferTxLines) {
                    $bufferedLines[] = $data['line'];
                }
                if (isset($handlers['onTransactionLine'])) {
                    $handlers['onTransactionLine']($data['line'], $data['transaction']);
                }
            } elseif ($type === 'not_imported') {
                $notImported[$data['section']] = true;
            } elseif ($type === 'transaction_end') {
                if (isset($handlers['onTransactionEnd'])) {
                    $handlers['onTransactionEnd']($data['transaction'], (int) $data['line_count']);
                }
                if ($bufferTxLines) {
                    $txFull = $data['transaction'];
                    $txFull['lines'] = $bufferedLines;
                    $bufferedLines = array();
                    $handlers['onTransaction']($txFull);
                }
            }
        }

        $version = is_array($header) && isset($header['audit_file_version'])
            ? (string) $header['audit_file_version']
            : '';

        return array(
            'version' => $version,
            'header' => $header,
            'accounts_meta' => $accountsMeta,
            'general_ledger_meta' => $gleMeta,
            'counts' => $counts,
            'not_imported' => array_keys($notImported),
        );
    }

    /**
     * Convenience wrapper that validates and streams a SAF-T file, returning only metadata and counts.
     *
     * @return array{
     *   version: string,
     *   header: array<string, mixed>|null,
     *   accounts_meta: array{
     *     name_of_standard_account: string|null,
     *     version_of_standard_account: string|null,
     *   }|null,
     *   general_ledger_meta: array{
     *     number_of_entries: int|null,
     *     total_debit: string|null,
     *     total_credit: string|null,
     *   }|null,
     *   counts: array{
     *     accounts: int,
     *     customers: int,
     *     suppliers: int,
     *     tax_codes: int,
     *     journals: int,
     *     transactions: int,
     *     lines: int,
     *   },
     *   not_imported: list<string>,  Non-empty file sections the import does not read.
     * }
     * @throws SaftValidationException When validation or version detection fails.
     */
    public function summarize(
        string $filePath,
        bool $validateFirst = true,
        int $maxErrors = self::DEFAULT_MAX_ERRORS
    ): array {
        return $this->stream($filePath, array(), $validateFirst, $maxErrors);
    }

    /**
     * Build an empty Transaction header structure attached to the active Journal.
     *
     * @param array{journal_id: string, description: string, type: string} $journal
     * @return array<string, mixed>
     */
    private function emptyTransactionHeader(array $journal): array
    {
        return array(
            'journal_id' => $journal['journal_id'],
            'journal_description' => $journal['description'],
            'journal_type' => $journal['type'],
            'transaction_id' => '',
            'period' => null,
            'period_year' => null,
            'transaction_date' => '',
            'source_id' => null,
            'transaction_type' => null,
            'description' => '',
            'batch_id' => null,
            'system_entry_date' => null,
            'gl_posting_date' => null,
            'customer_id' => null,
            'supplier_id' => null,
            'system_ids' => array(),
        );
    }

    /**
     * Populate one scalar (or repeated SystemID) header field of the streaming Transaction.
     *
     * @param array<string, mixed> $tx
     */
    private function readTransactionScalarChild(array &$tx, string $localName, string $rawText): void
    {
        if ($localName === 'TransactionID') {
            $tx['transaction_id'] = trim($rawText);
        } elseif ($localName === 'Period') {
            $tx['period'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'PeriodYear') {
            $tx['period_year'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'TransactionDate') {
            $tx['transaction_date'] = trim($rawText);
        } elseif ($localName === 'SourceID') {
            $tx['source_id'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'TransactionType') {
            $tx['transaction_type'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'Description') {
            $tx['description'] = trim($rawText);
        } elseif ($localName === 'BatchID') {
            $tx['batch_id'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'SystemEntryDate') {
            $tx['system_entry_date'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'GLPostingDate') {
            $tx['gl_posting_date'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'CustomerID') {
            $tx['customer_id'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'SupplierID') {
            $tx['supplier_id'] = $this->nullableTrim($rawText);
        } elseif ($localName === 'SystemID') {
            $val = trim($rawText);
            if ($val !== '') {
                $tx['system_ids'][] = $val;
            }
        }
    }

    /**
     * Expand the current XMLReader element into an ephemeral DOMDocument, parse it, and immediately drop the DOM.
     *
     * @template T
     * @param callable(DOMElement): T $parser
     * @return T|null
     */
    private function expandAndParse(XMLReader $reader, callable $parser): mixed
    {
        $dom = new DOMDocument();
        $node = $reader->expand($dom);
        if (!$node instanceof DOMElement) {
            return null;
        }
        return $parser($node);
    }

    /**
     * Parse AuditFile/Header across SAF-T 1.0, 2.0, and 2.1.
     *
     * @return array<string, mixed>
     */
    private function parseHeaderElement(DOMElement $el, string $version): array
    {
        $companyEl = $this->firstChildElement($el, 'Company');
        $selectionEl = $this->firstChildElement($el, 'SelectionCriteria');

        return array(
            'audit_file_version' => $this->childText($el, 'AuditFileVersion') ?? $version,
            'audit_file_country' => $this->childText($el, 'AuditFileCountry') ?? '',
            'audit_file_region' => $this->childText($el, 'AuditFileRegion'),
            'audit_file_date_created' => $this->childText($el, 'AuditFileDateCreated') ?? '',
            'software_company_name' => $this->childText($el, 'SoftwareCompanyName') ?? '',
            'software_id' => $this->childText($el, 'SoftwareID') ?? '',
            'software_version' => $this->childText($el, 'SoftwareVersion') ?? '',
            'default_currency_code' => $this->childText($el, 'DefaultCurrencyCode') ?? '',
            'header_comment' => $this->childText($el, 'HeaderComment'),
            'tax_accounting_basis' => $this->childText($el, 'TaxAccountingBasis') ?? '',
            'tax_entity' => $this->childText($el, 'TaxEntity'),
            'user_id' => $this->childText($el, 'UserID'),
            'company' => $companyEl !== null ? $this->parseCompanyFields($companyEl, $version) : array(
                'cvr' => null,
                'registration_number' => null,
                'se_nr' => null,
                'entity_type' => null,
                'name' => '',
                'addresses' => array(),
                'contacts' => array(),
                'tax_registrations' => array(),
            ),
            'selection_criteria' => array(
                'tax_reporting_jurisdiction' => $selectionEl !== null ? $this->childText($selectionEl, 'TaxReportingJurisdiction') : null,
                'company_entity' => $selectionEl !== null ? $this->childText($selectionEl, 'CompanyEntity') : null,
                'selection_start_date' => $selectionEl !== null ? $this->childText($selectionEl, 'SelectionStartDate') : null,
                'selection_end_date' => $selectionEl !== null ? $this->childText($selectionEl, 'SelectionEndDate') : null,
                'period_start' => $selectionEl !== null ? $this->childText($selectionEl, 'PeriodStart') : null,
                'period_start_year' => $selectionEl !== null ? $this->childText($selectionEl, 'PeriodStartYear') : null,
                'period_end' => $selectionEl !== null ? $this->childText($selectionEl, 'PeriodEnd') : null,
                'period_end_year' => $selectionEl !== null ? $this->childText($selectionEl, 'PeriodEndYear') : null,
            ),
        );
    }

    /**
     * Parse MasterFiles/GeneralLedgerAccounts/Account.
     *
     * @return array<string, mixed>
     */
    private function parseAccountElement(DOMElement $el): array
    {
        return array(
            'account_id' => $this->childText($el, 'AccountID') ?? '',
            'account_description' => $this->childText($el, 'AccountDescription') ?? '',
            'standard_account_id' => $this->childText($el, 'StandardAccountID'),
            'grouping_category' => $this->childText($el, 'GroupingCategory'),
            'grouping_code' => $this->childText($el, 'GroupingCode'),
            'account_type' => $this->childText($el, 'AccountType') ?? '',
            'account_creation_date' => $this->childText($el, 'AccountCreationDate'),
            'opening_debit_balance' => $this->childText($el, 'OpeningDebitBalance'),
            'opening_credit_balance' => $this->childText($el, 'OpeningCreditBalance'),
            'closing_debit_balance' => $this->childText($el, 'ClosingDebitBalance'),
            'closing_credit_balance' => $this->childText($el, 'ClosingCreditBalance'),
        );
    }

    /**
     * Parse MasterFiles/Customers/Customer or MasterFiles/Suppliers/Supplier across 1.0/2.0/2.1.
     *
     * @return array<string, mixed>
     */
    private function parsePartyElement(DOMElement $el, string $idKey, string $idTag, string $version): array
    {
        $company = $this->parseCompanyFields($el, $version);

        return array(
            $idKey => $this->childText($el, $idTag) ?? '',
            'cvr' => $company['cvr'],
            'registration_number' => $company['registration_number'],
            'se_nr' => $company['se_nr'],
            'entity_type' => $company['entity_type'],
            'name' => $company['name'],
            'addresses' => $company['addresses'],
            'contacts' => $company['contacts'],
            'tax_registrations' => $company['tax_registrations'],
            'self_billing_indicator' => $this->childText($el, 'SelfBillingIndicator'),
            'account_id' => $this->childText($el, 'AccountID'),
            'opening_debit_balance' => $this->childText($el, 'OpeningDebitBalance'),
            'opening_credit_balance' => $this->childText($el, 'OpeningCreditBalance'),
            'closing_debit_balance' => $this->childText($el, 'ClosingDebitBalance'),
            'closing_credit_balance' => $this->childText($el, 'ClosingCreditBalance'),
        );
    }

    /**
     * Extract company identification, addresses, contacts and tax registrations across 1.0/2.0/2.1.
     *
     * @return array<string, mixed>
     */
    private function parseCompanyFields(DOMElement $el, string $version): array
    {
        $cvr = $this->childText($el, 'CVR');
        $regNumber = $this->childText($el, 'RegistrationNumber');
        if ($cvr === null && $version === '1.0' && $regNumber !== null) {
            $cvr = $regNumber;
        }

        // v2.0/2.1 use <SE-nr>; v1.0 uses <SENR>.
        $seNr = $this->childText($el, 'SE-nr');
        if ($seNr === null) {
            $seNr = $this->childText($el, 'SENR');
        }

        $addresses = array();
        foreach ($this->childElements($el, 'Address') as $addrEl) {
            $addresses[] = array(
                'street_name' => $this->childText($addrEl, 'StreetName'),
                'number' => $this->childText($addrEl, 'Number'),
                'additional_address_detail' => $this->childText($addrEl, 'AdditionalAddressDetail'),
                'building' => $this->childText($addrEl, 'Building'),
                'city' => $this->childText($addrEl, 'City'),
                'postal_code' => $this->childText($addrEl, 'PostalCode'),
                'region' => $this->childText($addrEl, 'Region'),
                'country' => $this->childText($addrEl, 'Country'),
                'address_type' => $this->childText($addrEl, 'AddressType'),
            );
        }

        $contacts = array();
        foreach ($this->childElements($el, 'Contact') as $contactEl) {
            $personEl = $this->firstChildElement($contactEl, 'ContactPerson');
            $firstName = $personEl !== null ? $this->childText($personEl, 'FirstName') : null;
            $lastNamePrefix = $personEl !== null ? $this->childText($personEl, 'LastNamePrefix') : null;
            $lastName = $personEl !== null ? $this->childText($personEl, 'LastName') : null;
            $nameParts = array_values(array_filter(
                array($firstName, $lastNamePrefix, $lastName),
                static function (?string $part): bool {
                    return $part !== null && $part !== '';
                }
            ));
            $contactName = $nameParts !== array() ? implode(' ', $nameParts) : null;

            $contacts[] = array(
                'contact_name' => $contactName,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'telephone' => $this->childText($contactEl, 'Telephone'),
                'mobile_phone' => $this->childText($contactEl, 'MobilePhone'),
                'email' => $this->childText($contactEl, 'Email'),
                'fax' => $this->childText($contactEl, 'Fax'),
                'website' => $this->childText($contactEl, 'Website'),
            );
        }

        $taxRegistrations = array();
        foreach ($this->childElements($el, 'TaxRegistration') as $taxEl) {
            $taxRegistrations[] = array(
                'tax_registration_number' => $this->childText($taxEl, 'TaxRegistrationNumber'),
                'tax_type' => $this->childText($taxEl, 'TaxType'),
                'tax_number' => $this->childText($taxEl, 'TaxNumber'),
                'country' => $this->childText($taxEl, 'Country'),
            );
        }

        return array(
            'cvr' => $cvr,
            'registration_number' => $regNumber,
            'se_nr' => $seNr,
            'entity_type' => $this->childText($el, 'EntityType'),
            'name' => $this->childText($el, 'Name') ?? '',
            'addresses' => $addresses,
            'contacts' => $contacts,
            'tax_registrations' => $taxRegistrations,
        );
    }

    /**
     * Parse a MasterFiles/TaxTable/TaxTableEntry into one item per TaxCodeDetails child.
     *
     * @return list<array<string, mixed>>
     */
    private function parseTaxTableEntryElement(DOMElement $el): array
    {
        $taxType = $this->childText($el, 'TaxType') ?? '';
        $taxTypeDesc = $this->childText($el, 'Description') ?? '';
        $items = array();

        foreach ($this->childElements($el, 'TaxCodeDetails') as $detailEl) {
            $flatRateEl = $this->firstChildElement($detailEl, 'FlatTaxRate');
            $items[] = array(
                'tax_type' => $taxType,
                'tax_type_description' => $taxTypeDesc,
                'tax_code' => $this->childText($detailEl, 'TaxCode') ?? '',
                'standard_tax_code' => $this->childText($detailEl, 'StandardTaxCode'),
                'effective_date' => $this->childText($detailEl, 'EffectiveDate') ?? '',
                'expiration_date' => $this->childText($detailEl, 'ExpirationDate'),
                'description' => $this->childText($detailEl, 'Description') ?? '',
                'tax_percentage' => $this->childText($detailEl, 'TaxPercentage'),
                'flat_tax_rate' => $flatRateEl !== null ? $this->childText($flatRateEl, 'Amount') : null,
                'country' => $this->childText($detailEl, 'Country') ?? '',
                'region' => $this->childText($detailEl, 'Region'),
            );
        }

        return $items;
    }

    /**
     * Parse one GeneralLedgerEntries/Journal/Transaction/Line element.
     *
     * @return array<string, mixed>
     */
    private function parseLineElement(DOMElement $el): array
    {
        $debitEl = $this->firstChildElement($el, 'DebitAmount');
        $creditEl = $this->firstChildElement($el, 'CreditAmount');
        $amountEl = $debitEl ?? $creditEl;

        $taxInfo = array();
        foreach ($this->childElements($el, 'TaxInformation') as $taxEl) {
            $taxAmountEl = $this->firstChildElement($taxEl, 'TaxAmount');
            $taxInfo[] = array(
                'tax_type' => $this->childText($taxEl, 'TaxType'),
                'tax_code' => $this->childText($taxEl, 'TaxCode'),
                'standard_tax_code' => $this->childText($taxEl, 'StandardTaxCode'),
                'tax_percentage' => $this->childText($taxEl, 'TaxPercentage'),
                'tax_base' => $this->childText($taxEl, 'TaxBase'),
                'tax_amount' => $taxAmountEl !== null ? $this->childText($taxAmountEl, 'Amount') : null,
            );
        }

        return array(
            'record_id' => $this->childText($el, 'RecordID') ?? '',
            'account_id' => $this->childText($el, 'AccountID') ?? '',
            'value_date' => $this->childText($el, 'ValueDate'),
            'source_document_id' => $this->childText($el, 'SourceDocumentID'),
            'customer_id' => $this->childText($el, 'CustomerID'),
            'supplier_id' => $this->childText($el, 'SupplierID'),
            'description' => $this->childText($el, 'Description') ?? '',
            'debit_amount' => $debitEl !== null ? $this->childText($debitEl, 'Amount') : null,
            'credit_amount' => $creditEl !== null ? $this->childText($creditEl, 'Amount') : null,
            'currency_code' => $amountEl !== null ? $this->childText($amountEl, 'CurrencyCode') : null,
            'currency_amount' => $amountEl !== null ? $this->childText($amountEl, 'CurrencyAmount') : null,
            'exchange_rate' => $amountEl !== null ? $this->childText($amountEl, 'ExchangeRate') : null,
            'tax_information' => $taxInfo,
        );
    }

    private function firstChildElement(DOMElement $parent, string $localName): ?DOMElement
    {
        for ($child = $parent->firstChild; $child !== null; $child = $child->nextSibling) {
            if ($child instanceof DOMElement
                && $child->localName === $localName
                && $child->namespaceURI === self::SAFT_NAMESPACE
            ) {
                return $child;
            }
        }
        return null;
    }

    /**
     * @return list<DOMElement>
     */
    private function childElements(DOMElement $parent, string $localName): array
    {
        $result = array();
        for ($child = $parent->firstChild; $child !== null; $child = $child->nextSibling) {
            if ($child instanceof DOMElement
                && $child->localName === $localName
                && $child->namespaceURI === self::SAFT_NAMESPACE
            ) {
                $result[] = $child;
            }
        }
        return $result;
    }

    private function childText(DOMElement $parent, string $localName): ?string
    {
        $child = $this->firstChildElement($parent, $localName);
        if ($child === null) {
            return null;
        }
        return $this->nullableTrim($child->textContent);
    }

    private function nullableTrim(string $value): ?string
    {
        $trimmed = trim($value);
        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return array{
     *   valid: bool,
     *   version: string|null,
     *   namespace: string|null,
     *   schema: string|null,
     *   errors: list<array{line: int, column: int, code: int, message: string}>,
     * }
     */
    private function detectionFailure(?string $version, ?string $namespace, string $message): array
    {
        return array(
            'valid' => false,
            'version' => $version,
            'namespace' => $namespace,
            'schema' => null,
            'errors' => array($this->makeError(0, 0, 0, $message)),
        );
    }

    /**
     * Collect libxml errors from the internal buffer, capped at `$maxErrors`.
     *
     * @return array{
     *   errors: list<array{line: int, column: int, code: int, message: string}>,
     *   total: int,
     * }
     */
    private function collectLibxmlErrors(int $maxErrors): array
    {
        $raw = libxml_get_errors();
        libxml_clear_errors();

        $errors = array();
        $total = 0;

        foreach ($raw as $err) {
            if ($err->level !== LIBXML_ERR_ERROR && $err->level !== LIBXML_ERR_FATAL) {
                continue;
            }
            $total++;
            if (count($errors) < $maxErrors) {
                $errors[] = $this->makeError(
                    (int) $err->line,
                    (int) $err->column,
                    (int) $err->code,
                    trim((string) $err->message)
                );
            }
        }

        return array(
            'errors' => $errors,
            'total' => $total,
        );
    }

    /**
     * @return array{line: int, column: int, code: int, message: string}
     */
    private function makeError(int $line, int $column, int $code, string $message): array
    {
        return array(
            'line' => $line,
            'column' => $column,
            'code' => $code,
            'message' => $message,
        );
    }

    private function formatFirstLibxmlOrFallback(string $fallback): string
    {
        $raw = libxml_get_errors();
        libxml_clear_errors();
        if ($raw !== array()) {
            return trim((string) $raw[0]->message);
        }
        return $fallback;
    }

    /**
     * @param list<array{line: int, column: int, code: int, message: string}> $errors
     */
    private function buildValidationMessage(array $errors, int $totalErrors): string
    {
        if ($errors === array()) {
            return 'SAF-T XML validation failed.';
        }

        $parts = array();
        foreach ($errors as $error) {
            if ($error['line'] > 0) {
                $parts[] = sprintf('Line %d: %s', $error['line'], $error['message']);
            } else {
                $parts[] = $error['message'];
            }
        }

        $suffix = $totalErrors > count($errors)
            ? sprintf(' (+%d more error(s))', $totalErrors - count($errors))
            : '';

        return 'SAF-T validation failed: ' . implode(' | ', $parts) . $suffix;
    }
}
