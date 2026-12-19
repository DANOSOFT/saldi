<?php
// 20261218 CDX/ASR Booking is opt-in in the runtime, settings, Assist and the first admin toggle.
// 20261219 CDX/ASR Exercise repeat and stale activations, expiry preservation and AJAX desired-state validation.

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
        $answer = json_decode(end($lines), true, 512, JSON_THROW_ON_ERROR);
        if ($input['mode'] === 'admin_set') {
            $answer['result'] = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
        }
        return $answer;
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

    public function testAdminActivationIsIdempotentForNewAndAlreadyEnabledBooking(): void
    {
        foreach (array('postgres', 'mysql', 'mysqli') as $driver) {
            foreach (array(array(), array(array('id' => 5, 'regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => 't', 'expires_at' => null))) as $rows) {
                $answer = $this->runFixture(array('mode' => 'set', 'feature' => 'booking', 'states' => array(true, true), 'rows' => $rows, 'db_type' => $driver));
                self::assertCount(1, $answer['rows'], 'Retries and stale off views must keep a single active grant.');
                self::assertSame($answer['result'][0], $answer['result'][1]);
                self::assertTrue($answer['result'][0]['enabled']);
                self::assertTrue($answer['result'][0]['new_state']);
                foreach ($answer['writes'] as $sql) {
                    self::assertStringContainsString($driver === 'postgres' ? 'ON CONFLICT (regnskab_id, feature_key)' : 'ON DUPLICATE KEY UPDATE', $sql);
                }
            }
        }
    }

    public function testAdminCanSetBothStatesWithoutChangingOtherFeatureDefaults(): void
    {
        foreach (array('booking', 'lager', 'kreditor') as $feature) {
            foreach (array('t', 'f', '1', '0') as $stored) {
                $rows = array(array('id' => 5, 'regnskab_id' => 17, 'feature_key' => $feature, 'enabled' => $stored, 'expires_at' => null));
                $answer = $this->runFixture(array('mode' => 'set', 'feature' => $feature, 'states' => array(false, false, true), 'rows' => $rows));
                self::assertSame(array(false, false, true), array_column($answer['result'], 'new_state'));
            }
        }
    }

    public function testAdminActivationKeepsExpiryAndReportsEffectiveAccess(): void
    {
        foreach (array('2000-01-01' => false, '2999-01-01' => true) as $expires => $effective) {
            foreach (array('t', 'f') as $stored) {
                $rows = array(array('id' => 5, 'regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => $stored, 'expires_at' => $expires));
                $answer = $this->runFixture(array('mode' => 'set', 'feature' => 'booking', 'states' => array(true, true), 'rows' => $rows));
                foreach ($answer['result'] as $state) {
                    self::assertSame(array('enabled' => true, 'new_state' => $effective, 'expired' => !$effective, 'expires_at' => $expires), $state);
                }
                self::assertSame($expires, $answer['rows'][0]['expires_at']);
                foreach ($answer['writes'] as $sql) {
                    self::assertStringNotContainsString('expires_at', $sql, 'The quick action must not extend an existing grant.');
                }
            }
        }
    }

    public function testBothAdminAjaxControllersRequireAnExplicitBooleanAndKnownFeature(): void
    {
        $invalid = array(null, 0, 1, 'true', 'false', array());
        foreach (array('admin_panel', 'operator_panel') as $panel) {
            foreach ($invalid as $enabled) {
                $answer = $this->runFixture(array('mode' => 'admin_set', 'panel' => $panel, 'request' => array('regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => $enabled)));
                self::assertSame(400, $answer['status']);
                self::assertArrayHasKey('error', $answer['result']);
                self::assertSame(array(), $answer['writes']);
            }
            foreach (array(array('regnskab_id' => 17, 'feature_key' => 'booking'), array('regnskab_id' => 17, 'feature_key' => 'unknown', 'enabled' => true)) as $request) {
                $answer = $this->runFixture(array('mode' => 'admin_set', 'panel' => $panel, 'request' => $request));
                self::assertSame(400, $answer['status']);
                self::assertSame(array(), $answer['writes']);
            }
        }
    }

    public function testBothAdminAjaxControllersReturnExpiryAwareStatus(): void
    {
        foreach (array('admin_panel', 'operator_panel') as $panel) {
            foreach (array(null, '2000-01-01') as $expires) {
                $rows = array(array('id' => 5, 'regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => 't', 'expires_at' => $expires));
                $answer = $this->runFixture(array('mode' => 'admin_set', 'panel' => $panel, 'request' => array('regnskab_id' => 17, 'feature_key' => 'booking', 'enabled' => true), 'rows' => $rows));
                self::assertSame(array('success' => true, 'enabled' => true, 'new_state' => $expires === null, 'expired' => $expires !== null, 'expires_at' => $expires), $answer['result']);
                self::assertSame($expires, $answer['rows'][0]['expires_at']);
            }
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
