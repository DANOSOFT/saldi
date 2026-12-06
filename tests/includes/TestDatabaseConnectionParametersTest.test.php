<?php
// 20261206 CDX/ASR Check libpq parameter encoding for boundary input without authenticating or storing a credential.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../characterization/support/database/TestDatabase.php';

final class TestDatabaseConnectionParametersTest extends TestCase
{
    public function testZeroIsPreservedAsAConnectionParameter(): void
    {
        $previous=getenv('SALDI_CHAR_PGPASS');
        try {
            putenv('SALDI_CHAR_PGPASS=' . (string)0);
            self::assertStringContainsString("password='" . (string)0 . "'",TestDatabase::connectionString('encoding_fixture'));
        } finally {
            putenv($previous === false ? 'SALDI_CHAR_PGPASS' : 'SALDI_CHAR_PGPASS=' . $previous);
        }
    }
}
