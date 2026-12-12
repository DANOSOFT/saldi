# SAF-T import (finans/saftImport.php)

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
foreign currency.

## Refused as a whole (nothing is written)

The preview shows a blocking conflict and no confirm button when:

- the file has more than `SaftImportPlan::MAX_TRANSACTION_LINES` (50,000) lines, or one transaction has more than
  1,000 lines;
- an account description or party name contains `<`, or a journal id or journal description contains `<` or `'`.
  `finans/bogfor.php` prints these texts unescaped on the posting confirmation, so they are refused here instead;
- any other precondition fails (tenant already has postings, earlier import still present, unknown accounts,
  unbalanced transactions, amount overflow, fiscal year not active, ...).

There is no partial import and no truncation.

## Provider-assisted path (proposed; Danosoft to confirm the support procedure)

A refused file is handled by Saldi support: support receives the original file, cleans or splits it with the
customer (for example one file per fiscal year, or corrected texts), and imports the parts through this same page,
or stages the data with the customer's approval. The customer keeps the original file as documentation for the
sections listed under "What is not imported".
