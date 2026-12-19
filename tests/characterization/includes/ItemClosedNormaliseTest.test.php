<?php
// tests/characterization/includes/ItemClosedNormaliseTest.test.php
//
// The MB-222 login step normaliseItemClosed() (includes/opdat_func/normaliseItemClosed.php), run from
// includes/betweenUpdates.php, on a real tenant: varer.lukket held NULL, '', '00' and the old checkbox value 'on'
// besides '0' and '1', and had no default. After the step the empty and zero-like values are '0' and '1' with spaces
// is '1'; 'on' and other values are left alone, and the column defaults to '0'. Run twice, as two logins, the second
// does nothing.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/SS MB-222 Created.
// 20261215 CL/SS MB-222 'on' stays 'on': readers that check only lukket != 'on' would show those items again.
//                A failed update leaves the step to the next login; an item inserted during the step gets '0'.
//                '0 ' and '1 ' (trailing space) are normalised too.
// 20261216 CL/SS MB-222 A failed update leaves no default behind, even when DROP DEFAULT would fail too.
//                That test skips without a superuser role, which an event trigger needs.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class ItemClosedNormaliseTest extends CharacterizationTestCase
{
    /** stored value => value after the step */
    private const CASES = [
        'NULL' => '0', '' => '0', ' ' => '0', '0' => '0', '00' => '0', ' 0' => '0', '0 ' => '0',
        '1' => '1', ' 1' => '1', '1 ' => '1', 'on' => 'on', 'ON' => 'ON',
        'ja' => 'ja', 'x' => 'x',
    ];

    /** @var array<int, string> varer.id => stored value of the items this test made */
    private array $items = [];

    protected function setUp(): void
    {
        // A tenant from before MB-222: no default.
        self::rows('ALTER TABLE varer ALTER COLUMN lukket DROP DEFAULT');
        foreach (array_keys(self::CASES) as $stored) {
            $stored = (string)$stored;
            $id = self::$fx->item()['id'];
            self::rows('UPDATE varer SET lukket = $1 WHERE id = $2', [$stored === 'NULL' ? null : $stored, $id]);
            $this->items[$id] = $stored;
        }
    }

    protected function tearDown(): void
    {
        self::rows('DROP EVENT TRIGGER IF EXISTS mb222_no_drop');
        self::rows('DROP FUNCTION IF EXISTS mb222_no_drop()');
        self::rows('DROP TRIGGER IF EXISTS mb222_fail ON varer');
        self::rows('DROP TRIGGER IF EXISTS mb222_insert ON varer');
        self::rows('DROP FUNCTION IF EXISTS mb222_fail()');
        self::rows('DROP FUNCTION IF EXISTS mb222_insert()');
        self::rows("DELETE FROM varer WHERE varenr LIKE 'mb222-during-%'");
        foreach (array_keys($this->items) as $id) {
            self::rows('DELETE FROM varer WHERE id = $1', [$id]);
        }
        $this->items = [];
    }

    private function login(): array
    {
        $res = $this->runChildJson('../includes/support/run_item_closed_normalise.php', [CharacterizationEnv::testDb()]);
        $this->assertArrayNotHasKey('error', $res, (string)($res['error'] ?? ''));
        return $res;
    }

    private static function lukket(int $id): ?string
    {
        return self::one('SELECT lukket FROM varer WHERE id = $1', [$id])['lukket'];
    }

    private static function columnDefault(): ?string
    {
        return self::one("SELECT column_default FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'varer' AND column_name = 'lukket'")['column_default'];
    }

    public function test_the_known_values_become_0_or_1_others_stay_and_the_default_is_0(): void
    {
        $this->assertNull(self::columnDefault(), 'the tenant starts without a default');

        $this->assertTrue($this->login()['ran'], 'the first login runs the step');

        foreach ($this->items as $id => $stored) {
            $this->assertSame(self::CASES[$stored], self::lukket($id), "lukket '$stored'");
        }
        $this->assertSame("'0'::character varying", self::columnDefault());
        $new = self::one("INSERT INTO varer (varenr, beskrivelse) VALUES ('mb222-new', 'new item') RETURNING id, lukket");
        $this->items[(int)$new['id']] = 'new';
        $this->assertSame('0', $new['lukket'], 'an item inserted without lukket is active, not NULL');
    }

    public function test_a_second_login_does_nothing(): void
    {
        $this->assertTrue($this->login()['ran']);
        self::rows("UPDATE varer SET lukket = 'on' WHERE id = $1", [array_key_first($this->items)]);

        $this->assertFalse($this->login()['ran'], 'the default marks the step done');
        $this->assertSame('on', self::lukket(array_key_first($this->items)), 'and the second login changes no item');
    }

    public function test_a_failed_update_leaves_the_step_to_the_next_login(): void
    {
        self::rows("CREATE FUNCTION mb222_fail() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'mb222 update refused'; END \$\$");
        self::rows('CREATE TRIGGER mb222_fail BEFORE UPDATE ON varer FOR EACH STATEMENT EXECUTE FUNCTION mb222_fail()');

        $this->assertFalse($this->login()['ran'], 'a login whose update fails does not report the step as run');
        $this->assertNull(self::columnDefault(), 'and does not mark it done');

        self::rows('DROP TRIGGER mb222_fail ON varer');
        $this->assertTrue($this->login()['ran'], 'the next login runs the step');
        foreach ($this->items as $id => $stored) {
            $this->assertSame(self::CASES[$stored], self::lukket($id), "lukket '$stored'");
        }
    }

    public function test_a_failed_update_never_leaves_the_default_behind(): void
    {
        // Whatever stopped the update (a dropped connection, a timeout) can stop a DROP DEFAULT after it too.
        if (self::one('SELECT rolsuper FROM pg_roles WHERE rolname = current_user')['rolsuper'] !== 't') {
            $this->markTestSkipped('needs a superuser role: an event trigger refuses the DROP DEFAULT');
        }
        self::rows("CREATE FUNCTION mb222_fail() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'mb222 update refused'; END \$\$");
        self::rows('CREATE TRIGGER mb222_fail BEFORE UPDATE ON varer FOR EACH STATEMENT EXECUTE FUNCTION mb222_fail()');
        self::rows("CREATE FUNCTION mb222_no_drop() RETURNS event_trigger LANGUAGE plpgsql AS \$\$ BEGIN IF current_query() ILIKE '%DROP DEFAULT%' THEN RAISE EXCEPTION 'mb222 drop refused'; END IF; END \$\$");
        self::rows("CREATE EVENT TRIGGER mb222_no_drop ON ddl_command_start WHEN TAG IN ('ALTER TABLE') EXECUTE FUNCTION mb222_no_drop()");

        $this->assertFalse($this->login()['ran']);
        $this->assertNull(self::columnDefault(), 'the step is not marked done while the rows are unchanged');

        self::rows('DROP EVENT TRIGGER mb222_no_drop');
        self::rows('DROP TRIGGER mb222_fail ON varer');
        $this->assertTrue($this->login()['ran'], 'the next login runs the step');
        foreach ($this->items as $id => $stored) {
            $this->assertSame(self::CASES[$stored], self::lukket($id), "lukket '$stored'");
        }
    }

    public function test_an_item_inserted_during_the_step_gets_0(): void
    {
        // Each update of the step lets another request insert an item without lukket, as the webshop and API paths do.
        self::rows("CREATE FUNCTION mb222_insert() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN INSERT INTO varer (varenr, beskrivelse) VALUES ('mb222-during-' || clock_timestamp(), 'inserted during the step'); RETURN NULL; END \$\$");
        self::rows('CREATE TRIGGER mb222_insert AFTER UPDATE ON varer FOR EACH STATEMENT EXECUTE FUNCTION mb222_insert()');

        $this->assertTrue($this->login()['ran']);

        $during = self::rows("SELECT lukket FROM varer WHERE varenr LIKE 'mb222-during-%'");
        $this->assertNotEmpty($during);
        foreach ($during as $row) {
            $this->assertSame('0', $row['lukket'], 'an item inserted while the step ran is active, not NULL');
        }
    }
}
