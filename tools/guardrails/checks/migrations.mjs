// tools/guardrails/checks/migrations.mjs - schema changes go through the update chain, in order.
//
// Rules (doc/ai/convention_database_changes.md, doc/ai/feedback_protected_update_files.md):
//   1. DDL and ensureTableAndColumns() calls live only in the update/install
//      files, including admin/opret.php and includes/opretfunc.php for a new
//      regnskab's initial schema until structure helper functions replace that setup.
//      Past mistakes: 5bc1a329, 76ff76b5 and 702c7aa3 created tables and
//      columns from includes that run on every request; #540 review.
//   2. includes/opdat_*.php (released versions) and includes/betweenUpdates2.php
//      (a backup) are not edited. Past mistakes: c97cb4c7, 5bc1a329, 064afcdc, d57c564e.
//   3. A new betweenUpdates.php entry is appended at the end, because updates
//      run top to bottom. Past mistakes: d57c564e, 96b64bc6, 323e8bf3, ef323006.
//
// A version cut legitimately moves betweenUpdates.php into an opdat file; mark
// it with an exception (lib/exceptions.mjs) on the first added line.
//
// History:
// 20261027 CL/LH Created.
// 20261102 CDX/NTR Allow initial-schema DDL in includes/opretfunc.php for new regnskaber.
// 20261102 CDX/NTR Document admin/opret.php alongside includes/opretfunc.php in the creation exception.
// 20261103 CL/LH Export COMMENT, so the door markers skip comment lines the same way.
// 20261124 CDX/NTR Allow structure builders in includes/structure alongside the existing update helpers.
// 20261125 CDX/NTR Permit the shared ensureTable implementation and check its callers as schema writes.
// 20261130 CDX/NTR Match multiline schema calls against file contents with changed-line attribution.
// 20261201 CDX/NTR Tokenize PHP comments and match complete schema calls, including changed arguments.

import { execFileSync } from "node:child_process";
import { splitLines } from "../lib/changeset.mjs";
import { phpCommand } from "./php-syntax.mjs";

