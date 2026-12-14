<?php
// tests/characterization/debitor/DunningCharacterizationTest.test.php
//
// Characterization tests for the dunning generator (debitor/ny_rykker.php).
//
// The automatic run ("Dan rykkere", kontoliste=alle) does three things:
//
//   1. every unsettled open post that is overdue by more than ffdage1 days
//      gets a level-1 dunning order (art='R1') with a fee line;
//   2. every standing R1 older than ffdage2 days is booked and escalated;
//   3. every standing R2 older than ffdage3 days is booked and escalated.
//
// The grace-day arithmetic in (2) and (3) was broken for years by a stray
// semicolon - `$utid = date('U');-$ffdage2*3600*24;` - which made the cutoff
// "now" instead of "now minus the grace period", so a dunning raised
// yesterday was escalated today regardless of the configured grace days. That
// was fixed in b09ccd49 (PR #422). The tests below are the regression guard:
// test_a_level_1_dunning_inside_its_grace_period_is_not_escalated fails
// against the pre-fix code.
//
// "Ny rykker" (rykker_id=...) raises the next level for reminders ticked
// under Bogførte rykkere. It used to skip the grace period: an R1 posted
// today got its R2 straight away (testlab dunning-run, R2 10809). It now
// waits ffdage2 / ffdage3 days, the same cutoffs as (2) and (3).
//
// The grace-day counts and the fee item are tenant settings that a stock
// installation does not ship - see Fixtures::dunningConfig().
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20260725 CL/LH Created for the end-to-end coverage push.
// 20261028 CL/LH The first-grace-period test pinned a defect that #444 fixed; it now asserts the fix.
// 20261105 CL/LH Ny rykker waits the grace period of the reminder it escalates.
// 20261111 CDX/NTR Isolate the test class database and session.
// 20261123 CDX/NTR Port the reviewed test fixture repairs to hml/shopify.
// 20261125 CL/ASR Dates as the page has them (support/AppTimezone.php): between midnight and 01:00 the UTC date of the test process was the day before.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/AppTimezone.php';

final class DunningCharacterizationTest extends CharacterizationTestCase
{
    use AppTimezone;

    private const FFDAGE1 = 8;   // days overdue before an invoice is dunned
    private const FFDAGE2 = 10;  // days an R1 may stand before escalation
    private const FFDAGE3 = 14;  // days an R2 may stand before escalation

    private static int $faktnrSeq = 7000;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::useAppTimezone();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreTimezone();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        // Every test starts from a tenant with no receivables and no dunnings
        // of its own, so an "all debtors" run only sees what the test put
        // there.
        self::rows("DELETE FROM ordrelinjer WHERE ordre_id IN (SELECT id FROM ordrer WHERE art LIKE 'R%')");
        self::rows("DELETE FROM ordrer WHERE art LIKE 'R%'");
        self::rows("DELETE FROM openpost");

