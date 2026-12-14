<?php
// tests/characterization/includes/ordrefunc/TextOnlyLineTest.test.php
//
// SST-1093: opret_ordrelinje() given a pure text line (no item id, no item number, a description
// and a position) inserts a text line on the order and returns '0', as soapserver/addorderline.php
// expects. Before the fix it stopped on the undefined constant __linr__ in a leftover debug line
// and wrote nothing. The order id and position are cast to integers in the INSERT, and with
// $webservice set a failed INSERT answers with the error text instead of '0'.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261204 CL/MMR SST-1093 Created.
// 20261204 CL/MMR SST-1093 A position sent as '5.0' is stored as 5, and a refused INSERT does not answer '0'.
//                 A position of 0 or '0.0' is refused without a row.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class TextOnlyLineTest extends CharacterizationTestCase
{
    /**
     * Adds a text line to a new order through the runner.
     *
     * @return array{
     *   0: string,   What opret_ordrelinje() answered ('0' when written, otherwise its error text).
     *   1: list<array{
     *     vare_id: string,     Item id ('0' for a text line).
     *     varenr: string|null, Item number ('' for a text line).
     *     beskrivelse: string, The line's text.
     *     posnr: string,       Position.
     *     antal: string,       Quantity.
     *     pris: string,        Price.
     *   }>,          The order's lines after the call.
     * }
     */
    private function addText(string $beskrivelse, string $posnr): array
    {
        $order = self::$fx->order(self::$fx->debtor(), []);
        $out = $this->runChildJson('run_order_lifecycle.php', ['addtext', (string)$order['id'], $beskrivelse, $posnr, CharacterizationEnv::testDb()]);
        $lines = self::rows('SELECT vare_id, varenr, beskrivelse, posnr, antal, pris FROM ordrelinjer WHERE ordre_id = $1', [$order['id']]);
        return [(string)($out['opret_ordrelinje'] ?? ''), $lines];
    }

    public function test_a_text_line_without_an_item_number_is_written(): void
    {
        [$answer, $lines] = $this->addText('Levering aftales', '3');

        $this->assertSame('0', $answer, 'opret_ordrelinje() answers 0 for a text line');
        $this->assertCount(1, $lines, 'exactly one line on the order');
        $this->assertSame('Levering aftales', $lines[0]['beskrivelse']);
        $this->assertSame(3, (int)$lines[0]['posnr']);
        $this->assertSame(0, (int)$lines[0]['vare_id']);
        $this->assertSame('', (string)$lines[0]['varenr']);
        $this->assertEqualsWithDelta(0.0, (float)$lines[0]['antal'], 0.0001);
        $this->assertEqualsWithDelta(0.0, (float)$lines[0]['pris'], 0.0001);
    }

    /** posnr is an integer column: the position is cast before it goes into the SQL. */
    public function test_a_position_sent_as_a_decimal_string_is_stored_as_an_integer(): void
    {
        [$answer, $lines] = $this->addText('Pakkes separat', '5.0');

        $this->assertSame('0', $answer);
        $this->assertCount(1, $lines);
        $this->assertSame(5, (int)$lines[0]['posnr']);
        $this->assertSame('Pakkes separat', $lines[0]['beskrivelse']);
    }

    /** A position that is 0 once read as a number is not a position: no row, the usual answer for missing input. */
    public function test_a_position_of_0_or_0_0_writes_no_row(): void
    {
        foreach (['0', '0.0'] as $posnr) {
            [$answer, $lines] = $this->addText('Ingen position', $posnr);

            $this->assertSame('Manglende varenr eller beskrivelse', $answer, "position '$posnr'");
            $this->assertCount(0, $lines, "position '$posnr' writes no line");
        }
    }

    /** A refused INSERT (here a CHECK constraint added for the test) answers with the error text, not '0'. */
    public function test_a_refused_insert_does_not_answer_0(): void
    {
        self::rows("ALTER TABLE ordrelinjer ADD CONSTRAINT sst1093_refuse_text CHECK (beskrivelse IS DISTINCT FROM 'Afvist tekst') NOT VALID");
        try {
            [$answer, $lines] = $this->addText('Afvist tekst', '3');
        } finally {
            self::rows('ALTER TABLE ordrelinjer DROP CONSTRAINT sst1093_refuse_text');
        }

        $this->assertNotSame('0', $answer, 'a write that failed must not be reported as written');
        $this->assertFalse(is_numeric($answer), 'callers treat a non-numeric answer as an error; got: ' . $answer);
        $this->assertNotSame('', trim($answer), 'the answer carries the error text');
        $this->assertCount(0, $lines, 'no line was written');
    }
}
