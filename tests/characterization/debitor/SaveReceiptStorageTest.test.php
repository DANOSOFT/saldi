<?php
// tests/characterization/debitor/SaveReceiptStorageTest.test.php
//
// debitor/payments/save_receipt.php, where the card terminal pages save the terminal's answer
// (SST-1142). It answered HTTP 200 even when temp/<db>/ or a receipt file could not be written,
// so the payment page could not tell the cashier the card receipt was missing and asked the till
// to print a file that did not exist. Now a write it cannot make is answered with HTTP 500.
//
// Driven through the real endpoint (support/run_save_receipt.php) with a completed card answer:
// once with working storage, once with temp/<db> taken by a plain file, and once with the till's
// print file taken by a folder.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/MMR SST-1142 Created.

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
