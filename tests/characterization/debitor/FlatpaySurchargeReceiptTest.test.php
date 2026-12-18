<?php
// 20261218 CL/MMR SST-1143 The Flatpay card receipt shows Total = sale + card fee, and no fee lines or warnings without a fee.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * debitor/payments/print_receipt.php prints the card part of a Flatpay receipt from the terminal's response.
 * Flatpay sends amounts in øre: amount is the sale and amountSurcharge the card fee on top of it.
 * The tests run the real file in a child PHP process (support/run_flatpay_receipt.php) on made-up responses.
 */
final class FlatpaySurchargeReceiptTest extends TestCase
{
    private string $work = '';

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('proc_open is not available');
        }
        $this->work = sys_get_temp_dir() . '/flatpay_receipt_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if ($this->work === '' || !is_dir($this->work)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->work, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            ($item->isDir() && !$item->isLink()) ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->work);
    }

    /**
     * @param array<string, mixed> $extra Fields added to (or overriding) a completed sale of 600,00 kr.
     * @return array{bon: string, warnings: list<string>} The card receipt and the PHP warnings the run raised.
     */
    private function receipt(array $extra): array
    {
        $response = array_merge([
            'terminalId' => 'T1',
            'transactionReference' => 'ref-1',
            'cardScheme' => 'VISA',
            'cardPan' => '************1234',
            'transactionType' => 'SALE',
            'amount' => 60000,
            'status' => 'COMPLETED',
        ], $extra);
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../support/run_flatpay_receipt.php', json_encode($response, JSON_THROW_ON_ERROR), $this->work],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $stdout . $stderr);
        return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTotalIsTheSalePlusTheCardFee(): void
    {
        $result = $this->receipt(['amountSurcharge' => 2300]);

        $this->assertStringContainsString("DKK 600,00\nKort gebyr: 23,00\nTotal: 623,00\n", $result['bon']);
        $this->assertSame([], $result['warnings']);
    }

    public function testTotalKeepsThousandSeparatorsAndOre(): void
    {
        $result = $this->receipt(['amount' => 123456, 'amountSurcharge' => 1999]);

        $this->assertStringContainsString("DKK 1.234,56\nKort gebyr: 19,99\nTotal: 1.254,55\n", $result['bon']);
    }

    public function testResponseWithoutSurchargeKeyPrintsNoFeeLinesAndNoWarning(): void
    {
        $result = $this->receipt([]);

        $this->assertStringContainsString("DKK 600,00\n", $result['bon']);
        $this->assertStringNotContainsString('Kort gebyr', $result['bon']);
        $this->assertStringNotContainsString('Total', $result['bon']);
        $this->assertSame([], $result['warnings']);
    }

    public function testZeroSurchargePrintsNoFeeLines(): void
    {
        $result = $this->receipt(['amountSurcharge' => 0]);

        $this->assertStringNotContainsString('Kort gebyr', $result['bon']);
        $this->assertStringNotContainsString('Total', $result['bon']);
        $this->assertSame([], $result['warnings']);
    }
}
