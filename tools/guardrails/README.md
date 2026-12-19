# tools/guardrails

Checks for the mistakes reviewers kept correcting by hand. Each one fails with
the file, the line and what to do instead. The [rules and enforcement](#rules-and-enforcement)
catalog below lists the checks and review requirements; project conventions and
feedback are indexed in [doc/ai/MEMORY.md](../../doc/ai/MEMORY.md).

```bash
node tools/guardrails/check.mjs                      # your working tree against origin/master
node tools/guardrails/check.mjs --base origin/hml/shopify
node tools/guardrails/check.mjs --only php-syntax,js-syntax
node tools/guardrails/check.mjs --list
gh pr view 123 --json body -q .body | node tools/guardrails/check.mjs --pr-body -
node tools/guardrails/check.mjs --station                 # station, reviewer and proof for this change
gh pr view 123 --json body -q .body | node tools/guardrails/check.mjs --pr-body - --base origin/master   # with the UI recording check
```

CI runs the same command (`.github/workflows/guardrails.yml`). Only what the
change adds is judged, so legacy code that breaks a rule does not fail anyone
until they touch it.

`php-syntax` needs PHP 8.2 on `PATH`, or Docker (it then runs `php:8.2-cli`;
override with `GUARDRAILS_PHP_IMAGE`).

## The door map and `--station`

`lib/doors.mjs` is the one home for the door map: the one-way rows (a revert
does not take back what they leave behind: ledger rows, an issued number, a
schema or data step, money, a mail or shop update, deleted data, data shown to
the wrong tenant), the care rows, and the gate paths, each with its path
patterns, code markers, reviewer and minimum proof. The map is a floor: no
match means "no detected one-way match", never "two-way".

`--station` routes the change by it and never fails:

```bash
node tools/guardrails/check.mjs --station                         # working tree vs origin/master
node tools/guardrails/check.mjs --station --base origin/hml/shopify
node tools/guardrails/check.mjs --station --base 527579cc^ --head 527579cc
printf '%s\n' finans/kassekladde.php | node tools/guardrails/check.mjs --station --json --paths -
```

It prints the station, the party, the human at the pass, the taster tier, the
minimum proof, and every row, marker and gate path that matched. The first
path rule that matches owns the change (one-way row, Fællesgryden's care row,
gate path, anything else); every match adds its proof and its tier.
A removed line is read in the file it was removed from, as the door
cross-check in `--pr-body` reads it, and its hit is marked `removed`; the
`secrets` row, which the cross-check leaves out, reads added lines only.
Each proof names the end-to-end run it asks for (`e2e`, strictest first: `pr`,
`pr-or-flow`, `flow`, `where-available`, `none`; the row fields in
`lib/doors.mjs` say what each means).
`--json` prints one `saldi.station.v1` object and nothing else, exit 0, or a
`{"schema", "error"}` object and exit 2 when it cannot route (a bad argument, an
unknown ref, a map that does not load, or no change between `--base` and
`--head`, as for two unrelated histories). A flag followed by another flag has
no value (`--base --json` is a bad argument); give a value that starts with
`--` as `--base=--value`. A plate that no match gives a tier (a care row whose
tier is null, alone) takes its station's own tier. `--paths` reads
candidate paths, one per line, instead of a diff, so markers do not count.
Each is matched as the repository path it names (`./finans/bogfor.php` is
`finans/bogfor.php`, and a space inside a name is the name's own); a path that
leaves the repository is refused. A file named by `--paths`, `--pr-body` or
`--pr-edits` is read from the directory `check.mjs` was started in.
Run the rules of the branch you are judged against, not your own: a change
must not loosen the map it is routed by.

`--station` and the door cross-check in `--pr-body` read PHP files with PHP's
own tokenizer (`lib/php.mjs`: `token_get_all` through the same PHP 8.2 on
`PATH`, or Docker, as `php-syntax`; one PHP process for the whole change).
Where PHP cannot run, every line of a PHP file that names a password counts,
references too, no PHP comment is passed over, and the report says why.
A piece of PHP outside HTML's data state (in a tag or an attribute, a comment,
the text of a raw text element such as `style`, `textarea` or `title`, or a
script's start tag or code) leaves HTML's state after it unknown, because what
it prints may finish a delimiter (`lib/doors.mjs` `htmlCodes`). From that piece
on, every line of the block that names a password counts, references too. In
HTML's data state a piece of PHP is text, and the inline HTML around it is also
read as JavaScript, so a script PHP itself opens is still read. A piece of PHP
inside an identifier or a string (`getPass<?php ?>word`, `'a<?= $x ?>b'`), or
in the middle of a password name, leaves the state unknown too, and a line names
a password where its text with its pieces of PHP taken out does. A piece of
PHP that a name's text touches on either side (`getPass<?= 'word' ?>`,
`get<?= $x ?>`, `name="row<?= $i ?>"`) leaves that name unresolved, whatever
the text holds (any character an identifier holds, or an escape's): what the
piece prints is never read, its lines count as naming a password, and the state
is unknown from there (`lib/doors.mjs` `edgeNames`). A piece with a space, a
quote, markup or an operator beside it is text, as before.

A changed line is read on over the unchanged lines below it, through the end of
the declaration or the statement it opens (`lib/changeset.mjs`
`addedWithContext` hands them to `--station` and to the door cross-check), and a
hit is the changed line's. An entry marked `cut`, or a gap in the line numbers,
is not the end of the file: a value still open there counts.

The changed paths are git's own, read exactly: the list comes NUL-separated
(`git diff --name-only -z`), and a diff header git quotes (a name with a quote,
a backslash, a tab or another control character) is unquoted the way git quoted
it (`lib/changeset.mjs` `headerPath`). A file whose header cannot be read is
never routed under a guessed path: it is read whole under the path git lists,
every line as changed, so a marker anywhere in it counts, and the output says so.

## The door in the PR description

`--pr-body` also reads the `## Merge Danger` section: `Door:` is `one-way` or
`two-way` (alone, or followed by a space and why), and `After merge:` is `none`
or each step and who takes it. When the base exists, a `two-way` door is held
against the change, and each file a one-way row claims (by path, or by a marker
on a changed line that is not a comment; a removed line is read in the file it
was removed from) is a finding. Care rows never fail, and `one-way` always
passes. CI's description job checks out the PR's history and passes its base
and head; a sync PR passes `--text-only`, and in CI a cross-check that cannot
run is itself a finding. Judge a past PR the same way:

```bash
gh pr view 884 --json body -q .body | node tools/guardrails/check.mjs --pr-body - --base cce4a13a^ --head cce4a13a
```

CI judges the description with the base revision's `tools/guardrails` (the
checker, the door map and `REVIEWERS`), unpacked from the base commit and run
against the PR's checkout, so a PR that loosens the map or the check is held to
the rules it goes into. `check.mjs` judges the repository it runs in, not the
one it lives in. Until the base has a door map (`lib/doors.mjs`), the PR's own
checker runs, and the job log says so.

What that defends against, and what it does not: the base revision's checker
keeps a PR from loosening the door map, the checker or the reviewer list it is
judged by. It does not keep a PR from editing the workflow itself. GitHub runs
a `pull_request` workflow from the PR's merge ref, with the PR's own workflow
edits, so a PR can change `.github/workflows/guardrails.yml` to skip the job
or to run its own checker,
and the PR that introduces the door check is judged by its own checker (the
bootstrap above). That is why a change under `.github/` or `tools/guardrails/`
is a gate path: `--station` sends it to Gartneren (or adds Gartneren's proof
where a one-way or care row owns the change), with Nicolai, the gate's
reviewer, at the pass, and that person reads every workflow file the PR
changes. A required workflow that the base branch owns
(a repository ruleset), which a PR cannot edit, is a possible follow-up, with
risks of its own: it reads untrusted PR content, so its permissions and
secrets need care, and a mistake in it blocks every PR.

The changed lines are read whatever the change's own `.gitattributes` say:
every diff runs with `--text --no-textconv --no-ext-diff`, so marking a file
`binary`, `-diff` or giving it a text conversion driver hides none of its
lines, and a file whose content changed but whose diff still shows no line is
read whole, every line as changed.

A wrong finding is let through by the reviewer with a visible line in the
Merge Danger section that names the commit they approved (the PR's head when
they looked) and, in its reason, the file or the row:

```text
guardrails-allow pr-body until 2026-12-31 by NTR at 1a2b3c4d5e6f: debitor/betalinger.php removes a broken menu option
```

A line that names the file lets all of that file's rows through; one that names
a row (`payments`, `posting`, ...) lets only that row through, so a file that
another row also claims still fails on that row. A name counts whole:
`bogfor.php` does not name `finans/bogfor.php`, and `debitor/payments/` does not
name the `payments` row.

A body edit dismisses no approval, so the line alone proves nothing. It counts
only when the description's edit history shows that a reviewer in `REVIEWERS`
(`lib/doors.mjs`) put it into the active Merge Danger section (a reviewer's line
elsewhere that the author moves there is the author's), signed with their own
initials, on a PR they did not author. CI saves the history with `gh api
graphql` (the query is in `.github/workflows/guardrails.yml`) and passes it as
`--pr-edits`; without it, or when the history cannot tell who added the line,
the exception does not count and the finding says why. If the author edits the
line afterwards, it is theirs again.

The line also counts only while the file is as it was at the commit it names
(`git diff <sha> <head> -- <file>` shows no change). A later push that changes
the file brings the finding back, and the message asks for a new line at the
PR's current head. A line without `at <sha>`, or with a commit this checkout's
history does not hold (after a force-push), does not count.

## When a finding is wrong

Put an exception on the offending line, or the line above it:

```php
// guardrails-allow migrations until 2026-12-31 by NTR: must run before the shop sync block below
```

It names the check, an expiry date, the initials of the person who approved it
and the reason. It stops working after the expiry date. Exceptions are for the
odd case; a check that needs them often is wrong and should be fixed instead.

When a reviewer explicitly waives a PR's screen recording, record that decision
as a visible line under `## Screen recording`, using the same exception format:

```text
guardrails-allow pr-recording until 2026-12-31 by NTR: reviewer explicitly waived the recording for this PR
```

The reviewer validates the named approver and reason. An expired or incomplete
waiver fails the recording check; a waiver inside an HTML comment does not count.
Use `Ingen UI-ændring` only when the change has no UI effect.

## Proving a check

A check must fail on a real past mistake. Judge any commit against its parent:

```bash
node tools/guardrails/check.mjs --base 6fad671b^ --head 6fad671b --only js-syntax
```

The commits each check was proven on are named at the top of its file in
`checks/`.

`file-version` uses PHP tokenization without executing the source. It ignores code
comments and formatting, while changes to string contents count as behavior. It
requires PHP on `PATH`, as provided by the guardrails CI job. `file-history` also
rejects history entries inserted after a leading PHPDoc instead of in the header.
`file-history` also ignores comment-only and formatting-only changes when requiring a history entry or header date/copyright update. It ignores PHP comments and whitespace when comparing tokens, while preserving string contents (including SQL and heredocs) and inline HTML. History-entry validation and continuation alignment still run, including when only comments or indentation changed.

The exemption retains existing dated entries (date/tag and duplicate counts), the header date line, and the copyright line. Descriptions may be corrected; header dates and copyright ending years cannot move backward, and the starting year is retained. Comment and formatting edits retain the dated header's path and version value, allowing legacy version labels to normalize to `ver`. A changed copyright line must name `Danosoft ApS`; untouched legacy metadata needs no update.

Both token comparisons require maintenance when either decoded revision contains `U+FFFD`: distinct LATIN9 source bytes can become the same Unicode replacement character before comparison. Such edits require history/header maintenance and the current application version.

An edited PHP header must have no uncommented blank lines anywhere from the
opening tag through its last comment. Use comment-only separators such as `//`.
Empty lines inside a block comment are already commented; blank separation
between the completed header and code or function PHPDoc remains allowed.
`include-paths` finds include and require statements with the same tokenizer, so
one in a comment, a string or an inline `<script>` is not judged.

Run the guardrail regression tests with `node --test tools/guardrails/tests/*.test.mjs`;
the guardrails workflow runs the same tests before checking a pull request.

`migrations` uses the same PHP command as `php-syntax` to tokenize source without
executing it. It masks complete PHP comments while retaining SQL strings, and
attributes helper calls to their full argument span so argument-only changes are
checked too.

The `whitespace` check allows blank separator lines, including spaces or tabs used
to indent new lines. Existing blank-line indentation may change alongside content
edits in the same diff hunk. Hunks that only rewrite trailing whitespace on
existing lines, including blank-line indentation, are rejected so trim-on-save
cannot create unrelated churn throughout a file. Trailing spaces/tabs after code
or comments and file mode changes are also rejected. Keep useful blank lines
between sections of code.

## Rules and enforcement

| Rule | Enforced by | More |
|---|---|---|
| Every PHP file a change touches parses under PHP 8.2 (production's version) | guardrails `php-syntax` | |
| JavaScript a change touches still parses, including JS inside PHP (heredocs, `<script>` blocks) | guardrails `js-syntax` | |
| `importfiler/tekster.csv` rows are `id<TAB>Dansk<TAB>English<TAB>Norsk`: numeric unique id, no CSV quoting, no empty language | guardrails `tekster` | |
| No new numeric ids in `importfiler/tekster.csv`: a new text takes a descriptive key in `importfiler/tekster_keyed.tsv` | guardrails `tekster` | [convention_findtekst_keys](../../doc/ai/convention_findtekst_keys.md) |
| `importfiler/tekster_keyed.tsv` rows are `tekst_key<TAB>Dansk<TAB>English<TAB>Norsk`: valid unique sorted key, no TSV quoting, no empty language | guardrails `tekster` | [convention_findtekst_keys](../../doc/ai/convention_findtekst_keys.md) |
| `importfiler/egne_tekster_keyed.tsv` uses the same validated format and overrides matching standard keys; a new overlap purges the cached standard text with `deleteStaleTekst()`, while absent keys fall through | guardrails `tekster` | [convention_findtekst_keys](../../doc/ai/convention_findtekst_keys.md) |
| New wording for an existing text id or key: use a new descriptive key, or purge the cached rows with `deleteStaleTekst()` at the end of `includes/betweenUpdates.php` | guardrails `tekster` | `includes/opdat_func/deleteStaleTekst.php` |
| `findtekst('NNNN\|fallback')`: the fallback is id NNNN's text in one of the languages | guardrails `tekster` | |
| `findtekst('descriptive.key\|fallback')`: the key exists in a keyed TSV and the fallback matches the effective custom-or-standard row | guardrails `tekster` | [convention_findtekst_keys](../../doc/ai/convention_findtekst_keys.md) |
| Schema changes (DDL, `ensureTableAndColumns()`, `db_ensure_table()`) go at the end of `includes/betweenUpdates.php`; reusable structure builders live in `includes/structure/`; `admin/opret.php` and `includes/opretfunc.php` may define the initial schema when creating a new regnskab | guardrails `migrations` | [convention_database_changes](../../doc/ai/convention_database_changes.md), [schema helper usage](../../doc/database-schema.md) |
| `includes/opdat_*.php` and `includes/betweenUpdates2.php` are not edited, except in a version cut | guardrails `migrations` | [feedback_protected_update_files](../../doc/ai/feedback_protected_update_files.md) |
| A new test lives where CI runs it: a `phpunit.xml` suite or `e2e/` | guardrails `test-discovery` | [tests/README.md](../../tests/README.md) |
| An edited PHP header has no uncommented blank lines; changes beyond comments and formatting require history below older entries and updated header date/copyright | guardrails `file-history` | [convention_file_history](../../doc/ai/convention_file_history.md) |
| New blank separators may contain indentation; no incidental whitespace-only rewrites, trailing whitespace after content, or file mode changes | guardrails `whitespace` | [feedback_whitespace_and_indentation](../../doc/ai/feedback_whitespace_and_indentation.md) |
| Role editor follows the user's chosen blues from the selected settings navigation and role row: accent blue column heading, the same pale blue module headings, uniform content including group actions/help; no zebra or selected-cell fill | review; navigation selection/accent tokens and one group-owned content background | `css/usersRoles.css` |
| Keep simple function calls on one line; when a call needs wrapping, put every argument on its own line | review | |
| Put each PHP statement on its own line. A chained assignment such as `$a = $b = array();` is one statement. | guardrails `php-statements` | [convention_curly_braces](../../doc/ai/convention_curly_braces.md) |
| The PR description says what changed and how it was verified | guardrails `pr-body` | [feedback_pre_pr_test_report](../../doc/ai/feedback_pre_pr_test_report.md) |
| The PR description has a `## Merge Danger` section with `Door:` (exactly `one-way` or `two-way`, then optionally a space and why) and `After merge:` (`none`, or each step and who takes it) | guardrails `pr-body` | [lib/doors.mjs](lib/doors.mjs) |
| A `Door: two-way` PR touches no one-way path or marker of the door map; care rows never fail, and CI judges the door against the PR's base and head with the base revision's checker and map | guardrails `pr-body` | [lib/doors.mjs](lib/doors.mjs) |
| A wrong door finding is let through only by a `guardrails-allow pr-body until YYYY-MM-DD by <INITIALS> at <sha>: <file or row> <why>` line that the description's edit history shows a reviewer put into Merge Danger, signed with their own initials, on a PR they did not author; it covers the rows it names, while the file is unchanged since `<sha>` | guardrails `pr-body` (CI reads the edit history) | [The door in the PR description](#the-door-in-the-pr-description) |
| The door map names each change's station, human at the pass, taster tier and minimum proof, by the first path rule that matches | `check.mjs --station` (prints, never fails) | [The door map and `--station`](#the-door-map-and---station) |
| A door-map marker reads quotes the way the file's language does and runs in linear time on a long line | guardrails tests (`tools/guardrails/tests/station.test.mjs` and `doors-*.test.mjs`, in CI) | [lib/doors.mjs](lib/doors.mjs) |
| A PR that changes what users see (styles, scripts, markup, texts, PHP that writes markup) has a screen recording of it working in its description, or the line `Ingen UI-ændring: <why>` | guardrails `pr-recording` | |
| Header-history continuations start a new sentence and align with the description after the date/tag | guardrails `file-history` | [convention_file_history](../../doc/ai/convention_file_history.md) |
| Bump `ver` on the header line for a behaviour change, not for formatting | guardrails `file-version` | [convention_file_history](../../doc/ai/convention_file_history.md) |
| An `include`/`require` a change writes is anchored on `__DIR__` (`__DIR__ . '/../includes/connect.php'`), not a bare relative path; moving or re-indenting a legacy one is not writing it | guardrails `include-paths` | [convention_include_paths](../../doc/ai/convention_include_paths.md) |
| Cast or escape every outside value in SQL; HTML/JS output escaped (`jsString()`); `returside` through `nav_sanitize_returside()` | review, CodeRabbit | [convention_sql_escaping](../../doc/ai/convention_sql_escaping.md) |
| SQL runs on Postgres, MySQL and MariaDB; `information_schema` queries filter on the tenant's schema | review, CodeRabbit | CI only runs Postgres |
| A fix reaches every copy of the code it fixes (grid copies, the several save paths) | review | |
| Shared runtime files use a trusted shared group and parent directories; migrate foreign-owned files as an administrator, never grant access to all users | PHPUnit `SharedFileTest` | [runtime permissions](../../doc/runtime-permissions.md) |
| Shared-runtime diagnostics go to the server log without invoking request error handlers; a fallback write must not abort journal deletion | PHPUnit `SharedFileTest` | [runtime permissions](../../doc/runtime-permissions.md) |
| A symlinked migration root must target private application storage; refuse world-writable or sticky targets before changing their ownership or permissions | PHPUnit `SharedFileTest` | [runtime permissions](../../doc/runtime-permissions.md) |
| Budget saves require both posted counts (`kontoantal`, `maanedantal`) before any includes or database writes. The grid posts as one `budget_grid` field, so a long chart of accounts stays under PHP's `max_input_vars` (1000); a grid post that lost its Gem to that limit is refused the same way | PHPUnit `BudgetSubmissionTest`, `BudgetManyAccountsSaveTest`; e2e `budget-many-accounts.spec.mjs` | |
| No PHP file calls `phpinfo()`: the whole tree is served, and the page shows the server's environment and configuration to whoever opens it | PHPUnit `PhpinfoExposureTest` | |
| Every delete of a debtor or creditor (`adresser`) asks `account_has_entries()` before the delete and its cleanup, so open posts and orders keep their owner; hiding Slet is not enough | PHPUnit `AccountDeletePathsTest`, `AccountDeleteKeepsEntriesTest` | `includes/stdFunc/accountHasEntries.php` |
| A creditor card's form (kreditor/kreditorkort.php, includes/kreditorkort.php) and the Sager customer card's (sager/kunder.php, saved by debitor/debkort_save.php) carry the version of the rows its fields were drawn from (`account_card_version_field($accountCard)`, never read again for the field), so a form drawn before a colleague's save cannot put the old values back. The field comes before any field the form repeats per row, as PHP keeps only the first `max_input_vars` (1000) fields of a post, and a Gem of an existing card without a version is refused. Its Gem compares and writes between `account_card_begin_save()`, whose transaction locks the account row before anything is read, and `account_card_end_save()` on every way out; the save opens no transaction of its own. A column a card's update writes goes in `account_card_columns()`. The debtor card (debitor/debitorkort.php) refuses a stale Gem with MB-82's `recordHash` (`debitorkortSaveIsStale()`, `debitor/debitorkortIncludes/staleSave.php`) instead: one of the two checks per card, never both | PHPUnit `AccountCardStaleSaveTest`, `AccountCardColumnsTest` (the Sager and creditor cards); the debtor card's MB-82 check `DebitorkortStaleSaveTest`, `DebitorkortStaleSaveWiringTest` | `includes/stdFunc/accountCardVersion.php` |
| A form that saves the positions of an order's lines (debitor/ordre.php, kreditor/ordre.php, finans/ordre.php, debitor/ret_genfakt.php) prints `order_lines_drawn()` before the lines, and its save locks the order row first in the transaction, then calls `order_lines_added_since()`, `order_line_new_position()` and `order_lines_keep_added_apart()`, so a form drawn before a colleague's save cannot give its line a position a line already has. A position the helper picks stays within the posnr column, which is smallint in regnskaber from Saldi's first versions | PHPUnit `OrderLinePositionPathsTest`, `OrderLinePositionsRaceTest` | `includes/stdFunc/orderLinePositions.php` |
| Mail through the regnskab's SMTP settings (stamdata, `adresser` art 'S'): a server in `felt_1` gets the login in `felt_2`/`felt_3`, `felt_4`'s encryption and the stamdata e-mail as sender; empty `felt_1` or `localhost` is Saldi's own relay, anonymous and without `felt_4`. A sender a change adds or rewrites calls `stamdata_smtp()` instead of its own copy of that block | shared `stamdata_smtp()`; PHPUnit `stamdataSmtp`, `PasswordRecoveryMailTest` | `includes/stdFunc/stamdataSmtp.php` |
| Ledger, posting and migration changes get Nicolai's review | review | |
| CodeRabbit findings are answered before a human is asked to review | review | |
| Braces on multi-line bodies; `@var` provenance blocks; controller/view split; PHPDoc shapes; keep `<?= 'text' ?>` tags | review | [doc/ai/MEMORY.md](../../doc/ai/MEMORY.md) |
