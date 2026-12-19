<?php
// tests/characterization/finans/JournalAmountYearProposalTest.test.php
//
// MB-86 together with SST-906 (#1223) in one save of the journal. opdater() first replaces a
// proposal the page drew for another fiscal year (SST-906), then writes only the lines whose
// values changed, with amounts rounded to whole øre (MB-86). This runs one save through the
// page's own POST dispatch (support/run_kassekladde_save.php) where both happen:
// - an existing line stored with 0.005, posted back exactly as the page draws it (0,01): it is
//   not written by opdater(), so its amount stays 0.005 (a trigger on the throwaway tenant logs every
//   UPDATE of the line; the only one allowed is the position shift for the inserted line, which
//   changes «pos» and nothing else);
// - a new line dated in the closing year that kept a proposal drawn for the next year, with the
//   amount 12,345: it is saved under the closing year's series (62657) and as 12.350.
//
// Requires the PHPUnit test master - skips cleanly otherwise.
//
// History:
// 20261208 CL/MMR MB-86 created (master merge with SST-906 for the 2026-12-09 release).

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class JournalAmountYearProposalTest extends TestCase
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

    /** The active calendar 2026 (the template's year 1) and a calendar 2027 to draw a proposal for. */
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

    /**
     * Two finance accounts without a VAT code, so the page adds no VAT code to the posted line.
     *
     * @return array{0: int, 1: int} The account number used as debit, then the one used as credit.
     */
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

    public function testAnUntouchedLineIsNotWrittenWhileANewLineTakesItsOwnYearsNumber(): void
    {
        $this->twoYears();
        [$a, $b] = $this->plainAccounts();

        $kladdeId = CharacterizationEnv::nextId(self::$tenant, 'kladdeliste');
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdedate, bogfort, kladdenote, oprettet_af)
             VALUES ($1, CURRENT_DATE, '', 'chartest', 'chartest')",
            [$kladdeId]
        );
        # a line stored with three decimals before MB-86, shown on the page as 0,01
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, amount, kladde_id)
             VALUES (62656, '2026-06-13', 'chartest seed', 'F', $1, 'F', $2, 0.005, $3)",
            [$a, $b, $kladdeId]
        );
        $seed = CharacterizationEnv::one(self::$tenant, 'SELECT id FROM kassekladde WHERE kladde_id = $1', [$kladdeId]);
        $seedId = (int)$seed['id'];
        # every UPDATE of the line, with the row before and after (this test's own tenant only)
        CharacterizationEnv::rows(self::$tenant, 'CREATE TABLE chartest_kk_upd (old_row jsonb, new_row jsonb)');
        CharacterizationEnv::rows(
            self::$tenant,
            'CREATE FUNCTION chartest_kk_upd_log() RETURNS trigger AS $f$
             BEGIN INSERT INTO chartest_kk_upd VALUES (to_jsonb(OLD), to_jsonb(NEW)); RETURN NEW; END
             $f$ LANGUAGE plpgsql'
        );
        CharacterizationEnv::rows(
            self::$tenant,
            "CREATE TRIGGER chartest_kk_upd_t BEFORE UPDATE ON kassekladde FOR EACH ROW
             WHEN (OLD.id = $seedId) EXECUTE FUNCTION chartest_kk_upd_log()"
        );

        $post = [
            'save'     => 'on',
            'antal_ny' => '2',
            'id'       => ['1' => (string)$seedId],
            # row 1: the stored line, posted back as the page draws it
            'bila1'    => '62656',
            'dato1'    => '13-06-2026',
            'besk1'    => 'chartest seed',
            'd_ty1'    => 'F',
            'debe1'    => (string)$a,
            'k_ty1'    => 'F',
            'kred1'    => (string)$b,
            'belo1'    => '0,01',
            # row 2: a new line in the closing year that kept the page's proposal for the next year
            'bila2'    => '3',
            'dato2'    => '13-06-2026',
            'besk2'    => 'chartest new',
            'd_ty2'    => 'F',
            'debe2'    => (string)$a,
            'k_ty2'    => 'F',
            'kred2'    => (string)$b,
            'belo2'    => '12,345',
            'bilf2'    => '3',
            'bilfd2'   => '2027-06-13',
        ];
        $result = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_kassekladde_save.php',
            [CharacterizationEnv::sessionId(), (string)$kladdeId, json_encode($post)]
        );
        $this->assertSame(0, $result['exit'], 'the save page failed: ' . $result['stderr'] . $result['stdout']);
        $this->assertStringContainsString('CHARTEST_SAVE_DONE', $result['stdout'], 'the page did not run to completion');

        $after = CharacterizationEnv::one(self::$tenant, 'SELECT bilag, amount FROM kassekladde WHERE id = $1', [$seedId]);
        $this->assertSame('0.005', number_format((float)$after['amount'], 3, '.', ''), 'MB-86: the untouched line keeps its stored amount');
        # an UPDATE from opdater() writes the line's values again, which shows up as a change of anything but «pos»,
        # or as no change at all when it writes the same values
        foreach (CharacterizationEnv::rows(self::$tenant, 'SELECT old_row, new_row FROM chartest_kk_upd') as $logged) {
            $old = json_decode($logged['old_row'], true);
            $changed = array();
            foreach (json_decode($logged['new_row'], true) as $column => $value) {
                if (($old[$column] ?? null) !== $value) {
                    $changed[] = $column;
                }
            }
            $this->assertSame(array('pos'), $changed, 'MB-86: the untouched line is not written by the save');
        }
        $this->assertSame(62656, (int)$after['bilag']);

        $new = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT bilag, amount, beskrivelse FROM kassekladde WHERE kladde_id = $1 AND id <> $2 ORDER BY id',
            [$kladdeId, $seedId]
        );
        $this->assertCount(1, $new, 'the save stored the new line');
        $this->assertSame('chartest new', $new[0]['beskrivelse']);
        $this->assertSame(62657, (int)$new[0]['bilag'], 'SST-906: the new line takes the series of the year it is dated in');
        $this->assertSame('12.350', number_format((float)$new[0]['amount'], 3, '.', ''), 'MB-86: the new amount is stored in whole øre');
    }
}