const UPDATES = "includes/betweenUpdates.php";
const PROTECTED = /^includes\/(opdat_[^/]+|betweenUpdates2)\.php$/;
const SCHEMA_FILES = /^(includes\/(betweenUpdates|opdater|opretfunc|opdat_[^/]+)\.php|includes\/database\/ensureTable\.php$|includes\/(opdat_func|structure)\/|index\/install\.php|admin\/opret\.php|tests\/|tools\/)/;
const DDL = /\b(ALTER\s+TABLE|CREATE\s+(UNIQUE\s+)?INDEX|CREATE\s+TABLE|DROP\s+(TABLE|INDEX|COLUMN)|ADD\s+COLUMN|RENAME\s+COLUMN)\b|\b(ensureTableAndColumns|db_ensure_table)\s*\(|\bDB_ENSURE\s*::\s*ensure\s*\(/i;
const TEMPORARY = /CREATE\s+(TEMP|TEMPORARY)\s+TABLE/i;
/** A comment line in PHP, JavaScript or YAML. lib/station.mjs skips these for the door markers. */
export const COMMENT = /^\s*(\/\/|#|\*|\/\*)/;

const PHP_TOKENS = `
$tokens = [];
foreach (token_get_all(stream_get_contents(STDIN)) as $token) {
    $tokens[] = is_array($token) ? [token_name($token[0]), $token[1]] : ['', $token];
}
echo json_encode($tokens);
`;

/** Preserve offsets while masking PHP comments; keep SQL strings for DDL and executable syntax for call bounds. */
function phpSource(source, php) {
  const output = execFileSync(
    php[0],
    [...php.slice(1), "-r", PHP_TOKENS],
    { input: source, encoding: "utf8", maxBuffer: 1 << 26 },
  );
  const tokens = JSON.parse(output);
  const mask = (text) => text.replace(/[^\r\n]/g, " ");
  const comments = new Set(["T_COMMENT", "T_DOC_COMMENT", "T_INLINE_HTML"]);
  const strings = new Set(["T_CONSTANT_ENCAPSED_STRING", "T_ENCAPSED_AND_WHITESPACE", "T_START_HEREDOC", "T_END_HEREDOC"]);
  return {
    source: tokens.map(([kind, text]) => comments.has(kind) ? mask(text) : text).join(""),
    code: tokens.map(([kind, text]) => comments.has(kind) || strings.has(kind) || text === '"' || text === "`" ? mask(text) : text).join(""),
  };
}

/** Offset after the closing parenthesis of a helper call; strings and comments are already masked. */
function callEnd(code, opening) {
  let depth = 1;
  let end = opening + 1;
  for (; end < code.length && depth; end++) {
    if (code[end] === "(") depth++;
    if (code[end] === ")") depth--;
  }
  return end;
}

/** Index (1-based) of the first line after the header comment block, and of the first footer line. */
function bodyBounds(lines) {
  let start = 1;
  while (start <= lines.length && /^\s*(<\?php|\/\/.*|#.*)?\s*$/.test(lines[start - 1])) start++;
  let end = lines.length;
  while (end >= start && /^\s*(\?>|#+|)\s*$/.test(lines[end - 1])) end--;
  return { start, end };
}

export default {
  id: "migrations",
  summary: "DDL only in update/install paths (including new-regnskab creation), released opdat files untouched, betweenUpdates.php appended at the end",
  run(ctx) {
    const findings = [];
    let php = null;
    for (const file of ctx.files) {
      if (!file.path.endsWith(".php") || ctx.isVendored(file.path)) continue;

      if (PROTECTED.test(file.path)) {
        const first = [...file.added.keys()][0];
        findings.push({
          path: file.path,
          line: first,
          message:
            `${file.path} is a released update (or a backup) and is not edited. Put the change at the end of ${UPDATES}. ` +
            `A version cut is the one exception; mark it on this line (lib/exceptions.mjs).`,
        });
        continue;
      }

      if (!SCHEMA_FILES.test(file.path)) {
        php ??= phpCommand();
        const views = phpSource(ctx.readHead(file.path) ?? "", php);
        const lines = views.source.split("\n").map((text) => TEMPORARY.test(text) ? " ".repeat(text.length) : text);
        const source = lines.join("\n");
        const reported = new Set();
        for (const match of source.matchAll(new RegExp(DDL.source, "gi"))) {
          let end = match.index + match[0].length;
          if (match[0].endsWith("(")) {
            if (views.code[end - 1] !== "(") continue;
            end = callEnd(views.code, end - 1);
          }
          const first = source.slice(0, match.index).split("\n").length;
          const last = source.slice(0, end).split("\n").length;
          const line = [...file.added.keys()].find((changed) => changed >= first && changed <= last && lines[changed - 1].trim() !== "");
          if (line === undefined || reported.has(line)) continue;
          reported.add(line);
          findings.push({
            path: file.path,
            line,
            message:
              `schema change outside the update chain. Pages and includes must not create or alter tables at request time; ` +
              `add the change idempotently at the end of ${UPDATES} (doc/ai/convention_database_changes.md).`,
          });
        }
      }

      if (file.path === UPDATES && file.status === "M") {
        const lines = splitLines(ctx.readHead(UPDATES));
        const { start, end } = bodyBounds(lines);
        const sinceFork = ctx.addedSinceFork(UPDATES);
        let lastExisting = 0;
        for (let line = start; line <= end; line++) if (!file.added.has(line) && !sinceFork.has(line)) lastExisting = line;
        const early = [...file.added.keys()].filter((line) => line >= start && line < lastExisting && lines[line - 1].trim() !== "");
        if (early.length) {
          findings.push({
            path: UPDATES,
            line: early[0],
            message:
              `lines ${early[0]}-${early[early.length - 1]} are added above the existing entry ending on line ${lastExisting}. ` +
              `Updates run top to bottom, so append new entries at the end. If this must run before an existing entry, ` +
              `say which one in an exception on this line.`,
          });
        }
      }
    }
    return findings;
  },
};
