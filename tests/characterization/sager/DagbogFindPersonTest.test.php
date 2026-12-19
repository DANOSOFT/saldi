<?php
// tests/characterization/sager/DagbogFindPersonTest.test.php
//
// SST-1186: Stillads > Dagbog, «Find person» on a note stopped with «Noget gik galt» when the
// own company has no active employee with an e-mail address. find_person() in sager/notat.php
// filled $s_navn/$s_email only in the loop over those employees, so with none count($s_navn)
// threw a TypeError on PHP 8: for a note on a case at the customer-contact block, for a note
// without a case at the hidden e-mail fields.
//
// The test opens find_person through the page (support/run_notat_page.php) for a note with a case
// and one without, first with no own employee to pick, then with one.
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR SST-1186 Created.

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class DagbogFindPersonTest extends CharacterizationTestCase
{
    /** ids of the rows this test made, per table, removed in tearDown() */
    private array $made = [];
    /** ansatte rows of the own company that were open, closed for the test and reopened in tearDown() */
    private array $closed = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CharacterizationEnv::resyncSequences(self::$tenant);
    }

    protected function tearDown(): void
    {
        foreach ($this->closed as $id => $lukket) {
            self::rows('UPDATE ansatte SET lukket = $2 WHERE id = $1', [$id, $lukket]);
        }
        $this->closed = [];
        foreach (array_reverse($this->made) as [$table, $id]) {
            self::rows("DELETE FROM $table WHERE id = $1", [$id]);
        }
        $this->made = [];
    }

    /** Insert a row and remember it for tearDown(); returns its id. */
    private function insert(string $table, array $values): int
    {
        $cols = array_keys($values);
        $marks = array_map(static fn($i) => '$' . ($i + 1), array_keys($cols));
        $row = self::one(
            "INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', $marks) . ') RETURNING id',
            array_values($values)
        );
        $this->made[] = [$table, (int)$row['id']];
        return (int)$row['id'];
    }

    /** The own company's adresser id (art 'S'), made when the tenant has none. */
    private function ownCompany(): int
    {
        $row = self::one("SELECT id FROM adresser WHERE art = 'S' ORDER BY id LIMIT 1");
        return $row !== null ? (int)$row['id'] : $this->insert('adresser', ['firmanavn' => 'Egen virksomhed', 'art' => 'S', 'kontonr' => 'sst1186s']);
    }

    /** Close every own employee find_person() would list, so there is none to pick. */
    private function noOwnEmployees(int $own): void
    {
        foreach (self::rows("SELECT id, lukket FROM ansatte WHERE konto_id = $1 AND email > '' AND lukket < '0'", [$own]) as $row) {
            $this->closed[(int)$row['id']] = $row['lukket'];
            self::rows("UPDATE ansatte SET lukket = 'on' WHERE id = $1", [$row['id']]);
        }
    }

    /**
     * A note, on a case when $withCase; the case customer gets one contact with e-mail when $withContact.
     * The note starts with a recipient in «Besked til», so a test can see whether Ok changed it.
     *
     * @return array{int, int} note id, case id (0 without a case)
     */
    private function note(bool $withCase, bool $withContact = true): array
    {
        $sagId = 0;
        if ($withCase) {
            $customer = $this->insert('adresser', ['firmanavn' => 'Kunde SST1186', 'art' => 'D', 'kontonr' => 'sst1186d']);
            if ($withContact) {
                $this->insert('ansatte', ['konto_id' => $customer, 'navn' => 'Kundekontakt Test', 'email' => 'kontakt@example.invalid', 'lukket' => '']);
            }
            $sagId = $this->insert('sager', ['konto_id' => $customer, 'firmanavn' => 'Kunde SST1186', 'beskrivelse' => 'Testsag']);
        }
        $noteId = $this->insert('noter', ['notat' => 'Testnotat', 'beskrivelse' => 'Test', 'hvem' => 'test', 'assign_id' => $sagId, 'status' => 0, 'besked_til' => self::BEFORE]);
        return [$noteId, $sagId];
    }

    /** «Besked til» of a note before Ok. */
    private const BEFORE = 'tidligere@example.invalid';

    /**
     * The lines of sager/notat.php this ticket is about: find_person() and the Ok handler at the top
     * of ret_note(). A diagnostic on one of them fails the test; the page's other legacy notices do not.
     *
     * @return list<array{int, int}> first and last line of each range
     */
    private static function ownLines(): array
    {
        $lines = file(CharacterizationEnv::repoRoot() . '/sager/notat.php');
        $find = static function (string $needle, int $from = 0) use ($lines): int {
            for ($i = $from; $i < count($lines); $i++) {
                if (str_contains($lines[$i], $needle)) {
                    return $i + 1;
                }
            }
            throw new RuntimeException("notat.php has no line with $needle");
        };
        $findPerson = $find('function find_person(');
        $retNote = $find('function ret_note(');
        $ok = $find("if (isset(\$_POST['mail_til'])", $retNote);
        return [[$findPerson, $retNote - 1], [$ok, $find('if (!$sag_id && $sag_nr)', $ok) - 1]];
    }

    /**
     * Open sager/notat.php with $query (and $post) and check that it did not stop and raised no
     * diagnostic on this ticket's lines.
     */
    private function page(string $query, ?array $post, string $marker): string
    {
        $args = [CharacterizationEnv::sessionId(), $query];
        if ($post !== null) {
            $args[] = http_build_query($post);
        }
        $res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_notat_page.php', $args);
        $out = $res['stdout'] . $res['stderr'];
        $this->assertStringNotContainsString('Noget gik galt', $out, 'the error page is not shown');
        $this->assertStringNotContainsString('Fatal error', $out, "the page does not stop:\n" . substr($out, -3000));
        $this->assertNotSame(255, $res['exit'], 'the page does not stop');
        $this->assertSame(1, preg_match('/CHARTEST_DIAGNOSTICS (\[.*\])\s*$/', $res['stderr'], $m), "the runner reports its diagnostics:\n" . substr($res['stderr'], -2000));
        $diagnostics = json_decode($m[1], true);
        $own = [];
        foreach ($diagnostics as $diagnostic) {
            if (preg_match('/ at notat\.php:(\d+)$/', $diagnostic, $d)) {
                foreach (self::ownLines() as [$first, $last]) {
                    if ((int)$d[1] >= $first && (int)$d[1] <= $last) {
                        $own[] = $diagnostic;
                    }
                }
            }
        }
        $this->assertSame([], $own, "no diagnostic on find_person() or the Ok handler (all: " . implode(' | ', $diagnostics) . ')');
        $this->assertStringContainsString($marker, $res['stdout'], 'the page is printed to the end of its content');
        return $res['stdout'];
    }

    /** The page find_person prints. */
    private function findPerson(int $noteId, int $sagId): string
    {
        $query = http_build_query(['funktion' => 'find_person', 'id' => $noteId, 'sag_id' => $sagId ?: '', 'sag_fase' => '']);
        $html = $this->page($query, null, 'end of maincontent');
        $this->assertStringContainsString('name="space"', $html, 'the person form is printed');
        $this->assertStringContainsString('name="mail_til" value="Ok"', $html, 'the form has its Ok button');
        return $html;
    }

    /**
     * Press Ok in the find_person form as the browser does: its action, every hidden field it printed,
     * the ticked checkboxes, and the button.
     *
     * @param list<int> $ticked mailvalg indexes to tick
     */
    private function pressOk(string $html, array $ticked): string
    {
        $this->assertSame(1, preg_match('/<form action="[^"?]*\?([^"]*)" method="post">/', $html, $m), 'the form has its action');
        $query = html_entity_decode($m[1], ENT_QUOTES);
        $post = [];
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $hidden, PREG_SET_ORDER);
        $fields = [];
        foreach ($hidden as [, $name, $value]) {
            $fields[] = rawurlencode($name) . '=' . rawurlencode(html_entity_decode($value, ENT_QUOTES));
        }
        foreach ($ticked as $x) {
            $this->assertStringContainsString("name=\"mailvalg[$x]\"", $html, "checkbox $x is on the form");
            $fields[] = rawurlencode("mailvalg[$x]") . '=on';
        }
        $fields[] = 'mail_til=Ok';
        parse_str(implode('&', $fields), $post);
        return $this->page($query, $post, 'end of maincontent');
    }

    /** «Besked til» of the note in the database. */
    private static function recipients(int $noteId): ?string
    {
        return self::one('SELECT besked_til FROM noter WHERE id = $1', [$noteId])['besked_til'];
    }

    /** @return array<string, array{bool}> note on a case or not */
    public static function notes(): array
    {
        return ['note on a case' => [true], 'note without a case' => [false]];
    }

    #[DataProvider('notes')]
    public function test_find_person_opens_without_own_employees(bool $withCase): void
    {
        $this->noOwnEmployees($this->ownCompany());
        [$noteId, $sagId] = $this->note($withCase);
        $html = $this->findPerson($noteId, $sagId);
        $this->assertStringNotContainsString('Medarbejder Test', $html, 'no own employee is offered');
        $this->assertSame($withCase ? 1 : 0, substr_count($html, 'name="mailvalg['), 'only the customer contact can be ticked');
        $this->assertSame($withCase, str_contains($html, 'name="e_mail[0]" value="kontakt@example.invalid"'), 'the contact\'s e-mail is the first hidden field');
        $this->assertSame($withCase, str_contains($html, 'Kundekontakt Test'), $withCase ? "the case customer's contact is offered" : 'no customer contact without a case');
    }

    #[DataProvider('notes')]
    public function test_find_person_lists_an_own_employee(bool $withCase): void
    {
        $own = $this->ownCompany();
        $this->noOwnEmployees($own);
        $this->insert('ansatte', ['konto_id' => $own, 'navn' => 'Medarbejder Test', 'email' => 'medarbejder@example.invalid', 'lukket' => '']);
        [$noteId, $sagId] = $this->note($withCase);
        $html = $this->findPerson($noteId, $sagId);
        $this->assertStringContainsString('Medarbejder Test', $html, 'the own employee is offered');
        $this->assertStringContainsString('name="mailvalg[0]"', $html, 'the own employee can be ticked');
        $this->assertStringContainsString('name="e_mail[0]" value="medarbejder@example.invalid"', $html, "the employee's e-mail is the first hidden field");
        $this->assertSame($withCase, str_contains($html, 'name="e_mail[1]" value="kontakt@example.invalid"'), "the contact's e-mail follows the employee's");
        $this->assertSame($withCase, str_contains($html, 'Kundekontakt Test'), $withCase ? "the case customer's contact is offered" : 'no customer contact without a case');
    }

    /**
     * Ok in the picker, back to the note: case or not, a customer contact or not, an own employee or
     * not, which checkboxes are ticked, and what «Besked til» holds afterwards.
     *
     * @return array<string, array{bool, bool, bool, list<int>, string}>
     */
    public static function okCases(): array
    {
        $before = self::BEFORE;
        return [
            'no case, no one to tick' => [false, false, false, [], $before],
            'case without contacts, no one to tick' => [true, false, false, [], $before],
            'case with a contact, nothing ticked' => [true, true, false, [], $before],
            'case with a contact, contact ticked' => [true, true, false, [0], 'kontakt@example.invalid'],
            'own employee, nothing ticked' => [false, false, true, [], $before],
            'own employee and contact, both ticked' => [true, true, true, [0, 1], 'medarbejder@example.invalid;kontakt@example.invalid'],
        ];
    }

    /** @param list<int> $ticked */
    #[DataProvider('okCases')]
    public function test_ok_returns_to_the_note(bool $withCase, bool $withContact, bool $withEmployee, array $ticked, string $expected): void
    {
        $own = $this->ownCompany();
        $this->noOwnEmployees($own);
        if ($withEmployee) {
            $this->insert('ansatte', ['konto_id' => $own, 'navn' => 'Medarbejder Test', 'email' => 'medarbejder@example.invalid', 'lukket' => '']);
        }
        [$noteId, $sagId] = $this->note($withCase, $withContact);
        $html = $this->findPerson($noteId, $sagId);
        $this->assertSame(($withContact ? 1 : 0) + ($withEmployee ? 1 : 0), substr_count($html, 'name="mailvalg['), 'the picker offers who it should');
        $this->pressOk($html, $ticked);
        $this->assertSame($expected, self::recipients($noteId), '«Besked til» after Ok');
    }
}
