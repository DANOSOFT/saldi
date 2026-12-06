// tools/guardrails/checks/file-version.mjs - behavior changes mirror the current app version.
// Tokenize without executing PHP so comments and whitespace do not require a version bump.
// 20261029 CDX/MJ Enforce the repeated CodeRabbit header-version finding (PR #882, 39a812a75).
// 20261101 CL/MJ Tokenize with php-syntax's PHP 8.2 or Docker, so a machine without php on PATH still gets findings.
// 20261126 CDX/NTR Require the current version when UTF-8 decoding may have lost source bytes.
// 20261206 GEM/LH Reuse phpBehaviorUnchanged() from lib/php-behavior.mjs instead of duplicating the token-hash script.
import { phpBehaviorUnchanged } from "../lib/php-behavior.mjs";

export default {
  id: "file-version",
  summary: "PHP behavior changes use includes/version.php's version; comments and formatting do not require a bump",
  run(ctx) {
    const version = /\$version\s*=\s*["']([^"']+)["']/.exec(ctx.readHead("includes/version.php") ?? "")?.[1];
    if (!version) return [];
    const findings = [];
    for (const file of ctx.files) {
      if (file.status === "D" || !file.path.endsWith(".php") || ctx.isVendored(file.path)) continue;
      const source = ctx.readHead(file.path) ?? "";
      const lines = source.split(/\r?\n/).slice(0, 100);
      const line = lines.findIndex((text) => /^\s*\/\/.*\.php\b.*\b(?:ver|lap|patch)\s+\d/i.test(text));
      if (line < 0) continue;
      const declared = /\b(ver|lap|patch)\s+([^\s-]+)/i.exec(lines[line]);
      if (declared?.[1].toLowerCase() === "ver" && declared[2] === version) continue;
      const previous = ctx.readBase(file.path);
      if (previous !== null && phpBehaviorUnchanged(previous, source, { ignoreOpenTag: true })) continue;
      findings.push({ path: file.path, line: line + 1,
        message: `PHP behavior changed; set the existing header marker to "ver ${version}" (includes/version.php).` });
    }
    return findings;
  },
};
