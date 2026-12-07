# Automatic customer payment notice

The shared ledger shell shows a payment banner when the billing account confirms an overdue, unpaid invoice. Only active users with the **Administrator** role see it; legacy users without a role need the full administrator rights string. Employees and auditor sessions receive no billing details from the session endpoint.

The banner links to the existing signed invoice payment page. That page handles Stripe payment and consent to save a card. A card enrolment invitation appears only when the invoice supports it. Merely viewing or refreshing the notice starts no payment and sends no mail.

## Admin setup

In **Admin panel → customer ledger → Betalingsbesked i kundens regnskab**, enter the exact customer account number from the billing ledger's debtor card. Check the returned company name and invoice before leaving the setting enabled. Name/CVR searches and internal address IDs do not choose the recipient of a payment notice.

The switch is enabled by default, but an unmapped ledger receives no notice. Turn it off to exempt that customer ledger. The mapping and switch are stored in the **master database**, in `settings` with `var_grp=billing_notice` and `var_name=ledger_<regnskab.id>`. Tenant settings cannot override them. No schema migration is required.

The notice does not schedule, cancel or perform account closure or reopening. Existing `regnskab.lukkes` and `regnskab.lukket` remain controlled by the account settings.

## Installation dependency

Both the customer-facing installation and the installation serving the billing ledger need this change before the integration can be used. The latter must serve the authenticated read endpoint:

`GET restapi/endpoints/v1/debitor/payment-notice/index.php?customer=<account-number>`

The caller uses the admin panel's existing master `settings` group `internal_api`: `saldi_api_user`, `saldi_api_pass`, and `saldi_api_account`. The API user needs access to `debitor.ordre` in the billing account. Optional `saldi_api_base` selects another HTTPS installation; the default is `https://ssl3.saldi.dk/finans/restapi/endpoints/v1`. Credentials stay on the server, TLS certificates are verified, and redirects are not followed.

Stripe must already be configured and armed in the billing ledger, with its existing `public_base_url` and signed-link secret. The invoice URL must use the same HTTPS host and port as the configured API. A missing route, invalid credentials, unavailable billing service or invalid payment link suppresses the customer notice; the admin card says that status cannot be fetched.

This feature was prepared in `asr/feat/admin-payment-notice`, based on `redesign`. No server deployment or ssl12 directory change is part of this work.

## Status calculation

- Only issued debtor invoices with an outstanding open item are considered. Older unpaid invoices remain eligible even if newer invoices are paid.
- The earliest overdue invoice is shown, with the amount due **before today**, using the existing invoice balance calculation. Instalments due today or later are excluded from that overdue amount.
- Recorded bank settlements, credits and successful Stripe payments remove the notice. In-flight card payments are excluded even before their journal entry is posted.
- Partial payments and split settlement residuals use the remaining amount. An unallocated payment/credit, an unconvertible currency balance, or a disputed/refunded/unmapped card payment suppresses an uncertain warning.
- The browser refreshes every 60 seconds while visible and on focus. The server caches a result for up to 60 seconds per session and customer/API configuration. Recorded payments therefore clear after refresh/cache expiry. A bank transfer must first be recorded in Saldi.

## Verification

Automated coverage lives in:

- `tests/includes/BillingNoticeClientTest.test.php`: opt-out, cache/customer separation, outages and response/link validation.
- `tests/includes/BillingNoticeMasterTest.test.php`: master/tenant separation, mapping persistence, rollback on a missing ledger, API configuration ownership and unchanged closure settings. Each database is freshly UUID-owned.
- `tests/stripe/StripeBillingNoticeTest.php`: overdue timing, bank/card settlement, partial payment, credit notes, split residuals, unallocated payments, exceptional payment states and administrator access.
- `e2e/billing-notice.spec.mjs`: the real administrator shell with a controlled status response, desktop/mobile layout and disappearance after payment. Requires an isolated administrator through `SALDI_E2E_*` and `SALDI_BILLING_NOTICE_BASE`.

The local HTTP check also exercised the real admin POST/303 redirect, CSRF rejection without a write, saved opt-out, administrator and employee session endpoints, and authenticated/anonymous REST requests. These checks used a disposable local PostgreSQL/PHP stack with no access to production or Stripe.

Verified on 2026-12-07: 51 PHPUnit tests / 448 assertions passed (billing notice plus existing Stripe page, dunning and smoke coverage), 13 HTTP checks passed, the desktop/mobile Playwright test passed, and repository guardrails passed against `origin/redesign`. PHPUnit reported two existing metadata deprecations, with no failed tests.

Manual acceptance after deployment to a test installation:

| Area | Scenario | Expected result |
| --- | --- | --- |
| Admin panel and `includes/billingNotice.php` | Map a known debtor with an overdue invoice, save, then reopen the card | Exact customer name and invoice; setting persists |
| Admin opt-out | Disable for that ledger while its administrator has the ledger open | Banner disappears on the next refresh; another customer is unaffected |
| `index/main.php` and `index/billingNotice.php` | Sign in as administrator, employee and auditor; try the JSON URL directly | Only the administrator receives the invoice link/details |
| Existing invoice payment page | Follow the banner button | Correct company's invoice, amount and existing Stripe flow; opening the page does not charge a card |
| `stripeBillingNotice.php` | Settle the fixture invoice or complete a test-mode card payment, then refresh after cache expiry | Banner disappears; no second payment request |
| Billing API availability | Temporarily use an invalid API base in the isolated setup | Admin shows unavailable; customer gets no debt warning |

Use test-mode Stripe and isolated accounts for acceptance; do not send real customer invoices or charge cards for these checks.
