<?php
// --- tests/characterization/finans/KassekladdeHeaderSpacingTest.test.php --- 20261217 CL/MMR ---
// Copyright (c) 2026 Danosoft ApS
// Licensed under the GNU General Public License, version 2 or later.
// 20261217 CL/MMR SST-1055 Pin the spacing of the "Balance Diff", "u/m" and "Position" headers and the centred drag handle.
//                 The temporary page file is checked and removed without hiding errors (Codex round 1).
//
// CHARACTERIZATION suite for the right-hand header cells of an open cash journal (finans/kassekladde.php), rendered
// by a child process the way a browser GET renders it:
//
//   - "Balance Diff", "u/m" and "Position" have horizontal padding and do not wrap, so they stay apart in a narrow window;
//   - the drag handle on an existing line is centred under "Position".
//
// Screen only: on paper the generic @media print rule (td, th { white-space: normal !important }) still lets the
// headers wrap so the grid fits the page; that is unchanged.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class KassekladdeHeaderSpacingTest extends CharacterizationTestCase
{
    /** @var array{0:int,1:int} */
    private static array $accounts;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$accounts = self::$fx->plainAccounts(2);
    }

    /** An open journal with two balanced lines between the two plain accounts. */
    private static function journal(): int
    {
        [$debet, $kredit] = self::$accounts;
        $kladdeId = self::$fx->kladde([
            ['bilag' => 1, 'transdate' => '2026-11-07', 'debet' => $debet, 'kredit' => $kredit, 'amount' => 100, 'tekst' => 'Header spacing 1'],
            ['bilag' => 2, 'transdate' => '2026-11-07', 'debet' => $debet, 'kredit' => $kredit, 'amount' => 200, 'tekst' => 'Header spacing 2'],
        ], 'Header spacing');
        self::rows(
            "UPDATE kladdeliste SET bogfort = '', kladdedate = '2026-11-07', hvem = '', tidspkt = '' WHERE id = $1",
            [$kladdeId]
        );
        return $kladdeId;
    }

    private function page(int $kladdeId, string $query = ''): \DOMXPath
    {
        $htmlFile = tempnam(sys_get_temp_dir(), 'chartest-kassekladde-');
        $this->assertIsString($htmlFile, 'a temporary file for the page HTML');
        try {
            $res = CharacterizationEnv::runChild(
                dirname(__DIR__) . '/support/run_kassekladde_page.php',
                ["kladde_id=$kladdeId" . ($query !== '' ? "&$query" : ''), CharacterizationEnv::sessionId(), $htmlFile]
            );
            $html = (string)file_get_contents($htmlFile);
        } finally {
            if (is_file($htmlFile)) {
                unlink($htmlFile);
            }
        }
        $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the page ran to its end.\nstderr: {$res['stderr']}");
        $this->assertStringContainsString('kladde_id', $html, "the page must render.\nstderr: {$res['stderr']}");

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($dom);
    }

    /** The header cell of the journal grid whose text is $label. */
    private static function header(\DOMXPath $xp, string $label): ?\DOMElement
    {
        $node = $xp->query("//thead/tr/td[normalize-space(.) = '$label']")->item(0);
        return $node instanceof \DOMElement ? $node : null;
    }

    private static function style(\DOMElement $node): string
    {
        return (string)preg_replace('/\s+/', '', strtolower($node->getAttribute('style')));
    }

    public function testRightHandHeadersHavePaddingAndDoNotWrap(): void
    {
        $kladdeId = self::journal();
        $this->page($kladdeId, "tjek=$kladdeId"); // opening the journal creates the user's settings row
        // A control account shows "Saldo Regnskab" and "Balance Diff"
        self::rows("UPDATE grupper SET box2 = $1 WHERE art = 'KASKL'", [(string)self::$accounts[0]]);

        $xp = $this->page($kladdeId);
        foreach (['Balance Diff', 'u/m', 'Position'] as $label) {
            $cell = self::header($xp, $label);
            $this->assertNotNull($cell, "the \"$label\" header is on the page");
            $style = self::style($cell);
            $this->assertStringContainsString('white-space:nowrap', $style, "\"$label\" does not wrap");
            $this->assertMatchesRegularExpression('/padding:0[a-z]*[1-9]/', $style, "\"$label\" has horizontal padding");
        }
    }

    public function testTheDragHandleIsCentredUnderPosition(): void
    {
        $kladdeId = self::journal();
        $xp = $this->page($kladdeId, "tjek=$kladdeId");

        $handles = $xp->query("//td[contains(concat(' ', normalize-space(@class), ' '), ' drag-handle ')]");
        $this->assertGreaterThanOrEqual(2, $handles->length, 'every saved line has a drag handle');
        foreach ($handles as $handle) {
            $this->assertInstanceOf(\DOMElement::class, $handle);
            $style = self::style($handle);
            $this->assertStringContainsString('text-align:center', $style, 'the drag handle is centred');
            $this->assertStringContainsString('white-space:nowrap', $style, 'the handle and its number stay on one line');
        }
    }
}
