// 20261205 CL/ASR Created: the row hover scripts read every row first and mark them after, so a long table no longer makes the browser lay the page out once per row.
//
// includes/row-hover-style*.js.php go through every table row on DOMContentLoaded and read row.offsetParent. When each row got its
// class right after its own read, every following read forced a new style and layout pass of the whole page: Regnskab (483 accounts)
// froze the shell for seconds on the owner's machine (5 Dec 2026). The scripts now collect the rows and add the class in one pass.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
const files = ['includes/row-hover-style.js.php', 'includes/row-hover-style-with-links.js.php', 'includes/row-hover-style-with-link-no-input.js.php'];

for (const file of files) {
  test(`${file} reads all rows before it marks any`, () => {
    const src = readFileSync(join(root, file), 'utf8');
    const start = src.indexOf("document.addEventListener('DOMContentLoaded', function () {");
    assert.ok(start >= 0, 'the row loop is where it was');
    const body = src.slice(start, src.indexOf('\n});', start));
    const read = body.indexOf('row.offsetParent');
    const mark = body.indexOf("marked.forEach(row => row.classList.add('hover-highlight'))");
    assert.ok(read >= 0, 'it still skips hidden rows');
    assert.ok(mark > read, 'the rows are marked after the loop that reads them');
    assert.equal((body.match(/classList\.add\(/g) || []).length, 1, 'no class is added inside the reading loop');
  });
}
