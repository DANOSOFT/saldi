<?php
// tests/characterization/finans/JournalAmountRefusedTotalsTest.test.php
//
// MB-86, Lawrence's review of 2026-12-17: the balance line of a refused save counts every amount the way the save
// stores it. A refused save draws each Beløb field as it was typed (journalAmountRedrawn()), and the totals under
// the lines are summed from those amounts.
//
// Pins, with the journal form posted back as the page rendered it plus one refused new line:
// - three untouched lines stored before MB-86 (debit 0.005, debit 0.005, credit 0.010, drawn as 0,01 each) count
//   their stored amounts, so the page says the journal balances, as the stored lines do; it counted the drawn 0,01
//   and showed a difference of 0,01;
// - 0,006, 0,006 and 0,012 typed over the same lines count as the retry saves them (0.01 each), so the page shows the
//   difference of 0,01 the saved lines would have; it counted 0.006 + 0.006 against 0.012 and said it balanced;
// - the print balance line is marked stale (data-rejected) only when an amount was rejected, not when the save was
//   refused for another reason (an unknown account) while every amount was valid.
// Nothing is saved by a refused save: the stored amounts stay 0.005, 0.005 and 0.010.
//
// Requires the PHPUnit test master - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR MB-86 (Lawrence) created.
// 20261217 CL/MMR MB-86 (Codex round 14) The helpers' PHPDoc names their parameters and return values (refusedNewLine() had no @return).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class JournalAmountRefusedTotalsTest extends CharacterizationTestCase
{
    /**
     * Two finance accounts without a VAT code, so the page adds no VAT line or code.
     *
     * @return array{0: int, 1: int} The account number used as debit, then the one used as credit.
     */
    private function plainAccounts(): array
    {
        $rows = self::rows(
            "SELECT kontonr FROM kontoplan
             WHERE regnskabsaar = $1 AND kontotype = 'D' AND (moms IS NULL OR moms = '')
             ORDER BY kontonr LIMIT 2",
            [self::$regnaar]
        );
        $this->assertCount(2, $rows, 'the template tenant must have two plain finance accounts');
        return [(int)$rows[0]['kontonr'], (int)$rows[1]['kontonr']];
    }

    /**
     * An open journal with three one-sided lines stored with three decimals before MB-86.
     *
     * @return array{kladde: int, lines: list<int>, accounts: array{0: int, 1: int}} The journal id, its line ids
     *                                                                               (debit, debit, credit) and the
     *                                                                               two accounts.
     */
    private function legacyJournal(): array
    {
        [$a, $b] = $this->plainAccounts();
        $kladdeId = self::$fx->kladde([
            ['bilag' => 1, 'debet' => $a, 'k_type' => '', 'amount' => 0.005],
            ['bilag' => 2, 'debet' => $a, 'k_type' => '', 'amount' => 0.005],
            ['bilag' => 3, 'd_type' => '', 'kredit' => $b, 'amount' => 0.010],
        ]);
        self::rows("UPDATE kladdeliste SET bogfort = '-' WHERE id = $1", [$kladdeId]); // an open journal, as kassekladde.php creates it
        $lines = array_map('intval', array_column(self::rows('SELECT id FROM kassekladde WHERE kladde_id = $1 ORDER BY id', [$kladdeId]), 'id'));
        $this->assertCount(3, $lines);
        return ['kladde' => $kladdeId, 'lines' => $lines, 'accounts' => [$a, $b]];
    }

    /**
     * The journal's form fields as the page renders them for an open journal: every text and hidden input, every
     * checked checkbox, every select's chosen option; no buttons.
     *
     * @return array<string, string> Field name => value, as a browser would post them.
     */
    private function renderedForm(int $kladdeId): array
    {
        $htmlFile = (string)tempnam(sys_get_temp_dir(), 'chartest-kassekladde-');
        try {
            $res = self::runChild('run_kassekladde_page.php', ["kladde_id=$kladdeId", CharacterizationEnv::sessionId(), $htmlFile]);
            $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the journal page ran to its end.\nstderr: {$res['stderr']}");
            $html = (string)file_get_contents($htmlFile);
        } finally {
            @unlink($htmlFile);
        }
        $start = strpos($html, "<form name='kassekladde'");
        $this->assertNotFalse($start, 'the page draws the journal form');
        $end = strpos($html, '</form>', $start);
        $form = $end === false ? substr($html, $start) : substr($html, $start, $end - $start);

        $doc = new DOMDocument();
        // the legacy page is not valid HTML: its parse warnings are collected and dropped for this parse only, and
        // the caller's libxml error mode is restored, so later tests still see their own XML warnings
        $libxmlMode = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $form . '</body></html>');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($libxmlMode);
        }
        $fields = [];
        foreach ($doc->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type') ?: 'text');
            if ($name === '' || in_array($type, ['submit', 'button', 'image', 'reset', 'file'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true)) {
                if ($input->hasAttribute('checked')) {
                    $fields[$name] = $input->hasAttribute('value') ? $input->getAttribute('value') : 'on';
                }
                continue;
            }
            $fields[$name] = $input->getAttribute('value');
        }
        foreach ($doc->getElementsByTagName('select') as $select) {
            $name = $select->getAttribute('name');
            $value = null;
            foreach ($select->getElementsByTagName('option') as $option) {
                $optionValue = $option->hasAttribute('value') ? $option->getAttribute('value') : $option->textContent;
                if ($value === null || $option->hasAttribute('selected')) {
                    $value = $optionValue;
                }
                if ($option->hasAttribute('selected')) {
                    break;
                }
            }
            if ($name !== '' && $value !== null) {
                $fields[$name] = $value;
            }
        }
        foreach ($doc->getElementsByTagName('textarea') as $textarea) {
            if ($textarea->getAttribute('name') !== '') {
                $fields[$textarea->getAttribute('name')] = $textarea->textContent;
            }
        }
        $this->assertArrayHasKey('antal_ny', $fields, 'the journal form has its line count');
        $this->assertSame($libxmlMode, libxml_use_internal_errors(), 'the libxml error mode is as the caller left it');
        return $fields;
    }

    /**
     * The form row the page drew a stored line in (the n of id[n]).
     *
     * @param array<string, string> $fields The journal form, field name => value.
     * @param int                   $lineId The journal line (kassekladde.id).
     * @return int
     */
    private function rowOf(array $fields, int $lineId): int
    {
        foreach ($fields as $name => $value) {
            if (preg_match('/^id\[(\d+)\]$/', $name, $m) && (int)$value === $lineId) {
                return (int)$m[1];
            }
        }
        $this->fail("the page drew no form row for journal line $lineId");
    }

    /**
     * The empty row the page draws for a new line: the highest Beløb field (belo<n>).
     *
     * @param array<string, string> $fields The journal form, field name => value.
     * @return int
     */
    private function newRow(array $fields): int
    {
        $rows = [];
        foreach (array_keys($fields) as $name) {
            if (preg_match('/^belo(\d+)$/', (string)$name, $m)) {
                $rows[] = (int)$m[1];
            }
        }
        $this->assertNotSame([], $rows, 'the journal form has Beløb fields');
        $row = max($rows);
        $this->assertArrayNotHasKey("id[$row]", $fields, 'the last row is the empty one for a new line');
        return $row;
    }

    /**
     * Posts the form as Gem and returns the page the save drew.
     *
     * @param array<string, string> $fields The journal form, field name => value.
     * @return string The page's HTML.
     */
    private function save(array $fields): string
    {
        $fields['save'] = 'Gem';
        $htmlFile = (string)tempnam(sys_get_temp_dir(), 'chartest-kassekladde-');
        try {
            $res = self::runChild('run_kassekladde_save_page.php', [http_build_query($fields), CharacterizationEnv::sessionId(), $htmlFile]);
            $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the journal page ran to its end.\nstderr: {$res['stderr']}");
            $html = (string)file_get_contents($htmlFile);
        } finally {
            @unlink($htmlFile);
        }
        $this->assertStringNotContainsString('Uforudset h', $html, 'the save shows no database error');
        return $html;
    }

    /**
     * The balance line the page drew under the lines (the one it prints).
     *
     * @return array{0: string, 1: bool} The line's text, and whether it is marked stale for print (data-rejected).
     */
    private function balanceLine(string $html): array
    {
        $this->assertSame(1, preg_match("~<div class='kk-print-balance([^']*)'( data-rejected='1')? style='display:none;'>(.*?)</div>~s", $html, $m), 'the page draws the balance line');
        return [trim(strip_tags($m[3])), $m[2] !== ''];
    }

    /**
     * The stored amounts of journal lines.
     *
     * @param list<int> $lineIds The journal lines (kassekladde.id).
     * @return list<string> Their stored amounts with three decimals, in the order given.
     */
    private function storedAmounts(array $lineIds): array
    {
        $amounts = [];
        foreach ($lineIds as $lineId) {
            $amounts[] = number_format((float)self::one('SELECT amount FROM kassekladde WHERE id = $1', [$lineId])['amount'], 3, '.', '');
        }
        return $amounts;
    }

    /**
     * The journal form with a new line in its empty row that makes the save refuse.
     *
     * By default the line's Beløb "1234.56" is not a Danish amount, so the amount is rejected. With a valid amount
     * (e.g. "5,00") and an unknown debit account (e.g. "99999999") the save is refused for the account instead, and
     * no amount is rejected.
     *
     * @param array<string, string> $fields   The journal form as the page rendered it, field name => value.
     * @param array{0: int, 1: int} $accounts The debit and the credit account of the new line.
     * @param string                $amount   The new line's Beløb text.
     * @param string|null           $debit    A debit account to type instead of $accounts[0], or null.
     * @return array<string, string> The whole form to post, field name => value: $fields with the new line's
     *                               bila, dato, besk, d_ty, debe, k_ty, kred and belo fields filled in.
     */
    private function refusedNewLine(array $fields, array $accounts, string $amount = '1234.56', ?string $debit = null): array
    {
        $n = $this->newRow($fields);
        $fields["bila$n"] = '4';
        $fields["dato$n"] = date('d-m-Y');
        $fields["besk$n"] = 'chartest refused';
        $fields["d_ty$n"] = 'F';
        $fields["debe$n"] = $debit ?? (string)$accounts[0];
        $fields["k_ty$n"] = 'F';
        $fields["kred$n"] = (string)$accounts[1];
        $fields["belo$n"] = $amount;
        return $fields;
    }

    public function testUntouchedLegacyAmountsCountTheirStoredValue(): void
    {
        $journal = $this->legacyJournal();
        $fields = $this->renderedForm($journal['kladde']);
        foreach ($journal['lines'] as $lineId) {
            $this->assertSame('0,01', $fields['belo' . $this->rowOf($fields, $lineId)], 'a stored 0.005 or 0.010 is drawn as 0,01');
        }
        [$text, $stale] = $this->balanceLine($this->save($this->refusedNewLine($fields, $journal['accounts'])));

        $this->assertStringContainsString('Kladden balancerer', $text, 'MB-86: 0.005 + 0.005 against 0.010 balances, as the stored lines do');
        $this->assertTrue($stale, 'a rejected amount leaves the balance line off the paper');
        $this->assertSame(['0.005', '0.005', '0.010'], $this->storedAmounts($journal['lines']), 'a refused save stores nothing');
    }

    public function testTypedSubOereAmountsCountAsTheRetrySavesThem(): void
    {
        $journal = $this->legacyJournal();
        $fields = $this->renderedForm($journal['kladde']);
        foreach (array_combine($journal['lines'], ['0,006', '0,006', '0,012']) as $lineId => $typed) {
            $fields['belo' . $this->rowOf($fields, $lineId)] = $typed;
        }
        $html = $this->save($this->refusedNewLine($fields, $journal['accounts']));
        [$text] = $this->balanceLine($html);

        $this->assertStringNotContainsString('Kladden balancerer', $text, 'MB-86: 0,006 + 0,006 against 0,012 is saved as 0.01 + 0.01 against 0.01');
        $this->assertStringContainsString('0,01', $text, 'the difference is the one the saved lines would have');
        $this->assertSame(2, preg_match_all("~value ='0,006'~", $html), 'the refused save draws each Beløb as typed');
        $this->assertSame(1, preg_match_all("~value ='0,012'~", $html));
        $this->assertSame(['0.005', '0.005', '0.010'], $this->storedAmounts($journal['lines']), 'a refused save stores nothing');
    }

    public function testASaveRefusedForAnotherReasonKeepsTheBalanceLineOnPaper(): void
    {
        $journal = $this->legacyJournal();
        $fields = $this->renderedForm($journal['kladde']);
        $html = $this->save($this->refusedNewLine($fields, $journal['accounts'], '5,00', '99999999'));
        $this->assertSame(0, (int)self::one("SELECT count(*) AS n FROM kassekladde WHERE kladde_id = $1 AND beskrivelse = 'chartest refused'", [$journal['kladde']])['n'], 'the save with an unknown account is refused');
        [$text, $stale] = $this->balanceLine($html);

        $this->assertStringContainsString('Kladden balancerer', $text);
        $this->assertFalse($stale, 'no amount was rejected, so the balance line is printed');
        $this->assertSame(['0.005', '0.005', '0.010'], $this->storedAmounts($journal['lines']));
    }
}
