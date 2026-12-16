// 20260907 CDX/LH Exercise the real autocomplete script with typed historical counter-accounts.
// 20261027 CL/LH An invoice pick's "Fortryd" puts back the momskode of the side it puts back (PR #848 review).
// 20261027 CL/LH (CodeRabbit, #890) A failed earlier VAT lookup must not clear the code a newer lookup of the same account set.
// 20261103 CL/LH SD-796 An invoice in another currency than the line fills Beløb and Valuta; one in the line's currency still offers them.
// 20261207 CL/MMR SST-1022 A pick in the lookup moves the cursor past Moms (tabindex -1), a hidden column and a disabled field, as Tab does.
// 20261216 CL/MMR SST-1047 "Opret kreditor" stays under the recent postings when a kreditor search finds nothing, and only then.
import { test, expect } from '@playwright/test';
import { fileURLToPath } from 'node:url';

const script = fileURLToPath(new URL('../../javascript/accountAutocomplete.js', import.meta.url));
const styles = fileURLToPath(new URL('../../css/accountAutocomplete.css', import.meta.url));

async function openForm(page, side, initialType, rows, lookup = false) {
    const accountField = side === 'debet' ? 'debe1' : 'kred1';
    const typeField = side === 'debet' ? 'd_ty1' : 'k_ty1';
    await page.route('http://saldi.test/**', route => {
        if (route.request().url().includes('accountSearch.php')) {
            return route.fulfill({ json: { results: [{ kontonr: '990003', beskrivelse: 'Lookup account', moms: 'K1' }] } });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><body>
            <form id="kassekladde">
            <input name="d_ty1" value="F"><input name="debe1">
            <select name="dvat1"><option value=""></option><option value="K1">K1</option></select>
            <input name="k_ty1" value="F"><input name="kred1">
            <select name="kvat1"><option value=""></option><option value="K1">K1</option></select>
            <input name="belo1"><input type="checkbox" name="moms1">
            </form></body></html>` });
    });
    await page.goto('http://saldi.test/finans/kassekladde.php');
    await page.locator(`[name=${typeField}]`).fill(initialType);
    await page.locator(`[name=${accountField}]`).evaluate((input, options) => {
        input.dataset.lastPostings = JSON.stringify({ heading: 'Recent counter-accounts', rows: options.rows });
        window.saldiAutocompleteOptions = { showLastPostings: options.rows.length > 0, showAccountLookup: options.lookup };
    }, { rows, lookup });
    await page.addScriptTag({ path: script });
}

for (const side of ['debet', 'kredit']) {
    for (const accountType of ['D', 'K', 'F']) {
        test(`${side} historical ${accountType} selection updates account type and VAT`, async ({ page }) => {
            const accountField = side === 'debet' ? 'debe1' : 'kred1';
            const typeField = side === 'debet' ? 'd_ty1' : 'k_ty1';
            const vatField = side === 'debet' ? 'dvat1' : 'kvat1';
            const initialType = accountType === 'F' ? 'K' : 'F';
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await openForm(page, side, initialType, [
                { kontonr: '990003', art: accountType, dato: '07-09-2025', bilag: '10', tekst: 'Prior payment' },
            ]);
            await page.locator(`[name=${accountField}]`).click();
            const suggestion = page.locator('.account-autocomplete-last-posting-item:visible');
            const suggestionText = await suggestion.innerText();
            await suggestion.click();
            await expect(page.locator(`[name=${accountField}]`)).toHaveValue('990003');
            await expect(page.locator(`[name=${typeField}]`)).toHaveValue(accountType);
            expect(suggestionText).toContain(`${accountType} 990003`);
            await expect(page.locator(`[name=${vatField}]`)).toHaveValue(accountType === 'F' ? 'K1' : '');
            expect(errors).toEqual([]);
        });
    }
}

test('arrow keys move one row and Enter keeps the highlighted supplier type', async ({ page }) => {
    await openForm(page, 'kredit', 'F', [
        { kontonr: '4000', art: 'F', tekst: 'Expense' },
        { kontonr: '990003', art: 'K', tekst: 'Supplier' },
    ]);
    const field = page.locator('[name=kred1]');
    await field.click();
    await expect(page.locator('.account-autocomplete-last-posting-item:visible')).toHaveCount(2);
    await field.press('ArrowDown');
    await expect(page.locator('.account-autocomplete-item.selected:visible')).toHaveAttribute('data-kontonr', '4000');
    await field.press('ArrowDown');
    await expect(page.locator('.account-autocomplete-item.selected:visible')).toHaveAttribute('data-kontonr', '990003');
    await field.press('Enter');
    await expect(field).toHaveValue('990003');
    await expect(page.locator('[name=k_ty1]')).toHaveValue('K');
});

test('ordinary supplier lookup retains the selected account type', async ({ page }) => {
    await openForm(page, 'kredit', 'K', [], true);
    const field = page.locator('[name=kred1]');
    await field.fill('990003');
    await page.locator('.account-autocomplete-item[data-kontonr="990003"]:visible').click();
    await expect(field).toHaveValue('990003');
    await expect(page.locator('[name=k_ty1]')).toHaveValue('K');
});

// A journal line as kassekladde.php prints it: each Moms select has tabindex="-1", so Tab goes from Debet to the
// Kredit type field and from Kredit to Fakturanr. options.hideTypes hides the type fields' column (as the gear can
// hide a column), and options.disableInvoice disables Fakturanr.
async function openJournalLine(page, options = {}) {
    await page.route('http://saldi.test/**', route => {
        if (route.request().url().includes('accountSearch.php')) {
            return route.fulfill({ json: { results: [{ kontonr: '1000', beskrivelse: 'Lookup account', moms: 'K1', accountType: 'F' }] } });
        }
        const typeCell = options.hideTypes ? ' style="display:none"' : '';
        const invoiceState = options.disableInvoice ? ' disabled' : '';
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><body>
            <form id="kassekladde"><table><tr>
            <td><input name="besk1"></td>
            <td${typeCell}><input name="d_ty1"></td><td><input name="debe1"></td>
            <td><select name="dvat1" tabindex="-1"><option value=""></option><option value="K1">K1</option></select></td>
            <td${typeCell}><input name="k_ty1"></td><td><input name="kred1"></td>
            <td><select name="kvat1" tabindex="-1"><option value=""></option><option value="K1">K1</option></select></td>
            <td><input type="hidden" name="fakt_id1"><input name="fakt1"${invoiceState}></td><td><input name="belo1"></td>
            </tr></table></form></body></html>` });
    });
    await page.goto('http://saldi.test/finans/kassekladde.php');
    await page.evaluate(() => { window.saldiAutocompleteOptions = { showLastPostings: false, showAccountLookup: true }; });
    await page.addScriptTag({ path: script });
}

