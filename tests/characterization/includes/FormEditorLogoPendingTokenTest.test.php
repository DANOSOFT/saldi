<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Gem & aktivér in the form editor makes only the logo the saving page uploaded live (includes/formEditorState.php, SST-1112).
 *
 * An upload waits until Gem & aktivér. Before, it waited as one fe_logo_pending.png per ledger, and every save made that file
 * live: a save from another tab or user, who had not uploaded it, put the unsaved logo on every document. Now each upload waits
 * as fe_logo_pending_<token>.png and the save makes only the one with the token the page sent live.
 *
 * The login session lists the tokens it uploaded, so a token from another login is never made live or removed.
 *
 * Runs in a temporary folder: logolib/1 (the ledger), with the page's working directory one level below, as systemdata/ is.
 *
 * History:
 * 20261217 CL/MMR Created.
 */
#[RunTestsInSeparateProcesses]
final class FormEditorLogoPendingTokenTest extends TestCase
{
    private const TOKEN_A = '0123456789abcdef0123456789abcdef';
    private const TOKEN_B = 'fedcba9876543210fedcba9876543210';

    private string $root = '';
    private string $dir = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/fe-logo-pending-' . bin2hex(random_bytes(6));
        $this->dir = $this->root . '/logolib/1';
        mkdir($this->root . '/systemdata', 0777, true);
        mkdir($this->dir, 0777, true);
        chdir($this->root . '/systemdata');
        require_once dirname(__DIR__, 3) . '/includes/std_func.php';
        require_once dirname(__DIR__, 3) . '/includes/formEditorState.php';
    }

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->root);
        }
    }

    public function testASaveMakesOnlyItsOwnUploadLive(): void
    {
        // Tab A and tab B (or two users) each uploaded a logo and have not saved.
        file_put_contents($this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png', 'logo A');
        file_put_contents($this->dir . '/fe_logo_pending_' . self::TOKEN_B . '.png', 'logo B');

        self::assertSame('live', fe_logo_activate_pending(1, self::TOKEN_B));

        self::assertSame('logo B', (string) file_get_contents($this->dir . '/fe_logo.png'), "tab B's save makes tab B's logo live");
        self::assertFileExists($this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png', "tab A's upload waits for tab A's own save");
        self::assertFileDoesNotExist($this->dir . '/fe_logo_pending_' . self::TOKEN_B . '.png');
    }

    public function testASaveWithoutAnUploadLeavesTheLiveLogoAndOtherUploadsAlone(): void
    {
        file_put_contents($this->dir . '/fe_logo.png', 'live logo');
        file_put_contents($this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png', 'logo A');
        file_put_contents($this->dir . '/fe_logo_pending.png', 'shared pending from before SST-1112');

        self::assertSame('none', fe_logo_activate_pending(1, ''));

        self::assertSame('live logo', (string) file_get_contents($this->dir . '/fe_logo.png'), 'a layout save does not change the logo');
        self::assertFileExists($this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png');
    }

    public function testATokenThatIsNoUploadOfThisLedgerReachesNoFile(): void
    {
        mkdir($this->root . '/logolib/7', 0777, true);
        file_put_contents($this->root . '/logolib/7/fe_logo_pending_' . self::TOKEN_A . '.png', "ledger 7's upload");

        self::assertSame('', fe_logo_pending_path(1, '../7/fe_logo_pending_' . self::TOKEN_A));
        self::assertSame('', fe_logo_pending_path(1, strtoupper(self::TOKEN_A)));
        self::assertSame('', fe_logo_pending_path(1, self::TOKEN_A . "\n"), 'a token with a final newline is not one of ours');
        self::assertSame('missing', fe_logo_activate_pending(1, '../7/fe_logo_pending_' . self::TOKEN_A));
        self::assertSame('missing', fe_logo_activate_pending(1, self::TOKEN_B), 'an upload that is gone did not go live');
        self::assertFileDoesNotExist($this->dir . '/fe_logo.png');
        self::assertFileExists($this->root . '/logolib/7/fe_logo_pending_' . self::TOKEN_A . '.png');
    }

    public function testOldUploadsAndTheSharedFileFromBeforeAreCleanedUp(): void
    {
        $old = $this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png';
        $fresh = $this->dir . '/fe_logo_pending_' . self::TOKEN_B . '.png';
        file_put_contents($old, 'left eight days ago');
        touch($old, time() - 8 * 86400);
        file_put_contents($fresh, 'uploaded a minute ago');
        file_put_contents($this->dir . '/fe_logo_pending.png', 'shared pending from before SST-1112');
        file_put_contents($this->dir . '/fe_logo.png', 'live logo');

        fe_logo_pending_cleanup($this->dir);

        self::assertFileDoesNotExist($old);
        self::assertFileDoesNotExist($this->dir . '/fe_logo_pending.png', 'no page can make the shared file live any more');
        self::assertFileExists($fresh, 'an upload from this week waits for its save');
        self::assertFileExists($this->dir . '/fe_logo.png', 'the live logo stays');
    }

    public function testOnlyTheLoginThatUploadedMayUseItsToken(): void
    {
        $loginA = array();
        $loginB = array('csrf_token' => 'x');
        fe_logo_token_remember($loginA, 1, self::TOKEN_A);
        fe_logo_token_remember($loginA, 1, '../7/x');   // not a token: never listed

        self::assertSame(self::TOKEN_A, fe_logo_token_own($loginA, 1, self::TOKEN_A));
        self::assertSame('', fe_logo_token_own($loginB, 1, self::TOKEN_A), "another login may not save or remove login A's upload");
        self::assertSame('', fe_logo_token_own($loginA, 2, self::TOKEN_A), "the token belongs to ledger 1 only");
        self::assertSame(array(self::TOKEN_A), $loginA['fe_logo_uploads'][1]);

        fe_logo_token_forget($loginB, 1, self::TOKEN_A);
        self::assertSame(array('csrf_token' => 'x'), $loginB, 'forgetting a token the login never had changes nothing');
        fe_logo_token_forget($loginA, 1, self::TOKEN_A);
        self::assertSame('', fe_logo_token_own($loginA, 1, self::TOKEN_A), 'saved or removed: the token is spent');

        for ($i = 0; $i < 25; $i++) {
            fe_logo_token_remember($loginA, 1, sprintf('%032x', $i));
        }
        self::assertCount(20, $loginA['fe_logo_uploads'][1], 'the session keeps the last 20 uploads');
        self::assertSame(sprintf('%032x', 24), fe_logo_token_own($loginA, 1, sprintf('%032x', 24)));
    }

    public function testFjernLogoRemovesThePagesOwnUploadOnly(): void
    {
        file_put_contents($this->dir . '/fe_logo.png', 'live logo');
        file_put_contents($this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png', 'logo A');
        file_put_contents($this->dir . '/fe_logo_pending_' . self::TOKEN_B . '.png', 'logo B');

        fe_logo_remove_all(1, self::TOKEN_A);

        self::assertFileDoesNotExist($this->dir . '/fe_logo.png');
        self::assertFileDoesNotExist($this->dir . '/fe_logo_pending_' . self::TOKEN_A . '.png');
        self::assertFileExists($this->dir . '/fe_logo_pending_' . self::TOKEN_B . '.png', "another tab's upload waits for its own save");
    }
}
