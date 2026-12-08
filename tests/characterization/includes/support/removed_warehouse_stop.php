<?php
// Copyright (c) 2026 Danosoft ApS
// 20261116 CL/MMR SD-827 Runs order_lines_on_removed_warehouse() on fake order data and the real debitor/levering.php with doubles.
//                 Checks that a removed warehouse stops the page before the transaction begins, and exits non-zero on the first difference.
//                 The real includes/std_func.php is loaded, so if_isset(), afrund() and the other helpers are the production ones.
//                 The bootstrap includes are left out in their __DIR__ form.
// 20261130 CL/MMR SD-827 The order id check now has two warehouses, so it reaches the order query (review by Saul).
//                 The page runs twice in child processes, in a UTF-8 and a LATIN9 regnskab, and the message is decoded and compared in full.
//                 The text double reads importfiler/tekster_keyed.tsv for a key and returns it in the database encoding, as findtekst() does.
// 20261208 CL/SZ SD-904 A credit line that moves no stock (no restock or dekort) is not stopped.
//                The database double answers order_line_is_stock_neutral()'s two queries (SD-833), and a line the fixture does not mark has no credit fields.

namespace {
	$root = dirname(__DIR__, 4);
	// Without an argument: the helper checks, then the page in a UTF-8 and a LATIN9 regnskab, each in a
	// child process because the page ends with exit. 'page <encoding>' is one such child.
	$pageEncoding = (($argv[1] ?? '') === 'page') ? (string)($argv[2] ?? '') : '';
	// The production helpers (if_isset, afrund, ...); std_func.php has no side effects.
	require_once $root . '/includes/std_func.php';

	// --- Doubles for the database layer (includes/db_query.php is not loaded) --------------------
	$fixture = array();
	$queries = array();
	function db_select($qtxt, $where = '') {
		$GLOBALS['queries'][] = $qtxt;
		$f = $GLOBALS['fixture'];
		$rows = array();
		if (strpos($qtxt, "from grupper where art = 'LG'") !== false) {
			foreach ($f['warehouses'] as $kodenr) {
				$rows[] = array('kodenr' => (string)$kodenr);
			}
		} elseif (strpos($qtxt, 'from ordrelinjer ol, varer v') !== false) {
			$rows = $f['lines'];
		} elseif (preg_match("/art = 'VG' and kodenr = '([^']*)' and fiscal_year = '(\d+)'/", $qtxt, $m)) {
			if ($m[2] === '10' && isset($f['groups'][$m[1]])) {
				$rows[] = array('box8' => $f['groups'][$m[1]]);
			}
		} elseif (preg_match("/from batch_salg where linje_id = '(\d+)'/", $qtxt, $m)) {
			$rows[] = array('antal' => $f['delivered'][$m[1]] ?? null);
		} elseif (strpos($qtxt, 'from information_schema.columns') !== false) {
			$rows[] = array('n' => '2'); // the Shopify schema's retur_lager and kredit_art (SD-833)
		} elseif (preg_match("/^select samlevare, saet, retur_lager, kredit_art from ordrelinjer where id = '(\d+)'$/", $qtxt, $m)) {
			foreach ($f['lines'] as $line) {
				if ((string)$line['id'] === $m[1]) {
					$rows[] = array('samlevare' => $line['samlevare'], 'saet' => $line['saet'],
						'retur_lager' => $line['retur_lager'] ?? '', 'kredit_art' => $line['kredit_art'] ?? '');
				}
			}
		} elseif (preg_match("/saet = '(\d+)' and samlevare = 'on'/", $qtxt, $m)) {
			if (isset($f['sets'][$m[1]])) {
				$rows[] = array('varenr' => $f['sets'][$m[1]]);
			}
		} else {
			throw new RuntimeException("Unexpected query: $qtxt");
		}
		return new ArrayIterator($rows);
	}
	function db_fetch_array($it) {
		if (!$it->valid()) {
			return false;
		}
		$row = $it->current();
		$it->next();
		return $row;
	}
	function db_escape_string($s) { return str_replace("'", "''", (string)$s); }

	require $root . '/debitor/orderIncludes/removedWarehouseLines.php';

	function line($id, $posnr, $varenr, $antal, $leveres, $lager, $gruppe, $saet = 0, $samlevare = '') {
		return array('id' => $id, 'posnr' => $posnr, 'varenr' => $varenr, 'antal' => $antal, 'leveres' => $leveres,
			'lager' => $lager, 'gruppe' => $gruppe, 'saet' => $saet, 'samlevare' => $samlevare);
	}
	function check($label, $actual, $expected) {
		if ($actual !== $expected) {
			fwrite(STDERR, "FAIL: $label\nexpected " . json_encode($expected) . "\nactual   " . json_encode($actual) . "\n");
			exit(1);
		}
		echo "PASS: $label\n";
	}

