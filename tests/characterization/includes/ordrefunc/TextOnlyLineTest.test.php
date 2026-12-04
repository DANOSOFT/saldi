<?php
// tests/characterization/includes/ordrefunc/TextOnlyLineTest.test.php
//
// SST-1093: opret_ordrelinje() given a pure text line (no item id, no item number, a description
// and a position) inserts a text line on the order and returns '0', as soapserver/addorderline.php
// expects. Before the fix it stopped on the undefined constant __linr__ in a leftover debug line
// and wrote nothing.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261204 CL/MMR SST-1093 Created.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class TextOnlyLineTest extends CharacterizationTestCase
{
    public function test_a_text_line_without_an_item_number_is_written(): void
    {
        $order = self::$fx->order(self::$fx->debtor(), []);

        $out = $this->runChildJson('run_order_lifecycle.php', ['addtext', $order['id'], 'Levering aftales', 3, CharacterizationEnv::testDb()]);

        $this->assertSame('0', (string)($out['opret_ordrelinje'] ?? ''), 'opret_ordrelinje() answers 0 for a text line');
        $lines = self::rows('SELECT vare_id, varenr, beskrivelse, posnr, antal, pris FROM ordrelinjer WHERE ordre_id = $1', [$order['id']]);
        $this->assertCount(1, $lines, 'exactly one line on the order');
        $this->assertSame('Levering aftales', $lines[0]['beskrivelse']);
        $this->assertSame(3, (int)$lines[0]['posnr']);
        $this->assertSame(0, (int)$lines[0]['vare_id']);
        $this->assertSame('', (string)$lines[0]['varenr']);
        $this->assertEqualsWithDelta(0.0, (float)$lines[0]['antal'], 0.0001);
        $this->assertEqualsWithDelta(0.0, (float)$lines[0]['pris'], 0.0001);
    }
}