// Where the cursor lands after a pick, for each side, by mouse and by arrow down + Enter
const tabTargets = [
    { name: 'the next field', options: {}, debet: 'k_ty1', kredit: 'fakt1' },
    { name: 'past a hidden column and a disabled field', options: { hideTypes: true, disableInvoice: true }, debet: 'kred1', kredit: 'belo1' },
];
for (const target of tabTargets) {
    for (const side of ['debet', 'kredit']) {
        for (const how of ['click', 'Enter']) {
            test(`${side} lookup pick by ${how} skips Moms and moves to ${target.name}`, async ({ page }) => {
                await openJournalLine(page, target.options);
                const field = page.locator(`[name=${side === 'debet' ? 'debe1' : 'kred1'}]`);
                await field.click();
                await field.fill('1000');
                const item = page.locator('.account-autocomplete-item[data-kontonr="1000"]:visible');
                await expect(item).toHaveCount(1);
                if (how === 'click') {
                    await item.click();
                } else {
                    await field.press('ArrowDown');
                    await expect(page.locator('.account-autocomplete-item.selected:visible')).toHaveAttribute('data-kontonr', '1000');
                    await field.press('Enter');
                }
                await expect(field).toHaveValue('1000');
                await expect(page.locator(`[name=${target[side]}]`)).toBeFocused();
            });
        }
    }
}

test('a failed earlier VAT lookup does not clear the code a newer lookup of the same account set', async ({ page }) => {
    await openForm(page, 'kredit', 'F', []);
    // The first VAT lookup is held and then fails; every later one is answered at once.
    let releaseFirst;
    const firstHeld = new Promise(resolve => { releaseFirst = resolve; });
    let lookups = 0;
    await page.route(url => url.pathname.endsWith('/accountSearch.php') && url.searchParams.get('exact') === '1', async route => {
        lookups++;
        if (lookups === 1) {
            await firstHeld;
            return route.abort();
        }
        return route.fulfill({ json: { results: [{ kontonr: '990003', beskrivelse: 'Lookup account', moms: 'K1' }] } });
    });
    // Keep every request the page starts, so the test can wait until all of them have settled.
    await page.evaluate(() => {
        const realFetch = window.fetch;
        window.startedFetches = [];
        window.fetch = function () {
            const request = realFetch.apply(this, arguments);
            window.startedFetches.push(request);
            return request;
        };
    });
    const setAccount = value => page.locator('[name=kred1]').evaluate((input, accountNo) => {
        input.value = accountNo;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }, value);

    await setAccount('990003');
    await expect.poll(() => lookups).toBe(1);
    await setAccount('');
    await setAccount('990003');
    await expect(page.locator('[name=kvat1]')).toHaveValue('K1');
    expect(lookups).toBe(2);

    releaseFirst();
    await page.evaluate(async () => {
        await Promise.allSettled(window.startedFetches);
        await new Promise(resolve => setTimeout(resolve, 0));
    });
    await expect(page.locator('[name=kvat1]')).toHaveValue('K1');
});