	$lines = array(
		line(1, 1, 'DIB129WW', -1, -1, 10, '20'),              // removed warehouse, stock item, to deliver: reported
		line(2, 2, 'OK-ITEM', -1, -1, 4, '20'),                // existing warehouse
		line(3, 3, 'NO-WH', -1, -1, 0, '20'),                  // no warehouse: levering() posts it to 1, left alone
		line(4, 4, 'SERVICE', -1, -1, 10, '30'),               // varegruppe without stock
		line(5, 5, 'NOTHING-NOW', -1, 0, 10, '20'),            // nothing to deliver now (without hurtigfakturering)
		line(6, 100, 'PART-A', -1, -1, 10, '20', 1, ''),       // parts of set 1: reported once, as the set
		line(7, 101, 'PART-B', -4, -4, 10, '20', 1, ''),
		line(8, 102, 'SET-1', -1, 0, 10, '30', 1, 'on'),
		line(9, 6, 'DIB129WW', -2, -2, 10, '20'),              // same item and warehouse again: listed once
		line(10, 7, '  ', -1, -1, 10, '20'),                   // no item number: levering() skips it
	);
	// One child process for the page: the helper checks below run once, in the parent.
	if ($pageEncoding === '') {
		$fixture = array(
			'warehouses' => array(1, 2, 4, 5),
			'lines' => $lines,
			'groups' => array('20' => 'on', '30' => ''),
			'delivered' => array(),
			'sets' => array('1' => 'SET-1'),
		);
		check('Lines on a removed warehouse are named by item, a set part by its set, each once',
			order_lines_on_removed_warehouse(41, '', 10),
			array(array('varenr' => 'DIB129WW', 'lager' => 10), array('varenr' => 'SET-1', 'lager' => 10)));

		$fixture['lines'] = array(line(1, 1, 'FULL', 2, 0, 10, '20'), line(2, 2, 'HALF', 2, 0, 10, '20'));
		$fixture['delivered'] = array('1' => '2', '2' => '1');
		check('With hurtigfakturering only what is left to deliver counts',
			order_lines_on_removed_warehouse(41, 'on', 10),
			array(array('varenr' => 'HALF', 'lager' => 10)));

		// SD-904: a credit line that moves no stock (SD-833: no restock, or a dekort) puts nothing back on the
		// removed warehouse, so it is not stopped. A restocking credit line still is, and so is a sale, which
		// order_line_is_stock_neutral() never calls neutral on its retur_lager alone.
		$fixture['lines'] = array(
			line(21, 1, 'NO-RESTOCK', -1, -1, 10, '20') + array('retur_lager' => 'of'),
			line(22, 2, 'DEKORT', -1, -1, 10, '20') + array('kredit_art' => 'dekort'),
			line(23, 3, 'RESTOCK', -1, -1, 10, '20'),
			line(24, 4, 'SALE', 1, 1, 10, '20') + array('retur_lager' => 'of'),
			line(25, 5, 'SET-2', -1, -1, 10, '20', 2, 'on'),      // a set's own line: its parts carry the stock
			line(26, 100, 'PART-C', -1, -1, 4, '20', 2, ''),       // its part, on an existing warehouse
		);
		$fixture['delivered'] = array();
		check('A credit line that moves no stock and a set\'s own line are not stopped; a restocking credit line and a sale are',
			order_lines_on_removed_warehouse(41, '', 10),
			array(array('varenr' => 'RESTOCK', 'lager' => 10), array('varenr' => 'SALE', 'lager' => 10)));
		// With hurtigfakturering the quantity is antal minus what is delivered (batch_salg), the other way levering()
		// gets the sign it passes to order_line_is_stock_neutral(); NO-RESTOCK is half delivered, so -1 is left.
		$fixture['lines'][0]['antal'] = -2;
		$fixture['delivered'] = array('21' => '-1');
		check('With hurtigfakturering a credit line that moves no stock is not stopped either',
			order_lines_on_removed_warehouse(41, 'on', 10),
			array(array('varenr' => 'RESTOCK', 'lager' => 10), array('varenr' => 'SALE', 'lager' => 10)));

		$fixture['warehouses'] = array(1);
		$fixture['lines'] = $lines;
		check('With one warehouse the Lager field is hidden, so nothing is stopped',
			order_lines_on_removed_warehouse(41, '', 10), array());

		$fixture['warehouses'] = array();
		check('Without warehouses nothing is stopped', order_lines_on_removed_warehouse(41, '', 10), array());

		$fixture['warehouses'] = array(1, 2);
		$queries = array();
		order_lines_on_removed_warehouse("41' or '1'='1", '', 10);
		check('An order id that is not a number reaches the order query only as a number',
			array(count(preg_grep("/ordre_id = '41'/", $queries)) > 0, array_values(preg_grep("/'1'='1/", $queries))),
			array(true, array()));
	}

