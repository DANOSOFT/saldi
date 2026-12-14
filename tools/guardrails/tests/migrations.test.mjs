// 20261124 CDX/NTR Accept structure builders while keeping DDL out of runtime database helpers and pages.
// 20261125 CDX/NTR Check grouped schema helper calls and permit only its shared implementation.
// 20261130 CDX/NTR Cover multiline schema calls and changed-line attribution.
// 20261201 CDX/NTR Regress block comments, SQL string contents and argument-only schema changes.

import test from "node:test";
import assert from "node:assert/strict";
import migrations from "../checks/migrations.mjs";

function findings(path, source = 'db_modify("CREATE TABLE example (id integer)");', changed = null) {
  return migrations.run({
    files: [{ path, status: "A", added: new Map(source.split("\n").map((text, index) => [index + 2, text]).filter(([line]) => changed === null || changed.includes(line))) }],
    readHead: () => `<?php\n${source}`,
    isVendored: () => false,
  });
}

test("structure builders and update helpers can define schema", () => {
  assert.deepEqual(findings("includes/structure/operatorPanelSchema.php"), []);
  assert.deepEqual(findings("includes/opdat_func/example.php"), []);
});

test("whole block comments are ignored, including unprefixed interior lines", () => {
  const source = "/*\nUse ALTER\nTABLE only in migrations.\nDB_ENSURE::ensure('lines', $types);\n*/";
  assert.deepEqual(findings("debitor/ordre.php", source, [4]), []);
  assert.deepEqual(findings("debitor/ordre.php", source), []);
});

test("comments do not hide executable code on the same line", () => {
  assert.equal(findings("debitor/ordre.php", "/* note */ db_ensure_table('lines', $types);").length, 1);
  assert.deepEqual(findings("debitor/ordre.php", "$value = 1; /* ALTER\nTABLE is only prose */"), []);
  assert.deepEqual(findings("debitor/ordre.php", 'db_ensure_table(\n    /* only this comment changed */\n    "lines", $types\n);', [3]), []);
  assert.deepEqual(findings("debitor/ordre.php", '$example = "db_ensure_table(\'lines\', $types)";'), []);
});

test("comment markers inside SQL strings and heredocs remain available for matching", () => {
  for (const source of [
    'db_modify("/* SQL note */\nALTER\nTABLE lines RENAME TO new_lines");',
    'db_modify(<<<SQL\n/* SQL note */ ALTER\nTABLE lines RENAME TO new_lines\nSQL\n);',
    'db_modify(<<<\'SQL\'\n// SQL note\nALTER\nTABLE lines RENAME TO new_lines\nSQL\n);',
  ]) {
    assert.equal(findings("debitor/ordre.php", source).length, 1);
  }
});

test("argument-only edits are attributed to the complete schema helper call", () => {
  for (const helper of ["db_ensure_table", "DB_ENSURE::ensure", "ensureTableAndColumns"]) {
    const source = `${helper}(\n    'lines',\n    array(new DB_ENSURE(DB_ENSURE::TEXT, array('value)')))\n);\n$other = 1;`;
    for (const line of [3, 4, 5]) {
      const result = findings("debitor/ordre.php", source, [line]);
      assert.equal(result.length, 1, helper);
      assert.equal(result[0].line, line);
    }
    assert.deepEqual(findings("debitor/ordre.php", source, [6]), []);
  }
});

test("parentheses in comments and heredoc arguments do not shorten a call", () => {
  const source = "db_ensure_table(\n    /* ) */ 'lines',\n    getTypes(<<<'TEXT'\n)))\nTEXT\n    ),\n    $changed\n);\n$other = 1;";
  assert.equal(findings("debitor/ordre.php", source, [8])[0]?.line, 8);
  assert.deepEqual(findings("debitor/ordre.php", source, [10]), []);
});

test("multiline schema calls are detected on their changed lines", () => {
  for (const source of ["DB_ENSURE::\n    ensure('lines', $types);", "DB_ENSURE\n    ::ensure\n    ('lines', $types);", "db_ensure_table\n    ('lines', $types);", 'db_modify("ALTER\n    TABLE lines ADD value integer");']) {
    const lines = source.split("\n");
    for (const changed of lines.keys()) {
      const result = migrations.run({
        files: [{ path: "debitor/ordre.php", status: "M", added: new Map([[changed + 2, lines[changed]]]) }],
        readHead: () => `<?php\n${source}`,
        isVendored: () => false,
      });
      assert.equal(result.length, 1, source);
      assert.equal(result[0].line, changed + 2);
    }
  }
});

test("unchanged schema calls and commented calls do not produce findings", () => {
  assert.deepEqual(migrations.run({
    files: [{ path: "debitor/ordre.php", status: "M", added: new Map([[4, "$other = 1;"]]) }],
    readHead: () => "<?php\nDB_ENSURE::\n    ensure('lines', $types);\n$other = 1;",
    isVendored: () => false,
  }), []);
  assert.deepEqual(findings("debitor/ordre.php", "// DB_ENSURE::\n// ensure('lines', $types);"), []);
});

test("runtime database helpers and pages cannot define schema", () => {
  assert.equal(findings("includes/database/compatibility.php").length, 1);
  assert.equal(findings("admin/example.php").length, 1);
});

test("the shared ensureTable implementation may define schema", () => {
  assert.deepEqual(findings("includes/database/ensureTable.php"), []);
  assert.equal(findings("includes/database/anotherHelper.php").length, 1);
});

test("both schema helper entry points are restricted to update/install paths", () => {
  for (const source of ["db_ensure_table('lines', $types);", "DB_ENSURE::ensure('lines', $types);"]) {
    assert.equal(findings("debitor/ordre.php", source).length, 1);
    assert.equal(findings("includes/database/compatibility.php", source).length, 1);
    assert.deepEqual(findings("includes/structure/lines.php", source), []);
    assert.deepEqual(findings("includes/betweenUpdates.php", source), []);
  }
});
