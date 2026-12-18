<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SST-958: sager/mm_kontrolskemaer.php (Medarbejdermappe » Arbejdssedler/Kontrolsedler) fell back to
 * $funktion = 'kontrolskemaliste' when the address had no known «funktion». That function only exists in
 * sager/kontrolskemaer.php, so the page stopped with «Call to undefined function» (HTTP 500) after the header.
 *
 * Pins: every value the page accepts, and its fallback, is a function this page declares (comments do not count);
 * a missing or unknown value shows the control form list, the same list vis_kontrolskema() falls back to; the
 * page's own views are still selected. The selection line is lifted out of the page script and run here.
 *
 * History:
 * 20261218 CL/MMR Created.
 */
final class MmKontrolskemaerDefaultViewTest extends TestCase
{
    private static function source(): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3) . '/sager/mm_kontrolskemaer.php'));
    }

    /** @return list<string> the functions the page declares (the tokenizer skips commented-out code) */
    private static function declaredFunctions(): array
    {
        $names = [];
        $tokens = token_get_all(self::source());
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_FUNCTION) {
                for ($j = $i + 1; isset($tokens[$j]); $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $names[] = $tokens[$j][1];
                        break;
                    }
                    if (!is_array($tokens[$j])) {
                        break;
                    }
                }
            }
        }
        return $names;
    }

    private static function select(?string $value): string
    {
        self::assertSame(1, preg_match('/^\tif \(!in_array\(\$funktion, \[[^\n]*\n/m', self::source(), $selection), 'the view selection is gone');
        $funktion = $value;
        eval($selection[0]);
        return (string) $funktion;
    }

    public function test_every_allowed_view_and_the_fallback_is_declared_on_the_page(): void
    {
        self::assertSame(1, preg_match('/^\tif \(!in_array\(\$funktion, \[([^\]]*)\], true\)\) \$funktion = \'([a-z_]+)\';/m', self::source(), $m));
        $allowed = array_map(static fn (string $name): string => trim($name, " '"), explode(',', $m[1]));
        $declared = self::declaredFunctions();

        foreach ([...$allowed, $m[2]] as $name) {
            self::assertContains($name, $declared, "$name() is not declared in sager/mm_kontrolskemaer.php");
        }
    }

    /** @return array<string, array{string|null}> */
    public static function unknownValues(): array
    {
        return ['missing' => [null], 'empty' => [''], 'the old fallback' => ['kontrolskemaliste'], 'unknown' => ['phpinfo']];
    }

    #[DataProvider('unknownValues')]
    public function test_a_missing_or_unknown_value_shows_the_control_form_list(?string $value): void
    {
        self::assertSame('kontrolseddelskemaliste', self::select($value));
    }

    public function test_the_pages_own_views_are_still_selected(): void
    {
        foreach (['arbejdsseddelskemaliste', 'kontrolseddelskemaliste', 'vis_arbejdsseddel', 'vis_kontrolskema'] as $view) {
            self::assertSame($view, self::select($view));
        }
    }
}
