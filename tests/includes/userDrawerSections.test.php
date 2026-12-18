<?php
// 20261217 CL/MMR SD-914 The user card's Login og rolle: the sections Tofaktor, Sæt ny adgangskode (its own, existing user with write only) and Avanceret.
//                 The password fields stay inside the user form.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class userDrawerSections extends TestCase
{
	protected function setUp(): void
	{
		require_once __DIR__ . '/support/RoleEditorView.php';
		require_once __DIR__ . '/../../includes/permissions.php';
		require_once __DIR__ . '/../../includes/settings/people.php';
		require_once __DIR__ . '/../../systemdata/usersRolesIncludes/view.php';
	}

	/** @return DOMXPath The production user card for a user (id 0 = a new login), without a database. */
	private function render(int $id = 5, bool $canWrite = true, bool $twofactor = false): DOMXPath
	{
		$user = array('id' => $id, 'navn' => 'Test Bruger', 'brugernavn' => 'test', 'email' => 'test@example.invalid', 'tlf' => '12345678',
			'role_id' => 0, 'role' => null, 'rettigheder' => '', 'isRevisor' => false, 'twofactor' => $twofactor, 'tfaMethod' => $twofactor ? 'sms' : '',
			'closed' => false, 'invited' => false, 'review' => false, 'suggestion' => null, 'ansat_id' => 0, 'ip' => '', 'hasLoggedIn' => true);
		$vm = array('editUser' => $user, 'newMode' => 'classic', 'canWrite' => $canWrite, 'selfId' => 1, 'userFormUrl' => 'usersRoles.php',
			'selfUrl' => 'usersRoles.php', 'inviteLink' => '', 'sprogId' => 1, 'roles' => array(), 'roleLevels' => array(), 'enforceMode' => 'log',
			'fane' => 'login', 'cardTabs' => false, 'person' => null, 'canAudit' => false, 'otherLogins' => array(), 'canOrg' => false,
			'employees' => array(), 'revisorSet' => false);
		$h = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
		$t = static fn($value): string => $h(findtekst($value));
		ob_start();
		ur_view_user_drawer($vm, $h, $t, static fn($value): string => '?' . $h($value), static fn($value): string => $h($value['navn']));
		$html = ob_get_clean();
		$doc = new DOMDocument();
		// HTML5 elements are valid in the application but unknown to libxml's HTML4 parser.
		libxml_use_internal_errors(true);
		$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
		libxml_clear_errors();
		libxml_use_internal_errors(false);
		return new DOMXPath($doc);
	}

	/** @return list<string> The first words of each card section's summary, in page order. */
	private function sectionHeadings(DOMXPath $view): array
	{
		$out = array();
		foreach ($view->query('//form[@id="ur-user-form"]/details[contains(concat(" ", @class, " "), " ur-card-section ")]/summary') as $summary) {
			$out[] = trim($summary->firstChild->nodeValue);
		}
		return $out;
	}

	public function testExistingUserHasTofaktorThenItsOwnPasswordSectionThenAvanceret(): void
	{
		$view = $this->render();
		self::assertSame(array('Tofaktor', 'Sæt ny adgangskode', 'Avanceret'), $this->sectionHeadings($view));
		self::assertSame(0, $view->query('//*[contains(concat(" ", @class, " "), " ur-pw ")]')->length, 'the old link-style fold is gone');
		// the password fields sit in their own section, directly in the user form, so Gem still sends them
		foreach (array('kode', 'kode2') as $name) {
			$inputs = $view->query('//form[@id="ur-user-form"]/details[@id="ur-pw"]//input[@type="password" and @name="' . $name . '" and @data-nofill and @readonly]');
			self::assertSame(1, $inputs->length, $name . ' is in Sæt ny adgangskode');
		}
		self::assertSame(0, $view->query('//details[.//select[@id="ur-tfa"]]//input[@name="kode"]')->length, 'the password is no longer inside Tofaktor');
		// Tofaktor keeps its status line, the two-factor choice, Status and the contact fields
		$tfa = $view->query('//details[summary/span[@id="ur-tfa-status"]]');
		self::assertSame(1, $tfa->length);
		self::assertSame('Tofaktor er slået fra', $view->query('//span[@id="ur-tfa-status"]')->item(0)->nodeValue);
		foreach (array('ur-tfa', 'ur-tfa-phone', 'ur-tlf', 'ur-tfa-mail', 'ur-tfa-email') as $id) {
			self::assertSame(1, $view->query('.//*[@id="' . $id . '"]', $tfa->item(0))->length, $id . ' stays in Tofaktor');
		}
	}

	public function testStatusLineFollowsTwoFactor(): void
	{
		$view = $this->render(5, true, true);
		self::assertSame('Tofaktor er slået til', $view->query('//span[@id="ur-tfa-status"]')->item(0)->nodeValue);
	}

	public function testNoPasswordSectionWithoutWriteAccess(): void
	{
		$view = $this->render(5, false);
		self::assertSame(array('Tofaktor', 'Avanceret'), $this->sectionHeadings($view));
		self::assertSame(0, $view->query('//input[@name="kode"]')->length);
	}

	public function testNewUserKeepsThePasswordFieldsAtTheTopAndNoSection(): void
	{
		$view = $this->render(0);
		self::assertSame(array('Tofaktor', 'Avanceret'), $this->sectionHeadings($view));
		self::assertSame(1, $view->query('//form[@id="ur-user-form"]/div[@class="sk-field"]/input[@name="kode"]')->length);
		self::assertSame(1, $view->query('//form[@id="ur-user-form"]/div[@class="sk-field"]/input[@name="kode2"]')->length);
	}
}
