// 20261126 CDX/NTR Exercise the generated POS delivery script in the browser, including date clearing.
// 20261207 CL/MJ SD-878 A product click waits for the save, a date cleared segment by segment is saved, and a failed save is shown.
// 20261209 CL/MJ SD-878 A date save that failed is not posted again when the cashier leaves the field.
//                A held click also waits for a change made while it was held.
// 20261214 CL/MJ SD-878 A keypad button is not held, and after a failed save a click still saves a changed delivery.

import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { test, expect } from "@playwright/test";

const root = fileURLToPath(new URL("../", import.meta.url));
const code = "$_SESSION = []; require getcwd() . '/debitor/pos_ordre_includes/saleDeliveryFields.php'; echo pos_sale_delivery_script(42);";

// CI's PHP container generates the actual script; Playwright executes it on the host.
function deliveryScript() {
  const [command, args] = process.env.CI
    ? ["docker", ["compose", "exec", "-T", "-w", "/var/www/html/saldi", "web", "php", "-r", code]]
    : ["php", ["-r", code]];
  return execFileSync(command, args, { cwd: root, encoding: "utf8" }).replace(/<\/?script>/g, "");
}

// The till's sale header as pos_render_sale_delivery_fields() prints it, and a product button that,
// like the real ones, leaves the page by a link (recorded here instead of navigating).
test.beforeEach(async ({ page }) => {
  await page.setContent(`<form>
    <span class="pos-levering" data-fejl="NOT SAVED"><select name="leveringsvalg_id" onchange="posLeveringGem(this)">
      <option value="" data-type="taget_med">Taken along</option>
      <option value="3" data-type="levering" selected>Delivery</option>
      <option value="4" data-type="afhentning">Pickup</option>
    </select></span>
    <span id="pos-levdato" class="pos-levdato"><input type="date" name="oensket_levdato" value="2099-01-01" onchange="posLeveringGem(this)" onblur="posLeveringGem(this)"></span>
  </form>
  <span id="product" onclick="window.clicks.push('product after ' + window.answered + ' answers')">Product</span>`);
  await page.evaluate(() => {
    window.deliveryRequests = [];
    window.clicks = [];
    window.alerts = [];
    window.answered = 0;
    window.hold = null;
    window.answer = () => ({ ok: true, json: async () => ({ ok: true }) });
    window.alert = (text) => window.alerts.push(text);
    window.fetch = async (url, options) => {
      window.deliveryRequests.push({ ...Object.fromEntries(options.body.entries()), keepalive: options.keepalive === true });
      if (window.hold) await window.hold;
      try {
        return window.answer();
      } finally {
        window.answered++;
      }
    };
  });
  await page.addScriptTag({ content: deliveryScript() });
});

const requests = (page) => page.evaluate(() => window.deliveryRequests.map(({ keepalive, ...sent }) => sent));
const settled = (page) => page.evaluate(() => window.posLeveringKoe);
const clicks = (page) => page.evaluate(() => window.clicks);

// Holds every save until window.release() is called.
async function holdSaves(page) {
  await page.evaluate(() => { window.hold = new Promise((resolve) => { window.release = resolve; }); });
}

test("clearing a wished delivery date sends an empty value", async ({ page }) => {
  const date = page.locator('[name="oensket_levdato"]');
  await date.evaluate((input) => { input.value = ""; });
  await date.dispatchEvent("change");
  await settled(page);
  expect(await requests(page)).toEqual([{ id: "42", leveringsvalg_id: "3", oensket_levdato: "" }]);
});

test("an incomplete native date does not clear the stored date", async ({ page }) => {
  // Native date controls expose an empty value with badInput while a date is incomplete.
  const date = page.locator('[name="oensket_levdato"]');
  await date.evaluate((input) => {
    Object.defineProperty(input, "validity", { value: { badInput: true } });
    input.value = "";
  });
  await date.dispatchEvent("change");
  expect(await requests(page)).toEqual([]);
});

test("a complete past date reaches server validation", async ({ page }) => {
  const date = page.locator('[name="oensket_levdato"]');
  await date.evaluate((input) => { input.value = "2000-01-01"; });
  await date.dispatchEvent("change");
  await settled(page);
  expect(await requests(page)).toEqual([{ id: "42", leveringsvalg_id: "3", oensket_levdato: "2000-01-01" }]);
});

