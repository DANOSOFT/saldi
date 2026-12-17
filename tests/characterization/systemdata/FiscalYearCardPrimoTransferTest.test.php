<?php
// tests/characterization/systemdata/FiscalYearCardPrimoTransferTest.test.php
//
// «Gem/opdatér» on the fiscal-year card (systemdata/regnskabskort.php). Two faults on live: the year-1 primo transfer was
// built with = instead of .=, so the page ran the invalid SQL "kontonr='...' and regnskabsaar=N" and the whole save was
// rolled back; and a previous year deleted by deleteFiscalYear() (box10 = a timestamp) was not seen as deleted (only
// box10 'on' was), so the save took the normal branch and reset the year's primo to 0. Master fixed both in #1033.
//
// Live-only rule pinned here: after a deleted previous year the save leaves primo as it is and adds no posted transfer
// (there is nothing to transfer from; a card opened before the deletion posts a stale one). Master adds it.
//
// History:
// 20261130 CL/LH Created (Rotary bug list: Årsskift og Gem/Opdatér).
//                Codex rounds 1-4: a realistic deletion (old year, chart removed), a stale card, a flagged year that kept its chart, year 1, the overfor_til cast.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class FiscalYearCardPrimoTransferTest extends TestCase
{
    private const RUNNER = __DIR__ . '/support/run_regnskabskort_page.php';

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $accountA;
    private static int $accountB;
    private static int $year2Id;
    private static int $year;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        self::$year = (int)date('Y') - 6; // year 2; year 1 (the predecessor) is seven years old, so it may be deleted
        $accounts = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = 1 AND kontotype = 'S' ORDER BY kontonr LIMIT 2" // balance accounts: genberegn() zeroes the primo of the others
        );
        self::assertCount(2, $accounts);
        self::$accountA = (int)$accounts[0]['kontonr'];
        self::$accountB = (int)$accounts[1]['kontonr'];
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE grupper SET box1 = '01', box2 = $1, box3 = '12', box4 = $1, box5 = '' WHERE art = 'RA' AND kodenr = '1'",
            [(string)(self::$year - 1)]
        );
        $id = CharacterizationEnv::nextId(self::$tenant, 'grupper');
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO grupper (id, beskrivelse, kodenr, kode, art, box1, box2, box3, box4, box5, box10)
             VALUES ($1, $2, '2', '', 'RA', '01', $2, '12', $2, 'on', '')",
            [$id, (string)self::$year]
        );
        self::$year2Id = $id;
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, primo, saldo)
             SELECT kontonr, beskrivelse, kontotype, 2, 0, 0 FROM kontoplan WHERE regnskabsaar = 1 AND kontonr IN ($1, $2)",
            [self::$accountA, self::$accountB]
        );
        CharacterizationEnv::resyncSequences(self::$tenant); // the page inserts into grupper with the column default
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    /**
     * Year 1's state and year 2's starting point.
     *
     * @param string $previousBox10 '' (not deleted), 'on' (an old year flagged by regnskabsaar.php) or a timestamp
     *                              (deleteFiscalYear()).
     * @param bool|null $keepChart Whether year 1 keeps its chart; default: only when not flagged with a timestamp.
     */
    private function setYear2(string $previousBox10, float $primoA, ?bool $keepChart = null): void
    {
        // Year 1's chart is parked as year 99 while year 1 is deleted (a deleted year has no chart).
        CharacterizationEnv::rows(self::$tenant, 'UPDATE kontoplan SET regnskabsaar = 1 WHERE regnskabsaar = 99');
        if (!($keepChart ?? !ctype_digit($previousBox10))) {
            CharacterizationEnv::rows(self::$tenant, 'UPDATE kontoplan SET regnskabsaar = 99 WHERE regnskabsaar = 1');
        }
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box10 = $1 WHERE art = 'RA' AND kodenr = '1'", [$previousBox10]);
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET beskrivelse = 'before' WHERE id = $1", [self::$year2Id]);
        CharacterizationEnv::rows(
            self::$tenant,
            'UPDATE kontoplan SET primo = CASE WHEN kontonr = $1 THEN $2::numeric ELSE 0 END, overfor_til = 0 WHERE regnskabsaar = 2',
            [self::$accountA, $primoA]
        );
    }

    /**
     * «Gem/opdatér» on year 2's card.
     *
     * @param array<int, array{kontonr: string, saldo: string, overfor_til: string}> $lines The transfer grid posted; [] for none.
     */
    private function save(array $lines = []): string
    {
        $post = [
            'id' => (string)self::$year2Id, 'kodenr' => '2', 'kode' => '', 'beskrivelse' => 'after',
            'startmd' => '1', 'startaar' => (string)self::$year, 'slutmd' => '12', 'slutaar' => (string)self::$year,
            'aaben' => 'on', 'kontoantal' => (string)count($lines), 'submit' => 'Gem',
        ];
        foreach (array_values($lines) as $i => $line) {
            foreach ($line as $field => $value) {
                $post[$field][$i + 1] = $value;
            }
        }
        return $this->post($post);
    }

    /** @param array<string, mixed> $post */
    private function post(array $post): string
    {
        $file = tempnam(sys_get_temp_dir(), 'regnskabskort');
        try {
            file_put_contents($file, json_encode($post));
            $run = CharacterizationEnv::runChild(self::RUNNER, [CharacterizationEnv::sessionId(), $file]);
        } finally {
            unlink($file);
        }
        // The card shown after the save may exit early (its own year-X view after a deleted year), so the test reads
        // the database, not the end marker.
        $this->assertStringNotContainsString('Fatal error', $run['stdout'] . $run['stderr']);
        return $run['stdout'];
    }

    /** @return array{primo: float, overfor_til: int} */
    private function account(int $kontonr): array
    {
        $r = CharacterizationEnv::one(
            self::$tenant,
            'SELECT primo, overfor_til FROM kontoplan WHERE regnskabsaar = 2 AND kontonr = $1',
            [$kontonr]
        );
        return ['primo' => (float)$r['primo'], 'overfor_til' => (int)$r['overfor_til']];
    }

    private function description(): string
    {
        return (string)CharacterizationEnv::one(self::$tenant, 'SELECT beskrivelse FROM grupper WHERE id = $1', [self::$year2Id])['beskrivelse'];
    }

    public function test_after_a_deleted_year_the_opening_balance_is_kept(): void
    {
        $this->setYear2((string)(time() - 86400), 500.0);
        $this->save();
        $this->assertSame('after', $this->description(), 'the card is saved');
        $this->assertSame(500.0, $this->account(self::$accountA)['primo'], 'the opening balance is not reset to 0');
    }

    public function test_a_card_opened_before_the_deletion_does_not_add_its_transfer(): void
    {
        $this->setYear2((string)(time() - 60), 500.0);
        $this->save([['kontonr' => (string)self::$accountA, 'saldo' => '500', 'overfor_til' => (string)self::$accountA]]);
        $this->assertSame('after', $this->description());
        $this->assertSame(['primo' => 500.0, 'overfor_til' => 0], $this->account(self::$accountA));
    }

    public function test_a_stale_card_after_an_old_year_marked_on_saves_instead_of_failing(): void
    {
        $this->setYear2('on', 500.0, false);
        $this->save([['kontonr' => (string)self::$accountA, 'saldo' => '25', 'overfor_til' => (string)self::$accountB]]);
        $this->assertSame('after', $this->description(), 'the save is not rolled back');
        $this->assertSame(['primo' => 500.0, 'overfor_til' => 0], $this->account(self::$accountA));
    }

    public function test_a_flagged_year_that_kept_its_chart_leaves_primo_as_it_is(): void
    {
        $this->setYear2('on', 500.0, true);
        $transfer = [['kontonr' => (string)self::$accountA, 'saldo' => '25', 'overfor_til' => (string)self::$accountB]];
        $this->save($transfer);
        $this->assertSame('after', $this->description(), 'the card is saved');
        $this->assertSame(['primo' => 500.0, 'overfor_til' => 0], $this->account(self::$accountA));
        $this->assertSame(0.0, $this->account(self::$accountB)['primo']);
        $before = [$this->account(self::$accountA), $this->account(self::$accountB)];
        $this->save($transfer);
        $this->assertSame($before, [$this->account(self::$accountA), $this->account(self::$accountB)], 'saving again changes nothing');
    }

    public function test_year_one_saves_its_opening_balance_and_transfer(): void
    {
        $this->setYear2('', 0.0, true);
        CharacterizationEnv::rows(self::$tenant, 'UPDATE kontoplan SET primo = 0, overfor_til = 0 WHERE regnskabsaar = 1');
        $year1 = CharacterizationEnv::one(self::$tenant, "SELECT id FROM grupper WHERE art = 'RA' AND kodenr = '1'");
        $post = [
            'id' => (string)$year1['id'], 'kodenr' => '1', 'kode' => '', 'beskrivelse' => 'year one',
            'startmd' => '1', 'startaar' => (string)(self::$year - 1), 'slutmd' => '12', 'slutaar' => (string)(self::$year - 1),
            'kontoantal' => '1', 'kontonr' => [1 => (string)self::$accountA], 'debet' => [1 => '100,00'], 'kredit' => [1 => ''],
            'saldo' => [1 => '25'], 'overfor_til' => [1 => self::$accountB . ' x'], 'submit' => 'Gem',
        ];
        $this->post($post);
        $r = CharacterizationEnv::one(self::$tenant, 'SELECT primo, overfor_til FROM kontoplan WHERE regnskabsaar = 1 AND kontonr = $1', [self::$accountA]);
        $this->assertSame(['primo' => 125.0, 'overfor_til' => self::$accountB], ['primo' => (float)$r['primo'], 'overfor_til' => (int)$r['overfor_til']], 'overfor_til is read as a number');
    }
}
