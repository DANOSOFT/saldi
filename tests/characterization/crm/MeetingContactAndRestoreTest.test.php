<?php
// 20261207 CL/LH Created (review #1199, ZaynSaul).
//                A meeting whose contact person changes sends the contact invited before a cancellation; the new one is invited only when ticked.
//                Fortryd after deleting a history entry gives it its old id again, so its attachment (stored under that id) is found.
//                A restored meeting's invitation comes after its cancellation (a higher SEQUENCE for the same UID).
//
// crm_action() runs on CrmLeadFixture's temporary PostgreSQL tables. The invitations are what crm_queue_invites() puts in
// $GLOBALS['crm_mail_queue'] for crm_flush_mail(), which this test never calls: no mail leaves.

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MeetingContactAndRestoreTest extends TestCase
{
    private ?CrmLeadFixture $fixture = null;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        require_once __DIR__ . '/../support/CrmLeadFixture.php';
        $this->fixture = new CrmLeadFixture(TestDatabase::sqlFixture(static::class)->name());
        // Two contact persons of the debtor 2 (Existing debtor).
        $this->fixture->query("INSERT INTO ansatte (id, konto_id, navn, email) VALUES
            (21, 2, 'Contact A', 'a@example.invalid'), (22, 2, 'Contact B', 'b@example.invalid')");
        $GLOBALS['crm_mail_queue'] = [];
    }

    protected function tearDown(): void
    {
        $this->fixture?->close();
    }

    /** @return array<string, mixed> */
    private function action(string $action, array $input): array
    {
        $result = $this->fixture->action(static fn(): array => crm_action($action, $input));
        self::assertArrayNotHasKey('error', $result, json_encode($result));
        return $result;
    }

    /** @return list<string> "<METHOD> <address>" of every invitation queued since the last call */
    private function mails(): array
    {
        $out = [];
        foreach ($GLOBALS['crm_mail_queue'] as [$to, $subject, $text, $ics]) {
            self::assertSame(1, preg_match('/^METHOD:(\w+)\r?$/m', $ics, $m), $ics);
            $out[] = $m[1] . ' ' . $to;
        }
        $GLOBALS['crm_mail_queue'] = [];
        sort($out);
        return $out;
    }

    /** @return array<string, mixed> */
    private function meeting(array $changes = []): array
    {
        return array_replace(['cid' => 2, 'date' => '2027-03-01', 'start' => '10:00', 'dur' => 60, 'owner' => 11,
            'with' => [], 'to' => 21, 'note' => 'Review', 'invite' => false, 'inviteContact' => true], $changes);
    }

    public function testAnotherContactPersonCancelsTheMeetingForTheOneInvitedBefore(): void
    {
        $hid = $this->action('save_meeting', $this->meeting())['id'];
        self::assertSame(['REQUEST a@example.invalid'], $this->mails());

        $this->action('save_meeting', $this->meeting(['id' => $hid, 'to' => 22]));

        self::assertSame(['CANCEL a@example.invalid', 'REQUEST b@example.invalid'], $this->mails());
        self::assertSame('22', $this->fixture->rows('SELECT kontakt_id FROM historik WHERE id = $1', [$hid])[0]['kontakt_id']);
        self::assertSame('1', $this->fixture->rows('SELECT invite_contact FROM crm_meetings WHERE historik_id = $1', [$hid])[0]['invite_contact']);
    }

    public function testAnotherContactPersonNotTickedIsNotInvitedAndTheOldOneIsCancelled(): void
    {
        $hid = $this->action('save_meeting', $this->meeting())['id'];
        $this->mails();

        $this->action('save_meeting', $this->meeting(['id' => $hid, 'to' => 22, 'inviteContact' => false]));

        self::assertSame(['CANCEL a@example.invalid'], $this->mails());
        // The new contact has no invitation, so a later send or delete does not reach either contact.
        self::assertSame('0', $this->fixture->rows('SELECT invite_contact FROM crm_meetings WHERE historik_id = $1', [$hid])[0]['invite_contact']);
        // A resend offered before (another tab) sends nothing now: no invitation is left, and the team was never invited.
        self::assertSame(0, $this->action('send_invites', ['id' => $hid])['mails']);
        self::assertSame([], $this->mails());
    }

    public function testUndoingAContactChangeInvitesTheFirstContactAgain(): void
    {
        $hid = $this->action('save_meeting', $this->meeting())['id'];
        $this->action('save_meeting', $this->meeting(['id' => $hid, 'to' => 22]));
        $this->mails();

        // What crm.js's undo sends: the old contact, invited again because it was invited before the change.
        $this->action('save_meeting', $this->meeting(['id' => $hid, 'to' => 21, 'inviteContact' => true]));

        self::assertSame(['CANCEL b@example.invalid', 'REQUEST a@example.invalid'], $this->mails());
    }

    public function testTheSameContactPersonIsNotCancelled(): void
    {
        $hid = $this->action('save_meeting', $this->meeting())['id'];
        $this->mails();

        $this->action('save_meeting', $this->meeting(['id' => $hid, 'start' => '11:00']));

        self::assertSame(['REQUEST a@example.invalid'], $this->mails());
    }

    public function testARestoredHistoryEntryKeepsItsIdAndSoItsAttachment(): void
    {
        $id = $this->action('add_entry', ['cid' => 2, 'type' => 'note', 'note' => 'Signed contract', 'to' => 21])['id'];
        // includes/bilag.php stores the file as dokumenter/debitor_2/doc_<id> and names it in historik.dokument.
        $this->fixture->query("UPDATE historik SET dokument = 'kontrakt.pdf' WHERE id = $1", [$id]);

        $deleted = $this->action('delete_entry', ['id' => $id]);
        $restored = $this->action('restore_entry', ['row' => $deleted['row']]);

        self::assertSame($id, $restored['id'], 'the restored entry has another id, so bilag.php looks for another file');
        $row = $this->fixture->rows('SELECT konto_id, notat, dokument FROM historik WHERE id = $1', [$id]);
        self::assertSame([['konto_id' => '2', 'notat' => 'Signed contract', 'dokument' => 'kontrakt.pdf']], $row);
        self::assertSame('1', $this->fixture->rows('SELECT count(*) AS n FROM historik WHERE konto_id = 2')[0]['n']);
    }

    public function testARestoredMeetingsInvitationComesAfterItsCancellation(): void
    {
        $hid = $this->action('save_meeting', $this->meeting())['id'];
        $this->mails();
        $deleted = $this->action('delete_entry', ['id' => $hid, 'cancel' => true]);
        $cancel = $GLOBALS['crm_mail_queue'][0][3];
        self::assertSame(['CANCEL a@example.invalid'], $this->mails());

        $back = $this->action('restore_entry', ['row' => $deleted['row']]);
        $this->action('send_invites', ['id' => $back['id']]);
        $request = $GLOBALS['crm_mail_queue'][0][3];
        self::assertSame(['REQUEST a@example.invalid'], $this->mails());

        // Same UID, so the calendar keeps the newest SEQUENCE: the invitation must come after the cancellation.
        $field = static function (string $ics, string $name): string {
            self::assertSame(1, preg_match('/^' . $name . ':(.+?)\r?$/m', $ics, $m), $ics);
            return $m[1];
        };
        self::assertSame($field($cancel, 'UID'), $field($request, 'UID'));
        self::assertGreaterThan((int) $field($cancel, 'SEQUENCE'), (int) $field($request, 'SEQUENCE'));
    }

    public function testOnlyAnEntryThisSessionDeletedIsRestoredAndOnlyOnce(): void
    {
        $id = $this->action('add_entry', ['cid' => 2, 'type' => 'note', 'note' => 'Kept'])['id'];
        $deleted = $this->action('delete_entry', ['id' => $id]);
        $this->action('restore_entry', ['row' => $deleted['row']]);
        $restoreAgain = fn(): array => $this->fixture->action(static fn(): array => crm_action('restore_entry', ['row' => $deleted['row']]));

        self::assertSame(['error' => 'gone'], $restoreAgain(), 'a second click restored the entry twice');
        // What the browser sends besides the id is not used.
        $tampered = $deleted['row'];
        $tampered['cid'] = 3;
        $tampered['note'] = 'Changed';
        $other = $this->action('add_entry', ['cid' => 2, 'type' => 'note', 'note' => 'Second'])['id'];
        $second = $this->action('delete_entry', ['id' => $other]);
        $tampered['id'] = $second['row']['id'];
        $this->action('restore_entry', ['row' => $tampered]);
        self::assertSame([['konto_id' => '2', 'notat' => 'Second']], $this->fixture->rows('SELECT konto_id, notat FROM historik WHERE id = $1', [$other]));
        $_SESSION = [];   // another session, or a row made up in the browser
        self::assertSame(['error' => 'gone'], $restoreAgain());
        self::assertSame('2', $this->fixture->rows('SELECT count(*) AS n FROM historik WHERE konto_id = 2')[0]['n']);
    }

    public function testARestoredLegacyFollowUpComesBackOpenAsItWas(): void
    {
        // A follow-up the old pages wrote (completed NULL), open because it is the customer's newest dated row.
        $this->fixture->query("INSERT INTO historik (konto_id, ansat_id, notat, kontaktet, kontaktes, completed, type) VALUES (2, 11, 'Call back', '2026-11-01', '2026-12-20', NULL, 'note')");
        $id = (int) $this->fixture->rows('SELECT max(id) AS id FROM historik')[0]['id'];
        $deleted = $this->action('delete_entry', ['id' => $id]);
        // Meanwhile a newer dated entry, which would make a legacy row read as done.
        $this->action('add_entry', ['cid' => 2, 'type' => 'note', 'note' => 'Newer', 'due' => '2027-01-10']);

        $this->action('restore_entry', ['row' => $deleted['row']]);

        $open = $this->fixture->rows('SELECT 1 FROM historik h WHERE h.id = $1 AND ' . crm_open_sql('h'), [$id]);
        self::assertCount(1, $open, 'the restored follow-up is no longer open');
    }

    public function testARestoredEntryWhoseIdIsTakenGetsANewOne(): void
    {
        $id = $this->action('add_entry', ['cid' => 2, 'type' => 'note', 'note' => 'First'])['id'];
        $deleted = $this->action('delete_entry', ['id' => $id]);
        // Something else holds the id meanwhile.
        $this->fixture->query("INSERT INTO historik (id, konto_id, notat) VALUES ($1, 3, 'Other')", [$id]);

        $restored = $this->action('restore_entry', ['row' => $deleted['row']]);

        self::assertNotSame($id, $restored['id']);
        self::assertSame('Other', $this->fixture->rows('SELECT notat FROM historik WHERE id = $1', [$id])[0]['notat']);
        self::assertSame('First', $this->fixture->rows('SELECT notat FROM historik WHERE id = $1', [$restored['id']])[0]['notat']);
    }
}
