// 20261218 CL/MMR SST-955 Every Dagbog view loads the plugins jquery.notat.js calls when the page is ready.
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

// sager/notat.php prints one head for all its views (list, note, find person, find case) and ends every view with
// jquery.notat.js, whose ready handlers call .autocomplete(), .pajinate() and .clearable(). This test loads the
// scripts that head names (not the commented-out ones) and then jquery.notat.js, in the page's order, in a browser:
// no tenant, no credentials, no PHP.
const asset = path => fileURLToPath(new URL(path, import.meta.url));

/** @return {string[]} the local javascript/ files in notat.php's shared head, in order */
function headScripts() {
    const source = readFileSync(asset('../sager/notat.php'), 'utf8');
    const head = source.slice(source.indexOf('<head>'), source.indexOf('</head>')).replace(/<!--[\s\S]*?-->/g, '');
    return [...head.matchAll(/<script type=\\"text\/javascript\\" src=\\"\.\.\/javascript\/([^"?\\]+)/g)].map(match => match[1]);
}

test('the Dagbog list view runs jquery.notat.js without a JavaScript error', async ({ page }) => {
    const scripts = headScripts();
    expect(scripts).toContain('jquery-1.8.0.min.js');
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    // A list view: the paging container, and a clearable field as the note view has one.
    await page.setContent('<div id="paging_container"><div class="paging_content"></div></div>'
        + '<input class="textinputClear clearable" type="text" id="ansat" value="Medarbejder">');
    for (const script of scripts) {
        await page.addScriptTag({ path: asset(`../javascript/${script}`) });
    }
    await page.addScriptTag({ content: 'var sagerTekst = {};' });
    await page.addScriptTag({ path: asset('../javascript/jquery.notat.js') });
    // jQuery runs ready handlers added after the document is ready on a timer; let them run.
    await page.evaluate(() => new Promise(resolve => setTimeout(resolve, 100)));
    expect(errors).toEqual([]);
    expect(await page.locator('a.clearlink').count(), 'the clearable field got its clear link').toBe(1);
});
