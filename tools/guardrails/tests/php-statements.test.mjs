import test from "node:test";
import assert from "node:assert/strict";
import phpStatements from "../checks/php-statements.mjs";

function flagged(lines, { added = lines.map((_, index) => index + 1), removed = [] } = {}) {
  const ctx = {
    files: [{ path: "admin/aaben_regnskab.php", status: "M", added: new Set(added), hunks: [{ removed }] }],
    isVendored: () => false,
    readHead: () => lines.join("\n"),
  };
  return phpStatements.run(ctx).map(({ line }) => line);
}

test("reports separate statements and nested blocks compressed onto one line", () => {
  assert.deepEqual(flagged([
    "<?php",
    'include "partnerScope.php"; partner_tables_ensure(); $partner = partner_current_user();',
    "if ($canOpen) { $link = partner_link($id); if ($link) $allowed = true; }",
    "$a = 1; $b = 2;",
    "clearAccess(); /* Remove the favourite too. */ clearFavourite();",
    "if ($canOpen) openLedger();",
  ]), [2, 3, 4, 5]);
});

test("allows chained initialization, for headers, strings, comments and inline markup", () => {
  assert.deepEqual(flagged([
    "<?php",
    "$a = $b = array();",
    "for ($i = 0; $i < 3; $i++) process($i);",
    '$query = "select 1; select {$number};"; // print 1; print 2;',
    "$hint = <<<'PHP_TEXT'",
    "process(); process();",
    "PHP_TEXT;",
    "?>",
    "<script>const a = 1; const b = 2;</script>",
  ]), []);
});

test("counts statements in nested closures separately from for-header semicolons", () => {
  assert.deepEqual(flagged([
    "<?php",
    "foreach (array_map(function ($value) { $value *= 2; return $value; }, $rows) as $row) {",
    "    print $row;",
    "}",
  ]), [2]);
});

test("leaves existing and only re-indented lines alone", () => {
  assert.deepEqual(flagged([
    "<?php",
    "$untouched = 1; $legacy = 2;",
    "    $moved = 1; $legacy = 3;",
    "$new = 1; $bad = 2;",
  ], { added: [3, 4], removed: ["$moved = 1; $legacy = 3;"] }), [4]);
});

test("one removal exempts only one identical addition", () => {
  const compressed = "$a = 1; $b = 2;";
  assert.deepEqual(flagged([
    "<?php",
    "  " + compressed,
    "    " + compressed,
  ], { added: [2, 3], removed: [compressed] }), [3]);
});