// A journal line with Kredit F 1610 and a momskode the user chose (E1; the account's default is K1), and an open
// post for debitor 91033. The account search answers the finance VAT lookup a little late, as the server does.
// options.invoice and options.line change the open post and the line; options.baseCurrency is the page's saldiBaseCurrency.
async function openInvoiceLine(page, options = {}) {
    const invoice = { amount: 1000, valuta: 'DKK', ...options.invoice };
    const line = { kred: '1610', belo: '1.000,00', valu: 'DKK', ...options.line };
    await page.route('http://saldi.test/**', async route => {
        const url = route.request().url();
        if (url.includes('invoiceSearch.php')) {
            return route.fulfill({ json: { results: [{
                faktnr: '7012', amount: invoice.amount, kontonr: '91033', art: 'D', firmanavn: 'Kunde A/S',
                valuta: invoice.valuta, offsetAccount: '58000', transdate: '2026-10-01',
            }] } });
        }
        if (url.includes('accountSearch.php')) {
            await new Promise(resolve => setTimeout(resolve, 200));
            return route.fulfill({ json: { results: [{ kontonr: '1610', beskrivelse: 'Finance account', moms: 'K1' }] } });
        }
        const vat = '<option value=""></option><option value="K1">K1</option><option value="E1">E1</option>';
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><body>
            <form id="kassekladde">
            <input name="besk1" value="Indbetaling"><input name="d_ty1" value="F"><input name="debe1" value="58000">
            <select name="dvat1">${vat}</select>
            <input name="k_ty1" value="F"><input name="kred1" value="${line.kred}">
            <select name="kvat1">${vat}</select>
            <input name="fakt1"><input name="belo1" value="${line.belo}"><input name="valu1" value="${line.valu}">
            <input type="checkbox" name="moms1">
            </form></body></html>` });
    });
    await page.goto('http://saldi.test/finans/kassekladde.php');
    await page.locator('[name=kvat1]').selectOption('E1');
    if (options.baseCurrency) {
        await page.evaluate(baseCurrency => { window.saldiBaseCurrency = baseCurrency; }, options.baseCurrency);
    }
    await page.addStyleTag({ path: styles });
    await page.addScriptTag({ path: script });
    const fakt = page.locator('[name=fakt1]');
    await fakt.click();
    await fakt.pressSequentially('7012');
    await page.locator('.account-autocomplete-item[data-faktnr="7012"]:visible').click();
    if (line.kred) await expect(page.locator('[name=kred1]')).toHaveClass(/autofill-conflict/);
}

test('invoice pick: Fortryd after "Brug fakturaens værdier" puts back the side\'s own momskode', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await openInvoiceLine(page);
    await page.locator('.autofill-notice-action', { hasText: 'Brug fakturaens værdier' }).click();
    await expect(page.locator('[name=k_ty1]')).toHaveValue('D');
    await expect(page.locator('[name=kred1]')).toHaveValue('91033');
    await expect(page.locator('[name=kvat1]')).toHaveValue('');

    // Putting F 1610 back starts the account's finance VAT lookup; its answer (K1) must not replace E1
    const answered = page.waitForResponse(response => response.url().includes('type=finance'));
    await page.locator('.autofill-notice-action', { hasText: 'Fortryd' }).click();
    await answered;
    await page.waitForTimeout(100);
    expect(await page.locator('[name=k_ty1]').inputValue()).toBe('F');
    expect(await page.locator('[name=kred1]').inputValue()).toBe('1610');
    expect(await page.locator('[name=kvat1]').inputValue()).toBe('E1');
    expect(errors).toEqual([]);
});

test('invoice pick: Fortryd from the restored account field keeps the side\'s own momskode', async ({ page }) => {
    await openInvoiceLine(page);
    await page.locator('.autofill-notice-action', { hasText: 'Brug fakturaens værdier' }).click();
    await expect(page.locator('[name=kvat1]')).toHaveValue('');
    // The cursor is in Kredit when Fortryd is clicked: leaving it must not look up F 1610's default code
    await page.locator('[name=kred1]').focus();
    await page.keyboard.press('Escape');
    await expect(page.locator('[name=kred1]')).toBeFocused();
    await page.locator('.autofill-notice-action', { hasText: 'Fortryd' }).click();
    await expect(page.locator('[name=fakt1]')).toBeFocused();
    await page.waitForTimeout(600);
    expect(await page.locator('[name=kred1]').inputValue()).toBe('1610');
    expect(await page.locator('[name=kvat1]').inputValue()).toBe('E1');
});

// MEDshop's case: a bank import line in DKK with an empty Kredit, and an invoice in SEK
const sekOnDkkLine = { baseCurrency: 'DKK', invoice: { amount: 27170, valuta: 'SEK' }, line: { kred: '', belo: '18.383,22', valu: 'DKK' } };

test('invoice pick: an invoice in another currency fills Beløb and Valuta without "Brug fakturaens værdier"', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await openInvoiceLine(page, sekOnDkkLine);
    await expect(page.locator('[name=belo1]')).toHaveValue('27170,00');
    await expect(page.locator('[name=valu1]')).toHaveValue('SEK');
    await expect(page.locator('[name=kred1]')).toHaveValue('91033');
    await expect(page.locator('.autofill-notice')).toContainText('Beløb');
    await expect(page.locator('.autofill-notice')).toContainText('Valuta');
    await expect(page.locator('.autofill-notice-conflict')).toHaveCount(0);
    await expect(page.locator('.autofill-conflict')).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('invoice pick: Fortryd after an invoice in another currency puts the line\'s amount and currency back', async ({ page }) => {
    await openInvoiceLine(page, sekOnDkkLine);
    await expect(page.locator('[name=valu1]')).toHaveValue('SEK');
    await page.locator('.autofill-notice-action', { hasText: 'Fortryd' }).click();
    await expect(page.locator('[name=belo1]')).toHaveValue('18.383,22');
    await expect(page.locator('[name=valu1]')).toHaveValue('DKK');
    await expect(page.locator('[name=kred1]')).toHaveValue('');
});

test('invoice pick: an empty Valuta counts as the base currency', async ({ page }) => {
    await openInvoiceLine(page, { ...sekOnDkkLine, line: { kred: '', belo: '18.383,22', valu: '' } });
    await expect(page.locator('[name=belo1]')).toHaveValue('27170,00');
    await expect(page.locator('[name=valu1]')).toHaveValue('SEK');
    await expect(page.locator('.autofill-notice-conflict')).toHaveCount(0);
});

test('invoice pick: in the line\'s currency a different amount is kept and offered (a partial payment)', async ({ page }) => {
    await openInvoiceLine(page, { baseCurrency: 'DKK', invoice: { amount: 1000, valuta: 'DKK' }, line: { kred: '', belo: '600,00', valu: 'DKK' } });
    await expect(page.locator('[name=belo1]')).toHaveValue('600,00');
    await expect(page.locator('[name=belo1]')).toHaveClass(/autofill-conflict/);
    await expect(page.locator('.autofill-notice-conflict')).toContainText('Beløb 1.000,00');
    await page.locator('.autofill-notice-action', { hasText: 'Brug fakturaens værdier' }).click();
    await expect(page.locator('[name=belo1]')).toHaveValue('1000,00');
});

// SST-1047: a journal line whose Debet field has recent postings (options.rows) and a kreditorFromCvr.js stand-in.
// accountSearch.php answers options.results; window.createKreditorDialog keeps what openDialog() was given.
async function openCreateKreditorLine(page, options) {
    await page.route('http://saldi.test/**', route => {
        if (route.request().url().includes('accountSearch.php')) {
            return route.fulfill({ json: { results: options.results || [] } });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><body>
            <form id="kassekladde">
            <input name="d_ty1"><input name="debe1">
            <select name="dvat1" tabindex="-1"><option value=""></option></select>
            <input name="k_ty1" value="F"><input name="kred1" value="26202">
            <select name="kvat1" tabindex="-1"><option value=""></option></select>
            <input name="belo1">
            </form></body></html>` });
    });
    await page.goto('http://saldi.test/finans/kassekladde.php');
    await page.locator('[name=d_ty1]').fill(options.type);
    await page.locator('[name=debe1]').evaluate((input, opts) => {
        input.dataset.lastPostings = JSON.stringify({ heading: 'Sidste 5 posteringer for konto: 26202', rows: opts.rows });
        window.saldiAutocompleteOptions = { showLastPostings: true, showAccountLookup: opts.lookup };
        window.saldiKreditorCvr = { texts: { create: 'Opret kreditor' } };
        window.kreditorFromCvr = {
            openDialog: function (dialogOptions) {
                window.createKreditorDialog = dialogOptions;
            }
        };
    }, { rows: options.rows, lookup: options.lookup });
    await page.addScriptTag({ path: script });
}

