// tools/guardrails/checks/ifset-order.mjs - no new 3-arg if_isset() or plain-variable ifset($x, null, $d) calls.
//
// doc/ai/convention_ifset.md:
//   - Never write a new 3-argument `if_isset($arr, $default, $key)` call: its legacy
//     ($default, $key) order is backwards; use `ifset($arr, $key, $default)` (or
//     `if_array($arr, $key)` when the default is an empty array).
//   - Do not write a new `ifset($var, null, $default)` plain-variable check: passing
//     an undefined variable by value still emits PHP 8 "Undefined variable" warnings;
//     use `$var ?? $default` instead.
//
// Proven on 3e3b1de30 against its parent (#1010: 4 new 3-arg if_isset($_GET, null, ...)
// calls in finans/kontokort_moms_standalone.php and finans/kontokort_standalone.php) and
// df279cc3b against its parent (#785: new 3-arg if_isset($_POST, ...) calls).
//
// Only newly added PHP calls are judged: legacy calls untouched by the change and lines
// only moved or re-indented (same trimmed line removed elsewhere in the change) are
// skipped. PHP's own tokenizer parses calls so comments and strings are not judged.
//
// History:
// 20261206 GEM/LH Created.
// 20261206 GEM/LH Match fully qualified \if_isset/\ifset calls and inspect added lines across multiline call spans.

import { execFileSync } from "node:child_process";
import { splitLines } from "../lib/changeset.mjs";
import { phpCommand } from "./php-syntax.mjs";

// For each PHP source, return [startLine, endLine, kind] for every 3-arg if_isset(...) call
// and every 3-arg ifset($var, null, $default) call.
const FIND_IFSET_CALLS = String.raw`
$skip = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
$notCallPrev = [T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW];
if (defined('T_NULLSAFE_OBJECT_OPERATOR')) $notCallPrev[] = T_NULLSAFE_OBJECT_OPERATOR;
$fqTok = defined('T_NAME_FULLY_QUALIFIED') ? T_NAME_FULLY_QUALIFIED : null;

$result = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $source) {
    $tokens = token_get_all($source);
    $found = [];
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) continue;
        $raw = strtolower($token[1]);
        if ($token[0] === T_STRING && ($raw === 'if_isset' || $raw === 'ifset')) {
            $name = $raw;
        } elseif ($fqTok !== null && $token[0] === $fqTok && ($raw === '\\if_isset' || $raw === '\\ifset')) {
            $name = substr($raw, 1);
        } else {
            continue;
        }

        // Skip function declarations and method/static calls.
        $p = $i - 1;
        while ($p >= 0 && is_array($tokens[$p]) && in_array($tokens[$p][0], $skip, true)) $p--;
        if ($p >= 0 && is_array($tokens[$p]) && in_array($tokens[$p][0], $notCallPrev, true)) continue;

        // Must be immediately followed by '('.
        $j = $i + 1;
        while ($j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], $skip, true)) $j++;
        if ($j >= $count || $tokens[$j] !== '(') continue;

        // Collect top-level arguments inside (...) and track the closing line.
        $depth = 1;
        $args = [[]];
        $argIdx = 0;
        $curLine = $token[2];
        $k = $j + 1;
        while ($k < $count && $depth > 0) {
            $t = $tokens[$k];
            if (is_array($t)) $curLine = $t[2] + substr_count($t[1], "\n");
            if ($t === '(' || $t === '[' || $t === '{') {
                $depth++;
                $args[$argIdx][] = $t;
            } elseif ($t === ')' || $t === ']' || $t === '}') {
                $depth--;
                if ($depth > 0) $args[$argIdx][] = $t;
            } elseif ($t === ',' && $depth === 1) {
                $argIdx++;
                $args[$argIdx] = [];
            } elseif (!is_array($t) || !in_array($t[0], $skip, true)) {
                $args[$argIdx][] = $t;
            }
            $k++;
        }
        if ($depth !== 0) continue;

        // Ignore trailing empty arg from trailing comma (e.g. ifset($a, 'k',)).
        if (count($args) > 1 && count($args[count($args) - 1]) === 0) {
            array_pop($args);
        }
        if (count($args) !== 3) continue;

        if ($name === 'if_isset') {
            $found[] = [$token[2], $curLine, 'if_isset_3arg'];
        } else {
            // Check whether the 2nd argument is literally null (or \null).
            $second = $args[1];
            if (count($second) === 1 && is_array($second[0]) && (
                ($second[0][0] === T_STRING && strtolower($second[0][1]) === 'null') ||
                ($fqTok !== null && $second[0][0] === $fqTok && strtolower($second[0][1]) === '\\null')
            )) {
                $found[] = [$token[2], $curLine, 'ifset_null_key'];
            }
        }
    }
    $result[] = $found;
}
echo json_encode($result);
`;

const QUICK_PREFILTER = /\b(?:if_isset|ifset)\b/i;
let cachedPhp = null;

export default {
  id: "ifset-order",
  summary: "no new 3-arg if_isset($arr, $default, $key) or plain-variable ifset($var, null, $default) calls",
  run(ctx) {
    const candidates = ctx.files
      .filter(
        (file) =>
          file.status !== "D" &&
          file.path.endsWith(".php") &&
          !ctx.isVendored(file.path) &&
          file.added.size,
      )
      .map((file) => ({ file, source: ctx.readHead(file.path) ?? "" }))
      .filter(({ source }) => QUICK_PREFILTER.test(source));
    if (!candidates.length) return [];

    const files = candidates.map(({ file }) => file);
    const sources = candidates.map(({ source }) => source);
    cachedPhp ??= phpCommand();
    const php = cachedPhp;
    const calls = JSON.parse(
      execFileSync(php[0], [...php.slice(1), "-d", "display_errors=stderr", "-r", FIND_IFSET_CALLS], {
        input: JSON.stringify(sources),
        encoding: "utf8",
        maxBuffer: 1 << 26,
      }),
    );

    const removed = new Set();
    for (const file of ctx.files) {
      const lines = file.status === "D" ? splitLines(ctx.readBase(file.path) ?? "") : file.hunks.flatMap((hunk) => hunk.removed);
      for (const text of lines) removed.add(text.trim());
    }

    const findings = [];
    files.forEach((file, index) => {
      const lines = splitLines(sources[index]);
      for (const [startLine, endLine, kind] of calls[index]) {
        let hasNewLine = false;
        for (let l = startLine; l <= endLine; l++) {
          const text = (lines[l - 1] ?? "").trim();
          // A blank or line-comment-only line added inside an existing call changes no argument.
          // Block-comment lines are not skipped: `* 2,` or `/* default */ 2,` can carry a real argument.
          if (!text || /^(?:\/\/|#)/.test(text)) continue;
          if (file.added.has(l) && !removed.has(text)) {
            hasNewLine = true;
            break;
          }
        }
        if (!hasNewLine) continue;
        const message =
          kind === "if_isset_3arg"
            ? "new 3-argument if_isset($arr, $default, $key) uses the legacy reversed argument order; write ifset($arr, $key, $default) (or if_array($arr, $key) for an array default) (doc/ai/convention_ifset.md)."
            : "ifset($var, null, $default) still emits an Undefined variable warning on PHP 8; write $var ?? $default for a plain-variable check (doc/ai/convention_ifset.md).";
        findings.push({ path: file.path, line: startLine, message });
      }
    });
    return findings;
  },
};
