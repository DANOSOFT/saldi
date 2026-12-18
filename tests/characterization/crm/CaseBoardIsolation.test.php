<?php
// 20261218 CDX/ASR Verify that case-board moves and undo preserve the customer's status and sibling cases.
// 20261218 CDX/ASR Exercise atomic lifecycle transitions, revision conflicts and server-authoritative undo.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CaseBoardIsolation extends TestCase
{
    private ?CrmLeadFixture $fixture = null;
    private int $sales;
    private int $support;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        require_once __DIR__ . '/../support/CrmLeadFixture.php';
        // Every business table is connection-local; no existing tenant is opened or changed.
        $this->fixture = new CrmLeadFixture(TestDatabase::sqlFixture(static::class)->name());
        $this->fixture->query('CREATE TEMPORARY TABLE roles (id integer PRIMARY KEY)');
        $this->fixture->query('CREATE TEMPORARY TABLE role_permissions (role_id integer, permission_key text, level text)');
        $this->fixture->query('ALTER TABLE brugere ADD COLUMN role_id integer, ADD COLUMN rettigheder text, ADD COLUMN status boolean');
        $this->fixture->query('INSERT INTO roles VALUES (1)');
        $this->fixture->query("INSERT INTO brugere (id, ansat_id, role_id, rettigheder, status) VALUES (1,11,1,'1111111111111111',TRUE)");
        $this->fixture->query("INSERT INTO brugere (id, ansat_id, role_id, rettigheder, status) VALUES (2,12,1,'1111111111111111',TRUE)");
        $this->fixture->query("INSERT INTO role_permissions VALUES (1,'crm.access','write')");
        $this->fixture->query('CREATE TEMPORARY TABLE notifications (id serial PRIMARY KEY, user_id integer, type text, title text, body text, link text, expires date, source_key text, created timestamp DEFAULT current_timestamp)');
        $this->fixture->query('CREATE TEMPORARY TABLE notification_read (user_id integer, notification_id integer, read_at timestamp)');
        $GLOBALS['bruger_id'] = 1;
        $GLOBALS['revisor'] = false;
        $GLOBALS['ansat_navn'] = 'CRM owner';
        perm_current_levels(true);

        $this->fixture->query("UPDATE adresser SET status = '1' WHERE id = 2");
        $this->fixture->query("UPDATE grupper SET box3 = $1, box4 = $2 WHERE art = 'DebInfo'", [
            "1\t11\t12\t21\t22", "Customer status\tSales enquiry\tSales quote\tSupport queue\tSupport in progress",
        ]);
        $this->fixture->query("UPDATE grupper SET box2 = $1 WHERE art = 'SKN'", ["11\t12"]);
        $this->fixture->query("INSERT INTO grupper (id, art, kodenr, box1, box2) VALUES (28,'SKN',2,'Support',$1)", ["21\t22"]);
        $this->sales = $this->action('save_deal', ['cid' => 2, 't' => 'New sales agreement', 'v' => '1500.50', 'st' => '11', 'own' => 11])['id'];
        $this->support = $this->action('save_deal', ['cid' => 2, 't' => 'Existing installation support', 'v' => '0', 'st' => '21', 'own' => 11])['id'];
        $this->fixture->query("UPDATE crm_deals SET stage_since = '2026-01-03', lost_reason = ''");
    }

    protected function tearDown(): void
    {
        $this->fixture?->close();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function action(string $action, array $input): array
    {
        $result = $this->fixture->action(static fn(): array => crm_action($action, $input));
        self::assertArrayNotHasKey('error', $result, json_encode($result));
        return $result;
    }

    /** @return array<string, string|null> */
    private function deal(int $id): array
    {
        return $this->fixture->rows('SELECT * FROM crm_deals WHERE id = $1', [$id])[0];
    }

    /** @return array<string, string|null> */
    private function customer(): array
    {
        return $this->fixture->rows('SELECT * FROM adresser WHERE id = 2')[0];
    }

    /** @return list<array<string, string|null>> */
    private function history(): array
    {
        return $this->fixture->rows('SELECT * FROM historik WHERE konto_id = 2 ORDER BY id');
    }

    public function testTwoCasesOfOneCustomerMoveIndependentlyAndUndoKeepsTheOtherMove(): void
    {
        $customer = $this->customer();
        $sales = $this->deal($this->sales);
        $support = $this->deal($this->support);
        $history = $this->history();
        $visible = array_column(crm_deals(), null, 'id');
        self::assertSame(2, $visible[$this->sales]['cid']);
        self::assertSame(2, $visible[$this->support]['cid']);
        self::assertSame('11', $visible[$this->sales]['st']);
        self::assertSame('21', $visible[$this->support]['st']);

        $salesMove = $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);

        self::assertSame('12', $this->deal($this->sales)['stage']);
        self::assertSame(date('Y-m-d'), $this->deal($this->sales)['stage_since']);
        self::assertSame($support, $this->deal($this->support));
        self::assertSame($customer, $this->customer());

        $supportMove = $this->action('move_deal', ['id' => $this->support, 'st' => '22']);
        $movedSupport = $this->deal($this->support);
        self::assertSame('22', $movedSupport['stage']);
        self::assertSame('12', $this->deal($this->sales)['stage']);
        self::assertSame($customer, $this->customer());

        $this->action('restore_deal', ['id' => $this->sales, 'before' => $salesMove['before'], 'remove' => $salesMove['hid']]);

        self::assertSame($sales, $this->deal($this->sales));
        self::assertSame($movedSupport, $this->deal($this->support));
        self::assertSame($customer, $this->customer());
        $remainingHistory = $this->history();
        self::assertSame($history, array_slice($remainingHistory, 0, count($history)));
        self::assertSame([(string) $supportMove['hid']], array_column(array_slice($remainingHistory, count($history)), 'id'));
        self::assertStringContainsString('Existing installation support', end($remainingHistory)['notat']);
        self::assertSame([], $this->fixture->rows('SELECT * FROM ordrer'));
    }

    /** @return array<string, array{string, string}> */
    public static function closedStates(): array
    {
        return ['won' => ['won', ''], 'lost' => ['lost', "Customer's budget changed"]];
    }

    #[DataProvider('closedStates')]
    public function testClosingAndRestoringOneCasePreservesTheOtherCaseAndItsHistory(string $state, string $reason): void
    {
        $customer = $this->customer();
        $sales = $this->deal($this->sales);
        $support = $this->deal($this->support);
        $history = $this->history();

        $closed = $this->action('move_deal', ['id' => $this->sales, 'state' => $state, 'reason' => $reason]);

        self::assertSame($state, $this->deal($this->sales)['state']);
        self::assertSame('11', $this->deal($this->sales)['stage']);
        self::assertSame(date('Y-m-d'), $this->deal($this->sales)['closed']);
        self::assertSame($reason, $this->deal($this->sales)['lost_reason']);
        self::assertSame($support, $this->deal($this->support));
        self::assertSame($customer, $this->customer());
        $closedHistory = $this->history();
        self::assertCount(count($history) + 1, $closedHistory);
        self::assertSame('deal', end($closedHistory)['type']);
        self::assertStringContainsString('New sales agreement', end($closedHistory)['notat']);
        if ($reason !== '') {
            self::assertStringContainsString($reason, end($closedHistory)['notat']);
        }

        $this->action('restore_deal', ['id' => $this->sales, 'before' => $closed['before'], 'remove' => $closed['hid']]);

        self::assertSame($sales, $this->deal($this->sales));
        self::assertSame($support, $this->deal($this->support));
        self::assertSame($customer, $this->customer());
        self::assertSame($history, $this->history());
        self::assertSame([], $this->fixture->rows('SELECT * FROM ordrer'));
    }

    public function testReadOnlyUserCannotMoveCloseOrRestoreEitherCase(): void
    {
        $move = $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);
        $customer = $this->customer();
        $deals = $this->fixture->rows('SELECT * FROM crm_deals ORDER BY id');
        $history = $this->history();
        $this->fixture->query("UPDATE role_permissions SET level = 'read' WHERE permission_key = 'crm.access'");
        perm_current_levels(true);
        self::assertTrue(crm_can_read());
        self::assertFalse(crm_can_write());
        self::assertCount(2, crm_deals());

        foreach ([$this->sales, $this->support] as $id) {
            foreach ([['st' => '21'], ['state' => 'won'], ['state' => 'lost', 'reason' => 'Declined']] as $change) {
                $result = $this->fixture->action(static fn(): array => crm_action('move_deal', ['id' => $id] + $change));
                self::assertSame(['error' => 'noaccess'], $result);
            }
            $result = $this->fixture->action(static fn(): array => crm_action('restore_deal', [
                'id' => $id, 'before' => $move['before'], 'remove' => $move['hid'],
            ]));
            self::assertSame(['error' => 'noaccess'], $result);
        }

        self::assertSame($customer, $this->customer());
        self::assertSame($deals, $this->fixture->rows('SELECT * FROM crm_deals ORDER BY id'));
        self::assertSame($history, $this->history());
    }

    public function testStageAndOutcomeCommitAsOneTransitionAndUndoPreservesLaterDetailEdits(): void
    {
        $before = $this->deal($this->sales);
        $history = $this->history();
        $result = $this->action('move_deal', ['id' => $this->sales, 'st' => '22', 'state' => 'won', 'expected' => 0]);

        self::assertSame('22', $this->deal($this->sales)['stage']);
        self::assertSame('won', $this->deal($this->sales)['state']);
        self::assertSame(1, $result['rev']);
        self::assertCount(count($history) + 1, $this->history());
        $last = $this->fixture->rows('SELECT notat FROM historik WHERE id = $1', [$result['hid']])[0]['notat'];
        self::assertStringContainsString('Sales enquiry → Support in progress', $last);
        self::assertStringContainsString('vundet', $last);
        $visible = array_column(crm_deals(), null, 'id');
        self::assertSame(['22', 'won', 1], [$visible[$this->sales]['st'], $visible[$this->sales]['state'], $visible[$this->sales]['rev']]);

        $this->action('save_deal', ['id' => $this->sales, 'cid' => 2, 't' => 'New customer wording', 'v' => '1900', 'own' => 11]);
        $this->action('restore_deal', ['id' => $this->sales, 'remove' => $result['hid']]);

        self::assertSame(crm_deal_snapshot($before), crm_deal_snapshot($this->deal($this->sales)));
        self::assertSame('New customer wording', $this->deal($this->sales)['title']);
        self::assertSame('1900.00', $this->deal($this->sales)['amount']);
        self::assertSame($history, $this->history());
        self::assertSame(2, array_column(crm_deals(), null, 'id')[$this->sales]['rev']);
    }

    public function testRepeatedTransitionDoesNotRepeatHistoryNotificationOrRevision(): void
    {
        $this->fixture->query('UPDATE crm_deals SET ansat_id = 12 WHERE id = $1', [$this->sales]);
        $input = ['id' => $this->sales, 'st' => '12', 'state' => 'lost', 'reason' => "Customer's budget", 'expected' => 0];
        $first = $this->action('move_deal', $input);
        $history = $this->history();
        $notifications = $this->fixture->rows('SELECT * FROM notifications ORDER BY id');
        self::assertCount(1, $notifications);

        self::assertSame(['id' => $this->sales, 'unchanged' => true, 'rev' => 1], $this->action('move_deal', $input));
        self::assertSame($history, $this->history());
        self::assertSame($notifications, $this->fixture->rows('SELECT * FROM notifications ORDER BY id'));
        self::assertSame(1, $first['rev']);

        $stale = $this->fixture->action(fn(): array => crm_action('move_deal', ['id' => $this->sales, 'st' => '22', 'state' => 'open', 'expected' => 0]));
        self::assertSame(['error' => 'conflict'], $stale);
        self::assertSame($history, $this->history());
        self::assertSame('lost', $this->deal($this->sales)['state']);
        self::assertSame('12', $this->deal($this->sales)['stage']);
    }

    public function testStaleStageUndoCannotReopenAColleaguesClosureOrDeleteAnyHistoryOrNotifications(): void
    {
        $move = $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);
        $firstSession = $_SESSION;
        $_SESSION = [];
        $this->action('move_deal', ['id' => $this->sales, 'state' => 'won', 'expected' => 1]);
        $_SESSION = $firstSession;
        $this->fixture->query("INSERT INTO notifications (user_id, type, source_key) VALUES (1,'crm',$1), (1,'crm',$2)", [
            'crm:deal:' . $this->sales . ':won', 'crm:deal:' . $this->support . ':won',
        ]);
        $this->fixture->query('INSERT INTO notification_read SELECT 1, id, current_timestamp FROM notifications');
        $history = $this->history();
        $notifications = $this->fixture->rows('SELECT * FROM notifications ORDER BY id');
        $reads = $this->fixture->rows('SELECT * FROM notification_read ORDER BY notification_id');

        $result = $this->fixture->action(fn(): array => crm_action('restore_deal', ['id' => $this->sales, 'before' => $move['before'], 'remove' => $move['hid']]));

        self::assertSame(['error' => 'conflict'], $result);
        self::assertSame('won', $this->deal($this->sales)['state']);
        self::assertSame('12', $this->deal($this->sales)['stage']);
        self::assertSame($history, $this->history());
        self::assertSame($notifications, $this->fixture->rows('SELECT * FROM notifications ORDER BY id'));
        self::assertSame($reads, $this->fixture->rows('SELECT * FROM notification_read ORDER BY notification_id'));
    }

    public function testReturningToTheSameStageStillInvalidatesAnOlderUndo(): void
    {
        $first = $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);
        $afterFirst = crm_deal_snapshot($this->deal($this->sales));
        $this->action('move_deal', ['id' => $this->sales, 'st' => '11']);
        $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);
        self::assertSame($afterFirst, crm_deal_snapshot($this->deal($this->sales)), 'The field values alone cannot detect this newer transition.');
        $history = $this->history();

        $result = $this->fixture->action(fn(): array => crm_action('restore_deal', ['id' => $this->sales, 'remove' => $first['hid']]));

        self::assertSame(['error' => 'conflict'], $result);
        self::assertSame($history, $this->history());
        self::assertSame(3, array_column(crm_deals(), null, 'id')[$this->sales]['rev']);
    }

    public function testUndoUsesItsSessionSnapshotAndRejectsForeignHistoryCaseUserAndLedger(): void
    {
        $original = $this->deal($this->sales);
        $sales = $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);
        $support = $this->action('move_deal', ['id' => $this->support, 'st' => '22']);
        $history = $this->history();
        $restore = ['id' => $this->sales, 'remove' => $sales['hid']];
        $call = fn(array $input): array => $this->fixture->action(static fn(): array => crm_action('restore_deal', $input));
        self::assertSame(['error' => 'gone'], $call(['id' => $this->sales, 'remove' => $support['hid']]));
        self::assertSame(['error' => 'gone'], $call(['id' => $this->support, 'remove' => $sales['hid']]));
        $session = $_SESSION;
        $_SESSION = [];
        self::assertSame(['error' => 'gone'], $call($restore));
        $_SESSION = $session;
        $GLOBALS['bruger_id'] = 2;
        self::assertSame(['error' => 'gone'], $call($restore));
        $GLOBALS['bruger_id'] = 1;
        $GLOBALS['db'] = 'other_fixture';
        self::assertSame(['error' => 'gone'], $call($restore));
        $GLOBALS['db'] = 'crm_fixture';
        self::assertSame($history, $this->history());

        // A forged client snapshot has no authority; only the initiating session's saved fields are restored.
        $this->action('restore_deal', $restore + ['before' => ['stage' => '22', 'state' => 'won', 'closed' => '2025-01-01']]);
        self::assertSame($original, $this->deal($this->sales));
        self::assertSame('22', $this->deal($this->support)['stage']);
        self::assertSame(['error' => 'gone'], $call($restore));
        self::assertCount(1, $this->fixture->rows('SELECT id FROM historik WHERE id = $1', [$support['hid']]));
    }

    public function testUndoingAStagePreservesExistingOutcomeNotifications(): void
    {
        $this->action('move_deal', ['id' => $this->sales, 'state' => 'won']);
        $this->fixture->query("INSERT INTO notifications (user_id, type, source_key) VALUES (1,'crm',$1)", ['crm:deal:' . $this->sales . ':won']);
        $notifications = $this->fixture->rows('SELECT * FROM notifications');
        $move = $this->action('move_deal', ['id' => $this->sales, 'st' => '12']);

        $this->action('restore_deal', ['id' => $this->sales, 'remove' => $move['hid']]);

        self::assertSame('won', $this->deal($this->sales)['state']);
        self::assertSame('11', $this->deal($this->sales)['stage']);
        self::assertSame($notifications, $this->fixture->rows('SELECT * FROM notifications'));
    }

    public function testDeleteAndItsUndoAreRevisionCheckedAndCannotBeReplayed(): void
    {
        $original = $this->deal($this->sales);
        $history = $this->history();
        $deleted = $this->action('delete_deal', ['id' => $this->sales, 'expected' => 0]);
        self::assertSame('deleted', $this->deal($this->sales)['state']);
        self::assertSame(['id' => $this->sales, 'unchanged' => true, 'rev' => 1], $this->action('delete_deal', ['id' => $this->sales, 'expected' => 0]));
        self::assertCount(count($history) + 1, $this->history());

        $this->action('restore_deal', ['id' => $this->sales, 'remove' => $deleted['hid']]);

        self::assertSame($original, $this->deal($this->sales));
        self::assertSame($history, $this->history());
        self::assertSame(['error' => 'gone'], $this->fixture->action(fn(): array => crm_action('restore_deal', ['id' => $this->sales, 'remove' => $deleted['hid']])));
        self::assertSame(['error' => 'conflict'], $this->fixture->action(fn(): array => crm_action('delete_deal', ['id' => $this->sales, 'expected' => 0])));
        self::assertSame(2, array_column(crm_deals(), null, 'id')[$this->sales]['rev']);
    }

    public function testRolledBackCombinedTransitionLeavesNoStateRevisionHistoryOrNotification(): void
    {
        $this->fixture->query('UPDATE crm_deals SET ansat_id = 12 WHERE id = $1', [$this->sales]);
        $before = $this->deal($this->sales);
        $history = $this->history();
        $this->fixture->query('BEGIN');
        $result = crm_action('move_deal', ['id' => $this->sales, 'st' => '22', 'state' => 'won', 'expected' => 0]);
        self::assertArrayNotHasKey('error', $result);
        self::assertSame('won', $this->deal($this->sales)['state']);
        self::assertCount(1, $this->fixture->rows('SELECT * FROM notifications'));
        $this->fixture->query('ROLLBACK');

        self::assertSame($before, $this->deal($this->sales));
        self::assertSame($history, $this->history());
        self::assertSame([], $this->fixture->rows("SELECT * FROM settings WHERE var_grp = 'crm_deal_revision'"));
        self::assertSame([], $this->fixture->rows('SELECT * FROM notifications'));
        self::assertSame(['error' => 'conflict'], $this->fixture->action(fn(): array => crm_action('restore_deal', ['id' => $this->sales, 'remove' => $result['hid']])));
    }
}
