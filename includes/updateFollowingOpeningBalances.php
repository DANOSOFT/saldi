<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/updateFollowingOpeningBalances.php --- ver 5.1.1 --- 2026.12.07 ---
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg.
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
//
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med saldi.dk aps eller anden rettighedshaver til programmet.
//
// Programmet er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// En dansk oversaettelse af licensen kan laeses her:
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20260907 CDX/PHR Carry revised year-end balances through subsequent fiscal years after journal posting.
// 20260907 CL/NTR  Stop propagation instead of dropping balances when the target year lacks a
//                  destination account for a status or result balance.
// 20261112 CL/MMR  SST-1005: A zero balance no longer needs a destination account, and a stop reports which year and accounts block it.
//                  Postings in an earlier year from any posting path reach the later years once a session in a later year opens a page (refreshFollowingOpeningBalances()).
//                  syncFollowingOpeningBalances() runs the same rebuild in a transaction of its own, for «Sæt aktivt».
//                  updateOpeningBalancesAfterYearSave() does it for Gem/opdatér on the year card and leaves the later years alone when the transfer into the saved year is blocked.
//                  Invalid fiscal year dates are checked before anything is written and reported like a block; an unexpected error is rolled back and reported.
//                  A fingerprint of the open years' postings every ten minutes also finds late commits below the id watermark and deleted postings (CodeRabbit).
//                  «Sæt aktivt» carries year 1 and a year after a deleted year forward, a reversed date range is invalid, and the alert text is JSON-encoded.
//                  When the transfer into a saved year is blocked, the year card keeps that year's opening balances as they were.
//                  The first fingerprint is taken before the first watermark and both are stored together in one JSON row, so nothing committed in between is lost (Codex round 5).
//                  The first state is created under a lock and never replaces a state another check stored meanwhile (Codex round 6).
//                  Each transfer is checked again after its target rows are written and calculated again when its source year changed meanwhile, so an older rebuild cannot overwrite a newer one (Codex round 7).
//                  The check compares every account's inputs, not totals, and each transfer runs inside its own savepoint, so a retry that is blocked leaves the target as it was (Codex round 8).
//                  The year card locks its year's rows when it reads the opening balances it may put back.
// 20261113 CL/MMR  SST-1005: The check after writing compares the very inputs the transfer was calculated from, so a change that is undone while the transfer is calculated is noticed too (Codex round 9).
//                  A rebuild locks a target year's rows in one statement before writing any of them, and marks a source year that keeps changing as waiting only after its last write.
//                  The year card writes the «Overfør til» choices that change on the year before first, so it never holds its own year while it waits for the year before (Codex round 9).
//                  A rebuild never waits for a target year another transaction is writing: it tries to lock the whole year without waiting for a few seconds and otherwise leaves the source year waiting for the next check, so it cannot deadlock with a journal (Codex round 10).
//                  The year card tries the same before it waits for its own year.
//                  The waiting year has a settings row of its own that is only ever lowered or cleared in one statement, so a check that saves the watermark it read earlier cannot erase a year another request left waiting (Codex round 11).
//                  A request that leaves a year waiting before the first check has created that row creates it itself, under a lock the first check takes too (Codex round 12).
//                  A year still waiting in a state of an earlier test build is always lowered into that row before the state is saved without it (Codex round 13).
//                  A request that does not see the row goes straight to the locked create-or-lower, so a row created by someone else in between cannot skip its year (Codex round 14).
//                  A request that finds the row created meanwhile always writes it, also with the same year, so it holds the row until it commits (Codex round 15).
//                  The fingerprint is taken per account, so a late posting and a deleted one that cancel out in the year's totals are still found (Codex round 16).
//                  A deleted year is recognised by any marker in box10, the timestamp deleteFiscalYear.php writes as well as the older 'on' (Codex round 17).
// 20261119 CL/ASR  A source year without a Sideskift (X) account no longer stops propagation: its result goes onto the first status account after the target year's Resultat (R) account (6940 on the standard chart).
//                  The result is placed so the opening balances when a year is created, and moved only by the change otherwise (owner's decision 19 Nov 2026).
//                  The caller can read why a walk stopped.
// 20261119 CL/ASR  A carry with a following year to write first takes an advisory lock that only the carry takes (openingCarryLock()), so two sessions' carries no longer overwrite each other's opening balances (p1-pos-close-R1).
//                  The POS day close, the year card and Indstillinger take it before their transaction (openingCarryLockBeforeTransaction()), so their snapshot never misses another session's carry.
//                  A carry that had to wait for the lock while it reads from a snapshot is refused with OpeningCarryConflict instead of writing stale balances.
//                  A caller that does not catch OpeningCarryConflict (finans/bogfor.php, the year card, Opret) gets its transaction rolled back and a Danish message to try again, not an uncaught exception.
//                  For the POS day close the carry first locks the rows it and genberegn() write in each following year (openingCarryLockYearRows()), so a row another session changed after the close's snapshot, or a deadlock, is OpeningCarryConflict instead of the database error box and its mail.
//                  A primo that already holds the carried value is not written again.
// 20261119 CL/ASR  On MySQL and MariaDB the lock is asked for with GET_LOCK(name, 30), again while another session holds it, for at most 2 minutes (saldiNamedLockWait()), because MariaDB answers GET_LOCK(name, -1) with NULL and no lock, so every Gem on a year card, every Opret after the first year and every POS close with an earlier-year sale failed there (p1-yearend-F3).
//                  A wait that runs out is OpeningCarryLockTimeout, and the callers' alerts say how long they waited.
//                  finans/bogfor.php takes the lock before its transaction as well when its year has a following year (openingCarryHasFollowingYear()), so a journal's snapshot no longer predates another session's carry on MySQL and MariaDB, and a journal no longer deadlocks with a close or a card holding the lock (p1-yearend-F4).
// 20261120 CL/ASR  The lock is released on the connection that took it, which is kept until then, so on MySQL and MariaDB it is still held after genberegn() has connected to the master database and back, and finans/bogfor.php and the year card hold it through their recalculations of the year after the commit (p1-pos-close-N1).
// 20261120 CL/MMR  SST-1005: A waiting year that was deleted before its rebuild no longer swallows the later work lowered into it: the rebuild starts at the first year after it (CodeRabbit).
//                  A rebuild that a failed statement, a fatal error or a time-out ends before its catch runs is rolled back on shutdown and leaves the 'failed' message (CodeRabbit).
// 20261120 CL/MMR  SST-1005: The year card arms that guard for its whole save, so a failure in its own primo reset leaves the message too, and a nested caller never disarms it (Codex round 22).
// 20261120 CL/MMR  SST-1005: A COMMIT the database refuses is reported like any failed statement, and the guard is only disarmed after a confirmed commit (Codex round 23).
// 20261124 CL/MMR  SST-1005: The rebuild recalculates a year with recalculateLedgerYear() (includes/ledgerYearRecalculation.php), not genberegn(): debitor/ordreliste.php declares its own genberegn($id), so the page check there recalculated an order instead of the year (Saul on PR #1109).
//                  Only that side-effect-free file is included, not includes/genberegn.php, whose ?regnskabsaar= block would run a full recalculation and include online.php again on a page with that parameter.
// 20261125 CL/MMR  SST-1005: A transfer reads both years' dates again after the target year is locked and compares them with its other inputs, so a card that changed them meanwhile is calculated from (CodeRabbit).
//                  On MySQL the row for a waiting year is only created when GET_LOCK gives the lock; otherwise nothing is saved and the work is done again (CodeRabbit, Lui's pre-check).
//                  A year waiting in an old state is lowered into its row before the state is saved without it, also when the row exists (CodeRabbit).
//                  «Sæt aktivt» and the page check arm the failure guard before they take the waiting year (CodeRabbit).
//                  A rebuild that leaves a transfer for the next check keeps a stored block at or after it, and the block is read with its row locked and replaced in the same transaction (CodeRabbit).
//                  A setting of this feature is created with ON CONFLICT DO NOTHING on PostgreSQL, so two requests creating it at once no longer end one of them (Lui's pre-check).
//                  The alert text is converted to UTF-8 on a LATIN9 regnskab and written as ASCII, and the account list ends in plain dots (Lui's pre-check).
//                  MySQL 8 and MariaDB 10.6 lock a target year without waiting, like PostgreSQL (Lui's pre-check).
// 20261125 CL/MMR  SST-1005: A setting of this feature is created under a lock named after it and with a current read, and clearing the block never creates its row, so MySQL never gets a second row of one (Codex round 28). The block row is locked and written by its id, as a locking statement by var_name locks every settings row it scans on MySQL.
// 20261125 CL/MMR  SST-1005: On MySQL the lock for creating a setting is kept until the transaction that creates it ends, as under READ COMMITTED a second creator did not wait for the row (Codex round 29).
// 20261125 CL/MMR  SST-1005: The waiting-year and block rows are created in autocommit before a rebuild, the year card or a stored block begins its transaction, and by the first check (Codex round 31).
//                  Inside a transaction the MySQL creation lock is only tried, never awaited, so a request holding settings rows cannot wait in a circle with a creator.
// 20261125 CL/MMR  SST-1005: Inside a transaction the waiting-year and block rows are locked by the id read before it (or by the page check's first query) before anything of them is read, so two rebuilds under SERIALIZABLE no longer deadlock on a shared lock they both upgrade (Codex round 32).
// 20261125 CL/MMR  SST-1005: The waiting year is taken and a setting of this feature is written by its id, so no statement of the feature scans settings and waits in a circle with a year card that holds the block row (Codex round 33).
// 20261125 CL/MMR  SST-1005: The page check lowers the waiting year by its id too, read together with its value (followingOpeningBalancePendingRow()) (Codex round 34).
// 20261125 CL/MMR  SST-1005: A rebuild or year card that leaves a year waiting locks the waiting-year and block rows together in id order, the order any scan of settings takes, so other Saldi code that writes settings by name waits instead of deadlocking (Codex round 35).
// 20261125 CL/MMR  SST-1005: followingOpeningBalanceLockRow() reads the remembered ids with ifset(), followingOpeningBalanceReleaseLocks() its locks with if_array(), and the PHPDoc describes the paired lock (Codex round 35).
// 20261125 CL/MMR  SST-1005: Before «Sæt aktivt» or the page check clears an earlier waiting year, the failure guard is moved to that year, so a request that ends right after the clear names the year to start again from (CodeRabbit on PR #1109).
// 20261126 CL/MMR  SST-1005: That guard names the first year after a deleted or missing waiting year, looked up before the clear, and is moved in one assignment, never disarmed in between (Codex round 37).
// 20261126 CL/MMR  SST-1005: A rebuild asked to start at a year whose next year is deleted or missing starts at the first year after the gap, as after a deleted year, so «Sæt aktivt» still carries the activated year and a failed or interrupted rebuild names a year with a card (followingOpeningBalanceRebuildStart(), Codex round 38).
// 20261126 CL/MMR  SST-1005: With no transfer possible the guard names the activated year or is not armed, and «Sæt aktivt» also carries the year before the activated year when an earlier waiting year's rebuild ended at a gap before it (Codex round 39).
// 20261126 CL/MMR  SST-1005: «Sæt aktivt» arms its guard for the activated year before the first lookup, then refines it (Codex round 40).
// 20261126 CL/MMR  SST-1005: ...and before followingOpeningBalancePrepareRows(), its first database statement (Codex round 41).
// 20261126 CL/MMR  SST-1005: A page check with no transfer possible that fails only logs it, like its shutdown path, and stores no message naming a missing year (Codex round 42).
// 20261126 CL/MMR  SST-1005: ...and one that succeeds leaves the stored message alone, as it carried nothing (Codex round 43).
// 20261126 CL/MMR  SST-1005: A rebuild or year card that stores no block clears a stored message only up to the last year it wrote, so one beyond a missing year stays (followingOpeningBalanceUnreachedFrom(), Codex round 44).
// 20261126 CL/MMR  SST-1005: ...replaced by the years it wrote: a stored message is cleared only when the rebuild wrote its target year, or the card or «Sæt aktivt» retried it, so one between two carried ranges stays too (Codex round 45).
// 20261126 CL/MMR  SST-1005: «Sæt aktivt», the page check and the year card carry every range of consecutive years after a missing or deleted year, each from its own opening balances (updateFollowingOpeningBalanceRanges(), CodeRabbit on PR #1109).
//                  A block ends only its own range, a new block in a later range never replaces a message it did not reach, a year archived during a transfer is a boundary, and MySQL tries a busy year once.
// 20261126 CL/MMR  SST-1005: A year archived during the last allowed attempt of a transfer is a boundary too, not a result to keep (Codex round 47).
// 20261204 CL/LH  Merge of master into #1199: master's engine (SST-1005) carries the opening balances, with the integration line's additions on top.
//                 A source year without a Sideskift (X) account puts its result on resultDestinationWithoutSideskift() instead of stopping (owner's decision 19 Nov 2026): placed when Opret or a card creates the year (OPENING_CARRY_PLACE), else moved by the change (OPENING_CARRY_DELTA).
//                 The carry's advisory lock stays: a direct call takes openingCarryLock() when it has a following year to write, and the callers that take it before their transaction keep doing so. The range rebuild of the page check, «Sæt aktivt» and the year card does not take it, so a page never waits for a POS close.
//                 A primo that already holds the carried value is not written again.
//                 With $throwConflict (the POS day close) a following year's rows are locked first (openingCarryLockYearRows()), and openingCarryStopReason() gives the integration line's callers the reason a walk stopped.
// 20261207 CL/LH  A source year with chart rows but no status (S) or Sideskift (X) account stops the walk: followingOpeningBalanceTransfer() returns null for noStatusAccounts as for its other blocks (Lawrence on PR #1199).
//                 It returned the zeros, and the caller wrote them into the following year's kontoplan.primo.

include_once(__DIR__ . '/ledgerYearRecalculation.php'); // recalculateLedgerYear(): a name no page declares, unlike genberegn()

/** Carry mode of updateFollowingOpeningBalances() for every caller but the creation of a year: only the change moves. */
if (!defined('OPENING_CARRY_DELTA')) define('OPENING_CARRY_DELTA', 'delta');
/** Carry mode of updateFollowingOpeningBalances() when a year is created: the result destination balances the opening. */
if (!defined('OPENING_CARRY_PLACE')) define('OPENING_CARRY_PLACE', 'place');

include_once(__DIR__ . '/stdFunc/namedLockWait.php');

if (!class_exists('OpeningCarryConflict', false)) {
	/**
	 * The opening-balance carry's lock could not be taken, or this transaction reads from a snapshot that is older than
	 * another session's carry, which it had to wait for. Nothing may be carried then: the caller rolls its transaction
	 * back and the user tries again. Only a caller that asks for it ($throwConflict) gets the exception; every other caller
	 * gets openingCarryConflictExit().
	 */
	class OpeningCarryConflict extends RuntimeException {
	}
}

if (!class_exists('OpeningCarryLockTimeout', false)) {
	/**
	 * OpeningCarryConflict on MySQL and MariaDB when another session held the carry's lock for longer than
	 * saldiNamedLockWait() waits (2 minutes). openingCarryConflictText() says so in the alert.
	 */
	class OpeningCarryLockTimeout extends OpeningCarryConflict {
	}
}