const recentPostings = [{ kontonr: '26202', art: 'F', dato: '24-11-2026', bilag: '775', tekst: 'Prior payment' }];

test('kreditor search without a match shows "Opret kreditor" under the recent postings', async ({ page }) => {
    await openCreateKreditorLine(page, { type: 'K', rows: recentPostings, lookup: true });
    await page.locator('[name=debe1]').fill('al company');
    const button = page.locator('.account-autocomplete-create-kreditor:visible');
    await expect(button).toHaveCount(1);
    await expect(page.locator('.account-autocomplete-last-posting-item:visible')).toHaveCount(1);
    // The button comes after the recent postings table
    const buttonBelowTable = await button.evaluate(el => {
        const table = el.closest('.account-autocomplete-dropdown').querySelector('.account-autocomplete-table');
        return !!(table && (table.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING));
    });
    expect(buttonBelowTable).toBe(true);
    await button.click();
    const company = await page.evaluate(() => window.createKreditorDialog && window.createKreditorDialog.company);
    expect(company).toEqual({ firmanavn: 'al company' });
    // Only a created kreditor goes into the field
    await expect(page.locator('[name=debe1]')).toHaveValue('al company');
    await page.evaluate(() => window.createKreditorDialog.onCreated({ kontonr: '30001' }));
    await expect(page.locator('[name=debe1]')).toHaveValue('30001');
});

