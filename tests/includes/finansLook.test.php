<?php
// 20261203 CL/ASR Created: finans_look() (includes/stdFunc/finansLook.php) prints the finance look's opt-in once, sanitized, and never in the top-menu design.
// 20261203 CL/ASR The finance stylesheets have no :has() that looks at the next sibling, which froze a 4000-line Kontokort for minutes.
// 20261205 CL/ASR The page is hidden until css/finans.css has loaded and the stylesheet's last rule shows it.
// 20261203 CL/ASR Nor a :has() on a data table's rows (tbody > tr…:has(), a :has(~ …) among them), which the browser checks again for every row it adds.
// 20261205 CL/ASR finans_look_embed() puts fn-embed and the page's class on <html> and links only css/finans.css and the page's sheet, once.
// 20261205 CL/ASR No finance stylesheet puts a :has() on a grid's module or table (.fn-dt), which a long chart of accounts checked again for every row.
// 20261206 CL/ASR finans_head_line() names the heading-line class, whose rules are screen-only and shell-only, without :has() or a sibling combinator.
// 20261206 CL/ASR Kontokort (also u-bogført) and the statements put it on the element that holds their bar and their heading.
// 20261206 CL/ASR A flattened div's title and period keep their place on the line against the div's own order (div.fn-rinfo).
// 20261206 CL/ASR The title and the period share the heading line's room, so a long filter wraps in the period block and CSV stays on the line.
// 20261206 CL/ASR Kontokort med moms and Momsangivelse put it on a <div> around their bar and their heading, closed before the module.
// 20261206 CL/ASR The VAT reports put it around their bar and their heading block (div.fn-rinfo, flattened onto the line by fn-hl-flat).
// 20261206 CL/ASR SAF-T and Regnskab Basis put the heading line on the element that holds their bar and their heading.
// 20261206 CL/ASR Bank reconciliation and Hent ordrer put their lone Tilbage/Luk into the module's top with rules for the shell on screen only.
// 20261206 CL/ASR A filtered statement keeps one heading line: the period block has no box there, and each filter row is a line under it.
// 20261206 CL/ASR Bank reconciliation's column step on a narrow frame: the toolbar has the row to itself and Tilbage is in the module's top.
// 20261206 CL/ASR Kontokort med moms gives its project filter's label the other labels' look on screen, with a span that adds nothing on paper.
// 20261209 CL/ASR The :has() guards also read css/kladdeliste.css, css/kassekladde.css and css/bilagspulje.css.
//                 No :has() looks at a sibling, with + or ~ anywhere in it (Kontrolspor's marker rule is the one named exception).
// 20261209 CL/ASR A page of finans/ opts in to the look or is named in the test with its reason, so a new page cannot be forgotten.
// 20261209 CL/ASR finans_look() takes a head-row button that stands in a link out of the Tab order, and the link shows the bar's focus ring.
// 20261209 CL/ASR A grid's scroller knows what its sticky head and footer cover (scroll-padding), in the base and in the journal list.
// 20261210 CL/ASR No finance stylesheet puts a :has() on a row (tr:has(), tr.x:first-child:has()); the report form's title row is named while it is there.
//                 Kontrolspor's sibling :has() is allowed while it is there, no longer required.
// 20261210 CL/ASR Merge: finans/journalDocuments.php opts in to the look (fx-pool), so it is no longer named among the pages without it.
// 20261210 CL/ASR Merge: finans/rapport_includes/momsCsvText.php (fx-moms) holds moms_csv_text() only and prints no page.
// 20261210 CL/ASR Merge: finans/rapport_includes/rapportHelpers.php (fx-rapporter) holds the reports' text helpers only and prints no page.
// 20261210 CL/ASR The journal list links css/kladdeliste.css?v=9 (every journal of the page prints, rt441-01).

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The helper keeps a static "printed" flag, so every test runs in a process of its own.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class finansLook extends TestCase
{
	/** A :has() on a row of a data table: table.fn-tbl / #datapg … > tbody > tr<compound>:has( */
	private const ROW_HAS = '/(?:table\.fn-tbl|#datapg)\b[^{},]*>\s*tbody\s*>\s*tr\b[^\s{},>+~]*:has\(/';

	/** A :has() on a grid of includes/grid.php: its module (.fn-dt), its table (table.datatable, #datatable-<id>) */
	private const GRID_HAS = '/(?:\.fn-dt|table\.datatable|#datatable-[\w-]+)[^\s{},]*:has\(/';

	private function look(?string $menu, string $page, string $extra = '', bool $pageCss = false): string
	{
		$GLOBALS['menu'] = $menu;
		require_once __DIR__ . '/../../includes/stdFunc/finansLook.php';
		ob_start();
		finans_look($page, $extra, $pageCss);
		return (string) ob_get_clean();
	}

	public function testThePageGetsItsClassesTheShellScriptAndTheThreeStylesheets(): void
	{
		$out = $this->look('S', 'regnskab', 'fn-fill');
		self::assertStringContainsString("'fn-page fn-regnskab fn-fill'", $out);
		self::assertStringContainsString("if (window.self !== window.top) { d.classList.add('fn-in-shell'); }", $out);
		self::assertStringContainsString("catch (e) { d.classList.add('fn-in-shell'); }", $out);
		self::assertStringContainsString("href='../css/saldi-fonts.css?v=2'", $out);
		self::assertStringContainsString("href='../css/saldi-theme.css?v=10'", $out);
		self::assertMatchesRegularExpression("#href='\\.\\./css/finans\\.css\\?v=\\d+'#", $out);
		// The script comes before the stylesheets, so the classes are on <html> when they apply.
		self::assertLessThan(strpos($out, '<link'), strpos($out, '<script>'));
	}

	public function testThePageIsHiddenUntilTheStylesheetShowsIt(): void
	{
		$out = $this->look('S', 'regnskab');
		self::assertMatchesRegularExpression('#html\.fn-page > body \{ opacity: 0; animation: fn-reveal 0s 2s forwards; \}#', $out);
		// The hiding comes before the stylesheet that undoes it, so the stylesheet's rule wins.
		self::assertLessThan(strpos($out, "href='../css/finans.css"), strpos($out, 'opacity: 0'));
		$css = (string) file_get_contents(__DIR__ . '/../../css/finans.css');
		self::assertStringEndsWith("html.fn-page > body { opacity: 1; animation: none; }", rtrim($css));
	}

	public function testAMissingPageStylesheetIsNotLinked(): void
	{
		$out = $this->look('S', 'no_such_page', '', true);
		self::assertStringNotContainsString('finans/no_such_page.css', $out);
		self::assertSame(3, substr_count($out, '<link'));
	}

	public function testOddInputCannotLeaveTheClassString(): void
	{
		$out = $this->look('S', "Konto<script>'x", "fn-fill \"';alert(1)//");
		self::assertStringContainsString("'fn-page fn-kontoscriptx fn-fill alert1'", $out);
		self::assertStringNotContainsString('alert(1)', $out);
		self::assertStringNotContainsString('<script>\'x', $out);
	}

	public function testTheTopMenuDesignGetsNoTabStopStatement(): void
	{
		self::assertStringNotContainsString('tabIndex', $this->look('T', 'kontrolspor'));
	}

	public function testItPrintsOnceAPage(): void
	{
		$first = $this->look('S', 'budget');
		ob_start();
		finans_look('budget');
		self::assertNotSame('', $first);
		self::assertSame('', (string) ob_get_clean());
	}

	private function embed(string $page): string
	{
		require_once __DIR__ . '/../../includes/stdFunc/finansLook.php';
		ob_start();
		finans_look_embed($page);
		return (string) ob_get_clean();
	}

	public function testAnEmbeddedPageIsSanitizedAndPrintedOnce(): void
	{
		$out = $this->embed("No<page>'x");
		self::assertStringContainsString("classList.add('fn-embed', 'fn-nopagex')", $out);
		self::assertSame(1, substr_count($out, '<link'), 'no page sheet of that name');
		ob_start();
		finans_look_embed('kontoplan');
		self::assertSame('', (string) ob_get_clean());
	}

	public function testTheTopMenuDesignIsLeftAsItIs(): void
	{
		self::assertSame('', $this->look('T', 'regnskab', 'fn-fill'));
	}

	/**
	 * Every stylesheet of the finance module: the shared base, the pages' own sheets, and the three sheets the journal list,
	 * the cash journal and the document pool had before the base (they were outside the guards below until 9 Dec 2026).
	 *
	 * @return array<int, string>
	 */
	private static function financeSheets(): array
	{
		$root = __DIR__ . '/../../css/';
		$files = array_merge(array($root . 'finans.css'), glob($root . 'finans/*.css') ?: array(),
			array($root . 'kladdeliste.css', $root . 'kassekladde.css'));
		foreach ($files as $file) {
			self::assertFileExists($file);
		}
		return $files;
	}

	/**
	 * What stands inside each :has( ... ) of a stylesheet, with nested brackets kept whole and without the contents of
	 * attribute selectors (a ~= or a quoted + there is no combinator).
	 *
	 * @return array<int, string>
	 */
	private static function hasArguments(string $css): array
	{
		$css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
		$out = array();
		$offset = 0;
		while (($at = strpos($css, ':has(', $offset)) !== false) {
			$depth = 1;
			$len = strlen($css);
			for ($i = $at + 5; $i < $len && $depth > 0; $i++) {
				$depth += ($css[$i] === '(') - ($css[$i] === ')');
			}
			$out[] = (string) preg_replace('/\[[^\]]*\]/', '[]', substr($css, $at + 5, $i - $at - 6));
			$offset = $at + 5;
		}
		return $out;
	}

	/** Whether a compound of the selector whose element is a row (tr, with any class or pseudo-class) holds a :has(). */
	private static function rowHoldsHas(string $selector): bool
	{
		$parts = array();
		$depth = 0;
		$cur = '';
		foreach (str_split(trim($selector)) as $c) {
			if ($c === '(' || $c === '[') {
				$depth++;
			} elseif ($c === ')' || $c === ']') {
				$depth--;
			}
			if ($depth === 0 && (ctype_space($c) || $c === '>' || $c === '+' || $c === '~')) {
				$parts[] = $cur;
				$cur = '';
				continue;
			}
			$cur .= $c;
		}
		$parts[] = $cur;
		foreach ($parts as $part) {
			if (preg_match('/^tr(?![\w-])/i', $part) === 1 && strpos($part, ':has(') !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The check above catches the rule the base had before (a row hidden by what its one cell holds).
	 */
	/**
	 * The rules of every finance stylesheet as [selector list, inside @media screen], comments removed.
	 *
	 * @return array<int, array{0: string, 1: bool}>
	 */
	private static function rules(string $file): array
	{
		return self::rulesOf((string) file_get_contents($file));
	}

	/**
	 * @return array<int, array{0: string, 1: bool}>
	 */
	private static function rulesOf(string $css): array
	{
		$css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
		$rules = array();
		$stack = array();
		$sel = '';
		$len = strlen($css);
		for ($i = 0; $i < $len; $i++) {
			$c = $css[$i];
			if ($c === '{') {
				$head = trim($sel);
				$isAt = strncmp($head, '@', 1) === 0;
				if (!$isAt) {
					$screen = false;
					foreach ($stack as $at) {
						$screen = $screen || strncmp($at, '@media screen', 13) === 0;
					}
					$rules[] = array($head, $screen);
				}
				$stack[] = $isAt ? (string) preg_replace('/\s+/', ' ', $head) : 'rule';
				$sel = '';
			} elseif ($c === '}') {
				array_pop($stack);
				$sel = '';
			} elseif ($c === ';') {
				$sel = '';
			} elseif (end($stack) !== 'rule') {
				$sel .= $c;
			}
		}
		return $rules;
	}

	/** A selector list split at its top-level commas (not those inside :is(), :not(), ...). */
	private static function selectors(string $list): array
	{
		$out = array();
		$depth = 0;
		$cur = '';
		foreach (str_split($list) as $c) {
			$depth += ($c === '(') - ($c === ')');
			if ($c === ',' && $depth === 0) {
				$out[] = trim($cur);
				$cur = '';
			} else {
				$cur .= $c;
			}
		}
		$out[] = trim($cur);
		return $out;
	}

	/**
	 * The owner's decision of 6 Dec 2026: a report's bar buttons stand on its own heading line in the shell. The page puts the
	 * helper's class on the element that holds the bar and the heading; the base does the rest with CSS alone.
	 */
	public function testTheHeadLineHelperNamesTheBaseClass(): void
	{
		require_once __DIR__ . '/../../includes/stdFunc/finansLook.php';
		self::assertSame('fn-hl', finans_head_line());
		$found = 0;
		foreach (self::rules(__DIR__ . '/../../css/finans.css') as $rule) {
			$found += (int) (strpos($rule[0], '.fn-hl') !== false);
		}
		self::assertGreaterThan(5, $found, 'css/finans.css has the heading line rules');
	}

	/**
	 * The VAT reports' div.fn-rinfo gives its period order 1 (0,4,2), which beat .fn-hl .fn-rmeta and put the period under the
	 * line in the proof: a flattened div's title and period have rules of their own that are stronger.
	 */
	public function testAFlattenedDivsTitleAndPeriodStayOnTheLine(): void
	{
		$css = (string) file_get_contents(__DIR__ . '/../../css/finans.css');
		self::assertMatchesRegularExpression('/html\.fn-page\.fn-in-shell \.fn-hl \.fn-hl-flat > \.fn-rtitle \{[^}]*order: -4;/', $css);
		self::assertMatchesRegularExpression('/html\.fn-page\.fn-in-shell \.fn-hl \.fn-hl-flat > \.fn-rmeta \{[^}]*order: -3;[^}]*margin-left: auto;/', $css);
	}

	/**
	 * Print and the page opened on its own must not change: every rule that names .fn-hl stands in @media screen and starts at
	 * html.fn-page.fn-in-shell (a page file at html.fn-<page>.fn-in-shell). It looks at no row with :has() and at no sibling,
	 * which made long reports slow (a :has() on rows, a sibling rule on <body>'s children).
	 */
	public function testTheHeadLineRulesAreForTheShellOnScreenOnly(): void
	{
		$root = __DIR__ . '/../../css/';
		$files = array_merge(array($root . 'finans.css'), glob($root . 'finans/*.css') ?: array());
		$checked = 0;
		foreach ($files as $file) {
			$base = basename($file) === 'finans.css';
			foreach (self::rules($file) as $rule) {
				if (strpos($rule[0], 'fn-hl') === false) {
					continue;
				}
				$checked++;
				self::assertTrue($rule[1], basename($file) . ": not in @media screen: {$rule[0]}");
				self::assertStringNotContainsString(':has(', $rule[0], basename($file) . ": {$rule[0]}");
				foreach (self::selectors($rule[0]) as $one) {
					if (strpos($one, 'fn-hl') === false) {
						continue;
					}
					$scope = $base ? '/^html\.fn-page\.fn-in-shell\s/' : '/^html(\.[\w-]+)*\.fn-in-shell(\.[\w-]+)*\s/';
					self::assertMatchesRegularExpression($scope, $one, basename($file) . ': a heading line rule outside the shell');
					self::assertDoesNotMatchRegularExpression('/[+~]/', (string) preg_replace('/\([^()]*\)/', '', $one),
						basename($file) . ": a sibling combinator in $one");
				}
			}
		}
		self::assertGreaterThan(5, $checked);
		// the check catches a rule that would reach paper or the page opened on its own
		$rules = self::rulesOf('html.fn-page .fn-hl { display: flex; } @media screen { html.fn-page.fn-in-shell .fn-hl { gap: 8px; } }');
		self::assertSame(array(array('html.fn-page .fn-hl', false), array('html.fn-page.fn-in-shell .fn-hl', true)), $rules);
	}

	public function testTheRowRuleCheckCatchesARowHas(): void
	{
		$rule = 'html.fn-page table.fn-tbl > tbody > tr:has(> td:only-child:empty) { display: none; }';
		self::assertMatchesRegularExpression(self::ROW_HAS, $rule);
		$rule = 'html.fn-page table.fn-tbl > tbody > tr.fn-th:has(~ tr.fn-filter) > :is(th, td) { box-shadow: none; }';
		self::assertMatchesRegularExpression(self::ROW_HAS, $rule);
		$rule = 'html.fn-page table.fn-tbl > tbody > tr > td:only-child:has(> hr:only-child) { display: none; }';
		self::assertDoesNotMatchRegularExpression(self::ROW_HAS, $rule);
	}

}
