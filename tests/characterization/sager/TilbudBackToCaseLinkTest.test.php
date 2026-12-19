<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * SST-972: «Tilbage til sag» in the left menu of the offer page (sager/tilbud.php) linked to
 * sager.php?function=vis_sag. sager.php only reads «funktion», so the link opened the case list instead of the case.
 *
 * Pins: the link opens funktion=vis_sag for the page's own case (sag_id), and no Stillads page links to a «function»
 * parameter that sager.php does not read. vis_sag() takes the customer (konto_id) from the case itself.
 *
 * History:
 * 20261218 CL/MMR Created.
 */
final class TilbudBackToCaseLinkTest extends TestCase
{
    public function test_back_to_case_opens_the_case(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 3) . '/sager/tilbud.php');

        self::assertSame(1, preg_match('~<li><a href=\\\\"([^"\\\\]*)\\\\">".findtekst\(\'2813\|Tilbage til sag\'~', $src, $m), 'the «Tilbage til sag» link is in the left menu');
        self::assertSame('sager.php?funktion=vis_sag&amp;sag_id=$id', $m[1]);
        self::assertStringContainsString('$id=if_isset($_GET[\'sag_id\']);', $src, '$id is the case id');
    }

    public function test_no_stillads_page_links_to_a_function_parameter(): void
    {
        $found = [];
        foreach (glob(dirname(__DIR__, 3) . '/sager/*.php') ?: [] as $file) {
            if (preg_match('~sager\.php\?function=~', (string) file_get_contents($file))) {
                $found[] = basename($file);
            }
        }

        self::assertSame([], $found, 'sager.php reads «funktion», not «function»');
    }
}
