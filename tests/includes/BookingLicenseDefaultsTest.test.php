<?php
// 20261218 CDX/ASR Booking is opt-in in the runtime, settings, Assist and the first admin toggle.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingLicenseDefaultsTest extends TestCase
{
    /** @return array{result: mixed, queries: array, writes: array<string>, master_writes: array<bool>} */
    private function runFixture(array $input): array
    {
        $command = array(PHP_BINARY, __DIR__ . '/support/bookingLicenseFixture.php');
        $pipes = array();
        $process = proc_open($command, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors . $output);
        self::assertSame('', $errors);
        $lines = explode("\n", trim($output));
        return json_decode(end($lines), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{0: string, 1: array}> */
    public static function absentGrants(): array
    {
        $cases = array();
        foreach (array('runtime', 'settings') as $mode) {
            $cases[$mode . ' new ledger without row'] = array($mode, array());
            $cases[$mode . ' absent licence table'] = array($mode, array('table_exists' => false));
            $cases[$mode . ' no account context'] = array($mode, array('missing_account' => true));
        }
        $cases['runtime unavailable cache'] = array('runtime', array('cache_loaded' => false));
        return $cases;
    }

    #[DataProvider('absentGrants')]
    public function testBookingNeedsAnExplicitGrant(string $mode, array $options): void
    {
        $answer = $this->runFixture(array_merge(array('mode' => $mode), $options));
        self::assertSame(array('booking' => false, 'lager' => true, 'kreditor' => true), $answer['result']);
        self::assertSame(array(), $answer['writes']);
        if ($mode === 'settings') {
            foreach ($answer['queries'] as $query) {
                self::assertTrue($query['master'], 'Settings reads licences from the master database.');
            }
        }
    }

    /** @return array<string, array{0: string, 1: mixed, 2: string|null, 3: bool}> */
    public static function explicitGrants(): array
    {
        $cases = array();
        foreach (array('runtime', 'settings') as $mode) {
            foreach (array('postgres true' => 't', 'mysql true' => '1', 'boolean true' => true) as $name => $enabled) {
                $cases[$mode . ' ' . $name] = array($mode, $enabled, null, true);
            }
            foreach (array('postgres false' => 'f', 'mysql false' => '0', 'boolean false' => false) as $name => $enabled) {
                $cases[$mode . ' ' . $name] = array($mode, $enabled, null, false);
            }
            $cases[$mode . ' expired'] = array($mode, true, '2000-01-01', false);
            $cases[$mode . ' future expiry'] = array($mode, true, '2999-01-01', true);
        }
        return $cases;
    }

    #[DataProvider('explicitGrants')]
    public function testExplicitBookingFlagsAndExpiration(string $mode, $enabled, ?string $expires, bool $expected): void
    {
        $rows = array(array('regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => $enabled, 'expires_at' => $expires));
        $answer = $this->runFixture(array('mode' => $mode, 'rows' => $rows));
        self::assertSame($expected, $answer['result']['booking']);
        self::assertTrue($answer['result']['lager']);
        self::assertTrue($answer['result']['kreditor']);
    }

    public function testExplicitAccountCannotInheritAnotherAccountsGrant(): void
    {
        $rows = array(array('regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => 't', 'expires_at' => null));
        $answer = $this->runFixture(array('mode' => 'runtime', 'rows' => $rows, 'explicit_account_id' => 18));
        self::assertFalse($answer['result']['booking']);
        $answer = $this->runFixture(array('mode' => 'runtime', 'rows' => $rows, 'account_id' => 18, 'explicit_account_id' => 17));
        self::assertTrue($answer['result']['booking']);
    }

    public function testAssistOmitsUnlicensedBookingAndKeepsExplicitGrants(): void
    {
        foreach (array(true, false) as $tableExists) {
            $answer = $this->runFixture(array('mode' => 'assist', 'table_exists' => $tableExists));
            self::assertSame(array('kreditor' => null, 'lager' => null), $answer['result']);
        }
        foreach (array('t' => true, 'f' => false) as $enabled => $expected) {
            $rows = array(array('regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => $enabled, 'expires_at' => null));
            $answer = $this->runFixture(array('mode' => 'assist', 'rows' => $rows));
            self::assertSame($expected, array_key_exists('booking', $answer['result']));
        }
    }

    public function testFirstAdminToggleEnablesBookingAndKeepsOtherDefaults(): void
    {
        $answer = $this->runFixture(array('mode' => 'toggle', 'feature' => 'booking'));
        self::assertTrue($answer['result']);
        self::assertCount(1, $answer['writes']);
        self::assertStringContainsString("VALUES (17, 'booking', true)", $answer['writes'][0]);
        foreach (array('lager', 'kreditor') as $feature) {
            $answer = $this->runFixture(array('mode' => 'toggle', 'feature' => $feature));
            self::assertFalse($answer['result']);
            self::assertStringContainsString("VALUES (17, '$feature', false)", $answer['writes'][0]);
        }
    }

    public function testAdminToggleReversesAnExplicitBookingFlag(): void
    {
        foreach (array('t' => false, 'f' => true, '1' => false, '0' => true) as $stored => $expected) {
            $rows = array(array('id' => 5, 'regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => (string) $stored, 'expires_at' => null));
            $answer = $this->runFixture(array('mode' => 'toggle', 'feature' => 'booking', 'rows' => $rows));
            self::assertSame($expected, $answer['result']);
            self::assertCount(1, $answer['writes']);
            self::assertStringContainsString('UPDATE license_features SET enabled = ' . ($expected ? 'true' : 'false'), $answer['writes'][0]);
        }
    }

    public function testSchemaCreatesOnlyAnEmptyMasterTableForBothDatabaseDialects(): void
    {
        foreach (array('postgres', 'mysql', 'mysqli') as $driver) {
            $answer = $this->runFixture(array('mode' => 'schema', 'table_exists' => false, 'db_type' => $driver));
            self::assertSame(array(true, false), $answer['result'], 'A second update must leave the existing table alone.');
            self::assertCount(1, $answer['writes']);
            self::assertSame(array(true), $answer['master_writes']);
            self::assertStringStartsWith('CREATE TABLE IF NOT EXISTS license_features', $answer['writes'][0]);
            self::assertStringContainsString('enabled BOOLEAN DEFAULT false', $answer['writes'][0]);
            self::assertStringContainsString('UNIQUE (regnskab_id, feature_key)', $answer['writes'][0]);
            self::assertStringContainsString($driver === 'postgres' ? 'SERIAL' : 'AUTO_INCREMENT', $answer['writes'][0]);
            foreach ($answer['queries'] as $query) {
                self::assertTrue($query['master'], 'Schema lookup and locking must use the master connection.');
                if (str_contains($query['sql'], 'information_schema.tables')) {
                    self::assertStringContainsString($driver === 'postgres' ? 'current_schema()' : 'DATABASE()', $query['sql']);
                }
            }
        }
    }

    public function testSchemaNeverTouchesExistingGrantsOrRacesTheUpdater(): void
    {
        foreach (array(array('table_exists' => true), array('table_exists' => false, 'lock_available' => false)) as $options) {
            $answer = $this->runFixture(array_merge(array('mode' => 'schema'), $options));
            self::assertSame(array(false, false), $answer['result']);
            self::assertSame(array(), $answer['writes']);
        }
    }

    public function testLegacyLicenseManagerRequiresMasterAdminAndCsrfBeforeWrites(): void
    {
        $cases = array(
            array('tenant' => true, 'admin' => true, 'valid_csrf' => true),
            array('tenant' => false, 'admin' => false, 'valid_csrf' => true),
            array('tenant' => false, 'admin' => true, 'valid_csrf' => false),
        );
        foreach ($cases as $options) {
            $answer = $this->runFixture(array_merge(array('mode' => 'admin_guard'), $options));
            self::assertSame(array('allowed' => false, 'status' => 403), $answer['result']);
            self::assertSame(array(), $answer['writes']);
        }
        $answer = $this->runFixture(array('mode' => 'admin_guard', 'admin' => true, 'valid_csrf' => true));
        self::assertTrue($answer['result']['allowed']);
    }
}
