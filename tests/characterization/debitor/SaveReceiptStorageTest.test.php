<?php
// tests/characterization/debitor/SaveReceiptStorageTest.test.php
//
// debitor/payments/save_receipt.php, where the card terminal pages save the terminal's answer
// (SST-1142). It answered HTTP 200 even when temp/<db>/ or a receipt file could not be written,
// so the payment page could not tell the cashier the card receipt was missing and asked the till
// to print a file that did not exist. Now a write it cannot make is answered with HTTP 500.
//
// Driven through the real endpoint (support/run_save_receipt.php) with a completed card answer:
// once with working storage, once with temp/<db> taken by a plain file, once with the till's
// print file taken by a folder, and once with a company name the printer's code page (CP865) lacks
// characters for, which made iconv() fail and the print file empty while the answer was 200.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/MMR SST-1142 Created.
//                 A company name outside CP865 must still give a printable file (Codex round 5).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class SaveReceiptStorageTest extends CharacterizationTestCase
{
    /** An order id no other suite uses for receipt files. */
    private const ORDER_ID = 914201;

    private static string $temp = '';
    private static string $aside = '';

    protected function setUp(): void
    {
        self::$temp = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
        self::$aside = '';
        if (file_exists(self::$temp) && !is_dir(self::$temp)) {
            unlink(self::$temp);
        }
    }

    protected function tearDown(): void
    {
        if (is_file(self::$temp)) {
            unlink(self::$temp);
        }
        if (self::$aside !== '' && is_dir(self::$aside)) {
            rename(self::$aside, self::$temp);
        }
        foreach (glob(self::$temp . '/receipt_' . self::ORDER_ID . '*.txt') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob(self::$temp . '/terminal_' . self::ORDER_ID . '*.txt') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir(self::$temp . '/receipt_1.txt')) {
            rmdir(self::$temp . '/receipt_1.txt');
        }
    }

    /** POST a completed Flatpay answer for register 1, as flatpay.php does. */
    private function post(): array
    {
        $body = json_encode([
            'data' => ['status' => 'COMPLETED', 'cardScheme' => 'VISA', 'amount' => 31900, 'transactionReference' => 'chartest'],
            'id' => (string) self::ORDER_ID,
            'type' => 'flatpay',
            'kasse' => '1',
            'terminal_id' => '1000000001',
        ]);
        return $this->runChildJson('run_save_receipt.php', [CharacterizationEnv::sessionId(), $body]);
    }

    public function test_working_storage_saves_the_receipt_files_and_answers_200(): void
    {
        $res = $this->post();
        $this->assertSame(200, $res['status'], 'body: ' . $res['body']);
        $this->assertFileExists(self::$temp . '/receipt_' . self::ORDER_ID . '.txt');
        $this->assertFileExists(self::$temp . '/terminal_' . self::ORDER_ID . '.txt');
        $this->assertFileExists(self::$temp . '/receipt_1.txt', 'the till prints this file');
        $this->assertStringContainsString('COMPLETED', $res['body'], 'the saved answer is printed back');
    }

    public function test_a_folder_that_cannot_be_made_answers_500_and_saves_nothing(): void
    {
        if (is_dir(self::$temp)) {
            self::$aside = self::$temp . '.chartest-' . getmypid();
            rename(self::$temp, self::$aside);
        }
        file_put_contents(self::$temp, 'not a folder');

        $res = $this->post();
        $this->assertSame(500, $res['status'], 'body: ' . $res['body']);
        $this->assertSame('Receipt could not be saved', trim($res['body']));
        $this->assertTrue(is_file(self::$temp), 'nothing was written in its place');
    }

    public function test_a_company_name_outside_the_printer_code_page_still_gives_a_printable_file(): void
    {
        $company = self::one("SELECT id, firmanavn FROM adresser WHERE art = 'S' ORDER BY id LIMIT 1");
        if ($company === null) {
            self::rows("INSERT INTO adresser (art, firmanavn) VALUES ('S', $1)", ["Kaffe \u{2615} \u{20AC} ApS"]);
        } else {
            self::rows('UPDATE adresser SET firmanavn = $1 WHERE id = $2', ["Kaffe \u{2615} \u{20AC} ApS", $company['id']]);
        }
        try {
            $res = $this->post();
            $this->assertSame(200, $res['status'], 'body: ' . $res['body']);
            $printFile = self::$temp . '/receipt_1.txt';
            $this->assertFileExists($printFile);
            $this->assertStringContainsString('Kaffe ? EUR ApS', (string) file_get_contents($printFile), 'transliterated, not empty');
        } finally {
            if ($company === null) {
                self::rows("DELETE FROM adresser WHERE art = 'S' AND firmanavn = $1", ["Kaffe \u{2615} \u{20AC} ApS"]);
            } else {
                self::rows('UPDATE adresser SET firmanavn = $1 WHERE id = $2', [$company['firmanavn'], $company['id']]);
            }
        }
    }

    public function test_a_print_file_that_cannot_be_written_answers_500(): void
    {
        if (!is_dir(self::$temp)) {
            mkdir(self::$temp, 0777, true);
        }
        if (is_file(self::$temp . '/receipt_1.txt')) {
            unlink(self::$temp . '/receipt_1.txt');
        }
        mkdir(self::$temp . '/receipt_1.txt'); // a folder where the till's print file goes

        $res = $this->post();
        $this->assertSame(500, $res['status'], 'body: ' . $res['body']);
        $this->assertSame('Receipt could not be saved', trim($res['body']));
    }
}