        self::$fx->dunningConfig(self::FFDAGE1, self::FFDAGE2, self::FFDAGE3);
    }

    private static function nextFaktnr(): string
    {
        return (string)(++self::$faktnrSeq);
    }

    private function runDunning(): void
    {
        self::runChild('run_ny_rykker.php', [CharacterizationEnv::sessionId()]);
    }

    /**
     * "Ny rykker" on the given reminders, as debitor/rapport.php sends it.
     *
     * @return string the page's output
     */
    private function newReminder(int $reminderId): string
    {
        return self::runChild('run_ny_rykker.php', [CharacterizationEnv::sessionId(), (string)$reminderId])['stdout'];
    }

    /**
     * A debtor with one overdue invoice and the R1 the automatic run raises
     * for it. ny_rykker.php does not read the status, so the R1 is not posted.
     *
     * @return array{0:array, 1:array<string,string>} the debtor and the R1 row
     */
    private function debtorWithLevelOneDunning(): array
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 810.00, self::FFDAGE1 + 5, self::nextFaktnr());
        $this->runDunning();
        $dunnings = $this->dunningsFor($debtor);
        $this->assertCount(1, $dunnings, 'precondition: a level-1 dunning exists');
        return [$debtor, $dunnings[0]];
    }

    private static function ageDunning(int $dunningId, int $days): void
    {
        self::rows(
            'UPDATE ordrer SET ordredate = $1 WHERE id = $2',
            [date('Y-m-d', strtotime("-$days days")), $dunningId]
        );
    }

    /** @return list<string> the levels of a debtor's dunnings, oldest first */
    private function levelsFor(array $debtor): array
    {
        return array_map(static fn(array $d): string => trim((string)$d['art']), $this->dunningsFor($debtor));
    }

    /** @return list<array<string,string>> dunning orders for a debtor, oldest first */
    private function dunningsFor(array $debtor): array
    {
        return self::rows(
            "SELECT id, art, status, betalt, sum, ordredate FROM ordrer
             WHERE konto_id = $1 AND art LIKE 'R%' ORDER BY id",
            [$debtor['id']]
        );
    }

    public function test_an_invoice_overdue_beyond_the_grace_period_is_dunned(): void
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 1000.00, self::FFDAGE1 + 5, self::nextFaktnr());

        $this->runDunning();

        $dunnings = $this->dunningsFor($debtor);
        $this->assertCount(1, $dunnings, 'one level-1 dunning is raised');
        $this->assertSame('R1', trim($dunnings[0]['art']), 'the dunning is at level 1');
    }

    /**
     * ffdage1, the "days overdue before the first dunning" setting, holds an
     * invoice back until its grace period has passed.
     *
     * ny_rykker.php used to compute the cutoff before $dd existed, so the
     * setting was discarded and an invoice was dunned the day after it fell
     * due. #444 fixed that (dunning_cutoff_date($ffdage1)).
     */
    public function test_an_invoice_inside_the_first_grace_period_is_not_dunned(): void
    {
        $debtor = self::$fx->debtor();
        // Well inside the configured 8-day grace period.
        self::$fx->openPost($debtor, 1000.00, 1, self::nextFaktnr());

        $this->runDunning();

        $this->assertSame(
            [],
            $this->dunningsFor($debtor),
            'an invoice one day overdue is not dunned while ffdage1 = ' . self::FFDAGE1
        );
    }

    /**
     * An invoice that is not yet due is not dunned.
     */
    public function test_an_invoice_not_yet_due_is_not_dunned(): void
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 1000.00, -5, self::nextFaktnr()); // due in five days

        $this->runDunning();

        $this->assertSame([], $this->dunningsFor($debtor), 'an invoice that is not yet due is not dunned');
    }

    /** A settled open post is not a receivable and must not be dunned. */
    public function test_a_settled_open_post_is_not_dunned(): void
    {
        $debtor = self::$fx->debtor();
        $postId = self::$fx->openPost($debtor, 1000.00, self::FFDAGE1 + 30, self::nextFaktnr());
        self::rows("UPDATE openpost SET udlignet = '1' WHERE id = $1", [$postId]);

        $this->runDunning();

        $this->assertSame([], $this->dunningsFor($debtor), 'settled posts are not dunned');
    }

    /** A credit balance (negative open post) is not a receivable either. */
    public function test_a_credit_balance_is_not_dunned(): void
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, -1000.00, self::FFDAGE1 + 30, self::nextFaktnr());

        $this->runDunning();

        $this->assertSame([], $this->dunningsFor($debtor), 'a customer in credit is not dunned');
    }

    /** The dunning carries a fee line taken from the configured fee item. */
    public function test_the_dunning_carries_the_configured_fee(): void
    {
        $config = self::$fx->dunningConfig(self::FFDAGE1, self::FFDAGE2, self::FFDAGE3, 100.00);
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 2500.00, self::FFDAGE1 + 5, self::nextFaktnr());

        $this->runDunning();

        $dunnings = $this->dunningsFor($debtor);
        $this->assertCount(1, $dunnings);

        $feeLines = self::rows(
            'SELECT pris, antal FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2',
            [(int)$dunnings[0]['id'], $config['fee_item']['id']]
        );
        $this->assertCount(1, $feeLines, 'the dunning has exactly one fee line');
        $this->assertEqualsWithDelta(100.00, (float)$feeLines[0]['pris'], 0.005, 'the fee is the item sales price');
        $this->assertEqualsWithDelta(100.00, (float)$dunnings[0]['sum'], 0.005, 'the dunning total is the fee');
    }

    /** Two overdue invoices for one debtor are collected into a single dunning. */
    public function test_several_overdue_invoices_produce_one_dunning_per_debtor(): void
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 400.00, self::FFDAGE1 + 5, self::nextFaktnr());
        self::$fx->openPost($debtor, 600.00, self::FFDAGE1 + 9, self::nextFaktnr());

        $this->runDunning();

        $dunnings = $this->dunningsFor($debtor);
        $this->assertCount(1, $dunnings, 'one dunning covers all of a debtor\'s overdue invoices');

        $postLines = self::rows(
            "SELECT enhed FROM ordrelinjer WHERE ordre_id = $1 AND enhed <> '' AND enhed IS NOT NULL",
            [(int)$dunnings[0]['id']]
        );
        $this->assertCount(2, $postLines, 'both open posts are listed on the dunning');
    }

    /** Separate debtors get separate dunnings. */
    public function test_each_debtor_gets_its_own_dunning(): void
    {
        $first = self::$fx->debtor();
        $second = self::$fx->debtor();
        self::$fx->openPost($first, 100.00, self::FFDAGE1 + 5, self::nextFaktnr());
        self::$fx->openPost($second, 200.00, self::FFDAGE1 + 5, self::nextFaktnr());

        $this->runDunning();

        $this->assertCount(1, $this->dunningsFor($first));
        $this->assertCount(1, $this->dunningsFor($second));
    }

    /**
     * REGRESSION GUARD for the grace-day bug fixed in b09ccd49 (PR #422).
     *
     * A level-1 dunning raised inside its ffdage2 grace period must be left
     * standing. Before the fix, `$rykkerfrist2` was today rather than today
     * minus ffdage2, so any dunning raised before today was booked and
     * escalated immediately - customers were charged the level-2 fee days or
     * weeks early.
     */
    public function test_a_level_1_dunning_inside_its_grace_period_is_not_escalated(): void
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 1000.00, self::FFDAGE1 + 5, self::nextFaktnr());
        $this->runDunning();

        $dunnings = $this->dunningsFor($debtor);
        $this->assertCount(1, $dunnings, 'precondition: a level-1 dunning exists');
        $dunningId = (int)$dunnings[0]['id'];

        // Age it to just inside the grace period.
        self::rows(
            "UPDATE ordrer SET ordredate = $1 WHERE id = $2",
            [date('Y-m-d', strtotime('-' . (self::FFDAGE2 - 2) . ' days')), $dunningId]
        );

        $this->runDunning();

        $after = self::one('SELECT art, betalt FROM ordrer WHERE id = $1', [$dunningId]);
        $this->assertSame('R1', trim((string)$after['art']), 'the dunning stays at level 1');
        $this->assertNotSame(
            'on',
            trim((string)$after['betalt']),
            'the dunning is not booked before its grace period is up (ny_rykker.php:132)'
        );
    }

    /**
     * The other half of the same guard: once the grace period HAS passed, the
     * level-1 dunning is booked, so the fix did not simply disable escalation.
     */
    public function test_a_level_1_dunning_past_its_grace_period_is_booked(): void
    {
        $debtor = self::$fx->debtor();
        self::$fx->openPost($debtor, 1000.00, self::FFDAGE1 + 5, self::nextFaktnr());
        $this->runDunning();

        $dunnings = $this->dunningsFor($debtor);
        $this->assertCount(1, $dunnings, 'precondition: a level-1 dunning exists');
        $dunningId = (int)$dunnings[0]['id'];

        self::rows(
            "UPDATE ordrer SET ordredate = $1 WHERE id = $2",
            [date('Y-m-d', strtotime('-' . (self::FFDAGE2 + 5) . ' days')), $dunningId]
        );

        $this->runDunning();

        $after = self::one('SELECT betalt FROM ordrer WHERE id = $1', [$dunningId]);
        $this->assertSame(
            'on',
            trim((string)$after['betalt']),
            'the dunning is booked once its grace period has passed'
        );
    }

    /**
     * REGRESSION GUARD for testlab dunning-run (R2 10809): Ny rykker on an
     * R1 raised today is refused, and the page says which løbenr.
     */
    public function test_a_new_reminder_on_a_level_1_dunning_raised_today_is_refused(): void
    {
        [$debtor, $r1] = $this->debtorWithLevelOneDunning();
        $ordrenr = (string)self::one('SELECT ordrenr FROM ordrer WHERE id = $1', [(int)$r1['id']])['ordrenr'];

        $page = $this->newReminder((int)$r1['id']);

        $this->assertSame(['R1'], $this->levelsFor($debtor), 'no R2 is raised while ffdage2 = ' . self::FFDAGE2);
        $this->assertMatchesRegularExpression('/<script>alert\((".*?")\);<\/script>/', $page, 'the refusal is shown');
        preg_match('/<script>alert\((".*?")\);<\/script>/', $page, $alert);
        $this->assertStringContainsString("løbenr. $ordrenr,", (string)json_decode($alert[1]), 'the refusal names the løbenr');
    }

    /** The cutoff is the automatic run's: an R1 must be more than ffdage2 days old. */
    public function test_a_new_reminder_waits_until_the_level_1_dunning_is_past_ffdage2(): void
    {
        [$debtor, $r1] = $this->debtorWithLevelOneDunning();

        self::ageDunning((int)$r1['id'], self::FFDAGE2);
        $this->newReminder((int)$r1['id']);
        $this->assertSame(['R1'], $this->levelsFor($debtor), 'an R1 exactly ffdage2 days old is not escalated, as in the automatic run');

        self::ageDunning((int)$r1['id'], self::FFDAGE2 + 1);
        $page = $this->newReminder((int)$r1['id']);
        $this->assertSame(['R1', 'R2'], $this->levelsFor($debtor), 'an R1 past ffdage2 gets its R2');
        $this->assertStringNotContainsString('<script>alert(', $page, 'no refusal for an escalation that is due');
    }

    /** R2 -> R3 waits ffdage3, not ffdage2. */
    public function test_a_new_reminder_waits_until_the_level_2_dunning_is_past_ffdage3(): void
    {
        [$debtor, $r1] = $this->debtorWithLevelOneDunning();
        self::ageDunning((int)$r1['id'], self::FFDAGE3 + 10);
        $this->newReminder((int)$r1['id']);
        $dunnings = $this->dunningsFor($debtor);
        $this->assertSame(['R1', 'R2'], $this->levelsFor($debtor), 'precondition: an R2 exists');
        $r2Id = (int)$dunnings[1]['id'];

        self::ageDunning($r2Id, self::FFDAGE3);
        $this->newReminder($r2Id);
        $this->assertSame(['R1', 'R2'], $this->levelsFor($debtor), 'an R2 past ffdage2 but not past ffdage3 is not escalated');

        self::ageDunning($r2Id, self::FFDAGE3 + 1);
        $this->newReminder($r2Id);
        $this->assertSame(['R1', 'R2', 'R3'], $this->levelsFor($debtor), 'an R2 past ffdage3 gets its R3');
    }
}
