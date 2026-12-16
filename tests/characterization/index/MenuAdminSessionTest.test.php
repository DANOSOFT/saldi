<?php
//
// 20261216 CL/MMR SST-1153 Created.

use PHPUnit\Framework\TestCase;

/**
 * index/menu.php on an admin session (Administrationspanel: the master database, no ledger open).
 *
 * The page always saved the user setting with `update grupper set box3='S' where art='USET' and kodenr='$bruger_id'` and
 * sent the browser on to main.php. An admin session has no grupper table and no user id, so the update failed with
 * «relation "grupper" does not exist», db_modify() showed «Uforudset hændelse», mailed fejl@ and stopped the page.
 *
 * Pins: an admin session ($db equals $sqdb) writes nothing and goes to ../index/admin_menu.php; a ledger user and an admin
 * who opened a ledger (revisor session, user id -1) still save the setting and go to main.php.
 *
 * The real index/menu.php runs in a child PHP process, from a temporary tree whose includes/connect.php, online.php and
 * std_func.php are stubs: online.php sets the session the way includes/online.php does, and db_modify() prints each
 * query instead of running it. Both paths end with exit/die before the page draws anything else.
 */
final class MenuAdminSessionTest extends TestCase
{
    private const PAGE = __DIR__ . '/../../../index/menu.php';

    private string $tree = '';

    protected function setUp(): void
    {
        $this->tree = sys_get_temp_dir() . '/menu-admin-' . bin2hex(random_bytes(6));
        mkdir($this->tree . '/index', 0700, true);
        mkdir($this->tree . '/includes', 0700, true);
        mkdir($this->tree . '/session', 0700, true);
        copy(self::PAGE, $this->tree . '/index/menu.php');
        file_put_contents($this->tree . '/includes/connect.php', "<?php\n\$sqdb = 'saldi_master_test';\n");
        file_put_contents(
            $this->tree . '/includes/online.php',
            "<?php\n\$db = getenv('MENU_TEST_DB');\n\$brugernavn = 'tester';\n\$rettigheder = '1';\n"
            . "if (getenv('MENU_TEST_USER_ID') !== '') { \$bruger_id = getenv('MENU_TEST_USER_ID'); }\n"
        );
        file_put_contents(
            $this->tree . '/includes/std_func.php',
            "<?php\nfunction db_modify(\$q, \$spor) { echo \"SQL[\" . \$q . \"]\\n\"; return '0'; }\n"
        );
        file_put_contents(
            $this->tree . '/index/run.php',
            "<?php\n\$_COOKIE['saldi_std'] = 'Testregnskab';\ninclude __DIR__ . '/menu.php';\n"
        );
    }

    protected function tearDown(): void
    {
        if ($this->tree !== '' && is_dir($this->tree)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->tree, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->tree);
        }
    }

    /** Runs index/menu.php for a session on $db with user id $userId ('' = not set) and returns its output. */
    private function runMenu(string $db, string $userId): string
    {
        $cmd = [PHP_BINARY, '-d', 'session.save_path=' . $this->tree . '/session', '-d', 'display_errors=stderr', 'run.php'];
        $env = ['MENU_TEST_DB' => $db, 'MENU_TEST_USER_ID' => $userId, 'PATH' => (string) getenv('PATH')];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->tree . '/index', $env);
        $this->assertIsResource($proc);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $this->assertStringNotContainsString('Fatal', $err, $err);
        return (string) $out;
    }

    public function test_an_admin_session_writes_nothing_and_goes_to_the_admin_menu(): void
    {
        $out = $this->runMenu('saldi_master_test', '');
        $this->assertStringNotContainsString('SQL[', $out, 'no write: the master database has no grupper table');
        $this->assertStringContainsString("parent.location.href = '../index/admin_menu.php'", $out);
        $this->assertStringNotContainsString('main.php', $out, 'main.php is the ledger front page, not the admin side');
    }

    public function test_a_ledger_user_still_saves_the_setting_and_goes_to_the_front_page(): void
    {
        $out = $this->runMenu('saldi_7', '3');
        $this->assertStringContainsString("SQL[update grupper set box3 ='S' where  art = 'USET' and kodenr = '3']", $out);
        $this->assertStringContainsString("parent.location.href = '../index/main.php'", $out);
        $this->assertStringNotContainsString('admin_menu.php', $out);
    }

    public function test_an_admin_who_opened_a_ledger_still_goes_to_the_ledger_front_page(): void
    {
        // admin/aaben_regnskab.php moves the session to the ledger as revisor; includes/online.php then sets user id -1.
        $out = $this->runMenu('saldi_7', '-1');
        $this->assertStringContainsString("kodenr = '-1']", $out);
        $this->assertStringContainsString("parent.location.href = '../index/main.php'", $out);
        $this->assertStringNotContainsString('admin_menu.php', $out);
    }
}
