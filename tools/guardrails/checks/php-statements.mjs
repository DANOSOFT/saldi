// Report new PHP lines that put multiple statements on one line.

import { execFileSync } from "node:child_process";
import { splitLines } from "../lib/changeset.mjs";
import { phpCommand } from "./php-syntax.mjs";

// A semicolon ends a statement at PHP scope or inside a braced body,
// including a closure passed as an argument. Semicolons in for headers,
// strings and inline HTML do not end PHP statements.
const FIND_COMPRESSED_LINES = String.raw`
$result = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $source) {
    $line = 1;
    $scopes = [];
    $statements = [];
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            [$id, $text, $line] = $token;
            if ($id === T_ATTRIBUTE) {
                $scopes[] = '[';
            } elseif ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $scopes[] = '{';
            }
            $line += substr_count($text, "\n");
            continue;
        }
        if ($token === '(' || $token === '[' || $token === '{') {
            $scopes[] = $token;
        } elseif ($token === ')' || $token === ']' || $token === '}') {
            array_pop($scopes);
        } elseif ($token === ';' && (!$scopes || end($scopes) === '{')) {
            $statements[$line] = ($statements[$line] ?? 0) + 1;
        }
    }
    $result[] = array_keys(array_filter($statements, fn($count) => $count > 1));
}
echo json_encode($result);
`;

export default {
  id: "php-statements",
  summary: "new PHP lines contain at most one statement",
  run(ctx) {
    const files = ctx.files.filter((file) => file.status !== "D" && file.path.endsWith(".php")
      && file.path !== "includes/betweenUpdates2.php" && !ctx.isVendored(file.path) && file.added.size);
    if (!files.length) return [];

    const [php, ...args] = phpCommand();
    const sources = files.map((file) => ctx.readHead(file.path) ?? "");
    const compressedLines = JSON.parse(execFileSync(php, [...args, "-r", FIND_COMPRESSED_LINES], {
      input: JSON.stringify(sources), encoding: "utf8", maxBuffer: 1 << 26,
    }));

    return files.flatMap((file, index) => {
      const lines = splitLines(sources[index]);
      const removed = new Map();
      for (const hunk of file.hunks) {
        for (const line of hunk.removed) {
          const key = line.trim();
          removed.set(key, (removed.get(key) ?? 0) + 1);
        }
      }
      return compressedLines[index]
        .filter((line) => {
          if (!file.added.has(line)) return false;
          const key = lines[line - 1].trim();
          const remaining = removed.get(key) ?? 0;
          if (!remaining) return true;
          removed.set(key, remaining - 1);
          return false;
        })
        .map((line) => ({
          path: file.path,
          line,
          message: "Put each PHP statement on its own line. Indent statements inside their braces.",
        }));
    });
  },
};
