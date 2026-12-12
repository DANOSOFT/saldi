// 20261203 CL/MMR SD-890 The journal's account lookup with one or two characters in a debitor/kreditor field: it asks
//                 accountSearch.php, shows the accounts that start with two characters and says that three search the whole name.
//                 One character, or a term without a letter or digit, is refused by accountSearch.php, and the lookup says why.
// Self-contained: the journal line is a stub page and accountSearch.php is answered by page.route, so it needs neither the
// docker stack nor the seeded login, and it runs with the rest of e2e/ in CI. The script is the real accountAutocomplete.js.
import { test, expect } from '@playwright/test';
import { fileURLToPath } from 'node:url';

const script = fileURLToPath(new URL('../javascript/accountAutocomplete.js', import.meta.url));
const styles = fileURLToPath(new URL('../css/accountAutocomplete.css', import.meta.url));

const hint = 'Søger kun på begyndelsen af kontonr. og navn. Skriv mindst 3 tegn for at søge i hele navnet.';

// accountSearch.php's answers by search term; a short term's answer says it only matched the start (match 'prefix')
const answers = {
    ew: { results: [{ id: 1, kontonr: '69990', beskrivelse: 'EWII Bredbånd A/S', type: 'kreditor' }],
        pagination: { page: 1, limit: 50, total: 1, hasMore: false, match: 'prefix', minLength: 3 } },
    ewi: { results: [{ id: 1, kontonr: '69990', beskrivelse: 'EWII Bredbånd A/S', type: 'kreditor' },
            { id: 2, kontonr: '69992', beskrivelse: 'Jensen EWII Service', type: 'kreditor' }],
        pagination: { page: 1, limit: 50, total: 2, hasMore: false } },
    zq: { results: [], pagination: { page: 1, limit: 50, total: 0, hasMore: false, match: 'prefix', minLength: 3 } },
    e: { results: [], pagination: { page: 1, limit: 50, total: null, hasMore: false, minLength: 3, minPrefixLength: 2, refused: 'too_short' } },
    '--': { results: [], pagination: { page: 1, limit: 50, total: null, hasMore: false, minLength: 3, minPrefixLength: 2, refused: 'no_letter_or_digit' } },
    1: { results: [{ kontonr: '1010', beskrivelse: 'Salg', moms: '', genvej: '', saldo: 0, kontotype: 'D', type: 'finance' },
            { kontonr: '2100', beskrivelse: 'Varekøb', moms: '', genvej: '', saldo: 0, kontotype: 'D', type: 'finance' }],
        pagination: { page: 1, limit: 50, total: 2, hasMore: false } },
};

/**
 * A journal line with Debet's type set to `type`, the real accountAutocomplete.js, and accountSearch.php answered from
 * `answers`. Resolves to the searches the lookup sent, as {search, type, count}.
 */
