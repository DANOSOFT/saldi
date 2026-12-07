// 20261207 CDX/ASR The actual shell renders overdue billing without covering the ledger; a paid response removes it.
import { test, expect } from '@playwright/test';
import { e2eConfig, missingE2eConfiguration } from './config.mjs';

const missing = missingE2eConfiguration();
const base = process.env.SALDI_BILLING_NOTICE_BASE;
test.skip(missing.length > 0 || !base, 'Requires SALDI_BILLING_NOTICE_BASE and an isolated administrator account in SALDI_E2E_*');

test('administrator billing banner fits desktop/mobile and disappears when paid', async ({ page }) => {
  const { account, user, password } = e2eConfig();
  let notice = { number: '12345', due: '2026-01-01', amount_ore: 62375, currency: 'DKK', enrol: true,
    url: 'https://billing.example.invalid/finans/api/stripe/faktura.php?o=42' };
  await page.route('**/index/billingNotice.php', route => route.fulfill({ json: { notice } }));
  page.on('dialog', dialog => dialog.accept());
  await page.goto(`${base}/index/index.php`);
  await page.locator('input[name="regnskab"]').fill(account);
  await page.locator('input[name="brugernavn"]').fill(user);
  await page.locator('input[name="password"]').fill(password);
  await page.getByRole('button', { name: 'Login' }).click();
  const forceLogout = page.locator('input[name="force_logout"]');
  if (await forceLogout.isVisible().catch(() => false)) await forceLogout.click();
  const banner = page.locator('#billing-notice');
  await expect(banner).toBeVisible({ timeout: 20000 });
  await expect(banner).toContainText('12345');
  await expect(banner.getByRole('link')).toHaveText('Betal og tilknyt kort');
  await expect(banner.getByRole('link')).toHaveAttribute('target', '_blank');
  for (const width of [1440, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await expect.poll(async () => page.evaluate(() => {
      const notice = document.getElementById('billing-notice').getBoundingClientRect();
      const frame = document.getElementById('iframe_a').getBoundingClientRect();
      return notice.right <= innerWidth + 1 && frame.top >= notice.bottom && frame.bottom <= innerHeight + 1 && frame.height > 100;
    })).toBe(true);
  }
  notice = null;
  await page.evaluate(() => window.dispatchEvent(new Event('focus')));
  await expect(banner).toBeHidden();
});
