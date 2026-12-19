<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/kassekladde.php --- ver 5.1.1 --- 2026-12-17 ---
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
// 20240329 PHR - Alert when clicking clip, if not saved
// 20240331 PHR - Prevent deletion of line if document attached
// 20240401 PHR - Removed reset of '$kontrolsaldo' Why was it there?
// 20240419	PHR - Corrected error in currency (valuta)
// 20240523	PHR - changed [$i] to [0]
// 20240529 PHR - changed 'if ($saldo[$y])' to 'if (abs($saldo[$y]) > 0)' as 0.00 was used as saldo
// 20240725 PHR - Replaced 'DKK' with $baseCurrency.
// 20240804	PHR - Removed (float) from belob
// 20240807 PHR	- Minor correction.
// 20250204 PBLM - Fixed a bug where the wrong variable were used when using the lookup functions
// 20250528 Sawaneh -  Added position-based sorting to kassekladde entries
// 20251022 LOE - Updated some variables to use the  function if_isset() to minimize errors
// 20251024 LOE - Static Headers, footer and pagination applied.
// 20260126 PHR - Moved "</tr>" down to include $saldo
// 20260128 LOE - Fixed the debit and kredit titles relating to the new grid system.
// 20260216 PHR - *1 -> (int)
// 20260217 PHR Typo
// 20260223 Sawaneh Added drag-and-drop file upload to clip icons for direct voucher attachment
// 20260306 Sawaneh Fixed bug: email usernames (e.g. hau@skjern-net.dk) broke posted cash journal grid. Changed $brugernavn to $bruger_id in datagrid ID.
// 20260326 PHR Added: if ($regnstart && $regnslut)
// 20260410 PHR set $vis_bilag = 1
// 20260417 Sawaneh: Added a cloumn for vat with a dropwdown select
// 20260423 LOE Reordered and added some codes to adjust for lines not yet saved to the database.
// 20260507 NTR - Added batch Invoice Matching (bilagsmatch)
// 20260513 PK - Removed background color in sticky header and changed commenting to the correct one
// 20260513-2 PK - Removed 'button' in css as it created double border-radius on the pagination buttons
// 20260519 CL/NTR - Moved Balance Ledger, Balance Bank and Balance Diff to before moms column. Added Header to Balance Diff.
// 20260521 LOE Fixed a bug from extra added closing brace and updated background color for thead
// 20260529 SZ - Added Persistent Sorting on Kassekladde (Added by NTR, Don't know what else was changed)
// 20260610 CL/PHR - Valuta-kolonne viste ingenting: tilføjet field=valuta_navn + LEFT JOIN grupper VK i build_kassekladde_query
// 20260610 CL/PHR - Valuta-kolonne: viser $baseCurrency (f.eks. DKK) for rækker uden fremmed valuta (valuta=0)
// 20260617 Sawaneh - Fixed cash journal account suggestions to show inside the blue autocomplete dropdown instead of the old overlapping gray popup.
// 20260619 PHR - build_kassekladde_query: LEFT JOIN grupper VK brugte text=integer uden cast → rettet til kodenr::text=k.valuta::text
// 20260619 PHR - Valuta nulstilledes til DKK på alle linjer ved valideringsfejl: valuta gemt som kode-string i tmpkassekl håndteres nu korrekt ved genvisning
// 20260707 Sawaneh New line copies the date from the previous line; only falls back to today's date when there is no previous line.
// 20260720 CX/PHR - Qualified the description grid search as k.beskrivelse to avoid an ambiguous column error after the currency join.
// 20260720 CX/PHR - Scoped the posted cash journal grid ID by journal to prevent saved searches leaking between journals.
// 20260729 MJ Rettet fejl: location.reload() gensendte POST-data og oprettede dubletter via auto-balance forududfyldning
// 20260729 MJ Rettet fejl: clipDragSourceId-rest forhindrede fil-drop naar forrige clip-drag ikke var ryddet op
// 20260729 MJ Rettet fejl: upload-succces opdaterer nu kun clip-ikonet i DOM istedet for at genindlaese siden
// 20260812 LOE .kassekladde-scroll-container; increased the subtraction in height to leave more room for the footer buttons.
// 20260812 CX/PHR - Preserve and display the journal line VAT code; apply account default VAT when the account changes.
// 20260814 LOE Position-based sorting: fixed a bug where the positioning control was not visible and reordered positions did not persist.
// 20260819 CX/PHR - Synchronize VAT exemption with both VAT fields and confirm intentional one-sided VAT.
// 20260820 Sawaneh Shortcut letters (genvej) in debit/credit crashed the VAT lookup with a numeric
//                  SQL error; non-numeric input is now resolved via genvej before querying kontonr.
// 20260822 Sawaneh Print-only header with journal id, date and note so printouts identify the journal (JOB-055)
// 20260827 Sawaneh The AJAX VAT lookup passed unvalidated debit/credit shortcuts ('=', 'D', 'K') to the
//                  numeric kontoplan.kontonr query; input is now checked with is_account_number() first.
// 20260827 Sawaneh Array-valued request fields (name[]) reached trim() in the VAT lookups and threw a
//                  TypeError on PHP 8; non-scalar input is now rejected by scalar_input_text().
// 20260831 Sawaneh Action buttons were clipped and unreachable at 125% Windows scaling (SST-747):
//                  replaced the guessed 130/150px viewport calc with a flex column layout, removed the
//                  unconditional html/body overflow-y:hidden and let the button bar wrap on narrow windows.
// 20260903 Sawaneh Removed leftover debug output: per-line bilag console.log and the fiscal-year
//                  console dump (incl. its debug-only grupper query); validation itself is unchanged.
// 20260903 Sawaneh "Sidste 5 posteringer" counter-account suggestions now also cover finance (F) lines,
//                  not only debitor/creditor lines. Still searches only the kassekladde table; extending
//                  the suggestion SQL to posted transaktioner is a known later task.
// 20260903 Sawaneh find_dublet() now also warns when a matching line is already posted: secondary lookup
//                  in transaktioner (fiscal-year constrained, limit 1) pairing the voucher's debit/credit
//                  rows; return extended backwards-compatibly with a source field; params SQL-escaped.
// 20260903 Sawaneh Browser autofill disabled on the journal form and account fields (autocomplete=off) so
//                  only the blue lookup panel opens; two new per-user checkboxes in the settings box select
//                  which panel sections (suggestions/lookup) are shown, via window.saldiAutocompleteOptions.
// 20260903 Sawaneh Always-visible balance status over the journal: green when total debit equals total
//                  credit (base currency), red with the difference otherwise - display only, non-blocking.
// 20260903 Sawaneh Removed the auto-balance prefill of the next empty line (same bilag + suggested
//                  difference amount under bilag sorting) - the balance status at the top replaces it.
// 20260903 Sawaneh Settings box restyled as the product card gear panel (fieldVisibility.php look):
//                  round gear button, click-to-open panel with title/intro/Show all; same persistence.
// 20260904 Sawaneh Gear button docked into the top line next to 'Ny' (menu S, via topLineKassekladde.php);
//                  other menu styles keep the floating button; panel now opens just below the button.
// 20260907 Sawaneh First-time hint bubble pointing at the gear ("klik for at tilpasse din opsætning",
//                  texts 5147/5148), dismissed per user via localStorage - product card hint pattern.
// 20260907 Sawaneh Column/panel save fetch uses keepalive so a refresh right after toggling can no
//                  longer cancel the persistence request (choices appeared to reset on fast reload).
// 20260907 Sawaneh Column/panel choices now also persist for revisor/admin sessions: online.php gives
//                  those bruger_id = -1 and the save/read guards required > 0, so admins silently lost
//                  every choice on reload (pre-existing bug in the column picker, inherited by Part B).
// 20260907 CL/LH  Rejected amounts: alert text is sanitised before alert() embeds it in a <script>, a rejected
//                  line skips kontroller()'s processing/tmpkassekl update and the error re-render shows the
//                  operator's raw text instead of usdecimal()'s 100x value, the "+=" shortcut validates the
//                  amount before indsaet_linjer(), and the texts moved from 5080/5081 to 5089/5090.
// 20260907 CDX/LH Keep counter-account types in suggestions and match posted duplicates in base currency
//                  with customer/supplier evidence; isolate journal history queries for regression tests.
// 20260907 CL/LH  The replay fingerprint is recorded only after a successful save; recording it before
//                  kontroller() turned a double-click on a failing save into a "replay" that skipped
//                  validation, emptied tmpkassekl and showed neither the error nor the typed lines.
// 20260908 SZ SST-755: every exit path (Tilbage/Luk/Ny) now releases the lock through
//                  includes/luk.php instead of the dead/conditional exitDraft links, and an
//                  unload/pagehide beacon was added (there was none before).
// 20260910 SZ SST-755 (CodeRabbit): popup/visipop Luk link now carries a returside fallback
//                  too, and the unload beacon checks sendBeacon()'s return value before
//                  treating the lock as released, falling back to the sync XHR when it fails.
// 20260914 CDX/LH Check completed form saves before creating journals; scope replays to tenant/user.
// 20260918 LOE MB-41 Save/Enter continues on the new line, and that line renders last.
// 20260923 SZ SST-755 (CodeRabbit): exit link and beacon now carry a per-render lockToken
//                  instead of tidspkt, since tidspkt alone didn't distinguish two tabs open on
//                  the same kladde before either one saved.
// 20260924 SZ SST-755 (CodeRabbit): both refresh_lock_token() calls now also pass the
//                  observed tidspkt, so a stale render can't overwrite a token a concurrent
//                  tidspkt change has since replaced (unlockRecord.php's refresh_lock_token()
//                  now requires it).
// 20260928 LOE SST-817 Next voucher number comes from the journal's highest, and a line saved without one gets it.
// 20260928 CL/SZ SST-818: The open journal ran one full-kladde select per line to check whether the kladde had saved lines, and two documents lookups per line; both are now done once per page.
//                Saving reloaded the whole chart of accounts (and for D/K lines all of adresser) for every line and scanned it with in_array(); kontroller() now loads them once per request and checks with isset().
// 20260929 CL/SZ SST-818: kk_finance_account_lookup() counts an account as closed only when lukket is 'on', the same test the account search uses.
// 20260930 CL/SZ SD-701 Clicking an attached voucher opens it in a separate tab (reused per click), so it can sit
//                  on a second screen while the journal, incl. unsaved values, stays open in the original tab.
// 20261002 CL/SZ SD-701 The voucher tab is view-only; managing attachments goes back to the journal tab via openBilagManage().
//                  The unsaved-changes prompt for the clip is translated (findtekst 5280/5281).
// 20261005 LOE SST-856 Only a click on a header link may change the saved sorting: a form action
//                  sent kksort without kkdir, which reset a descending choice to ascending.
// 20260929 CL/SZ SD-698: The account lookup popup gets a card button on every line: a debtor opens the debitorkort, a creditor the kreditorkort, a finance account its kontospec.
//                In a posted journal the debit/credit number itself links to the same page (resolved on click, no lookup per line), and each page's Tilbage returns to this journal.
//                A returside pointing back at kassekladde.php is ignored so the journal's own Tilbage cannot loop.
// 20261003 CL/SZ SD-698: accountAutocomplete.js version bumped; the card now opens in its own tab, so unsaved journal edits are kept.
// 20261012 CL/SZ SD-730 Regnskabsår select in the header (fiscalYearSwitch.php): switches the active year and comes back to
//                  the same journal. A clip next to Bemærkning opens the journal's own documents (journalDocuments.php).
//                  Coming back from the open-posts page keeps the line's Forfaldsdato and Betalings-id (they were emptied).
//                  Close on a journal opened with returside=kladdeliste.php (Ny) went to includes/kladdeliste.php (Not Found).
// 20261013 CL/SZ SD-730 The Bemærkning field shrinks (up to 750px) so the header row fits a 1280px screen.
//                  The "Genveje til Kassekladden" help link was pushed out of view (already on master; the new cells made it worse).
// 20261006 CL/SZ SD-714 accountAutocomplete.js?v= bumped: a click into a field that already has the cursor opens the lookup panel.
// 20261003 CL/SZ SD-715 Fakturanr. is marked when the same kreditor already has that invoice number in an open journal, a posted entry or the pool (invoiceReuse.php, one query per source for the whole page).
//                The warning doesn't block saving or posting.
// 20261006 CL/SZ SD-715 Fakturanr. is also checked while a line is typed (window.saldiInvoiceReuseJournal for invoiceReuse.js); invoiceReuse.js?v= bumped.
// 20261003 CL/SZ SD-716 Ctrl + arrow keys use fieldNavigation.js instead of jquery.formnavigation.js, which stopped at the VAT select after the account field and let the cursor jump inside the field.
//                accountAutocomplete.js version bumped for its new close function.
// 20261003 CL/SZ SD-716 The paper-clip on a line without a document saves the journal first and then opens the pool, instead of "Obs - Du har ikke gemt".
//                The pool opens for the clicked line, or for the line the save just created from the new line, so the document can't land on a duplicate line.
//                If the save fails validation, the journal stays with its normal error.
// 20261003 CL/SZ SD-720 accountAutocomplete.js?v= bumped for its late-answer fix.
// 20261003 CL/SZ SD-721 "Opret kreditor automatisk" in the gear box, per user, off by default; stored in box3 as kred_auto when on (save_kk_cols).
//                kreditorFromCvr.js is loaded, so the lookup panel offers "Opret kreditor" when a kreditor search finds nothing; accountAutocomplete.js?v= bumped.
// 20261003 CL/SZ SD-722 "Udfyld modkonto automatisk" in the gear box, per user, off by default; stored in box3 as modk_auto when on.
//                On, the document pool writes the suggested contra account into Debet instead of showing it under the field.
// 20261004 CL/SZ SD-726 "Ctrl + pil op/ned" in the gear box, per user: "Hop mellem linjer" (default) or "Gem og gå til næste/forrige".
//                Stored with the gear box options as the first choice of the shortcut profile (shortcutProfile.php); the change takes effect without a reload.
//                With "Gem og gå til næste/forrige", Ctrl+↓ / Ctrl+↑ save through the normal save and focus the same field in the line below / above (kkNavFocus).
//                If the save fails validation, focus stays in the field and the normal error is shown.
//                An unseen invoice-number warning takes the first Ctrl+↓ / Ctrl+↑, as it takes the first Enter; invoiceReuse.js?v= bumped.
// 20261005 CL/SZ SD-716 Only a save moves the staged lines (tmpkassekl) into the journal. Opening the journal after a refused save
//                (e.g. after the paper-clip save stopped at an unknown account) wrote the refused values into the line without the check,
//                and the journal then refused every save.
// 20261006 CL/SZ SD-720 accountAutocomplete.js?v= bumped again: the invoice-number and amount searches got the same late-answer rule.
// 20261006 CL/SZ SD-716 With SD-701 from master: the paper icon of a line with a document opens it in its own tab (openBilagTab()); without one it
//                still saves first and opens the pool (clipSaveThenPool()).
// 20261006 CL/SZ SD-716 (CodeRabbit) After the paper-clip save, the pool opens on the line this save inserted (kk_new_line_ids) instead of the
//                journal's highest id, which could be a line another session added at the same time.
// 20261007 CL/SZ SD-716 The first save of a new journal keeps its lines again: the journal is created in that request, so its lines count as staged by it.
// 20261012 CL/SZ SD-716 A pick on a lookup page (an invoice row, an account) is saved again; only a save had moved staged lines, so the
//                lookup's GET back lost it. The lookup marks the journal in the session and only the GET coming back from it may
//                move the lines. A later POST or a completed request clears the mark, so a refused save still never gets through.
// 20261012 CL/SZ SD-730 The paper-clip on a journal that was never saved saves it first even with nothing typed; it opened the pool
//                with kladde_id=0, where "Indsæt valgte" inserted nothing and came back to an empty journal.
//                (Reported under SD-730; the fix is here because the save-first clip is SD-716's.)
// 20261020 CL/SZ MB-81 Two users saving the same proposed voucher number no longer both get it. The blank line posts its proposal (bilfN),
//                a save holds a per-journal lock (kkJournalLock()) from staging to cleanup, opdater() runs in one transaction, and a new
//                line that kept a proposal another save took meanwhile is saved under the next free number with a notice.
//                A typed number is kept as it is.
// 20261020 CL/SZ MB-81 (CodeRabbit) The lock is held until the page has read and cleared tmpkassekl, and a page load takes it for
//                that part too, so a render no longer deletes the lines another save is staging. A line saved without a number gets
//                one past the numbers moved proposals got in the same save.
// 20261021 CL/SZ MB-81 (CodeRabbit) The GET coming back from a lookup takes the journal lock before it updates the staged lines,
//                and a lock that could not be taken stops the request.
// 20261022 CL/NTR The kredit genvej alert built its text from $txt1/$txt2 (only set in the debet branch), so an undefined
//                 genvej letter in Kredit printed just the account and the bilag number with a space. It now uses this
//                 branch's own $alert1/$alert2, matching the debet alert.
// 20261023 CL/LH Texts for the invoice-pick notice in accountAutocomplete.js (tekst_id 7640-7643, plus existing labels), written
//                with jsString() so a quote in a translation can't break the script and æøå survive on non-UTF8 installs;
//                accountAutocomplete.js?v= and accountAutocomplete.css?v= bumped: a pick no longer overwrites what the line holds.
// 20261026 CL/LH A paper-clip dragged onto the new line at the bottom failed with "Missing source or target ID", since that
//                line has no id until it is saved. The drop now saves the journal like that line's own clip does
//                (kkAfterSave=new) and the save links the documents to the line inserted from the dropped-on row (kkLinkFrom,
//                kkLinkRow, kk_new_line_rows, linkLineDocuments()).
//                A link to a saved line updates the clip in place instead of location.reload(), which re-posted a journal
//                rendered by a save and dropped unsaved changes.
//                The clip drag uses the copy effect instead of link: Chrome on a Wayland desktop cancelled every drop of
//                a link drag (Wayland has no link action), so nothing happened when a clip was released on another clip.
// 20261026 CL/LH "Udfyld modkonto automatisk" is on by default: stored in box3 as modk_off when switched off (was modk_auto when on).
//                accountAutocomplete.js?v= bumped: each VAT lookup gets its own key, so an earlier lookup of the same account cannot write over a newer one.
// 20261027 CL/LH (review) lookupVat() drops an answer for a momskode the field no longer holds (data-lookup-key or the code
//                changed since it asked), so "Fortryd" after an invoice pick keeps the code it puts back; accountAutocomplete.js?v= bumped.
// 20261028 CL/LH "<bilag>+N" put its N empty lines at the bottom of the journal on the render after the save: the post-save
//                order (MB-41) only knew the ids the form posted, and lines inserted by indsaet_linjer() sorted after them.
//                indsaet_linjer() now returns the new id and the order places those lines right under the row they came from.
//                The date a row was drawn with (transdate[]) is matched by line id, not screen row, since those lines shift the rows
//                below them; by row a debtor line could take another line's date and lose a due date typed by hand.
//                MB-81 no longer counts the "<bilag>+N" lines this save inserted as another user taking the proposed number.
// 20261029 LOE SST-888 (review) A voucher number the column cannot hold is replaced or refused wherever it is allocated, numbers this save has already handed out are skipped, and a refused line stays staged so a resend writes nothing (tekst 7636).
// 20261103 CL/ASR QA round 2: the GET link ompost (Tilbagefør postering) needs write on the journal.
// 20261029 LOE SST-888 (review) A voucher number the column cannot hold is replaced or refused wherever it is allocated,
//                 numbers this save has already handed out are skipped, and a refused line stays staged so a resend writes nothing (tekst 7636).
// 20261103 CL/LH SD-796 window.saldiBaseCurrency gives accountAutocomplete.js the base currency, so an invoice pick can tell an invoice in another currency than the line and write its Beløb and Valuta again.
//                accountAutocomplete.js?v= bumped.
// 20261105 CL/LH Hent showed only when the order settings row (grupper DIV/3) was missing, and every regnskab is created with it.
//                Invoices left at status 3 with immediate posting unticked could therefore not be fetched into the journal.
//                It now shows while sales or purchases are not posted right away and a non-POS order waits, as hentordrer.php lists them.
// 20261105 CL/MMR SST-934 Voucher number 0 can be used again: a 0 the user types, also on the lines "=*" fills, is saved as 0.
//                 A line saved under 0 shows 0 and keeps it when the journal is saved again, and lines under 0 are not held to one date.
//                 Only an empty Bilag field is given the journal's next number (SST-817), see bilagFromInput() in bilagNumber.php.
//                 The messages show a typed 0 as 0, and kontroller()'s includes use __DIR__.
//                 The lookup return's $_GET reads use ifset(), and kontroller()'s line-check branch has braces on every multi-line body.
//                 "0+2" keeps voucher 0 for the line and the two new lines, and the rest of the lookup return block uses ifset() too.
// 20261107 CL/ASR Tour steps that exist on the page (bilag, debet, fakturanr., balance, Bogfør; on a posted journal Tilbagefør and Kopier til ny); #clip and #questionmark are gone. The tour no longer starts by itself (includes/tutorial.php).
// 20261107 CL/ASR Review round 2: the tour's balance step says "debet" (new text 8778) instead of tekst 3369's "debit".
// 20261108 CL/ASR Tour for new customers: the line's fields (Bilag, Dato, Debet/Kredit, Moms, Fakturanr., Beløb), the clip, the balance, Gem and Bogfør; on a posted journal the account link, Tilbagefør and Kopier til ny (texts 8780-8787).
// 20261108 CL/ASR The link "Genveje til Kassekladden" (saldi.dk/dok/ledgerGuide.pdf) is gone: the help panel has the page's shortcuts and codes.
// 20261110 CDX/NTR Document how the gear-box save encodes opt-in and opt-out preferences.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261114 CL/ASR A user who has not chosen columns yet (box3 NULL) sees the journal without Moms (Debet), Moms (Kredit), Afd. and Ansat; an empty box3 (Vis alle) still shows every column.
// 20261114 CL/ASR The button of the first-time gear hint says Ok (text 8795) instead of Forstået (5148).
// 20261114 CL/ASR The first-time hint bubble at the gear is gone (owner's wish); texts 5147 and 8795 are no longer used here.
// 20261114 CL/ASR Instead a small amber dot on the gear says there is something new, until the user first opens the panel (the bubble's old storage key).
// 20261117 CL/ASR ompost() (Tilbagefør postering) read the non-existent column valutakode, so a reversal of a foreign-currency line was written in DKK.
//                 It now copies valuta and valutakurs from the line, casts the request ids and escapes faktura and projekt.
// 20261117 CL/ASR Deleting the last journal line of an invoice that Hent ordrer moved here sets the invoice back to status 3, when nothing of it is in the ledger, so it can be fetched again.
// 20261117 CL/ASR The reversal from ompost() names the line it reverses (ompost_id); posting and the DKK amount shown take the rate that line was posted at (journalLineInBaseCurrency() in bogfor_includes/postingRules.php).
//                 A rate corrected in the rate table after the original was posted no longer leaves a remainder on the accounts.
// 20261119 CL/SS SST-895 While the highest voucher does not balance, the blank line continues it with the same number and date.
//                It posts no proposal, so the save keeps that number instead of treating it as taken.
// 20261120 CL/ASR Hent shows whenever an order that Hent ordrer lists waits (orders_waiting_for_hent()), also with Omgående bogføring of sales and purchases on (owner's decision 20 Nov 2026: "Vis Hent ved efterladte").
//                 An invoice fetched into a journal while a setting was off, whose journal lines were deleted after both were switched on, waited at status 3 again without a Hent button.
//                 With nothing waiting there is still no Hent, and with vis_saet a sales order paid at a till, which Hent ordrer leaves to the register close, no longer shows it on its own.
// 20261120 CL/MMR SST-1039 The header row with Bemærkning had the clip, Regnskabsår, kontrolkonto, print and help squeezed together on the right.
//                 They now stand 20px apart, kontrolkonto has the label «Kontrolkonto:» (journal.control_account) instead of a fixed placeholder, and the «?» help icon also has its name as aria-label.
// 20261120 CL/MMR MB-158 With «sort», the «funktion» URL parameter opens only debitorLookup or creditorLookup, checked against a fixed list.
//                 The include file comes from a fixed name-to-file map, never from the request.
//                 «sort» must be one of the lookups' eight column names, which they use in ORDER BY.
//                 Any other pair of non-empty values reopens the journal as stored, so the line values in that address are not saved.
// 20261125 LOE SST-906 A proposal follows the line's own date: every proposal site is handed it, and each proposal posts the date it was drawn for, so a number kept while the line is dated in another fiscal year is saved under that year's series.
//              The save hands the replacements it has already made to the year's allocator, so two lines cannot end up on one number.
//              A replaced number reaches only the line that still carries its proposal, and a line whose own year has no number left is refused instead of stored under another year's number.
//              A taken-proposal replacement the year pass overrides is not announced, and its number is not held back from the year's own series.
// 20261125 CDX/NTR Display the grid's prepared account text and use raw row values for escaped SQL and card links.
// 20261125 CL/MMR MB-86 A typed Beløb is saved rounded to whole øre (half away from zero), so 0,005 is stored as the 0,01 the field shows.
//                 opdater() writes an existing line only when one of its values changed, so saving one line no longer rewrites the amount of another.
//                 An amount stored with three decimals before this change is kept until the user types another amount, see journalAmount.php.
// 20261125 CL/MMR MB-86 (Codex round 1) The kept amount is chosen from the text left in the field, so 0,006 typed over a stored 0.005 shown as 0,01 is saved as 0.010.
//                 The multi-line if/else bodies in opdater() and indsaet_linjer() have braces.
// 20261125 CL/MMR MB-86 (Codex round 2) A Beløb that rounds past what kassekladde.amount holds is refused like "1234.56" (journalAmountIsValid()), also on the "+=" line.
//                 opdater() swaps the accounts of a negative amount on its typed sign, so -0,004 is saved as 0.00 on swapped accounts.
// 20261125 CL/MMR MB-86 (Codex round 3) kontroller() does not range check a stored amount the field still shows as drawn, so an untouched 999999999999.995 no longer blocks the save.
//                 Its two multi-line if bodies have braces.
// 20261125 CL/MMR MB-86 (Codex round 4) opdater() takes the amount and the swap from journalAmountToSave(): an amount left as drawn keeps its exact value, whatever its sign.
//                 A stored negative amount is still saved as its magnitude on swapped accounts, as before, so -999999999999.995 no longer blocks the save either.
// 20261126 CL/SS SST-895 review: the open-voucher check also gets each line's amount in its own currency and its difference account.
// 20261126 CL/MMR SST-1039 The help link's title and aria-label are escaped with the page charset, so a Danish help text on an ISO-8859-1 tenant no longer comes out empty (CodeRabbit on PR #1171).
// 20261127 LOE SST-906 (review) A taken-proposal replacement is only kept out of the series while a line still stores under it, and its notice is suppressed exactly when the year pass freed it.
// 20261130 LOE SST-906 (review) The "<bilag>+N" lines this save inserted take the number the row they belong to moves onto, and a refused row takes them with it instead of leaving them behind as a voucher of their own.
//              The ids of those lines are handed to the allocators, so a save that has already inserted them reads the journal's and the year's series where they really stand.
// 20261130 CL/MMR SST-1039 The text link «Genveje til Kassekladden» stays next to the «?» icon (Morten).
// 20261130 CL/LH Printouts name the journal again: the JOB-055 print header (Kassekladde N - date - note), lost in #468, is back.
//                An open journal prints its balance status as a plain line under the lines (left out while changes are unsaved).
//                The print icon of a posted journal opens the print view with every line (udskriv=1), not the grid page on screen.
//                Print hides the grid's search row, pager, filler row and undo column.
//                Print targets classes, not the third column: Bilagstekst prints as wrapping text (kkPrintText()).
//                The clip, position handle and line buttons are hidden in print instead of forced visible.
//                The print view leaves the journal lock of the tab it was opened from alone (no tjek, no token refresh, no unload beacon).
// 20261130 CL/MMR MB-86 (CodeRabbit) A refused save shows every Beløb as typed (journalAmountRedrawn()), so 0,006 over a stored 0.005 is not shown as 0,01 and kept as 0.005 on the retry.
//                 An untouched stored amount past the column's range counts in the totals of that page again.
// 20261203 CL/MMR SD-706 The header row has a CSV link next to the printer, on open and posted journals alike.
//                 It downloads every saved line of the journal (kassekladde_includes/journalCsv.php).
// 20261203 CL/MMR SD-890 The account lookup gets the texts for a short debitor/kreditor search: prefixSearchHint (account.lookup.prefix_hint) when two characters only matched the start of the account number and name, shortSearchHint (account.lookup.too_short) for one character, letterOrDigitHint (account.lookup.no_letter_or_digit) for a term without a letter or digit.
//                 accountAutocomplete.js?v= and accountAutocomplete.css?v= bumped.
// 20261204 LOE SST-906 (review) A "<bilag>+N" row the save skips leaves its lines in the series of the year the row is dated in instead of the year the page proposed for it.
// 20261204 LOE SST-906 (review) The number those lines take is reserved for the rest of the save, so a line without a number cannot be given it too.
// 20261204 LOE SST-906 (review) A skipped row whose companion lines were removed for an exhausted year tells the operator the same way (7636), instead of deleting them without a word.
// 20261207 CL/LH Deleting the last journal line of a moved invoice that may have had stock lines (hent_order_may_have_lost_stock_lines()) leaves it at status 4 and says what to do instead.
//                The move deleted those lines from the order, so fetching it again would post it without its stock value and cost of sales.
//                The message tells the user to enter its postings; a credit note and a new invoice would cancel revenue that was never posted (Codex on PR #1199).
// 20261207 CL/MMR SST-1022 accountAutocomplete.js?v= bumped: picking an account in the lookup skips Moms and moves to the field Tab would reach.
// 20261210 CL/LH The print view does not save a sort (kksort/kkdir) its URL carries, and prints a note "0" in its header (Codex on the PR #1243 merge).
//                The print header escapes the note with htmlspecialchars() (a LATIN9 € no longer prints as ¤); a rejected amount leaves the balance line off the paper.
// 20261217 CL/MMR MB-86 (Lawrence) A refused save loads every line's stored amount once, so an untouched 0.005 drawn as 0,01 counts 0.005 in the totals, as the save keeps it.
//                 The print balance line is left off for a rejected amount only (belobAfvist), not for every amount a refused save draws as typed.


require_once __DIR__ . '/kassekladde_includes/journalHistory.php';
require_once __DIR__ . '/kassekladde_includes/invoiceReuse.php';
require_once __DIR__ . '/kassekladde_includes/saveReplay.php';
require_once __DIR__ . '/kassekladde_includes/accountCard.php';
require_once __DIR__ . '/kassekladde_includes/bilagNumber.php';
require_once __DIR__ . '/kassekladde_includes/printText.php';
require_once __DIR__ . '/kassekladde_includes/journalSaveLock.php';
require_once __DIR__ . '/kassekladde_includes/sorting.php';
require_once __DIR__ . '/kassekladde_includes/journalAmount.php';
require_once __DIR__ . '/bogfor_includes/postingRules.php';
require_once __DIR__ . '/../includes/stdFunc/ordersWaitingForHent.php';

# A line created during this request is rendered last, whatever the list is sorted by, so the line the
# user just typed stays where they are working instead of jumping to its sorted position (with
# kksort=amount a line with amount 0 would otherwise lead the list). The pin lasts for this render
# only - on the next load the line sits in its sorted place. The id is captured from the connection
# that did the insert (see the caller), never inferred with MAX(id), which another session's insert
# could win.
$kk_new_line_ids = array();
$kk_new_line_rows = array(); // form row (tmpkassekl.lobenr) => id of the line inserted from it
$kk_plus_line_ids = array(); // form row => ids of the lines "<bilag>+N" inserted under it

/**
 * Remember a line this request created, so the render can place it last and the focus can follow it.
 * The id comes from the connection that did the insert (see the caller in opdater()) - never from
 * MAX(id), which a concurrent insert in another session could win.
 *
 * @param int $id  Id of the inserted kassekladde line
 * @param int $row Form row the line was typed in (tmpkassekl.lobenr), 0 when unknown
 */
function kk_note_new_line($id, $row = 0) {
	global $kk_new_line_ids, $kk_new_line_rows;
	$id = (int) $id;
	if ($id) $kk_new_line_ids[] = $id;
	if ($id && (int) $row) $kk_new_line_rows[(int) $row] = $id;
}

/**
 * Id of the kassekladde line the last insert on this connection created, 0 when it cannot be read.
 * It is read from this connection, so that a concurrent insert in another session cannot be picked up
 * instead. db_modify() picks its query function from $db_type, so the same test is repeated here:
 * mysqli_insert_id() for a MySQL/MySQLi install, currval() for Postgres, which needs a sequence.
 */
function kk_last_insert_id() {
	if (isset($GLOBALS['db_type']) && ($GLOBALS['db_type'] == 'mysql' || $GLOBALS['db_type'] == 'mysqli')) {
		return (int) mysqli_insert_id(db_query_connection(false));
	}
	$r = db_fetch_array(db_select("SELECT currval(pg_get_serial_sequence('kassekladde', 'id')) AS id", __FILE__ . " linje " . __LINE__));
	return isset($r['id']) ? (int) $r['id'] : 0;
}

ob_start(); //Starter output buffering

register_shutdown_function(function() {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/plain');
        echo 'FATAL: ' . $e['message'] . ' in ' . $e['file'] . ' on line ' . $e['line'];
    }
});

@session_start();
$s_id = session_id();
$title = "Kassekladde";
$modulnr = 2;
// Tilbageføring (ompost / ompost_til) writes a journal line from a GET link, so it needs write.
if (!empty($_GET['ompost'])) {
	$permission_level = 'write';
}
$css = "../css/standard.css";
$afd = $amount = $ansat = $ansat_id = $belob = $beskrivelse = $betal_id = $bilag = $dato = $d_type = $debet = $debetvat = array();
$faktura = $forfaldsdate = $forfaldsdato = $id = $k_type = $kontonr = $kredit = $kreditvat = $lobenr = $momsfri = $projekt = $valuta = array();

$antal_ex = NULL;
$belob_ligslut = $belob_ligstart = $beskrivelse_ligslut = NULL;
$beskrivelse_ligstart = $bogfort = NULL;
$dato_ligslut = $dato_ligstart = $debet_ligslut = $debet_ligstart = $d_type_ligslut = $d_type_ligstart = NULL;
$faktura_ligstart = $faktura_ligslut = $find = $fokus = NULL;
$vat_reset_notice = '';
$intern_bilag = NULL;
$k_type_ligslut = $k_type_ligstart = NULL;
$kredit_ligslut = $kredit_ligstart = $kladde_id = $kladdenote = $kontrolkonto = $regnstart = NULL;
$lukket = $linjebg = $opslag_id = NULL;
$restlig = NULL;
$simuler = $sletrest = $sletstart = $sletslut = $submit = NULL;
# SST-888 (review) the replay flag is read after the save block too, so it is defined for every request
$kk_replay = false;
$vis_afd = $vis_ansat = $vis_bet_liste = $vis_forfald = $vis_projekt = $vis_valuta = NULL;
$control_bal_fetched = FALSE;
$control_bal_last = $control_next_date = $control_record_daet = $titletxt = NULL;
$fejl = $kontrolsaldo = $kontrolsum = $x = $y = 0;
$kkAfterSave = ''; // SD-716: set when the paper-clip saved first (clipSaveThenPool)
$kkLinkFrom = $kkLinkRow = 0; // set when a clip was dropped on the new line (clipSaveThenLink)


if (!isset($kontrolmoms))
	$kontrolmoms = NULL;
if (!isset($dub_bilag))
	$dub_bilag = NULL;
if (!isset($a))
	$a = NULL;
if (!isset($b))
	$b = NULL;
if (!isset($c))
	$c = NULL;


include("../includes/connect.php");
include("../includes/online.php");
// online.php authenticates the request and selects the tenant before the replay lookup.
// The PHP session lock serializes duplicate requests, including two first saves with id=0.
$kk_request_key = journalSaveRequestKey($_POST ?? [], (string)$db, (string)$brugernavn);
$kk_form_key = $kk_request_key !== null ? journalSaveFormKey($_POST ?? [], (string)$db, (string)$brugernavn) : null;
$kk_saved_journal = journalSavedRequest($_SESSION, $kk_request_key);
if ($kk_saved_journal !== null) {
	header('Location: kassekladde.php?kladde_id=' . $kk_saved_journal . '&tjek=' . $kk_saved_journal, true, 303);
	exit;
}
include("../includes/std_func.php");
// SD-730: ?aktiver_regnaar=<year> from the header's Regnskabsår select switches the year and comes back here
require_once __DIR__ . '/kassekladde_includes/fiscalYearSwitch.php';
require_once __DIR__ . '/kassekladde_includes/journalDocumentsFunc.php';
require_once __DIR__ . '/kassekladde_includes/journalCsv.php';
if (!$_POST) fiscalYearSwitchHandle($_GET, $regnaar, $brugernavn, $bruger_id, $revisor, $db_id, session_id());
include("../includes/forfaldsdag.php");
include("../includes/topline_settings.php");
include("../includes/row-hover-style.js.php");
require_once __DIR__ . '/../includes/stdFunc/unlockRecord.php';

include("./kassekladde_includes/bilagsmatch.php");

include("../includes/grid.php");

// Build VAT codes list from grupper table (art 2nd char = 'M')
$vat_codes = array();
$allowed_vat_prefixes = array('S', 'K', 'Y', 'E');
$vat_q = db_select("select kode, kodenr, beskrivelse, art from grupper where substring(art,2,1)='M' order by kode, kodenr", __FILE__ . " linje " . __LINE__);
while ($vat_r = db_fetch_array($vat_q)) {
    $vat_prefix = strtoupper(trim($vat_r['kode']));
    if (!in_array($vat_prefix, $allowed_vat_prefixes, true)) {
        continue;
    }
    $vat_code = $vat_prefix . trim($vat_r['kodenr']);
    if ($vat_code) {
        $vat_codes[$vat_code] = trim($vat_r['beskrivelse']);
    }
}

/**
 * Request values arrive as arrays when a field name is posted with [] appended,
 * and PHP 8 raises a TypeError when such a value reaches trim(). Anything that is
 * not a string or a number is therefore treated as no input at all.
 */
function scalar_input_text($value) {
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return '';
    }
    return trim((string)$value);
}

function normalize_vat_code($value, $vat_codes) {
    $value = scalar_input_text($value);
    if ($value === '') {
        return '';
    }
    return array_key_exists($value, $vat_codes) ? $value : '';
}

function get_saved_vat_code($row, $field) {
    if (!is_array($row) || !array_key_exists($field, $row) || $row[$field] === null) {
        return null;
    }
    return trim((string)$row[$field]);
}

/**
 * Tells whether a cash journal debit/credit value is an actual account number.
 *
 * The debit/credit fields also accept shortcuts such as '=' (copy from the line
 * above), 'D'/'K' (debtor/creditor lookup) and the single letter shortcuts held
 * in kontoplan.genvej. Those are translated later in the request, so any value
 * reaching an account number query before that point may still be a shortcut.
 * kontoplan.kontonr is numeric, so a shortcut would abort the query.
 *
 * @return bool  True when the value can be used as kontoplan.kontonr.
 */
function is_account_number($value) {
    if (!is_string($value) && !is_int($value)) {
        return false;
    }
    return ctype_digit(trim((string)$value));
}

/**
 * Lookup key under which isset() finds what in_array()'s loose comparison found: numeric values
 * compare as numbers ("01000" is account 1000), anything else as the exact string.
 */
function kk_account_key($value) {
    return is_numeric($value) ? 'n' . ($value + 0) : 's' . $value;
}

/**
 * The finance accounts kontroller() validates against, loaded once per request instead of once per line.
 *
 * @return array{
 *   accounts: array<string, true>,  Accounts that are not headings or totals (H/Z), keyed by kk_account_key().
 *   closed: array<string, true>,    The closed (lukket) ones among them, same keys.
 * }
 */
function kk_finance_account_lookup($regnaar) {
    static $cache = array();
    $regnaar = (int)$regnaar;
    if (!isset($cache[$regnaar])) {
        $lookup = array('accounts' => array(), 'closed' => array());
        $qtxt = "select kontonr,lukket from kontoplan where kontotype != 'H' and kontotype != 'Z' and regnskabsaar=$regnaar";
        $query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
        while ($row = db_fetch_array($query)) {
            $key = kk_account_key(trim($row['kontonr']));
            $lookup['accounts'][$key] = true;
            if ($row['lukket'] === 'on') $lookup['closed'][$key] = true;
        }
        $cache[$regnaar] = $lookup;
    }
    return $cache[$regnaar];
}

/**
 * The debtor and creditor account numbers kontroller() validates against, loaded once per request.
 *
 * @return array{
 *   D: array<string, true>,  Debtor account numbers, keyed by kk_account_key().
 *   K: array<string, true>,  Creditor account numbers, same keys.
 * }
 */
function kk_address_account_lookup() {
    static $lookup = null;
    if ($lookup === null) {
        $lookup = array('D' => array(), 'K' => array());
        $query = db_select("select kontonr, art from adresser", __FILE__ . " linje " . __LINE__);
        while ($row = db_fetch_array($query)) {
            $key = kk_account_key(trim((string)$row['kontonr']));
            if (strstr((string)$row['art'], "D")) $lookup['D'][$key] = true;
            if (strstr((string)$row['art'], "K")) $lookup['K'][$key] = true;
        }
    }
    return $lookup;
}

function lookup_account_vat_code($account_no, $account_type, $regnaar, $vat_codes) {
    $account_no = scalar_input_text($account_no);
    $account_type = strtoupper(scalar_input_text($account_type));

    if ($account_no === '' || ($account_type !== '' && $account_type !== 'F')) {
        return '';
    }
    if (!is_account_number($account_no)) {
        if (strlen($account_no) != 1) {
            return '';
        }
        $qtxt = "select kontonr from kontoplan where genvej='" . db_escape_string(strtoupper($account_no)) . "' and regnskabsaar='" . db_escape_string($regnaar) . "'";
        if (!$row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            return '';
        }
        $account_no = trim($row['kontonr']);
    }
    $qtxt = "select moms from kontoplan where kontonr='" . db_escape_string($account_no) . "' and regnskabsaar='" . db_escape_string($regnaar) . "'";
    $query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
    if ($row = db_fetch_array($query)) {
        return normalize_vat_code(if_isset($row['moms'], ''), $vat_codes);
    }

    return '';
}

function resolve_lookup_vat_code($explicit_vat, $current_account, $current_type, $existing_account, $existing_type, $existing_vat, $momsfri, $regnaar, $vat_codes) {
    $current_account = scalar_input_text($current_account);
    $current_type = strtoupper(scalar_input_text($current_type));
    $existing_account = scalar_input_text($existing_account);
    $existing_type = strtoupper(scalar_input_text($existing_type));

    if ($current_account !== $existing_account || $current_type !== $existing_type) {
        return lookup_account_vat_code($current_account, $current_type, $regnaar, $vat_codes);
    }

    if ($explicit_vat !== null) {
        $explicit_vat = normalize_vat_code($explicit_vat, $vat_codes);
        if (!scalar_input_text($momsfri) && $explicit_vat === '') {
            return lookup_account_vat_code($current_account, $current_type, $regnaar, $vat_codes);
        }
        return $explicit_vat;
    }

    if ($existing_account !== '') {
        $existing_vat = normalize_vat_code($existing_vat, $vat_codes);
        if (!scalar_input_text($momsfri) && $existing_vat === '') {
            return lookup_account_vat_code($current_account, $current_type, $regnaar, $vat_codes);
        }
        return $existing_vat;
    }

    return lookup_account_vat_code($current_account, $current_type, $regnaar, $vat_codes);
}

function resolve_post_vat_code($row_id, $field, $current_account, $current_type, $submitted_vat, $momsfri, $allow_blank, $regnaar, $vat_codes) {
    $row_id = (int)$row_id;
    $account_field = ($field === 'kreditvat') ? 'kredit' : 'debet';
    $type_field = ($field === 'kreditvat') ? 'k_type' : 'd_type';
    $existing_account = '';
    $existing_type = '';

    if ($row_id) {
        $qtxt = "select $account_field,$type_field from kassekladde where id='$row_id'";
        if ($row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            $existing_account = trim((string)$row[$account_field]);
            $existing_type = trim(strtoupper((string)$row[$type_field]));
        }
    }

    $current_account = scalar_input_text($current_account);
    $current_type = strtoupper(scalar_input_text($current_type));
    $submitted_vat = normalize_vat_code($submitted_vat, $vat_codes);

    // A blank VAT code is only an explicit choice when the line is marked VAT exempt.
    // Otherwise use the financial account's configured VAT code.
    if (!scalar_input_text($momsfri) && !$allow_blank && $submitted_vat === '') {
        return lookup_account_vat_code($current_account, $current_type, $regnaar, $vat_codes);
    }

    if ($current_account !== $existing_account || $current_type !== $existing_type) {
        return lookup_account_vat_code($current_account, $current_type, $regnaar, $vat_codes);
    }

    return $submitted_vat;
}

function ensure_cash_vat_columns() {
    $required_columns = array(
        'tmpkassekl' => array('debetvat', 'kreditvat'),
        'kassekladde' => array('debetvat', 'kreditvat')
    );

    foreach ($required_columns as $table_name => $columns) {
        foreach ($columns as $column_name) {
            $exists_q = db_select(
                "select column_name from information_schema.columns where table_name='$table_name' and column_name='$column_name'",
                __FILE__ . " linje " . __LINE__
            );
            if (!db_fetch_array($exists_q)) {
                db_modify("ALTER TABLE $table_name ADD COLUMN $column_name varchar", __FILE__ . " linje " . __LINE__);
            }
        }
    }
}

ensure_cash_vat_columns();

// Helper function to render VAT select dropdown
function render_vat_select($name, $selected_value, $vat_codes, $charset, $account_vat = '') {
    $selected_value = normalize_vat_code($selected_value, $vat_codes);
    $account_vat = normalize_vat_code($account_vat, $vat_codes);
    $html = "<select class='inputbox' name='" . htmlspecialchars($name, ENT_QUOTES, $charset) . "' data-account-vat='" . htmlspecialchars($account_vat, ENT_QUOTES, $charset) . "' style='width:55px;background-color:#f5f5f5;' tabindex='-1' onfocus=\"rememberVatValue(this);\" onchange=\"handleVatChange(this);\">";
    $html .= "<option value=''></option>";
    foreach ($vat_codes as $code => $desc) {
        $sel = ($selected_value === $code) ? " selected='selected'" : '';
        $html .= "<option value='" . htmlspecialchars($code, ENT_QUOTES, $charset) . "' title='" . htmlspecialchars($desc, ENT_QUOTES, $charset) . "'$sel>" . htmlspecialchars($code, ENT_QUOTES, $charset) . "</option>";
    }
    $html .= "</select>";
    return $html;
}

print '<script src="../javascript/jquery-3.6.4.min.js"></script>';
print '<link rel="stylesheet" type="text/css" href="../css/datepickerDa.css">';
print "<script LANGUAGE=\"JavaScript\" SRC=\"../javascript/moment.min.js\"></script>";
print "<script LANGUAGE=\"JavaScript\" SRC=\"../javascript/daterangepicker.min.js\" defer></script>";
print '<link rel="stylesheet" type="text/css" href="../css/daterangepicker.css" />';




$langId = !empty($sprog_id) ? intval($sprog_id) : 1;
// A text from the tekster table as a JavaScript string literal: a quote or </script> in a translation can't break the script
print '<script>
	window.saldiLanguage = ' . $langId . ';
	window.saldiBaseCurrency = ' . jsString(array($baseCurrency)) . ';
	window.saldiTranslations = {
    selectAccount: "' . findtekst('586', $langId) . ' ' . findtekst('592', $langId) . '",
    selectDebtor: "' . findtekst('586', $langId) . ' Debitor",
    selectCreditor: "' . findtekst('586', $langId) . ' Kreditor",
    selectDepartment: "' . findtekst('586', $langId) . ' ' . findtekst('274', $langId) . '",
    selectEmployee: "' . findtekst('586', $langId) . ' Medarbejder",
    selectCurrency: "' . findtekst('586', $langId) . ' ' . findtekst('776', $langId) . '",
    selectAmount: "' . findtekst('586', $langId) . ' ' . findtekst('934', $langId) . '",
    openItems: "Åbne Poster",
    close: "' . findtekst('2172', $langId) . '",
    search: "' . findtekst('913', $langId) . '...",
    searchAccount: "' . findtekst('913', $langId) . ' ' . strtolower(findtekst('43', $langId)) . ' / ' . strtolower(findtekst('914', $langId)) . '...",
    searchInvoice: "' . findtekst('913', $langId) . ' ' . strtolower(findtekst('643', $langId)) . ' / ' . strtolower(findtekst('138', $langId)) . '...",
    noResults: "Ingen resultater",
    code: "Kode",
    description: "' . findtekst('914', $langId) . '",
    initials: "' . findtekst('647', $langId) . '",
    name: "' . findtekst('138', $langId) . '",
    companyName: "' . findtekst('28', $langId) . '",
    accountNo: "' . findtekst('43', $langId) . '",
    invoiceNo: "' . findtekst('643', $langId) . '",
    date: "' . findtekst('635', $langId) . '",
    amount: "' . findtekst('934', $langId) . '",
    vat: "' . findtekst('770', $langId) . '",
    shortcut: "' . findtekst('1191', $langId) . '",
    balance: "Saldo",
    showing: "Viser",
    of: "af",
    previous: "' . findtekst('2598', $langId) . '",
    next: "' . findtekst('1200', $langId) . '",
    today: "' . findtekst('2773', $langId) . '",
    week: "' . findtekst('2669', $langId) . '",
    invoice: ' . jsString(array(findtekst('643', $langId))) . ',
    currency: ' . jsString(array(findtekst('776', $langId))) . ',
    debit: ' . jsString(array(findtekst('1000', $langId))) . ',
    credit: ' . jsString(array(findtekst('1001', $langId))) . ',
    undo: ' . jsString(array(findtekst('159', $langId))) . ',
    autofillFilled: ' . jsString(array(findtekst('7640|Udfyldt fra faktura', $langId))) . ',
    autofillDiffers: ' . jsString(array(findtekst('7641|Afviger fra fakturaen', $langId))) . ',
    autofillUseInvoice: ' . jsString(array(findtekst('7642|Brug fakturaens værdier', $langId))) . ',
    autofillLine: ' . jsString(array(findtekst('7643|linjen', $langId))) . ',
    prefixSearchHint: ' . jsString(array(findtekst('account.lookup.prefix_hint|Søger kun på begyndelsen af kontonr. og navn. Skriv mindst %s tegn for at søge i hele navnet.', $langId))) . ',
    shortSearchHint: ' . jsString(array(findtekst('account.lookup.too_short|Skriv mindst %s tegn for at søge.', $langId))) . ',
    letterOrDigitHint: ' . jsString(array(findtekst('account.lookup.no_letter_or_digit|Skriv et bogstav eller et tal for at søge.', $langId))) . '
};
</script>';
print '<script src="../javascript/datepickerDa.js"></script>';
print "<script LANGUAGE='javascript' TYPE='text/javascript' SRC='../javascript/confirmclose.js'></script>";
// SD-716: the paper-clip to the pool saves unsaved lines first. line is the line's id, or 'new' for the line typed at the bottom.
print '<script>
	function clipSaveThenPool(href, line) {
		var save = document.querySelector(\'input[name="save"]\');
		// A journal that was never saved has id 0 and the pool can\'t insert into it ("Ingen aktiv kassekladde"),
		// so it is saved first even when nothing was typed: the save creates the journal and opens the pool on it.
		var journalId = save && save.form ? save.form.querySelector(\'input[name="kladde_id"]\') : null;
		var journalSaved = journalId && parseInt(journalId.value, 10) > 0;
		if ((!docChange && journalSaved) || !save || !save.form) {
			document.location = href;
			return;
		}
		var after = save.form.querySelector(\'input[name="kkAfterSave"]\');
		if (!after) {
			after = document.createElement("input");
			after.type = "hidden";
			after.name = "kkAfterSave";
			save.form.appendChild(after);
		}
		after.value = String(line);
		docChange = false;
		if (typeof save.form.requestSubmit === "function") save.form.requestSubmit(save); else save.click();
	}
</script>';
// SD-701 Attached vouchers open in one named tab that later clicks reuse, so a tab moved to a second
// screen keeps showing the current voucher. The journal is not left, so there is no unsaved-changes prompt,
// unless the popup is blocked and the fallback navigates the journal tab.
// The tab is view-only (viewOnly=1), so the line cannot be edited in two places. Its "Administrér bilag"
// button calls openBilagManage() here, which brings the full attachment page into this tab instead.
/**
 * jsString() comes from includes/stdFunc/jsString.php, which std_func.php includes.
 *
 * @see jsString()
 */
$bilagUnsavedTxt = jsString(array(
	findtekst('5280|Obs - Du har ikke gemt.', $sprog_id), "\n ",
	findtekst('5281|Hvis du klikker OK mistes de sidste ændringer', $sprog_id)
));
print "<script>
	var bilagUnsavedTxt = $bilagUnsavedTxt;
	function openBilagTab(url) {
		var bilagTab = window.open(url + '&viewOnly=1', 'saldiBilag');
		if (bilagTab) {
			bilagTab.focus();
		} else {
			confirmClose(url, bilagUnsavedTxt);
		}
	}
	// Same prompt as confirmClose(), but returns whether the journal is left, so the tab only closes then
	function openBilagManage(url) {
		if (docChange && !confirm(bilagUnsavedTxt)) return false;
		document.location = url;
		return true;
	}
</script>";
print "<script LANGUAGE='JavaScript' TYPE='text/javascript' SRC='../javascript/overlib.js'></script>";
print '<link rel="stylesheet" type="text/css" href="../css/accountAutocomplete.css?v=4.1.7">';
print '<script src="../javascript/accountAutocomplete.js?v=4.1.20" defer></script>';
// SD-721: "Opret kreditor" in the lookup panel when a kreditor search finds nothing
include_once("../includes/kreditorFromCvr.php");
print kreditorCvrClientScript($sprog_id, '1');
print '<link rel="stylesheet" type="text/css" href="../css/invoiceReuse.css?v=1">';
print '<script src="../javascript/invoiceReuse.js?v=3" defer></script>';
// SD-715: the line being typed is checked too, not only the saved ones
print "<script>window.saldiInvoiceReuseJournal = { url: 'kassekladde_includes/invoiceReuseCheck.php' };</script>";
print "<script>
	function fokuser(that, fgcolor, bgcolor){
		that.style.color = fgcolor;
		that.style.backgroundColor = bgcolor;
		document.forms[0].fokus.value=that.name;
	}
	function defokuser(that, fgcolor, bgcolor){
		that.style.color = fgcolor;
		that.style.backgroundColor = bgcolor;
	}
	function rememberVatValue(field) {
		field.dataset.previousValue = field.value;
		if (document.forms[0] && document.forms[0].fokus) document.forms[0].fokus.value = field.name;
	}
	function handleVatChange(field) {
		if (document.forms[0] && document.forms[0].fokus) document.forms[0].fokus.value = field.name;
		var match = field.name.match(/^(dvat|kvat)(\\d+)$/);
		var other = null;
		if (match && document.forms[0]) {
			var otherName = (match[1] === 'dvat' ? 'kvat' : 'dvat') + match[2];
			other = document.forms[0].elements[otherName];
			if (field.value !== '') {
				var exemptField = document.forms[0].elements['moms' + match[2]];
				if (exemptField) exemptField.checked = false;
			}
		}
		if (other && ((field.value === '' && other.value !== '') || (field.value !== '' && other.value === ''))) {
			if (!confirm('Der er kun angivet moms i det ene momsfelt. Er det tilsigtet?')) {
				field.value = field.dataset.previousValue || '';
			}
		}
		field.dataset.previousValue = field.value;
		docChange = true;
	}
	function handleVatExempt(field) {
		var match = field.name.match(/^moms(\\d+)$/);
		if (!match || !document.forms[0]) return;
		var debitVat = document.forms[0].elements['dvat' + match[1]];
		var creditVat = document.forms[0].elements['kvat' + match[1]];
		[debitVat, creditVat].forEach(function(vatField) {
			if (!vatField) return;
			vatField.value = field.checked ? '' : (vatField.dataset.accountVat || '');
			vatField.dataset.previousValue = vatField.value;
		});
		if (document.forms[0].fokus) document.forms[0].fokus.value = field.name;
		docChange = true;
	}
</script>";
print '<script src="../javascript/Sortable.min.js"></script>';
include("kassekladde_includes/moveButton.php");
include("kassekladde_includes/moveButtonStyle.php");
########################

// Handle AJAX duplicate line request
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'duplicate_line'
) {
   include("kassekladde_includes/duplicate_line.php");
}

// Handle AJAX VAT lookup request
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'lookup_vat'
) {
    $kontonr = scalar_input_text(if_isset($_POST, '', 'kontonr'));
    $regnaar_vat = scalar_input_text(if_isset($_POST, '', 'regnaar'));
    $vat = '';
    if (is_account_number($kontonr) && is_account_number($regnaar_vat)) {
        $qtxt = "select moms from kontoplan where kontonr='" . (int)$kontonr . "' and regnskabsaar='" . (int)$regnaar_vat . "'";
        $query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
        if ($row = db_fetch_array($query)) {
            $vat = trim(if_isset($row['moms'], ''));
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['vat' => $vat]);
    exit;
}


$kk_toggle_cols = array(
    'vat_d' => 'Moms (Debet)',
    'vat_k' => 'Moms (Kredit)',
    'afd'   => 'Afd.',
    'ansat' => 'Ansat',
);
// Panel-sektioner i det blaa kontoopslag - ikke tabelkolonner, men gemmes/fravaelges via samme mekanisme
$kk_panel_opts = array('ac_forslag', 'ac_opslag');
// Switches that are off by default and stored when on (SD-721: kred_auto, "Opret kreditor automatisk")
$kk_user_opts = array('kred_auto');
// Switches that are on by default and stored when off (SD-722: modk_off, "Udfyld modkonto automatisk")
$kk_user_optouts = array('modk_off');
// SD-726: the shortcut profile ("Ctrl + pil op/ned"), stored as sc.<choice>=<value> with the options above
include_once(__DIR__ . '/kassekladde_includes/shortcutProfile.php');


// (int)$bruger_id != 0: revisor/admin sessions have bruger_id = -1 (online.php) and must also
// keep their choices - same self-consistent behaviour as the USET user settings.
if (isset($_POST['save_kk_cols']) && isset($bruger_id) && (int)$bruger_id != 0) {
    $parts = array_filter(array_map('trim', explode(',', (string)$_POST['save_kk_cols'])));
    $clean = array();
    foreach ($parts as $p) {
        if (array_key_exists($p, $kk_toggle_cols) || in_array($p, $kk_panel_opts, true) || in_array($p, $kk_user_opts, true) || in_array($p, $kk_user_optouts, true) || kkShortcutToken($p)) $clean[] = $p;
    }
    $cols_str = db_escape_string(implode(',', $clean));
    $exists = db_fetch_array(db_select("select id from grupper where ART='KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__));
    if ($exists) {
        db_modify("update grupper set box3='$cols_str' where ART='KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__);
    } else {
        db_modify("insert into grupper (beskrivelse,art,kode,kodenr,box3) values ('Kassekladde','KASKL','1','$bruger_id','$cols_str')", __FILE__ . " linje " . __LINE__);
    }
    header('Content-Type: application/json');
    echo json_encode(array('ok' => true));
    exit;
}


// Columns hidden until the user chooses in the gear box. box3 is NULL until the first choice;
// an empty box3 is a choice too ("Vis alle"), so it shows every column.
$kk_default_hidden = array('vat_d', 'vat_k', 'afd', 'ansat');
$kk_hidden_cols = $kk_default_hidden;
$kk_panel_hidden = array();
$kk_opts_on = array();
$kk_opts_off = array();
$kk_shortcuts = kkShortcutProfile('');
if (isset($bruger_id) && (int)$bruger_id != 0) {
    $kk_r = db_fetch_array(db_select("select box3 from grupper where ART='KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__));
    if ($kk_r && $kk_r['box3'] !== null) $kk_hidden_cols = array();
    if ($kk_r && trim((string)$kk_r['box3']) !== '') {
        foreach (explode(',', $kk_r['box3']) as $c) {
            $c = trim($c);
            if (array_key_exists($c, $kk_toggle_cols)) $kk_hidden_cols[] = $c;
            elseif (in_array($c, $kk_panel_opts, true)) $kk_panel_hidden[] = $c;
            elseif (in_array($c, $kk_user_opts, true)) $kk_opts_on[] = $c;
            elseif (in_array($c, $kk_user_optouts, true)) $kk_opts_off[] = $c;
        }
        $kk_shortcuts = kkShortcutProfile($kk_r['box3']);
    }
}


#######################
$page_display = true;
if (!isset($tidspkt))
	$tidspkt = 0;
if (!isset($row['tidspkt']))
	$row['tidspkt'] = null;
$kksort    = null;
$kkdir     = null;
$returside = null;

$visipop = if_isset($_GET, null, 'visipop');
$udskriv = if_isset($_GET, null, 'udskriv');
// The print view (udskriv) never takes or renews the journal lock
if ($tjek = ($udskriv ? null : if_isset($_GET, null, 'tjek'))) {
	$tidspkt = microtime();
	list($a, $b) = explode(" ", $tidspkt);
	$qtxt = "select bogfort,tidspkt,hvem from kladdeliste where (bogfort = '-' or bogfort = 'S') and id = $tjek";
	$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	if (isset($row['tidspkt'])) {
		list($a, $c) = explode(" ", $row['tidspkt']);
		if (($b - $c < 3600) && ($row['hvem'] != $brugernavn)) {
			$alert1 = findtekst('1577|Kladden er i brug af', $sprog_id); //Kladden er i brug af
			print "<body onLoad=\"javascript:alert('$alert1 $row[hvem]')\">"; #20210720
			if ($popup || $visipop)
				print "<meta http-equiv='refresh' content='0;URL=../includes/luk.php'>";
			else
				print "<meta http-equiv='refresh' content='0;URL=../finans/kladdeliste.php'>";
		} else {
			$page_display = false;
			$a--;
			$tidspkt = $a . " " . $b; #der fratraekkes 1. sec af hensyn til refreshtjek;
			db_modify("update kladdeliste set hvem = '$brugernavn',tidspkt='$tidspkt' where id = '$tjek'", __FILE__ . " linje " . __LINE__);
		}
	}
	/*
	if (db_fetch_array(db_select("select id from tmpkassekl where kladde_id='$tjek'", __FILE__ . " linje " . __LINE__)))
		$fejl = 1;
	else
		$fejl = 0;
	*/
	if ($r = db_fetch_array(db_select("select * from grupper where ART = 'KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__))) {
		$kksort = $r['box1'];
		$kontrolkonto = $r['box2'];
		$kkdir = $r['box4'] ? $r['box4'] : 'asc';
	} else {
		db_modify("insert into grupper (beskrivelse,art,kode,kodenr) values ('Kassekladde','KASKL','1','$bruger_id')", __FILE__ . " linje " . __LINE__);
	}
}

$ompost             = isset($_GET['ompost'])     ? $_GET['ompost']     : Null;
$move_up            = isset($_GET['move_up'])    ? $_GET['move_up']    : null;
$move_down          = isset($_GET['move_down'])  ? $_GET['move_down']  : null;
$move_bilag         = isset($_GET['move_bilag']) ? $_GET['move_bilag'] : null;
$move_date          = isset($_GET['move_date'])  ? $_GET['move_date']  : null;
$move_pos           = isset($_GET['move_pos'])   ? $_GET['move_pos']   : null;
$kladde_id_from_get = isset($_GET['kladde_id'])  ? $_GET['kladde_id']  : null;

if (($move_up || $move_down) && $move_bilag && $move_date && $move_pos && $kladde_id_from_get) {
    $direction = $move_up ? 'up' : 'down';
    moveEntryByBilag($move_bilag, $move_date, $move_pos, $direction, $kladde_id_from_get);
    header("Location: kassekladde.php?kladde_id=$kladde_id_from_get&tjek=$kladde_id_from_get");
    exit;
}

if ($ompost)
	ompost($ompost);



$kladde_id = isset($_POST['kladde_id']) ? $_POST['kladde_id'] : 0;
$antal_ny  = isset($_POST['antal_ny'])  ? $_POST['antal_ny']  : 0;
$h = $antal_ny * 10 + 100;

?>
<script type="text/javascript">
<!--
function simuler(){
window.open("../finans/bogfor.php?kladde_id=<?php echo $kladde_id ?>&funktion=simuler","","width=800,height=600,scrollbars=1,resizable=1")
}
//-->
</script>
<script type="text/javascript">
<!--
function bogfor() {
	window.open("../finans/bogfor.php?kladde_id=<?php echo $kladde_id ?>","","width=800,height=600,scrollbars=1,resizable=1")
}
//-->
</script>

<?php
$r = db_fetch_array(db_select("select box4,box10 from grupper where art = 'DIV' and kodenr = '2'", __FILE__ . " linje " . __LINE__)); #20140624
($r['box4'])  ? $forskellige_datoer = 1 : $forskellige_datoer = 0;
($r['box10']) ? $vis_bet_id = 1         : $vis_bet_id = 0;
if ($_GET) {
	$returside = ifset($_GET, 'returside', null);
	// A card opened from a journal row (SD-698) appends returside=<this journal> to its Tilbage link;
	// as the journal's own back target that would loop, so fall back to the default.
	if ($returside && basename((string)parse_url($returside, PHP_URL_PATH)) == 'kassekladde.php') $returside = null;
	if (!$returside)           $returside = "../finans/kladdeliste.php";
	if (isset($_GET['fokus'])) $fokus     = $_GET['fokus'];
	$sort            =       ifset($_GET, 'sort', null);
	$kksort          =       ifset($_GET, 'kksort', null); #sortering i kassekladde
	$kkdir_get       =       ifset($_GET, 'kkdir', null);
	$kladde_id       = (int) ifset($_GET, 'kladde_id', 0);
	$funktion        =       ifset($_GET, 'funktion', null);
	$x               = (int) ifset($_GET, 'x', 0);
	$id[$x]          =       ifset($_GET, 'id', null);
	$lobenr[$x]      =       ifset($_GET, 'lobenr', null);
	$kladde_id       = (int) ifset($_GET, 'kladde_id', 0);
	# SST-934 a typed 0 comes back from a lookup as '00' (bilagFromInput()); every other value stays an integer
	$bilag[$x]       = (ifset($_GET, 'bilag', '') === '00') ? '00' : (int) ifset($_GET, 'bilag', 0);
	$dato[$x]        =       ifset($_GET, 'dato', '');
	$beskrivelse[$x] =       ifset($_GET, 'beskrivelse', '');
	$d_type[$x]      =       ifset($_GET, 'd_type', '');
	$debet[$x]       =       ifset($_GET, 'debet', '');
	$k_type[$x]      =       ifset($_GET, 'k_type', '');
	$kredit[$x]      =       ifset($_GET, 'kredit', '');
	$debetvat_param  = 		 ifset($_GET, 'dvat', null);
	$kreditvat_param = 		 ifset($_GET, 'kvat', null);
	$faktura[$x]     =       ifset($_GET, 'faktura', '');
	$belob[$x]       =       ifset($_GET, 'belob', '');
	$momsfri[$x]     =       ifset($_GET, 'momsfri', '');
	$afd[$x]         =       ifset($_GET, 'afd', '');
	$projekt[$x]     =       ifset($_GET, 'projekt', '');
	$ansat[$x]       =       ifset($_GET, 'ansat', '');
	$valuta[$x]      =       ifset($_GET, 'valuta', '');
	// SD-730: the open-posts links (an invoice row, Indsæt, Luk) carry these, so the line keeps them
	if (isset($_GET['forfaldsdato'])) $forfaldsdato[$x] = db_escape_string(trim((string)$_GET['forfaldsdato']));
	if (isset($_GET['betal_id']))     $betal_id[$x]     = db_escape_string(trim((string)$_GET['betal_id']));
	$find            =       ifset($_GET, 'find', '');
	$beskrivelse[$x] =  trim(ifset($beskrivelse, $x, ''));
	$d_type[$x]      =  trim(ifset($d_type, $x, ''));
	$debet[$x]       =  trim(ifset($debet, $x, ''));
	$k_type[$x]      =  trim(ifset($k_type, $x, ''));
	$kredit[$x]      =  trim(ifset($kredit, $x, ''));
	$faktura[$x]     =  trim(ifset($faktura, $x, ''));
	$belob[$x]       =  trim(ifset($belob, $x, ''));
	$existing_row = null;

	// Persistent Sorting (SST-856): only a click on a header link carries a direction, so only that may
	// replace the sorting the user chose. A form action sends kksort without kkdir and used to write
	// 'asc' here, which reset a descending sort on every Gem, Enter, Opslag, Udlign, Simuler and Bogfoer.
	$kk_sort_click = kk_sort_click($kksort, $kkdir_get);
	if ($kk_sort_click !== null) {
		$kkdir = $kk_sort_click['dir'];
		if (!$udskriv) db_modify("update grupper set box1='" . db_escape_string($kk_sort_click['sort']) . "', box4='" . db_escape_string($kk_sort_click['dir']) . "' where ART='KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__);
	}

	if ($kladde_id && ($id[$x] || $lobenr[$x] || $x)) {
		if ($id[$x]) {
			$qtxt = "select d_type,debet,debetvat,k_type,kredit,kreditvat from tmpkassekl where id='" . db_escape_string($id[$x]) . "' and kladde_id='$kladde_id'";
		} elseif ($lobenr[$x]) {
			$qtxt = "select d_type,debet,debetvat,k_type,kredit,kreditvat from tmpkassekl where lobenr='" . db_escape_string($lobenr[$x]) . "' and kladde_id='$kladde_id'";
		} else {
			$qtxt = "select d_type,debet,debetvat,k_type,kredit,kreditvat from tmpkassekl where lobenr='$x' and kladde_id='$kladde_id'";
		}
		$existing_row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	}

	$debetvat[$x] = resolve_lookup_vat_code(
		$debetvat_param,
		$debet[$x],
		$d_type[$x],
		ifset($existing_row, 'debet', ''),
		ifset($existing_row, 'd_type', ''),
		ifset($existing_row, 'debetvat', ''),
		$momsfri[$x],
		$regnaar,
		$vat_codes
	);
	$kreditvat[$x] = resolve_lookup_vat_code(
		$kreditvat_param,
		$kredit[$x],
		$k_type[$x],
		ifset($existing_row, 'kredit', ''),
		ifset($existing_row, 'k_type', ''),
		ifset($existing_row, 'kreditvat', ''),
		$momsfri[$x],
		$regnaar,
		$vat_codes
	);

	if (!isset($forfaldsdato[$x]))
		$forfaldsdato[$x] = '';
	if (!isset($betal_id[$x]))
		$betal_id[$x] = '';

	$lookupFiles = array(
		'debitorLookup'  => 'debitorLookup.php',
		'creditorLookup' => 'creditorLookup.php',
	);
	// The column headers of both lookups; the lookups put «sort» straight into ORDER BY.
	$lookupSorts = array('kontonr', 'firmanavn', 'addr1', 'addr2', 'postnr', 'bynavn', 'kontakt', 'tlf');
	if ($sort !== null && $sort !== '' && $funktion !== null && $funktion !== '') {
		if (!is_string($funktion) || !isset($lookupFiles[$funktion]) || !in_array($sort, $lookupSorts, true)) {
			// Not one of the two lookups with one of their column names: show the journal as it is stored, before the
			// line values in the address can reach the staged line. (The Åbne poster column links, funktion=openpost,
			// used to die here with a fatal error.)
			print "<meta http-equiv='refresh' content='0;URL=../finans/kassekladde.php?kladde_id=$kladde_id'>";
			exit;
		}
		if (!function_exists($funktion)) {
			include_once(__DIR__ . '/kassekladde_includes/' . $lookupFiles[$funktion]);
		}
		$funktion($find, $sort, $fokus, $x, $id[$x], $kladde_id, $bilag[$x], $dato[$x], $beskrivelse[$x], $d_type[$x], $debet[$x], $k_type[$x], $kredit[$x], $faktura[$x], $belob[$x], $momsfri[$x], $afd[$x], $projekt[$x], $ansat[$x], $valuta[$x], $forfaldsdato[$x], $betal_id[$x], $lobenr[$x]);
	}
	$y = 0;
	$query = db_select("select kontonr from kontoplan where kontotype != 'H' and kontotype != 'Z' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		$y++;
		$kontonr[$y] = trim($row['kontonr']);
	}
	if ($kladde_id) {
		$qtxt = "select bogfort from kladdeliste where id = $kladde_id"; #echo __line__." $qtxt<br>";
		$r    = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r['bogfort'] == '-' && ($id[$x]) || ($lobenr[$x] || ($x))) {
			// MB-81 Back from a lookup, this request updates the staged lines and may save them (opdater()), so it takes
			// the journal lock first; the render below keeps using it
			kkJournalLock($kladde_id);
			if ($id[$x]) {
				$qtxt = "update tmpkassekl set beskrivelse='" . db_escape_string($beskrivelse[$x]) . "',d_type='$d_type[$x]', ";
				$qtxt.= "debet='$debet[$x]', k_type='$k_type[$x]', kredit='$kredit[$x]', faktura='" . db_escape_string($faktura[$x]) . "',";
				$qtxt.= "amount='$belob[$x]', debetvat='$debetvat[$x]', kreditvat='$kreditvat[$x]', momsfri='$momsfri[$x]', afd='$afd[$x]', projekt='$projekt[$x]', ansat='$ansat[$x]',";
				$qtxt.= "valuta='$valuta[$x]',forfaldsdate='$forfaldsdato[$x]',betal_id='$betal_id[$x]' ";
				$qtxt.= "where id='$id[$x]' and kladde_id='$kladde_id'";
			} elseif ($lobenr[$x]) {
				$qtxt = "update tmpkassekl set bilag='$bilag[$x]',beskrivelse='" . db_escape_string($beskrivelse[$x]) . "',d_type='$d_type[$x]',";
				$qtxt.= "debet='$debet[$x]', k_type='$k_type[$x]', kredit='$kredit[$x]', faktura='" . db_escape_string($faktura[$x]) . "',";
				$qtxt.= "amount='$belob[$x]', debetvat='$debetvat[$x]', kreditvat='$kreditvat[$x]', momsfri='$momsfri[$x]', afd='$afd[$x]', projekt='$projekt[$x]', ansat='$ansat[$x]',";
				$qtxt.= "valuta='$valuta[$x]',forfaldsdate='$forfaldsdato[$x]',betal_id='$betal_id[$x]' ";
				$qtxt.= "where lobenr='$lobenr[$x]' and kladde_id='$kladde_id'";
			} else {
				$qtxt = "update tmpkassekl set bilag='$bilag[$x]',d_type='$d_type[$x]', debet='$debet[$x]', k_type='$k_type[$x]', ";
				$qtxt.= "kredit='$kredit[$x]', faktura='" . db_escape_string($faktura[$x]) . "', amount='$belob[$x]', debetvat='$debetvat[$x]', kreditvat='$kreditvat[$x]', momsfri='$momsfri[$x]',";
				$qtxt.= "afd='$afd[$x]', projekt='$projekt[$x]', ansat='$ansat[$x]', valuta='$valuta[$x]',forfaldsdate='$forfaldsdato[$x]',";
				$qtxt.= "betal_id='$betal_id[$x]' where lobenr='$x' and kladde_id='$kladde_id'";
			}
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			kontroller($id[$x], $bilag[$x], $dato[$x], $beskrivelse[$x], $d_type[$x], $debet[$x], $k_type[$x], $kredit[$x], $faktura[$x], $belob[$x], $momsfri[$x], $debetvat[$x], $kreditvat[$x], $kladde_id, $afd[$x], $projekt[$x], $ansat[$x], $valuta[$x], $forfaldsdato[$x], $betal_id[$x], $x);
			// Back from a lookup page (an invoice row, Indsæt, an account). The lookup POST staged and checked the other lines and
			// this line was checked just above, so this GET may move them into the journal like a save.
			if (!empty($_SESSION['kk_lookup_staged'][$kladde_id])) $kkStaged = true;
		}
		if ($fejl)
			$submit = 'save';
	}
	if ($r = db_fetch_array(db_select("select * from grupper where ART = 'KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__))) {
		if (!$kksort) $kksort = $r['box1'];
		$kontrolkonto = $r['box2'];
		$kkdir = $r['box4'] ? $r['box4'] : 'asc';
	}
}

if ($_POST) {
	if (isset($_POST['copy2new']) && $_POST['copy2new'])     $submit = 'copy2new';
	elseif (isset($_POST['import']) && $_POST['import'])     $submit = 'import';
	elseif (isset($_POST['lookup']) && $_POST['lookup'])     $submit = 'lookup';
	elseif (isset($_POST['doPost']) && $_POST['doPost'])     $submit = 'doPost';
	elseif (isset($_POST['revert']) && $_POST['revert'])     $submit = 'revert';
	elseif (isset($_POST['offset']) && $_POST['offset'])     $submit = 'offset';
	elseif (isset($_POST['save']) && $_POST['save'])         $submit = 'save';
	elseif (isset($_POST['simulate']) && $_POST['simulate']) $submit = 'simulate';
	elseif (isset($_POST['upload']) && $_POST['upload'])     $submit = 'upload';
	else $submit   = trim(if_isset($_POST['submit'], ''));
	$tidspkt       = if_isset($_POST['tidspkt']);
	$kladde_id     = journalSaveTarget($_SESSION, $kk_form_key, (int)ifset($_POST, 'kladde_id', 0));
	# SST-888 (review) the replay is decided before the staging table is touched: an exact resend must not
	# clear the lines a refused save left staged, or they would vanish from the form the resend renders.
	$kk_replay = false;
	# SST-888 (review) the payload is computed for every save: the journal a first save creates has no id
	# yet, and without the payload a resend of that save was not recognised at all. The comparison needs
	# the id, which journalSaveTarget() resolves from the session for exactly that resend.
	if ($submit == 'save') {
		$kk_payload = md5(serialize($_POST));
		if ($kladde_id && isset($_SESSION['kk_last_save'][$kladde_id]) && $_SESSION['kk_last_save'][$kladde_id] === $kk_payload) {
			$kk_replay = true;
		}
	}
	// SD-716: the paper-clip saved first and wants the pool afterwards (clipSaveThenPool)
	$kkAfterSave   = (string)ifset($_POST, 'kkAfterSave', '');
	// A clip dropped on the new line: link that line's documents to the line the save inserts from form row kkLinkRow
	$kkLinkFrom    = (int)ifset($_POST, 'kkLinkFrom', 0);
	$kkLinkRow     = (int)ifset($_POST, 'kkLinkRow', 0);
	$ny_dato       = if_isset($_POST['ny_dato']);
	$vend_fortegn  = if_isset($_POST['vend_fortegn']);
	$kontrolkonto  = trim(if_isset($_POST['kontrolkonto'], ''));
	$bilagsnr      = if_isset($_POST['bilagsnr']);
	$kladdenote    = db_escape_string(trim(if_isset($_POST['kladdenote'], '')));
	$ny_kladdenote = db_escape_string(trim(if_isset($_POST['ny_kladdenote'], '')));
	$antal_ny      = if_isset($_POST['antal_ny']);
	$antal_ex      = if_isset($_POST['antal_ex']);
	$antal         = 0;
	$fokus         = if_isset($_POST['fokus']);
	#$momsfri       = if_isset($_POST['momsfri']);
	$id            = if_isset($_POST['id']);
	$gl_transdate  = if_isset($_POST['transdate']);
	$gl_transdate_by_id = array(); // line id => the date it was drawn with; the post-save render can draw it on another row
	foreach ((array) $gl_transdate as $kkRow => $kkDrawnDate) {
		if (!empty($id[$kkRow])) $gl_transdate_by_id[(int) $id[$kkRow]] = $kkDrawnDate;
	}
	if ($kladde_id) {
	#		if ($r=db_fetch_array(db_select("select id from kladdeliste where bogfort='S' and id='$kladde_id'",__FILE__ . " linje " . __LINE__))) {
	#			 $alerttekst= findtekst('1417|Annullerer simulering for denne kladde', $sprog_id);
	#			 alert('a'.$alerttekst);
	#		}
		// MB-81 Another save of this journal finishes first: tmpkassekl is shared by the journal's saves
		kkJournalLock($kladde_id);
		if (!$kk_replay) {
			db_modify("delete from tmpkassekl where kladde_id=$kladde_id", __FILE__ . " linje " . __LINE__);
			// This request stages the lines itself, so opdater() below may move them into the journal
			$kkStaged = true;
			// A lookup page opened before this request no longer returns to the lines it replaces (see 'lookup' below)
			unset($_SESSION['kk_lookup_staged'][$kladde_id]);
		}
		if (isset($_POST['cancelSimulation']) && $_POST['cancelSimulation']) {
			db_modify("delete from simulering where kladde_id=$kladde_id", __FILE__ . " linje " . __LINE__);
			$qtxt = "update kladdeliste set bogfort = '-', bogforingsdate = NULL, bogfort_af = '' where id = '$kladde_id' and bogfort = 'S'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}
	$qtxt = "update grupper set box2='$kontrolkonto' where ART='KASKL' and kode='1' and kodenr='$bruger_id'";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	$qtxt = "select * from grupper where ART = 'bilag' and (box6 ='on' or (box1 !='' and box2 !='' and box3 !=''))";
	($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $vis_bilag = 1 : $vis_bilag = 0;
	$vis_bilag = 1; # 20260410
	(isset($r['box6']) && $r['box6'] == 'on') ? $intern_bilag = 1 : $intern_bilag = 0;
	(db_fetch_array(db_select("select * from grupper where ART = 'AFD'", __FILE__ . " linje " . __LINE__))) ? $vis_afd = 1 : $vis_afd = 0;
	(db_fetch_array(db_select("select * from grupper where ART = 'PRJ'", __FILE__ . " linje " . __LINE__))) ? $vis_projekt = 1 : $vis_projekt = 0;
	(db_fetch_array(db_select("select * from grupper where ART = 'VK'",  __FILE__ . " linje " . __LINE__))) ? $vis_valuta = 1 : $vis_valuta = 0;
	for ($x = 1; $x <= $antal_ny; $x++) {
		$dato[$x] = $beskrivelse[$x] = $d_type[$x] = $debet[$x] = $k_type[$x] = $kredit[$x] = $faktura[$x] = NULL;
		$belob[$x] = $momsfri[$x] = $afd[$x] = $projekt[$x] = $ansat[$x] = $valuta[$x] = $forfaldsdato[$x] = $betal_id[$x] = NULL;

		$y = "bila" . $x;
		# SST-934 an empty field is read as '0' (PHR 02.09.06) and is given the journal's next number when saved;
		# a typed 0 is carried as '00', so it is saved as 0
		$bilag[$x] = bilagFromInput(if_isset($_POST[$y], ''));
		// MB-81 The number the page proposed on this line, so opdater() can tell a kept proposal from a typed number
		$bilagForslag[$x] = (int)ifset($_POST, "bilf$x", 0);
		# SST-906 (review) and the date that proposal was drawn for, so the save can tell a proposal from another
		# fiscal year than the one the line is now dated in
		$bilagForslagDato[$x] = trim((string)ifset($_POST, "bilfd$x", ''));
		$y = "dato" . $x;
		$dato[$x] = trim(if_isset($_POST[$y], ''));
		if (substr($dato[$x], 4, 1) == '-' && substr($dato[$x], 7, 1) == '-') {
			$dato[$x] = dkdato($dato[$x]);
		}
		$y = "besk" . $x;
		$beskrivelse[$x] = trim(if_isset($_POST[$y], '')); #20130731
		while (strpos($beskrivelse[$x], "  "))
			$beskrivelse[$x] = str_replace("  ", " ", $beskrivelse[$x]);
		#		while (strpos($beskrivelse[$x],"''")) $beskrivelse[$x]=str_replace("''","'",$beskrivelse[$x]); #20130731
		$y = "d_ty" . $x;
		$d_type[$x] = substr(strtoupper(if_isset($_POST[$y], '')), 0, 1);
		$y = "debe" . $x;
		$debet[$x] = trim(if_isset($_POST[$y], ''));
		$y = "k_ty" . $x;
		$k_type[$x] = substr(strtoupper(if_isset($_POST[$y], '')), 0, 1);
		$y = "kred" . $x;
		$kredit[$x] = trim(if_isset($_POST[$y], ''));
		$y = "moms" . $x;
		$momsfri[$x] = if_isset($_POST[$y]);
		$debetvat_field = "dvat" . $x;
		$kreditvat_field = "kvat" . $x;
		$submitted_debetvat = trim((string)if_isset($_POST[$debetvat_field], ''));
		$submitted_kreditvat = trim((string)if_isset($_POST[$kreditvat_field], ''));
		if ($momsfri[$x]) {
			$submitted_debetvat = '';
			$submitted_kreditvat = '';
		} elseif ($submitted_debetvat !== '' || $submitted_kreditvat !== '') {
			$momsfri[$x] = '';
		}
		$y = $debetvat_field;
		$debetvat[$x] = resolve_post_vat_code(
			if_isset($id, 0, $x),
			'debetvat',
			$debet[$x],
			$d_type[$x],
			$submitted_debetvat,
			$momsfri[$x],
			$submitted_kreditvat !== '',
			$regnaar,
			$vat_codes
		);
		if ($fokus === $y && !$momsfri[$x] && $submitted_debetvat === '' && $debetvat[$x] !== '') {
			$vat_reset_notice = "Momskoden er sat tilbage til {$debetvat[$x]}, fordi linjen ikke er markeret som momsfri.";
		}
		$y = $kreditvat_field;
		$kreditvat[$x] = resolve_post_vat_code(
			if_isset($id, 0, $x),
			'kreditvat',
			$kredit[$x],
			$k_type[$x],
			$submitted_kreditvat,
			$momsfri[$x],
			$submitted_debetvat !== '',
			$regnaar,
			$vat_codes
		);
		if ($fokus === $y && !$momsfri[$x] && $submitted_kreditvat === '' && $kreditvat[$x] !== '') {
			$vat_reset_notice = "Momskoden er sat tilbage til {$kreditvat[$x]}, fordi linjen ikke er markeret som momsfri.";
		}
		$y = "fakt" . $x;
		$faktura[$x] = trim(if_isset($_POST[$y], '')); #20130731
		$y = "belo" . $x;
		$belob[$x] = if_isset($_POST[$y]);
		$y = "dkka" . $x;
		$dkkamount[$x] = if_isset($_POST[$y]);
		$y = "afd_" . $x;
		$afd[$x] = trim(if_isset($_POST[$y], ''));
		$y = "proj" . $x;
		$projekt[$x] = trim(if_isset($_POST[$y], ''));
		$y = "meda" . $x;
		$ansat[$x] = trim(if_isset($_POST[$y], ''));
		$y = "valu" . $x;
		$valuta[$x] = strtoupper(if_isset($_POST[$y], ''));
		$y = "forf" . $x;
		$forfaldsdato[$x] = trim(if_isset($_POST[$y], ''));
		$y = "b_id" . $x;
		$betal_id[$x] = trim(if_isset($_POST[$y], ''));
		if (is_numeric($bilag[$x])) { #20230302 - you can't subtract 1 from a string
			if (
				$submit != 'lookup' && (!$bilag[$x] || $bilag[$x] == $bilag[$x - 1] || $bilag[$x] - 1 == $bilag[$x - 1])
				&& (!$dato[$x] || $dato[$x] == $dato[$x - 1]) && (!$beskrivelse[$x] || $beskrivelse[$x] == $beskrivelse[$x - 1])
				&& !$d_type[$x] && !$k_type[$x] && !$debet[$x] && !$kredit[$x] && !$faktura[$x] && !$belob[$x]
			) {
				$bilag[$x] = '-'; #20170418
				$dato[$x] = ''; # 20251217 Clear date when row marked for deletion - fixes empty rows showing date/amount/currency
			} elseif (
				$submit != 'lookup' && (!$bilag[$x] || $bilag[$x] == $bilag[$x - 1]) && (!$dato[$x] || $dato[$x] == $dato[$x - 1])
				&& (!$beskrivelse[$x] || $beskrivelse[$x] == $beskrivelse[$x - 1]) && !$d_type[$x] && !$k_type[$x] && !$debet[$x]
				&& !$kredit[$x] && !$faktura[$x] && !$belob[$x]
			) {
				$bilag[$x] = '-'; #20230302
				$dato[$x] = ''; # 20251217 Clear date when row marked for deletion - fixes empty rows showing date/amount/currency
			}
		} elseif (!$bilag[$x] && !$dato[$x] && !$beskrivelse[$x] && !$d_type[$x] && !$k_type[$x] && !$debet[$x] && !$kredit[$x])
			$bilag[$x] = '-';
		elseif ($bilag[$x - 1] == '-' && $dato[$x] == $dato[$x - 2] && !$beskrivelse[$x] && !$d_type[$x] && !$k_type[$x] && !$debet[$x] && !$kredit[$x]) {
			$bilag[$x] = '-'; # 20170419
			$dato[$x] = ''; # 20251217 Clear date when row marked for deletion - fixes empty rows showing date/amount/currency
		}
		if (($bilag[$x] == "-*")) $sletrest = 1;
		if ($sletrest) $bilag[$x] = '-';
		if (($bilag[$x] == "=*")) $restlig = 1;
		if ($restlig)  $bilag[$x] = '=';
		if ($bilag[$x] == "=")               $bilag[$x]        = $bilag[$x - 1];
		if ($bilag[$x] == "+")               $bilag[$x]        = $bilag[$x - 1] + 1;
		if (substr($bilag[$x], 0, 1) == "+") $bilag[$x]        = $bilag[$x - 1] + 1;
		# 20251217 OLD CODE - date was copied even for deleted rows causing empty rows to show date/amount/currency
		# if (!$dato[$x] || $dato[$x] == '=')  $dato[$x]         = $dato[$x - 1];
		# 20251217 NEW CODE - Don't copy date for rows marked for deletion (bilag = '-')
		if ($bilag[$x] != '-' && (!$dato[$x] || $dato[$x] == '='))  $dato[$x] = $dato[$x - 1];
		if ($beskrivelse[$x] == "=")         $beskrivelse[$x]  = $beskrivelse[$x - 1];
		if ($d_type[$x] == "=")              $d_type[$x]       = $d_type[$x - 1];
		if ($debet[$x] == "=")               $debet[$x]        = $debet[$x - 1];
		if ($k_type[$x] == "=")              $k_type[$x]       = $k_type[$x - 1];
		if ($kredit[$x] == "=")              $kredit[$x]       = $kredit[$x - 1];
		if ($faktura[$x] == "=")             $faktura[$x]      = $faktura[$x - 1];
		if ($belob[$x] == "=")               $belob[$x]        = $belob[$x - 1];
		if ($afd[$x] == "=")                 $afd[$x]          = $afd[$x - 1];
		if ($ansat[$x] == "=")               $ansat[$x]        = $ansat[$x - 1];
		if ($projekt[$x] == "=")             $projekt[$x]      = $projekt[$x - 1];
		if ($forfaldsdato[$x] == "=")        $forfaldsdato[$x] = $forfaldsdato[$x - 1];
		if ($betal_id[$x] == "=")            $betal_id[$x]     = $betal_id[$x - 1];
		if ((!$dato[$x]) && (($beskrivelse[$x]) || ($debet[$x]) || ($kredit[$x]))) $dato[$x] = date("d-m-Y");
		if ($bilag[$x] != $bilag[$x - 1])    $kontrolsum       = 0;
		if ($debet[$x])                      $kontrolsum       = $kontrolsum + $dkkamount[$x];
		if ($kredit[$x])                     $kontrolsum       = $kontrolsum - $dkkamount[$x];
		$bilagssum[$x] = $kontrolsum;
		# fjerner autogenererede linjer hvis bilaget er i balance
		if (!$kontrolsum && !$d_type[$x] && !$k_type[$x] && !$debet[$x] && !$kredit[$x] && $bilag[$x] == $bilag[$x - 1] && $dato[$x] == $dato[$x - 1] && $beskrivelse[$x] == $beskrivelse[$x - 1]) {
			$bilag[$x] = "-";
			$dato[$x] = ''; # 20251217 Clear date when row marked for deletion - fixes empty rows showing date/amount/currency
		}
		if ((!$sletslut) && ($bilag[$x] == "->")) {
			$sletstart = $x;
			$bilag[$x] = "-";
			$dato[$x] = ''; # 20251217 Clear date when row marked for deletion - fixes empty rows showing date/amount/currency
		}
		if ($bilag[$x] == "<-") {
			$bilag[$x] = "-";
			$dato[$x] = ''; # 20251217 Clear date when row marked for deletion - fixes empty rows showing date/amount/currency
			if ((!$sletslut) && ($sletstart))
				$sletslut = $x;
		}
		if (($sletstart) && ($sletslut) && ($sletstart < $sletslut)) {
			for ($y = $sletstart; $y <= $sletslut; $y++) {
				$bilag[$y] = "-";
				db_modify("update tmpkassekl set bilag= '$bilag[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$sletstart = '';
			$sletslut  = '';
		}
		## Bilag
		#if ($bilag[$x]=='-*') $sletrest=1;
		#if ($sletrest) $bilag[$x]='-';

		if (!isset($bilag_ligslut))
			$bilag_ligslut = NULL;
		if ((!$bilag_ligslut) && ($bilag[$x] == "=>")) {
			$bilag_ligstart = $x;
			$bilag[$x] = $bilag[$x - 1];
		}
		if ($bilag[$x] == "<=") {
			$bilag[$x] == $bilag[$x - 1];
			if ((!$bilag_ligslut) && ($bilag_ligstart))
				$bilag_ligslut = $x;
		}
		if (!isset($bilag_ligslut))
			$bilag_ligslut = NULL;
		if (!isset($bilag_ligstart))
			$bilag_ligstart = NULL;
		if (($bilag_ligstart) && ($bilag_ligslut) && ($bilag_ligstart < $bilag_ligslut)) {
			for ($y = $bilag_ligstart; $y <= $bilag_ligslut; $y++) {
				$bilag[$y] = $bilag[$y - 1];
				db_modify("update tmpkassekl set bilag= '$bilag[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$bilag_ligstart = '';
			$bilag_ligslut  = '';
		}
		# Dato
		if ((!$dato_ligslut) && ($dato[$x] == "=>")) {
			$dato_ligstart = $x;
			$dato[$x] = $dato[$x - 1];
		}
		if ($dato[$x] == "<=") {
			$dato[$x] == $dato[$x - 1];
			if ((!$dato_ligslut) && ($dato_ligstart))
				$dato_ligslut = $x;
		}
		if (($dato_ligstart) && ($dato_ligslut) && ($dato_ligstart < $dato_ligslut)) {
			for ($y = $dato_ligstart; $y <= $dato_ligslut; $y++) {
				$dato[$y] = $dato[$y - 1];
				db_modify("update tmpkassekl set dato= '$dato[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$dato_ligstart = '';
			$dato_ligslut  = '';
		}
		# beskrivelse
		if ((!$beskrivelse_ligslut) && ($beskrivelse[$x] == "=>")) {
			$beskrivelse_ligstart = $x;
			$beskrivelse[$x] = $beskrivelse[$x - 1];
		}
		if ($beskrivelse[$x] == "<=") {
			$beskrivelse[$x] == $beskrivelse[$x - 1];
			if ((!$beskrivelse_ligslut) && ($beskrivelse_ligstart))
				$beskrivelse_ligslut = $x;
		}
		if (($beskrivelse_ligstart) && ($beskrivelse_ligslut) && ($beskrivelse_ligstart < $beskrivelse_ligslut)) {
			for ($y = $beskrivelse_ligstart; $y <= $beskrivelse_ligslut; $y++) {
				$beskrivelse[$y] = $beskrivelse[$y - 1];
				db_modify("update tmpkassekl set beskrivelse= '$beskrivelse[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$beskrivelse_ligstart = '';
			$beskrivelse_ligslut  = '';
		}
		# d_type
		if ((!$d_type_ligslut) && ($d_type[$x] == "=>")) {
			$d_type_ligstart = $x;
			$d_type[$x] = $d_type[$x - 1];
		}
		if ($d_type[$x] == "<=") {
			$d_type[$x] == $d_type[$x - 1];
			if ((!$d_type_ligslut) && ($d_type_ligstart))
				$d_type_ligslut = $x;
		}
		if (($d_type_ligstart) && ($d_type_ligslut) && ($d_type_ligstart < $d_type_ligslut)) {
			for ($y = $d_type_ligstart; $y <= $d_type_ligslut; $y++) {
				$d_type[$y] = $d_type[$y - 1];
				db_modify("update tmpkassekl set d_type= '$d_type[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$d_type_ligstart = '';
			$d_type_ligslut  = '';
		}
		if ($d_type[$x] && $d_type[$x] != 'D' && $d_type[$x] != 'K')
			$d_type[$x] = 'F'; #20110605
		# debet
		if ((!$debet_ligslut) && ($debet[$x] == "=>")) {
			$debet_ligstart = $x;
			$debet[$x] = $debet[$x - 1];
		}
		if ($debet[$x] == "<=") {
			$debet[$x] == $debet[$x - 1];
			if ((!$debet_ligslut) && ($debet_ligstart))
				$debet_ligslut = $x;
		}
		if (($debet_ligstart) && ($debet_ligslut) && ($debet_ligstart < $debet_ligslut)) {
			for ($y = $debet_ligstart; $y <= $debet_ligslut; $y++) {
				$debet[$y] = $debet[$y - 1];
				db_modify("update tmpkassekl set debet= '$debet[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$debet_ligstart = '';
			$debet_ligslut = '';
		}
		# k_type
		if ((!$k_type_ligslut) && ($k_type[$x] == "=>")) {
			$k_type_ligstart = $x;
			$k_type[$x] = $k_type[$x - 1];
		}
		if ($k_type[$x] == "<=") {
			$k_type[$x] == $k_type[$x - 1];
			if ((!$k_type_ligslut) && ($k_type_ligstart))
				$k_type_ligslut = $x;
		}
		if (($k_type_ligstart) && ($k_type_ligslut) && ($k_type_ligstart < $k_type_ligslut)) {
			for ($y = $k_type_ligstart; $y <= $k_type_ligslut; $y++) {
				$k_type[$y] = $k_type[$y - 1];
				db_modify("update tmpkassekl set k_type= '$k_type[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$k_type_ligstart = '';
			$k_type_ligslut  = '';
		}
		if ($k_type[$x] && $k_type[$x] != 'D' && $k_type[$x] != 'K')
			$k_type[$x] = 'F'; #20110605
		# kredit
		if ((!$kredit_ligslut) && ($kredit[$x] == "=>")) {
			$kredit_ligstart = $x;
			$kredit[$x] = $kredit[$x - 1];
		}
		if ($kredit[$x] == "<=") {
			$kredit[$x] == $kredit[$x - 1];
			if ((!$kredit_ligslut) && ($kredit_ligstart))
				$kredit_ligslut = $x;
		}
		if (($kredit_ligstart) && ($kredit_ligslut) && ($kredit_ligstart < $kredit_ligslut)) {
			for ($y = $kredit_ligstart; $y <= $kredit_ligslut; $y++) {
				$kredit[$y] = $kredit[$y - 1];
				db_modify("update tmpkassekl set kredit= '$kredit[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$kredit_ligstart = '';
			$kredit_ligslut  = '';
		}
		# kredit
		if ((!$kredit_ligslut) && ($kredit[$x] == "=>")) {
			$kredit_ligstart = $x;
			$kredit[$x] = $kredit[$x - 1];
		}
		if ($kredit[$x] == "<=") {
			$kredit[$x] == $kredit[$x - 1];
			if ((!$kredit_ligslut) && ($kredit_ligstart))
				$kredit_ligslut = $x;
		}
		if (($kredit_ligstart) && ($kredit_ligslut) && ($kredit_ligstart < $kredit_ligslut)) {
			for ($y = $kredit_ligstart; $y <= $kredit_ligslut; $y++) {
				$kredit[$y] = $kredit[$y - 1];
				db_modify("update tmpkassekl set kredit= '$kredit[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$kredit_ligstart = '';
			$kredit_ligslut  = '';
		}
		# faktura
		if ((!$faktura_ligslut) && ($faktura[$x] == "=>")) {
			$faktura_ligstart = $x;
			$faktura[$x] = $faktura[$x - 1];
		}
		if ($faktura[$x] == "<=") {
			$faktura[$x] == $faktura[$x - 1];
			if ((!$faktura_ligslut) && ($faktura_ligstart))
				$faktura_ligslut = $x;
		}
		if (($faktura_ligstart) && ($faktura_ligslut) && ($faktura_ligstart < $faktura_ligslut)) {
			for ($y = $faktura_ligstart; $y <= $faktura_ligslut; $y++) {
				$faktura[$y] = $faktura[$y - 1];
				db_modify("update tmpkassekl set faktura= '$faktura[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$faktura_ligstart = '';
			$faktura_ligslut  = '';
		}
		# belob
		if ((!$belob_ligslut) && ($belob[$x] == "=>")) {
			$belob_ligstart = $x;
			$belob[$x] = $belob[$x - 1];
		}
		if ($belob[$x] == "<=") {
			$belob[$x] == $belob[$x - 1];
			if ((!$belob_ligslut) && ($belob_ligstart))
				$belob_ligslut = $x;
		}
		if (($belob_ligstart) && ($belob_ligslut) && ($belob_ligstart < $belob_ligslut)) {
			for ($y = $belob_ligstart; $y <= $belob_ligslut; $y++) {
				$belob[$y] = $belob[$y - 1];
				db_modify("update tmpkassekl set belob= '$belob[$y]' where lobenr='$y' and kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__);
			}
			$belob_ligstart = '';
			$belob_ligslut  = '';
		}
		/*
			if (strtoupper($debet[$x]) == 'D') $d_type[$x]='D';
			if (strtoupper($debet[$x]) == 'K') $d_type[$x]='K';
			if (strtoupper($kredit[$x]) == 'D') $k_type[$x]='D';
			if (strtoupper($kredit[$x]) == 'K') $k_type[$x]='K';
		*/
		# Hvis der skrives d eller k i debet eller kredit felt, slås op kreditor eller debitor liste.
		if ($submit == 'save' && ($fokus == "debe$x" && (strtoupper($debet[$x]) == 'D' || strtoupper($debet[$x]) == 'K'))) {
			$qtxt = "select * from kontoplan where genvej='" . strtoupper($debet[$x]) . "' and regnskabsaar='$regnaar'";
			if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$d_type[$x] = strtoupper($debet[$x]);
				$submit = 'lookup';
				$debet[$x] = '';
			}
		} elseif ($submit == 'save' && ($fokus == "kred$x" && (strtoupper($kredit[$x]) == 'D' || strtoupper($kredit[$x]) == 'K'))) {
			$qtxt = "select * from kontoplan where genvej='" . strtoupper($kredit[$x]) . "' and regnskabsaar='$regnaar'";
			if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$k_type[$x] = strtoupper($kredit[$x]);
				$submit = 'lookup';
				$kredit[$x] = '';
			}
		}
		if (!isset($id[$x]))
			$id[$x] = NULL;
		if (!isset($id[$x - 1]))
			$id[$x - 1] = NULL;
		if (
			$x >1 && $id[$x] && !$debet[$x] && !$kredit[$x]
			&& $bilag[$x] == $bilag[$x - 1]
			&& $dato[$x] == $dato[$x - 1]
			&& $beskrivelse[$x] == $beskrivelse[$x - 1]
		) { #20210920
			$bilag[$x] = '-';
		}
		# SST-934 a 0 typed in Bilag is no voucher here either: lines under 0 have never been held to one date
		if (!$forskellige_datoer && $bilag[$x] && $bilag[$x] != '-' && (int)$bilag[$x] !== 0 && $bilag[$x] == $bilag[$x - 1] && $dato[$x] != $dato[$x - 1] && $bilagssum[$x - 1]) {
			$alert3 = findtekst('1581|Forskellige datoer i bilag', $sprog_id); //Forskellige datoer i bilag
			print "<BODY onLoad=\"javascript:alert('$alert3 $bilag[$x]')\">";
		}
		if (strpos($bilag[$x], '+') && $kladde_id) {
			list($bilag[$x], $newLines) = explode('+', $bilag[$x]);
			# SST-934 "0+2" is voucher 0 with two new lines under it: the 0 is kept like a typed 0 ('00'),
			# and the new lines are written with it as the number 0
			$bilag[$x] = bilagFromInput($bilag[$x]);
			// 20260907 CL/LH  "+=" inserts straight into kassekladde through usdecimal() without passing
			// kontroller(), so the amount has to be validated here as well; the line stays in tmpkassekl as typed.
			# MB-86 also an amount that rounds past what the column holds
			if ($newLines == '=' && !journalAmountIsValid($belob[$x])) {
				alert_ugyldigt_belob($belob[$x], bilagFieldValue($bilag[$x], true));
				$fejl = 1;
			} elseif ($newLines == '=') {
				$kk_plus_line_ids[$x][] = indsaet_linjer(
					$kladde_id,
					bilagFieldValue($bilag[$x], true),
					$dato[$x],
					$beskrivelse[$x],
					$d_type[$x],
					(int) $debet[$x],
					$k_type[$x],
					(int) $kredit[$x],
					$faktura[$x],
					$belob[$x], // 20240804 (do not float)
					(int) $afd[$x],
					$ansat[$x],
					(int) $projekt[$x],
					$valuta[$x],
					$forfaldsdato[$x],
					(int) $betal_id[$x],
					$momsfri[$x],
					$ansat_id[$x]
				);
			} else {
				$newLines = (int) $newLines;
				for ($nl = 0; $nl < $newLines; $nl++) {
					$kk_plus_line_ids[$x][] = indsaet_linjer(
						$kladde_id,
						bilagFieldValue($bilag[$x], true),
						$dato[$x],
						'',
						'',
						0,
						'',
						0,
						'',
						'',
						(int) $afd[$x],
						$ansat[$x],
						(int) $projekt[$x],
						$valuta[$x],
						'',
						'',
						'',
						$ansat_id[$x]
					);
					if ($nl > 25) {
						alert('Max 25 linjer kan indsættes ad gangen');
						break(1);
					}
				}
			}
		}
		if (($bilag[$x]) && ($bilag[$x] != "-") && ($bilag[$x] != "->") && ($bilag[$x] != "<-") && (!strpos($bilag[$x], '+')) && (substr($bilag[$x], -1) != 'r') && (!is_numeric($bilag[$x]))) { //20160909 undtaget * til brug for bilagsrenum
			$alerttxt = findtekst('1582|Ulovlig værdi i bilagsfelt (Bilag nr', $sprog_id); //Forskellige datoer i bilag
			print "<BODY onLoad=\"javascript:alert('$alerttxt $bilag[$x])')\">";
			$fejl = 1;
		} elseif (($bilag[$x]) && ($bilag[$x] != "-") && ($bilag[$x] != "->") && (substr($bilag[$x], -1) != 'r') && ($bilag[$x] != "<-")) {
			# SST-934 a typed 0 stays '00': as the number 0 it would read as an empty field and be given the next number
			if (bilagIsUnnumbered($bilag[$x]) || (int)$bilag[$x] !== 0) $bilag[$x] = $bilag[$x] * 1; //20160909 undtaget * til brug for bilagsrenum
		}
		if ($bilag[$x] == "-") {
			$dato[$x] = $beskrivelse[$x] = $d_type[$x] = $debet[$x] = $k_type[$x] = $kredit[$x] = $faktura[$x] = $belob[$x] = $momsfri[$x] = $afd[$x] =
				$projekt[$x] = $ansat[$x] = $valuta[$x] = $forfaldsdato[$x] = $betal_id[$x] = '';
			$debetvat[$x] = $kreditvat[$x] = '';
		}
		if (!isset($id[$x]))
			$id[$x] = '0';
		if (!$id[$x])
			$id[$x] = '0';
		if (!$kladde_id) {
			$tidspkt = microtime();
			$row = db_fetch_array(db_select("select MAX(id) AS id from kladdeliste", __FILE__ . " linje " . __LINE__));
			$kladde_id = $row['id'] + 1;
			$kladdedate = date("Y-m-d");	# OBS I naeste linje indsaettes tidspkt fratrukket 1 sek. Ellers bliver 1. gemning afvist af	"Refresktjek"
			db_modify("insert into kladdeliste (id, kladdenote, kladdedate, bogfort, hvem, oprettet_af, tidspkt) values ('$kladde_id', '$ny_kladdenote', '$kladdedate', '-', '$brugernavn', '$brugernavn', '$tidspkt')", __FILE__ . " linje " . __LINE__);
			journalRememberCreation($_SESSION, $kk_form_key, (int)$kladde_id);
			// The new journal's lines are staged by this request (below), so opdater() moves them into it (SD-716)
			$kkStaged = true;
			$tidspkt = microtime();
		}
		if ($kladde_id) {
			$bilag[$x] = db_escape_string(if_isset($bilag[$x], ''));
			$dato[$x] = db_escape_string(if_isset($dato[$x], ''));
			#cho __line__." dato[$x] $dato[$x]<br>";
			$beskrivelse[$x] = db_escape_string(if_isset($beskrivelse[$x], ''));
			$d_type[$x] = db_escape_string(if_isset($d_type[$x], ''));
			$debet[$x] = db_escape_string(if_isset($debet[$x], ''));
			$k_type[$x] = db_escape_string(if_isset($k_type[$x], ''));
			$kredit[$x] = db_escape_string(if_isset($kredit[$x], ''));
			$debetvat[$x] = db_escape_string(if_isset($debetvat[$x], ''));
			$kreditvat[$x] = db_escape_string(if_isset($kreditvat[$x], ''));
			$faktura[$x] = db_escape_string(if_isset($faktura[$x], ''));
			$belob[$x] = db_escape_string(if_isset($belob[$x], ''));
			$momsfri[$x] = db_escape_string(if_isset($momsfri[$x], ''));
			$afd[$x] = db_escape_string(if_isset($afd[$x], ''));
			$projekt[$x] = db_escape_string(if_isset($projekt[$x], ''));
			$ansat[$x] = db_escape_string(if_isset($ansat[$x], ''));
			$valuta[$x] = db_escape_string(if_isset($valuta[$x], ''));
			$forfaldsdato[$x] = db_escape_string(if_isset($forfaldsdato[$x], ''));
			# SST-888 (review) a replay stages nothing: the lines it would write are already in the journal or
			# already staged (the refused ones), and re-staging them is what duplicated rows before.
			if (!$kk_replay) {
				$qtxt = "insert into tmpkassekl ";
				$qtxt.= "(lobenr,id,bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,debetvat,kreditvat,faktura,";
				$qtxt.= "amount,momsfri,afd,kladde_id,projekt,ansat,valuta,forfaldsdate,betal_id) ";
				$qtxt.= "values ";
				$qtxt.= "('$x', '$id[$x]', '$bilag[$x]', '$dato[$x]', '$beskrivelse[$x]', '$d_type[$x]', '$debet[$x]', ";
				$qtxt.= "'$k_type[$x]', '$kredit[$x]', '$debetvat[$x]', '$kreditvat[$x]', '$faktura[$x]', '$belob[$x]', '$momsfri[$x]', '$afd[$x]', ";
				$qtxt.= "'$kladde_id', '$projekt[$x]', '$ansat[$x]', '$valuta[$x]','$forfaldsdato[$x]','$betal_id[$x]')";
				#cho __line__." $qtxt<br>";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}

			if (!$kk_replay && $x == $antal - 1 && $kladde_id) { // only after last line, and never on a replay: the sum of the rows a refused save kept is not a form to balance
				$sum_debet = 0;
				$sum_kredit = 0;

				$res = db_select("SELECT debet, kredit FROM tmpkassekl WHERE bilag = '$bilag[$x]' AND kladde_id = '$kladde_id'", __FILE__ . " linje " . __LINE__);
				while ($row = db_fetch_array($res)) {
					$sum_debet += floatval($row['debet']);
					$sum_kredit += floatval($row['kredit']);
				}

				$diff = round($sum_debet - $sum_kredit, 2);
				if ($diff != 0) {
					$next_lob   = $x + 1;
					$debet_val  = $diff < 0 ? abs($diff) : 0;
					$kredit_val = $diff > 0 ? abs($diff) : 0;

					$qtxt = "INSERT INTO tmpkassekl (lobenr,id,bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,momsfri,afd,kladde_id,projekt,ansat,valuta,forfaldsdate,betal_id)
							VALUES ('$next_lob', '0', '$bilag[$x]', '$dato[$x]', 'Auto-balance', '', '$debet_val', '', '$kredit_val', '', '0', '', '', '$kladde_id', '', '', '', '', '')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
		}
		if ($fejl) {
			$submit = 'save'; #20210721
		}
	}

	#cho __line__." F $fejl<br>";
	if ($fejl)
		$submit = 'save';
	if ($submit == 'copy2new') {
		include_once("kassekladde_includes/copy2new.php");
		copy2new($kladde_id, $bilagsnr, $ny_dato, $vend_fortegn);
	}
	$fokus = $_POST['fokus'];
	// 20260902 CL/LH  L4 findings adversarial-forms DEVY-2 / adversarial-navigation DEVY-1: a
	// double-click on Gem, or browser Back + "resend form", posted the identical form twice and
	// the second POST inserted the new lines again as duplicate draft rows. The tidspkt refresh
	// check below never fires for an open journal (bogfort is '-' which is truthy), so detect the
	// replay explicitly: the same session re-posting the exact same save payload for the same
	// journal is a replay and must not touch the lines again. A stale tab with *different*
	// content is not affected (different payload) and saves as before. The fingerprint is compared
	// where $kk_replay is decided, before anything is staged; it is recorded once the save has
	// actually succeeded (or partially succeeded, SST-888), so a re-post of a save that failed
	// validation is validated and rejected again.
	if ($kladde_id) {
		$row = db_fetch_array(db_select("select bogfort,tidspkt from kladdeliste where id=$kladde_id", __FILE__ . " linje " . __LINE__));
		if (!$row['bogfort'] && $tidspkt == $row['tidspkt']) { #Refreshtjek"
			$alert = findtekst('1583|Brug af refresh konstateret - handling ignoreret', $sprog_id); //Brug af refresh konstateret - handling ignoreret
			print "<BODY onLoad=\"javascript:alert('$alert')\">";
		} else {
			$page_display = false;
			$qtxt = "update kladdeliste set hvem = '$brugernavn', tidspkt='$tidspkt'";
			if ($ny_kladdenote) {
				$qtxt .= ", kladdenote = '$ny_kladdenote' ";
				$kladdenote = $ny_kladdenote;
			}
			$qtxt .= " where id = '$kladde_id'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			if (!$kontonr) {
				$x = 0;
				$query = db_select("select kontonr from kontoplan where kontotype != 'H' and kontotype != 'Z' and regnskabsaar=$regnaar", __FILE__ . " linje " . __LINE__);
				while ($row = db_fetch_array($query)) {
					$x++;
					$kontonr[$x] = trim($row["kontonr"]);
				}
				$acc_ant = $x;
			}
			if ($submit == 'lookup')
				$opslag_id = substr($fokus, 4, strlen($fokus) - 4);
			elseif ($kladde_id) {
				$row = db_fetch_array(db_select("select bogfort from kladdeliste where id = $kladde_id", __FILE__ . " linje " . __LINE__));
				if ($row['bogfort'] == '-') {
					for ($x = 0; $x <= $antal_ny; $x++) {
						if (!isset($bilag[$x]))
							$bilag[$x] = NULL;
						if (!isset($dato[$x]))
							$dato[$x] = NULL;
						if (!isset($beskrivelse[$x]))
							$beskrivelse[$x] = NULL;
						if (!isset($d_type[$x]))
							$d_type[$x] = NULL;
						if (!isset($debet[$x]))
							$debet[$x] = NULL;
						if (!isset($k_type[$x]))
							$k_type[$x] = NULL;
						if (!isset($kredit[$x]))
							$kredit[$x] = NULL;
						if (!isset($faktura[$x]))
							$faktura[$x] = NULL;
						if (!isset($belob[$x]))
							$belob[$x] = NULL;
						if (!isset($momsfri[$x]))
							$momsfri[$x] = NULL;
						if (!isset($debetvat[$x]))
							$debetvat[$x] = '';
						if (!isset($kreditvat[$x]))
							$kreditvat[$x] = '';
						if (!isset($afd[$x]))
							$afd[$x] = NULL;
						if ((!$fejl) && (!$kk_replay) && ($x != $opslag_id) && (($beskrivelse[$x]) || ($debet[$x]) || ($kredit[$x]))) {
							kontroller($id[$x], $bilag[$x], $dato[$x], $beskrivelse[$x], $d_type[$x], $debet[$x], $k_type[$x], $kredit[$x], $faktura[$x], $belob[$x], $momsfri[$x], $debetvat[$x], $kreditvat[$x], $kladde_id, $afd[$x], $projekt[$x], $ansat[$x], $valuta[$x], $forfaldsdato[$x], $betal_id[$x], $x);
						} elseif ((!$fejl) && (!$kk_replay) && ($x != $opslag_id) && ($bilag[$x] == "-")) {
							kontroller($id[$x], $bilag[$x], $dato[$x], $beskrivelse[$x], $d_type[$x], $debet[$x], $k_type[$x], $kredit[$x], $faktura[$x], $belob[$x], $momsfri[$x], $debetvat[$x], $kreditvat[$x], $kladde_id, $afd[$x], $projekt[$x], $ansat[$x], $valuta[$x], $forfaldsdato[$x], $betal_id[$x], $x);
						}
					}
					#cho __line__." $submit $debet[$x] $fokus $x<br>";
					if ($fejl)
						$submit = 'save';
				}
			}
			if ($submit === 'lookup') {
				// Every other line was staged and checked above (a refused one never gets here), and the lookup page comes
				// back with a GET that must save the chosen value, so that GET may run opdater() (see the GET path).
				$_SESSION['kk_lookup_staged'][$kladde_id] = true;
				if (isset($debet[$opslag_id])) {
					if (strtoupper($debet[$opslag_id]) == "K") $d_type[$opslag_id] = "K";
					elseif (strtoupper($debet[$opslag_id]) == "D") $d_type[$opslag_id] = "D";
				}
				if (isset($kredit[$opslag_id])) {
					if (strtoupper($kredit[$opslag_id]) == "K") $k_type[$opslag_id] = "K";
					elseif (strtoupper($kredit[$opslag_id]) == "D") $k_type[$opslag_id] = "D";
				}
				if (isset($d_type[$opslag_id]) && $d_type[$opslag_id]) $d_type[$opslag_id] = trim(strtoupper($d_type[$opslag_id]));
				if (isset($k_type[$opslag_id]) && $k_type[$opslag_id]) $k_type[$opslag_id] = trim(strtoupper($k_type[$opslag_id]));
				if ((strstr($fokus, "debe")) || (strstr($fokus, "d_ty"))) {
					if ($d_type[$opslag_id] == "K") {
						include('kassekladde_includes/creditorLookup.php');
						creditorLookup($find, 'firmanavn', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
					} elseif ($d_type[$opslag_id] == "D") {
						include('kassekladde_includes/debitorLookup.php');
						debitorLookup($find, 'firmanavn', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
					} else {
						include('kassekladde_includes/financeLookup.php');
						financeLookup($find, 'kontonr', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
					}
				}
				if ((strstr($fokus, "kred")) || (strstr($fokus, "k_ty"))) {
					if ($k_type[$opslag_id] == "K") {
						include('kassekladde_includes/creditorLookup.php');
						creditorLookup($find, 'firmanavn', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
					}
					if ($k_type[$opslag_id] == "D") {
						include('kassekladde_includes/debitorLookup.php');
						debitorLookup($find, 'firmanavn', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
					} else {
						include('kassekladde_includes/financeLookup.php');
						financeLookup($find, 'kontonr', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
					}
				}
				if ((strstr($fokus, "fakt"))) {
					include("kassekladde_includes/openpost_inc.php");
					openpost($find, 'firmanavn', $fokus, $opslag_id, $id[$opslag_id], $kladde_id, $bilag[$opslag_id], $dato[$opslag_id], $beskrivelse[$opslag_id], $d_type[$opslag_id], $debet[$opslag_id], $k_type[$opslag_id], $kredit[$opslag_id], $faktura[$opslag_id], $belob[$opslag_id], $momsfri[$opslag_id], $afd[$opslag_id], $projekt[$opslag_id], $ansat[$opslag_id], $valuta[$opslag_id], $forfaldsdato[$opslag_id], $betal_id[$opslag_id], $opslag_id);
				}
				if (strstr($fokus, "afd")) {
					include_once('kassekladde_includes/departmentLookup.php');
					departmentLookup($fokus, $opslag_id, $opslag_id);
				}
				if (strstr($fokus, "meda")) {
					include_once('kassekladde_includes/employeeLookup.php');
					employeeLookup($fokus, $opslag_id, $opslag_id);
				}
				if (strstr($fokus, "proj")) {
					include_once('kassekladde_includes/projectLookup.php');
					projectLookup($fokus, $opslag_id, $opslag_id);
				}
				if (strstr($fokus, "valu")) {
					include_once('kassekladde_includes/currencyLookup.php');
					currencyLookup($fokus, $opslag_id, $opslag_id);
				}
			}
			// if (strstr($submit,"Simul")) {
			if ($submit == 'simulate') { #20210721
				print "<meta http-equiv='refresh' content='0;URL=../finans/bogfor.php?kladde_id=$kladde_id&funktion=simuler'>";
				/*
				#?>
				#<body onload="simuler()">																			#<?php
				*/
			}
			#if (strstr($submit,"Bogf"))	{
			if ($submit == 'doPost') {
				print "<meta http-equiv='refresh' content='0;URL=../finans/bogfor.php?kladde_id=$kladde_id&funktion=bogfor'>";
			}
			#if (strstr($submit,"Tilbagef")){
			if ($submit == 'revert') {
				tilbagefor($kladde_id);
			}
			if ($submit == 'upload') {
				print "<meta http-equiv='refresh' content='0;URL=../finans/hentordrer.php?kladde_id=$kladde_id'>";
			}
			#if (strstr($submit,"Impor")) {
			if ($submit == 'import') {
				/*

				if (!$bilagsnr) { #20171129
					$r = db_fetch_array(db_select("select max(bilag) as bilagsnr from kassekladde where kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__));
					$bilagsnr = $r['bilagsnr'];
				}

				*/
				/**
				This forwarded the last used voucher number to the import screen instead of the next free number.
				The first imported bank line then started on the same bilag as the previous journal line.
				*/
				include_once("../includes/stdFunc/fiscalYear.php");
				if (!$regnstart || !$regnslut) {
					list($regnstart, $regnslut) = explode(":", fiscalYear($regnaar));
				}
				$next_bilagsnr = 1;
				$r = db_fetch_array(db_select("select max(bilag) as bilagsnr from kassekladde where kladde_id='$kladde_id'", __FILE__ . " linje " . __LINE__));
				if ($r && $r['bilagsnr'] !== null && $r['bilagsnr'] !== '') {
					$next_bilagsnr = (int)$r['bilagsnr'] + 1;
				} else {
					if ($regnstart && $regnslut) {
						$r = db_fetch_array(db_select("select MAX(bilag) as bilagsnr from kassekladde where transdate>='$regnstart' and transdate<='$regnslut'", __FILE__ . " linje " . __LINE__));
						if ($r && $r['bilagsnr'] !== null && $r['bilagsnr'] !== '') {
							$next_bilagsnr = (int)$r['bilagsnr'] + 1;
						}
					}
				}
				$bilagsnr = $next_bilagsnr;
				print "<meta http-equiv='refresh' content='0;URL=../finans/importer.php?kladde_id=$kladde_id&bilagsnr=$bilagsnr'>";
			}
			#if (strstr($submit,"Udlig")) {
			if ($submit == 'offset') {
				print "<meta http-equiv='refresh' content='0;URL=../finans/autoudlign.php?kladde_id=$kladde_id'>";
			}
			if (strstr($submit, "DocuB")) {
				print "<meta http-equiv='refresh' content='0;URL=../finans/docubizzimport.php?kladde_id=$kladde_id'>";
			}
		}
	}
} else { # endif ($_POST)
	$qtxt = "select * from grupper where ART = 'bilag' and (box6 ='on' or (box1 !='' and box2 !='' and box3 !=''))";
	($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $vis_bilag = 1 : $vis_bilag = 0;
	if (!$r & isset($kladde_id))
		$vis_bilag = 1; //20230806 For the attachment clip to be shown if kladde_id already exits
	(isset($r['box6']) && $r['box6'] == 'on') ? $intern_bilag = 1 : $intern_bilag = 0;
	(db_fetch_array(db_select("select * from grupper where ART = 'AFD'", __FILE__ . " linje " . __LINE__))) ? $vis_afd = 1 : $vis_afd = 0;
	(db_fetch_array(db_select("select * from grupper where ART = 'PRJ'", __FILE__ . " linje " . __LINE__))) ? $vis_projekt = 1 : $vis_projekt = 0;
	(db_fetch_array(db_select("select * from grupper where ART = 'VK'", __FILE__ . " linje " . __LINE__))) ? $vis_valuta = 1 : $vis_valuta = 0;
}
$ansat_id = array();
if ($r = db_fetch_array(db_select("select id from adresser where art = 'S'", __FILE__ . " linje " . __LINE__))) {
	$egen_kto_id = $r['id'];
	$z = 0;
	$qtxt = "select id, initialer from ansatte where konto_id = '$egen_kto_id' and lukket != 'on' order by id";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$z++;
		$vis_ansat = 1;
		$ansat_id[$z] = 0;
		#cho $r['id'];
		$ansat_id[$z] = $r['id'];
		$ansat_init[$z] = $r['initialer'];
	}
}
if (!$fejl && $kladde_id) {
	// A replayed save (see $kk_replay above) must not move the staged lines into the journal
	// again - that is exactly what produced the duplicate rows. Still clear the staging table.
	if (empty($kk_replay)) {
		// Only lines this request staged and checked (kontroller()). What a refused save left in tmpkassekl must not
		// reach the journal when the page is opened again: that saved e.g. an unknown account without the check.
		if (!empty($kkStaged)) opdater($kladde_id, $bilagForslag ?? array(), $bilagForslagDato ?? array());
		# SST-888 (review) opdater() can refuse a single line and still commit the rest: the refused
		# rows stay staged, so the error re-render shows them and pressing Gem again saves them.
		if ($fejl) {
			# SST-888 (review) the fingerprint is recorded for a partial save too: a double-click or a browser
			# resend of the same POST must not insert the lines that were committed again. Pressing Gem on the
			# re-rendered page posts a different payload, so the refused line is still retried normally. But
			# only once the save wrote a row: a save that refused every line has nothing a resend could
			# duplicate, and caching its payload would turn an unchanged retry into a replay that never retries.
			if (isset($kk_payload) && !empty($GLOBALS['kk_committed'])) {
				if (!isset($_SESSION['kk_last_save']) || !is_array($_SESSION['kk_last_save'])) $_SESSION['kk_last_save'] = array();
				$_SESSION['kk_last_save'][$kladde_id] = $kk_payload;
			}
			$kk_refused = isset($GLOBALS['kk_refused_lobenr']) ? array_map('intval', $GLOBALS['kk_refused_lobenr']) : array();
			if ($kk_refused) {
				db_modify("delete from tmpkassekl where kladde_id=$kladde_id and lobenr not in (" . implode(',', $kk_refused) . ")", __FILE__ . " linje " . __LINE__);
			} else {
				db_modify("delete from tmpkassekl where kladde_id=$kladde_id", __FILE__ . " linje " . __LINE__);
				unset($_SESSION['kk_lookup_staged'][$kladde_id]);
			}
		} else {
			initializePositions($kladde_id);
			journalRememberSave($_SESSION, $kk_request_key, (int)$kladde_id);
			// 20260907 CL/LH  Record the replay fingerprint only now that the save went through. Recording
			// it before kontroller() made the second POST of a double-clicked *failing* save a "replay":
			// kontroller() was skipped, tmpkassekl deleted, and the operator saw no error and no lines.
			if (isset($kk_payload)) {
				if (!isset($_SESSION['kk_last_save']) || !is_array($_SESSION['kk_last_save'])) $_SESSION['kk_last_save'] = array();
				$_SESSION['kk_last_save'][$kladde_id] = $kk_payload;
			}
			// SST-888 (review) the staged rows live for this request only: keeping them for later page
			// loads hid the journal's own lines from the form and handed another session their contents
			db_modify("delete from tmpkassekl where kladde_id=$kladde_id", __FILE__ . " linje " . __LINE__);
			unset($_SESSION['kk_lookup_staged'][$kladde_id]);
		}
	} else {
		# SST-888 (review) an exact resend leaves the staging table alone: it still holds the lines a refused
		# save kept for the form, and this request has staged nothing of its own.
		unset($_SESSION['kk_lookup_staged'][$kladde_id]);
	}
	// SD-716: the save came from the paper-clip of a line without a document, so open the pool for that line now.
	// A clip dropped on the new line comes here too, with kkLinkFrom set.
	// SST-888 (review) but not when opdater() refused a line: there is no saved line to hang it on
	if (!$fejl && $submit == 'save' && $kkAfterSave !== '') {
		$kkPoolLine = 0;
		if ($kkAfterSave === 'new') {
			// The line typed at the bottom is the last one this save inserted, if it inserted one. The ids come from
			// this request's own inserts (kk_note_new_line()), so a line another session adds meanwhile is never taken.
			if (!empty($GLOBALS['kk_new_line_ids'])) $kkPoolLine = (int)max(array_map('intval', $GLOBALS['kk_new_line_ids']));
		} else {
			$r = db_fetch_array(db_select("select id from kassekladde where id = '" . (int)$kkAfterSave . "' and kladde_id = '" . (int)$kladde_id . "'", __FILE__ . " linje " . __LINE__));
			if ($r) $kkPoolLine = (int)$r['id'];
		}
		if ($kkLinkFrom) {
			// A clip was dropped on the new line (clipSaveThenLink): link its documents there and stay in the journal
			// The target is the line inserted from the row the clip was dropped on, not the last one inserted:
			// the user may have filled more rows below it in the same save
			$kkLinkTo = (int)($GLOBALS['kk_new_line_rows'][$kkLinkRow] ?? 0);
			$r = db_fetch_array(db_select("select id from kassekladde where id = '$kkLinkFrom' and kladde_id = '" . (int)$kladde_id . "'", __FILE__ . " linje " . __LINE__));
			if ($kkLinkTo && $r) {
				include_once(__DIR__ . '/../includes/docsIncludes/linkDocuments.php');
				linkLineDocuments($kkLinkFrom, $kkLinkTo, 'kassekladde', $bruger_id);
			} elseif (!$kkLinkTo) {
				alert(findtekst('5468|Den nye linje er tom. Skriv linjen, og træk så bilaget hen på den igen.', $sprog_id));
			}
		} else {
			$kkPoolUrl = "../includes/documents.php?source=kassekladde&sourceId=$kkPoolLine&kladde_id=" . (int)$kladde_id . "&fokus=&openPool=1";
			if ($kkPoolLine) {
				$r = db_fetch_array(db_select("select bilag from kassekladde where id = '$kkPoolLine'", __FILE__ . " linje " . __LINE__));
				if ($r) $kkPoolUrl .= "&bilag=" . (int)$r['bilag'];
			}
			// After the journal has loaded, so its pagehide handler releases the lock as on a normal click
			print "<script>document.addEventListener('DOMContentLoaded', function () { window.location.replace(" . json_encode($kkPoolUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . "); });</script>";
		}
	}
}
/*
if (strlen($kontrolkonto)==1) {
	$kontrolkonto=strtoupper($kontrolkonto);
	$query = db_select("select * from kontoplan where genvej='$kontrolkonto' and regnskabsaar='$regnaar'",__FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) $kontrolkonto=$row['kontonr'];
	else {
		$kontrolkonto=' ';
		setcookie("saldi_ktrkto",$kontrolkonto,time()+0);
	}
}
if (strlen($kontrolkonto)>1) setcookie("saldi_ktrkto",$kontrolkonto,time()+60*60*24*30);
else setcookie("saldi_ktrkto",$kontrolkonto,time()-3600);
ob_end_flush();	//Sender det "bufferede" output afsted...
*/

$kladdedate = '';
if ($kladde_id) {
	$query = db_select("select kladdenote, bogfort, kladdedate from kladdeliste where id = $kladde_id", __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	$kladdenote = htmlentities(stripslashes($row['kladdenote']), ENT_QUOTES, $charset);
	$kladdenotePrint = htmlspecialchars(stripslashes((string)$row['kladdenote']), ENT_QUOTES, $charset); // no entities: a LATIN9 € stays €
	$bogfort = $row['bogfort'];
	$kladdedate = trim((string)$row['kladdedate']);
}

// 20260908 SZ SST-755: every exit path (Tilbage/Luk/Ny) now releases the lock through
// includes/luk.php with the row's *current* DB tidspkt, instead of the old exitDraft links
// (dead for the "Ny" button, since kassekladde.php never read exitDraft; and skipped entirely
// whenever the back target wasn't kladdeliste.php). $kladdeLukBase is reused below for every
// exit link, with &returside=<target> appended per link.
// 20260923 SZ SST-755 (CodeRabbit): exit links now carry &lockToken instead of &tidspkt.
// $sessionLockToken is one random value per render, reused below for the unload beacon too
// (via refresh_lock_token()), so a second tab on the same kladde that hasn't saved anything
// yet (and so still shares this tab's tidspkt) no longer shares a valid release credential -
// only the most recently rendered tab's link/beacon still matches.
$sessionLockToken = bin2hex(random_bytes(16));
$lockTidspkt = NULL;
$lockToken = NULL;
// The print view (udskriv) opens in its own tab beside the journal; it must not take over or release that tab's lock
if ($kladde_id && !$udskriv) {
	$lockRow = db_fetch_array(db_select("select tidspkt from kladdeliste where id=" . (int)$kladde_id . " and hvem='$brugernavn'", __FILE__ . " linje " . __LINE__));
	if ($lockRow && $lockRow['tidspkt'] !== '' && $lockRow['tidspkt'] !== null) {
		$lockTidspkt = $lockRow['tidspkt'];
		$lockToken = $sessionLockToken;
		refresh_lock_token('kladdeliste', (int)$kladde_id, $brugernavn, $lockToken, $lockTidspkt);
	}
}
$kladdeLukBase = "../includes/luk.php?tabel=kladdeliste&id=" . (int)$kladde_id . ($lockToken !== null ? "&lockToken=" . urlencode($lockToken) . "&tidspkt=" . urlencode($lockTidspkt) : "");
$x = 0;
($visipop) ? $ny = NULL : $ny = findtekst('39|Ny', $sprog_id); #20210628

if (!$simuler) {

	if ($returside && $returside != "regnskab" && $returside != "kontospec.php") {
		$backUrl = $returside;
	} elseif ($returside == "kontospec.php") {
		$backUrl = "kontospec.php";
	} else {
		$backUrl = "../finans/kladdeliste.php";
	}
	// SD-730: Close goes through ../includes/luk.php, so a bare file name (returside=kladdeliste.php from Ny) has to point
	// back into finans/; it ended on includes/kladdeliste.php (Not Found)
	if (strpos($backUrl, '/') === false) $backUrl = "../finans/" . $backUrl;
	if ($returside != "regnskab") {
		$returside = "../finans/kladdeliste.php";
	}

	($udskriv) ? $height = '' : $height = 'height="100%"';
	if ($udskriv) {
		print "<div class='print-view'>";
	}
	if ($kladde_id) {
		$printHead = "<b>" . htmlspecialchars(findtekst('601|Kassekladde', $sprog_id), ENT_QUOTES, $charset, false) . " " . (int)$kladde_id . "</b>";
		if ($kladdedate) $printHead .= " &ndash; " . htmlspecialchars(implode('-', array_reverse(explode('-', $kladdedate))), ENT_QUOTES, $charset);
		if ($kladdenotePrint !== '') $printHead .= " &ndash; $kladdenotePrint";
		if ($bogfort == 'S') $printHead .= " (" . htmlspecialchars(findtekst('1085|Simuleret', $sprog_id), ENT_QUOTES, $charset, false) . ")";
		print "<div class='kassekladde-print-header' style='display:none; font-size:12pt; margin-bottom:6px;'>$printHead</div>";
	}
	if ($menu != 'T') {
		#print "<table class='outerTable' width='100%' $height border='0' cellspacing='1' cellpadding='0'><tbody>"; # Tabel 1 -> Hovedramme
	}
	if (!$udskriv) {
		if ($menu == 'T') {
			include_once '../includes/top_header.php';
			include_once '../includes/top_menu.php';

			$tekst = findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id);
			print "<div id='header'>";
			$backTarget = $kladdeLukBase . "&returside=" . urlencode($backUrl);
			print "<div class='headerbtnLft headLink'><a href=\"javascript:confirmClose('" . htmlspecialchars($backTarget, ENT_QUOTES, $charset) . "','$tekst')\" accesskey=L title='Klik her for at komme tilbage'><i class='fa fa-close fa-lg'></i> &nbsp;" . findtekst('30|Tilbage', $sprog_id) . "</a></div>";
			print "<div class='headerTxt'>$title &nbsp;•&nbsp; $kladde_id</div>";
			print "<div class='headerbtnRght headLink'><a accesskey=N href=\"javascript:confirmClose('" . htmlspecialchars($kladdeLukBase . "&returside=" . urlencode('../finans/kassekladde.php'), ENT_QUOTES, $charset) . "','$tekst')\" title='TEXTHERE'><i class='fa fa-plus-square fa-lg'></i></a></div>";
			print "</div>";
			print "<div class='content-noside'>";

		} elseif ($menu=='S') {
			include_once 'kassekladde_includes/topLineKassekladde.php';
		} else {
			print "<tr><td height='1%' align='center' valign='top' class='top-header'>";
			print "<table width='100%' align='center' border='0' cellspacing='2' cellpadding='0'><tbody><tr>"; # Tabel 1.1 -> Toplinje
			if ($popup) print "<td onClick='JavaScript:opener.location.reload();' width='10%' $top_bund>";
			else print "<td $top_bund>";
			$tekst = findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id);
			if ($popup || $visipop) {
				print "<a href=\"javascript:confirmClose('" . htmlspecialchars($kladdeLukBase . "&returside=" . urlencode($backUrl), ENT_QUOTES, $charset) . "','$tekst')\" accesskey='L'>" . findtekst('30|Tilbage', $sprog_id) . "</a></td>";
			} else {
				print "<a href=\"javascript:confirmClose('" . htmlspecialchars($kladdeLukBase . "&returside=" . urlencode($backUrl), ENT_QUOTES, $charset) . "','$tekst')\" accesskey='L'>" . findtekst('30|Tilbage', $sprog_id) . "</a></td>";
			}
			print "<td width='80%' $top_bund> " . findtekst('1072|Kassekladde', $sprog_id) . "  $kladde_id</td>";
			print "<td width='10%' $top_bund align='right'><a href=\"javascript:confirmClose('" . htmlspecialchars($kladdeLukBase . "&returside=" . urlencode('../finans/kassekladde.php'), ENT_QUOTES, $charset) . "','$tekst')\" accesskey='N'>$ny</a></td></tr>";
			print "</tbody></table>"; # Tabel 1.1 <- Toplinje
			print "</td></tr>\n";
		}
	}
}

function build_kassekladde_query($kladde_id, $kksort) {
    global $baseCurrency;
    $query = "
         SELECT
            k.id,
            k.bilag,
            k.transdate,
            k.beskrivelse,
            k.d_type,
            k.debet,
            k.debetvat,
            k.k_type,
            k.kredit,
            k.kreditvat,
            k.faktura,
            k.amount as belob,
            k.momsfri,
            k.afd,
            k.ansat,
            k.projekt,
            COALESCE(vkg.box1, '$baseCurrency') AS valuta_navn,
            k.valuta,
            k.forfaldsdate,
            k.betal_id,
            k.pos,
            k.dokument,
            k.saldo
        FROM kassekladde k
        LEFT JOIN grupper vkg ON vkg.art = 'VK' AND vkg.kodenr::text = k.valuta::text
        WHERE k.kladde_id = '$kladde_id' AND {{WHERE}}
        ORDER BY {{SORT}}
    ";
    return $query;
}

$kk_card_titles = array(
	'F' => findtekst('1196|Specifikation for', $sprog_id) . ' ' . findtekst('2131|konto', $sprog_id),
	'D' => findtekst('356|Debitorkort', $sprog_id),
	'K' => findtekst('1184|Kreditorkort', $sprog_id),
);
// Card button on each line of the account lookup popup (javascript/accountAutocomplete.js); other pages
// that load the popup script leave this unset and get no button
print "<script>window.saldiAccountCard = " . json_encode(array(
	'url'      => 'kassekladde_includes/openAccountCard.php',
	'kladdeId' => (int)$kladde_id,
	'titles'   => $kk_card_titles,
	'unsaved'  => findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id),
)) . ";</script>";
print "<style>
	a.kk-card-link{color:inherit;text-decoration:underline dotted;}
	@media print{a.kk-card-link{text-decoration:none;}}
</style>";

// Define columns for the grid
$columns = array(
    // Bilag clip column (if vis_bilag is enabled)
    array(
		'field' => 'clip',
		'headerName' => '',
		'type' => 'text',
		'width' => '0.5',
		'sortable' => false,
		'searchable' => false,
		'hidden' => !$vis_bilag,
		'render' => function($value, $row, $column) use ($kladde_id, $sprog_id) {
			$id = $row['id'];
			$bilag = $row['bilag'];
			$dokument = $row['dokument'];

			// Check documents table for attached files
			$qtxt = "select id, filename from documents where source = 'kassekladde' and source_id = '$id' order by id limit 1";
			$docRow = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

			$hasDoc = ($dokument || $docRow) ? true : false;

			if ($hasDoc) {
				$clip = 'paper.png';
				$titletxt = findtekst(1454, $sprog_id);
				$href = "../includes/documents.php?source=kassekladde&sourceId=$id&kladde_id=$kladde_id&bilag=$bilag&fokus=bila";
			} else {
				$clip = 'clip.png';
				$titletxt = findtekst(1455, $sprog_id);
				$href = "../includes/documents.php?source=kassekladde&sourceId=$id&kladde_id=$kladde_id&bilag=$bilag&fokus=bila&openPool=1";
			}

			$dragAttr = $hasDoc ? "draggable='true' ondragstart='clipDragStart(event, $id, \"" . htmlspecialchars($bilag) . "\")'" : "";
			$dropAttr = "";
			$dropClass = $hasDoc ? "clip-has-doc" : "clip-no-doc";

			$onclick = $hasDoc ? "openBilagTab('$href')" : "clipSaveThenPool('$href', " . (int)$id . ")";
			return "<td class='clip-cell $dropClass' data-source-id='$id' data-bilag='" . htmlspecialchars($bilag) . "' $dropAttr title='$titletxt'>
				<span onclick=\"$onclick\" style='cursor:pointer;display:inline-block;' $dragAttr>
				<img src='../ikoner/$clip' draggable='false' style='width:20px;height:20px;cursor:" . ($hasDoc ? "grab" : "pointer") . ";' class='clip-icon' data-source-id='$id' data-bilag='" . htmlspecialchars($bilag) . "'></span>
			</td>";
		}
	),

	// Bilag number
	array(
		'field' => 'bilag',
		'headerName' => findtekst('671|Bilag', $sprog_id),
		'type' => 'text',
		'width' => '1',
		'align' => 'right',
		'sortable' => true,
		'searchable' => true,
		'defaultSort' => false,
		"sqlOverride" => "k.bilag",
		"valueGetter" => function ($value, $row, $column) {
			return $value;
		},
		"generateSearch" => function ($column, $term) {
			$field = $column['sqlOverride'] ? $column['sqlOverride'] : $column['field'];
			$term = db_escape_string(trim($term, "'"));

			if (empty($term)) {
				return "1=1";
			}

			// Cast integer field to text for ILIKE search
			return "$field::text ILIKE '%$term%'";
		},
		'defaultSortDirection' => 'asc'
	),

	// Date
	array(
		'field' => 'transdate',
		'headerName' => findtekst('635|Dato', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'align' => 'center',
		'sortable' => true,
		'searchable' => true,
		"sqlOverride" => "k.transdate",
		'valueGetter' => function($value, $row, $column) {
			return dkdato($value);
		},
		'generateSearch' => function ($column, $term) {
			return generateSearch($column, $term);
		},
	),

	// Description
	array(
		'field' => 'beskrivelse',
		'headerName' => findtekst('1068|Bilagstekst', $sprog_id),
		'type' => 'text',
		'width' => '3',
		'sortable' => false,
		'searchable' => true,
		'sqlOverride' => 'k.beskrivelse'
	),

	// D/K Type for Debet
	array(
		'field' => 'd_type',
		'headerName' => 'D/K',
		'type' => 'text',
		'width' => '0.5',
		'align' => 'center',
		'sortable' => false,
		'searchable' => false
	),



	// Debet column
	array(
		'field' => 'debet',
		'headerName' => findtekst('1000|Debet', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'align' => 'left',
		'sortable' => true,
		'defaultSort' => true,
		"sqlOverride" => "k.debet",
		"valueGetter" => function ($value, $row, $column) {
			return $value;
		},
		// Add custom render function to include title
		'render' => function($value, $row, $column) use ($regnaar, $kladde_id) {
			global $regnaar;
			$account = (string) $row['debet'];
			$accountSql = db_escape_string($account);
			$accountTypeSql = db_escape_string((string) $row['d_type']);
			$year = (int) $regnaar;
			$debettext = '';
			if ($row['d_type'] == 'F' && $account) {
				$query2 = db_select("select beskrivelse from kontoplan where kontonr='$accountSql' and regnskabsaar='$year'", __FILE__ . " linje " . __LINE__);
				if ($row2 = db_fetch_array($query2)) {
					$debettext = $row2['beskrivelse'];
					$saved_vat = get_saved_vat_code($row, 'debetvat');
					if ($saved_vat !== null && $saved_vat !== '') {
						$debettext = $debettext . " - " . $saved_vat;
					}
				}
			} elseif (($row['d_type'] == 'D' || $row['d_type'] == 'K') && $account) {
				$query2 = db_select("select firmanavn from adresser where kontonr='$accountSql' and art = '$accountTypeSql'", __FILE__ . " linje " . __LINE__);
				if ($row2 = db_fetch_array($query2)) {
					$debettext = trim($row2['firmanavn']);
				}
			}

			$cardUrl = kk_account_card_link($row['d_type'], $account, $kladde_id);
			$shown = $value;
			if ($cardUrl) {
				$shown = "<a class='kk-card-link' href='" . htmlspecialchars($cardUrl) . "'>$shown</a>";
			}
			return "<td align='right' title='" . htmlspecialchars($debettext) . "'>$shown</td>";
		},
		"generateSearch" => function ($column, $term) {
			$field = $column['sqlOverride'] ? $column['sqlOverride'] : $column['field'];
			$term = db_escape_string(trim($term, "'"));

			if (empty($term)) {
				return "1=1";
			}

			return "$field::text ILIKE '%$term%'";
		},
		'defaultSortDirection' => 'asc'
	),

	// Debet VAT column
	array(
		'field' => 'debet_vat',
		'headerName' => findtekst('770|Moms', $sprog_id),
		'type' => 'text',
		'width' => '0.8',
		'align' => 'center',
		'sortable' => false,
		'searchable' => false,
		'render' => function($value, $row, $column) use ($regnaar) {
			global $regnaar;
			$saved_vat = get_saved_vat_code($row, 'debetvat');
			$vat = ($saved_vat === null) ? '' : $saved_vat;
			$dtype = isset($row['d_type']) ? trim($row['d_type']) : '';
			$debet = isset($row['debet']) ? trim($row['debet']) : '';
			$other_vat = get_saved_vat_code($row, 'kreditvat');
			if (!$row['momsfri'] && !$other_vat && ($saved_vat === null || $saved_vat === '') && $debet && $dtype != 'D' && $dtype != 'K') {
				$query2 = db_select("select moms from kontoplan where kontonr='$debet' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
				if ($row2 = db_fetch_array($query2)) {
					$vat = isset($row2['moms']) ? trim($row2['moms']) : '';
				}
			}
			return "<td align='center'>" . htmlspecialchars($vat) . "</td>";
		}
	),


	###########
	// D/K Type for Kredit
	array(
		'field' => 'k_type',
		'headerName' => 'D/K',
		'type' => 'text',
		'width' => '0.5',
		'align' => 'center',
		'sortable' => false,
		'searchable' => false
	),


	// Kredit column
	array(
		'field' => 'kredit',
		'headerName' => findtekst('1001|Kredit', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'align' => 'left',
		'sortable' => true,
		'defaultSort' => true,
		"sqlOverride" => "k.kredit",
		"valueGetter" => function ($value, $row, $column) {
			return $value;
		},
		// Add custom render function to include title
		'render' => function($value, $row, $column) use ($regnaar, $kladde_id) {
			global $regnaar;
			$account = (string) $row['kredit'];
			$accountSql = db_escape_string($account);
			$accountTypeSql = db_escape_string((string) $row['k_type']);
			$year = (int) $regnaar;
			$kredittext = '';
			if ($row['k_type'] == 'F' && $account) {
				$query2 = db_select("select beskrivelse from kontoplan where kontonr='$accountSql' and regnskabsaar='$year'", __FILE__ . " linje " . __LINE__);
				if ($row2 = db_fetch_array($query2)) {
					$kredittext = trim($row2['beskrivelse']);
					$saved_vat = get_saved_vat_code($row, 'kreditvat');
					if ($saved_vat !== null && $saved_vat !== '') {
						$kredittext = $kredittext . " - " . $saved_vat;
					}
				}
			} elseif (($row['k_type'] == 'D' || $row['k_type'] == 'K') && $account) {
				$query2 = db_select("select firmanavn from adresser where kontonr='$accountSql' and art = '$accountTypeSql'", __FILE__ . " linje " . __LINE__);
				if ($row2 = db_fetch_array($query2)) {
					$kredittext = trim($row2['firmanavn']);
				}
			}

			$cardUrl = kk_account_card_link($row['k_type'], $account, $kladde_id);
			$shown = $value;
			if ($cardUrl) {
				$shown = "<a class='kk-card-link' href='" . htmlspecialchars($cardUrl) . "'>$shown</a>";
			}
			return "<td align='right' title='" . htmlspecialchars($kredittext) . "'>$shown</td>";
		},
		"generateSearch" => function ($column, $term) {
			$field = $column['sqlOverride'] ? $column['sqlOverride'] : $column['field'];
			$term = db_escape_string(trim($term, "'"));

			if (empty($term)) {
				return "1=1";
			}

			return "$field::text ILIKE '%$term%'";
		},
		'defaultSortDirection' => 'asc'
	),

	// Kredit VAT column
	array(
		'field' => 'kredit_vat',
		'headerName' => findtekst('770|Moms', $sprog_id),
		'type' => 'text',
		'width' => '0.8',
		'align' => 'center',
		'sortable' => false,
		'searchable' => false,
		'render' => function($value, $row, $column) use ($regnaar) {
			global $regnaar;
			$saved_vat = get_saved_vat_code($row, 'kreditvat');
			$vat = ($saved_vat === null) ? '' : $saved_vat;
			$ktype = isset($row['k_type']) ? trim($row['k_type']) : '';
			$kredit = isset($row['kredit']) ? trim($row['kredit']) : '';
			$other_vat = get_saved_vat_code($row, 'debetvat');
			if (!$row['momsfri'] && !$other_vat && ($saved_vat === null || $saved_vat === '') && $kredit && $ktype != 'D' && $ktype != 'K') {
				$query2 = db_select("select moms from kontoplan where kontonr='$kredit' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
				if ($row2 = db_fetch_array($query2)) {
					$vat = isset($row2['moms']) ? trim($row2['moms']) : '';
				}
			}
			return "<td align='center'>" . htmlspecialchars($vat) . "</td>";
		}
	),

	// Faktura
	array(
		'field' => 'faktura',
		'headerName' => findtekst('828|Fakturanr.', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'align' => 'right',
		'sortable' => false,
		'searchable' => true
	),

	// Amount/Beløb
	array(
		'field' => 'belob',
		'headerName' => findtekst('934|Beløb', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'align' => 'right',
		'sortable' => true,
		'searchable' => true,
		// 'decimalPrecision' => 2,
		'defaultSort' => true,
		"sqlOverride" => "k.amount",
		"valueGetter" => function ($value, $row, $column) {
			return is_numeric($value) ? dkdecimal($value, 2) : $value;
		},
		"generateSearch" => function ($column, $term) {
			$field = $column['sqlOverride'] ? $column['sqlOverride'] : $column['field'];
			$term = db_escape_string(trim($term, "'"));

			if (empty($term)) {
				return "1=1";
			}

			// Cast integer field to text for ILIKE search
			return "$field::text ILIKE '%$term%'";
		},
		'defaultSortDirection' => 'asc'
	),

	// Afdeling (if visible)
	array(
		'headerName' => findtekst('2464|Afd.', $sprog_id),
		'type' => 'number',
		'width' => '1',
		'align' => 'right',
			'sortable' => false,
		'searchable' => false,
		'hidden' => !$vis_afd

	),

	// Ansat (if visible)
	array(
		'headerName' => findtekst('589|Ansat', $sprog_id),
		'type' => 'text',
		'width' => '1',
		'hidden' => !$vis_ansat,
		'sortable' => false,
		'searchable' => false
	),

	// Projekt (if visible)
	array(
		'headerName' => 'Proj.',
		'type' => 'number',
		'width' => '1',
		'align' => 'right',
		'sortable' => false,
		'searchable' => false,
		'hidden' => !$vis_projekt

	),

	// Valuta (if visible)
	array(
        'field' => 'valuta_navn',
		'headerName' => findtekst('1069|Valuta', $sprog_id),
		'type' => 'text',
		'width' => '1',
		'hidden' => !$vis_valuta,
		'sortable' => false,
		'searchable' => false

	),

	// Forfald (if there are debitor/kreditor entries)
	array(
		'field' => 'forfaldsdate',
		'headerName' => findtekst('1070|Forfald', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'sortable' => true,
		'searchable' => true,
		"sqlOverride" => "k.forfaldsdate",
		'valueGetter' => function($value, $row, $column) {
			return dkdato($value);
		},
		'generateSearch' => function ($column, $term) {
			return generateSearch($column, $term);
		},
	),

	// Betalings-ID (if visible)
	array(
		'field' => 'betal_id',
		'headerName' => findtekst('2534|Betalings-ID', $sprog_id),
		'type' => 'text',
		'width' => '1.5',
		'sortable' => false,
		'searchable' => false,
		'hidden' => !($vis_forfald && $vis_bet_id)
	),

	// Momsfri
	array(
		'field' => 'momsfri',
		'headerName' => findtekst('2589|u/m', $sprog_id),
		'type' => 'text',
		'width' => '0.5',
		'align' => 'center',
		'sortable' => false,
		'searchable' => false,
		'render' => function($value, $row, $column) {
			return "<td align='center'>" . (strstr($value, 'on') ? 'V' : '') . "</td>";
		}
	),

	// Position - used for maintaining user-defined order
	array(
		'field' => 'pos',
		'headerName' => 'Position',
		'type' => 'text',
		'width' => '1',
		'align' => 'center',
		'sortable' => true,
		'searchable' => false,
		'defaultSort' => true,
		'defaultSortDirection' => 'asc',
		// The position only orders the lines on screen; print leaves it out
		'render' => function($value, $row, $column) {
			return "<td align='" . grid_align($column['align'] ?? 'center') . "' class='kk-print-off'>" . (is_numeric($value) ? (int)$value : '') . "</td>";
		}
	)
);
##########
function generateSearch(array $column, string $term): string {
    $field = !empty($column['sqlOverride']) ? $column['sqlOverride'] : $column['field'];
    $term  = trim($term);

    if ($term === '') {
        return "1=1";
    }

    // single date
    if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $term, $matches)) {
        $sqlDate = db_escape_string(
            $matches[3] . '-' .
            str_pad($matches[2], 2, '0', STR_PAD_LEFT) . '-' .
            str_pad($matches[1], 2, '0', STR_PAD_LEFT)
        );
        return "$field = '$sqlDate'";
    }

    // date range
    if (strpos($term, ':') !== false) {
        [$date1, $date2] = array_map('trim', explode(':', $term, 2));

        if ($date1 === '' || $date2 === '') {
            return "1=1";
        }

        if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $date1, $m1)) {
            $date1 = $m1[3] . '-' . str_pad($m1[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m1[1], 2, '0', STR_PAD_LEFT);
        }

        if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $date2, $m2)) {
            $date2 = $m2[3] . '-' . str_pad($m2[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m2[1], 2, '0', STR_PAD_LEFT);
        }

        return sprintf(
            "%s >= '%s' AND %s <= '%s'",
            $field,
            db_escape_string($date1),
            $field,
            db_escape_string($date2)
        );
    }

    $term = db_escape_string($term);
    return "$field::text ILIKE '%$term%'";
}

#########
// Add metaColumn for undo button if bogført
$metaColumnFn = null;
if (!$udskriv && $bogfort != 'S') {
    $metaColumnFn = function($row) use ($kladde_id) {
		global $sprog_id;
        $id = $row['id'];
        return "<td class='kk-undo' title='" . findtekst('1574|Tilbagefør postering', $sprog_id) . "'>
            <a href='../finans/kassekladde.php?kladde_id=$kladde_id&ompost=$id' id='undo'>
            <img alt='undo' src='../ikoner/undo.png' style='border: 0px solid; width: 18px; height: 17px;'></a>
        </td>";
    };
}

$metaColumnHeaders = array();
if (!$udskriv && $bogfort != 'S') {
    $metaColumnHeaders[] = ''; // Empty header for undo button column
}

// Define filters
$filters = array();

// Build the grid data structure
$grid_data = array(
    'query' => build_kassekladde_query($kladde_id, $kksort),
    'columns' => $columns,
    'filters' => $filters,
    'metaColumn' => $metaColumnFn,
    'metaColumnHeaders' => $metaColumnHeaders,
    // The print view lists every line; the screen keeps its page of lines
    'printAll' => (bool)$udskriv
);

// Add row styling function if kontrolkonto is set
$rowStyleFn = null;
if ($kontrolkonto) {
    $rowStyleFn = function($row) {
        // Add any special row styling
        return '';
    };
}
###############################
print '<style>

    /* Border radius for buttons #20260513-2*/
    input[type="submit"],
    input[type="button"],
	button[type="submit"],
	button,
    .button {
        border-radius: 4px;
    }

    /* Print-only copy of a text field (kkPrintText()) */
    .kk-print-text {
        display: none;
    }

    /* Print styles */
    @media print {
        /* The journal number, date, note and balance only show on paper */
        .kassekladde-print-header,
        .kk-print-balance {
            display: block !important;
        }
        .kk-print-balance {
            margin-top: 6px;
            font-size: 9pt;
        }
        .kk-print-balance.kk-print-stale {
            display: none !important;
        }
        /* A posted journal prints its lines without the grid controls */
        .datatable thead tr:nth-child(2),
        .datatable tfoot,
        #footer-box,
        .datatable .filler-row,
        .kk-undo {
            display: none !important;
        }
        /* Hide navigation and non-essential elements - including Saldi framework elements */
        .sidebar,
        .side-menu,
        .left-menu,
        #sidebar,
        #side-menu,
        #left-menu,
        nav,
        .nav,
        .navigation,
        .top-menu,
        #top-menu,
        .top-header,
        .kassekladde-note-tb,
        .table-con,
        .header-row,
        .kassekladde-footer,
        #header,
        .headerbtnLft,
        .headerbtnRght,
        .content-noside > div:first-child,
        form input[type="submit"],
        form input[type="button"],
        .button,
        a[href*="print"],
        #questionmark,
        footer,
        .footer,
        #footer,
        .top_menu,
        #top_menu,
        .side_menu,
        #side_menu,
        .fixedFooter,
        #footer-box,
        /* Saldi framework specific elements */
        .navbar,
        .logobar,
        .menuBar,
        .dropdownMenu,
        .dropDown,
        .dropDownbtn,
        .dropdownContent-Fin,
        .dropdownContent-Kun,
        .dropdownContent-Lev,
        .dropdownContent-Lag,
        .dropdownContent-Sys,
        .dropdownContent-Bru,
        .logo-link,
        .logo-container,
        .logo,
        .logo-name,
        .logoimg,
        .leftmenuholder,
        .leftmenu,
        .leftmenuhead,
        #leftmenuholder {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            min-height: 0 !important;
            max-height: 0 !important;
            overflow: hidden !important;
            width: 0 !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        /* Reset sticky and fixed positioning */
        .kassekladde-thead {
            position: static !important;
        }

        * {
            position: static !important;
            box-sizing: border-box !important;
        }

        /* Critical fix for Chrome blank page issue */
        html, body {
            margin: 0 !important;
            padding: 10px !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            overflow: visible !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .content-noside {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
        }

        /* Reset Saldi content container margins - .content has margin-top: 70px for fixed nav */
        .content {
            margin: 0 !important;
            margin-top: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            min-width: 0 !important;
        }

        /* Flex container reset */
        .flex-container {
            display: block !important;
            min-width: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            justify-content: initial !important;
        }

        /* Fix table height issues that cause blank pages */
        table {
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            page-break-inside: auto;
            border-collapse: collapse;
        }
        tr {
            page-break-inside: avoid;
            page-break-after: auto;
            height: auto !important;
        }
        thead {
            display: table-header-group;
        }
        td, th {
            overflow: visible !important;
            white-space: normal !important;
            word-wrap: break-word !important;
            text-overflow: clip !important;
            padding: 4px 8px !important;
            max-width: none !important;
            height: auto !important;
        }

        /* Critical fix for outerTable height=100% HTML attribute */
        .outerTable,
        .outerTable tbody,
        .outerTable tr,
        .outerTable td {
            height: auto !important;
            min-height: 0 !important;
        }

        /* Reset any div with height: 100% */
        div.vindue,
        .print-view,
        div {
            height: auto !important;
            min-height: 0 !important;
        }

        /* Global table reset for print - remove all borders */
        table, tr, td, th {
            border: none !important;
            border-collapse: collapse !important;
        }

        /* Ensure data table is visible and properly styled */
        .dataTable, .dataTableForm, .outerTable, .formnavi, .print-view table {
            display: table !important; /* Restore table display to prevent clipping */
            border-collapse: collapse !important;
            border: none !important;
            height: auto !important;
            min-height: 0 !important;
            width: 100% !important;
            font-size: 7pt !important; /* Further reduced font size to fit all 16 columns */
            table-layout: auto !important; /* Allow browser to balance column widths */
        }

        .dataTable td, .dataTableForm td, .outerTable td, .formnavi td, .print-view td,
        .dataTable th, .dataTableForm th, .outerTable th, .formnavi th, .print-view th {
            border: none !important;
            border-bottom: 1px solid #eee !important;
            background-color: transparent !important;
            padding: 2px 1px !important; /* Minimal padding */
            word-wrap: break-word !important;
        }

        /* Bilagstekst prints as wrapping text instead of an input cut at its width */
        .dataTableForm td.kk-besk {
            min-width: 180px !important;
            max-width: 260px !important;
        }
        .dataTableForm td.kk-besk input {
            display: none !important;
        }
        .dataTableForm td.kk-besk .kk-print-text {
            display: inline !important;
            white-space: normal !important;
        }

        .dataTable th, .dataTableForm th, .outerTable th, .formnavi th, .print-view th {
            background-color: #f2f2f2 !important;
            font-weight: bold !important;
            text-align: left !important;
            border-bottom: 2px solid #ccc !important;
            white-space: nowrap !important;
        }

        /* Zebra striping for rows */
        .dataTable tbody tr:nth-child(even),
        .dataTableForm tbody tr:nth-child(even),
        .formnavi tbody tr:nth-child(even),
        .print-view tbody tr:nth-child(even),
        tr.table-row:nth-child(even) {
            background-color: #f2f2f2 !important;
        }

        /* The attachment clip, the position handle and the line buttons have no use on paper */
        .drag-handle, .clip-cell, .kk-print-off,
        .datatable th.clip, .datatable th.pos {
            display: none !important;
        }

        /* Remove input borders and backgrounds in print */
        input.inputbox, select.inputbox, input[type="text"], input[type="checkbox"], input[type="button"], input[type="submit"] {
            border: none !important;
            background: transparent !important;
            padding: 0 !important;
            margin: 0 !important;
            box-shadow: none !important;
            appearance: none !important;
            -webkit-appearance: none !important;
            color: black !important;
            width: 100% !important; /* Allow inputs to fill cell width */
            min-width: 0 !important;
        }

        /* Ensure all content is visible */
        .formnavi, .dataTableForm, .kassekladde-scroll-container, .print-view {
            overflow: visible !important;
            height: auto !important;
            min-height: 0 !important;
            display: block !important;
            width: 100% !important;
        }

        .kassekladde-scroll-container {
            display: block !important;
        }

        /* Hide top menu and navigation bars */
        .logobar,
        .navbar,
        .menuBar,
        .dropdownMenu,
        .logo-bg,
        .logo,
        .logo-container,
        .content-noside > .headLink,
        .top-header-container {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            min-height: 0 !important;
        }

        /* Force override of HTML height attributes on tables */
        table[height] {
            height: auto !important;
            min-height: 0 !important;
        }

        /* Additional body reset */
        body {
            padding-bottom: 0 !important;
            margin-bottom: 0 !important;
        }

        /* Switch to landscape orientation to fit all columns */
        @page {
            size: landscape;
            margin: 0.5cm;
        }
    }

</style>';
// Text typed after the page loaded prints too: copy each Bilagstekst into its print-only text
print "<script>
window.addEventListener('beforeprint', function () {
	document.querySelectorAll('td.kk-besk').forEach(function (cell) {
		var input = cell.querySelector('input'), text = cell.querySelector('.kk-print-text');
		if (input && text) text.textContent = input.value;
	});
	// The balance line was computed from the saved lines; with unsaved changes it may not match the paper
	// A field still being typed in has not fired change (docChange) yet, so compare every field with its loaded value too
	var balance = document.querySelector('.kk-print-balance');
	if (balance) {
		var edited = Array.prototype.some.call(document.querySelectorAll('table.dataTableForm input, table.dataTableForm select'), function (field) {
			if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
			if (field.tagName === 'SELECT') {
				var loaded = Array.prototype.findIndex.call(field.options, function (o) { return o.defaultSelected; });
				return field.selectedIndex !== (loaded < 0 ? 0 : loaded);
			}
			return field.type !== 'hidden' && field.value !== field.defaultValue;
		});
		balance.classList.toggle('kk-print-stale', edited || balance.hasAttribute('data-rejected') || (typeof docChange !== 'undefined' && !!docChange));
	}
});
</script>";
//For grid print, use the customized grid print.
  print "<script>
// No override for window.print to allow native browser print dialog
</script>";

##################

if (!$udskriv) {
// SST-856: the saved sorting is the single truth, so the form URL carries none. A kksort here
// without a kkdir made every save look like a sort click and reset the direction.
$action_url = "../finans/kassekladde.php";
$action_params = array();
if ($kladde_id) {
    $action_params[] = "kladde_id=$kladde_id";
}
if ($tjek) {
    $action_params[] = "tjek=$tjek";
}
if ($action_params) {
    $action_url .= '?' . implode('&', $action_params);
}
print "<form name='kassekladde' id='kassekladde' action='$action_url' method='post' autocomplete='off'>";
print "<input type='hidden' name='kk_save_token' value='" . bin2hex(random_bytes(32)) . "'>";
print "<input type='hidden' name='kladde_id' value='$kladde_id'>";
print "<input type='hidden' name='kladdenote' value='$kladdenote'>";
print "<tr><td width='100%' valign='top' height='1%' align='center' class='kassekladde-note-tb'>
       <table width='100%' cellpadding='0' cellspacing='0' border='0' align='center' valign='top'>";
print "<tbody>"; # Tabel 1.2 -> bemærkningstekst
print "<tr style='vertical-align: middle;'>"; # Added vertical-align
print "<td width='14%' align='center'><span id='kk-balance-status'></span></td>";
// The note field shrinks (up to 750px) so the row fits a 1280px screen
print "<td align='left' style='white-space: nowrap; width: 100%;'><div style='display: flex; align-items: center; gap: 4px;'><b><span title='" . findtekst('1559|Her kan skrives en bemærkning til kladden', $sprog_id) . "'>" . findtekst('599|Bemærkning', $sprog_id) . ":</span></b>
<input class='inputbox' type='text' style='flex: 1 1 auto; min-width: 120px; max-width: 750px; vertical-align: middle;' name='ny_kladdenote' value='$kladdenote'
onchange='javascript:docChange = true;'></div></td>";
print journalDocumentsClip($kladde_id, $sprog_id);
print fiscalYearSwitchCell($regnaar, $kladde_id, $bogfort, $sprog_id);
if ($bogfort == "-") {
	$page_display = false;
    if (!isset($kontrolkonto) && isset($_COOKIE['saldi_ktrkto'])) $kontrolkonto = $_COOKIE['saldi_ktrkto'];
    if ($kontrolkonto == "-") $kontrolkonto = "";
    // SST-1039: a visible label like Regnskabsår, 20px from the cell before it
    print "<td style='padding-left: 20px; white-space: nowrap; vertical-align: middle;'><span title='" . findtekst('1560|Angiv kontonummer til kontrol af kontobevægelser', $sprog_id) . "'><b><label for='kkKontrolkonto'>" . findtekst('journal.control_account|Kontrolkonto', $sprog_id) . ":</label></b> <input id='kkKontrolkonto' class='inputbox' type='text' style='text-align:right;width:80px; vertical-align: middle;' name='kontrolkonto' value='$kontrolkonto' onchange='javascript:docChange = true;'></span></td>";
} else {
    print "<td width='120px' align='left' style='padding-left: 20px; vertical-align: middle;'><span title='" . findtekst('1561|Klik her for at opdatere', $sprog_id) . "'><input type='submit' class='button gray small' style='width:120px; vertical-align: middle;' accesskey='o' value='" . findtekst('898|Opdatér', $sprog_id) . "' name='updateNote' onclick='javascript:docChange = false;'></span></td>";
}
// SD-706: every saved line of the journal as a CSV file, next to the printer
print journalCsvExportCell($kladde_id, $sprog_id, $charset, $db);

// A posted journal shows one page of the grid on screen, so its print opens the print view with every line
if ($bogfort && $bogfort != '-') {
	$printLink = "href='../finans/kassekladde.php?kladde_id=" . (int)$kladde_id . "&amp;udskriv=1' target='_blank'";
} else {
	$printLink = "href='javascript:void(0)' onclick='window.print(); return false;'";
}
print "<td align='center' style='padding-left: 20px; vertical-align: middle;'>
    <a $printLink>
    <img src='../ikoner/print.png' style='border: 0px solid; vertical-align: middle;' title='Print'></a></td></tr>\n";
print "</tbody></table>"; # Tabel 1.2 <- bemærkningstekst
	#}

}
if ($udskriv)
	print "<tr><td style='width:100%;'>";
else
	print "<tr><td style='height:100%;width:100%;'>";

##########################
// Create the datagrid
if (($bogfort && $bogfort != '-') || $udskriv) {
  	#echo "<center>";
    if (!$udskriv) {  // Close the form if it's open Searches don't work without this
        print "</form>";
    }
	print "<div style='width: 100%; height: calc(98vh - 34px - 18px);'>";
		$cashGridId = "kass_{$bruger_id}_{$kladde_id}";
		// 20260306 Sawaneh - Changed $brugernavn to $bruger_id to fix bug when username is an email (e.g. hau@skjern-net.dk). Special chars like @ and . break JS function names, CSS selectors and HTML IDs.
		// OLD: create_datagrid("kass_$brugernavn", $grid_data);
		create_datagrid($cashGridId, $grid_data);
	print "</div>";
	########
	// Add preserved parameters // heredoc works as long as it'd indent is the same indentation as the least indented line in the heredoc
    echo <<<SCRIPT
		<script>
		document.addEventListener('DOMContentLoaded', function() {
			// OLD: const form = document.querySelector('#datatable-wrapper-kass_$brugernavn form');
			const form = document.querySelector('#datatable-wrapper-$cashGridId form');
			if (form) {
				// Add kladde_id
				const kladdeInput = document.createElement('input');
				kladdeInput.type = 'hidden';
				kladdeInput.name = 'kladde_id';
				kladdeInput.value = '$kladde_id';
				form.appendChild(kladdeInput);

				// Add tjek
				const tjekInput = document.createElement('input');
				tjekInput.type = 'hidden';
				tjekInput.name = 'tjek';
				tjekInput.value = '$tjek';
				form.appendChild(tjekInput);
			}
		});
		</script>
		SCRIPT;
	########


}else{
	if($bogfort != 'V' ){
		// Panel-sektioner i det blaa kontoopslag - laeses af accountAutocomplete.js (default: begge til)
		$ac_forslag_on = in_array('ac_forslag', $kk_panel_hidden, true) ? 'false' : 'true';
		$ac_opslag_on  = in_array('ac_opslag',  $kk_panel_hidden, true) ? 'false' : 'true';
		print "<script>window.saldiAutocompleteOptions={showLastPostings:$ac_forslag_on,showAccountLookup:$ac_opslag_on};</script>";
		// Column visibility — hide rules + gear settings panel (same look as the product card fieldVisibility panel)
		print "<style>";
		foreach ($kk_hidden_cols as $hc) {
			print ".kk-col-" . htmlspecialchars($hc, ENT_QUOTES, $charset) . "{display:none;}";
		}
		print "
		.kkVisFab{position:fixed;right:14px;top:70px;z-index:9998;width:38px;height:38px;border:none;border-radius:50%;background:#15488f;color:#fff;font-size:19px;line-height:38px;text-align:center;cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,.35);transition:transform .25s ease, background .2s ease;padding:0;}
		.kkVisFab:hover{background:#1d5cb4;transform:rotate(60deg);}
		#kkVisPanel{position:fixed;right:14px;top:116px;z-index:9999;width:235px;background:#fff;border:1px solid #c6d2e4;border-radius:8px;box-shadow:0 6px 18px rgba(21,72,143,.25);font-family:Verdana, Arial, sans-serif;font-size:11px;color:#333;opacity:0;visibility:hidden;transform:translateX(12px);transition:opacity .2s ease, transform .2s ease, visibility .2s;}
		#kkVisPanel.kkVisOpen{opacity:1;visibility:visible;transform:translateX(0);}
		.kkVisHead{background:#15488f;color:#fff;font-weight:bold;font-size:12px;padding:8px 10px;border-radius:7px 7px 0 0;}
		.kkVisIntro{padding:7px 10px 4px 10px;color:#667;line-height:1.4;}
		.kkVisList{max-height:320px;overflow-y:auto;padding:4px 6px 6px 6px;}
		.kkVisRow{display:flex;align-items:center;gap:7px;padding:5px 6px;border-radius:5px;cursor:pointer;user-select:none;}
		.kkVisRow:hover{background:#eef3fa;}
		.kkVisRow input{margin:0;cursor:pointer;}
		.kkVisRow input:not(:checked)+span{color:#99a;text-decoration:line-through;}
		.kkVisRow input[type=radio]:not(:checked)+span{color:inherit;text-decoration:none;}
		.kkVisGroup{padding:5px 6px 1px 6px;font-weight:bold;color:#15488f;}
		.kkVisSplit{margin:4px 6px;border:none;border-top:1px solid #dde5f0;}
		.kkVisFoot{border-top:1px solid #dde5f0;padding:7px 10px;text-align:right;}
		.kkVisFoot button{background:none;border:none;padding:0;font:inherit;color:#15488f;cursor:pointer;text-decoration:underline;}
		#kkVisToggle:not(.kkVisFab){position:relative;}
		.kkVisNewDot{position:absolute;top:3px;right:4px;width:7px;height:7px;border-radius:50%;background:#E0913A;pointer-events:none;}
		@media print{#kkVisToggle,#kkVisPanel{display:none;}}
		</style>";
		$kkVisTitle   = findtekst('3380|Tilpas visning', $sprog_id);
		// Small dot on the gear until the panel has been opened once (key of the former first-time bubble)
		$kkVisNewKey  = 'saldiKkHint_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $db . '_' . $bruger_id . '_' . $brugernavn);
		$kkVisNewTip  = str_replace(array('\\', "'", '"', '<'), array('\\\\', "\\'", '\\x22', '\\x3c'), findtekst('view.gear_new|Tilpas visning: vælg hvad der vises', $sprog_id));
		$kkVisHelp    = findtekst('5145|Vælg hvilke kolonner og opslagssektioner der vises i kassekladden. Gælder kun visningen for dig.', $sprog_id);
		# 5146, ikke 3382: pa nogle installationer holder tekster-tabellen allerede 3382 med en anden tekst
		$kkVisShowAll = findtekst('5146|Vis alle', $sprog_id);
		if ($menu != 'S') {
			// menu S renders the gear inside the top line (topLineKassekladde.php); other menus get a floating button
			print "<button type='button' id='kkVisToggle' class='kkVisFab' title='" . htmlspecialchars($kkVisTitle, ENT_QUOTES, $charset) . "'>&#9881;</button>";
		}
		print "<div id='kkVisPanel'>";
		print "<div class='kkVisHead'>$kkVisTitle</div>";
		print "<div class='kkVisIntro'>$kkVisHelp</div>";
		print "<div class='kkVisList'>";
		foreach ($kk_toggle_cols as $ckey => $clabel) {
			$checked = in_array($ckey, $kk_hidden_cols, true) ? '' : 'checked';
			print "<label class='kkVisRow'><input type='checkbox' class='kk-col-toggle' data-col='" . htmlspecialchars($ckey, ENT_QUOTES, $charset) . "' $checked><span>" . htmlspecialchars($clabel, ENT_QUOTES, $charset) . "</span></label>";
		}
		$kk_panel_labels = array(
			'ac_forslag' => findtekst('5142|Kontoforslag (sidste 5)', $sprog_id),
			'ac_opslag'  => findtekst('5143|Konto-opslag', $sprog_id),
		);
		print "<hr class='kkVisSplit'>";
		foreach ($kk_panel_labels as $ckey => $clabel) {
			$checked = in_array($ckey, $kk_panel_hidden, true) ? '' : 'checked';
			print "<label class='kkVisRow'><input type='checkbox' class='kk-col-toggle' data-col='" . htmlspecialchars($ckey, ENT_QUOTES, $charset) . "' $checked><span>" . htmlspecialchars($clabel, ENT_QUOTES, $charset) . "</span></label>";
		}
		print "<hr class='kkVisSplit'>";
		// SD-721: on, a kreditor is created from the CVR register without asking when a pool document's supplier is unknown
		$kkAutoKred = findtekst('5359|Opret kreditor automatisk', $sprog_id);
		$checked = in_array('kred_auto', $kk_opts_on, true) ? 'checked' : '';
		print "<label class='kkVisRow'><input type='checkbox' class='kk-opt-toggle' data-opt='kred_auto' $checked><span>" . htmlspecialchars($kkAutoKred, ENT_QUOTES, $charset) . "</span></label>";
		// SD-722: on (the default), the document pool fills Debet with the contra account suggested from the kreditor's history
		$kkAutoModk = findtekst('5390|Udfyld modkonto automatisk', $sprog_id);
		$checked = in_array('modk_off', $kk_opts_off, true) ? '' : 'checked';
		print "<label class='kkVisRow'><input type='checkbox' class='kk-opt-toggle kk-optout' data-opt='modk_off' $checked><span>" . htmlspecialchars($kkAutoModk, ENT_QUOTES, $charset) . "</span></label>";
		// SD-726: what Ctrl+↓ / Ctrl+↑ do in the journal and the pool; the default isn't stored
		print "<hr class='kkVisSplit'>";
		print "<div class='kkVisGroup'>" . htmlspecialchars(findtekst('5395|Ctrl + pil op/ned', $sprog_id), ENT_QUOTES, $charset) . "</div>";
		$kkCtrlArrow = array(
			'lines' => findtekst('5396|Hop mellem linjer', $sprog_id),
			'save'  => findtekst('5397|Gem og gå til næste/forrige', $sprog_id),
		);
		foreach ($kkCtrlArrow as $value => $label) {
			$checked = $kk_shortcuts['ctrl_arrow'] === $value ? 'checked' : '';
			print "<label class='kkVisRow'><input type='radio' name='kkScCtrlArrow' class='kk-sc-choice' data-sc='ctrl_arrow' data-default='lines' value='$value' $checked><span>" . htmlspecialchars($label, ENT_QUOTES, $charset) . "</span></label>";
		}
		print "</div>";
		print "<div class='kkVisFoot'><button type='button' id='kkVisShowAll'>" . htmlspecialchars($kkVisShowAll, ENT_QUOTES, $charset) . "</button></div>";
		print "</div>";
		print "<script>
		function kkApplyColToggle(col,show){
			if(col==='ac_forslag'||col==='ac_opslag'){
				window.saldiAutocompleteOptions=window.saldiAutocompleteOptions||{};
				if(col==='ac_forslag'){window.saldiAutocompleteOptions.showLastPostings=show;}
				else{window.saldiAutocompleteOptions.showAccountLookup=show;}
			}else{
				document.querySelectorAll('.kk-col-'+col).forEach(function(el){el.style.display=show?'table-cell':'none';});
			}
		}
		/**
		 * Post hidden columns/panels, enabled opt-ins, disabled opt-outs and nondefault shortcuts.
		 * The server stores these tokens in the user's KASKL box3; an unchecked
		 * automatic contra-account option contributes modk_off. Request failures are ignored.
		 * @returns {void} Starts a keepalive request without returning its promise.
		 */
		function kkSaveCols(){
			var hidden=[];
			document.querySelectorAll('.kk-col-toggle').forEach(function(cb){if(!cb.checked) hidden.push(cb.getAttribute('data-col'));});
			document.querySelectorAll('.kk-opt-toggle').forEach(function(cb){if(cb.checked!==cb.classList.contains('kk-optout')) hidden.push(cb.getAttribute('data-opt'));});
			document.querySelectorAll('.kk-sc-choice').forEach(function(rb){if(rb.checked && rb.value!==rb.getAttribute('data-default')) hidden.push('sc.'+rb.getAttribute('data-sc')+'='+rb.value);});
			var fd=new FormData();fd.append('save_kk_cols',hidden.join(','));
			// keepalive: a reload right after toggling must not cancel the save request
			fetch(window.location.pathname+window.location.search,{method:'POST',body:fd,credentials:'same-origin',keepalive:true}).catch(function(){});
		}
		document.addEventListener('change',function(e){
			if(e.target.classList.contains('kk-opt-toggle')){kkSaveCols();return;}
			if(e.target.classList.contains('kk-sc-choice')){
				// SD-726: takes effect at once (fieldNavigation.js reads it on every key)
				window.saldiShortcuts=window.saldiShortcuts||{};
				window.saldiShortcuts[e.target.getAttribute('data-sc')]=e.target.value;
				kkSaveCols();
				return;
			}
			if(!e.target.classList.contains('kk-col-toggle')) return;
			kkApplyColToggle(e.target.getAttribute('data-col'),e.target.checked);
			kkSaveCols();
		});
		(function(){
			var panel=document.getElementById('kkVisPanel');
			var toggleBtn=document.getElementById('kkVisToggle');
			if(!toggleBtn){return;}
			var newKey='" . $kkVisNewKey . "', newDot=null, oldTitle=toggleBtn.title;
			try{
				if(!localStorage.getItem(newKey)){
					newDot=document.createElement('span');
					newDot.className='kkVisNewDot';
					toggleBtn.appendChild(newDot);
					toggleBtn.title='" . $kkVisNewTip . "';
				}
			}catch(e){}
			toggleBtn.addEventListener('click',function(){
				if(newDot){
					newDot.remove();
					newDot=null;
					toggleBtn.title=oldTitle;
					try{localStorage.setItem(newKey,'1');}catch(e){}
				}
				var r=toggleBtn.getBoundingClientRect();
				panel.style.top=(r.bottom+6)+'px';
				panel.classList.toggle('kkVisOpen');
			});
			document.addEventListener('click',function(e){
				if(panel.classList.contains('kkVisOpen') && !panel.contains(e.target) && e.target!==toggleBtn && !toggleBtn.contains(e.target)){panel.classList.remove('kkVisOpen');}
			});
			document.getElementById('kkVisShowAll').addEventListener('click',function(){
				// apply all toggles first, then persist ONCE - one change event per box
				// would fire N concurrent saves that can complete out of order
				document.querySelectorAll('#kkVisPanel .kk-col-toggle').forEach(function(cb){
					if(!cb.checked){cb.checked=true;kkApplyColToggle(cb.getAttribute('data-col'),true);}
				});
				kkSaveCols();
			});
		})();
		</script>";

		$kk_editable_view = true;
		print "<div class='kassekladde-scroll-container'>";
		print "<center><table cellpadding='0' cellspacing='0' border='0' align = 'center' class='formnavi dataTableForm'>";

		print "<thead class='kassekladde-thead'>"; # Tabel 1.3 -> kladdelinjer
		print "<tr class='table-krow'><td colspan='24' style='padding: 10px 0;'></td></tr>";
		$_next_dir   = ($kkdir == 'asc') ? 'desc' : 'asc';
		$_bilag_dir  = $_next_dir;
		$_date_dir   = $_next_dir;
		$_amount_dir = $_next_dir;
		print "<tr>";
		if ($vis_bilag && !$fejl && !$udskriv)
			print "<td class='kk-print-off'></td>";
		print "<td align = center><b><span title= '" . findtekst('1562|Skriv - (minus) for at slette en linje', $sprog_id) . "'><a href=../finans/kassekladde.php?kladde_id=$kladde_id&kksort=bilag,transdate&kkdir=$_bilag_dir&tjek=$kladde_id>" . findtekst('671|Bilag', $sprog_id) . "</a></b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1563|Angiv dato som ddmmyy (f.eks 241205)', $sprog_id) . "'><a href=../finans/kassekladde.php?kladde_id=$kladde_id&kksort=transdate,bilag&kkdir=$_date_dir&tjek=$kladde_id>" . findtekst('635|Dato', $sprog_id) . "</a></b></td>";
		print "<td align = center class='kk-besk'><b> " . findtekst('1068|Bilagstekst', $sprog_id) . "</b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1564|Angiv D for debitor, K for kreditor eller F for finanspostering', $sprog_id) . "'>D/K</b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1565|Skriv D eller K og klik på [Opslag] for opslag i hhv, debitor- eller kreditorkartotek', $sprog_id) . "'>" . ucfirst(findtekst('1000|Debet', $sprog_id)) . "</b></td>";
		print "<td align = center class='kk-col-vat_d'><b>" . findtekst('770|Moms', $sprog_id) . "</b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1564|Angiv D for debitor, K for kreditor eller F for finanspostering', $sprog_id) . "'>D/K</b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1565|Skriv D eller K og klik på [Opslag] for opslag i hhv, debitor- eller kreditorkartotek', $sprog_id) . "'>" . ucfirst(findtekst('1001|Kredit', $sprog_id)) . "</b></td>";
		print "<td align = center class='kk-col-vat_k'><b>" . findtekst('770|Moms', $sprog_id) . "</b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1566|Angiv fakturanummer - klik på opslag for at slå op i åbne poster. Skriv et minus her for at undertrykke automatisk udligning', $sprog_id) . ".'>" . findtekst('828|Fakturanr.', $sprog_id) . "</b></td>";
		print "<td align = center><b> <span title= '" . findtekst('1543|Angiv beløb - klik på opslag for at slå op i åbne poster', $sprog_id) . "'><a href=../finans/kassekladde.php?kladde_id=$kladde_id&kksort=amount&kkdir=$_amount_dir&tjek=$kladde_id>" . findtekst('934|Beløb', $sprog_id) . "</a></b></td>"; #20210720

		if ($vis_afd)
			print "<td align = left class='kk-col-afd'><b> <span title= '" . findtekst('1567|Angiv hvilken afdeling posteringen hører under', $sprog_id) . "'>".findtekst('2464|Afd.', $sprog_id)."</b></td>";
		if ($vis_ansat)
			print "<td align = left  class='kk-col-ansat'><b> <span title= '" . findtekst('1568|Angiv hvilken ansat posteringen hører under', $sprog_id) . "'>" . findtekst('589|Ansat', $sprog_id) . "</b></td>";
		if ($vis_projekt)
			print "<td align = left><b> <span title= '" . findtekst('1569|Angiv hvilket projekt posteringen hører under', $sprog_id) . "'>Proj.</b></td>";
		if ($vis_valuta)
			print "<td align = left><b> <span title= '" . findtekst('1570|Angiv valuta for posteringen', $sprog_id) . "'>" . findtekst('1069|Valuta', $sprog_id) . "</b></td>";
		if (db_fetch_array(db_select("select id from kassekladde where kladde_id = '$kladde_id' and (k_type = 'K' or d_type = 'D')", __FILE__ . " linje " . __LINE__))) {
			print "<td  align='center'><b> <span title= '" . findtekst('1571|Betalingsdato for debitor- eller kreditorfaktura', $sprog_id) . "'>" . findtekst('1070|Forfald', $sprog_id) . "</b></td>";
			if ($vis_bet_id)
				print "<td  align='center'><b> <span title= '" . findtekst('1572|Betalings-ID fra girokort - kun nummeret skal skrives', $sprog_id) . "'>" . findtekst('2534|Betalings-ID', $sprog_id) . "</b></td>";
		}
		if ($kontrolkonto) {
			print "<td align='center' width='30px'><b>".findtekst('1073|Saldo', $sprog_id)."<br>".findtekst('2595|Regnskab', $sprog_id)."</b></td>"; #<span title='".findtekst('1573|Afmærk her, hvis der ikke skal trækkes moms', $sprog_id)."'>
			$qtxt = "select id from kassekladde where saldo != 0 and kladde_id = '$kladde_id'";
			if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				print "<td style = 'width:20px'></td>";
				print "<td align='center' width='30px'><b>".findtekst('1073|Saldo', $sprog_id)."<br>Bank</b></td>"; #<span title='".findtekst('1573|Afmærk her, hvis der ikke skal trækkes moms', $sprog_id)."'>
			}
			print "<td align='right' width='30px'><b><span></b></td>";
			print "<td align='center' width='30px'><b><span>Balance Diff</span></b></td>"; // Need FindText
		}
		print "<td align='center' width='30px'><b> <span title= '" . findtekst('1573|Afmærk her, hvis der ikke skal trækkes moms', $sprog_id) . "'>".findtekst('2589|u/m', $sprog_id)."</b></td>";
		print "<td align='center' width='60px' class='kk-print-off'><b>Position</b></td>";
		print "<td align='right' width='30px' class='kk-print-off'><b> <span></b></td>";
		#print "<td align='right' width='30px'><b> <span title= 'Afm&aelig;rk her, hvis der ikke skal tr&aelig;kkes moms'></b></td>";
		print "</tr>\n";

		print "</thead>";
		print "<tbody id='kassekladde-tbody'>"; # Tabel 1.3 -> kladdelinjer


    }


}
#####################################  Output  #################################


###################

$r = db_fetch_array(db_select("select * from grupper where ART = 'KASKL' and kode='1' and kodenr='$bruger_id'", __FILE__ . " linje " . __LINE__));

if ($r && !$kksort) $kksort = $r['box1'];
if ($r) $kontrolkonto = $r['box2'];
if ($r) $kkdir = ($r['box4'] == 'desc') ? 'desc' : 'asc';
if ($kladde_id) {
	$kksort = kk_sort_key($kksort);
	$kkdir = kk_sort_direction($kkdir);
	
	$id = array();
	$bilag = array();
	$dato = array();
	$beskrivelse = array();
	$d_type = array();
	$debet = array();
	$k_type = array();
	$kredit = array();
	$faktura = array();
	$belob = array();
	$belobRaw = array();
	$belobAfvist = array();
	$kk_gemte_belob = null;
	$afd = array();
	$ansat = array();
	$ansat_id = array();
	$projekt = array();
	$valuta = array();
	$forfaldsdato = array();
	$betal_id = array();
	$momsfri = array();
	// 20260916 SZ SST-755 (Lui): this pre-existing auto-refresh predates $kladdeLukBase and still
	// hit luk.php without a tidspkt - under the new owner+tidspkt release gate in includes/luk.php
	// that made it a silent no-op, leaving the lock held indefinitely after 1h of inactivity
	// (the exact MEDSHOP symptom) whenever the unload beacon also failed to fire. Reuse
	// $kladdeLukBase so this fallback carries the same tidspkt as every other exit link.
	if ($popup)
		print "<meta http-equiv='refresh' content='3600;URL=$kladdeLukBase'>";
	else
		print "<meta http-equiv='refresh' content='3600;URL=../finans/kladdeliste.php?tabel=kladdeliste&id=$kladde_id'>";

	print "<script>
		document.addEventListener('DOMContentLoaded', function() {
			var element = document.querySelector('.kassekladde-scroll-container');
			// MB-41: this block is printed before the row loop advances the focus field with
			// nextfokus(), so the value baked in below is the field the user came from - the
			// amount field of the line just saved. The inline script at the end of the page
			// focuses the advanced field, and this handler runs after it, so without preferring
			// that field the handler pulled focus back up on every save. savedFocus is the
			// field the page finally focuses.
			var focusName = window.savedFocus || " . json_encode((string)$fokus) . ";
			var focusField = focusName && document.forms[0] ? document.forms[0].elements[focusName] : null;
			if (focusField) {
				focusField.focus();
				focusField.scrollIntoView({block: 'center', inline: 'nearest'});
			} else if (element) {
				element.scrollTop = element.scrollHeight;
			}
		});

		function saveScrollPosition() {
			var element = document.querySelector('.kassekladde-scroll-container');
			if (element) {
				var scrollKey = 'kassekladde-$kladde_id';
				localStorage.setItem(scrollKey, element.scrollTop);
			}
		}

		document.addEventListener('visibilitychange', function() {
			if (document.visibilityState === 'hidden') {
				saveScrollPosition();
			}
		});

		window.addEventListener('beforeunload', function() {
			saveScrollPosition();
		});

		</script>";

	// MB-81 The staged lines are read and cleared below, so no other save of the journal may stage meanwhile;
	// a save that holds the lock since staging keeps it until here
	kkJournalLock($kladde_id);
	$qtxt = "select * from tmpkassekl where kladde_id = $kladde_id order by lobenr";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	# SST-934 a staged '0' is an empty Bilag field, a saved 0 is voucher number 0 (bilagFieldValue())
	$kk_rows_staged = false;
	if ($row = db_fetch_array($q)) {
		$qtxt = "select * from tmpkassekl where kladde_id = $kladde_id order by lobenr";
		$fejl = 1;
		$kk_rows_staged = true;
	} else {
	################### 
		$_dir = ($kkdir == 'desc') ? 'DESC' : 'ASC';
		// Lines saved in this request are pinned to the end of the list, whatever it is sorted by.
		// The lines "<bilag>+N" inserted under such a line are pinned with it.
		$kk_new_last = '';
		$kk_pinned_ids = $GLOBALS['kk_new_line_ids'];
		foreach ($GLOBALS['kk_plus_line_ids'] as $kkPlusRow => $kkPlusIds) {
			if (isset($GLOBALS['kk_new_line_rows'][$kkPlusRow])) $kk_pinned_ids = array_merge($kk_pinned_ids, $kkPlusIds);
		}
		if (!empty($kk_pinned_ids)) {
			$kk_new_last = "CASE WHEN id IN (" . implode(',', array_map('intval', $kk_pinned_ids)) . ") THEN 1 ELSE 0 END, ";
		}
		// The render that follows a save keeps the order the user was looking at, so nothing moves under
		// them while they check what they changed - an edited amount would otherwise jump to its new place
		// in the active sort, which is exactly the "where did it go?" the report is about. The submitted
		// rows carry the on-screen order in their id[] hidden fields; anything not in that list (a line
		// this save created) is NULL here and sorts last, where the user typed it. The lines "<bilag>+N"
		// inserted are placed right under the row they were typed in. The sort itself is untouched and
		// applies again on the next load.
		$kk_post_order = '';
		if (strstr((string) $submit, 'save') && !empty($_POST['id']) && is_array($_POST['id'])) {
			$kk_order_ids = array();
			$kkRows = array_unique(array_merge(array_keys($_POST['id']), array_keys($GLOBALS['kk_new_line_rows']), array_keys($GLOBALS['kk_plus_line_ids'])));
			sort($kkRows, SORT_NUMERIC);
			foreach ($kkRows as $kkRow) {
				$kkPostedId = $_POST['id'][$kkRow] ?? '';
				if ($kkPostedId !== '' && $kkPostedId !== NULL && (int) $kkPostedId) $kk_order_ids[] = (int) $kkPostedId;
				elseif (isset($GLOBALS['kk_new_line_rows'][$kkRow])) $kk_order_ids[] = (int) $GLOBALS['kk_new_line_rows'][$kkRow];
				foreach ($GLOBALS['kk_plus_line_ids'][$kkRow] ?? array() as $kkPlusId) {
					if ($kkPlusId) $kk_order_ids[] = (int) $kkPlusId;
				}
			}
			if ($kk_order_ids) {
				if (!isset($GLOBALS['db_type']) || ($GLOBALS['db_type'] != 'mysql' && $GLOBALS['db_type'] != 'mysqli')) {
					$kk_post_order = "array_position(ARRAY[" . implode(',', $kk_order_ids) . "]::int[], id), ";
				} else {
					// FIELD() answers 0 for a row that is not in the list, which would sort first.
					$kk_post_order = "(FIELD(id, " . implode(',', $kk_order_ids) . ") = 0), FIELD(id, " . implode(',', $kk_order_ids) . "), ";
				}
			}
		}
		if ($kksort == 'pos') {
			$qtxt = "select * from kassekladde where kladde_id = $kladde_id order by $kk_new_last $kk_post_order pos $_dir, bilag $_dir, transdate $_dir, id $_dir";
		} elseif ($kksort == 'bilag,transdate') {
			$qtxt = "select * from kassekladde where kladde_id = $kladde_id order by $kk_new_last $kk_post_order bilag $_dir, transdate $_dir, id $_dir";
		} elseif ($kksort == 'transdate,bilag') {
			$qtxt = "select * from kassekladde where kladde_id = $kladde_id order by $kk_new_last $kk_post_order transdate $_dir, bilag $_dir, id $_dir";
		} elseif ($kksort == 'amount') {
			$qtxt = "select * from kassekladde where kladde_id = $kladde_id order by $kk_new_last $kk_post_order amount $_dir, bilag $_dir, transdate $_dir, id $_dir";
		} else {
			$qtxt = "select * from kassekladde where kladde_id = $kladde_id order by $kk_new_last $kk_post_order pos $_dir, bilag $_dir, transdate $_dir, id $_dir";
		}
	##################
	}
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	$bilagssum = 0;
	$x = 0;
	# SST-906 (review) a page opened without a POST has no proposals to carry a date for
	$bilagForslagDato = isset($bilagForslagDato) ? $bilagForslagDato : array();
	while ($row = db_fetch_array($q)) {
		$x++;
		$id[$x] = $row['id'];
		$bilag[$x] = $row['bilag'];
		$forfaldsdato[$x] = NULL;
		if ($fejl) {
			// MB-81 A refused new line is shown again with the proposal it was posted with
			$kkForslag[$x] = $bilagForslag[(int)$row['lobenr']] ?? 0;
			# SST-906 (review) and the date that proposal was drawn for, so a save made after the date was
			# changed into another fiscal year still knows which year the number came from
			$kkForslagDato[$x] = $bilagForslagDato[(int)$row['lobenr']] ?? '';
			$transdate[$x] = usdate($row['transdate']);
			$dato[$x] = dkdato($transdate[$x]);
			#echo __line__." $row[transdate] | transdate[$x] $transdate[$x] | dato[$x] $dato[$x]<br>";
			if ($row['forfaldsdate']) {
				$forfaldsdate[$x] = usdate($row['forfaldsdate']);
				$forfaldsdato[$x] = $row['forfaldsdate'];
			}
			// 20260907 CL/LH  A rejected amount is shown as the operator typed it; usdecimal() would turn
			// "1234.56" into 123456 and the field would come back as 123.456,00, which then passes validation.
			# MB-86 (CodeRabbit) every amount is shown as typed, see journalAmountRedrawn(): drawn with two decimals,
			# 0,006 over a stored 0.005 came back as 0,01 and the retry kept 0.005
			# MB-86 (Lawrence) every line's stored amount, also when its text is valid: 0,01 drawn for a stored 0.005
			# counts 0.005 in the totals, the amount the save keeps
			if ($kk_gemte_belob === null) {
				$kk_gemte_belob = array();
				$q_gemt = db_select("select id, amount from kassekladde where kladde_id = '" . (int)$kladde_id . "'", __FILE__ . " linje " . __LINE__);
				while ($r_gemt = db_fetch_array($q_gemt)) {
					$kk_gemte_belob[(int)$r_gemt['id']] = $r_gemt['amount'];
				}
			}
			$kk_gemt_belob = (int)$row['id'] > 0 ? ($kk_gemte_belob[(int)$row['id']] ?? null) : null;
			list($amount[$x], $belobRaw[$x]) = journalAmountRedrawn($row['amount'], $kk_gemt_belob);
			$belobAfvist[$x] = $belobRaw[$x] !== null && !journalAmountIsValid($row['amount'], $kk_gemt_belob);
		} else {
			$transdate[$x] = $row['transdate'];
			$dato[$x] = dkdato($row['transdate']);
			#cho __line__." transdate[$x] $transdate[$x] | dato[$x] $dato[$x]<br>";
			if ($row['forfaldsdate']) {
				$forfaldsdate[$x] = $row['forfaldsdate'];
				$forfaldsdato[$x] = dkdato($row['forfaldsdate']);
			}
			$amount[$x] = $row['amount'];
		}
		#		$beskrivelse[$x]=htmlentities($row['beskrivelse'],ENT_QUOTES,$charset);
		$beskrivelse[$x] = $row['beskrivelse'];
		while (strpos($beskrivelse[$x], "''"))
			$beskrivelse[$x] = str_replace("''", "'", $beskrivelse[$x]); #20130731
		$beskrivelse[$x] = htmlentities($beskrivelse[$x], ENT_QUOTES, $charset);
		$dokument[$x] = $row['dokument']; # ligger allerede med htmlentities i tabellen;
		$d_type[$x] = trim($row['d_type']);
		$debet[$x] = $row['debet'];
		$debettext[$x] = NULL;
		$stored_debetvat = get_saved_vat_code($row, 'debetvat');
		$debetvat[$x] = normalize_vat_code($stored_debetvat, $vat_codes);
		$k_type[$x] = $row['k_type'];
		if ($k_type[$x] == "K" || $d_type[$x] == "D")
			$vis_forfald = 1;
		$kredit[$x] = $row['kredit'];
		$kredittext[$x] = NULL;
		$stored_kreditvat = get_saved_vat_code($row, 'kreditvat');
		$kreditvat[$x] = normalize_vat_code($stored_kreditvat, $vat_codes);
		$faktura[$x] = htmlentities($row['faktura'], ENT_QUOTES, $charset);
		$saldo[$x] = $row['saldo'];
		$momsfri[$x] = $row['momsfri'];
		$afd[$x] = $row['afd'];
		if ($fejl)
			$ansat[$x] = $row['ansat'];
		else
			$ansat_id[$x] = $row['ansat'];
		if (!$fejl && $ansat_id[$x]) {
			$r2 = db_fetch_array(db_select("select navn, initialer from ansatte where id='$ansat_id[$x]'", __FILE__ . " linje " . __LINE__));
			$ansat[$x] = $r2['initialer'];
			$ansat_navn[$x] = $r2['navn'];
		} elseif (!$fejl)
			$ansat[$x] = '';
		($row['projekt']) ? $projekt[$x] = $row['projekt'] : $projekt[$x] = '';
		$valutakode[$x] = (int)$row['valuta'];
		if ($valutakode[$x]) {
			$qtxt = "select box1 from grupper where art='VK' and kodenr ='$valutakode[$x]'";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$valuta[$x] = $r2['box1'];
		} elseif ($row['valuta']) {
			// valuta gemt som valutakode-streng (f.eks. 'EUR') fra POST ved valideringsfejl
			$valuta[$x] = strtoupper(trim($row['valuta']));
			$r2 = db_fetch_array(db_select("select kodenr from grupper where art='VK' and box1='" . db_escape_string($valuta[$x]) . "'", __FILE__ . " linje " . __LINE__));
			if ($r2) $valutakode[$x] = (int)$r2['kodenr'];
		}
		if (!isset($valuta[$x]) || $valuta[$x] == $baseCurrency) $dkkamount[$x] = $amount[$x]; #20240419
		elseif ($valutakode[$x]) {
			// The DKK amount posting will use: a reversal from Tilbagefør (ompost_id) at the rate its original was posted at.
			list($dkkamount[$x], $diffkonto[$x], $valutakurs[$x]) = journalLineInBaseCurrency($amount[$x], $valutakode[$x], $transdate[$x], ifset($row, 'ompost_id'));
		} else $dkkamount[$x] = (float) $amount[$x];
		if (!$beskrivelse) $beskrivelse = '';
		if (((!$d_type[$x]) || $d_type[$x] == 'F') && ($debet[$x]) && (!$fejl)) {
			$query2 = db_select("select beskrivelse, moms from kontoplan where kontonr='$debet[$x]' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
			if ($row2 = db_fetch_array($query2)) {
				$debettext[$x] = $row2['beskrivelse'];
				if (!$momsfri[$x] && !$stored_kreditvat && ($stored_debetvat === null || $stored_debetvat === '')) {
					$debetvat[$x] = trim(if_isset($row2['moms'], ''));
				}
				if (trim($row2['moms']))
					$debettext[$x] = $debettext[$x] . "&nbsp;-&nbsp;" . trim($row2['moms']);
			} else
				$debettext[$x] = '';
		}
		if ((($d_type[$x] == 'D') || ($d_type[$x] == 'K')) && ($debet[$x]) && (!$fejl)) {
			$query2 = db_select("select firmanavn,betalingsbet,betalingsdage from adresser where kontonr='$debet[$x]' and art = '$d_type[$x]'", __FILE__ . " linje " . __LINE__);
			if ($row2 = db_fetch_array($query2)) {
				$debettext[$x] = trim($row2['firmanavn']);
				$tmpffdato = forfaldsdag($transdate[$x], $row2['betalingsbet'], $row2['betalingsdage']);
			} else
				$debettext[$x] = '';
		}
		if (((!$k_type[$x]) || $k_type[$x] == 'F') && ($kredit[$x]) && (!$fejl)) {
			$query2 = db_select("select beskrivelse, moms from kontoplan where kontonr='$kredit[$x]' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
			if ($row2 = db_fetch_array($query2)) {
				$kredittext[$x] = trim($row2['beskrivelse']);
				if (!$momsfri[$x] && !$stored_debetvat && ($stored_kreditvat === null || $stored_kreditvat === '')) {
					$kreditvat[$x] = trim(if_isset($row2['moms'], ''));
				}
				if (trim($row2['moms']))
					$kredittext[$x] = $kredittext[$x] . "&nbsp;-&nbsp;" . trim($row2['moms']);
			} else
				$kredittext[$x] = '';
		}
		if ((($k_type[$x] == 'D') || ($k_type[$x] == 'K')) && ($kredit[$x]) && (!$fejl)) {
			$query2 = db_select("select firmanavn,betalingsbet,betalingsdage from adresser where kontonr='$kredit[$x]' and art = '$k_type[$x]'", __FILE__ . " linje " . __LINE__);
			if ($row2 = db_fetch_array($query2))
				$kredittext[$x] = trim($row2['firmanavn']);
			else
				$kredittext[$x] = '';
			$tmpffdato = forfaldsdag($transdate[$x], $row2['betalingsbet'], $row2['betalingsdage']);
		}
		$gl_transdate[$x] = $gl_transdate_by_id[(int) $id[$x]] ?? NULL;
		if ((($d_type[$x] == 'D' && $debet[$x]) || ($k_type[$x] == 'K' && $kredit[$x])) && !$fejl && $gl_transdate[$x] && (!$forfaldsdato[$x] || $gl_transdate[$x] != $transdate[$x])) { #20140624
			$forfaldsdato[$x] = $tmpffdato;
		}
		$betal_id[$x] = $row['betal_id'];
		$pos[$x] = $row['pos'] ? $row['pos'] : 0;
	}
	if (!$fejl) {
		db_modify("delete from tmpkassekl where kladde_id=$kladde_id", __FILE__ . " linje " . __LINE__);
	}
	kkJournalUnlock();
}


for ($y = 1; $y <= $x; $y++){
	if (!$fejl)
		$antal_ex = $x;
}

if (($bogfort && $bogfort != '-') || $udskriv) {

	#now uses grid
} else { ################################ Kladden er ikke bogfort ########################################

	$kontrolmoms = $kontrolsaldo = 0;
	$kladde_debetsum = $kladde_kreditsum = 0; # samlet debet/kredit (basisvaluta) til balance-status
	$kk_lines = array(); # SST-895 the lines as shown, for bilagOpenVoucher()
	include_once("../includes/stdFunc/fiscalYear.php");
	list($regnstart, $regnslut) = explode(":", fiscalYear($regnaar));

	# Looked up once for the page: running these per line made a kladde of a few hundred lines take seconds.
	$kladde_id_sql = (int)$kladde_id;
	$qtxt = "select id from kassekladde where kladde_id = '$kladde_id_sql' limit 1";
	$kk_has_saved_lines = ($kladde_id && db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? true : false;
	# SST-888 (review) the fiscal year's highest voucher is no longer read here: the first line of a
	# journal without numbered rows is offered the next number further down, not the highest one
	$kk_doc_source_ids = array();
	$kk_line_ids = array_filter(array_map('intval', is_array($id) ? $id : array()));
	if ($kk_line_ids) {
		$qtxt = "select distinct source_id from documents where source = 'kassekladde' and source_id in (" . implode(',', $kk_line_ids) . ")";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($row = db_fetch_array($q)) $kk_doc_source_ids[(int)$row['source_id']] = true;
	}

	if ($menu == 'T') {
		$de_fok = "";
	} else {
		$de_fok="onfocus=\"fokuser(this,'#000000','#EFEFEF');\" onblur=\"defokuser(this,'#000000','#FFFFFF');\"";
	}
	if ($kontrolkonto) {
		$control_next_date = '9999-12-31';
		$kontrolkonto = $kontrolkonto * 1;
		$qtxt = "select saldo,moms from kontoplan where kontonr='$kontrolkonto' and regnskabsaar='$regnaar'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$kontrolsaldo = $r['saldo'];
			if ($r['moms']) {
				$r2 = db_fetch_array(db_select("select box2 from grupper where
						kode='" . substr($r['moms'], 0, 1) . "' and
						kodenr='" . substr($r['moms'], 1, 1) . "'", __FILE__ . " linje " . __LINE__));
				$kontrolmoms = $r['box2'] * 1;
			}
		}
		/*
		$q = db_select("select transdate from transaktioner where kontonr='$kontrolkonto' order by transdate desc limit 1", __FILE__ . " linje " . __LINE__);
		if ($r = db_fetch_array($q)) {
			$control_bal_last = $r['transdate'];
		} else {
			$control_bal_last = "1970-01-01";
		}
		*/
	}
	if (!isset($bilag[0]))      $bilag[0]      = 0;
	if (!isset($bilag[$x + 1])) $bilag[$x + 1] = 0;
	if (!isset($dato[0]))       $dato[0]       = NULL;
	if (!isset($dato[$x + 1]))  $dato[$x + 1]  = NULL;
	// SD-715: kreditor + invoice number used before, whatever the date or amount; all lines in one go
	$invoiceReuseChecks = array();
	for ($y = 1; $y <= $x; $y++) {
		if (!empty($id[$y]) && strtoupper((string)($k_type[$y] ?? '')) == 'K' && !empty($faktura[$y])) {
			$invoiceReuseChecks[$y] = array('kontonr' => $kredit[$y] ?? '', 'faktura' => $faktura[$y], 'line_id' => $id[$y],
				'kladde_id' => $kladde_id, 'bilag' => $bilag[$y] ?? '');
		}
	}
	$invoiceReuseHits = invoice_reuse_find($invoiceReuseChecks);
	for ($y = 1; $y <= $x; $y++) {
		if (!isset($bilag[$y]))      $bilag[$y]      = 0;
		if (!isset($dato[$y]))       $dato[$y]       = NULL;
		if (!isset($kredit[$y]))     $kredit[$y]     = NULL;
		if (!isset($debet[$y]))      $debet[$y]      = NULL;
		if (!isset($kredittext[$y])) $kredittext[$y] = NULL;
		if (!isset($debettext[$y]))  $debettext[$y]  = NULL;
		$amount[$y] = (float) $amount[$y];
		# 20251217 OLD CODE - only cleared fields when there was no error, but rows with bilag="-" should always be cleared
		# if ((!$fejl) && ((($bilag[$y]) == "-") || (!$bilag[$y]) && (!$dato[$y]))) {
		# 20251217 NEW CODE - Clear fields for rows marked for deletion (bilag = "-") regardless of error state
		if ((($bilag[$y]) == "-") || ((!$fejl) && (!$bilag[$y]) && (!$dato[$y]))) {
			$bilag[$y] = $dato[$y] = $beskrivelse[$y] = $d_type[$y] = $debet[$y] = $k_type[$y] = $kredit[$y] = $faktura[$y] = '';
			$belob[$y] = $momsfri[$y] = '';
			$amount[$y] = ''; # 20251217 Also clear amount to prevent "0,00" from showing
			$afd[$y] = '';
			$projekt[$y] = '';
			$valuta[$y] = '';
			$debetvat[$y] = '';
			$kreditvat[$y] = '';
			$forfaldsdato[$y] = '';
			$betal_id[$y] = '';
		}
		if ($fejl && !$dato[$y] && !$beskrivelse[$y] && !$debet[$y] && !$kredit[$y] && !$faktura[$y] && !$belob[$y])
			$bilag[$y] = '';
		if (!$fejl && $debet[$y] < 1)
			$debet[$y] = "";
		if (!$fejl && $kredit[$y] < 1)
			$kredit[$y] = "";
		if ($fejl)
		#$amount[$y] = usdecimal($amount[$y], 2); # phr 20070801
		if (!$debet[$y])
			$debet[$y] = "";
		if (!$kredit[$y])
			$kredit[$y] = "";
		#if($valuta[$y]&&$valuta[$y]!=$baseCurrency) {
		#if ($r=db_fetch_array(db_select("select kodenr from grupper where art='VK' and box1='$valuta[$y]'",__FILE__ . " linje " . __LINE__))) {
		#	if ($r=db_fetch_array(db_select("select kurs from valuta where gruppe='$r[kodenr]' and valdate < '$transdate[$y]' order by valdate desc",__FILE__ . " linje " . __LINE__))) {
		#		$dk_amount=$amount[$y]*$r['kurs']/100;
		#		} else $dk_amount=0;
		#	} else $dk_amount=$amount[$y];
		#} else $dk_amount=$amount[$y];
		if ($momsfri[$y] || !$kontrolmoms)
			$tmp = 1;
		else
			$tmp = (100 + $kontrolmoms) / 100;

		if ($kontrolkonto) {

			if ($d_type[$y] == 'F' && $debet[$y] == $kontrolkonto) {
				$kontrolsaldo += $dkkamount[$y] / $tmp; # 20230302
			}
			if ($k_type[$y] == 'F' && $kredit[$y] == $kontrolkonto) {
				$kontrolsaldo -= $dkkamount[$y] / $tmp; # 20230302
			}
			#if ($debet[$y] === '' && $kredit[$y] === '')	$kontrolsaldo = ''; #outcommented 20240401
		}

		if ($id[$y] && $debet[$y] && is_numeric($debet[$y]) && $kredit[$y] && is_numeric($kredit[$y])) {
			list($dub_bilag[$y], $dub_kladde_id[$y], $dub_kilde[$y]) = explode(",", find_dublet(
				$id[$y], $transdate[$y], $d_type[$y], $debet[$y], $k_type[$y], $kredit[$y],
				$amount[$y], $faktura[$y], $dkkamount[$y], $regnstart, $regnslut
			));
		}
		print "<tr>";
		if ($vis_bilag && !$fejl && isset($id[$y])) { #### use
			$hasDoc = (($dokument[$y] ?? null) || isset($kk_doc_source_ids[(int)$id[$y]])) ? true : false;
			if ($hasDoc) {
				$clip = 'paper.png';
				$titletxt =  findtekst('1454|klik her for at åbne bilaget', $sprog_id);
				// Document is attached - show document viewer with list of attachments for this line
				// Just pass sourceId - documents.php will check for documents and show the viewer
				$href = "../includes/documents.php?source=kassekladde&sourceId=$id[$y]&kladde_id=$kladde_id&bilag=$bilag[$y]&fokus=bila$y";
			} else {
				$clip = 'clip.png';
				$titletxt =  findtekst('1455|klik her for at vedhæfte et bilag', $sprog_id);
				// No document attached - go to pool to choose one
				$href = "../includes/documents.php?source=kassekladde&sourceId=$id[$y]&kladde_id=$kladde_id&bilag=$bilag[$y]&fokus=bila$y&openPool=1";
			}
			// Drag-and-drop attributes for linking documents between lines
			$dragAttr = $hasDoc ? "draggable='true' ondragstart='clipDragStart(event, $id[$y], \"" . htmlspecialchars($bilag[$y]) . "\")'" : "";
			$dropAttr = "";
			$dropClass = $hasDoc ? "clip-has-doc" : "clip-no-doc";

			print "<td class='clip-cell $dropClass' data-source-id='$id[$y]' data-bilag='" . htmlspecialchars($bilag[$y]) . "' $dropAttr title='$titletxt'><!-- ". __line__ ." -->	";
			$onclick = $hasDoc ? "openBilagTab('$href')" : "clipSaveThenPool('$href', " . (int)$id[$y] . ")";
			print "<span onclick=\"$onclick\" style='cursor:pointer;display:inline-block;' $dragAttr>";
			#print "<a href='../includes/documents.php?source=kassekladde&&ny=ja&sourceId=$id[$y]&kladde_id=$kladde_id&bilag=$bilag[$y]&bilag_id=$id[$y]&fokus=bila$y'>";
			print "<img src='../ikoner/$clip' draggable='false' style='width:20px;height:20px;cursor:" . ($hasDoc ? "grab" : "pointer") . ";' class='clip-icon' data-source-id='$id[$y]' data-bilag='" . htmlspecialchars($bilag[$y]) . "'></span></td>\n";
		}
		if (!isset($dub_bilag[$y]))
			$dub_bilag[$y] = 0;
		if (!isset($dub_kladde_id[$y]))
			$dub_kladde_id[$y] = 0;
		if (!isset($dub_kilde[$y]))
			$dub_kilde[$y] = '';
		if ($dub_bilag[$y] && $dub_kilde[$y] == 'bogfort') {
			$title = "title='" . findtekst('5141|En tilsvarende postering er allerede bogført med bilagsnummer', $sprog_id) . " $dub_bilag[$y]'";
			$color = "color:#FF0000;";
		} elseif ($dub_bilag[$y] && $dub_kladde_id[$y]) {
			$title = "title='" . findtekst('1575|En tilsvarende postering er også ført på kladde', $sprog_id) . " $dub_kladde_id[$y] med bilagsnummer $dub_bilag[$y]'";
			$color = "color:#FF0000;";
		} else {
			$title = NULL;
			$color = NULL;
		}
		// SST-888 (review) a journal without numbered rows used to offer the fiscal year's HIGHEST
		// number here, so the first line of a new journal defaulted to a number another journal already
		// holds - and at 2147483647 to the column maximum itself. Offer the next number instead, and
		// nothing at all when the column cannot hold it.
		if (!$kk_has_saved_lines && $y == 1 && !$bilag[$y]) {
			# SST-906 the placeholder line follows its own date: a staged line keeps the date it was typed with,
			# and a line without one is dated today (usdate('') is today)
			$kk_last_bilag_dato = usdate($dato[$y] ?? '');
			$kk_last_bilag_next = bilagNextNumberForJournal($kladde_id, $regnstart, $regnslut, $kk_last_bilag_dato);
			if (!bilagNumberFits((string)$kk_last_bilag_next)) {
				$kk_last_bilag_next = '';
			}
			$bilag[$y] = $kk_last_bilag_next;
			# the number and the date it was drawn for travel together, so the save reads the pair and not a stale number
			if ($bilag[$y] !== '') {
				$kkForslag[$y] = $bilag[$y];
				$kkForslagDato[$y] = $kk_last_bilag_dato;
			}
		}
		# SST-888 (review) a line without a number shows an empty voucher field, not a 0 the user reads as a number;
		# anything else is escaped and printed as it was typed, so a rejected value ("abc", or one carrying a quote)
		# comes back for correction without breaking out of the value attribute
		# SST-934 but a line saved under 0 shows 0, so the next save keeps it instead of numbering the line
		$kk_bila_vaerdi = isset($bilag[$y]) ? htmlspecialchars(bilagFieldValue($bilag[$y], !$kk_rows_staged), ENT_QUOTES) : '';
		print "<td><input class='inputbox' $title type='text' style='text-align:right;width:80px;$color' name='bila$y' $de_fok value =\"$kk_bila_vaerdi\" onchange='javascript:docChange = true;'>";
		if (!$id[$y] && !empty($kkForslag[$y])) print "<input type='hidden' name='bilf$y' value='" . (int)$kkForslag[$y] . "'>";
		# SST-906 (review) the date the proposal was drawn for: the save replaces the number when the line's
		# date has been changed into another fiscal year since
		if (!$id[$y] && !empty($kkForslag[$y]) && !empty($kkForslagDato[$y])) print "<input type='hidden' name='bilfd$y' value='" . htmlspecialchars($kkForslagDato[$y], ENT_QUOTES) . "'>";
		print "</td>";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:85px;' name='dato$y' $de_fok value =\"$dato[$y]\" onchange='javascript:docChange = true;'></td>";
		print "<td class='kk-besk'><input class='inputbox' type='text' style='text-align:left;width:300px;' name='besk$y' $de_fok value =\"$beskrivelse[$y]\" onchange='javascript:docChange = true;'>" . kkPrintText($beskrivelse[$y], $charset) . "</td>";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:25px;' name='d_ty$y' $de_fok value =\"$d_type[$y]\" onchange='javascript:docChange = true;'></td>";
		if (($k_type[$y] == 'D' || $k_type[$y] == 'K' || $k_type[$y] == 'F' || !$k_type[$y]) && $kredit[$y] && !$debet[$y]) {
			$lastPostingsAttr = sidste_5_forslag_attr($kredit[$y], $k_type[$y], 'D', $charset, $kladde_id, $sprog_id);
			print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;' name='debe$y' $de_fok value =\"$debet[$y]\"$lastPostingsAttr onchange='javascript:docChange = true;'></td>\n";
		} else {
			print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;' name='debe$y' $de_fok value =\"$debet[$y]\" title='$debettext[$y]' onchange='javascript:docChange = true;'></td>\n";
		}
		print "<td class='kk-col-vat_d'>" . render_vat_select("dvat$y", if_isset($debetvat[$y], ''), $vat_codes, $charset, lookup_account_vat_code($debet[$y], $d_type[$y], $regnaar, $vat_codes)) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:25px;' name='k_ty$y' $de_fok value =\"$k_type[$y]\" onchange='javascript:docChange = true;'></td>\n";
		if (($d_type[$y] == 'D' || $d_type[$y] == 'K' || $d_type[$y] == 'F' || !$d_type[$y]) && $debet[$y] && !$kredit[$y]) {
			$lastPostingsAttr = sidste_5_forslag_attr($debet[$y], $d_type[$y], 'K', $charset, $kladde_id, $sprog_id);
			print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;' name='kred$y' $de_fok value =\"$kredit[$y]\"$lastPostingsAttr onchange='javascript:docChange = true;'></td>\n";
		} else {
			print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;' name='kred$y' $de_fok value =\"$kredit[$y]\" title= '$kredittext[$y]' onchange='javascript:docChange = true;'></td>\n";
		}
		print "<td class='kk-col-vat_k'>" . render_vat_select("kvat$y", if_isset($kreditvat[$y], ''), $vat_codes, $charset, lookup_account_vat_code($kredit[$y], $k_type[$y], $regnaar, $vat_codes)) . "</td>\n";
		if (!empty($invoiceReuseHits[$y])) {
			$poolLinkBase = "../includes/documents.php?source=kassekladde&sourceId=$id[$y]&kladde_id=$kladde_id&bilag=" . rawurlencode($bilag[$y]);
			print "<td class='invoice-reuse-cell'><input class='inputbox invoice-reuse-field' type='text' style='text-align:right;width:75px;' name='fakt$y' $de_fok value =\"$faktura[$y]\" onchange='javascript:docChange = true;'>";
			print "<span class='invoice-reuse-flag' tabindex='0' role='note' data-invoice-reuse='1'>&#9888;<span class='invoice-reuse-pop'>";
			print invoice_reuse_html($invoiceReuseHits[$y], $faktura[$y], $poolLinkBase) . "</span></span></td>\n";
		} else {
			print "<td><input class='inputbox' type='text' style='text-align:right;width:75px;' name='fakt$y' $de_fok value =\"$faktura[$y]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if (!isset($valuta[$y])) $valuta[$y] = $baseCurrency;
		if ($valuta[$y] == $baseCurrency) $title = "";
		else 	$title = "$baseCurrency: " . dkdecimal($dkkamount[$y], 2);
		if (isset($belobRaw[$y]) && $belobRaw[$y] !== '') {
			$belobVis = htmlspecialchars($belobRaw[$y], ENT_QUOTES, $charset);
		} else {
			$belobVis = dkdecimal($amount[$y], 2);
		}
		print "<td title='$title'><input class='inputbox' type='text' style='text-align:right;width:100px;' name='belo$y'
		$de_fok value ='$belobVis' onchange='javascript:docChange = true;'></td>\n";
		if ($vis_afd) {
			print "<td class='kk-col-afd'><input class='inputbox' type='text' style='text-align:right;width:50px;' name='afd_$y' 
			$de_fok value =\"$afd[$y]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($vis_ansat) {
			print "<td class='kk-col-ansat'><input class='inputbox' type='text' style='text-align:right;width:50px;' name='meda$y' 
			$de_fok value =\"$ansat[$y]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($vis_projekt) {
			print "<td><input class='inputbox' type='text' style='text-align:right;width:50px;' name='proj$y'
			$de_fok value =\"$projekt[$y]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($vis_valuta) {
			print "<td><input class='inputbox' type='text' style='text-align:left;width:40px;' name='valu$y' $de_fok value =\"$valuta[$y]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($k_type[$y] == 'K' || $d_type[$y] == 'D') {
			print "<td><input class='inputbox' type='text' style='text-align:left;width:85px;' name='forf$y' $de_fok value =\"$forfaldsdato[$y]\" onchange='javascript:docChange = true;'></td>\n";
			if ($vis_bet_id) {
				print "<td><input class='inputbox' type='text' style='text-align:left;width:100px;' name='b_id$y' $de_fok value =\"$betal_id[$y]\" onchange='javascript:docChange = true;'></td>\n";
			}
		} elseif ($vis_forfald) {
			print "<td><input class='inputbox' style='text-align:left;width:85px;' readonly='readonly'></td>\n";
			if ($vis_bet_id) {
				print "<td><input class='inputbox' style='text-align:left;width:100px;' readonly='readonly'></td>\n";
			}
		}
		if ($control_bal_fetched) {
			$titletxt = findtekst("Kontrolsaldo er nu beregnet fra ", $sprog_id); # "The control balance is calculated from "
			$titletxt .= $control_record_date;
			$titletxt .= findtekst(", fordi der blev bogført på kontrolkontoen denne dato!", $sprog_id); # " because there was transactions on the control account this date!"
			print "<td style='text-align:right;font-weight:bold' title='" . $titletxt . "'>" . dkdecimal($kontrolsaldo, 2) . "</td>\n";
			//$control_bal_fetched = FALSE;
		} elseif ($kontrolkonto && $kontrolsaldo) {
			print "<td align=right>" . dkdecimal($kontrolsaldo, 2) . "</td>\n";
		}
		if ($kontrolkonto && abs((float)$saldo[$y]) > 0) {
			$saldoDiff = afrund($saldo[$y], 2) - afrund($kontrolsaldo, 2);
			($saldoDiff) ? $color = "style='color:red'" : $color = "style='color:black'";
			print "<td>&nbsp;</td><td align='right'><div $color>" . dkdecimal($saldo[$y]) . "</div></td>\n";
			if ($saldoDiff) {
				print "<td>&nbsp;</td><td align='right'><div $color>(" . dkdecimal($saldoDiff) . ")</div></td>\n";
			}
		}

		if ($momsfri[$y] == 'on') {
			print "<td align='center'><input class='inputbox' type=checkbox name=moms$y checked onchange='handleVatExempt(this);' ></td>\n";

		} else {
			print "<td align='center'><input class='inputbox' type=checkbox name=moms$y onchange='handleVatExempt(this);'></td>\n";
		}

		#######
		// Display row number ($y) as the visual line number - stored pos is used for ordering only
		print "<td class='drag-handle'
			style='cursor:move;'
			data-id='{$id[$y]}'
			data-pos='" . (isset($pos[$y]) ? $pos[$y] : 0) . "'>
			&#x2630; $y
		</td>";
		###### 

		// Add Plus and Delete buttons
		// Plus button - always enabled
		print "<td class='kk-print-off' style='text-align:center; white-space:nowrap;'>";

		$plusTitle = "Duplicate this line";
		print "<button type='button' class='duplicate-line-btn' data-row='$y' data-id='$id[$y]' title='$plusTitle'>+</button>";

		// Delete button - disabled if document attached
		$hasDoc = (($dokument[$y] ?? null) || isset($kk_doc_source_ids[(int)$id[$y]]));

		if ($hasDoc) {
			$deleteTitle = "Remove attached document first";
			$deleteDisabled = "disabled";
		} else {
			$deleteTitle = "Delete this line";
			$deleteDisabled = "";
		}

		print "<button type='button' class='delete-line-btn' data-row='$y' data-id='$id[$y]' title='$deleteTitle' $deleteDisabled>x</button>";

		print "</td>\n";
		print "<input type=hidden name='id[$y]' value='$id[$y]'>";
		print "<input type=hidden name='dkka$y' value='$dkkamount[$y]'>";
		print "<input type=hidden name='transdate[$y]' value='$transdate[$y]'>";
		print "</tr>\n";
		if ($debet[$y])
			$kladde_debetsum += isset($dkkamount[$y]) ? (float)$dkkamount[$y] : 0;
		if ($kredit[$y])
			$kladde_kreditsum += isset($dkkamount[$y]) ? (float)$dkkamount[$y] : 0;
		$kk_lines[] = array('bilag' => $bilag[$y], 'dato' => $dato[$y], 'debet' => $debet[$y], 'kredit' => $kredit[$y], 'belob' => $dkkamount[$y] ?? 0, 'amount' => $amount[$y] ?? ($dkkamount[$y] ?? 0), 'diffkonto' => $diffkonto[$y] ?? '');
	}
	# Auto-balance forududfyldning af naeste linje fjernet 20260903 - balance-status oeverst erstatter den
	$amount[$x + 1] = 0;
	$beskrivelse[$x + 1] = '';
	$bilag[$x + 1] = '';
	$dato[$x + 1] = '';

	if ($x > 20) {
		$y = $x + 5;
	} else {
		$y = 24;
	}
	$x++;
	$belob = "";
	# MB-41: a save that creates a line moves the focus to the new blank line, whatever field Enter was
	# pressed in. A save that only updates an existing line leaves the focus where it was, so the change
	# can be checked - there is deliberately no fallback advance here. The blank line is rendered after a
	# creation (see the gate below), so the focus can never point at a field that does not exist - and the
	# same $x < 3000 bound as the gate keeps that true on a kladde long enough for the blank line to be
	# skipped.
	if (strstr($submit, 'save') && !empty($GLOBALS['kk_new_line_ids']) && $x < 3000) {
		$fokus = 'bila' . $x;
	}
	# SD-726: Ctrl+↓ / Ctrl+↑ with "Gem og gå til næste/forrige" ask for the same field in the line below / above.
	# A save that failed validation keeps the focus in the field it came from, with the normal error.
	$kkNavFocus = (string)ifset($_POST, 'kkNavFocus', '');
	if ($submit == 'save' && !$fejl && preg_match('/^[a-z_]{3,4}\d+$/', $kkNavFocus)) {
		$fokus = $kkNavFocus;
	}
	print "</tr>\n";

	if (!isset($dato[$y]))         $dato[$y]        = NULL;
	if (!isset($beskrivelse[$y]))  $beskrivelse[$y] = NULL;
	if (!isset($debet[$y]))        $debet[$y]       = NULL;
	if (!isset($kredit[$y]))       $kredit[$y]      = NULL;
	if (!isset($faktura[$y]))      $faktura[$y]     = NULL;
	if (!isset($valuta[$y]))       $valuta[$y]       = NULL;
	if (((($bilag[$x] == "-") || (!$dato[$y] && !$beskrivelse[$y]
		&& !$debet[$y] && !$kredit[$y] && !$faktura[$y] && !$amount[$x])) && ($x == 1)) || (!$kladde_id)) {
		# 20260928 LOE SST-817 Same allocation as the line rendered below: the journal's highest used
		# number + 1, or the fiscal year's when this journal has no numbered row yet.
		# SST-906 the blank line is dated today unless the line above it carries a date, and the number
		# follows that date - so the number offered and the date shown next to it name the same fiscal year
		$kk_next_date = (isset($dato[$x]) && $dato[$x] != '') ? $dato[$x]
			: ((isset($dato[$x - 1]) && $dato[$x - 1] != '') ? $dato[$x - 1] : dkdato(date("Y-m-d")));
		$bilag[$x] = bilagNextNumberForJournal($kladde_id, $regnstart, $regnslut, usdate($kk_next_date));
		# SST-888 (review) never offer a number the column cannot hold: at 2147483647 the next number
		# is 2147483648, and offering it only earns a refusal after the operator has typed it
		if (!bilagNumberFits((string)$bilag[$x])) {
			$bilag[$x] = '';
		}
	}
	if (!isset($kk_next_date)) {
		$kk_next_date = (isset($dato[$x]) && $dato[$x] != '') ? $dato[$x]
			: ((isset($dato[$x - 1]) && $dato[$x - 1] != '') ? $dato[$x - 1] : dkdato(date("Y-m-d")));
	}
	if (!isset($debet[$x - 1]))       $debet[$x - 1] = NULL;
	if (!isset($kredit[$x - 1]))      $kredit[$x - 1] = NULL;
	if (($bilag[$x]) && (!$dato[$x])) $dato[$x] = $kk_next_date;
	# 20260928 LOE SST-817 The number the next line carries comes from the journal itself (highest used
	# number + 1), not from the row above it. A journal whose last row is an empty row used to offer no
	# number at all there, the line typed on it was stored as bilag 0, and the series restarted at 1.
	# SST-906 the next line takes the series of its own date, which is the date shown on it
	$kk_next_bilag = bilagNextNumberForJournal($kladde_id, $regnstart, $regnslut, usdate($kk_next_date));
	# SST-888 (review) no proposal for a number the column cannot hold either
	if (!bilagNumberFits((string)$kk_next_bilag)) {
		$kk_next_bilag = 0;
	}
	# The blank line at the end is where the next line gets typed, so it is rendered after any save
	# that created a line - including a line that carries only a description, which has no
	# debit/credit and so used to leave the user with no row to type in and no field to focus. It now
	# carries the journal's next voucher number in every case, so the number is there to type into.
	if ($x < 3000) {
		if (!isset($id[$x]))          $id[$x]          = NULL;
		if (!isset($dato[$x]))        $dato[$x]        = NULL;
		if (!isset($beskrivelse[$x])) $beskrivelse[$x] = NULL;
		if (!isset($debet[$x]))       $debet[$x]       = NULL;
		if (!isset($kredit[$x]))      $kredit[$x]      = NULL;
		if (!isset($faktura[$x]))     $faktura[$x]     = NULL;
		if (!isset($d_type[$x]))      $d_type[$x]      = NULL;
		if (!isset($k_type[$x]))      $k_type[$x]      = NULL;
		if (!isset($afd[$x]))         $afd[$x]         = NULL;
		if (!isset($momsfri[$x]))     $momsfri[$x]     = NULL;
		if (!isset($projekt[$x]))     $projekt[$x]     = NULL;
		if (!isset($valuta[$x]))      $valuta[$x]      = NULL;
		if (!isset($ansat[$x]))       $ansat[$x]       = NULL;
		print "<tr>";
		##################
		// 20260928 LOE SST-817 A number the user typed on this line is kept; otherwise the line carries
		// the journal's next voucher number (see $kk_next_bilag above). Deriving it from the row above
		// ($bilag[$x-1] + 1) offered nothing when that row was empty and repeated a lower number when
		// the journal had already used a higher one.
		$next = (isset($bilag[$x]) && (int)$bilag[$x] > 0) ? (int)$bilag[$x] : $kk_next_bilag;
		# SST-934 a 0 typed on this line is kept too
		$kk_nul_tastet = isset($bilag[$x]) && !bilagIsUnnumbered($bilag[$x]) && (int)$bilag[$x] === 0;
		if ($kk_nul_tastet) $next = 0;
		# SST-895 while the highest voucher does not balance, the blank line continues it: same number and date.
		# It posts no proposal (bilf 0), so the save keeps the number as typed instead of moving it as taken (MB-81).
		# The text is not copied: a number with a text is a line the save stores, so an untouched blank line would be saved.
		$kk_proposal = $kk_next_bilag;
		$kk_typed = isset($bilag[$x]) && ((int)$bilag[$x] > 0 || $kk_nul_tastet);
		$kk_open_voucher = $kk_typed ? null : bilagOpenVoucher($kk_lines);
		if ($kk_open_voucher) {
			$next = $kk_open_voucher['bilag'];
			$kk_proposal = 0;
			if ($dato[$x] == '') $dato[$x] = $kk_open_voucher['dato'];
		}
		if($dato[$x] == ''){
			$dato[$x] = (isset($dato[$x - 1]) && $dato[$x - 1] != '') ? $dato[$x - 1] : dkdato(date("Y-m-d"));
		}

		#################

		if ($vis_bilag && !$fejl) { #20140425
			#if ($kladde_id && $intern_bilag) print "<td title='".findtekst('1455|klik her for at vedhæfte et bilag', $sprog_id)."'><a href='../includes/bilag.php?kilde=kassekladde&bilag_id=$id[$x]&bilag=$bilag[$x]&ny=ja&kilde_id=$kladde_id&fokus=bila$x'><img  style='border: 0px solid' src='../ikoner/clip.png'></a></td>\n";
			if ($intern_bilag) {
				$id[$y]        = (int)($id[$y] ?? 0);
				$dokument[$y] = $dokument[$y] ?? NULL;
				$qtxt = "select id from documents where source = 'kassekladde' and source_id = '$id[$y]'";  //20230630
				if ($dokument[$y] || db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
					$clip = 'paper.png';
					$titletxt =  findtekst('1454|klik her for at åbne bilaget', $sprog_id);
				} else {
					$clip = 'clip.png';
					$titletxt =  findtekst('1455|klik her for at vedhæfte et bilag', $sprog_id);
				}
				$txt = 'Obs - Du har ikke gemt.\n Hvis du klikker OK mistes de sidste ændringer';
				########################
				$href = "../includes/documents.php?source=kassekladde&sourceId=0"
                . "&kladde_id="   . urlencode($kladde_id)
                . "&bilag="       . urlencode($next)
                . "&dato="        . urlencode($dato[$x])
                . "&beskrivelse=" . urlencode($beskrivelse[$x] ?? '')
                . "&debet="       . urlencode($debet[$x] ?? '')
                . "&kredit="      . urlencode($kredit[$x] ?? '')
                . "&fakturanr="   . urlencode($faktura[$x] ?? '')
                . "&sum="         . urlencode($belob ?? '')
                . "&fokus=bila$x&openPool=1";
				########################
				print "<td class='clip-cell' data-source-id='0' data-row='$x' data-bilag='" . htmlspecialchars($next) . "' title='$titletxt'>";
	            print "<span onclick=\"clipSaveThenPool('$href', 'new')\" style='cursor:pointer;display:inline-block;'>";
	            print "<img src='../ikoner/$clip' draggable='false' style='width:20px;height:20px;'></span></td>\n";
	        	// print "</tr>";
			} else {
				print "<td class='kk-print-off'></td>\n";
			}
		}
		// 20260928 LOE SST-817 $next comes from the block above for this same line.
		if($dato[$x] == ''){
			$dato[$x] = (isset($dato[$x - 1]) && $dato[$x - 1] != '') ? $dato[$x - 1] : dkdato(date("Y-m-d"));
		}
		// MB-81 bilf$x carries the proposal, so the save can tell it from a number the user typed
		# SST-888 (review) and the new line shows an empty field when no number is offered, not a 0
		$kk_next_vaerdi = ((int)$next > 0) ? (int)$next : ($kk_nul_tastet ? '0' : '');
		print "<td><input class='inputbox' type='text' style='text-align:right;width:80px;'
		name='bila$x' $de_fok value =\"$kk_next_vaerdi\" onchange='javascript:docChange = true;'>";
		print "<input type='hidden' name='bilf$x' value='" . (int)$kk_proposal . "'>";
		# SST-906 (review) the date that proposal was drawn for, so a save that finds the line dated in
		# another fiscal year takes the number from that year's series instead
		print "<input type='hidden' name='bilfd$x' value='" . htmlspecialchars(usdate($kk_next_date), ENT_QUOTES) . "'></td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:85px;'
		name='dato$x' $de_fok value =\"$dato[$x]\" onchange='javascript:docChange = true;'></td>\n";
		print "<td class='kk-besk'><input class='inputbox' type='text' style='text-align:left;width:300px;'
		name='besk$x' $de_fok value =\"$beskrivelse[$x]\" onchange='javascript:docChange = true;'>" . kkPrintText($beskrivelse[$x], $charset) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:25px;'
		name='d_ty$x' $de_fok value =\"$d_type[$x]\" onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;'
		name='debe$x' $de_fok value =\"$debet[$x]\" onchange='javascript:docChange = true;'></td>\n";
		print "<td class='kk-col-vat_d'>" . render_vat_select("dvat$x", if_isset($debetvat[$x], ''), $vat_codes, $charset, lookup_account_vat_code($debet[$x], $d_type[$x], $regnaar, $vat_codes)) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:25px;'
		name='k_ty$x' $de_fok value =\"$k_type[$x]\" onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;'
		name='kred$x' $de_fok value=\"$kredit[$x]\" onchange='javascript:docChange = true;'></td>\n";
		print "<td class='kk-col-vat_k'>" . render_vat_select("kvat$x", if_isset($kreditvat[$x], ''), $vat_codes, $charset, lookup_account_vat_code($kredit[$x], $k_type[$x], $regnaar, $vat_codes)) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:right;width:75px;'
		name='fakt$x' $de_fok value=\"$faktura[$x]\" onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:right;width:100px;'
		name='belo$x' $de_fok value=\"$belob\" onchange='javascript:docChange = true;'></td>\n";
		if ($vis_afd) {
			print "<td class='kk-col-afd'><input class='inputbox' type='text' style='text-align:right;width:50px;'
			name='afd_$x' $de_fok value=\"$afd[$x]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($vis_ansat) {
			print "<td class='kk-col-ansat'><input class='inputbox' type='text' style='text-align:right;width:50px;'
			name='meda$x' $de_fok value =\"$ansat[$x]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($vis_projekt) {
			print "<td><input class='inputbox' type='text' style='text-align:right;width:50px;'
			name='proj$x' $de_fok value =\"$projekt[$x]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if ($vis_valuta) {
			print "<td><input class='inputbox' type='text' style='text-align:left;width:40px;'
			name='valu$x' $de_fok value =\"$valuta[$x]\" onchange='javascript:docChange = true;'></td>\n";
		}
		if (!isset($k_type[$y])) $k_type[$y] = NULL;
		if (!isset($d_type[$y])) $d_type[$y] = NULL;
		if ($k_type[$y] == 'K' || $d_type[$y] == 'D') {
			print "<td><input class='inputbox' type='text' style='text-align:left;width:85px;'
			name='forf$x' $de_fok value =\"$forfaldsdato[$x]\" onchange='javascript:docChange = true;'></td>\n";
			print "<td><input class='inputbox' type='text' style='text-align:left;width:75px;'
			name='b_id$x' $de_fok value =\"$betal_id[$x]\" onchange='javascript:docChange = true;'></td>\n";
		} elseif ($vis_forfald) {
			print "<td><input  class='inputbox' style='text-align:left;width:85px;' readonly='readonly'></td>\n";
			if ($vis_bet_id)
				print "<td><input  class='inputbox' style='text-align:left;width:100px;' readonly='readonly'></td>\n";
		}
		if ($control_bal_fetched || ($kontrolkonto && $kontrolsaldo)) {
			print "<td></td>\n";
		}
		if ($kontrolkonto) {
			print "<td></td>\n";
			print "<td></td>\n";
			if ($saldoDiff){
				print "<td></td>\n";
				print "<td></td>\n";
			}
		}
		if ($momsfri[$x] == 'on') {
			print "<td align='center'><input class='inputbox' type='checkbox' name='moms$x' checked onchange='handleVatExempt(this);'></td>\n";
		} else {
			print "<td align='center'><input class='inputbox' type='checkbox' name='moms$x' onchange='handleVatExempt(this);'></td>\n";
		}
	}
	#cho __line__." X $x<br>";
	if ($x != 1 || $bilag[$x])
		$bilagsnr = $bilag[$x];
	if ($x < 3000) {
		if ($x > 6) {
			$y = $x + 5;
		} else {
			$y = 10;
		}
		if ($fejl)
			$y = $x;
	} else
		$y = $x - 1;
	#cho __line__." Y $y<br>";

	$x++;
	if ($x == 1) {
		$bilag[1] = '';
		$dato[1] = '';
		$beskrivelse[1] = '';
		$d_type[1] = '';
		$debet[1] = '';
		$k_type[1] = '';
		$kredit[1] = '';
		$faktura[1] = '';
		$belob[1] = '';
		$momsfri[1] = '';
		$afd[1] = '';
	}
	for ($z = $x; $z <= $y; $z++) {
		print "<tr>";

		if ($vis_bilag && !$fejl)
			print "<td class='kk-print-off'><br></td>\n";

		print "<td><input class='inputbox' type='text' style='text-align:right;width:80px;' name='bila$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:85px;' name='dato$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td class='kk-besk'><input class='inputbox' type='text' style='text-align:left;width:300px;' name='besk$z' $de_fok onchange='javascript:docChange = true;'>" . kkPrintText('', $charset) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:25px;' name='d_ty$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;' name='debe$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td class='kk-col-vat_d'>" . render_vat_select("dvat$z", '', $vat_codes, $charset) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:left;width:25px;' name='k_ty$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' autocomplete='off' style='text-align:right;width:75px;' name='kred$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td class='kk-col-vat_k'>" . render_vat_select("kvat$z", '', $vat_codes, $charset) . "</td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:right;width:75px;' name='fakt$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		print "<td><input class='inputbox' type='text' style='text-align:right;width:100px;' name='belo$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		if ($vis_afd)
			print "<td class='kk-col-afd'><input class='inputbox' type='text' style='text-align:right;width:50px;' name='afd_$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		if ($vis_ansat)
			print "<td class='kk-col-ansat'><input class='inputbox' type='text' style='text-align:right;width:50px;' name='meda$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		if ($vis_projekt)
			print "<td><input class='inputbox' type='text' style='text-align:right;width:50px;' name='proj$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		if ($vis_valuta)
			print "<td><input class='inputbox' type='text' style='text-align:left;width:40px;' name='valu$z' $de_fok onchange='javascript:docChange = true;'></td>\n";
		#print "<td><input class='inputbox' type='text' style='text-align:left;width:75px;' name=forf$z $de_fok onchange='javascript:docChange = true;'></td>\n";
		#print "<td><input class='inputbox' type='text' style='text-align:left;width:75px;' name=b_id$z $de_fok onchange='javascript:docChange = true;'></td>\n";
		if ($vis_forfald) {
			print "<td><input  class='inputbox' style='text-align:left;width:85px;' readonly='readonly'></td>\n";
			if ($vis_bet_id)
				print "<td><input  class='inputbox' style='text-align:left;width:100px;' readonly='readonly'></td>\n";
		}
		if ($control_bal_fetched || ($kontrolkonto && $kontrolsaldo)) {
			print "<td></td>\n";
		}
		if ($kontrolkonto) {
			print "<td></td>\n";
			print "<td></td>\n";
			if ($saldoDiff){
				print "<td></td>\n";
				print "<td></td>\n";
			}
		}
		print "<td align='center'><input class='inputbox' type='checkbox' name='moms$z' onchange='handleVatExempt(this);'></td>\n";

		print "</tr>\n";
	}
	#	if (count($bilag)<10) print "<tr><td align='center' colspan='8'>".findtekst('598|-', $sprog_id)."</td></tr>";
	print "<input type='hidden' name='fokus' id='fokus'>";
	print "<input type=hidden name=kladde_id value=$kladde_id>";
	$tidspkt = microtime();
	print "<input type=hidden name=tidspkt value='$tidspkt'>";
	print "<input type=hidden name=bilagsnr value='$bilagsnr'>";
	print "<input type=hidden name=antal_ex value='$antal_ex'>";
	print "<input type=hidden name=antal_ny value='$y'>";
} #end if $bogfort...else

($udskriv) ? $div = '' : $div = '</div>';
?>
	<?php
	// SD-716: Ctrl + arrow keys between fields; works on the table with class formnavi, also for lines added later
	$fieldNavVersion = @filemtime('../javascript/fieldNavigation.js') ?: 0;
	?>
	<script>
	// SD-726: the user's shortcut profile; "save" makes Ctrl+↓ / Ctrl+↑ save and go to the line below / above
	window.saldiShortcuts = window.saldiShortcuts || <?php echo json_encode($kk_shortcuts); ?>;
	window.fieldNavigationSave = function (field, target, step) {
		var save = document.querySelector('input[name="save"]');
		var form = save && save.form;
		if (!form || field.form !== form || !form.elements.fokus) return false;
		// Nothing to save (a typed value counts before the field has fired change): just move
		if (!docChange && !(field.tagName === 'INPUT' && field.value !== field.defaultValue)) return false;
		// An unseen invoice-number warning takes the first key, as it takes the first Enter (invoiceReuse.js)
		if (typeof window.invoiceReuseStopsSave === 'function' && window.invoiceReuseStopsSave(field)) return true;
		var name = target && target.name ? target.name : '';
		// No line below yet (the blank line): the save adds one, with the next number
		if (!name && step > 0) name = field.name.replace(/\d+$/, function (n) { return String(parseInt(n, 10) + 1); });
		if (!name || name === field.name) return false;
		var next = form.querySelector('input[name="kkNavFocus"]');
		if (!next) {
			next = document.createElement('input');
			next.type = 'hidden';
			next.name = 'kkNavFocus';
			form.appendChild(next);
		}
		next.value = name;
		form.elements.fokus.value = field.name;
		docChange = false;
		if (typeof form.requestSubmit === 'function') form.requestSubmit(save); else save.click();
		return true;
	};
	</script>
	<script src="../javascript/fieldNavigation.js?v=<?php echo $fieldNavVersion; ?>"></script>
	<?php

	print "</tbody></table></center></div>";   # Tabel 1.3 <- Kladdelinjer
	print "</td></tr>\n";
	print "<div class='kassekladde-footer'>";
	if ($menu == 'T') {
		print "<table width='900px' border='0' cellspacing='0' cellpadding='1'><tbody><tr>"; # Tabel 1.4 -> Knapper
	} else {
	print "<table id='buttonTable' style='margin: 0 auto; width:800px;' border='0' cellspacing='0' cellpadding='1'><tbody>
       <tr>";
 	# Tabel 1.4 -> Knapper
	}
	if (!$udskriv) {
		if ($bogfort == 'V') {
			#		print "<input type=hidden name=ny_kladdenote value='$kladdenote'>";

			print "<tr id='kopierButtonRow'><td colspan=9 align='center'><input type='submit' class='button gray medium' accesskey='k' value=\"" . findtekst('1598|Kopier til ny', $sprog_id) . "\" name='copy2new' onclick='javascript:docChange = false;' id='kopier-button'></td></tr>\n";

			print "</form>";

		} elseif ($bogfort == '!') {
			#		print "<input type=hidden name=ny_kladdenote value='$kladdenote'>";
			print "<tr><td colspan=9 align='center'><input type='submit' accesskey='b' value='" . findtekst('1597|Tilbagefør', $sprog_id) . "' name='revert' onclick='javascript:docChange = false;'></td></tr>\n";
			print "</form>";

		} elseif ($bogfort == 'S') {

			print "<form method='post' action='kassekladde.php?kladde_id=$kladde_id&tjek=$kladde_id'>";
			print "<input type='hidden' name='kladde_id' value='$kladde_id'>";

			print "
			<tr style='position: relative;'>
			<td colspan='9'
				style='
					position: absolute;
					bottom: 40px;
					left: 50%;
					transform: translateX(-50%);
					text-align: center;
				'>
				<input
				type='submit'
				class='button rosy medium'
				accesskey='a'
				value='" . findtekst('1090|Annuller simulering', $sprog_id) . "'
				name='cancelSimulation'
				onclick='docChange = false;'
				>
			</td>
			</tr>
			";

			print "</form>";
			// print "<form method='post' action='kassekladde.php?kladde_id=$kladde_id&tjek=$kladde_id'>";
			// print "<input type='hidden' name='kladde_id' value='$kladde_id'>";
			// print "<tr><td colspan=9 align='center'><input type='submit' class='button rosy medium' accesskey='a' value='" . findtekst('1090|Annuller simulering', $sprog_id) . "' name='cancelSimulation' onclick='javascript:docChange = false;'></td></tr>\n";
			// print "</form>";
		} else {
			print "<td align='center'><span title='" . findtekst('3341|Bilags Match', $sprog_id) . "'><input type='button' class='button green medium' style='width:120px;' value='" . findtekst('3341|Bilags Match', $sprog_id) . "' name='bilagsmatch' onclick='openPopup(); // from ./kassekladde_includes/bilagsmatch.php '></span></td>\n";
			print "<td align='center'><span title='" . findtekst('1544|Klik her for at gemme', $sprog_id) . "'><input type='submit' class='button green medium' style='width:120px;' accesskey='g' value='" . findtekst('3|Gem', $sprog_id) . "' name='save' onclick='javascript:docChange = false;'></span></td>\n";
			print "<td align='center'><span title='" . findtekst('1545|Opslag - din markørs placering angiver hvilken tabel, opslag foretages i', $sprog_id) . "'><input type='submit' class='button blue medium' style='width:120px;' accesskey='o' value='" . findtekst('644|Opslag', $sprog_id) . "' name='lookup' onclick='javascript:docChange = false;'></span></td>";
			if (!$fejl) {
				print "<td align='center'><span title='" . findtekst('1546|Simulering af bogføring viser bevægelser i kontoplanen', $sprog_id) . "'><input type='submit' class='button gray medium' style='width:120px;' accesskey='s' value='" . findtekst('1064|Simulér', $sprog_id) . "' name='simulate' onclick='javascript:docChange = false;'></span></td>";
				print "<td align='center'><span title='" . findtekst('1547|Bogfør - der foretages først en simulering, som du skal bekræfte', $sprog_id) . "'><input type='submit' class='button gray medium' style='width:120px;' accesskey='b' value='" . findtekst('1065|Bogfør', $sprog_id) . "' name='doPost' onclick='javascript:docChange = false;'></span></td>";
				// Hent is how invoices that were not posted (status 3) reach the journal. It shows whenever an order that
				// finans/hentordrer.php lists waits, whatever Omgående bogføring (DIV/3 box5) says: orders_waiting_for_hent()
				// counts exactly those, sales (with reminders) and purchases, no POS order, and with vis_saet no sales order
				// paid at a till, which the register close takes. With both settings on an order still waits when it was
				// invoiced while one was off and fetched into a journal whose lines were deleted after both were switched on
				// (the delete in kontroller() puts it back at status 3). Owner's rule: with nothing waiting there is no Hent.
				if (orders_waiting_for_hent('sales') || orders_waiting_for_hent('purchases')) {
					print "<td align='center'><span title='" . findtekst('1548|Henter afsluttede ordrer fra ordreliste', $sprog_id) . "'><input type='submit' style='width:120px;float:left' accesskey='h' value='" . findtekst('1078|Hent', $sprog_id) . "' name='upload' onclick='javascript:docChange = false;'></span></td>";
				}
				$qtxt = "select * from grupper where art = 'DIV' and kodenr = '2' and box6='on'";
				if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
					$confirm1 = findtekst('1576|Importer data fra DocuBizz?', $sprog_id);
					print "<td align='center'><input type='submit' style='width:120px;float:left' accesskey='d' value='DocuBizz' name='submit' onclick='javascript:docChange = false;' onclick=\"return confirm('$confirm1')\"></td>"; #20210720
				}
				print "<td align='center'><span title='" . findtekst('1549|Importerer bankposteringer eller andre data fra .csv-fil (kommasepareret fil)', $sprog_id) . "'><input type='submit' class='button gray medium' style='width:120px;' accesskey='i' value='" . findtekst('1356|Importér', $sprog_id) . "' name='import' onclick='javascript:docChange = false;'></span></td>";
				print "<td align='center'><span title='" . findtekst('1550|Finder åbne poster, som modsvarer beløb og fakturanummer', $sprog_id) . "'><input type='submit' class='button gray medium' style='width:120px;' accesskey='u' value='" . findtekst('1066|Udlign', $sprog_id) . "' name='offset' onclick='javascript:docChange = false;'></span></td>";
				/*
				// Temporarily commented out
				?>

				<td align='center'><span title='<?= "Importer bankposteringer via Aiia" ?>'><button id='Aiia_Import' type='button' class='menu_button button' style='width:120px;' accesskey='z' onclick='window.location.href="../bank_integration/aiia_import.php?kladde_id=<?= intval($kladde_id) ?>"'><?= "Bank Import"	// findtekst('????|Bank Import', $sprog_id) ?></button></span></td>

				<?php */
			}
		}
		print "</form>";
	}
	print "</tbody></table></div>\n"; # Tabel 1.4 <- Knapper
	#if ($udskriv) print "<tr><td width=\"100%\" height=\"100%\">zz</td></tr>";
	print "</tbody></table>"; # Tabel 1 <-
	if ($udskriv) {
		print "</div>"; # Close print-view div
		print "<script>window.onload = function() { window.print(); };</script>";
	}
	#############################################################################################################################
	/**
	 * Alerts that an operator-typed amount was rejected by dk_amount_is_valid().
	 *
	 * The echoed amount and voucher number are stripped of quotes, backslashes, angle brackets and
	 * control characters, and the whole message is JSON-encoded with the JSON_HEX_* flags so it is
	 * a safe JavaScript string literal inside the <script> element (a </script> in the text cannot
	 * close the tag). The generic alert() helper is not used because it wraps its argument in
	 * single quotes, which would show the JSON quotes literally in the popup.
	 *
	 * @param string|int|float|null $belob  The amount as typed.
	 * @param string|int|null       $bilag  The voucher number of the line.
	 * @return void
	 */
	function alert_ugyldigt_belob($belob, $bilag) {
		global $sprog_id;

		$belobVist = preg_replace('/[<>"\'\\\\\x00-\x1f\x7f]/', '', trim((string)$belob));
		$bilagVist = preg_replace('/[<>"\'\\\\\x00-\x1f\x7f]/', '', trim((string)$bilag));
		$txt1 = findtekst('5089|Beløbet', $sprog_id); // Beløbet
		$txt2 = findtekst('5090|er ikke et gyldigt beløb - brug komma som decimaltegn, fx 1.234,56 (Bilag nr', $sprog_id);
		$txt3 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id); // ) Kladden en IKKE gemt!
		$msg = $txt1 . " " . $belobVist . " " . $txt2 . " " . $bilagVist . $txt3;
		print "<script type='text/javascript'>alert(" . json_encode($msg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");</script>";
	}
	#############################################################################################################################
	function kontroller($id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $debetvat, $kreditvat, $kladde_id, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $lobenr) {
		global $baseCurrency,$bilagscount,$bilagsrenum;
		global $connection;
		global $fejl;
		global $find;
		global $fokus;
		global $opslag_id;
		global $prebilag;
		global $regnaar;
		global $sletrest, $sprog_id;
		global $restlig;
		global $submit;
		global $x;
		global $aarstart;
		global $aarslut;

		if ($kladde_id) {
			$qtxt = "select bogfort from kladdeliste where id = $kladde_id";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($r['bogfort'] != '-') {
				$alerttxt = findtekst('1584|Kladden er allerede bogført - kladden lukkes', $sprog_id); //Kladden er allerede bogført - kladden lukkes
				print "<BODY onLoad=\"javascript:alert('$alerttxt')\">";
				print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
				exit;
			}
		}

		if (!$aarstart) {
			$query = db_select("select box1, box2, box3, box4 from grupper where art='RA' and kodenr='$regnaar'", __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				$md1 = trim($row['box1']);
				$year1 = trim($row['box2']);
				$md2 = trim($row['box3']);
				$year2 = trim($row['box4']);
				if (strlen($md1) < 2 || strlen($md2) < 2) {
					if (strlen($md1) < 2) {
						$md1 = '0' . $md1;
					}
					if (strlen($md2) < 2) {
						$md2 = '0' . $md2;
					}
					db_modify("update grupper set box1='$md1',box3='$md2' where art='RA' and kodenr='$regnaar'", __FILE__ . " linje " . __LINE__);
				}
				$aarstart = $year1 . $md1;
				$aarslut = $year2 . $md2;
			}
		}
		#(!$bilag) {$bilag=$prebilag;} PHR 02.10.06
		#if ($bilag=="-"){$bilag="";} PHR 02.10.06
		#if ($bilag=='-*') $sletrest=1;
		#if ($sletrest) $bilag='-';
		if ($bilag && $bilag != '0' && substr($bilag, -1) != 'r' && $bilag != '-') {
			$bilag = (int) $bilag; 	//20160909 undtaget * til bilagsrenum
		}
		$debet = trim($debet);
		$kredit = trim($kredit);
		// 20260902 CL/LH  L4 finding adversarial-numbers DEVY-2: "1234.56" typed in Beløb was stored
		// as 123456,00 because usdecimal() treats every "." as a thousands separator. Reject any
		// amount that is not unambiguous Danish format before it reaches usdecimal(), the same way
		// an unknown account rejects the line ("Kladden er IKKE gemt").
		// 20260907 CL/LH  The rejected line skips the processing and tmpkassekl update below (elseif), so
		// nothing downstream converts it: the row inserted from POST keeps the operator's raw text, opdater()
		// never runs while $fejl is set, and the error re-render shows the text as typed.
		// 20261125 CL/MMR MB-86 An amount that rounds past what kassekladde.amount holds (999.999.999.999,995) is refused the same way,
		// but not a stored amount the field still shows as it was drawn: opdater() keeps that one (journalAmountDrawn()).
		$kk_belob_ok = journalAmountIsValid($belob);
		if (!$kk_belob_ok && (int)$id > 0) {
			$kk_gemt_belob = db_fetch_array(db_select("select amount from kassekladde where id = '" . (int)$id . "' and kladde_id = '" . (int)$kladde_id . "'", __FILE__ . " linje " . __LINE__));
			$kk_belob_ok = $kk_gemt_belob && journalAmountIsValid($belob, $kk_gemt_belob['amount']);
		}
		if ($bilag != "-" && !$kk_belob_ok) {
			# SST-934 the messages show a typed 0 ('00') as 0
			alert_ugyldigt_belob($belob, bilagFieldValue($bilag, true));
			$fejl = 1;
		} elseif (($bilag != "-") && (($bilag) || ($beskrivelse) || ($kredit) || ($debet) || ($faktura) || ($belob))) {
			if ((!$bilag) && ($bilag != '0')) $bilag = $prebilag;
			if (!$bilag) $bilag = '0';
			if ((strstr($d_type, "d")) || (strstr($d_type, "D"))) $d_type = "D";
			elseif ((strstr($d_type, "k")) || (strstr($d_type, "K"))) $d_type = "K";
			else $d_type = "F";

			if ((strstr($k_type, "d")) || (strstr($k_type, "D"))) $k_type = "D";
			elseif ((strstr($k_type, "k")) || (strstr($k_type, "K"))) $k_type = "K";
			else $k_type = "F";
			if (!$debet) $debet = 0;
			if (!$kredit) $kredit = 0;
			# Loaded once per request and checked with isset(): reloading and scanning them for every line
			# made saving a kladde of a few hundred lines take several seconds longer.
			$financeLookup = kk_finance_account_lookup($regnaar);
			$accountNumbers = $financeLookup['accounts'];
			$lukket = $financeLookup['closed'];
			#cho __line__." $submit $debet[$x] $fokus $x<br>";
			$kreditornr = array();
			if (($d_type == "D") || ($k_type == "D") || ($d_type == "K") || ($k_type == "K")) {
				$addressLookup = kk_address_account_lookup();
				$debitornr = $addressLookup['D'];
				$kreditornr = $addressLookup['K'];
			}
			#cho __line__." $submit $debet[$x] $fokus $x<br>";
			if ($d_type == "F" && strlen($debet) == 1 && !is_numeric($debet) && $debet != '0') {
				$debet = strtoupper($debet);
				$query = db_select("select kontonr from kontoplan where genvej='$debet' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
				if ($row = db_fetch_array($query)) {
					$debet = $row["kontonr"];
				} else {
					$txt1 = findtekst('1585|er ikke defineret som genvejstast (Bilag nr', $sprog_id); // er ikke defineret som genvejstast (Bilag nr
					$txt2 = findtekst('1586| Kladden en IKKE gemt!', $sprog_id); // ) Kladden en IKKE gemt!
					$alerttekst = addslashes($debet . " " . $txt1 . " " . bilagFieldValue($bilag, true) . $txt2); # 20230306 added spaces
					alert($alerttekst);
					$fejl = 1;
				}
			}
			#cho __line__." $submit $debet[$x] $fokus $x<br>";
			if (($d_type == "F" && strlen($debet) > 1 && !is_numeric($debet))) {
				$i = 0;
				$d = $debet;
				$ld = strtolower($debet);
				$ud = strtoupper($debet);
				$qtxt = "select beskrivelse,kontonr from kontoplan where (kontotype = 'D' or kontotype = 'S') and ";
				$qtxt .= "regnskabsaar='$regnaar' and lukket != 'on' order by beskrivelse";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$t = $r['beskrivelse'];
					$lt = strtolower($t);
					$ut = strtoupper($t);
					if (strstr($t, $d) || strstr($lt, $ld) || strstr($ut, $ud)) {
						$findarray[$i] = $r['kontonr'];
						$i++;
					}
				}
				if ($i == 1) {
					$debet = $findarray[0];
				} elseif ($i > 1) {
					include(__DIR__ . '/kassekladde_includes/financeLookup.php');
					financeLookup($findarray, 'firmanavn', $fokus, $opslag_id, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $lobenr);
				}
			} elseif (($k_type == "F") && (strlen($kredit) > 1) && (!is_numeric($kredit))) {
				$i = 0;
				$k = $kredit;
				$lk = strtolower($kredit);
				$uk = strtoupper($kredit);
				$qtxt = "select beskrivelse,kontonr from kontoplan where (kontotype = 'D' or kontotype = 'S') and ";
				$qtxt .= "regnskabsaar='$regnaar' and lukket != 'on' order by beskrivelse";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$t = $r['beskrivelse'];
					$lt = strtolower($t);
					$ut = strtoupper($t);
					if (strstr($t, $k) || strstr($lt, $lk) || strstr($ut, $uk)) {
						$findarray[$i] = $r['kontonr'];
						$i++;
					}
				}
				if ($i == 1) $kredit = $findarray[0]; //20240523
				elseif ($i > 1) {
					include(__DIR__ . '/kassekladde_includes/financeLookup.php');
					financeLookup($findarray, 'firmanavn', $fokus, $opslag_id, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $lobenr);
				}
			}
			if (!$fejl && $k_type == "F" && strlen($kredit) == 1 && !is_numeric($kredit) && $kredit != '0') {
				$qtxt = "select kontonr from kontoplan where genvej='" . strtoupper($kredit) . "' and regnskabsaar='$regnaar'";
				$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				if ($row = db_fetch_array($query)) {
					$kredit = $row['kontonr'];
				} else {
					$alert1 = findtekst('1585|er ikke defineret som genvejstast (Bilag nr', $sprog_id); // er ikke defineret som genvejstast (Bilag nr
					$alert2 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id); // ) Kladden en IKKE gemt!

					$alerttekst = addslashes($kredit . " " . $alert1 . " " . bilagFieldValue($bilag, true) . $alert2); # 20230306 added spaces
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if ((!$fejl) && ($d_type == "F") && ($debet > 0)) {
				$alerttekst = '';
				if (!isset($accountNumbers[kk_account_key($debet)])) {
					$alerttxt1 = findtekst('1589|Der er ingen finanskonti hvor', $sprog_id); // Der er ingen finanskonti hvor
					$alerttxt2 = findtekst('1590|indgår (Bilag nr', $sprog_id); // indgår (Bilag nr
					$alerttxt3 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id); // ) Kladden en IKKE gemt!
					$alerttxt4 = findtekst('1591|Debetkonto', $sprog_id); // Debetkonto
					$alerttxt5 = findtekst('1592|er låst og må ikke anvendes (Bilag nr', $sprog_id); // er låst og må ikke anvendes (Bilag nr


					$hint = '';
					if (isset($debitornr[kk_account_key($debet)])) $hint = ' - Kontoen findes som Debitor (D)';
					elseif (isset($kreditornr[kk_account_key($debet)])) $hint = ' - Kontoen findes som Kreditor (K)';
					$alerttekst = addslashes($alerttxt1 . " '" . $debet . "' " . $alerttxt2 . " " . bilagFieldValue($bilag, true) . $alerttxt3 . $hint); # 20230306 added ' and spaces
				} elseif (isset($lukket[kk_account_key($debet)])) {
					$alerttekst = addslashes($alerttxt4 . " " . $debet . " " . $alerttxt5 . " " . bilagFieldValue($bilag, true) . $alerttxt3); # 20230306 added spaces
				}
				if ($alerttekst) {
					alert("$alerttekst");
					$fejl = 1;
				}
			}
			if ((!$fejl) && ($k_type == "F") && ($kredit > 0)) {
				$alerttekst = '';
				$alert1 = findtekst('1593|Kreditkonto', $sprog_id); // Kreditkonto
				$alert2 = findtekst('1594|eksisterer ikke', $sprog_id); // eksisterer ikke
				$alert3 = findtekst('1588|( Bilag nr', $sprog_id); // ( Bilag nr
				$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id); // ) Kladden en IKKE gemt!


				if (!isset($accountNumbers[kk_account_key($kredit)])) {
					$hint = '';
					if (isset($debitornr[kk_account_key($kredit)])) $hint = ' - Kontoen findes som Debitor (D)';
					elseif (isset($kreditornr[kk_account_key($kredit)])) $hint = ' - Kontoen findes som Kreditor (K)';
					$alerttekst = addslashes($alert1 . " '" . $kredit . "' " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4 . $hint);
				} elseif (isset($lukket[kk_account_key($kredit)])) {
					$alerttekst = addslashes($alert1 . " " . $kredit . " " . $alerttxt4 . " " . bilagFieldValue($bilag, true) . $alert4);
				}
				if ($alerttekst) {
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if ((!$fejl) && ($d_type == "D") && ($debet) && (!isset($debitornr[kk_account_key($debet)]))) {
				$alerttekst = '';
				$alert1 = findtekst('604|Debitor', $sprog_id);
				$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
				$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
				$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);

				$svar = find_kontonr($fokus, 'D', $debet, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $x);
				if ($svar == $debet) {
					$hint = '';
					if (isset($accountNumbers[kk_account_key($debet)])) $hint = ' - Kontoen findes som Finanskonto (F)';
					elseif (isset($kreditornr[kk_account_key($debet)])) $hint = ' - Kontoen findes som Kreditor (K)';
					$alerttekst = addslashes($alert1 . " " . $debet . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4 . $hint);
				} else {
					$debet = $svar;
				}
				if ($alerttekst) {
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if ((!$fejl) && ($k_type == "D") && ($kredit) && (!isset($debitornr[kk_account_key($kredit)]))) {
				$alerttekst = '';
				$alert1 = findtekst('604|Debitor', $sprog_id);
				$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
				$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
				$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);

				$svar = find_kontonr($fokus, 'D', $kredit, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $x);
				if ($svar == $kredit) {
					$hint = '';
					if (isset($accountNumbers[kk_account_key($kredit)])) $hint = ' - Kontoen findes som Finanskonto (F)';
					elseif (isset($kreditornr[kk_account_key($kredit)])) $hint = ' - Kontoen findes som Kreditor (K)';
					$alerttekst = addslashes($alert1 . " " . $kredit . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4 . $hint);
				} else {
					$kredit = $svar;
				}
				if ($alerttekst) {
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if ((!$fejl) && ($d_type == "K") && ($debet) && (!isset($kreditornr[kk_account_key($debet)]))) {
				$alerttekst = '';
				$alert1 = findtekst('1169|Kreditor', $sprog_id);
				$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
				$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
				$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);
				$svar = find_kontonr($fokus, 'K', $debet, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $x);
				if ($svar == $debet) {
					$hint = '';
					if (isset($accountNumbers[kk_account_key($debet)])) $hint = ' - Kontoen findes som Finanskonto (F)';
					elseif (isset($debitornr[kk_account_key($debet)])) $hint = ' - Kontoen findes som Debitor (D)';
					$alerttekst = addslashes($alert1 . " " . $debet . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4 . $hint);
				} else {
					$debet = $svar;
				}
				if ($alerttekst) {
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if ((!$fejl) && ($k_type == "K") && ($kredit) && (!isset($kreditornr[kk_account_key($kredit)]))) {
				$alerttekst = '';
				$alert1 = findtekst('1169|Kreditor', $sprog_id);
				$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
				$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
				$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);
				$svar = find_kontonr($fokus, 'K', $kredit, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $x);
				if ($svar == $kredit) {
					$hint = '';
					if (isset($accountNumbers[kk_account_key($kredit)])) $hint = ' - Kontoen findes som Finanskonto (F)';
					elseif (isset($debitornr[kk_account_key($kredit)])) $hint = ' - Kontoen findes som Debitor (D)';
					$alerttekst = addslashes($alert1 . " " . $kredit . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4 . $hint);
				} else {
					$kredit = $svar;
				}
				if ($alerttekst) {
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if ($d_type == "K" && strtoupper($debet) == "K") {
				$debet = 0;
			}
			if ($d_type == "D" && strtoupper($debet) == "D") {
				$debet = 0;
			}
			if ($k_type == "K" && strtoupper($kredit) == "K") {
				$kredit = 0;
			}
			if ($k_type == "D" && strtoupper($kredit) == "D") {
				$kredit = 0;
			}
			$transdate = usdate($dato);
			#cho __line__." $transdate<br>";
			list($year, $month, $day) = explode('-', $transdate);
			$ym = $year . $month;

			if (!function_exists('checkOpenFiscalYear')) include_once(__DIR__ . '/../includes/stdFunc/checkOpenFiscalYear.php');
			if (!checkOpenFiscalYear($transdate)) {
			#if (!$fejl && $dato && ($ym < $aarstart || $ym > $aarslut)) {
				$alert1 = findtekst('635|Dato', $sprog_id);
				$alert2 = findtekst('1595|udenfor regnskabsår', $sprog_id);
				$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
				$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);
				#'Dato ('.$dato.') udenfor regnskabs&aring;r (Bilag nr '.$bilag.') Kladden er IKKE gemt!';
				$alerttekst = $alert1 . " (" . $dato . ") " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) .")";
				alert($alerttekst);
				$fejl = 1;
				#			$transdate=date("Y-m-d");
			}
			if (!isset($afd) || !$afd) {
				$afd = 0;
			}
			if (!$fejl && $afd) {
				$qtxt = "select id from grupper where art='AFD' and kodenr='$afd'";
				if (!$row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
					$alert1 = findtekst('274|Afdeling', $sprog_id);
					$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
					$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
					$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);
					$alerttekst = addslashes($alert1 . " " . $afd . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4);
					alert($alerttekst);
					$fejl = 1;
				}
			}
			#		$projekt=$projekt*1;
			if (!$fejl && $projekt) {
				if (!$row = db_fetch_array(db_select("select id from grupper where art='PRJ' and kodenr='$projekt'", __FILE__ . " linje " . __LINE__))) {
					$alert1 = findtekst('553|Projekt', $sprog_id);
					$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
					$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
					$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);

					$alerttekst = addslashes($alert1 . " " . $projekt . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4);
					alert($alerttekst);
					$fejl = 1;
				}
			}
			if (!$valuta) {
				$valuta = $baseCurrency;
			}
			if ($id && !$fejl && $valuta != $baseCurrency) {
				if (!$row = db_fetch_array(db_select("select kodenr from grupper where art='VK' and box1='$valuta'", __FILE__ . " linje " . __LINE__))) {
					$alert1 = findtekst('1069|Valuta', $sprog_id); #20210720
					$alert2 = findtekst('1594|eksisterer ikke', $sprog_id);
					$alert3 = findtekst('1588|( Bilag nr', $sprog_id);
					$alert4 = findtekst('1586|) Kladden en IKKE gemt!', $sprog_id);

					$alerttekst = addslashes($alert1 . " " . $valuta . " " . $alert2 . " " . $alert3 . " " . bilagFieldValue($bilag, true) . $alert4);
					alert($alerttekst);
					$fejl = 1;
				} else {
					$valutakode = $row['kodenr'];
				}
				$valdate = usdate($dato);
				$qtxt = "select kurs from valuta where gruppe='$valutakode' and valdate <= '$valdate' order by valdate desc limit 1";
				if ($id && !$fejl && $row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
					db_modify("update kassekladde set valutakurs = '$row[kurs]' where id = '$id'", __FILE__ . " linje " . __LINE__);
				}
			}
			if ($lobenr) {
				if (substr($bilag, -1) == 'r') { #20160909.  Er der tastet * som en del af bilagsnummerfeltet?
					$bilagscount = str_replace('r', '', $bilag); #20160909 fjern * fra bilagsnummeret
					$bilagsrenum = true; #20160909 ja, der skal renummereres bilag
				}
				if ($bilagsrenum == true) { #20160909 denne bliver loopet igennem for hvert eneste efterfølgende bilag - vi overskriver bilagsunmmeret
					$qtxt = "update tmpkassekl set bilag = '$bilagscount', transdate = '$dato', beskrivelse = '$beskrivelse', d_type = '$d_type', debet = '$debet', k_type = '$k_type', kredit = '$kredit', debetvat = '$debetvat', kreditvat = '$kreditvat', faktura = '$faktura', amount = '$belob', momsfri = '$momsfri', afd= '$afd', projekt= '$projekt', valuta= '$valuta',forfaldsdate='$forfaldsdato',betal_id='$betal_id' where lobenr = '$lobenr' and kladde_id='$kladde_id'";
					$bilagscount++; #20160909 og her øger vi bilagsnummeret med 1 inden loop
				} else {
					$qtxt = "update tmpkassekl set bilag = '$bilag', transdate = '$dato', beskrivelse = '$beskrivelse', d_type = '$d_type', debet = '$debet', k_type = '$k_type', kredit = '$kredit', debetvat = '$debetvat', kreditvat = '$kreditvat', faktura = '$faktura', amount = '$belob', momsfri = '$momsfri', afd= '$afd', projekt= '$projekt', valuta= '$valuta',forfaldsdate='$forfaldsdato',betal_id='$betal_id' where lobenr = '$lobenr' and kladde_id='$kladde_id'";
				}

				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		} elseif ($id && $bilag === "-") {
			$qtxt = "select id from documents where source = 'kassekladde' and source_id = '$id'";
			if(db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				alert('Fjern vedhæftet bilag før du sletter linjen');
			} else {
				$id = (int)$id;
				$r = db_fetch_array(db_select("select ordre_id from kassekladde where id = $id", __FILE__ . " linje " . __LINE__));
				$qtxt = "delete from kassekladde where id = $id";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				// 20261117 Hent ordrer (finans/hentordrer.php) sets an invoice to status 4 when it moves it here. When its last
				// journal line is deleted and nothing of it is in the ledger, it goes back to status 3, so it can be fetched again.
				$hentetOrdre = $r ? (int)$r['ordre_id'] : 0;
				if ($hentetOrdre) {
					$tilbage = "where id = $hentetOrdre and status = 4 ";
					$tilbage.= "and not exists (select 1 from kassekladde where ordre_id = $hentetOrdre) ";
					$tilbage.= "and not exists (select 1 from transaktioner where ordre_id = $hentetOrdre)";
					$ro = db_fetch_array(db_select("select fakturanr from ordrer $tilbage", __FILE__ . " linje " . __LINE__));
					// 20261207 The move deleted the invoice's stock lines (posnr < 0) from the order, so a second move would post it
					// without its stock value and cost of sales: such an invoice stays moved, as before 20261117.
					if ($ro && hent_order_may_have_lost_stock_lines($hentetOrdre)) {
						$fakturanr = preg_replace('/[^0-9A-Za-z_-]/', '', (string)$ro['fakturanr']);   // goes into an inline script
						alert("Faktura $fakturanr har lagerposteringer, som Hent ordrer ikke kan danne igen, så den kan ikke hentes igen. Fakturaen er ikke bogført: indtast dens posteringer, også lagerposteringerne, i kassekladden.");
					} elseif ($ro) {
						db_modify("update ordrer set status = 3 $tilbage", __FILE__ . " linje " . __LINE__);
					}
				}
			}
		}
		$prebilag = $bilag;
	} # endfunc kontroller
	######################################################################################################################################
	/**
	 * Apply every posted kladde row for this request: rows that carry an id are updated, rows that do
	 * not are inserted at the position their bilag/transdate belong to (shifting the rows after them),
	 * and a row whose bilag was set to "-" is deleted by kontroller() before this runs. Lines created
	 * here are reported through kk_note_new_line() so the render can pin them last and move the focus
	 * to the new blank line.
	 *
	 * Runs in one transaction, with kkJournalLock() held by the caller, so two saves of the same journal
	 * take turns. A new line that kept the number the page proposed, and whose number another save has
	 * taken since, is saved under the next free number instead and the user is told (MB-81).
	 *
	 * The amount is saved rounded to whole øre, and an existing line is only written when one of its values
	 * differs from the stored line, so saving one line never rewrites another (MB-86, journalAmount.php).
	 *
	 * @param int             $kladde_id
	 * @param array<int, int> $bilagForslag Line number => the voucher number the page proposed on that line.
	 * @param array<int, string> $bilagForslagDato Line number => the date that proposal was drawn for (SST-906).
	 */
	function opdater($kladde_id, $bilagForslag = array(), $bilagForslagDato = array())
	{
		global $baseCurrency, $egen_kto_id, $sprog_id, $fejl;

		$kladde_id = (int)$kladde_id;
		# SST-888 (review) the caller keeps a refused line staged, so it must know which ones were refused
		$GLOBALS['kk_refused_lobenr'] = array();
		# SST-888 (review) and whether it wrote a row at all: a save that refused every line committed nothing
		$GLOBALS['kk_committed'] = 0;
		transaktion('begin');
		# SST-906 (review) the lines this save inserted over "<bilag>+N" already sit in the journal, under the
		# number the row carried then. They are no part of the series the journal has used, so the two counts
		# the allocators below make leave them out; MB-126 they never take a proposal back either
		$kk_egne_linjer = isset($GLOBALS['kk_plus_line_ids']) ? array_merge(array(), ...array_values($GLOBALS['kk_plus_line_ids'])) : array();
		# SST-888 (review) one series start for the whole save: read before the first insert, so a line the
		# save is writing does not pull the next number up behind it
		$kk_bilag_fra = bilagNextNumberForJournal($kladde_id, null, null, null, $kk_egne_linjer);
		# SST-888 (review) and every number this save hands out: the next unnumbered line must not get it again
		$kk_bilag_givet = array();
		$bilagErstat = bilagReplaceTakenProposals($kladde_id, $bilagForslag, $kk_bilag_fra, $kk_egne_linjer);
		# SST-906 (review) a proposal the page drew for a date in another fiscal year is replaced by the series
		# of the year the line is dated in now, so changing only the date cannot carry one year's numbers into
		# the other. The replacements made above are handed over, because their numbers are this save's already:
		# the year's allocator must not pick one of them for a line of its own
		$kk_aar_frigivet = array();
		$kk_aar_comp = array();
		$kk_aar_erstat = bilagReplaceForeignYearProposals($kladde_id, $bilagForslag, $bilagForslagDato, $kk_bilag_fra, $bilagErstat, $kk_aar_frigivet, $kk_egne_linjer, $GLOBALS['kk_plus_line_ids'], $kk_aar_comp);
		# SST-906 (review) those lines belong to the row they were typed under, so they take the number it moves
		# onto - and a refused row takes them with it, or they would stay behind as a voucher of their own
		if (($kk_aar_erstat || $kk_aar_comp) && !empty($GLOBALS['kk_plus_line_ids'])) {
			foreach (bilagCompanionNumbers($GLOBALS['kk_plus_line_ids'], $kk_aar_erstat + $kk_aar_comp) as $kkPlusRow => $kkPlusSvar) {
				$kkPlusIn = implode(',', $kkPlusSvar['ids']);
				$kkPlusTo = (int)$kkPlusSvar['to'];
				if ($kkPlusTo > 0) {
					db_modify("update kassekladde set bilag = '$kkPlusTo' where kladde_id = '$kladde_id' and id in ($kkPlusIn)", __FILE__ . " linje " . __LINE__);
				} else {
					db_modify("delete from kassekladde where kladde_id = '$kladde_id' and id in ($kkPlusIn)", __FILE__ . " linje " . __LINE__);
					unset($GLOBALS['kk_plus_line_ids'][$kkPlusRow]);
				}
			}
		}
		# the numbers those lines move onto are this save's as well, so a line without a number walks past them;
		# a taken replacement no line stores any more is free, so it is dropped instead of being skipped
		$kk_erstat_brugt = $bilagErstat;
		foreach (array_keys($kk_aar_frigivet) as $kk_aar_fri) {
			unset($kk_erstat_brugt[(int)$kk_aar_fri]);
		}
		foreach ($kk_aar_erstat as $kk_aar_lobenr => $kk_aar_svar) {
			if ((int)$kk_aar_svar['to'] > 0) {
				$kk_erstat_brugt["aar$kk_aar_lobenr"] = (int)$kk_aar_svar['to'];
			}
		}
		# SST-906 (review) the number a skipped row's "<bilag>+N" lines take is this save's too, or a line
		# without a number saved later in the same save would be given the same one
		foreach ($kk_aar_comp as $kk_aar_comp_lobenr => $kk_aar_comp_svar) {
			if ((int)$kk_aar_comp_svar['to'] > 0) {
				$kk_erstat_brugt["comp$kk_aar_comp_lobenr"] = (int)$kk_aar_comp_svar['to'];
			}
		}
		# MB-86 the journal's lines as stored, read after the SST-906 moves above, so a line whose values did not change is not written again
		$kk_gemte = array();
		$qtxt = "select id, bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, faktura, amount, debetvat, kreditvat, ";
		$qtxt .= "momsfri, afd, projekt, ansat, valuta, forfaldsdate, betal_id from kassekladde where kladde_id = $kladde_id";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$kk_gemte[(int)$r['id']] = $r;
		}

		$forfaldsdate = NULL;
		$valutakode = '0';
		$qtxt = "select * from tmpkassekl where kladde_id = $kladde_id order by lobenr";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			# SST-906 (review) the year this line is dated in has no number left to give: refuse it here, the same
			# way an exhausted series is refused below, instead of storing the number offered for another year.
			# A row the save skips has no line to refuse, but its "<bilag>+N" lines were removed above for the same
			# reason, so the operator is told the same way instead of losing them without a word
			$kk_aar_svar = $kk_aar_erstat[(int)$r['lobenr']] ?? $kk_aar_comp[(int)$r['lobenr']] ?? null;
			if ($kk_aar_svar && (int)$kk_aar_svar['to'] <= 0) {
				$fejl = 1;
				$GLOBALS['kk_refused_lobenr'][] = (int)$r['lobenr'];
				alert(addslashes(findtekst("7636|Bilagsnummeret kan ikke gemmes: bilagsserien for regnskabsåret er brugt op (maks 2147483647). Sænk det højeste nummer, og gem igen.", $sprog_id)));
				continue;
			}
			if (($r['bilag'] != "-") && ($r['transdate'] || $r['debet'] || $r['kredit'])) {
				if ($r['transdate']) {
					$transdate = usdate($r['transdate']);
				}
				#else $transdate=NULL; # <- 2009.05.12
				#else $transdate=date("Y-m-d"); # <- 2009.05.14
				if ($r['forfaldsdate']) {
					$forfaldsdate = usdate($r['forfaldsdate']);
				} else {
					$forfaldsdate = NULL; # <- 2009.05.12
				}
				# MB-86 a new amount is rounded to whole øre, so the amount stored is the one the field shows; an amount the field
				# still shows as drawn keeps its exact stored value. journalAmountToSave() also decides the swap below.
				$kk_gemt = $r['id'] ? ($kk_gemte[(int)$r['id']] ?? null) : null;
				list($amount, $kk_vend) = journalAmountToSave($r['amount'], $kk_gemt ? $kk_gemt['amount'] : null);
				$momsfri = trim($r['momsfri']);
				$debet = (int) $r['debet'];
				$kredit = (int) $r['kredit'];
				(!$kredit) ? $kredit = 0 : $kredit = (int)$kredit;
				$d_type = trim($r['d_type']);
				$k_type = trim($r['k_type']);
				$afd = trim($r['afd']);
				(!$afd) ? $afd = 0 : $afd = (int)$afd;
				$ansat = strtolower($r['ansat']);
				$faktura = db_escape_string(if_isset($r['faktura'], ''));
				if ($egen_kto_id && $ansat) {
					$r2 = db_fetch_array(db_select("select id from ansatte where lower(initialer) = '$ansat' and konto_id = '$egen_kto_id'", __FILE__ . " linje " . __LINE__));
					$ansat_id = $r2['id'] * 1;
				} else {
					$ansat_id = 0;
				}
				$projekt = $r['projekt'];
				$valuta = $r['valuta'];
				if ($valuta != $baseCurrency) {
					$valuta = strtoupper($valuta);
					# 20120806 Indsat "art = 'VK' and " herunder.
					$qtxt = "select kodenr from grupper where art = 'VK' and box1 = '$valuta'";
					($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $valutakode = $r2['kodenr'] : $valutakode = 0;
				} else {
					$valutakode = 0; #Valutakode 0 er altid $baseCurrency
				}
				$betal_id = $r['betal_id'];
				$beskrivelse = db_escape_string(if_isset($r['beskrivelse'], ''));
				$debetvat = db_escape_string(if_isset($r['debetvat'], ''));
				$kreditvat = db_escape_string(if_isset($r['kreditvat'], ''));
				# MB-86 the typed sign decides for a new amount (-0,004 is saved as 0.00 but swaps); a stored negative amount swaps too
				if ($kk_vend) { # Hvis beloebet er negativt, byttes om paa debet og kredit.
					$tmp = $kredit;
					$kredit = $debet;
					$debet = $tmp;
					$tmp = $k_type;
					$k_type = $d_type;
					$d_type = $tmp;
					$tmp = $kreditvat;
					$kreditvat = $debetvat;
					$debetvat = $tmp;
				}

				if ($r['id'] && ($r['bilag'] || $r['bilag'] == '0')) {
					if (!$transdate && isset($_GET['dato'])) {
						$transdate = usdate($_GET['dato']);
					}
					if (!$transdate) {
						$transdate = date("Y-m-d");
					}
					$bilag = ($r['bilag'] === '' || $r['bilag'] === null) ? 0 : (int)$r['bilag'];
					# SST-934 a 0 the user typed, or the 0 the line was saved under, is a voucher number
					$kk_nul_tastet = ($bilag === 0 && !bilagIsUnnumbered($r['bilag']));
					if ($bilag > 2147483647) {
						# SST-888 (review) the replacement comes from the same allocator as every other site, so it
						# skips this save's own numbers and cannot pick one the column cannot hold
						$bilag_for_stort = $bilag;
						$bilag = bilagNextNumberReserved($kladde_id, $kk_erstat_brugt, $kk_bilag_fra, $kk_bilag_givet);
						if ($bilag > 0) {
							$kk_bilag_givet[] = (int)$bilag;
							alert("Bilagsnummer $bilag_for_stort er for stort (maks 2147483647) og er erstattet med $bilag.");
						}
					}
					# 20260928 LOE SST-817 Saving a row that is stuck on bilag 0 repairs its number instead of
					# writing the 0 back; a positive number the user entered is kept as it is.
					# SST-934 only a line whose field was left empty: a typed or saved 0 is kept
					if ($bilag <= 0 && !$kk_nul_tastet) {
						$bilag = bilagNextNumberReserved($kladde_id, $kk_erstat_brugt, $kk_bilag_fra, $kk_bilag_givet);
						if ($bilag > 0) {
							$kk_bilag_givet[] = (int)$bilag;
						}
						# SST-888 (review) no storable number is left: refuse the line rather than write one
						# the column cannot hold
						if ($bilag <= 0) {
							$fejl = 1;
							$GLOBALS['kk_refused_lobenr'][] = (int)$r['lobenr'];
							alert(addslashes(findtekst("7636|Bilagsnummeret kan ikke gemmes: bilagsserien for regnskabsåret er brugt op (maks 2147483647). Sænk det højeste nummer, og gem igen.", $sprog_id)));
							continue;
						}
					}
					# MB-86 a line whose values are the stored ones is left alone: every Gem posts every line, and
					# writing them all again rewrote amounts the user never touched. Text values are compared escaped,
					# the way the update below would write them.
					if ($kk_gemt) {
						foreach (array('beskrivelse', 'faktura', 'debetvat', 'kreditvat') as $kk_felt) {
							$kk_gemt[$kk_felt] = db_escape_string((string)$kk_gemt[$kk_felt]);
						}
					}
					$kk_nye = array(
						'bilag' => $bilag, 'transdate' => $transdate, 'beskrivelse' => $beskrivelse, 'd_type' => $d_type,
						'debet' => $debet, 'k_type' => $k_type, 'kredit' => $kredit, 'faktura' => $faktura, 'amount' => $amount,
						'debetvat' => $debetvat, 'kreditvat' => $kreditvat, 'momsfri' => $momsfri, 'afd' => $afd,
						'projekt' => $projekt, 'ansat' => $ansat_id, 'valuta' => $valutakode,
						'forfaldsdate' => $forfaldsdate ? $forfaldsdate : null, 'betal_id' => $forfaldsdate ? $betal_id : ''
					);
					if (journalLineUnchanged($kk_gemt, $kk_nye)) {
						continue;
					}
					$qtxt = "update kassekladde set bilag = '$bilag', transdate = '$transdate', beskrivelse = '$beskrivelse', ";
					$qtxt .= "d_type = '$d_type', debet = '$debet', k_type = '$k_type', kredit = '$kredit', faktura = '$faktura', ";
					$qtxt .= "amount = '$amount', debetvat = '$debetvat', kreditvat = '$kreditvat', momsfri = '$momsfri', afd= '$afd', projekt= '$projekt', ansat= '$ansat_id', ";
					$qtxt .= "valuta= '$valutakode' where id = '$r[id]'";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					# SST-888 (review) an updated line is a row this save wrote as well
					$GLOBALS['kk_committed']++;
					if ($forfaldsdate) {
						$qtxt = "update kassekladde set forfaldsdate='$forfaldsdate', betal_id='$betal_id' where id = '$r[id]'";
					} else {
						$qtxt = "update kassekladde set forfaldsdate=NULL, betal_id='' where id = '$r[id]'";
					}
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				} elseif (
					($r['transdate'] || $transdate)
					&& (($transdate && $transdate != date("Y-m-d")) || $r['beskrivelse'] || $debet | $kredit || $r['faktura'])
				) {
					#				$beskrivelse=db_escape_string(if_isset($r['beskrivelse'], ''));
					$qtxt = NULL;
					if ($forfaldsdate) {
						$insert_bilag = ($r['bilag'] === '' || $r['bilag'] === null) ? 0 : (int)$r['bilag'];
						# SST-934 a 0 the user typed is a voucher number
						$kk_nul_tastet = ($insert_bilag === 0 && !bilagIsUnnumbered($r['bilag']));
						if ($insert_bilag > 2147483647) {
							# SST-888 (review) same rule in the insert branch: the allocator hands out the replacement,
							# so it skips this save's own numbers and never picks one the column cannot hold
							$insert_for_stort = $insert_bilag;
							$insert_bilag = bilagNextNumberReserved($kladde_id, $kk_erstat_brugt, $kk_bilag_fra, $kk_bilag_givet);
							if ($insert_bilag > 0) {
								$kk_bilag_givet[] = (int)$insert_bilag;
								alert("Bilagsnummer $insert_for_stort er for stort (maks 2147483647) og er erstattet med $insert_bilag.");
							}
						}
						# 20260928 LOE SST-817 A line saved without a voucher number is given the journal's
						# next one instead of 0, so a balanced line advances the series and no number is
						# reused while the journal is open.
						if ($insert_bilag <= 0 && !$kk_nul_tastet) {
							$insert_bilag = bilagNextNumberReserved($kladde_id, $kk_erstat_brugt, $kk_bilag_fra, $kk_bilag_givet);
							if ($insert_bilag > 0) {
								$kk_bilag_givet[] = (int)$insert_bilag;
							}
							# SST-888 (review) no storable number is left: refuse the line rather than write one
							# the column cannot hold
							if ($insert_bilag <= 0) {
								$fejl = 1;
								$GLOBALS['kk_refused_lobenr'][] = (int)$r['lobenr'];
								alert(addslashes(findtekst("7636|Bilagsnummeret kan ikke gemmes: bilagsserien for regnskabsåret er brugt op (maks 2147483647). Sænk det højeste nummer, og gem igen.", $sprog_id)));
								continue;
							}
						}
						$insert_bilag = $bilagErstat[$insert_bilag] ?? $insert_bilag;
						# SST-906 (review) a number this save moves to another year belongs to the line that still
						# carries the proposal: the same number typed on another line is the operator's own
						if (isset($kk_aar_erstat[(int)$r['lobenr']]) && (int)$kk_aar_erstat[(int)$r['lobenr']]['to'] > 0) {
							$insert_bilag = (int)$kk_aar_erstat[(int)$r['lobenr']]['to'];
						}
						// Insert at the correct bilag/transdate position instead of always at the end.
						// Find the highest pos of entries that should come before the new entry.
						$ins_pos_q = db_select("SELECT COALESCE(MAX(pos), 0) as max_pos FROM kassekladde WHERE kladde_id = '$kladde_id' AND (bilag < '$insert_bilag' OR (bilag = '$insert_bilag' AND transdate <= '$transdate'))", __FILE__ . " linje " . __LINE__);
						$ins_pos_r = db_fetch_array($ins_pos_q);
						$next_pos = $ins_pos_r['max_pos'] + 1;
						// Shift all entries at or after the insertion point to make room.
						db_modify("UPDATE kassekladde SET pos = pos + 1 WHERE kladde_id = '$kladde_id' AND pos >= '$next_pos'", __FILE__ . " linje " . __LINE__);
						$qtxt = "insert into kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, debetvat, kreditvat, ";
						$qtxt .= "faktura, amount, momsfri, afd, projekt, ansat, valuta, kladde_id,forfaldsdate,betal_id, pos)";
						$qtxt .= "values ";
						$qtxt .= "('$insert_bilag', '$transdate', '$beskrivelse', '$d_type', '$debet', '$k_type', '$kredit', '$debetvat', '$kreditvat', ";
						$qtxt .= "'$r[faktura]', '$amount', '$momsfri', '$afd', '$projekt', '$ansat_id', '$valutakode', ";
						$qtxt .= "'$kladde_id','$forfaldsdate','$betal_id', '$next_pos')";
					} elseif (($r['bilag'] || $r['bilag'] == '0') && ($beskrivelse || $debet || $kredit || $amount)) {
						$insert_bilag = ($r['bilag'] === '' || $r['bilag'] === null) ? 0 : (int)$r['bilag'];

						# SST-888 The two branches above each carry this check; this one did not, so a
						# voucher number that does not fit kassekladde.bilag reached the insert.
						$bilag_tjek = bilagSafeNumber(if_isset($r, '', 'bilag'), $kladde_id);
						# one replacement per original number: the staged update below rewrites every line
						# that carries it, so the next line of the same group must get the same number
						if (!isset($bilag_erstat)) $bilag_erstat = array();
						$bilag_noegle = 'x' . $bilag_tjek['original'];
						if (isset($bilag_erstat[$bilag_noegle])) {
							$bilag_tjek['bilag'] = $bilag_erstat[$bilag_noegle];
						} elseif ($bilag_tjek['replaced']) {
							# reserve the replacement through the same allocator a line without a number uses,
							# so it cannot take a number a staged line already proposes
							$bilag_tjek['bilag'] = bilagNextNumberReserved($kladde_id, $kk_erstat_brugt + $bilag_erstat, $kk_bilag_fra, $kk_bilag_givet);
							if ($bilag_tjek['bilag'] > 0) {
								$kk_bilag_givet[] = (int)$bilag_tjek['bilag'];
							}
							if (!bilagNumberFits((string)$bilag_tjek['bilag'])) $bilag_tjek['bilag'] = 0;
							$bilag_erstat[$bilag_noegle] = $bilag_tjek['bilag'];
						}
						if ($bilag_tjek['replaced'] && $bilag_tjek['bilag'] <= 0) {
							# the journal is already at 2147483647: no number left to offer, so this line is skipped
							$fejl = 1;
							$GLOBALS['kk_refused_lobenr'][] = (int)$r['lobenr'];
							alert(addslashes(findtekst("7636|Bilagsnummeret kan ikke gemmes: bilagsserien for regnskabsåret er brugt op (maks 2147483647). Sænk det højeste nummer, og gem igen.", $sprog_id)));
							continue;
						} elseif ($bilag_tjek['replaced']) {
							alert(findtekst("5453|Bilagsnummer er for stort (maks 2147483647) og er erstattet med", $sprog_id) . " " . $bilag_tjek["bilag"] . ".");
							# the staged line keeps the bad number as text, so the next open would try it again
							db_modify("update tmpkassekl set bilag = '" . db_escape_string($bilag_tjek["bilag"]) . "' where kladde_id = '" . db_escape_string($kladde_id) . "' and bilag = '" . db_escape_string($bilag_tjek["original"]) . "'", __FILE__ . " linje " . __LINE__);
						}
						$insert_bilag = $bilag_tjek['bilag'];
						# SST-934 a 0 the user typed is a voucher number
						$kk_nul_tastet = (!$bilag_tjek['replaced'] && $insert_bilag === 0 && !bilagIsUnnumbered($r['bilag']));
						# 20260928 LOE SST-817 Same allocation as above: a line saved without a voucher
						# number gets the journal's next one instead of 0.
						if ($insert_bilag <= 0 && !$kk_nul_tastet) {
							$insert_bilag = bilagNextNumberReserved($kladde_id, $kk_erstat_brugt, $kk_bilag_fra, $kk_bilag_givet);
							if ($insert_bilag > 0) {
								$kk_bilag_givet[] = (int)$insert_bilag;
							}
							# SST-888 (review) no storable number is left: refuse the line rather than write one
							# the column cannot hold
							if ($insert_bilag <= 0) {
								$fejl = 1;
								$GLOBALS['kk_refused_lobenr'][] = (int)$r['lobenr'];
								alert(addslashes(findtekst("7636|Bilagsnummeret kan ikke gemmes: bilagsserien for regnskabsåret er brugt op (maks 2147483647). Sænk det højeste nummer, og gem igen.", $sprog_id)));
								continue;
							}
						}
						$insert_bilag = $bilagErstat[$insert_bilag] ?? $insert_bilag;
						# SST-906 (review) a number this save moves to another year belongs to the line that still
						# carries the proposal: the same number typed on another line is the operator's own
						if (isset($kk_aar_erstat[(int)$r['lobenr']]) && (int)$kk_aar_erstat[(int)$r['lobenr']]['to'] > 0) {
							$insert_bilag = (int)$kk_aar_erstat[(int)$r['lobenr']]['to'];
						}
						// Insert at the correct bilag/transdate position instead of always at the end.
						$ins_pos_q = db_select("SELECT COALESCE(MAX(pos), 0) as max_pos FROM kassekladde WHERE kladde_id = '$kladde_id' AND (bilag < '$insert_bilag' OR (bilag = '$insert_bilag' AND transdate <= '$transdate'))", __FILE__ . " linje " . __LINE__);
						$ins_pos_r = db_fetch_array($ins_pos_q);
						$next_pos = $ins_pos_r['max_pos'] + 1;
						// Shift all entries at or after the insertion point to make room.
						db_modify("UPDATE kassekladde SET pos = pos + 1 WHERE kladde_id = '$kladde_id' AND pos >= '$next_pos'", __FILE__ . " linje " . __LINE__);
						$qtxt = "insert into kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, debetvat, kreditvat, ";
						$qtxt .= "faktura, amount, momsfri, afd, projekt, ansat, valuta, kladde_id, pos)";
						$qtxt .= " values ";
						$qtxt .= "('$insert_bilag', '$transdate', '$beskrivelse', '$d_type', '$debet', '$k_type', '$kredit', '$debetvat', '$kreditvat', ";
						$qtxt .= "'$r[faktura]', '$amount', '$momsfri', '$afd', '$projekt', '$ansat_id', '$valutakode', '$kladde_id', '$next_pos')";
					}
					if ($qtxt) {
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						# SST-888 (review) a row of the journal was written, so this save is not a no-op
						$GLOBALS['kk_committed']++;
						# Only an insert creates a row to pin and to move the focus to; an update must leave
						# the caret where the user was. The generated id comes from this connection, so a
						# concurrent insert in another session cannot be picked up instead.
						if (stripos(trim($qtxt), 'insert') === 0) {
							$kk_insert_id = kk_last_insert_id();
							# A failed insert, or an install whose id is not auto generated, only means the
							# pin and the focus do not fire - never a broken save.
							if ($kk_insert_id > 0) kk_note_new_line($kk_insert_id, $r['lobenr']);
							unset($kk_insert_id);
						}
					}
				}
			}
		}
		transaktion('commit');
		foreach ($bilagErstat as $taget => $ny) {
			if (isset($kk_aar_frigivet[(int)$taget])) {
				continue;   # no line of this save stores under that number any more: the year pass says where it went
			}
			alert(addslashes(sprintf(findtekst('5439|Bilagsnummer %s blev brugt af en anden bruger, mens du skrev. Linjen er gemt som bilag %s.', $sprog_id), $taget, $ny)));
		}
		foreach ($kk_aar_erstat as $kk_aar_lobenr => $kk_aar_svar) {
			if ((int)$kk_aar_svar['to'] <= 0) {
				continue;   # refused above, and the operator has already been told
			}
			# SST-906 (review) the number came from another fiscal year, not from another user's save
			alert(addslashes(sprintf(findtekst('kassekladde.bilag.renumbered_other_year|Bilagsnummer %s hører til et andet regnskabsår end linjens dato. Linjen er gemt som bilag %s.', $sprog_id), (int)$kk_aar_svar['from'], (int)$kk_aar_svar['to'])));
		}
	}
	######################################################################################################################################
	function tilbagefor($kladde_id) {
		global $regnaar;
		global $connection;

		$query = db_select("select kladdenote from kladdeliste where id = '$kladde_id' and bogfort='!'", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			db_modify("delete from openpost where kladde_id = '$kladde_id'", __FILE__ . " linje " . __LINE__);
			db_modify("delete from transaktioner where kladde_id = '$kladde_id'", __FILE__ . " linje " . __LINE__);
			db_modify("update kladdeliste set bogfort = '-' where id = '$kladde_id'", __FILE__ . " linje " . __LINE__);
		}
	}
	######################################################################################################################################
	######################################################################################################################################
	function nextfokus($fokus){
		global $id;
		global $amount;
		if ($fokus) {
			$f_id = substr($fokus, 4, (strlen($fokus) - 4));
			if (strstr($fokus, "bila")) {
				$fokus = "dato" . $f_id;
			} elseif (strstr($fokus, "dato")) {
				$fokus = "besk" . $f_id;
			} elseif (strstr($fokus, "besk")) {
				$fokus = "d_ty" . $f_id;
			} elseif (strstr($fokus, "d_ty")) {
				$fokus = "debe" . $f_id;
			} elseif (strstr($fokus, "debe")) {
				$fokus = "k_ty" . $f_id;
			} elseif (strstr($fokus, "k_ty")) {
				$fokus = "kred" . $f_id;
			} elseif (strstr($fokus, "kred")) {
				$fokus = "fakt" . $f_id;
			} elseif (strstr($fokus, "fakt")) {
				$fokus = "belo" . $f_id;
			} elseif (strstr($fokus, "belo") || strstr($fokus, "afd")) {
				$f_id++;
				$fokus = "bila" . $f_id;
			}
		} #else $fokus="bila".$x;
		#if ($amount[$x-1]>0) {$fokus="bila".$x;}

		return $fokus;
	}
	/*
								  ##########################################################################################################
								  function regnskabsaar($regnaar) {
									  global $sprog_id; #20210720
									  if ($row = db_fetch_array(db_select("select box1, box2, box3, box4 from grupper where art='RA' and kodenr='$regnaar'",__FILE__ . " linje " . __LINE__))){
										  $start=trim($row['box2'])."-".trim($row['box1'])."-01";
										  $slut=usdate("31-".trim($row['box3'])."-".trim($row['box4']))	; #usdate bruges for at sikre korrekt dato.
									  } else {
										  #$alerttekst='Regnskabs&aring;r ikke oprettet!';
										  $alerttekst=findtekst('1596|Regnskabsår', $sprog_id);
										  alert($alerttekst);
										  exit;
									  }
									  return $start.":".$slut;
								  }
								  */
	######################################################################################################################################
	function indsaet_linjer($kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $afd, $ansat, $projekt, $valuta, $forfaldsdato, $betal_id, $momsfri, $ansat_id) {
		global $baseCurrency,$fejl,$fokus;

		$date = usdate($dato);
		# MB-86 the "+=" copy is rounded to whole øre like a line saved through opdater()
		$amount = journalAmountFromInput($belob);
		if ($forfaldsdato) {
			$forfaldsdate = usdate($forfaldsdato);
		} else {
			$forfaldsdate = NULL;
		}
		#	$bilag = str_replace('+',':',$bilag); #jeg ved ikke hvorfor, men den vil ikke splitte med "+"
		#list ($bilag,$antal) = explode (':',$bilag);
		if ($ansat) {
			$r = db_fetch_array(db_select("select id from adresser where art = 'S'", __FILE__ . " linje " . __LINE__));
			$tmp = $r['id'] * 1;
			$r = db_fetch_array(db_select("select id from ansatte where initialer = '$ansat' and konto_id = '$tmp'", __FILE__ . " linje " . __LINE__));
			$ansat_id = $r['id'];
		}
		$ansat_id = $ansat_id * 1;
		if ($valuta && $valuta != $baseCurrency) {
			$r = db_fetch_array(db_select("select kodenr from grupper where box1 = '$valuta' and art = 'VK'", __FILE__ . " linje " . __LINE__));
			if ($r['kodenr']) {
				$valutakode = $r['kodenr'] * 1;
			} else {
				$fejl = 1;
				print "<BODY onLoad=\"javascript:alert('Valuta $valuta eksisterer ikke (Bilag $bilag)')\">";
			}
		} else {
			$valutakode = 0;
		}
		if (!$fejl) {
			if (!$forfaldsdate) {
				$forfaldsdate = $date;
			}
			$qtxt = "insert into kassekladde ";
			$qtxt .= "(bilag,kladde_id,transdate,beskrivelse,d_type,debet,k_type,kredit,";
			$qtxt .= "faktura,amount,afd,ansat,projekt,valuta,forfaldsdate,betal_id,momsfri) values ";
			$qtxt .= "('$bilag','$kladde_id','$date','" . db_escape_string(if_isset($beskrivelse, '')) . "','$d_type','$debet','$k_type','$kredit',";
			$qtxt .= "'$faktura','$amount','$afd','$ansat_id','$projekt','$valutakode','$forfaldsdate','$betal_id','$momsfri')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
		if (!$fokus) {
			$fokus = "ny_kladdenote";
		}
		return $fejl ? 0 : kk_last_insert_id();
	}
	######################################################################################################################################
	function ompost($ompost)
	{
		global $sprog_id;

		$ompost_til = isset($_GET['ompost_til']) ? $_GET['ompost_til'] : Null;
		$kladde_id = isset($_GET['kladde_id']) ? $_GET['kladde_id'] : Null;
		$x = 0;
		if (!$ompost_til) {
			$x = 0;
			print "<table border=\"1\"><tbody>";
			print "<tr><td colspan=3>" . findtekst('158|Klik på kladde_id for den kassekladde som posteringen skal tilbageføres til.', $sprog_id) . "</td></tr>";
			print "<tr><td>".findtekst('1087|Kladde', $sprog_id)."-ID</td><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td>".findtekst('958|Oprettet af', $sprog_id)."</td></tr>";
			print "<tr><td><a href=kassekladde.php?kladde_id=$kladde_id>" . findtekst('159|Fortryd', $sprog_id) . "</a></td><td>" . findtekst('160|<- Klik her for at fortryde.', $sprog_id) . "</td><td><br></td></tr>";
			$q = db_select("select * from kladdeliste where bogfort='-'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$x++;
				print "<tr><td><a href=kassekladde.php?kladde_id=$kladde_id&ompost=$ompost&ompost_til=$r[id]>$r[id]</a></td><td>$r[kladdenote]</td><td>$r[oprettet_af]</td></tr>";
			}
			if ($x == 0) {
				print "<body onLoad=\"javascript:alert('".findtekst('2597|Der skal først oprettes en kassekladde som posteringen kan tilbageføres til', $sprog_id)."')\">";
				print "<meta http-equiv=\"refresh\" content=\"0;URL=kassekladde.php?kladde_id=$kladde_id\">";
			}
			print "<tbody></table>";
			exit;
		} else {
			$r = db_fetch_array(db_select("select * from kassekladde where id = '" . (int)$ompost . "'", __FILE__ . " linje " . __LINE__));
			$afd = $r['afd'] * 1;
			$ansat = $r['ansat'] * 1;
			$projekt = db_escape_string(if_isset($r['projekt'], ''));
			// The reversal keeps the line's currency (column valuta) and its stored rate (valutakurs, which posting does not read).
			$valutakode = (int)$r['valuta'];
			$valutakurs = is_numeric($r['valutakurs']) ? "'" . (float)$r['valutakurs'] . "'" : "NULL";
			// It names the line it reverses (ompost_id), so posting converts it at the rate that line was posted at
			// (journalLineInBaseCurrency()) and it posts the same DKK amounts, whatever the rate table says by then.
			// An account whose update at login has not added the column yet gets the reversal without it.
			$ompostKolonne = is_array($r) && array_key_exists('ompost_id', $r) ? ",ompost_id" : "";
			$ompostVaerdi = $ompostKolonne ? ",'" . (int)$r['id'] . "'" : "";
			#20140718
			db_modify("insert into kassekladde (bilag,kladde_id,transdate,beskrivelse,d_type,debet,k_type,kredit,debetvat,kreditvat,faktura,amount,momsfri,afd,ansat,projekt,valuta,valutakurs$ompostKolonne) values ('$r[bilag]','" . (int)$ompost_til . "','$r[transdate]','" . db_escape_string(if_isset($r['beskrivelse'], '')) . "','$r[k_type]','$r[kredit]','$r[d_type]','$r[debet]','" . db_escape_string(if_isset($r['kreditvat'], '')) . "','" . db_escape_string(if_isset($r['debetvat'], '')) . "','" . db_escape_string(if_isset($r['faktura'], '')) . "','$r[amount]','$r[momsfri]','$afd','$ansat','$projekt','$valutakode',$valutakurs$ompostVaerdi)", __FILE__ . " linje " . __LINE__);
			print "<body onLoad=\"javascript:alert('".findtekst('2596|Posteringen er tilbageført på kladde', $sprog_id)." $ompost_til')\">";
		}
	} # endfunc ompost
	##########################################################################################################
	// Handle move up/down

	function valutaopslag($amount, $valuta, $transdate) {

		$qtxt = "select * from valuta where gruppe = '$valuta' and valdate <= '$transdate' order by valdate desc";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r['kurs']) {
			$kurs = $r['kurs'];
			$amount = round($amount * $kurs / 100 + 0.0001, 2); # decimal rettet fra 3 til 2 20090617 grundet fejl i saldi_58_20090617-2224
		} else {
			$qtxt = "select box1 from grupper where art = 'VK' and kodenr = '$valuta'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$tmp = dkdato($transdate);
			$fejltext = "---";
			print "<BODY onLoad=\"javascript:alert('Ups - ingen valutakurs for $r[box1] den $tmp')\">";
		}
		$qtxt = "select box3 from grupper where art = 'VK' and kodenr = '$valuta'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$diffkonto = $r['box3'];

		return array($amount, $diffkonto, $kurs); # 3'die parameter tilfojet 2009.02.10
	}
	##########################################################################################################
	function find_kontonr($fokus, $art, $kontonr, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $opslag_id)
	{

		$tmp = db_escape_string(strtolower(if_isset($kontonr, '')));
		$specChar = "À,Á,Â,Ã,Ä,Å,Æ,Ç,È,É,Ê,Ë,Ì,Í,Î,Ï,Ð,Ñ,Ò,Ó,Ô,Õ,Ö,Ø,Ù,Ú,Û,Ü,Ý,Þ,"; #20190503
		$specChar .= "ß,à,á,â,ã,ä,å,æ,ç,è,é,ê,ë,ì,í,î,ï,ð,ñ,ò,ó,ô,õ,ö,ø,ù,ú,û,ü,ý,þ,ÿ";
		$chkstr = explode(',', $specChar);
		for ($x = 0; $x < count($chkstr); $x++) {
			$tmp = str_replace($chkstr[$x], '%', $tmp);
		}
		$x = 0;
		$qtxt = "select kontonr from adresser where art = '$art' and lower(firmanavn) like '%$tmp%' and lukket != 'on'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$x++;
			$nr = $r['kontonr'];
		}
		if ($x == 1)
			return ($nr);
		elseif ($x > 1) {
			if ($art == 'D') {
				include('kassekladde_includes/debitorLookup.php');
				debitorLookup($tmp, 'firmanavn', $fokus, $opslag_id, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $opslag_id);
			} else {
				include('kassekladde_includes/creditorLookup.php');
				creditorLookup($tmp, 'firmanavn', $fokus, $opslag_id, $id, $kladde_id, $bilag, $dato, $beskrivelse, $d_type, $debet, $k_type, $kredit, $faktura, $belob, $momsfri, $afd, $projekt, $ansat, $valuta, $forfaldsdato, $betal_id, $opslag_id);
			}
		} else
			return ($kontonr);
	}
	##########################################################################################################

	$x--;
	if (!$fokus && $x == 1)
		$fokus = "dato$x";
	if (!$fokus && $x > 1) {
		$x--;
		$fokus = "besk$x";
	}
	print "</tbody></table>";
	if (!empty($kk_editable_view)) {
		# Balance-status: genbruger de summer loekken allerede har akkumuleret - visning alene, blokerer intet
		$kladde_diff = afrund($kladde_debetsum, 2) - afrund($kladde_kreditsum, 2);
		$hovertxt_kladde_diff = findtekst('3369|differencen mellem debet og kredit i kladden', $sprog_id);
		if (abs($kladde_diff) < 0.005) {
			$balance_txt = "<span style='color:#1a7a1a;' title='$hovertxt_kladde_diff'>" . findtekst('5144|Kladden balancerer', $sprog_id) . "</span>";
		} else {
			$balance_txt = "<span style='color:#cc0000;font-weight:bold;' title='$hovertxt_kladde_diff'>" . findtekst('2396|Difference', $sprog_id) . ": " . dkdecimal($kladde_diff, 2) . " $baseCurrency</span>";
		}
		# Fyldes ind i det tomme felt til venstre for bemaerkningslinjen - summerne kendes foerst efter loekken
		$balance_pill = "<span style='display:inline-block;white-space:nowrap;background:#fff;border:1px solid #ddd;border-radius:4px;padding:2px 10px;font-size:12px;'>$balance_txt</span>";
		print "<style>@media print{#kk-balance-status{display:none;}}</style>";
		# Paa papir staar status som en almindelig linje under kladden
		// A rejected amount shown as typed counts as 0 above, so the status would not match the form on paper
		# MB-86 a refused save draws every amount as typed, so only the rejected ones (belobAfvist) count as 0
		$balanceStale = !empty(array_filter(isset($belobAfvist) ? (array)$belobAfvist : array()));
		print "<div class='kk-print-balance" . ($balanceStale ? " kk-print-stale' data-rejected='1'" : "'") . " style='display:none;'>$balance_txt</div>";
		print "<script>var kkBalEl=document.getElementById('kk-balance-status');if(kkBalEl){kkBalEl.innerHTML=" . json_encode($balance_pill) . ";}</script>";
	}
	print "<script language=\"javascript\">";
	print "var savedFocus = " . json_encode((string)$fokus) . ";";
	print "var savedFocusField = savedFocus && document.forms[0] ? document.forms[0].elements[savedFocus] : null;";
	// preventScroll: focusing a field far down an existing draft (e.g. besk108 on a
	// 109-line kladde) otherwise makes the browser auto-scroll the whole document to
	// reveal it, dragging the sticky top bar up out of view.
	print "if (savedFocusField) savedFocusField.focus({preventScroll: true});";
	if ($vat_reset_notice) {
		print "alert(" . json_encode($vat_reset_notice) . ");";
	}
	print "</script>";
	// if ($menu == 'T') {
	// 	include_once '../includes/topmenu/footer.php';
	// } else {
	// 	include_once '../includes/oldDesign/footer.php';
	// }

	#######################
	// --- Sticky Pagination Footer ---

	if ($page_display) {

		?>
		<style>
			html, body {
				overflow-y: hidden !important;
			}
			/* .datatable, #datatable-wrapper {
				height: 100vh !important;
			}  */
			#datatable-wrapper {
				height: 100vh !important;
			}

			.dropdown {
				display: none;
			}

		</style>
		<?php
	}


	if($page_display){ #20251213
?>


<script>
document.addEventListener('DOMContentLoaded', function() {
    // PHP-injected variables
    const tjek = <?php echo isset($tjek) ? json_encode($tjek) : '""'; ?>;
    const kladde_id = <?php echo isset($kladde_id) ? json_encode($kladde_id) : '""'; ?>;

    // All action buttons
    const buttonRows = [
        { rowId: 'kopierButtonRow', buttonId: 'kopier-button', name: 'copy2new' },
        { rowId: '', buttonId: 'revert-button', name: 'revert' },
        { rowId: '', buttonId: 'cancelSimulation-button', name: 'cancelSimulation' },
        { rowId: '', buttonId: 'save-button', name: 'save' },
        { rowId: '', buttonId: 'lookup-button', name: 'lookup' },
        { rowId: '', buttonId: 'simulate-button', name: 'simulate' },
        { rowId: '', buttonId: 'doPost-button', name: 'doPost' },
        { rowId: '', buttonId: 'upload-button', name: 'upload' },
        { rowId: '', buttonId: 'submitDocuBizz-button', name: 'submit' },
        { rowId: '', buttonId: 'import-button', name: 'import' },
        { rowId: '', buttonId: 'offset-button', name: 'offset' }
    ];

    const actionButtonsCenter = document.querySelector('.fixedFooter .action-buttons-center');

    buttonRows.forEach(({ rowId, buttonId, name }) => {
        const button = document.getElementById(buttonId);
        const buttonRow = rowId ? document.getElementById(rowId) : null;

        if (button && actionButtonsCenter) {
            // Hide the original row (if it exists)
            if (buttonRow) buttonRow.style.display = 'none';

            // Clone the button
            const clonedButton = button.cloneNode(true);
            clonedButton.name = name;
            actionButtonsCenter.appendChild(clonedButton);

            // Attach click listener
            clonedButton.addEventListener('click', function(event) {
                const form = document.getElementById('kassekladde');
                if (!form) return;

                // Add the button action itself as hidden
                const hiddenButtonInput = document.createElement('input');
                hiddenButtonInput.type = 'hidden';
                hiddenButtonInput.name = clonedButton.name;
                hiddenButtonInput.value = clonedButton.value || '';
                form.appendChild(hiddenButtonInput);

                // Add PHP variables tjek and kladde_id as hidden fields
                if (tjek) {
                    const tjekInput = document.createElement('input');
                    tjekInput.type = 'hidden';
                    tjekInput.name = 'tjek';
                    tjekInput.value = tjek;
                    form.appendChild(tjekInput);
                }

                if (kladde_id) {
                    const kladdeInput = document.createElement('input');
                    kladdeInput.type = 'hidden';
                    kladdeInput.name = 'kladde_id';
                    kladdeInput.value = kladde_id;
                    form.appendChild(kladdeInput);
                }

                // Submit the form
                form.submit();
            });
        }
    });
});
</script>

<?php
}



?>
<style>

body {
    padding: 8px !important;
}

<?php if (!empty($kk_editable_view)) { ?>
/* SST-747: flex column layout — the bars above and below take their natural
   height and only the grid scrolls, so there is no viewport constant to guess
   wrong. If an outer wrapper keeps the chain from being height-constrained
   (old top-menu design), the page simply scrolls instead of clipping. */
@media screen {
    html, body {
        height: 100%;
    }
    body {
        box-sizing: border-box;
        margin: 0;
        display: flex;
        flex-direction: column;
        overflow-y: auto;
    }
    body > * {
        flex: 0 0 auto;
    }
    body > form#kassekladde {
        flex: 1 1 auto;
    }
    form#kassekladde {
        display: flex;
        flex-direction: column;
        min-height: 0;
    }
    form#kassekladde > * {
        flex: 0 0 auto;
    }
    form#kassekladde > .kassekladde-scroll-container {
        flex: 1 1 auto;
    }
}
<?php } ?>

/*scrollable container for the editable form */
.kassekladde-scroll-container {
    min-height: 0;
    overflow-y: auto;
    border: 1px solid #ddd;
    margin-bottom: 10px;
}

/* Sticky header inside the scroll container */
.kassekladde-scroll-container thead.kassekladde-thead { /* #20260513 */
    position: sticky;
    top: 0;
    z-index: 10;
	background-color: <?= $bgcolor; ?> !important;
}

.datatable thead tr, .datatable thead th{
	background-color: <?= $bgcolor; ?> !important;
}

/* Sticky footer with the action buttons (single definition — was duplicated) */
.kassekladde-footer {
    position: sticky;
    bottom: 0;
    background-color: #f1f1f1;
    z-index: 10;
    padding: 8px 0 12px;
    border-top: 1px solid #ccc;
    margin-top: 10px;
}

/* SST-747: let the button bar wrap on narrow windows instead of clipping.
   The bar is a fixed-width table in the markup; render it as a wrapping
   flex row so every button stays reachable. */
.kassekladde-footer table {
    width: auto !important;
    max-width: 100%;
}
.kassekladde-footer table,
.kassekladde-footer tbody,
.kassekladde-footer td {
    display: block;
}
.kassekladde-footer tr {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 6px;
}

/* Ensure proper table display */
.formnavi.dataTableForm{
    border-collapse: collapse;
    margin-bottom: 0;
}
.datatable thead, .datatable tfoot, .datatable tfoot tr, .datatable tfoot td{
	background-color: #ebebeb !important;
}

/* Make sure thead stays visible */
.formnavi.dataTableForm thead {
    position: sticky;
    top: 0;
}

.duplicate-line-btn,
.delete-line-btn {
    border: none;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    font-size: 12px;          /* adjust for the smaller circle */
    line-height: 18px;        /* centers the symbol vertically */
    text-align: center;
    cursor: pointer;
    padding: 0;
    margin-left: 5px;
}

/* Plus button styling */
.duplicate-line-btn {
    background-color: #4CAF50;
    color: white;
}

/* Delete button styling */
.delete-line-btn {
    background-color: #f44336;
    color: white;
}

/* Disabled delete button */
.delete-line-btn:disabled {
    background-color: #ccc;
    color: white;
    cursor: not-allowed;
}

</style>

<script>
window.addEventListener('DOMContentLoaded', function() {

    // -------------------------------
    // Kopier button logic
    // -------------------------------
    const footerBox = document.getElementById('footer-box');
    const kopierButton = document.getElementById('kopier-button');

   if (kopierButton && footerBox) {
        const kopierRow = document.getElementById('kopierButtonRow');
        if (kopierRow) kopierRow.remove();

        // Create a NEW form for the kopier button
        const kopierForm = document.createElement('form');
        kopierForm.method = 'post';
        kopierForm.action = '../finans/kassekladde.php';
        kopierForm.style.cssText = 'margin: 0; padding: 0; display: inline;';

        // Clone all necessary hidden inputs from the original form
        const originalForm = document.getElementById('kassekladde');
        if (originalForm) {
            // Get kladde_id, tidspkt, and other hidden fields
            const kladdeIdInput = originalForm.querySelector('input[name="kladde_id"]');
            const tidspktInput = originalForm.querySelector('input[name="tidspkt"]');
            const kksortInput = document.querySelector('input[name="kksort"]') ||
                               document.createElement('input');

            // Clone or create these inputs for the new form
            if (kladdeIdInput) {
                const clone = kladdeIdInput.cloneNode(true);
                kopierForm.appendChild(clone);
            }

            if (tidspktInput) {
                const clone = tidspktInput.cloneNode(true);
                kopierForm.appendChild(clone);
            }

            // Add kksort if not already in form
            kksortInput.type = 'hidden';
            kksortInput.name = 'kksort';
            kksortInput.value = '<?php echo $kksort; ?>';
            kopierForm.appendChild(kksortInput);
        }

        // Clone the button and add it to the new form
        const clonedButton = kopierButton.cloneNode(true);
        clonedButton.name = 'copy2new';


        // Remove any existing onclick handlers and add this
        clonedButton.onclick = null;
        clonedButton.addEventListener('click', function(e) {
            // Submit our specific form
            kopierForm.submit();
            return false;
        });

        kopierForm.appendChild(clonedButton);

        // Style and position the form container
        kopierForm.style.cssText = `
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            width: auto;
            padding: 0;
            margin: 0;
            background: transparent;
            border: none;
        `;

        // Ensure footer box has proper positioning
        footerBox.style.position = 'relative';
        footerBox.style.display = 'flex';
        footerBox.style.justifyContent = 'flex-end';
        footerBox.style.alignItems = 'center';

        // Add the new form to footer
        footerBox.appendChild(kopierForm);
    } else {
        console.log('Footer box or kopier button not found');
    }

    // -------------------------------
    // Select auto-submit using dynamic wrapper
    // -------------------------------

    // Find wrapper dynamically
    const wrapper = document.querySelector('[id^="datatable-wrapper-kassekladde_"]');
    if (!wrapper) {
        console.log('Wrapper not found');
        return;
    }

    // Get the form inside wrapper
    const form = wrapper.querySelector('form') || wrapper.closest('form');
    if (!form) {
        console.log('Form not found inside wrapper');
        return;
    }

    // Find all selects inside wrapper
    const selects = wrapper.querySelectorAll('select');
    if (!selects.length) {
        console.log('No selects found inside wrapper');
        return;
    }

    selects.forEach(select => {
        select.addEventListener('change', function() {

            let brugernavn = select.name.split('_').pop().replace(']', '');
            const params = new URLSearchParams(window.location.search);
            params.set(select.name, select.value);
            params.set('brugernavn', brugernavn);

            const newUrl = window.location.pathname + '?' + params.toString();

            window.location.href = newUrl;
        });
    });



});

// Duplicate line functionality

document.addEventListener('click', function(e) {
    if (e.target.classList.contains('duplicate-line-btn') || e.target.closest('.duplicate-line-btn')) {
        const button = e.target.classList.contains('duplicate-line-btn') ? e.target : e.target.closest('.duplicate-line-btn');
        const sourceId = button.getAttribute('data-id');
        const kladdeId = document.querySelector('[name="kladde_id"]').value;

        if (!sourceId) {
            alert('No source_id found for this line');
            return;
        }

        console.log('Duplicating line with source_id:', sourceId, 'kladde_id:', kladdeId);

        // Create FormData to send via AJAX
        const formData = new FormData();
        formData.append('action', 'duplicate_line');
        formData.append('kladde_id', kladdeId);
        formData.append('source_id', sourceId);

        // Show loading indicator
        const originalHTML = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '⏳';

        // Send AJAX request to kassekladde.php itself
        fetch('kassekladde.php', {
            method: 'POST',
            body: formData
        })
        .then(response => {
            return response.text();
        })
        .then(text => {
            // Try to parse as JSON
            try {
                const data = JSON.parse(text);
                if (data.success) {
                    // Reload the page to show the duplicated line
                    window.location.reload();
                } else {
                    alert('Fejl: ' + (data.message || 'Ukendt fejl'));
                    button.disabled = false;
                    button.innerHTML = originalHTML;
                }
            } catch (e) {

                if (text.includes('<html') || text.includes('<!DOCTYPE')) {
					 window.location.reload();
                } else if (text.includes('Fatal error') || text.includes('Warning') || text.includes('Notice')) {
                    alert('PHP error detected: ' + text.substring(0, 200));
                } else {
                    alert('Invalid response from server: ' + text.substring(0, 200));
                }

                button.disabled = false;
                button.innerHTML = originalHTML;
            }
        })
        .catch(error => {
            console.error('Network error:', error);
            alert('Network error: ' + error.message);
            button.disabled = false;
            button.innerHTML = originalHTML;
        });
    }
});
// Delete line functionality
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('delete-line-btn') && !e.target.disabled) {
        const row = e.target.getAttribute('data-row');
        const bilagField = document.querySelector(`[name="bila${row}"]`);

        if (confirm('Are you sure you want to delete this line?')) {
            // Set bilag to '-' to mark for deletion
            bilagField.value = '-';

            // Submit the form
            document.getElementById('kassekladde').submit();
        }
    }
});


</script>




<?php


	########################

	// Rundvisning (spec §5.4, round 8 Nov 2026): a new or open journal gets the line fields, the clip of a saved line,
	// the balance, Gem and Bogfør; a posted one the account link, Tilbagefør and Kopier til ny. Steps whose target is
	// not visible are left out (includes/tutorial.php available()), so a hidden Moms column or a new journal skips them.
	$steps = array();
	$steps[] = array("selector" => 'input[name="bila1"]',
		"content" => findtekst('8780|Bilagsnummeret. Linjer med samme nummer er ét bilag. Skriv = for samme nummer som linjen over, eller - for at slette linjen.', $sprog_id));
	$steps[] = array("selector" => 'input[name="dato1"]',
		"content" => findtekst('8781|Bilagets dato. En ny linje får datoen fra linjen over eller dags dato, så ret den til bilagets dato.', $sprog_id));
	$steps[] = array("selector" => 'input[name="debe1"]',
		"content" => findtekst('8782|Beløbet går fra kontoen i Kredit til kontoen i Debet. Et køb betalt med kort: udgiften i Debet og banken i Kredit.', $sprog_id) . " "
			. findtekst('8764|Når du klikker i feltet, viser Saldi en liste, du kan vælge fra.', $sprog_id));
	$steps[] = array("selector" => 'select[name="dvat1"]',
		"content" => findtekst('8783|Momskoden hentes fra kontoen. Saldi beregner momsen, når kladden bogføres.', $sprog_id));
	$steps[] = array("selector" => 'input[name="fakt1"]',
		"content" => findtekst('8765|Skriv fakturanummeret. Når du klikker i feltet, viser Saldi de åbne poster.', $sprog_id));
	$steps[] = array("selector" => 'input[name="belo1"]',
		"content" => findtekst('8784|Skriv beløbet, som det står på bilaget. Med en almindelig momskode er det med moms, og Saldi trækker momsen ud.', $sprog_id));
	$steps[] = array("selector" => 'form#kassekladde td.clip-cell.clip-no-doc', "first" => true,
		"content" => findtekst('8785|Klik på clipsen for at sætte bilaget på linjen. Dokumentpuljen åbner, og har du ændringer, gemmer Saldi dem først.', $sprog_id));
	$steps[] = array("selector" => "#kk-balance-status",
		"content" => findtekst('8778|Differencen mellem debet og kredit på de gemte linjer.', $sprog_id) . " "
			. findtekst('8766|Den opdateres, når du gemmer.', $sprog_id));
	$steps[] = array("selector" => 'input[name="save"]',
		"content" => findtekst('8786|Gem gemmer linjerne i kladden. Intet står på kontiene endnu.', $sprog_id));
	$steps[] = array("selector" => 'input[name="doPost"]',
		"content" => findtekst('8767|Bogfør viser først en oversigt. Der bogføres ikke noget, før du klikker Bogfør igen.', $sprog_id));
	$steps[] = array("selector" => 'a.kk-card-link', "first" => true,
		"content" => findtekst('8787|Klik på et kontonummer for at åbne kontoen. En finanskonto viser posteringerne, en kunde eller leverandør viser kortet.', $sprog_id));
	$steps[] = array("selector" => 'a[href*="ompost="]', "first" => true,
		"content" => findtekst('2601|Klik her for at tilbageføre denne postering som en ompostering i en åben kassekladde', $sprog_id) . ".");
	$steps[] = array("selector" => "#kopier-button",
		"content" => findtekst('8768|Laver en ny, åben kladde med de samme linjer. Sæt flueben i Vend fortegn (tilbagefør) for at vende hele kladden.', $sprog_id));
	include(__DIR__ . "/../includes/tutorial.php");
	create_tutorial("kasseklad", $steps);


include("kassekladde_includes/drag-handle-ajax-call.php");
include("kassekladde_includes/unsavedWarning.php");


###############dropdown date select
print "<script>
document.addEventListener('DOMContentLoaded', function() {
	// OLD: const brugernavn = " . json_encode($brugernavn) . ";
	const brugerId = " . json_encode($bruger_id) . ";

	const kassekladdeInput = document.querySelector(
		// OLD: \"input[name='search[kass_\" + brugernavn + \"][transdate]']\"
		\"input[name='search[kass_\" + brugerId + \"][transdate]']\"
	);
	const forfaldsdateInput = document.querySelector(
		// OLD: \"input[name='search[kass_\" + brugernavn + \"][forfaldsdate]']\"
		\"input[name='search[kass_\" + brugerId + \"][forfaldsdate]']\"
	);

    // Function to initialize a single datepicker
    function initDatepicker(input) {
        if (!input) return;

        // Get existing value if any
        var existingValue = input.value.trim();
        var startDate = moment(); // Default to today

        // Parse existing value if it exists
        if (existingValue !== '') {
            var parsed = moment(existingValue, 'DD-MM-YYYY', true);
            if (parsed.isValid()) {
                startDate = parsed;
            }
        }

        // Initialize daterangepicker
        $(input).daterangepicker({
            singleDatePicker: true,
            showDropdowns: true,
            autoUpdateInput: false,
            autoApply: false,
            startDate: startDate,
            minYear: 1900,
            maxYear: parseInt(moment().format('YYYY'), 10) + 10,
            locale: {
                format: 'DD-MM-YYYY',
                cancelLabel: '".findtekst('2117|Ryd', $sprog_id)."',
                applyLabel: '".findtekst('913|Søg', $sprog_id)."',
                daysOfWeek: ['Sø', 'Ma', 'Ti', 'On', 'To', 'Fr', 'Lø'],
                monthNames: ['Januar', 'Februar', 'Marts', 'April', 'Maj', 'Juni',
                             'Juli', 'August', 'September', 'Oktober', 'November', 'December'],
                firstDay: 1
            }
        });

        // Set initial value if exists
        if (existingValue !== '') {
            $(input).val(existingValue);
        }

        // Show date in field immediately when date is selected from calendar
        $(input).on('show.daterangepicker', function(ev, picker) {
            // Update field when date changes in the picker
            picker.container.find('.calendar-table').off('click.updateField').on('click.updateField', 'td.available', function() {
                setTimeout(function() {
                    var selectedDate = picker.startDate.format('DD-MM-YYYY');
                    $(input).val(selectedDate);
                }, 10);
            });
        });

        // When user clicks \"Søg\" (Apply/Search) button - submit the form
        $(input).on('apply.daterangepicker', function(ev, picker) {
            var selectedDate = picker.startDate.format('DD-MM-YYYY');
            $(this).val(selectedDate);

            // Submit the form
            var form = $(this).closest('form');
            if (form.length > 0) {
                form.submit();
            }
        });

        // When user clicks \"Ryd\" (Clear/Cancel) button
        $(input).on('cancel.daterangepicker', function(ev, picker) {
            $(this).val('');

            // Submit form to clear the filter
            var form = $(this).closest('form');
            if (form.length > 0) {
                form.submit();
            }
        });
    }


    initDatepicker(kassekladdeInput);
	initDatepicker(forfaldsdateInput);


});
</script>";
?>

<!-- Add clip drag-and-drop JavaScript for linking documents between lines #20260513 -->

<style>
	/* Clip drag and drop styles */
	.clip-cell {
		/* transition: all 0.2s ease; Removed to prevent drag flicker */
		padding: 2px 4px;
		min-width: 28px;
		min-height: 28px;
	}
	.clip-cell span {
		pointer-events: auto;
		display: inline-block;
	}
	.clip-cell.drag-over {
		background-color: #d4edda !important;
		box-shadow: inset 0 0 8px rgba(40, 167, 69, 0.5);
		/* transform: scale(1.1); Removed to prevent drag flicker */
	}
	.clip-cell.drag-over-file {
		background-color: #cce5ff !important;
		box-shadow: inset 0 0 8px rgba(0, 123, 255, 0.5);
	}
	.clip-cell.drag-over-invalid {
		background-color: #f8d7da !important;
	}
	.clip-icon[draggable='true'] {
		cursor: grab !important;
	}
	.clip-icon[draggable='true']:active {
		cursor: grabbing !important;
	}
	.clip-icon.dragging {
		opacity: 0.5;
	}
	/* File upload overlay on clip cell */
	.clip-cell.drag-over-file .clip-icon {
		opacity: 0.4;
	}
	/* Upload progress indicator */
	.clip-cell.uploading {
		position: relative;
	}
	.clip-cell.uploading::after {
		content: '';
		position: absolute;
		top: 50%;
		left: 50%;
		width: 16px;
		height: 16px;
		margin: -8px 0 0 -8px;
		border: 2px solid #007bff;
		border-top-color: transparent;
		border-radius: 50%;
		animation: clip-spin 0.8s linear infinite;
	}
	@keyframes clip-spin {
		to { transform: rotate(360deg); }
	}
</style>

<script>
	// Clip drag and drop for linking documents between kassekladde lines
	const clipKladdeId = <?php echo json_encode($kladde_id); ?>;
	let clipDragSourceId = null;
	let clipDragSourceBilag = null;

	function clipDragStart(event, sourceId, sourceBilag) {
		console.log('clipDragStart called - sourceId:', sourceId, 'sourceBilag:', sourceBilag);
		clipDragSourceId = sourceId;
		clipDragSourceBilag = sourceBilag;

		// Use JSON in text/plain for reliability across platforms
		const dragData = JSON.stringify({
			sourceId: sourceId,
			sourceBilag: sourceBilag
		});
		console.log('clipDragStart - setting dragData:', dragData);
		event.dataTransfer.setData('text/plain', dragData);

		// Keep text/bilag just in case, but text/plain JSON is primary
		event.dataTransfer.setData('text/bilag', sourceBilag);
		// 'copy', not 'link': Wayland's drag and drop has no link action (only copy/move/ask), so Chrome on a
		// Wayland desktop cancelled every drop of a 'link' drag without a drop event
		event.dataTransfer.effectAllowed = 'copy';
		console.log('clipDragStart - dataTransfer set. text/plain:', event.dataTransfer.getData('text/plain'), 'text/bilag:', event.dataTransfer.getData('text/bilag'));

		// Add visual feedback
		event.target.classList.add('dragging');
		console.log('clipDragStart - added dragging class to:', event.target);

		// Add drag image
		const dragImage = event.target.cloneNode(true);
		dragImage.style.width = '30px';
		dragImage.style.height = '30px';
		document.body.appendChild(dragImage);
		event.dataTransfer.setDragImage(dragImage, 15, 15);
		setTimeout(() => dragImage.remove(), 0);
	}

	function clipDragOver(event) {
		event.preventDefault();

		// Find the clip cell
		const cell = event.target.closest('.clip-cell');
		if (cell) {
			const targetId = cell.dataset.sourceId;
			const targetBilag = cell.dataset.bilag;

			// Check if this is a file being dragged from the OS
			const hasFiles = event.dataTransfer.types.includes('Files');

			if (hasFiles) {
				// File drag from OS - always allow, show file-specific highlight
				event.dataTransfer.dropEffect = 'copy';
				cell.classList.add('drag-over-file');
				cell.classList.remove('drag-over', 'drag-over-invalid');
			} else {
				// Clip-to-clip drag (copy, see clipDragStart)
				event.dataTransfer.dropEffect = 'copy';
				console.log('clipDragOver - targetId:', targetId, 'targetBilag:', targetBilag, 'sourceId:', clipDragSourceId);
				// Don't allow dropping on itself
				if (targetId == clipDragSourceId) {
					cell.classList.add('drag-over-invalid');
					cell.classList.remove('drag-over', 'drag-over-file');
				} else {
					cell.classList.add('drag-over');
					cell.classList.remove('drag-over-invalid', 'drag-over-file');
				}
			}
		}
	}

	function clipDragLeave(event) {
		const cell = event.target.closest('.clip-cell');
		if (cell) {
			// Prevent firing when moving to a child element
			if (event.relatedTarget && cell.contains(event.relatedTarget)) {
				return;
			}
			console.log('clipDragLeave - leaving cell:', cell.dataset.sourceId);
			cell.classList.remove('drag-over', 'drag-over-invalid', 'drag-over-file');
		}
	}

	function clipDrop(event, targetSourceId, targetBilag) {
		console.log('clipDrop called - targetSourceId:', targetSourceId, 'targetBilag:', targetBilag);
		event.preventDefault();

		const cell = event.target.closest('.clip-cell');
		if (cell) {
			cell.classList.remove('drag-over', 'drag-over-invalid', 'drag-over-file');
		}

		// Check if files are being dropped from the OS file system
		if (event.dataTransfer.files && event.dataTransfer.files.length > 0) {
			console.log('clipDrop - FILE DROP detected, files:', event.dataTransfer.files.length);
			uploadFileToClip(event.dataTransfer.files[0], targetSourceId, targetBilag, cell);
			return;
		}

		let sourceId = null;
		let sourceBilag = null;

		// Try parsing JSON from text/plain
		try {
			const rawData = event.dataTransfer.getData('text/plain');
			console.log('clipDrop - rawData from text/plain:', rawData);

			if (rawData && rawData.startsWith('{')) {
				const data = JSON.parse(rawData);
				console.log('clipDrop - parsed JSON:', data);
				sourceId = data.sourceId;
				sourceBilag = data.sourceBilag;
			} else {
				// Fallback for simple ID if needed
				console.log('clipDrop - rawData is not JSON, treating as ID');
				sourceId = rawData;
			}
		} catch (e) {
			console.error('Drag drop parse error', e);
			sourceId = event.dataTransfer.getData('text/plain');
		}

		// Fallback to globals or text/bilag
		if (!sourceBilag) {
			console.log('clipDrop - sourceBilag missing, checking text/bilag');
			sourceBilag = event.dataTransfer.getData('text/bilag');
		}
		if (!sourceId) {
			console.log('clipDrop - sourceId missing, using global fallback:', clipDragSourceId);
			sourceId = clipDragSourceId;
		}
		if (!sourceBilag) {
			console.log('clipDrop - sourceBilag missing, using global fallback:', clipDragSourceBilag);
			sourceBilag = clipDragSourceBilag;
		}

		console.log('clipDrop FINAL - sourceId:', sourceId, 'sourceBilag:', sourceBilag);

		// Don't link to itself
		if (sourceId == targetSourceId) {
			console.log('clipDrop - cannot link to itself, returning');
			return;
		}

		// Confirm the action - show bilag numbers instead of line IDs
		console.log('clipDrop - showing confirm dialog for bilag', sourceBilag, 'to', targetBilag);
		if (!confirm('Link bilag fra bilag ' + sourceBilag + ' til bilag ' + targetBilag + '?')) {
			console.log('clipDrop - user cancelled');
			return;
		}

		// The new line at the bottom has no id until it is saved, so the save links the documents to it
		if (targetSourceId == 0) {
			clipSaveThenLink(sourceId, cell ? cell.dataset.row : '');
			return;
		}
		console.log('clipDrop - user confirmed, calling linkDocumentsBetweenLines');
		// Make AJAX call to link documents
		linkDocumentsBetweenLines(sourceId, targetSourceId, targetBilag);
	}

	// Saves the journal like the new line's own clip does (clipSaveThenPool); the save then links the
	// documents of line fromSourceId to the line it inserts from form row targetRow and shows the journal again
	function clipSaveThenLink(fromSourceId, targetRow) {
		const save = document.querySelector('input[name="save"]');
		if (!save || !save.form) return;
		for (const [name, value] of [['kkAfterSave', 'new'], ['kkLinkFrom', String(fromSourceId)], ['kkLinkRow', String(targetRow || '')]]) {
			let input = save.form.querySelector('input[name="' + name + '"]');
			if (!input) {
				input = document.createElement('input');
				input.type = 'hidden';
				input.name = name;
				save.form.appendChild(input);
			}
			input.value = value;
		}
		docChange = false;
		if (typeof save.form.requestSubmit === 'function') save.form.requestSubmit(save); else save.click();
	}

	// Shows a line's clip as having a document, without reloading the page: a reload of a journal
	// rendered by a save re-posts the form, and unsaved changes on the page would be lost
	function clipShowDocument(sourceId, kladdeId, bilag) {
		const clipCell = document.querySelector('.clip-cell[data-source-id="' + sourceId + '"]');
		if (!clipCell) return false;
		const img = clipCell.querySelector('img.clip-icon');
		if (img) {
			img.src = img.src.replace('clip.png', 'paper.png');
			img.style.cursor = 'grab';
		}
		const span = clipCell.querySelector('span');
		if (span && !span.draggable) {
			const docHref = '../includes/documents.php?source=kassekladde&sourceId=' + sourceId + '&kladde_id=' + kladdeId + '&bilag=' + encodeURIComponent(bilag);
			span.onclick = function() { openBilagTab(docHref); };
			span.draggable = true;
			span.addEventListener('dragstart', function(e) {
				clipDragStart(e, sourceId, bilag);
			});
		}
		clipCell.classList.remove('clip-no-doc');
		clipCell.classList.add('clip-has-doc');
		// As rendered for a line with a document: it cannot be deleted until the document is removed
		const deleteBtn = document.querySelector('.delete-line-btn[data-id="' + sourceId + '"]');
		if (deleteBtn) {
			deleteBtn.disabled = true;
			deleteBtn.title = 'Remove attached document first';
		}
		return true;
	}

	function linkDocumentsBetweenLines(fromSourceId, toSourceId, toBilag) {
	console.log('Linking:', fromSourceId, 'to', toSourceId);
		const formData = new FormData();
		formData.append('action', 'linkDocuments');
		formData.append('fromSourceId', fromSourceId);
		formData.append('toSourceId', toSourceId);
		formData.append('source', 'kassekladde');

		fetch('../includes/docsIncludes/linkDocumentsApi.php', {
			method: 'POST',
			body: formData
		})
		.then(response => response.json())
		.then(data => {
			if (data.success) {
				if (!clipShowDocument(toSourceId, clipKladdeId, toBilag || '')) {
					window.location.replace(window.location.pathname + '?kladde_id=' + encodeURIComponent(clipKladdeId));
				}
			} else {
				alert('Fejl: ' + (data.message || 'Kunne ikke linke bilag'));
			}
		})
		.catch(error => {
			console.error('Error linking documents:', error);
			alert('Fejl ved linking af bilag: ' + error.message);
		});
	}

	// Upload a file from OS drag-and-drop directly to a kassekladde line clip
	function uploadFileToClip(file, targetSourceId, targetBilag, cell) {
		console.log('uploadFileToClip - file:', file.name, 'size:', file.size, 'type:', file.type, 'targetSourceId:', targetSourceId, 'targetBilag:', targetBilag);

		// Validate file type
		const allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
		const allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
		const fileExt = file.name.split('.').pop().toLowerCase();

		if (!allowedTypes.includes(file.type) && !allowedExts.includes(fileExt)) {
			alert('Filtypen er ikke tilladt. Tilladte typer: PDF, JPG, PNG');
			return;
		}

		// Validate file size (max 100MB)
		if (file.size > 100 * 1024 * 1024) {
			alert('Filen er for stor. Maks. 100 MB.');
			return;
		}

		// Show uploading indicator on the cell
		if (cell) {
			cell.classList.add('uploading');
		}

		// Get kladde_id from the page context
		const pageKladdeId = clipKladdeId || '';

		if (!pageKladdeId) {
			alert('Fejl: Ingen aktiv kassekladde fundet.');
			if (cell) cell.classList.remove('uploading');
			return;
		}

		const formData = new FormData();
		formData.append('uploadedFile', file);
		formData.append('sourceId', targetSourceId);
		formData.append('kladde_id', pageKladdeId);
		formData.append('bilag', targetBilag || '');

		fetch('../includes/docsIncludes/uploadToClipApi.php', {
			method: 'POST',
			body: formData
		})
		.then(response => response.json())
		.then(data => {
			if (cell) cell.classList.remove('uploading');

			if (data.success) {
				console.log('uploadFileToClip - success:', data);
				// Update the clip cell DOM directly — no page reload of any kind.
				// Any reload (location.reload or href=href) on a POST-rendered page risks
				// replaying the form, which submits auto-balance pre-filled blank rows and
				// inserts them as real kassekladde entries.
				if (!clipShowDocument(data.sourceId, data.kladde_id, data.bilag || '')) {
					// Fallback: clip cell not in DOM (edge case) — use GET navigation
					window.location.replace(window.location.pathname + window.location.search);
				}
			} else {
				alert('Fejl ved upload: ' + (data.message || 'Ukendt fejl'));
			}
		})
		.catch(error => {
			if (cell) cell.classList.remove('uploading');
			console.error('Error uploading file to clip:', error);
			alert('Fejl ved upload af fil: ' + error.message);
		});
	}

	// Add dragend handler to clean up
	document.addEventListener('dragend', function(event) {
		if (event.target.classList) {
			event.target.classList.remove('dragging');
		}
		// Remove all drag-over classes
		document.querySelectorAll('.clip-cell').forEach(cell => {
			cell.classList.remove('drag-over', 'drag-over-invalid', 'drag-over-file');
		});

		// Delay cleanup to ensure drop handler has time to read the values
		setTimeout(() => {
			clipDragSourceId = null;
			clipDragSourceBilag = null;
		}, 100);
	});

	// Setup drag and drop event listeners programmatically (works better in Chrome than inline handlers)
	document.addEventListener('DOMContentLoaded', function() {
		// Use CAPTURING phase (third param = true) to intercept events BEFORE the <a> tag handles them
		document.addEventListener('dragover', function(e) {
			const cell = e.target.closest('.clip-cell');
			if (cell) {
				e.preventDefault(); // MUST be here for drop to work in Chrome
				e.stopPropagation();
				e.stopImmediatePropagation();
				clipDragOver(e);
				return false;
			} else if (e.dataTransfer && e.dataTransfer.types && e.dataTransfer.types.indexOf('Files') !== -1) {
				// Prevent default for file drags anywhere to avoid browser opening the file
				e.preventDefault();
			}
		}, true); // <-- CAPTURING phase

		document.addEventListener('drop', function(e) {
			const cell = e.target.closest('.clip-cell');
			if (cell) {
				e.preventDefault();
				e.stopPropagation();
				e.stopImmediatePropagation();
				const targetId = cell.dataset.sourceId;
				const targetBilag = cell.dataset.bilag;
				clipDrop(e, targetId, targetBilag);
				return false;
			} else {
				e.preventDefault();
			}
		}, true); // <-- CAPTURING phase

		document.addEventListener('dragleave', function(e) {
			const cell = e.target.closest('.clip-cell');
			if (cell) {
				clipDragLeave(e);
			}
		}, true); // <-- CAPTURING phase

		// Initialize account autocomplete after page is fully loaded
		if (typeof window.initAccountAutocomplete === 'function') {
			console.log('Calling initAccountAutocomplete from kassekladde.php');
			window.initAccountAutocomplete();
		}

		// Initialize datepicker on all date fields
		$('input[name^="dato"]').datepickerDa();
		// Initialize datepicker on Due Date fields
		$('input[name^="forf"]').datepickerDa();

		// VAT lookup for debit and credit account fields. The answer is for the momskode the field held when
		// it was asked: once the code has been set again (accountAutocomplete.js's own lookup, or "Fortryd"
		// after an invoice pick, which empties data-lookup-key) the answer is dropped
		function lookupVat(kontonr, vatField) {
			if (!kontonr || kontonr.trim() === '') {
				$(vatField).val('');
				return;
			}
			var askedKey = $(vatField).attr('data-lookup-key') || '';
			var askedVat = $(vatField).val();
			function answer(vat) {
				if (($(vatField).attr('data-lookup-key') || '') !== askedKey || $(vatField).val() !== askedVat) return;
				$(vatField).val(vat);
			}
			$.post('kassekladde.php', {
				action: 'lookup_vat',
				kontonr: kontonr.trim(),
				regnaar: '<?php echo $regnaar; ?>'
			}, function(data) {
				if (data && data.vat !== undefined) {
					answer(data.vat);
				} else {
					answer('');
				}
			}, 'json').fail(function() {
				answer('');
			});
		}

		// Attach change event to all debit fields
		$(document).on('change', 'input[name^="debe"]', function() {
			var name = $(this).attr('name');
			var rowNum = name.replace('debe', '');
			var dTypeVal = $('input[name="d_ty' + rowNum + '"]').val();
			if (!dTypeVal || dTypeVal === '' || dTypeVal === 'F') {
				lookupVat($(this).val(), 'select[name="dvat' + rowNum + '"], input[name="dvat' + rowNum + '"]');
			} else {
				$('select[name="dvat' + rowNum + '"], input[name="dvat' + rowNum + '"]').val('');
			}
		});

		// Attach change event to all credit fields
		$(document).on('change', 'input[name^="kred"]', function() {
			var name = $(this).attr('name');
			var rowNum = name.replace('kred', '');
			var kTypeVal = $('input[name="k_ty' + rowNum + '"]').val();
			if (!kTypeVal || kTypeVal === '' || kTypeVal === 'F') {
				lookupVat($(this).val(), 'select[name="kvat' + rowNum + '"], input[name="kvat' + rowNum + '"]');
			} else {
				$('select[name="kvat' + rowNum + '"], input[name="kvat' + rowNum + '"]').val('');
			}
		});

		// Also clear VAT when D/K type changes to D or K (debtor/creditor)
		$(document).on('change', 'input[name^="d_ty"]', function() {
			var name = $(this).attr('name');
			var rowNum = name.replace('d_ty', '');
			var dTypeVal = $(this).val();
			if (dTypeVal === 'D' || dTypeVal === 'K') {
				$('select[name="dvat' + rowNum + '"], input[name="dvat' + rowNum + '"]').val('');
			} else {
				var debet = $('input[name="debe' + rowNum + '"]').val();
				if (debet) lookupVat(debet, 'select[name="dvat' + rowNum + '"], input[name="dvat' + rowNum + '"]');
			}
		});

		$(document).on('change', 'input[name^="k_ty"]', function() {
			var name = $(this).attr('name');
			var rowNum = name.replace('k_ty', '');
			var kTypeVal = $(this).val();
			if (kTypeVal === 'D' || kTypeVal === 'K') {
				$('select[name="kvat' + rowNum + '"], input[name="kvat' + rowNum + '"]').val('');
			} else {
				var kredit = $('input[name="kred' + rowNum + '"]').val();
				if (kredit) lookupVat(kredit, 'select[name="kvat' + rowNum + '"], input[name="kvat' + rowNum + '"]');
			}
		});
	});
</script>

<?php
// 20260908 SZ SST-755: kassekladde had no unload/pagehide release at all. Re-read the lock
// fresh here (not the earlier $lockTidspkt) since $kladde_id can change later in this script
// (e.g. a newly created kladde) - the beacon must reference whatever is actually locked by the
// time the page finishes rendering.
// 20260923 SZ SST-755 (CodeRabbit): beacon now sends lockToken instead of tidspkt, reusing the
// same $sessionLockToken minted above (and re-stamping it here too, in case $kladde_id changed
// since then) - see the exit-link block earlier in this file for why.
$beaconKladdeId = (int)if_isset($kladde_id, 0);
$beaconLockToken = NULL;
if ($beaconKladdeId && !$udskriv) {
	$beaconRow = db_fetch_array(db_select("select tidspkt from kladdeliste where id=" . $beaconKladdeId . " and hvem='$brugernavn'", __FILE__ . " linje " . __LINE__));
	if ($beaconRow && $beaconRow['tidspkt'] !== '' && $beaconRow['tidspkt'] !== null) {
		$beaconLockToken = $sessionLockToken;
		refresh_lock_token('kladdeliste', $beaconKladdeId, $brugernavn, $beaconLockToken, $beaconRow['tidspkt']);
	}
}
if ($beaconLockToken) {
?>
<script>
let isSubmittingKassekladde = false;
// 20260908 SZ SST-755: a plain addEventListener("submit", ...) misses any form.submit() called
// directly from JS (kopierForm.submit(), document.getElementById('kassekladde').submit(), etc.
// further up this file) - per DOM spec, calling .submit() does NOT fire the submit event, only a
// real user-click/requestSubmit() does. That gap let normal in-page actions (delete line, copy to
// new) look like the user leaving, so the beforeunload beacon released the lock mid-edit. Catch
// both: a document-level listener for genuine submit events (also covers forms added after this
// script ran), and a prototype patch for direct .submit() calls that bypass the event entirely.
document.addEventListener("submit", function () { isSubmittingKassekladde = true; }, true);
(function () {
    var nativeFormSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        isSubmittingKassekladde = true;
        return nativeFormSubmit.apply(this, arguments);
    };
})();
function unlockKassekladdeBeacon(evtName) {
    if (!isSubmittingKassekladde && !window.kassekladdeUnlocked) {
        let data = new URLSearchParams();
        data.append("table", "kladdeliste");
        data.append("id", "<?php echo $beaconKladdeId; ?>");
        data.append("lockToken", "<?php echo htmlspecialchars($beaconLockToken, ENT_QUOTES); ?>");
        data.append("tidspkt", "<?php echo htmlspecialchars($beaconRow['tidspkt'], ENT_QUOTES); ?>");
        data.append("event", evtName);
        // sendBeacon() can return false (queue full/rejected) without sending anything - only
        // treat the lock as released, and skip the sync XHR fallback, once one of the two has
        // actually gone out (CodeRabbit).
        let queued = navigator.sendBeacon && navigator.sendBeacon("../includes/unlock_order.php", data);
        if (!queued) {
            let xhr = new XMLHttpRequest();
            xhr.open('POST', '../includes/unlock_order.php', false);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send(data.toString());
        }
        window.kassekladdeUnlocked = true;
    }
}
window.addEventListener("beforeunload", function() { unlockKassekladdeBeacon('beforeunload'); });
window.addEventListener("pagehide", function() { unlockKassekladdeBeacon('pagehide'); });
</script>
<?php
}
?>
