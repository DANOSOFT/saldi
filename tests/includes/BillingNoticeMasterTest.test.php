<?php
// 20261207 CDX/ASR Verify persistence, rollback and separation from customer-editable settings and planned closure.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../characterization/support/database/TestDatabase.php';

final class BillingNoticeMasterTest extends TestCase
{
    public function testMasterSettingsOverrideTenantRowsAndCannotModifyClosing(): void
    {
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) $this->markTestSkipped($reason);
        $process = proc_open([PHP_BINARY, __DIR__ . '/support/run_billing_notice_master.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $stdout . $stderr);
        $this->assertDoesNotMatchRegularExpression('/Warning:|Fatal error:|Notice:/', $stdout . $stderr);
        $jsonStart = strpos($stdout, '{');
        $this->assertNotFalse($jsonStart, $stdout);
        fwrite(STDERR, substr($stdout, 0, $jsonStart));
        $result = json_decode(substr($stdout, $jsonStart), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['enabled' => true, 'customer' => '1299'], $result['enabled']);
        $this->assertSame(['enabled' => false, 'customer' => '1299'], $result['disabled']);
        $this->assertSame(['enabled' => true, 'customer' => ''], $result['other']);
        $this->assertTrue($result['invalidRefused']);
        $this->assertTrue($result['missingRefused']);
        $this->assertSame('1', $result['count']);
        $this->assertSame(['lukkes' => '2026-12-20', 'lukket' => ''], $result['closing']);
        $this->assertTrue($result['masterApi']);
    }
}
