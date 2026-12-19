<?php
// tests/characterization/lager/LagerstatusNoStockGroupTest.test.php
//
// SST-1184: Lager > Lagerstatus stopped with «Noget gik galt» when no item group (VG) has
// Lagerført (box8) on and the list has at least one item, e.g. with «0 lager» ticked.
// lager/lagerstatus.php filled $lagervare only in the loop over the stock-tracked groups, so with
// none it stayed unset and in_array($r2['gruppe'], $lagervare) threw a TypeError on PHP 8.
//
// The test turns Lagerført off on every item group of the throwaway tenant, posts the filter form
// with «0 lager» on and an item of an untracked group searched, and checks the report opens (an
// empty list). A second case keeps one stock-tracked group and checks its item is still listed.
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR SST-1184 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class LagerstatusNoStockGroupTest extends CharacterizationTestCase
{
    /** grupper ids of the VG groups this test turned Lagerført off on, restored in tearDown() */
    private array $stockGroupsOff = [];
    /** varer ids this test made */
    private array $itemIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CharacterizationEnv::resyncSequences(self::$tenant);
    }

    protected function tearDown(): void
    {
        foreach ($this->stockGroupsOff as $id) {
            self::rows("UPDATE grupper SET box8 = 'on' WHERE id = $1", [$id]);
        }
        $this->stockGroupsOff = [];
        foreach ($this->itemIds as $id) {
            self::rows('DELETE FROM lagerstatus WHERE vare_id = $1', [$id]);
            self::rows('DELETE FROM varer WHERE id = $1', [$id]);
        }
        $this->itemIds = [];
    }

    /** Make an item and remember it for tearDown(). */
    private function item(bool $stocked): string
    {
        $varenr = 'lsng' . bin2hex(random_bytes(4));
        $item = self::$fx->item(['varenr' => $varenr, 'stocked' => $stocked]);
        $this->itemIds[] = $item['id'];
        return $varenr;
    }

    /** The report after OK in the filter form with «0 lager» and «Vis udgåede» on and $varenr searched. */
    private function submitForm(string $varenr): string
    {
        $form = [
            'lagervalg' => '0',
            'varegruppe' => '0:Alle',
            'dato' => date('d-m-Y'),
            'dateType' => 'levdate',
            'zStock' => 'on',
            'showClosed' => 'on',
            'varenr' => $varenr,
        ];
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_lagerstatus_page.php',
            [CharacterizationEnv::sessionId(), '', http_build_query($form)]
        );
        $out = $res['stdout'] . $res['stderr'];
        $this->assertStringNotContainsString('in_array()', $out, 'no TypeError from the stock-group check');
        $this->assertStringNotContainsString('Noget gik galt', $out, 'the error page is not shown');
        $this->assertStringNotContainsString('Fatal error', $out, 'the page does not stop');
        $this->assertNotSame(255, $res['exit'], "the page does not stop:\n" . substr($out, 0, 3000));
        $this->assertStringContainsStringIgnoringCase('samlet lagerværdi', $res['stdout'], 'the report is printed to its total line');
        return $res['stdout'];
    }

    /** Whether a table cell on $html holds exactly $varenr, i.e. the item has a row in the report. */
    private static function listed(string $html, string $varenr): bool
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        foreach ($doc->getElementsByTagName('td') as $cell) {
            if (trim($cell->textContent) === $varenr) {
                return true;
            }
        }
        return false;
    }

    public function test_the_report_opens_when_no_item_group_is_stock_tracked(): void
    {
        $varenr = $this->item(false);
        foreach (self::rows("SELECT id FROM grupper WHERE art = 'VG' AND box8 = 'on'") as $row) {
            $this->stockGroupsOff[] = (int)$row['id'];
        }
        self::rows("UPDATE grupper SET box8 = '' WHERE art = 'VG' AND box8 = 'on'");
        $this->assertSame([], self::rows("SELECT id FROM grupper WHERE art = 'VG' AND box8 = 'on'"), 'no stock-tracked item group left');

        $html = $this->submitForm($varenr);
        $this->assertFalse(self::listed($html, $varenr), 'an item of an untracked group is not listed');
    }

    public function test_an_item_of_a_stock_tracked_group_is_still_listed(): void
    {
        $varenr = $this->item(true);
        $html = $this->submitForm($varenr);
        $this->assertTrue(self::listed($html, $varenr), 'the stock-tracked item is listed');
    }
}
