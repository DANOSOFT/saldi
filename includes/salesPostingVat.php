<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
//--- includes/salesPostingVat.php ---ver 5.1.1 ----2026-12-04 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// -----------------------------------------------------------
// 20261125 CL/MMR MB-80 Created: the order-line grouping, the amount rounding and the VAT allocation that bogfor_nu() posts and forkontrolPosteringsbalance() predicts, so the two always agree.
//                 Allocation ported from Lui's #657 (62bdc0d1).
// 20261125 CL/MMR MB-80 (Codex round 1): salesPostingControlAmount() keeps the 3-decimal control amounts that decide whether an invoice balances.
//                 ifset() for the two array lookups with a default.
// 20261125 CL/MMR MB-80 (Codex round 3): salesPostingControlSide() keeps the debit and credit control totals apart for the pre-flight.
// 20261125 CL/MMR MB-80 (Codex round 7): salesPostingLoadGroups() orders the lines by bogf_konto, vat_account and id.
// 20261130 CL/MMR MB-80 (review): salesPostingVatAllocations() splits the VAT per the VAT account bogfor_nu() posts on.
//                 A line without one gets its revenue account's VAT account first (findAccountVat()), so a mixed-rate invoice is rounded per account.
// 20261130 CL/MMR MB-80 (CodeRabbit): a line's VAT is on its billed part (procent), as momsupdat() and the order page compute ordrer.moms.
//                 salesPostingLoadGroups() quotes the project code without db_escape_string()'s Windows-1252 conversion, so a LATIN9 project code matches as before.
//                 salesPostingAllocateCents() never moves an amount across zero.
// 20261130 CL/MMR MB-80 (Codex round 11): only a line with a non-zero billed amount counts towards the VAT rounding tolerance.
// 20261130 CL/MMR MB-80 (Codex round 12): the VAT rate is compared as a number, so a zero rate read as '0.000' carries no VAT and does not count either.
// 20261201 CL/MMR MB-80 (review): salesPostingAllocateCents() returns null when only a share taken across zero could absorb an øre, and the VAT is then not allocated.
//                 salesPostingSqlText() escapes with mysqli for $db_type 'mysql' too, as db_escape_string() on master does.
// 20261203 CL/MMR MB-80 (review): salesPostingAllocateCents() never moves an øre onto an amount of 0 (a VAT account whose groups net to 0).
// 20261204 CL/MMR MB-80 (Codex round 22): salesPostingVatAllocations() breaks øre ties by revenue account, VAT account and project code, so the order the groups come in does not matter.
// 20261204 CL/MMR MB-80 (Codex round 28): a looked-up VAT account is kept as text (the plain account number bogfor_nu() checks), not cast to an integer.

require_once __DIR__ . '/std_func.php';

if (!function_exists('salesPostingAmount')) {
	/**
	 * Converts an amount to the base currency and rounds it the way bogfor_nu() posts it.
	 * A foreign-currency amount is rounded once to 2 decimals (MB-80: 0.01 EUR at 745 is 0.07, where
	 * 3 and then 2 decimals gave 0.08). A base-currency amount is rounded to 3 and then 2 decimals, as before.
	 *
	 * @param float|string $amount Amount in the invoice currency (signed).
	 * @param float|int|string|null $currencyRate ordrer.valutakurs (DKK per 100); null or 0 posts the amount unconverted.
	 * @return float Signed posted amount, 2 decimals.
	 */
	function salesPostingAmount($amount, $currencyRate)
	{
		if ($currencyRate && $currencyRate != 100) {
			return afrund($amount * $currencyRate / 100, 2);
		}
		if ($currencyRate) {
			$amount = $amount * $currencyRate / 100;
		}
		return afrund(afrund($amount, 3), 2);
	}
}

if (!function_exists('salesPostingControlAmount')) {
	/**
	 * The amount bogfor_nu() adds to its control totals: converted and rounded to 3 decimals, as before MB-80.
	 * The control totals decide whether an invoice balances (a real header/line discrepancy is refused);
	 * the rounding left between the posted 2-decimal amounts is then booked on the currency or øre
	 * difference account.
	 *
	 * @param float|string $amount Amount in the invoice currency (signed).
	 * @param float|int|string|null $currencyRate ordrer.valutakurs (DKK per 100); null or 0 leaves the amount unconverted.
	 * @return float Signed control amount, 3 decimals.
	 */
	function salesPostingControlAmount($amount, $currencyRate)
	{
		if ($currencyRate) {
			$amount = $amount * $currencyRate / 100;
		}
		return afrund($amount, 3);
	}
}

