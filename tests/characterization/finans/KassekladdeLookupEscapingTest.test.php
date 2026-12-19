<?php
// --- tests/characterization/finans/KassekladdeLookupEscapingTest.test.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261129 LH B2 follow-up: the kassekladde lookup views must HTML-escape account, party and line texts from an imported SAF-T file.
//             Static guard; the rendering needs a tenant DB.
// 20261212 CDX/AST Cover display of imported data in draft lookups.

use PHPUnit\Framework\TestCase;

final class KassekladdeLookupEscapingTest extends TestCase
{
    private static function src(string $file): string
    {
        $path = __DIR__ . '/../../../finans/kassekladde_includes/' . $file;
        $s = file_get_contents($path);
        self::assertIsString($s, $path);
        return $s;
    }

    public function testFinanceLookupEscapesAccountDescription(): void
    {
        $s = self::src('financeLookup.php');
        self::assertStringNotContainsString('<b>$kontobeskrivelse[$y]</font>', $s);
        self::assertStringNotContainsString('$href $kontobeskrivelse[$y]</font>', $s);
        self::assertSame(2, substr_count($s, 'htmlspecialchars((string) $kontobeskrivelse[$y]'));
    }

    /** @return array<string,array{string}> */
    public static function partyLookups(): array
    {
        return array('creditor' => array('creditorLookup.php'), 'debitor' => array('debitorLookup.php'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('partyLookups')]
    public function testPartyLookupEscapesNameAndAddress(string $file): void
    {
        $s = self::src($file);
        self::assertStringNotContainsString(". stripslashes(\$row['firmanavn']) .", $s);
        foreach (array('kontonr', 'addr1', 'addr2', 'postnr', 'bynavn', 'kontakt', 'tlf') as $k) {
            self::assertStringNotContainsString("\$tmp \$row[$k]</a>", $s, $k);
            self::assertStringContainsString("htmlspecialchars((string) \$row['$k']", $s, $k);
        }
        self::assertStringContainsString("htmlspecialchars((string) stripslashes(\$row['firmanavn'])", $s);
    }

    public function testOpenPostEscapesLineDescription(): void
    {
        $s = self::src('openpost_inc.php');
        self::assertStringNotContainsString('<td>$beskrivelse</td>', $s);
        self::assertStringContainsString('htmlspecialchars((string) $beskrivelse', $s);
        foreach (array('accountNo', 'accountName', 'invoiceNo') as $k) {
            self::assertStringNotContainsString('$tmp $' . $k . '[$x]</a>', $s, $k);
            self::assertStringContainsString('htmlspecialchars((string) $' . $k . '[$x]', $s, $k);
        }
    }

    public function testEscapeExpressionRendersMarkupInert(): void
    {
        $GLOBALS['charset'] = 'UTF-8';
        $v = '<b>Ledger</b> & "x"';
        $out = htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, $GLOBALS['charset'] ?? 'UTF-8');
        self::assertSame('&lt;b&gt;Ledger&lt;/b&gt; &amp; &quot;x&quot;', $out);
    }
}
