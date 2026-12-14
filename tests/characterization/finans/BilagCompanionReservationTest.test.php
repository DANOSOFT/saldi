<?php
// tests/characterization/finans/BilagCompanionReservationTest.test.php
//
// SST-906 (review): a "<bilag>+N" row the save skips (no text, amount or accounts, dated in
// another fiscal year) hands its companion lines the series of the year it is dated in. The
// number those lines take is this save's: a line without a number saved in the same request
// must not be given it again.
//
// The save runs through the page's own POST dispatch (support/run_kassekladde_save.php), because
// the reservation lives in opdater(): the helpers alone cannot show it.
//
// Requires the PHPUnit test master - skips cleanly otherwise.
//
// History:
// 20261204 LOE SST-906 (review): created.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class BilagCompanionReservationTest extends TestCase
{
    /** @var resource|\PgSql\Connection */
    private static $tenant;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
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
     * Two fiscal years: the active calendar 2026 (the template's year 1) and a second calendar
     * 2027 to draw a proposal for, so a 2026-dated line has a proposal from another year.
     */
    private function twoYears(): void
    {
        $this->assertNotNull(
            CharacterizationEnv::one(self::$tenant, "SELECT kodenr FROM grupper WHERE art = 'RA' AND kodenr = '1'"),
            'the template tenant has no fiscal year 1'
        );
        if (CharacterizationEnv::one(self::$tenant, "SELECT kodenr FROM grupper WHERE art = 'RA' AND kodenr = '2'") === null) {
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO grupper (beskrivelse, art, kodenr, box1, box2, box3, box4, fiscal_year)
                 SELECT 'chartest 2027', 'RA', '2', box1, '2027', box3, '2027', fiscal_year
                 FROM grupper WHERE art = 'RA' AND kodenr = '1'"
            );
        }
    }

    /** Two finance accounts without a VAT code, for the balanced line. */
    private function plainAccounts(): array
    {
        $rows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr FROM kontoplan
             WHERE regnskabsaar = 1 AND kontotype = 'D' AND (moms IS NULL OR moms = '')
             ORDER BY kontonr LIMIT 2"
        );
        $this->assertCount(2, $rows, 'the template tenant must have two plain finance accounts');
        return [(int)$rows[0]['kontonr'], (int)$rows[1]['kontonr']];
    }

    /** A journal whose series stands at 62656, and the id of its last saved row. */
    private function journal(array $accounts): array
    {
        $kladdeId = CharacterizationEnv::nextId(self::$tenant, 'kladdeliste');
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdedate, bogfort, kladdenote, oprettet_af)
             VALUES ($1, CURRENT_DATE, '', 'chartest', 'chartest')",
            [$kladdeId]
        );
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, amount, kladde_id)
             VALUES (62656, '2026-06-13', 'chartest seed', 'F', $1, 'F', $2, 0, $3)",
            [$accounts[0], $accounts[1], $kladdeId]
        );
        $last = CharacterizationEnv::one(
            self::$tenant,
            'SELECT MAX(id) AS id FROM kassekladde WHERE kladde_id = $1',
            [$kladdeId]
        );
        return [$kladdeId, (int)($last['id'] ?? 0)];
    }

    private function runSave(int $kladdeId, array $post): void
    {
        $post['save'] = 'on';
        $result = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_kassekladde_save.php',
            [CharacterizationEnv::sessionId(), (string)$kladdeId, json_encode($post)]
        );
        $this->assertSame(0, $result['exit'], 'the save page failed: ' . $result['stderr'] . $result['stdout']);
        $this->assertStringContainsString('CHARTEST_SAVE_DONE', $result['stdout'], 'the page did not run to completion');
    }

    /**
     * Zayn's case: a skipped "<bilag>+N" row dated in the closing year (proposal drawn for the next)
     * and an unnumbered balanced line dated in the same year, in one save. The companion lines take
     * 62657; the balanced line must not be given that number too.
     */
    public function testTheCompanionLinesAndAnUnnumberedLineGetDifferentNumbers(): void
    {
        $this->twoYears();
        [$a, $b] = $this->plainAccounts();
        [$kladdeId, $seedMax] = $this->journal([$a, $b]);

        $this->runSave($kladdeId, [
            'antal_ny' => '2',
            'bila1'    => '3+2',           # the page's proposal for the next year, with two lines under it
            'dato1'    => '13-06-2026',    # dated in the closing year: the row itself is not stored
            'bilf1'    => '3',
            'bilfd1'   => '2027-06-13',    # the date the proposal was drawn for
            'bila2'    => '',              # a balanced line without a number
            'dato2'    => '13-06-2026',
            'd_ty2'    => 'F',
            'debe2'    => (string)$a,
            'k_ty2'    => 'F',
            'kred2'    => (string)$b,
            'belo2'    => '100,00',
            'bilf2'    => '3',
            'bilfd2'   => '2027-06-13',
        ]);

        $rows = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT id, bilag, transdate, beskrivelse, debet, kredit, amount
             FROM kassekladde WHERE kladde_id = $1 AND id > $2 ORDER BY id',
            [$kladdeId, $seedMax]
        );
        $this->assertCount(3, $rows, 'the save stored two companion lines and the balanced line');

        $companions = array_values(array_filter($rows, fn($row) => (string)$row['beskrivelse'] === '' && (int)$row['debet'] === 0 && (int)$row['kredit'] === 0));
        $balanced = array_values(array_filter($rows, fn($row) => (string)$row['beskrivelse'] !== '' || (int)$row['debet'] !== 0 || (int)$row['kredit'] !== 0));
        $this->assertCount(2, $companions, 'two companion lines');
        $this->assertCount(1, $balanced, 'the balanced line');

        $companionNumber = (int)$companions[0]['bilag'];
        $this->assertSame($companionNumber, (int)$companions[1]['bilag'], 'the lines of one voucher share the number');
        $this->assertSame(62657, $companionNumber, 'the companion lines take the series of the year the row is dated in');
        $balancedNumber = (int)$balanced[0]['bilag'];
        $this->assertNotSame($companionNumber, $balancedNumber, 'the unnumbered line must not be given the companion number');
        $this->assertSame(62658, $balancedNumber, 'the unnumbered line walks past the number the companions took');
    }
}
