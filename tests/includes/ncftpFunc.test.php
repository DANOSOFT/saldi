<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/ncftpFunc.php';

/**
 * ncftpRun() takes the FTP settings a user saved under Indstillinger and hands them to ncftp.
 * A fake ncftp in a temp folder records what it was given, so the tests can show that valid
 * values arrive unchanged and that other values never reach a shell (SST-1052).
 */
final class ncftpFunc extends TestCase
{
    private string $root = '';
    private string $work = '';
    private mixed $savedExecPath = null;
    private string|false $savedErrorLog = false;

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('proc_open is not available');
        }
        $this->root = sys_get_temp_dir() . '/ncftpFunc_' . bin2hex(random_bytes(4));
        $this->work = $this->root . '/work';
        mkdir($this->root . '/bin', 0777, true);
        mkdir($this->work, 0777, true);
        // The fake ncftp writes its arguments (one per line), its stdin and its working folder next to itself.
        $stub = "#!/bin/sh\n"
            . "dir=\$(dirname \"\$0\")\n"
            . "printf '%s\\n' \"\$#\" > \"\$dir/argc\"\n"
            . "for a in \"\$@\"; do printf '%s\\n' \"\$a\"; done > \"\$dir/args\"\n"
            . "cat > \"\$dir/stdin\"\n"
            . "pwd > \"\$dir/cwd\"\n"
            . "echo 'ncftp output'\n";
        file_put_contents($this->root . '/bin/ncftp', $stub);
        chmod($this->root . '/bin/ncftp', 0755);
        $this->savedExecPath = $GLOBALS['exec_path'] ?? null;
        $GLOBALS['exec_path'] = $this->root . '/bin';
        // A refused call writes one line to the PHP error log; keep it in the temp folder.
        $this->savedErrorLog = ini_get('error_log');
        ini_set('error_log', $this->root . '/php-error.log');
    }

    protected function tearDown(): void
    {
        $GLOBALS['exec_path'] = $this->savedExecPath;
        ini_set('error_log', (string)$this->savedErrorLog);
        if ($this->root === '' || !is_dir($this->root)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            ($item->isDir() && !$item->isLink()) ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    private function stubRan(): bool
    {
        return file_exists($this->root . '/bin/args');
    }

    public function testValidValuesReachNcftpUnchanged(): void
    {
        $ok = ncftpRun('ftp.example.test', 'bruger', 'kode%21', array('cd bilag', 'cd kladde_7', 'get bilag_12', 'bye'), $this->work, 'ftplog');

        $this->assertTrue($ok);
        $this->assertSame("1\n", file_get_contents($this->root . '/bin/argc'));
        $this->assertSame("ftp://bruger:kode%21@ftp.example.test\n", file_get_contents($this->root . '/bin/args'));
        $this->assertSame("cd bilag\ncd kladde_7\nget bilag_12\nbye\n", file_get_contents($this->root . '/bin/stdin'));
        $this->assertSame(realpath($this->work) . "\n", file_get_contents($this->root . '/bin/cwd'));
        $this->assertSame("ncftp output\n", file_get_contents($this->work . '/ftplog'));
    }

    public function testLogIsOverwrittenOrAppended(): void
    {
        ncftpRun('h', 'u', 'p', array('bye'), $this->work, 'ftplog');
        ncftpRun('h', 'u', 'p', array('bye'), $this->work, 'ftplog', true);
        $this->assertSame("ncftp output\nncftp output\n", file_get_contents($this->work . '/ftplog'));

        ncftpRun('h', 'u', 'p', array('bye'), $this->work, 'ftplog');
        $this->assertSame("ncftp output\n", file_get_contents($this->work . '/ftplog'));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function shellCharacters(): array
    {
        return array(
            'semicolon in server' => array('h;x;', 'u', 'p'),
            'pipe in user' => array('h', 'u|x', 'p'),
            'dollar and parentheses in user' => array('h', 'u$(x)', 'p'),
            'backticks in password' => array('h', 'u', 'p`x`'),
            'quotes in password' => array('h', 'u', "p' ; x ; '"),
            'ampersand in server' => array('h&&x', 'u', 'p'),
        );
    }

    /**
     * @dataProvider shellCharacters
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('shellCharacters')]
    public function testShellCharactersArePassedAsOneLiteralArgument(string $host, string $user, string $pass): void
    {
        ncftpRun($host, $user, $pass, array('bye'), $this->work, 'ftplog');

        $this->assertSame("1\n", file_get_contents($this->root . '/bin/argc'));
        $this->assertSame('ftp://' . $user . ':' . $pass . '@' . $host . "\n", file_get_contents($this->root . '/bin/args'));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function controlCharacters(): array
    {
        return array(
            'line break in server' => array("h\nx", 'u', 'p', 'bilag'),
            'line break in user' => array('h', "u\nx", 'p', 'bilag'),
            'carriage return in password' => array('h', 'u', "p\r", 'bilag'),
            'line break in folder' => array('h', 'u', 'p', "bilag\nx"),
            'nul byte in folder' => array('h', 'u', 'p', "bilag\0x"),
            'tab in server' => array("h\tx", 'u', 'p', 'bilag'),
        );
    }

    /**
     * @dataProvider controlCharacters
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('controlCharacters')]
    public function testControlCharactersStopTheCallBeforeNcftpStarts(string $host, string $user, string $pass, string $folder): void
    {
        $ok = ncftpRun($host, $user, $pass, array("cd $folder", 'get bilag_1', 'bye'), $this->work, 'ftplog');

        $this->assertFalse($ok);
        $this->assertFalse($this->stubRan());
        $this->assertFileDoesNotExist($this->work . '/ftplog');
    }

    public function testFtpValueIsSafe(): void
    {
        $this->assertTrue(ftpValueIsSafe('ftp.example.test/'));
        $this->assertTrue(ftpValueIsSafe('Bilag og dokumenter æøå'));
        $this->assertTrue(ftpValueIsSafe(''));
        $this->assertTrue(ftpValueIsSafe(null));
        $this->assertFalse(ftpValueIsSafe("a\nb"));
        $this->assertFalse(ftpValueIsSafe("a\rb"));
        $this->assertFalse(ftpValueIsSafe("a\x7fb"));
    }

    public function testCommandsThatAreNotAListRunNothing(): void
    {
        // e.g. file() returned false because the command file could not be read
        $this->assertFalse(ncftpRun('h', 'u', 'p', false, $this->work, 'ftplog'));
        $this->assertFalse($this->stubRan());
    }

    public function testCanRunMatchesWhatRunAccepts(): void
    {
        $this->assertTrue(ncftpCanRun('h', 'u', 'p', array('cd bilag', 'bye')));
        $this->assertTrue(ncftpCanRun('h', 'u;x', 'p`x`', array('cd a b', 'bye')));
        $this->assertFalse(ncftpCanRun('h', 'u', 'p', array('cd a;b', 'bye')));
        $this->assertFalse(ncftpCanRun('h', 'u', 'p', array("cd bilag\t", 'bye')));
        $this->assertFalse(ncftpCanRun("h\n", 'u', 'p', array('bye')));
        $this->assertFalse(ncftpCanRun('h', 'u', 'p', false));
        $this->assertFalse($this->stubRan());
    }

    /**
     * ncftp's command parser ends a command at ";", so folder and file names on a command line must not contain it.
     * Other characters stay ordinary text.
     */
    public function testCommandLinesRefuseSemicolonOnly(): void
    {
        foreach (array('cd bilag;x', 'cd bilag ; x', 'put a;b', ';') as $line) {
            $this->assertFalse(ncftpCanRun('h', 'u', 'p', array($line, 'bye')), $line);
            $this->assertFalse(ncftpRun('h', 'u', 'p', array($line, 'bye'), $this->work, 'ftplog'), $line);
        }
        $this->assertFalse($this->stubRan());
        foreach (array('set confirm-close no', 'put kreditor.csv kreditor.csv', ' delete afdelinger.csv', 'cd Bilag 2026', 'cd Arkiv+2026',
            'cd Salg & Marketing', 'cd a!b', 'cd (2026)', 'cd a,b=c@d:e%f#g', "cd bilag\xc3\xa6", "cd bilag\xe6") as $line) {
            $this->assertTrue(ncftpCanRun('h', 'u', 'p', array($line, 'bye')), $line);
        }
        $this->assertTrue(ftpCommandValueIsSafe('Arkiv+2026'));
        $this->assertFalse(ftpCommandValueIsSafe('bilag;x'));
        $this->assertFalse(ftpCommandValueIsSafe("bilag\nx"));
        // Server, user and password are in the URL argument, not on a command line.
        $this->assertTrue(ncftpCanRun('h', 'u;x', 'p;!$`x`', array('bye')));
    }

    /**
     * When ncftp is not started because of a refused value, the PHP error log gets one line saying so,
     * without the server, user, password or folder.
     */
    public function testRefusedCallIsLoggedWithoutTheValues(): void
    {
        $this->assertFalse(ncftpRun('ftp.example.test', 'bruger7', 'hemmelig7', array('cd bilag;x', 'bye'), $this->work, 'ftplog'));
        $this->assertFalse(ncftpRun('ftp.example.test', 'bruger7', "hemmelig7\n", array('cd bilag', 'bye'), $this->work, 'ftplog'));
        $this->assertFalse($this->stubRan());
        $log = (string)file_get_contents($this->root . '/php-error.log');
        $this->assertSame(1, substr_count($log, 'ncftp not started: a stored FTP folder or file name contains ";"'));
        $this->assertSame(1, substr_count($log, 'ncftp not started: a stored FTP value (server, user, password, folder or file name) contains a control character'));
        foreach (array('ftp.example.test', 'bruger7', 'hemmelig7', 'bilag') as $value) {
            $this->assertStringNotContainsString($value, $log);
        }
    }

    public function testMissingWorkFolderRunsNothing(): void
    {
        $this->assertFalse(ncftpRun('h', 'u', 'p', array('bye'), $this->root . '/missing', 'ftplog'));
        $this->assertFalse($this->stubRan());
    }

    /**
     * Replaces the recording stub with a small FTP stand-in: put copies into bin/server, get copies back.
     * bin/mode can make it fail: "put-fails", "get-fails", "get-partial" (writes half the file, exits 7), "get-other".
     */
    private function useServerStub(string $mode = ''): void
    {
        $stub = "#!/bin/sh\n"
            . "dir=\$(dirname \"\$0\"); mkdir -p \"\$dir/server\"; mode=\$(cat \"\$dir/mode\" 2>/dev/null)\n"
            . "while IFS= read -r line; do\n"
            . "  set -- \$line\n"
            . "  case \"\$1\" in\n"
            . "    put) [ \"\$mode\" = put-fails ] && exit 3; cp \"\$2\" \"\$dir/server/\$2\" || exit 4 ;;\n"
            . "    get) [ \"\$mode\" = get-fails ] && exit 5\n"
            . "         if [ \"\$mode\" = get-partial ]; then head -c 3 \"\$dir/server/\$2\" > \"\$2\"; exit 7; fi\n"
            . "         if [ \"\$mode\" = get-other ]; then echo other > \"\$2\"; exit 0; fi\n"
            . "         cp \"\$dir/server/\$2\" \"\$2\" || exit 6 ;;\n"
            . "  esac\n"
            . "done\n"
            . "exit 0\n";
        file_put_contents($this->root . '/bin/ncftp', $stub);
        file_put_contents($this->root . '/bin/mode', $mode);
    }

    private function putVerified(): bool
    {
        return ncftpPutVerified('h', 'u', 'p', array('mkdir bilag', 'cd bilag'), array('cd bilag'), $this->work, 'upload.pdf', 'bilag_26', 'ftplog');
    }

    public function testPutVerifiedUploadsChecksAndLeavesTheCheckedCopy(): void
    {
        $this->useServerStub();
        file_put_contents($this->work . '/upload.pdf', '%PDF-1.4 new');
        $this->assertTrue($this->putVerified());
        $this->assertSame('%PDF-1.4 new', file_get_contents($this->root . '/bin/server/bilag_26'));
        $this->assertSame('%PDF-1.4 new', file_get_contents($this->work . '/bilag_26'));
        $this->assertFileExists($this->work . '/upload.pdf', 'the caller decides about the original');
        $this->assertSame(array('bilag_26', 'ftplog', 'upload.pdf'), array_values(array_diff(scandir($this->work), array('.', '..'))), 'no work folders left');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function failingTransfers(): array
    {
        return array('put fails' => array('put-fails'), 'get fails' => array('get-fails'), 'get writes part and exits 7' => array('get-partial'), 'get returns other content' => array('get-other'));
    }

    /**
     * @dataProvider failingTransfers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failingTransfers')]
    public function testPutVerifiedFailsAndKeepsTheOriginal(string $mode): void
    {
        $this->useServerStub($mode);
        file_put_contents($this->work . '/upload.pdf', '%PDF-1.4 new');
        file_put_contents($this->work . '/bilag_26', 'old download');
        $this->assertFalse($this->putVerified());
        $this->assertSame('%PDF-1.4 new', file_get_contents($this->work . '/upload.pdf'));
        $this->assertSame('old download', file_get_contents($this->work . '/bilag_26'), 'an older file is neither used nor replaced');
        $this->assertSame(array('bilag_26', 'ftplog', 'upload.pdf'), array_values(array_diff(scandir($this->work), array('.', '..'))), 'no work folders left');
    }

    public function testPutVerifiedFailsWhenTheDestinationIsADirectory(): void
    {
        $this->useServerStub();
        file_put_contents($this->work . '/upload.pdf', '%PDF-1.4 new');
        mkdir($this->work . '/bilag_26');
        $this->assertFalse($this->putVerified());
        $this->assertFileExists($this->work . '/upload.pdf');
        $this->assertDirectoryExists($this->work . '/bilag_26');
        $this->assertFileDoesNotExist($this->root . '/bin/server/bilag_26', 'nothing is sent');
    }

    public function testPutVerifiedRefusesUnsafeValuesAndMissingFiles(): void
    {
        $this->useServerStub();
        file_put_contents($this->work . '/upload.pdf', '%PDF-1.4 new');
        $this->assertFalse(ncftpPutVerified('h', 'u', 'p', array("cd bilag\t"), array('cd bilag'), $this->work, 'upload.pdf', 'bilag_26', 'ftplog'));
        $this->assertFalse(ncftpPutVerified('h', 'u', 'p', array(), array(), $this->work, 'missing.pdf', 'bilag_26', 'ftplog'));
        $this->assertFalse(ncftpPutVerified('h', 'u', 'p', array(), array(), $this->work, 'upload.pdf', '../x', 'ftplog'));
        $this->assertFileDoesNotExist($this->root . '/bin/server/bilag_26');
    }

    /**
     * The files that used to build ncftp shell commands from the FTP settings must not do so again.
     */
    public function testNoNcftpShellCommandsLeftInCode(): void
    {
        $files = array(
            'debitor/oioubl_dok.php', 'debitor/ret_genfakt.php', 'docsIncludes/emailDoc.php', 'includes/bilag.php',
            'includes/docsIncludes/emailDoc.php', 'includes/formFuncIncludes/oldSendMail.php',
            'includes/formFuncIncludes/sendMail.php', 'includes/std_func.php', 'includes/udskriv.php', 'lager/varefoto.php',
            'sager/bilag_ansatmappe.php', 'sager/bilag_body_sager.php', 'sager/bilag_mappe.php', 'sager/bilag_sager.php',
        );
        foreach ($files as $file) {
            $code = '';
            foreach (token_get_all((string) file_get_contents(__DIR__ . '/../../' . $file)) as $token) {
                if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML), true)) {
                    continue;
                }
                $code .= is_array($token) ? $token[1] : $token;
            }
            $this->assertStringNotContainsString('ncftp ftp://', $code, $file);
        }
    }
}
