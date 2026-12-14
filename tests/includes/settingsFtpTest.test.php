<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Finans › Bilagsopbevaring «Test forbindelse» (settings_ftp_test()): the settings row is read once, and a stored
 * folder the voucher transfers would refuse is reported as 'folder' before any connection (SST-1052).
 * Runs in separate processes because it stubs db_select()/db_fetch_array().
 */
#[RunTestsInSeparateProcesses]
final class settingsFtpTest extends TestCase
{
    /**
     * @param list<array<string, string>> $rows
     */
    private function load(array $rows): void
    {
        $GLOBALS['stubReads'] = 0;
        $GLOBALS['stubRows'] = $rows;
        if (!function_exists('db_select')) {
            eval('function db_select($q, $w = "", $m = false) { return $q; }
                  function db_fetch_array($q) { $GLOBALS["stubReads"]++; return array_shift($GLOBALS["stubRows"]); }');
        }
        require_once __DIR__ . '/../../includes/settings/components.php';
        require_once __DIR__ . '/../../includes/settings/actions.php';
    }

    /**
     * @return array<string, string>
     */
    private function row(string $host, string $folder): array
    {
        return array('box1' => $host, 'box2' => 'bruger', 'box3' => 'kode', 'box4' => $folder, 'box5' => 'dokumenter');
    }

    public function testRefusedFolderIsReportedWithoutConnectingAndWithOneRead(): void
    {
        $this->load(array($this->row('ftp.example.test/', 'Arkiv;2026'), $this->row('ftp.example.test/', 'Arkiv+2026')));
        $this->assertSame('folder', settings_ftp_test());
        $this->assertSame(1, $GLOBALS['stubReads']);
    }

    public function testOrdinaryFolderGoesOnToTheConnectionTestWithOneRead(): void
    {
        // An empty server stops the test before any connection, after the folder check passed.
        $this->load(array($this->row('', 'Arkiv+2026'), $this->row('', 'Arkiv;2026')));
        $this->assertSame('fail', settings_ftp_test());
        $this->assertSame(1, $GLOBALS['stubReads']);
    }

    public function testTheActionPassesTheSingleResultOn(): void
    {
        $this->load(array($this->row('ftp.example.test/', 'Arkiv;2026'), $this->row('ftp.example.test/', 'Arkiv+2026')));
        $this->assertSame('settingsSection.php?s=finance.document_storage&ftp=folder', settings_run_action(array('run' => 'ftp_test'), 'settingsSection.php?s=finance.document_storage'));
        $this->assertSame(1, $GLOBALS['stubReads']);
    }
}