if (!function_exists('salesPostingControlSide')) {
	/**
	 * Adds a control amount to the debit or credit control total the way bogfor_nu() does: a positive amount
	 * on its natural side, a negative one on the other side.
	 *
	 * @param array{d: float, k: float} $control Running debit ('d') and credit ('k') control totals, updated in place.
	 * @param float $amount Signed control amount.
	 * @param string $side 'd' for the debtor posting, 'k' for revenue and VAT.
	 * @return void
	 */
	function salesPostingControlSide(array &$control, $amount, $side)
	{
		$other = ($side == 'd') ? 'k' : 'd';
		if ($amount > 0) {
			$control[$side] += $amount;
		} else {
			$control[$other] -= $amount;
		}
	}
}

if (!function_exists('salesPostingGroupLines')) {
	/**
	 * Groups order lines into the revenue postings bogfor_nu() makes: one group per revenue account
	 * and VAT account, in the order the lines come in. The amounts are summed exactly as before MB-80
	 * (net to 3 decimals, VAT per line to 3 decimals). Until MB-80 the group was found by revenue account
	 * only, so a line on the same account with another VAT account was dropped.
	 *
	 * @param array<int, array<string, mixed>> $lines ordrelinjer rows.
	 * @return array<int, array{
	 *   bogf_konto: string,   Revenue account.
	 *   vat_account: int,     VAT account (0 when the line has none).
	 *   pris: float,          Net amount in the invoice currency.
	 *   linjemoms: float,     VAT in the invoice currency, sum of the lines' VAT (on the billed part) rounded to 3 decimals.
	 *   vatLines: int,        Number of lines that can carry VAT (a VAT rate on a non-zero billed amount).
	 * }> 1-based, like the arrays bogfor_nu() posts from.
	 */
	function salesPostingGroupLines(array $lines)
	{
		$groups = array();
		$groupNo = array();
		foreach ($lines as $r) {
			if ($r['rabatart'] == 'amount') {
				$linjesum = $r['pris'] * $r['antal'] - ($r['rabat'] * $r['antal']);
			} else {
				$linjesum = $r['pris'] * $r['antal'] - ($r['pris'] * $r['antal'] * $r['rabat'] / 100);
			}
			$billed = ($r['procent'] || $r['procent'] != '');
			$net = $billed ? $linjesum * $r['procent'] / 100 : $linjesum;
			# the rate is compared as a number: PostgreSQL returns a zero rate as '0.000', which PHP takes as true
			$hasVat = ((float)$r['momssats'] != 0 && !$r['momsfri']);
			# the VAT on the billed part of the line, as momsupdat() and the order page compute ordrer.moms; a line
			# billed at 100% keeps the full line sum, so its VAT is computed exactly as before
			$vatBase = ($billed && $r['procent'] != 100) ? $net : $linjesum;
			$vat = $hasVat ? afrund($vatBase / 100 * $r['momssats'], 3) : 0;
			# only a line that can carry VAT on its billed part counts towards the VAT rounding tolerance; a tiny
			# amount whose VAT rounds to 0 still counts, a line billed at 0% or priced 0 does not
			$vatLine = ($hasVat && $vatBase != 0) ? 1 : 0;
			$key = $r['bogf_konto'] . '|' . ($r['vat_account'] * 1);
			if (!isset($groupNo[$key])) {
				$y = count($groups) + 1;
				$groupNo[$key] = $y;
				$groups[$y] = array(
					'bogf_konto' => $r['bogf_konto'],
					'vat_account' => $r['vat_account'] * 1,
					'pris' => ($r['rabatart'] == 'amount') ? $net : afrund($net, 3),
					'linjemoms' => $vat,
					'vatLines' => $vatLine,
				);
			} else {
				$y = $groupNo[$key];
				$groups[$y]['pris'] = afrund($groups[$y]['pris'] + $net, 3);
				$groups[$y]['linjemoms'] += $vat;
				$groups[$y]['vatLines'] += $vatLine;
			}
		}
		return $groups;
	}
}

if (!function_exists('salesPostingSqlText')) {
	/**
	 * Escapes a text value for an SQL string literal like db_escape_string(), but passes its bytes on unchanged.
	 * db_escape_string() converts a value that is not valid UTF-8 from Windows-1252, which on a LATIN9 connection
	 * turns a project code such as 'Å1' into other bytes, so it no longer matches the stored lines.
	 * Bound parameters are not used because db_select() takes none on live.
	 *
	 * @param string|null $value The text, as read from the database.
	 * @return string The escaped text, without quotes.
	 */
	function salesPostingSqlText($value)
	{
		global $connection, $db_type;
		$value = str_replace("\0", '', (string)$value);
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			# db_connect() opens a mysqli connection for 'mysql' too (PHP 7 removed mysql_real_escape_string())
			return mysqli_real_escape_string($connection, $value);
		}
		return pg_escape_string($connection, $value);
	}
}