/**
 * The lock that serializes the opening-balance carry between sessions (finding p1-pos-close-R1). The carry reads balances
 * and writes absolute opening balances, so two carries that interleave overwrite each other: a POS day close carried a
 * till's 125 into the active year, and a journal posted into last year at the same time wrote the till's opening back to 0.
 *
 * It is an advisory lock that only the carry takes, per tenant database: PostgreSQL's pg_advisory_xact_lock() or
 * pg_advisory_lock() on (hashtext('saldi:opening_carry'), 0), MySQL's and MariaDB's GET_LOCK('saldi:opening_carry:' plus
 * md5 of the database name). It is not a row, because an invoice runs genberegn() inside its transaction: genberegn()
 * updates the year's kontoplan rows and then the year's grupper RA row, so a carry that held the RA rows while it waited
 * for those kontoplan rows deadlocked with the invoice. A carry that holds this lock and waits for an invoice's rows only
 * waits until the invoice commits.
 *
 * Two ways to take it:
 * - openingCarryLockBeforeTransaction(), before the caller's begin, held until openingCarryUnlock() after its commit or
 *   rollback, after the recalculations of the year that follow the commit where the caller has them (finans/bogfor.php,
 *   the year card), or the end of the request: the POS day close when it posts a sale from an earlier fiscal year, a journal
 *   (finans/bogfor.php) posted into a fiscal year that has a following year (openingCarryHasFollowingYear()), Gem on the
 *   year card and Indstillinger » Regnskabsår » Opret. The transaction then starts after any other carry has committed,
 *   and no other carry commits before it has. That matters for the POS day close, which reads one REPEATABLE READ
 *   snapshot (debitor/pos_ordre_includes/boxCountMethods/cashCountSnapshot.php), and on MySQL and MariaDB, where every
 *   transaction does: a snapshot taken before another session's carry committed would carry stale balances
 *   (p1-yearend-F4: a journal's carry wrote retained earnings -50 over a close's -100, where both made -150).
 * - openingCarryLock(), inside the transaction, which updateFollowingOpeningBalances() takes before it reads anything when
 *   it has a following year to write. It waits for nobody when the session already holds the lock, as every caller above
 *   does; it is what is left for a carry whose caller did not see a following year before its transaction (a year
 *   created in between). On READ COMMITTED (PostgreSQL's default) every statement after a wait reads what the other carry
 *   committed. A transaction that reads from a snapshot (REPEATABLE READ or SERIALIZABLE; on MySQL and MariaDB every
 *   transaction is taken to) keeps reading it after a wait, so a carry that had to wait there is refused with
 *   OpeningCarryConflict.
 *
 * On MySQL and MariaDB the lock is asked for with saldiNamedLockWait(): GET_LOCK(name, 30), asked again while another
 * session holds it, for at most 2 minutes. GET_LOCK(name, -1) waits without end on MySQL, but MariaDB answers it at once
 * with NULL and no lock, so every caller failed there on every try (p1-yearend-F3). A wait that runs out is
 * OpeningCarryLockTimeout; PostgreSQL waits for its advisory lock as long as it takes.
 *
 * A caller that does not catch OpeningCarryConflict itself (the year card and Indstillinger » Regnskabsår » Opret, and
 * finans/bogfor.php inside its carry) does not get it: openingCarryConflictExit() rolls its transaction back, says in
 * Danish that nothing was saved and to try again, and ends the request, as the database error box ends it (db_modify()).
 * The POS day close catches it ($throwConflict) and asks the clerk to approve again; finans/bogfor.php catches a refused
 * lock before its transaction and says that nothing was posted.
 *
 * The lock keeps other carries out, not a posting into the active year (a journal, an invoice's genberegn(), the close of a
 * till with sales of the active year only), which writes the active year's kontoplan rows without a carry. The POS day
 * close reads one REPEATABLE READ snapshot, so when such a posting changed a row that the close's carry or genberegn()
 * then writes, PostgreSQL refuses the close ('could not serialize access due to concurrent update'). For the close the
 * carry locks those rows first (openingCarryLockYearRows()), so that is OpeningCarryConflict and not the database error box.
 *
 * Known limits: a journal checks for a following year before its transaction. A year that Opret creates after that
 * check is carried into by the journal's own carry with openingCarryLock() inside the transaction, as above; on MySQL
 * and MariaDB that carry does not see such a year at all when it was committed after the journal's first read.
 *
 * @throws OpeningCarryConflict When the database refuses the lock (on PostgreSQL also a deadlock), or after a wait under a
 *   snapshot; OpeningCarryLockTimeout when another session held it for longer than saldiNamedLockWait() waits.
 */
function openingCarryLock() {
	global $db_type;
	$state = &openingCarryLockState();
	if ($state['held']) {
		return;
	}
	if ($db_type === 'mysql' || $db_type === 'mysqli') {
		$waited = (string) openingCarryLockQuery('select get_lock(' . openingCarryLockName() . ', 0)') !== '1';
		if ($waited) {
			openingCarryNamedLock();
		}
		// A named lock is the session's: it is held until openingCarryUnlock() or the end of the request.
		openingCarryLockHeld();
		$snapshot = true;
	} else {
		if (openingCarryLockQuery('select pg_try_advisory_xact_lock(' . openingCarryLockKey() . ')') === 't') {
			return;
		}
		openingCarryLockQuery('select pg_advisory_xact_lock(' . openingCarryLockKey() . ')');
		$waited = true;
		$snapshot = in_array(openingCarryLockQuery("select current_setting('transaction_isolation')"), array('repeatable read', 'serializable'), true);
	}
	if ($waited && $snapshot) {
		openingCarryUnlock();
		throw new OpeningCarryConflict("Another session's opening balance carry committed after this transaction's snapshot; the opening balances were not carried.");
	}
}

/**
 * The carry's lock (see openingCarryLock()) at session level, taken before the caller's transaction begins, so the
 * transaction's first read is after any other carry has committed. The caller releases it with openingCarryUnlock()
 * after its commit or rollback, or after the recalculations that follow its commit; the end of the request releases it
 * too. Taking it again in the same request does nothing.
 *
 * @param bool $throwConflict True when the caller catches OpeningCarryConflict itself (the POS day close, a journal).
 *   Otherwise a lock the database refuses ends the request with openingCarryConflictExit() (the year card, Opret).
 * @throws OpeningCarryConflict With $throwConflict, when the database refuses the lock; OpeningCarryLockTimeout when on
 *   MySQL or MariaDB another session held it for longer than saldiNamedLockWait() waits.
 */
function openingCarryLockBeforeTransaction($throwConflict = false) {
	global $db_type;
	$state = &openingCarryLockState();
	if ($state['held']) {
		return;
	}
	try {
		if ($db_type === 'mysql' || $db_type === 'mysqli') {
			openingCarryNamedLock();
		} else {
			openingCarryLockQuery('select pg_advisory_lock(' . openingCarryLockKey() . ')');
		}
	} catch (OpeningCarryConflict $e) {
		if ($throwConflict) {
			throw $e;
		}
		openingCarryConflictExit($e, "Intet er gemt: primo i de følgende regnskabsår kunne ikke låses mod samtidige opdateringer fra andre brugere. Prøv igen.");
	}
	openingCarryLockHeld();
}

/**
 * The carry's lock on MySQL and MariaDB, waited for with saldiNamedLockWait(): GET_LOCK(name, 30), asked again while
 * another session holds it, for at most 2 minutes. It does not mark the lock as held; the caller does.
 *
 * @throws OpeningCarryLockTimeout When another session held the lock through the whole wait.
 * @throws OpeningCarryConflict When the database answered NULL (or refused the statement).
 */
function openingCarryNamedLock() {
	$outcome = saldiNamedLockWait('openingCarryLockQuery', openingCarryLockName());
	if ($outcome === 'timeout') {
		throw new OpeningCarryLockTimeout('The opening balance carry could not take its lock: another session held it through the whole wait.');
	}
	if ($outcome !== 'locked') {
		throw new OpeningCarryConflict('The opening balance carry could not take its lock: GET_LOCK() answered NULL.');
	}
}

/**
 * The alert of a caller whose carry's lock or carry conflicted ($txt), with a sentence more when the lock was not given
 * within the wait (OpeningCarryLockTimeout): how long it waited, and for what.
 *
 * @param OpeningCarryConflict $e The conflict.
 * @param string $txt The caller's alert: what was not saved, and to try again.
 * @return string
 */
function openingCarryConflictText(OpeningCarryConflict $e, $txt) {
	$txt = (string) $txt;
	if ($e instanceof OpeningCarryLockTimeout) {
		$txt .= ' Der blev ventet ' . saldiNamedLockWaitText() . ' på, at en anden bruger blev færdig med at bogføre i et tidligere regnskabsår, '
			. 'godkende en kasseoptælling, gemme en åbningsbalance eller oprette et regnskabsår.';
	}
	return $txt;
}

/**
 * What a caller that does not catch OpeningCarryConflict gets, instead of an uncaught exception (a PHP fatal error and an
 * empty page): its transaction is rolled back, the lock released, the reason logged, and a Danish alert says that nothing
 * was saved and to try again (openingCarryConflictText()). Then the request ends, as the database error box ends it
 * (db_modify()). Nothing of the transaction is written.
 *
 * @param OpeningCarryConflict $e The conflict, for the log.
 * @param string $txt The alert.
 * @return never
 */
