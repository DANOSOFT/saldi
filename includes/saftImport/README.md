# SAF-T import (finans/saftImport.php)

20261212 CDX/AST — Whole-file limits and draft projection.

Reads a Danish SAF-T Financial file (1.0, 2.0 or 2.1, validated against the unchanged ERST XSD in `xsd/`) and stages
it as unposted kassekladder plus master data. It never posts: the user reviews the kladder and posts them through
the normal Bogfør page.

## What is imported

| File section | Saldi target |
|---|---|
| Header (company, period, currency) | checks only: DKK, period inside the active fiscal year |
| MasterFiles/GeneralLedgerAccounts | `kontoplan` (new accounts; descriptions of existing ones), opening balance kladde |
| MasterFiles/Customers, Suppliers | `adresser` art D / K (renumbered when the number is taken by another party) |
| MasterFiles/TaxTable | report only: mapped to existing VAT groups, nothing is created or changed |
| GeneralLedgerEntries | one kassekladde per journal (split at 1,000 lines), all lines VAT-free (`momsfri`) |

## What is not imported

Taxonomies, UOMTable, AnalysisTypeTable, Products, PhysicalStock, Owners, Assets and SourceDocuments are read past.
When a file has any of them, the preview names them in a warning, so nothing is dropped without the user seeing it.
Line-level CurrencyAmount is not stored (amounts are imported in DKK); the preview says how many lines carry a
foreign currency. Draft dates follow TransactionDate, not ValueDate. Keep the original as the audit source:
line dimensions, VAT treatment and open items are not recreated. Review account types and party groups before posting.

## Refused as a whole (nothing is written)

The preview shows a blocking conflict and no confirm button when:

- the file has more than `SaftImportPlan::MAX_TRANSACTION_LINES` (50,000) GL lines, or one transaction or the opening voucher has more than
  1,000 lines;
- an account description or party name contains `<`, or a journal id or journal description contains `<` or `'`.
  `finans/bogfor.php` prints these texts unescaped on the posting confirmation, so they are refused here instead;
- any other precondition fails (tenant already has postings, earlier import still present, unknown accounts,
  unbalanced transactions, amount overflow, fiscal year not active, ...).

There is no partial import and no truncation.

## Provider-assisted path (proposed; Danosoft to confirm the support procedure)

Keep the original file, including every section listed under "What is not imported". With customer approval,
support should validate the original, reconcile counts and balances, and request a corrected complete file
for a fresh tenant. Do not feed successive fragments to this page: it refuses prior import drafts or postings.
Oversized cases require a separate reviewed staging procedure, reconciliation and customer sign-off before
any manual posting. This page does not implement that procedure.
