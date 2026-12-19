<?php
// 20261124 CL/LH Created: the pool row's green save refused Marian's edit with 422 (ssl3 /master, bilag 784).
//                The row editor posts the stored account back, and a stored app or AI suggestion that is not in this year's kontoplan was checked like a typed one.
//                Only a changed account is checked now.
// 20261217 CL/SS SST-854 A scan's vendor does not replace a subject that is the user's own file name; poolFilenameIsGeneric() says which names say nothing.
//                CodeRabbit on PR #1433: the names as an upload stores them (æ as ae, a UUID's _1) count too.
//                Claude review: an iOS scan, WhatsApp on Android and a screenshot ending in AM/PM.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * poolMetadataSave() with the exact request the pool row editor sends, against an in-memory pool_files row.
 * Year 3: 7200 (D) is open. 9310 is not in the kontoplan: the Saldi app stores its own account suggestion unchecked.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class poolMetadataSave extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['pool_test_kontoplan'] = ['3:7200' => true];
        $GLOBALS['pool_test_row'] = [
            'id' => '41', 'filename' => 'voucher-1795.pdf', 'subject' => 'jem & fix', 'account' => '9310',
            'amount' => '212.6', 'file_date' => '2021-11-26', 'invoice_number' => '762-421', 'description' => '',
            'currency' => 'DKK', 'updated' => '2026-11-24 09:41:00', 'manually_edited' => 'f',
        ];
        $GLOBALS['pool_test_updates'] = [];

        function db_escape_string($value)
        {
            return str_replace("'", "''", (string)$value);
        }

        function db_select($query, $errorFileLine = '')
        {
            if (preg_match("/^SELECT \* FROM pool_files WHERE (filename = '([^']*)' FOR UPDATE|id = '(\d+)')$/", $query, $m)) {
                $row = $GLOBALS['pool_test_row'];
                return ($m[2] ?? '') === $row['filename'] || ($m[3] ?? '') === $row['id'] ? $row : false;
            }
            if (preg_match("/^SELECT kontonr FROM kontoplan WHERE kontonr = '([^']*)' AND regnskabsaar = '(\d+)' /", $query, $m)) {
                return isset($GLOBALS['pool_test_kontoplan']["$m[2]:$m[1]"]) ? ['kontonr' => $m[1]] : false;
            }
            throw new LogicException('Unexpected database query: ' . $query);
        }

        function db_modify($query, $errorFileLine = '')
        {
            $GLOBALS['pool_test_updates'][] = $query;
        }

        function db_fetch_array($result)
        {
            return $result;
        }

        function transaktion($action)
        {
        }

        function findtekst($id, $languageId)
        {
            return substr((string)$id, strpos((string)$id, '|') + 1);
        }

        require_once __DIR__ . '/../../includes/docsIncludes/poolMetadata.php';
    }

    /** What docPool.php hands poolMetadataSave() for the row editor's FormData (saveRowData()). */
    private function rowEditorInput(string $account): array
    {
        return [
            'subject' => 'jem & fix',
            'account' => $account,
            // "212,60" in the field; saveRowData() swaps the separators before posting.
            'amount' => '212.60',
            // <input type="date"> posts ISO, whatever the user typed (21.11.2026).
            'file_date' => '2026-11-21',
            'invoice_number' => '762-421',
            'description' => '',
        ];
    }

    private function theUpdate(): string
    {
        return $GLOBALS['pool_test_updates'][0] ?? '';
    }

    private function version(): string
    {
        return poolMetadataVersion($GLOBALS['pool_test_row']);
    }

    public function testRowEditorSaveKeepsAStoredSuggestionThatIsNotInTheKontoplan(): void
    {
        $result = poolMetadataSave('voucher-1795.pdf', $this->rowEditorInput('9310'), true, $this->version(), 3);

        $this->assertTrue($result['success']);
        $update = $GLOBALS['pool_test_updates'][0] ?? '';
        $this->assertStringContainsString("account = '9310'", $update);
        $this->assertStringContainsString("file_date = '2026-11-21'", $update);
        $this->assertStringContainsString("amount = '212.60'", $update);
        $this->assertStringContainsString("subject = 'jem & fix'", $update);
        $this->assertStringContainsString('norm_amount = 212.6', $update);
        $this->assertStringContainsString('manually_edited = true', $update);
    }

    public function testATypedAccountThatIsNotInTheKontoplanIsStillRefused(): void
    {
        try {
            poolMetadataSave('voucher-1795.pdf', $this->rowEditorInput('9311'), true, $this->version(), 3);
            $this->fail('A typed account outside the kontoplan was accepted');
        } catch (InvalidArgumentException $error) {
            $this->assertSame(422, $error->getCode());
            $this->assertSame('Invalid account', $error->getMessage());
            $this->assertSame([], $GLOBALS['pool_test_updates']);
        }
    }

    public function testATypedValidAccountIsSaved(): void
    {
        poolMetadataSave('voucher-1795.pdf', $this->rowEditorInput('7200'), true, $this->version(), 3);
        $this->assertStringContainsString("account = '7200'", $GLOBALS['pool_test_updates'][0] ?? '');
    }

    public function testStoredAccountZeroIsStillSavedAsNotSet(): void
    {
        $GLOBALS['pool_test_row']['account'] = '0';
        poolMetadataSave('voucher-1795.pdf', $this->rowEditorInput('0'), true, $this->version(), 3);
        $this->assertStringContainsString("account = ''", $GLOBALS['pool_test_updates'][0] ?? '');
    }

    public function testRefusedSaveNamesTheReason(): void
    {
        $this->assertSame(
            'Kontoen findes ikke i kontoplanen for regnskabsåret, eller den er lukket. Ingen ændringer er gemt.',
            poolMetadataErrorText(new InvalidArgumentException('Invalid account', 422), 1)
        );
        $this->assertSame('Beløbet kan ikke læses. Ingen ændringer er gemt.', poolMetadataErrorText(new InvalidArgumentException('Invalid amount', 422), 1));
        $this->assertSame('Datoen findes ikke. Ingen ændringer er gemt.', poolMetadataErrorText(new InvalidArgumentException('Invalid date', 422), 1));
        $this->assertSame('Dokumentet er ændret. Genindlæs det før du gemmer.', poolMetadataErrorText(new RuntimeException('Document changed', 409), 1));
        $this->assertSame('Kontrollér konto, beløb og dato. Ingen ændringer er gemt.', poolMetadataErrorText(new InvalidArgumentException('Invalid value', 422), 1));
    }

    /** SST-854: «Opdatér alle» and the scan icon post the vendor as newSubject with vendorScan=1. */
    public function testAScanKeepsASubjectThatIsTheUsersOwnFileName(): void
    {
        $GLOBALS['pool_test_row']['filename'] = 'DanlonFaktura-12514206.pdf';
        $GLOBALS['pool_test_row']['subject'] = 'DanlonFaktura-12514206';

        poolMetadataSave('DanlonFaktura-12514206.pdf', ['subject' => 'Paychex Europe Denmark ApS', 'amount' => '125.00'], true, $this->version(), 3, true);

        $update = $this->theUpdate();
        $this->assertStringContainsString("subject = 'DanlonFaktura-12514206'", $update);
        $this->assertStringContainsString("amount = '125.00'", $update, 'the rest of the scan is saved');
    }

    public function testAScanStillNamesARowWhoseFileNameSaysNothing(): void
    {
        $GLOBALS['pool_test_row']['filename'] = 'scan0001.pdf';
        $GLOBALS['pool_test_row']['subject'] = 'scan0001';

        poolMetadataSave('scan0001.pdf', ['subject' => 'Paychex Europe Denmark ApS'], true, $this->version(), 3, true);

        $this->assertStringContainsString("subject = 'Paychex Europe Denmark ApS'", $this->theUpdate());
    }

    public function testAScanStillUpdatesASubjectThatIsNotTheFileName(): void
    {
        poolMetadataSave('voucher-1795.pdf', ['subject' => 'Jem & Fix ApS'], true, $this->version(), 3, true);

        $this->assertStringContainsString("subject = 'Jem & Fix ApS'", $this->theUpdate());
    }

    public function testTheUserCanStillTypeASubjectOverTheirFileName(): void
    {
        $GLOBALS['pool_test_row']['filename'] = 'DanlonFaktura-12514206.pdf';
        $GLOBALS['pool_test_row']['subject'] = 'DanlonFaktura-12514206';

        poolMetadataSave('DanlonFaktura-12514206.pdf', ['subject' => 'Danløn januar'], true, $this->version(), 3);

        $this->assertStringContainsString("subject = 'Danløn januar'", $this->theUpdate());
    }

    /** @return array<string, array{string, bool}> */
    public static function fileNames(): array
    {
        return [
            'the customer\'s Danløn invoice' => ['DanlonFaktura-12514206', false],
            'words with Danish letters' => ['Danløn gebyr januar', false],
            'a company name' => ['Lemvigh-Møller faktura', false],
            'a vendor and a date' => ['Paychex_Europe_Denmark_ApS_2026-01-30', false],
            'scanner' => ['scan0001', true],
            'scanner with a date' => ['Scan 2026-01-30 10.15', true],
            'phone' => ['IMG_20260130_101500', true],
            'camera' => ['DSC_0042', true],
            'WhatsApp' => ['WhatsApp Image 2026-01-30 at 10.15.00', true],
            'screenshot' => ['Skærmbillede 2026-01-30 kl. 10.15.00', true],
            'a number' => ['12514206', true],
            'faktura and a number' => ['faktura-12514206', true],
            'invoice and numbers' => ['Invoice_2026_001', true],
            'a bare word' => ['bilag', true],
            'a UUID' => ['3f2a1c9e-8b7d-4e21-9a6f-0c5d2e1b7a44', true],
            'a UUID uploaded twice' => ['3f2a1c9e-8b7d-4e21-9a6f-0c5d2e1b7a44_1', true],
            'a UUID with words' => ['3f2a1c9e-8b7d-4e21-9a6f-0c5d2e1b7a44_kontrakt', false],
            'a screenshot as an upload stores it' => ['Skaermbillede_2026-01-30_kl._10.15.00', true],
            'an attachment as an upload stores it' => ['vedhaeftning_2', true],
            'an iOS scan' => ['Scanned_Document_2', true],
            'WhatsApp on Android' => ['IMG-20260130-WA0001', true],
            'a macOS screenshot' => ['Screenshot_2026-01-30_at_10.15.00_AM', true],
            'a name with pm in it' => ['pm-referat-2026', false],
            'empty' => ['', true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fileNames')]
    public function testWhichFileNamesSayNothing(string $name, bool $generic): void
    {
        $this->assertSame($generic, poolFilenameIsGeneric($name));
    }
}
