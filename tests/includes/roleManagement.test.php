<?php
// 20261110 CDX/ASR Database-backed role rollback, concurrent edits, transfer preflight and privilege regression tests.
// 20261114 CL/ASR The fixture's roles table names the built-in flag is_built_in, as roles.system is renamed (master d7cdeb81).
// 20261124 CL/ASR The tests get their database from TestDatabase (sqlFixture, private random schema), so CI runs them without SALDI_ROLE_TEST_DSN.
// 20261210 CL/MMR perm_ensure_an_administrator(): a company left without an active Administrator gives the role to the users managing users and roles.
// 20261215 CL/MMR SST-1141 / SST-1146: Administrators with a legacy text status count the same before, during a refused and after the conversion; user_status_closed().

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class roleManagement extends TestCase
{
	/** The statement includes/betweenUpdates.php converts brugere.status with (SST-1141). */
	private const STATUS_CONVERSION = "ALTER TABLE brugere ALTER COLUMN status DROP DEFAULT, ALTER COLUMN status TYPE boolean USING CASE WHEN status IS NULL THEN NULL WHEN lower(trim(status::text)) IN ('f', '0', 'false') THEN false WHEN lower(trim(status::text)) IN ('t', 'true', '1', 'on') THEN true ELSE NULL END";

	private ?PDO $db = null;
	/** Owned SQL fixture database; the lock test opens a second connection to it. */
	private ?TestDatabase $database = null;
	private string $schema = '';

	protected function setUp(): void
	{
		if (!extension_loaded('pdo_pgsql')) {
			self::markTestSkipped('Requires pdo_pgsql for the role database tests');
		}
		require_once __DIR__ . '/../characterization/support/database/TestDatabase.php';
		$reason = TestDatabase::unavailableReason();
		if ($reason !== null) {
			self::markTestSkipped($reason);
		}
		// TestDatabase generates and owns this empty database, so it is disposable by construction.
		// Every table lives in this test's private random schema, which tearDown drops.
		$this->database = TestDatabase::sqlFixture(static::class);
		$this->db = $this->database->pdo();
		$this->schema = 'roles_case_' . bin2hex(random_bytes(8));
		$this->db->exec('create schema ' . $this->schema);
		$this->db->exec('set search_path to ' . $this->schema);
		$this->db->exec("create table roles (id serial primary key, role_key text, navn text, beskrivelse text, is_built_in boolean);
			create table role_permissions (role_id int, permission_key text, level text, primary key (role_id, permission_key));
			create table brugere (id serial primary key, brugernavn text, role_id int, rettigheder text, status boolean, ansat_id int default 0, kode text, regnskabsaar int, ip_address text, tlf text, twofactor boolean, email text);
			create table settings (id serial primary key, user_id int, var_grp text, var_name text, var_value text, var_description text);
			create table audit_log (id serial primary key, bruger_id int, brugernavn text, handling text, detaljer text, ip text, objekt_type text, objekt_id text, kilde text);");
		$GLOBALS['role_test_db'] = $this->db;
		$GLOBALS['bruger_id'] = 1;
		$GLOBALS['brugernavn'] = 'actor';
		$GLOBALS['rettigheder'] = str_repeat('1', 16);
		$GLOBALS['revisor'] = false;
		$GLOBALS['role_test_fail'] = '';
		$GLOBALS['db_modify_fejl'] = false;
		require_once __DIR__ . '/support/RoleDatabase.php';
		require_once __DIR__ . '/../../includes/roleManagement.php';
		$this->db->exec("insert into roles (id, role_key, navn, beskrivelse, is_built_in) values (1,'administrator','Administrator','All',true),(2,null,'Team','Original',false),(3,null,'Destination','Target',false);
			insert into brugere (id,brugernavn,role_id,rettigheder,status) values (1,'actor',1,'1111111111111111',true),(2,'member',2,'0000000000000000',true),(3,'other-admin',1,'1111111111111111',true)");
		$this->db->exec("select setval(pg_get_serial_sequence('roles','id'), 3)");
		$this->db->exec("select setval(pg_get_serial_sequence('brugere','id'), 3)");
		$this->seedLevels(1, permission_default_roles()['administrator']['levels']);
		$this->seedLevels(2, array('finans.kassekladde' => 'write', 'debitor.ordre' => 'read'));
		$this->seedLevels(3, array('finans.kassekladde' => 'read', 'lager.varer' => 'write'));
		perm_sync_role(2);
		perm_current_levels(true);
	}

	protected function tearDown(): void
	{
		if ($this->db && $this->schema !== '') {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			$this->db->exec('drop schema ' . $this->schema . ' cascade');
		}
	}

	private function seedLevels(int $id, array $levels): void
	{
		$stmt = $this->db->prepare('insert into role_permissions values (?, ?, ?)');
		foreach ($levels as $key => $level) {
			$stmt->execute(array($id, $key, $level));
		}
	}

	private function post(int $id): array
	{
		$role = $this->db->query('select * from roles where id = ' . $id)->fetch(PDO::FETCH_ASSOC);
		$levels = perm_levels_from_role($id);
		return array('id' => $id, 'navn' => $role['navn'], 'beskrivelse' => $role['beskrivelse'], 'level' => $levels, 'role_revision' => perm_role_revision($role, $levels));
	}

	public function testNewCrmPermissionInheritsActualSourceOnceIncludingCustomizedStandardRoles(): void
	{
		$known = array_diff(array_keys(permission_registry()), array('crm.access'));
		$stmt = $this->db->prepare("insert into settings(var_grp,var_name,var_value) values ('permissions','known_keys',?)");
		$stmt->execute(array(implode(',', $known)));
		$this->db->exec("delete from role_permissions where permission_key='crm.access';
			delete from role_permissions where role_id=1 and permission_key='debitor.konti';
			insert into role_permissions values (2,'debitor.konti','read'),(3,'debitor.konti','write'),(3,'crm.access','none')");
		perm_seed_new_keys(array('administrator' => 1));
		self::assertSame('none', perm_levels_from_role(1)['crm.access'], 'Customized Administrator does not gain CRM');
		self::assertSame('read', perm_levels_from_role(2)['crm.access']);
		self::assertSame('none', perm_levels_from_role(3)['crm.access'], 'Explicit none survives upgrade');
		$this->db->exec("update role_permissions set level='write' where role_id=2 and permission_key='debitor.konti'");
		perm_seed_new_keys(array('administrator' => 1));
		self::assertSame('read', perm_levels_from_role(2)['crm.access'], 'Later debtor edits do not recouple CRM');
		self::assertSame('0', perm_legacy_string(array('crm.access' => 'write'))[6]);
		foreach (permission_default_roles() as $role) {
			self::assertSame($role['levels']['debitor.konti'] ?? 'none', $role['levels']['crm.access']);
		}
	}

	public function testOwnAdministratorCannotRemoveBackupAndRetainsExistingCustomizations(): void
	{
		$this->db->exec("delete from role_permissions where role_id=1 and permission_key='settings.email'");
		$post = $this->post(1);
		$post['level']['settings.backup'] = 'none';
		self::assertSame('ownrolereduction', perm_edit_role($post, 1)['error']);
		self::assertSame('write', perm_levels_from_role(1)['settings.backup']);
		self::assertSame('none', perm_levels_from_role(1)['settings.email']);
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
	}

	public function testStaleSaveCannotOverwriteAnotherAdministratorsCommittedChange(): void
	{
		$old = $this->post(2);
		$new = $old;
		$new['level']['finans.kassekladde'] = 'read';
		self::assertSame('', perm_edit_role($new, 1)['error']);
		$old['navn'] = 'Stale name';
		self::assertSame('rolestale', perm_edit_role($old, 1)['error']);
		self::assertSame('read', perm_levels_from_role(2)['finans.kassekladde']);
		self::assertSame('Team', $this->db->query('select navn from roles where id=2')->fetchColumn());
		self::assertStringContainsString('finans.kassekladde: write -> read', $this->db->query('select detaljer from audit_log')->fetchColumn());
		self::assertSame(perm_legacy_string(perm_levels_from_role(2)), $this->db->query('select rettigheder from brugere where id=2')->fetchColumn());
	}

	public function testFailedAuditRollsBackMetadataPermissionsAndLegacyRights(): void
	{
		$post = $this->post(2);
		$before = $post['level'];
		$legacy = $this->db->query('select rettigheder from brugere where id=2')->fetchColumn();
		$post['navn'] = 'Changed';
		$post['level']['finans.kassekladde'] = 'none';
		$GLOBALS['role_test_fail'] = 'insert into audit_log';
		try {
			perm_edit_role($post, 1);
			self::fail('The injected failure must abort saving');
		} catch (RuntimeException $error) {
			self::assertSame('Injected write failure', $error->getMessage());
		}
		self::assertSame($before, perm_levels_from_role(2));
		self::assertSame('Team', $this->db->query('select navn from roles where id=2')->fetchColumn());
		self::assertSame($legacy, $this->db->query('select rettigheder from brugere where id=2')->fetchColumn());
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
	}

	public function testDeletePreflightsOwnUserBeforeMovingAnyOtherHolder(): void
	{
		$this->db->exec('update brugere set role_id=2 where id=1');
		$this->seedLevels(2, array('settings.roles.manage' => 'write', 'settings.users.manage' => 'write', 'lager.varer' => 'write'));
		$post = $this->post(2);
		self::assertSame('ownrole', perm_delete_role(2, 3, 1, $post['role_revision']));
		self::assertSame(2, (int) $this->db->query('select role_id from brugere where id=2')->fetchColumn());
		self::assertSame(1, (int) $this->db->query('select count(*) from roles where id=2')->fetchColumn());
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
	}

	public function testDeleteMovesEveryHolderAndAuditsBothAddedAndRemovedCapabilities(): void
	{
		$post = $this->post(2);
		self::assertSame('', perm_delete_role(2, 3, 1, $post['role_revision']));
		self::assertSame(3, (int) $this->db->query('select role_id from brugere where id=2')->fetchColumn());
		self::assertSame(0, (int) $this->db->query('select count(*) from roles where id=2')->fetchColumn());
		$audit = $this->db->query("select detaljer from audit_log where handling='user.role_changed'")->fetchColumn();
		self::assertStringContainsString('finans.kassekladde: write -> read', $audit);
		self::assertStringContainsString('lager.varer: none -> write', $audit);
		self::assertStringContainsString('debitor.ordre: read -> none', $audit);
	}

	public function testDuplicateNamesIgnoreCaseAndSurroundingSpaces(): void
	{
		$post = $this->post(2);
		$post['navn'] = '  DESTINATION ';
		self::assertSame('rolenameexists', perm_edit_role($post, 1)['error']);
		self::assertSame('Team', $this->db->query('select navn from roles where id=2')->fetchColumn());
	}

	public function testResetUsesRevisionCheckAndPreservesMetadata(): void
	{
		$this->db->exec("update roles set role_key='bogholder', is_built_in=true where id=2");
		$post = $this->post(2);
		self::assertSame('', perm_edit_role($post, 1, true)['error']);
		self::assertSame(perm_normalize_levels(permission_default_roles()['bogholder']['levels']), perm_levels_from_role(2));
		self::assertSame('Team', $this->db->query('select navn from roles where id=2')->fetchColumn());
		self::assertSame('rolestale', perm_edit_role($post, 1, true)['error']);
	}

	public function testFailureAfterTransferRollsBackUsersRoleAndAuditTogether(): void
	{
		$post = $this->post(2);
		$legacy = $this->db->query('select rettigheder from brugere where id=2')->fetchColumn();
		$GLOBALS['role_test_fail'] = 'delete from roles';
		try {
			perm_delete_role(2, 3, 1, $post['role_revision']);
			self::fail('The injected failure must abort deletion');
		} catch (RuntimeException $error) {
			self::assertSame('Injected write failure', $error->getMessage());
		}
		self::assertSame(2, (int) $this->db->query('select role_id from brugere where id=2')->fetchColumn());
		self::assertSame($legacy, $this->db->query('select rettigheder from brugere where id=2')->fetchColumn());
		self::assertSame(1, (int) $this->db->query('select count(*) from roles where id=2')->fetchColumn());
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
	}

	public function testLegacyTextStatusCountsTheSameAdministratorsBeforeDuringAndAfterTheConversion(): void
	{
		// An older ledger keeps brugere.status as varchar (SST-1141). Closed values with other case or spaces count as closed in
		// PHP as in the conversion (user_status_closed(), SST-1146): before it, while a view makes PostgreSQL refuse it, and after.
		$this->db->exec("alter table brugere alter column status type varchar using case when status then 't' when not status then 'f' end");
		$this->db->exec("update brugere set status = 't' where id = 1");
		$this->db->exec("update brugere set status = 'False' where id = 3");
		$this->db->exec("insert into brugere (id, brugernavn, role_id, rettigheder, status) values
			(4, 'closed-upper', 1, '1111111111111111', 'FALSE'), (5, 'closed-space', 1, '1111111111111111', ' f'), (6, 'closed-lower', 1, '1111111111111111', 'false')");
		$check = function (string $phase): void {
			self::assertSame(1, user_active_admins(), "$phase: only the 't' Administrator is active");
			self::assertTrue(user_is_last_admin(1), "$phase: the 't' Administrator is the last one");
			self::assertFalse(user_is_last_admin(3), "$phase: a closed Administrator is not");
		};
		$check('before the conversion');

		$this->db->exec('create view brugere_status_view as select id, status from brugere');
		$refused = false;
		try {
			$this->db->exec(self::STATUS_CONVERSION);
		} catch (PDOException $e) {
			$refused = str_contains($e->getMessage(), 'cannot alter type');
		}
		self::assertTrue($refused, 'the view makes PostgreSQL refuse the conversion');
		$check('while the conversion is refused');

		$this->db->exec('drop view brugere_status_view');
		$this->db->exec(self::STATUS_CONVERSION);
		self::assertSame(array('t', 'f', 'f', 'f', 'f'), array_map('strval', $this->db->query('select case when status then \'t\' else \'f\' end from brugere where role_id = 1 order by id')->fetchAll(PDO::FETCH_COLUMN)));
		$check('after the conversion');
	}

	public function testTheConversionAndUserStatusClosedAgreeOnEveryLegacyValue(): void
	{
		// Same values through the real conversion statement and through user_status_closed(): closed after one ⇔ closed after the other.
		$values = array('f', 'F', ' f ', 'false', 'False', 'FALSE', ' false', '0', ' 0', 't', 'T', 'true', '1', 'on', '', 'aktiv', '2', "false\n", "\tF", "f\r", null);
		$this->db->exec('delete from brugere');
		$this->db->exec('alter table brugere alter column status type varchar using null');
		$insert = $this->db->prepare('insert into brugere (id, brugernavn, status) values (?, ?, ?)');
		foreach ($values as $i => $value) {
			$insert->execute(array($i + 1, 'u' . $i, $value));
		}
		$this->db->exec(self::STATUS_CONVERSION);
		$converted = $this->db->query('select id, status is false as closed from brugere order by id')->fetchAll(PDO::FETCH_KEY_PAIR);
		foreach ($values as $i => $value) {
			self::assertSame(user_status_closed($value), (bool) $converted[$i + 1], var_export($value, true) . ': the conversion and user_status_closed() disagree');
		}
	}

	public function testUserStatusClosedReadsTextWithoutCaseAndSpaces(): void
	{
		foreach (array(false, 0, '0', 'f', 'false', 'F', 'False', 'FALSE', ' f', ' 0 ') as $closed) {
			self::assertTrue(user_status_closed($closed), var_export($closed, true) . ' is closed');
		}
		// Only spaces are removed, as PostgreSQL's trim() in the conversion does: a tab or line break makes the text unknown (active) in both.
		foreach (array(null, true, 1, 2, '1', 't', 'true', 'TRUE', 'on', '', 'aktiv', "false\n", "\tF") as $active) {
			self::assertFalse(user_status_closed($active), var_export($active, true) . ' is active');
		}
	}

	public function testAssignmentRejectsMissingTargetAndLastAdministrator(): void
	{
		self::assertSame('norole', user_set_role(2, 99999, 1));
		$this->db->exec('update brugere set role_id=3 where id=3');
		$this->db->exec('delete from role_permissions where role_id=3');
		$this->seedLevels(3, permission_default_roles()['administrator']['levels']);
		$GLOBALS['bruger_id'] = 3;
		self::assertSame('lastadmin', user_set_role(1, 3, 3));
		self::assertSame(1, (int) $this->db->query('select role_id from brugere where id=1')->fetchColumn());
	}

	public function testDraftCopyIsCreatedOnlyBySaveAndClampsReadOnlyCapabilities(): void
	{
		$levels = perm_levels_from_role(2);
		$levels['dashboard.view'] = 'write';
		$post = array('id' => 0, 'role_source' => 2, 'navn' => 'Copy', 'beskrivelse' => 'Draft', 'level' => $levels);
		$result = perm_edit_role($post, 1);
		self::assertSame('', $result['error']);
		self::assertGreaterThan(3, $result['id']);
		self::assertSame('read', perm_levels_from_role($result['id'])['dashboard.view']);
		self::assertSame('write', perm_levels_from_role($result['id'])['finans.kassekladde']);
		self::assertStringContainsString('source role 2', $this->db->query('select detaljer from audit_log')->fetchColumn());
	}

	public function testCreatingUserSynchronizesAssignedRoleAndRecordsCapabilities(): void
	{
		$id = user_create(array('brugernavn' => 'new-member', 'role_id' => 2, 'kode' => ''));
		self::assertGreaterThan(3, $id);
		self::assertSame(perm_legacy_string(perm_levels_from_role(2)), $this->db->query('select rettigheder from brugere where id=' . $id)->fetchColumn());
		self::assertStringContainsString('finans.kassekladde: none -> write', $this->db->query("select detaljer from audit_log where handling='user.created'")->fetchColumn());
	}

	public function testLaterAccountSaveFailureAlsoRollsBackNestedRoleAssignment(): void
	{
		$legacy = $this->db->query('select rettigheder from brugere where id=2')->fetchColumn();
		try {
			perm_atomic(function () {
				self::assertSame('', user_set_role(2, 3, 1));
				perm_write("update brugere set email='changed@example.invalid' where id=2");
				throw new RuntimeException('Later profile/settings save failed');
			});
			self::fail('Account operation must roll back');
		} catch (RuntimeException $error) {
			self::assertSame('Later profile/settings save failed', $error->getMessage());
		}
		self::assertSame(2, (int) $this->db->query('select role_id from brugere where id=2')->fetchColumn());
		self::assertSame($legacy, $this->db->query('select rettigheder from brugere where id=2')->fetchColumn());
		self::assertNull($this->db->query('select email from brugere where id=2')->fetchColumn());
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
	}

	public function testLockSerializesConcurrentRoleWriters(): void
	{
		// pdo() opens a new, separate exception-reporting connection to the same database.
		$other = $this->database->pdo();
		$other->exec('set search_path to ' . $this->schema);
		$other->exec("set lock_timeout = '100ms'");
		perm_atomic(function () use ($other) {
			perm_lock_roles();
			try {
				$other->exec("update roles set navn='Concurrent' where id=2");
				self::fail('Concurrent writer must wait for the role transaction');
			} catch (PDOException $error) {
				self::assertSame('55P03', $error->getCode());
			}
		});
		$other->exec("update roles set navn='Concurrent' where id=2");
		self::assertSame('Concurrent', $this->db->query('select navn from roles where id=2')->fetchColumn());
	}

	/** A custom role like the migration makes from 1111100000010000: Indstillinger (users and roles) but no debitor, kreditor or lager. */
	private function seedUserManagerRole(): void
	{
		$this->db->exec("insert into roles (id, role_key, navn, beskrivelse, is_built_in) values (4,'migrated_1111100000010000','Tilpasset rolle 1','Migrated',false)");
		$this->seedLevels(4, array('finans.kassekladde' => 'write', 'system.indstillinger' => 'write', 'settings.users.manage' => 'write', 'settings.roles.manage' => 'write'));
	}

	public function testEnsureAnAdministratorPromotesUserManagersWhenNoActiveAdministratorIsLeft(): void
	{
		$this->seedUserManagerRole();
		$this->db->exec("update brugere set role_id = 4, rettigheder = '1111100000010000' where id = 1;
			update brugere set status = false where id = 3;
			insert into brugere (id, brugernavn, role_id, rettigheder, status) values (4, 'second-manager', 4, '1111100000010000', null), (5, 'closed-manager', 4, '1111100000010000', false);
			insert into settings (user_id, var_grp, var_name, var_value) values (1, 'permissions', 'review', '1111100000010000'), (2, 'permissions', 'review', '0000000000000000')");
		$GLOBALS['rettigheder'] = '1111100000010000';
		perm_current_levels(true);
		self::assertFalse(perm_within_own(perm_levels_from_role(1)), 'Precondition: the user manager cannot hand out Administrator');

		self::assertSame(2, perm_ensure_an_administrator());

		$rows = $this->db->query('select id, role_id, rettigheder from brugere order by id')->fetchAll(PDO::FETCH_ASSOC);
		$byId = array_column($rows, null, 'id');
		self::assertSame(1, (int) $byId[1]['role_id']);
		self::assertSame(perm_legacy_string(perm_levels_from_role(1)), $byId[1]['rettigheder'], 'The rights string follows the Administrator role');
		self::assertSame(1, (int) $byId[4]['role_id'], 'A user with a null status is active');
		self::assertSame(2, (int) $byId[2]['role_id'], 'A user without users and roles is left alone');
		self::assertSame(4, (int) $byId[5]['role_id'], 'A closed user is left alone');
		self::assertSame(1, (int) $byId[3]['role_id'], 'The closed Administrator keeps the role');
		self::assertSame('2', (string) $this->db->query("select string_agg(user_id::text, ',') from settings where var_name = 'review'")->fetchColumn(), 'Only the promoted users leave the review');
		self::assertSame(2, (int) $this->db->query("select count(*) from audit_log where handling = 'user.role_changed' and kilde = 'migrering' and detaljer like '%Tilpasset rolle 1 -> Administrator'")->fetchColumn());
		self::assertStringEndsWith(';2', (string) $this->db->query("select var_value from settings where var_grp = 'permissions' and var_name = 'admin_fallback'")->fetchColumn());

		$this->db->exec("update brugere set role_id = 4 where id in (1, 4)");
		self::assertSame(0, perm_ensure_an_administrator(), 'The check runs once per company');
		self::assertSame(0, (int) $this->db->query('select count(*) from brugere where role_id = 1 and status is distinct from false')->fetchColumn());
	}

	public function testEnsureAnAdministratorChangesNothingWithAnActiveAdministratorOrWithoutACandidate(): void
	{
		$this->seedUserManagerRole();
		$this->db->exec("insert into brugere (id, brugernavn, role_id, rettigheder, status) values (4, 'manager', 4, '1111100000010000', true)");
		self::assertSame(0, perm_ensure_an_administrator());
		self::assertSame(4, (int) $this->db->query('select role_id from brugere where id = 4')->fetchColumn());
		self::assertStringEndsWith(';0', (string) $this->db->query("select var_value from settings where var_name = 'admin_fallback'")->fetchColumn());

		$this->db->exec("delete from settings where var_name = 'admin_fallback'; update brugere set role_id = 2 where id in (1, 3, 4)");
		self::assertSame(0, perm_ensure_an_administrator());
		self::assertSame(0, (int) $this->db->query('select count(*) from brugere where role_id = 1')->fetchColumn());
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
	}

	public function testEnsureAnAdministratorRollsBackEverythingWhenAWriteFails(): void
	{
		$this->seedUserManagerRole();
		$this->db->exec("update brugere set role_id = 4, rettigheder = '1111100000010000' where id in (1, 3)");
		$GLOBALS['role_test_fail'] = "set rettigheder";
		try {
			perm_ensure_an_administrator();
			self::fail('The injected write failure must surface');
		} catch (RuntimeException $error) {
			self::assertSame('Injected write failure', $error->getMessage());
		}
		$GLOBALS['role_test_fail'] = '';
		self::assertSame(0, (int) $this->db->query('select count(*) from brugere where role_id = 1')->fetchColumn());
		self::assertSame(0, (int) $this->db->query("select count(*) from settings where var_name = 'admin_fallback'")->fetchColumn(), 'No marker: the next login tries again');
		self::assertSame(0, (int) $this->db->query('select count(*) from audit_log')->fetchColumn());
		self::assertSame(2, perm_ensure_an_administrator());
	}
}