	// --- The real levering.php: a removed warehouse stops it before the transaction -------------
	$src = file_get_contents($root . '/debitor/levering.php');
	$src = preg_replace("/^[\\t ]*include(?:_once)?\\((?:\"\\.\\.\\/includes\\/[^\"\\n]+\"|__DIR__ \\. '\\/\\.\\.\\/includes\\/[^'\\n]+')\\);[\\t ]*$/m", '', $src, -1, $bootstrap);
	$src = preg_replace("/^[\\t ]*include_once\\(__DIR__ \\. '\\/orderIncludes\\/[^'\\n]+'\\);[\\t ]*$/m", '', $src, -1, $stripped);
	$src = str_replace(array('@session_start();', '$s_id=session_id();'), '', substr($src, strlen('<?php')));

	if ($pageEncoding === '') {
		check('The five bootstrap includes are found and left out', $bootstrap, 5);
		check('levering.php includes the check from orderIncludes', $stripped, 1);
		foreach (array('UTF8', 'LATIN9') as $encoding) {
			$child = proc_open(array(PHP_BINARY, __FILE__, 'page', $encoding), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
			$output = stream_get_contents($pipes[1]);
			$errors = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			echo $output;
			if (proc_close($child) !== 0 || $errors !== '') {
				fwrite(STDERR, "FAIL: the page in a $encoding regnskab\n$errors");
				exit(1);
			}
		}
		exit(0);
	}

	// One child: the page in a regnskab with this database encoding. The item number has an Æ, so
	// both the text and the order data carry letters outside ASCII.
	$db_encode = $pageEncoding;
	$item = ($db_encode == 'UTF8') ? 'BÆNK-1' : mb_convert_encoding('BÆNK-1', 'ISO-8859-15', 'UTF-8');
	$fixture = array('warehouses' => array(1, 4), 'lines' => array(line(1, 1, $item, -1, -1, 10, '20')),
		'groups' => array('20' => 'on'), 'delivered' => array(), 'sets' => array());
	$events = array();
	$regnaar = 10;
	$sprog_id = 1;
	$_GET = array('id' => '41', 'hurtigfakt' => 'on', 'genfakt' => '', 'pbs' => '', 'mail_fakt' => '', 'oioubl' => '');
	register_shutdown_function(function () use ($pageEncoding) {
		$html = ob_get_clean();
		check("$pageEncoding: nothing is posted, no transaction and no levering()", $GLOBALS['events'], array());
		$found = preg_match('/<BODY onLoad="javascript:alert\((&quot;[\x20-\x7e]*?&quot;)\)">/', $html, $m);
		check("$pageEncoding: the message is one ASCII JavaScript string in the attribute", (bool)$found, true);
		check("$pageEncoding: the user is told which item and warehouse, in the text from importfiler/tekster_keyed.tsv",
			json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')),
			"Lageret på linjen findes ikke længere. Vælg et aktivt lager i feltet Lager på linjen, og prøv igen:\nBÆNK-1: Lager 10");
		check("$pageEncoding: the user is sent back to the order", strpos($html, 'URL=ordre.php?id=41"') !== false, true);
	});
	ob_start();
	// The page runs in the fixture namespace, so its unqualified transaktion(), levering() and findtekst()
	// calls reach the doubles below, while if_isset() and every other helper fall back to std_func.php.
	eval('namespace RemovedWarehouseStopFixture;' . $src);
	fwrite(STDERR, "FAIL: levering.php went on past the stop\n");
	exit(1);
}

namespace RemovedWarehouseStopFixture {
	/** Records the transaction calls instead of opening one. */
	function transaktion($command) { $GLOBALS['events'][] = $command; }

	/** Records that delivery and posting were reached. */
	function levering(...$arguments) { $GLOBALS['events'][] = 'document'; return 'OK'; }

	/**
	 * The seed text for the id or key, without the database the real findtekst() needs.
	 *
	 * A number is looked up in importfiler/tekster.csv, a key in importfiler/tekster_keyed.tsv. Like the
	 * real findtekst(), the text comes back in the database encoding.
	 *
	 * @param string $textId     '<id or key>|<default>' as the page passes it.
	 * @param int    $languageID Column: 1=da, 2=en, 3=no.
	 * @return string The seed text, or the default after '|' when there is no row.
	 */
	function findtekst($textId, $languageID) {
		list($id, $text) = array_pad(explode('|', (string)$textId, 2), 2, '');
		$file = preg_match('/^\d+$/', $id) ? 'tekster.csv' : 'tekster_keyed.tsv';
		foreach (file(dirname(__DIR__, 4) . "/importfiler/$file", FILE_IGNORE_NEW_LINES) as $row) {
			$cols = explode("\t", $row);
			if ($cols[0] === $id && isset($cols[(int)$languageID]) && $cols[(int)$languageID] !== '') {
				$text = $cols[(int)$languageID];
				break;
			}
		}
		return ($GLOBALS['db_encode'] == 'UTF8') ? $text : mb_convert_encoding($text, 'ISO-8859-15', 'UTF-8');
	}
}
