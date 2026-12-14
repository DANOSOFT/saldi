<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The form editor's logo files (includes/formEditorState.php) stay in the ledger's own logo folder.
 *
 * Gem & aktivér passes the posted sprog to fe_composite_logo(), and fe_logo_prefix() puts it into the file names it
 * stamps. A ledger 1 user posting sprog '../7/faktura' stamped ledger 1's logo onto logolib/7/faktura_bg.pdf, ledger 7's
 * invoice background (Saul on PR #1199, 3 Dec 2026), and the editor page showed that background (fe_logo_ground()).
 *
 * Runs in a temporary folder: logolib/1 (this ledger, with a logo) and logolib/7 (another ledger, with its invoice
 * background), with the page's working directory one level below, as systemdata/ is. The database calls are stubs that
 * answer the LOGO row's place.
 *
 * History:
 * 20261207 CL/LH Created.
 *                A prefix fe_logo_meta.json kept from an earlier save is not stamped again (Codex on PR #1199).
 */
#[RunTestsInSeparateProcesses]
final class FormEditorLogoLanguageTest extends TestCase
{
    private string $root = '';
    private string $otherBackground = '';
    private string $otherBefore = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/fe-logo-lang-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/systemdata', 0777, true);
        mkdir($this->root . '/logolib/1', 0777, true);
        mkdir($this->root . '/logolib/7', 0777, true);
        // A 1x1 PNG as ledger 1's logo, and a stand-in for ledger 7's own invoice background.
        file_put_contents($this->root . '/logolib/1/fe_logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $this->otherBackground = $this->root . '/logolib/7/faktura_bg.pdf';
        $this->otherBefore = "%PDF-1.4\n% ledger 7's own invoice background\n";
        file_put_contents($this->otherBackground, $this->otherBefore);
        chdir($this->root . '/systemdata');

        eval('
            function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }
            function db_select($q, $spor = "") { $GLOBALS["__fe_queries"][] = $q; return stripos($q, "upper(beskrivelse)=\'LOGO\'") !== false ? "logo" : null; }
            function db_fetch_array($r) { return $r === "logo" ? array("xa" => 20, "ya" => 270, "xb" => 35, "yb" => 20) : false; }
            function db_modify($q, $spor = "") { $GLOBALS["__fe_queries"][] = $q; return true; }
        ');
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

    public function testASaveWithAnotherLedgersPathAsLanguageLeavesThatLedgersBackgroundAlone(): void
    {
        fe_composite_logo(1, 4, '../7/faktura');

        self::assertSame($this->otherBefore, (string) file_get_contents($this->otherBackground), "ledger 7's invoice background is unchanged");
        self::assertFileDoesNotExist($this->root . '/logolib/7/fe_base_faktura_bg.pdf', 'nothing of ledger 1 is written into ledger 7');
    }

    public function testAPrefixAnEarlierSaveStoredIsNotStampedAgainWhenABackgroundChanges(): void
    {
        // fe_logo_meta.json as the code before this fix left it after a save with sprog '../7/faktura'.
        file_put_contents($this->root . '/logolib/1/fe_logo_meta.json', json_encode(['v' => 2, 'out' => [], 'langs' => [
            '../7/faktura_' => ['sprog' => '../7/faktura', 'place' => [20, 270, 35, 20]],
        ]]));

        fe_logo_background_changed(1, 'bg', false);   // a background uploaded on logoupload.php

        self::assertSame($this->otherBefore, (string) file_get_contents($this->otherBackground), "ledger 7's invoice background is unchanged");
    }

    public function testTheEditorShowsNoBackgroundFromAnotherLedger(): void
    {
        self::assertSame('', fe_logo_ground(1, 4, '../7/faktura'), "the editor does not show ledger 7's background");
    }

    public function testALanguageOfTheLedgerStillFindsItsBackground(): void
    {
        file_put_contents($this->root . '/logolib/1/english_bg.pdf', "%PDF-1.4\n");

        self::assertSame('../logolib/1/english_bg.pdf', fe_logo_ground(1, 4, 'English'));
        self::assertTrue(fe_logo_lang_ok('English'));
        self::assertTrue(fe_logo_lang_ok('Dansk'));
        self::assertFalse(fe_logo_lang_ok('../7/faktura'));
        self::assertFalse(fe_logo_lang_ok('..\\7'));
    }
}