if (!function_exists('salesPostingLoadGroups')) {
	/**
	 * Reads the order lines bogfor_nu() posts and groups them per phase and project.
	 * Phase 1 is the ordinary lines (posnr >= 0 with a revenue account, converted to the base currency),
	 * phase 2 the lines with a negative posnr (posted unconverted).
	 *
	 * @param string $lineCondition SQL condition on ordrelinjer.ordre_id, built by the caller from integer ids.
	 * @param array<int, string> $projects Project codes, 1-based as bogfor_nu() builds them.
	 * @param int $projectCount Number of projects (at least 1).
	 * @return array{
	 *   groups: array<int, array<int, array<int, array<string, mixed>>>>,  [phase][project] => salesPostingGroupLines().
	 *   lines: int,  Number of lines read; a foreign-currency invoice may differ by 2 øre per line.
	 * }
	 */
	function salesPostingLoadGroups($lineCondition, array $projects, $projectCount)
	{
		$result = array('groups' => array(1 => array(), 2 => array()), 'lines' => 0);
		for ($t = 1; $t <= 2; $t++) {
			for ($p = 1; $p <= $projectCount; $p++) {
				$project = salesPostingSqlText(ifset($projects, $p, ''));
				$qtxt = "select * from ordrelinjer where $lineCondition and coalesce(projekt,'')='$project' and ";
				$qtxt .= ($t == 1) ? "posnr>='0' and bogf_konto > 0" : "posnr<'0'";
				# the line id breaks ties, so the lines are summed in the same order whatever plan the database picks
				$qtxt .= " order by bogf_konto,vat_account,id";
				$lines = array();
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$lines[] = $r;
				}
				$result['lines'] += count($lines);
				$result['groups'][$t][$p] = salesPostingGroupLines($lines);
			}
		}
		return $result;
	}
}

if (!function_exists('salesPostingAllocateCents')) {
	/**
	 * Rounds amounts to whole øre while keeping their total. Leftover øre go to the largest
	 * rounding remainder; input order breaks ties. An øre is never moved onto an amount when that would take it
	 * across zero (a positive amount below 0.00, a negative one above it), nor onto an amount of 0.
	 *
	 * @param array<string, float> $amounts Unrounded amounts.
	 * @param float $target Total the rounded amounts must add up to.
	 * @return array<string, float>|null Rounded amounts, summing exactly to $target, or null when that is only
	 *                                   possible by taking an amount across zero or off 0 (then nothing is allocated).
	 */
	function salesPostingAllocateCents(array $amounts, $target)
	{
		$cents = array();
		foreach ($amounts as $key => $amount) {
			$cents[$key] = (int)round($amount * 100);
		}
		$difference = (int)round($target * 100) - array_sum($cents);
		if (!$cents) {
			return array();
		}
		while ($difference) {
			$direction = $difference > 0 ? 1 : -1;
			$best = null;
			$bestRemainder = null;
			foreach ($amounts as $key => $amount) {
				$after = $cents[$key] + $direction;
				if (($amount > 0 && $after < 0) || ($amount < 0 && $after > 0)) {
					continue;
				}
				# an amount of 0 (a VAT account whose groups net to 0) never takes an øre (MB-80 review)
				if (abs($amount) < 0.0000001) {
					continue;
				}
				$remainder = ($amount * 100 - $cents[$key]) * $direction;
				if ($best === null || $remainder > $bestRemainder + 0.0000001) {
					$best = $key;
					$bestRemainder = $remainder;
				}
			}
			if ($best === null) {
				# only an amount taken across zero could absorb the øre (MB-80 review)
				return null;
			}
			$cents[$best] += $direction;
			$difference -= $direction;
		}
		$rounded = array();
		foreach ($cents as $key => $value) {
			$rounded[$key] = $value / 100;
		}
		return $rounded;
	}
}