function openingCarryConflictExit(OpeningCarryConflict $e, $txt) {
	error_log('Saldi opening balance carry: ' . $e->getMessage());
	if (function_exists('transaktion')) {
		transaktion('rollback');
	}
	openingCarryUnlock();
	print "<script>alert(" . json_encode(openingCarryConflictText($e, $txt), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");</script>\n";
	exit;
}

/**
 * Whether a carry from $year has a following year to write, so a caller that posts into $year takes the carry's lock
 * before its transaction (openingCarryLockBeforeTransaction()): $year and $year + 1 both have a year row (grupper art
 * RA), as updateFollowingOpeningBalances() decides it. Posting into the newest year takes no lock.
 *
 * @param int|string $year The fiscal year (grupper art RA kodenr) posted into.
 * @return bool
 */
function openingCarryHasFollowingYear($year) {
	$year = (int) $year;
	$found = array();
	$q = db_select("select kodenr from grupper where art = 'RA'", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$found[(int) $row['kodenr']] = true;
	}
	return isset($found[$year], $found[$year + 1]);
}

/**
 * Releases the carry's lock taken by openingCarryLockBeforeTransaction() (and on MySQL and MariaDB by openingCarryLock()),
 * after the caller's commit or rollback, or after the recalculations that follow its commit (genberegn()). It is released
 * on the connection that took it, also when the page has connected again since. A transaction-level lock on PostgreSQL
 * ends with its transaction. Does nothing when the request holds no lock; when the database cannot be reached, the end
 * of the connection releases it.
 */
function openingCarryUnlock() {
	global $db_type;
	$state = &openingCarryLockState();
	if (!$state['held']) {
		return;
	}
	$link = $state['connection'];
	$state['held'] = false;
	$state['connection'] = null;
	try {
		if ($db_type === 'mysql' || $db_type === 'mysqli') {
			openingCarryLockQuery('select release_lock(' . openingCarryLockName() . ')', $link);
		} else {
			openingCarryLockQuery('select pg_advisory_unlock(' . openingCarryLockKey() . ')', $link);
		}
	} catch (OpeningCarryConflict $e) {
		// The end of the connection releases the lock.
	}
}

/**
 * Whether this request holds the carry's session-level (or MySQL named) lock, and the connection that holds it.
 *
 * @return array{held: bool, shutdown: bool, connection: mixed}
 */
function &openingCarryLockState() {
	static $state = array('held' => false, 'shutdown' => false, 'connection' => null);
	return $state;
}

/**
 * Marks the lock as held and releases it at the end of the request, should the caller not get to it. The connection that
 * took it is kept until openingCarryUnlock(): genberegn() with its posting count connects to the master database and back
 * (includes/connect.php, includes/online.php), which on MySQL and MariaDB opens a new connection to the company database,
 * and the old one, with the lock, would otherwise be closed then. A caller that holds the lock through its recalculations
 * (finans/bogfor.php, the year card) keeps it that way until it releases it.
 */
function openingCarryLockHeld() {
	global $connection;
	$state = &openingCarryLockState();
	$state['held'] = true;
	$state['connection'] = $connection;
	if (!$state['shutdown']) {
		$state['shutdown'] = true;
		register_shutdown_function('openingCarryUnlock');
	}
}

/** The PostgreSQL advisory lock's keys, per database. */
function openingCarryLockKey() {
	return "hashtext('saldi:opening_carry'), 0";
}

/** The MySQL and MariaDB lock's name: GET_LOCK() names are server-wide, so the database is part of it. */
function openingCarryLockName() {
	return "concat('saldi:opening_carry:', md5(database()))";
}

/**
 * One statement of the carry's lock on the tenant connection, without db_select()'s error box, mail and exit: the
 * callers show their own message.
 *
 * @param string $qtxt A select of one value.
 * @param mixed $link The connection; null for the page's connection now ($connection).
 * @return string|null The value.
 * @throws OpeningCarryConflict When the database refuses the statement (on PostgreSQL also a deadlock).
 */
function openingCarryLockQuery($qtxt, $link = null) {
	global $connection, $db_type;
	if ($link === null) {
		$link = $connection;
	}
	$error = '';
	$value = null;
	$result = false;
	try {
		if ($db_type === 'mysql' || $db_type === 'mysqli') {
			$result = mysqli_query($link, $qtxt);
			if ($result === false) {
				$error = mysqli_error($link);
			} elseif ($result instanceof mysqli_result) {
				$row = mysqli_fetch_row($result);
				$value = $row ? $row[0] : null;
			}
		} else {
			$result = @pg_query($link, $qtxt);
			if ($result === false) {
				$error = (string) pg_last_error($link);
			} else {
				$row = pg_fetch_row($result);
				$value = $row ? $row[0] : null;
			}
		}
	} catch (Throwable $e) { // mysqli_sql_exception where mysqli_report() makes errors throw, or a closed connection
		$result = false;
		$error = $e->getMessage();
	}
	if ($result === false) {
		throw new OpeningCarryConflict('The opening balance carry could not take its lock: ' . trim($error));
	}
	return $value === null ? null : (string) $value;
}

/**
 * For a caller that catches OpeningCarryConflict ($throwConflict, the POS day close): locks the rows that the carry and
 * genberegn() are about to write in $year, before the first write. Those are all of the year's kontoplan rows (genberegn()
 * writes every one) and then the year's grupper RA row, the tables in the order genberegn() writes them (as an invoice's
 * genberegn() does). The transaction locks no row it would not lock a moment later anyway, only a few statements earlier.
 *
 * The close reads one REPEATABLE READ snapshot. When another session changed one of these rows after it and committed (a
 * posting into the active year), PostgreSQL refuses the lock with a serialization failure, as it refused the carry's
 * write before, where db_modify() ended the close with the database error box and a mail to fejl@saldi.dk. Here it is
 * OpeningCarryConflict: the caller rolls back and the clerk approves the count again. The same for a deadlock. Only these
 * two are a conflict (SQLSTATE 40001 and 40P01; MySQL and MariaDB error 1213). Any other error is left to the statements
 * after it, as before: on PostgreSQL the lock's savepoint is rolled back, the carry goes on, and the error reaches
 * db_modify()'s error box and mail there.
 *
 * @param int|string $year The fiscal year (grupper art RA kodenr) the carry writes next.
 * @throws OpeningCarryConflict On a serialization failure or a deadlock; the caller must roll its transaction back.
 */
function openingCarryLockYearRows($year) {
	global $connection, $db_type;
	$year = (int)$year;
	$statements = array(
		"select id from kontoplan where regnskabsaar = '$year' for update",
		"select id from grupper where art = 'RA' and kodenr = '$year' for update",
	);
	if ($db_type === 'mysql' || $db_type === 'mysqli') {
		foreach ($statements as $qtxt) {
			$errno = 0;
			$error = '';
			try {
				$result = mysqli_query($connection, $qtxt);
				if ($result === false) {
					$errno = (int) mysqli_errno($connection);
					$error = mysqli_error($connection);
				} elseif ($result instanceof mysqli_result) {
					mysqli_free_result($result);
				}
			} catch (mysqli_sql_exception $e) { // where mysqli_report() makes errors throw
				$errno = (int) $e->getCode();
				$error = $e->getMessage();
			}
			if ($errno === 1213) { // ER_LOCK_DEADLOCK: InnoDB has rolled the transaction back
				throw new OpeningCarryConflict('The opening balance carry could not lock the rows of fiscal year ' . $year . ': ' . trim($error));
			}
		}
		return;
	}
	// One statement on the tenant connection: the error's SQLSTATE and text, without db_select()'s error box, mail and exit.
	$run = function ($qtxt) use ($connection) {
		if (!@pg_send_query($connection, $qtxt)) {
			return array('', (string) pg_last_error($connection));
		}
		$state = $error = '';
		while (($result = pg_get_result($connection)) !== false) {
			if (pg_result_status($result) === PGSQL_FATAL_ERROR) {
				$state = (string) pg_result_error_field($result, PGSQL_DIAG_SQLSTATE);
				$error = (string) pg_result_error($result);
			}
		}
		return array($state, $error);
	};
	if ($run('savepoint opening_carry_rows')[1] !== '') {
		return; // no transaction to lock in: the carry goes on as before
	}
	foreach ($statements as $qtxt) {
		[$state, $error] = $run($qtxt);
		if ($state === '40001' || $state === '40P01') { // serialization_failure, deadlock_detected
			throw new OpeningCarryConflict('The opening balance carry could not lock the rows of fiscal year ' . $year . ': ' . trim($error));
		}
		if ($error !== '') {
			$run('rollback to savepoint opening_carry_rows');
			return;
		}
	}
	$run('release savepoint opening_carry_rows');
}

/**
 * Whether a fiscal year's grupper art 'RA' box10 marks it as deleted. systemdata/fiscalYearInc/deleteFiscalYear.php
 * writes a Unix timestamp; years deleted before 2025-07-01 and the five-year mark in systemdata/regnskabsaar.php use
 * 'on'. Only an empty box10 is a live year, as in active_fiscal_years() (includes/std_func.php, MB-94).
 *
 * @param string|null $marker box10 of the year.
 * @return bool True for a deleted year.
 */
function followingOpeningBalanceYearDeleted($marker) {
	return trim((string)$marker) !== '';
}

/**
 * Rebuild subsequent opening balances using the transfer rules from fiscalYearInc/yearX.php.
 * The caller owns the tenant transaction. Closed years retain their status.
 * Deleted years and missing predecessors form a boundary because their source data is unavailable, and so does a year
 * archived while the rebuild runs (followingOpeningBalanceInputs()).
 * A target year that lacks the destination account for a non-zero status or result balance is also a
 * boundary, so a partially transferable year is never written; $stop then says what blocked it.
 * A zero balance has nothing to carry, so it needs no destination account.
 *
 * @param int $postedYear Fiscal year (grupper art 'RA' kodenr) whose postings or opening balances changed.
 * @param array|null $stop Receives null, or the transition that could not be written:
 * array{
 *   sourceYear: int,          Fiscal year whose closing balances could not be carried forward.
 *   targetYear: int,          Fiscal year whose opening balances were left unchanged, like all later years.
 *   accounts: int[],          Status accounts in sourceYear with a balance and no destination in targetYear.
 *   resultAccount: int,       Sideskift account in sourceYear when the result's destination is missing, else 0.
 *   resultDestination: int,   The result's «Overfør til» account that targetYear lacks, 0 when none is chosen.
 *   noResultAccount: bool,    sourceYear has a result but no Sideskift account to carry it.
 *   noStatusAccounts: bool,   targetYear has no status accounts.
 *   invalidDates: int[],      Fiscal years (sourceYear and/or targetYear) whose start or end month is not valid.
 *   failed: bool,             The rebuild stopped on an unexpected error and was rolled back (set by the callers).
 * }
 * @param int $deferredYear Receives 0, or the source year whose transfer was left for a later check because another
 *   transaction kept writing the target year (see followingOpeningBalanceTryLockYear()); nothing from there on is written.
 * @param string $mode OPENING_CARRY_DELTA (the default) or OPENING_CARRY_PLACE (only when a year is created); it applies to
 *   the first target year of a source year without a Sideskift account (see followingOpeningBalanceTransfer()).
 * @param bool $throwConflict True when the caller catches OpeningCarryConflict itself (the POS day close): each target
 *   year's rows are locked first (openingCarryLockYearRows()), so a row another session changed after the caller's
 *   snapshot is OpeningCarryConflict instead of the database error box.
 * @param bool $carryLock True (the default): with a following year to write, take openingCarryLock() first, as the
 *   journal, the POS day close, the year card's own carry and Opret expect (p1-pos-close-R1); a refused lock is
 *   OpeningCarryConflict with $throwConflict, else openingCarryConflictExit(). updateFollowingOpeningBalanceRanges()
 *   passes false: the page check runs it on any page and must never wait for a POS close, and the year card that also
 *   runs it holds the lock already (openingCarryLockBeforeTransaction()).
 * @return int[] Fiscal year numbers whose opening balances were updated.
 * @throws OpeningCarryConflict With $throwConflict; the caller rolls its transaction back.
 */
function updateFollowingOpeningBalances($postedYear, &$stop = null, &$deferredYear = null, $mode = OPENING_CARRY_DELTA, $throwConflict = false, $carryLock = true) {
	if ($mode !== OPENING_CARRY_DELTA && $mode !== OPENING_CARRY_PLACE) {
		throw new InvalidArgumentException('Unknown opening balance carry mode.');
	}
	$postedYear = (int)$postedYear;
	$stop = null;
	$deferredYear = 0;
	$years = array();
	$q = db_select("select kodenr, box1, box2, box3, box4, box10 from grupper where art = 'RA'", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$years[(int)$row['kodenr']] = $row;
	}
	if ($carryLock && isset($years[$postedYear], $years[$postedYear + 1])) {
		// A following year to write: lock first (p1-pos-close-R1), then read the years again, so nothing written comes
		// from before another session's carry.
		try {
			openingCarryLock();
		} catch (OpeningCarryConflict $e) {
			if ($throwConflict) {
				throw $e;
			}
			// A journal (finans/bogfor.php) has no handler: a deadlock or a refused lock must not end in a PHP fatal error.
			openingCarryConflictExit($e, "Bogføringen er ikke gennemført, og intet er gemt: primo i de følgende regnskabsår kunne ikke opdateres sikkert, "
				. "fordi en anden bruger samtidig bogførte i et tidligere regnskabsår, godkendte en kasseoptælling eller gemte en åbningsbalance. Bogfør igen.");
		}
		$years = array();
		$q = db_select("select kodenr, box1, box2, box3, box4, box10 from grupper where art = 'RA'", __FILE__ . ' line ' . __LINE__);
		while ($row = db_fetch_array($q)) {
			$years[(int)$row['kodenr']] = $row;
		}
	}
	$updated = array();
	$pendingYear = 0;
	for ($sourceYear = $postedYear; isset($years[$sourceYear], $years[$sourceYear + 1]); $sourceYear++) {
		$targetYear = $sourceYear + 1;
		$source = $years[$sourceYear];
		$target = $years[$targetYear];
		if (followingOpeningBalanceYearDeleted($source['box10']) || followingOpeningBalanceYearDeleted($target['box10'])) {
			break;
		}
		$blocked = followingOpeningBalanceStopShape($sourceYear, $targetYear);
		// The source year's dates select its postings and recalculateLedgerYear() reads the target year's dates,
		// so both are checked before anything is written; a target year is never left half rebuilt.
		if (followingOpeningBalanceInvalidDates($blocked, followingOpeningBalanceYearRange($source), followingOpeningBalanceYearRange($target))) {
			$stop = $blocked;
			break;
		}
		// Every attempt of this transfer is undone together when a later attempt turns out to be blocked.
		$savepoint = followingOpeningBalancesInTransaction();
		if ($savepoint) {
			db_modify('savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
		}
		if ($throwConflict) {
			// The POS day close reads one snapshot: a row a posting into this year changed after it is a conflict to approve
			// again, not the database error box (p1-pos-close-R1).
			openingCarryLockYearRows($targetYear);
		}
		// The whole target year is locked before anything is read or written, without ever waiting for it: a journal
		// posting in the target year holds its accounts one by one and may then need one this rebuild holds.
		if (!followingOpeningBalanceTryLockYear($targetYear)) {
			if ($savepoint) {
				db_modify('rollback to savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
				db_modify('release savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
			}
			// The transaction writing the target year carries it on itself or leaves it to the next check, which also
			// picks up this source year; the later years depend on this one, so they wait too.
			$deferredYear = $sourceYear;
			if (!$pendingYear) $pendingYear = $sourceYear;
			break;
		}
		// The years' dates are read again here, after the target year is locked, and are part of the inputs: a card
		// that changed the source year's dates and carried it on before this lock is calculated from (CodeRabbit).
		$inputs = followingOpeningBalanceInputs($sourceYear, $targetYear);
		for ($attempt = 1; ; $attempt++) {
			if ($inputs['archived']) {
				// Another request archived a year of this transfer after the years were looked up above: a boundary, as a
				// deleted year is there, so nothing of this transfer is kept and the target year keeps its opening balances
				// (CodeRabbit on PR #1109: both reads agreed on an archived, empty source year and wrote zeros).
				if ($savepoint) {
					db_modify('rollback to savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
					db_modify('release savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
				}
				break 2;
			}
			$blocked = followingOpeningBalanceStopShape($sourceYear, $targetYear);
			$invalid = followingOpeningBalanceInvalidDates($blocked, $inputs['sourceRange'], $inputs['targetRange']);
			// Only the first target year can be placed; every later one in the chain moves by the change only.
			$transferMode = ($mode === OPENING_CARRY_PLACE && $sourceYear === $postedYear) ? OPENING_CARRY_PLACE : OPENING_CARRY_DELTA;
			$opening = $invalid ? null : followingOpeningBalanceTransfer($inputs, $blocked, $transferMode);
			if ($opening === null) {
				// A balance has no account to land on in the target year, or a year's dates became invalid meanwhile,
				// so leave it and later years untouched.
				if ($savepoint) {
					db_modify('rollback to savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
					db_modify('release savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
				}
				$stop = $blocked;
				break 2;
			}
			foreach ($opening as $account => $amount) {
				$amount = (float)afrund($amount, 2);
				if (!in_array($account, $inputs['targetUnsettled'], true) && abs($inputs['targetPrimo'][$account] - $amount) < 0.0005) {
					continue; // every row of the account already holds it, so no write
				}
				db_modify("update kontoplan set primo = '$amount' where regnskabsaar = '$targetYear' and kontonr = '$account' and kontotype = 'S'", __FILE__ . ' line ' . __LINE__);
			}
			// A posting, another rebuild or a year card may have changed the source year or its dates since the inputs
			// were read, even back to how they were. If the inputs read now are the very ones this result was
			// calculated from, it is current: the target rows are locked, so whoever changes the source year from now
			// on carries it forward after this commits (or the next check does). Otherwise calculate again from what
			// was just read, with the dates read now.
			$current = followingOpeningBalanceInputs($sourceYear, $targetYear);
			if ($current === $inputs) {
				break;
			}
			// A year archived meanwhile is a boundary on any attempt: the next pass rolls the transfer back at its top (Codex
			// round 47: on the fifth attempt the archive was kept as a result).
			if ($attempt >= 5 && !$current['archived']) {
				// Still changing: keep this result and leave the source year waiting, so a later check rebuilds it.
				// No exception here: the journal posting in finans/bogfor.php runs this inside its own transaction.
				if (!$pendingYear) $pendingYear = $sourceYear;
				break;
			}
			$inputs = $current;
		}
		if ($savepoint) {
			db_modify('release savepoint following_opening_balance_transfer', __FILE__ . ' line ' . __LINE__);
		}
		// Avoid switching database connections while the journal transaction is active. Not genberegn(): a page's own
		// function of that name (debitor/ordreliste.php) would be called instead.
		recalculateLedgerYear($targetYear, false);
		$updated[] = $targetYear;
	}
	if ($pendingYear && !followingOpeningBalanceMarkPending($pendingYear)) {
		// The settings row comes after every kontoplan row, the order the callers take it in too. A year that cannot be
		// left waiting (MySQL: the lock for creating the row was not given) must not be lost: the caller rolls back and
		// the same work is done again (CodeRabbit). Only possible before the tenant's very first check created the row.
		throw new RuntimeException('SST-1005: fiscal year ' . $pendingYear . ' could not be left waiting for its later years');
	}
	return $updated;
}

/**
 * Note in $blocked which of the two years of a transfer has no valid start and end month.
 *
 * @param array $blocked The stop shape for this transition; invalidDates is filled in.
 * @param array|null $sourceRange followingOpeningBalanceYearRange() of the source year.
 * @param array|null $targetRange followingOpeningBalanceYearRange() of the target year.
 * @return bool True when either year's dates are invalid, so nothing of the transfer may be written.
 */
function followingOpeningBalanceInvalidDates(&$blocked, $sourceRange, $targetRange) {
	if (!$sourceRange) $blocked['invalidDates'][] = $blocked['sourceYear'];
	if (!$targetRange) $blocked['invalidDates'][] = $blocked['targetYear'];
	return (bool)$blocked['invalidDates'];
}

/**
 * The opening balances of the target year carried from the source year, by the transfer rules of
 * fiscalYearInc/yearX.php. Calculated from $inputs only, so the result belongs to exactly those inputs.
 *
 * A source year without a Sideskift (X) account, like the standard chart (importfiler/kontoplan.txt), is carried by the
 * owner's rule of 19 Nov 2026, "only the change goes forward": every status account but one is carried as above, and the
 * result lands on the target year's result destination (resultDestinationWithoutSideskift(), 6935 Årets resultat ->
 * 6940 Overført resultat on the standard chart), which is not carried but set:
 * - OPENING_CARRY_PLACE (only when a year is created): minus the sum of the target year's other status openings, so the
 *   new year opens balanced.
 * - OPENING_CARRY_DELTA (every other call): its stored opening less the change to the other status openings, so the sum of
 *   the target year's opening stays what it was. A result moved in by hand with a posting dated in the target year is not
 *   counted twice, and a year whose result was never placed stays off by it.
 * A target year without such a destination blocks a non-zero result as before; a source year without any status account
 * blocks always, as there is nothing to carry and writing its zeros would empty the target year.
 *
 * @param array $inputs The transfer's inputs, see followingOpeningBalanceInputs().
 * @param array $blocked The stop shape for this transition; the reasons are filled in when a balance cannot land.
 * @param string $mode OPENING_CARRY_DELTA or OPENING_CARRY_PLACE, for a source year without a Sideskift account.
 * @return array|null Status account => opening balance in the target year, or null when the transfer is blocked.
 */
function followingOpeningBalanceTransfer($inputs, &$blocked, $mode = OPENING_CARRY_DELTA) {
	$opening = array();
	foreach ($inputs['targetAccounts'] as $account) {
		$opening[$account] = 0;
	}
	if (!$opening) {
		$blocked['noStatusAccounts'] = true;
		return null;
	}
	$movement = $inputs['movement'];
	$profit = 0;
	$resultAccount = null;
	$sourceHasStatus = false;
	foreach ($inputs['sourceAccounts'] as $row) {
		$account = $row['kontonr'];
		$amount = isset($movement[$account]) ? $movement[$account] : 0;
		if ($row['kontotype'] === 'D') {
			$profit += afrund($row['primo'], 2) + $amount;
		} elseif ($row['kontotype'] === 'X' && $resultAccount === null) {
			$resultAccount = $row;
		} elseif ($row['kontotype'] === 'S') {
			$sourceHasStatus = true;
			$destination = (int)$row['overfor_til'];
			if (!isset($opening[$destination])) $destination = $account;
			$balance = (float)$row['primo'] + $amount;
			if (isset($opening[$destination])) {
				$opening[$destination] += $balance;
			} elseif (afrund($balance, 2) != 0) {
				$blocked['accounts'][] = $account;
			}
		}
	}
	$result = afrund($profit, 2);
	if ($resultAccount !== null) {
		$destination = (int)$resultAccount['overfor_til'];
		$account = (int)$resultAccount['kontonr'];
		$result += isset($movement[$account]) ? $movement[$account] : 0;
		if (isset($opening[$destination])) {
			$opening[$destination] += $result;
		} elseif (afrund($result, 2) != 0) {
			$blocked['resultAccount'] = $account;
			$blocked['resultDestination'] = $destination;
		}
	} elseif (!$sourceHasStatus) {
		// A source year without a chart (no Sideskift and no status account) has nothing to carry; writing its zeros would
		// empty the target year's opening (#1199, 20261119). Reported like a year without status accounts, which the POS
		// day close refuses (openingCarryStopReason(): 'year').
		$blocked['noStatusAccounts'] = true;
	} elseif (isset($opening[$inputs['resultDestination']])) {
		$destination = $inputs['resultDestination'];
		$others = 0;
		$change = 0;
		foreach ($opening as $account => $amount) {
			if ($account !== $destination) {
				$amount = (float)afrund($amount, 2);
				$others += $amount;
				$change += $amount - $inputs['targetPrimo'][$account];
			}
		}
		$opening[$destination] = ($mode === OPENING_CARRY_PLACE) ? -$others : $inputs['targetPrimo'][$destination] - $change;
	} elseif (afrund($result, 2) != 0) {
		$blocked['noResultAccount'] = true;
	}
	if ($blocked['accounts'] || $blocked['resultAccount'] || $blocked['noResultAccount'] || $blocked['noStatusAccounts']) {
		return null;
	}
	return $opening;
}

/**
 * Leave $year waiting, so the next check in a later year rebuilds the years after it. The waiting year is the settings
 * row 'openingBalancePending' (a year number, '0' when nothing waits), apart from the watermark and fingerprint in
 * 'openingBalanceSync', because a check saves those from what it read at its start and must never erase a year
 * another request left waiting meanwhile (Codex round 11). This one statement lowers it to $year or keeps a lower
 * year, so concurrent requests can only add work. It always writes the row: inside a transaction the row then stays
 * locked until that transaction commits, so syncFollowingOpeningBalances() cannot take the year away before the
 * changes it stands for are visible. When the row does not exist yet (no check has started following, or the first
 * one is still starting), it is created here with $year, see followingOpeningBalanceCreatePending(), so a year left
 * waiting is never dropped (Codex round 12).
 * Called after the rebuild's last kontoplan write; the settings rows always come last.
 *
 * @param int $year Fiscal year (kodenr).
 * @return bool True when the year is left waiting (or nothing was asked); false only when the row had to be created
 *   and the lock for that was not given (see followingOpeningBalanceCreatePending()), so the caller must not go on as
 *   if the year were registered.
 */
function followingOpeningBalanceMarkPending($year) {
	global $db_type;
	$year = (int)$year;
	if ($year < 1) {
		return true;
	}
	// Inside a transaction the row is locked by its remembered id before anything of it is read, and lowered there
	// (Codex round 32: under SERIALIZABLE a plain read first and the write after deadlocked between two rebuilds).
	$row = followingOpeningBalanceLockRow('openingBalancePending');
	if ($row) {
		followingOpeningBalanceLowerPending($year, $row['id']);
		return true;
	}
	$row = followingOpeningBalancePendingRow();
	if ($row === null) {
		// No row visible: it does not exist, or another request created it and has not committed. Under the lock in
		// followingOpeningBalanceCreatePending() the row is read again and this year inserted or lowered into it, so a
		// row that appears between a read and a write here can never skip this year (Codex round 14).
		return followingOpeningBalanceCreatePending($year);
	}
	// The row is committed and visible, so this statement finds it by its id (no row is ever deleted), also in
	// autocommit: by name it would lock every settings row it scans (Codex round 34).
	followingOpeningBalanceLowerPending($year, $row['id']);
	return true;
}

/**
 * Lower 'openingBalancePending' to $year, or keep the lower year it holds, in one statement that always writes the row
 * (see followingOpeningBalanceMarkPending()).
 *
 * @param int $year Fiscal year (kodenr), 1 or later.
 * @param int $id The row's id (followingOpeningBalanceLockRow() or followingOpeningBalancePendingRow()); 0 only when
 *   there is none to find, then by name.
 * @return void
 */
function followingOpeningBalanceLowerPending($year, $id = 0) {
	global $db_type;
	$year = (int)$year;
	$id = (int)$id;
	$type = ($db_type === 'mysql' || $db_type === 'mysqli') ? 'signed' : 'integer';
	$current = "cast(coalesce(nullif(var_value, ''), '0') as $type)";
	$qtxt = "update settings set var_value = case when $current = 0 or $current > $year then '$year' else var_value end ";
	$qtxt.= $id ? "where id = '$id'" : "where var_name = 'openingBalancePending'";
	db_modify($qtxt, __FILE__ . ' line ' . __LINE__);
}

/**
 * Create 'openingBalancePending' with $year when it does not exist, or lower it to $year when another request created
 * it meanwhile. Creating the row is serialised by an advisory lock, so there is only ever one row:
 * - inside a transaction (a rebuild that left a year waiting) the lock is pg_advisory_xact_lock and is held until that
 *   transaction commits, so a first check that starts creating the row waits until it can see this request's row;
 * - outside one (the first check, followingOpeningBalanceInitialize()) it is a session lock released right after.
 * Whoever waits for the lock holds nothing else of this feature: a rebuild only gets here after its last kontoplan
 * write, and the first check runs in autocommit. MySQL has no transaction-level advisory lock; there GET_LOCK is taken
 * and only used when MySQL gives it (1; 0 is a time-out, NULL an error). Inside a transaction it is kept until that
 * transaction ends (followingOpeningBalanceGetLock()), not released before the caller's COMMIT (Lui's pre-check), so the
 * next creator only reads once this row is committed (Codex rounds 28-29).
 *
 * @param int $year Fiscal year to leave waiting, or 0 to only create the row.
 * @return bool True when the row was created or lowered; false when MySQL did not give the lock (followingOpeningBalanceGetLock()),
 *   and then nothing was read or written (CodeRabbit).
 */
function followingOpeningBalanceCreatePending($year) {
	global $db_type;
	$year = (int)$year;
	$mysql = ($db_type === 'mysql' || $db_type === 'mysqli');
	$transaction = followingOpeningBalancesInTransaction();
	if ($mysql) {
		if (!followingOpeningBalanceGetLock('openingBalancePending')) {
			return false;
		}
	} elseif ($transaction) {
		db_select("SELECT pg_advisory_xact_lock(hashtext('openingBalancePending'), 1005)", __FILE__ . ' line ' . __LINE__);
	} else {
		db_select("SELECT pg_advisory_lock(hashtext('openingBalancePending'), 1005)", __FILE__ . ' line ' . __LINE__);
	}
	try {
		// Created only when a current read under this lock still finds no row (followingOpeningBalanceEnsureSetting()),
		// so a MySQL transaction whose snapshot predates another request's row does not add a second one (Codex round 28).
		$description = 'SST-1005: earliest fiscal year waiting for its later years to get new opening balances (0 = none)';
		followingOpeningBalanceEnsureSetting('openingBalancePending', (string)max(0, $year), $description, true);
		if ($year > 0) {
			// Written even when the row already holds this year or an earlier one: like every MarkPending, the write keeps
			// the row locked until this transaction commits, so syncFollowingOpeningBalances() cannot take the year and
			// rebuild before the changes it stands for are visible (Codex round 15). By its id where it can be read.
			$row = followingOpeningBalancePendingRow();
			followingOpeningBalanceLowerPending($year, $row ? $row['id'] : 0);
		}
	} finally {
		if ($mysql && !$transaction) {
			followingOpeningBalanceReleaseLock('openingBalancePending');
		} elseif (!$mysql && !$transaction) {
			db_select("SELECT pg_advisory_unlock(hashtext('openingBalancePending'), 1005)", __FILE__ . ' line ' . __LINE__);
		}
	}
	return true;
}

/**
 * The year left waiting in 'openingBalancePending', see followingOpeningBalanceMarkPending().
 *
 * @return int|null The fiscal year, 0 when nothing waits, or null when the row does not exist yet.
 */
function followingOpeningBalancePending() {
	$row = followingOpeningBalancePendingRow();
	return $row ? $row['year'] : null;
}

/**
 * The 'openingBalancePending' row as it is read now (a plain read), with its id, so a write to it goes by id: MySQL
 * has no index on settings.var_name, and a write by name locks every settings row it scans (Codex rounds 33-34).
 *
 * @return array{id: int, year: int}|null The row's id and year (0 when nothing waits), or null when it does not exist.
 */
function followingOpeningBalancePendingRow() {
	$r = db_fetch_array(db_select("select id, var_value from settings where var_name = 'openingBalancePending' order by id limit 1", __FILE__ . ' line ' . __LINE__));
	return $r ? array('id' => (int)$r['id'], 'year' => (int)$r['var_value']) : null;
}

/**
 * Take the waiting year for a rebuild that starts now: it is cleared only while it still holds the value read, so a
 * lower year registered meanwhile stays (and is taken on the next pass). A request that registered a year inside its
 * transaction holds the row until it commits, so the clear waits for it and the rebuild then reads what it committed.
 *
 * @param callable|null $beforeClear Called with the year read, right before the statement that clears it, so the
 *   caller's failure guard names that year if the request ends after the clear (see syncFollowingOpeningBalances()).
 * @return int The earliest waiting fiscal year that this rebuild takes on, or 0.
 */
function followingOpeningBalanceTakePending($beforeClear = null) {
	$taken = 0;
	for ($pass = 0; $pass < 3; $pass++) {
		$row = followingOpeningBalancePendingRow();
		$year = $row ? $row['year'] : 0;
		if ($year < 1 || ($taken && $year >= $taken)) {
			break;
		}
		if ($beforeClear) {
			$beforeClear($year);
		}
		// By its id: MySQL has no index on settings.var_name, and an UPDATE by name locks every settings row it scans,
		// the block row too, which a rebuild or card may hold while it waits for this one (Codex round 33).
		db_modify("update settings set var_value = '0' where id = '" . $row['id'] . "' and var_value = '$year'", __FILE__ . ' line ' . __LINE__);
		$taken = $year;
	}
	return $taken;
}

/**
 * Everything a transfer from $sourceYear to $targetYear is calculated from: the first and last date of both years,
 * the status accounts of the target year, the source year's movement per account (each posting rounded to øre, as in
 * fiscalYearInc/yearX.php) and every status, result and Sideskift account of the source year with its type, opening
 * balance and «Overfør til».
 * updateFollowingOpeningBalances() calculates a transfer from one read and compares it with a read made after the
 * transfer is written. Because it compares the very inputs the result came from, a change that is undone while the
 * transfer is calculated is noticed too, and so is an amount moved from one account to another without changing
 * any total, and a year card that changed the source year's dates (CodeRabbit). Two reads of the same data are
 * identical (===). The years' deletion marker is read with their dates: deleteFiscalYear.php deletes a year's accounts
 * and postings but keeps its dates, so without it an archive between the two reads looked like an empty source year
 * (CodeRabbit on PR #1109).
 * On PostgreSQL (read committed) the second read sees what other transactions committed meanwhile; a MySQL
 * transaction in its default repeatable read keeps seeing its own snapshot, so there the check finds nothing new.
 *
 * @param int $sourceYear Fiscal year (kontoplan.regnskabsaar) carried from.
 * @param int $targetYear Fiscal year carried into.
 * @return array{
 *   archived: bool,                        Either year is deleted (box10, see followingOpeningBalanceYearDeleted()).
 *   sourceRange: array{0: string, 1: string}|null, First and last date of the source year, null when invalid
 *                                          (see followingOpeningBalanceYearRange()); then no movement is read.
 *   targetRange: array{0: string, 1: string}|null, The same for the target year, whose dates recalculateLedgerYear() reads.
 *   targetAccounts: int[],                 Status accounts of the target year, in account order.
 *   targetPrimo: array<int, float>,        Their stored opening balances (primo, rounded to øre), for the delta rule.
 *   targetUnsettled: int[],                Those of them with a NULL primo, a third decimal or rows that differ, which are
 *                                          always written.
 *   resultDestination: int,                resultDestinationWithoutSideskift() of the target year when the source year
 *                                          has no Sideskift (X) account, else 0.
 *   movement: array<int, float>,           Source year movement per account in account order, in øre.
 *   sourceAccounts: array<int, array{kontonr: int, kontotype: string, primo: string, overfor_til: string|null}>,
 * }
 */
function followingOpeningBalanceInputs($sourceYear, $targetYear) {
	$sourceYear = (int)$sourceYear;
	$targetYear = (int)$targetYear;
	$inputs = array('archived' => false, 'sourceRange' => null, 'targetRange' => null, 'targetAccounts' => array(), 'targetPrimo' => array(), 'targetUnsettled' => array(), 'resultDestination' => 0, 'movement' => array(), 'sourceAccounts' => array());
	$q = db_select("select kodenr, box1, box2, box3, box4, box10 from grupper where art = 'RA' and kodenr in ('$sourceYear', '$targetYear')", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$inputs[(int)$row['kodenr'] === $sourceYear ? 'sourceRange' : 'targetRange'] = followingOpeningBalanceYearRange($row);
		if (followingOpeningBalanceYearDeleted($row['box10'])) {
			$inputs['archived'] = true;
		}
	}
	$q = db_select("select kontonr, primo from kontoplan where regnskabsaar = '$targetYear' and kontotype = 'S' order by kontonr, id", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$account = (int)$row['kontonr'];
		$primo = (float)afrund($row['primo'], 2);
		if (!isset($inputs['targetPrimo'][$account])) {
			$inputs['targetAccounts'][] = $account;
		}
		// Written whatever the carry gives: a NULL primo, one with a third decimal (primo keeps three, the carry two), or
		// an account whose rows differ.
		$unsettled = $row['primo'] === null || trim((string)$row['primo']) === '' || abs((float)$row['primo'] - $primo) >= 0.0005
			|| (isset($inputs['targetPrimo'][$account]) && abs($inputs['targetPrimo'][$account] - $primo) >= 0.0005);
		if ($unsettled && !in_array($account, $inputs['targetUnsettled'], true)) {
			$inputs['targetUnsettled'][] = $account;
		}
		$inputs['targetPrimo'][$account] = $primo;
	}
	if ($inputs['sourceRange']) {
		list($start, $end) = $inputs['sourceRange'];
		$q = db_select("select kontonr, debet, kredit from transaktioner where transdate >= '$start' and transdate <= '$end'", __FILE__ . ' line ' . __LINE__);
		while ($row = db_fetch_array($q)) {
			$account = (int)$row['kontonr'];
			if (!isset($inputs['movement'][$account])) $inputs['movement'][$account] = 0;
			$inputs['movement'][$account] += afrund($row['debet'] - $row['kredit'], 2);
		}
	}
	// Every posting is rounded to øre, so the sum is a whole number of øre; rounding it once more only drops the
	// floating point noise of the order the rows came in, so two reads of the same postings compare equal.
	foreach ($inputs['movement'] as $account => $amount) {
		$inputs['movement'][$account] = afrund($amount, 2);
	}
	ksort($inputs['movement']);
	$qtxt = "select kontonr, kontotype, primo, overfor_til from kontoplan ";
	$qtxt.= "where regnskabsaar = '$sourceYear' and kontotype in ('S', 'D', 'X') order by kontonr, id";
	$q = db_select($qtxt, __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$inputs['sourceAccounts'][] = array(
			'kontonr' => (int)$row['kontonr'],
			'kontotype' => $row['kontotype'],
			'primo' => $row['primo'],
			'overfor_til' => $row['overfor_til'],
		);
	}
	if (!in_array('X', array_column($inputs['sourceAccounts'], 'kontotype'), true)) {
		$inputs['resultDestination'] = resultDestinationWithoutSideskift($targetYear);
	}
	return $inputs;
}

/**
 * Lock every kontoplan row of $year before a rebuild reads or writes it, without ever waiting for a row another
 * transaction holds. A journal posting (finans/bogfor.php) or an order (saldo per account) locks the accounts of its
 * year one at a time, in the order of its lines, so a rebuild that waited for one of them while holding another could
 * deadlock with it (Codex round 10: the journal holds 2000, the rebuild holds 1000 and waits for 2000, the journal
 * then needs 1000). Here the rows that are free are locked with SKIP LOCKED; when any row was busy, the partial lock
 * is undone at once and tried again shortly. While the rebuild holds the whole year, recalculateLedgerYear() and the writes need
 * no further row of it, so the rebuild itself never waits for a kontoplan row.
 * Outside a transaction a lock would end with the statement, so nothing is locked and true is returned, as before.
 * MySQL 8 and MariaDB 10.6 have SKIP LOCKED too and lock the same way (Lui's pre-check), but they try only once:
 * InnoDB keeps the row locks of a statement rolled back to a savepoint until the transaction ends, so a retry would hold
 * the rows it got while it waits for the rest, and the journal that holds the rest could wait for them (CodeRabbit on
 * PR #1109). The year is then left for the next check at once, and the rows stay locked only until the caller's
 * transaction ends. An older MySQL server keeps the plain lock that waits, and its deadlock detection then rolls one
 * transaction back.
 *
 * @param int $year Fiscal year (kontoplan.regnskabsaar).
 * @param int $attempts How many times to try on PostgreSQL (MySQL: once); between tries the rebuild sleeps 0.1 second.
 * @return bool True when every row of the year is locked by this transaction; false when another transaction kept
 *   at least one of them for all the attempts. On PostgreSQL nothing of the year is locked then; on MySQL the rows the
 *   one try got stay locked until the caller's transaction ends.
 */
function followingOpeningBalanceTryLockYear($year, $attempts = 30) {
	global $db_type;
	$year = (int)$year;
	if (!followingOpeningBalancesInTransaction()) {
		return true;
	}
	if ($db_type === 'mysql' || $db_type === 'mysqli') {
		if (!followingOpeningBalanceSkipLocked()) {
			db_select("select id from kontoplan where regnskabsaar = '$year' for update", __FILE__ . ' line ' . __LINE__);
			return true;
		}
		// A rollback to the savepoint below does not release InnoDB's row locks, so a retry never gets rid of them.
		$attempts = 1;
	}
	for ($attempt = 1; $attempt <= $attempts; $attempt++) {
		db_modify('savepoint following_opening_balance_lock', __FILE__ . ' line ' . __LINE__);
		$locked = 0;
		$q = db_select("select id from kontoplan where regnskabsaar = '$year' for update skip locked", __FILE__ . ' line ' . __LINE__);
		while (db_fetch_array($q)) {
			$locked++;
		}
		// Counted after the lock: a row this transaction could not lock is still counted here.
		$r = db_fetch_array(db_select("select count(*) as antal from kontoplan where regnskabsaar = '$year'", __FILE__ . ' line ' . __LINE__));
		if ($locked >= (int)$r['antal']) {
			db_modify('release savepoint following_opening_balance_lock', __FILE__ . ' line ' . __LINE__);
			return true;
		}
		// Rolling back to the savepoint releases the rows locked in this attempt, so nothing is held while waiting.
		db_modify('rollback to savepoint following_opening_balance_lock', __FILE__ . ' line ' . __LINE__);
		db_modify('release savepoint following_opening_balance_lock', __FILE__ . ' line ' . __LINE__);
		if ($attempt < $attempts) {
			usleep(100000);
		}
	}
	return false;
}

/**
 * Whether the database server knows SELECT ... FOR UPDATE SKIP LOCKED: PostgreSQL always (9.5 and later), MySQL from
 * 8.0.1 and MariaDB from 10.6. Asked once per request.
 *
 * @return bool True when followingOpeningBalanceTryLockYear() can lock without waiting.
 */
function followingOpeningBalanceSkipLocked() {
	global $db_type;
	static $supported = null;
	if ($db_type !== 'mysql' && $db_type !== 'mysqli') {
		return true;
	}
	if ($supported === null) {
		$r = db_fetch_array(db_select("select version() as version", __FILE__ . ' line ' . __LINE__));
		$supported = followingOpeningBalanceVersionSkipsLocked($r ? (string)$r['version'] : '');
	}
	return $supported;
}

/**
 * Whether a MySQL or MariaDB server of this version() knows SKIP LOCKED.
 *
 * @param string $version version(), e.g. '8.0.36' or '10.11.14-MariaDB-0ubuntu0.24.04.1'.
 * @return bool True for MySQL 8.0.1 or later and MariaDB 10.6 or later.
 */
function followingOpeningBalanceVersionSkipsLocked($version) {
	if (!preg_match('/^(\d+\.\d+\.\d+)/', (string)$version, $m)) {
		return false;
	}
	return stripos((string)$version, 'mariadb') !== false ? version_compare($m[1], '10.6.0', '>=') : version_compare($m[1], '8.0.1', '>=');
}

/**
 * The year card's «Overfør til» choices on the accounts of the year before $year, written before the card locks
 * $year itself (systemdata/regnskabskort.php). A journal posting in the year before holds its accounts there and
 * then carries that year into $year (finans/bogfor.php), so a card that held $year while it waited for those
 * accounts would deadlock with it. Only choices that change are written, so a card saved with its choices as they
 * were never waits for the year before. The card does the same as before for $year, and for the year before when
 * $year is new (no other transaction can see a new year's rows yet).
 *
 * @param int $year The fiscal year whose card is saved.
 * @param array $accounts The card's kontonr per row.
 * @param array $destinations The card's «Overfør til» per row; a row without one is left alone, like the card does.
 * @param int $rows The card's highest row number (kontoantal).
 * @return void
 */
function followingOpeningBalanceSaveLastYearChoices($year, $accounts, $destinations, $rows) {
	$year = (int)$year;
	$lastYear = $year - 1;
	if ($lastYear < 1) {
		return;
	}
	// The card writes the choices only for an existing year after a year that is not deleted.
	$r = db_fetch_array(db_select("select box10 from grupper where art = 'RA' and kodenr = '$lastYear'", __FILE__ . ' line ' . __LINE__));
	if (($r && followingOpeningBalanceYearDeleted($r['box10'])) || !db_fetch_array(db_select("select id from kontoplan where regnskabsaar = '$year' limit 1", __FILE__ . ' line ' . __LINE__))) {
		return;
	}
	for ($x = 0; $x <= (int)$rows; $x++) {
		$destination = isset($destinations[$x]) ? (int)$destinations[$x] : 0;
		$account = isset($accounts[$x]) ? (int)$accounts[$x] : 0;
		if ($destination) {
			$qtxt = "update kontoplan set overfor_til = '$destination' where kontonr = '$account' and regnskabsaar = '$lastYear' ";
			$qtxt.= "and coalesce(overfor_til, 0) <> '$destination'";
			db_modify($qtxt, __FILE__ . ' line ' . __LINE__);
		}
	}
}

/**
 * Bring the later years' opening balances up to date with postings that reached an earlier year, on any
 * posting path (invoices, purchases, POS, payments, settlement, stock, currency, journals, API).
 * Runs once per request from includes/online.php, so it must stay cheap: normally one indexed query.
 * Postings in the newest year need nothing. Postings in an earlier year are remembered, and the rebuild
 * waits until a session in a later year opens a page, so a shop that keeps selling in the old year is not
 * slowed down by a rebuild after every sale. It is the automatic version of Gem/opdatér on the year card.
 *
 * @param int $activeYear The session's fiscal year (online.regnskabsaar).
 * @return array|null The transition that could not be written (see updateFollowingOpeningBalances()), or null.
 */
function refreshFollowingOpeningBalances($activeYear) {
	static $checked = false;
	if ($checked || (int)$activeYear < 1 || followingOpeningBalancesInTransaction()) {
		return null;
	}
	$checked = true;
	return checkFollowingOpeningBalances($activeYear);
}

/**
 * The check behind refreshFollowingOpeningBalances(), without its once-per-request guard.
 *
 * @param int $activeYear The session's fiscal year (online.regnskabsaar).
 * @return array|null The transition that could not be written (see updateFollowingOpeningBalances()), or null.
 */
function checkFollowingOpeningBalances($activeYear) {
	$activeYear = (int)$activeYear;
	if ($activeYear < 1 || followingOpeningBalancesInTransaction()) {
		return null;
	}
	$qtxt = "select (select max(id) from transaktioner) as max_id, ";
	$qtxt.= "(select var_value from settings where var_name = 'openingBalanceSync' order by id limit 1) as state, ";
	$qtxt.= "(select var_value from settings where var_name = 'openingBalancePending' order by id limit 1) as pending, ";
	// The rows' ids for a transaction later in this request, such as a kassekladde posting (followingOpeningBalanceLockRow()).
	$qtxt.= "(select id from settings where var_name = 'openingBalancePending' order by id limit 1) as pending_id, ";
	$qtxt.= "(select id from settings where var_name = 'openingBalanceStop' order by id limit 1) as stop_id";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . ' line ' . __LINE__));
	if (!$r) {
		return null;
	}
	followingOpeningBalanceRememberRows(array('openingBalancePending' => (int)$r['pending_id'], 'openingBalanceStop' => (int)$r['stop_id']));
	$state = ($r['state'] === null || $r['state'] === '') ? null : followingOpeningBalanceStateParts($r['state']);
	$pending = $r['pending'] === null ? null : (int)$r['pending'];
	$found = 0;
	if ($state === null || $state['fingerprint'] === null || $pending === null) {
		$initial = followingOpeningBalanceInitialize();
		if ($initial === null) {
			return null;
		}
		list($state, $maxId, $changed) = $initial;
		$pending = (int)followingOpeningBalancePending();
	} else {
		$maxId = (int)$r['max_id'];
		$changed = false;
		if (time() - $state['fingerprintAt'] >= 600) {
			// Postings that commit after a check with lower ids than it saw, and deleted postings, show up here.
			$fingerprint = followingOpeningBalanceFingerprint();
			$year = followingOpeningBalanceFingerprintChange($state['fingerprint'], $fingerprint);
			if ($year) $found = $year;
			$state['fingerprint'] = $fingerprint;
			$state['fingerprintAt'] = time();
			$changed = true;
		}
	}
	if ($state['pendingYear'] > 0) {
		// A state of an earlier test build still holds a waiting year. It is lowered into the row of its own like any
		// other finding, also when another request created that row first, and only then is the state saved without it.
		if (!$found || $state['pendingYear'] < $found) $found = $state['pendingYear'];
		$changed = true;
	}
	if ($maxId > $state['lastId']) {
		$year = followingOpeningBalancePostedYear($state['lastId'], $maxId);
		if ($year && (!$found || $year < $found)) $found = $year;
		$state['lastId'] = $maxId;
		$changed = true;
	}
	if ($found) {
		// Registered before the watermark and fingerprint that cover it are saved, and only ever lowering the row. When
		// it cannot be registered (MySQL lock not given), neither is saved, so the next page finds it again.
		if (!followingOpeningBalanceMarkPending($found)) {
			return null;
		}
		$pending = (int)followingOpeningBalancePending();
	}
	if ($changed) {
		// Another check may save its own watermark and fingerprint over these; the waiting year is not in this row.
		saveFollowingOpeningBalanceState($state);
	}
	if (!$pending || $activeYear <= $pending) {
		return null;
	}
	// A waiting year that was deleted meanwhile, or whose next year is deleted or missing, has nothing left to carry; the
	// rebuild starts at the first year after it, and only once a session is in a year later than that one (Codex round 38).
	$start = followingOpeningBalanceRebuildStart($pending);
	if ($activeYear <= ($start ? $start : followingOpeningBalanceFirstLiveYear($pending))) {
		return null;
	}
	return syncFollowingOpeningBalances($pending);
}

/**
 * The first fiscal year from $year on that exists and is not deleted. Years are deleted oldest first
 * (systemdata/fiscalYearInc/deleteFiscalYear.php), and the first year after a deleted year keeps opening balances of its
 * own, so a rebuild asked to start at a deleted or missing year starts there instead. Without it the rebuild stopped at
 * the deleted year at once, while the waiting year it took also stood for later work the check had lowered into it, so
 * the years after it stayed behind and nothing was left waiting (CodeRabbit on PR #1109).
 *
 * @param int $year Fiscal year (grupper art 'RA' kodenr).
 * @return int That year, or the first live year after it, or $year when there is none.
 */
function followingOpeningBalanceFirstLiveYear($year) {
	$year = (int)$year;
	$q = db_select("select kodenr, box10 from grupper where art = 'RA' and kodenr >= '$year' order by kodenr", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		if (!followingOpeningBalanceYearDeleted($row['box10'])) {
			return (int)$row['kodenr'];
		}
	}
	return $year;
}

/**
 * The year a rebuild asked to start at $year really starts from: the first year from $year on that is not deleted and
 * whose next year exists and is not deleted, or 0 when there is no such year, so no transfer is possible from $year on
 * (Codex round 39). A year before a deleted or missing year has nothing to carry into (the
 * gap is a boundary, see updateFollowingOpeningBalances()), and the first year after the gap keeps opening balances of
 * its own, so the work from $year on goes on from there, as after a deleted year (followingOpeningBalanceFirstLiveYear()).
 * Without it, with year 8 waiting and year 9 missing, «Sæt aktivt» on year 11 carried nothing at all, and a request
 * that failed asked for Gem/opdatér on year 9, which has no card (Codex round 38). A failed rebuild names this year,
 * so its message asks for Gem/opdatér on the year after it, which has a card (systemdata/regnskabsaar.php), and that
 * save rebuilds from here.
 *
 * @param int $year Fiscal year (grupper art 'RA' kodenr).
 * @return int That year, or 0 when no year from $year on has a next year to carry into.
 */
function followingOpeningBalanceRebuildStart($year) {
	$year = (int)$year;
	$previous = 0;
	$q = db_select("select kodenr, box10 from grupper where art = 'RA' and kodenr >= '$year' order by kodenr", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$kodenr = (int)$row['kodenr'];
		$live = !followingOpeningBalanceYearDeleted($row['box10']);
		if ($live && $previous && $kodenr === $previous + 1) {
			return $previous;
		}
		$previous = $live ? $kodenr : 0;
	}
	return 0;
}

/**
 * updateFollowingOpeningBalances() over every range of consecutive live years from $fromYear on, for «Sæt aktivt», the
 * page check and the year card. A missing or deleted year ends a range and nothing is carried across it: the first year
 * after it keeps its own opening balances and carries them on (followingOpeningBalanceRebuildStart()). A block ends only
 * its own range, whose later years depend on it; the ranges after it are carried all the same. So the work of every
 * range is done before the waiting year that stood for it is gone, and Gem/opdatér on any year the message names
 * redoes every range after it (CodeRabbit on PR #1109: with years 8, 9, 11 and 12, a page check that took year 8
 * carried year 9 only, so a posting in year 11 found by the same check never reached year 12, and a failed «Sæt
 * aktivt» on year 12 asked for Gem/opdatér on year 9, which did not reach year 12 either). A transfer left for the next
 * check ends the rebuild: the year it leaves waiting covers the later ranges too.
 *
 * @param int $fromYear Fiscal year to start from; a deleted or missing year, or one with no next year, starts at the
 *   first year after it with a next year.
 * @param array|null $stop Receives null, or the first transition that could not be written (see
 *   updateFollowingOpeningBalances()); the stored message shows one transition at a time, the earliest.
 * @param int $deferredYear Receives 0, or the source year whose transfer was left for a later check.
 * @return int[] Fiscal year numbers whose opening balances were updated.
 */
function updateFollowingOpeningBalanceRanges($fromYear, &$stop = null, &$deferredYear = null) {
	$stop = null;
	$deferredYear = 0;
	$updated = array();
	$start = followingOpeningBalanceRebuildStart(max(1, (int)$fromYear));
	while ($start > 0) {
		$rangeStop = null;
		$written = updateFollowingOpeningBalances($start, $rangeStop, $deferredYear, OPENING_CARRY_DELTA, false, false);
		$updated = array_merge($updated, $written);
		if ($deferredYear) {
			break;
		}
		if ($rangeStop) {
			if (!$stop) $stop = $rangeStop;
			// The years after the blocked one in this range are carried from it, so the next range starts after a gap.
			$start = followingOpeningBalanceNextRangeStart((int)$rangeStop['targetYear']);
		} else {
			// The range ended at a missing or deleted year after the last year it wrote (or after its start, when that was
			// archived meanwhile); the next range starts after it.
			$start = followingOpeningBalanceRebuildStart(($written ? max($written) : $start) + 1);
		}
	}
	return $updated;
}

/**
 * Where the range after the one $year is in starts: after the first missing or deleted year that follows $year, the
 * first year with a next year to carry into (followingOpeningBalanceRebuildStart()).
 *
 * @param int $year Fiscal year (grupper art 'RA' kodenr).
 * @return int That year, or 0 when there is none.
 */
function followingOpeningBalanceNextRangeStart($year) {
	$year = (int)$year;
	$previous = $year;
	$gap = 0;
	$q = db_select("select kodenr, box10 from grupper where art = 'RA' and kodenr > '$year' order by kodenr", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		if (!$gap && ((int)$row['kodenr'] !== $previous + 1 || followingOpeningBalanceYearDeleted($row['box10']))) {
			$gap = $previous + 1;
		}
		$previous = (int)$row['kodenr'];
	}
	return $gap ? followingOpeningBalanceRebuildStart($gap) : 0;
}

/**
 * Start following postings, one check at a time. Under a lock the state is read again: a state that another check
 * stored meanwhile is used as it is and never replaced, so postings that committed after that check started
 * following are compared against its baseline. Otherwise the fingerprint is taken first and the watermark (max id)
 * read after it: a posting that commits in between is missing from the baseline, so the next fingerprint finds it
 * even though its id is below the watermark. Both are stored together. Postings before that are history, which
 * «Sæt aktivt» brings up to date.
 *
 * @return array|null array{0: array, 1: int, 2: bool}: the state to continue from (see
 *   followingOpeningBalanceStateParts()), max(id) read now and whether the state still has to be saved (also after
 *   storing the very first state, so a year already left waiting is rebuilt); or null when another check is starting
 *   right now or MySQL did not give the lock for creating the 'openingBalancePending' row (the next page continues).
 *   That row is created here when it is missing.
 */
function followingOpeningBalanceInitialize() {
	if (!followingOpeningBalanceInitLock(true)) {
		return null;
	}
	try {
		$r = db_fetch_array(db_select("select var_value from settings where var_name = 'openingBalanceSync' order by id limit 1", __FILE__ . ' line ' . __LINE__));
		$state = ($r && $r['var_value'] !== null && $r['var_value'] !== '') ? followingOpeningBalanceStateParts($r['var_value']) : null;
		if ($state === null || $state['fingerprint'] === null) {
			$fingerprint = followingOpeningBalanceFingerprint();
		}
		$row = db_fetch_array(db_select("select max(id) as max_id from transaktioner", __FILE__ . ' line ' . __LINE__));
		$maxId = (int)$row['max_id'];
		// A state from an earlier test build kept the waiting year in its JSON; it moves to the row of its own before
		// any state without it is saved, also when the row exists already, so a request that ends in between cannot
		// lose it (CodeRabbit). Lowering is safe to repeat. A request that left a year waiting meanwhile may create the
		// row first; its year is kept (lowered at most).
		$legacyYear = $state === null ? 0 : (int)$state['pendingYear'];
		if ($legacyYear > 0) {
			$registered = followingOpeningBalanceMarkPending($legacyYear);
		} else {
			$registered = followingOpeningBalancePending() !== null || followingOpeningBalanceCreatePending(0);
		}
		if (!$registered) {
			// MySQL did not give the lock for creating the row: nothing is saved, and the next page tries again.
			return null;
		}
		// The block row too, here in autocommit, so a later transaction never has to create it (Codex round 31).
		followingOpeningBalanceEnsureSetting('openingBalanceStop', '', 'SST-1005: fiscal year transition whose opening balances could not be updated automatically');
		followingOpeningBalanceRememberRows();
		if ($state === null) {
			$state = array('lastId' => $maxId, 'pendingYear' => 0, 'fingerprintAt' => time(), 'fingerprint' => $fingerprint);
			saveFollowingOpeningBalanceState($state);
			// A year a card or journal left waiting before this first check is rebuilt by it (Codex round 12).
			return array($state, $maxId, false);
		}
		if ($state['fingerprint'] === null) {
			// A state from before the fingerprint keeps its watermark and waiting year, and gets its first fingerprint now.
			$state['fingerprint'] = $fingerprint;
			$state['fingerprintAt'] = time();
			saveFollowingOpeningBalanceState($state);
		}
		return array($state, $maxId, false);
	} finally {
		followingOpeningBalanceInitLock(false);
	}
}

/**
 * Take, without waiting, or release the lock under which a tenant's first state is created.
 *
 * @param bool $take True to take it, false to release it.
 * @return bool True when the lock was taken or released.
 */
function followingOpeningBalanceInitLock($take) {
	global $db_type;
	if ($db_type == 'mysql' || $db_type == 'mysqli') {
		// GET_LOCK names are server-wide, so the database is part of the name.
		$name = "CONCAT('saldi:openingBalanceSync:', MD5(DATABASE()))";
		$qtxt = $take ? "SELECT GET_LOCK($name, 0) AS locked" : "SELECT RELEASE_LOCK($name) AS locked";
	} else {
		$qtxt = $take ? "SELECT pg_try_advisory_lock(hashtext('openingBalanceSync'), 1005) AS locked" : "SELECT pg_advisory_unlock(hashtext('openingBalanceSync'), 1005) AS locked";
	}
	$r = db_fetch_array(db_select($qtxt, __FILE__ . ' line ' . __LINE__));
	return $r && in_array((string)$r['locked'], array('1', 't', 'true'), true);
}

/**
 * Rebuild the opening balances of the years after $fromYear in a transaction of its own, like pressing
 * Gem/opdatér on each of them, and remember a blocked transition so systemdata/regnskabsaar.php can show it.
 * A rebuild that is already waiting for an earlier year (refreshFollowingOpeningBalances()) starts there instead.
 * With $year («Sæt aktivt» on that year), $year is carried forward from itself when it has no usable year before it.
 *
 * @param int $fromYear Fiscal year whose closing balances are carried into the later years (0 = none).
 * @param int $year The fiscal year being activated, or 0.
 * @return array|null The transition that could not be written (see updateFollowingOpeningBalances()), or null.
 */
function syncFollowingOpeningBalances($fromYear, $year = 0) {
	$fromYear = (int)$fromYear;
	$year = (int)$year;
	if (($fromYear < 1 && $year < 1) || followingOpeningBalancesInTransaction()) {
		return null;
	}
	include_once(__DIR__ . '/std_func.php');
	// The rebuild runs in a page request: a failed statement there ends the request (db_modify() shows the error box and
	// exits), so the catch below never runs. The guard then rolls back and stores the same message on shutdown. It is
	// armed before the waiting year is taken, so a request that ends between taking it and the rebuild (a time-out in
	// the lookups below) still leaves the message instead of losing the work without a word (CodeRabbit).
	// The message asks for Gem/opdatér on the year after the source it names, so that year must have a card: the source
	// is where the rebuild from a year really starts (followingOpeningBalanceRebuildStart()). When no transfer is possible
	// from there on, «Sæt aktivt» names the activated year itself, whose card carries into it, and a page check has
	// nothing to name, so it arms no guard until a year with a transfer is taken (Codex round 39).
	$guardSource = function ($from) use ($year) {
		$start = followingOpeningBalanceRebuildStart($from);
		return $start ? $start : ($year > 0 ? $year - 1 : null);
	};
	// A guard another caller armed stays as it is (see followingOpeningBalanceFailureGuard()). Ours is armed once and
	// from then on moved in one assignment, never disarmed in between (Codex round 37).
	$foreignGuard = !empty($GLOBALS['followingOpeningBalanceFailure']);
	$guarded = false;
	$armGuard = function ($source, $checked) use (&$guarded, $foreignGuard) {
		if ($foreignGuard || $source === null) {
			return;
		}
		if ($guarded) {
			followingOpeningBalanceFailureGuardMove($source, $checked);
		} else {
			$guarded = followingOpeningBalanceFailureGuard($source, $checked);
		}
	};
	// «Sæt aktivt» has the year switched already (includes/settings/rowHooks.php), so its guard names the activated year
	// before the first database statement (the rows below, then the lookups), and is refined from there; a request that
	// ends in any of them still leaves the message (Codex rounds 40-41). A page check has nothing taken yet, so it waits
	// for the lookup.
	if ($year > 0) {
		$armGuard($year - 1, $fromYear > 0 ? $fromYear : $year);
	}
	// The rows it writes exist before its transaction begins (Codex round 31).
	followingOpeningBalancePrepareRows();
	$armGuard($guardSource($fromYear), $fromYear > 0 ? $fromYear : $year);
	// Taken before the rebuild, so a failing rebuild is not retried on every page. A year registered after this is
	// left for the next check. Before each clear the guard is moved to the year being taken when that is earlier, so a
	// request that ends right after the clear names the year the user must start again from: with year 8 waiting and
	// «Sæt aktivt» on year 11, the message asks for Gem/opdatér on year 9, not 11 (CodeRabbit on PR #1109). The guard
	// names the year the rebuild really starts from, looked up before the clear as below
	// (followingOpeningBalanceRebuildStart()): with year 9 deleted or missing (year 8 deleted or not), the message asks
	// for Gem/opdatér on year 11, which has a card and rebuilds from year 10, not on year 9, which has none. A request
	// that ends during the lookup has cleared nothing, so the year still waits. The year as taken stays the year checked
	// from, as below (Codex rounds 37-38).
	$beforeClear = function ($taken) use ($armGuard, $guardSource, $fromYear) {
		if ($fromYear < 1 || $taken < $fromYear) {
			$armGuard($guardSource($taken), $taken);
		}
	};
	$pending = followingOpeningBalanceTakePending($beforeClear);
	if ($pending) {
		$fromYear = $fromYear > 0 ? min($fromYear, $pending) : $pending;
	}
	$checkedFrom = $fromYear;
	// Now the years are known, the message the guard would store names them.
	$failedSource = $guardSource($checkedFrom);
	$armGuard($failedSource, $checkedFrom);
	// A deleted year cannot be carried from, nor a year whose next year is deleted or missing; the first year after
	// them carries its own opening balances on (Codex round 38). With no transfer at all, as before.
	$start = followingOpeningBalanceRebuildStart($fromYear);
	$fromYear = $start ? $start : followingOpeningBalanceFirstLiveYear($fromYear);
	// A page check with no transfer possible has no card to name and carries nothing: a failure is then logged, and no
	// message is stored, replaced or cleared (Codex rounds 42-43).
	$noTransfer = $failedSource === null;
	$stop = null;
	$deferredYear = 0;
	$updated = array();
	$savesStop = followingOpeningBalanceSavesStop(true);
	transaktion('begin');
	try {
		// Every range from there on, so the activated year is carried too, from the year before it or, after a missing or
		// deleted year, from itself (Codex rounds 38-39).
		$updated = updateFollowingOpeningBalanceRanges($fromYear, $stop, $deferredYear);
	} catch (Throwable $e) {
		followingOpeningBalanceSavesStop($savesStop);
		// Nothing of the rebuild is kept, and the stored message tells the user to retry with Gem/opdatér.
		transaktion('rollback');
		followingOpeningBalanceReleaseLocks();
		error_log('SST-1005: opening balances after fiscal year ' . $fromYear . ' not updated: ' . $e->getMessage());
		if ($noTransfer) {
			if ($guarded) followingOpeningBalanceFailureGuard(null);
			return null;
		}
		$stop = followingOpeningBalanceStopShape($failedSource, $failedSource + 1);
		$stop['failed'] = true;
		saveFollowingOpeningBalanceStop($stop, $checkedFrom);
		if ($guarded) followingOpeningBalanceFailureGuard(null);
		return $stop;
	}
	// A transfer left for the next check did not reach a blocked transition stored at or after it, so that stays. A page
	// check that had nothing to carry reached nothing either, so the stored message stays too (Codex round 43), and so
	// does one into a year the rebuild did not write, such as beyond a missing year (Codex rounds 44-45). «Sæt aktivt»
	// is the retry its own message asks for, so the activated year counts as reached.
	if (!$noTransfer) {
		saveFollowingOpeningBalanceStop($stop, $checkedFrom, $deferredYear, $year > 0 ? array_merge($updated, array($year)) : $updated);
	}
	followingOpeningBalanceSavesStop($savesStop);
	if (followingOpeningBalanceCommit() && $guarded) followingOpeningBalanceFailureGuard(null);
	return $stop;
}

/**
 * Commit the transaction a rebuild or the year card began, and say whether it was committed. transaktion()
 * (includes/db_query.php) does not report a COMMIT that the database refuses (a deferred constraint or trigger, a
 * serialization failure), and the transaction is then rolled back. Sent through db_modify() instead, a refused COMMIT
 * is reported like any failed statement: in a page request the error box and exit, after which the guard that is
 * still armed stores the 'failed' message on shutdown (Codex round 23). As a webservice db_modify() returns the error
 * instead; then this returns false and the caller leaves the guard armed, so the message is stored when the request
 * ends. The nesting count transaktion() keeps is lowered as transaktion('commit') does.
 *
 * @return bool True when the transaction was committed.
 */
function followingOpeningBalanceCommit() {
	global $db_transaktion_depth;
	$result = db_modify('commit', __FILE__ . ' line ' . __LINE__);
	if ($db_transaktion_depth) {
		$db_transaktion_depth--;
	}
	followingOpeningBalanceReleaseLocks();
	return !(is_string($result) && substr($result, 0, 1) === '1');
}

/**
 * Arm or disarm the guard for a rebuild that a page request may end before it finishes. In a browser request
 * db_modify() (includes/db_query.php) does not throw on a failed statement: it shows the error box and calls exit, so
 * a catch around the rebuild never runs, the connection is closed with the transaction rolled back, and the waiting
 * year taken before it was lost without a message (CodeRabbit on PR #1109). A fatal error or a time-out ends the
 * request the same way. While armed, followingOpeningBalanceFailureOnShutdown() rolls back what is still open and
 * stores the 'failed' message the catch would have stored, so the user is told to retry with Gem/opdatér.
 * The year card arms it before it prepares the settings rows and begins its transaction, because the preparation and
 * its own writes (the primo reset) can fail before updateOpeningBalancesAfterYearSave() is reached, and disarms it
 * after its commit (Codex round 22, CodeRabbit on PR #1109). A guard
 * that is already armed is kept as it is: a nested caller gets false and must not disarm it.
 *
 * @param int|null $sourceYear The year the rebuild carries from, or null to disarm.
 * @param int $checkedFrom The year the caller checks from (see saveFollowingOpeningBalanceStop()).
 * @return bool True when this call armed the guard (the caller disarms it), false when it was armed already or on
 *   disarming.
 */
function followingOpeningBalanceFailureGuard($sourceYear, $checkedFrom = 0) {
	static $registered = false;
	if ($sourceYear === null) {
		$GLOBALS['followingOpeningBalanceFailure'] = null;
		return false;
	}
	if (!empty($GLOBALS['followingOpeningBalanceFailure'])) {
		return false;
	}
	$GLOBALS['followingOpeningBalanceFailure'] = array('sourceYear' => (int)$sourceYear, 'checkedFrom' => (int)$checkedFrom);
	if (!$registered) {
		$registered = true;
		register_shutdown_function('followingOpeningBalanceFailureOnShutdown');
	}
	return true;
}

/**
 * Point a guard that is armed at other years. It is one assignment, so there is no moment in which the guard is
 * disarmed and a request that ends then loses the message (Codex round 37). A guard that is not armed stays disarmed.
 *
 * @param int $sourceYear The year the rebuild carries from.
 * @param int $checkedFrom The year the caller checks from (see saveFollowingOpeningBalanceStop()).
 * @return bool True when the guard was armed and now names these years.
 */
function followingOpeningBalanceFailureGuardMove($sourceYear, $checkedFrom) {
	if (empty($GLOBALS['followingOpeningBalanceFailure'])) {
		return false;
	}
	$GLOBALS['followingOpeningBalanceFailure'] = array('sourceYear' => (int)$sourceYear, 'checkedFrom' => (int)$checkedFrom);
	return true;
}

/**
 * Shutdown function of followingOpeningBalanceFailureGuard(): when the request ended while a rebuild was armed, roll
 * back whatever is still open (the rebuild, and for the year card the card's own save, which db_modify() abandoned
 * too) and store the 'failed' message. Statements here run as for a webservice, so a second failure returns instead of
 * drawing another error box; it is only logged.
 *
 * @return void
 */
function followingOpeningBalanceFailureOnShutdown() {
	$guard = isset($GLOBALS['followingOpeningBalanceFailure']) ? $GLOBALS['followingOpeningBalanceFailure'] : null;
	$GLOBALS['followingOpeningBalanceFailure'] = null;
	if (!$guard) {
		return;
	}
	$webservice = isset($GLOBALS['webservice']) ? $GLOBALS['webservice'] : null;
	$GLOBALS['webservice'] = true;
	try {
		for ($i = 0; $i < 10 && followingOpeningBalancesInTransaction(); $i++) {
			transaktion('rollback');
		}
		followingOpeningBalanceReleaseLocks();
		error_log('SST-1005: opening balances after fiscal year ' . $guard['sourceYear'] . ' not updated: the request ended during the rebuild and it was rolled back');
		$stop = followingOpeningBalanceStopShape($guard['sourceYear'], $guard['sourceYear'] + 1);
		$stop['failed'] = true;
		saveFollowingOpeningBalanceStop($stop, $guard['checkedFrom']);
	} catch (Throwable $e) {
		error_log('SST-1005: the message for an interrupted rebuild could not be stored: ' . $e->getMessage());
	} finally {
		$GLOBALS['webservice'] = $webservice;
	}
}

/**
 * Gem/opdatér on the year card (systemdata/regnskabskort.php): carry the year before into $year again, so the
 * «Overfør til» choices just saved are checked, and on into every later year. Year 1 and a year after a deleted
 * year have their own opening balances, so those are carried forward from $year itself. When the transfer into
 * $year is blocked or fails, $year keeps the opening balances it had before the card was saved
 * ($primoBeforeSave) and the later years are left alone; the card's other fields stay saved. The caller owns the
 * transaction; the carry-forward runs inside a savepoint, so an unexpected error undoes all of it.
 *
 * @param int $year The fiscal year whose card was saved.
 * @param array|null $primoBeforeSave kontoplan.id => primo of $year before the save (followingOpeningBalancePrimo()).
 * @return array|null The transition that could not be written (see updateFollowingOpeningBalances()), or null.
 */
function updateOpeningBalancesAfterYearSave($year, $primoBeforeSave = null) {
	$year = (int)$year;
	$ownTransaction = !followingOpeningBalancesInTransaction();
	if ($ownTransaction) {
		// The year card calls followingOpeningBalancePrepareRows() itself before its transaction (Codex round 31).
		followingOpeningBalancePrepareRows();
		transaktion('begin');
	}
	db_modify('savepoint following_opening_balances', __FILE__ . ' line ' . __LINE__);
	$stop = null;
	$deferredYear = 0;
	$fromYear = $year - 1;
	$checkedFrom = $fromYear;
	// A failed statement ends the request before the catch below (see followingOpeningBalanceFailureGuard()). The year
	// card has armed it already for its whole save; then it stays the card's.
	$guarded = followingOpeningBalanceFailureGuard($fromYear, $checkedFrom);
	$savesStop = followingOpeningBalanceSavesStop(true);
	$updated = array();
	try {
		// Year 1 and a year after a missing or deleted year carry their own opening balances on; a failure there names
		// the year after the saved year, whose Gem/opdatér carries it again.
		$start = followingOpeningBalanceRebuildStart(max(1, $fromYear));
		if ($start) $fromYear = $start;
		$updated = updateFollowingOpeningBalanceRanges($fromYear, $stop, $deferredYear);
	} catch (Throwable $e) {
		db_modify('rollback to savepoint following_opening_balances', __FILE__ . ' line ' . __LINE__);
		error_log('SST-1005: opening balances after saving fiscal year ' . $year . ' not updated: ' . $e->getMessage());
		$stop = followingOpeningBalanceStopShape($fromYear, $fromYear + 1);
		$stop['failed'] = true;
		$deferredYear = 0;
	}
	if ($stop && (int)$stop['sourceYear'] === $year - 1 && is_array($primoBeforeSave)) {
		// The card has just reset and rewritten this year's opening balances; without a complete transfer they go back.
		foreach ($primoBeforeSave as $id => $primo) {
			$primo = (float)$primo;
			db_modify("update kontoplan set primo = '$primo' where id = '" . (int)$id . "' and regnskabsaar = '$year'", __FILE__ . ' line ' . __LINE__);
		}
	}
	db_modify('release savepoint following_opening_balances', __FILE__ . ' line ' . __LINE__);
	// A transfer left for the next check did not reach a blocked transition stored at or after it, so that stays (CodeRabbit),
	// and neither did the carry reach a transition into a year it did not write (Codex rounds 44-45). The saved year counts
	// as reached: Gem/opdatér on it is the retry its message asks for, also when it has no year before it.
	saveFollowingOpeningBalanceStop($stop, $checkedFrom, $deferredYear, array_merge($updated, array($year)));
	followingOpeningBalanceSavesStop($savesStop);
	$committed = $ownTransaction ? followingOpeningBalanceCommit() : true;
	if ($guarded && $committed) followingOpeningBalanceFailureGuard(null);
	return $stop;
}

/**
 * The opening balances of a fiscal year as they are now, for updateOpeningBalancesAfterYearSave(). The year card
 * reads them with $lock right after its transaction begins and it has written the changed choices of the year before
 * (followingOpeningBalanceSaveLastYearChoices()): the rows stay locked until it commits, so no rebuild can write the
 * year between this read and a restore. The card goes on to write this year and then the later years, the same
 * ascending order every rebuild locks years in, and it takes the whole year in one statement like a rebuild does
 * (followingOpeningBalanceTryLockYear()).
 *
 * @param int $year Fiscal year (kontoplan.regnskabsaar).
 * @param bool $lock Lock the rows (select ... for update); only inside a transaction.
 * @return array kontoplan.id => primo.
 */
function followingOpeningBalancePrimo($year, $lock = false) {
	$year = (int)$year;
	$primo = array();
	// A journal posting in the year holds its accounts one at a time, so the card first tries to get the whole year
	// without waiting (Codex round 10). When the year stays busy, it waits like the card's own «primo = 0» statement
	// always has.
	if ($lock && followingOpeningBalanceTryLockYear($year)) {
		$lock = false;
	}
	$q = db_select("select id, primo from kontoplan where regnskabsaar = '$year'" . ($lock ? ' for update' : ''), __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$primo[(int)$row['id']] = $row['primo'];
	}
	return $primo;
}

/**
 * A script tag that shows the message for a blocked rebuild in an alert. The text holds saved fiscal year
 * descriptions, so it is JSON-encoded with HTML-safe flags and cannot end the script element.
 * The text is in the database encoding (findtekst(), grupper.beskrivelse); on a LATIN9 regnskab it is converted to
 * UTF-8 first, as jsString() (includes/stdFunc/jsString.php) does, or json_encode() would replace every æ, ø and å
 * (Lui's pre-check). Every letter outside ASCII is written as \uXXXX, so the script reads the same on a page in
 * either charset.
 *
 * @param array $stop See updateFollowingOpeningBalances().
 * @param int $languageId sprog_id for findtekst().
 * @return string HTML, ASCII only.
 */
function followingOpeningBalanceAlertScript($stop, $languageId) {
	global $db_encode;
	$text = followingOpeningBalanceStopText($stop, $languageId);
	if (!empty($db_encode) && $db_encode !== 'UTF8') {
		$text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-15');
	}
	// JSON_HEX_TAG turns < and > into \u003C/\u003E, so the text can never contain </script>; slashes may stay plain.
	$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
	return "<script type='text/javascript'>alert(" . json_encode($text, $flags) . ");</script>";
}

/**
 * An empty stop for the transition from $sourceYear to $targetYear (see updateFollowingOpeningBalances()).
 *
 * @param int $sourceYear Fiscal year whose closing balances are carried forward.
 * @param int $targetYear Fiscal year whose opening balances are written.
 * @return array The stop with every reason cleared.
 */
function followingOpeningBalanceStopShape($sourceYear, $targetYear) {
	return array(
		'sourceYear' => (int)$sourceYear,
		'targetYear' => (int)$targetYear,
		'accounts' => array(),
		'resultAccount' => 0,
		'resultDestination' => 0,
		'noResultAccount' => false,
		'noStatusAccounts' => false,
		'invalidDates' => array(),
		'failed' => false,
	);
}

/**
 * First and last date of a fiscal year from its grupper art 'RA' row, read the way genberegn() reads them.
 *
 * @param array $row Row with box1 (start month), box2 (start year), box3 (end month) and box4 (end year).
 * @return array{0: string, 1: string}|null Start and end as 'Y-m-d', or null when a box is not a valid month or year
 *   or the year ends before it starts.
 */
function followingOpeningBalanceYearRange($row) {
	foreach (array('box1', 'box2', 'box3', 'box4') as $box) {
		if (!isset($row[$box]) || !ctype_digit(trim((string)$row[$box]))) {
			return null;
		}
	}
	$startMonth = (int)$row['box1'];
	$startYear = (int)$row['box2'];
	$endMonth = (int)$row['box3'];
	$endYear = (int)$row['box4'];
	if (!checkdate($startMonth, 1, $startYear) || !checkdate($endMonth, 1, $endYear)) {
		return null;
	}
	$start = sprintf('%04d-%02d-01', $startYear, $startMonth);
	$end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $endYear, $endMonth)));
	// A year that ends before it starts selects no postings at all, so it is as invalid as a bad month.
	return $end < $start ? null : array($start, $end);
}

/**
 * Whether a database transaction is open, in which case the caller owns it and nothing may be committed here.
 *
 * @return bool True when transaktion('begin') is active or the PostgreSQL connection is not idle.
 */
function followingOpeningBalancesInTransaction() {
	global $connection, $db_transaktion_depth, $db_type;
	if (!empty($db_transaktion_depth)) {
		return true;
	}
	if ($db_type !== 'mysql' && $db_type !== 'mysqli' && $connection && function_exists('pg_transaction_status')) {
		return pg_transaction_status($connection) !== PGSQL_TRANSACTION_IDLE;
	}
	return false;
}

/**
 * Read the settings value 'openingBalanceSync'. It is one JSON row, so the watermark and the fingerprint it
 * belongs to are always written together. The plain "lastId|pendingYear|time" of earlier test builds is read too,
 * without a fingerprint.
 *
 * @param string $value The stored value.
 * @return array{
 *   lastId: int,             Highest transaktioner.id already looked at.
 *   pendingYear: int,        Only from a state of an earlier test build: the waiting year it kept, or 0. The waiting
 *                            year now lives in 'openingBalancePending' (followingOpeningBalanceMarkPending()).
 *   fingerprintAt: int,      Unix time of the last fingerprint, or 0.
 *   fingerprint: array|null, followingOpeningBalanceFingerprint() at that time, or null when there is none yet.
 * }
 */
function followingOpeningBalanceStateParts($value) {
	$state = json_decode((string)$value, true);
	if (is_array($state)) {
		// Plain isset(): this runs from includes/online.php, possibly before std_func.php is loaded.
		return array(
			'lastId' => isset($state['lastId']) ? (int)$state['lastId'] : 0,
			'pendingYear' => isset($state['pendingYear']) ? (int)$state['pendingYear'] : 0,
			'fingerprintAt' => isset($state['fingerprintAt']) ? (int)$state['fingerprintAt'] : 0,
			'fingerprint' => (isset($state['fingerprint']) && is_array($state['fingerprint'])) ? $state['fingerprint'] : null,
		);
	}
	$parts = explode('|', (string)$value);
	return array(
		'lastId' => (int)$parts[0],
		'pendingYear' => isset($parts[1]) ? (int)$parts[1] : 0,
		'fingerprintAt' => 0,
		'fingerprint' => null,
	);
}

/**
 * Store the follow-up state (see followingOpeningBalanceStateParts()) as one JSON row.
 *
 * @param array $state lastId, fingerprintAt and fingerprint; the waiting year has a row of its own.
 * @return void
 */
function saveFollowingOpeningBalanceState($state) {
	$value = json_encode(array(
		'lastId' => (int)$state['lastId'],
		'fingerprintAt' => (int)$state['fingerprintAt'],
		'fingerprint' => $state['fingerprint'],
	));
	$description = 'SST-1005: posting id watermark and the postings fingerprint of the open years';
	saveFollowingOpeningBalanceSetting('openingBalanceSync', $value, $description);
}

/**
 * Store or clear the transition that blocked a rebuild. A blocked transition before $fromYear was not
 * part of this rebuild and stays; one at or after it is replaced by this rebuild's outcome, except that a rebuild
 * that left a transfer for the next check did not reach a stored transition at or after that one, so it stays too,
 * and a rebuild clears or replaces a stored transition only when it reached the transition's target year ($reached),
 * except that a block of its own at or before the stored transition replaces it (the message shows the earliest
 * block; once that is fixed, its Gem/opdatér carries every later range and finds the other again, see
 * updateFollowingOpeningBalanceRanges()). So a new block in a later range never replaces a message for an earlier
 * transition it did not reach (Codex rounds 44-45, CodeRabbit on PR #1109).
 * The stored transition is read with its row locked and replaced in the same transaction, so a block another rebuild
 * commits for an earlier year between the read and the write is waited for and kept, never overwritten (CodeRabbit).
 * Outside a transaction (after a rollback, on shutdown) the two run in a transaction of their own. The row is locked
 * and written by its id: MySQL has no index on settings.var_name, and a locking statement by name would lock every row
 * of settings it scans until the commit (Codex round 28).
 *
 * @param array|null $stop The rebuild's outcome (see updateFollowingOpeningBalances()).
 * @param int $fromYear The fiscal year the rebuild started from.
 * @param int $deferredYear The source year whose transfer was left for a later check, or 0.
 * @param int[]|null $reached The years whose opening balances this rebuild wrote or retried, or null for every year
 *   from $fromYear on.
 * @return void
 */
function saveFollowingOpeningBalanceStop($stop, $fromYear, $deferredYear = 0, $reached = null) {
	$description = 'SST-1005: fiscal year transition whose opening balances could not be updated automatically';
	$ownTransaction = !followingOpeningBalancesInTransaction();
	if ($ownTransaction) {
		if ($stop) {
			// Created in autocommit before the transaction, see followingOpeningBalancePrepareRows() (Codex round 31).
			followingOpeningBalanceEnsureSetting('openingBalanceStop', '', $description);
		}
		followingOpeningBalanceRememberRows();
		transaktion('begin');
	}
	// The row is locked by the id found before the transaction, with nothing of it read first in the transaction: under
	// SERIALIZABLE a plain read takes a shared lock, and two savers that both upgrade it deadlock (Codex round 32).
	$row = followingOpeningBalanceLockRow('openingBalanceStop');
	if (!$row) {
		// Not found before (a caller's transaction that did not prepare the rows): as before.
		if ($stop) {
			// A block to store: the row exists before it is locked, as there is no row to lock while it does not. An empty
			// value is no block. Clearing never creates it: with no row there is nothing to clear, and a row another
			// request creates meanwhile is its block, which stays (Codex round 28).
			followingOpeningBalanceEnsureSetting('openingBalanceStop', '', $description);
		}
		$foundId = followingOpeningBalanceStopRowId($stop !== null);
		if ($foundId) {
			$GLOBALS['followingOpeningBalanceRowIds']['openingBalanceStop'] = $foundId;
			$row = followingOpeningBalanceLockRow('openingBalanceStop');
		}
	}
	$id = $row ? $row['id'] : 0;
	$stored = $row ? followingOpeningBalanceParseStop($row['var_value']) : null;
	$keep = !$stop && !$stored;
	if ($stored && (int)$stored['sourceYear'] < (int)$fromYear) {
		$keep = true;
	}
	if (!$stop && $stored && (int)$deferredYear > 0 && (int)$stored['sourceYear'] >= (int)$deferredYear) {
		$keep = true;
	}
	$laterBlock = $stop && $stored && (int)$stop['sourceYear'] > (int)$stored['sourceYear'];
	if ($stored && (!$stop || $laterBlock) && is_array($reached) && !in_array((int)$stored['targetYear'], array_map('intval', $reached), true)) {
		$keep = true;
	}
	if (!$keep && $id) {
		$value = db_escape_string($stop ? json_encode($stop) : '');
		db_modify("update settings set var_value = '$value' where id = '$id'", __FILE__ . ' line ' . __LINE__);
	}
	if ($ownTransaction) {
		transaktion('commit');
		followingOpeningBalanceReleaseLocks();
	}
}

/**
 * The id of the 'openingBalanceStop' row. A row that already existed is found by a plain read. A row another request
 * created after a MySQL transaction's repeatable-read snapshot is not; when it must be found ($current, a block is to
 * be stored and the row was just made sure of), a locking read by name finds it. That read locks the settings rows it
 * scans until the commit on MySQL, so it is only used then, which is once per tenant at most.
 *
 * @param bool $current Find a row the snapshot does not show as well.
 * @return int The row's id, or 0 when there is none to be seen.
 */
function followingOpeningBalanceStopRowId($current) {
	$r = db_fetch_array(db_select("select id from settings where var_name = 'openingBalanceStop' order by id limit 1", __FILE__ . ' line ' . __LINE__));
	if (!$r && $current && followingOpeningBalancesInTransaction()) {
		$r = db_fetch_array(db_select("select id from settings where var_name = 'openingBalanceStop' order by id limit 1 for update", __FILE__ . ' line ' . __LINE__));
	}
	return $r ? (int)$r['id'] : 0;
}

/**
 * The stored transition that blocked the last rebuild.
 *
 * @return array|null See updateFollowingOpeningBalances() for the shape, or null when nothing is blocked.
 */
function followingOpeningBalanceStop() {
	$r = db_fetch_array(db_select("select var_value from settings where var_name = 'openingBalanceStop' order by id limit 1", __FILE__ . ' line ' . __LINE__));
	return $r ? followingOpeningBalanceParseStop($r['var_value']) : null;
}

/**
 * A stored transition from its settings value.
 *
 * @param string|null $value var_value of 'openingBalanceStop'.
 * @return array|null See updateFollowingOpeningBalances() for the shape, or null when it holds no block.
 */
function followingOpeningBalanceParseStop($value) {
	if (!$value) {
		return null;
	}
	$stop = json_decode($value, true);
	return (is_array($stop) && isset($stop['sourceYear'], $stop['targetYear'])) ? $stop : null;
}

/**
 * Remember the ids of this feature's 'openingBalancePending' and 'openingBalanceStop' rows, read outside a transaction
 * (autocommit, so the read keeps no lock). Rows are never deleted, so an id stays valid; a transaction then locks a row
 * by its id first (followingOpeningBalanceLockRow()).
 *
 * @param array|null $ids var_name => id already read (by the page check's first query), or null to read them here.
 * @return void
 */
function followingOpeningBalanceRememberRows($ids = null) {
	if ($ids === null) {
		if (followingOpeningBalancesInTransaction()) {
			return;
		}
		$ids = array();
		$q = db_select("select id, var_name from settings where var_name in ('openingBalancePending', 'openingBalanceStop') order by id", __FILE__ . ' line ' . __LINE__);
		while ($r = db_fetch_array($q)) {
			if (!isset($ids[$r['var_name']])) $ids[$r['var_name']] = (int)$r['id'];
		}
	}
	foreach ($ids as $name => $id) {
		if ((int)$id > 0) $GLOBALS['followingOpeningBalanceRowIds'][$name] = (int)$id;
	}
}

/**
 * Lock this feature's row $name by its remembered id (select ... for update by primary key) and read it, as the first
 * access to it in the transaction. Under SERIALIZABLE a plain read of the row first would take a shared lock, and two
 * transactions that both then lock it for the write deadlock (Codex round 32); by id, and not by name, because MySQL
 * has no index on settings.var_name and would lock every row it scans (Codex round 28).
 * Which rows are locked:
 * - In a transaction marked by followingOpeningBalanceSavesStop() («Sæt aktivt», the page check, the year card), a
 *   request for 'openingBalancePending' locks the waiting-year row and the block row together, in one statement in id
 *   order, when both ids are known. That is the order in which any statement that scans settings locks them, such as
 *   update_settings_value() elsewhere in Saldi, so such a statement waits for the transaction instead of holding one of
 *   the two rows while the transaction waits for it (Codex round 35).
 * - Otherwise only the requested row: a kassekladde posting, which never stores a block, keeps to the waiting-year row,
 *   so a year card does not wait for a journal's block row.
 * This feature's other statements on these rows also go by id (followingOpeningBalanceTakePending(),
 * followingOpeningBalanceMarkPending(), saveFollowingOpeningBalanceSetting()), so none of them scans settings (Codex
 * rounds 33-34). Either way only the requested row is returned.
 *
 * @param string $name 'openingBalancePending' or 'openingBalanceStop'.
 * @return array|null array{id: int, var_value: string|null} of the requested row, locked, or null when no id is
 *   remembered or the row is gone (the caller then finds the row as before).
 */
function followingOpeningBalanceLockRow($name) {
	if (!followingOpeningBalancesInTransaction()) {
		return null;
	}
	// ifset(): the page check runs from includes/online.php, possibly before std_func.php is loaded (as in
	// syncFollowingOpeningBalances()).
	include_once(__DIR__ . '/std_func.php');
	$id = (int)ifset($GLOBALS, array('followingOpeningBalanceRowIds', $name), 0);
	if (!$id) {
		return null;
	}
	$escaped = db_escape_string($name);
	$stopId = (int)ifset($GLOBALS, array('followingOpeningBalanceRowIds', 'openingBalanceStop'), 0);
	if ($name === 'openingBalancePending' && !empty($GLOBALS['followingOpeningBalanceSavesStop']) && $stopId) {
		// A rebuild or year card that leaves a year waiting stores its outcome in the block row afterwards: both rows are
		// locked now, in one statement in id order, the order in which any statement that scans settings (such as
		// update_settings_value() elsewhere in Saldi) locks them, so it waits for this transaction instead of holding one
		// of the two while this one waits for it (Codex round 35). A kassekladde posting never stores a block and keeps
		// to the waiting-year row.
		$found = null;
		$q = db_select("select id, var_name, var_value from settings where id in ('$id', '$stopId') order by id for update", __FILE__ . ' line ' . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ((int)$r['id'] === $id && $r['var_name'] === $name) {
				$found = array('id' => (int)$r['id'], 'var_value' => $r['var_value']);
			}
		}
	} else {
		$r = db_fetch_array(db_select("select id, var_value from settings where id = '$id' and var_name = '$escaped' for update", __FILE__ . ' line ' . __LINE__));
		$found = $r ? array('id' => (int)$r['id'], 'var_value' => $r['var_value']) : null;
	}
	if (!$found) {
		unset($GLOBALS['followingOpeningBalanceRowIds'][$name]);
	}
	return $found;
}

/**
 * Mark or unmark the transaction of «Sæt aktivt», the page check or the year card, which stores its outcome in the
 * block row after it may have left a year waiting (see followingOpeningBalanceLockRow()).
 *
 * @param bool $on True while such a transaction runs.
 * @return bool The previous mark, to put back.
 */
function followingOpeningBalanceSavesStop($on) {
	$previous = !empty($GLOBALS['followingOpeningBalanceSavesStop']);
	$GLOBALS['followingOpeningBalanceSavesStop'] = (bool)$on;
	return $previous;
}

/**
 * Write a tenant setting of this feature (var_grp 'system'), creating it first when it does not exist yet.
 *
 * @param string $name var_name.
 * @param string $value var_value.
 * @param string $description var_description, used only when the row is created.
 * @return void
 */
function saveFollowingOpeningBalanceSetting($name, $value, $description) {
	followingOpeningBalanceEnsureSetting($name, $value, $description);
	$name = db_escape_string($name);
	$value = db_escape_string($value);
	// By id, read first: MySQL has no index on settings.var_name, and an UPDATE by name locks every settings row it
	// scans, also a waiting-year or block row a rebuild holds while it waits for another (Codex round 33).
	$r = db_fetch_array(db_select("select id from settings where var_name = '$name' order by id limit 1", __FILE__ . ' line ' . __LINE__));
	$where = $r ? "id = '" . (int)$r['id'] . "'" : "var_name = '$name'";
	db_modify("update settings set var_value = '$value' where $where", __FILE__ . ' line ' . __LINE__);
}

/**
 * Create a tenant setting of this feature with $value when it does not exist, so there is only ever one row of it.
 * A row that is seen is used as it is. Otherwise the creation is serialised by a lock named after the setting, the
 * same lock followingOpeningBalanceCreatePending() and followingOpeningBalanceInitLock() take for theirs, and the
 * INSERT ... SELECT ... WHERE NOT EXISTS reads the table again under it (Codex round 28: MySQL has no unique index on
 * settings, so a second row was possible).
 * - PostgreSQL: inside a transaction pg_advisory_xact_lock, held until this row is committed, because a read there
 *   does not wait for a row that is not committed; outside one a session lock released right after. ON CONFLICT DO
 *   NOTHING is kept for settings_key_unique (includes/settings/uniqueIndex.php): a second INSERT that failed there
 *   ended its request and rolled back a card save with it (Lui's pre-check).
 * - MySQL: GET_LOCK, inside a transaction kept until it ends (followingOpeningBalanceGetLock()), so the next creator
 *   reads only once this row is committed. Under REPEATABLE READ the read of INSERT ... SELECT is a current, locking
 *   read, so an older snapshot does not hide the row; under READ COMMITTED a plain read sees it. On a table without
 *   an index on var_name that read locks the settings rows it scans until the commit; that happens only when the row
 *   is missing, once per tenant.
 *
 * @param string $name var_name.
 * @param string $value var_value of a new row.
 * @param string $description var_description of a new row.
 * @param bool $lockHeld True when the caller holds the setting's lock already (followingOpeningBalanceCreatePending()).
 * @return void
 * @throws RuntimeException When MySQL does not give the lock (see followingOpeningBalanceGetLock(); only while another
 *   request creates the same row); nothing is written then.
 */
function followingOpeningBalanceEnsureSetting($name, $value, $description, $lockHeld = false) {
	global $db_type;
	$name = db_escape_string($name);
	if (db_fetch_array(db_select("select id from settings where var_name = '$name' order by id limit 1", __FILE__ . ' line ' . __LINE__))) {
		return;
	}
	$mysql = ($db_type === 'mysql' || $db_type === 'mysqli');
	$transaction = followingOpeningBalancesInTransaction();
	if (!$lockHeld) {
		if ($mysql) {
			if (!followingOpeningBalanceGetLock($name)) {
				throw new RuntimeException("SST-1005: the setting $name could not be created: another request is creating it");
			}
		} elseif ($transaction) {
			db_select("SELECT pg_advisory_xact_lock(hashtext('$name'), 1005)", __FILE__ . ' line ' . __LINE__);
		} else {
			db_select("SELECT pg_advisory_lock(hashtext('$name'), 1005)", __FILE__ . ' line ' . __LINE__);
		}
	}
	try {
		$qtxt = "insert into settings (var_name, var_grp, var_value, var_description, user_id) ";
		$qtxt.= "select '$name', 'system', '" . db_escape_string($value) . "', '" . db_escape_string($description) . "', '0' ";
		$qtxt.= ($mysql ? "from dual " : "") . "where not exists (select id from settings where var_name = '$name')";
		if (!$mysql) {
			$qtxt.= " on conflict do nothing";
		}
		db_modify($qtxt, __FILE__ . ' line ' . __LINE__);
	} finally {
		if (!$lockHeld && $mysql && !$transaction) {
			followingOpeningBalanceReleaseLock($name);
		} elseif (!$lockHeld && !$transaction) {
			db_select("SELECT pg_advisory_unlock(hashtext('$name'), 1005)", __FILE__ . ' line ' . __LINE__);
		}
	}
}

/**
 * Create the rows 'openingBalancePending' ('0') and 'openingBalanceStop' (empty) when they are missing, before a
 * rebuild or a year card begins its transaction. Created in autocommit, the creation holds no row lock while it waits
 * for the creation lock or for another creator, so it cannot wait in a circle with a transaction that holds settings
 * rows and waits for that lock (Codex round 31: a first block saved inside a transaction under SERIALIZABLE, or after
 * the waiting year was written, timed out). Inside a transaction this does nothing; a row still missing there is
 * created by followingOpeningBalanceEnsureSetting() as before, which only happens when no page check has run for the
 * tenant yet.
 *
 * @return void
 */
function followingOpeningBalancePrepareRows() {
	if (followingOpeningBalancesInTransaction()) {
		return;
	}
	followingOpeningBalanceEnsureSetting('openingBalancePending', '0', 'SST-1005: earliest fiscal year waiting for its later years to get new opening balances (0 = none)');
	followingOpeningBalanceEnsureSetting('openingBalanceStop', '', 'SST-1005: fiscal year transition whose opening balances could not be updated automatically');
	followingOpeningBalanceRememberRows();
}

/**
 * Take the MySQL lock under which the setting $name of this feature is created (GET_LOCK names are server-wide, so the
 * database is part of the name; MD5 only shortens it, it secures nothing). Inside a transaction the lock is kept until
 * that transaction ends: followingOpeningBalanceReleaseLocks() releases it after the COMMIT or ROLLBACK of the callers in
 * this file, and otherwise (a kassekladde posting commits in finans/bogfor.php) the connection releases it when the
 * request ends. A lock released earlier let the next creator read before this row was committed: under READ COMMITTED
 * its INSERT ... SELECT does not wait for a row that is not committed, and it added a second one (Codex round 29).
 * A lock this transaction holds already is not taken again.
 * Only a request outside a transaction waits for the lock (up to 10 seconds); it holds no row lock while it waits. A
 * transaction may hold settings rows another creator's INSERT waits for, so it only tries (timeout 0) and gives up at
 * once when the lock is taken; waiting there was a circle InnoDB cannot see and ended in the 10-second time-out (Codex
 * round 31). followingOpeningBalancePrepareRows() makes that case rare: the rows exist before the transactions of this
 * feature begin.
 *
 * @param string $name var_name, already escaped.
 * @return bool True when the lock is held; false when MySQL did not give it (0, or NULL on an error).
 */
function followingOpeningBalanceGetLock($name) {
	if (!isset($GLOBALS['followingOpeningBalanceLocks']) || !is_array($GLOBALS['followingOpeningBalanceLocks'])) {
		$GLOBALS['followingOpeningBalanceLocks'] = array();
	}
	if (!empty($GLOBALS['followingOpeningBalanceLocks'][$name])) {
		return true;
	}
	$transaction = followingOpeningBalancesInTransaction();
	$timeout = $transaction ? 0 : 10;
	$r = db_fetch_array(db_select("SELECT GET_LOCK(CONCAT('saldi:$name:', MD5(DATABASE())), $timeout) AS locked", __FILE__ . ' line ' . __LINE__));
	if (!$r || (string)$r['locked'] !== '1') {
		return false;
	}
	if ($transaction) {
		$GLOBALS['followingOpeningBalanceLocks'][$name] = true;
	}
	return true;
}

/**
 * Release one MySQL creation lock now (outside a transaction, see followingOpeningBalanceGetLock()).
 *
 * @param string $name var_name, already escaped.
 * @return void
 */
function followingOpeningBalanceReleaseLock($name) {
	unset($GLOBALS['followingOpeningBalanceLocks'][$name]);
	db_select("SELECT RELEASE_LOCK(CONCAT('saldi:$name:', MD5(DATABASE()))) AS locked", __FILE__ . ' line ' . __LINE__);
}

/**
 * Release the MySQL creation locks kept for the transaction that has just been committed or rolled back. Nothing to
 * do on PostgreSQL, whose transaction-level advisory locks end with the transaction.
 *
 * @return void
 */
function followingOpeningBalanceReleaseLocks() {
	include_once(__DIR__ . '/std_func.php'); // if_array()
	$locks = array_keys((array)if_array($GLOBALS, 'followingOpeningBalanceLocks'));
	foreach ($locks as $name) {
		followingOpeningBalanceReleaseLock($name);
	}
}

/**
 * The earliest fiscal year with a later year that got one of the postings with id in ($afterId, $upToId].
 * Postings in the newest year, in a deleted year or outside every fiscal year need no rebuild.
 *
 * @param int $afterId Highest transaktioner.id already looked at.
 * @param int $upToId Highest transaktioner.id now.
 * @return int Fiscal year (kodenr), or 0 when none of the postings has a later year to carry into.
 */
function followingOpeningBalancePostedYear($afterId, $upToId) {
	$afterId = (int)$afterId;
	$upToId = (int)$upToId;
	$years = array();
	$q = db_select("select kodenr, box1, box2, box3, box4, box10 from grupper where art = 'RA' order by kodenr", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$years[(int)$row['kodenr']] = $row;
	}
	foreach ($years as $year => $row) {
		if (followingOpeningBalanceYearDeleted($row['box10']) || !isset($years[$year + 1]) || followingOpeningBalanceYearDeleted($years[$year + 1]['box10'])) {
			continue;
		}
		$range = followingOpeningBalanceYearRange($row);
		if (!$range) {
			// Reported by the rebuild of the year before it; this year's postings cannot be dated.
			continue;
		}
		list($start, $end) = $range;
		$qtxt = "select id from transaktioner where id > $afterId and id <= $upToId ";
		$qtxt.= "and transdate >= '$start' and transdate <= '$end' limit 1";
		if (db_fetch_array(db_select($qtxt, __FILE__ . ' line ' . __LINE__))) {
			return $year;
		}
	}
	return 0;
}

/**
 * A fingerprint of the postings in every open fiscal year that has a later year, per account: the number of postings,
 * their debit and credit sums and the sum of each posting's movement rounded to øre, the very amount a transfer adds
 * up (followingOpeningBalanceInputs()). Compared every ten minutes, it finds what the id watermark cannot see: postings
 * that commit after a check with lower ids than it saw, and deleted postings. Because it is per account, a late posting
 * and a deleted one that cancel out in the year's totals but move an amount to another account are found too (Codex
 * round 16); a change that leaves every account's movement as it was does not change any opening balance. Postings can
 * only reach open years (box5 'on'), so closed years are left out. A fingerprint of an earlier test build (the year's
 * totals) differs from this one, so the first comparison after the update rebuilds once.
 *
 * @return array Fiscal year (kodenr) => md5 of "kontonr:count:debet:kredit:movement" per account in account order.
 */
function followingOpeningBalanceFingerprint() {
	$years = array();
	$q = db_select("select kodenr, box1, box2, box3, box4, box5, box10 from grupper where art = 'RA' order by kodenr", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$years[(int)$row['kodenr']] = $row;
	}
	$fingerprint = array();
	foreach ($years as $year => $row) {
		if (followingOpeningBalanceYearDeleted($row['box10']) || $row['box5'] !== 'on' || !isset($years[$year + 1]) || followingOpeningBalanceYearDeleted($years[$year + 1]['box10'])) {
			continue;
		}
		$range = followingOpeningBalanceYearRange($row);
		if (!$range) {
			continue;
		}
		$qtxt = "select kontonr, count(*) as postings, coalesce(sum(debet), 0) as debet, coalesce(sum(kredit), 0) as kredit, ";
		$qtxt.= "coalesce(sum(round(coalesce(debet, 0) - coalesce(kredit, 0), 2)), 0) as movement ";
		$qtxt.= "from transaktioner where transdate >= '$range[0]' and transdate <= '$range[1]' group by kontonr order by kontonr";
		$q = db_select($qtxt, __FILE__ . ' line ' . __LINE__);
		$accounts = array();
		while ($r = db_fetch_array($q)) {
			$accounts[] = $r['kontonr'] . ':' . $r['postings'] . ':' . $r['debet'] . ':' . $r['kredit'] . ':' . $r['movement'];
		}
		$fingerprint[$year] = md5(implode('|', $accounts));
	}
	return $fingerprint;
}

/**
 * The earliest fiscal year whose fingerprint changed. A year that was not in the old fingerprint (newly opened, or
 * newly given a later year) has nothing to compare with yet.
 *
 * @param array $old The stored fingerprint.
 * @param array $new The fingerprint now.
 * @return int Fiscal year (kodenr), or 0.
 */
function followingOpeningBalanceFingerprintChange($old, $new) {
	$changed = 0;
	foreach ($new as $year => $fingerprint) {
		if (isset($old[$year]) && (string)$old[$year] !== (string)$fingerprint && (!$changed || (int)$year < $changed)) {
			$changed = (int)$year;
		}
	}
	return $changed;
}

/**
 * The message for a blocked rebuild, naming the years and accounts and how to fix it.
 *
 * @param array $stop See updateFollowingOpeningBalances().
 * @param int $languageId sprog_id for findtekst().
 * @return string Plain text in the database encoding, not HTML-escaped.
 */
function followingOpeningBalanceStopText($stop, $languageId) {
	$names = array();
	$q = db_select("select kodenr, beskrivelse from grupper where art = 'RA'", __FILE__ . ' line ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$names[(int)$row['kodenr']] = trim((string)$row['beskrivelse']) !== '' ? trim($row['beskrivelse']) : $row['kodenr'];
	}
	$source = isset($names[(int)$stop['sourceYear']]) ? $names[(int)$stop['sourceYear']] : $stop['sourceYear'];
	$target = isset($names[(int)$stop['targetYear']]) ? $names[(int)$stop['targetYear']] : $stop['targetYear'];
	$txt = sprintf(findtekst('8491|Primo i regnskabsåret %s er ikke opdateret automatisk.', $languageId), $target);
	if (!empty($stop['invalidDates'])) {
		$invalidNames = array();
		foreach ($stop['invalidDates'] as $year) {
			$invalidNames[] = isset($names[(int)$year]) ? $names[(int)$year] : (int)$year;
		}
		$txt.= ' ' . sprintf(findtekst('8498|Regnskabsåret %s har ikke en gyldig start- og slutmåned.', $languageId), implode(', ', $invalidNames));
		$txt.= ' ' . sprintf(findtekst('8499|Ret datoerne på regnskabsåret %s under Indstillinger → Regnskabsår, og tryk Gem/opdatér.', $languageId), $invalidNames[0]);
		return $txt;
	}
	if (!empty($stop['failed'])) {
		$txt.= ' ' . sprintf(findtekst('8500|Der opstod en uventet fejl under opdateringen. Tryk Gem/opdatér på regnskabsåret %s for at prøve igen, og kontakt Saldi, hvis fejlen bliver ved.', $languageId), $target);
		return $txt;
	}
	if (!empty($stop['noStatusAccounts'])) {
		$txt.= ' ' . sprintf(findtekst('8492|Regnskabsåret %s har ingen statuskonti.', $languageId), $target);
	}
	if (!empty($stop['accounts'])) {
		$accounts = array_map('intval', $stop['accounts']);
		// Plain dots: the text is in the database encoding, and LATIN9 has no ellipsis character (Lui's pre-check).
		$accountList = implode(', ', array_slice($accounts, 0, 10)) . (count($accounts) > 10 ? ' ...' : '');
		$txt.= ' ' . sprintf(findtekst('8493|Saldoen på konto %s i %s har ingen konto at blive overført til i %s. Vælg en konto i «Overfør til», eller opret kontoen i %s.', $languageId), $accountList, $source, $target, $target);
	}
	if (!empty($stop['resultAccount'])) {
		if (!empty($stop['resultDestination'])) {
			$txt.= ' ' . sprintf(findtekst('8494|Årets resultat i %s skal overføres til konto %s, som ikke findes i %s. Vælg en anden konto i «Overfør til» ud for Resultat, eller opret kontoen.', $languageId), $source, (int)$stop['resultDestination'], $target);
		} else {
			$txt.= ' ' . sprintf(findtekst('8495|Der er ikke valgt en konto i «Overfør til» ud for Resultat, så årets resultat i %s kan ikke overføres.', $languageId), $source);
		}
	}
	if (!empty($stop['noResultAccount'])) {
		$txt.= ' ' . sprintf(findtekst('8496|Årets resultat i %s kan ikke overføres, fordi kontoplanen ikke har en konto af typen Sideskift. Opret en Sideskift-konto i %s.', $languageId), $source, $source);
	}
	$txt.= ' ' . sprintf(findtekst('8497|Ret det på regnskabsåret %s under Indstillinger → Regnskabsår, og tryk Gem/opdatér.', $languageId), $target);
	return $txt;
}

/**
 * Where updateFollowingOpeningBalances() puts the previous year's result in the opening of $year when the previous
 * year's chart has no Sideskift (X) account (owner's decision, 19 Nov 2026): the first status (S) account of $year's
 * chart, by account number, after its Resultat (R) account, the first R account by account number. On the standard
 * chart (importfiler/kontoplan.txt) that is 6940 Overført resultat after 6935 Årets resultat. An R account only shows
 * the result in the balance sheet (finans/rapport_includes/regnskab.php shows it with the value of its Fra konto), and
 * the result is the drift (D) accounts themselves, so no Sideskift account is needed to carry it.
 *
 * @param int|string $year The target fiscal year (grupper art RA kodenr).
 * @return int The account number, or 0 when $year's chart has no R account or no status account after it.
 */
function resultDestinationWithoutSideskift($year) {
	$year = (int)$year;
	$q = db_select("select kontonr from kontoplan where regnskabsaar = '$year' and kontotype = 'R' order by kontonr limit 1", __FILE__ . ' line ' . __LINE__);
	if (!($row = db_fetch_array($q))) {
		return 0;
	}
	$resultAccount = (int)$row['kontonr'];
	$q = db_select("select kontonr from kontoplan where regnskabsaar = '$year' and kontotype = 'S' and kontonr > '$resultAccount' order by kontonr limit 1", __FILE__ . ' line ' . __LINE__);
	return ($row = db_fetch_array($q)) ? (int)$row['kontonr'] : 0;
}

/**
 * Why a walk of updateFollowingOpeningBalances() stopped, in the form the POS day close and the year card read it.
 *
 * @param array|null $stop The $stop of updateFollowingOpeningBalances().
 * @return array{reason: string, sourceYear: int, targetYear: int, account: int}|null null when it did not stop on a
 *   transition. reason: 'status' (the status account `account` of sourceYear has no account in targetYear), 'result' (the
 *   result has no account in targetYear) or 'year' (targetYear has no status accounts, or a year's dates are invalid).
 */
function openingCarryStopReason($stop) {
	if (!$stop) {
		return null;
	}
	$reason = 'year';
	$account = 0;
	if ($stop['accounts']) {
		$reason = 'status';
		$account = (int)$stop['accounts'][0];
	} elseif ($stop['resultAccount'] || $stop['noResultAccount']) {
		$reason = 'result';
	}
	return array('reason' => $reason, 'sourceYear' => (int)$stop['sourceYear'], 'targetYear' => (int)$stop['targetYear'], 'account' => $account);
}
