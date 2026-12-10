<?php
// tests/characterization/finans/JournalAmountHentOrdrerDeleteTest.test.php
//
// MB-86 with a fetched invoice (Hent ordrer). Flyt til kladde writes one line per side of the invoice: the debtor
// line has only a debit side, the revenue and VAT lines only a credit side, and the empty side is stored as type
// NULL and account NULL. The journal page draws that side as type F and account 0 and posts it back that way.
//
// Pins, with the journal form posted back exactly as the page rendered it (every line, as a user's Gem does):
// - deleting the VAT line (Bilag "-") deletes it, the invoice stays moved (status 4), and the two untouched lines
//   are not written at all, also the one stored with three decimals (0.005, drawn as 0,01): a trigger on the
//   throwaway tenant logs every UPDATE of them (Codex round 11);
// - a real edit is still saved: another credit account typed on the revenue line writes that line, with the new
//   account and its stored 0.005 kept, while the debtor line is again left alone.
//
// Requires the PHPUnit test master - skips cleanly otherwise.
//
// History:
// 20261210 CL/MMR MB-86 (Codex round 11) created.
// 20261210 CL/MMR MB-86 (Codex round 12) renderedForm() restores the caller's libxml error mode after the parse, also when it fails.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class JournalAmountHentOrdrerDeleteTest extends CharacterizationTestCase
{
    /** @var list<array{id:string, box5:?string}> grupper DIV/3 before the test turned "Bogfør straks" off; restored in tearDown(). */
    private array $orderSettings = [];

    protected function setUp(): void
    {
        $this->orderSettings = self::rows("SELECT id, box5 FROM grupper WHERE art = 'DIV' AND kodenr = 3");
        $this->assertNotSame([], $this->orderSettings, 'the installed tenant has the order settings row (grupper DIV/3)');
        self::rows("UPDATE grupper SET box5 = '' WHERE art = 'DIV' AND kodenr = 3");
    }

    protected function tearDown(): void
    {
        foreach ($this->orderSettings as $row) {
            self::rows('UPDATE grupper SET box5 = $1 WHERE id = $2', [$row['box5'], $row['id']]);
        }
    }

    /**
     * A sales invoice for 2 x 125.00 + 25% VAT, invoiced with "Bogfør straks" off and moved into an open journal
     * with Hent ordrer > Flyt til kladde.
     *
     * @return array{order: int, kladde: int, lines: list<int>} The order id, the journal id and its three line ids
     *                                                           (debtor, revenue, VAT) in the order they were written.
     */
    private function movedInvoice(): array
    {
        $debtor = self::$fx->debtor();
        $item = self::$fx->item(['stocked' => false]);
        $order = self::$fx->order($debtor, [['item' => $item, 'antal' => 2, 'pris' => 125.00]]);
        self::rows("UPDATE ordrelinjer SET projekt = '' WHERE ordre_id = $1", [$order['id']]);
        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $order['id'], CharacterizationEnv::testDb()]);
        $this->assertSame('OK', $out['bogfor'] ?? null, 'the order is invoiced');

        $kladdeId = self::$fx->kladde([]);
        $res = self::runChild('run_hentordrer_page.php', ["kladde_id=$kladdeId&ordre_id={$order['id']}", CharacterizationEnv::sessionId()]);
        $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "Hent ordrer ran to its end.\nstderr: {$res['stderr']}");
        self::rows("UPDATE kladdeliste SET bogfort = '-' WHERE id = $1", [$kladdeId]); // an open journal, as kassekladde.php creates it

        $lines = array_map('intval', array_column(self::rows('SELECT id FROM kassekladde WHERE kladde_id = $1 AND ordre_id = $2 ORDER BY id', [$kladdeId, $order['id']]), 'id'));
        $this->assertCount(3, $lines, 'debtor, revenue and VAT line');
        $this->assertSame('4', (string)self::one('SELECT status FROM ordrer WHERE id = $1', [$order['id']])['status'], 'moved: status 4');
        return ['order' => (int)$order['id'], 'kladde' => $kladdeId, 'lines' => $lines];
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

    /** The form row the page drew a stored line in (the n of id[n]). */
    private function rowOf(array $fields, int $lineId): int
    {
        foreach ($fields as $name => $value) {
            if (preg_match('/^id\[(\d+)\]$/', $name, $m) && (int)$value === $lineId) {
                return (int)$m[1];
            }
        }
        $this->fail("the page drew no form row for journal line $lineId");
    }

    /** Posts the form as Gem and asserts that the page ran to its end. */
    private function save(array $fields): void
    {
        $fields['save'] = 'Gem';
        $htmlFile = (string)tempnam(sys_get_temp_dir(), 'chartest-kassekladde-');
        try {
            $res = self::runChild('run_kassekladde_save_page.php', [http_build_query($fields), CharacterizationEnv::sessionId(), $htmlFile]);
            $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the journal page ran to its end.\nstderr: {$res['stderr']}");
            $this->assertStringNotContainsString('Uforudset h', (string)file_get_contents($htmlFile), 'the save shows no database error');
        } finally {
            @unlink($htmlFile);
        }
    }

    /**
     * Logs every UPDATE of the given journal lines into chartest_kk_upd (this test's own tenant only).
     *
     * @param list<int> $lineIds
     */
    private function logUpdates(array $lineIds): void
    {
        self::rows('DROP TRIGGER IF EXISTS chartest_kk_upd_t ON kassekladde');
        self::rows('DROP TABLE IF EXISTS chartest_kk_upd');
        self::rows('CREATE TABLE chartest_kk_upd (id int, changed text[])');
        self::rows(
            'CREATE OR REPLACE FUNCTION chartest_kk_upd_log() RETURNS trigger AS $f$
             BEGIN
               INSERT INTO chartest_kk_upd
               SELECT OLD.id, coalesce(array_agg(n.key ORDER BY n.key) FILTER (WHERE n.value IS DISTINCT FROM o.value), \'{}\')
               FROM jsonb_each(to_jsonb(NEW)) n JOIN jsonb_each(to_jsonb(OLD)) o ON o.key = n.key;
               RETURN NEW;
             END $f$ LANGUAGE plpgsql'
        );
        $in = implode(',', array_map('intval', $lineIds));
        self::rows("CREATE TRIGGER chartest_kk_upd_t BEFORE UPDATE ON kassekladde FOR EACH ROW WHEN (OLD.id IN ($in)) EXECUTE FUNCTION chartest_kk_upd_log()");
    }

    /**
     * The logged UPDATEs that opdater() made: any UPDATE except a position shift, which changes «pos» and nothing else.
     *
     * @return list<array{id: int, changed: string}> One row per write, with the columns whose value it changed.
     */
    private function writes(): array
    {
        $writes = [];
        foreach (self::rows('SELECT id, changed::text AS changed FROM chartest_kk_upd ORDER BY id') as $row) {
            $writes[] = ['id' => (int)$row['id'], 'changed' => (string)$row['changed']];
        }
        // an UPDATE that writes the same values again changes nothing ({}), and is a write all the same
        return array_values(array_filter($writes, static fn(array $w): bool => $w['changed'] !== '{pos}'));
    }

    public function testDeletingOneFetchedLineLeavesTheUntouchedLinesUnwritten(): void
    {
        $moved = $this->movedInvoice();
        [$debtorLine, $revenueLine, $vatLine] = $moved['lines'];
        $sides = self::one('SELECT d_type, debet FROM kassekladde WHERE id = $1', [$revenueLine]);
        $this->assertNull($sides['d_type'], 'Hent ordrer stores the revenue line\'s empty debit side without a type');
        # a line stored with three decimals before MB-86, drawn as 0,01
        self::rows('UPDATE kassekladde SET amount = 0.005 WHERE id = $1', [$revenueLine]);

        $fields = $this->renderedForm($moved['kladde']);
        $fields['bila' . $this->rowOf($fields, $vatLine)] = '-';
        $this->logUpdates([$debtorLine, $revenueLine]);
        $this->save($fields);

        $this->assertSame([], self::rows('SELECT id FROM kassekladde WHERE id = $1', [$vatLine]), 'the save deleted the VAT line');
        $this->assertSame('4', (string)self::one('SELECT status FROM ordrer WHERE id = $1', [$moved['order']])['status'], 'two of its lines are left: it stays moved');
        $this->assertSame([], $this->writes(), 'MB-86: the untouched lines of the invoice are not written again');
        $revenue = self::one('SELECT d_type, debet, amount FROM kassekladde WHERE id = $1', [$revenueLine]);
        $this->assertSame('0.005', number_format((float)$revenue['amount'], 3, '.', ''), 'MB-86: the untouched amount is kept');
        $this->assertNull($revenue['d_type'], 'the empty side is left as Hent ordrer stored it');

        # a real edit of an account side is still saved: another credit account on the revenue line
        $other = self::one(
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = $1 AND kontotype = 'D' AND (moms IS NULL OR moms = '')
             AND kontonr <> (SELECT kredit FROM kassekladde WHERE id = $2) ORDER BY kontonr LIMIT 1",
            [self::$regnaar, $revenueLine]
        );
        $this->assertNotNull($other, 'the template tenant has a plain finance account to move the revenue to');
        $fields = $this->renderedForm($moved['kladde']);
        $fields['kred' . $this->rowOf($fields, $revenueLine)] = (string)$other['kontonr'];
        $this->logUpdates([$debtorLine, $revenueLine]);
        $this->save($fields);

        $writes = $this->writes();
        $this->assertNotSame([], $writes, 'the edited line is written');
        $this->assertSame([$revenueLine], array_values(array_unique(array_column($writes, 'id'))), 'only the edited line is written');
        $revenue = self::one('SELECT kredit, amount FROM kassekladde WHERE id = $1', [$revenueLine]);
        $this->assertSame((int)$other['kontonr'], (int)$revenue['kredit'], 'the new credit account is stored');
        $this->assertSame('0.005', number_format((float)$revenue['amount'], 3, '.', ''), 'MB-86: the amount the field still shows is kept');
    }
}
