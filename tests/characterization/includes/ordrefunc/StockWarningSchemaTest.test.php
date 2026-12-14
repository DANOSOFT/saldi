<?php
// 20261113 CDX/NTR SD-599 A table in a different schema must not block this tenant's warning log setup.
// 20261214 CDX/NTR Check index creation, repeated setup and the standalone setting fallback.
// 20261214 CDX/NTR Verify the installer provisions the log and the upgrade preserves existing approvals.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class StockWarningSchemaTest extends CharacterizationTestCase
{
    private const INDEX_QUERY = "SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND tablename = 'order_stock_warning_log' AND indexname = 'idx_oswl_ordre'";

    public function test_new_tenant_has_the_log_index_and_upgrade_repairs_a_missing_index(): void
    {
        self::assertCount(1, self::rows(self::INDEX_QUERY));
        self::rows("INSERT INTO order_stock_warning_log (ordre_id, note) VALUES (1124, 'Existing approval')");
        self::rows('DROP INDEX idx_oswl_ordre');

        $this->applySchema();
        $this->applySchema();
        self::assertCount(1, self::rows(self::INDEX_QUERY));
        self::assertSame([['note' => 'Existing approval']], self::rows('SELECT note FROM order_stock_warning_log WHERE ordre_id = 1124'));
    }

    public function test_another_schema_does_not_hide_the_missing_tenant_log(): void
    {
        self::rows('CREATE SCHEMA sd599_other');
        self::rows('CREATE TABLE sd599_other.order_stock_warning_log (id integer)');
        self::rows('DROP TABLE IF EXISTS order_stock_warning_log');
        try {
            $this->runChildJson('run_stock_warning.php', [CharacterizationEnv::testDb(), 0, 'enabled', 0, 'fallback']);
            self::assertSame([], self::rows(self::INDEX_QUERY));
            self::assertCount(0, self::rows("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'order_stock_warning_log'"));
            $this->applySchema();
            self::assertCount(1, self::rows("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'order_stock_warning_log'"));
            self::assertCount(1, self::rows(self::INDEX_QUERY));
        } finally {
            self::rows('DROP SCHEMA sd599_other CASCADE');
        }
    }

    private function applySchema(): void
    {
        $args = [CharacterizationEnv::testDb(), 0, 'migrate', 0, 'module'];
        self::assertTrue($this->runChildJson('run_stock_warning.php', $args)['schema_applied']);
    }

    public function test_standalone_enablement_uses_the_order_settings_group(): void
    {
        $args = [CharacterizationEnv::testDb(), 0, 'enabled', 0, 'fallback'];
        self::rows("DELETE FROM settings WHERE var_name = 'stockWarningEnabled'");
        self::rows("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('stockWarningEnabled', 'other', 'on')");
        self::assertFalse($this->runChildJson('run_stock_warning.php', $args)['enabled']);
        self::rows("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('stockWarningEnabled', 'ordre', 'on')");
        self::assertTrue($this->runChildJson('run_stock_warning.php', $args)['enabled']);
    }
}
