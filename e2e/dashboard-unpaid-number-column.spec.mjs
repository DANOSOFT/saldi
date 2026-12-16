// 20261216 CL/MMR SST-1140 Oversigt, Ubetalte salgsfakturaer: the number column shows its heading and «Bilag <nr>» uncut,
//                 and on a narrow screen the customer stays readable and the whole amount can be scrolled into view inside the card.
// The card's table is drawn with the real stylesheets and fonts, and the translated texts come from importfiler/tekster_keyed.tsv.
// Needs no server or login: the page and its files are served by page.route().
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const root = new URL('../', import.meta.url);
const keyed = Object.fromEntries(readFileSync(new URL('importfiler/tekster_keyed.tsv', root), 'utf8').split('\n')
    .filter(line => line.startsWith('dashboard.unpaid.'))
    .map(line => { const [key, ...texts] = line.split('\t'); return [key, texts]; }));
const languages = { da: 0, en: 1, no: 2 };

function card(lang) {
    const i = languages[lang];
    const heading = keyed['dashboard.unpaid.number_heading'][i];
    const voucher = keyed['dashboard.unpaid.voucher'][i].replace('%s', '777001');
    const row = (nr, customer) => `<tr><td><a href='#'>${nr}</a></td><td>${customer}</td><td>10-01-2026</td><td class='dt-num'>1.234.567,89</td>`
        + `<td><i class='db-dot sw-late'></i><span class='db-age'>4232 dage over</span></td></tr>`;
    return `<!doctype html><html lang='${lang}'><head><meta charset='utf-8'>`
        + `<link rel='stylesheet' href='/css/saldi-fonts.css'><link rel='stylesheet' href='/css/saldi-theme.css'><link rel='stylesheet' href='/css/dashboard.css'>`
        + `</head><body><div class='dash'><section class='blk db-sec' style='--w:1'><div class='db-unp'>`
        + `<div class='db-unp-l'><div class='db-lbl'>I alt</div><div class='db-val'><span>1.234.567,89 kr</span></div>`
        + `<table class='dt db-grp'><thead><tr><th>Forfaldsgruppe</th><th class='dt-num'>Antal</th><th class='dt-num'>Beløb</th></tr></thead>`
        + `<tbody><tr><td><i class='db-dot sw-late'></i>Forfalden over 15 dage</td><td class='dt-num'>12</td><td class='dt-num'>1.234.567,89</td></tr></tbody></table></div>`
        + `<div class='db-unp-r'><div class='db-inv-scroll'><table class='dt dt-fixed db-inv' id='unpTbl'><colgroup><col class='c-nr'><col><col class='c-due'><col class='c-amt'><col class='c-st'></colgroup>`
        + `<thead><tr><th>${heading}</th><th>Kunde</th><th>Forfald</th><th class='dt-num'>Beløb</th><th>Status</th></tr></thead>`
        + `<tbody>${row(voucher, 'Kunde A/S')}${row('2026001234', 'Kunde B ApS')}</tbody></table></div>`
        + `<div class='db-unp-f'><a class='db-link' href='#'>Vis alle (12)</a><span class='db-grow'></span>`
        + `<span>Ikke-udlignede indbetalinger og kreditnotaer: <b>-50,00 kr</b></span><a class='db-link' href='#'>Udlign</a></div>`
        + `</div></div></section></div></body></html>`;
}

async function open(page, lang, width) {
    await page.setViewportSize({ width, height: 800 });
    await page.route('http://saldi.test/**', route => {
        const path = new URL(route.request().url()).pathname;
        if (path === '/') {
            return route.fulfill({ contentType: 'text/html; charset=utf-8', body: card(lang) });
        }
        const type = path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : 'application/octet-stream';
        return route.fulfill({ contentType: type, body: readFileSync(new URL('.' + path, root)) });
    });
    await page.goto('http://saldi.test/');
    await page.evaluate(() => document.fonts.ready);
}

/**
 * Cells of the number column whose text does not fit, the customer column's width, and amount cells that stay outside
 * the visible part of the card even with the list scrolled all the way to the right, and footer links that move with the
 * scroll or leave the card.
 */
function measure(page) {
    return page.evaluate(() => {
        const table = document.getElementById('unpTbl');
        const pane = table.closest('.db-inv-scroll');
        const links = () => [...document.querySelectorAll('.db-unp-f a')].map(a => a.getBoundingClientRect());
        const linksBefore = links();
        const card = table.closest('section');
        const cut = [...table.querySelectorAll('tr > :first-child')]
            .filter(cell => cell.scrollWidth > cell.clientWidth)
            .map(cell => `${cell.textContent} ${cell.scrollWidth}>${cell.clientWidth}`);
        pane.scrollLeft = pane.scrollWidth;
        const box = pane.getBoundingClientRect();
        const visibleLeft = Math.max(box.left + pane.clientLeft, card.getBoundingClientRect().left, 0);
        const visibleRight = Math.min(box.left + pane.clientLeft + pane.clientWidth, card.getBoundingClientRect().right, window.innerWidth);
        const hidden = [...table.querySelectorAll('tbody td.dt-num')]
            .filter(cell => {
                const r = cell.getBoundingClientRect();
                return cell.scrollWidth > cell.clientWidth || r.right > visibleRight + 0.5 || r.left < visibleLeft - 0.5;
            })
            .map(cell => `${cell.textContent} ${Math.round(cell.getBoundingClientRect().right)}>${Math.round(visibleRight)}`);
        const cardBox = card.getBoundingClientRect();
        const moved = links().map((r, i) => (Math.abs(r.left - linksBefore[i].left) > 0.5 || r.left < cardBox.left || r.right > cardBox.right + 0.5)
            ? `${document.querySelectorAll('.db-unp-f a')[i].textContent} ${Math.round(linksBefore[i].left)}->${Math.round(r.left)}` : '').filter(Boolean);
        return { cut, hidden, moved, customer: table.querySelector('thead th:nth-child(2)').getBoundingClientRect().width };
    });
}

for (const lang of Object.keys(languages)) {
    for (const width of [1440, 1280, 1100, 600, 560, 390, 375, 360]) {
        test(`number column fits its heading and a voucher in ${lang} at ${width} px`, async ({ page }) => {
            await open(page, lang, width);
            const { cut, hidden, moved, customer } = await measure(page);
            expect(cut).toEqual([]);
            expect(hidden).toEqual([]);
            expect(moved).toEqual([]);
            expect(customer).toBeGreaterThan(100);
        });
    }
}