if (!function_exists('salesPostingVatAllocations')) {
	/**
	 * Splits a foreign-currency invoice's VAT (ordrer.moms) over its phase-1 posting groups in the base
	 * currency. The VAT is first rounded to øre in the invoice currency per VAT account, then converted,
	 * so an invoice with 250.00 EUR VAT at 745 posts exactly 1862.50 and not 249.998 x 7.45 = 1862.49.
	 * The total equals the converted invoice VAT; each VAT account gets its own share before it is
	 * split over the revenue groups that use it.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $groups Phase-1 groups per project (salesPostingLoadGroups()).
	 * @param float|string $invoiceVat ordrer.moms in the invoice currency.
	 * @param float|string $currencyRate ordrer.valutakurs.
	 * @param callable|null $vatAccountOf Finds the VAT account of a revenue account for a group without one, as
	 *                                    bogfor_nu() does before it posts (findAccountVat()); null leaves it 0.
	 * @param array<int, string> $projectCodes The project code of each project index in $groups (1-based); only used
	 *                                         to break øre ties, so the result does not depend on the order the projects
	 *                                         were read in. Missing codes count as ''.
	 * @return array<int, array<int, float>>|null Base-currency VAT per [project][group], or null when the lines' VAT
	 *                                            is more than rounding away from the invoice VAT, or the invoice VAT
	 *                                            can only be split by taking a share across zero (then bogfor_nu()
	 *                                            posts the lines' VAT as before and the control check decides).
	 */
	function salesPostingVatAllocations(array $groups, $invoiceVat, $currencyRate, $vatAccountOf = null, array $projectCodes = array())
	{
		$raw = $taxRaw = $taxMembers = $result = $foundVatAccount = array();
		$vatLines = 0;
		foreach ($groups as $p => $projectGroups) {
			foreach ($projectGroups as $y => $group) {
				$result[$p][$y] = 0;
				if (!$group['linjemoms']) {
					continue;
				}
				$key = $p . ':' . $y;
				$vatAccount = $group['vat_account'];
				if (!$vatAccount && $vatAccountOf !== null) {
					# the account bogfor_nu() will post this group's VAT on
					$account = (string)$group['bogf_konto'];
					if (!array_key_exists($account, $foundVatAccount)) {
						$foundVatAccount[$account] = (string)call_user_func($vatAccountOf, $account);
					}
					$vatAccount = $foundVatAccount[$account];
				}
				$taxKey = (string)$vatAccount;
				$raw[$key] = $group['linjemoms'];
				$taxRaw[$taxKey] = ifset($taxRaw, $taxKey, 0) + $group['linjemoms'];
				$taxMembers[$taxKey][$key] = array($p, $y);
				$vatLines += $group['vatLines'];
			}
		}
		$invoiceVat = afrund($invoiceVat, 2);
		if (!$raw) {
			return $invoiceVat ? null : $result;
		}
		# MB-80 (Codex round 22): the øre allocation keeps the first amount on a tie, so the amounts go in a fixed
		# order: by revenue account, the line's VAT account and project code (then group number), and each VAT account
		# where its first group comes. Neither the projects' read order nor the query plan can move an øre.
		$order = array_keys($raw);
		usort($order, function ($a, $b) use ($groups, $projectCodes) {
			list($pa, $ya) = explode(':', $a);
			list($pb, $yb) = explode(':', $b);
			$ga = $groups[$pa][$ya];
			$gb = $groups[$pb][$yb];
			$c = (int)$ga['bogf_konto'] <=> (int)$gb['bogf_konto'];
			if (!$c) {
				$c = (int)$ga['vat_account'] <=> (int)$gb['vat_account'];
			}
			if (!$c) {
				$c = strcmp((string)ifset($projectCodes, $pa, ''), (string)ifset($projectCodes, $pb, ''));
			}
			if (!$c) {
				$c = array((int)$pa, (int)$ya) <=> array((int)$pb, (int)$yb);
			}
			return $c;
		});
		$rank = array_flip($order);
		$orderedRaw = $orderedTax = array();
		foreach ($order as $key) {
			$orderedRaw[$key] = $raw[$key];
		}
		$raw = $orderedRaw;
		foreach ($order as $key) {
			foreach ($taxMembers as $taxKey => $members) {
				if (isset($members[$key]) && !isset($orderedTax[$taxKey])) {
					$orderedTax[$taxKey] = $taxRaw[$taxKey];
				}
			}
		}
		$taxRaw = $orderedTax;
		foreach ($taxMembers as $taxKey => $members) {
			uksort($members, function ($a, $b) use ($rank) {
				return $rank[$a] <=> $rank[$b];
			});
			$taxMembers[$taxKey] = $members;
		}
		if (abs(array_sum($taxRaw) - $invoiceVat) > max(0.01, ($vatLines + 1) * 0.0051) + 0.0000001) {
			return null;
		}
		$sourceTax = salesPostingAllocateCents($taxRaw, $invoiceVat);
		if ($sourceTax === null) {
			return null;
		}
		$convertedTax = array();
		foreach ($sourceTax as $taxKey => $amount) {
			$convertedTax[$taxKey] = $amount * $currencyRate / 100;
		}
		$baseTax = salesPostingAllocateCents($convertedTax, salesPostingAmount($invoiceVat, $currencyRate));
		if ($baseTax === null) {
			return null;
		}
		foreach ($taxMembers as $taxKey => $members) {
			$memberBase = array();
			foreach ($members as $key => $position) {
				$memberBase[$key] = $raw[$key] * $currencyRate / 100;
			}
			$memberTax = salesPostingAllocateCents($memberBase, $baseTax[$taxKey]);
			if ($memberTax === null) {
				return null;
			}
			foreach ($memberTax as $key => $amount) {
				$result[$members[$key][0]][$members[$key][1]] = $amount;
			}
		}
		return $result;
	}
}
