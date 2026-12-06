// tools/guardrails/checks/no-secrets.mjs - no hardcoded credentials or secrets in tracked files.
//
// doc/ai/convention_no_hardcoded_secrets.md: the repository is public on GitHub, so
// passwords, API keys, bearer/OAuth tokens, webhook secrets and private keys must never
// appear as literals in tracked files (including comments). Secrets live in gitignored
// includes/connect.php, environment variables (getenv()), the tenant settings table,
// gitignored certs/, or TestCredentials::password() for test-seeded accounts.
//
// Proven on a61351299 against its parent (#419: tests/restapi/support/RestApiEnv.php
// hardcoded a RestApiEnv::PASSWORD literal and a literal fallback for SALDI_CHAR_PGPASS)
// and ca08b2132 against its parent (remoteBooking/vibrantPaymentLink.php hardcoded Vibrant API key).
//
// Documented local CI credentials (.github/workflows/tests.yml, docker-compose.yml,
// tools/ci/compose.ci.yml, tools/ci/bootstrap-stack.sh), example templates (*.example,
// *.sample), guardrail unit tests, and placeholder/redacted literals (`Bearer ***`,
// `your-...`, `example`, `changeme`, `placeholder`, `fixture-...`, `dummy`) are excluded.
//
// History:
// 20261206 GEM/LH Created.
// 20261206 GEM/LH Scope CI exclusions to the 4 named files, catch $token and multi-assignment lines, ignore env-var names.

import { splitLines } from "../lib/changeset.mjs";

const SCANNED_EXT = /\.(?:php|js|mjs|cjs|ts|sh|ya?ml|ini)$/i;
const DOTENV_FILE = /(?:^|\/)\.env(?:\.[^/]+)?$/i;
const EXAMPLE_FILE = /(?:^|\/)\.env\.(?:example|sample|template)$|\.(?:example|sample|template)$/i;
const EXCLUDED_PATHS = [
  /^\.github\/workflows\/tests\.yml$/,
  /^docker-compose\.yml$/,
  /^tools\/ci\/compose\.ci\.yml$/,
  /^tools\/ci\/bootstrap-stack\.sh$/,
  /^tools\/guardrails\/tests\//,
];

// Known high-confidence secret token formats (flagged anywhere on an added line, including comments).
const PROVIDER_SECRETS = [
  { label: "Vibrant API key", re: /\bvibrant_pos\.[A-Za-z0-9._~/-]{16,}/ },
  { label: "Stripe secret/webhook key", re: /\b(?:sk|rk)_(?:live|test)_[0-9A-Za-z]{16,}\b|\bwhsec_[0-9A-Za-z]{16,}\b/ },
  { label: "GitHub personal access token", re: /\b(?:ghp_[0-9A-Za-z]{20,}|github_pat_[0-9A-Za-z_]{20,})\b/ },
  { label: "AWS access key", re: /\bAKIA[0-9A-Z]{16}\b/ },
  { label: "PEM private key", re: /-----BEGIN (?:RSA |EC |DSA |OPENSSH )?PRIVATE KEY-----/ },
];

