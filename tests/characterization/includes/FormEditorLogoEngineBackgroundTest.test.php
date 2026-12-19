<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The form editor stamps the logo of a language onto the background the print engine picks for that language (SST-1108).
 *
 * includes/formfunk.php formularprint() picks, for a form language other than Dansk, <lang>_faktura_bg.pdf, then
 * faktura_bg.pdf, then <lang>_bg.pdf, then bg.pdf. fe_logo_stamp_lang() stamped only english_bg.pdf (and an existing
 * english_<group>.pdf), so with the user's own faktura_bg.pdf an English invoice printed on faktura_bg.pdf: with the Danish
 * logo place, or with no logo when only the English form was saved (Saul and Greptile on PR #1199).
 *
 * Runs in a temporary folder (logolib/1 with a logo, the page's working directory one level below, as systemdata/ is). The
 * database calls are stubs that answer the LOGO row's place. pdftoppm and convert are stand-ins on PATH that copy the
 * contents of their input files into their output file, so a stamped file shows which background it was made from.
 *
 * History:
 * 20261217 CL/MMR Created.
 */
#[RunTestsInSeparateProcesses]
final class FormEditorLogoEngineBackgroundTest extends TestCase
{
    private string $root = '';
    private string $dir = '';
    private string $originalPath = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/fe-logo-engine-' . bin2hex(random_bytes(6));
        $this->dir = $this->root . '/logolib/1';
        mkdir($this->root . '/systemdata', 0777, true);
        mkdir($this->root . '/bin', 0777, true);
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir . '/fe_logo.png', "LOGO\n");

        // pdftoppm -png -r 200 -f 1 -l 1 <pdf> <prefix>: the page as <prefix>-1.png
        file_put_contents($this->root . '/bin/pdftoppm', "#!/bin/sh\nfor a; do prev=\"\$cur\"; cur=\"\$a\"; done\ncat \"\$prev\" > \"\$cur-1.png\"\n");
        // convert <in...> <options> <out>: the contents of every input file in the output, a white page when there is none
        file_put_contents($this->root . '/bin/convert', "#!/bin/sh\nfor a; do out=\"\$a\"; done\nbuf=''\nfor a; do [ \"\$a\" != \"\$out\" ] && [ -f \"\$a\" ] && buf=\"\$buf\$(cat \"\$a\")\"; done\n[ -f \"\$out\" ] && buf=\"\$(cat \"\$out\")\$buf\"\n[ -z \"\$buf\" ] && buf='WHITE'\nprintf '%s\\n' \"\$buf\" > \"\$out\"\n");
        chmod($this->root . '/bin/pdftoppm', 0755);
        chmod($this->root . '/bin/convert', 0755);
        $this->originalPath = (string) getenv('PATH');
        putenv('PATH=' . $this->root . '/bin:' . $this->originalPath);
        chdir($this->root . '/systemdata');

        eval('
            function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }
            function db_select($q, $spor = "") { return stripos($q, "upper(beskrivelse)=\'LOGO\'") !== false ? "logo" : null; }
            function db_fetch_array($r) { return $r === "logo" ? array("xa" => 20, "ya" => 270, "xb" => 35, "yb" => 20) : false; }
            function db_modify($q, $spor = "") { return true; }
        ');
        require_once dirname(__DIR__, 3) . '/includes/formEditorState.php';
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->originalPath);
        if ($this->root !== '' && is_dir($this->root)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->root);
        }
    }

    public function testAnEnglishSaveStampsTheInvoiceBackgroundTheEngineTakesForEnglish(): void
    {
        file_put_contents($this->dir . '/faktura_bg.pdf', "OWN-FAKTURA\n");
        file_put_contents($this->dir . '/bg.pdf', "OWN-BG\n");

        fe_composite_logo(1, 4, 'English');

        $english = $this->dir . '/english_faktura_bg.pdf';
        self::assertFileExists($english, 'the engine takes english_faktura_bg.pdf before faktura_bg.pdf for an English invoice');
        self::assertStringContainsString('OWN-FAKTURA', (string) file_get_contents($english), "it is the user's invoice background");
        self::assertStringContainsString('LOGO', (string) file_get_contents($english), 'with the logo');
        self::assertSame("OWN-FAKTURA\n", (string) file_get_contents($this->dir . '/faktura_bg.pdf'), "the Danish invoice background keeps the Danish form's logo place (none saved)");
        self::assertStringContainsString('OWN-BG', (string) file_get_contents($this->dir . '/english_bg.pdf'), 'english_bg.pdf is stamped over bg.pdf, as before');
        self::assertFileDoesNotExist($this->dir . '/english_tilbud_bg.pdf', 'no copy for a group the user has no background for');
    }

    public function testTheGroundOfAnEnglishFileFollowsTheEngineOrder(): void
    {
        file_put_contents($this->dir . '/faktura_bg.pdf', "OWN-FAKTURA\n");
        file_put_contents($this->dir . '/english_bg.pdf', "OWN-ENGLISH-BG\n");

        $plan = fe_logo_stamp_plan($this->dir, 'english_', fe_logo_meta_load($this->dir));

        self::assertSame(['english_bg', 'english_faktura_bg'], array_keys($plan));
        self::assertSame(['english_faktura_bg', 'faktura_bg', 'english_bg', 'bg'], $plan['english_faktura_bg']);
        self::assertSame($this->dir . '/faktura_bg.pdf', fe_logo_user_file_of($this->dir, $plan['english_faktura_bg'], fe_logo_meta_load($this->dir)));
    }

    public function testTheEnglishCopyFallsBackToTheEnglishBackgroundWhenTheInvoiceBackgroundIsDeleted(): void
    {
        file_put_contents($this->dir . '/faktura_bg.pdf', "OWN-FAKTURA\n");
        file_put_contents($this->dir . '/english_bg.pdf', "OWN-ENGLISH-BG\n");
        fe_composite_logo(1, 4, 'English');

        unlink($this->dir . '/faktura_bg.pdf');   // logoupload.php deletes the file, then tells the editor
        fe_logo_background_changed(1, 'faktura_bg', true);

        $english = (string) file_get_contents($this->dir . '/english_faktura_bg.pdf');
        self::assertStringContainsString('OWN-ENGLISH-BG', $english, 'the ground is the file the engine would take next, not a white page');
        self::assertStringNotContainsString('OWN-FAKTURA', $english);
        self::assertSame(1, substr_count($english, 'LOGO'), 'the logo once, not stamped over an earlier stamp');
    }

    public function testADanishSaveStillStampsOnlyItsOwnFiles(): void
    {
        file_put_contents($this->dir . '/faktura_bg.pdf', "OWN-FAKTURA\n");

        fe_composite_logo(1, 4, 'Dansk');

        self::assertStringContainsString('OWN-FAKTURA', (string) file_get_contents($this->dir . '/faktura_bg.pdf'));
        self::assertStringContainsString('WHITE', (string) file_get_contents($this->dir . '/bg.pdf'), 'bg.pdf without a background of its own is a white page, as before');
        self::assertSame(['bg', 'faktura_bg'], array_values(array_filter(array_map(static fn ($f) => basename($f, '.pdf'), glob($this->dir . '/*.pdf') ?: []), static fn ($n) => strpos($n, 'fe_') !== 0)));
    }
}
