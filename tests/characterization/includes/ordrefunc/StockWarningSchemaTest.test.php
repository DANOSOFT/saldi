<?php
// 20261113 CDX/NTR SD-599 A table in a different schema must not block this tenant's warning log setup.
// 20261214 CDX/NTR Check index creation, repeated setup and the standalone setting fallback.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class StockWarningSchemaTest extends CharacterizationTestCase
{
    public function test_another_schema_does_not_hide_the_missing_tenant_log(): void
    {
        self::rows('CREATE SCHEMA sd599_other');
        self::rows('CREATE TABLE sd599_other.order_stock_warning_log (id integer)');
        self::rows('DROP TABLE IF EXISTS order_stock_warning_log');
        $item = self::$fx->item(['stocked' => false]);
        try {
            $args = [CharacterizationEnv::testDb(), $item['id'], 'ensure', 0, 'legacy'];
            $out = $this->runChildJson('run_stock_warning.php', $args);
            self::assertTrue($out['ready']);
            self::assertCount(1, self::rows("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'order_stock_warning_log'"));
            self::assertTrue($this->runChildJson('run_stock_warning.php', $args)['ready']);
            self::assertCount(1, self::rows("SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND tablename = 'order_stock_warning_log' AND indexname = 'idx_oswl_ordre'"));
        } finally {
            self::rows('DROP SCHEMA sd599_other CASCADE');
        }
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
