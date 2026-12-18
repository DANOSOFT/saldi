<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-952: the document viewer of a case (sager/view_bilag_sager.php?sag_id=…) stopped after
 * <div class="swiper-wrapper"> when the case had no documents: $bilag_id was only filled in the document loop, so
 * count($bilag_id) got null and PHP 8 threw a TypeError.
 *
 * Pins: a case without documents gets the whole page with «Der er ingen bilag»; a case with documents still gets one
 * slide per document and no empty-list text; the case id reaches the query and the file paths as an integer (SQL
 * escaping convention for the edited block). The page is run from its first statement after the includes
 * (session, connect.php, online.php) against fixture rows.
 *
 * History:
 * 20261218 CL/MMR Created.
 * 20261218 CL/MMR The case id is read as an integer.
 */
#[RunTestsInSeparateProcesses]
final class ViewCaseDocumentsTest extends TestCase
{
    /** @param array<int, array<string, string>> $documents bilag rows for the case */
    private static function render(array $documents, string $caseId = '12'): string
    {
        $GLOBALS['__documents'] = $documents;
        eval('
            function db_escape_string($s) { return addslashes((string) $s); }
            function db_select($q, $where = "") { $GLOBALS["__queries"][] = $q; return new ArrayIterator(strpos($q, "from bilag") !== false ? $GLOBALS["__documents"] : []); }
            function db_fetch_array($r) {
                if (!$r instanceof ArrayIterator || !$r->valid()) { return false; }
                $row = $r->current();
                $r->next();
                return $row;
            }
            function findtekst($key, $sprog_id = 1) { $parts = explode("|", (string) $key, 2); return $parts[1] ?? $parts[0]; }
        ');
        require_once dirname(__DIR__, 3) . '/includes/std_func.php';

        $src = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3) . '/sager/view_bilag_sager.php'));
        $includes = 'include("../includes/std_func.php");';
        $start = strpos($src, $includes);
        self::assertNotFalse($start, 'the page start is gone from sager/view_bilag_sager.php');
        $start += strlen($includes);

        $GLOBALS['__queries'] = [];
        $_GET = ['sag_id' => $caseId];
        $_SERVER['SERVER_NAME'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/saldi/sager/view_bilag_sager.php?sag_id=12';
        // the page runs at top level, where online.php has set $db and $sprog_id
        $db = 'test_1';
        $GLOBALS['sprog_id'] = 1;
        $sprog_id = 1;

        ob_start();
        try {
            eval(substr($src, $start));
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    public function test_a_case_without_documents_gets_the_whole_page_with_the_empty_text(): void
    {
        $html = self::render([]);

        self::assertStringContainsString('Der er ingen bilag', $html);
        self::assertSame(1, substr_count($html, '<div class="swiper-slide">'));
        self::assertStringContainsString('</html>', $html, 'the page is drawn to the end');
    }

    public function test_the_case_id_is_read_as_an_integer(): void
    {
        $html = self::render([['id' => '6', 'navn' => 'Foto', 'filtype' => 'jpg']], "12' OR '1'='1");

        self::assertSame(["select * from bilag where assign_to='sager' and assign_id='12' order by datotid asc"], $GLOBALS['__queries']);
        self::assertStringContainsString('<object data="../bilag/test_1/12/6.jpg" class="image_style">', $html);
    }

    public function test_a_case_with_documents_gets_one_slide_per_document(): void
    {
        $html = self::render([
            ['id' => '5', 'navn' => 'Tegning', 'filtype' => 'pdf'],
            ['id' => '6', 'navn' => 'Foto', 'filtype' => 'jpg'],
        ]);

        self::assertStringNotContainsString('Der er ingen bilag', $html);
        self::assertSame(2, substr_count($html, '<div class="swiper-slide">'));
        self::assertStringContainsString('<object data="../bilag/test_1/12/6.jpg" class="image_style">', $html);
        self::assertStringContainsString('</html>', $html);
    }
}