test('eight digits under the recent postings open the dialog with a CVR number', async ({ page }) => {
    await openCreateKreditorLine(page, { type: 'K', rows: recentPostings, lookup: true });
    await page.locator('[name=debe1]').fill('12345678');
    await page.locator('.account-autocomplete-create-kreditor:visible').click();
    const company = await page.evaluate(() => window.createKreditorDialog.company);
    expect(company).toEqual({ cvrnr: '12345678' });
});

const noCreateButton = [
    { name: 'with the account lookup off', type: 'K', lookup: false, results: [], text: 'al company' },
    { name: 'when a kreditor matches', type: 'K', lookup: true, results: [{ kontonr: '30001', beskrivelse: 'Al Company ApS' }], text: 'al company' },
    { name: 'on a finance search', type: 'F', lookup: true, results: [], text: 'al company' },
    { name: 'on a debitor search', type: 'D', lookup: true, results: [], text: 'al company' },
];
for (const scenario of noCreateButton) {
    test(`recent postings show no "Opret kreditor" ${scenario.name}`, async ({ page }) => {
        await openCreateKreditorLine(page, { type: scenario.type, rows: recentPostings, lookup: scenario.lookup, results: scenario.results });
        const searched = scenario.lookup ? page.waitForResponse(response => response.url().includes('accountSearch.php')) : null;
        await page.locator('[name=debe1]').fill(scenario.text);
        await searched;
        // Let the debounced search or its answer render before checking for the absent button
        await page.waitForTimeout(500);
        await expect(page.locator('.account-autocomplete-last-posting-item:visible')).toHaveCount(1);
        await expect(page.locator('.account-autocomplete-create-kreditor')).toHaveCount(0);
    });
}

test('recent postings show no "Opret kreditor" for an empty search', async ({ page }) => {
    await openCreateKreditorLine(page, { type: 'K', rows: recentPostings, lookup: true });
    await page.locator('[name=debe1]').click();
    await page.waitForTimeout(500);
    await expect(page.locator('.account-autocomplete-last-posting-item:visible')).toHaveCount(1);
    await expect(page.locator('.account-autocomplete-create-kreditor')).toHaveCount(0);
});

test('without recent postings a kreditor search without a match still shows "Opret kreditor"', async ({ page }) => {
    await openCreateKreditorLine(page, { type: 'K', rows: [], lookup: true });
    await page.locator('[name=debe1]').fill('al company');
    await expect(page.locator('.account-autocomplete-no-results:visible')).toHaveCount(1);
    await expect(page.locator('.account-autocomplete-create-kreditor:visible')).toHaveCount(1);
});