test("a product clicked while a delivery change is saving waits for the save", async ({ page }) => {
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.click("#product");
  expect(await clicks(page)).toEqual([]);
  await page.evaluate(() => window.release());
  await expect.poll(() => clicks(page)).toEqual(["product after 1 answers"]);
  expect(await requests(page)).toEqual([{ id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" }]);
});

test("a held click also waits for a delivery change made while it was held", async ({ page }) => {
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.click("#product");
  await page.selectOption('[name="leveringsvalg_id"]', "");
  await page.evaluate(() => window.release());
  await expect.poll(() => clicks(page)).toEqual(["product after 2 answers"]);
  expect(await requests(page)).toEqual([
    { id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" },
    { id: "42", leveringsvalg_id: "", oensket_levdato: "" },
  ]);
});

test("a click released after 3 seconds first sends the newest change that was still queued", async ({ page }) => {
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.selectOption('[name="leveringsvalg_id"]', "");
  await page.click("#product");
  await expect.poll(() => clicks(page), { timeout: 6000 }).toEqual(["product after 0 answers"]);
  expect(await requests(page)).toEqual([
    { id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" },
    { id: "42", leveringsvalg_id: "", oensket_levdato: "" },
  ]);
});

test("a product click with nothing to save goes straight through", async ({ page }) => {
  await page.click("#product");
  expect(await clicks(page)).toEqual(["product after 0 answers"]);
  expect(await requests(page)).toEqual([]);
});

test("every save survives the page being left, and the last state is sent on pagehide", async ({ page }) => {
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.selectOption('[name="leveringsvalg_id"]', "");
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pagehide")));
  expect(await requests(page)).toEqual([
    { id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" },
    { id: "42", leveringsvalg_id: "", oensket_levdato: "" },
  ]);
  expect(await page.evaluate(() => window.deliveryRequests.every((r) => r.keepalive))).toBe(true);
});

test("a date cleared segment by segment is saved before the product click goes on", async ({ page }) => {
  // Chrome fires change only for the first cleared segment (value '' with badInput); clearing the
  // last segment fires nothing.
  await holdSaves(page);
  await page.focus('[name="oensket_levdato"]');
  await page.keyboard.press("Backspace");
  await page.keyboard.press("ArrowRight");
  await page.keyboard.press("Backspace");
  await page.keyboard.press("ArrowRight");
  await page.keyboard.press("Backspace");
  await page.click("#product");
  expect(await clicks(page)).toEqual([]);
  expect(await requests(page)).toEqual([{ id: "42", leveringsvalg_id: "3", oensket_levdato: "" }]);
  await page.evaluate(() => window.release());
  await expect.poll(() => clicks(page)).toEqual(["product after 1 answers"]);
});

test("a year still being typed is not sent", async ({ page }) => {
  // Chrome takes each digit of the year as a whole date (year 2, 20, 202), and the server would
  // refuse each as passed, one alert after the other.
  await page.locator('[name="oensket_levdato"]').evaluate((input) => { input.value = ""; });
  await page.focus('[name="oensket_levdato"]');
  await page.keyboard.type("12312027");
  await page.keyboard.press("Tab");
  await settled(page);
  expect(await requests(page)).toEqual([{ id: "42", leveringsvalg_id: "3", oensket_levdato: "2027-12-31" }]);
});

test("a partly cleared date keeps the stored date", async ({ page }) => {
  await page.focus('[name="oensket_levdato"]');
  await page.keyboard.press("Backspace");
  await page.click("#product");
  expect(await clicks(page)).toEqual(["product after 0 answers"]);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await settled(page);
  expect(await requests(page)).toEqual([{ id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" }]);
});

const answers = [
  ["a refused security token", "() => ({ ok: false, json: async () => ({ ok: false, succes: false, message: 'csrf' }) })", ["NOT SAVED"]],
  ["an answer that is not JSON", "() => ({ ok: true, json: async () => { throw new SyntaxError('not JSON'); } })", ["NOT SAVED"]],
  ["no answer at all", "() => { throw new TypeError('Failed to fetch'); }", ["NOT SAVED"]],
  ["a refusal with its own text", "() => ({ ok: true, json: async () => ({ ok: false, error: 'Past' }) })", ["Past"]],
  ["a saved change", "() => ({ ok: true, json: async () => ({ ok: true }) })", []],
];
for (const [name, answer, alerts] of answers) {
  test(`the cashier sees what happened with ${name}`, async ({ page }) => {
    await page.evaluate((source) => { window.answer = (0, eval)(source); }, answer);
    await page.selectOption('[name="leveringsvalg_id"]', "4");
    await settled(page);
    expect(await page.evaluate(() => window.alerts)).toEqual(alerts);
  });
}

test("after a failed save the clicks go straight through without posting again", async ({ page }) => {
  await page.evaluate(() => { window.answer = () => ({ ok: false, json: async () => ({ ok: false, message: "csrf" }) }); });
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await settled(page);
  await page.click("#product");
  await page.click("#product");
  expect(await clicks(page)).toEqual(["product after 1 answers", "product after 1 answers"]);
  expect(await requests(page)).toHaveLength(1);
  expect(await page.evaluate(() => window.alerts)).toEqual(["NOT SAVED"]);
  // Leaving the page does not post the failed state again, but still sends a change made since.
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pagehide")));
  expect(await requests(page)).toHaveLength(1);
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true })));
  await page.evaluate(() => { document.querySelector('[name="leveringsvalg_id"]').value = "3"; });
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pagehide")));
  expect(await requests(page)).toEqual([
    { id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" },
    { id: "42", leveringsvalg_id: "3", oensket_levdato: "2099-01-01" },
  ]);
});

test("a date save that failed while the field still has focus is not posted again when the cashier leaves it", async ({ page }) => {
  await page.evaluate(() => { window.answer = () => ({ ok: false, json: async () => ({ ok: false, message: "csrf" }) }); });
  const date = page.locator('[name="oensket_levdato"]');
  await date.focus();
  await date.evaluate((input) => { input.value = "2099-02-02"; input.dispatchEvent(new Event("change")); });
  await settled(page);
  await page.click("#product");
  expect(await clicks(page)).toEqual(["product after 1 answers"]);
  expect(await requests(page)).toHaveLength(1);
  expect(await page.evaluate(() => window.alerts)).toEqual(["NOT SAVED"]);
});

test("a held click on an element without click() still reaches its button", async ({ page }) => {
  await page.evaluate(() => {
    document.getElementById("product").insertAdjacentHTML("beforeend",
      '<svg width="20" height="20"><rect id="icon" width="20" height="20"></rect></svg>');
  });
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.click("#icon");
  expect(await clicks(page)).toEqual([]);
  await page.evaluate(() => window.release());
  await expect.poll(() => clicks(page)).toEqual(["product after 1 answers"]);
});

test("a save that fails after the page was left shows nothing", async ({ page }) => {
  await page.evaluate(() => { window.answer = () => { throw new TypeError("Failed to fetch"); }; });
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pagehide")));
  await page.evaluate(() => window.release());
  await settled(page);
  expect(await page.evaluate(() => window.alerts)).toEqual([]);
});

test("a keypad button is not held while a save is pending", async ({ page }) => {
  await page.evaluate(() => {
    window.pos_ordre = {};
    document.body.insertAdjacentHTML("beforeend",
      `<input type="button" id="ryd" value="Ryd" onclick="pos_ordre.svar = window.clicks.push('ryd after ' + window.answered + ' answers')">`);
  });
  await holdSaves(page);
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await page.click("#ryd");
  expect(await clicks(page)).toEqual(["ryd after 0 answers"]);
  await page.evaluate(() => window.release());
  await settled(page);
  expect(await requests(page)).toHaveLength(1);
});

test("after a failed save a click still saves a date cleared since", async ({ page }) => {
  await page.evaluate(() => { window.answer = () => ({ ok: false, json: async () => ({ ok: false, message: "csrf" }) }); });
  await page.selectOption('[name="leveringsvalg_id"]', "4");
  await settled(page);
  await page.evaluate(() => { window.answer = () => ({ ok: true, json: async () => ({ ok: true }) }); });
  // Cleared part by part: the field fires no change event.
  await page.locator('[name="oensket_levdato"]').evaluate((input) => { input.value = ""; });
  await page.click("#product");
  await expect.poll(() => clicks(page)).toEqual(["product after 2 answers"]);
  expect(await requests(page)).toEqual([
    { id: "42", leveringsvalg_id: "4", oensket_levdato: "2099-01-01" },
    { id: "42", leveringsvalg_id: "4", oensket_levdato: "" },
  ]);
  expect(await page.evaluate(() => window.alerts)).toEqual(["NOT SAVED"]);
});
