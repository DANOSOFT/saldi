/* 20261207 CDX/ASR Refresh verified billing status without interrupting the open ledger or starting a payment. */
(function () {
  'use strict';
  const banner = document.getElementById('billing-notice');
  if (!banner) return;
  const shell = banner.closest('.home-section');
  new ResizeObserver(() => {
    shell.style.setProperty('--billing-notice-height', (banner.hidden ? 0 : banner.offsetHeight + 6) + 'px');
  }).observe(banner);
  let busy = false;
  async function refresh() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const response = await fetch('billingNotice.php', { credentials: 'same-origin', cache: 'no-store' });
      const data = response.ok ? await response.json() : null;
      const notice = data && data.notice;
      if (!notice) { banner.hidden = true; return; }
      const url = new URL(notice.url);
      if (url.protocol !== 'https:') { banner.hidden = true; return; }
      const link = banner.querySelector('[data-billing-link]');
      link.href = url.href;
      link.textContent = notice.enrol ? banner.dataset.enrol : banner.dataset.pay;
      banner.querySelector('[data-billing-enrol]').hidden = !notice.enrol;
      const due = String(notice.due).split('-').reverse().join('.');
      const values = [notice.number, (notice.amount_ore / 100).toLocaleString(document.documentElement.lang || 'da-DK', { minimumFractionDigits: 2, maximumFractionDigits: 2 }), notice.currency, due];
      let valueIndex = 0;
      banner.querySelector('[data-billing-invoice]').textContent = banner.dataset.invoice.replace(/%s/g, () => String(values[valueIndex++]));
      banner.hidden = false;
    } catch (e) {
      banner.hidden = true;
    } finally {
      busy = false;
    }
  }
  refresh();
  window.setInterval(refresh, 60000);
  window.addEventListener('focus', refresh);
  document.addEventListener('visibilitychange', refresh);
}());
