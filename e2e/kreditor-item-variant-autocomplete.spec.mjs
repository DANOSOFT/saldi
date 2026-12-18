// 20261217 CL/MMR SST-1042 The purchase order's «Varenr.» and «Lev. varenr.» search lists show a variant row's text and send its barcode.
// Self-contained: the order form is a stub page and itemSearch.php is answered by page.route, so it needs neither the
// docker stack nor the seeded login, and it runs with the rest of e2e/ in CI. The script is the real kreditorOrdreAutocomplete.js.
// 20261217 CL/MMR SST-1042 Codex round 1: the barcode is sent exactly as stored, lower case included, so ordre.php can tell two variants apart whose barcodes differ only in case.
import { test, expect } from '@playwright/test';
import { fileURLToPath } from 'node:url';

const script = fileURLToPath(new URL('../javascript/kreditorOrdreAutocomplete.js', import.meta.url));

// Rows as debitor/itemSearch.php answers them: one plain item, and an item with two variants (one without a text).
const rows = [
    { id: 10, varenr: 'PLAIN', lev_varenr: 'L-PLAIN', vare_lev_id: 0, beskrivelse: 'Plain item', kostpris: 5, vv_stregkode: null, vv_variant_text: null, lev_id: 0 },
    { id: 20, varenr: 'CASE', lev_varenr: 'L-CASE', vare_lev_id: 0, beskrivelse: 'Case', kostpris: 7, vv_stregkode: 'VAR20RED', vv_variant_text: 'Rød <b>', lev_id: 0 },
    { id: 20, varenr: 'CASE', lev_varenr: 'L-CASE', vare_lev_id: 0, beskrivelse: 'Case', kostpris: 7, vv_stregkode: 'var20 B&Lue', vv_variant_text: null, lev_id: 0 },
];

/** A purchase order form with the fields the script reads; returns the list of ordre.php links it opened. */
async function openOrder(page) {
    const opened = [];
    await page.route('http://saldi.test/**', route => {
        const url = route.request().url();
        if (url.includes('itemSearch.php')) {
            return route.fulfill({ json: { results: rows } });
        }
        if (url.includes('vare_id=')) {
            opened.push(new URL(url));
            return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body>picked</body></html>' });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><body>
            <form name="ordre"><input type="hidden" name="id" value="7"><input type="hidden" name="konto_id" value="5">
            <input name="vare0"><input name="lev_varenr0"><input name="beskrivelse0"></form></body></html>` });
    });
    await page.goto('http://saldi.test/kreditor/ordre.php?id=7');
    await page.addScriptTag({ path: script });
    return opened;
}

test('a variant row shows its text, or its barcode when it has none', async ({ page }) => {
    await openOrder(page);
    await page.locator('[name=vare0]').fill('CASE');
    const items = page.locator('.autocomplete-item:visible');
    await expect(items).toHaveCount(3);
    await expect(items.nth(0)).toContainText('Plain item');
    await expect(items.nth(0)).not.toContainText('(');
    await expect(items.nth(1)).toContainText('Case (Rød <b>)');
    await expect(items.nth(2)).toContainText('Case (var20 B&Lue)');
});

test('a click on a variant row sends the variant barcode with the item', async ({ page }) => {
    const opened = await openOrder(page);
    await page.locator('[name=vare0]').fill('CASE');
    await page.locator('.autocomplete-item:visible').nth(2).click();
    await expect.poll(() => opened.length).toBe(1);
    expect(opened[0].searchParams.get('id')).toBe('7');
    expect(opened[0].searchParams.get('vare_id')).toBe('20');
    expect(opened[0].searchParams.get('variant_stregkode')).toBe('var20 B&Lue');
});

test('arrow down and Enter on a variant row send the variant barcode', async ({ page }) => {
    const opened = await openOrder(page);
    const field = page.locator('[name=vare0]');
    await field.fill('CASE');
    await expect(page.locator('.autocomplete-item:visible')).toHaveCount(3);
    await field.press('ArrowDown');
    await field.press('ArrowDown');
    await field.press('Enter');
    await expect.poll(() => opened.length).toBe(1);
    expect(opened[0].searchParams.get('vare_id')).toBe('20');
    expect(opened[0].searchParams.get('variant_stregkode')).toBe('VAR20RED');
});

test('a plain row sends no variant barcode', async ({ page }) => {
    const opened = await openOrder(page);
    await page.locator('[name=vare0]').fill('PLAIN');
    await page.locator('.autocomplete-item:visible').nth(0).click();
    await expect.poll(() => opened.length).toBe(1);
    expect(opened[0].searchParams.get('vare_id')).toBe('10');
    expect(opened[0].searchParams.has('variant_stregkode')).toBe(false);
});

test('a variant row in the Lev. varenr. list sends the variant barcode too', async ({ page }) => {
    const opened = await openOrder(page);
    await page.locator('[name=lev_varenr0]').fill('L-CASE');
    const items = page.locator('.autocomplete-item:visible');
    await expect(items.nth(1)).toContainText('Case (Rød <b>)');
    await items.nth(1).click();
    await expect.poll(() => opened.length).toBe(1);
    expect(opened[0].searchParams.get('vare_id')).toBe('20');
    expect(opened[0].searchParams.get('variant_stregkode')).toBe('VAR20RED');
});
