<?php
// tests/characterization/includes/docsIncludes/PoolUploadKeepsFilenameTest.test.php
// SST-854: with AI scan on, a pool upload was always renamed to <vendor>_<invoice date> and its subject (the
// pool's «Fil» column) set to the vendor, so a customer's own name for the file was lost: DanlonFaktura-12514206
// became Paychex_Europe_Denmark_ApS_2026-01-30. Now the extraction names only a file whose own name says nothing
// (scan, IMG_, a number and the like); any other file keeps its name, and its subject is that name.
// The upload runs poolUploadIngest() against the test tenant with a fake extraction (run_pool_upload.php).
// Requires the docker-compose stack - skips cleanly otherwise.
// History:
// 20261217 CL/SS Created (SST-854).
// 20261217 CL/SS CodeRabbit on PR #1433: a form upload of a generic name gets the vendor as subject, as before.
//                A scanner's encoded name and a doubled .pdf count as generic too.

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class PoolUploadKeepsFilenameTest extends CharacterizationTestCase
{
    private const EXTRACTED = '{"vendor":"Paychex Europe Denmark ApS","invoice_date":"30-01-2026","total_amount":"125.00","currency":"DKK"}';

    private string $poolDir = '';

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->poolDir = sys_get_temp_dir() . '/chartest_pool_' . bin2hex(random_bytes(6)) . '/pulje';
    }

    protected function tearDown(): void
    {
        if ($this->files !== []) {
            self::rows('DELETE FROM pool_files WHERE filename = ANY($1)', ['{' . implode(',', array_map(static fn($f) => '"' . $f . '"', $this->files)) . '}']);
        }
        exec('rm -rf ' . escapeshellarg(dirname($this->poolDir)));
    }

    public function test_a_file_the_user_named_keeps_its_name_and_subject(): void
    {
        $up = $this->upload('DanlonFaktura-12514206.pdf', self::EXTRACTED);

        $this->assertSame('DanlonFaktura-12514206.pdf', $up['result']['filename'], 'the file keeps the name it was uploaded with');
        $this->assertSame('DanlonFaktura-12514206', $up['row']['subject'], 'the «Fil» column shows that name, not the vendor');
        $this->assertSame('Paychex Europe Denmark ApS', $up['result']['extracted']['vendor'], 'the extraction is still returned to the pool');
    }

    public function test_a_name_with_danish_letters_and_spaces_keeps_its_words(): void
    {
        $up = $this->upload('Danløn gebyr januar.pdf', self::EXTRACTED);

        $this->assertSame('Danloen_gebyr_januar.pdf', $up['result']['filename'], 'made safe for the file system as without AI scan, not replaced');
        $this->assertSame('Danloen_gebyr_januar', $up['row']['subject']);
    }

    /** @return array<string, array{string}> */
    public static function namesThatSayNothing(): array
    {
        return [
            'a scanner' => ['scan0001.pdf'],
            'a scanner with a date' => ['Scan 2026-01-30 10.15.pdf'],
            'a phone photo' => ['IMG_20260130_101500.pdf'],
            'a camera' => ['DSC_0042.pdf'],
            'WhatsApp' => ['WhatsApp Image 2026-01-30 at 10.15.00.pdf'],
            'a number' => ['12514206.pdf'],
            'faktura and a number' => ['faktura-12514206.pdf'],
            'invoice and a number' => ['Invoice_2026_001.pdf'],
            'a UUID' => ['3f2a1c9e-8b7d-4e21-9a6f-0c5d2e1b7a44.pdf'],
            'a scanner\'s encoded name' => ['_UTF-8_Q_scan0001.pdf'],
            'a doubled extension' => ['scan0001.pdf.pdf'],
        ];
    }

    #[DataProvider('namesThatSayNothing')]
    public function test_a_name_that_says_nothing_is_still_named_by_the_vendor_and_date(string $name): void
    {
        $up = $this->upload($name, self::EXTRACTED);

        $this->assertSame('Paychex_Europe_Denmark_ApS_2026-01-30.pdf', $up['result']['filename']);
        $this->assertSame('Paychex Europe Denmark ApS', $up['row']['subject']);
    }

    /** CodeRabbit on PR #1433: the form upload (not AJAX) never renames, but a generic name still gets the vendor as subject. */
    public function test_a_form_upload_of_a_name_that_says_nothing_keeps_the_file_name_and_gets_the_vendor_as_subject(): void
    {
        $up = $this->upload('scan0001.pdf', self::EXTRACTED, 'form');

        $this->assertSame('scan0001.pdf', $up['result']['filename']);
        $this->assertSame('Paychex Europe Denmark ApS', $up['row']['subject']);
    }

    public function test_with_ai_scan_off_the_name_is_kept_as_before(): void
    {
        $up = $this->upload('DanlonFaktura-12514206.pdf', 'off');

        $this->assertSame('DanlonFaktura-12514206.pdf', $up['result']['filename']);
        $this->assertSame('DanlonFaktura-12514206', $up['row']['subject']);
    }

    /** @return array{result: array, row: ?array} */
    private function upload(string $name, string $answer, string $how = 'ajax'): array
    {
        $res = $this->runChildJson('run_pool_upload.php', [CharacterizationEnv::testDb(), $name, $this->poolDir, $answer, $how]);
        $this->assertTrue($res['result']['success'] ?? false, 'the upload succeeded: ' . json_encode($res['result']));
        $this->files[] = $res['result']['filename'];
        $this->assertNotNull($res['row'], 'the upload registered a pool row');
        return $res;
    }
}
