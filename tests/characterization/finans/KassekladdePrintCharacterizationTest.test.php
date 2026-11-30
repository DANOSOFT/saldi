<?php
// --- tests/characterization/finans/KassekladdePrintCharacterizationTest.test.php --- 20261130 CL/LH ---
// Copyright (c) 2026 Danosoft ApS
// Licensed under the GNU General Public License, version 2 or later.
// 20261130 CL/LH Pin what a printed cash journal contains (customer report "Udskrift af kassekladder").
//
// CHARACTERIZATION suite for the print output of finans/kassekladde.php, rendered by a child process the way a
// browser GET renders it:
//
//   - every printout names its journal: a print-only header "Kassekladde N - date - note" (JOB-055, lost in #468);
//   - a posted journal prints every line, not only the grid page on screen (the grid pages by 100 lines);
//   - printing does not change the page size the user keeps for the journal on screen;
//   - an open journal prints its balance status as a plain line.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class KassekladdePrintCharacterizationTest extends CharacterizationTestCase
{
    private const LONG_TEXT = 'Rotary print check with a long voucher text that must wrap on paper instead of being cut off';

    /** @var array{0:int,1:int} */
    private static array $accounts;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$accounts = self::$fx->plainAccounts(2);
    }

    /**
     * A journal with $count lines between the two plain accounts.
     *
     * @param string $bogfort 'V' for a posted journal, '' for an open one.
     */
    private static function journal(int $count, string $bogfort, string $note, bool $balanced = true): int
    {
        [$debet, $kredit] = self::$accounts;
        $lines = [];
        for ($i = 1; $i <= $count; $i++) {
            $lines[] = [
                'bilag' => $i,
                'transdate' => '2026-11-07',
                'debet' => $debet,
                'kredit' => $balanced ? $kredit : null,
                'amount' => 10 + $i,
                'tekst' => self::LONG_TEXT . " $i",
            ];
        }
        $kladdeId = self::$fx->kladde($lines, $note);
        self::rows(
            "UPDATE kladdeliste SET bogfort = $1, kladdedate = '2026-11-07', hvem = '', tidspkt = '' WHERE id = $2",
            [$bogfort, $kladdeId]
        );
        return $kladdeId;
    }

    private function page(int $kladdeId, string $query = ''): \DOMXPath
    {
        $res = self::runChild('run_kassekladde_page.php', [$kladdeId, CharacterizationEnv::sessionId(), $query]);
        $this->assertStringContainsString("kladde_id", $res['stdout'], "the page must render.\nstderr: {$res['stderr']}");
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $res['stdout']);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($dom);
    }

    private static function gridRows(\DOMXPath $xp): int
    {
        return $xp->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' datatable ')]/tbody/tr[not(contains(@class, 'filler-row'))]")->length;
    }

    private static function text(\DOMXPath $xp, string $class): ?string
    {
        $node = $xp->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' $class ')]")->item(0);
        return $node === null ? null : trim(preg_replace('/\s+/u', ' ', $node->textContent));
    }

    public function testAPrintedPostedJournalShowsEveryLine(): void
    {
        $kladdeId = self::journal(150, 'V', 'Rotary 150 lines');

        $printed = $this->page($kladdeId, 'udskriv=1');
        $this->assertSame(150, self::gridRows($printed), 'the print view must hold every line of the journal');

        $screen = $this->page($kladdeId);
        $this->assertSame(100, self::gridRows($screen), 'the screen keeps its page of 100 lines after a print');
    }

    public function testTheScreenPrintIconOpensTheFullPrintView(): void
    {
        $kladdeId = self::journal(3, 'V', 'Rotary icon');

        $screen = $this->page($kladdeId);
        $link = $screen->query("//a[img[contains(@src, 'print.png')]]")->item(0);
        $this->assertNotNull($link, 'the print icon is on the page');
        $this->assertStringContainsString("kladde_id=$kladdeId", $link->getAttribute('href'));
        $this->assertStringContainsString('udskriv=1', $link->getAttribute('href'));
    }

    public function testAPrintNamesTheJournalDateAndNote(): void
    {
        $kladdeId = self::journal(2, 'V', 'Rotary november');

        foreach (['udskriv=1', ''] as $query) {
            $header = self::text($this->page($kladdeId, $query), 'kassekladde-print-header');
            $this->assertSame("Kassekladde $kladdeId – 07-11-2026 – Rotary november", $header, "query '$query'");
        }

        $open = self::journal(1, '', 'Rotary open');
        $this->assertSame("Kassekladde $open – 07-11-2026 – Rotary open", self::text($this->page($open), 'kassekladde-print-header'));
    }

    public function testAPrintedOpenJournalShowsItsBalance(): void
    {
        $balanced = self::journal(2, '', 'Rotary balanced');
        $this->assertSame('Kladden balancerer', self::text($this->page($balanced), 'kk-print-balance'));

        $unbalanced = self::journal(1, '', 'Rotary unbalanced', false);
        $this->assertSame('Difference: 11,00 DKK', self::text($this->page($unbalanced), 'kk-print-balance'));
    }

    public function testPrintHidesTheGridControls(): void
    {
        $kladdeId = self::journal(2, 'V', 'Rotary controls');
        $css = implode("\n", array_map(
            static fn(\DOMNode $n): string => $n->textContent,
            iterator_to_array($this->page($kladdeId, 'udskriv=1')->query('//style'))
        ));
        $css = preg_replace('/\s+/', ' ', $css);

        foreach (['.kassekladde-print-header', '.kk-print-balance'] as $shown) {
            $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*' . preg_quote($shown, '/') . '\s*\{\s*display:\s*block\s*!important/', $css, "$shown is shown in print");
        }
        foreach (['.datatable thead tr:nth-child(2)', '.datatable tfoot', '#footer-box', '.datatable .filler-row', '.kk-undo'] as $hidden) {
            $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*' . preg_quote($hidden, '/') . '[^{]*\{\s*display:\s*none\s*!important/', $css, "$hidden is hidden in print");
        }
    }
}
