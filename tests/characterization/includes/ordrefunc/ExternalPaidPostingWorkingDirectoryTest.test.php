<?php
// tests/characterization/includes/ordrefunc/ExternalPaidPostingWorkingDirectoryTest.test.php
//
// SST-1091: the REST API's paid-invoice import (POST restapi/endpoints/v1/debitor/external-paid-invoices/)
// posts from a folder five levels down. includes/salesInvoicePosting.php opened hmlog.log and bfweb.log
// as "../temp/<db>/...", which does not exist from there, and the next fwrite() stopped the posting with
// a TypeError. The logs are now found from the file's own folder, and a log that cannot be opened is skipped.
//
// History:
// 20261217 CL/MMR SST-1091 Created.
// 20261218 CL/MMR SST-1091 One log read-only at a time, and a read-only folder with writable logs.
//                 The runner leaves a temp/<db>/ it did not create alone.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class ExternalPaidPostingWorkingDirectoryTest extends CharacterizationTestCase
{
    /**
     * An open sales order (status 1) with one line of 100 kr. + 25 % VAT, ready to deliver and invoice.
     */
    private static function openOrder(): int
    {
        $debtor = self::$fx->debtor();
        $item = self::$fx->item(['stocked' => false, 'salgspris' => 100, 'kostpris' => 0]);
        $order = self::$fx->order($debtor, [['item' => $item, 'antal' => 1]]);
        self::rows('UPDATE ordrer SET fakturadate=ordredate WHERE id=$1', [$order['id']]);
        self::rows('UPDATE ordrelinjer SET leveres=antal WHERE ordre_id=$1', [$order['id']]);
        return (int)$order['id'];
    }

    /** @return array<string,mixed> */
    private function post(int $orderId, string $cwd, string $temp): array
    {
        return $this->runChildJson('run_external_paid_posting.php', [$orderId, CharacterizationEnv::testDb(), $cwd, $temp]);
    }

    private static function assertPosted(array $out, int $orderId): void
    {
        self::assertSame('OK', $out['levering'], json_encode($out));
        self::assertSame('OK', $out['bogfor'], json_encode($out));
        self::assertSame('OK', $out['bogfor_nu'] ?? 'OK', json_encode($out));
        self::assertSame(4, $out['status'], json_encode($out));
        self::assertGreaterThan(0, $out['ledgerRows']);
        $rows = self::rows('SELECT debet,kredit FROM transaktioner WHERE ordre_id=$1', [$orderId]);
        self::assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001);
        self::assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001);
    }

    public function test_posting_from_the_rest_endpoint_folder_writes_the_logs_in_temp_db(): void
    {
        $orderId = self::openOrder();
        $out = $this->post($orderId, 'rest', 'present');
        self::assertPosted($out, $orderId);
        self::assertTrue($out['hmlog'], 'hmlog.log is written in temp/<db>/ at the root');
        self::assertTrue($out['bfweb'], 'bfweb.log is written in temp/<db>/ at the root');
        self::assertFalse($out['strayTemp'], 'no temp/ folder appears beside the endpoint');
    }

    public function test_posting_from_a_page_folder_still_writes_the_logs_in_temp_db(): void
    {
        $orderId = self::openOrder();
        $out = $this->post($orderId, 'remoteBooking', 'present');
        self::assertPosted($out, $orderId);
        self::assertTrue($out['hmlog']);
        self::assertTrue($out['bfweb']);
    }

    /** @return array<string, array{string, string, bool, bool}> working directory, temp mode, hmlog written, bfweb written */
    public static function unavailableLogs(): array
    {
        return [
            'both logs read-only, endpoint folder' => ['rest', 'readonly', false, false],
            'hmlog.log read-only, page folder' => ['remoteBooking', 'hmlog-readonly', false, true],
            'bfweb.log read-only, page folder' => ['remoteBooking', 'bfweb-readonly', true, false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unavailableLogs')]
    public function test_a_log_that_cannot_be_opened_does_not_stop_the_posting(string $cwd, string $temp, bool $hmlog, bool $bfweb): void
    {
        $orderId = self::openOrder();
        $out = $this->post($orderId, $cwd, $temp);
        self::assertPosted($out, $orderId);
        self::assertSame($hmlog, $out['hmlog'], json_encode($out));
        self::assertSame($bfweb, $out['bfweb'], json_encode($out));
        self::assertTrue($out['hmlogSeedKept']);
        self::assertTrue($out['bfwebSeedKept']);
    }

    public function test_existing_writable_logs_in_a_read_only_folder_are_appended_to(): void
    {
        $orderId = self::openOrder();
        $out = $this->post($orderId, 'remoteBooking', 'dir-readonly');
        self::assertPosted($out, $orderId);
        self::assertTrue($out['hmlog'], 'appending needs only the file to be writable');
        self::assertTrue($out['bfweb']);
        self::assertTrue($out['hmlogSeedKept'], 'what the log held before is kept');
        self::assertTrue($out['bfwebSeedKept']);
    }

    public function test_the_runner_leaves_a_temp_db_folder_it_did_not_create_alone(): void
    {
        $orderId = self::openOrder();
        $tempDir = dirname(__DIR__, 4) . '/temp/' . CharacterizationEnv::testDb();
        mkdir($tempDir, 0700, true);
        file_put_contents("$tempDir/unrelated.txt", "keep\n");
        try {
            $res = CharacterizationEnv::runChild(dirname(__DIR__, 2) . '/support/run_external_paid_posting.php',
                [$orderId, CharacterizationEnv::testDb(), 'rest', 'present']);
            self::assertSame(3, $res['exit'], $res['stdout'] . $res['stderr']);
            self::assertSame("keep\n", file_get_contents("$tempDir/unrelated.txt"));
            self::assertSame(['unrelated.txt'], array_values(array_diff(scandir($tempDir), ['.', '..'])));
            self::assertSame('1', (string)self::one('SELECT status FROM ordrer WHERE id=$1', [$orderId])['status']);
        } finally {
            unlink("$tempDir/unrelated.txt");
            rmdir($tempDir);
        }
    }
}
