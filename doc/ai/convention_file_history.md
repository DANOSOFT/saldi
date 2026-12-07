---
name: convention_file_history
description: "How to append a new history line to a file's header history block"
metadata:
  node_type: memory
  type: project
  originSessionId: 2026-07-13-file-history-convention
---

File headers in this codebase follow a fixed layout: company ASCII banner → versioning line → LICENSE → copyright disclaimer → separator → history block. All of these are contiguous `//` comment lines — no blank or uncommented line breaks the sequence anywhere in that stack.

Empty separators anywhere in the header must themselves be comments, such as `//`. A physically empty or whitespace-only line is not allowed between the opening PHP tag and the end of the header, including between banner, license, copyright and history sections. Empty lines inside an existing `/* ... */` license block are already commented. A blank line after the completed header may separate it from code or a function's PHPDoc. Apply this to the entire header of files being changed; leave untouched files alone.

New history entries are appended at the **bottom** of the existing history block (most recent last), immediately following the last existing history line, in this format:

```
// YYYYMMDD <Tag> <description>
```

- `<Tag>` is just initials (e.g. `PHR`) when no AI helper was involved.
- `<Tag>` is `<AIHelper>/<Initials>` (e.g. `CL/PHR`, `CDX/PHR`) when an AI helper assisted with the change.
- Fixed AI helper vocabulary: `CL` = Claude, `CDX` = Codex. Do not invent other abbreviations without updating this file.

**Date order:** Keep history entries in ascending `YYYYMMDD` order, oldest first; entries on the same day retain their relative order. During a merge or restoration, insert each entry at its date's position rather than appending an older entry below newer dates. Move each entry together with its continuation lines, preserving their wording.

**Future direction (2026-11-04):** Management has discussed relying on Git history instead of these manual blocks. That has not replaced the current convention: keep the blocks while the repository and guardrails require them.

Continuation lines start with `//` followed by spaces padding out to the column where the description text starts on the first line, so wrapped text visually aligns. Do not wrap based on line length — a continuation line is only used to start a new sentence (i.e. break after sentence-ending punctuation `.`, `!`, `?`), not because a line runs long:

```
// 20260713 CL/PHR Added invoice history convention support to the header history block.
//                 Also updated related tests.
```

**Why:** Lets the team (and future AI sessions) tell at a glance which changes were AI-assisted and by which tool, without disturbing the existing header layout or legacy history lines.

**Comment and formatting edits (user instructions, 2026-11-16 and 2026-11-24):** Changes limited to PHP comments, indentation, spacing between PHP tokens, or blank separator lines require no history entry or header date/copyright update. This includes adding, removing, or changing line comments, block comments and PHPDoc. String contents (including SQL and heredocs) and inline HTML remain significant. Header layout and history-entry validation still apply: changed continuations must align with their entry and start a new sentence, even when only comments or indentation changed.

The exemption preserves recorded header metadata: retain each existing dated entry's date and tag, including multiple entries with the same date/tag, while allowing description corrections. Keep the header date line and copyright line; dates and ending years may advance, and the copyright starting year stays the same. Comment and formatting edits retain the path and version value on the dated header line; a legacy version label may normalize to `ver`. A changed copyright line must name `Danosoft ApS`. Untouched legacy dates and copyright lines need no maintenance for comment or formatting edits.

The guardrails require history/header maintenance and the current application version when either revision contains a Unicode replacement character (`U+FFFD`). UTF-8 decoding can collapse distinct LATIN9 bytes into that character, so token equality cannot prove that behavior stayed unchanged.

**How to apply:** Only applies to new history lines going forward — do not reformat existing legacy history lines (which use inconsistent separators like `-`, `_`, or none). When Claude or Codex makes a change beyond comments and formatting in a file that has this header structure, append one history line (with continuation lines if needed) using the current date, the appropriate `<AIHelper>/<Initials>` tag, and a short description of the change.

**Header maintenance (user instruction, 2026-09-16):** When changing a file beyond comments and formatting, also update the revision date in the header line containing its path/name to the date of the change, preserving the file's date format. Set the copyright company to `Danosoft ApS` and update the ending year to the current year (2026 for changes made in 2026), retaining any existing starting year. Do not change other license text as part of this maintenance. Apply this to files being changed, not as a repository-wide cleanup. For the release/patch number on that same line, see the versioning-line rule below (updated 2026-09-25, superseding the earlier "do not change" instruction).

**Versioning line convention (user instruction, 2026-09-25):** The header line containing the file's path/name also carries a version marker in the form `ver #.#.#` (some legacy files instead say `lap #.#.#` or `patch #.#.#` — treat those as the same field; don't rename them on an otherwise-untouched file, but if you're already touching that line for another reason, normalize the label to `ver`). When a change to the file is a **behavior or logic change** (i.e. it alters what the code does — logic, control flow, computed results, query/data behavior — not a pure formatting, comment, whitespace, or doc-only edit), update that version marker to `ver <version>`, where `<version>` is copied verbatim from `$version` in `includes/version.php` at the time of the edit.

- Always mirror the current `$version` string as-is (e.g. `5.0.0`). Never invent or increment a number ahead of it, and never bump `includes/version.php` itself as a side effect of an ordinary file edit — per [Database changes routing](convention_database_changes.md), `$version` only changes on an explicit version cut. This means several unrelated behavior changes made between release cuts will legitimately share the same `ver` line until the next cut — that's expected, not a bug.
- Some legacy versioning lines carry a trailing letter suffix (e.g. `lap 2.0.0k`) or otherwise don't match `includes/version.php`'s plain `#.#.#` format — that suffix is legacy per-file revision tracking, not something `$version` has. On a qualifying behavior/logic change, replace the whole marker with the plain current `$version` (dropping the legacy suffix), e.g. `lap 2.0.0k` → `ver 5.0.0`.
- A change that is not a behavior/logic change (formatting, comments, whitespace, doc-only) does not touch the version marker, even if a history line is still appended for it.
- This only applies to files that already have this versioning line in their header stack; do not add the line to files that lack it.

**Bootstrapping `<Initials>` in a new working copy (user instruction, 2026-09-22; `whoami` step added 2026-10-22):** `<Initials>` is personal to the user and machine, not part of this repo — it belongs in that user's local AI memory, not in any committed file. Before writing a history line, if the assistant does not already have the user's initials for this project recorded in local memory:

1. Run `whoami`. If the login name is a plausible 2-4 letter token, use it (uppercased) as the initials.
2. Otherwise look at the current working directory's folder name. If it is 2-4 letters, use it (uppercased) as the initials.
3. Only if neither step produced a candidate, ask the user directly what initials they want recorded in history for this project.
4. Save the resulting initials to local memory (not to a repo file) so future sessions in this working copy don't need to ask again.

**Enforced by:** `tools/guardrails` check `file-history` (no uncommented blank lines anywhere in an edited PHP header; a history line exists for changes beyond comments and formatting, is well-formed and sits below older entries; the header date and copyright moved along). The `ver` marker is checked by `file-version`: when a PHP file's code changes (not only comments or whitespace), its header marker must match `$version` in `includes/version.php`.
