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

    public function test_a_log_that_cannot_be_opened_does_not_stop_the_posting(): void
    {
        $orderId = self::openOrder();
        $out = $this->post($orderId, 'rest', 'readonly');
        self::assertPosted($out, $orderId);
        self::assertFalse($out['hmlog']);
        self::assertFalse($out['bfweb']);
    }
}
