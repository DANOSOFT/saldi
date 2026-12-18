<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/docsIncludes/docPool.php --- ver 5.1.1 --- 2026-12-16 ---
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
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20250510 PHR Added 'w' to $legalChars
// 20250519 PHR '&' replaced by '_' in filenames 
// 20250823 LOE Applied if_isset properly to prevent excessive error logging plus other improvements
// 20250824 LOE _docPoolData.php added to this file for improved data handling, also checks that file is .pdf before setting default. Update .info subject 
// 20250827 LOE fixed error of rm: cannot remove '*': No such file or directory  cp: cannot stat '../..error. Also User can now add subject and amount to shown poolfiles
// 20260603 CL/PHR debitorOrdrer tilføjet til readOnly-tjek (status >= 3)
// 20251007 LOE Refactored the fixed bottom table, added background color and various enhancement.
// 20260202 Added syncPuljeFilesToDatabase to sync files once on page load.
// 20260212 PHR Added: if (date('U') - $skip > 600) $skip = 0;
// 20260326 LOE Handle malformed numbers like 1.234.56 to 1.234,56 
// 20260423 LOE Added GET parameters for handling journal line not already saved to db.
// 20260515 LOE Added a feature to allow users to extract pool lines to visible journal line for easier matching.
// 20260810 CL/SZ pool_files.norm_amount was only ever populated by extractInvoiceHandler.php's
//                 save action - every write here (pulje-folder sync, and the rename/metadata-edit
//                 path in docPool()) left norm_amount NULL/stale, so Bilagsmatch's amount_score
//                 always scored 0 for files that entered the pool through this file.
// 20260925 LOE MB-42 The pool recognises a bilag by its content (pool_files.content_sha256), not by
//                 its filename, so the same document posted or forwarded again stops becoming a second
//                 row; a second copy on disk is dropped, and rows that still repeat another row's
//                 fakturanr+amount+date are marked in the list.
// 20260813 CL/SZ - Both CREATE TABLE IF NOT EXISTS pool_files fallbacks in this file (used
//                 only when the table doesn't exist yet at all) were missing norm_amount,
//                 which the very next INSERT/UPDATE in each of those code paths already
//                 references - a brand-new tenant's first pool file would fail with
//                 "column norm_amount does not exist". Added the column to both.
// 20260910 CDX/PHR Enable local UBL XML invoice upload and extraction.
// 20260910 CL/SZ SST-777: newAccount was read from POST but never applied anywhere - a
//                 corrected account suggestion never reached the kassekladde journal line
//                 (SST-740). Now sets debet from it for new entries, validated against
//                 kontoplan first. Also validates the account in the rename/metadata-edit
//                 path before any write, and flags edited pool_files rows manually_edited
//                 so an automatic re-extraction can't silently overwrite them.
// 20260910 CL/SZ SST-777 follow-up (per Nicolai): the account fix above only applied to
//                 new entries - attaching via Bilagsmatch (or any other existing-line
//                 attach flow) still didn't get it, which was itself the bug, not a
//                 deliberate difference. Now applies to an existing line too, but only
//                 fills debet in if the line doesn't already have one - never reclassifies
//                 an already-classified line.
// 20260910 CL/SZ SST-776 follow-up (root cause identified during the SST-740 trace on
//                 20260908, but PR #584 only shipped the FileReservation/session-tenant half -
//                 this closes the other half): syncPuljeFilesToDatabase() only ever inserted a
//                 row for a filename it didn't already know, never checking whether a known
//                 filename still had a file behind it. A row orphaned by any pulje-file removal
//                 other than insertDoc.php's guarded attach (manual delete, a failed move, etc.)
//                 sat forever and got silently reused by a later unrelated upload that
//                 generated the same filename, showing that document's real PDF paired with
//                 a different document's vendor/amount/date/invoice number. Now deletes any
//                 pool_files row whose file is no longer in the pulje folder before checking
//                 what's missing (a failed scandir() bails out first, so it can't misread a
//                 read failure as "folder is empty" and wipe every row), and the insert is
//                 ON CONFLICT DO NOTHING now that includes/betweenUpdates.php adds a unique
//                 index on filename.
// 20260914 CDX/LAH Resolve transfer targets from their checkboxes so unsaved voucher lines receive data.
// 20260914 CDX/LH Reject stale metadata edits and show accepted values in the pool.
// 20260915 CL/Sawaneh Attach selected (chooseMultipleBilag) still read the pre-multi-line field ids
//                     (newEntry*/existingEntry*), so typed date/description/accounts/amount were never
//                     sent and file data replaced them. Now collects every row_<id>_* field of the first
//                     checked line via _collectRow(), and file data (JS, pool_files, .info) only fills
//                     fields the user left empty on a new line. A typed "0" counts as typed, and
//                     other checked saved lines are saved via the Save path before the attach.
// 20260916 CDX/LAH Keep the selected new voucher row visible above collapsed existing lines.
// 20260917 CDX/LAH Preserve new voucher fields, including accounts, when opening a pool preview.
// 20260918 LOE SD-700 Keep the pool list order and position when opening a bilag.
// 20260921 CDX/PHR Preserve commas in selected document filenames by preferring poolFile arrays.
// 20260922 CL/LAH Leverandørforslag fra AI-scan: vendor_* columns added to both pool_files
//                 CREATE TABLE IF NOT EXISTS fallbacks; the three scanning paths (single scan,
//                 'Opdatér alle', auto-extract on upload) now post the seller's CVR/IBAN/bank
//                 details with vendorScan=1 so extractInvoiceHandler.php can match the kreditor.
// 20260922 CL/LAH Kreditor-forslag (kravspec afsnit 6): "Overfør data" fills Kredit with K+kontonr for
//                 cvr/bank/name>=0.80 matches, offers a one-click suggestion below that, and a picker
//                 for ambiguous; "Indsæt valgte" defaults Kredit the same way. A Kredit the user
//                 already typed is never overwritten. Every value shown in the popup is HTML-escaped
//                 (invoice text from a scan could otherwise inject markup; found in Astra's review).
// 20261001 CL/NTR Missing-column fallbacks for pool_files.currency/manually_edited use ADD COLUMN IF NOT EXISTS so concurrent requests cannot fail.
// 20261001 CL/SZ SST-777 (CodeRabbit): the currency/manually_edited fallback ADD COLUMNs this PR
//                 added race against a second concurrent pool request doing the same existence
//                 check - now IF NOT EXISTS, so the loser of the race is a silent no-op instead of
//                 a logged/alerted db_modify() failure.
// 20261003 CL/SZ SD-714 Debet and Kredit get the journal's lookup panel, an F/D/K type field (new lines: Debet F, Kredit K) and the account's name and VAT code under them.
//                Saved as type + number ("K1234").
// 20261003 CL/SZ SD-714 Save posted to a hard-coded '/pblm/...' path outside the document root (e.g. an Apache Alias) and got 404.
//                The fallback is now relative to includes/documents.php.
// 20261003 CL/SZ SD-715 Each line warns when its kreditor already has the invoice number (open journal, posted, other pool document).
//                A line with nothing typed yet checks the document's own kreditor and number.
// 20261003 CL/SZ SD-716 Ctrl + arrow keys move between the fields of the entry rows, with the journal's implementation (fieldNavigation.js).
// 20261003 CL/SZ SD-716 "Gem og næste" (button, or Enter in a field) saves the rows one after another, attaches the document and opens the next document with its data transferred (docPoolSaveNext.js).
//                Dato, Debet, Kredit and Beløb are mandatory for it, "Spring over" opens the next document without saving, and the arrow keys outside a field switch document.
//                A new line gets the journal's next voucher number, as a new line in the journal does.
//                chooseMultipleBilag() takes an optional callback that runs instead of the redirect to the journal.
// 20261004 CL/SZ SD-716 A new row "Gem og næste" has already saved is sent with that line's id, so a retry after a failed attach doesn't create a second line.
//                transferDataFromSelectedFile({auto: true}) fills only empty fields, without the confirm popup, and takes Kredit only from a confident vendor match.
// 20261003 CL/SZ SD-717 "Arkivér" per document and for the selection (Del outside a field), "Vis arkiverede" and "Gendan" (docPoolArchive.js, poolArchive.php).
//                Archived documents are not in the normal list, not opened first (database or folder route), not in "Opdatér alle", and get no match colours in the archive.
//                pool_files.archived and archived_by added to both CREATE TABLE IF NOT EXISTS fallbacks.
// 20261003 CL/SZ SD-719 The list loads 50 rows at a time and the next page on scroll ("50 af 497", "Vis flere").
//                Search, sort and the match groups come from _docPoolData.php over every document; the renderers no longer compute matches.
//                Lookups by file name (poolAllRows()) also see the open and the ticked documents when they are not on a loaded page.
//                "Opdatér alle" fetches every file name.
//                Selecting a document switches in place (docPoolSwitch.js); the entry config moved inside kassebilagTopBar so it switches along.
// 20261003 CL/SZ SD-720 "Fordeling" adds a row of the same bilag with the remaining amount, with "Bilagsbalance" under the rows (docPoolSplit.js).
//                The row it copies is rendered once into <template id='poolSplitTemplate'>; the document's captured amount comes in saldiPoolSplit.
//                Any row id starting with "new" is saved as a new line, and "Gem alle" saves the rows one after another so pos follows the order shown.
//                chooseMultipleBilag()'s pre-save skips every new* row, not only "new": they are saved by then and would be saved twice as lines without a bilag.
//                A new row remembers the line it was saved as in _saveRowFetch(), so "Gem" or "Gem alle" again after a refused row updates that line instead of adding a second.
// 20261003 CL/SZ SD-721 Loads kreditorFromCvr.js: a supplier that is not a kreditor is created from the CVR register, offered with "Opret kreditor", or entered in the dialog.
// 20261003 CL/SZ SD-718 The Bilagsmatch combination search (pairs, triplets, quads of documents adding up to the line's amount) compares øre through lookup tables instead of four nested loops.
//                That takes it from 7.5 s to under 0.1 s with 500 documents.
//                Inside the sync window the pool folder is only read when its mtime changed.
//                An XML invoice is rendered through EasyUBL once and reused until the file changes.
// 20261003 CL/SZ SD-718 (CodeRabbit) The folder's mtime is read before the folder is listed, and that value is stored.
//                Reading it afterwards could mark a file added in between as seen until the 10-minute sync.
// 20261004 CL/SZ SD-718 (CodeRabbit) The folder's mtime is stored only after the listing succeeded and the rows were reconciled; a failed glob() stores nothing.
//                Whether that mtime is safe to store is decided by the time the listing started, not the time it ended, so a file added during a long scan isn't skipped.
//                An empty pool folder is a successful full sync too: it is recorded, so the next one waits its 10 minutes instead of running on every request.
//                A background list refresh that fails keeps the list shown, and with it a row being edited; only the first load shows the error.
// 20261003 CL/SZ SD-718 No folder work on the page load: the page and the list come from pool_files, and poolFolderSync() runs from includes/poolFolderSync.php right after the page is shown.
//                When that adds or removes documents (email, EasyUBL, UBL import, REST API), the list is fetched again in place.
//                A row being edited inline is not re-rendered by that refresh, also when the edit is opened while the list is being fetched: it is drawn once the edit is closed.
//                With no pool_files table yet, the full sync runs at once.
//                The default document is found in pool_files on Postgres too; the table check used the company's name as schema, so it always fell back to reading the folder.
// 20261003 CL/SZ SD-718 The Bilagsmatch combination search (pairs, triplets, quads of documents adding up to the line's amount) compares øre through lookup tables instead of four nested loops.
//                That takes it from 7.5 s to under 0.1 s with 500 documents.
//                Inside the sync window the pool folder is only read when its mtime changed.
//                An XML invoice is rendered through EasyUBL once and reused until the file changes.
// 20261003 CL/SZ SD-718 (CodeRabbit) The folder's mtime is read before the folder is listed, and that value is stored.
//                Reading it afterwards could mark a file added in between as seen until the 10-minute sync.
// 20261003 CL/SZ SD-723 The viewer and the card preview load the document through docFile.php (login and tenant checked) instead of its direct path.
// 20261003 CL/SZ SD-718 No folder work on the page load: the page and the list come from pool_files, and poolFolderSync() runs from includes/poolFolderSync.php right after the page is shown.
//                When that adds or removes documents (email, EasyUBL, UBL import, REST API), the list is fetched again in place.
//                A row being edited inline is not re-rendered by that refresh, also when the edit is opened while the list is being fetched: it is drawn once the edit is closed.
//                With no pool_files table yet, the full sync runs at once.
//                The default document is found in pool_files on Postgres too; the table check used the company's name as schema, so it always fell back to reading the folder.
// 20261004 LOE Report skipped duplicates, backfill missing hashes, and serialize folder sync with uploads.
// 20261004 CL/SZ SD-718 (CodeRabbit) The folder's mtime is stored only after the listing succeeded and the rows were reconciled; a failed glob() stores nothing.
//                Whether that mtime is safe to store is decided by the time the listing started, not the time it ended, so a file added during a long scan isn't skipped.
//                An empty pool folder is a successful full sync too: it is recorded, so the next one waits its 10 minutes instead of running on every request.
//                A background list refresh that fails keeps the list shown, and with it a row being edited; only the first load shows the error.
// 20261005 CL/SZ SD-716 openPoolFile() opens a clicked document with its own data when nothing was typed in the new line (window.poolFreshDocumentUrl()).
// 20261005 CL/SZ SD-716 A document no longer in the pool (saved from another tab) is refused before a line is written, with 5253 "Dokumentet er ændret".
// 20261005 CL/SZ SD-719 The search in the list finds an amount as shown (5,03 or 1.234,56), as the server's search does (poolListSearch()).
// 20261005 CL/SZ SD-719 Full-pass re-run: poolShowCurrent() restores the list's scroll position after renderCurrentView() resets it, so clicking an already-visible row no longer jumps the list.
// 20261006 CL/SZ SD-720 "Gem alle" on a split bilag stays on the page instead of reloading as its first line, so "Gem og næste" afterwards attaches the document to every row, not just the first.
// 20261006 CL/SZ SD-719 window.poolStillListed() asks the list endpoint whether a document is still in the pool (docPoolSaveNext.js checks it before saving).
// 20261005 CL/SZ SD-727 The folder sync hashes a batch of rows that have no content hash (poolContentHashBackfill()).
// 20261005 CL/SZ SD-727 An upload whose document is in the pool already says so (5407 "Findes allerede i puljen") and opens that one, instead of "uploadet" for a copy the next load drops.
// 20261006 CL/SZ SD-719 Opening a document on a new line with nothing typed keeps the line's date and amount for the match groups, so the first click no longer drops "Dato match" / "Kombination fundet" and re-sorts the list.
// 20261006 CL/SZ SD-718 "Kombination fundet" shows when every document of the combination is a date match too (they are listed under "Dato match").
// 20261007 CL/SZ SD-718 "Kombination fundet (N bilag giver …)" counts the documents of the combination it shows and selects, not every document in any combination.
// 20261007 CL/SZ SD-719 The first page of the list comes with the page (poolListData()), so the list shows without a second request; it is used only when
//                the browser would have asked for exactly that page (no stored search, more loaded rows, ticked documents or archive view) and not for a page from history.
// 20261006 CL/SZ SD-722 After "Overfør data" (OK or Annuller) the cursor is back in the line (window.poolFocusNewLine()), so Enter takes the suggestion or saves.
// 20261009 CL/SZ SD-719 On a low screen the upload box (#fixedCell) gives way to the list instead of squeezing it to nothing (docpool.css);
//                #fixedBottom fills the cell (not the left panel's width in px), so the cell's scrollbar doesn't cut off its right edge.
// 20261006 LOE SST-858 A bilag is deleted, renamed and inventoried by the name it actually has, so a
//                 file stored as AArsoversigt.PDF is removed from the pulje folder too and does not
//                 return from the next folder sync; its .info/.xml side files follow whatever their
//                 spelling, the rename keeps the metadata row instead of writing a lower case ghost,
//                 and the missing-row check sees .PDF and .XML like the sync does.
// 20261008 LOE SST-858 An xml bilag that shares its base name with a pdf is a bilag of its own, so deleting
//                 it removes the xml itself, and deleting the pdf no longer takes the xml with it. Only
//                 the .info written beside a pdf follows it.
// 20261003 CL/SZ SD-713 "Åbn i nyt vindue" opens the document alone in the shared 'saldiBilag' window (docWindow.php), which follows the selection.
//                The viewer here collapses while that window is open.
// 20261003 CL/SZ SD-722 Loads poolCapture.js: "Aflæst" on the fields "Overfør data" fills with what the extraction read, the contra account suggested under Debet, "×" to reject, and "Rapportér fejl i aflæsning".
//                pool_files.capture_raw, capture_values and captured added to both CREATE TABLE IF NOT EXISTS fallbacks.
// 20261004 CL/SZ SD-725 A VAT code field per side of each row (dvat/kvat + row number, as in the journal), so the lookup panel fills it when an account is chosen.
//                It shows the saved code, else the account's own; "Gem", "Gem og næste" and attach send it as debetvat/kreditvat.
// 20261004 CL/SZ SD-726 The user's "Ctrl + pil op/ned" from the journal's gear box comes in window.saldiShortcuts.
//                With "Gem og gå til næste/forrige", Ctrl+↓ does what Enter does and Ctrl+↑ saves and opens the previous document (docPoolSaveNext.js).
// 20261004 CL/SZ SD-727 The periodic folder sync (every 10 minutes) deletes documents archived 12 months ago (poolArchivePurge()).
//                The archive shows the date each document will be deleted.
// 20261004 CL/SZ SD-727 A copy of an archived document arriving in the pool folder restores the archived one (the copy is still dropped, MB-42).
//                poolFolderSync() reports that as a change, so the open pool fetches its list again.
// 20261004 CL/SZ Pool account check: a save refused for an account that doesn't exist marks Debet / Kredit with what is wrong (poolMarkFields(), docPoolSaveNext.js).
//                A refused attach shows the server's message (<pool-account-problem>) instead of the general error, and nothing is attached.
// 20261007 CL/SZ SD-713 A reloaded or restored document window gets the pool's current document; a script run again closes its previous channel.
// 20261014 CL/NTR SD-713 The document window is opened with 'popup=yes' only and sized and placed by the browser. Explicit width/height/left/top, choosing another screen
//                  and remembering a place were tried and dropped: they misplaced the window in Firefox, Chrome and Brave on mixed-scale screens.
// 20261014 MJ SST-868 The insert response is read for the redirect insertDoc.php actually writes -
//                  a window.location.replace(...) call, not an assignment - so leaving the pool after
//                  an attach is no longer indistinguishable from reloading it after a silent failure.
//                  A non-2xx answer carrying a message shows that message instead of the generic one.
// 20261015 CL/SZ SD-719 (CodeRabbit) poolParams goes into the list script as a JSON string, so a poolFile with ' or </script> can't break out of it.
// 20261015 CL/SZ SD-719 (CodeRabbit) poolSetLineContext() reloads as many rows as were loaded (200 per request) and keeps the scroll position, and returns its promise
//                so the in-place switch shows the open document after the reload, not before it. It holds poolLoading meanwhile, so a scroll to the end
//                of the shorter list doesn't fetch a page that makes the reload's own pages stale.
// 20261015 CL/SZ SD-719 (CodeRabbit) A reload overtaken by a newer one stops paging and leaves the scroll position to the newer one,
//                and a switch on the same line gets the reload still running, so it shows its document after that reload.
// 20261015 CL/SZ SD-719 (CodeRabbit) A cached XML preview (SD-718) is served through docFileUrl() like a fresh one, so it gets docFile.php's check and the "Åbn i nyt vindue" button.
// 20261015 CL/SZ SD-720 (CodeRabbit) "Gem alle" on a split bilag ticks only the rows it created; a line that was already there keeps the box as the user left it.
// 20261015 CL/SZ SD-720 (CodeRabbit) The document total for "Fordeling" is read from the newest pool_files row of that name, so an old duplicate can't give it.
// 20261016 CL/SZ SD-720 (CodeRabbit) "Gem" and "Gem alle" refuse an amount the save can't read (5090), as "Gem og næste" does; empty and 0 are still saved.
//                A split row that is saved already is saved again before the attach too, so edits made to it since are not lost.
// 20261020 CL/SZ SD-720 (CodeRabbit) A new row saved by a "Gem alle" or "Gem og næste" that then failed on a later row gets its line id in its "attach here"
//                box; attaching the document to it made a second line. "Gem" and "Gem alle" refuse a dot that is not a thousands separator
//                ("12.50" was saved as 1250) and a space inside the amount.
// 20261022 CL/SZ SD-725 (CodeRabbit) The VAT field gets the other side's saved code too, so a blank chosen next to it stays blank (poolVatShown()).
// 20261022 CL/SZ MB-91 The list's "Indsæt" refuses the attach while a "Fordeling" row isn't saved (5451), with the cursor in that row; nothing is saved or attached.
//                It saved only the first row and left the unsaved split rows out without a word. "Gem og næste" is unchanged.
// 20261029 CL/LH "Opdatér alle" scans only the documents not read yet (poolListData() unscanned=1), not the whole pool again.
// 20261030 CDX/NTR Stop bulk extraction when the unscanned list cannot be loaded, so captured documents are never retried from cached rows.
// 20261110 CDX/ASR Confine viewed pool files to the pool and bind XML previews to their session-authorized originals.
// 20261110 CL/SZ SST-949 A row or card edit refused by the save shows the server's reason (<pool-save-problem>) instead of only "Status: 422".
//                A refused account says which account (pool.account_not_usable); an unchanged stored one no longer refuses the save (poolMetadataSave()).
// 20261113 CL/LH SST-949 The refused save's message is read with findtekst_utf8(), so æøå survive json_encode() on a LATIN9 regnskab.
// 20261118 CL/MMR SST-930 With "AI scan" on, the page reads the unread rows the folder sync added (poolFolderSyncAdded(), poolReadDocuments()).
// 20261124 CL/LH The row and card editors' save no longer refuses an edit for the stored account the user left alone (poolMetadataEditedAccount()).
//                A refused save says why (<pool-save-problem>, poolMetadataErrorText()) instead of "Fejl ved gemning (Status: 422)".
//                The edit button passes its values as JavaScript strings (poolOnclickArg()), and the date input escapes its value, so a " or ' in a subject or a stored date no longer breaks out.
// 20261128 LH Escape all row and card inline onclick arguments via poolOnclickArg(), and escape the saved row's date cell.
// 20261130 CL/MMR SST-930 (CodeRabbit) Conflict-safe in-window insert; fakturanr. "0" kept; activeOnly=1 on automatic readings; bulk read retries skipped documents that are still unsaved.
// 20261202 CL/MMR SST-930 (review) poolFolderSyncInsert() returns null for a failed MySQL insert; poolBackgroundRefresh is set during the background list fetches.
// 20261203 CL/MMR SD-890 The account lookup gets the texts for a short debitor/kreditor search: prefixSearchHint (account.lookup.prefix_hint) when two characters only matched the start of the account number and name, shortSearchHint (account.lookup.too_short) for one character, letterOrDigitHint (account.lookup.no_letter_or_digit) for a term without a letter or digit.
// 20261207 CL/LH An XML file in the pool reads the EasyUBL key from the master database (db_select()'s $global), where includes/opdat_5.0.php stores it, so it is shown readable again.
//                The integration had removed the include of connect.php that switched to the master database for this query.
// 20261208 CL/MMR SST-930 (Codex) No new globals (poolFolderSyncAddedNames(), poolFolderSyncIsMysql()); ifset() for array reads; the lookup catches mysqli_sql_exception.
// 20261209 CL/MMR SST-930 (review) poolFolderSyncInsert() runs inside db_with_exceptions(), so the same failure again within the minute returns null instead of stopping the JSON answer.
//                 "Opdatér alle" also reads the documents whose reading failed on this page (poolReadFailed), and counts the documents the arrival reading saved for it.
//                 A later read that saves, finds no data or finds the document archived takes it off that list, and an archived document is not counted as processed.
//                 Every automatic extract passes poolReadClaim(), which refuses a document being read, saved, or found empty or archived on this page (poolReadSettled).
//                 A click on "Opdatér alle" opens again the listed documents found empty or archived before the click, so a restored unread document is read.
// 20261211 CL/MMR SST-930 (review) poolFolderSyncAdded() lets the database match each row to its noted name (CASE ... THEN its index), so a name outside US-ASCII such as faktura_ø.pdf is found on a LATIN9 connection too, where db_escape_string() sends it as Windows-1252 (MB-135).
// 20261216 CL/MMR SST-930 Merge of master: the escaping closure in poolFolderSyncAdded() has its statement on its own line (php-statements guardrail), no behaviour change.

include_once(__DIR__ . "/poolAmountNormalizer.php");
include_once(__DIR__ . "/poolContentHash.php");
require_once __DIR__ . "/poolUpload.php";
require_once __DIR__ . "/poolMetadata.php";
include_once(__DIR__ . "/docFileFunc.php");
require_once __DIR__ . '/documentAccess.php';
include_once(__DIR__ . "/poolVendorSuggestion.php");
include_once(__DIR__ . "/../kreditorFromCvr.php");
include_once(__DIR__ . "/poolCapture.php");
include_once(__DIR__ . "/poolAccountInfo.php");
include_once(__DIR__ . "/../database/compatibility.php");
include_once(__DIR__ . "/../../finans/kassekladde_includes/journalHistory.php");
include_once(__DIR__ . "/../../finans/kassekladde_includes/shortcutProfile.php");
/**
 * Log message to a file in temp/$db/docPool.log
 */
if (!function_exists('docPoolLog')) {
	function docPoolLog($message) {
		global $db;
		// Define custom log file path
		$logDir = __DIR__ . '/../../temp/' . ($db ?? 'unknown_db');
		if (!file_exists($logDir)) {
			if (!@mkdir($logDir, 0777, true) && !is_dir($logDir)) {
				// Fallback to error_log if directory creation fails
				error_log("docPoolLog: Failed to create $logDir - " . $message);
				return;
			}
		}
		$logFile = $logDir . '/docPool.log';
		
		// Add timestamp if not present and not a special header
		if (strpos($message, '===') === false) {
			$time = date('Y-m-d H:i:s');
			// Check if message already starts with a timestamp-like pattern
			if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $message)) {
				$message = "$time $message";
			}
		}
		
		// Add newline if not present
		if (substr($message, -1) !== "\n") {
			$message .= "\n";
		}
		
		error_log($message, 3, $logFile);
	}
}

/**
 * A pool file name as pool_files holds it: a bare name, never a path.
 *
 * A name that carries a directory part is refused rather than trimmed, so a request cannot make the
 * delete, the rename or the unlink below reach a file outside the pulje folder. A value that is not a
 * scalar (a request that sends unlinkFile[]=... arrives as an array) is refused as well.
 *
 * @param mixed $filename The name to check.
 * @return string The bare name, or '' when it is empty, a dot name, not a scalar, or carries a path.
 */
function poolFileName($filename) {
	if (!is_scalar($filename)) return '';
	$filename = trim((string)$filename);
	if ($filename === '' || $filename === '.' || $filename === '..') return '';
	if (strpos($filename, '/') !== false) return '';
	if (strpos($filename, '\\') !== false) return '';
	return $filename;
}

/**
 * Every file in the pulje folder that shares the given name's base name.
 *
 * The document itself, an xml bilag that happens to share the base name, and the .info metadata written
 * beside a pdf. They are not one document: a pdf and an xml of the same base name are two bilag, each
 * with its own row, and only the .info belongs to the pdf it was written beside. The folder is listed
 * once and the base names are compared without regard to case, because the file system is case
 * sensitive and the metadata is written from the base name the document was stored under: AArsoversigt.PDF
 * has AArsoversigt.info next to it, while "AArsoversigt" . ".pdf" points at nothing.
 *
 * @param string $puljePath The pulje folder.
 * @param string $filename The document's name.
 * @return string[] The names sharing that base name; empty when the name is refused or the folder cannot be read.
 */
function poolFileCompanions($puljePath, $filename) {
	$name = poolFileName($filename);
	if ($name === '' || !is_dir($puljePath)) return array();
	$files = scandir($puljePath);
	if ($files === false) return array();
	$base = pathinfo($name, PATHINFO_FILENAME);
	$companions = array();
	foreach ($files as $file) {
		if ($file === '.' || $file === '..') continue;
		$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		if ($ext !== 'pdf' && $ext !== 'xml' && $ext !== 'info') continue;
		if (strcasecmp(pathinfo($file, PATHINFO_FILENAME), $base) !== 0) continue;
		$companions[] = $file;
	}
	return $companions;
}

/**
 * Whether a file is a side file of a document rather than a document itself.
 *
 * Only the .info metadata is written beside a pdf and follows it. A pdf and an xml are first-class
 * documents that may share a base name, so neither is ever a side file of the other.
 *
 * @param string $file The file name.
 * @return bool True for the .info extension, in any case.
 */
function poolIsSideFile($file) {
	return strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'info';
}

/**
 * Which pdf in the folder a side file belongs to, by its exact base name.
 *
 * Two documents in one pool can share a base name in different cases (X.PDF and x.pdf). A side file
 * is written next to the pdf it belongs to and its base is spelled exactly like that pdf's, so X.info
 * belongs to X.PDF and x.info to x.pdf. A side file whose exact base names a pdf that is being kept
 * must stay where it is.
 *
 * @param string[] $files The same-base file names present in the folder.
 * @param string $companion The side file being considered.
 * @return string The name of the owning pdf, or '' when no pdf carries that exact base name.
 */
function poolSideFileOwner($files, $companion) {
	$base = pathinfo($companion, PATHINFO_FILENAME);
	foreach ($files as $file) {
		if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf') continue;
		if (pathinfo($file, PATHINFO_FILENAME) === $base) return $file;
	}
	return '';
}

/**
 * The pdf a rename acts on, among the files that share the document's base name.
 *
 * The selected file itself while the folder holds it under that name; otherwise the pdf whose base
 * name is spelled exactly like the row's, which is what the old rename left behind when it wrote a row
 * under a lower case name. A base name that differs in case is a different document, so a differently
 * cased pdf is never picked up here.
 *
 * @param string[] $files The files in the pulje folder.
 * @param string $poolFile The name the row and the form carry.
 * @param string $origBase The base name of that name.
 * @return string The pdf to rename, or '' when the folder holds none of that base name.
 */
function poolRenameTarget($files, $poolFile, $origBase) {
	$fallback = '';
	foreach ($files as $file) {
		if ($file === '.' || $file === '..') continue;
		if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf') continue;
		if ($file === $poolFile) return $file;
		if (pathinfo($file, PATHINFO_FILENAME) === $origBase) $fallback = $file;
	}
	return $fallback;
}

/**
 * Whether a file is moved along with the pdf the rename acts on.
 *
 * The selected pdf itself, and the .info that belongs to it. An xml of the same base name is a bilag of
 * its own and stays where it is, a side file owned by another pdf stays, and nothing moves when the
 * rename has no target.
 *
 * @param string[] $files The files in the pulje folder.
 * @param string $renameTarget The pdf being renamed, '' when there is none.
 * @param string $file The file being considered.
 * @return bool True when the file is part of the renamed document.
 */
function poolRenameMoves($files, $renameTarget, $file) {
	if ($renameTarget === '' || $file === '') return false;
	if (!poolIsSideFile($file)) return $file === $renameTarget;
	$owner = poolSideFileOwner($files, $file);
	return $owner === '' || $owner === $renameTarget;
}

/**
 * Removes the file the name points to, together with the .info metadata written beside it.
 *
 * The exact name wins; only when no file carries it is a name that differs in case accepted, which is
 * what a row written by the old rename left behind. The document the name points to is always removed:
 * a pdf and an xml that share a base name are two bilag, each with its own row, so neither stands in
 * for the other. Only the .info written beside a pdf follows it, and it is left alone while another pdf
 * carries that exact base name, since it is that document's metadata.
 *
 * @param string $puljePath The pulje folder.
 * @param string $filename The document's name.
 * @return array{
 *   deleted: string[],  The names removed from the folder.
 *   missing: string[],  The names that were not there, or could not be removed.
 *   refused: string,    The name as it arrived when it carries a path, otherwise ''. A name that is not
 *                       a string at all is reported as its type.
 *   name: string,       The name the document was resolved to, '' when it was refused or not there.
 * }
 */
function poolDeleteFiles($puljePath, $filename) {
	$result = array('deleted' => array(), 'missing' => array(), 'refused' => '', 'name' => '');
	$name = poolFileName($filename);
	if ($name === '') {
		$result['refused'] = is_scalar($filename) ? (string)$filename : gettype($filename);
		return $result;
	}
	$companions = poolFileCompanions($puljePath, $name);
	if (!in_array($name, $companions, true)) {
		$sameName = '';
		foreach ($companions as $companion) {
			if (strcasecmp($companion, $name) === 0) $sameName = $companion;
		}
		if ($sameName === '') {
			$result['missing'][] = $name;
			return $result;
		}
		$name = $sameName;
	}
	$result['name'] = $name;
	if (file_exists("$puljePath/$name")) {
		if (unlink("$puljePath/$name")) $result['deleted'][] = $name;
		else $result['missing'][] = $name;
	} else {
		$result['missing'][] = $name;
	}
	foreach ($companions as $companion) {
		# a pdf and an xml that share a base name are two bilag, and only the .info written beside a pdf is
		# a side file, so neither document is removed or held back on account of the other
		if (!poolIsSideFile($companion)) continue;
		if ($companion === $name) continue;
		$owner = poolSideFileOwner($companions, $companion);
		if ($owner !== '' && $owner !== $name) continue;
		if (unlink("$puljePath/$companion")) $result['deleted'][] = $companion;
		else $result['missing'][] = $companion;
	}
	return $result;
}

/**
 * Deletes a bilag from the pulje folder and its pool_files rows.
 *
 * The row is deleted even when the file was already gone, so a row orphaned by an earlier removal does
 * not keep the list showing a document that is not there. When the request name and the file on disk
 * differ in case - a row the old rename left behind - both spellings are deleted: only one of them can
 * be the document, and a row that points at a file that is gone is what the list must not keep.
 *
 * @param string $puljePath The pulje folder.
 * @param string $filename The document's name.
 * @return array{
 *   deleted: string[],  The names removed from the folder.
 *   missing: string[],  The names that were not there, or could not be removed.
 *   refused: string,    The name as it arrived when it carries a path, otherwise ''.
 *   name: string,       The name the document was resolved to, '' when it was refused or not there.
 *   row: string[],      The pool_files rows that were deleted; empty when the name was refused.
 * }
 */
function poolDeleteDocument($puljePath, $filename) {
	$result = poolDeleteFiles($puljePath, $filename);
	$result['row'] = array();
	$names = array();
	$requested = poolFileName($filename);
	if ($requested !== '') $names[] = $requested;
	if (isset($result['name']) && $result['name'] !== '' && $result['name'] !== $requested) $names[] = $result['name'];
	if ($names) {
		$quoted = array();
		foreach ($names as $name) $quoted[] = "'" . db_escape_string($name) . "'";
		$qtxt = "DELETE FROM pool_files WHERE filename IN (" . implode(', ', $quoted) . ")";
		// We execute directly because the table should exist (synced on load) and schema checks might be unreliable
		@db_modify($qtxt, __FILE__ . " line " . __LINE__);
		$result['row'] = $names;
	}
	return $result;
}

/**
 * Whether the pulje folder still holds a document for this base name, whatever the spelling.
 *
 * Used by the orphan cleanup: an .info file whose document is gone is the only thing that may be
 * removed, and the old test - file_exists("$baseName.pdf") - answered no for every .PDF document,
 * which deleted the side file of a bilag that was still in the pool.
 *
 * @param string $puljePath The pulje folder.
 * @param string $filename The name of the .info file being considered.
 * @return bool True when a pdf or xml file with the same base name is there.
 */
function poolDocumentExists($puljePath, $filename) {
	foreach (poolFileCompanions($puljePath, $filename) as $companion) {
		$ext = strtolower(pathinfo($companion, PATHINFO_EXTENSION));
		if ($ext === 'pdf' || $ext === 'xml') return true;
	}
	return false;
}


/**
 * Sync files from pulje directory to pool_files database table.
 * This runs once on page load and adds any missing PDF files to the database.
 */
function syncPuljeFilesToDatabase($docFolder, $db) {
	$poolDir = "$docFolder/$db/pulje";
	if (!is_dir($poolDir)) {
		return;
	}
	$lock = poolUploadLock($poolDir);
	try {
		syncPuljeFilesToDatabaseUnlocked($docFolder, $db);
	} finally {
		fclose($lock);
	}
}

/** @return void Synchronize while the caller holds the pool ingestion lock. */
function syncPuljeFilesToDatabaseUnlocked($docFolder, $db) {
	global $db_type;
	$puljePath = "$docFolder/$db/pulje";
	
	$skip = get_settings_value("skip_sync", "docs", 0);
	if (date('U') - $skip > 600) $skip = 0;
	
	if ($skip) {
		return;
	}
	// Always clean up .info files if directory exists (do this before any early returns)
	if (is_dir($puljePath)) {
		$infoFiles = glob("$puljePath/*.info");
		if ($infoFiles) {
			foreach ($infoFiles as $infoFile) {
				if (is_file($infoFile)) {
					unlink($infoFile);
					docPoolLog("syncPuljeFilesToDatabase: Deleted info file: $infoFile");
				}
			}
		}
	}
	
	// Check if directory exists
	if (!is_dir($puljePath)) {
		return;
	}
	
	// Ensure pool_files table exists
	$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'pool_files'";
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " line " . __LINE__))) {
		// Create table (use IF NOT EXISTS to prevent race condition errors)
		$qtxt = "CREATE TABLE IF NOT EXISTS pool_files (
			id serial NOT NULL,
			filename varchar(255) NOT NULL,
			subject text,
			account varchar(50),
			amount varchar(50),
			norm_amount numeric(15,3),
			file_date varchar(50),
			invoice_number varchar(100),
			description text,
			manually_edited boolean NOT NULL DEFAULT false,
			currency varchar(10),
			updated timestamp DEFAULT CURRENT_TIMESTAMP,
			vendor_name text,
			vendor_cvr varchar(20),
			vendor_iban varchar(40),
			vendor_konto_id integer,
			vendor_match varchar(10),
			vendor_score numeric(4,3),
			content_sha256 char(64),
			archived timestamp,
			archived_by integer,
			capture_raw text,
			capture_values text,
			captured timestamp,
			PRIMARY KEY (id),
			UNIQUE(filename)
		)";
		db_modify($qtxt, __FILE__ . " line " . __LINE__);
	} else {
		// Table exists, check for missing columns and add them
		$qtxt = "SELECT column_name FROM information_schema.columns
				 WHERE table_schema = 'public' AND table_name = 'pool_files' AND column_name = 'invoice_number'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " line " . __LINE__))) {
			@db_modify("ALTER TABLE pool_files ADD COLUMN invoice_number varchar(100)", __FILE__ . " line " . __LINE__);
		}

		$qtxt = "SELECT column_name FROM information_schema.columns
				 WHERE table_schema = 'public' AND table_name = 'pool_files' AND column_name = 'description'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " line " . __LINE__))) {
			@db_modify("ALTER TABLE pool_files ADD COLUMN description text", __FILE__ . " line " . __LINE__);
		}

		// 20261001 NTR We need a centralised "ensurance" of data structure, normally this would go in betweenUpdates.php, but until we have a proper migration system, we need to ensure that the columns exist here as well. This is because poolMetadataSave() and poolMetadataVersion() will read/write these columns unconditionally, and if they don't exist, it will cause a hard failure.

		// 20260916 SZ SST-777 (CodeRabbit): poolMetadataSave()/poolMetadataVersion() read and
		// write currency and manually_edited unconditionally on every pool_files row - a
		// tenant whose table predates either column would hard-fail on the very first save.
		$qtxt = "SELECT column_name FROM information_schema.columns
				 WHERE table_schema = 'public' AND table_name = 'pool_files' AND column_name = 'currency'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " line " . __LINE__))) {
			@db_modify("ALTER TABLE pool_files ADD COLUMN IF NOT EXISTS currency varchar(10)", __FILE__ . " line " . __LINE__);
		}

		$qtxt = "SELECT column_name FROM information_schema.columns
				 WHERE table_schema = 'public' AND table_name = 'pool_files' AND column_name = 'manually_edited'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " line " . __LINE__))) {
			@db_modify("ALTER TABLE pool_files ADD COLUMN IF NOT EXISTS manually_edited boolean NOT NULL DEFAULT false", __FILE__ . " line " . __LINE__);
		}
	}
	
	// Get all PDF and XML files from the pulje directory. The mtime is taken first: a file added while
	// the folder is read then changes the mtime again, so the next load reads the folder once more.
	$observedMtime = poolFolderMtime($puljePath);
	$scanStart = time();

	if (poolContentHashEnsureSchema()) {
		poolUploadBackfillHashes($puljePath);
	}

	$pdfFiles = [];
	$files = scandir($puljePath);
	// scandir() returns false on a read failure (permission issue, a disconnected
	// owncloud mount, etc.) rather than an empty array - treating that the same as
	// "genuinely empty" would make the orphan cleanup below delete every pool_files row
	// for this tenant on a transient read failure. Bail out instead; nothing to sync.
	if ($files === false) {
		docPoolLog("syncPuljeFilesToDatabase: scandir($puljePath) failed, skipping sync");
		return;
	}
	foreach ($files as $file) {
		if ($file === '.' || $file === '..') continue;
		$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		if ($ext === 'pdf' || $ext === 'xml') {
			$pdfFiles[] = $file;
		}
	}

	// Drop any pool_files row whose file is no longer in the pulje folder, before
	// looking at what's missing. insertDoc.php only deletes a row when a pool file is
	// attached via its own guarded move (SST-740); any other removal (manual delete, a
	// failed move, etc.) left the row behind forever, so a later unrelated upload that
	// happened to generate the same filename (e.g. recurring vendor + date, like NETS/META)
	// silently inherited that stale row's vendor/amount/date/invoice number - the customer
	// then saw the right PDF paired with a different document's metadata. This must run
	// even when the pulje folder is now empty, so it's before the empty-check below.
	//
	// Excludes rows updated in the last 60 seconds: moveDoc.php (and other writers) always
	// write the file to disk before inserting its pool_files row, but this function's own
	// scandir() snapshot above is taken before that INSERT, not atomically with it - a
	// concurrent request's file+row could land in that gap, and without this grace window
	// the row would look orphaned (not in our snapshot) and get deleted despite its file
	// now genuinely being on disk. The next sync pass sees it correctly once the snapshot
	// catches up, so this only ever delays cleanup of a real orphan by at most one pass.
	if ($pdfFiles) {
		$onDiskEscaped = array_map(function($f) { return "'" . db_escape_string($f) . "'"; }, $pdfFiles);
		$onDiskClause = "filename NOT IN (" . implode(',', $onDiskEscaped) . ")";
	} else {
		$onDiskClause = "1=1";
	}
	$recentGuard = ($db_type == 'mysql' || $db_type == 'mysqli')
		? "(updated IS NULL OR updated < (NOW() - INTERVAL 60 SECOND))"
		: "(updated IS NULL OR updated < (NOW() - INTERVAL '60 seconds'))";
	db_modify("DELETE FROM pool_files WHERE ($onDiskClause) AND $recentGuard", __FILE__ . " line " . __LINE__);

	if (empty($pdfFiles)) {
		// A successful scan of an empty folder: recorded, so the next full sync waits its 10 minutes (CodeRabbit on #719)
		update_settings_value("skip_sync", "docs", date("U"), "Skip pool sync after initial run");
		poolFolderChanged($puljePath, true, $observedMtime, $scanStart);
		return;
	}

	// Get existing filenames from database in one query
	$escapedFiles = array_map(function($f) { return "'" . db_escape_string($f) . "'"; }, $pdfFiles);
	$inClause = implode(',', $escapedFiles);
	$qtxt = "SELECT filename FROM pool_files WHERE filename IN ($inClause)";
	$result = db_select($qtxt, __FILE__ . " line " . __LINE__);
	
	$existingFiles = [];
	while ($row = db_fetch_array($result)) {
		$existingFiles[$row['filename']] = true;
	}
	
	// Insert missing files
	foreach ($pdfFiles as $file) {
		if (!isset($existingFiles[$file])) {
			$fullPath = "$puljePath/$file";
			$baseName = pathinfo($file, PATHINFO_FILENAME);
			$fileDate = date("Y-m-d H:i:s", filemtime($fullPath));

			// MB-42: the same bilag lands here under several names (the mail client forwards it, the
			// uploader sanitises the name, the endpoint adds a random suffix). A filename is therefore
			// not an identity - the content hash is, and a row already holding this content means the
			// bilag is in the pool, so this file must not become a second row for it.
			$syncContentHash = poolContentHashColumnExists() ? poolContentHashForFile($fullPath) : '';
			if ($syncContentHash) {
				$syncDuplicate = db_fetch_array(db_select(
					"SELECT filename FROM pool_files WHERE content_sha256 = '" . db_escape_string($syncContentHash) . "' AND filename != '" . db_escape_string($file) . "' ORDER BY id LIMIT 1",
					__FILE__ . " line " . __LINE__
				));
				if ($syncDuplicate && is_file("$puljePath/" . $syncDuplicate['filename'])) {
					// The bilag is in the pool under another name and that file is really there, so this
					// copy is dropped. When the row's file is gone, the row is an orphan the cleanup above
					// removes (or one too recent for it to touch) and this file is the last copy of the
					// bilag - so it falls through and gets a row of its own instead of being removed.
					// SD-727: an archived bilag that arrives again is needed after all (e.g. a reminder), so it comes back to the list
					require_once __DIR__ . '/poolArchive.php';
					poolArchiveRestoreOnArrival($syncDuplicate['filename'], $file, 'folder');
					@unlink($fullPath);
					docPoolLog("syncPuljeFilesToDatabase: $file has the same content as " . $syncDuplicate['filename'] . ", file removed and no row inserted");
					continue;
				}
			}
			
			// Check for .info file for additional data
			$infoFile      = "$puljePath/$baseName.info";
			$subject       = $baseName;
			$account       = '';
			$amount        = '';
			$invoiceNumber = '';
			$description   = '';
			
			if (file_exists($infoFile)) {
				$lines   = file($infoFile, FILE_IGNORE_NEW_LINES);
				$subject = (isset($lines[0]) && trim($lines[0]) !== '') ? trim($lines[0]) : $baseName;
				$account = isset($lines[1]) ? trim($lines[1]) : '';
				$amount  = isset($lines[2]) ? trim($lines[2]) : '';
				if (isset($lines[3]) && trim($lines[3]) !== '') {
					$fileDate = trim($lines[3]);
				}
				$invoiceNumber = isset($lines[4]) ? trim($lines[4]) : '';
				$description   = isset($lines[5]) ? trim($lines[5]) : '';
			}
			// get date from file
			$fileDate = date("Y-m-d H:i:s", filemtime("$puljePath/$file"));

			// Insert into database. 
			// ON CONFLICT is PostgreSQL-only syntax; 
			// MySQL's basically equivalent no-op-on-duplicate-key is DUPLICATE KEY UPDATE id = id.
			$syncNormAmount = normalizePoolAmount($amount);
			$syncNormAmountSql = ($syncNormAmount === null) ? 'NULL' : db_escape_string((string) $syncNormAmount);
			$insertVerb =  'INSERT';
			$onConflictClause = ($db_type == 'mysql' || $db_type == 'mysqli') 
					? ' ON DUPLICATE KEY UPDATE id = id' 
					: ' ON CONFLICT (filename) DO NOTHING';
			$syncContentHashColumn = ($syncContentHash) ? ', content_sha256' : '';
			$syncContentHashSql = ($syncContentHash) ? ",\n\t\t\t\t'" . db_escape_string($syncContentHash) . "'" : '';
			$qtxt = "$insertVerb INTO pool_files (filename, subject, account, amount, norm_amount, file_date, invoice_number, description" . $syncContentHashColumn . ") VALUES (
				'" . db_escape_string($file) . "',
				'" . db_escape_string($subject) . "',
				'" . db_escape_string($account) . "',
				'" . db_escape_string($amount) . "',
				$syncNormAmountSql,
				'" . db_escape_string($fileDate) . "',
				'" . db_escape_string($invoiceNumber) . "',
				'" . db_escape_string($description) . "'" . $syncContentHashSql . "
			)$onConflictClause";
			// SST-930: note the file when this insert added its row
			$inserted = poolFolderSyncInsert($qtxt, $db);
			if ($inserted === null) {
				// The insert failed: return before the folder is stored as seen
				docPoolLog("syncPuljeFilesToDatabase: inserting the row for $file failed, the folder is read again on the next load");
				return;
			}
			if ($inserted) poolFolderSyncNoteAdded($file);
		}
	}
	// Rows an upload's extraction created have no content hash; a batch of them gets it here (MB-42, SD-727)
	poolContentHashBackfill($puljePath);
	// SD-727: documents archived 12 months ago are deleted here, with file and row, and written to audit_log and the pool log
	require_once __DIR__ . '/poolArchive.php';
	poolArchivePurge($puljePath, $db);
	update_settings_value("skip_sync", "docs", date("U"), "Skip pool sync after initial run");
	poolFolderChanged($puljePath, true, $observedMtime, $scanStart);
}

/**
 * The pool folder's modification time, read fresh from disk (SD-718).
 *
 * @param string $puljePath The tenant's pool folder.
 * @return int Unix time, or 0 when the folder doesn't exist or can't be read.
 */
function poolFolderMtime($puljePath) {
	clearstatcache(true, $puljePath);
	if (!is_dir($puljePath)) {
		return 0;
	}
	$mtime = filemtime($puljePath);
	return $mtime === false ? 0 : (int)$mtime;
}

/**
 * The pool folder's modification time, as stored after the last look at its contents (SD-718).
 * Adding or removing a file changes a folder's mtime, so comparing it is one stat() instead of listing the folder.
 * A time in the current second is never stored: a file added later in that same second would not change it.
 *
 * @param string   $puljePath The tenant's pool folder.
 * @param bool     $store     Store $mtime as seen, once the folder was read.
 * @param int|null $mtime     The mtime taken before the folder was read; null reads it now.
 * @param int|null $scanStart When the folder listing started; null is now. A file added after the listing in the
 *                            same second as $mtime leaves the mtime unchanged, so $mtime is only stored when it is
 *                            older than the start of the listing, however long the listing took.
 * @return bool True when the folder changed since the stored time (or nothing is stored yet).
 */
function poolFolderChanged($puljePath, $store = false, $mtime = null, $scanStart = null) {
	if ($mtime === null) {
		$mtime = poolFolderMtime($puljePath);
	}
	if ($store) {
		$scanStart = $scanStart === null ? time() : (int)$scanStart;
		$seen = ($mtime && $mtime < $scanStart - 1) ? $mtime : 0;
		update_settings_value("pool_dir_mtime", "docs", $seen, "Pool folder mtime when its files were last read");
		return false;
	}
	return !$mtime || (int)get_settings_value("pool_dir_mtime", "docs", 0) !== (int)$mtime;
}

function checkIfAllPoolFilesAreInDatabase() {
	global $db, $docFolder;
	$poolDir = "$docFolder/$db/pulje";
	if (!is_dir($poolDir)) {
		return;
	}
	$lock = poolUploadLock($poolDir);
	try {
		checkIfAllPoolFilesAreInDatabaseUnlocked();
	} finally {
		fclose($lock);
	}
}

/** @return void Check for missing rows while the caller holds the pool ingestion lock. */
function checkIfAllPoolFilesAreInDatabaseUnlocked() {
	$skip = get_settings_value("skip_sync", "docs", 0);
	if (date('U') - $skip > 600) $skip = 0;
	
	if (!$skip) {
		return;
	}
	global $db, $docFolder;
	$puljePath = "$docFolder/$db/pulje";
	// SD-718: inside the sync window, only read the folder when something was added or removed
	$observedMtime = poolFolderMtime($puljePath);
	if (!poolFolderChanged($puljePath, false, $observedMtime)) {
		return;
	}
	$scanStart = time();
	# 20261006 SST-858 glob("*.pdf") matches on a case sensitive file system, so a bilag stored as
	# AArsoversigt.PDF was never seen here - the one function whose job is to notice a file with no
	# row. The folder is listed and the extension classified the way syncPuljeFilesToDatabase() does.
	$files = array();
	$dirFiles = scandir($puljePath);
	// A failed listing is not an empty folder: nothing is stored, so the next load reads the folder again
	if ($dirFiles === false) {
		docPoolLog("checkIfAllPoolFilesAreInDatabase: scandir($puljePath) failed, the folder is read again on the next load");
		return;
	}
	foreach ($dirFiles as $dirFile) {
		if ($dirFile === '.' || $dirFile === '..') continue;
		$ext = strtolower(pathinfo($dirFile, PATHINFO_EXTENSION));
		if ($ext === 'pdf' || $ext === 'xml') $files[] = $dirFile;
	}
	if (!$files) {
		poolFolderChanged($puljePath, true, $observedMtime, $scanStart);
		return;
	}
	// select all files from db - must loop through all rows
	$dbFiles = [];
	$result = db_select("SELECT filename FROM pool_files", __FILE__ . " line " . __LINE__);
	while ($row = db_fetch_array($result)) {
		$dbFiles[$row['filename']] = true;
	}
	// add missing files to db
	foreach ($files as $file) {
		$file = basename($file);

		if (ifset($dbFiles, $file, false)) {
			continue;
		}
		// get date from file
		$fileDate = date("Y-m-d H:i:s", filemtime("$puljePath/$file"));
		// Same content check as syncPuljeFilesToDatabase(): a second copy of a bilag already in the
		// pool is dropped rather than inserted (MB-42).
		$contentHash = poolContentHashColumnExists() ? poolContentHashForFile("$puljePath/$file") : '';
		if ($contentHash) {
			$duplicateRow = db_fetch_array(db_select(
				"SELECT filename FROM pool_files WHERE content_sha256 = '" . db_escape_string($contentHash) . "' AND filename != '" . db_escape_string($file) . "' ORDER BY id LIMIT 1",
				__FILE__ . " line " . __LINE__
			));
			if ($duplicateRow && is_file("$puljePath/" . $duplicateRow['filename'])) {
				// SD-727: an archived bilag that arrives again comes back to the list
				require_once __DIR__ . '/poolArchive.php';
				poolArchiveRestoreOnArrival($duplicateRow['filename'], $file, 'folder');
				@unlink("$puljePath/$file");
				docPoolLog("checkIfAllPoolFilesAreInDatabase: $file has the same content as " . $duplicateRow['filename'] . ", file removed and no row inserted");
				continue;
			}
		}
		$contentHashColumn = ($contentHash) ? ', content_sha256' : '';
		$contentHashSql = ($contentHash) ? ", '" . db_escape_string($contentHash) . "'" : '';
		// SST-930 (CodeRabbit): conflict-safe insert, as in the full sync
		$onConflictClause = poolFolderSyncIsMysql() ? ' ON DUPLICATE KEY UPDATE id = id' : ' ON CONFLICT (filename) DO NOTHING';
		$query = "INSERT INTO pool_files (filename, file_date" . $contentHashColumn . ") VALUES ('" . db_escape_string($file) . "', '" . db_escape_string($fileDate) . "'" . $contentHashSql . ")" . $onConflictClause;
		$inserted = poolFolderSyncInsert($query, $db);
		if ($inserted === null) {
			// The insert failed: return before the folder is stored as seen
			docPoolLog("checkIfAllPoolFilesAreInDatabase: inserting the row for $file failed, the folder is read again on the next load");
			return;
		}
		if ($inserted) poolFolderSyncNoteAdded($file);
	}
	// Only now is the folder as seen: every file listed has its row
	poolFolderChanged($puljePath, true, $observedMtime, $scanStart);
}

/**
 * Brings pool_files in line with the pool folder, as page loads used to (SD-718: now called by includes/poolFolderSync.php after the page is shown).
 * The full sync runs at most every 10 minutes; in between, the folder is only read when its mtime changed.
 *
 * @param string $docFolder The documents root (owncloud, bilag or documents).
 * @param string $db        The tenant's database name.
 * @return bool True when rows were added or removed, so the list should be fetched again.
 */
function poolFolderSync($docFolder, $db) {
	$before = poolFilesSignature();
	$restoredBefore = ifset($GLOBALS, 'poolArchiveRestoredOnArrival', 0);
	poolFolderSyncAddedNames(null, true);
	// No table yet: the full sync creates it, so it runs now instead of waiting for the 10-minute window to end
	if ($before === '') update_settings_value("skip_sync", "docs", 0, "Skip pool sync after initial run");
	checkIfAllPoolFilesAreInDatabase();
	syncPuljeFilesToDatabase($docFolder, $db);
	// SST-930: when the prior signature is empty, clear the noted names, so the page does not read files recorded during initialization
	if ($before === '') poolFolderSyncAddedNames(null, true);
	// SD-727: a document restored because it arrived again changes neither the row count nor the highest id
	return poolFilesSignature() !== $before || ifset($GLOBALS, 'poolArchiveRestoredOnArrival', 0) !== $restoredBefore;
}

/**
 * Runs the sync's INSERT into pool_files through db_select() and tells whether it added the row (SST-930).
 * PostgreSQL: RETURNING filename; MySQL: the affected rows. A failed statement returns null and is written to the modify log.
 * db_with_exceptions() turns every failure into a RuntimeException, also the same error again within the minute,
 * where db_select() would otherwise stop the request.
 *
 * @param string $qtxt   The INSERT, ending in its ON CONFLICT / ON DUPLICATE KEY clause.
 * @param string $tenant The company's database, whose temp folder holds its modify log.
 * @return bool|null True when this statement inserted the row, false for the conflict no-op, null when the statement failed.
 */
function poolFolderSyncInsert($qtxt, $tenant) {
	$mysql = poolFolderSyncIsMysql();
	$tenant = trim((string)$tenant);
	$spor = __FILE__ . " line " . __LINE__;
	// MySQL: the INSERT; PostgreSQL: the INSERT with RETURNING filename
	$selectQuery = $mysql ? $qtxt : "$qtxt RETURNING filename";
	$exceptionText = null;
	try {
		$result = db_with_exceptions(function () use ($selectQuery, $spor) {
			return db_select($selectQuery, $spor);
		});
	} catch (\RuntimeException $e) {
		$result = false;
		// A mysqli_sql_exception is the previous one; a PostgreSQL error is read below with pg_last_error()
		$exceptionText = $e->getPrevious() ? $e->getPrevious()->getMessage() : null;
		error_log("poolFolderSyncInsert failed ($tenant): " . ($exceptionText !== null ? $exceptionText : $e->getMessage()) . " | " . $qtxt);
	}
	if ($result === false) {
		$link = db_query_connection(false);
		db_log_append(get_relative() . "temp/$tenant/.ht_modify.log", [
			"-- " . date("Y-m-d H:i:s") . ": " . $spor . "\n",
			"-- Fejl!! " . $qtxt . " | " . ($exceptionText !== null ? $exceptionText : ($mysql ? mysqli_error($link) : pg_last_error($link))) . ";\n",
		]);
		return null;
	}
	if ($mysql) {
		return mysqli_affected_rows(db_query_connection(false)) === 1;
	}
	return (bool)db_fetch_array($result);
}

/**
 * Whether the company's connection is MySQL/MariaDB, read from db_query_connection() (SST-930).
 *
 * @return bool True for a mysqli connection, false for PostgreSQL.
 */
function poolFolderSyncIsMysql() {
	return db_query_connection(false) instanceof mysqli;
}

/**
 * Notes a file whose row the folder sync added (SST-930).
 *
 * @param string $filename The document's file name in the pool folder.
 * @return void
 */
function poolFolderSyncNoteAdded($filename) {
	poolFolderSyncAddedNames($filename);
}

/**
 * The file names poolFolderSyncNoteAdded() noted in this request, in a static list (SST-930).
 *
 * @param string|null $filename A name to add, or null to only read the list.
 * @param bool        $reset    Empty the list first.
 * @return array<string, true> The names noted so far, as keys.
 */
function poolFolderSyncAddedNames($filename = null, $reset = false) {
	static $names = array();
	if ($reset) {
		$names = array();
	}
	if ($filename !== null) {
		$names[(string)$filename] = true;
	}
	return $names;
}

/**
 * The noted file names whose rows are unread: no snapshot, no amount, not corrected by hand (SST-930).
 * Names that are not valid UTF-8 are left out. The database matches each row to its noted name (CASE ... THEN its index),
 * so the comparison is made in the connection's own encoding: on a LATIN9 connection db_escape_string() sends a UTF-8
 * name as Windows-1252 (MB-135) and the row comes back in those bytes, while the answer keeps the folder's name.
 *
 * @return string[]|null File names; null when the lookup failed.
 */
function poolFolderSyncAdded() {
	$names = array_values(array_filter(array_map('strval', array_keys(poolFolderSyncAddedNames())), function ($name) {
		return preg_match('//u', $name) === 1;
	}));
	if (!$names) {
		return array();
	}
	$literals = array_map(function ($name) {
		return "'" . db_escape_string($name) . "'";
	}, $names);
	$inClause = implode(',', $literals);
	$indexCase = '';
	foreach ($literals as $index => $literal) {
		$indexCase .= " WHEN $literal THEN " . (int)$index;
	}
	$captureSelect = poolCaptureReady() ? ", captured" : "";
	$unread = array();
	// A failed lookup, also a mysqli_sql_exception, returns null (addedFailed)
	try {
		$result = db_select("SELECT CASE filename$indexCase END AS noted_index, amount, manually_edited$captureSelect FROM pool_files WHERE filename IN ($inClause)", __FILE__ . " line " . __LINE__);
	} catch (\mysqli_sql_exception $e) {
		$result = false;
		error_log("poolFolderSyncAdded failed: " . $e->getMessage());
	}
	if ($result === false) {
		docPoolLog("poolFolderSyncAdded: the unread lookup failed, " . count($names) . " new document(s) are left for \"Opdatér alle\"");
		return null;
	}
	while ($row = db_fetch_array($result)) {
		$index = ifset($row, 'noted_index');
		if ($index !== null && $index !== '' && empty(ifset($row, 'captured')) && trim((string)ifset($row, 'amount', '')) === '' && !poolMetadataIsManual($row)) {
			$unread[(int)$index] = true;
		}
	}
	return array_values(array_filter($names, function ($index) use ($unread) {
		return ifset($unread, $index, false);
	}, ARRAY_FILTER_USE_KEY));
}

/**
 * Number of pool_files rows and the highest id: changes when a row is added or removed.
 *
 * @return string '' when the table doesn't exist (yet).
 */
function poolFilesSignature() {
	global $db_type;
	$schema = ($db_type == 'mysql' || $db_type == 'mysqli') ? "DATABASE()" : "current_schema()";
	if (!db_fetch_array(db_select("SELECT table_name FROM information_schema.tables WHERE table_schema = $schema AND table_name = 'pool_files'", __FILE__ . " line " . __LINE__))) {
		return '';
	}
	$r = db_fetch_array(db_select("SELECT COUNT(*) AS n, MAX(id) AS m FROM pool_files", __FILE__ . " line " . __LINE__));
	return (int)$r['n'] . '|' . (int)$r['m'];
}

function docPool($sourceId,$source,$kladde_id,$bilag,$fokus,$poolFile,$docFolder,$docFocus){

	global $bruger_id,$db,$exec_path,$buttonStyle, $topStyle;
	global $params,$regnaar,$sprog_id,$userId,$bgcolor, $bgcolor5, $buttonColor, $buttonTxtColor;

	$poolTenantRoot = docFileTenantRoot($docFolder, $db);
	foreach ((array)$poolFile as $requestedPoolFile) {
		if ($requestedPoolFile === '') {
			continue;
		}
		if (!is_string($requestedPoolFile) || poolFileName($requestedPoolFile) !== $requestedPoolFile || str_contains($requestedPoolFile, "\0")) {
			docAccessDeny();
		}
		$requestedPoolPath = "$poolTenantRoot/pulje/$requestedPoolFile";
		if (file_exists($requestedPoolPath) && docAccessCanonicalPath("$poolTenantRoot/pulje", $requestedPoolPath) === null) {
			docAccessDeny();
		}
	}
	
	$afd = $beskrivelse = $debet = $dato = $fakturanr = $kredit = $projekt = $readOnly = $sag = $sum = NULL;
	$debetvat = $kreditvat = NULL;

	// SD-718: the folder sync no longer runs here; poolFolderSync() is called in the background once the page is shown

	((isset($_POST['unlink']) && $_POST['unlink']) || (isset($_GET['unlink']) && $_GET['unlink']))?$unlink=1:$unlink=0;
	$cleanupOrphans = if_isset($_GET, NULL, 'cleanupOrphans');
	$cleanup = get_settings_value("cleanup", "docs", 0);

	if ($cleanupOrphans && !$cleanup) {
		$puljePath = "$docFolder/$db/pulje";
		if (is_dir($puljePath)) {
			$files = scandir($puljePath);
			$count = 0;
			foreach ($files as $file) {
				if ($file == '.' || $file == '..') continue;
				
				$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
				
				// Look for .info files
				if ($ext === 'info') {
					$baseName = pathinfo($file, PATHINFO_FILENAME);
					
					// If the document it describes is gone. 20261006 SST-858: asked for
					// "$baseName.pdf" by name, which never exists for a document stored as .PDF, so
					// the side file of a bilag that is still in the pool was deleted and its
					// metadata with it.
					if (!poolDocumentExists($puljePath, $file)) {
						$infoFile = "$puljePath/$file";
						if (unlink($infoFile)) {
							$count++;
							docPoolLog("Cleanup: Removed orphaned info file: $file");
							
							// Cleanup database: the row is named after the file, so match its base
							// name without regard to case, and for any of the pool's extensions
							$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'pool_files'";
							if (db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
								$base = strtolower(db_escape_string($baseName));
								$qtxt = "DELETE FROM pool_files WHERE lower(filename) IN ('$base.pdf', '$base.xml', '$base.info')";
								db_modify($qtxt,__FILE__ . " linje " . __LINE__);
							}
						}
					}
				}
			}
			if ($count > 0) {
				$alert = findtekst('3260|Oprydning færdig', $sprog_id).". ".findtekst('3261|Fjernede', $sprog_id)." $count ".lcfirst(findtekst('3262|Forældreløse info-filer', $sprog_id))."."; #Oprydning færdig. Fjernede [X] forældreløse info-filer.
				echo "<script>alert('$alert');</script>";
			} else {
				$alert = findtekst('3263|Ingen forældreløse info-filer fundet', $sprog_id).".";
				echo "<script>alert('$alert');</script>";
			}
		}
		update_settings_value("cleanup", "docs", 1, "is docs cleaned up?");
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/documents.php?$params&openPool=1\">";
		exit;
	}
	(isset($_POST['rename']) && $_POST['rename'])?$rename=1:$rename=0;
	(isset($_POST['unlinkFile']) && $_POST['unlinkFile'])?$unlinkFile=$_POST['unlinkFile']:((isset($_GET['unlinkFile']) && $_GET['unlinkFile'])?$unlinkFile=$_GET['unlinkFile']:$unlinkFile=NULL);
	
	$insertFile            = if_isset($_POST,NULL,'insertFile');
	$newFileName           = if_isset($_POST,NULL,'newFileName');
	$descFile              = if_isset($_POST,NULL,'descFile');
	$newSubject            = if_isset($_POST,NULL,'newSubject');
	$newAccount	           = if_isset($_POST,NULL,'newAccount');
	$newAmount	           = if_isset($_POST,NULL,'newAmount');
	$newDate               = if_isset($_POST,NULL,'newDate');
	$newInvoiceNumber      = if_isset($_POST,NULL,'newInvoiceNumber');
	$newInvoiceDescription = if_isset($_POST,NULL,'newInvoiceDescription');
	$newCurrency           = if_isset($_POST,NULL,'newCurrency');
	
	// Override $poolFile from POST if it's set (for AJAX edit operations)
	if (isset($_POST['poolFile']) && $_POST['poolFile']) {
		$poolFile = $_POST['poolFile'];
	}

	// Row/card editors change metadata without renaming the physical document.
	if ($rename && is_string($poolFile) && $newFileName === $poolFile) {
		$input = [];
		foreach (['newSubject' => 'subject', 'newAccount' => 'account', 'newAmount' => 'amount',
			'newDate' => 'file_date', 'newInvoiceNumber' => 'invoice_number',
			'newInvoiceDescription' => 'description', 'newDescription' => 'description',
			'newCurrency' => 'currency'] as $requestKey => $field) {
			if (array_key_exists($requestKey, $_POST)) {
				$input[$field] = $_POST[$requestKey];
			}
		}
		try {
			$version = $_POST['poolVersion'] ?? null;
			if ($version !== null && !is_string($version)) {
				throw new InvalidArgumentException('Invalid version', 422);
			}
			poolMetadataSave($poolFile, $input, true, $version, (int)$regnaar);
		} catch (RuntimeException | InvalidArgumentException $error) {
			$status = $error->getCode() === 409 ? 409 : 422;
			http_response_code($status);
			// documents.php has printed its page head by now, so the reason is marked for the editor to find
			if ($status !== 409 && $error->getMessage() === 'Invalid account') {
				// A refused account is named (SST-949). The texts are converted from the database encoding; the account is
				// UTF-8 already, as fetch() posts FormData as UTF-8
				$account = is_scalar($input['account'] ?? null) ? trim((string)$input['account']) : '';
				$message = trim(findtekst_utf8('592|Konto', $sprog_id)) . " $account "
					. findtekst_utf8('pool.account_not_usable|kan ikke bruges i årets kontoplan. Ingen ændringer er gemt.', $sprog_id);
				print '<pool-save-problem>' . json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . '</pool-save-problem>';
			} else {
				// Any other refusal says which field it was refused for (poolMetadataErrorText())
				print '<pool-save-problem>' . jsString([poolMetadataErrorText($error, $sprog_id)]) . '</pool-save-problem>';
			}
		}
		return;
	}

	// $afd         = if_isset($_POST,NULL,'afd');
	// $bilag       = if_isset($_POST,NULL,'bilag');
	// $beskrivelse = if_isset($_POST,NULL,'beskrivelse');
	// $dato        = if_isset($_POST,NULL,'dato');
	// $debet       = if_isset($_POST,NULL,'debet');
	// $fakturanr   = if_isset($_POST,NULL,'fakturanr');
	// $kredit      = if_isset($_POST,NULL,'kredit');
	// $projekt     = if_isset($_POST,NULL,'projekt');
	// $sag         = if_isset($_POST,NULL,'sag');
	// $sum         = if_isset($_POST,NULL,'sum');
	##########################################
	$afd         = ifset($_POST, 'afd')         ?? ifset($_GET, 'afd');
	$bilag       = ifset($_POST, 'bilag')       ?? ifset($_GET, 'bilag');
	$beskrivelse = ifset($_POST, 'beskrivelse') ?? ifset($_GET, 'beskrivelse');
	$dato        = ifset($_POST, 'dato')        ?? ifset($_GET, 'dato');
	$debet       = ifset($_POST, 'debet')       ?? ifset($_GET, 'debet');
	$fakturanr   = ifset($_POST, 'fakturanr')   ?? ifset($_GET, 'fakturanr');
	$kredit      = ifset($_POST, 'kredit')      ?? ifset($_GET, 'kredit');
	$projekt     = ifset($_POST, 'projekt')     ?? ifset($_GET, 'projekt');
	$sag         = ifset($_POST, 'sag')         ?? ifset($_GET, 'sag');
	$sum         = ifset($_POST, 'sum')         ?? ifset($_GET, 'sum');
	$valuta      = ifset($_POST, 'valuta')      ?? ifset($_GET, 'valuta');
	$momsfri     = ifset($_POST, 'momsfri')     ?? ifset($_GET, 'momsfri');
	$forfald     = ifset($_POST, 'forfald')     ?? ifset($_GET, 'forfald');
	$debetvat    = ifset($_POST, 'debetvat')    ?? ifset($_GET, 'debetvat');
	$kreditvat   = ifset($_POST, 'kreditvat')   ?? ifset($_GET, 'kreditvat');
	#########################################

	if ($insertFile) {
		// Log when user tries to add a bilag to a line
		$logPoolFiles = isset($_POST['poolFiles']) ? $_POST['poolFiles'] : (isset($_POST['poolFile']) ? (is_array($_POST['poolFile']) ? implode(',', $_POST['poolFile']) : $_POST['poolFile']) : 'NONE');
		
		$logMessage = "=== BILAG ADD ATTEMPT === " .
			"User: " . ($bruger_id ?? 'unknown') . " | " .
			"Time: " . date('Y-m-d H:i:s') . " | " .
			"Source: " . ($source ?? 'NOT SET') . " | " .
			"SourceId: " . ($sourceId ?? 'NOT SET') . " | " .
			"KladdeId: " . ($kladde_id ?? 'NOT SET') . " | " .
			"Bilag: " . ($bilag ?? 'NOT SET') . " | " .
			"PoolFile(s): " . $logPoolFiles . " | " .
			"DB: " . ($db ?? 'NOT SET');
			
		docPoolLog($logMessage);

		// A typed value wins over file data; only a missing or blank field may be filled ("0" counts as typed)
		$postedBlank = function($key) {
			return !isset($_POST[$key]) || trim((string)$_POST[$key]) === '';
		};

		// Debug: Log all POST values we receive
		$postDebugMsg = "docPool INSERT - sourceId: " . ($sourceId ?? 'NOT SET') . "\n" .
			"docPool INSERT - newDate: " . ($newDate ?? 'NOT SET') . "\n" .
			"docPool INSERT - newAmount: " . ($newAmount ?? 'NOT SET');
		docPoolLog($postDebugMsg);
		
		// File data only fills fields the user left empty, and only on a new line (typed values win)
		if (!$sourceId && $postedBlank('dato') && $newDate && strtotime($newDate) !== false && strtotime($newDate) > 0) {
			$formattedDate = date("d-m-Y", strtotime($newDate));
			$dato = $formattedDate;
			$_POST['dato'] = $dato;
			docPoolLog("docPool INSERT - Setting date from pool file: newDate=$newDate, formatted=$formattedDate");
		} else {
			docPoolLog("docPool INSERT - NOT setting date. sourceId=$sourceId, newDate=$newDate, strtotime result=" . (strtotime($newDate ?? '') ?: 'false'));
		}
		
		if (!$sourceId && $postedBlank('sum') && $newAmount) {
			// Normalize amount format from US/API format to Danish format for usdecimal()
			// usdecimal() expects Danish format: dot=thousands, comma=decimal (e.g. "19.455,00")
			// API returns US format: comma=thousands, dot=decimal (e.g. "19,455.00" or "61.13")
			$commaPos = strrpos($newAmount, ',');
			$dotPos = strrpos($newAmount, '.');
			if ($commaPos !== false && $dotPos !== false && $commaPos < $dotPos) {
				// US format with thousands: "19,455.00" -> "19.455,00"
				$newAmount = str_replace(',', '', $newAmount);
				$newAmount = str_replace('.', ',', $newAmount);
			} elseif ($dotPos !== false && $commaPos === false) {
				// US decimal only (no thousands): "61.13" -> "61,13"
				$newAmount = str_replace('.', ',', $newAmount);
			}
			$sum = $newAmount;
			$_POST['sum'] = $sum;
			docPoolLog("docPool INSERT - Setting amount from pool file: newAmount=$newAmount");
		} else {
			docPoolLog("docPool INSERT - NOT setting amount. sourceId=$sourceId, newAmount=$newAmount");
		}
		
		if (!$sourceId && $postedBlank('fakturanr') && $newInvoiceNumber) {
			$_POST['fakturanr'] = $newInvoiceNumber;
		}
		
		if (!$sourceId && $postedBlank('beskrivelse') && $newInvoiceDescription) {
			$_POST['beskrivelse'] = $newInvoiceDescription;
		}

		if (!$sourceId && $postedBlank('valuta') && $newCurrency) {
			// Look up the grupper kodenr for this currency code (e.g. "DKK" -> kodenr integer)
			$qtxt = "SELECT kodenr FROM grupper WHERE art='VK' AND UPPER(box1) = '" . db_escape_string(strtoupper($newCurrency)) . "'";
			$currRow = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($currRow && $currRow['kodenr']) {
				$_POST['valuta'] = $currRow['kodenr'];
				docPoolLog("docPool INSERT - Setting valuta from pool file: currency=$newCurrency, kodenr=" . $currRow['kodenr']);
			} else {
				docPoolLog("docPool INSERT - Currency '$newCurrency' not found in grupper VK");
			}
		}

		// Handle multiple poolFiles - prioritize POST data for insert operations
		// IMPORTANT: Do NOT use $poolFile function parameter here - it contains the 
		// file being VIEWED, not the file the user wants to INSERT
		$poolFiles = array();
		
		// Use the lossless array sent by the picker: a filename may contain commas.
		if (isset($_POST['poolFile']) && is_array($_POST['poolFile'])) {
			$poolFiles = $_POST['poolFile'];
		// Retain comma-separated input only for older callers without an array.
		} elseif (isset($_POST['poolFiles']) && !empty($_POST['poolFiles'])) {
			$poolFiles = explode(',', $_POST['poolFiles']);
			$poolFiles = array_map('trim', $poolFiles);
		// Third priority: Single poolFile from POST (string)
		} elseif (isset($_POST['poolFile']) && !empty($_POST['poolFile']) && is_string($_POST['poolFile'])) {
			$poolFiles = array($_POST['poolFile']);
		// Fourth priority: GET array (URL params from JavaScript)
		} elseif (isset($_GET['poolFile']) && is_array($_GET['poolFile'])) {
			$poolFiles = $_GET['poolFile'];
		// Fifth priority: GET comma-separated
		} elseif (isset($_GET['poolFiles']) && !empty($_GET['poolFiles'])) {
			$poolFiles = explode(',', $_GET['poolFiles']);
			$poolFiles = array_map('trim', $poolFiles);
		// Sixth priority: Single GET poolFile
		} elseif (isset($_GET['poolFile']) && !empty($_GET['poolFile']) && is_string($_GET['poolFile'])) {
			$poolFiles = array($_GET['poolFile']);
		}
		// NOTE: We intentionally do NOT fall back to $poolFile (function parameter)
		// because that contains the currently viewed file, not the file to insert
		
		// Remove empty values
		$poolFiles = array_filter($poolFiles);
		
		if (!empty($poolFiles)) {
			// A document saved from another tab (or removed) is no longer in the pool: nothing is created for it
			foreach ($poolFiles as $checkPoolFile) {
				if (!is_string($checkPoolFile) || poolFileName($checkPoolFile) !== $checkPoolFile || str_contains($checkPoolFile, "\0")
					|| (is_file("$poolTenantRoot/pulje/$checkPoolFile") && docAccessCanonicalPath("$poolTenantRoot/pulje", "$poolTenantRoot/pulje/$checkPoolFile") === null)) {
					docAccessDeny();
				}
				if (!is_file("$docFolder/$db/pulje/" . basename((string)$checkPoolFile))) {
					http_response_code(409);
					print htmlspecialchars(findtekst('5253|Dokumentet er ændret. Genindlæs det før du gemmer.', $sprog_id), ENT_QUOTES, 'UTF-8');
					return;
				}
			}
			// If date/amount wasn't passed from JavaScript, try to read from .info file of first selected file
			// Check database first for file information
			$filename = reset($poolFiles);
			$qtxt = "SELECT * FROM pool_files WHERE filename = '" . db_escape_string($filename) . "'";
			$poolData = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

			if ($poolData) {
				// 20260916 SZ SST-777 (CodeRabbit): $attachVersion !== null let a request that
				// omitted poolAttachVersion entirely skip this check outright - a stale client
				// (or one that simply never sent the field) attached using whatever metadata the
				// backend currently held, without the user ever reviewing it. Require the version
				// whenever poolData exists, matching poolMetadataSave()'s manual-save contract.
				$attachVersion = $_POST['poolAttachVersion'] ?? null;
				if (!is_string($attachVersion) || !hash_equals(poolMetadataVersion($poolData), $attachVersion)) {
					http_response_code(409);
					print htmlspecialchars(findtekst('5253|Dokumentet er ændret. Genindlæs det før du gemmer.', $sprog_id), ENT_QUOTES, 'UTF-8');
					return;
				}
				if (!$sourceId && $postedBlank('dato') && $poolData['file_date']) {
					// format date from Y-m-d H:i:s to d-m-Y
					$ts = strtotime($poolData['file_date']);
					if ($ts !== false && $ts > 0) {
						$_POST['dato'] = date("d-m-Y", $ts);
					}
				}
				if (!$sourceId && $postedBlank('sum') && $poolData['amount']) {
					$poolAmt = $poolData['amount'];
					$cPos = strrpos($poolAmt, ','); $dPos = strrpos($poolAmt, '.');
					if ($cPos !== false && $dPos !== false && $cPos < $dPos) {
						$poolAmt = str_replace(',', '', $poolAmt);
						$poolAmt = str_replace('.', ',', $poolAmt);
					} elseif ($dPos !== false && $cPos === false) {
						// US decimal only (no thousands): "61.13" -> "61,13"
						$poolAmt = str_replace('.', ',', $poolAmt);
					}
					$_POST['sum'] = $poolAmt;
				}
				if (!$sourceId && $postedBlank('fakturanr') && $poolData['invoice_number']) {
					$_POST['fakturanr'] = $poolData['invoice_number'];
				}
				if (!$sourceId && $postedBlank('beskrivelse') && $poolData['description']) {
					$_POST['beskrivelse'] = $poolData['description'];
				}
				// Kreditor-forslag (kravspec afsnit 6): only the automatic tier - a typed Kredit wins.
				if (!$sourceId && $postedBlank('kredit') && !empty($poolData['vendor_konto_id']) && !empty($poolData['vendor_match'])) {
					$insertKontonr = poolVendorKontonrById($poolData['vendor_konto_id']);
					$insertSuggestion = poolVendorSuggestion(array(
						'match' => $poolData['vendor_match'],
						'score' => $poolData['vendor_score'] ?? 0,
						'kontonr' => $insertKontonr,
					));
					if ($insertSuggestion['mode'] === 'auto') {
						$_POST['kredit'] = $insertSuggestion['kredit'];
						docPoolLog("docPool INSERT - Setting kredit from vendor match: " . $insertSuggestion['kredit'] . " (" . $poolData['vendor_match'] . ")");
					}
				}
				if (!$sourceId && $postedBlank('valuta') && $poolData['currency']) {
					$qtxt = "SELECT kodenr FROM grupper WHERE art='VK' AND UPPER(box1) = '" . db_escape_string(strtoupper($poolData['currency'])) . "'";
					$currRow = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if ($currRow && $currRow['kodenr']) {
						$_POST['valuta'] = $currRow['kodenr'];
					}
				}
				// Read the saved correction, not a suggestion cached by an older browser tab.
				try {
					$suggestedAccount = poolJournalSuggestedAccount($poolData['account'] ?? '', (string)$source,
						(int)$sourceId, (int)$kladde_id, $_POST['debet'] ?? '', (int)$regnaar);
					if ($suggestedAccount !== '') {
						$_POST['debet'] = $suggestedAccount;
					}
				} catch (InvalidArgumentException $error) {
					http_response_code(422);
					print htmlspecialchars(findtekst('5254|Kontrollér konto, beløb og dato. Ingen ændringer er gemt.', $sprog_id), ENT_QUOTES, 'UTF-8');
					return;
				}
			} elseif (!$sourceId && !empty($poolFiles)) {
				// Fallback to .info file if not in DB
				$firstPoolFile = reset($poolFiles);
				$baseName = pathinfo($firstPoolFile, PATHINFO_FILENAME);
				$infoFile = "$docFolder/$db/pulje/$baseName.info";
				
				if (file_exists($infoFile)) {
					$infoLines = file($infoFile, FILE_IGNORE_NEW_LINES);
					// Line 0: subject, Line 1: account, Line 2: amount, Line 3: date, Line 4: invoiceNumber, Line 5: invoiceDescription
					if ($postedBlank('dato') && isset($infoLines[3]) && !empty(trim($infoLines[3]))) {
						$infoDate = trim($infoLines[3]);
						// Try to parse the date
						$timestamp = strtotime($infoDate);
						if ($timestamp !== false && $timestamp > 0) {
							$formattedDate = date("d-m-Y", $timestamp);
							$_POST['dato'] = $formattedDate;
						}
					}
					if ($postedBlank('sum') && isset($infoLines[2]) && !empty(trim($infoLines[2]))) {
						$infoAmt = trim($infoLines[2]);
						$cPos = strrpos($infoAmt, ','); $dPos = strrpos($infoAmt, '.');
						if ($cPos !== false && $dPos !== false && $cPos < $dPos) {
							$infoAmt = str_replace(',', '', $infoAmt);
							$infoAmt = str_replace('.', ',', $infoAmt);
						} elseif ($dPos !== false && $cPos === false) {
							// US decimal only (no thousands): "61.13" -> "61,13"
							$infoAmt = str_replace('.', ',', $infoAmt);
						}
						$_POST['sum'] = $infoAmt;
					}
					// Get invoice_number from line 4
					if ($postedBlank('fakturanr') && isset($infoLines[4]) && !empty(trim($infoLines[4]))) {
						$_POST['fakturanr'] = trim($infoLines[4]);
					}
					// Get invoice_description from line 5
					if ($postedBlank('beskrivelse') && isset($infoLines[5]) && !empty(trim($infoLines[5]))) {
						$_POST['beskrivelse'] = trim($infoLines[5]);
					}
				}
			}
			
			// Process multiple files
			$isMultiple = count($poolFiles) > 1;
			$processedCount = 0;
			$failedFiles = array();
			
			// Store original sourceId - for multiple files, all should attach to the same source
			$originalSourceId = $sourceId;
			
			foreach ($poolFiles as $currentPoolFile) {
				$poolFile = $currentPoolFile; // Set for insertDoc.php scope
				$fileName = $poolFile; // Set fileName for insertDoc.php
				
				// For multiple files, keep the same sourceId so all files attach to the same entry
				// Only reset temporary variables, but preserve sourceId
				if ($isMultiple) {
					// Reset sourceId to original for each file (so all attach to same entry)
					$sourceId = $originalSourceId;
					// Reset showDoc and other temporary variables
					$showDoc = null;
					unset($showDoc);
					// Keep bilag if it was set, otherwise let insertDoc.php calculate it
					// (only for the first file if sourceId is empty)
				}
				
				// Set flag to prevent redirect in insertDoc.php when processing multiple files
				$processingMultiple = $isMultiple;
				
				// Store the fileName before including insertDoc.php (it might modify it)
				$expectedFileName = $fileName;
				
				// Preserve original docFolder - insertDoc.php modifies it by appending /$db
				$originalDocFolder = $docFolder;
				
				// Include insertDoc.php for each file
				// Capture any output but don't stop on redirects for multiple files
				if ($isMultiple) {
					ob_start();
				}
				
					include ("docsIncludes/insertDoc.php");
				
				// Restore original docFolder for next iteration
				if ($isMultiple) {
					$docFolder = $originalDocFolder;
				}
				
				if ($isMultiple) {
					$output = ob_get_clean();
					
					// If sourceId was empty initially and insertDoc.php created one, update originalSourceId
					// so subsequent files use the same sourceId
					if (!$originalSourceId && isset($sourceId) && $sourceId) {
						$originalSourceId = $sourceId;
					}
					
					// Store the sourceId and fileName that were set by insertDoc.php for this file
					$fileSourceId = isset($sourceId) ? $sourceId : null;
					$fileFileName = isset($fileName) ? $fileName : $expectedFileName;
					
					// Check if file was processed successfully
					// Verify database entry was created (this is the source of truth)
					$fileProcessed = false;
					
					// Check if sourceId exists (either original or newly created)
					if ($fileSourceId) {
						// For kassekladde, verify the entry exists
						if ($source == 'kassekladde') {
							$qtxt = "select id from kassekladde where id = '$fileSourceId'";
							$kladdeEntry = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							if (!$kladdeEntry) {
								docPoolLog("Multiple insert: kassekladde entry not found for sourceId=$fileSourceId, poolFile=$currentPoolFile");
								$fileProcessed = false;
							}
						}
						
						// Check if database entry exists for this file
						if ($fileProcessed !== false || $source != 'kassekladde') {
							$qtxt = "select id from documents where source = '$source' and source_id = '$fileSourceId' and filename = '". db_escape_string($fileFileName) ."'";
							$docEntry = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							
							if ($docEntry) {
								$fileProcessed = true;
								$processedCount++;
							} else {
								// Try with the expected filename if different
								if ($fileFileName != $expectedFileName) {
									$qtxt = "select id from documents where source = '$source' and source_id = '$fileSourceId' and filename = '". db_escape_string($expectedFileName) ."'";
									if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
										$fileProcessed = true;
										$processedCount++;
									}
								}
								if (!$fileProcessed) {
									docPoolLog("Multiple insert: No document entry found for source=$source, sourceId=$fileSourceId, filename=$fileFileName (expected: $expectedFileName), poolFile=$currentPoolFile");
								}
							}
						}
					} else {
						docPoolLog("Multiple insert: sourceId not set after processing file: $currentPoolFile, source=$source");
					}
					
					if (!$fileProcessed) {
						$failedFiles[] = $currentPoolFile;
					}
				} else {
					// Single file - restore original sourceId and let insertDoc.php handle redirect
					$sourceId = $originalSourceId;
					exit;
				}
			}
			
			// If processing multiple files, redirect after all are processed
			if ($isMultiple && $processedCount > 0) {
				// Use the sourceId that was actually used (might have been created)
				$finalSourceId = isset($sourceId) && $sourceId ? $sourceId : $originalSourceId;
				
				// Determine redirect URL
				if($source == 'kassekladde'){
					// Always redirect back to kassekladde after insert
					$redirectUrl = "../finans/kassekladde.php?kladde_id=$kladde_id&fokus=$fokus";
				} else {
					$redirectUrl = "documents.php?source=$source&sourceId=$finalSourceId";
				}
				
				// Clear any existing output buffers
				while (ob_get_level()) {
					ob_end_clean();
				}
				
				// Output complete HTML page with immediate JavaScript redirect
				// (Don't use header() as headers may already be sent)
				echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Redirecting...</title></head><body>';
				echo '<script type="text/javascript">';
				
				// Show alert for failed files if any
				if (!empty($failedFiles)) {
					$failedList = implode(', ', array_map(function($f) {
						return addslashes(htmlspecialchars($f, ENT_QUOTES));
					}, $failedFiles));
					echo "alert('".addslashes(findtekst('3264|Nogle filer kunne ikke indsættes', $sprog_id)).": " . $failedList . "');";
				}
				
				// Perform redirect immediately
				echo "window.location.replace('" . addslashes($redirectUrl) . "');";
				echo '</script>';
				echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl) . '"></noscript>';
				echo '</body></html>';
				exit;
			}
		} else {
			alert(findtekst('3265|Ingen filer valgt', $sprog_id));
		}
		exit;
	}
	if ($sourceId) {
		$qtxt = "select * from kassekladde where id = '$sourceId'";
		if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			if (!$afd)         $afd         = $r['afd']; 
			if (!$bilag)       $bilag       = $r['bilag']; 
			if (!$beskrivelse) $beskrivelse = $r['beskrivelse']; 
			if (!$dato)        $dato        = dkdato($r['transdate']);
			if (!$debet)       $debet       = $r['debet']; 
			if (!$fakturanr)   $fakturanr   = $r['faktura']; 
			if (!$kredit)      $kredit      = $r['kredit']; 
			if (!$projekt)     $projekt     = if_isset($r,NULL,'projekt'); 
			if (!$sag)         $sag         = if_isset($r,NULL,'sag'); 
			if (!$sum)         $sum         = dkdecimal(if_isset($r,0,'amount')); 
		}
	}

	// Debug logging for edit operations
	if ($rename) {
		$logFile = "../temp/docpool_edit_debug.log";
		$logMsg  = date('Y-m-d H:i:s') . " - docPool EDIT - rename=$rename, poolFile=$poolFile, newFileName=$newFileName\n";
		$logMsg .= date('Y-m-d H:i:s') . " - docPool EDIT - newSubject=$newSubject, newAccount=$newAccount, newAmount=$newAmount\n";
		$logMsg .= date('Y-m-d H:i:s') . " - docPool EDIT - newDate=$newDate, newInvoiceNumber=$newInvoiceNumber, newInvoiceDescription=$newInvoiceDescription\n";
		file_put_contents($logFile, $logMsg, FILE_APPEND);
	}

	$conditionPart1 = ($rename && $newFileName && $newFileName != $poolFile);
	$conditionPart2 = ($rename && ($newAccount||$newAmount||$newSubject||$newDate||$newInvoiceNumber||$newInvoiceDescription));
	$logFile = "../temp/docpool_edit_debug.log";
	file_put_contents($logFile, date('Y-m-d H:i:s') . " - Condition check: part1=$conditionPart1, part2=$conditionPart2\n", FILE_APPEND);
	
	if ($rename && $newFileName && $newFileName != $poolFile || ($rename && ($newAccount||$newAmount||$newSubject||$newDate||$newInvoiceNumber||$newInvoiceDescription))) {
		file_put_contents($logFile, date('Y-m-d H:i:s') . " - ENTERED rename block\n", FILE_APPEND);

		// This whole block is always an explicit human edit (row/card "Save") - unlike
		// extractInvoiceHandler.php's automatic re-extraction save, so pool_files rows
		// touched here are always flagged manually_edited (see the two writes below).
		// Validate the account BEFORE any file rename or DB write happens: an unknown
		// account must produce a clear error and no partial save (SST-777 AC2).
		// 20260916 SZ SST-777 (CodeRabbit): only the account was validated here - an invalid
		// amount/date still passed straight through to the raw UPDATE/INSERT further below,
		// AFTER the file had already been renamed on disk, leaving a renamed file paired with
		// unusable metadata. Reject both up front too, same as poolMetadataSave()'s own checks.
		// 20260924 SZ SST-777 (CodeRabbit): a physical rename bypassed poolMetadataSave() (and so
		// its poolVersion check) entirely - a stale row/card view could rename a document and
		// overwrite a newer correction, still marking the result manually_edited. Check the
		// row's current version here too, before any rename or write.
		try {
			$currentRow = db_fetch_array(db_select("SELECT * FROM pool_files WHERE filename = '" . db_escape_string($poolFile) . "'", __FILE__ . " linje " . __LINE__));
			$submittedVersion = $_POST['poolVersion'] ?? null;
			if ($submittedVersion !== null && !is_string($submittedVersion)) {
				throw new InvalidArgumentException('Invalid version', 422);
			}
			if (!$currentRow || $submittedVersion === null || !hash_equals(poolMetadataVersion($currentRow), $submittedVersion)) {
				throw new RuntimeException('Document changed', 409);
			}
			$newAccount = poolMetadataEditedAccount($newAccount, $currentRow['account'] ?? '', (int)$regnaar);
			if ($newAmount !== '' && $newAmount !== null && normalizePoolAmount($newAmount) === null) {
				throw new InvalidArgumentException('Invalid amount', 422);
			}
			if ($newDate !== '' && $newDate !== null && normalizeDateFormat($newDate) === '') {
				throw new InvalidArgumentException('Invalid date', 422);
			}
		} catch (RuntimeException | InvalidArgumentException $error) {
			http_response_code($error->getCode() === 409 ? 409 : 422);
			print '<pool-save-problem>' . jsString([poolMetadataErrorText($error, $sprog_id)]) . '</pool-save-problem>';
			return;
		}

	$legalChars = array('a','b','c','d','e','f','g','h','i','j','k','l','m','n','o','p','q','r','s','t','u','v','w','x','y','z');
		array_push($legalChars,'0','1','2','3','4','5','6','7','8','9','_','-','.','(',')');
		$nfn = trim($newFileName);
		$nfn = str_replace('æ','ae',$nfn);
		$nfn = str_replace('Æ','AE',$nfn);
		$nfn = str_replace('ø','oe',$nfn);
		$nfn = str_replace('Ø','OE',$nfn);
		$nfn = str_replace('å','aa',$nfn);
		$nfn = str_replace('Å','AA',$nfn);
		$newFileName = '';
		for ($x=0;$x<strlen($nfn);$x++) {

			$c1=substr($nfn,$x,1);
			$c2=strtolower($c1);
			if (!in_array($c2,$legalChars)) $c1 = '_';
			$newFileName.= $c1;
		}
		
		// $tmpA = explode('.',$poolFile);
		// if (count($tmpA) > 1) $ext = end($tmpA);
		// else $ext = NULL;
		// $newFileName= trim($newFileName,' ._');
		// $tmpA = explode('.',$newFileName);
		// if (count($tmpA) > 1) $newExt = end($tmpA);
		// else $newExt = NULL;
		// if (strtolower($ext) != strtolower($newExt)) $newFileName.= ".$ext";
		// $newFileName= trim($newFileName,' ._');
		// rename($docFolder."/$db/pulje/$poolFile",$docFolder."/$db/pulje/$newFileName");
		// $poolFile = $newFileName;
		##########also rename other file with the same base names
		//  Get extension of the original pool file
			// Ensure the new filename is clean and has the correct extension
			#below rename the filename for both the pdf and the subject of .info file
			$ext = pathinfo($poolFile, PATHINFO_EXTENSION);
				$origBase = pathinfo($poolFile, PATHINFO_FILENAME);

				// Clean the new file name
				$newFileName = trim($newFileName, ' ._');
				
				$newExt = pathinfo($newFileName, PATHINFO_EXTENSION);

				// If extension missing or mismatched, add original
				if (strtolower($ext) !== strtolower($newExt)) {
					$newFileName .= ".$ext";
					$newExt = $ext;
				}
				
				$newBase = pathinfo($newFileName, PATHINFO_FILENAME);

				// Define the pulje directory path
				$puljePath = "$docFolder/$db/pulje";

				if (!is_dir($puljePath)) {
					docPoolLog("Directory does not exist: $puljePath");
				} else {
					$allFiles = scandir($puljePath);
					$renamedPdf = false;
					$renamedOldName = '';
					$renamedNewName = '';
					# 20261006 SST-858 Which pdf the rename acts on. Two documents can share a base name
					# in different cases (X.PDF and x.pdf); only the selected one may be renamed, or the
					# row update below would be written for the other document. A row the old rename
					# left behind carries the name in the other case than the file, so the exact base
					# name is accepted as well - and then the content has to prove it is the same
					# document, because the same base name in another case is a different file.
					$renameTarget = poolRenameTarget($allFiles, $poolFile, $origBase);
					if ($renameTarget !== '' && $renameTarget !== $poolFile) {
						$targetHash = poolContentHashForFile("$puljePath/$renameTarget");
						$rowHash = isset($currentRow['content_sha256']) ? trim((string)$currentRow['content_sha256']) : '';
						if ($targetHash === '' || $rowHash === '' || !hash_equals($rowHash, $targetHash)) {
							docPoolLog("Rename: $renameTarget carries the base name of $poolFile but not its content, left alone");
							$renameTarget = '';
						}
					}
					
					// First pass: perform file renames
					foreach ($allFiles as $file) {
						if (in_array($file, ['.', '..'])) continue;
						$fileBase = pathinfo($file, PATHINFO_FILENAME);
						$fileExt  = pathinfo($file, PATHINFO_EXTENSION);
						
						// Rename all files with the same base name (e.g., PDF and .info). 20261006
						// SST-858: compared without regard to case, so a document stored as .PDF has
						// its .info side file renamed with it instead of being left behind.
						if (strcasecmp($fileBase, $origBase) === 0) {
							if (!poolRenameMoves($allFiles, $renameTarget, $file)) continue;
							$oldPath = "$puljePath/$file";
							$newPath = "$puljePath/$newBase.$fileExt";

							// Skip if file doesn't exist
							if (!file_exists($oldPath)) continue;

							// Check if destination exists
							if (file_exists($newPath) && $oldPath !== $newPath) {
								docPoolLog("Target file exists, skipping: $newPath");
								continue;
							}

							if (rename($oldPath, $newPath)) {
								docPoolLog("Renamed: $oldPath -> $newPath");
								if (strtolower($fileExt) === 'pdf') {
									$renamedPdf = true;
									# 20261006 SST-858 the row is named exactly like the file, so the
									# names the rename actually used are the ones to look up and write
									$renamedOldName = $file;
									$renamedNewName = "$newBase.$fileExt";
									// Update poolFile variable to new name
									if ($poolFile === $file) {
										$poolFile = "$newBase.$fileExt";
									}
								}
							} else {
								docPoolLog("Failed to rename: $oldPath -> $newPath");
							}
						}
					}
					
					// Update Database - Do this cleanly after renames
					if ($renamedPdf) {
						$oldFilename = $renamedOldName;
						$newFilename = $renamedNewName;
						
						// Ensure table exists
						$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'pool_files'";
						if (!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
							// Create logic if needed, but assuming it exists or created by _docPoolData
							$qtxt = "CREATE TABLE IF NOT EXISTS pool_files (
								id serial NOT NULL,
								filename varchar(255) NOT NULL,
								subject text,
								account varchar(50),
								amount varchar(50),
								norm_amount numeric(15,3),
								file_date varchar(50),
								invoice_number varchar(100),
								description text,
								manually_edited boolean NOT NULL DEFAULT false,
								currency varchar(10),
								updated timestamp DEFAULT CURRENT_TIMESTAMP,
								vendor_name text,
								vendor_cvr varchar(20),
								vendor_iban varchar(40),
								vendor_konto_id integer,
								vendor_match varchar(10),
								vendor_score numeric(4,3),
								content_sha256 char(64),
								archived timestamp,
								archived_by integer,
								capture_raw text,
								capture_values text,
								captured timestamp,
								PRIMARY KEY (id),
								UNIQUE(filename)
							)";
							db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						}
						
						// Check if old record exists
						$qtxt = "SELECT id FROM pool_files WHERE filename = '" . db_escape_string($oldFilename) . "'";
						$existing = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						
						if ($existing) {
							// Update filename and metadata of existing record
							$qtxt = "UPDATE pool_files SET
								filename = '" . db_escape_string($newFilename) . "',
								subject = '" . db_escape_string($newSubject ?: $newBase) . "',
								manually_edited = true,
								updated = CURRENT_TIMESTAMP";

							if ($newAccount) $qtxt .= ", account = '" . db_escape_string($newAccount) . "'";
							if ($newAmount) {
								$editNormAmount = normalizePoolAmount($newAmount);
								$editNormAmountSql = ($editNormAmount === null) ? 'NULL' : db_escape_string((string) $editNormAmount);
								$qtxt .= ", amount = '" . db_escape_string($newAmount) . "', norm_amount = $editNormAmountSql";
							}
							if ($newDate) $qtxt .= ", file_date = '" . db_escape_string($newDate) . "'";
							if ($newInvoiceNumber) $qtxt .= ", invoice_number = '" . db_escape_string($newInvoiceNumber) . "'";
							if ($newInvoiceDescription) $qtxt .= ", description = '" . db_escape_string($newInvoiceDescription) . "'";

							$qtxt .= " WHERE id = '" . $existing['id'] . "'";
							db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						} else {
							// Insert new record if old didn't exist
							$newAmountNorm = normalizePoolAmount($newAmount ?: '');
							$newAmountNormSql = ($newAmountNorm === null) ? 'NULL' : db_escape_string((string) $newAmountNorm);
							$qtxt = "INSERT INTO pool_files (filename, subject, account, amount, norm_amount, file_date, invoice_number, description, manually_edited) VALUES (
								'" . db_escape_string($newFilename) . "',
								'" . db_escape_string($newSubject ?: $newBase) . "',
								'" . db_escape_string($newAccount ?: '') . "',
								'" . db_escape_string($newAmount ?: '') . "',
								$newAmountNormSql,
								'" . db_escape_string($newDate ?: '') . "',
								'" . db_escape_string($newInvoiceNumber ?: '') . "',
								'" . db_escape_string($newInvoiceDescription ?: '') . "',
								true
							)";
							db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						}
						
				// Update documents table if exists
						$qtxt = "UPDATE documents SET filename = '" . db_escape_string($newFilename) . "', 
								filepath = '" . db_escape_string("$puljePath/$newFilename") . "' 
								WHERE source = 'pulje' AND filename = '" . db_escape_string($oldFilename) . "'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						}
				
				// Note: We are no longer writing to .info files, but we leave existing ones (renamed)
				// Future cleanup can remove them.
			}
	}
	
	// Handle case where we're updating metadata without renaming
	$logFile = "../temp/docpool_edit_debug.log";
	file_put_contents($logFile, date('Y-m-d H:i:s') . " - Before metadata update check: rename=$rename, poolFile=$poolFile\n", FILE_APPEND);
	file_put_contents($logFile, date('Y-m-d H:i:s') . " - Fields: newAccount='$newAccount', newAmount='$newAmount', newSubject='$newSubject'\n", FILE_APPEND);
	file_put_contents($logFile, date('Y-m-d H:i:s') . " - Fields: newDate='$newDate', newInvoiceNumber='$newInvoiceNumber', newInvoiceDescription='$newInvoiceDescription'\n", FILE_APPEND);
		
	if ($rename && ($newAccount || $newAmount || $newSubject || $newDate || $newInvoiceNumber || $newInvoiceDescription) && $poolFile) {
		// Direct Database Update
		$qtxt = "SELECT id FROM pool_files WHERE filename = '" . db_escape_string($poolFile) . "'";
		$existing = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		
		if ($existing) {
			// Update existing
			$logFile = "../temp/docpool_edit_debug.log";
			file_put_contents($logFile, date('Y-m-d H:i:s') . " - docPool EDIT - Updating database for poolFile=$poolFile, id=" . $existing['id'] . "\n", FILE_APPEND);
			$qtxt = "UPDATE pool_files SET updated = CURRENT_TIMESTAMP, manually_edited = true";
			if ($newSubject) $qtxt .= ", subject = '" . db_escape_string($newSubject) . "'";
			if ($newAccount) $qtxt .= ", account = '" . db_escape_string($newAccount) . "'";
			if ($newAmount) $qtxt .= ", amount = '" . db_escape_string($newAmount) . "'";
			if ($newDate) $qtxt .= ", file_date = '" . db_escape_string($newDate) . "'";
			if ($newInvoiceNumber) $qtxt .= ", invoice_number = '" . db_escape_string($newInvoiceNumber) . "'";
			if ($newInvoiceDescription) $qtxt .= ", description = '" . db_escape_string($newInvoiceDescription) . "'";

			$qtxt .= " WHERE id = '" . $existing['id'] . "'";
			$logFile = "../temp/docpool_edit_debug.log";
			file_put_contents($logFile, date('Y-m-d H:i:s') . " - docPool EDIT - SQL: $qtxt\n", FILE_APPEND);
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		} else {
			// Insert if missing (shouldn't happen usually)
			$baseName = pathinfo($poolFile, PATHINFO_FILENAME);
			$subject = $newSubject ?: $baseName;

			$qtxt = "INSERT INTO pool_files (filename, subject, account, amount, file_date, invoice_number, description, manually_edited) VALUES (
				'" . db_escape_string($poolFile) . "',
				'" . db_escape_string($subject) . "',
				'" . db_escape_string($newAccount ?: '') . "',
				'" . db_escape_string($newAmount ?: '') . "',
				'" . db_escape_string($newDate ?: '') . "',
				'" . db_escape_string($newInvoiceNumber ?: '') . "',
				'" . db_escape_string($newInvoiceDescription ?: '') . "',
				true
			)";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}

	// ✅ Prevent undefined variable warnings
	$modDate = $modDate ?? '';



	###############
	if ($unlink && $unlinkFile) {
		
		if ($unlinkFile) {
			
				$puljePath = "$docFolder/$db/pulje";
				# 20261006 SST-858 Delete the file the name actually points to, and let its side files
				# follow: guessing "$origBase.$ext" with a lower case extension found nothing for a
				# document stored as AArsoversigt.PDF, so the file stayed in the folder and the next
				# folder sync put the row back.
				$removed = poolDeleteDocument($puljePath, $unlinkFile);
				foreach ($removed['deleted'] as $deletedFile) docPoolLog("Deleted: $deletedFile");
				foreach ($removed['missing'] as $missingFile) docPoolLog("File not found: $missingFile");
				if ($removed['refused'] !== '') docPoolLog("Refused pool file name: " . $removed['refused']);


		}elseif (isset($_POST['poolFile'])) {
			$poolFile=if_isset($_POST['poolFile']);
			# 20261006 the name comes from the request, so it may not carry a path
			$poolFile=poolFileName($poolFile);

			if ($poolFile) {
				unlink("../".$docFolder."/$db/pulje/$poolFile");
				
				// Remove from database
				$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = '$db' AND table_name = 'pool_files'";
				if (db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
					$qtxt = "DELETE FROM pool_files WHERE filename = '". db_escape_string($poolFile) ."'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
			
		}
#exit;
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/documents.php?$params&openPool=1\">";
		exit;
	}
	if ($insertFile) {
				include("docsIncludes/uploadDoc.php");
		exit;
	}
	$r=db_fetch_array(db_select("select * from grupper where art='bilag'",__FILE__ . " linje " . __LINE__));
	$google_docs=$r['box7'];

#	if ($sourceId && $source == 'kassekladde') {
	if ($source == 'kassekladde' && $kladde_id) {
		$qtxt = "select bogfort from kladdeliste where id='$kladde_id'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		($r['bogfort'] != '-')?$readOnly=1:$readOnly=0;
	} elseif ($sourceId && ($source == 'creditorOrder' || $source == 'debitorOrdrer')) {
		$qtxt = "select status from ordrer where id='$sourceId'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		($r['status'] >= '3')?$readOnly=1:$readOnly=0;
	}
	
	$dir=$docFolder."/".$db."/pulje";
	$url="://".$_SERVER['SERVER_NAME'].$_SERVER['PHP_SELF'];
	$url=str_replace("/includes/documents.php","/temp/$db/pulje/",$url);
	$httpS = if_isset($_SERVER,NULL,'HTTPS');
	if ($httpS) $url="s".$url;
	$url="http".$url;
	
	// Read poolFile from URL if present (user clicked on a row), otherwise use function parameter
	$urlPoolFile = if_isset($_GET, NULL, 'poolFile');
	if ($urlPoolFile) {
		$poolFile = $urlPoolFile; // Use the one from URL (user clicked)
	}
	
	$latestTime = 0;
	// Don't auto-select latest file when coming from kassekladde - let user choose
	if (!$poolFile && $source != 'kassekladde') {
		// Optimization: Try DB first to find latest file
		// Check table existence first to avoid errors during migration
		// SD-718: the schema is the company's database on MySQL but 'public' on Postgres, where '$db' never matched and every load read the folder
		global $db_type;
		$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = " . (($db_type == 'mysql' || $db_type == 'mysqli') ? "DATABASE()" : "current_schema()") . " AND table_name = 'pool_files'";
		$hasTable = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		
		$foundInDb = false;
		require_once __DIR__ . '/poolArchive.php';
		if ($hasTable) {
			$qtxt = sprintf("SELECT filename FROM pool_files WHERE %s ORDER BY file_date DESC, updated DESC LIMIT 1", poolArchiveActiveSql());
			$latestRow = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			
			if ($latestRow) {
				$poolFile = $latestRow['filename'];
				$foundInDb = true;
			}
		}
		
		if (!$foundInDb && is_dir($dir)) {
			// SD-717: an archived document's file is still in the folder, but it is not opened first
			$archivedFiles = array();
			if (poolArchiveReady()) {
				$q = db_select("SELECT filename FROM pool_files WHERE archived IS NOT NULL", __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$archivedFiles[$r['filename']] = true;
				}
			}
			if ($dh = opendir($dir)) {
				while (($file = readdir($dh)) !== false) {
					// Check for .pdf or .xml file (case-insensitive), skip hidden files
					if (substr($file, 0, 1) != '.' && preg_match('/\.(pdf|xml)$/i', $file) && !isset($archivedFiles[$file])) {
						$filePath = rtrim($dir, '/') . '/' . $file;
						#clearstatcache(); 
						$modTime = filemtime($filePath);

						if ($modTime > $latestTime) {
							$latestTime = $modTime;
							$poolFile = $file;
						}
					}
				}
				closedir($dh);
			}
		}
	}

	// $poolParams =
	// "openPool=1&".
	// "docFolder=$docFolder&".
	// "poolFile=$poolFile&".
	// "fokus=$fokus&".
	// "bilag=$bilag";

	$poolParams =
	"openPool=1"."&".
	"kladde_id=$kladde_id"."&".
	"bilag=$bilag"."&".
	"fokus=$fokus"."&".
	"poolFile=$poolFile"."&".
	"docFolder=$docFolder"."&".
	"sourceId=$sourceId"."&".
	"source=$source";

	global $menu;
	if (!isset($top_bund)) $top_bund = "";
	
	// Determine back URL based on source (same logic as header.php)
	if ($source=="kassekladde") {
		$backUrl = "../finans/kassekladde.php?kladde_id=$kladde_id&id=$sourceId&fokus=$fokus";
	} elseif ($source=="debitorOrdrer") {
		$backUrl = "../debitor/ordre.php?id=$sourceId&fokus=$fokus";
	} elseif ($source=="creditorOrder") {
		$backUrl = "../kreditor/ordre.php?id=$sourceId&fokus=$fokus";
	} else {
		$backUrl = "../debitor/historikkort.php?id=$sourceId&fokus=$fokus";
	}
	// Print header banner
	if ($menu == 'S') {
		print "<table id='topBarHeader' width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";
		include("docsIncludes/topLineDocuments.php");
		print "</tbody></table>";
	}
	
	// Include DocPool CSS files
	$cssPath = "../css";
	if (!file_exists($cssPath)) {
		if (file_exists("../../css")) $cssPath = "../../css";
		elseif (file_exists("../../../css")) $cssPath = "../../../css";
	}
	$v1 = @filemtime("$cssPath/docpool-variables.css") ?: 0;
	$v2 = @filemtime("$cssPath/docpool.css") ?: 0;
	$v3 = @filemtime("../css/accountAutocomplete.css") ?: 0;
	$v4 = @filemtime("../css/datepickerDa.css") ?: 0;
	$v5 = @filemtime("../javascript/accountAutocomplete.js") ?: 0;
	$v6 = @filemtime("../javascript/datepickerDa.js") ?: 0;
	$v7 = @filemtime("../javascript/docPoolAccounts.js") ?: 0;
	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$cssPath/docpool-variables.css?v=$v1\">\n";
	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$cssPath/docpool.css?v=$v2\">\n";
	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/accountAutocomplete.css?v=$v3\">\n";
    print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/datepickerDa.css?v=$v4\">";
    print '<script src="../javascript/jquery-3.6.4.min.js"></script>';
	print "<script src=\"../javascript/accountAutocomplete.js?v=$v5\"></script>";
	print "<script src=\"../javascript/docPoolAccounts.js?v=$v7\"></script>";
	$v8 = file_exists("../javascript/invoiceReuse.js") ? filemtime("../javascript/invoiceReuse.js") : 0;
	$v9 = file_exists("../css/invoiceReuse.css") ? filemtime("../css/invoiceReuse.css") : 0;
	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/invoiceReuse.css?v=$v9\">\n";
	print "<script src=\"../javascript/invoiceReuse.js?v=$v8\"></script>";
	$v10 = file_exists("../javascript/fieldNavigation.js") ? filemtime("../javascript/fieldNavigation.js") : 0;
	print "<script src=\"../javascript/fieldNavigation.js?v=$v10\"></script>";
	$v11 = file_exists("../javascript/docPoolSaveNext.js") ? filemtime("../javascript/docPoolSaveNext.js") : 0;
	print "<script src=\"../javascript/docPoolSaveNext.js?v=$v11\"></script>";
	$v12 = file_exists("../javascript/docPoolArchive.js") ? filemtime("../javascript/docPoolArchive.js") : 0;
	print "<script src=\"../javascript/docPoolArchive.js?v=$v12\"></script>";
	$v13 = file_exists("../javascript/docPoolSwitch.js") ? filemtime("../javascript/docPoolSwitch.js") : 0;
	print "<script src=\"../javascript/docPoolSwitch.js?v=$v13\"></script>";
	$v14 = file_exists("../javascript/docPoolSplit.js") ? filemtime("../javascript/docPoolSplit.js") : 0;
	print "<script src=\"../javascript/docPoolSplit.js?v=$v14\"></script>";
	// SD-721: kreditor from the CVR register when the supplier is not a kreditor
	$v15 = file_exists("../javascript/kreditorFromCvr.js") ? filemtime("../javascript/kreditorFromCvr.js") : 0;
	print kreditorCvrClientScript($sprog_id, (string)$v15);
	// SD-722: "Aflæst", the contra account suggestion and "Rapportér fejl i aflæsning"
	$v16 = file_exists("../javascript/poolCapture.js") ? filemtime("../javascript/poolCapture.js") : 0;
	print "<script src=\"../javascript/poolCapture.js?v=$v16\"></script>";
    print "<script src=\"../javascript/datepickerDa.js?v=$v6\"></script>";
	// SVG icon definitions (inline SVGs from iconsvg.xyz style)
	print "<style>
		.icon-svg { display: inline-block; width: 1em; height: 1em; vertical-align: -0.125em; fill: none; stroke: currentColor; }
		.icon-svg-sm { width: 14px; height: 14px; }
		.icon-svg-md { width: 16px; height: 16px; }
		.icon-svg-lg { width: 20px; height: 20px; }
		.icon-spin { animation: icon-spin 1s linear infinite; }
		@keyframes icon-spin {
			from { transform: rotate(0deg); }
			to { transform: rotate(360deg); }
		}
	</style>\n";
	
	// Add dynamic CSS variables for button colors
	$lightButtonColor = brightenColor($buttonColor, 0.6);
	print "<style>
		:root {
			--docpool-primary: $buttonColor;
			--docpool-primary-text: $buttonTxtColor;
			--docpool-primary-light: $lightButtonColor;
		}
		/* Dynamic button color overrides for top bar */
		#topBarHeader tbody tr td a button,
		#topBarHeader tbody tr td a button:hover,
		#topBarHeader tbody tr td a:hover button,
		#topBarHeader tbody tr td a:focus button,
		#topBarHeader tbody tr td a:active button,
		#topBarHeader tbody tr td button,
		#topBarHeader tbody tr td button:hover,
		#topBarHeader tbody tr td button:focus,
		#topBarHeader tbody tr td button:active {
			// background-color: $buttonColor !important;
			color: $buttonTxtColor !important;
			border-color: $buttonColor !important;
		}
		#topBarHeader tbody tr,
		#topBarHeader tbody tr:hover,
		#topBarHeader tbody tr td,
		#topBarHeader tbody tr td:hover {
			background-color: $buttonColor !important;
		}
	</style>";

	$perfLog = "../temp/docpool_perf.log";
	if (!isset($startTime)) $startTime = microtime(true);
	file_put_contents($perfLog, sprintf("Time: %.4f - Before HTML output\n", microtime(true) - $startTime), FILE_APPEND);
	
	print "<form name=\"gennemse\" action=\"documents.php?$params&$poolParams\" method=\"post\">\n";
	print "<input type='hidden' id='hiddenSubject' name='newSubject' value=''>\n";
	print "<input type='hidden' id='hiddenAccount' name='newAccount' value=''>\n";
	print "<input type='hidden' id='hiddenAmount' name='newAmount' value=''>\n";
	print "<input type='hidden' id='hiddenDate' name='newDate' value=''>\n";

#####
// Modern flexbox layout instead of tables
// Styles are now in docpool.css
// Define SVG icons as PHP variables for use in HTML
$svgStar         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
$svgCheck        = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';
$svgCalendar     = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="M9 16l2 2 4-4"></path></svg>';
$svgPlus         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>';
$svgPointer      = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 14a8 8 0 0 1-8 8"></path><path d="M18 11v-1a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v0"></path><path d="M14 10V9a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v1"></path><path d="M10 9.5V4a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v10"></path><path d="M18 11a2 2 0 1 1 4 0v3a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"></path></svg>';
$svgPencil       = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>';
$svgTrash        = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>';
$svgSave         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>';
$svgCopy         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>';
$svgX            = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';
$svgTable        = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="3" y1="15" x2="21" y2="15"></line><line x1="9" y1="3" x2="9" y2="21"></line><line x1="15" y1="3" x2="15" y2="21"></line></svg>';
$svgGrid         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>';
$svgUpload       = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>';
$svgChevronDown  = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>';
$svgChevronLeft  = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>';
$svgChevronRight = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>';
$svgSpinner      = '<svg class="icon-svg icon-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="2" x2="12" y2="6"></line><line x1="12" y1="18" x2="12" y2="22"></line><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line><line x1="2" y1="12" x2="6" y2="12"></line><line x1="18" y1="12" x2="22" y2="12"></line><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line></svg>';
$svgLink         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>';
$svgFile         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>';
$svgScan         = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7V5a2 2 0 0 1 2-2h2"></path><path d="M17 3h2a2 2 0 0 1 2 2v2"></path><path d="M21 17v2a2 2 0 0 1-2 2h-2"></path><path d="M7 21H5a2 2 0 0 1-2-2v-2"></path><line x1="7" y1="12" x2="17" y2="12"></line></svg>';

// Calculate absolute path to insertDoc.php for AJAX
// We use $_SERVER['DOCUMENT_ROOT'] to construct a root-relative path
$currentFile = str_replace('\\', '/', __FILE__);
$docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']);
// Ensure docRoot has no trailing slash for consistent calculation
$docRoot = rtrim($docRoot, '/');
if (strpos($currentFile, $docRoot) === 0) {
    $relPath = substr($currentFile, strlen($docRoot));
    $insertDocPath = dirname($relPath) . '/insertDoc.php';
} else {
    // Outside the document root (Apache Alias, symlink): relative to includes/documents.php, the page the pool runs in.
    // It used to be '/pblm/...', one specific install, so Save answered 404 everywhere else.
    $insertDocPath = 'docsIncludes/insertDoc.php';
}

print "<div id='docPoolContainer' style='overflow: auto;'>";
print "<script>console.time('docPoolRender');</script>";

// ---- KASSEBILAG TOP BAR (above the left/right split) ----
if ($source == 'kassekladde') {
	$prevId = 0;
	$nextId = 0;
	$currentKladdeId = 0;

	$inStyle  = "padding: 2px 4px; border: 1px solid #ccc; border-radius: 3px; font-size: 13px; height: 26px; box-sizing: border-box;";
	$btnStyle = "color: $buttonTxtColor; text-decoration: none; display: flex; align-items: center; background-color: $buttonColor; padding: 3px 8px; border-radius: 3px; font-weight: bold; font-size: 12px;";
	$btnStyleDisabled = "color: #999; text-decoration: none; display: flex; align-items: center; background-color: #eee; padding: 3px 8px; border-radius: 3px; font-weight: bold; font-size: 12px; border: 1px solid #ccc;";

	if ($sourceId) {
		$vatSelect = poolVatColumnsReady() ? ', debetvat, kreditvat' : ''; // SD-725
		$qtxt = "select bilag, beskrivelse, transdate, d_type, debet, k_type, kredit, faktura, amount, kladde_id, afd, ansat, projekt, valuta, momsfri, forfaldsdate$vatSelect from kassekladde where id = '$sourceId'";
		$kladdeInfo = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($kladdeInfo) {
			$currentKladdeId = $kladdeInfo['kladde_id'];
			if ($currentKladdeId) {
				$qPrev = db_select("select id from kassekladde where kladde_id = '$currentKladdeId' and id < '$sourceId' order by id desc limit 1", __FILE__ . " linje " . __LINE__);
				if ($rPrev = db_fetch_array($qPrev)) $prevId = $rPrev['id'];
				$qNext = db_select("select id from kassekladde where kladde_id = '$currentKladdeId' and id > '$sourceId' order by id asc limit 1", __FILE__ . " linje " . __LINE__);
				if ($rNext = db_fetch_array($qNext)) $nextId = $rNext['id'];
			}
			$displayBilag       = $kladdeInfo['bilag'];
			$displayDato        = dkdato($kladdeInfo['transdate']);
			$displayFaktura     = htmlspecialchars($kladdeInfo['faktura'] ?? '');
			$displayBeskrivelse = htmlspecialchars($kladdeInfo['beskrivelse'] ?? '');
			$displayDebet       = htmlspecialchars($kladdeInfo['debet'] ?? '');
			$displayKredit      = htmlspecialchars($kladdeInfo['kredit'] ?? '');
			$displayAmount      = $kladdeInfo['amount'] ? dkdecimal($kladdeInfo['amount']) : '';
			$displayAfd         = htmlspecialchars($kladdeInfo['afd'] ?? '');
			$displayProjekt     = htmlspecialchars($kladdeInfo['projekt'] ?? '');
			$displayValutaNr    = (int)($kladdeInfo['valuta'] ?? 0);
			if ($displayValutaNr) {
				$vkRow = db_fetch_array(db_select("SELECT box1 FROM grupper WHERE art='VK' AND kodenr='$displayValutaNr'", __FILE__ . " linje " . __LINE__));
				$displayValuta = htmlspecialchars($vkRow['box1'] ?? '');
			} else {
				$displayValuta = '';
			}
			$displayMomsfri     = !empty($kladdeInfo['momsfri']) ? 1 : 0;
			$displayForfald     = $kladdeInfo['forfaldsdate'] ? dkdato($kladdeInfo['forfaldsdate']) : '';
			$pfx = 'existingEntry';
		}
	}

	if (!$sourceId || empty($kladdeInfo)) {
		// New entry
		$currentKladdeId = isset($_GET['kladde_id']) ? (int)$_GET['kladde_id'] : 0;
		if ($currentKladdeId) {
			$qPrev = db_select("select id from kassekladde where kladde_id = '$currentKladdeId' order by id desc limit 1", __FILE__ . " linje " . __LINE__);
			if ($rPrev = db_fetch_array($qPrev)) $prevId = $rPrev['id'];
		}
		$displayBilag       = $bilag ?? '';
		// SD-716: a new line gets the journal's next voucher number, the same number the journal's own new line offers
		if ($displayBilag === '' && $currentKladdeId) {
			include_once(__DIR__ . '/../../finans/kassekladde_includes/bilagNumber.php');
			$displayBilag = bilagNextNumberForJournal($currentKladdeId);
		}
		$displayDato        = $dato ?? '';
		$displayFaktura     = $fakturanr ?? '';
		$displayBeskrivelse = $beskrivelse ?? '';
		$displayDebet       = $debet ?? '';
		$displayKredit      = $kredit ?? '';
		$displayAmount      = $sum ?? '';
		$displayAfd         = $afd ?? '';
		$displayProjekt     = $projekt ?? '';
		$displayValuta      = $valuta ?? '';
		$displayMomsfri     = !empty($momsfri) ? 1 : 0;
		$displayForfald     = $forfald ?? '';
		$pfx = 'newEntry';
	}

	// ---- Fetch all lines for this bilag + prev/next bilag navigation ----
	$escKladde     = (int)$currentKladdeId;
	$intBilag      = (int)$displayBilag;
	$bilagLines    = [];
	$prevBilagId   = 0;
	$nextBilagId   = 0;
	$docFolder_enc = urlencode($_GET['docFolder'] ?? '');
	$poolFile_enc  = urlencode($_GET['poolFile'] ?? '');
	$baseUrl       = "documents.php?source=kassekladde&kladde_id=$escKladde";

	if ($escKladde && $displayBilag !== '') {
		$escBilag = db_escape_string($displayBilag);
		$qAll = db_select(
			"SELECT id, bilag, beskrivelse, transdate, d_type, debet, k_type, kredit, faktura, amount, afd, projekt, valuta, momsfri, forfaldsdate" . (poolVatColumnsReady() ? ", debetvat, kreditvat " : " ") .
			"FROM kassekladde WHERE kladde_id = '$escKladde' AND bilag = '$escBilag' ORDER BY id ASC",
			__FILE__ . " linje " . __LINE__
		);
		while ($bl = db_fetch_array($qAll)) {
			$vn = (int)($bl['valuta'] ?? 0);
			if ($vn) {
				$vr = db_fetch_array(db_select("SELECT box1 FROM grupper WHERE art='VK' AND kodenr='$vn'", __FILE__ . " linje " . __LINE__));
				$bl['valuta'] = $vr['box1'] ?? '';
			} else {
				$bl['valuta'] = '';
			}
			$bilagLines[] = $bl;
		}

		if ($displayBilag !== '') {
			// Find prev bilag that has no document attached (skip bilag groups with documents)
			$qPB = db_select(
				"SELECT k.id, k.bilag FROM kassekladde k " .
				"WHERE k.kladde_id = '$escKladde' AND CAST(k.bilag AS integer) < $intBilag " .
				"AND NOT EXISTS (SELECT 1 FROM documents d WHERE d.source = 'kassekladde' AND d.source_id::text = k.id::text) " .
				"ORDER BY CAST(k.bilag AS integer) DESC, k.id ASC LIMIT 1",
				__FILE__ . " linje " . __LINE__
			);
			if ($rPB = db_fetch_array($qPB)) $prevBilagId = $rPB['id'];

			// Find next bilag that has no document attached
			$qNB = db_select(
				"SELECT k.id, k.bilag FROM kassekladde k " .
				"WHERE k.kladde_id = '$escKladde' AND CAST(k.bilag AS integer) > $intBilag " .
				"AND NOT EXISTS (SELECT 1 FROM documents d WHERE d.source = 'kassekladde' AND d.source_id::text = k.id::text) " .
				"ORDER BY CAST(k.bilag AS integer) ASC, k.id ASC LIMIT 1",
				__FILE__ . " linje " . __LINE__
			);
			if ($rNB = db_fetch_array($qNB)) $nextBilagId = $rNB['id'];
		}
	}

	// Reorder so the selected sourceId row comes first
	if ($sourceId && count($bilagLines) > 1) {
		usort($bilagLines, function($a, $b) use ($sourceId) {
			if ((string)$a['id'] === (string)$sourceId) return -1;
			if ((string)$b['id'] === (string)$sourceId) return 1;
			return (int)$a['id'] - (int)$b['id'];
		});
	}

	// Helper: render one full editable entry row
	$renderBilagRow = function($rowId, $d, $showLabels = true) use ($inStyle, $btnStyle, $svgSave, $svgCopy, $escKladde, $intBilag, $readOnly, $sourceId) {
		global $sprog_id;
		$pfx            = "row_{$rowId}";
		$momsfriChecked = !empty($d['momsfri']) ? ' checked' : '';
		$rowIdJs        = is_numeric($rowId) ? (int)$rowId : "'new'";
		$lbl            = function($text) use ($showLabels) { return $showLabels ? "<label>{$text}</label>" : ''; };
		$ro             = $readOnly ? ' readonly' : '';
		$roBg           = $readOnly ? ' background-color:#f0f0f0;' : '';
		$dis            = $readOnly ? ' disabled' : '';
		$cbVal          = is_numeric($rowId) ? (int)$rowId : '0';
		$cbChecked      = ((string)$cbVal === (string)$sourceId) ? ' checked' : '';
		print "<div class='kassebilag-entry' id='bilagEntry_{$rowId}' data-field-nav-row style='margin-bottom:6px; padding-bottom:6px; border-bottom:1px solid #e0e0e0;'>";
		print "<div class='topbar-fields-row'>";
		$linkIcon = '<svg style="width:14px;height:14px;vertical-align:-2px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>';
		print "<div class='topbar-field' style='justify-content:center;align-items:center;'>" . $lbl($linkIcon) . "<input type='checkbox' class='targetLineCheckbox' value='{$cbVal}'{$cbChecked} style='width:16px;height:16px;cursor:pointer;accent-color:{$GLOBALS['buttonColor']};' title='".findtekst('3268|Tilknyt bilag til denne linje', $sprog_id)."'></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('671|Bilag', $sprog_id).' #:') . "<input type='text' id='{$pfx}_Bilag' value=\"" . htmlspecialchars($d['bilag'] ?? '') . "\" style='width:55px;{$inStyle}{$roBg}'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('438|Dato', $sprog_id).':') . "<input type='text' id='{$pfx}_Dato' value=\"" . htmlspecialchars($d['dato'] ?? '') . "\" style='width:85px;{$inStyle}{$roBg}' placeholder='dd-mm-yyyy'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('643|Faktura', $sprog_id).':') . "<input type='text' id='{$pfx}_Faktura' value=\"" . htmlspecialchars($d['faktura'] ?? '') . "\" style='width:70px;{$inStyle}{$roBg}' placeholder='".findtekst('828|Fakturanr.', $sprog_id)."'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('914|Beskrivelse', $sprog_id).':') . "<input type='text' id='{$pfx}_Beskrivelse' value=\"" . htmlspecialchars($d['beskrivelse'] ?? '') . "\" style='width:180px;{$inStyle}{$roBg}' placeholder='".findtekst('914|Beskrivelse', $sprog_id)."'{$ro}></div>";
		// Debet/Kredit: F/D/K type + account, as in the journal. The names debe/kred/d_ty/k_ty + row number are what the
		// lookup panel (accountAutocomplete.js) binds to; read-only rows don't get them, so they get no panel.
		list($dType, $dNo) = poolAccountSplit($d['debet'] ?? '', $d['d_type'] ?? '', 'F');
		list($kType, $kNo) = poolAccountSplit($d['kredit'] ?? '', $d['k_type'] ?? '', is_numeric($rowId) ? 'F' : 'K');
		$rowNo = is_numeric($rowId) ? (int)$rowId : 0;
		$vatCodes = poolVatCodes();
		$accountCell = function($side, $label, $type, $no, $prefixes, $lastPostingsAttr, $savedVat) use ($pfx, $lbl, $inStyle, $roBg, $ro, $readOnly, $rowNo, $vatCodes, $d) {
			global $sprog_id, $regnaar;
			$info = $no !== '' ? poolAccountInfo($type, $no, $regnaar) : array('name' => '', 'moms' => '');
			$typeName = $readOnly ? '' : " name='{$prefixes[0]}{$rowNo}'";
			$noName = $readOnly ? '' : " name='{$prefixes[1]}{$rowNo}' autocomplete='off'{$lastPostingsAttr}";
			$typeTitle = htmlspecialchars(findtekst('5285|F = finanskonto, D = debitor, K = kreditor', $sprog_id), ENT_QUOTES);
			print "<div class='topbar-field pool-account-field'>" . $lbl(findtekst($label, $sprog_id).':');
			print "<div class='pool-account-inputs'>";
			print "<input type='text' id='{$pfx}_{$side}Type' class='pool-account-type' maxlength='1' value='$type' title='$typeTitle' style='width:20px;{$inStyle}{$roBg}'{$ro}{$typeName}>";
			print "<input type='text' id='{$pfx}_{$side}' class='pool-account-no' data-side='$side' value=\"" . htmlspecialchars($no) . "\" style='width:60px;{$inStyle}{$roBg}' placeholder='".findtekst('592|Konto', $sprog_id)."'{$ro}{$noName}>";
			// SD-725: the VAT code, named as in the journal (dvat/kvat + row number) so the lookup panel sets it when an account is chosen
			$accountVat = array_key_exists($info['moms'], $vatCodes) && $type === 'F' ? $info['moms'] : '';
			$shownVat = poolVatShown($savedVat, $accountVat, !empty($d['momsfri']), $side === 'Debet' ? ($d['kreditvat'] ?? null) : ($d['debetvat'] ?? null), $vatCodes);
			$vatName = $readOnly ? '' : " name='" . ($side === 'Debet' ? 'dvat' : 'kvat') . $rowNo . "'";
			$vatTitle = htmlspecialchars(findtekst('770|Moms', $sprog_id), ENT_QUOTES);
			print "<select id='{$pfx}_{$side}Vat' class='pool-account-vatcode' data-account-vat='" . htmlspecialchars($accountVat, ENT_QUOTES) . "' title='$vatTitle' tabindex='-1' style='width:52px;{$inStyle}{$roBg}'" . ($readOnly ? ' disabled' : '') . "$vatName>";
			print "<option value=''></option>";
			foreach ($vatCodes as $code => $desc) {
				$selected = $code === $shownVat ? ' selected' : '';
				print "<option value='" . htmlspecialchars($code, ENT_QUOTES) . "' title='" . htmlspecialchars($desc, ENT_QUOTES) . "'$selected>" . htmlspecialchars($code) . "</option>";
			}
			print "</select>";
			print "</div>";
			print "<div class='pool-account-name' id='{$pfx}_{$side}Name' title=\"" . htmlspecialchars($info['name']) . "\">" . htmlspecialchars($info['name']) . "</div>";
			print "</div>";
		};
		// "sidste 5 posteringer": the Debet panel offers the counter-accounts used with the Kredit account, and vice versa
		$escKladdeId = (int)$escKladde;
		$lastCharset = (isset($GLOBALS['db_encode']) && $GLOBALS['db_encode'] == 'UTF8') ? 'UTF-8' : 'ISO-8859-1';
		$dLast = (!$readOnly && $kNo !== '') ? sidste_5_forslag_attr($kNo, $kType, 'D', $lastCharset, $escKladdeId, $sprog_id) : '';
		$kLast = (!$readOnly && $dNo !== '') ? sidste_5_forslag_attr($dNo, $dType, 'K', $lastCharset, $escKladdeId, $sprog_id) : '';
		$accountCell('Debet', '1000|Debet', $dType, $dNo, array('d_ty', 'debe'), $dLast, $d['debetvat'] ?? null);
		$accountCell('Kredit', '1001|Kredit', $kType, $kNo, array('k_ty', 'kred'), $kLast, $d['kreditvat'] ?? null);
		print "<div class='topbar-field'>" . $lbl(findtekst('934|Beløb', $sprog_id).':') . "<input type='text' id='{$pfx}_Amount' value=\"" . htmlspecialchars($d['amount'] ?? '') . "\" style='width:80px;{$inStyle}{$roBg}' placeholder='0,00'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('2464|Afd.', $sprog_id).':') . "<input type='text' id='{$pfx}_Afd' value=\"" . htmlspecialchars($d['afd'] ?? '') . "\" style='width:50px;{$inStyle}{$roBg}' placeholder='".findtekst('2464|Afd.', $sprog_id)."'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('3269|Proj.', $sprog_id).':') . "<input type='text' id='{$pfx}_Projekt' value=\"" . htmlspecialchars($d['projekt'] ?? '') . "\" style='width:50px;{$inStyle}{$roBg}' placeholder='".findtekst('3269|Proj.', $sprog_id)."'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('776|Valuta', $sprog_id).':') . "<input type='text' id='{$pfx}_Valuta' value=\"" . htmlspecialchars($d['valuta'] ?? '') . "\" style='width:50px;{$inStyle}{$roBg}' placeholder='DKK'{$ro}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('2589|u/m', $sprog_id).':') . "<input type='checkbox' id='{$pfx}_Momsfri'{$momsfriChecked}{$dis}></div>";
		print "<div class='topbar-field'>" . $lbl(findtekst('1070|Forfald', $sprog_id).':') . "<input type='text' id='{$pfx}_Forfald' value=\"" . htmlspecialchars($d['forfald'] ?? '') . "\" style='width:85px;{$inStyle}{$roBg}' placeholder='dd-mm-yyyy'{$ro}></div>";
		if (!$readOnly) {
			print "<div class='topbar-field'><a href='#' onclick=\"duplicateRow($rowIdJs, $escKladde, $intBilag); return false;\" title='".findtekst('3267|Duplikér', $sprog_id).' '.lcfirst(findtekst('3266|Linje', $sprog_id))."' style=\"$btnStyle\">$svgCopy &nbsp;".findtekst('3267|Duplikér', $sprog_id)."</a></div>"; #Duplikér linje
		}
		print "</div>"; // topbar-fields-row
		print "</div>"; // kassebilag-entry
	};

	// SD-719: the config below is inside kassebilagTopBar, so an in-place document switch (docPoolSwitch.js) brings the new document's config along
	print "<div id='kassebilagTopBar'>";

	// SD-720: the captured amount of the document is the total "Fordeling" splits; without one, the first row's amount
	$splitDocAmount = '';
	if ($poolFile !== '' && $poolFile !== null) {
		$splitRow = db_fetch_array(db_select("SELECT amount FROM pool_files WHERE filename = '" . db_escape_string($poolFile) . "' ORDER BY id DESC LIMIT 1", __FILE__ . " linje " . __LINE__));
		$splitDocAmount = $splitRow ? (string)$splitRow['amount'] : '';
	}
	print "<script>window.saldiPoolSplit = " . json_encode(array(
		'docAmount' => $splitDocAmount,
		'texts'     => array(
			'remove'    => findtekst('5351|Fjern linjen', $sprog_id),
			'notBalanced' => findtekst('5350|Bilaget går ikke op: rest', $sprog_id),
		),
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";</script>";

	// SD-722: what the extraction read for this document, the suggestion endpoint and "Rapportér fejl i aflæsning" (poolCapture.js)
	$captureState = poolCaptureClientState((string)$poolFile);
	$captureReport = poolCaptureReady() ? poolCaptureReportSettings() : array('enabled' => false);
	print "<script>window.saldiPoolCapture = " . json_encode(array(
		'poolFile'      => (string)$poolFile,
		'kladdeId'      => (int)$escKladde,
		'readOnly'      => (bool)$readOnly,
		'fields'        => $captureState['fields'],
		'vendorMatch'   => $captureState['vendorMatch'],
		'reportEnabled' => (bool)$captureReport['enabled'] && (string)$poolFile !== '',
		'endpoint'      => 'docsIncludes/poolCaptureReport.php',
		'suggestUrl'    => '../finans/kassekladde_includes/contraSuggestionLookup.php',
		'texts'         => poolCaptureClientTexts($sprog_id),
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";</script>";

	// Debet/Kredit lookup (docPoolAccounts.js) and the card button on the panel's lines (accountAutocomplete.js)
	print "<script>
	window.saldiPoolAccounts = " . json_encode(array('lookupUrl' => 'docsIncludes/poolAccountLookup.php', 'kladdeId' => $escKladde)) . ";
	window.saldiPoolSaveNext = " . json_encode(array(
		'kladdeId'  => (int)$escKladde,
		'bilag'     => (int)$intBilag,
		'readOnly'  => (bool)$readOnly,
		'journalUrl' => '../finans/kassekladde.php?kladde_id=' . (int)$escKladde,
		'texts'     => array(
			'mandatory' => findtekst('5334|Obligatorisk', $sprog_id),
			'noMore'    => findtekst('5335|Ingen flere bilag i puljen', $sprog_id),
			'toJournal' => findtekst('5336|Tilbage til kassekladden', $sprog_id),
			'saving'    => findtekst('3|Gem', $sprog_id) . '...',
			'stale'     => findtekst('5253|Dokumentet er ændret. Genindlæs det før du gemmer.', $sprog_id),
		),
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";
	window.saldiShortcuts = " . json_encode(kkShortcutUserProfile($bruger_id)) . ";
	" . ($readOnly ? '' : "window.saldiInvoiceReuse = " . json_encode(array(
		'url'      => '../finans/kassekladde_includes/invoiceReuseCheck.php',
		'kladdeId' => $escKladde,
		'poolFile' => (string)$poolFile,
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";") . "
	window.saldiAccountCard = " . json_encode(array(
		'url'      => '../finans/kassekladde_includes/openAccountCard.php',
		'kladdeId' => $escKladde,
		'titles'   => array(
			'F' => findtekst('1196|Specifikation for', $sprog_id) . ' ' . findtekst('2131|konto', $sprog_id),
			'D' => findtekst('356|Debitorkort', $sprog_id),
			'K' => findtekst('1184|Kreditorkort', $sprog_id),
		),
		'unsaved'  => findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id),
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";
	</script>";

	// Title + bilag-group navigation
	print "<div class='topbar-nav' style='margin-bottom:8px;'>";
	print "<span class='topbar-title' id='entryTitle'>" . findtekst('1408|Kassebilag', $sprog_id) . ($displayBilag !== '' ? " &mdash; " . findtekst('671|Bilag', $sprog_id) . " #{$displayBilag}" : "") . "</span>";
	if ($prevBilagId) {
		$txt = findtekst('2598|Forrige', $sprog_id).' '.lcfirst(findtekst('671|Bilag', $sprog_id)); #Forrige bilag
		print "<a href=\"{$baseUrl}&sourceId={$prevBilagId}&docFolder={$docFolder_enc}&poolFile={$poolFile_enc}\" style=\"$btnStyle\">$svgChevronLeft $txt</a>";
	} else {
		$txt = findtekst('2598|Forrige', $sprog_id).' '.lcfirst(findtekst('671|Bilag', $sprog_id)); #Forrige bilag
		print "<span style=\"$btnStyleDisabled\">$svgChevronLeft $txt</span>";
	}
	if ($nextBilagId) {
		$txt = findtekst('1200|Næste', $sprog_id).' '.lcfirst(findtekst('671|Bilag', $sprog_id)); #Næste bilag
		print "<a href=\"{$baseUrl}&sourceId={$nextBilagId}&docFolder={$docFolder_enc}&poolFile={$poolFile_enc}\" style=\"$btnStyle\">$txt $svgChevronRight</a>";
	} else {
		$txt = findtekst('1200|Næste', $sprog_id).' '.lcfirst(findtekst('671|Bilag', $sprog_id)); #Næste bilag
		print "<span style=\"$btnStyleDisabled\">$txt $svgChevronRight</span>";
	}
	$bilagParam = $displayBilag !== '' ? '&bilag=' . urlencode($displayBilag) : '';
	if (!$readOnly) {
		$txt1 = findtekst('39|Ny', $sprog_id).' '.lcfirst(findtekst('3266|Linje', $sprog_id)); #Ny linje
		$txt2 = findtekst('3|Gem', $sprog_id).' '.lcfirst(findtekst('2498|Alle', $sprog_id));  #Gem alle
		$txt3 = findtekst('3339|Overfør data', $sprog_id);
		print "<a href=\"{$baseUrl}&sourceId=0{$bilagParam}&docFolder={$docFolder_enc}&poolFile={$poolFile_enc}\" style=\"$btnStyle\">$svgPlus $txt1</a>";
		// SD-720: a row of the same bilag with the remaining amount (docPoolSplit.js)
		print "<a href='#' id='splitRowBtn' onclick='poolSplit.addRow(); return false;' style=\"$btnStyle\">$svgPlus " . findtekst('5348|Fordeling', $sprog_id) . "</a>";
		// SD-716: "Gem og næste" is the main action (also on Enter); "Gem alle" saves without leaving the document
		$txtSaveNext = findtekst('5332|Gem og næste', $sprog_id);
		$txtSkip = findtekst('5333|Spring over', $sprog_id);
		print "<a href='#' id='saveNextBtn' onclick='poolSaveAndNext(); return false;' style=\"$btnStyle\" title='Enter'>$svgSave &nbsp; $txtSaveNext &#8629;</a>";
		print "<a href='#' id='gemAlleBtn' onclick='saveAllRows(); return false;' style=\"$btnStyle opacity: 0.85;\">$svgSave &nbsp; $txt2</a>";
		print "<a href='#' id='skipDocBtn' onclick='poolSkipDocument(); return false;' style=\"$btnStyle opacity: 0.85;\">$txtSkip $svgChevronRight</a>";
		print "<a href='#' id='transferDataBtn' onclick='transferDataFromSelectedFile(); return false;' style=\"$btnStyle\">$svgPointer &nbsp;$txt3</a>";
	} else {
		$txt = findtekst('637|Bogført', $sprog_id);
		print "<span style='color:#999; font-size:12px; font-weight:bold; padding:3px 8px;'>$txt</span>";
	}
	print "</div>"; // topbar-nav header

	// Count total rows (existing + new if applicable)
	$totalRows = count($bilagLines) + (!$sourceId ? 1 : 0);
	$collapsible = $totalRows > 1;

	print "<div id='bilagRowsContainer' data-field-nav>";

	// Keep the selected new row first so transfer data remains visible when other rows are collapsed.
	if (!$sourceId) {
		print "<div class='bilag-row-wrapper'>";
		$renderBilagRow('new', [
			'bilag'       => $displayBilag,
			'dato'        => $displayDato,
			'faktura'     => $displayFaktura,
			'beskrivelse' => $displayBeskrivelse,
			'debet'       => $displayDebet,
			'kredit'      => $displayKredit,
			'amount'      => $displayAmount,
			'afd'         => $displayAfd,
			'projekt'     => $displayProjekt,
			'valuta'      => $displayValuta,
			'momsfri'     => $displayMomsfri,
			'forfald'     => $displayForfald,
			'debetvat'    => $debetvat,
			'kreditvat'   => $kreditvat,
		], true);
		print "</div>";
	}

	// Render all existing lines for this bilag
	foreach ($bilagLines as $blIdx => $bl) {
		$hiddenClass = ($collapsible && (!$sourceId || $blIdx >= 1)) ? " style='display:none;'" : "";
		print "<div class='bilag-row-wrapper'" . $hiddenClass . ">";
		$renderBilagRow($bl['id'], [
			'bilag'       => $bl['bilag'],
			'dato'        => $bl['transdate'] ? dkdato($bl['transdate']) : '',
			'faktura'     => $bl['faktura'] ?? '',
			'beskrivelse' => $bl['beskrivelse'] ?? '',
			'd_type'      => $bl['d_type'] ?? '',
			'debet'       => $bl['debet'] ?? '',
			'k_type'      => $bl['k_type'] ?? '',
			'kredit'      => $bl['kredit'] ?? '',
			'amount'      => $bl['amount'] ? dkdecimal($bl['amount']) : '',
			'afd'         => $bl['afd'] ?? '',
			'projekt'     => $bl['projekt'] ?? '',
			'valuta'      => $bl['valuta'] ?? '',
			'momsfri'     => $bl['momsfri'] ?? 0,
			'forfald'     => $bl['forfaldsdate'] ? dkdato($bl['forfaldsdate']) : '',
			'debetvat'    => $bl['debetvat'] ?? null,
			'kreditvat'   => $bl['kreditvat'] ?? null,
		], $sourceId && $blIdx === 0);
		print "</div>";
	}

	print "</div>"; // bilagRowsContainer

	if (!$readOnly) {
		// SD-720: "Bilagsbalance" under the rows, and the empty row "Fordeling" copies (ids row_tpl_*, renamed per added row)
		print "<div id='poolSplitBalance' class='pool-split-balance' style='display:none;'>";
		print "<span class='pool-split-label'>" . findtekst('5349|Bilagsbalance', $sprog_id) . ":</span> <span class='pool-split-value'></span>";
		print "<span class='pool-split-warning' role='alert'></span>";
		print "</div>";
		print "<template id='poolSplitTemplate'>";
		print "<div class='bilag-row-wrapper'>";
		$renderBilagRow('tpl', array('d_type' => 'F', 'k_type' => 'K'), false);
		print "</div>";
		print "</template>";
	}

	// Toggle button when more than 1 row
	if ($collapsible) {
		$hiddenCount = $totalRows - 1;
		$bilagKey = $escKladde . '_' . $intBilag;
		$txt = findtekst('1133|Vis', $sprog_id)." {$hiddenCount} ".lcfirst(findtekst('3270|Flere linjer', $sprog_id)); #Vis [X] flere linjer
		print "<a href='#' id='bilagToggleBtn' onclick='toggleBilagRows(); return false;' style=\"$btnStyle; display:block; text-align:center; margin-top:2px; font-size:11px;\">";
		print "<span id='bilagToggleText'>$txt &#9660;</span></a>";
		print "<script>
		var bilagStorageKey = 'bilagRowsExpanded_' + " . json_encode($bilagKey) . ";
		function toggleBilagRows() {
			var rows = document.querySelectorAll('#bilagRowsContainer .bilag-row-wrapper');
			var btn = document.getElementById('bilagToggleText');
			var expanded = rows[1] && rows[1].style.display !== 'none';
			for (var i = 1; i < rows.length; i++) {
				rows[i].style.display = expanded ? 'none' : '';
			}
			if (expanded) {
				btn.innerHTML = '".findtekst('1133|Vis', $sprog_id)." ' + (rows.length - 1) + ' ".lcfirst(findtekst('3270|Flere linjer', $sprog_id))." &#9660;'; // Vis [X] flere linjer
				localStorage.removeItem(bilagStorageKey);
			} else {
				btn.innerHTML = '".findtekst('1132|Skjul', $sprog_id)." ".findtekst('5020|linjer', $sprog_id)." &#9650;'; // Skjul linjer
				localStorage.setItem(bilagStorageKey, '1');
			}
		}
		document.addEventListener('DOMContentLoaded', function() {
			if (localStorage.getItem(bilagStorageKey) === '1') {
				var rows = document.querySelectorAll('#bilagRowsContainer .bilag-row-wrapper');
				var btn = document.getElementById('bilagToggleText');
				for (var i = 1; i < rows.length; i++) {
					rows[i].style.display = '';
				}
				if (btn) btn.innerHTML = '".findtekst('1132|Skjul', $sprog_id)." ".findtekst('5020|linjer', $sprog_id)." &#9650;'; // Skjul linjer
			}
		});
		</script>";
	}

	// Ensure at least one checkbox is checked and highlight selected rows
	print "<script>
	document.addEventListener('DOMContentLoaded', function() {
		var cbs = document.querySelectorAll('.targetLineCheckbox');
		if (cbs.length > 0 && !document.querySelector('.targetLineCheckbox:checked')) {
			cbs[0].checked = true;
		}
		function updateTargetHighlights() {
			document.querySelectorAll('.kassebilag-entry').forEach(function(e) {
				e.style.backgroundColor = '';
			});
			document.querySelectorAll('.targetLineCheckbox:checked').forEach(function(cb) {
				var entry = cb.closest('.kassebilag-entry');
				if (entry) entry.style.backgroundColor = '#e8f4fd';
			});
		}
		cbs.forEach(function(cb) {
			cb.addEventListener('change', updateTargetHighlights);
		});
		updateTargetHighlights();
	});
	</script>";

	print "</div>"; // kassebilagTopBar
}

// ---- MAIN ROW (leftPanel + resizer + rightPanel) ----
print "<div id='docPoolMain'>";
print "<div id='leftPanel'>";

	$langId = !empty($sprog_id) ? intval($sprog_id) : 1;

// View mode toggle and search box
print "<div id='docPoolToolbar' style='display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; padding: 8px; background-color: #f8f9fa; border-radius: 6px;'>";
// Search box
print "<div style='flex: 1; margin-right: 10px;'>";
print "<input type='text' id='poolSearchBox' placeholder='".findtekst('913|Søg', $sprog_id)."...' oninput='filterPoolFiles()' style='width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 13px; box-sizing: border-box;'>";
print "</div>";
// View mode toggle and extract all button
print "<div style='display: flex; gap: 8px;'>";
// Auto-extract toggle
print "<label title='".findtekst('3271|Auto-udtræk fakturadata ved upload', $sprog_id)."' style='display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 12px; color: #495057; white-space: nowrap; padding: 0 4px;'>";
print "<span style='position: relative; display: inline-block; width: 36px; height: 20px;'>";
print "<input type='checkbox' id='autoExtractToggle' " . (isset($_COOKIE['autoExtract']) && $_COOKIE['autoExtract'] === '0' ? "" : "checked") . " onchange='toggleAutoExtract(this)' style='opacity: 0; width: 0; height: 0;'>";
print "<span id='autoExtractSlider' style='position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: " . (isset($_COOKIE['autoExtract']) && $_COOKIE['autoExtract'] === '0' ? "#ccc" : "#17a2b8") . "; transition: .3s; border-radius: 20px;'></span>";
print "<span id='autoExtractKnob' style='position: absolute; height: 16px; width: 16px; left: " . (isset($_COOKIE['autoExtract']) && $_COOKIE['autoExtract'] === '0' ? "2px" : "18px") . "; bottom: 2px; background-color: white; transition: .3s; border-radius: 50%;'></span>";
print "</span>";
print "AI scan</label>";
// Extract all button
print "<button type='button' id='extractAllBtn' onclick='extractAllPoolFiles()' title='".findtekst('3272|Opdatér alle filer med fakturadata', $sprog_id)."' style='padding: 8px 12px; background-color: #17a2b8; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 4px;'>$svgScan <span style='font-size: 12px;'>".findtekst('898|Opdatér', $sprog_id).' '.lcfirst(findtekst('2498|Alle', $sprog_id))."</span></button>"; #Opdatér alle
// Delete selected button
print "<button type='button' id='deleteSelectedBtn' onclick='deleteSelectedFiles()' title='".findtekst('3273|Slet valgte filer', $sprog_id)."' style='padding: 8px 12px; background-color: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 4px;'>$svgTrash <span style='font-size: 12px;'>".findtekst('1146|Slet valgte', $sprog_id)."</span></button>";
// SD-717: archive the selection ("Gendan valgte" in the archive; docPoolArchive.js swaps the label) and the archive filter
$svgArchive = '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="21 8 21 21 3 21 3 8"></polyline><rect x="1" y="3" width="22" height="5"></rect><line x1="10" y1="12" x2="14" y2="12"></line></svg>';
print "<button type='button' id='archiveSelectedBtn' onclick='poolArchive.runSelected()' data-restore-label='".htmlspecialchars(findtekst('5342|Gendan valgte', $sprog_id), ENT_QUOTES)."' style='padding: 8px 12px; background-color: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 4px;'>$svgArchive <span style='font-size: 12px;'>".findtekst('5341|Arkivér valgte', $sprog_id)."</span></button>";
print "<label style='display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 12px; color: #495057; white-space: nowrap; padding: 0 4px;'>";
print "<input type='checkbox' id='poolShowArchived' onchange='poolArchive.toggleView(this.checked)' style='cursor: pointer;'>".findtekst('5338|Vis arkiverede', $sprog_id)."</label>";
print "<script>window.saldiPoolArchive = " . json_encode(array(
	'db'         => (string)$db,
	'handlerUrl' => 'docsIncludes/extractInvoiceHandler.php',
	'texts'      => array(
		'archive'      => findtekst('5337|Arkivér', $sprog_id),
		'restore'      => findtekst('5339|Gendan', $sprog_id),
		'archived'     => findtekst('5343|Arkiveret', $sprog_id),
		'deletes'      => findtekst('5398|Slettes', $sprog_id),
		'noneSelected' => findtekst('5345|Ingen bilag valgt.', $sprog_id),
		'emptyArchive' => findtekst('5344|Ingen arkiverede bilag', $sprog_id),
	),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";</script>";
print "<div style='display: flex; gap: 0;'>";
print "<button type='button' id='tableViewBtn' onclick='setViewMode(\"table\")' title='".findtekst('3274|Tabelvisning', $sprog_id)."' style='padding: 8px 12px; background-color: $buttonColor; color: $buttonTxtColor; border: none; border-radius: 4px 0 0 4px; cursor: pointer; font-size: 14px;'>$svgTable</button>";
print "<button type='button' id='cardViewBtn' onclick='setViewMode(\"card\")' title='".findtekst('3275|Kortvisning', $sprog_id)."' style='padding: 8px 12px; background-color: #e9ecef; color: #495057; border: none; border-radius: 0 4px 4px 0; cursor: pointer; font-size: 14px;'>$svgGrid</button>";
print "</div>";
print "</div>";
print "</div>";

// Preview popup container (for card view hover)
print "<div id='previewPopup' style='display: none; position: fixed; z-index: 99999; background: white; border-radius: 8px; box-shadow: 0 4px 20px rgba(0,0,0,0.3); padding: 10px; max-width: 500px; max-height: 600px; overflow: hidden;'>";
print "<div id='previewTitle' style='padding: 8px; background: $buttonColor; color: $buttonTxtColor; border-radius: 4px 4px 0 0; margin: -10px -10px 10px -10px; font-size: 12px; font-weight: bold;'>".findtekst('3276|Forhåndsvisning', $sprog_id)."</div>";
print "<div id='previewContent'><div style='display: flex; align-items: center; justify-content: center; width: 480px; height: 550px; background: #f5f5f5; color: #666; font-size: 14px;'>".findtekst('3277|Indlæser', $sprog_id)."...</div></div>";
print "</div>";

print "<div id='fileListContainer'>".findtekst('3277|Indlæser', $sprog_id).' '.lcfirst(findtekst('3278|Filer', $sprog_id))."...</div>"; #Indlæser filer...
// Fixed bottom section will be added here later via PHP (before leftPanel closes)


// $combinedParams = $params . '&' . $poolParams; 
$encodedDir = urlencode($dir);
$poolFileJs = json_encode($poolFile); // safely escapes quotes
$JsSum      = json_encode($sum); // safely escapes quotes
$JsDato     = json_encode($dato); // kassekladde date for matching

// SD-719: the first page of the list, as the browser's first request (fetchFiles()) asks for it when nothing is stored, so it
// needn't wait for a second round trip. The browser compares the parameters and fetches as before when they differ.
// Not for the in-place switch (docPoolSwitch.js), which keeps its list.
$poolListSeedJs = 'null';
$poolParamsJs = json_encode((string)$poolParams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if (empty($_SERVER['HTTP_X_POOL_SWITCH'])) {
	$seedCurrent = '';
	foreach ((array)($_GET['poolFile'] ?? array()) as $seedFile) {
		if (trim((string)$seedFile) !== '') $seedCurrent = (string)$seedFile;
	}
	$seedQuery = array('dir' => $encodedDir, 'poolParams' => $poolParams, 'limit' => '50', 'offset' => '0');
	if ($sum !== null && $sum !== '') $seedQuery['sum'] = (string)$sum;
	if ($dato !== null && $dato !== '') $seedQuery['dato'] = (string)$dato;
	if ($seedCurrent !== '') $seedQuery['current'] = $seedCurrent;
	$seedQuery['toCurrent'] = '1';
	try {
		require_once __DIR__ . '/poolListData.php';
		$poolListSeedJs = json_encode(array('query' => $seedQuery, 'data' => poolListData($seedQuery)),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		if ($poolListSeedJs === false) $poolListSeedJs = 'null';
	} catch (Throwable $e) {
		error_log('docPool list seed: ' . $e->getMessage());
		$poolListSeedJs = 'null';
	}
}


// Calculate lightened button color using PHP function from topline_settings.php
$lightButtonColor = brightenColor($buttonColor, 0.6); // Lighten by 60% (0.6 = 60%)

$buttonColorJs      = json_encode($buttonColor);
$buttonTxtColorJs   = json_encode($buttonTxtColor);
$lightButtonColorJs = json_encode($lightButtonColor);

$txt1   = findtekst(   '3|Gem', $sprog_id);
$txt2   = findtekst(   '5|Annullér', $sprog_id);
$txt3   = findtekst(  '89|Vælg alle', $sprog_id);
$txt4   = findtekst( '216|Emne', $sprog_id);
$txt5   = findtekst( '438|Dato', $sprog_id);
$txt5l  = lcfirst($txt5); #dato
$txt6   = findtekst( '592|Konto', $sprog_id);
$txt7   = findtekst( '776|Valuta', $sprog_id);
$txt8   = findtekst( '828|Fakturanr.', $sprog_id);
$txt9   = findtekst( '914|Beskrivelse', $sprog_id);
$txt10  = findtekst( '934|Beløb', $sprog_id);
$txt11  = findtekst( '951|Leverandør', $sprog_id);
$txt_mb42_duplicate = findtekst('5248|Mulig dublet', $sprog_id);
$txt12  = findtekst('1099|Slet', $sprog_id);
$txt13  = findtekst('2148|Redigér', $sprog_id);
$txt14  = findtekst('3266|Linje', $sprog_id);
$txt15  = findtekst('2498|Alle', $sprog_id);
$txt16  = findtekst('3267|Duplikér', $sprog_id);
$txt17  = findtekst('3276|Forhåndsvisning', $sprog_id);
$txt18  = findtekst('3279|XML-dokument', $sprog_id);
$txt19  = findtekst('3280|Klik for at se dokumentet i panelet', $sprog_id);
$txt20  = findtekst('3281|Forhåndsvisning ikke tilgængelig', $sprog_id);
$txt21  = findtekst('3282|Fejl ved indlæsning af filer', $sprog_id);
$txt22  = findtekst('3283|Ingen filer fundet', $sprog_id);
$txt23  = findtekst('3284|Fil', $sprog_id);
$txt24  = findtekst('3285|Handlinger', $sprog_id);
$txt25  = findtekst('3286|Udtræk fakturadata', $sprog_id);
$txt26  = findtekst('3292|Indsæt valgte', $sprog_id);
$txt27  = findtekst('3289|Klik for at vælge', $sprog_id);
$txt28  = findtekst('3293|Klik for at vælge alle bilag med', $sprog_id);
$txt29  = findtekst('3294|Klik for at vælge alle bilag i denne kombination', $sprog_id);
$txt30  = findtekst('3301|Fakturanummer', $sprog_id);
$txt31  = findtekst('3302|Fejl ved gemning', $sprog_id);
$txt32  = findtekst('3303|Prøv igen', $sprog_id);
$poolListErrorJs = jsString(array($txt21, '. ', $txt32, '.'));
$txt33  = findtekst('3304|Vælg mindst ét bilag', $sprog_id);
$txt34  = findtekst('3305|Fejl ved indsætning', $sprog_id);
$txt35  = findtekst('3306|Er du sikker på at du vil slette', $sprog_id);
$txt36  = findtekst('3307|Udtrukket data', $sprog_id);
$txt37  = findtekst('3308|Vil du opdatere filen med disse data?', $sprog_id);
$txt38  = findtekst('3309|Ukendt fejl', $sprog_id);
$txt39  = findtekst('3310|Fejl ved udtræk', $sprog_id);
$txt40  = findtekst('3311|Ingen data kunne udtrækkes', $sprog_id);
$txt41  = findtekst('3312|Ingen filer i puljen at opdatere', $sprog_id);
$txt42  = findtekst('3313|Opdatering afsluttet', $sprog_id);
$txt43  = findtekst('3314|Behandlet', $sprog_id);
$txt44  = findtekst('3315|Succesfulde', $sprog_id);
$txt45  = findtekst('3316|Fejlede', $sprog_id);
$txt46  = findtekst('3317|Ingen filer valgt. Vælg venligst de filer du vil slette.', $sprog_id);
$txt47  = findtekst('3319|Sletning afsluttet', $sprog_id);
$txt48  = findtekst('3320|Slettet', $sprog_id);
$txt49  = findtekst('3321|Gemmer', $sprog_id);
$txt50  = findtekst('3322|Gemt', $sprog_id);
$txt51  = findtekst('3323|Duplikerer', $sprog_id);
$txt52  = findtekst('3324|Fejl ved duplikering', $sprog_id);
$txt53  = lcfirst(findtekst('3278|Filer', $sprog_id));                                          #filer
$txt54  = lcfirst(findtekst('3288|Fundet', $sprog_id));                                         #fundet
$txt55  = lcfirst(findtekst('3291|Bilag giver', $sprog_id));                                    #bilag giver
$txt56  = lcfirst(findtekst('3296|Bilag matcher beløbet', $sprog_id));                          #bilag matcher beløbet
$txt57  = lcfirst(findtekst('3297|Og datoen', $sprog_id));                                      #og datoen
$txt58  = lcfirst(findtekst('3298|Bilag matcher datoen', $sprog_id));                           #bilag matcher datoen
$txt59  = lcfirst(findtekst('3299|Bilag giver tilsammen', $sprog_id));                          #bilag giver tilsammen
$txt60  = lcfirst(findtekst('3318|Fil(er)', $sprog_id));                                        #fil(er)
$txt61  = findtekst('438|Dato', $sprog_id)." (".findtekst('3300|ÅÅÅÅ-MM-DD', $sprog_id).")";    #Dato (ÅÅÅÅ-MM-DD)
$txt62  = findtekst('3290|Kombination', $sprog_id)." ".$txt54;                                  #Kombination fundet
$txt63  = findtekst('3287|Perfekt', $sprog_id)." match";                                        #Perfekt match
$txt64  = $txt10." match";                                                                      #Beløb match
$txt65  = $txt5 ." match";                                                                      #Dato match
$txt66  = $txt63." (".lcfirst($txt10).": ";                                                     #Perfekt match (beløb:
$txt67  = $txt64." (".lcfirst($txt10).": ";                                                     #Beløb match (beløb:
$txt68  = $txt28." " .lcfirst($txt63);                                                          #Klik for at vælge alle bilag med perfekt match
$txt69  = $txt28." " .lcfirst($txt64);                                                          #Klik for at vælge alle bilag med beløb match
$txt70  = $txt28." " .lcfirst($txt65);                                                          #Klik for at vælge alle bilag med dato match
$txt71  = $txt31.". ".$txt32.".";                                                               #Fejl ved gemning. Prøv igen.
$txt72  = $txt1 ." ".lcfirst($txt15);                                                           #Gem alle
$txt73  = $txt15." ".lcfirst($txt50)."!";                                                       #Alle gemt!
$txt74  = $txt16." ".lcfirst($txt14);                                                           #Duplikér linje
$txt75  = findtekst('5451|Rækkerne i fordelingen er ikke gemt. Gem dem først med', $sprog_id)." \"".$txt72."\".";
$txt75Js = json_encode($txt75, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$poolSuggestedText = findtekst('5255|Forslag', $sprog_id);
$poolAcceptedText = findtekst('5256|Rettet / accepteret', $sprog_id);
$txtPoolOf   = findtekst('5346|af', $sprog_id);        // SD-719: "50 af 497"
$txtPoolMore = findtekst('5347|Vis flere', $sprog_id);
$poolStaleText = findtekst('5253|Dokumentet er ændret. Genindlæs det før du gemmer.', $sprog_id);

print <<<JS
<script>
(() => {
    let docData     = [];
    let currentSort = null; // null until the user sorts by a column: the list is in _docPoolData.php order

    
    // Helper: parse amount string to float, handling English format (1,000.00) correctly
    function parseAmountToFloat(val) {
        if (!val) return NaN;
        var s = val.toString().trim();
		// Handle malformed numbers like 1.234.56
		if ((s.match(/\./g) || []).length > 1 && s.indexOf(',') === -1) {
			var parts   = s.split('.');
			var decimal = parts.pop();       // last part = decimal
			var integer = parts.join('');    // rest = integer
			s = integer + '.' + decimal;
		}
        // If it has both commas and dots, and the last dot comes after the last comma,
        // it's English format (commas are thousands separators) - strip commas
        var lastComma = s.lastIndexOf(',');
        var lastDot   = s.lastIndexOf('.');
        if (lastComma !== -1 && lastDot !== -1 && lastDot > lastComma) {
            // English format: 1,000.00 -> 1000.00
            s = s.replace(/,/g, '');
        } else if (lastComma !== -1 && lastDot !== -1 && lastComma > lastDot) {
            // Danish/European format: 1.000,50 -> 1000.50
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (lastComma !== -1 && lastDot === -1) {
            // Only comma, could be Danish decimal: 1000,50 -> 1000.50
            s = s.replace(',', '.');
        }
        return parseFloat(s);
    }
	window.parseAmountToFloat = parseAmountToFloat; // expose to global scope
    const containerId = 'fileListContainer';
	// Get poolFile from URL if present (user clicked on a row), otherwise null (no auto-selection)
	const urlParams        = new URLSearchParams(window.location.search);
	const poolFile         = urlParams.get('poolFile') || null;
	let totalSum           = {$JsSum};
	let targetDate         = {$JsDato}; // kassekladde date for matching
	// SD-719: the list holds the loaded pages only (docData); the server sends 50 rows at a time, already searched, sorted and grouped
	const POOL_PAGE   = 50;
	let poolTotal     = 0;    // rows in the whole (searched) list
	let poolMatches   = null; // match groups over every document, from the server
	let poolExtra     = {};   // the open and the ticked documents, when not on a loaded page
	let poolLoading   = null; // the page request in flight
	let poolRequest   = 0;    // a newer request makes an older answer void
	let poolCurrentIndex = -1;
	let poolOwnScroll    = 0;    // when the page itself last scrolled the list
	const buttonColor      = {$buttonColorJs};
	const buttonTxtColor   = {$buttonTxtColorJs};
	const lightButtonColor = {$lightButtonColorJs};
	
	// View mode state (table or card) - default to table, save preference in localStorage
	let viewMode           = localStorage.getItem('docPoolViewMode') || 'table';
	let searchFilter       = '';
	// SD-719: the amount as stored (5.03) and as the list shows it and people type it (5,03 / 1.234,56), as poolListSearch() has it
	function searchableAmount(amount) {
		const n = parseFloat(amount);
		if (!amount || isNaN(n)) return amount || '';
		const shown = n.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
		return amount + ' ' + shown + ' ' + shown.replace(/\./g, '');
	}
	let previewTimeout     = null;
	let currentPreviewPath = null;
	const docFolder        = '{$docFolder}';
	const db               = '{$db}';
	
	// SVG icons for JavaScript use
	const svgIcons = {
		star:     '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>',
		check:    '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>',
		calendar: '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="M9 16l2 2 4-4"></path></svg>',
		plus:     '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>',
		pointer:  '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 14a8 8 0 0 1-8 8"></path><path d="M18 11v-1a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v0"></path><path d="M14 10V9a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v1"></path><path d="M10 9.5V4a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v10"></path><path d="M18 11a2 2 0 1 1 4 0v3a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"></path></svg>',
		pencil:   '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>',
		trash:    '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>',
		save:     '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>',
		x:        '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>',
		file:     '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>',
		scan:     '<svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7V5a2 2 0 0 1 2-2h2"></path><path d="M17 3h2a2 2 0 0 1 2 2v2"></path><path d="M21 17v2a2 2 0 0 1-2 2h-2"></path><path d="M7 21H5a2 2 0 0 1-2-2v-2"></path><line x1="7" y1="12" x2="17" y2="12"></line></svg>'
	};
	
	// Initialize view mode toggle buttons on page load
	document.addEventListener('DOMContentLoaded', function() {
		updateViewModeButtons();
		updatePanelLayout();
	});
	
	// Set view mode and re-render
	window.setViewMode = function(mode) {
		viewMode = mode;
		localStorage.setItem('docPoolViewMode', mode);
		updateViewModeButtons();
		updatePanelLayout();
		renderCurrentView();
	};
	
	// Update toggle button styles
	function updateViewModeButtons() {
		const tableBtn = document.getElementById('tableViewBtn');
		const cardBtn = document.getElementById('cardViewBtn');
		if (tableBtn && cardBtn) {
			if (viewMode === 'table') {
				tableBtn.style.backgroundColor = buttonColor;
				tableBtn.style.color = buttonTxtColor;
				cardBtn.style.backgroundColor = '#e9ecef';
				cardBtn.style.color = '#495057';
			} else {
				cardBtn.style.backgroundColor = buttonColor;
				cardBtn.style.color = buttonTxtColor;
				tableBtn.style.backgroundColor = '#e9ecef';
				tableBtn.style.color = '#495057';
			}
		}
	}
	
	// Update panel layout based on view mode (hide right panel in card mode)
	function updatePanelLayout() {
		const leftPanel = document.getElementById('leftPanel');
		const rightPanel = document.getElementById('rightPanel');
		const resizer = document.getElementById('resizer');
		
		if (viewMode === 'card') {
			// Card mode: hide right panel and resizer, make left panel full width
			if (rightPanel) rightPanel.style.display = 'none';
			if (resizer) resizer.style.display = 'none';
			if (leftPanel) {
				leftPanel.style.flex = '1 1 100%';
				leftPanel.style.maxWidth = '100%';
			}
		} else {
			// Table mode: show right panel and resizer, restore split layout
			if (rightPanel) rightPanel.style.display = 'flex';
			if (resizer) resizer.style.display = 'block';
			if (leftPanel) {
				leftPanel.style.flex = '0 0 35%';
				leftPanel.style.width = '50%';
			}
		}
		
		// Update fixed div after layout change
		if (typeof updateFixedDiv === 'function') {
			setTimeout(updateFixedDiv, 100);
		}
	}
	
	// SD-718: true while the background folder sync's list refresh runs (poolFolderSync.php)
	let poolBackgroundRefresh = false;
	let poolRenderDeferred = false;

	// Render based on current view mode
	function renderCurrentView() {
		// SD-718: the background refresh never wipes a row being edited; the list is drawn once the edit is saved or cancelled
		if (poolBackgroundRefresh && document.querySelector("tr[data-editing='true']")) {
			if (!poolRenderDeferred) {
				poolRenderDeferred = true;
				(function waitForEdit() {
					if (document.querySelector("tr[data-editing='true']")) {
						setTimeout(waitForEdit, 500);
						return;
					}
					poolRenderDeferred = false;
					renderCurrentView();
				})();
			}
			return;
		}
		if (viewMode === 'card') {
			renderFilesCard();
		} else {
			renderFiles();
		}
	}
	
	// Keep the list the user was looking at. Opening a document, inserting a bilag or deleting
	// one all reload the page, and the table is built here after an async fetch, so the browser
	// has no rendered content to restore a scroll position to. Per tab (sessionStorage) and per
	// tenant: the search text and the scroll offset. The column sort is deliberately NOT kept:
	// it re-sorted the list after an edit had changed the sorted field, so a row the user had
	// just worked on came back somewhere else - the opposite of what this is for.
	function poolListViewKey() {
		return 'docPoolList_' + db;
	}

	function readPoolListView() {
		try {
			const raw = sessionStorage.getItem(poolListViewKey());
			return raw ? JSON.parse(raw) : null;
		} catch (e) {
			return null;
		}
	}

	window.savePoolListView = function() {
		const container = document.getElementById(containerId);
		const searchBox = document.getElementById('poolSearchBox');
		try {
			sessionStorage.setItem(poolListViewKey(), JSON.stringify({
				search: searchBox ? searchBox.value : '',
				scroll: container ? container.scrollTop : 0,
				loaded: docData.length
			}));
		} catch (e) {}
	};

	// Mark the column the list is sorted by, so a sorted list never looks unsorted. Runs after the
	// table is in the DOM: the header markup cannot call these directly, because this script is
	// printed from a PHP heredoc, where a dollar-brace sequence is PHP interpolation and would be
	// evaluated on the server. No sort - the default _docPoolData.php order - means no marker and
	// a neutral arrow on every sortable header.
	function markPoolSortHeaders() {
		const cells = document.querySelectorAll('#' + containerId + ' th[data-sort-field]');

		for (let i = 0; i < cells.length; i++) {
			const cell   = cells[i];
			const active = currentSort && currentSort.field === cell.getAttribute('data-sort-field');
			const arrow  = cell.querySelector('span:last-child');

			if (active) cell.classList.add('pool-sort-active');
			else cell.classList.remove('pool-sort-active');

			if (arrow) arrow.innerHTML = active ? (currentSort.asc ? '&#9650;' : '&#9660;') : '&#8693;';
		}
	}

	// SD-719: the sort is done by _docPoolData.php over every document; this only records it for the request and the header marker
	function applyPoolSort(sort) {
		if (!sort || !sort.field) return;
		currentSort = { field: sort.field, asc: !!sort.asc };
	}

	// Re-apply the search text before the first render after a reload.
	function applyStoredPoolListView() {
		const state = readPoolListView();
		if (!state) return;
		const searchBox = document.getElementById('poolSearchBox');

		if (searchBox && state.search) {
			searchBox.value = state.search;
			searchFilter    = state.search.toLowerCase();
		}
	}

	// The row that is open in the preview pane, scrolled into view without moving the list
	// more than necessary - this is what used to keep the clicked row visible by moving it to
	// the top of the table.
	function revealSelectedRow() {
		const selected = document.querySelector('#' + containerId + " [data-selected='true']");
		if (!selected || typeof selected.scrollIntoView !== 'function') return;
		// SD-719: a row that is (partly) on screen, e.g. the one just clicked, leaves the list where it is
		const container = document.getElementById(containerId);
		if (container) {
			const box = container.getBoundingClientRect();
			const row = selected.getBoundingClientRect();
			if (row.bottom > box.top && row.top < box.bottom) return;
		}
		poolOwnScroll = Date.now();
		selected.scrollIntoView({ block: 'nearest' });
	}

	// Put the list back where it was and make sure the open document is on screen.
	function restorePoolScroll() {
		const state     = readPoolListView();
		const container = document.getElementById(containerId);

		poolOwnScroll = Date.now();
		if (container && state && state.scroll) container.scrollTop = state.scroll;
		revealSelectedRow();
	}

	// Keep the stored offset current while the user scrolls the list.
	function attachPoolScrollSaver() {
		const container = document.getElementById(containerId);
		if (!container) return;
		let timer = null;
		container.addEventListener('scroll', function() {
			if (timer) clearTimeout(timer);
			timer = setTimeout(savePoolListView, 150);
			// SD-719: the next page when the user scrolls near the end of the loaded rows (not when the page put the open document in view)
			if (Date.now() - poolOwnScroll < 300) return;
			if (container.scrollTop + container.clientHeight > container.scrollHeight - 400 && !container.querySelector('[data-editing]')) poolLoadMore();
		});
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', attachPoolScrollSaver);
	else attachPoolScrollSaver();
	
	// Filter pool files based on search input
	// SD-719: searched on the server, so documents beyond the loaded pages are found too
	let poolSearchTimer = null;
	window.filterPoolFiles = function() {
		const searchBox = document.getElementById('poolSearchBox');
		searchFilter = searchBox ? searchBox.value.toLowerCase() : '';
		if (poolSearchTimer) clearTimeout(poolSearchTimer);
		poolSearchTimer = setTimeout(function() {
			poolFetch().then(function() {
				const container = document.getElementById(containerId);
				if (container) container.scrollTop = 0;
				savePoolListView();
				poolFillViewport();
			});
		}, 250);
	};
	
	// Preview popup functions for card view
	window.showPreview = function(element, event) {
		const filepath = element.getAttribute('data-filepath');
		const filename = element.getAttribute('data-filename');
		
		if (!filepath) return;
		
		// Clear any existing timeout
		if (previewTimeout) clearTimeout(previewTimeout);
		
		// Delay showing preview slightly to avoid flickering
		previewTimeout = setTimeout(function() {
			const popup   = document.getElementById('previewPopup');
			const content = document.getElementById('previewContent');
			const title   = document.getElementById('previewTitle');
			
			// Only reload if different file
			if (currentPreviewPath !== filepath) {
				currentPreviewPath = filepath;
				if (title) title.textContent = filename || '{$txt17}';
				
				// Check file extension
				const ext = filepath.split('.').pop().toLowerCase();
				
				if (ext === 'pdf') {
					content.innerHTML = '<embed src=\"' + filepath + '#pagemode=none\" type=\"application/pdf\" style=\"width:480px;height:550px;\">';
				} else if (['jpg', 'jpeg', 'png', 'gif'].indexOf(ext) !== -1) {
					content.innerHTML = '<img src=\"' + filepath + '\" style=\"max-width:480px;max-height:550px;display:block;margin:0 auto;\">';
				} else if (ext === 'xml') {
					content.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;width:480px;height:550px;background:#f0f8ff;color:#004085;font-size:14px;gap:12px;"><svg style="width:48px;height:48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M8 13l2 2-2 2"></path><path d="M16 13l-2 2 2 2"></path></svg><strong>{$txt18}</strong><span style="font-size:12px;color:#666;">{$txt19}</span></div>';
				} else {
					content.innerHTML = '<div style=\"display:flex;align-items:center;justify-content:center;width:480px;height:550px;background:#f5f5f5;color:#666;font-size:14px;\">{$txt20}</div>';
				}
			}
			
			if (popup) {
				popup.style.display = 'block';
				movePreview(event);
			}
		}, 300);
	};
	
	window.hidePreview = function() {
		if (previewTimeout) {
			clearTimeout(previewTimeout);
			previewTimeout = null;
		}
		const popup = document.getElementById('previewPopup');
		if (popup) popup.style.display = 'none';
	};
	
	window.movePreview = function(event) {
		const popup = document.getElementById('previewPopup');
		if (!popup || popup.style.display === 'none') return;
		
		let x = event.clientX + 20;
		let y = event.clientY - 100;
		
		// Keep within viewport
		const viewportWidth  = window.innerWidth;
		const viewportHeight = window.innerHeight;
		
		// If would go off right edge, show on left side of cursor
		if (x + 520 > viewportWidth) {
			x = event.clientX - 520;
		}
		
		// If would go off bottom, adjust y
		if (y + 620 > viewportHeight) {
			y = viewportHeight - 630;
		}
		
		// Don't go above viewport
		if (y < 10) y = 10;
		
		popup.style.left = x + 'px';
		popup.style.top  = y + 'px';
	};

    // The ticked documents (SD-700 selection memory), so their data comes along even when they are not on a loaded page
    function poolCheckedFiles() {
        const files = [];
        try {
            for (let i = 0; i < sessionStorage.length; i++) {
                const key = sessionStorage.key(i);
                if (key && key.indexOf('docPool_checked_') === 0 && sessionStorage.getItem(key) === 'true') files.push(key.substring(16));
            }
        } catch (e) {}
        return files;
    }

    function poolCurrentFile() {
        const all = new URLSearchParams(window.location.search).getAll('poolFile');
        for (let i = all.length - 1; i >= 0; i--) {
            if (all[i] && all[i].trim() !== '') return all[i];
        }
        return '';
    }

    function poolListUrl(offset, limit, toCurrent) {
        const q = new URLSearchParams();
        q.set('dir', '{$encodedDir}');
        q.set('poolParams', {$poolParamsJs});
        q.set('limit', limit);
        q.set('offset', offset);
        if (currentSort && currentSort.field) {
            q.set('sort', currentSort.field);
            q.set('order', currentSort.asc ? 'asc' : 'desc');
        }
        if (searchFilter) q.set('q', searchFilter);
        if (totalSum) q.set('sum', totalSum);
        if (targetDate) q.set('dato', targetDate);
        if (poolCurrentFile()) q.set('current', poolCurrentFile());
        if (toCurrent) q.set('toCurrent', '1');
        poolCheckedFiles().forEach(function(file) { q.append('include[]', file); });
        if (window.poolArchive && window.poolArchive.view()) q.set('archived', '1');
        return '_docPoolData.php?' + q.toString();
    }

    // SD-719: the first page, sent with the page (poolListData()). Used once, and only when this is the request it was made for;
    // a page shown again from history or the browser's cache would have an old list, so that one fetches.
    let poolListSeed = {$poolListSeedJs};
    function poolTakeSeed(url) {
        const seed = poolListSeed;
        poolListSeed = null;
        if (!seed || !seed.data || !seed.query) return null;
        try {
            const nav = performance.getEntriesByType('navigation')[0];
            if (nav && (nav.type === 'back_forward' || nav.transferSize === 0)) return null;
        } catch (e) {}
        const asked = Array.from(new URLSearchParams(url.split('?')[1] || '')).map(function(p) { return p[0] + '=' + p[1]; }).sort();
        const sent = Object.keys(seed.query).map(function(k) { return k + '=' + seed.query[k]; }).sort();
        return JSON.stringify(asked) === JSON.stringify(sent) ? seed.data : null;
    }

    // One request for the list: the first rows again (search, sort or a refresh), or the next page.
    // options.append: add the next page; options.limit: how many rows to fetch from the top (at most 200);
    // options.toCurrent: the page reaches down to the open document, so it is in the list (one request instead of two)
    async function poolFetch(options) {
        options = options || {};
        const append = !!options.append;
        const request = ++poolRequest;
        const offset = append ? docData.length : 0;
        const limit = append ? (options.limit || POOL_PAGE) : Math.max(POOL_PAGE, Math.min(200, options.limit || POOL_PAGE));
        try {
            const url = poolListUrl(offset, limit, !!options.toCurrent);
            const data = poolTakeSeed(url) || await (await fetch(url, { credentials: 'same-origin' })).json();
            if (request !== poolRequest) return false;
            if (data.error) {
                console.error('_docPoolData: ' + data.error);
                // SD-718: a failed background refresh keeps the list shown, and with it a row being edited
                if (poolBackgroundRefresh) return false;
                document.getElementById(containerId).innerHTML = '<div style="color:red;">' + escapeHTML(data.error) + '</div>';
                return false;
            }
            docData = append ? docData.concat(data.rows) : data.rows;
            window.docData = docData;
            poolTotal = data.total;
            poolMatches = data.matches;
            poolCurrentIndex = typeof data.currentIndex === 'number' ? data.currentIndex : -1;
            if (!append) poolExtra = {};
            (data.extra || []).forEach(function(row) { poolExtra[row.filename] = row; });
            renderCurrentView();
            return true;
        } catch (error) {
            if (request === poolRequest) {
                console.error(error);
                if (!poolBackgroundRefresh) document.getElementById(containerId).innerHTML = '<div style="color:red;">{$txt21}</div>';
            }
            return false;
        }
    }

    // The next page, once: scrolling, "Vis flere" and "Gem og næste" at the end of the loaded rows all call this
    function poolLoadMore(limit, toCurrent) {
        if (docData.length >= poolTotal) return Promise.resolve(false);
        if (!poolLoading) {
            const loading = poolFetch({ append: true, limit: limit, toCurrent: toCurrent }).then(function(result) { if (poolLoading === loading) poolLoading = null; return result; });
            poolLoading = loading;
        }
        return poolLoading;
    }
    window.poolLoadMore = poolLoadMore;
    window.poolHasMore = function() { return docData.length < poolTotal; };

    // Rows of the loaded pages plus the open and ticked documents, for code that looks a document up by name
    function poolAllRows() {
        return docData.concat(Object.keys(poolExtra).map(function(name) { return poolExtra[name]; }));
    }
    window.poolAllRows = poolAllRows;

    // Whether a document is still in the pool: another tab may have attached it meanwhile, which removes its row.
    // One list row plus the open document (the list endpoint's "extra"); true when the answer can't be read.
    window.poolStillListed = function(file) {
        return fetch(poolListUrl(0, 1, false), { credentials: 'same-origin' })
            .then(function(response) { return response.ok ? response.json() : null; })
            .then(function(data) {
                if (!data || !Array.isArray(data.rows)) return true;
                return data.rows.concat(data.extra || []).some(function(row) { return row.filename === file; });
            })
            .catch(function() { return true; });
    };

    // Under the loaded rows while more exist: how many are shown, and a button for the next page (scrolling fetches it too)
    function poolMoreFooter() {
        if (docData.length >= poolTotal) return '';
        return "<div class='pool-more'>" + docData.length + ' {$txtPoolOf} ' + poolTotal +
            " <button type='button' onclick='poolLoadMore()'>{$txtPoolMore}</button></div>";
    }

    // The server's match groups in the shape the renderers used to build themselves
    function poolMatchSets() {
        const m = poolMatches || {};
        const combination = m.combination || {};
        return {
            perfect: m.perfect || [],
            amount: m.amount || [],
            date: m.date || [],
            combinationFiles: new Set(combination.files || []),
            combinationGroups: combination.first ? [combination.first] : []
        };
    }

    // Documents that left the list (archived, attached) without fetching it again
    window.poolRemoveFiles = function(files) {
        const gone = new Set(files);
        const before = docData.length;
        docData = docData.filter(function(row) { return !gone.has(row.filename); });
        window.docData = docData;
        poolTotal = Math.max(0, poolTotal - (before - docData.length));
        files.forEach(function(file) { delete poolExtra[file]; });
        renderCurrentView();
    };

    // The journal line's amount and date changed (another line after an in-place switch): the match groups change with them
    // As many rows as were loaded (the server gives at most 200 per request), at the same scroll position.
    // It holds poolLoading meanwhile, so scrolling to the end of a shorter list waits for it instead of fetching a page of its own.
    let poolContextGeneration = 0;
    let poolContextReload = null; // the reload still running, for a switch on the same line
    window.poolSetLineContext = function(sum, dato) {
        if (sum === totalSum && dato === targetDate) return poolContextReload || Promise.resolve(false);
        const generation = ++poolContextGeneration;
        totalSum = sum;
        targetDate = dato;
        const container = document.getElementById(containerId);
        const savedScroll = container ? container.scrollTop : 0;
        const want = docData.length;
        const reload = (async function() {
            const loaded = await poolFetch({ limit: want });
            while (loaded && generation === poolContextGeneration && docData.length < want && docData.length < poolTotal) {
                if (!await poolFetch({ append: true, limit: Math.min(200, want - docData.length) })) break;
            }
            if (generation !== poolContextGeneration) return false;
            if (container) container.scrollTop = savedScroll;
            return loaded;
        })().then(function(result) {
            if (poolLoading === reload) poolLoading = null;
            if (poolContextReload === reload) poolContextReload = null;
            return result;
        });
        poolLoading = reload;
        poolContextReload = reload;
        return reload;
    };
    window.poolContextPending = function() { return poolContextReload; };

    // After an in-place switch: the open document is marked, and loaded when it is further down than the loaded rows.
    // SD-719: renderCurrentView() rebuilds the list's innerHTML, which resets its scrollTop to 0; the scroll
    // position is restored before revealSelectedRow() checks visibility, or that check (and so "leaves the list
    // where it is") would always run against a freshly-reset scroll of 0 instead of where the user actually was.
    window.poolShowCurrent = async function() {
        const container = document.getElementById(containerId);
        const savedScroll = container ? container.scrollTop : 0;
        renderCurrentView();
        await poolEnsureCurrentLoaded();
        if (container) container.scrollTop = savedScroll;
        revealSelectedRow();
    };

    async function poolEnsureCurrentLoaded() {
        const current = poolCurrentFile();
        if (!current || docData.some(function(row) { return row.filename === current; })) return;
        // The index is from the last answer; the server re-checks it against the open document
        if (poolCurrentIndex < 0 || poolCurrentIndex >= docData.length) await poolLoadMore(POOL_PAGE, true);
    }

    // First load: as many rows as the stored view had loaded, so the scroll position can be restored
    async function fetchFiles() {
        const state = readPoolListView();
        if (!docData.length) applyStoredPoolListView();
        const loaded = await poolFetch({ limit: Math.max(docData.length, (state && state.loaded) || 0), toCurrent: true });
        if (!loaded) return;
        restorePoolScroll();
        await poolEnsureCurrentLoaded();
        revealSelectedRow();
        poolFillViewport();
    }

    // More rows while the list is not tall enough to scroll, so scrolling can fetch the rest
    function poolFillViewport() {
        const container = document.getElementById(containerId);
        if (!container || docData.length >= poolTotal) return;
        if (container.scrollHeight <= container.clientHeight + 50) poolLoadMore().then(function(more) { if (more) poolFillViewport(); });
    }

    function renderFiles() {
			if (!docData.length) {
				document.getElementById(containerId).innerHTML = (window.poolArchive && window.poolArchive.view()) ? '<em>' + escapeHTML(window.saldiPoolArchive.texts.emptyArchive) + '.</em>' : '<em>{$txt22}.</em>';
				return;
			}
			
			// Read poolFile from current URL (in case it changed after page load)
			// Get all poolFile parameters and use the last non-empty one
			const currentUrlParams = new URLSearchParams(window.location.search);
			const allCurrentPoolFiles = currentUrlParams.getAll('poolFile');
			let currentPoolFile = null;
			for (let i = allCurrentPoolFiles.length - 1; i >= 0; i--) {
				if (allCurrentPoolFiles[i] && allCurrentPoolFiles[i].trim() !== '') {
					currentPoolFile = allCurrentPoolFiles[i];
					break;
				}
			}
			
		let html = `
  <div style="margin:0; padding-right:3px; width:100%; box-sizing:border-box; position: relative; padding-bottom: 70px;">
    <table style="border-collapse:collapse; width:100%; font-family:Arial, sans-serif; font-size:13px; border:1px solid #ddd; margin:0; padding:0; table-layout:fixed;">
      <thead style="background:${buttonColor}; color:${buttonTxtColor}; position:sticky; top:0; z-index:10; margin:0; padding:0;">
        <tr>
					<th style="padding:8px; border:1px solid #ddd; text-align:center; width: 40px; color:${buttonTxtColor};" onclick="event.stopPropagation();">
						<input type="checkbox" id="selectAllCheckbox" onclick="toggleSelectAll(this)" title="{$txt3}" style="cursor: pointer; width: 18px; height: 18px;">
					</th>
					<th onclick="sortFiles('subject')" data-sort-field="subject" style="cursor:pointer; padding:8px; border:1px solid #ddd; text-align:left; color:${buttonTxtColor};">
						<div style="display: flex; justify-content: space-between; align-items: center;">
							<span>{$txt23}</span>
							<span>&#8693;</span>
						</div>
					</th>
					<th onclick="sortFiles('amount')" data-sort-field="amount" style="cursor:pointer; padding:8px; border:1px solid #ddd; text-align:left; color:${buttonTxtColor};">
						<div style="display: flex; justify-content: space-between; align-items: center;">
							<span>{$txt10}</span>
							<span>&#8693;</span>
						</div>
					</th>
					<th onclick="sortFiles('invoiceNumber')" data-sort-field="invoiceNumber" style="cursor:pointer; padding:8px; border:1px solid #ddd; text-align:left; color:${buttonTxtColor};">
						<div style="display: flex; justify-content: space-between; align-items: center;">
							<span>{$txt8}</span>
							<span>&#8693;</span>
						</div>
					</th>
					<th onclick="sortFiles('date')" data-sort-field="date" style="cursor:pointer; padding:8px; border:1px solid #ddd; text-align:left; color:${buttonTxtColor};">
						<div style="display: flex; justify-content: space-between; align-items: center;">
							<span>{$txt5}</span>
							<span>&#8693;</span>
						</div>
					</th>
					<th style="padding:8px; border:1px solid #ddd; text-align:center; width: 90px; color:${buttonTxtColor};">
						<span>{$txt24}</span>
					</th>
				</tr>
			</thead>
			<tbody>
		`;


		let perfectMatchRows   = '';
		let matchingAmountRows = '';
		let dateMatchRows      = '';
		let combinationRows    = '';
		let otherRows          = '';
		
		// Normalize the total sum for comparison
		const normalizedTotal = parseFloat(totalSum?.replace(/\./g, '').replace(',', '.') || 0);
		const inArchive = !!(window.poolArchive && window.poolArchive.view());
		const hasAmountToMatch = !inArchive && normalizedTotal !== 0 && !isNaN(normalizedTotal);
		
		// Normalize target date for comparison (convert dd-mm-yyyy to yyyy-mm-dd for comparison)
		let normalizedTargetDate = null;
		if (targetDate) {
			// Handle Danish date format (dd-mm-yyyy)
			const dateParts = targetDate.split('-');
			if (dateParts.length === 3) {
				if (dateParts[0].length === 4) {
					// Already yyyy-mm-dd format
					normalizedTargetDate = targetDate;
				} else {
					// Convert dd-mm-yyyy to yyyy-mm-dd
					normalizedTargetDate = dateParts[2] + '-' + dateParts[1] + '-' + dateParts[0];
				}
			}
		}
		const hasDateToMatch = !inArchive && normalizedTargetDate !== null;
		
		// Helper function to normalize date for comparison
		const normalizeDate = function(dateStr) {
			if (!dateStr) return null;
			// Remove time portion if present
			dateStr = dateStr.split(' ')[0];
			const parts = dateStr.split('-');
			if (parts.length === 3) {
				if (parts[0].length === 4) {
					// Already yyyy-mm-dd
					return dateStr;
				} else {
					// dd-mm-yyyy to yyyy-mm-dd
					return parts[2] + '-' + parts[1] + '-' + parts[0];
				}
			}
			return null;
		};

		// SD-719: the groups come from _docPoolData.php, over every document; the list holds only the loaded pages.
		// The rows' own flags below are worked out the same way, so a row and its group header always agree.
		const serverMatches      = poolMatchSets();
		const perfectMatches     = serverMatches.perfect;
		const exactMatches       = serverMatches.amount;
		const dateOnlyMatches    = serverMatches.date;
		const combinationMatches = serverMatches.combinationFiles;
		const combinationGroups  = serverMatches.combinationGroups;

		// Store combination info for display
		const hasCombinationMatches = combinationMatches.size > 0;
		const hasPerfectMatches = perfectMatches.length > 0;
		const hasDateOnlyMatches = dateOnlyMatches.length > 0;

		for (const row of docData) {
			// Apply search filter
			if (searchFilter) {
				const searchText = ((row.filename || '') + ' ' + (row.subject || '') + ' ' + (row.account || '') + ' ' + searchableAmount(row.amount) + ' ' + (row.date || '') + ' ' + (row.invoiceNumber || '') + ' ' + (row.description || '')).toLowerCase();
				if (searchText.indexOf(searchFilter) === -1) {
					continue;
				}
			}
						
			const dateFormatted = escapeHTML(row.date.split(' ')[0]);

			// Use filename directly from row data - more reliable than parsing from href
			const rowFilename = row.filename || '';
			
			// Also try to get it from href as fallback
			const url = new URL(row.href, window.location.origin);
			const allPoolFiles = url.searchParams.getAll('poolFile');
			let lastPoolFile = null;
			for (let i = allPoolFiles.length - 1; i >= 0; i--) {
				if (allPoolFiles[i] && allPoolFiles[i].trim() !== '') {
					lastPoolFile = allPoolFiles[i];
					break;
				}
			}
			// Prefer filename from row data, fallback to href parameter
			const poolFileFromHref = rowFilename || lastPoolFile || '';
			
			// Normalize both values for comparison (decode, trim, and handle case)
			const normalizeFile = (file) => {
				if (!file) return null;
				try {
					// Decode URL encoding, then trim whitespace
					return decodeURIComponent(String(file)).trim();
				} catch (e) {
					// If decode fails, just trim
					return String(file).trim();
				}
			};
			const normalizedCurrent = normalizeFile(currentPoolFile);
			const normalizedRow = normalizeFile(poolFileFromHref);
			// Compare normalized values (case-sensitive filename comparison)
			const isMatch = normalizedCurrent && normalizedRow && normalizedCurrent === normalizedRow;
			
			// Debug logging (remove in production if not needed)
			if (normalizedCurrent && normalizedRow && normalizedCurrent !== normalizedRow) {
				console.log('PoolFile mismatch:', {
					current:    normalizedCurrent,
					row:        normalizedRow,
					rawCurrent: currentPoolFile,
					rawRow:     poolFileFromHref
				});
			}

			// Check if this row's amount matches the target amount
			const normalizedAmount = parseAmountToFloat(row.amount);
			const isAmountMatch = hasAmountToMatch && !isNaN(normalizedAmount) && Math.abs(normalizedAmount - normalizedTotal) < 0.01;
			
			// Check if this row's date matches the target date
			const rowDate = normalizeDate(row.date);
			const isDateMatch = hasDateToMatch && rowDate === normalizedTargetDate;
			
			// Check for perfect match (both amount AND date)
			const isPerfectMatch = isAmountMatch && isDateMatch;
			
			// Check if this row is part of a combination match
			const isCombinationMatch = hasCombinationMatches && combinationMatches.has(poolFileFromHref);

			// Determine row style based on selection and match type
			let rowStyle = "border-bottom:1px solid #ddd;";
			if (isMatch) {
				rowStyle = `border-bottom:1px solid #ddd; background-color:${lightButtonColor} !important; color:#000000 !important; font-weight:bold;`;
			} else if (isPerfectMatch) {
				// Blue/purple background for perfect match (amount + date)
				rowStyle = "border-bottom:1px solid #ddd; background-color:#cce5ff !important; border-left: 4px solid #004085 !important;";
			} else if (isAmountMatch) {
				// Green-tinted background for exact amount matches
				rowStyle = "border-bottom:1px solid #ddd; background-color:#d4edda !important;";
			} else if (isDateMatch && !isAmountMatch) {
				// Light blue background for date-only matches
				rowStyle = "border-bottom:1px solid #ddd; background-color:#e7f3ff !important;";
			} else if (isCombinationMatch) {
				// Amber/orange-tinted background for combination matches
				rowStyle = "border-bottom:1px solid #ddd; background-color:#fff3cd !important;";
			}

			// Format amount to Danish format for display
			let parsedAmt = parseAmountToFloat(row.amount);
			let formattedAmount = (!isNaN(parsedAmt) && row.amount) ? parsedAmt.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : (row.amount || '');

			// Format amount with match indicator
			let amountDisplay = escapeHTML(formattedAmount);
			if (isPerfectMatch) {
				amountDisplay = "<span style='color: #004085; font-weight: bold;'><span style='margin-right: 4px; color: #007bff;'>" + svgIcons.star + "</span>" + escapeHTML(formattedAmount) + "</span>";
			} else if (isAmountMatch) {
				amountDisplay = "<span style='color: #155724; font-weight: bold;'><span style='margin-right: 4px; color: #28a745;'>" + svgIcons.check + "</span>" + escapeHTML(formattedAmount) + "</span>";
			} else if (isCombinationMatch) {
				amountDisplay = "<span style='color: #856404; font-weight: bold;'><span style='margin-right: 4px; color: #ffc107;'>" + svgIcons.plus + "</span>" + escapeHTML(formattedAmount) + "</span>";
			}
			
			// Format date with match indicator
			let dateDisplay = dateFormatted;
			if (isDateMatch) {
				dateDisplay = "<span style='color: #004085; font-weight: bold;'><span style='margin-right: 4px; color: #007bff;'>" + svgIcons.calendar + "</span>" + dateFormatted + "</span>";
			}

			// MB-42: the same bilag under more than one filename is what the customer reported as
			// duplicates, so the row says so instead of looking like two different invoices.
			let duplicateBadge = '';
			if (Array.isArray(row.duplicateOf) && row.duplicateOf.length > 0) {
				const duplicateTitle = '{$txt_mb42_duplicate}: ' + row.duplicateOf.map(function(name) { return name; }).join(', ');
				duplicateBadge = "<span class='duplicate-badge' title='" + escapeHTML(duplicateTitle) + "' style='margin-left:6px; padding:1px 5px; border-radius:3px; background-color:#fff3cd; border:1px solid #ffe08a; color:#8a6d3b; font-size:11px; white-space:nowrap;'>\u26a0 {$txt_mb42_duplicate}</span>";
			}

			// All cells start as non-editable (text)
			let subjectCell         = "<span class='cell-content'>" + escapeHTML(row.subject) + duplicateBadge + "</span>";
			const accountCell       = "<span class='cell-content'>" + escapeHTML(row.account) + "</span>";
			const amountCell        = "<span class='cell-content'>" + amountDisplay + "</span>";
			const dateCell          = "<span class='cell-content'>" + dateDisplay + "</span>";
			const invoiceNumberCell = "<span class='cell-content'>" + escapeHTML(row.invoiceNumber) + "</span>";
			const descriptionCell   = "<span class='cell-content'>" + escapeHTML(row.description) + "</span>";

			// poolFileFromHref already set above
			const deleteUrl = row.href.replace(/poolFile=[^&]*/, '') + (row.href.includes('?') ? '&' : '?') + 'unlink=1&unlinkFile=' + encodeURIComponent(poolFileFromHref);
			
			const actionsCell = "<div style='display: flex; gap: 4px; justify-content: center; align-items: center; flex-wrap: wrap;'>" +
				"<button type='button' onclick='event.preventDefault(); event.stopPropagation(); enableRowEdit(this, " + [poolFileFromHref, row.subject, row.account, row.amount, row.date.split(' ')[0], row.invoiceNumber, row.description].map(poolOnclickArg).join(', ') + "); return false;' style='padding: 4px 8px; background-color: " + buttonColor + "; color: " + buttonTxtColor + "; border: 1px solid " + buttonColor + "; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.opacity=\"0.9\"; this.style.transform=\"scale(1.05)\"' onmouseout='this.style.opacity=\"1\"; this.style.transform=\"scale(1)\"' title='{$txt13}'>" + svgIcons.pencil + "</button>" +
				"<button type='button' onclick='event.preventDefault(); event.stopPropagation(); deletePoolFile(" + [poolFileFromHref, row.subject, deleteUrl].map(poolOnclickArg).join(', ') + "); return false;' style='padding: 4px 8px; background-color: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.backgroundColor=\"#c82333\"; this.style.transform=\"scale(1.05)\"' onmouseout='this.style.backgroundColor=\"#dc3545\"; this.style.transform=\"scale(1)\"' title='{$txt12}'>" + svgIcons.trash + "</button>" +
				(window.poolArchive ? window.poolArchive.button(poolFileFromHref, 'row') : '') +
				"<button type='button' onclick='event.preventDefault(); event.stopPropagation(); extractPoolFile(" + poolOnclickArg(poolFileFromHref) + "); return false;' style='padding: 4px 8px; background-color: #17a2b8; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.backgroundColor=\"#138496\"; this.style.transform=\"scale(1.05)\"' onmouseout='this.style.backgroundColor=\"#17a2b8\"; this.style.transform=\"scale(1)\"' title='{$txt25}'>" + svgIcons.scan + "</button>" +
				"</div>";

			// Check if this checkbox should be checked (restore from sessionStorage)
			const savedChecked = sessionStorage.getItem('docPool_checked_' + poolFileFromHref) === 'true';
			const checkedAttr = savedChecked ? ' checked' : '';
			
			const metadataState = row.manuallyEdited ? '{$poolAcceptedText}' : '{$poolSuggestedText}';
			subjectCell += "<br><small>" + escapeHTML(metadataState) + "</small>";
			if (row.archived && window.poolArchive) subjectCell += "<br><small>" + escapeHTML(window.poolArchive.archivedNote(row)) + "</small>";
			// SD-727: the day it will be deleted, on its own line so the cell doesn't cut it off
			if (row.archived && window.poolArchive && window.poolArchive.deleteNote(row)) subjectCell += "<br><small>" + escapeHTML(window.poolArchive.deleteNote(row)) + "</small>";
			const dataAttrs = "data-pool-file='" + escapeHTML(poolFileFromHref) + "' " + 
				(isMatch ? "data-selected='true' " : "") + 
				(isPerfectMatch ? "data-perfect-match='true' " : "") +
				(isAmountMatch && !isPerfectMatch ? "data-amount-match='true' " : "") + 
				(isDateMatch && !isAmountMatch ? "data-date-match='true' " : "") +
				(isCombinationMatch ? "data-combination-match='true' " : "");
				const rowHTML = "<tr " + dataAttrs + "style='" + rowStyle + " cursor: pointer;' onclick=\"if(!event.target.closest('button') && !event.target.closest('input') && !this.hasAttribute('data-editing')) { saveCheckboxState(); savePoolListView(); openPoolFile(" + poolOnclickArg(row.href) + "); }\">" +
					"<td style='padding:6px; border:1px solid #ddd; text-align:center; width: 40px;' onclick='event.stopPropagation();'><input type='checkbox' class='file-checkbox' value='" + escapeHTML(poolFileFromHref) + "'" + checkedAttr + " onchange='saveCheckboxState(); updateBulkButton();' onclick='event.stopPropagation();' style='cursor: pointer; width: 18px; height: 18px;'></td>" +
					"<td style='padding:6px; border:1px solid #ddd; max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;' title='" + escapeHTML(row.subject) + "'>" + subjectCell + "</td>" +
					"<td style='padding:6px; border:1px solid #ddd; max-width: 100px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;' title='" + escapeHTML(formattedAmount) + "'>" + amountCell + "</td>" +
					"<td style='padding:6px; border:1px solid #ddd; max-width: 100px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;' title='" + escapeHTML(row.invoiceNumber) + "'>" + invoiceNumberCell + "</td>" +
					"<td style='padding:6px; border:1px solid #ddd; max-width: 100px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;' title='" + escapeHTML(row.date) + "'>" + dateCell + "</td>" +
					"<td style='padding:4px; border:1px solid #ddd; text-align: center; width: 140px;' onclick='event.stopPropagation();'>" + actionsCell + "</td>" +
					"</tr>";
			
			// Categorize rows by match type (priority order). The document that is open in the
			// preview pane is deliberately NOT hoisted to the top any more: doing that moved a
			// row on every click, so the list the user was reading reordered itself (SD-700).
			if (isPerfectMatch) {
				perfectMatchRows += rowHTML;
			} else if (isAmountMatch) {
				matchingAmountRows += rowHTML;
			} else if (isDateMatch) {
				dateMatchRows += rowHTML;
			} else if (isCombinationMatch) {
				combinationRows += rowHTML;
			} else {
				otherRows += rowHTML;
			}
		}

		// Add section header for perfect matches (amount + date)
		let perfectMatchHeader = '';
		if (hasPerfectMatches && perfectMatchRows) {
			const perfectFilesJson = JSON.stringify(perfectMatches).replace(/'/g, "&#39;");
			perfectMatchHeader = "<tr style='background-color: #007bff; color: white; cursor: pointer;' onclick='selectCombinationFiles(" + perfectFilesJson + ")' title='{$txt68}'>" +
				"<td colspan='6' style='padding: 8px 12px; font-weight: bold; font-size: 12px; border: 1px solid #007bff;'>" +
				"<span style='margin-right: 6px;'>" + svgIcons.star + "</span>" +
				"{$txt66}" + escapeHTML(totalSum) + " + {$txt5l}: " + escapeHTML(targetDate) + ") - " + perfectMatches.length + " {$txt54}" +
				"<span style='font-weight: normal; font-size: 11px; float: right;'>" + svgIcons.pointer + " {$txt27}</span>" +
				"</td></tr>";
		}
		
		// Add section header for exact matching amounts (without date match)
		let matchingHeader = '';
		if (hasAmountToMatch && exactMatches.length > 0 && matchingAmountRows) {
			const exactFilesJson = JSON.stringify(exactMatches).replace(/'/g, "&#39;");
			matchingHeader = "<tr style='background-color: #28a745; color: white; cursor: pointer;' onclick='selectCombinationFiles(" + exactFilesJson + ")' title='{$txt69}'>" +
				"<td colspan='6' style='padding: 8px 12px; font-weight: bold; font-size: 12px; border: 1px solid #28a745;'>" +
				"<span style='margin-right: 6px;'>" + svgIcons.check + "</span>" +
				"{$txt67}" + escapeHTML(totalSum) + ") - " + exactMatches.length + " {$txt54}" +
				" <span style='font-weight: normal; font-size: 11px; float: right;'>" + svgIcons.pointer + " {$txt27}</span>" +
				"</td></tr>";
		}
		
		// Add section header for date-only matches
		let dateMatchHeader = '';
		if (hasDateOnlyMatches && dateMatchRows) {
			const dateFilesJson = JSON.stringify(dateOnlyMatches).replace(/'/g, "&#39;");
			dateMatchHeader = "<tr style='background-color: #17a2b8; color: white; cursor: pointer;' onclick='selectCombinationFiles(" + dateFilesJson + ")' title='{$txt70}'>" +
				"<td colspan='6' style='padding: 8px 12px; font-weight: bold; font-size: 12px; border: 1px solid #17a2b8;'>" +
				"<span style='margin-right: 6px;'>" + svgIcons.calendar + "</span>" +
				"{$txt65} (" + escapeHTML(targetDate) + ") - " + dateOnlyMatches.length + " {$txt54}" +
				" <span style='font-weight: normal; font-size: 11px; float: right;'>" + svgIcons.pointer + " {$txt27}</span>" +
				"</td></tr>";
		}
		
		// Add section header for combination matches
		let combinationHeader = '';
		// Also when every document of the combination is listed under "Dato match" (the line's date): the row is what selects them (SD-718)
		if (hasCombinationMatches && combinationGroups.length > 0) {
			// Build description of the combinations found
			let comboDesc = '';
			let comboFilesJson = '[]';
			if (combinationGroups.length > 0) {
				const firstCombo = combinationGroups[0];
				const amountStrs = firstCombo.amounts.map(a => a.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
				comboDesc = amountStrs.join(' + ') + ' = ' + escapeHTML(totalSum);
			comboFilesJson = JSON.stringify(firstCombo.files).replace(/'/g, "&#39;");
		}
		
		combinationHeader = "<tr style='background-color: #ffc107; color: #212529; cursor: pointer;' onclick='selectCombinationFiles(" + comboFilesJson + ")' title='{$txt29}'>" +
				"<td colspan='6' style='padding: 8px 12px; font-weight: bold; font-size: 12px; border: 1px solid #ffc107;'>" +
				"<span style='margin-right: 6px;'>" + svgIcons.plus + "</span>" +
				"{$txt62} (" + combinationGroups[0].files.length + " {$txt55}: " + escapeHTML(totalSum) + ")" +
				(comboDesc ? " <span style='font-weight: normal; font-size: 11px;'>(" + comboDesc + ")</span>" : "") +
				" <span style='font-weight: normal; font-size: 11px; float: right;'>" + svgIcons.pointer + " {$txt27}</span>" +
				"</td></tr>";
		}

		// Rows are ordered by priority: perfect match, amount match, date match, combination, others
		html += perfectMatchHeader + perfectMatchRows + matchingHeader + matchingAmountRows + dateMatchHeader + dateMatchRows + combinationHeader + combinationRows + otherRows;

		html += "</tbody></table>";
		html += poolMoreFooter();
		
		// Add bulk action button container at the bottom of the list (sticky so it's always visible)
		html += "<div id='bulkActionsContainer' style='margin-top: 12px; padding: 8px; background-color: " + lightButtonColor + "; border-radius: 6px; display: none; position: sticky; bottom: 0; z-index: 5;'>";
		html += "<button type='button' id='bulkInsertButton' onclick='chooseMultipleBilag()' style='padding: 8px 16px; background-color: " + buttonColor + "; color: " + buttonTxtColor + "; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.opacity=\"0.9\"; this.style.transform=\"scale(1.02)\"' onmouseout='this.style.opacity=\"1\"; this.style.transform=\"scale(1)\"'>";
		html += "{$txt26} (<span id='selectedCount'>0</span>)";
		html += "</button>";
		html += "</div>";

		// Dynamic styles for selected/editing rows (using CSS variables from docpool.css)
		html += "<style>\
			table tbody tr:hover { background-color: " + lightButtonColor + " !important; }\
			table tbody tr[data-selected='true'] { background-color: " + lightButtonColor + " !important; color: #000000 !important; }\
			table tbody tr[data-selected='true'] td { color: #000000 !important; }\
			table tbody tr[data-selected='true']:hover { background-color: " + lightButtonColor + " !important; }\
			table tbody tr[data-selected='true']:hover td { color: #000000 !important; }\
			table tbody tr[data-editing='true'] { background-color: " + lightButtonColor + " !important; }\
			table tbody tr[data-perfect-match='true'] { background-color: #cce5ff !important; border-left: 4px solid #004085 !important; }\
			table tbody tr[data-perfect-match='true']:hover { background-color: #b8daff !important; }\
			table tbody tr[data-perfect-match='true'] td { color: #004085 !important; }\
			table tbody tr[data-amount-match='true'] { background-color: #d4edda !important; }\
			table tbody tr[data-amount-match='true']:hover { background-color: #c3e6cb !important; }\
			table tbody tr[data-amount-match='true'] td { color: #155724 !important; }\
			table tbody tr[data-date-match='true'] { background-color: #e7f3ff !important; }\
			table tbody tr[data-date-match='true']:hover { background-color: #d1e7ff !important; }\
			table tbody tr[data-date-match='true'] td { color: #0c5460 !important; }\
			table tbody tr[data-combination-match='true'] { background-color: #fff3cd !important; }\
			table tbody tr[data-combination-match='true']:hover { background-color: #ffe69c !important; }\
			table tbody tr[data-combination-match='true'] td { color: #856404 !important; }\
			table tbody tr:hover td { background-color:  }\
			.edit-input { border-color: " + buttonColor + "; }\
			.edit-input:focus { outline-color: " + buttonColor + "; }\
			#fileListContainer th[data-sort-field].pool-sort-active { background-color: #dc3545 !important; color: #ffffff !important; font-weight: bold; }\
		</style>";

		document.getElementById(containerId).innerHTML = html;
		markPoolSortHeaders();
		
		// Restore checkbox states from sessionStorage
		const checkboxes = document.querySelectorAll('.file-checkbox');
		checkboxes.forEach(cb => {
			const savedChecked = sessionStorage.getItem('docPool_checked_' + cb.value) === 'true';
			if (savedChecked) {
				cb.checked = true;
			}
		});
		
		// Update select all checkbox state
		const selectAllCheckbox = document.getElementById('selectAllCheckbox');
		if (selectAllCheckbox && checkboxes.length > 0) {
			const allChecked = Array.from(checkboxes).every(cb => cb.checked);
			selectAllCheckbox.checked = allChecked;
		}
		
		// Update bulk button state after rendering
		if (typeof updateBulkButton === 'function') {
			updateBulkButton();
		}
		
		// Update padding after rendering
		if (typeof updateFixedDiv === 'function') {
			setTimeout(updateFixedDiv, 100);
		}
	}

	// Card layout render function (similar to linkBilag style)
	function renderFilesCard() {
		if (!docData.length) {
			document.getElementById(containerId).innerHTML = (window.poolArchive && window.poolArchive.view()) ? '<em>' + escapeHTML(window.saldiPoolArchive.texts.emptyArchive) + '.</em>' : '<em>{$txt22}.</em>';
			return;
		}
		
		// Get current poolFile from URL for highlighting
		const currentUrlParams = new URLSearchParams(window.location.search);
		const allCurrentPoolFiles = currentUrlParams.getAll('poolFile');
		let currentPoolFile = null;
		for (let i = allCurrentPoolFiles.length - 1; i >= 0; i--) {
			if (allCurrentPoolFiles[i] && allCurrentPoolFiles[i].trim() !== '') {
				currentPoolFile = allCurrentPoolFiles[i];
				break;
			}
		}
		
		// Amount and date matching logic (reuse from renderFiles)
		const normalizedTotal = parseFloat(totalSum?.replace(/\\./g, '').replace(',', '.') || 0);
		const inArchive = !!(window.poolArchive && window.poolArchive.view());
		const hasAmountToMatch = !inArchive && normalizedTotal !== 0 && !isNaN(normalizedTotal);
		
		// Normalize target date for card view
		let cardNormalizedTargetDate = null;
		if (targetDate) {
			const dateParts = targetDate.split('-');
			if (dateParts.length === 3) {
				if (dateParts[0].length === 4) {
					cardNormalizedTargetDate = targetDate;
				} else {
					cardNormalizedTargetDate = dateParts[2] + '-' + dateParts[1] + '-' + dateParts[0];
				}
			}
		}
		const cardHasDateToMatch = !inArchive && cardNormalizedTargetDate !== null;
		
		// SD-719: the groups come from _docPoolData.php, over every document (pairs, triplets and quads, as in the table)
		const serverMatches      = poolMatchSets();
		const perfectMatches     = serverMatches.perfect;
		const exactMatches       = serverMatches.amount;
		const dateOnlyMatches    = serverMatches.date;
		const combinationMatches = serverMatches.combinationFiles;
		const combinationGroups  = serverMatches.combinationGroups;

		let html = '<div class="doc-card-list" style="display: flex; flex-direction: column; gap: 8px; padding: 0 4px 80px 4px;">';
		
		// Add select all and bulk area
		html += '<div style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: ' + buttonColor + '; border-radius: 6px; margin-bottom: 4px;">';
		html += '<label style="display: flex; align-items: center; gap: 8px; color: ' + buttonTxtColor + '; font-size: 13px; cursor: pointer;">';
		html += '<input type="checkbox" id="selectAllCheckboxCard" onclick="toggleSelectAll(this)" style="width: 18px; height: 18px; cursor: pointer;">';
		html += '<span>{$txt3}</span>';
		html += '</label>';
		html += '<span style="color: ' + buttonTxtColor + '; font-size: 12px;">' + poolTotal + ' {$txt53}</span>';
		html += '</div>';
		
		// Perfect match header (amount + date) if applicable
		if (perfectMatches.length > 0) {
			const perfectFilesJson = JSON.stringify(perfectMatches).replace(/'/g, "&#39;");
			html += '<div onclick="selectCombinationFiles(' + perfectFilesJson + ')" style="cursor: pointer; padding: 10px; background: #007bff; color: white; border-radius: 6px; margin-bottom: 8px;">';
			html += '<span style="margin-right: 6px;">' + svgIcons.star + '</span>';
			html += '<strong>{$txt63}</strong> - ' + perfectMatches.length + ' {$txt56} ' + escapeHTML(totalSum) + ' {$txt57} ' + escapeHTML(targetDate);
			html += ' <span style="float: right; font-size: 11px;">' + svgIcons.pointer + ' {$txt27}</span>';
			html += '</div>';
		}
		
		// Amount-only match header if applicable
		if (hasAmountToMatch && exactMatches.length > 0) {
			const exactFilesJson = JSON.stringify(exactMatches).replace(/'/g, "&#39;");
			html += '<div onclick="selectCombinationFiles(' + exactFilesJson + ')" style="cursor: pointer; padding: 10px; background: #28a745; color: white; border-radius: 6px; margin-bottom: 8px;">';
			html += '<span style="margin-right: 6px;">' + svgIcons.check + '</span>';
			html += '<strong>{$txt64}</strong> - ' + exactMatches.length + ' {$txt56} ' + escapeHTML(totalSum);
			html += ' <span style="float: right; font-size: 11px;">' + svgIcons.pointer + ' {$txt27}</span>';
			html += '</div>';
		}
		
		// Date-only match header if applicable
		if (dateOnlyMatches.length > 0) {
			const dateFilesJson = JSON.stringify(dateOnlyMatches).replace(/'/g, "&#39;");
			html += '<div onclick="selectCombinationFiles(' + dateFilesJson + ')" style="cursor: pointer; padding: 10px; background: #17a2b8; color: white; border-radius: 6px; margin-bottom: 8px;">';
			html += '<span style="margin-right: 6px;">' + svgIcons.calendar + '</span>';
			html += '<strong>{$txt65}</strong> - ' + dateOnlyMatches.length + ' {$txt58} ' + escapeHTML(targetDate);
			html += '<span style="float: right; font-size: 11px;">' + svgIcons.pointer + ' {$txt27}</span>';
			html += '</div>';
		}
		
		// Combination match header if applicable
		if (combinationMatches.size > 0 && combinationGroups.length > 0) {
			const comboFilesJson = JSON.stringify(combinationGroups[0].files).replace(/'/g, "&#39;");
			html += '<div onclick="selectCombinationFiles(' + comboFilesJson + ')" style="cursor: pointer; padding: 10px; background: #ffc107; color: #212529; border-radius: 6px; margin-bottom: 8px;">';
			html += '<span style="margin-right: 6px;">' + svgIcons.plus + '</span>';
			html += '<strong>{$txt62}</strong> - ' + combinationGroups[0].files.length + ' {$txt59} ' + escapeHTML(totalSum);
			html += '<span style="float: right; font-size: 11px;">' + svgIcons.pointer + ' {$txt27}</span>';
			html += '</div>';
		}
		
		// Render each file as a card
		for (const row of docData) {
			const filename = row.filename || '';
			const subject = row.subject || row.description || filename;
			const account = row.account || '';
			const amount = row.amount || '';
			const parsedAmt = parseFloat(amount);
			const formattedAmount = (!isNaN(parsedAmt) && amount) ? parsedAmt.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : amount;
			const dateFormatted = (row.date || '').split(' ')[0];
			
			// Apply search filter
			if (searchFilter) {
				const searchText = (filename + ' ' + subject + ' ' + account + ' ' + searchableAmount(amount)).toLowerCase();
				if (searchText.indexOf(searchFilter) === -1) {
					continue;
				}
			}
			
			// Build file path for preview
			// Served through docFile.php (login and tenant checked), see docFileUrl() in docFileFunc.php
			const filePath = '../includes/docsIncludes/docFile.php?k=doc&f=' + encodeURIComponent('pulje/' + filename);
			
			// Check matches
			const isSelected         = currentPoolFile && filename === currentPoolFile;
			const isPerfectMatch     = perfectMatches.includes(filename);
			const isAmountMatch      = exactMatches.includes(filename);
			const isDateMatch        = dateOnlyMatches.includes(filename);
			const isCombinationMatch = combinationMatches.has(filename);
			
			// Card styling based on state (priority order)
			let cardStyle = 'display: flex; align-items: flex-start; gap: 12px; padding: 12px; background: #fff; border: 1px solid #ddd; border-radius: 8px; cursor: pointer; transition: all 0.2s;';
			if (isSelected) {
				cardStyle += ' background: ' + lightButtonColor + '; border-color: ' + buttonColor + ';';
			} else if (isPerfectMatch) {
				cardStyle += ' background: #cce5ff; border-color: #007bff; border-left: 4px solid #004085;';
			} else if (isAmountMatch) {
				cardStyle += ' background: #d4edda; border-color: #28a745;';
			} else if (isDateMatch) {
				cardStyle += ' background: #e7f3ff; border-color: #17a2b8;';
			} else if (isCombinationMatch) {
				cardStyle += ' background: #fff3cd; border-color: #ffc107;';
			}
			
			// Check if checkbox was previously checked
			const savedChecked = sessionStorage.getItem('docPool_checked_' + filename) === 'true';
			const checkedAttr = savedChecked ? ' checked' : '';
			
			// Delete URL
			const deleteUrl = row.href.replace(/poolFile=[^&]*/, '') + (row.href.includes('?') ? '&' : '?') + 'unlink=1&unlinkFile=' + encodeURIComponent(filename);
			
			html += '<div class="doc-card-item" data-pool-file="' + escapeHTML(filename) + '" data-filepath="' + escapeHTML(filePath) + '" data-filename="' + escapeHTML(filename) + '" style="' + cardStyle + '" onmouseenter="showPreview(this, event)" onmouseleave="hidePreview()" onmousemove="movePreview(event)" onclick="if(!event.target.closest(\\'button\\') && !event.target.closest(\\'input\\') && !event.target.closest(\\'.card-actions\\')) { toggleCardCheckbox(this); }">';
			
			// Checkbox
			html += '<div style="flex-shrink: 0;" onclick="event.stopPropagation();">';
			html += '<input type="checkbox" class="file-checkbox" value="' + escapeHTML(filename) + '"' + checkedAttr + ' onchange="saveCheckboxState(); updateBulkButton();" onclick="event.stopPropagation();" style="width: 20px; height: 20px; cursor: pointer;">';
			html += '</div>';
			
			// Icon - different for XML vs PDF
			const fileExt = filename.split('.').pop().toLowerCase();
			html += '<div style="flex-shrink: 0; color: ' + buttonColor + ';">';
			if (fileExt === 'xml') {
				html += '<svg class="icon-svg" style="width: 32px; height: 32px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M8 13l2 2-2 2"></path><path d="M16 13l-2 2 2 2"></path></svg>';
			} else {
				html += '<svg class="icon-svg" style="width: 32px; height: 32px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>';
			}
			html += '</div>';
			
			// Content
			html += '<div style="flex: 1; min-width: 0;">';
			html += '<div style="font-weight: bold; font-size: 14px; margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="' + escapeHTML(subject) + '">' + escapeHTML(subject) + '</div>';
			html += '<div style="font-size: 12px; color: #666; display: flex; flex-wrap: wrap; gap: 8px;">';
			html += '<span>' + escapeHTML(row.manuallyEdited ? '{$poolAcceptedText}' : '{$poolSuggestedText}') + '</span>';
			if (row.archived && window.poolArchive) html += '<span>' + escapeHTML(window.poolArchive.archivedNote(row)) + '</span>';
			if (row.archived && window.poolArchive && window.poolArchive.deleteNote(row)) html += '<span>' + escapeHTML(window.poolArchive.deleteNote(row)) + '</span>';
			if (account) html += '<span><strong>{$txt6}:</strong> ' + escapeHTML(account) + '</span>';
			if (amount) {
				let amountHtml = '<span><strong>{$txt10}:</strong> ';
				if (isPerfectMatch) {
					amountHtml += '<span style="color: #007bff;">' + svgIcons.star + ' ' + escapeHTML(formattedAmount) + '</span>';
				} else if (isAmountMatch) {
					amountHtml += '<span style="color: #28a745;">' + svgIcons.check + ' ' + escapeHTML(formattedAmount) + '</span>';
				} else if (isCombinationMatch) {
					amountHtml += '<span style="color: #ffc107;">' + svgIcons.plus + ' ' + escapeHTML(formattedAmount) + '</span>';
				} else {
					amountHtml += escapeHTML(formattedAmount);
				}
				amountHtml += '</span>';
				html += amountHtml;
			}
			if (dateFormatted) {
				let dateHtml = '<span><strong>{$txt5}:</strong> ';
				if (isPerfectMatch || isDateMatch) {
					dateHtml += '<span style="color: #007bff;">' + svgIcons.calendar + ' ' + escapeHTML(dateFormatted) + '</span>';
				} else {
					dateHtml += escapeHTML(dateFormatted);
				}
				dateHtml += '</span>';
				html += dateHtml;
			}
			html += '</div>';
			html += '</div>';
			
			// Actions
			html += '<div class="card-actions" style="flex-shrink: 0; display: flex; gap: 4px;" onclick="event.stopPropagation();">';
			html += '<button type="button" onclick="event.preventDefault(); event.stopPropagation(); enableCardEdit(' + [filename, subject, account, amount, dateFormatted].map(poolOnclickArg).join(', ') + '); return false;" style="padding: 6px 10px; background: ' + buttonColor + '; color: ' + buttonTxtColor + '; border: none; border-radius: 4px; cursor: pointer; font-size: 12px;" title="{$txt13}">' + svgIcons.pencil + '</button>';
			html += '<button type="button" onclick="event.preventDefault(); event.stopPropagation(); deletePoolFile(' + [filename, subject, deleteUrl].map(poolOnclickArg).join(', ') + '); return false;" style="padding: 6px 10px; background: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 12px;" title="{$txt12}">' + svgIcons.trash + '</button>';
			if (window.poolArchive) html += window.poolArchive.button(filename, 'card');
			html += '<button type="button" onclick="event.preventDefault(); event.stopPropagation(); extractPoolFile(' + poolOnclickArg(filename) + '); return false;" style="padding: 6px 10px; background: #17a2b8; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 12px;" title="{$txt25}">' + svgIcons.scan + '</button>';
			html += '</div>';
			
			html += '</div>';
		}
		
		html += '</div>';
		
		// Bulk actions
		html += poolMoreFooter();
		html += '<div id="bulkActionsContainer" style="margin-top: 12px; padding: 8px; background-color: ' + lightButtonColor + '; border-radius: 6px; display: none; position: sticky; bottom: 0; z-index: 5;">';
		html += '<button type="button" id="bulkInsertButton" onclick="chooseMultipleBilag()" style="padding: 8px 16px; background-color: ' + buttonColor + '; color: ' + buttonTxtColor + '; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; font-weight: bold;">';
		html += '{$txt26} (<span id="selectedCount">0</span>)';
		html += '</button>';
		html += '</div>';
		
		// Dynamic styles for cards
		html += '<style>';
		html += '.doc-card-item:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.15); transform: translateY(-1px); }';
		html += '</style>';
		
		document.getElementById(containerId).innerHTML = html;
		
		// Restore checkboxes and update UI
		const checkboxes = document.querySelectorAll('.file-checkbox');
		checkboxes.forEach(cb => {
			const saved = sessionStorage.getItem('docPool_checked_' + cb.value) === 'true';
			if (saved) cb.checked = true;
		});
		
		const selectAllCheckbox = document.getElementById('selectAllCheckboxCard');
		if (selectAllCheckbox && checkboxes.length > 0) {
			const allChecked = Array.from(checkboxes).every(cb => cb.checked);
			selectAllCheckbox.checked = allChecked;
		}
		
		if (typeof updateBulkButton === 'function') updateBulkButton();
		if (typeof updateFixedDiv === 'function') setTimeout(updateFixedDiv, 100);
	}
		
		
	// Toggle checkbox when clicking a card in card view (kortvisning)
	window.toggleCardCheckbox = function(cardElement) {
		const checkbox = cardElement.querySelector('.file-checkbox');
		if (checkbox) {
			checkbox.checked = !checkbox.checked;
			saveCheckboxState();
			updateBulkButton();
			
			// Update card styling based on checkbox state
			const filename = cardElement.dataset.poolFile;
			if (checkbox.checked) {
				cardElement.style.background = lightButtonColor;
				cardElement.style.borderColor = buttonColor;
			} else {
				// Reset to default or match state
				cardElement.style.background = '#fff';
				cardElement.style.borderColor = '#ddd';
			}
		}
	};
	
	// Enable editing for a card item - opens a modal/inline form
	window.enableCardEdit = function(poolFile, subject, account, amount, date) {
		const fileData = poolAllRows().find(item => item.filename === poolFile) || {};
		const poolVersion = fileData.version || '';
		const description = fileData.description || '';
		const invoiceNumber = fileData.invoiceNumber || '';
		// For simplicity, reuse the table row edit via renderFiles mode temporarily
		// Switch to table mode, enable edit, then user can save and switch back
		// Or we can show a simple prompt/modal
		
		const newSubject = prompt('{$txt4}:', subject);
		if (newSubject === null) return; // Cancelled

		const newAccount = prompt('{$txt6}:', account);
		if (newAccount === null) return;

		const newAmount = prompt('{$txt10}:', amount);
		if (newAmount === null) return;

		const newDate = prompt('{$txt61}:', date);
		if (newDate === null) return;

		const newDescription = prompt('{$txt9}:', description);
		if (newDescription === null) return;

		const newInvoiceNumber = prompt('{$txt30}:', invoiceNumber);
		if (newInvoiceNumber === null) return;
		
		// Save via AJAX (reuse existing save logic)
		const form = document.forms['gennemse'];
		if (!form) return;
		
		const formAction = form.getAttribute('action');
		const url = new URL(formAction, window.location.href);
		url.searchParams.set('poolFile', poolFile);
		
		const formData = new FormData();
		formData.append('rename', 'Ret filnavn');
		formData.append('poolFile', poolFile);
		formData.append('newFileName', poolFile);
		formData.append('poolVersion', poolVersion);
		formData.append('newSubject', newSubject);
		formData.append('newAccount', newAccount);
		formData.append('newAmount', newAmount);
		formData.append('newDescription', newDescription);
		formData.append('newInvoiceNumber', newInvoiceNumber);
		formData.append('newDate', newDate);
		
		url.searchParams.forEach((value, key) => {
			formData.append(key, value);
		});
		
		fetch(url.toString(), {
			method: 'POST',
			body: formData,
			redirect: 'follow'
		})
		.then(response => {
			if (response.status === 409) {
				alert('{$poolStaleText}');
			} else if (response.ok) {
				// Refresh the file list
				fetchFiles();
			} else {
				return response.text().then(text => alert(poolAccountProblemText(text, 'pool-save-problem') || '{$txt71}'));
			}
		})
		.catch(error => {
			console.error('Error saving:', error);
			alert('{$txt31}: ' + error.message);
		});
	};


	
	function sortFiles(field) {
		applyPoolSort({ field: field, asc: currentSort && currentSort.field === field ? !currentSort.asc : true });
		// SD-719: sorted on the server, over every document
		poolFetch().then(function() {
			const container = document.getElementById(containerId);
			if (container) container.scrollTop = 0;
			savePoolListView();
			poolFillViewport();
		});
	}


    // A value as a JavaScript string argument inside an onclick='...' attribute: the browser decodes the HTML entities
    // before the script runs, so a " or ' in a subject or a stored date must arrive escaped for JavaScript too.
    function poolOnclickArg(value) {
        return escapeHTML(JSON.stringify(value == null ? '' : String(value)));
    }

    function escapeHTML(str) {
        if (typeof str !== 'string') return str;
        return str.replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[m]);
    }
	
	// Make escapeHTML globally available
	window.escapeHTML = escapeHTML;
	
	// Function to insert/choose a bilag - matches old "Indsæt" button behavior exactly
	window.chooseBilag = function(poolFile) {
		chooseMultipleBilag([poolFile]);
	};
	
	// Function to insert/choose multiple bilag
	// afterAttach (SD-716): called instead of the redirect to the journal once the document is attached
	window.chooseMultipleBilag = function(selectedFiles, afterAttach) {
		const form = document.forms['gennemse'];
		if (!form) {
			alert('Form not found');
			return;
		}
		
		// If no files provided, get selected checkboxes
		if (!selectedFiles) {
			const checkboxes = document.querySelectorAll('.file-checkbox:checked');
			selectedFiles = Array.from(checkboxes).map(cb => cb.value);
		}
		
		if (!selectedFiles || selectedFiles.length === 0) {
			alert('{$txt33}');
			return;
		}

		// The list's "Indsæt" saves no rows first, so a "Fordeling" row that isn't saved yet was left out without a word (MB-91).
		// "Gem og næste" (afterAttach) has saved every row before it gets here.
		if (typeof afterAttach !== 'function') {
			const unsavedSplit = Array.from(document.querySelectorAll('.kassebilag-entry[data-split="1"]')).find(entry => !entry.dataset.savedLineId);
			if (unsavedSplit) {
				alert({$txt75Js});
				const rowId = unsavedSplit.id.replace('bilagEntry_', '');
				const field = document.getElementById('row_' + rowId + '_Debet') || unsavedSplit.querySelector('input[type="text"]');
				if (field) field.focus();
				return;
			}
		}

		// Debug: log selected files
		console.log('Selected files to insert:', selectedFiles);
		
		// Get form action URL
		const formAction = form.getAttribute('action');
		const url = new URL(formAction, window.location.href);
		
		// Remove ALL existing poolFile parameters (with and without brackets)
		url.searchParams.delete('poolFile');
		url.searchParams.delete('poolFile[]');
		url.searchParams.delete('poolFiles');

		// Get all checked target line checkboxes
		const targetCheckboxes = document.querySelectorAll('.targetLineCheckbox:checked');
		const targetSourceIds = Array.from(targetCheckboxes).map(cb => cb.value);
		// Use the first checked line as primary sourceId (for single-line compat)
		if (targetSourceIds.length > 0) {
			url.searchParams.set('sourceId', targetSourceIds[0]);
		}

		// Create FormData with all required fields
		const formData = new FormData();
		formData.append('insertFile', '1');
		// Pass all selected target line IDs so backend attaches only to these
		if (targetSourceIds.length > 0) {
			formData.append('targetSourceIds', targetSourceIds.join(','));
		}
		
		// poolFile[] (not poolFiles) so a filename containing a comma isn't split apart
		// by docPool.php's legacy poolFiles=<comma-joined string> branch.
		const selectedMetadata = poolAllRows().find(item => item.filename === selectedFiles[0]);
		if (selectedMetadata) formData.append('poolAttachVersion', selectedMetadata.version || '');
		selectedFiles.forEach(file => {
			formData.append('poolFile[]', file);
		});
		
		// Add other URL parameters to form data (but NOT poolFile params - we already set those)
		url.searchParams.forEach((value, key) => {
			// Skip poolFile parameters - we've already set the correct ones above
			if (key === 'poolFile' || key === 'poolFile[]' || key === 'poolFiles') {
				return;
			}
			formData.append(key, value);
		});
		
		// Typed values of the line being saved: the first checked line, else the line the
		// window was opened for, else the unsaved line. Fields are row_<id>_*.
		const sourceId = url.searchParams.get('sourceId') || '';
		let typedRowId = null;
		if (targetCheckboxes.length > 0) {
			const firstEntry = targetCheckboxes[0].closest('.kassebilag-entry');
			if (firstEntry) typedRowId = firstEntry.id.replace('bilagEntry_', '');
		}
		if (typedRowId === null) {
			if (sourceId && sourceId !== '0' && document.getElementById('bilagEntry_' + sourceId)) {
				typedRowId = sourceId;
			} else if (document.getElementById('bilagEntry_new')) {
				typedRowId = 'new';
			}
		}
		const typed = (typedRowId !== null && typeof _collectRow === 'function') ? _collectRow(typedRowId) : {};
		const typedFields = {
			bilagsnr:    typed.bilagsnr,
			dato:        typed.dato,
			beskrivelse: typed.beskrivelse,
			debet:       typed.debet,
			kredit:      typed.kredit,
			fakturanr:   typed.fakturanr,
			sum:         typed.amount,
			afd:         typed.afd,
			projekt:     typed.projekt,
			valuta:      typed.valuta,
			momsfri:     typed.momsfri,
			forfald:     typed.forfald,
			debetvat:    typed.debetvat,
			kreditvat:   typed.kreditvat,
		};
		Object.keys(typedFields).forEach(key => {
			const val = (typedFields[key] === undefined || typedFields[key] === null) ? '' : String(typedFields[key]).trim();
			// SD-725: a blank VAT code is sent too, the server then gives the account's own
			if (val !== '' || key === 'debet' || key === 'kredit' || ((key === 'debetvat' || key === 'kreditvat') && typed[key] !== undefined)) formData.append(key, val);
		});
		console.log('Typed values from row', typedRowId, ':', typedFields);
		const typedEmpty = key => !typedFields[key] || String(typedFields[key]).trim() === '';

		// New line: fill fields the user left empty with data from the first selected file
		console.log('sourceId from URL:', sourceId, 'Is empty:', !sourceId || sourceId === '0' || sourceId === '');
		
		if (!sourceId || sourceId === '0' || sourceId === '') {
			// Look up data from the first selected file
			const firstFile = selectedFiles[0];
			console.log('Looking for file in docData:', firstFile);
			console.log('docData has', docData.length, 'entries');
			
			// Try multiple ways to find the file data
			let fileData = poolAllRows().find(d => d.filename === firstFile);
			
			// If not found, try with URL decoding
			if (!fileData) {
				try {
					const decodedFirstFile = decodeURIComponent(firstFile);
					fileData = poolAllRows().find(d => d.filename === decodedFirstFile);
					if (fileData) console.log('Found via URL decoding');
				} catch (e) {
					console.log('URL decode failed:', e);
				}
			}
			
			// If still not found, try case-insensitive match
			if (!fileData) {
				const firstFileLower = firstFile.toLowerCase();
				fileData = poolAllRows().find(d => d.filename && d.filename.toLowerCase() === firstFileLower);
				if (fileData) console.log('Found via case-insensitive match');
			}
			
			console.log('File data found:', fileData);
			
			if (fileData) {
				// Transfer date if available
				if (fileData.date && typedEmpty('dato')) {
					formData.append('newDate', fileData.date);
					console.log('Transferring date from pool file:', fileData.date);
				} else {
					console.log('No date in fileData');
				}
				// Transfer amount if available
				if (fileData.amount && typedEmpty('sum')) {
					formData.append('newAmount', fileData.amount);
					console.log('Transferring amount from pool file:', fileData.amount);
				} else {
					console.log('No amount in fileData');
				}
				// Transfer invoice number if available
				if (fileData.invoiceNumber && typedEmpty('fakturanr')) {
					formData.append('newInvoiceNumber', fileData.invoiceNumber);
					console.log('Transferring invoice number from pool file:', fileData.invoiceNumber);
				} else {
					console.log('No invoiceNumber in fileData');
				}
				// Transfer invoice description if available
				if (fileData.description && typedEmpty('beskrivelse')) {
					formData.append('newInvoiceDescription', fileData.description);
					console.log('Transferring invoice description from pool file:', fileData.description);
				} else {
					console.log('No description in fileData');
				}
				// Transfer currency if available
				if (fileData.currency && typedEmpty('valuta')) {
					formData.append('newCurrency', fileData.currency);
					console.log('Transferring currency from pool file:', fileData.currency);
				} else {
					console.log('No currency in fileData');
				}
			} else {
				console.log('Could not find file in docData. Available filenames:', docData.map(d => d.filename));
			}
		}
		
		// Debug: log what we're sending
		console.log('FormData poolFile[]:', formData.getAll('poolFile[]'));
		
		// Show loading indicator
		const loadingMsg = selectedFiles.length > 1 ? 'Indsætter ' + selectedFiles.length + ' filer...' : 'Indsætter fil...';
		console.log(loadingMsg);

		// The attach request saves the fields of the first checked line only. Save every other
		// checked saved line through the normal Save path first so its edits are not lost.
		const otherCheckedRowIds = Array.from(targetCheckboxes)
			.map(cb => cb.closest('.kassebilag-entry'))
			.filter(Boolean)
			// Unsaved rows (new, and "Fordeling"'s new2, new3 ...) are not saved lines; "Gem og næste" has saved them just before (SD-720).
			// A new row that is saved already (savedLineId) is its line, so edits made to it since are saved too.
			.filter(entry => {
				const rowId = entry.id.replace('bilagEntry_', '');
				return rowId !== typedRowId && (!/^new/.test(rowId) || !!entry.dataset.savedLineId);
			})
			.map(entry => entry.id.replace('bilagEntry_', ''));
		const preSave = (otherCheckedRowIds.length > 0 && typeof _saveRowFetch === 'function')
			? Promise.all(otherCheckedRowIds.map(rowId => _saveRowFetch(rowId, url.searchParams.get('kladde_id') || 0, url.searchParams.get('bilag') || 0)))
				.then(results => {
					const failed = results.find(d => !d || !d.success);
					if (failed) throw new Error(failed && failed.message ? failed.message : 'Save failed for line');
					console.log('Saved other checked lines before attach:', otherCheckedRowIds);
				})
			: Promise.resolve();

		// Send AJAX request - backend handles attaching to all targetSourceIds
		preSave.then(() => fetch(url.toString(), {
			method: 'POST',
			body: formData,
			redirect: 'follow'
		}))
		.then(response => {
			console.log('Insert response status:', response.status, response.ok, response.redirected);

			if (response.ok || (response.status >= 200 && response.status < 300)) {
				return response.text().then(text => {
					// Refused for an account the journal would refuse, also when the status couldn't be set: the message, and the user stays
					const accountProblem = poolAccountProblemText(text);
					if (accountProblem) {
						alert(accountProblem);
						if (typeof afterAttach === 'function') afterAttach(new Error(accountProblem));
						return;
					}
					// Clear sessionStorage for inserted files
					selectedFiles.forEach(file => {
						sessionStorage.removeItem('docPool_checked_' + file);
					});

					if (typeof afterAttach === 'function') {
						// A successful attach answers with the redirect to the journal; anything else is an error page
						if (text.indexOf('kassekladde.php?kladde_id=') !== -1) {
							afterAttach();
						} else {
							console.error('Attach failed. Response:', text);
							alert('{$txt34}. {$txt32}.');
							afterAttach(new Error('attach failed'));
						}
						return;
					}

					// Leaving the pool for the kassekladde: keep the list position for the way back.
					savePoolListView();

					// SST-868: insertDoc.php writes a call - window.location.replace('url') - not an
					// assignment. Matching only the assignment form meant this never fired, so the
					// pool simply reloaded and a failed attach looked exactly like a successful one.
					const redirectMatch = text.match(/window\.location\.(?:replace|href)\s*(?:=\s*|\(\s*)['"]([^'"]+)['"]/);
					if (redirectMatch) {
						window.location.replace(redirectMatch[1]);
					} else {
						const kladdeId = url.searchParams.get('kladde_id') || '';
						const fokus = url.searchParams.get('fokus') || '';
						const source = url.searchParams.get('source') || '';
						if (source === 'kassekladde' && kladdeId) {
							window.location.replace('../finans/kassekladde.php?kladde_id=' + kladdeId + '&fokus=' + fokus);
						} else {
							url.searchParams.delete('poolFile[]');
							url.searchParams.delete('poolFiles');
							url.searchParams.delete('insertFile');
							window.location.replace(url.toString());
						}
					}
				});
			} else {
				response.text().then(text => {
					console.error('Insert failed. Response:', response.status, text);
					// SST-868: insertDoc.php answers a failed attach with
					// {"success":false,"message":"..."} so the reason reaches the user. Anything
					// else keeps the generic text.
					let insertError = '';
					try {
						const payload = JSON.parse(text);
						if (payload && payload.message) insertError = payload.message;
					} catch (e) {}
					if (insertError) alert(insertError);
					else alert(response.status === 409 ? '{$poolStaleText}' : (poolAccountProblemText(text) || '{$txt34} (Status: ' + response.status + '). {$txt32}.'));
					if (typeof afterAttach === 'function') afterAttach(new Error('attach failed'));
				}).catch(() => {
					alert('{$txt34}. {$txt32}.');
					if (typeof afterAttach === 'function') afterAttach(new Error('attach failed'));
				});
			}
		})
		.catch(error => {
			console.error('Insert error:', error);
			alert('{$txt34}: ' + error.message);
			if (typeof afterAttach === 'function') afterAttach(error);
		});
	};
	
	// The message insertDoc.php marks when it refuses an account (<pool-account-problem>"…"</pool-account-problem>), or ''.
	// The row and card editors' save marks its message with <pool-save-problem> instead.
	function poolAccountProblemText(text, mark = 'pool-account-problem') {
		text = text || '';
		const start = text.indexOf('<' + mark + '>');
		const end = start < 0 ? -1 : text.indexOf('</' + mark + '>', start);
		if (end < 0) return '';
		try { return JSON.parse(text.slice(start + mark.length + 2, end)); } catch (e) { return ''; }
	}

	// Save checkbox state to sessionStorage
	window.saveCheckboxState = function() {
		const checkboxes = document.querySelectorAll('.file-checkbox');
		checkboxes.forEach(cb => {
			if (cb.checked) {
				sessionStorage.setItem('docPool_checked_' + cb.value, 'true');
			} else {
				sessionStorage.removeItem('docPool_checked_' + cb.value);
			}
		});
	};
	
	// Toggle select all checkboxes
	window.toggleSelectAll = function(checkbox) {
		const checkboxes = document.querySelectorAll('.file-checkbox');
		checkboxes.forEach(cb => {
			cb.checked = checkbox.checked;
		});
		saveCheckboxState();
		updateBulkButton();
	};
	
	// Select all files in a combination match
	window.selectCombinationFiles = function(files) {
		if (!files || !Array.isArray(files)) return;
		
		// First, uncheck all checkboxes
		const allCheckboxes = document.querySelectorAll('.file-checkbox');
		allCheckboxes.forEach(cb => {
			cb.checked = false;
		});
		
		// Then check only the combination files
		files.forEach(filename => {
			const checkbox = document.querySelector('.file-checkbox[value="' + CSS.escape(filename) + '"]');
			if (checkbox) {
				checkbox.checked = true;
			}
		});
		
		saveCheckboxState();
		updateBulkButton();
		
		// Show a brief confirmation
		const count = files.length;
		console.log('Selected ' + count + ' combination files: ' + files.join(', '));
	};
	
	// Update bulk action button visibility and count
	window.updateBulkButton = function() {
		const checkboxes = document.querySelectorAll('.file-checkbox:checked');
		const count = checkboxes.length;
		const bulkContainer = document.getElementById('bulkActionsContainer');
		const selectedCount = document.getElementById('selectedCount');
		const selectAllCheckbox = document.getElementById('selectAllCheckbox');
		
		if (bulkContainer) {
			if (count > 0) {
				bulkContainer.style.display = 'block';
			} else {
				bulkContainer.style.display = 'none';
			}
		}
		
		if (selectedCount) {
			selectedCount.textContent = count;
		}
		
		// Update select all checkbox state
		if (selectAllCheckbox) {
			const allCheckboxes = document.querySelectorAll('.file-checkbox');
			selectAllCheckbox.checked = allCheckboxes.length > 0 && allCheckboxes.length === count;
			selectAllCheckbox.indeterminate = count > 0 && count < allCheckboxes.length;
		}
	};
	
// Enable editing for a specific row
window.enableRowEdit = function(button, poolFile, subject, account, amount, date, invoiceNumber, description) {
	// Disable any other row that might be in edit mode
	const allRows = document.querySelectorAll('tr[data-editing="true"]');
	allRows.forEach(row => {
		const cells = row.querySelectorAll('td');
		if (cells.length >= 6) {
			// Restore original values (skip checkbox column which is cells[0])
			const originalData = row.dataset.originalValues ? JSON.parse(row.dataset.originalValues) : {};
			cells[1].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.subject || '') + "</span>";
			cells[2].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.amount || '') + "</span>";
			cells[3].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.invoiceNumber || '') + "</span>";
			cells[4].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.date || '') + "</span>";
			// Restore original actions
			if (row.dataset.originalActions) {
				cells[5].innerHTML = row.dataset.originalActions;
			}
			row.removeAttribute('data-editing');
			delete row.dataset.originalValues;
			delete row.dataset.originalActions;
		}
	});

	// Get the row for this button
	const row = button.closest('tr');
	if (!row) return;

	// Store original values and actions
	const cells = row.querySelectorAll('td');
	const originalActions = cells.length >= 6 ? cells[5].innerHTML : '';
	 // Store original values
	 console.log(subject, account, amount, date, invoiceNumber, description);
    row.dataset.originalValues = JSON.stringify({ 
        subject, 
        account, 
        amount, 
        date,
        invoiceNumber,
        description
    });

	row.dataset.originalActions = originalActions;
	row.setAttribute('data-editing', 'true');
	row.setAttribute('data-pool-file', poolFile);
	row.dataset.poolVersion = (poolAllRows().find(item => item.filename === poolFile) || {}).version || '';

	// Make cells editable (update to handle 6 columns: checkbox, fil, beløb, fakturanr, dato, handlinger)
    if (cells.length >= 6) {
        const dateFormatted = date.split(' ')[0] || date;
        const stopPropagation = "event.stopPropagation();";
        const inputEvents = "onclick='" + stopPropagation + "' onmousedown='" + stopPropagation + "' onmouseup='" + stopPropagation + "' onmousemove='" + stopPropagation + "'";
        
        // Show amount in Danish format in the input field
        var parsedDisplayAmt = parseAmountToFloat(amount);
        const displayAmount = (!isNaN(parsedDisplayAmt) && amount) ? parsedDisplayAmt.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : (amount || '');
        
        cells[1].innerHTML = "<input type='text' class='edit-input' value='" + escapeHTML(subject) + "' data-field='subject' onkeydown='handleEnterKey(event, this)' " + inputEvents + ">";
        cells[1].innerHTML += "<label>{$txt6}<input type='text' class='edit-input' value='" + escapeHTML(account || '') + "' data-field='account' " + inputEvents + "></label>";
        cells[1].innerHTML += "<label>{$txt9}<input type='text' class='edit-input' value='" + escapeHTML(description || '') + "' data-field='description' " + inputEvents + "></label>";
        cells[2].innerHTML = "<input type='text' class='edit-input' value='" + escapeHTML(displayAmount) + "' data-field='amount' onkeydown='handleEnterKey(event, this)' " + inputEvents + ">";
        cells[3].innerHTML = "<input type='text' class='edit-input' value='" + escapeHTML(invoiceNumber || '') + "' data-field='invoiceNumber' onkeydown='handleEnterKey(event, this)' " + inputEvents + ">";
        cells[4].innerHTML = "<input type='date' class='edit-input' value='" + escapeHTML(dateFormatted) + "' data-field='date' onkeydown='handleEnterKey(event, this)' " + inputEvents + ">";
        
        // Update actions column
        cells[5].innerHTML = "<div style='display: flex; gap: 4px; justify-content: center; align-items: center; flex-wrap: wrap;'>" +
            "<button type='button' onclick='event.preventDefault(); event.stopPropagation(); saveRowData(this); return false;' style='padding: 4px 8px; background-color: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold;' title='{$txt1}'>" + svgIcons.save + "</button>" +
            "<button type='button' onclick='event.preventDefault(); event.stopPropagation(); cancelRowEdit(this); return false;' style='padding: 4px 8px; background-color: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold;' title='{$txt2}'>" + svgIcons.x + "</button>" +
            "</div>";
        
        // Focus on first input
        setTimeout(() => cells[1].querySelector('input').focus(), 10);
    }
};

// Cancel editing and restore original values
window.cancelRowEdit = function(button) {
const row = button.closest('tr[data-editing="true"]');
    if (!row) return;
    
    const cells = row.querySelectorAll('td');
    if (cells.length >= 6) {
        const originalData = row.dataset.originalValues ? JSON.parse(row.dataset.originalValues) : {};
        cells[1].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.subject || '') + "</span>";
        cells[2].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.amount || '') + "</span>";
        cells[3].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.invoiceNumber || '') + "</span>";
        cells[4].innerHTML = "<span class='cell-content'>" + escapeHTML(originalData.date || '') + "</span>";
        
        if (row.dataset.originalActions) {
            cells[5].innerHTML = row.dataset.originalActions;
        }
        row.removeAttribute('data-editing');
        delete row.dataset.originalValues;
        delete row.dataset.originalActions;
    }
    
    if (typeof updateBulkButton === 'function') {
        updateBulkButton();
    }
};

// Delete pool file with confirmation
window.deletePoolFile = function(poolFile, subject, deleteUrl) {
	const confirmMsg = "{$txt35} \"" + subject + "\"?";
	if (confirm(confirmMsg)) {
		savePoolListView();
		window.location.href = deleteUrl;
	}
};

// Auto-extract toggle function
window.toggleAutoExtract = function(checkbox) {
	var slider = document.getElementById('autoExtractSlider');
	var knob = document.getElementById('autoExtractKnob');
	if (checkbox.checked) {
		slider.style.backgroundColor = '#17a2b8';
		knob.style.left = '18px';
	} else {
		slider.style.backgroundColor = '#ccc';
		knob.style.left = '2px';
	}
	document.cookie = 'autoExtract=' + (checkbox.checked ? '1' : '0') + '; path=/; max-age=31536000';
};

window.isAutoExtractEnabled = function() {
	var toggle = document.getElementById('autoExtractToggle');
	return toggle ? toggle.checked : true;
};

// Forward the seller's identity from an extraction result to the save action, and flag
// the save as a scan (vendorScan=1) so extractInvoiceHandler.php matches the kreditor
// server-side and stores pool_files.vendor_*. A plain metadata edit never sets the flag.
window.appendVendorIdentity = function(formData, extracted) {
	formData.append('vendorScan', '1');
	if (extracted.vendorCvr) formData.append('newVendorCvr', extracted.vendorCvr);
	if (extracted.vendorIban) formData.append('newVendorIban', extracted.vendorIban);
	if (extracted.vendorBankReg) formData.append('newVendorBankReg', extracted.vendorBankReg);
	if (extracted.vendorBankKonto) formData.append('newVendorBankKonto', extracted.vendorBankKonto);
	if (extracted.customerCvr) formData.append('newCustomerCvr', extracted.customerCvr);
};

// Extract invoice data from pool file via API
window.extractPoolFile = function(poolFile) {
	// Show loading state
	const btn = event.target.closest('button');
	const originalContent = btn.innerHTML;
	btn.innerHTML = '<svg class="icon-svg icon-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg>';
	btn.disabled = true;
	
	// Make AJAX call to extract invoice data
	const formData = new FormData();
	formData.append('action', 'extract');
	formData.append('poolFile', poolFile);
	formData.append('db', db);
	formData.append('docFolder', docFolder);

	fetch('docsIncludes/extractInvoiceHandler.php', {
		method: 'POST',
		body: formData
	})
	.then(response => response.json())
	.then(result => {
		btn.innerHTML = originalContent;
		btn.disabled = false;

		if (result.success) {
			// Update the row or card with extracted data
			const extracted = result.data;
			let message = '{$txt36}: \\n';
			if (extracted.amount) message += '{$txt10}: ' + extracted.amount + "\\n";
			if (extracted.date) message += '{$txt5}: ' + extracted.date + "\\n";
			if (extracted.invoiceNumber) message += '{$txt30}: ' + extracted.invoiceNumber + "\\n";
			if (extracted.description) message += '{$txt9}: ' + extracted.description + "\\n";
			if (extracted.vendor) message += '{$txt11}: ' + extracted.vendor + "\\n";
			if (extracted.currency) message += '{$txt7}: ' + extracted.currency + "\\n";

			if (confirm(message + '{$txt37}')) {
				// Save the extracted data to the .info file. manual=1 because the user just
				// explicitly confirmed these values via the dialog above (unlike the silent
				// bulk extractAllPoolFiles()/upload-time auto-save flows below, which must
				// not overwrite a field the user already corrected by hand - SST-777 AC3).
				const saveData = new FormData();
				saveData.append('action', 'save');
				saveData.append('poolFile', poolFile);
				saveData.append('db', db);
				saveData.append('docFolder', docFolder);
				saveData.append('manual', '1');
				saveData.append('poolVersion', result.version || '');
				if (extracted.amount !== null && extracted.amount !== undefined) saveData.append('newAmount', extracted.amount);
				if (extracted.date) saveData.append('newDate', extracted.date);
				if (extracted.invoiceNumber) saveData.append('newInvoiceNumber', extracted.invoiceNumber);
				if (extracted.description) saveData.append('newDescription', extracted.description);
				if (extracted.vendor) saveData.append('newSubject', extracted.vendor);
				if (extracted.currency) saveData.append('newCurrency', extracted.currency);
				appendVendorIdentity(saveData, extracted);

				fetch('docsIncludes/extractInvoiceHandler.php', {
					method: 'POST',
					body: saveData
				})
				.then(response => response.json())
				.then(saveResult => {
					if (saveResult.success) {
						// Reload the page while preserving the current URL (keeps poolFile selection)
						savePoolListView();
						window.location.href = window.location.href;
					} else {
						alert('{$txt31}: ' + (saveResult.error || '{$txt38}'));
					}
				})
				.catch(error => {
					alert('{$txt31}: ' + error.message);
				});
			}
		} else {
			alert('{$txt39}: ' + (result.error || '{$txt40}'));
		}
	})
	.catch(error => {
		btn.innerHTML = originalContent;
		btn.disabled = false;
		alert('{$txt39}: ' + error.message);
	});
};


// Spinner and "done/total" on the "Opdatér alle" button while documents are read
window.poolReadProgressHtml = function(processed, total) {
	return '<svg class="icon-svg icon-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg> <span style="font-size: 12px;">' + processed + '/' + total + '</span>';
};

// SST-930: poolReadDocuments() skips a document it is already processing (poolReadBusy) or has saved (poolReadDone).
// A document whose attempt failed is not marked done and can be tried again.
// SST-930 (Greptile): poolReadFailed holds the documents whose extract or save failed on this page; "Opdatér alle" reads them again,
// also a document whose snapshot was stored before its save failed, which the unscanned list leaves out.
// A later attempt that saves, finds no data or finds the document archived takes it off the list.
// poolReadSettled holds the documents a reading on this page found empty or archived, with the number of that outcome (poolReadSettleCount).
window.poolReadBusy = new Set();
window.poolReadDone = new Set();
window.poolReadFailed = new Set();
window.poolReadSettled = new Map();
window.poolReadSettleCount = 0;

// SST-930: the one gate before an automatic extract (the arrival reading and both passes of "Opdatér alle" go through poolReadDocuments()).
// It refuses a document that is being read, was saved, or was found empty or archived on this page, and claims the others in the same step.
window.poolReadClaim = function(file) {
	if (poolReadBusy.has(file) || poolReadDone.has(file) || poolReadSettled.has(file)) return false;
	poolReadBusy.add(file);
	return true;
};

// Notes that a reading found the document empty or archived (SST-930)
window.poolReadSettle = function(file) {
	window.poolReadSettleCount++;
	poolReadSettled.set(file, window.poolReadSettleCount);
};

// A click on "Opdatér alle" opens again the listed documents that were found empty or archived before the click (number up to sinceCount):
// the server lists them as unread again, e.g. after a restore. An outcome after the click keeps its mark (SST-930).
window.poolReadReopen = function(files, sinceCount) {
	files.forEach(function(file) {
		if (poolReadSettled.has(file) && poolReadSettled.get(file) <= sinceCount) poolReadSettled.delete(file);
	});
};

// Reads the documents with AI scan and saves what was read, four at a time, as an automatic save (SST-777).
// onProgress(processed, total) is called first and after each document. Returns successful, failed, total (without documents archived meanwhile) and skipped
// (the documents left out because they were being processed). The extract sends activeOnly=1 (SST-930).
window.poolReadDocuments = async function(files, onProgress) {
	const skipped = files.filter(function(file) { return poolReadBusy.has(file) && !poolReadDone.has(file); });
	const queue = files.filter(poolReadClaim);
	const total = queue.length;
	let processed = 0;
	let successful = 0;
	let failed = 0;
	let archived = 0;

	if (onProgress) onProgress(0, total);

	const THREADS = 4;
	const promises = Array.from({length: THREADS}, async () => { 
		let poolFile;
		while ('undefined' !== typeof (poolFile = queue.pop())) {
			try {
				// Extract data
				const extractFormData = new FormData();
				extractFormData.append('action', 'extract');
				extractFormData.append('poolFile', poolFile);
				extractFormData.append('db', db);
				extractFormData.append('activeOnly', '1');

				const extractResponse = await fetch('docsIncludes/extractInvoiceHandler.php', {
					method: 'POST',
					body: extractFormData
				});

				const extractResult = await extractResponse.json();

				if (extractResult.archived) {
					// Archived since the list was fetched: not read, not marked done, not tried again and not counted as processed (SST-930)
					archived++;
					poolReadFailed.delete(poolFile);
					poolReadSettle(poolFile);
				} else if (extractResult.success && extractResult.data) {
					const extracted = extractResult.data;
					
					// Only save if we got some data. amount uses a null/undefined check (not
					// truthiness) so an explicit 0 still counts as extracted data (CodeRabbit).
					// A fakturanr. alone is data too (SST-930); any non-blank text, also 0, counts (CodeRabbit)
					const hasInvoiceNumber = extracted.invoiceNumber !== null && extracted.invoiceNumber !== undefined && String(extracted.invoiceNumber).trim() !== '';
					if ((extracted.amount !== null && extracted.amount !== undefined) || extracted.date || extracted.vendor || hasInvoiceNumber) {
						// Save the extracted data to the .info file
						const saveData = new FormData();
						saveData.append('action', 'save');
						saveData.append('poolFile', poolFile);
						saveData.append('db', db);
						if (extracted.amount !== null && extracted.amount !== undefined) saveData.append('newAmount', extracted.amount);
						if (extracted.date) saveData.append('newDate', extracted.date);
						if (extracted.vendor) saveData.append('newSubject', extracted.vendor);
						if (hasInvoiceNumber) saveData.append('newInvoiceNumber', String(extracted.invoiceNumber));
						if (extracted.description) saveData.append('newDescription', extracted.description);
						if (extracted.currency) saveData.append('newCurrency', extracted.currency);
						appendVendorIdentity(saveData, extracted);

						const saveResponse = await fetch('docsIncludes/extractInvoiceHandler.php', {
							method: 'POST',
							body: saveData
						});
						
						const saveResult = await saveResponse.json();
						if (saveResult.success) {
							successful++;
							poolReadDone.add(poolFile);
							poolReadFailed.delete(poolFile);
						} else {
							failed++;
							poolReadFailed.add(poolFile);
							console.error('Failed to save data for ' + poolFile + ': ' + (saveResult.error || 'Unknown error'));
						}
					} else {
						// No data extracted: not tried again by "Opdatér alle" (SST-930)
						failed++;
						poolReadFailed.delete(poolFile);
						poolReadSettle(poolFile);
					}
				} else {
					failed++;
					poolReadFailed.add(poolFile);
					console.error('Failed to extract data from ' + poolFile + ': ' + (extractResult.error || 'Unknown error'));
				}
			} catch (error) {
				failed++;
				poolReadFailed.add(poolFile);
				console.error('Error processing ' + poolFile + ': ' + error.message);
			}
			poolReadBusy.delete(poolFile);
			processed++;
			if (onProgress) onProgress(processed, total);
		}
	});
	await Promise.all(promises);
	return { successful: successful, failed: failed, total: total - archived, skipped: skipped };
};

// Extract invoice data from the pool files not read yet ("Opdatér alle")
window.extractAllPoolFiles = async function() {
	const btn = document.getElementById('extractAllBtn');
	const originalContent = btn.innerHTML;
	const restoreButton = function() {
		btn.innerHTML = originalContent;
		btn.disabled = false;
		btn.style.opacity = '1';
	};
	// Busy from the click (SST-930)
	btn.disabled = true;
	btn.style.opacity = '0.7';
	// SST-930: outcomes up to this number are from before the click (poolReadReopen())
	const clickSettleCount = window.poolReadSettleCount;

	// Every document in the list, not only the loaded pages (SD-719); archived documents are not extracted (SD-717).
	// Only the ones not read yet: no snapshot, no amount and not corrected by hand (poolListData() unscanned=1)
	let activeDocs = [];
	try {
		const listResponse = await fetch('_docPoolData.php?dir={$encodedDir}&filesOnly=1&unscanned=1', { credentials: 'same-origin' });
		if (!listResponse.ok) {
			throw new Error();
		}
		const listData = await listResponse.json();
		if (!listData || !Array.isArray(listData.files)) {
			throw new Error();
		}
		activeDocs = listData.files;
		poolReadReopen(activeDocs, clickSettleCount);
		// SST-930 (Greptile): plus the documents whose reading failed on this page
		poolReadFailed.forEach(function(file) {
			if (activeDocs.indexOf(file) === -1) activeDocs.push(file);
		});
	} catch (e) {
		restoreButton();
		alert({$poolListErrorJs});
		return;
	}

	// Documents the reading of new arrivals is processing or has saved are skipped (SST-930)
	const showProgress = function(processed, total) {
		btn.innerHTML = poolReadProgressHtml(processed, total);
	};
	// poolReadClaim() leaves out what another reading saved or found empty or archived meanwhile; activeDocs keeps them for the count below
	const counts = await poolReadDocuments(activeDocs, showProgress);
	// Wait for the folder check and its reading of new arrivals before the reload
	while (window.poolArrivalRead) {
		await window.poolArrivalRead;
	}
	// SST-930 (CodeRabbit): read the skipped documents the arrival reading did not finish meanwhile (poolReadClaim() refuses the others)
	const leftUnread = counts.skipped.filter(function(file) { return !poolReadDone.has(file) && !poolReadSettled.has(file); });
	if (leftUnread.length) {
		const more = await poolReadDocuments(leftUnread, showProgress);
		counts.successful += more.successful;
		counts.failed += more.failed;
		counts.total += more.total;
	}
	// SST-930 (CodeRabbit): the documents in the list that the arrival reading saved count as processed and successful,
	// so a bulk whose documents were all saved there does not say that there were none
	const sharedDone = Math.max(0, activeDocs.filter(function(file) { return poolReadDone.has(file); }).length - counts.successful);
	counts.total += sharedDone;
	counts.successful += sharedDone;
	restoreButton();
	if (counts.total === 0) {
		alert('{$txt41}');
		return;
	}

	// Show summary
	let message = '{$txt42}!';
	message += '{$txt43}: ' + counts.total + ' {$txt53}';
	message += '{$txt44}: ' + counts.successful;
	if (counts.failed > 0) {
		message += '{$txt45}: ' + counts.failed;
	}

	alert(message);

	// Reload the page to show updated data
	if (counts.successful > 0) {
		savePoolListView();
		window.location.reload();
	}
};

// Delete selected files
window.deleteSelectedFiles = async function() {
	// Get all selected checkboxes
	const checkboxes = document.querySelectorAll('.file-checkbox:checked');
	if (checkboxes.length === 0) {
		alert('{$txt46}');
		return;
	}
	
	// Confirm deletion
	const confirmMsg = '{$txt35} ' + checkboxes.length + ' {$txt60}?';
	if (!confirm(confirmMsg)) {
		return;
	}
	
	const btn = document.getElementById('deleteSelectedBtn');
	const originalContent = btn.innerHTML;
	let deleted = 0;
	let failed = 0;
	const total = checkboxes.length;
	const filesToDelete = Array.from(checkboxes).map(cb => cb.value);
	
	// Disable button and show progress
	btn.disabled = true;
	btn.style.opacity = '0.7';
	
	const updateProgress = () => {
		btn.innerHTML = '<svg class="icon-svg icon-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg> <span style="font-size: 12px;">' + deleted + '/' + total + '</span>';
	};
	
	updateProgress();
	
	// Process each file
	for (const poolFile of filesToDelete) {
		try {
			// Delete via form submission (using the existing unlink mechanism)
			const formData = new FormData();
			formData.append('action', 'delete');
			formData.append('poolFile', poolFile);
			formData.append('db', db);

			const response = await fetch('docsIncludes/extractInvoiceHandler.php', {
				method: 'POST',
				body: formData
			});
			
			const result = await response.json();
			
			if (result.success) {
				deleted++;
				// Remove from sessionStorage
				sessionStorage.removeItem('poolFileChecked_' + poolFile);
			} else {
				failed++;
				console.error('Failed to delete ' + poolFile + ': ' + (result.error || 'Unknown error'));
			}
		} catch (error) {
			failed++;
			console.error('Error deleting ' + poolFile + ': ' + error.message);
		}
		
		updateProgress();
	}
	
	// Restore button
	btn.innerHTML = originalContent;
	btn.disabled = false;
	btn.style.opacity = '1';
	
	// Show summary
	let message = '{$txt47}!';
	message += '{$txt48}: ' + deleted + ' {$txt53}';
	if (failed > 0) {
		message += '{$txt45}: ' + failed;
	}
	
	alert(message);
	
	// Reload the page to show updated list
	if (deleted > 0) {
		savePoolListView();
		window.location.reload();
	}
};

// Handle Enter key to save
window.handleEnterKey = function(event, input) {
	if (event.key === "Enter") {
		event.preventDefault();
		saveRowData(input);
	}
};

// Save row data via AJAX
window.saveRowData = function(input) {
    const row = input.closest('tr[data-editing="true"]');
    if (!row) return;

    const poolFile = row.getAttribute('data-pool-file');
    const inputs = row.querySelectorAll('.edit-input');
    
    const data = {
        rename: 'Ret filnavn',
        poolFile: poolFile,
        newSubject: '',
        newAccount: '',
        newAmount: '',
        newDate: '',
        newInvoiceNumber: '',
        newInvoiceDescription: ''
    };

    inputs.forEach(input => {
        const field = input.getAttribute('data-field');
        if (field === 'subject') data.newSubject = input.value;
        else if (field === 'account') data.newAccount = input.value;
        else if (field === 'amount') {
            let val = input.value;
            // Convert back to US format
            if (val) {
                val = val.toString().replace(/\./g, 'TEMP_DOT').replace(/,/g, '.').replace(/TEMP_DOT/g, ',');
            }
            data.newAmount = val;
        }
        else if (field === 'date') data.newDate = input.value;
        else if (field === 'invoiceNumber') data.newInvoiceNumber = input.value;
        else if (field === 'description') data.newInvoiceDescription = input.value;
    });

	// Get the form action URL
	const form = document.forms['gennemse'];
	if (!form) return;

	const formAction = form.getAttribute('action');
	
	// Construct the full URL - resolve relative path from current page
	// Use window.location.href as base to properly resolve relative paths
	const url = new URL(formAction, window.location.href);
	
	// Ensure poolFile is in the URL query string
	url.searchParams.set('poolFile', data.poolFile);
	
	// Create FormData with all required fields
	const formData = new FormData();
	formData.append('rename', data.rename);
	formData.append('poolVersion', row.dataset.poolVersion || '');
	formData.append('poolFile', data.poolFile);
	formData.append('newFileName', data.poolFile); // Required by backend, use same filename since we're only updating .info
	formData.append('newSubject', data.newSubject);
	if (row.querySelector('[data-field=account]')) formData.append('newAccount', data.newAccount);
	formData.append('newAmount', data.newAmount);
	formData.append('newDate', data.newDate);
	formData.append('newInvoiceNumber', data.newInvoiceNumber);
	if (row.querySelector('[data-field=description]')) formData.append('newInvoiceDescription', data.newInvoiceDescription);
	
	// Add URL parameters to form data
	url.searchParams.forEach((value, key) => {
		formData.append(key, value);
	});

	// Show loading state
	row.style.opacity = '0.6';
	row.style.pointerEvents = 'none';

	// Debug: Log what we're sending
	console.log('Saving data:', {
		poolFile: data.poolFile,
		newSubject: data.newSubject,
		newAccount: data.newAccount,
		newAmount: data.newAmount,
		newDate: data.newDate,
		newInvoiceNumber: data.newInvoiceNumber,
		newInvoiceDescription: data.newInvoiceDescription,
		url: url.toString()
	});

	// Send AJAX request
	console.log('Sending AJAX request to:', url.toString());
	console.log('Form data:', formData);
	fetch(url.toString(), {
		method: 'POST',
		body: formData,
		redirect: 'follow' // Follow redirects
	})
	.then(response => {
		console.log('Save response status:', response.status, response.ok, response.redirected, response.statusText);
		// Check if response is ok (status 200-299) - backend returns HTML page which is fine
		// Any 2xx status means success
		if (response.ok || (response.status >= 200 && response.status < 300)) {
			// Update the row with new values (convert back to display format)
			let dateFormatted = data.newDate;
			if (dateFormatted && dateFormatted.includes(' ')) {
				dateFormatted = dateFormatted.split(' ')[0];
			}
			
			// Update cells (skip checkbox column which is nth-child(1))
			// Update cells (skip checkbox column which is nth-child(1))
			row.querySelector('td:nth-child(2)').innerHTML = "<span class='cell-content'>" + escapeHTML(data.newSubject) + "</span>";
			row.querySelector('td:nth-child(3)').innerHTML = "<span class='cell-content'>" + escapeHTML(data.newAmount) + "</span>";
			row.querySelector('td:nth-child(4)').innerHTML = "<span class='cell-content'>" + escapeHTML(data.newInvoiceNumber || '') + "</span>";
			row.querySelector('td:nth-child(5)').innerHTML = "<span class='cell-content'>" + escapeHTML(dateFormatted) + "</span>";
			
			// Restore actions column with updated values
			const poolFileFromRow = row.getAttribute('data-pool-file');
			const currentUrl = window.location.href;
			const deleteUrl = currentUrl.replace(/poolFile=[^&]*/, '') + (currentUrl.includes('?') ? '&' : '?') + 'unlink=1&unlinkFile=' + encodeURIComponent(poolFileFromRow);
			
			const actionsCell = "<div style='display: flex; gap: 4px; justify-content: center; align-items: center; flex-wrap: wrap;'>" +
				"<button type='button' onclick='event.preventDefault(); event.stopPropagation(); enableRowEdit(this, " + [poolFileFromRow, data.newSubject, data.newAccount, data.newAmount, dateFormatted, data.newInvoiceNumber, data.newInvoiceDescription].map(poolOnclickArg).join(', ') + "); return false;' style='padding: 4px 8px; background-color: " + buttonColor + "; color: " + buttonTxtColor + "; border: 1px solid " + buttonColor + "; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.opacity=\"0.9\"; this.style.transform=\"scale(1.05)\"' onmouseout='this.style.opacity=\"1\"; this.style.transform=\"scale(1)\"' title='{$txt13}'>" + svgIcons.pencil + "</button>" +
				"<button type='button' onclick='event.preventDefault(); event.stopPropagation(); deletePoolFile(" + [poolFileFromRow, data.newSubject, deleteUrl].map(poolOnclickArg).join(', ') + "); return false;' style='padding: 4px 8px; background-color: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.backgroundColor=\"#c82333\"; this.style.transform=\"scale(1.05)\"' onmouseout='this.style.backgroundColor=\"#dc3545\"; this.style.transform=\"scale(1)\"' title='{$txt12}'>" + svgIcons.trash + "</button>" +
				(window.poolArchive ? window.poolArchive.button(poolFileFromRow, 'row') : '') +
				"<button type='button' onclick='event.preventDefault(); event.stopPropagation(); extractPoolFile(" + poolOnclickArg(poolFileFromRow) + "); return false;' style='padding: 4px 8px; background-color: #17a2b8; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; font-weight: bold; transition: all 0.2s;' onmouseover='this.style.backgroundColor=\"#138496\"; this.style.transform=\"scale(1.05)\"' onmouseout='this.style.backgroundColor=\"#17a2b8\"; this.style.transform=\"scale(1)\"' title='{$txt25}'>" + svgIcons.scan + "</button>" +
				"</div>";
			
			row.querySelector('td:nth-child(6)').innerHTML = actionsCell;
			
			// Remove edit mode
			row.removeAttribute('data-editing');
			delete row.dataset.originalValues;
			delete row.dataset.originalActions;
			
			// Update the data in docData array for future renders
			const dataIndex = docData.findIndex(d => {
				const url = new URL(d.href, window.location.origin);
				const allPoolFiles = url.searchParams.getAll('poolFile');
				return allPoolFiles.length > 0 && allPoolFiles[allPoolFiles.length - 1] === poolFileFromRow;
			});
			
			if (dataIndex !== -1) {
				docData[dataIndex].subject = data.newSubject;
				docData[dataIndex].account = data.newAccount;
				docData[dataIndex].amount = data.newAmount;
				docData[dataIndex].date = dateFormatted;
			}
			
			fetchFiles();
			// Update bulk button state
			if (typeof updateBulkButton === 'function') {
				updateBulkButton();
			}
		} else {
			// Try to get error message from response
			response.text().then(text => {
				console.error('Save failed. Response:', response.status, text);
				alert(response.status === 409 ? '{$poolStaleText}' : (poolAccountProblemText(text, 'pool-save-problem') || '{$txt31} (Status: ' + response.status + '). {$txt32}.'));
			}).catch(() => {
				alert('{$txt71}');
			});
		}
	})
	.catch(error => {
		console.error('Error saving:', error);
		alert('{$txt31}: ' + error.message);
	})
	.finally(() => {
		row.style.opacity = '1';
		row.style.pointerEvents = 'auto';
	});
};

// Old form submission handlers removed - now using AJAX



    // SD-718: the list is shown from pool_files at once; the folder is checked afterwards, and the list is fetched again only when that added or removed documents
    // SST-930: window.poolArrivalRead is the whole check, up to the reading of new arrivals; "Opdatér alle" waits for it before it reloads.
    const folderCheck = fetchFiles().then(function () {
        return fetch('poolFolderSync.php', { method: 'POST', credentials: 'same-origin' });
    }).then(function (response) {
        return response.json();
    }).then(async function (result) {
        if (!result || !result.changed) return;
        // A row being edited would lose its fields in the re-render: renderCurrentView() holds the drawing back until the edit is closed,
        // also when the edit is opened while the refreshed list is still being fetched.
        // SST-930 (review): the flag is set during these background fetches (backgroundFetch()), not while the new arrivals are read.
        const backgroundFetch = async function () {
            poolBackgroundRefresh = true;
            try {
                return await fetchFiles();
            } finally {
                poolBackgroundRefresh = false;
            }
        };
        await backgroundFetch();
        // SST-930: added lists unread rows this sync inserted, which can include mailed attachments.
        // With "AI scan" on they are read now; the list is fetched again after a successful reading.
        const added = Array.isArray(result.added) ? result.added : [];
        const btn = document.getElementById('extractAllBtn');
        if (!added.length || !isAutoExtractEnabled() || !btn) return;
        // The button shows the progress when this reading took it (ownsButton)
        const ownsButton = !btn.disabled;
        const originalContent = btn.innerHTML;
        if (ownsButton) {
            btn.disabled = true;
            btn.style.opacity = '0.7';
        }
        let counts;
        try {
            counts = await poolReadDocuments(added, ownsButton ? function (processed, total) {
                btn.innerHTML = poolReadProgressHtml(processed, total);
            } : null);
        } finally {
            if (ownsButton) {
                btn.innerHTML = originalContent;
                btn.disabled = false;
                btn.style.opacity = '1';
            }
        }
        if (counts.successful > 0) return backgroundFetch();
    }).catch(function () { /* the next page load checks the folder again */ }).then(function () {
        poolBackgroundRefresh = false;
        if (window.poolArrivalRead === folderCheck) window.poolArrivalRead = null;
    });
    window.poolArrivalRead = folderCheck;
    window.sortFiles = sortFiles;



})();



</script>
JS;

#####
	// if ($poolFile) { //#*rm: cannot remove '*': No such file or directory
	//# cp: cannot stat '../..error .... when documents.php loads*//
	// 	$tmp="../".$docFolder."/$db/pulje/$poolFile";
	// 	if (!is_dir("../temp/$db/pulje")) mkdir("../temp/$db/pulje");
	// 	system("cd ../temp/$db/pulje\nrm *\ncp $tmp .\n");
	// } else {
	// 	$ccalert= __line__." ".findtekst('1416|Ingen bilag i puljen', $sprog_id);
	// 	print "<BODY onLoad=\"javascript:alert('$ccalert')\">\n";
	// 	$tmp="documents.php?$params";
	// 	print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">\n";
	// 	exit;
	// }
	if ($poolFile) {
		$tmp = "../" . $docFolder . "/$db/pulje/$poolFile";

		if (!is_dir("../temp/$db/pulje")) {
			mkdir("../temp/$db/pulje", 0777, true);
		}

		// Remove all files safely (ignore error if empty)
		system("cd ../temp/$db/pulje && rm -f -- *");

		// Copy file only if it exists
		if (file_exists($tmp)) {
			system("cp " . escapeshellarg($tmp) . " .");
		} 
	}

	// Fixed bottom section in left panel (must be inside leftPanel, before rightPanel)
	global $params, $showDoc, $sprog_id;
	if (!isset($showDoc)) $showDoc = '';
	$uploadParams = $params . "&openPool=1&poolFile=$poolFile&docFolder=" . urlencode($docFolder);
	
	print "<div id='fixedCell' style='width: 100%;'>";
	print "<div id='contentWrapper'>";
	
	// Get button colors for fixedBottom
	if (!isset($buttonColor)) {
		$qtxt = "select var_value from settings where var_name = 'buttonColor' and var_grp = 'colors' and user_id = '$bruger_id'";
		if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			$buttonColor = $r['var_value'];
		} else {
			$buttonColor = '#114691';
		}
	}
	if (!isset($buttonTxtColor)) {
		$qtxt = "select var_value from settings where var_name = 'buttonTxtColor' and var_grp = 'colors' and user_id = '$bruger_id'";
		if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			$buttonTxtColor = $r['var_value'];
		} else {
			$buttonTxtColor = '#ffffff';
		}
	}
	
	// Close the gennemse form before the upload form (forms cannot be nested)
	print "</form>";
	
	print "<div id='fixedBottom' style='position: relative; width: 100%; padding: 12px 5px 0 0; box-sizing: border-box; z-index: 1000;'>";
	
	// Toggle header for upload section
	print "<div id='uploadToggleHeader' onclick='toggleUploadSection()' style='display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; background-color: $buttonColor; color: $buttonTxtColor; border-radius: 8px 8px 0 0; cursor: pointer; user-select: none;'>";
	print "<span style='font-weight: 600; font-size: 13px; flex-shrink: 0;'><span style='margin-right: 6px;'>$svgUpload</span>".findtekst(1414, $sprog_id)."</span>";
	print "<span id='uploadToggleIcon' style='transition: transform 0.3s; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;'><svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round' width='28' height='28'><polyline points='6 9 12 15 18 9'></polyline></svg></span>";
	print "<span style='font-size: 11px; opacity: 0.85; text-align: right; line-height: 1.4; flex-shrink: 0;'>";
	print "<span style='display: block; font-weight: 400;'>".findtekst('2591|Bilag kan sendes til', $sprog_id)."</span>";
	print "<a href='mailto:bilag_".$db."@".$_SERVER['SERVER_NAME']."' onclick='event.stopPropagation();' style='color: $buttonTxtColor; text-decoration: underline; font-weight: 600; word-break: break-all;'>bilag_".$db."@".$_SERVER['SERVER_NAME']."</a>";
	print "</span>";
	print "</div>";

	// Collapsible upload content
	print "<div id='uploadContent' style='overflow: hidden; transition: max-height 0.3s ease, opacity 0.3s ease; background-color: #e0e0e0; border-radius: 0 0 8px 8px;'>";
	print "<div style='padding: 12px;'>";
	
	// Unified upload zone (click to select or drag and drop)
	print "<input id='fileUploadInput' type='file' name='uploadedFile[]' accept='.pdf,.jpg,.jpeg,.png,.xml' multiple style='display:none'>";
	print "<div id='dropZone' ondrop='handleDrop(event)' ondragover='handleDragOver(event)' onclick='document.getElementById(\"fileUploadInput\").click()' style='width: 100%; border: 2px dashed #bbb; border-radius: 10px; padding: 90px 16px; background-color: #f8f8f8; cursor: pointer; transition: all 0.3s ease; box-sizing: border-box; display: flex; align-items: center; justify-content: center; margin-bottom: 12px;'>";
	print "<div id='dropText' style='display: flex; flex-direction: column; align-items: center; gap: 8px; pointer-events: none; text-align: center;'>";
	print "<svg viewBox='0 0 24 24' fill='none' stroke='#7ab3d4' stroke-width='1.5' width='44' height='44'><path d='M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z'/><polyline points='14 2 14 8 20 8'/><line x1='16' y1='13' x2='8' y2='13'/><line x1='16' y1='17' x2='8' y2='17'/></svg>";
	print "<span style='font-size: 13px; font-weight: 600; color: #444;'>".findtekst('2593|Træk og slip PDF-fil her', $sprog_id)."</span>";
	print "<span style='font-size: 11px; color: #aaa;'>".lcfirst(findtekst('3326|Eller', $sprog_id))."</span>";
	print "<button type='button' onclick='event.stopPropagation(); document.getElementById(\"fileUploadInput\").click();' style='margin-top: 2px; padding: 6px 18px; background: #fff; border: 1px solid #ccc; border-radius: 6px; font-size: 12px; color: #555; cursor: pointer; pointer-events: auto; transition: border-color 0.2s, color 0.2s;' onmouseover='this.style.borderColor=\"#999\"; this.style.color=\"#333\";' onmouseout='this.style.borderColor=\"#ccc\"; this.style.color=\"#555\";'>".findtekst('3325|Vælg fra enhed', $sprog_id)."</button>";
	print "</div>";
	print "</div>";
	
	// Combined upload JavaScript (drag and drop + click to select)
	print "<script>
	function handleDragOver(e) {
		e.preventDefault();
		e.stopPropagation();
		var dropZone = document.getElementById('dropZone');
		if (dropZone) {
			dropZone.style.backgroundColor = '#f0f0f0';
			dropZone.style.borderColor = '#7ab3d4';
			dropZone.style.transform = 'scale(1.02)';
		}
	}

	function handleDrop(e) {
		e.preventDefault();
		e.stopPropagation();
		var dropZone = document.getElementById('dropZone');
		if (dropZone) {
			dropZone.style.backgroundColor = '#f8f8f8';
			dropZone.style.borderColor = '#bbb';
			dropZone.style.transform = 'scale(1)';
		}
		var files = e.dataTransfer.files;
		if (!files || files.length === 0) return;
		uploadFiles(Array.from(files));
	}

	function uploadFiles(files) {
		var allowedExtensions = ['.pdf', '.jpg', '.jpeg', '.png', '.xml'];
		var validFiles = [];
		for (var i = 0; i < files.length; i++) {
			var fileName = files[i].name.toLowerCase();
			var isAllowed = allowedExtensions.some(function(ext) { return fileName.endsWith(ext); });
			if (isAllowed) {
				validFiles.push(files[i]);
			} else {
				alert(files[i].name + ': ' + '".addslashes(findtekst('3327|Filtypen er ikke tilladt. Vælg kun PDF eller billedfiler (jpg, png).', $sprog_id))."');
			}
		}
		if (validFiles.length === 0) return;

		var dropZone = document.getElementById('dropZone');
		var dropText = document.getElementById('dropText');
		var originalDropText = dropText ? dropText.innerHTML : '';
		var totalFiles = validFiles.length;
		var uploadedCount = 0;
		var failedCount = 0;
		var duplicateMessages = [];
		var lastUploadedFilename = null;

		if (dropZone) { dropZone.style.pointerEvents = 'none'; dropZone.style.opacity = '0.7'; }

		function updateProgress() {
			if (dropText) {
				dropText.innerHTML = '<svg class=\"icon-svg icon-spin\" style=\"margin-right: 6px;\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><line x1=\"12\" y1=\"2\" x2=\"12\" y2=\"6\"></line><line x1=\"12\" y1=\"18\" x2=\"12\" y2=\"22\"></line><line x1=\"4.93\" y1=\"4.93\" x2=\"7.76\" y2=\"7.76\"></line><line x1=\"16.24\" y1=\"16.24\" x2=\"19.07\" y2=\"19.07\"></line><line x1=\"2\" y1=\"12\" x2=\"6\" y2=\"12\"></line><line x1=\"18\" y1=\"12\" x2=\"22\" y2=\"12\"></line><line x1=\"4.93\" y1=\"19.07\" x2=\"7.76\" y2=\"16.24\"></line><line x1=\"16.24\" y1=\"7.76\" x2=\"19.07\" y2=\"4.93\"></line></svg> ".addslashes(findtekst('3328|Uploader', $sprog_id))." ' + (uploadedCount + failedCount + duplicateMessages.length + 1) + ' ".addslashes(lcfirst(findtekst('2767|Af', $sprog_id)))." ' + totalFiles + '...';
			}
		}

		updateProgress();

		var currentPath = window.location.pathname;
		var uploadUrl = currentPath.indexOf('/includes/') !== -1 ? 'documents.php' : '../includes/documents.php';

		function uploadFile(index) {
			if (index >= validFiles.length) {
				if (dropZone) { dropZone.style.pointerEvents = ''; dropZone.style.opacity = '1'; }
				if (dropText) dropText.innerHTML = originalDropText;
				var fileInput = document.getElementById('fileUploadInput');
				if (fileInput) fileInput.value = '';

				var message = '✓ ".addslashes(findtekst('3329|Upload færdig', $sprog_id))."!\\n';
				message += uploadedCount + ' ".addslashes(lcfirst(findtekst('3330|Fil(er) uploadet', $sprog_id)))."';
				if (failedCount > 0) message += '\\n' + failedCount + ' ".addslashes(lcfirst(findtekst('3331|Fil(er) fejlet', $sprog_id)))."';
				if (duplicateMessages.length > 0) message += '\\n' + duplicateMessages.join('\\n');
				alert(message);

				savePoolListView();
				if (lastUploadedFilename) {
					var currentUrl = new URL(window.location.href);
					currentUrl.searchParams.set('poolFile', lastUploadedFilename);
					currentUrl.searchParams.set('openPool', '1');
					window.location.href = currentUrl.toString();
				} else {
					window.location.reload();
				}
				return;
			}

			var file = validFiles[index];
			updateProgress();
			console.time('[Upload] File ' + (index+1) + ' (' + file.name + ') total');
			console.log('[Upload] File ' + (index+1) + '/' + totalFiles + ': ' + file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)');

			var formData = new FormData();
			formData.append('uploadedFile', file);
			formData.append('openPool', '1');

			if (typeof clipVariables !== 'undefined') {
				for (var key in clipVariables) {
					if (clipVariables.hasOwnProperty(key)) {
						formData.append(key, clipVariables[key]);
					}
				}
			}

			console.time('[Upload] File ' + (index+1) + ' upload request');
			fetch(uploadUrl, { method: 'POST', body: formData })
			.then(function(response) {
				console.timeEnd('[Upload] File ' + (index+1) + ' upload request');
				return response.text().then(function(text) {
					try {
						return JSON.parse(text);
					} catch(e) {
						if (text.indexOf('\"success\":true') !== -1) {
							var filenameMatch = text.match(/\"filename\"\\s*:\\s*\"([^\"]+)\"/);
							return { success: true, filename: filenameMatch ? filenameMatch[1] : file.name, message: 'File uploaded successfully' };
						}
						throw new Error('Invalid response from server');
					}
				});
			})
			.then(async function(data) {
				if (data && data.success) {
					if (isAutoExtractEnabled()) {
						const extracted = data.extracted;
						if (extracted) {
							const svData = new FormData();
							svData.append('action', 'save');
							svData.append('poolFile', data.filename);
							svData.append('db', '$db');
							svData.append('docFolder', '$docFolder');
							if (extracted.amount) svData.append('newAmount', extracted.amount);
							if (extracted.date) svData.append('newDate', extracted.date);
							if (extracted.vendor) svData.append('newSubject', extracted.vendor);
							if (extracted.invoiceNumber) svData.append('newInvoiceNumber', extracted.invoiceNumber);
							if (extracted.description) svData.append('newDescription', extracted.description);
							if (extracted.currency) svData.append('newCurrency', extracted.currency);
							appendVendorIdentity(svData, extracted);
							console.time('[Upload] File ' + (index+1) + ' save extracted data');
							const saveResponse = await fetch('docsIncludes/extractInvoiceHandler.php', { method: 'POST', body: svData });
							console.timeEnd('[Upload] File ' + (index+1) + ' save extracted data');
							if (!saveResponse.ok) throw new Error('Metadata save failed (' + saveResponse.status + ')');
							const saveResult = await saveResponse.json();
							if (!saveResult.success) throw new Error(saveResult.error || 'Metadata save failed');
						} else {
							console.error('[Upload] File ' + (index+1) + ' automatic extraction returned no result; skipping save');
						}
					} else {
						console.log('[Upload] File ' + (index+1) + ' auto-extract disabled, skipping');
					}
					uploadedCount++;
					lastUploadedFilename = data.filename;
				} else if (data && data.duplicate) {
					duplicateMessages.push(data.message || (file.name + ': ' + data.existing));
				} else {
					failedCount++;
					console.error('Upload failed for ' + file.name + ':', data && data.message ? data.message : 'Unknown error');
				}
				console.timeEnd('[Upload] File ' + (index+1) + ' (' + file.name + ') total');
				uploadFile(index + 1);
			})
			.catch(function(error) {
				failedCount++;
				console.timeEnd('[Upload] File ' + (index+1) + ' (' + file.name + ') total');
				console.error('Upload error for ' + file.name + ':', error);
				uploadFile(index + 1);
			});
		}

		uploadFile(0);
	}

	document.addEventListener('DOMContentLoaded', function() {
		var fileInput = document.getElementById('fileUploadInput');
		if (fileInput) {
			fileInput.addEventListener('change', function() {
				if (this.files && this.files.length > 0) {
					uploadFiles(Array.from(this.files));
				}
			});
		}
	});
	</script>";

	// Add "Link bilag fra anden linje" button for kassekladde
	if ($source == 'kassekladde') {
		$linkUrl = "../includes/documents.php?linkBilag=1&kladde_id=" . urlencode($kladde_id) . "&bilag=" . urlencode($bilag) . "&fokus=" . urlencode($fokus) . "&sourceId=" . urlencode($sourceId) . "&source=" . urlencode($source);
		print "<div style='margin-top: 14px;'>";
		print "<a href='$linkUrl' style='display: block; width: 100%; padding: 10px; background-color: #6c757d; color: white; text-decoration: none; border-radius: 8px; font-size: 12px; font-weight: 600; text-align: center; box-sizing: border-box; transition: all 0.2s;' onmouseover='this.style.backgroundColor=\"#5a6268\"' onmouseout='this.style.backgroundColor=\"#6c757d\"'>";
		print "<span style='margin-right: 4px;'>$svgLink</span> ".findtekst('3332|Link bilag fra anden linje', $sprog_id);
		print "</a>";
		print "</div>";
	}
	
	print "</div>"; // inner padding wrapper
	// Close uploadContent div
	print "</div>"; // uploadContent

	// Add JavaScript variables for drag and drop and toggle function
	print "<script>
	var clipVariables = {
		sourceId: " . (int)$sourceId . ",
		kladde_id: " . (int)$kladde_id . ",
		bilag: " . (int)$bilag . ",
		fokus: '$fokus',
		source: '$source',
		openPool: 1
	};
	
	// Toggle upload section visibility
	window.toggleUploadSection = function() {
		const content = document.getElementById('uploadContent');
		const icon = document.getElementById('uploadToggleIcon');
		const isHidden = localStorage.getItem('docPoolUploadHidden') === 'true';

		if (isHidden) {
			// Show
			content.style.maxHeight = content.scrollHeight + 'px';
			content.style.opacity = '1';
			if (icon) icon.style.transform = 'rotate(0deg)'; // pointing down when open
			localStorage.setItem('docPoolUploadHidden', 'false');
			// After animation, set to auto for dynamic content
			setTimeout(function() {
				content.style.maxHeight = 'none';
			}, 300);
		} else {
			// Hide
			content.style.maxHeight = content.scrollHeight + 'px';
			setTimeout(function() {
				content.style.maxHeight = '0';
			}, 10);
			content.style.opacity = '0';
			if (icon) icon.style.transform = 'rotate(180deg)'; // pointing up when closed
			localStorage.setItem('docPoolUploadHidden', 'true');
		}
	};

	// Initialize upload section state on page load
	document.addEventListener('DOMContentLoaded', function() {
		const content = document.getElementById('uploadContent');
		const icon = document.getElementById('uploadToggleIcon');
		const isHidden = localStorage.getItem('docPoolUploadHidden') === 'true';

		if (isHidden && content && icon) {
			content.style.maxHeight = '0';
			content.style.opacity = '0';
			icon.style.transform = 'rotate(180deg)'; // pointing up when closed
		} else if (content) {
			content.style.maxHeight = 'none';
			content.style.opacity = '1';
			if (icon) icon.style.transform = 'rotate(0deg)';
		}
	});
	</script>";
	
	print "</div>"; // fixedBottom
	print "</div>"; // contentWrapper
	print "</div>"; // fixedCell
	print "</div>"; // Close leftPanel
	
	print "<div id='resizer'></div>"; // Resizer divider

	// Right panel for document viewer
	print "<div id='rightPanel' style='flex: 1; min-width: 200px; height: 100%; display: flex; flex-direction: column;'>";
	print "<div id='documentViewer' style='flex: 1; width: 100%; height: 100%; display: flex; align-items: center; justify-content: center;'>";
	$docWindowUrl = ''; // docFile.php URL of the shown document, for "Åbn i nyt vindue"
	$corrected = 0;
	if ($poolFile && (!is_string($poolFile) || poolFileName($poolFile) !== $poolFile || str_contains($poolFile, "\0"))) {
		docAccessDeny();
	}
	$ext = pathinfo($poolFile, PATHINFO_EXTENSION);
	$fullName = "$docFolder/$db/pulje/$poolFile";
	if ($poolFile && is_file($fullName) && docAccessCanonicalPath("$poolTenantRoot/pulje", $fullName) === null) {
		docAccessDeny();
	}
	
	// Skip processing if poolFile is empty or points to a directory
	if (empty($poolFile) || is_dir($fullName)) {
		// Log and skip - this is not a valid file
		if (!empty($poolFile) && is_dir($fullName)) {
			docPoolLog("Skipping directory in poolFile: $fullName");
		}
		$poolFile = '';
		$fullName = ''; // Clear fullName to prevent further processing
	}
	
#	cho __line__." $fullName<br>";
	$descFile = $newName = str_replace($ext,'.desc',$fullName);
	if (strpos($fullName,'æ')) {
		$newName = str_replace('æ','ae',$fullName);
		$poolFile = str_replace('æ','ae',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
	if (strpos($fullName,'ø')) {
		$newName = str_replace('ø','oe',$fullName);
		$poolFile = str_replace('ø','oe',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
	if (strpos($fullName,'å')) {
		$newName = str_replace('å','aa',$fullName);
		$poolFile = str_replace('å','aa',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}

	if (strpos($fullName,'Æ')) {
		$newName = str_replace('Æ','AE',$fullName);
		$poolFile = str_replace('Æ','AE',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
	if (strpos($fullName,'Ø')) {
		$newName = str_replace('Ø','OE',$fullName);
		$poolFile = str_replace('Ø','OE',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
	if (strpos($fullName,'Å')) {
		$newName = str_replace('Å','AA',$fullName);
		$poolFile = str_replace('Å','AA',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
/*
	if (strpos($fullName,'(')) {
		$newName = str_replace('(','_',$fullName);
		$poolFile = str_replace('(','_',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
	if (strpos($fullName,')')) {
		$newName = str_replace(')','_',$fullName);
		$poolFile = str_replace(')','_',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
*/
	if (strpos($fullName,'?')) {
		$newName = str_replace('?','_',$fullName);
		$poolFile = str_replace('ø','oe',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		$fullName = $newName ;
		$corrected = 1;
	}
	if (!$ext && $poolFile && file_exists($fullName) && is_file($fullName)) {
		$fileType = strtolower(file_get_contents($fullName, FALSE, NULL, 0, 4));
		if ($fileType == '%pdf') $newName = $fullName.'.pdf';
		else $newName = $fullName;
		$newName = str_replace('ø','oe',$newName);
		$poolFile = str_replace('ø','oe',$poolFile);
		exec("mv \"$fullName\" \"$newName\"\n");
		if (file_exists($newName) && $newName != $fullName) {
			$fullName = $newName ;
			if ($fileType == '%pdf') $poolFile = $poolFile.'.pdf';
			$corrected = 1;
		} else $corrected = 0;
	}
	if (strtolower($ext) != 'pdf') {
		$choices = array('bmp','jpg','jpeg','png','tif','tiff');
#		$tmp=str_replace($fullName);
		if (in_array(strtolower($ext),$choices)) {
			$fs = filesize($fullName);
			if ($fs > 500000) {
				$reduce = round (50000000 / $fs, 0);
				exec("$exec_path/mogrify -resize $reduce% $fullName");
			}
			$newName =  str_replace($ext,'pdf',$fullName);
			$tmp = str_replace($ext,'pdf',$poolFile);
			if (file_exists("$docFolder/$db/pulje/$tmp")) $poolFile = $tmp;
			exec("$exec_path/convert $fullName $newName");
			if (file_exists($newName))  {
				if (filesize($newName) > 10) {
					unlink($fullName);
					$fullName = $newName;
					$corrected = 1;
				} else {
					unlink($newName);
					$corrected = 0;
				}
			}
		}
	}
	// Check that we have a poolFile first!
	if (!empty($poolFile) && !file_exists($fullName) && file_exists("$docFolder/$db/pulje/$poolFile")) {
		$checkPath = "$docFolder/$db/pulje/$poolFile";
		if (!is_dir($checkPath)) {
			$fullName = $checkPath;
			$corrected = '0';
		} else {
			// It was a directory, so don't use it
			$poolFile = '';
			$fullName = '';
		}
	}
#	if ($bruger_id == '-1') {
#		echo $corrected;
#		exit;
#	}
	if ($corrected == '1') {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/documents.php?$params&openPool=1&poolFile=$poolFile\">";
	}
	if ($poolFile) {
		$poolPreviewSource = docAccessCanonicalPath("$poolTenantRoot/pulje", $fullName);
		if ($poolPreviewSource === null) {
			print docFileMissingBox(basename($fullName), $sprog_id);
			$poolFile = '';
		} else {
			perm_enforce_request(docFilePermissionKey('doc', 'pulje/' . $poolFile), 'read', true, null);
		}
	}
	if ($poolFile) {
		$poolFileExt = strtolower(pathinfo($poolFile, PATHINFO_EXTENSION));
		
		if ($poolFileExt === 'xml') {
			// XML file: convert to human-readable HTML via EasyUBL API
			$xmlContent = file_get_contents($fullName);
			if ($xmlContent !== false) {
				$base64Xml = base64_encode($xmlContent);
				// Get the API key from settings
				$apiKeyQuery = db_select("SELECT var_value FROM settings WHERE var_name = 'apiKey' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__, true);
				$apiKeyRow = db_fetch_array($apiKeyQuery);
				$easyUblApiKey = $apiKeyRow ? $apiKeyRow['var_value'] : '';
				// SD-718: rendered once and reused, as showDoc.php already does; a newer XML file is rendered again
				$htmlTempFile = "../temp/$db/xml_preview_" . md5($poolPreviewSource) . ".html";
				if (is_link($htmlTempFile)) {
					docAccessDeny();
				}
				$xmlCached = is_file($htmlTempFile) && filesize($htmlTempFile) > 0 && filemtime($htmlTempFile) >= filemtime($fullName);
				if ($xmlCached && docFileRegisterPreview($db, $poolTenantRoot, $poolPreviewSource, $htmlTempFile)) {
					$docWindowUrl = docFileUrl($htmlTempFile, $docFolder, $db);
					$htmlTempUrl = htmlspecialchars($docWindowUrl, ENT_QUOTES);
					print "<iframe style=\"width:100%;height:100%;border:none;overflow:hidden;\" src=\"$htmlTempUrl\" frameborder=\"0\">";
					print "</iframe>";
				} elseif ($easyUblApiKey) {
					$postData = json_encode([
						"language" => "",
						"base64EncodedDocumentXml" => $base64Xml
					]);
					
					$ch = curl_init();
					curl_setopt($ch, CURLOPT_URL, 'https://easyubl.net/api/HumanReadable/HTMLDocument');
					curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
					curl_setopt($ch, CURLOPT_POST, 1);
					curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
					curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", "Authorization: " . $easyUblApiKey));
					curl_setopt($ch, CURLOPT_TIMEOUT, 30);
					
					$htmlResult = curl_exec($ch);
					$curlError = curl_error($ch);
					curl_close($ch);
					
					if ($htmlResult && !$curlError) {
						// Save the HTML to a temp file for display in iframe
						file_put_contents($htmlTempFile, $htmlResult);
						if (!docFileRegisterPreview($db, $poolTenantRoot, $poolPreviewSource, $htmlTempFile)) {
							docAccessDeny();
						}
						$docWindowUrl = docFileUrl($htmlTempFile, $docFolder, $db);
						$htmlTempUrl = htmlspecialchars($docWindowUrl, ENT_QUOTES);
						print "<iframe style=\"width:100%;height:100%;border:none;overflow:hidden;\" src=\"$htmlTempUrl\" frameborder=\"0\">";
						print "</iframe>";
					} else {
						docPoolLog("XML to HTML conversion failed for $poolFile: $curlError");
						print "<div style='padding: 20px; font-family: Arial, sans-serif;'>";
						print "<h3 style='color: #dc3545;'>".findtekst('3333|Kunne ikke konvertere XML-dokument', $sprog_id)."</h3>";
						print "<p>" . htmlspecialchars($curlError ?: $txt38) . "</p>";
						print "<p>".findtekst('3334|Filen', $sprog_id).": " . htmlspecialchars($poolFile) . "</p>";
						print "</div>";
					}
				} else {
					// No API key - show raw XML in a styled container
					print "<div style='padding: 20px; font-family: Arial, sans-serif;'>";
					print "<h3 style='color: #856404;'>".findtekst('3279|XML-dokument', $sprog_id)." (".lcfirst(findtekst('3336|Rå visning', $sprog_id)).")</h3>"; #XML-dokument (rå visning)
					print "<p style='color: #856404;'>EasyUBL".findtekst('3337|API-nøgle mangler', $sprog_id).". ".ucfirst(findtekst('1702|kontakt Saldi på telefon 4690 2208', $sprog_id))."</p>"; #EasyUBL API-nøgle mangler. Kontakt Saldi på telefon 4690 2208
					print "<pre style='background: #f8f9fa; padding: 15px; border-radius: 6px; overflow: auto; max-height: 90%; font-size: 12px;'>" . htmlspecialchars($xmlContent) . "</pre>";
					print "</div>";
				}
			} else {
				print "<div style='padding: 20px; font-family: Arial, sans-serif;'>";
				print "<h3 style='color: #dc3545;'>".findtekst('3335|Kunne ikke læse XML-filen', $sprog_id)."</h3>";
				print "<p>".findtekst('3334|Filen', $sprog_id).": " . htmlspecialchars($poolFile) . "</p>";
				print "</div>";
			}
		} else {
			// PDF or other file: display in iframe as before
			if ($google_docs) $src="http://docs.google.com/viewer?url=$fullName&embedded=true";
			else $src=$tmp;
			
			$docWindowUrl = docFileUrl($fullName, $docFolder, $db);
			$fullNameUrl = htmlspecialchars($docWindowUrl, ENT_QUOTES);
			print "<iframe style=\"width:100%;height:100%;border:none;overflow:hidden;\" src=\"$fullNameUrl#pagemode=none\" frameborder=\"0\">";
			print "</iframe>";
		}
	}
	print "</div>"; // documentViewer

	// "Åbn i nyt vindue": the document moves to docWindow.php in the shared 'saldiBilag' window (also used by
	// the journal), which follows the selection over a BroadcastChannel; meanwhile the viewer here collapses
	$docWindowParams = array();
	if ($docWindowUrl) parse_str((string)parse_url($docWindowUrl, PHP_URL_QUERY), $docWindowParams);
	$docWindowDoc = null;
	if (isset($docWindowParams['k'], $docWindowParams['f'])) {
		$docWindowDoc = array('k' => $docWindowParams['k'], 'f' => $docWindowParams['f']);
		print "<div id='docViewerBar'>";
		print "<button type='button' id='docWindowBtn' onclick='openDocWindow()' style='background-color: $buttonColor; color: $buttonTxtColor;'>";
		print findtekst('5284|Åbn i nyt vindue', $sprog_id)."</button>";
		print "</div>";
	}
	$docWindowJson = json_encode($docWindowDoc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	print "<script>
	(function () {
		var current = $docWindowJson;
		var main = document.getElementById('docPoolMain');
		var hintKey = 'saldiDocWindowOpen';
		var confirmTimer = null;

		function setDetached(on) {
			if (!main) return;
			main.classList.toggle('docWindowDetached', on);
			try { if (on) localStorage.setItem(hintKey, '1'); else localStorage.removeItem(hintKey); } catch (e) {}
			if (typeof updateFixedDiv === 'function') updateFixedDiv();
		}

		// Opens the document window with 'popup=yes' only: the browser sizes and places it itself. Giving width/height/left/top
		// misplaced it in Firefox, Chrome and Brave (mixed-scale screens, no usable screen positions in Firefox/Brave)
		window.openDocWindow = function () {
			if (!current) return;
			var url = '../includes/docsIncludes/docWindow.php?k=' + encodeURIComponent(current.k) + '&f=' + encodeURIComponent(current.f);
			var features = 'popup=yes';
			var docWindow = window.open(url, 'saldiBilag', features);
			if (docWindow) docWindow.focus();
		};

		if (!('BroadcastChannel' in window)) return;
		// The pool's in-place switch runs this script again: only the newest copy answers, with the current document
		if (window.poolDocWindowChannel) window.poolDocWindowChannel.close();
		var channel = window.poolDocWindowChannel = new BroadcastChannel('saldiDocWindow');
		channel.onmessage = function (event) {
			var message = event.data || {};
			var type = message.type;
			if (type === 'open') { clearTimeout(confirmTimer); setDetached(true); }
			// A reloaded or restored window still shows the document it had then
			if (type === 'open' && message.restored && current) channel.postMessage({ type: 'show', k: current.k, f: current.f });
			if (type === 'closed') setDetached(false);
		};
		// The window was open when the pool last loaded: collapse at once, and restore if it does not answer
		var hinted = false;
		try { hinted = localStorage.getItem(hintKey) === '1'; } catch (e) {}
		if (hinted && main) {
			main.classList.add('docWindowDetached');
			confirmTimer = setTimeout(function () { setDetached(false); }, 1000);
		}
		channel.postMessage(current ? { type: 'show', k: current.k, f: current.f } : { type: 'ping' });
	})();
	</script>";
	print "</div>"; // rightPanel
	
	print "</div>"; // docPoolMain
	// Close docPoolContainer div
	print "</div>";

		// Additional dynamic styles for button colors (styles are in docpool.css)
		print "<style>
			#fixedBottom input[type='file']::-webkit-file-upload-button {
				background-color: $buttonColor;
				color: $buttonTxtColor;
			}
			#fixedBottom input[type='submit'] {
				background-color: $buttonColor;
				color: $buttonTxtColor;
				border-color: $buttonColor;
			}
			#fixedBottom .upload-label {
				background-color: $buttonColor;
				color: $buttonTxtColor;
			}
			#fixedBottom .email-section {
				background-color: $buttonColor;
			}
			#fixedBottom .email-section .email-label,
			#fixedBottom .email-section .email-link {
				color: $buttonTxtColor;
			}
			#dropZone {
				border-color: $buttonColor;
			}
			#dropText {
				color: $buttonColor;
			}
		</style>";

		// Script to adjust fixed div width and position
		print "<script>
			const buttonColor = ".json_encode($buttonColor).";
			const buttonTxtColor = ".json_encode($buttonTxtColor).";
			
			function updateFixedDiv() {
				const leftPanel = document.getElementById('leftPanel');
				const fixedCell = document.getElementById('fixedCell');
				const fixedDiv = document.getElementById('fixedBottom');
				const fileListContainer = document.getElementById('fileListContainer');

				if (!fixedDiv || !fileListContainer || !leftPanel || !fixedCell) {
					return;
				}

				setTimeout(function() {
					// The cell's own width: it is the left panel's, less the scrollbar the cell gets when it gives way to the list (SD-719)
					fixedDiv.style.width = '100%';
					
					// No need for padding-bottom since fixedCell is now a normal flex item
				}, 100);
			}

			document.addEventListener('DOMContentLoaded', function() {
				updateFixedDiv();
				
				// Ensure file input is clickable
				const fileInput = document.getElementById('fileUploadInput');
				if (fileInput) {
					fileInput.style.pointerEvents = 'auto';
					fileInput.style.cursor = 'pointer';
				}
				
				// Add hover effect for drop zone
				const dropZone = document.getElementById('dropZone');
				if (dropZone) {
					dropZone.addEventListener('dragover', function(e) {
						e.preventDefault();
						this.style.backgroundColor = '#f0f0f0';
					});
					dropZone.addEventListener('dragleave', function(e) {
						this.style.backgroundColor = '#f8f8f8';
					});
				}
				
				// Resizer functionality - optimized for maximum responsiveness
				function setupResizer() {
					const resizer = document.getElementById('resizer');
					const leftPanel = document.getElementById('leftPanel');
					const rightPanel = document.getElementById('rightPanel');
					const container = document.getElementById('docPoolMain');
					
					if (!resizer || !leftPanel || !rightPanel || !container) {
						return false;
					}
					
					let isResizing = false;
					let startX = 0;
					let startLeftWidth = 0;
					let containerWidth = 0;
					let currentMouseX = 0;
					let rafId = null;
					let moveHandlers = [];
					let endHandlers = [];
					let pointerId = null;
					let pointerTarget = null;
					
					// Mouse move handler - must be defined before handleStart
					const handleMove = function(e) {
						if (!isResizing) return;
						
						e.preventDefault();
						e.stopPropagation();
						
						const clientX = e.clientX !== undefined ? e.clientX : (e.touches?.[0]?.clientX);
						if (clientX !== undefined && clientX !== null && !isNaN(clientX)) {
							currentMouseX = clientX;
						}
					};
					
					// Mouse end handler
					const handleEnd = function(e) {
						if (!isResizing) return;
						
						// Release pointer capture if it was set
						if (pointerTarget && pointerTarget.releasePointerCapture && pointerId !== undefined) {
							try {
								pointerTarget.releasePointerCapture(pointerId);
							} catch(err) {
								// Ignore errors
							}
						}
						
						// Clear pointer tracking
						pointerTarget = null;
						pointerId = null;
						
						isResizing = false;
						document.body.style.cursor = '';
						document.body.style.userSelect = '';
						
						// Cancel animation frame
						if (rafId !== null) {
							cancelAnimationFrame(rafId);
							rafId = null;
						}
						
						// Remove all move and end listeners
						moveHandlers.forEach(({element, event, handler, options}) => {
							element.removeEventListener(event, handler, options);
						});
						endHandlers.forEach(({element, event, handler, options}) => {
							element.removeEventListener(event, handler, options);
						});
						moveHandlers = [];
						endHandlers = [];
						
						// Update fixedBottom after resize
						setTimeout(function() {
							if (typeof updateFixedDiv === 'function') {
								updateFixedDiv();
							}
						}, 50);
					};
					
					// Use both mousedown and pointerdown for maximum compatibility
					const handleStart = function(e) {
						if (isResizing) return; // Prevent double-start
						
						isResizing = true;
						startX = e.clientX || e.touches?.[0]?.clientX;
						currentMouseX = startX;
						
						// Cache initial values
						const rect = container.getBoundingClientRect();
						containerWidth = rect.width;
						startLeftWidth = leftPanel.offsetWidth;
						
						document.body.style.cursor = 'col-resize';
						document.body.style.userSelect = 'none';
						
						e.preventDefault();
						e.stopPropagation();
						
						// Store pointer info for capture/release
						pointerTarget = e.target;
						pointerId = e.pointerId;
						
						// Use pointer capture if available (for better tracking when moving quickly)
						if (pointerTarget && pointerTarget.setPointerCapture && pointerId !== undefined) {
							try {
								pointerTarget.setPointerCapture(pointerId);
							} catch(err) {
								// Pointer capture not supported or failed, continue without it
							}
						}
						
						// Add move listeners dynamically when resizing starts
						const moveOptions = { capture: true, passive: false };
						const moveEvents = [
							{ element: document, event: 'mousemove' },
							{ element: document, event: 'pointermove' },
							{ element: window, event: 'mousemove' },
							{ element: window, event: 'pointermove' },
							{ element: document.body, event: 'mousemove' },
							{ element: document.body, event: 'pointermove' }
						];
						
						moveEvents.forEach(({element, event}) => {
							element.addEventListener(event, handleMove, moveOptions);
							moveHandlers.push({element, event, handler: handleMove, options: moveOptions});
						});
						
						// Handle mouse leaving window - continue tracking last known position
						const handleMouseLeave = function(e) {
							if (!isResizing) return;
							// Don't stop resizing, just continue with last known position
							// The animation frame will continue using currentMouseX
						};
						window.addEventListener('mouseleave', handleMouseLeave, { capture: true });
						moveHandlers.push({element: window, event: 'mouseleave', handler: handleMouseLeave, options: { capture: true }});
						
						// Add end listeners dynamically
						const endOptions = { capture: true };
						const endEvents = [
							{ element: document, event: 'mouseup' },
							{ element: document, event: 'pointerup' },
							{ element: document, event: 'touchend' },
							{ element: window, event: 'mouseup' },
							{ element: window, event: 'pointerup' },
							{ element: window, event: 'touchend' },
							{ element: document.body, event: 'mouseup' },
							{ element: document.body, event: 'pointerup' }
						];
						
						endEvents.forEach(({element, event}) => {
							element.addEventListener(event, handleEnd, endOptions);
							endHandlers.push({element, event, handler: handleEnd, options: endOptions});
						});
						
						// Start animation frame loop
						const updateLoop = function() {
							if (!isResizing) {
								rafId = null;
								return;
							}
							
							const deltaX = currentMouseX - startX;
							const newLeftWidth = startLeftWidth + deltaX;
							
							// Apply min/max constraints
							const minLeftWidth = 200;
							const minRightWidth = 200;
							const maxLeftWidth = containerWidth * 0.8;
							const resizerWidth = 5;
							
							// Constrain left panel width
							const constrainedLeftWidth = Math.max(minLeftWidth, Math.min(maxLeftWidth, newLeftWidth));
							
							// Calculate right width - ensure it meets minimum
							const calculatedRightWidth = containerWidth - constrainedLeftWidth - resizerWidth;
							const constrainedRightWidth = Math.max(minRightWidth, calculatedRightWidth);
							
							// Recalculate left width if right panel hit minimum
							const finalLeftWidth = calculatedRightWidth < minRightWidth 
								? containerWidth - minRightWidth - resizerWidth 
								: constrainedLeftWidth;
							
							// Update panels - use flex-basis for better control
							leftPanel.style.flex = '0 0 ' + finalLeftWidth + 'px';
							rightPanel.style.flex = '1 1 ' + constrainedRightWidth + 'px';
							
							// Continue loop
							rafId = requestAnimationFrame(updateLoop);
						};
						
						rafId = requestAnimationFrame(updateLoop);
					};
					
					resizer.addEventListener('mousedown', handleStart);
					resizer.addEventListener('pointerdown', handleStart);
					
					// Update resizer hover color - buttonColor is available in outer scope
					resizer.addEventListener('mouseenter', function() {
						if (!isResizing) {
							this.style.backgroundColor = buttonColor;
						}
					});
					resizer.addEventListener('mouseleave', function() {
						if (!isResizing) {
							this.style.backgroundColor = '#ddd';
						}
					});
					
					return true;
				}
				
				// Setup resizer - try immediately and retry if needed
				if (!setupResizer()) {
					setTimeout(function() {
						setupResizer();
					}, 100);
				}
			});

			window.addEventListener('load', function () {
				updateFixedDiv(); 
			});

			window.addEventListener('resize', function() {
				updateFixedDiv();  
			});
		</script>";

		##################



	$tmp="../".$dir."/".$descFile.".desc";
	if (file_exists($tmp)) {
		system("cd ../temp/$db/pulje\ncp $tmp .\n");
		$fp=fopen("../temp/$db/pulje/$descFile.desc","r");
		while($linje=trim(fgets($fp))) {
			if (strtolower(substr($linje,0,6))=='bilag:') $bilag=trim(substr($linje,6));
			if (strtolower(substr($linje,0,5))=='dato:') $dato=trim(substr($linje,5));
			if (strtolower(substr($linje,0,12))=='beskrivelse:') $beskrivelse=trim(substr($linje,12));
			if (strtolower(substr($linje,0,6))=='debet:') $debet=trim(substr($linje,6));
			if (strtolower(substr($linje,0,7))=='kredit:') $kredit=trim(substr($linje,7));
			if (strtolower(substr($linje,0,10))=='fakturanr:') $fakturanr=trim(substr($linje,10));
			if (strtolower(substr($linje,0,4))=='sum:') $sum=trim(substr($linje,4));
			if (strtolower(substr($linje,0,4))=='sag:') $sag=trim(substr($linje,4));
			if (strtolower(substr($linje,0,4))=='afd:') $afd=trim(substr($linje,4));
			if (strtolower(substr($linje,0,8))==='projekt:') $projekt=trim(substr($linje,8));
		}
	}
	if ($source == 'kassekladde' && !$bilag && $bilag!='0') {
		$r=db_fetch_array(db_select("select max(bilag) as bilag from kassekladde where kladde_id='$sourceId'",__FILE__ . " linje " . __LINE__));
		$bilag=$r['bilag']+1;
	}
	#####get the corresponding .info content of the pdf file
	if ($fullName) {
		//Check if the fullname exists or already deleted:

			if (!file_exists($fullName)) {
			// Log the issue but DON'T auto-select another file - this was causing wrong .info file operations
			docPoolLog("docPool: Selected file not found: $fullName. Clearing selection to prevent wrong file operations.");
			
			// Clear the selection to prevent operating on wrong file
			// User will need to select a file manually
			$poolFile = '';
			$fullName = null;
			
			// Note: Previously this code would auto-select ANY PDF which caused issues
			// with .info files being deleted for the wrong document
		}

		// Ensure it's a .pdf file
		if (strtolower(pathinfo($fullName, PATHINFO_EXTENSION)) === 'pdf') {
			$baseName = pathinfo($fullName, PATHINFO_FILENAME);
			$directory = dirname($fullName);
			$infoFile = "$directory/$baseName.info";

			if (file_exists($infoFile)) {
				// Check that it's not empty
				if (filesize($infoFile) > 0) {
					$lines = file($infoFile, FILE_IGNORE_NEW_LINES);

					// Default values
					$Subject = $lines[0] ?? '';
					$Account = $lines[1] ?? '';
					$Amount  = $lines[2] ?? '';
					$Date	= $lines[3] ?? '';
					$InvoiceNumber = $lines[4] ?? '';
					$InvoiceDescription = $lines[5] ?? '';
					
				} else {
					$Subject = if_isset($newSubject,NULL);
					$Account = if_isset($newAccount,NULL);
					$Amount  = if_isset($newAmount,NULL);
					$Date	= if_isset($newDate,NULL);
					$InvoiceNumber = if_isset($newInvoiceNumber,NULL);
					$InvoiceDescription = if_isset($newInvoiceDescription,NULL);	

				}
			} 
		} else {
			docPoolLog("Invalid file extension (expected .pdf): $fullName");
		}
	}

	#####################################end .info part
	
	if (!$dato) $dato=date("d-m-Y");
     //#################
print <<<HTML

	<script>

	function updateSubjectFromFilename() {
		const fileInput = document.querySelector('input[name="newFileName"]');
		const subjectInput = document.querySelector('input[name="newSubject"]');

		if (fileInput) {
			// Always strip .pdf from what the user types
			let val = fileInput.value.replace(/\.pdf$/i, '');
			fileInput.value = val;

			if (subjectInput) {
				subjectInput.value = val.trim();
			}
		}
	}

	// On page load: remove .pdf from value (if set by server)
	document.addEventListener('DOMContentLoaded', function () {
		const fileInput = document.querySelector('input[name="newFileName"]');
		const subjectInput = document.querySelector('input[name="newSubject"]');

		if (fileInput) {
			fileInput.value = fileInput.value.replace(/\.pdf$/i, '');
			if (subjectInput) {
				// Don't auto-fill subject on load if it's already set (preserves existing subject)
				if (!subjectInput.value) {
					subjectInput.value = fileInput.value.trim();
				}
			}
		}
	});

	// Before form submit, add .pdf back
	document.querySelector('form')?.addEventListener('submit', function () {
		const fileInput = document.querySelector('input[name="newFileName"]');
		if (fileInput) {
			let val = fileInput.value.trim();
			if (!val.toLowerCase().endsWith('.pdf')) {
				fileInput.value = val + '.pdf';
			}
		}
	});


	function updateFilenameFromSubject() {
		const fileInput = document.querySelector('input[name="newFileName"]');
		const subjectInput = document.querySelector('input[name="newSubject"]');
		if (fileInput && subjectInput) {
			let filename = fileInput.value;
			let extension = "";

			// Extract extension if any
			const lastDot = filename.lastIndexOf(".");
			if (lastDot !== -1) {
				extension = filename.substring(lastDot);
			}
			
			// If extension is missing or not .pdf, ensure it's .pdf (since we work with PDFs)
			if (!extension || extension.toLowerCase() !== '.pdf') {
				extension = '.pdf';
			}

			// Always update filename's basename with the subject's value when subject changes
			// TRIM the subject value to avoid trailing spaces becoming underscores
			fileInput.value = subjectInput.value.trim() + extension;
		}
	}
	</script>



HTML;

			
			$useAlt = false;

			//##################
			print "<div id='activeRowContainer'></div>";
	
	if(!is_numeric($docFocus)) {
	print "<script language=\"javascript\">";
	if($docFocus != "" && $docFocus != "."){
		print "document.gennemse.$docFocus.focus();";
	}
	print "</script>";
	}

	// Script moved to end of file to ensure global scope availability
	$langId = !empty($sprog_id) ? intval($sprog_id) : 1;
	print '<script>
	console.log("Loading docPool scripts...");
	
	window.saldiLanguage = ' . $langId . ';
	window.saldiTranslations = {
		selectAccount: "' . findtekst('586|Vælg', $langId) . ' ' . findtekst('592|Konto', $langId) . '",
		selectDebtor: "' . findtekst('586|Vælg', $langId) . ' ' . findtekst('604|Debitor', $langId) . '",
		selectCreditor: "' . findtekst('586|Vælg', $langId) . ' ' . findtekst('1169|Kreditor', $langId) . '",
		selectDepartment: "' . findtekst('586|Vælg', $langId) . ' ' . findtekst('274|Afdeling', $langId) . '",
		selectCurrency: "' . findtekst('586|Vælg', $langId) . ' ' . findtekst('776|Valuta', $langId) . '",
		selectAmount: "' . findtekst('586|Vælg', $langId) . ' ' . findtekst('934|Beløb', $langId) . '",
		openItems: "' . findtekst('441|Åbne poster', $langId) . '",
		close: "' . findtekst('2172|Luk', $langId) . '",
		search: "' . findtekst('913|Søg', $langId) . '...",
		searchAccount: "' . findtekst('913|Søg', $langId) . ' ' . strtolower(findtekst('43|Kontonr.', $langId)) . ' / ' . strtolower(findtekst('914|Beskrivelse', $langId)) . '...",
		searchInvoice: "' . findtekst('913|Søg', $langId) . ' ' . strtolower(findtekst('643|Faktura', $langId)) . ' / ' . strtolower(findtekst('138|Navn', $langId)) . '...",
		noResults: "' . findtekst('2798|Ingen resultater', $langId) . '",
		code: "' . findtekst('3338|Kode', $langId) . '",
		description: "' . findtekst('914|Beskrivelse', $langId) . '",
		initials: "' . findtekst('647|Initialer', $langId) . '",
		name: "' . findtekst('138|Navn', $langId) . '",
		companyName: "' . findtekst('28|Firmanavn', $langId) . '",
		accountNo: "' . findtekst('43|Kontonr.', $langId) . '",
		invoiceNo: "' . findtekst('643|Faktura', $langId) . '",
		date: "' . findtekst('635|Dato', $langId) . '",
		amount: "' . findtekst('934|Beløb', $langId) . '",
		vat: "' . findtekst('770|Moms', $langId) . '",
		shortcut: "' . findtekst('1191|Genvej', $langId) . '",
		balance: "' . findtekst('1073|Saldo', $langId) . '",
		showing: "' . findtekst('2954|Viser', $langId) . '",
		of: "' . lcfirst(findtekst('2767|Af', $langId)) . '",
		previous: "' . findtekst('2598|Forrige', $langId) . '",
		next: "' . findtekst('1200|Næste', $langId) . '",
		today: "' . findtekst('2773|I dag', $langId) . '",
		week: "' . findtekst('2669|Uge', $langId) . '",
		prefixSearchHint: ' . jsString(array(findtekst('account.lookup.prefix_hint|Søger kun på begyndelsen af kontonr. og navn. Skriv mindst %s tegn for at søge i hele navnet.', $langId))) . ',
		shortSearchHint: ' . jsString(array(findtekst('account.lookup.too_short|Skriv mindst %s tegn for at søge.', $langId))) . ',
		letterOrDigitHint: ' . jsString(array(findtekst('account.lookup.no_letter_or_digit|Skriv et bogstav eller et tal for at søge.', $langId))) . '
	};
	
	document.addEventListener("DOMContentLoaded", function() {
		console.log("docPool DOMContentLoaded");
		if (typeof initAccountAutocomplete === "function") {
			initAccountAutocomplete();
		}
        if (window.jQuery && typeof window.jQuery.fn.datepickerDa === "function") {
            jQuery("#existingEntryDato").datepickerDa();
            jQuery("#newEntryDato").datepickerDa();
        }
	});
    

	</script>';
	?>
	<script>
	    var _insertUrl = "<?php echo $insertDocPath ?>" +
        "?docFolder=" + encodeURIComponent("<?php echo addslashes($_GET['docFolder'] ?? '') ?>") +
        "&poolFile=" + encodeURIComponent("<?php echo addslashes($_GET['poolFile'] ?? '') ?>");

    function _collectRow(rowId) {
        var pfx = 'row_' + rowId + '_';
        function getVal(id) { var el = document.getElementById(id); return el ? el.value : ""; }
        function getCheck(id) { var el = document.getElementById(id); return el ? (el.checked ? "1" : "0") : ""; }
        return {
            bilagsnr:    getVal(pfx + 'Bilag'),
            dato:        getVal(pfx + 'Dato'),
            beskrivelse: getVal(pfx + 'Beskrivelse'),
            debet:       poolAccountValue(pfx, 'Debet'),
            kredit:      poolAccountValue(pfx, 'Kredit'),
            fakturanr:   getVal(pfx + 'Faktura'),
            amount:      getVal(pfx + 'Amount'),
            afd:         getVal(pfx + 'Afd'),
            projekt:     getVal(pfx + 'Projekt'),
            valuta:      getVal(pfx + 'Valuta'),
            momsfri:     getCheck(pfx + 'Momsfri'),
            forfald:     getVal(pfx + 'Forfald'),
            debetvat:    getVal(pfx + 'DebetVat'),
            kreditvat:   getVal(pfx + 'KreditVat'),
        };
    }

    /** Open a document preview without dropping the unsaved new voucher's fields. */
    window.openPoolFile = function(href) {
        // SD-716: nothing typed in the new line, so the document opens with its own data (docPoolSaveNext.js)
        var fresh = typeof window.poolFreshDocumentUrl === 'function' ? window.poolFreshDocumentUrl(href) : null;
        if (fresh) {
            // Still the same journal line: its date and amount are left out of the URL so the document's own data
            // fills the fields, but the list keeps matching against them (else the match groups go and the list jumps)
            if (typeof window.poolSwitch === 'function') window.poolSwitch(fresh, { keepLineContext: true }); else window.location.href = fresh;
            return;
        }
        var url = new URL(href, window.location.href);
        if (document.getElementById('bilagEntry_new')) {
            var values = _collectRow('new');
            Object.keys(values).forEach(function(field) {
                // The page loader uses different names than the Save endpoint.
                var parameter = field === 'bilagsnr' ? 'bilag' : (field === 'amount' ? 'sum' : field);
                url.searchParams.set(parameter, values[field]);
            });
        }
        // SD-719: in place, so the list keeps its loaded pages, scroll, sort and search
        if (typeof window.poolSwitch === 'function') {
            window.poolSwitch(url.href);
            return;
        }
        window.location.href = url.href;
    };

    function _buildFormData(rowId, kladdeId, bilag, includeSourceId) {
        var v = _collectRow(rowId);
        var fd = new FormData();
        fd.append("action", "updateOnly");
        fd.append("ajax", "1");
        fd.append("source", "kassekladde");
        if (includeSourceId && !/^new/.test(String(rowId))) fd.append("sourceId", rowId);
        if (kladdeId) fd.append("kladde_id", kladdeId);
        if (bilag)    fd.append("bilag", bilag);
        // SD-716: a new row "Gem og næste" has already saved (its attach then failed) is that line now, not a new one
        var savedEntry = document.getElementById('bilagEntry_' + rowId);
        if (includeSourceId && !fd.has("sourceId") && savedEntry && savedEntry.dataset.savedLineId) fd.append("sourceId", savedEntry.dataset.savedLineId);
        fd.append("bilagsnr",    v.bilagsnr);
        fd.append("dato",        v.dato);
        fd.append("beskrivelse", v.beskrivelse);
        fd.append("debet",       v.debet);
        fd.append("kredit",      v.kredit);
        fd.append("fakturanr",   v.fakturanr);
        fd.append("sum",         v.amount);
        fd.append("afd",         v.afd);
        fd.append("projekt",     v.projekt);
        fd.append("valuta",      v.valuta);
        fd.append("momsfri",     v.momsfri);
        fd.append("forfald",     v.forfald);
        fd.append("debetvat",    v.debetvat);
        fd.append("kreditvat",   v.kreditvat);
        return fd;
    }

    function _saveRowFetch(rowId, kladdeId, bilag) {
        return fetch(_insertUrl, { method: "POST", body: _buildFormData(rowId, kladdeId, bilag, true) })
            .then(r => r.json())
            .then(data => {
                // A new row is that line once saved, so saving it again ("Gem", "Gem alle" after another row failed) updates it (SD-720)
                var savedEntry = document.getElementById('bilagEntry_' + rowId);
                if (data && data.success && /^new/.test(String(rowId)) && data.sourceId && savedEntry) {
                    savedEntry.dataset.savedLineId = data.sourceId;
                    // Its "attach here" box is that line too: after a save that failed on a later row, attaching the document to it made a second line
                    var savedBox = savedEntry.querySelector(".targetLineCheckbox");
                    if (savedBox) savedBox.value = data.sourceId;
                }
                // An account the journal would refuse: the field is marked, as a missing one is
                if (data && !data.success && Array.isArray(data.fields) && typeof window.poolMarkFields === 'function') window.poolMarkFields(rowId, data.fields);
                return data;
            });
    }

    // "Gem" and "Gem alle" refuse an amount the save can't read; an empty amount or 0 may be saved there. A value usdecimal() can't read ("oops")
    // stopped insertDoc.php half way, and "12,50oops" was stored as 12,50 (SD-720). usdecimal() drops every dot, so a dot is only a thousands
    // separator here (1.234,56): "12.50" was stored as 1250 and "1.2345" as 12345, and a space inside the number ("1 234,56") as 0.
    function _badAmountField(rowIds) {
        for (var i = 0; i < rowIds.length; i++) {
            var field = document.getElementById('row_' + rowIds[i] + '_Amount');
            var value = field ? field.value.trim() : '';
            if (value === '') continue;
            if (!/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$/.test(value)) return field;
        }
        return null;
    }

    /** Refuses the save when a row's amount can't be read: the message, the cursor in that field, and nothing is sent. */
    function _refuseBadAmount(rowIds, bilag) {
        var field = _badAmountField(rowIds);
        if (!field) return false;
        alert('"' + field.value.trim() + '" ' + <?php echo json_encode(findtekst('5090|er ikke et gyldigt beløb - brug komma som decimaltegn, fx 1.234,56 (Bilag nr', $sprog_id), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?> + ' ' + bilag + ')');
        field.focus();
        if (typeof field.select === 'function') field.select();
        return true;
    }

    function saveRow(rowId, kladdeId, bilag) {
        if (_refuseBadAmount([rowId], bilag)) return;
        var entryDiv = document.getElementById('bilagEntry_' + rowId);
        var gemBtn = entryDiv ? entryDiv.querySelector('a[title="<?php echo $txt1.' '.lcfirst($txt14)?>"]') : null;
        if (gemBtn) { gemBtn.innerHTML = '<?php echo $txt49 ?>...'; gemBtn.style.opacity = '0.7'; gemBtn.style.pointerEvents = 'none'; }

        _saveRowFetch(rowId, kladdeId, bilag)
        .then(data => {
            if (data.success) {
                if (rowId === 'new' && data.sourceId) {
                    savePoolListView();
                    var url = new URL(window.location.href);
                    url.searchParams.set("sourceId", data.sourceId);
                    window.location.href = url.href;
                } else {
                    if (gemBtn) {
                        gemBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt50 ?>!";
                        setTimeout(() => {
                            gemBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt1 ?>";
                            gemBtn.style.opacity = "1";
                            gemBtn.style.pointerEvents = "auto";
                        }, 2000);
                    }
                }
            } else {
                alert("<?php echo $txt31 ?>: " + (data.message || "<?php echo $txt38 ?>"));
                if (gemBtn) { gemBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt1 ?>"; gemBtn.style.opacity = "1"; gemBtn.style.pointerEvents = "auto"; }
            }
        })
        .catch(err => {
            console.error(err);
            alert("<?php echo $txt31 ?>");
            if (gemBtn) { gemBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt1 ?>"; gemBtn.style.opacity = "1"; gemBtn.style.pointerEvents = "auto"; }
        });
    }
    window.saveRow = saveRow;
    window.saveEntry = function() { console.warn("saveEntry: use saveRow instead"); };

    function saveAllRows() {
        var kladdeId = <?php echo !empty($currentKladdeId) ? (int)$currentKladdeId : '0' ?>;
        var bilag    = <?php echo isset($intBilag) ? (int)$intBilag : '0' ?>;
        var entries  = document.querySelectorAll('.kassebilag-entry');
        var rowIds = Array.from(entries).map(el => el.id.replace('bilagEntry_', ''));
        if (_refuseBadAmount(rowIds, bilag)) return;
        var gemAlleBtn = document.getElementById('gemAlleBtn');
        if (gemAlleBtn) { gemAlleBtn.innerHTML = '<?php echo $txt49 ?>...'; gemAlleBtn.style.opacity = '0.7'; gemAlleBtn.style.pointerEvents = 'none'; }

        // One after another in the order shown, so new lines get their pos in that order (SD-720)
        var results = [];
        rowIds.reduce((chain, id) => chain.then(() => _saveRowFetch(id, kladdeId, bilag).then(d => { results.push(d); })), Promise.resolve())
        .then(() => {
            var failed = results.find(d => !d.success);
            var newSourceId = null;
            results.forEach((d, i) => {
                if (/^new/.test(rowIds[i]) && d.success && d.sourceId && !newSourceId) newSourceId = d.sourceId;
            });
            if (failed) {
                alert("<?php echo $txt31 ?>: " + (failed.message || "<?php echo $txt38 ?>"));
                if (gemAlleBtn) { gemAlleBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt72 ?>"; gemAlleBtn.style.opacity = "1"; gemAlleBtn.style.pointerEvents = "auto"; }
            } else if (newSourceId && !(window.poolSplit && window.poolSplit.active())) {
                savePoolListView();
                var url = new URL(window.location.href);
                url.searchParams.set("sourceId", newSourceId);
                window.location.href = url.href;
            } else {
                // A split bilag stays on the page: reloaded as its first line, the other rows were folded away and only
                // that line got the document. The new rows are their lines now (savedLineId) and are ticked for it; a line that was
                // already there keeps its box as the user left it.
                if (newSourceId) {
                    entries.forEach(function(entry, i) {
                        var box = entry.querySelector('.targetLineCheckbox');
                        if (box && /^new/.test(rowIds[i]) && results[i] && results[i].success && results[i].sourceId) {
                            box.value = results[i].sourceId;
                            box.checked = true;
                        }
                    });
                }
                if (gemAlleBtn) {
                    gemAlleBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt73 ?>";
                    setTimeout(() => {
                        gemAlleBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt72 ?>";
                        gemAlleBtn.style.opacity = "1";
                        gemAlleBtn.style.pointerEvents = "auto";
                    }, 2000);
                }
            }
        })
        .catch(err => {
            console.error(err);
            alert("<?php echo $txt31 ?>");
            if (gemAlleBtn) { gemAlleBtn.innerHTML = "<?php echo addslashes($svgSave) ?>" + "&nbsp;<?php echo $txt72 ?>"; gemAlleBtn.style.opacity = "1"; gemAlleBtn.style.pointerEvents = "auto"; }
        });
    }
    window.saveAllRows = saveAllRows;

    function duplicateRow(rowId, kladdeId, bilag) {
        var entryDiv = document.getElementById('bilagEntry_' + rowId);
        var dupBtn = entryDiv ? entryDiv.querySelector('a[title="<?php echo $txt74 ?>"]') : null;
        if (dupBtn) { dupBtn.innerHTML = '<?php echo $txt51 ?>...'; dupBtn.style.opacity = '0.7'; dupBtn.style.pointerEvents = 'none'; }

        fetch(_insertUrl, { method: "POST", body: _buildFormData(rowId, kladdeId, bilag, false) })
        .then(r => r.json())
        .then(data => {
            if (data.success && data.sourceId) {
                savePoolListView();
                var url = new URL(window.location.href);
                url.searchParams.set("sourceId", data.sourceId);
                window.location.href = url.href;
            } else {
                alert("<?php echo $txt52 ?>: " + (data.message || "<?php echo $txt38 ?>"));
                if (dupBtn) { dupBtn.innerHTML = "<?php echo addslashes($svgCopy) ?>" + "&nbsp;<?php echo $txt16 ?>"; dupBtn.style.opacity = "1"; dupBtn.style.pointerEvents = "auto"; }
            }
        })
        .catch(err => {
            console.error(err);
            alert("<?php echo $txt52 ?>");
            if (dupBtn) { dupBtn.innerHTML = "<?php echo addslashes($svgCopy) ?>" + "&nbsp;<?php echo $txt16 ?>"; dupBtn.style.opacity = "1"; dupBtn.style.pointerEvents = "auto"; }
        });
    }
    window.duplicateRow = duplicateRow;
    window.duplicateEntry = duplicateRow;

	//### 
	// options.auto (SD-716, "Gem og næste" opening the next document): no confirm popup, no alerts, only empty
	// fields are filled, and Kredit only from a confident vendor match
	window.transferDataFromSelectedFile = function(options) {
		const auto = !!(options && options.auto);
		let sourceRow  = null;
		let sourceData = null;

		// Check docData for the currently selected file (from URL poolFile param)
		const urlParams = new URLSearchParams(window.location.search);
		const allPoolFiles = urlParams.getAll('poolFile');
		let currentPoolFile = null;
		for (let i = allPoolFiles.length - 1; i >= 0; i--) {
			if (allPoolFiles[i] && allPoolFiles[i].trim() !== '') {
				currentPoolFile = allPoolFiles[i];
				break;
			}
		}

		// Try to find data from the selected file in docData
		if (currentPoolFile && typeof docData !== 'undefined' && docData.length) {
			sourceData = (window.poolAllRows ? window.poolAllRows() : docData).find(d => d.filename === currentPoolFile);
		}

		// Fallback: check if a single checkbox is checked
		if (!sourceData) {
			const checked = document.querySelectorAll('.file-checkbox:checked');
			if (checked.length === 1) {
				const filename = checked[0].value;
				if (typeof docData !== 'undefined') {
					sourceData = (window.poolAllRows ? window.poolAllRows() : docData).find(d => d.filename === filename);
				}
			} else if (checked.length > 1) {
				sourceData = "multiple"; // Indicate multiple selections
			}
		}

		// Fallback: use first perfect-match or amount-match row's data-pool-file
		if (!sourceData) {
			const matchRow = document.querySelector(
				'tr[data-perfect-match="true"], tr[data-amount-match="true"], tr[data-date-match="true"]'
			);
			if (matchRow) {
				const filename = matchRow.getAttribute('data-pool-file');
				if (filename && typeof docData !== 'undefined') {
					sourceData = (window.poolAllRows ? window.poolAllRows() : docData).find(d => d.filename === filename);
				}
			}
		}

		if (!sourceData) {
			if (!auto) alert('Ingen fil valgt i listen. Klik på en fil i listen til venstre først.');
			return;
		} else if (sourceData === "multiple") {
			if (auto) return;
			alert('Flere filer er markeret. Vælg kun én fil for at overføre data.');
			return;
		}

		// Find the active (checked) kassebilag-entry rows to populate
		const targetCheckboxes = document.querySelectorAll('.targetLineCheckbox:checked');

		// Unsaved rows use checkbox value 0 but have the DOM id bilagEntry_new.
		// If no checkbox is checked, populate all visible entries
		const entriesToFill = targetCheckboxes.length > 0
			? Array.from(targetCheckboxes).map(cb => cb.closest('.kassebilag-entry')).filter(Boolean)
			: Array.from(document.querySelectorAll('.kassebilag-entry'));

		if (!entriesToFill.length) {
			if (!auto) alert('Ingen kassebilag-linjer at overføre data til.');
			return;
		}

		// Parse and format values from sourceData
		let transferAmount = '';
		if (sourceData.amount) {
			const raw = sourceData.amount.toString().trim();
			const parsed = parseAmountToFloat(raw);
			if (!isNaN(parsed)) {
				// Reformat to Danish display format matching what the input field expects
				transferAmount = parsed.toLocaleString('da-DK', {
					minimumFractionDigits: 2,
					maximumFractionDigits: 2
				});
			} else {
				transferAmount = raw;
			}
		}

		// Date: convert yyyy-mm-dd to dd-mm-yyyy for the Danish date input
		let transferDate = '';
		if (sourceData.date) {
			const datePart = sourceData.date.split(' ')[0]; // strip time if present
			const parts = datePart.split('-');
			if (parts.length === 3 && parts[0].length === 4) {
				transferDate = parts[2] + '-' + parts[1] + '-' + parts[0];
			} else {
				transferDate = datePart;
			}
		}

		const transferInvoice     = sourceData.invoiceNumber || '';
		const transferDescription = sourceData.description || sourceData.subject || '';
		const transferSubject     = sourceData.subject       || '';

		// Kreditor-forslag (kravspec afsnit 6) from the vendor object on the file. Mirrors
		// poolVendorSuggestion() in poolVendorSuggestion.php.
		function vendorSuggestion(vendor) {
			const none = { mode: 'none', kredit: null, firmanavn: null, score: 0, candidates: [] };
			if (!vendor || typeof vendor !== 'object') return none;
			// Same normalisation as PHP: score rounded to 3 decimals, kontonr trimmed.
			const score = Math.round((Number(vendor.score) || 0) * 1000) / 1000;
			const trimNr = (v) => (v == null ? '' : String(v).trim());
			if (vendor.match === 'ambiguous') {
				const candidates = (vendor.candidates || []).filter(c => c && trimNr(c.kontonr) !== '').map(c => ({ kontoId: c.kontoId, kontonr: trimNr(c.kontonr), firmanavn: c.firmanavn || '', kredit: 'K' + trimNr(c.kontonr) }));
				return candidates.length ? { mode: 'choose', kredit: null, firmanavn: null, score: 0, candidates } : none;
			}
			const kontonr = trimNr(vendor.kontonr);
			if (kontonr === '' || ['cvr', 'bank', 'name'].indexOf(vendor.match) < 0) return none;
			return { mode: (vendor.match === 'name' && score < 0.80) ? 'suggest' : 'auto', kredit: 'K' + kontonr, firmanavn: vendor.firmanavn || null, score, candidates: [] };
		}
		const vendorTxt = <?php echo json_encode(array(
			'kreditor' => findtekst('1169|Kreditor', $sprog_id),
			'forslag' => findtekst('5241|Forslag fra AI-scan', $sprog_id),
			'brug' => findtekst('5242|Brug forslag', $sprog_id),
			'vaelg' => findtekst('5243|Vælg kreditor', $sprog_id),
			'ikkeFundet' => findtekst('5244|Kreditoren findes ikke i regnskabet', $sprog_id),
			'ikkeOverskrevet' => findtekst('5245|Kredit var allerede udfyldt og blev ikke ændret', $sprog_id),
		), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
		const suggestion = vendorSuggestion(sourceData.vendor);
		const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

		// Populate each target entry. onlyEmpty: leave a field that already has a value alone.
		function applyTransfer(transferKredit, onlyEmpty) {
				let populated = 0;
				let kreditKept = 0;
				entriesToFill.forEach(function(entry) {
					const rowId = entry.id.replace('bilagEntry_', '');
					const pfx   = 'row_' + rowId + '_';

					// SD-722: a field filled from the document is marked "Aflæst" (poolCapture.js) when its value is what the extraction read
					function setField(id, value, captureField) {
						const el = document.getElementById(id);
						if (el && value && !(onlyEmpty && el.value.trim() !== '')) {
							el.value = value;
							el.dispatchEvent(new Event('change', { bubbles: true }));
							if (captureField && window.poolCapture) window.poolCapture.mark(el, captureField, sourceData.filename);
						}
					}

					if (transferAmount)      setField(pfx + 'Amount',      transferAmount, 'amount');
					if (transferDate)        setField(pfx + 'Dato',        transferDate, 'date');
					if (transferInvoice)     setField(pfx + 'Faktura',     transferInvoice, 'invoiceNumber');
					if (transferDescription) setField(pfx + 'Beskrivelse', transferDescription);
					if (transferKredit) {
						// A Kredit the user typed is never overwritten by a suggestion.
						const kreditEl = document.getElementById(pfx + 'Kredit');
						if (kreditEl && kreditEl.value.trim() !== '' && kreditEl.value.trim() !== transferKredit) {
							kreditKept++;
						} else if (kreditEl) {
							setField(pfx + 'Kredit', transferKredit, 'kreditor');
							kreditEl.title = vendorTxt.forslag + (suggestion.firmanavn ? ': ' + suggestion.firmanavn : '');
							kreditEl.style.boxShadow = 'inset 0 0 0 2px #17a2b8';
							kreditEl.addEventListener('input', function() { kreditEl.style.boxShadow = ''; kreditEl.title = ''; }, { once: true });
						}
					}

					populated++;
				});
				if (kreditKept) console.info(vendorTxt.ikkeOverskrevet + ' (' + kreditKept + ')');
		}

		if (auto) {
			applyTransfer(suggestion.mode === 'auto' ? suggestion.kredit : '', true);
			return;
		}

		const existing = document.getElementById('transferConfirmPopup');
			if (existing) existing.remove();

			const overlay = document.createElement('div');
			overlay.id = 'transferConfirmPopup';
			overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.45);z-index:99999;display:flex;align-items:center;justify-content:center;';

			const lines = [];
			if (transferAmount)      lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">Beløb</td><td style="padding:6px 0;font-size:13px;font-weight:600;">' + esc(transferAmount) + '</td></tr>');
			if (transferDate)        lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">Dato</td><td style="padding:6px 0;font-size:13px;font-weight:600;">' + esc(transferDate) + '</td></tr>');
			if (transferInvoice)     lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">Faktura</td><td style="padding:6px 0;font-size:13px;font-weight:600;">' + esc(transferInvoice) + '</td></tr>');
			if (transferDescription) lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">Beskrivelse</td><td style="padding:6px 0;font-size:13px;font-weight:600;">' + esc(transferDescription) + '</td></tr>');
			if (suggestion.mode === 'auto') {
				lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">' + esc(vendorTxt.kreditor) + '</td><td style="padding:6px 0;font-size:13px;font-weight:600;">' + esc(suggestion.kredit) + ' <span style="font-weight:400;color:#666;">' + esc(suggestion.firmanavn || '') + '</span> <span style="font-weight:400;color:#17a2b8;font-size:11px;">(' + esc(vendorTxt.forslag) + ')</span></td></tr>');
			} else if (suggestion.mode === 'suggest') {
				lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">' + esc(vendorTxt.kreditor) + '</td><td style="padding:6px 0;font-size:13px;"><label style="cursor:pointer;"><input type="checkbox" id="transferUseKredit" style="vertical-align:middle;margin-right:6px;"> ' + esc(vendorTxt.brug) + ': <b>' + esc(suggestion.kredit) + '</b> ' + esc(suggestion.firmanavn || '') + ' <span style="color:#666;font-size:11px;">(' + Math.round(suggestion.score * 100) + ' %)</span></label></td></tr>');
			} else if (suggestion.mode === 'choose') {
				const opts = suggestion.candidates.map(c => '<option value="' + esc(c.kredit) + '">' + esc(c.kredit) + ' ' + esc(c.firmanavn) + '</option>').join('');
				lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">' + esc(vendorTxt.kreditor) + '</td><td style="padding:6px 0;font-size:13px;"><select id="transferChooseKredit" style="font-size:13px;padding:3px 6px;"><option value="">' + esc(vendorTxt.vaelg) + '</option>' + opts + '</select></td></tr>');
			} else if (sourceData.vendor && sourceData.vendor.name && sourceData.vendor.match === 'none') {
				lines.push('<tr><td style="padding:6px 12px 6px 0;color:#666;font-size:13px;">' + esc(vendorTxt.kreditor) + '</td><td style="padding:6px 0;font-size:13px;color:#666;">' + esc(sourceData.vendor.name) + ' <span style="font-size:11px;">(' + esc(vendorTxt.ikkeFundet) + ')</span></td></tr>');
			}

			overlay.innerHTML = `
				<div style="background:#fff;border-radius:10px;padding:24px;min-width:320px;max-width:440px;box-shadow:0 8px 32px rgba(0,0,0,0.2);">
					<div style="font-size:15px;font-weight:600;margin-bottom:16px;color:#222;">Overfør data til kassebilag?</div>
					<table style="width:100%;border-collapse:collapse;margin-bottom:20px;">
						${lines.join('')}
					</table>
					<div style="display:flex;gap:10px;justify-content:flex-end;">
						<button id="transferCancelBtn" style="padding:8px 20px;border:1px solid #ccc;border-radius:6px;background:#fff;color:#444;font-size:13px;cursor:pointer;">Annuller</button>
						<button id="transferOkBtn" style="padding:8px 20px;border:none;border-radius:6px;background:#17a2b8;color:#fff;font-size:13px;font-weight:600;cursor:pointer;">OK</button>
					</div>
				</div>`;

			document.body.appendChild(overlay);

			// Cancel
			document.getElementById('transferCancelBtn').addEventListener('click', function() {
				overlay.remove();
				if (typeof window.poolFocusNewLine === 'function') window.poolFocusNewLine();
			});

			// OK — populate fields
			document.getElementById('transferOkBtn').addEventListener('click', function() {
				// Resolve the kreditor choice before the popup (and its inputs) go away.
				let transferKredit = '';
				if (suggestion.mode === 'auto') transferKredit = suggestion.kredit;
				else if (suggestion.mode === 'suggest') {
					const cb = document.getElementById('transferUseKredit');
					if (cb && cb.checked) transferKredit = suggestion.kredit;
				} else if (suggestion.mode === 'choose') {
					const sel = document.getElementById('transferChooseKredit');
					if (sel && sel.value) transferKredit = sel.value;
				}
				overlay.remove();
				applyTransfer(transferKredit, false);
				// The cursor back in the line, where Enter takes the suggestion or saves (SD-722); the popup took it with it
				if (typeof window.poolFocusNewLine === 'function') setTimeout(window.poolFocusNewLine, 0);

				// Visual feedback on the button
				const btn = document.getElementById('transferDataBtn');
				if (btn) {
					const original = btn.innerHTML;
					btn.innerHTML = '✓ Overført!';
					btn.style.backgroundColor = '#28a745';
					btn.style.borderColor     = '#28a745';
					btn.style.pointerEvents   = 'none';
					setTimeout(function() {
						btn.innerHTML             = original;
						btn.style.backgroundColor = '#17a2b8';
						btn.style.borderColor     = '#17a2b8';
						btn.style.pointerEvents   = 'auto'; 
					}, 2000);
				}

			});

			// Also close on overlay click outside the dialog
			overlay.addEventListener('click', function(e) {
				if (e.target === overlay) overlay.remove();
			});
	};

	//###
	</script>
	<?php
	file_put_contents($perfLog, sprintf("Time: %.4f - End of PHP execution\n", microtime(true) - $startTime), FILE_APPEND);
	exit;


	

} # endfunc gennemse
?>
