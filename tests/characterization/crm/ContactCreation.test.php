<?php
// 20261218 CDX/ASR Cover direct CRM contact creation, permissions, retry safety and lead preservation using isolated PostgreSQL fixtures.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContactCreation extends TestCase
{
    private ?CrmLeadFixture $fixture = null;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) self::markTestSkipped($reason);
        require_once __DIR__ . '/../support/CrmLeadFixture.php';
        $this->fixture = new CrmLeadFixture(TestDatabase::sqlFixture(static::class)->name());
        $this->fixture->query("SELECT setval(pg_get_serial_sequence('ansatte', 'id'), (SELECT max(id) FROM ansatte))");
        $this->fixture->query('CREATE TEMPORARY TABLE roles (id integer PRIMARY KEY)');
        $this->fixture->query('CREATE TEMPORARY TABLE role_permissions (role_id integer, permission_key text, level text)');
        $this->fixture->query('ALTER TABLE brugere ADD COLUMN role_id integer, ADD COLUMN rettigheder text, ADD COLUMN status boolean');
        $this->fixture->query('INSERT INTO roles VALUES (1)');
        $this->fixture->query("INSERT INTO brugere (id, ansat_id, role_id, rettigheder, status) VALUES (1,11,1,'1111111111111111',TRUE)");
        $GLOBALS['bruger_id'] = 1;
        $GLOBALS['revisor'] = false;
        $this->levels(['crm.access' => 'write']);
    }

    protected function tearDown(): void
    {
        $this->fixture?->close();
    }

    /** @param array<string, string> $levels */
    private function levels(array $levels): void
    {
        $this->fixture->query('DELETE FROM role_permissions');
        foreach ($levels as $key => $level) {
            $this->fixture->query('INSERT INTO role_permissions VALUES (1,$1,$2)', [$key, $level]);
        }
        perm_current_levels(true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function action(string $action, array $input): array
    {
        return $this->fixture->action(static fn(): array => crm_action($action, $input));
    }

    /** @return array<string, array{string}> */
    public static function customerTypes(): array
    {
        return ['debtor' => ['D'], 'lead' => ['L']];
    }

    #[DataProvider('customerTypes')]
    public function testCrmOnlyWriterCanCreateAContactWithoutChangingCustomerOrFinancialData(string $art): void
    {
        $cid = $art === 'L' ? $this->action('save_lead', ['n' => 'New prospect'])['id'] : 2;
        $before = $this->fixture->rows('SELECT * FROM adresser WHERE id = $1', [$cid])[0];
        $history = $this->fixture->rows('SELECT * FROM historik ORDER BY id');
        $input = ['cid' => $cid, 'n' => "  Anne O'Neil & Øster  ", 'tlf' => '+45 12345678', 'mail' => 'anne@example.invalid'];

        $result = $this->action('add_contact', $input);

        self::assertArrayNotHasKey('error', $result);
        self::assertGreaterThan(0, $result['id']);
        self::assertSame($cid, $result['customer']['id']);
        self::assertSame($art === 'L', $result['customer']['lead']);
        self::assertSame([['id' => $result['id'], 'n' => "Anne O'Neil & Øster", 'tlf' => '+45 12345678', 'mail' => 'anne@example.invalid']], $result['customer']['ppl']);
        $before['kontakt'] = "Anne O'Neil & Øster";
        self::assertSame($before, $this->fixture->rows('SELECT * FROM adresser WHERE id = $1', [$cid])[0]);
        self::assertSame($history, $this->fixture->rows('SELECT * FROM historik ORDER BY id'));
        self::assertSame([], $this->fixture->rows('SELECT * FROM ordrer'));
        self::assertFalse(perm_can('debitor.konti', 'write'));

        $again = $this->action('add_contact', $input);
        self::assertSame($result['id'], $again['id']);
        self::assertTrue($again['unchanged']);
        self::assertSame($result['customer'], $again['customer']);
        self::assertCount(1, $this->fixture->rows('SELECT * FROM ansatte WHERE konto_id = $1', [$cid]));
    }

    public function testAppendingKeepsExistingPrimaryPositionsAndInactiveContactsUntouched(): void
    {
        $this->fixture->query("UPDATE adresser SET kontakt = 'Primary' WHERE id = 2");
        $this->fixture->query("INSERT INTO ansatte (konto_id, navn, tlf, email, posnr, lukket) VALUES
            (2,'Primary','','',1,''), (2,'Imported','','',NULL,''), (2,'Old contact','','',7,'on')");
        $before = $this->fixture->rows('SELECT * FROM ansatte ORDER BY id');

        $result = $this->action('add_contact', ['cid' => 2, 'n' => 'Old contact']);

        self::assertArrayNotHasKey('error', $result);
        self::assertSame($before, $this->fixture->rows('SELECT * FROM ansatte WHERE id <> $1 ORDER BY id', [$result['id']]));
        self::assertSame('Primary', $this->fixture->rows('SELECT kontakt FROM adresser WHERE id = 2')[0]['kontakt']);
        self::assertSame('8', $this->fixture->rows('SELECT posnr FROM ansatte WHERE id = $1', [$result['id']])[0]['posnr']);
        self::assertCount(3, $result['customer']['ppl']);
    }

    public function testAnExistingLegacyPrimaryNameIsKeptEvenWithoutContactRows(): void
    {
        $this->fixture->query("UPDATE adresser SET kontakt = 'Legacy primary' WHERE id = 2");
        $result = $this->action('add_contact', ['cid' => 2, 'n' => 'Additional person']);
        self::assertSame('Legacy primary', $this->fixture->rows('SELECT kontakt FROM adresser WHERE id = 2')[0]['kontakt']);
        self::assertSame('2', $this->fixture->rows('SELECT posnr FROM ansatte WHERE id = $1', [$result['id']])[0]['posnr']);
    }

    public function testTheFirstActiveContactCanBecomePrimaryWithoutReopeningInactiveContacts(): void
    {
        $this->fixture->query("INSERT INTO ansatte (konto_id, navn, posnr, lukket) VALUES (2,'Inactive',1,'on')");
        $before = $this->fixture->rows('SELECT * FROM ansatte WHERE konto_id = 2');
        $result = $this->action('add_contact', ['cid' => 2, 'n' => 'New primary']);
        self::assertSame('New primary', $this->fixture->rows('SELECT kontakt FROM adresser WHERE id = 2')[0]['kontakt']);
        self::assertSame($before, $this->fixture->rows('SELECT * FROM ansatte WHERE konto_id = 2 AND id <> $1', [$result['id']]));
        self::assertCount(1, $result['customer']['ppl']);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidContacts(): array
    {
        return [
            'empty name' => [['n' => '  '], 'contact_name'],
            'long name' => [['n' => str_repeat('Ø', 61)], 'contact_length'],
            'long phone' => [['tlf' => str_repeat('1', 61)], 'contact_length'],
            'long email' => [['mail' => str_repeat('a', 255)], 'contact_length'],
            'NUL' => [['n' => "An\0ne"], 'contact_length'],
            'leading NUL' => [['n' => "\0Anne"], 'contact_length'],
            'trailing NUL' => [['tlf' => "123\0"], 'contact_length'],
            'invalid UTF8' => [['n' => "An\xffne"], 'contact_length'],
            'email' => [['mail' => 'not-an-email'], 'contact_email'],
            'array name' => [['n' => ['Anne']], 'fields'],
            'supplier' => [['cid' => 4], 'customer'],
            'own employee' => [['cid' => 1], 'customer'],
            'unknown customer' => [['cid' => 999], 'customer'],
            'fractional id' => [['cid' => '2.1'], 'customer'],
            'array id' => [['cid' => [2]], 'customer'],
        ];
    }

    #[DataProvider('invalidContacts')]
    public function testInvalidContactOrCustomerCannotWriteAnything(array $change, string $error): void
    {
        $contacts = $this->fixture->rows('SELECT * FROM ansatte ORDER BY id');
        $customers = $this->fixture->rows('SELECT * FROM adresser ORDER BY id');
        $result = $this->action('add_contact', array_replace(['cid' => 2, 'n' => 'Contact'], $change));
        self::assertSame(['error' => $error], $result);
        self::assertSame($contacts, $this->fixture->rows('SELECT * FROM ansatte ORDER BY id'));
        self::assertSame($customers, $this->fixture->rows('SELECT * FROM adresser ORDER BY id'));
    }

    public function testClosedCustomersAndReadOnlyCrmUsersCannotAddContacts(): void
    {
        $this->fixture->query("UPDATE adresser SET lukket = 'on' WHERE id = 2");
        self::assertSame(['error' => 'customer'], $this->action('add_contact', ['cid' => 2, 'n' => 'Blocked']));
        $this->levels(['crm.access' => 'read', 'debitor.konti' => 'write']);
        self::assertSame(['error' => 'noaccess'], $this->action('add_contact', ['cid' => 3, 'n' => 'Blocked']));
        self::assertSame([], $this->fixture->rows('SELECT * FROM ansatte WHERE konto_id IN (2,3)'));
    }

    public function testFieldLimitsAndReturnedCustomerWorkOutsideTheLoadedCrmScope(): void
    {
        self::assertArrayNotHasKey(2, array_column(crm_dataset()['customers'], null, 'id'));
        $name = str_repeat('Ø', 60);
        $mail = str_repeat('a', 64) . '@' . str_repeat('b', 60) . '.example.invalid';
        $result = $this->action('add_contact', ['cid' => 2, 'n' => $name, 'tlf' => str_repeat('1', 60), 'mail' => $mail]);
        self::assertArrayNotHasKey('error', $result);
        self::assertSame($name, $result['customer']['ppl'][0]['n']);
        self::assertSame($mail, $result['customer']['ppl'][0]['mail']);
        self::assertSame($name, $this->fixture->rows('SELECT kontakt FROM adresser WHERE id = 2')[0]['kontakt']);
    }

    public function testTheCreatedLeadContactSurvivesFirstDocumentPromotion(): void
    {
        $cid = $this->action('save_lead', ['n' => 'Lead with contact'])['id'];
        $result = $this->action('add_contact', ['cid' => $cid, 'n' => 'Responsible person']);
        $contacts = $this->fixture->rows('SELECT * FROM ansatte ORDER BY id');
        $this->levels(['crm.access' => 'write', 'debitor.konti' => 'write', 'debitor.ordre' => 'write']);
        $converted = $this->action('prepare_document', ['cid' => $cid, 'group' => 21, 'kind' => 'quote']);
        self::assertArrayNotHasKey('error', $converted);
        self::assertSame($contacts, $this->fixture->rows('SELECT * FROM ansatte ORDER BY id'));
        self::assertSame($result['id'], crm_customers('a.id = ' . $cid)[$cid]['ppl'][0]['id']);
    }

    public function testContactAndPrimaryMirrorRollBackTogether(): void
    {
        $customers = $this->fixture->rows('SELECT * FROM adresser ORDER BY id');
        $contacts = $this->fixture->rows('SELECT * FROM ansatte ORDER BY id');
        $this->fixture->query('BEGIN');
        self::assertArrayNotHasKey('error', crm_action('add_contact', ['cid' => 2, 'n' => 'Rolled back']));
        $this->fixture->query('ROLLBACK');
        self::assertSame($customers, $this->fixture->rows('SELECT * FROM adresser ORDER BY id'));
        self::assertSame($contacts, $this->fixture->rows('SELECT * FROM ansatte ORDER BY id'));
    }
}
