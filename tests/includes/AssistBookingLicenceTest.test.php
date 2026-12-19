<?php
// 20261219 CDX/ASR Verify Assist reads master grants while the tenant database is active.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssistBookingLicenceTest extends TestCase
{
    /** @return array<string,array{0:array,1:bool,2:?string}> */
    public static function grants(): array
    {
        $grant = array('regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => 't', 'expires_at' => null);
        return array(
            'master grant with no tenant table' => array(array('master_rows' => array($grant), 'tenant_table' => false), true, null),
            'tenant-only grant' => array(array('tenant_rows' => array($grant)), false, null),
            'master disabled overrides tenant grant' => array(array('master_rows' => array(array_replace($grant, array('enabled' => 'f'))), 'tenant_rows' => array($grant)), false, null),
            'no master table' => array(array('master_table' => false, 'tenant_rows' => array($grant)), false, null),
            'another account grant' => array(array('master_rows' => array(array_replace($grant, array('regnskab_id' => 18)))), false, null),
            'expiry retained for consumer enforcement' => array(array('master_rows' => array(array_replace($grant, array('expires_at' => '2000-01-01')))), true, '2000-01-01'),
        );
    }

    #[DataProvider('grants')]
    public function testMasterGrantSourceIsIndependentOfActiveTenant(array $input, bool $enabled, ?string $expires): void
    {
        $pipes = array();
        $process = proc_open(array(PHP_BINARY, __DIR__ . '/support/assistBookingLicenceFixture.php'), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors . $output);
        self::assertSame('', $errors);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('tenant_17', $result['active_database']);
        self::assertSame($enabled, array_key_exists('booking', $result['licences']));
        if ($enabled) {
            self::assertSame($expires, $result['licences']['booking']);
        }
        self::assertArrayHasKey('kreditor', $result['licences']);
        self::assertArrayHasKey('lager', $result['licences']);
        self::assertCount(($input['master_table'] ?? true) ? 2 : 1, $result['queries']);
        foreach ($result['queries'] as $query) {
            self::assertTrue($query['master'], $query['sql']);
        }
    }
}
