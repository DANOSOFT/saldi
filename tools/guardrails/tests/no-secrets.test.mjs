// tools/guardrails/tests/no-secrets.test.mjs - checks/no-secrets.mjs on the shapes it must and must not flag.
//
// History:
// 20261206 GEM/LH Created; pins a61351299's hardcoded test password, ca08b2132's Vibrant key, and CI/placeholder exclusions.
// 20261206 GEM/LH Replace all fixtures with synthetic values and pin $token, multi-assignment lines, env-var names, and strict CI path scoping.
// 20261215 CDX/NTR Cover credential-like selectors in standalone and inline JavaScript.

import test from "node:test";
import assert from "node:assert/strict";
import noSecrets from "../checks/no-secrets.mjs";

function context(path, after, additions, { status = "M", removed = [] } = {}) {
  const lines = after.split("\n");
  return {
    files: [{
      path,
      status,
      binary: false,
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

test("hardcoded test password and getenv fallback are flagged (a61351299 pattern)", () => {
  const source = [
    "<?php",
    "final class SynthRestEnv {",
    "    public const PASSWORD = 'synth-rest-pw-0001';",
    "    public static function synthPgPass(): string {",
    "        return getenv('SYNTH_CHAR_PGPASS') ?: 'synth-pgpass-0001';",
    "    }",
    "}",
  ].join("\n");
  const findings = noSecrets.run(context("tests/restapi/support/SynthRestEnv.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [3, 5]);
});

test("hardcoded Vibrant API key and Bearer token literals are flagged (ca08b2132 pattern)", () => {
  const source = [
    "<?php",
    '$apiKey = "vibrant_pos.00000000-0000-0000-0000-000000000000.SYNTHETIC0000000000000000000";',
    '$headers = ["Authorization: Bearer synthBearer000000000000000000000.synthPayload"];',
  ].join("\n");
  const findings = noSecrets.run(context("remoteBooking/synthPaymentLink.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [2, 3]);
});

test("literal assigned to $token is flagged", () => {
  const source = [
    "<?php",
    "$token = 'synth-tok-999999';",
  ].join("\n");
  const findings = noSecrets.run(context("includes/synth_auth.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [2]);
});

test("secret assignment after an earlier non-secret assignment on the same line is flagged", () => {
  const source = [
    "<?php",
    "$user = 'synth-user-0001'; $password = 'synth-pw-999999';",
    "$label = 'synth-label-001'; define('SYNTH_API_KEY', 'synth-def-999999');",
  ].join("\n");
  const findings = noSecrets.run(context("includes/synth_auth.php", source, all(source), { status: "A" }));
  assert.deepEqual(flagged(findings), [2, 3]);
});

test("documented local CI files and example templates are excluded, while other CI/compose files are scanned", () => {
  const ci = "SYNTH_PGPASS: synth-ci-pgpass-0001\nSYNTH_E2E_PASSWORD: synth-ci-e2epass-0001";
  for (const path of [
    ".github/workflows/tests.yml",
    "docker-compose.yml",
    "tools/ci/compose.ci.yml",
    "tools/ci/bootstrap-stack.sh",
    ".env.example",
  ]) {
    assert.deepEqual(noSecrets.run(context(path, ci, all(ci), { status: "A" })), [], `should exclude ${path}`);
  }
  for (const path of [
    "tools/ci/synth-deploy.sh",
    "docker-compose.prod.yml",
  ]) {
    assert.deepEqual(flagged(noSecrets.run(context(path, ci, all(ci), { status: "A" }))), [2], `should scan ${path}`);
  }
});

test("placeholders, env-var names, redacted Bearer strings, runtime lookups, and UI labels are not flagged", () => {
  const source = [
    "<?php",
    '$header = "X-Synth-Auth: Bearer ***";',
    '$header2 = "X-Synth-Auth: Bearer $synthTok";',
    '$pass = getenv("SYNTH_PGPASS_VAR");',
    '$envTok = $_ENV["SYNTH_TOKEN_VAR"];',
    '$apiKey = "SYNTH_API_KEY_NAME";',
    '$pw = SynthCredentials::password("synthacct");',
    '$password = "your-synth-pw-0001";',
    '$api_key = "placeholder-synth-01";',
    '$token = "changeme-synth-0001";',
    '$secret = "<synth-secret-val>";',
    '$passwd = "xxx-synth-redacted";',
    '$password_label = "Enter synth pw";',
    '$token_header = "X-Synth-Tok-Hdr";',
    '$secret_error = "Invalid synth sec";',
    '$password = "";',
  ].join("\n");
  assert.deepEqual(noSecrets.run(context("includes/synth_example.php", source, all(source), { status: "A" })), []);
});

test("moved or re-indented legacy lines are not flagged", () => {
  const source = "<?php\nif ($ok) {\n\t$apiKey = 'synth-legacy-key-00001';\n}";
  const findings = noSecrets.run(context("includes/synth_legacy.php", source, [3], {
    removed: ["$apiKey = 'synth-legacy-key-00001';"],
  }));
  assert.deepEqual(findings, []);
});

test("an all-caps password is flagged as a getenv() fallback, while an env var name in a variable is not", () => {
  const source = [
    "<?php",
    "$synthPass = getenv('SYNTH_DB_PASSWORD') ?: 'SYNTH_PASS_9999';",
    "$apiKey = 'SYNTH_API_KEY_NAME';",
  ].join("\n");
  assert.deepEqual(flagged(noSecrets.run(context("tools/synth_env.php", source, all(source), { status: "A" }))), [2]);
});

test("credential-like selector names require a quoted simple ID in JavaScript files", () => {
  const source = [
    "const passwordSelector = '#password';",
    "const tokenSelector = '#x';",
    "const password = '#password';",
    "const apiKeySelector = 'synth-credential-123';",
    "const secretSelector = '#panel input';",
    "const passwordSelector = '#login.active';",
    "const passwordSelector = '#panel' + suffix;",
    "const passwordSelector = '#AKIA0000000000000000';",
    "const resultSelector = '.results > li';",
  ].join("\n");
  for (const ext of ["js", "ts", "mjs"]) {
    assert.deepEqual(flagged(noSecrets.run(context(`assets/login.${ext}`, source, all(source)))), [3, 4, 5, 6, 7, 8]);
  }
});

test("PHP selector assignments qualify only in inline JavaScript", () => {
  const source = [
    "<?php const passwordSelector = '#password'; ?>",
    "<script type='module'>",
    "const passwordSelector = '#password';",
    "<?php echo trim('?>'); const passwordSelector = '#password'; ?>",
    "const tokenSelector = '#panel input';",
    "</script>",
    "<?php echo \"<script>const passwordSelector = '#password';</script>\"; ?>",
    "<script type='application/json'>const passwordSelector = '#password';</script>",
    "<!-- <script>const passwordSelector = '#password';</script> -->",
    "<?php const passwordSelector = '#password'; ?><script>const passwordSelector = '#password';</script>",
    "<script>const passwordSelector = '#password';</script>",
    "<script>const tokenSelector = '#x'</script>",
    "<script src='login.js'>const passwordSelector = '#password';</script>",
    "<?php define('API_KEY_SELECTOR', '#password'); ?>",
  ].join("\n");
  assert.deepEqual(flagged(noSecrets.run(context("login.php", source, all(source)))), [1, 4, 5, 7, 8, 9, 10, 13, 14]);
  assert.deepEqual(flagged(noSecrets.run(context("login.php", source, [3, 11, 12]))), []);
});

test("quoted hash-prefixed credential selectors are flagged in configuration", () => {
  const source = "PASSWORD_SELECTOR='#password'\nPASSWORD='#synth99'\nNAV_SELECTOR='#menu'";
  assert.deepEqual(flagged(noSecrets.run(context(".env.local", source, all(source)))), [1, 2]);
});
