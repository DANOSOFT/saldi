<?php
// tests/characterization/sager/KontrolskemaWithoutTasksTest.test.php
//
// SST-1179: opening a control form (Kontrolskema) on a case (sag) without tasks (opgaver) stopped the page:
// kontrolskema() in sager/kontrol_sager.php fills $opgave_nr only from the case's tasks and then loops to
// count($opgave_nr), and count(null) is a TypeError on PHP 8. arbejdsseddel() already starts from an empty list.
//
// Pins: the control form (a new one, and one the case already has) and the work sheet (Arbejdsseddel) open for a
// case without tasks and for a case with a task. The task menu lists the case's tasks and one empty choice, without
// warnings for a task past the last one. The tests open the pages by their addresses; the buttons that lead there
// («Opret skema», «Til skema») are not clicked. Runs the page in a child process (support/run_sager_page.php) against
// the class's own tenant and skips cleanly when the database stack is not reachable.
//
// History:
// 20261218 CL/MMR SST-1179 Created.
//                 Review: each case has its own saved form, the menu order is checked, and a new form must not read an unset chosen task.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class KontrolskemaWithoutTasksTest extends CharacterizationTestCase
{
	private const CHECKLIST = 'Kontrol SST1179';
	private const TASK_TEXT = 'Opstilling SST1179';

	/** @var array<string, list<int>> rows this class created, per table. */
	private static array $created = array('sager' => array(), 'opgaver' => array(), 'tjekliste' => array(), 'tjekskema' => array());
	private static int $emptyCase = 0;
	private static int $taskCase = 0;
	private static int $taskId = 0;
	/** @var array<int, int> the saved form (tjekskema) of each case, by case id */
	private static array $forms = array();
	private static int $checklist = 0;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		$list = self::one("INSERT INTO tjekliste (tjekpunkt, fase, assign_to, assign_id) VALUES ($1, 1, 'sager', 0) RETURNING id", array(self::CHECKLIST));
		self::$checklist = (int)$list['id'];
		self::$created['tjekliste'][] = self::$checklist;
		foreach (array('emptyCase' => 'Sag uden opgaver', 'taskCase' => 'Sag med opgave') as $prop => $text) {
			$sag = self::one("INSERT INTO sager (beskrivelse, udf_addr1, udf_postnr, udf_bynavn, status) VALUES ($1, 'Stilladsvej 1', '4000', 'Roskilde', 'Ordrebekræftelse') RETURNING id", array($text));
			self::${$prop} = (int)$sag['id'];
			self::$created['sager'][] = (int)$sag['id'];
		}
		// each case has its own saved form; the one on the case with a task has that task chosen
		foreach (array(self::$emptyCase => '', self::$taskCase => 'Opgave 1') as $sag => $opgNavn) {
			$form = self::one("INSERT INTO tjekskema (tjekliste_id, sag_id, datotid, hvem, opg_navn) VALUES ($1, $2, '1765958400', 'chartest', $3) RETURNING id",
				array(self::$checklist, $sag, $opgNavn));
			self::$forms[$sag] = (int)$form['id'];
			self::$created['tjekskema'][] = (int)$form['id'];
		}
		$task = self::one("INSERT INTO opgaver (assign_id, assign_to, nr, beskrivelse) VALUES ($1, 'sager', 1, $2) RETURNING id", array(self::$taskCase, self::TASK_TEXT));
		self::$taskId = (int)$task['id'];
		self::$created['opgaver'][] = self::$taskId;
	}

	public static function tearDownAfterClass(): void
	{
		if (isset(self::$tenant) && self::$tenant) {
			foreach (self::$created as $table => $ids) {
				foreach ($ids as $id) {
					self::rows("DELETE FROM $table WHERE id = $1", array($id));
				}
			}
		}
		self::$created = array('sager' => array(), 'opgaver' => array(), 'tjekliste' => array(), 'tjekskema' => array());
		parent::tearDownAfterClass();
	}

	/** @return array{status: int|false, html: string, warnings: list<string>} */
	private function open(string $funktion, int $sag, bool $existingForm = false): array
	{
		$query = "funktion=$funktion&sag_id=$sag&sag_fase=1&tjek_id=" . self::$checklist . ($existingForm ? '&tjekskema_id=' . self::$forms[$sag] : '');
		$result = $this->runChildJson('run_sager_page.php', array($query, CharacterizationEnv::sessionId()));
		if ($existingForm) {
			// the page reloads the form by case, checklist and id, and writes the id it found into the form's address
			$this->assertStringContainsString('tjekskema_id=' . self::$forms[$sag] . '"', $result['html'], 'the case\'s own form was loaded');
		}
		return $result;
	}

	/** @return array<string, array{0: string, 1: bool}> */
	public static function pages(): array
	{
		return array(
			'new control form' => array('kontrolskema', false),
			'existing control form' => array('kontrolskema', true),
			'new work sheet' => array('arbejdsseddel', false),
			'existing work sheet' => array('arbejdsseddel', true),
		);
	}

	/** No warning from the task menu (a task index past the last task, or no chosen task on a new form). */
	private function assertNoMenuWarnings(array $result): void
	{
		$menu = array_filter($result['warnings'], static fn(string $w): bool => str_contains($w, 'kontrol_sager.php')
			&& preg_match('/Undefined array key \\d+$|Undefined variable \\$opg_navn/', $w) === 1);
		$this->assertSame(array(), array_values($menu), 'no warnings from the task menu');
		$this->assertSame(1, substr_count($result['html'], '<option value="">&nbsp;</option>'), 'one empty choice in the task menu');
	}

	/** @return list<string> the values of the task menu's options, in order */
	private static function menuValues(string $html): array
	{
		preg_match('/<select[^>]*name="opgave"[^>]*>(.*?)<\/select>/s', $html, $m);
		preg_match_all('/<option[^>]*value="([^"]*)"/', $m[1] ?? '', $v);
		return $v[1];
	}

	#[DataProvider('pages')]
	public function testThePageOpensForACaseWithoutTasks(string $funktion, bool $existingForm): void
	{
		$result = $this->open($funktion, self::$emptyCase, $existingForm);

		$text = $result['html'] . "\n" . implode("\n", $result['warnings']);
		$this->assertStringNotContainsString('TypeError', $text, 'the page does not stop: ' . substr(strip_tags($text), -400));
		$this->assertStringContainsString('name="opgave"', $result['html'], 'the task menu is shown');
		$this->assertStringContainsString(self::CHECKLIST, $result['html'], 'the form is shown with its checklist name');
		$this->assertNoMenuWarnings($result);
	}

	#[DataProvider('pages')]
	public function testTheTaskMenuListsTheCaseTask(string $funktion, bool $existingForm): void
	{
		$result = $this->open($funktion, self::$taskCase, $existingForm);

		$text = $result['html'] . "\n" . implode("\n", $result['warnings']);
		$this->assertStringNotContainsString('TypeError', $text);
		$this->assertStringContainsString(self::TASK_TEXT, $result['html'], 'the case task is in the menu');
		$this->assertNoMenuWarnings($result);
		// a saved form with its task chosen lists that task first and the empty choice last; a new form starts empty
		$expected = $existingForm ? array((string)self::$taskId, '') : array('', (string)self::$taskId);
		$this->assertSame($expected, self::menuValues($result['html']));
	}
}
