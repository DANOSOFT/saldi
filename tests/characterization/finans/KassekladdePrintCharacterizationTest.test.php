<?php
// --- tests/characterization/finans/KassekladdePrintCharacterizationTest.test.php --- 20261130 CL/LH ---
// Copyright (c) 2026 Danosoft ApS
// Licensed under the GNU General Public License, version 2 or later.
// 20261130 CL/LH Pin what a printed cash journal contains (customer report "Udskrift af kassekladder").
// 20261210 CL/LH Uses master's run_kassekladde_page.php (query string, HTML file) instead of its own copy of the runner.
//                A sort click in the print view's URL is not saved.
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

    /** The page's HTML for journal $kladdeId, with $query added to its URL; the runner writes it to a file. */
    private function html(int $kladdeId, string $query = ''): string
    {
        $htmlFile = (string)tempnam(sys_get_temp_dir(), 'chartest-kassekladde-');
        try {
            $res = CharacterizationEnv::runChild(
                dirname(__DIR__) . '/support/run_kassekladde_page.php',
                ["kladde_id=$kladdeId" . ($query !== '' ? "&$query" : ''), CharacterizationEnv::sessionId(), $htmlFile]
            );
            $html = (string)file_get_contents($htmlFile);
        } finally {
            @unlink($htmlFile);
        }
        $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the page ran to its end.\nstderr: {$res['stderr']}");
        $this->assertStringContainsString("kladde_id", $html, "the page must render.\nstderr: {$res['stderr']}");
        return $html;
    }

    private function page(int $kladdeId, string $query = ''): \DOMXPath
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $this->html($kladdeId, $query));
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
        $css = self::css($this->page($kladdeId, 'udskriv=1'));

        foreach (['.kassekladde-print-header', '.kk-print-balance'] as $shown) {
            $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*' . preg_quote($shown, '/') . '[^{]*\{\s*display:\s*block\s*!important/', $css, "$shown is shown in print");
        }
        foreach (['.datatable thead tr:nth-child(2)', '.datatable tfoot', '#footer-box', '.datatable .filler-row', '.kk-undo', '.kk-print-balance.kk-print-stale'] as $hidden) {
            $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*' . preg_quote($hidden, '/') . '[^{]*\{\s*display:\s*none\s*!important/', $css, "$hidden is hidden in print");
        }
    }

    /** Every style block of the page, whitespace collapsed. */
    private static function css(\DOMXPath $xp): string
    {
        $css = implode("\n", array_map(
            static fn(\DOMNode $n): string => $n->textContent,
            iterator_to_array($xp->query('//style'))
        ));
        return preg_replace('/\s+/', ' ', $css);
    }

    public function testAnOpenJournalPrintsItsTextsAndNoEditingColumns(): void
    {
        $kladdeId = self::journal(3, '', 'Rotary columns');
        $xp = $this->page($kladdeId);

        $css = self::css($xp);
        $this->assertStringNotContainsString('td:nth-child(3)', $css, 'print styles target classes, not a column position');
        $this->assertDoesNotMatchRegularExpression('/\.drag-handle[^{]*\{\s*display:\s*table-cell/', $css, 'the position handle is not forced onto paper');
        foreach (['.drag-handle', '.clip-cell', '.kk-print-off', '.dataTableForm td.kk-besk input'] as $hidden) {
            $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*' . preg_quote($hidden, '/') . '[^{]*\{\s*display:\s*none\s*!important/', $css, "$hidden is hidden in print");
        }
        $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*\.kk-print-text\s*\{\s*display:\s*inline\s*!important;\s*white-space:\s*normal/', $css, 'the text wraps on paper');

        for ($row = 1; $row <= 3; $row++) {
            $cell = $xp->query("//input[@name='besk$row']/ancestor::td[1]")->item(0);
            $this->assertNotNull($cell, "row $row has a Bilagstekst");
            $this->assertStringContainsString('kk-besk', $cell->getAttribute('class'), "row $row Bilagstekst carries its class");
            $text = $xp->query(".//span[@class='kk-print-text']", $cell)->item(0);
            $this->assertNotNull($text, "row $row has its print text");
            $this->assertSame(self::LONG_TEXT . " $row", $text->textContent);
        }

        // On paper, Bilagstekst stays under its header in every row once the hidden cells are gone
        $printed = "./td[not(contains(@class, 'kk-print-off')) and not(contains(@class, 'drag-handle')) and not(contains(@class, 'clip-cell'))]";
        $header = $xp->query("//table[contains(@class, 'dataTableForm')]/thead/tr[td[contains(@class, 'kk-besk')]]")->item(0);
        $this->assertNotNull($header, 'the Bilagstekst header carries its class');
        $position = static function (\DOMNode $tr) use ($xp, $printed): int {
            foreach ($xp->query($printed, $tr) as $i => $td) {
                if (str_contains($td->getAttribute('class'), 'kk-besk')) {
                    return $i;
                }
            }
            return -1;
        };
        $expected = $position($header);
        $rows = $xp->query("//table[contains(@class, 'dataTableForm')]/tbody/tr[.//input[starts-with(@name, 'besk')]]");
        $this->assertGreaterThanOrEqual(4, $rows->length, 'the lines and the blank line are rendered');
        foreach ($rows as $tr) {
            $this->assertSame($expected, $position($tr), 'Bilagstekst is under its header on paper');
        }
    }

    public function testAPrintedPostedJournalKeepsItsColumnsUnderTheirHeaders(): void
    {
        $kladdeId = self::journal(3, 'V', 'Rotary grid columns');
        $xp = $this->page($kladdeId, 'udskriv=1');

        $css = self::css($xp);
        foreach (['.datatable th.clip', '.datatable th.pos', '.kk-print-off', '.clip-cell'] as $hidden) {
            $this->assertMatchesRegularExpression('/@media print\s*\{[^@]*' . preg_quote($hidden, '/') . '[^{]*\{\s*display:\s*none\s*!important/', $css, "$hidden is hidden in print");
        }

        $table = "//table[contains(concat(' ', normalize-space(@class), ' '), ' datatable ')]";
        $headers = $xp->query("$table/thead/tr[1]/th[not(contains(@class, 'filler-row')) and not(contains(concat(' ', @class, ' '), ' clip ')) and not(contains(concat(' ', @class, ' '), ' pos '))]");
        $this->assertGreaterThan(5, $headers->length);
        $rows = $xp->query("$table/tbody/tr[not(contains(@class, 'filler-row'))]");
        $this->assertSame(3, $rows->length);
        foreach ($rows as $tr) {
            $cells = $xp->query("./td[not(contains(@class, 'kk-print-off')) and not(contains(@class, 'clip-cell'))]", $tr);
            $this->assertSame($headers->length, $cells->length, 'every printed line has one cell per printed header');
        }
    }

    public function testThePrintViewIgnoresASavedSearchAndKeepsIt(): void
    {
        $kladdeId = self::journal(12, 'V', 'Rotary search');
        $table = $this->page($kladdeId)->query("//table[starts-with(@id, 'datatable-kass_')]")->item(0);
        $this->assertNotNull($table);
        $gridId = substr($table->getAttribute('id'), strlen('datatable-'));

        $search = http_build_query(['search' => [$gridId => ['beskrivelse' => self::LONG_TEXT . ' 7']]]);
        $this->assertSame(1, self::gridRows($this->page($kladdeId, $search)), 'the search finds one line on screen');

        $this->assertSame(12, self::gridRows($this->page($kladdeId, 'udskriv=1')), 'the print view lists every line, not the searched one');
        $this->assertSame(1, self::gridRows($this->page($kladdeId)), 'the screen keeps the saved search');
    }

    public function testThePrintViewHasNoGridControls(): void
    {
        $kladdeId = self::journal(3, 'V', 'Rotary no controls');
        $xp = $this->page($kladdeId, 'udskriv=1');
        $wrapper = "//div[starts-with(@id, 'datatable-wrapper-kass_')]";
        $this->assertSame(1, $xp->query($wrapper)->length);
        $this->assertSame(0, $xp->query("$wrapper//form")->length, 'nothing in the print view can submit grid settings');
        $this->assertSame(0, $xp->query("$wrapper//input | $wrapper//select | $wrapper//button | $wrapper//tfoot")->length);
        $this->assertSame(0, $xp->query("$wrapper//th[@onclick]")->length, 'headers do not sort in the print view');
        $this->assertSame(1, $xp->query("$wrapper//thead/tr")->length, 'only the header row, no search row');
    }

    public function testThePrintViewLeavesTheJournalLockAlone(): void
    {
        $kladdeId = self::journal(2, 'S', 'Rotary simulated');
        self::rows("UPDATE kladdeliste SET hvem = 'chartest', tidspkt = '1764490000.5' WHERE id = $1", [$kladdeId]);
        $column = self::one("SELECT 1 AS x FROM information_schema.columns WHERE table_name = 'kladdeliste' AND column_name = 'lock_token'");
        if ($column !== null) {
            self::rows("UPDATE kladdeliste SET lock_token = 'tab-one' WHERE id = $1", [$kladdeId]);
        }

        // tjek is the lock-taking parameter of the journal's own URL; the print view must ignore it too
        $html = $this->html($kladdeId, "udskriv=1&tjek=$kladdeId");
        $this->assertStringContainsString('kassekladde-print-header', $html, 'the print view rendered');
        $this->assertStringNotContainsString('unlockKassekladdeBeacon', $html, 'closing the print tab must not release the lock');
        $row = self::one('SELECT hvem, tidspkt' . ($column !== null ? ', lock_token' : '') . ' FROM kladdeliste WHERE id = $1', [$kladdeId]);
        $this->assertSame('chartest', $row['hvem']);
        $this->assertSame('1764490000.5', $row['tidspkt']);
        if ($column !== null) {
            $this->assertSame('tab-one', $row['lock_token'], 'the print view does not take over the lock token');
        }

        $screen = $this->html($kladdeId);
        $this->assertStringContainsString('unlockKassekladdeBeacon', $screen, 'the journal tab itself still releases its lock');
    }

    public function testAPrintRequestWithGridParametersStoresNothing(): void
    {
        $kladdeId = self::journal(12, 'V', 'Rotary crafted print');
        // The grid id is kass_<user>_<journal>; read the user's part from another journal's grid
        $other = self::journal(1, 'V', 'Rotary grid id');
        $table = $this->page($other)->query("//table[starts-with(@id, 'datatable-kass_')]")->item(0);
        $gridId = preg_replace('/_\d+$/', "_$kladdeId", substr($table->getAttribute('id'), strlen('datatable-')));

        // First request for this journal's grid, so its setup row is created by the print request itself
        $query = 'udskriv=1&' . http_build_query([
            'search' => [$gridId => ['beskrivelse' => self::LONG_TEXT . ' 7']],
            'menu' => [$gridId => 'kolonner'],
        ]);
        $printed = $this->page($kladdeId, $query);
        $this->assertSame(12, self::gridRows($printed), 'the print view lists every line whatever the request carries');
        $this->assertSame(0, $printed->query("//div[starts-with(@id, 'datatable-wrapper-kass_')]//form")->length, 'no column editor in the print view');
        $scripts = implode("\n", array_map(static fn(\DOMNode $n): string => $n->textContent, iterator_to_array($printed->query('//script'))));
        $this->assertStringNotContainsString('scrollpos-datatable', $scripts, 'the print view neither saves nor resets the screen\'s scroll position');

        $this->assertSame(12, self::gridRows($this->page($kladdeId)), 'the screen is not filtered by a search sent to the print view');
    }

    public function testAPrintRequestWithASortClickStoresNoSort(): void
    {
        $kladdeId = self::journal(3, 'S', 'Rotary print sort');
        $this->page($kladdeId, "tjek=$kladdeId"); // opening the journal creates the user's settings row
        self::rows("UPDATE grupper SET box1 = 'transdate,bilag', box4 = 'asc' WHERE art = 'KASKL'");
        $before = self::rows("SELECT id, box1, box4 FROM grupper WHERE art = 'KASKL' ORDER BY id");
        $this->assertNotSame([], $before, 'the journal settings row exists');
        $this->page($kladdeId, 'udskriv=1&kksort=amount&kkdir=desc');
        $this->assertSame($before, self::rows("SELECT id, box1, box4 FROM grupper WHERE art = 'KASKL' ORDER BY id"), 'a sort in the print URL is not saved for the journal on screen');
    }
}
