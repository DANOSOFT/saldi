<?php

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the stock count's warehouse scope (lager/optalling.php, SST-1068).
 *
 * A count is a pending regulering row on one warehouse. The red X, the reset, the list of
 * uncounted items, the recount check and the final posting must only see the rows of the
 * warehouse the user has selected; counts of the same item on another warehouse are left alone.
 *
 * Two halves. The first parses the page and fails if any query on regulering loses its
 * warehouse filter, which covers the red X and the posting that run inline in the page. The
 * second lifts vis_ej_optalt() and gentael() out of the page and runs them against a small
 * fake database that only filters on the warehouse when the query asks for it.
 *
 * strict_types is deliberately off: eval'd code inherits the calling file's setting, and the
 * lifted legacy functions mix ints and strings. The PHP warnings the run reports ($baggrund,
 * $lagervalue) come from the page's own code and show on master as well.
 *
 * History:
 * 20261208 CL/MMR Created (SST-1068, review on PR #1273: one regression test for the warehouse scope).
 * 20261208 CL/MMR The recount check is tested with the only changed item on the warehouse and with the last item in its list (Codex round 8).
 */
#[RunTestsInSeparateProcesses]
final class CountWarehouseScopeTest extends TestCase
{
	private const PAGE = __DIR__ . '/../../../lager/optalling.php';

	/**
	 * The SQL text of every code line in the page, comments left out.
	 *
	 * @return array<int, string> source line number => the string literals on that line, joined
	 */
	private static function sqlLines(): array
	{
		$lines = array();
		foreach (token_get_all((string) file_get_contents(self::PAGE)) as $token) {
			if (!is_array($token) || !in_array($token[0], array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)) {
				continue;
			}
			$lines[$token[2]] = ($lines[$token[2]] ?? '') . $token[1];
		}
		return $lines;
	}

	/** Lifts one top-level function out of the page by name and defines it. */
	private static function lift(string $name): void
	{
		$tokens = token_get_all((string) file_get_contents(self::PAGE));
		$code = '';
		$depth = 0;
		$inside = false;
		$count = count($tokens);
		for ($i = 0; $i < $count; $i++) {
			$text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
			if (!$inside && is_array($tokens[$i]) && $tokens[$i][0] === T_FUNCTION) {
				$j = $i + 1;
				while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
					$j++;
				}
				$inside = is_array($tokens[$j]) && $tokens[$j][1] === $name;
			}
			if (!$inside) {
				continue;
			}
			$code .= $text;
			if ($text === '{' || (is_array($tokens[$i]) && in_array($tokens[$i][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$depth++;
			} elseif ($text === '}') {
				$depth--;
				if ($depth === 0) {
					break;
				}
			}
		}
		self::assertNotSame('', $code, "function $name() not found in lager/optalling.php");
		eval($code);
	}

	/**
	 * Defines the fake database and page helpers, then lifts the two functions under test.
	 *
	 * @param array<int, array{id: int, vare_id: int, variant_id: int, lager: int, beholdning: float, optalt: float, bogfort: string}> $regulering
	 */
	private static function boot(array $regulering): void
	{
		$GLOBALS['__regulering'] = $regulering;
		$GLOBALS['__varer'] = array(
			array('id' => 1, 'varenr' => 'OPT-1', 'beskrivelse' => 'Item one', 'kostpris' => 10, 'gruppe' => 1, 'lukket' => ''),
			array('id' => 2, 'varenr' => 'OPT-2', 'beskrivelse' => 'Item two', 'kostpris' => 5, 'gruppe' => 1, 'lukket' => ''),
		);
		$GLOBALS['__recounts'] = array();
		$GLOBALS['bgcolor'] = '#eeeeee';
		$GLOBALS['bgcolor2'] = '#ffffff';
		$GLOBALS['dato'] = '08-12-2026';
		$GLOBALS['sprog_id'] = 1;
		eval('
			function db_escape_string($s) { return addslashes((string) $s); }
			function db_modify($q, $where = "") { }
			function db_fetch_array($result) { return array_shift($result->rows) ?? false; }
			function db_select($q, $where = "") {
				$rows = array();
				if (preg_match("/from regulering where bogfort=.0./", $q)) {
					$lager = preg_match("/lager=.(\\\\d+)./", $q, $m) ? (int) $m[1] : null;
					foreach ($GLOBALS["__regulering"] as $r) {
						if ($r["bogfort"] === "0" && ($lager === null || $r["lager"] === $lager)) {
							$rows[] = $r;
						}
					}
					usort($rows, function ($a, $b) { return array($a["vare_id"], $a["id"]) <=> array($b["vare_id"], $b["id"]); });
				} elseif (strpos($q, "from grupper") !== false) {
					$rows[] = array("kodenr" => 1);
				} elseif (preg_match("/select varenr from varer where id=.(\\\\d+)./", $q, $m)) {
					foreach ($GLOBALS["__varer"] as $r) {
						if ($r["id"] === (int) $m[1]) {
							$rows[] = $r;
						}
					}
				} elseif (strpos($q, "from varer where") !== false) {
					$rows = $GLOBALS["__varer"];
				} elseif (strpos($q, "sum(antal)") !== false) {
					$rows[] = array("antal" => 0);
				}
				return (object) array("rows" => $rows);
			}
			function usdate($d) { return "2026-12-08"; }
			function dkdecimal($n, $d = 2) { return number_format((float) $n, $d, ",", "."); }
			function findtekst($s, $l) { return substr($s, strpos($s, "|") + 1); }
			function vis_optalling($lager, $vnr, $gentael) {
				$GLOBALS["__recounts"][] = $vnr;
				throw new RuntimeException("recount asked for " . $vnr);
			}
		');
		self::lift('vis_ej_optalt');
		self::lift('gentael');
	}

	/**
	 * @return array{id: int, vare_id: int, variant_id: int, lager: int, beholdning: float, optalt: float, bogfort: string}
	 */
	private static function countRow(int $id, int $vareId, int $lager, float $beholdning, float $optalt): array
	{
		return array('id' => $id, 'vare_id' => $vareId, 'variant_id' => 0, 'lager' => $lager, 'beholdning' => $beholdning, 'optalt' => $optalt, 'bogfort' => '0');
	}

	public function test_every_query_on_pending_counts_filters_on_the_warehouse(): void
	{
		$unscoped = array();
		foreach (self::sqlLines() as $line => $sql) {
			if (preg_match('/\b(from|update|into)\s+regulering\b/i', $sql) && stripos($sql, 'lager') === false) {
				$unscoped[] = "line $line: $sql";
			}
		}
		$this->assertSame(array(), $unscoped, 'a regulering query without a warehouse filter reads or changes counts on every warehouse');
	}

	public function test_the_uncounted_list_shows_an_item_counted_only_on_another_warehouse(): void
	{
		self::boot(array(self::countRow(1, 1, 1, 10, 3)));

		ob_start();
		vis_ej_optalt(2);
		$warehouse2 = (string) ob_get_clean();
		ob_start();
		vis_ej_optalt(1);
		$warehouse1 = (string) ob_get_clean();

		$this->assertStringContainsString('>OPT-1</a>', $warehouse2, 'OPT-1 is only counted on warehouse 1, so it is still uncounted on warehouse 2');
		$this->assertStringContainsString('>OPT-2</a>', $warehouse2);
		$this->assertStringContainsString('lager=2', $warehouse2, 'the item link opens the count on the same warehouse');
		$this->assertStringNotContainsString('>OPT-1</a>', $warehouse1);
		$this->assertStringContainsString('>OPT-2</a>', $warehouse1);
	}

	public function test_the_recount_check_ignores_a_count_of_the_same_item_on_another_warehouse(): void
	{
		// OPT-1 has stock 10 on warehouse 1 and 4 on warehouse 2; each warehouse counted it once
		self::boot(array(self::countRow(1, 1, 1, 10, 3), self::countRow(2, 1, 2, 4, 1), self::countRow(3, 2, 1, 5, 5)));

		ob_start();
		gentael(1);
		$output = (string) ob_get_clean();

		$this->assertSame(array(), $GLOBALS['__recounts']);
		$this->assertStringNotContainsString('ændret antal', $output);
	}

	/**
	 * Runs gentael() on warehouse 1 and returns the item it asked to recount (the first one) and its output.
	 *
	 * @param array<int, array{id: int, vare_id: int, variant_id: int, lager: int, beholdning: float, optalt: float, bogfort: string}> $rows
	 * @return array{recount: string|null, output: string}
	 */
	private static function recount(array $rows): array
	{
		self::boot($rows);
		$recount = null;
		ob_start();
		try {
			gentael(1);
		} catch (RuntimeException $e) {
			$recount = $e->getMessage();
		} finally {
			$output = (string) ob_get_clean();
		}
		return array('recount' => $recount, 'output' => $output);
	}

	public function test_the_recount_check_asks_for_the_only_changed_item_on_the_warehouse(): void
	{
		// OPT-1 counted twice on warehouse 1 and its stock changed from 10 to 12 between the counts; OPT-2 is only counted on warehouse 2
		$run = self::recount(array(self::countRow(1, 1, 1, 10, 3), self::countRow(2, 1, 1, 12, 4), self::countRow(3, 2, 2, 5, 5)));

		$this->assertSame('recount asked for OPT-1', $run['recount']);
		$this->assertSame(array('OPT-1'), $GLOBALS['__recounts']);
		$this->assertStringContainsString('ændret antal', $run['output']);
	}

	public function test_the_recount_check_reaches_the_last_item_on_the_warehouse(): void
	{
		// OPT-1 counted once on warehouse 1; OPT-2, the last item in the list, counted twice with its stock changed from 5 to 6
		$run = self::recount(array(self::countRow(1, 1, 1, 10, 3), self::countRow(2, 2, 1, 5, 2), self::countRow(3, 2, 1, 6, 4)));

		$this->assertSame('recount asked for OPT-2', $run['recount']);
		$this->assertSame(array('OPT-2'), $GLOBALS['__recounts']);
	}
}
