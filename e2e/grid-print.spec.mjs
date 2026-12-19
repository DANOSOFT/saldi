// e2e/grid-print.spec.mjs - A printed list has every row of the page shown, not only those that fit the window.
//
// The lists scroll their rows inside a box as high as the window. On paper that box was one sheet high, so Print side
// on Lager » Varer printed about 27 of 119 items (SST-1166). includes/grid/printStyle.php lets the box grow on paper.
// The order lists also fix their pager and totals to the window, which printed them on top of rows on every sheet.
//
// The spec opens the real pages, puts 119 rows in the grid in the browser (nothing is stored) and prints to PDF.
//
// PREREQUISITES: see e2e/workflow.spec.mjs.
//
// History:
// 20261218 CL/MJ SST-1166 Created.

import { test, expect } from "@playwright/test";
import { login, logout, captureDialogs } from "./support/app.mjs";

const ROWS = 119;
const ROW_HEIGHT = 30;
const PAGES = {
  Varer: "/saldi/lager/lister/vareliste.php",
  Debitorer: "/saldi/debitor/debitor.php",
  Debitorordrer: "/saldi/debitor/ordreliste.php",
  Kreditorordrer: "/saldi/kreditor/ordreliste.php",
  Kontospecifikation: "/saldi/finans/kontospec.php?kontonr=1000&kontonavn=x",
};

/** Replace the grid's rows with ROWS rows of a known height. */
async function fillGrid(page) {
  await page.evaluate(({ rows, height }) => {
    const body = document.querySelector(".datatable-wrapper .datatable tbody");
    const filler = body.querySelector("tr.filler-row");
    body.querySelectorAll("tr:not(.filler-row)").forEach((row) => row.remove());
    for (let i = 1; i <= rows; i++) {
      const row = document.createElement("tr");
      row.innerHTML = `<td style="height:${height}px">row ${i}</td>`;
      body.insertBefore(row, filler);
    }
  }, { rows: ROWS, height: ROW_HEIGHT });
}

/** What would hide rows on paper: boxes around the rows that cut them off, and elements fixed on top of them. */
async function hidesRows(page) {
  return page.evaluate(() => {
    const label = (el) => `${el.tagName.toLowerCase()}#${el.id}.${el.className}`;
    const found = [];
    for (let el = document.querySelector(".datatable"); el; el = el.parentElement) {
      if (getComputedStyle(el).overflowY !== "visible" && el.scrollHeight > el.clientHeight + 1) found.push(`cut off by ${label(el)}`);
    }
    if (getComputedStyle(document.querySelector(".datatable tbody")).maxHeight !== "none") found.push("cut off by tbody's max-height");
    for (const el of document.querySelectorAll("body *")) {
      if (getComputedStyle(el).position === "fixed" && el.getClientRects().length) found.push(`covered by ${label(el)}`);
    }
    return found;
  });
}

for (const [name, url] of Object.entries(PAGES)) {
  test(`${name} prints every row of a list longer than the window`, async ({ page }) => {
    captureDialogs(page);
    await login(page);
    try {
      await page.goto(url);
      await fillGrid(page);
      expect((await hidesRows(page)).join(), "on screen the rows still scroll in their box").toContain("cut off by");

      await page.emulateMedia({ media: "print" });
      expect(await hidesRows(page), "nothing hides rows on paper").toEqual([]);

      const pdf = (await page.pdf({ format: "A4" })).toString("latin1");
      const sheets = (pdf.match(/\/Type\s*\/Page\b/g) ?? []).length;
      expect(sheets, "the rows take several sheets").toBeGreaterThanOrEqual(3);
    } finally {
      await page.emulateMedia({ media: null });
      await logout(page);
    }
  });
}
