<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Verify the authenticated financial report, permissions and tenant-bound download.
// 20261212 CDX/AST Reject forged year even when the CSRF token is valid.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/database/TestDatabase.php';
require_once __DIR__ . '/../../TestCredentials.php';
require_once __DIR__ . '/../../includes/support/SaftFinancialFixture.php';
require_once __DIR__ . '/../../../includes/saft/financial/Xml.php';

final class SaftFinancialHttpTest extends TestCase
{
    private string $base;
    private string $jar;

    public function testAuthenticatedDownloadPermissionsAndTenantSwitch(): void
    {
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $this->base = rtrim(getenv('SALDI_CHAR_BASE_URL') ?: 'http://localhost/saldi', '/');
        $this->jar = tempnam(sys_get_temp_dir(), 'saft-cookie-');
        $database = TestDatabase::create(static::class);
        $tenant = TestDatabase::connect($database->name());
        $master = TestDatabase::connect(TestDatabase::masterDb());
        try {
            $password = TestCredentials::password('saft_http');
            TestDatabase::query($tenant, "UPDATE brugere SET kode = $1 WHERE brugernavn = 'chartest'", [md5($password)]);
            TestDatabase::query($master, 'DELETE FROM online WHERE db = $1', [$database->name()]);
            // Exercise the real login, online.php and permission gate, with a freshly installed tenant.
            $this->http('POST', '/index/login.php', [
                'regnskab' => 'test_' . $database->name(), 'brugernavn' => 'chartest',
                'password' => $password,
            ]);
            self::assertSame('1', pg_fetch_result(TestDatabase::query($master, 'SELECT count(*) FROM online WHERE db = $1', [$database->name()]), 0, 0), 'The real login established the session');
            $this->http('GET', '/index/main.php');
            $rows = SaftFinancialFixture::invoiceRows();
            foreach (['grupper', 'kontoplan', 'adresser', 'kladdeliste', 'transaktioner', 'openpost', 'ordrer', 'ordrelinjer', 'varer', 'enheder', 'batch_kob', 'batch_salg'] as $table) {
                TestDatabase::query($tenant, 'TRUNCATE ' . pg_escape_identifier($tenant, $table) . ' CASCADE');
            }
            $this->insert($tenant, 'grupper', ['art' => 'RA', 'kodenr' => 7] + $rows['fiscal'][0]);
            $this->insert($tenant, 'grupper', ['art' => 'VE', 'box1' => '5.1.1']);
            foreach ($rows['groups'] as $row) {
                $this->insert($tenant, 'grupper', $row + ['fiscal_year' => 7]);
            }
            foreach ($rows['accounts'] as $row) {
                $this->insert($tenant, 'kontoplan', $row + ['regnskabsaar' => 7]);
            }
            foreach (['addresses' => 'adresser', 'journals' => 'kladdeliste', 'openposts' => 'openpost'] as $key => $table) {
                foreach ($rows[$key] as $row) {
                    $this->insert($tenant, $table, $row);
                }
            }
            $this->insert($tenant, 'ordrer', $rows['invoices'][0]);
            $this->insert($tenant, 'ordrelinjer', $rows['invoiceLines'][0]);
            $this->insert($tenant, 'pos_betalinger', ['id' => 50, 'ordre_id' => 20, 'betalingstype' => 'Kontant', 'amount' => 150, 'valuta' => 'DKK', 'valutakurs' => 100]);
            foreach ($rows['entries'] as $row) {
                unset($row['order_account']);
                $this->insert($tenant, 'transaktioner', $row);
            }
            TestDatabase::query($tenant, "UPDATE brugere SET regnskabsaar = 7 WHERE brugernavn = 'chartest'");
            TestDatabase::query($master, 'UPDATE online SET regnskabsaar = 7 WHERE db = $1', [$database->name()]);
            TestDatabase::query($tenant, "INSERT INTO roles (role_key, navn) VALUES ('saft_test', 'SAF-T test')");
            $role = pg_fetch_result(TestDatabase::query($tenant, "SELECT id FROM roles WHERE role_key = 'saft_test'"), 0, 0);
            TestDatabase::query($tenant, "INSERT INTO role_permissions (role_id, permission_key, level) VALUES ($1, 'finans.regnskab', 'read')", [$role]);
            TestDatabase::query($tenant, "UPDATE brugere SET role_id = $1 WHERE brugernavn = 'chartest'", [$role]);
            TestDatabase::query($tenant, "DELETE FROM settings WHERE var_grp = 'permissions' AND var_name = 'enforce'");
            TestDatabase::query($tenant, "INSERT INTO settings (var_grp, var_name, var_value) VALUES ('permissions', 'enforce', 'deny')");

            $page = $this->http('GET', '/finans/saft.php?regnaar=7&maaned_fra=februar&aar_fra=2026&dato_fra=1&maaned_til=februar&aar_til=2026&dato_til=31');
            self::assertSame(200, $page['status']);
            self::assertStringContainsString('SAF-T Financial 2.1', $page['body']);
            $fields = $this->fields($page['body']);
            self::assertSame('28', $fields['dato_til']);
            $fields['standard_version'] = '20260101';
            self::assertStringContainsString('vat_map[S1]', $page['body']);
            $fields['vat_map'] = ['S1' => 'S01'];
            $fields['vat_complete'] = '1';
            TestDatabase::query($tenant, "DELETE FROM settings WHERE var_name = 'openingBalancePending'");
            TestDatabase::query($tenant, "INSERT INTO settings (var_grp,var_name,var_value) VALUES ('saft_test','openingBalancePending','6')");
            $pending = $this->http('POST', '/finans/saftCreator.php', $fields);
            self::assertSame(422, $pending['status']);
            self::assertStringContainsString('Primosaldi', $pending['body']);
            TestDatabase::query($tenant, "DELETE FROM settings WHERE var_grp = 'saft_test'");
            $fields['openingDbCrString'] = 'untrusted browser amount';
            $before = pg_fetch_all(TestDatabase::query($tenant, 'SELECT * FROM transaktioner ORDER BY id'));
            $download = $this->http('POST', '/finans/saftCreator.php', $fields);
            self::assertSame(200, $download['status'], substr($download['body'], 0, 1000));
            self::assertStringContainsString('application/xml', $download['headers']);
            self::assertStringContainsString('attachment;', $download['headers']);
            self::assertStringContainsString('no-store', $download['headers']);
            self::assertStringStartsWith('<?xml', $download['body']);
            $document = new DOMDocument();
            self::assertTrue($document->loadXML($download['body'], LIBXML_NONET));
            SaftFinancialXml::validate($document);
            if (getenv('SAFT21_KEEP_XML')) {
                file_put_contents(getenv('SAFT21_KEEP_XML'), $download['body']);
            }
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('s', SaftFinancialXml::NS);
            self::assertSame('2026-02-28', $xpath->evaluate('string(//s:SelectionEndDate)'));
            self::assertSame('125.00', $xpath->evaluate('string(//s:TotalDebit)'));
            self::assertSame('20260101', $xpath->evaluate('string(//s:VersionOfStandardAccount)'));
            self::assertSame('F1', $xpath->evaluate('string(//s:SalesInvoices/s:Invoice/s:InvoiceNo)'));
            self::assertSame('125.00', $xpath->evaluate('string(//s:Invoice/s:DocumentTotals/s:GrossTotal)'));
            self::assertSame('125.00', $xpath->evaluate('string(//s:Payments/s:TotalDebit)'));
            self::assertSame('0.00', $xpath->evaluate('string(//s:Payments/s:TotalCredit)'));
            self::assertSame('1-10', $xpath->evaluate('string(//s:Payment/s:TransactionID)'));
            self::assertSame($before, pg_fetch_all(TestDatabase::query($tenant, 'SELECT * FROM transaktioner ORDER BY id')));
            self::assertSame(400, $this->http('POST', '/finans/saftCreator.php', array_replace($fields, ['saft_token' => 'invalid']))['status']);
            self::assertSame(400, $this->http('POST', '/finans/saftCreator.php', array_replace($fields, ['regnaar' => '6']))['status']);
            self::assertSame(400, $this->http('GET', '/finans/saftCreator.php')['status']);
            $bad = $this->http('POST', '/finans/saftCreator.php', array_replace($fields, ['aar_fra' => '2025']));
            self::assertSame(422, $bad['status']);
            self::assertStringNotContainsString('attachment;', $bad['headers']);
            TestDatabase::query($tenant, "UPDATE role_permissions SET level = 'none' WHERE role_id = $1", [$role]);
            self::assertSame(403, $this->http('POST', '/finans/saftCreator.php', $fields)['status']);
            TestDatabase::query($tenant, "UPDATE settings SET var_value = 'log' WHERE var_grp = 'permissions' AND var_name = 'enforce'");
            self::assertSame(403, $this->http('GET', '/finans/saft.php')['status']);
            self::assertSame(403, $this->http('POST', '/finans/saftCreator.php', $fields)['status']);
            TestDatabase::query($tenant, "UPDATE role_permissions SET level = 'read' WHERE role_id = $1", [$role]);

            // An old browser tab must never export a different tenant after a switch.
            $other = TestDatabase::create(static::class . ' second tenant');
            try {
                $otherConnection = TestDatabase::connect($other->name());
                TestDatabase::query($otherConnection, "UPDATE adresser SET land = 'Danmark' WHERE art = 'S'");
                pg_close($otherConnection);
                TestDatabase::query($master, "UPDATE online SET db = $1, regnskabsaar = 1 WHERE db = $2 AND brugernavn = 'chartest'", [$other->name(), $database->name()]);
                $switched = $this->http('POST', '/finans/saftCreator.php', $fields);
                self::assertSame(400, $switched['status'], substr($switched['body'], 0, 1000));
                self::assertStringContainsString('Regnskabet er skiftet', $switched['body']);
            } finally {
                TestDatabase::query($master, 'DELETE FROM online WHERE db = $1', [$other->name()]);
                $other->release();
            }
            $expired = $this->http('POST', '/finans/saftCreator.php', $fields);
            self::assertStringNotContainsString('attachment;', $expired['headers']);
            self::assertStringContainsString('logud.php', $expired['body']);
        } finally {
            TestDatabase::query($master, 'DELETE FROM online WHERE db = $1', [$database->name()]);
            pg_close($master);
            pg_close($tenant);
            $database->release();
            unlink($this->jar);
        }
    }

