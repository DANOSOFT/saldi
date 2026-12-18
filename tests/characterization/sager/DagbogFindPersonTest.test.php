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
     * A note, with a case on a customer that has one contact when $withCase.
     *
     * @return array{int, int} note id, case id (0 without a case)
     */
    private function note(bool $withCase): array
    {
        $sagId = 0;
        if ($withCase) {
            $customer = $this->insert('adresser', ['firmanavn' => 'Kunde SST1186', 'art' => 'D', 'kontonr' => 'sst1186d']);
            $this->insert('ansatte', ['konto_id' => $customer, 'navn' => 'Kundekontakt Test', 'email' => 'kontakt@example.invalid', 'lukket' => '']);
            $sagId = $this->insert('sager', ['konto_id' => $customer, 'firmanavn' => 'Kunde SST1186', 'beskrivelse' => 'Testsag']);
        }
        $noteId = $this->insert('noter', ['notat' => 'Testnotat', 'beskrivelse' => 'Test', 'hvem' => 'test', 'assign_id' => $sagId, 'status' => 0]);
        return [$noteId, $sagId];
    }

    /** The page find_person prints, with the checks that it did not stop. */
    private function findPerson(int $noteId, int $sagId): string
    {
        $query = http_build_query(['funktion' => 'find_person', 'id' => $noteId, 'sag_id' => $sagId ?: '', 'sag_fase' => '']);
        $res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_notat_page.php', [CharacterizationEnv::sessionId(), $query]);
        $out = $res['stdout'] . $res['stderr'];
        $this->assertStringNotContainsString('count()', $out, 'no TypeError from count()');
        $this->assertStringNotContainsString('Noget gik galt', $out, 'the error page is not shown');
        $this->assertStringNotContainsString('Fatal error', $out, "the page does not stop:\n" . substr($out, 0, 3000));
        $this->assertNotSame(255, $res['exit'], 'the page does not stop');
        $this->assertStringContainsString('name="space"', $res['stdout'], 'the person form is printed');
        $this->assertStringContainsString('end of maincontent', $res['stdout'], 'the page is printed to the end of its content');
        return $res['stdout'];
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
}
