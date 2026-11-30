// 20261124 CDX/NTR Accept structure builders while keeping DDL out of runtime database helpers and pages.
// 20261125 CDX/NTR Check grouped schema helper calls and permit only its shared implementation.
// 20261130 CDX/NTR Cover multiline schema calls and changed-line attribution.

import test from "node:test";
import assert from "node:assert/strict";
import migrations from "../checks/migrations.mjs";

function findings(path, source = 'db_modify("CREATE TABLE example (id integer)");') {
  return migrations.run({
    files: [{ path, status: "A", added: new Map([[2, source]]) }],
    readHead: () => `<?php\n${source}`,
    isVendored: () => false,
  });
}

test("structure builders and update helpers can define schema", () => {
  assert.deepEqual(findings("includes/structure/operatorPanelSchema.php"), []);
  assert.deepEqual(findings("includes/opdat_func/example.php"), []);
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
