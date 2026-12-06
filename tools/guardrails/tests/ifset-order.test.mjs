// tools/guardrails/tests/ifset-order.test.mjs - checks/ifset-order.mjs on the shapes it must and must not flag.
//
// History:
// 20261206 GEM/LH Created; pins 3e3b1de30's 3-arg if_isset() calls and plain-variable ifset($var, null, $default).
// 20261206 GEM/LH Use synthetic fixtures and pin fully qualified \if_isset() and multiline 3rd-arg additions.

import test from "node:test";
import assert from "node:assert/strict";
import ifsetOrder from "../checks/ifset-order.mjs";

function context(path, after, additions, { status = "M", removed = [] } = {}) {
  const lines = after.split("\n");
  return {
    files: [{
      path,
      status,
      added: new Map(additions.map((line) => [line, lines[line - 1]])),
      hunks: [{ removed, added: additions.map((line) => ({ line, text: lines[line - 1] })) }],
    }],
    isVendored: () => false,
    readHead: () => after,
    readBase: () => null,
  };
}

const all = (source) => Array.from({ length: source.split("\n").length }, (_, i) => i + 1);
const flagged = (findings) => findings.map((f) => f.line);

test("3-argument if_isset($arr, $default, $key) calls are flagged (3e3b1de30 pattern)", () => {
  const source = [
    "<?php",
    "$synth_a = if_isset($_GET, null, 'synth_key_a');",
    "$synth_b = if_isset($_GET, '', 'synth_key_b');",
    "$synth_c = if_isset($_POST, array(), 'synth_key_c');",
  ].join("\n");
  const findings = ifsetOrder.run(context("finans/synth_standalone.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [2, 3, 4]);
  assert.match(findings[0].message, /ifset\(\$arr, \$key, \$default\)/);
});

test("fully qualified \\if_isset() and \\ifset() calls are flagged", () => {
  const source = [
    "<?php",
    "$synth_fq1 = \\if_isset($_GET, '', 'synth_fq_key');",
    "$synth_fq2 = \\ifset($synth_v, null, 'synth_fq_def');",
  ].join("\n");
  const findings = ifsetOrder.run(context("finans/synth_fq.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [2, 3]);
});

test("adding a third argument on a continuation line of an existing multiline if_isset() call is flagged", () => {
  const source = [
    "<?php",
    "$synth_ml = if_isset(",
    "    $_GET,",
    "    'synth_ml_def',",
    "    'synth_ml_key'",
    ");",
  ].join("\n");
  const findings = ifsetOrder.run(context("finans/synth_ml.php", source, [4, 5], {
    removed: ["    'synth_ml_def'"],
  }));
  assert.deepEqual(flagged(findings), [2]);
});

test("plain-variable ifset($var, null, $default) is flagged", () => {
  const source = [
    "<?php",
    "$synth_id = ifset($synth_id, null, 0);",
    "$synth_nm = ifset($synth_nm, NULL, 'synth_def_nm');",
  ].join("\n");
  const findings = ifsetOrder.run(context("debitor/synth_ordre.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [2, 3]);
  assert.match(findings[0].message, /\$var \?\? \$default/);
});

test("valid ifset(), if_array(), 1/2-arg if_isset(), and function declarations are not flagged", () => {
  const source = [
    "<?php",
    "function if_isset($a = null, $d = null, $k = null) { return ifset($a, $k, $d); }",
    "$a = ifset($_GET, 'synth_sort', '');",
    "$b = ifset($_POST, ['sa', 'sb'], 0);",
    "$c = ifset($synth_row, 'sid');",
    "$d = if_array($_POST, 'synth_arr_k');",
    "$e = if_isset($synth_x, 0);",
    "$f = $synth_x ?? 0;",
    "$g = $synth_obj->ifset($synth_x, null, 0);",
  ].join("\n");
  assert.deepEqual(ifsetOrder.run(context("includes/synth_valid.php", source, all(source), { status: "A" })), []);
});

test("calls inside comments or strings are not flagged", () => {
  const source = [
    "<?php",
    "// $synth_x = if_isset($_POST, null, 'synth_cmt_k');",
    "$synth_doc = \"if_isset(\\$_POST, '', 'synth_str_k') and ifset(\\$synth_x, null, 0)\";",
  ].join("\n");
  assert.deepEqual(ifsetOrder.run(context("includes/synth_cmt.php", source, all(source), { status: "A" })), []);
});

test("moved or re-indented legacy calls are not flagged", () => {
  const source = "<?php\nif ($ok) {\n\t$synth_x = if_isset($_POST, '', 'synth_mov_k');\n}";
  const findings = ifsetOrder.run(context("includes/synth_legacy.php", source, [3], {
    removed: ["$synth_x = if_isset($_POST, '', 'synth_mov_k');"],
  }));
  assert.deepEqual(findings, []);
});

test("a comment or blank line added inside an existing multiline if_isset() call is not flagged", () => {
  const source = [
    "<?php",
    "$synth_cm = if_isset(",
    "    $_GET,",
    "    // which default applies",
    "",
    "    'synth_cm_def',",
    "    'synth_cm_key'",
    ");",
  ].join("\n");
  assert.deepEqual(flagged(ifsetOrder.run(context("finans/synth_cm.php", source, [4, 5]))), []);
});

test("an argument added after a block comment on a continuation line is still flagged", () => {
  const source = [
    "<?php",
    "$synth_bc = if_isset(",
    "    $_GET,",
    "    /* default */ 'synth_bc_def',",
    "    'synth_bc_key'",
    ");",
  ].join("\n");
  assert.deepEqual(flagged(ifsetOrder.run(context("finans/synth_bc.php", source, [4]))), [2]);
});
