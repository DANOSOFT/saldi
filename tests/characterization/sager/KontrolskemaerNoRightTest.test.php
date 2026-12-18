<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-973: Certificering » Vælg opens sager/kontrolskemaer.php. A user without the case right (position 2 of
 * $sag_rettigheder) got only the menu: the page skipped its view and printed nothing in its place.
 *
 * Pins: without the right the page prints the standard no-access text inside the content area and runs no view;
 * with the right the chosen view runs with the form id and the text is not shown. The block between the menu
 * include and the end of the content area is lifted out of the page script and run here.
 *
 * History:
 * 20261218 CL/MMR Created.
 */
#[RunTestsInSeparateProcesses]
final class KontrolskemaerNoRightTest extends TestCase
{
    private static function render(string $rights): string
    {
        eval('
            function findtekst($key, $sprog_id = 1) { $parts = explode("|", (string) $key, 2); return $parts[1] ?? $parts[0]; }
            function kontrolskemaliste($id) { $GLOBALS["__views"][] = ["kontrolskemaliste", $id]; print "<div class=\"maincontent\">LIST"; }
        ');
        $GLOBALS['__views'] = [];
        $src = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3) . '/sager/kontrolskemaer.php'));
        $menu = 'include ("../includes/sagsmenu.php");';
        $start = strpos($src, $menu);
        self::assertNotFalse($start, 'the menu include is gone from sager/kontrolskemaer.php');
        $start += strlen($menu);
        $end = strpos($src, 'print "</div><!-- end of maincontent -->', $start);
        self::assertNotFalse($end);

        $sag_rettigheder = $rights;
        $funktion = 'kontrolskemaliste';
        $skema_id = '4';
        $sprog_id = 1;
        ob_start();
        try {
            eval(substr($src, $start, $end - $start));
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    public function test_a_user_without_the_case_right_gets_the_no_access_text(): void
    {
        $html = self::render('11011111');

        self::assertStringContainsString('<div class="maincontent">', $html, 'the text sits in the content area');
        self::assertStringContainsString('Du har ikke adgang til denne funktion. Kontakt din administrator.', $html);
        self::assertSame([], $GLOBALS['__views'], 'no view runs');
    }

    public function test_a_user_with_the_case_right_gets_the_view(): void
    {
        $html = self::render('11111111');

        self::assertSame([['kontrolskemaliste', '4']], $GLOBALS['__views']);
        self::assertStringNotContainsString('Du har ikke adgang', $html);
    }
}