    /** @param array<string,scalar|null> $row @return void */
    private function insert(PgSql\Connection $connection, string $table, array $row): void
    {
        $columns = array_map(static fn($column) => pg_escape_identifier($connection, $column), array_keys($row));
        $placeholders = array_map(static fn($index) => '$' . $index, range(1, count($row)));
        TestDatabase::query($connection, 'INSERT INTO ' . pg_escape_identifier($connection, $table) . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', $placeholders) . ')', array_values($row));
    }

    /** @return array<string,string> Hidden inputs from the actual report form. */
    private function fields(string $body): array
    {
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $body, $matches, PREG_SET_ORDER);
        $fields = [];
        foreach ($matches as $match) {
            $fields[$match[1]] = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
        }
        self::assertArrayHasKey('saft_token', $fields, substr($body, -1500));
        return $fields;
    }

    /** @param array<string,string> $fields @return array{status:int,body:string,headers:string} */
    private function http(string $method, string $path, array $fields = []): array
    {
        $handle = curl_init($this->base . $path);
        $headers = '';
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_COOKIEFILE => $this->jar, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                $headers .= $line;
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $body = curl_exec($handle);
        self::assertNotFalse($body, 'HTTP failed: ' . curl_error($handle));
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        return ['status' => $status, 'body' => (string) $body, 'headers' => $headers];
    }
}