async function openLine(page, type, { lastPostings = [], translations = { prefixSearchHint: hint.replace('3', '%s') } } = {}) {
    const searches = [];
    await page.route('http://saldi.test/**', route => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith('/accountSearch.php')) {
            const search = url.searchParams.get('search');
            searches.push({ search, type: url.searchParams.get('type'), count: url.searchParams.get('count') });
            return route.fulfill({ json: answers[search] ?? { results: [], pagination: { page: 1, limit: 50, total: 0, hasMore: false } } });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head><meta charset="utf-8"></head><body>
            <form id="kassekladde"><input name="d_ty1" value="${type}"><input name="debe1"><input name="k_ty1" value="F"><input name="kred1">
            <input name="belo1"></form>
            <script>
            window.saldiTranslations = Object.assign({ noResults: 'Ingen resultater', close: 'Luk', selectCreditor: 'Vælg Kreditor',
                selectDebtor: 'Vælg Debitor', selectAccount: 'Vælg Konto', accountNo: 'Kontonr.', companyName: 'Firmanavn' },
                ${JSON.stringify(translations)});
            window.saldiAutocompleteOptions = { showLastPostings: ${lastPostings.length > 0}, showAccountLookup: true };
            </script></body></html>` });
    });
    await page.goto('http://saldi.test/finans/kassekladde.php');
    await page.locator('[name=debe1]').evaluate((input, rows) => {
        input.dataset.lastPostings = JSON.stringify({ heading: 'Sidste 5 posteringer for konto: 26202', rows });
    }, lastPostings);
    await page.addStyleTag({ path: styles });
    await page.addScriptTag({ path: script });
    return searches;
}

const panel = page => page.locator('.account-autocomplete-dropdown:visible');

test('two characters in a kreditor field show the kreditors that start with them, and three search the whole name', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const searches = await openLine(page, 'K');
    const field = page.locator('[name=debe1]');

    await field.click();
    await field.pressSequentially('ew');
    await expect(panel(page).locator('.account-autocomplete-item[data-kontonr="69990"]')).toBeVisible();
    await expect(panel(page).locator('.account-autocomplete-hint')).toHaveText(hint);
    expect(searches.at(-1)).toEqual({ search: 'ew', type: 'kreditor', count: '1' });

    await field.pressSequentially('i');
    await expect(panel(page).locator('.account-autocomplete-item[data-kontonr="69992"]')).toBeVisible();
    await expect(panel(page).locator('.account-autocomplete-hint'), 'from three characters the whole name is searched').toHaveCount(0);
    expect(searches.at(-1)).toEqual({ search: 'ewi', type: 'kreditor', count: '1' });

    await panel(page).locator('.account-autocomplete-item[data-kontonr="69990"]').click();
    await expect(field).toHaveValue('69990');
    expect(errors).toEqual([]);
});

test('no kreditor starts with the two characters: the lookup says why, also above the last postings', async ({ page }) => {
    const searches = await openLine(page, 'K', {
        lastPostings: [{ kontonr: '5810', art: 'F', dato: '01-11-2026', bilag: '17', tekst: 'Internet' }],
    });
    const field = page.locator('[name=debe1]');

    await field.click();
    await field.pressSequentially('zq');
    await expect(panel(page).locator('.account-autocomplete-hint')).toHaveText(hint);
    await expect(panel(page).locator('.account-autocomplete-last-posting-item[data-kontonr="5810"]')).toBeVisible();
    expect(searches.at(-1)).toEqual({ search: 'zq', type: 'kreditor', count: '1' });
});

test('one character in a debitor field is refused, and the lookup says to type two (Danish text on a page without it)', async ({ page }) => {
    const searches = await openLine(page, 'D', { translations: {} });
    const field = page.locator('[name=debe1]');

    await field.click();
    await field.pressSequentially('e');
    await expect(panel(page).locator('.account-autocomplete-hint')).toHaveText('Skriv mindst 2 tegn for at søge.');
    await expect(panel(page).locator('.account-autocomplete-item')).toHaveCount(0);
    expect(searches.at(-1)).toEqual({ search: 'e', type: 'debitor', count: '1' });
});

test('a term without a letter or digit is refused, and the lookup says why, also above the last postings', async ({ page }) => {
    const searches = await openLine(page, 'K', {
        lastPostings: [{ kontonr: '5810', art: 'F', dato: '01-11-2026', bilag: '17', tekst: 'Internet' }],
        translations: { letterOrDigitHint: 'Type a letter or a digit to search.' },
    });
    const field = page.locator('[name=debe1]');

    await field.click();
    await field.pressSequentially('--');
    await expect(panel(page).locator('.account-autocomplete-hint')).toHaveText('Type a letter or a digit to search.');
    await expect(panel(page).locator('.account-autocomplete-last-posting-item[data-kontonr="5810"]')).toBeVisible();
    expect(searches.at(-1)).toEqual({ search: '--', type: 'kreditor', count: '1' });
});

test('a finance account is still found anywhere in the number, without the hint', async ({ page }) => {
    const searches = await openLine(page, 'F');
    const field = page.locator('[name=debe1]');

    await field.click();
    await field.pressSequentially('1');
    await expect(panel(page).locator('.account-autocomplete-item[data-kontonr="2100"]')).toBeVisible();
    await expect(panel(page).locator('.account-autocomplete-hint')).toHaveCount(0);
    expect(searches.at(-1)).toEqual({ search: '1', type: 'finance', count: '1' });
});
