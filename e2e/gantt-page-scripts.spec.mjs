// 20261218 CL/MMR SST-954 The Gantt pages load their scripts without a JavaScript error and still scroll to today.
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

// The three Planlægning Gantt pages load jQuery 1.4.2, jQuery UI 1.8.4, the Gantt plugin and jquery.scrollTo.js
// at the bottom of the page. These tests load exactly the script files each page names, in the page's order, in a
// browser: no tenant, no credentials, no PHP.
const asset = path => fileURLToPath(new URL(path, import.meta.url));
const pages = ['planlaeg_sag.php', 'planlaeg_sager.php', 'planlaeg_opgaver.php'];

/** @return {string[]} the local javascript/ files the page loads, in order, without the cache-busting query */
function pageScripts(name) {
    const source = readFileSync(asset(`../../sager/${name}`), 'utf8');
    return [...source.matchAll(/<script type="text\/javascript" src="\.\.\/javascript\/([^"?]+)(?:\?[^"]*)?"><\/script>/g)]
        .map(match => match[1]);
}

for (const name of pages) {
    test(`${name} loads its scripts without a JavaScript error`, async ({ page }) => {
        const scripts = pageScripts(name);
        expect(scripts).toContain('jquery-1.4.2.js');
        expect(scripts).toContain('jquery.scrollTo.js');
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setContent(
            '<div class="ganttview-slide-container" style="width:200px;overflow:auto">'
            + '<div style="width:2000px;height:20px"><div id="d1812026" style="margin-left:1500px;width:10px">x</div></div>'
            + '</div>'
        );
        for (const script of scripts) {
            await page.addScriptTag({ path: asset(`../../javascript/${script}`) });
        }
        expect(errors).toEqual([]);
        // The page scrolls the chart to today's column with scrollTo; that still works on jQuery 1.4.2.
        await page.evaluate(() => { $('div.ganttview-slide-container').scrollTo('#d1812026'); });
        await expect.poll(() => page.evaluate(() => $('div.ganttview-slide-container').scrollLeft())).toBeGreaterThan(1000);
        expect(errors).toEqual([]);
    });
}
