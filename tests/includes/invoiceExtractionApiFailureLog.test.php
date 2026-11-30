<?php
// 20261130 CL/LH Created: the pool showed nothing when the extractor returned nothing, and the log could not say how often, for which tenant or why.
//                Every empty extraction now writes one countable line; a 200 answer without data wrote none.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * extractInvoiceData() against a fake transport (invoiceExtractionApiDependencies()), with the PHP error log in a temp file.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class invoiceExtractionApiFailureLog extends TestCase
{
    private string $dir;
    private string $log;
    private string $pdf;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/extraction_log_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->log = $this->dir . '/php-error.log';
        $this->pdf = $this->dir . '/bilag.pdf';
        file_put_contents($this->pdf, "%PDF-1.7\nx\n%%EOF");
        ini_set('log_errors', '1');
        ini_set('error_log', $this->log);
        $GLOBALS['db'] = 'saldi_1091';
        require_once __DIR__ . '/../../includes/docsIncludes/invoiceExtractionApi.php';
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    /** extractInvoiceData() with the service answering $answer. */
    private function extract(array $answer): ?array
    {
        $GLOBALS['invoiceExtractionApiDependencies'] = [
            'key_resolver' => fn () => 'test-key',
            'url_resolver' => fn () => 'https://extractor.invalid/extract-invoice',
            'transport' => fn () => $answer + ['response' => false, 'http_code' => 0, 'error' => '', 'errno' => 0],
        ];
        return extractInvoiceData($this->pdf, 'test');
    }

    private function logged(): string
    {
        return is_file($this->log) ? (string)file_get_contents($this->log) : '';
    }

    public function testAnHttpErrorIsLoggedWithTenantCodeAndReason(): void
    {
        $this->assertNull($this->extract(['response' => "Bad gateway\n<html>", 'http_code' => 502]));
        $this->assertStringContainsString('Invoice extraction failed: tenant=saldi_1091 http=502 reason=http_error file=bilag.pdf detail=Bad gateway <html>', $this->logged());
    }

    public function testATimeoutIsLoggedAsTimeout(): void
    {
        $this->assertNull($this->extract(['error' => 'Operation timed out after 120001 milliseconds', 'errno' => 28]));
        $this->assertStringContainsString('tenant=saldi_1091 http=0 reason=timeout file=bilag.pdf', $this->logged());
    }

    public function testAnAnswerThatReadNothingIsLogged(): void
    {
        $empty = json_encode(['status' => 'partial_success', 'extracted_data' => ['total_amount' => null, 'invoice_number' => 'null']]);
        $this->assertNull($this->extract(['response' => $empty, 'http_code' => 200]));
        $this->assertStringContainsString('tenant=saldi_1091 http=200 reason=empty_result file=bilag.pdf detail=status partial_success', $this->logged());
    }

    public function testAFailedStatusIsLogged(): void
    {
        $this->assertNull($this->extract(['response' => json_encode(['status' => 'error']), 'http_code' => 200]));
        $this->assertStringContainsString('tenant=saldi_1091 http=200 reason=status file=bilag.pdf detail=error', $this->logged());
    }

    public function testTheInvoiceNumberIsReadAsTextOnly(): void
    {
        $answer = json_encode(['status' => 'success', 'extracted_data' => ['total_amount' => '99.00', 'invoice_number' => 4591, 'invoice_description' => 'N/A']]);
        $result = $this->extract(['response' => $answer, 'http_code' => 200]);
        $this->assertSame('4591', $result['invoiceNumber']);
        $this->assertNull($result['description']);
        $this->assertSame('', $this->logged());
    }
}