// Hardcoded Bearer token inside a quoted string (e.g. "Authorization: Bearer <token>").
const BEARER_LITERAL = /(['"])[^'"\n]*\bBearer[ \t]+([A-Za-z0-9._~+/=-]{20,})\b[^'"\n]*\1/gi;

// Identifier suffix/words that indicate UI labels, error messages, column/header names, not secret values.
const NON_SECRET_IDENT = /(?:_?(?:label|text|txt|msg|message|err|error|field|name|col|column|param|header|placeholder|title|hint|pattern|regex|prefix|suffix|env|var|url|path|file|dir|type|mode|status|count|len|length|min|max|prompt|help|desc|description|class|id|attr|input|selector|event|route|endpoint|action|method|algo|algorithm|format))$/i;

// PHP/JS variable or const assignment: `$apiKey = '...'`, `public const PASSWORD = '...'`, `const secret = "..."`.
const CODE_ASSIGN = /(?:(?:public|private|protected)\s+const\s+|(?:const|let|var)\s+|\$)([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(['"])([^'"\n]{6,})\2/gi;

// PHP define('API_KEY', '...')
const PHP_DEFINE = /\bdefine\s*\(\s*['"]([A-Za-z_][A-Za-z0-9_]*)['"]\s*,\s*(['"])([^'"\n]{6,})\2/gi;

// Fallback literal on a credential env var: e.g. getenv('SALDI_CHAR_PGPASS') ?: '<literal>'
const GETENV_FALLBACK = /\bgetenv\s*\(\s*['"]([A-Za-z0-9_]*(?:PASS|PASSWORD|PASSWD|SECRET|API_?KEY|TOKEN|PRIVATE_?KEY)[A-Za-z0-9_]*)['"]\s*\)\s*(?:\?:|\?\?)\s*(['"])([^'"\n]{4,})\2/gi;

// Shell / YAML / INI / .env assignment: `API_KEY=literal` or `SMTP_PASS: literal`
const CONFIG_ASSIGN = /^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)\s*[:=]\s*(['"]?)([^\s'"#]{6,})\2(?:\s*(?:#.*)?)$/;

const SECRET_NAME = /(?:^|_)(?:password|passwd|api_?key|secret|token|private_?key|md5secret|signing_?key)$/i;
const CAMEL_SECRET_NAME = /(?:password|passwd|apikey|api_key|secret|token|privatekey|md5secret|signingkey)$/i;

const PLACEHOLDER_VALUE = /^(?:\*{2,}|x{3,}|\.{3,}|\[?(?:redacted|hidden|masked|omitted|empty|none|null)\]?|(?:your|my|example|changeme|change[-_]?me|placeholder|replace[-_]?me|todo|fixme|dummy|sample|fake|mock|fixture|test[-_]?token|test[-_]?key|test[-_]?secret|invalid[-_]?|wrong[-_]?|bad[-_]?|expired[-_]?|missing[-_]?)|https?:\/\/|\/[A-Za-z0-9_./-]+|\.\.?\/)/i;

function isExcludedPath(path, ctx) {
  if (ctx.isVendored(path) || EXAMPLE_FILE.test(path)) return true;
  if (EXCLUDED_PATHS.some((re) => re.test(path))) return true;
  return !SCANNED_EXT.test(path) && !DOTENV_FILE.test(path);
}

function isSecretIdentifier(name) {
  if (NON_SECRET_IDENT.test(name)) return false;
  return SECRET_NAME.test(name) || CAMEL_SECRET_NAME.test(name);
}

function isPlaceholder(value) {
  const trimmed = value.trim();
  if (!trimmed) return true;
  // Variable interpolation, GitHub Actions expressions, angle-bracket placeholders, or prose with spaces.
  if (/[\s$<>]|\{\{|\$\{/.test(trimmed)) return true;
  if (/^\*+$|^[-_.*#]+$/.test(trimmed)) return true;
  return PLACEHOLDER_VALUE.test(trimmed);
}

function inspectLine(text, isConfigFile) {
  for (const { label, re } of PROVIDER_SECRETS) {
    if (re.test(text)) {
      return `hardcoded ${label} literal; move secrets to includes/connect.php, getenv(), or the tenant settings table (doc/ai/convention_no_hardcoded_secrets.md).`;
    }
  }

  for (const bearer of text.matchAll(BEARER_LITERAL)) {
    if (!isPlaceholder(bearer[2])) {
      return "hardcoded Bearer token literal; read tokens from the tenant settings table or getenv() (doc/ai/convention_no_hardcoded_secrets.md).";
    }
  }

  for (const fallback of text.matchAll(GETENV_FALLBACK)) {
    if (!isPlaceholder(fallback[3])) {
      return `hardcoded fallback literal for credential env var ${fallback[1]}; fail or markTestSkipped() when unset instead of falling back to a literal (doc/ai/convention_no_hardcoded_secrets.md).`;
    }
  }

  for (const assign of [...text.matchAll(CODE_ASSIGN), ...text.matchAll(PHP_DEFINE)]) {
    // An all-caps name with an underscore ('SALDI_API_KEY') assigned to a variable names an environment
    // variable; the exemption applies here only, not to getenv() fallbacks, Bearer values or config files.
    if (/^[A-Z][A-Z0-9]*_[A-Z0-9_]+$/.test(assign[3].trim())) continue;
    if (isSecretIdentifier(assign[1]) && !isPlaceholder(assign[3])) {
      return `hardcoded credential literal assigned to ${assign[1]}; use getenv(), includes/connect.php, settings, or TestCredentials::password() (doc/ai/convention_no_hardcoded_secrets.md).`;
    }
  }

  if (isConfigFile) {
    const cfg = CONFIG_ASSIGN.exec(text);
    if (cfg && isSecretIdentifier(cfg[1]) && !isPlaceholder(cfg[3])) {
      return `hardcoded credential literal in ${cfg[1]}; supply secrets via environment variables or gitignored config (doc/ai/convention_no_hardcoded_secrets.md).`;
    }
  }

  return null;
}

export default {
  id: "no-secrets",
  summary: "no hardcoded passwords, API keys, bearer tokens, or private keys in tracked files",
  run(ctx) {
    const files = ctx.files.filter((file) => file.status !== "D" && !file.binary && file.added.size && !isExcludedPath(file.path, ctx));
    if (!files.length) return [];

    const removed = new Set();
    for (const file of ctx.files) {
      if (file.binary) continue;
      const lines = file.status === "D" ? splitLines(ctx.readBase(file.path) ?? "") : file.hunks.flatMap((hunk) => hunk.removed);
      for (const text of lines) removed.add(text.trim());
    }

    const findings = [];
    for (const file of files) {
      const isConfigFile = /\.(?:sh|ya?ml|ini)$/i.test(file.path) || DOTENV_FILE.test(file.path);
      for (const [line, text] of file.added) {
        if (removed.has(text.trim())) continue;
        const message = inspectLine(text, isConfigFile);
        if (message) findings.push({ path: file.path, line, message });
      }
    }
    return findings;
  },
};
