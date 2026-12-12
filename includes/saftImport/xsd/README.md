# Danish SAF-T Financial XSD Schemas

20261212 CDX/AST — Validate against the supplied version without editing its rules.

These schemas are unmodified copies of the official public Erhvervsstyrelsen (Danish Business Authority) Danish SAF-T Financial XSD files (`targetNamespace="urn:StandardAuditFile-Taxation-Financial:DK"`):

- `Danish_SAF-T_Financial_Schema_v_1_0.xsd` — copied from ERST `Danish_SAF-T_Financial_Schema_v_1_0.xml` (SAF-T DK v1.0)
- `Danish_SAF-T_Financial_Schema_v_2_0.xsd` — copied from ERST `Danish_SAF-T_Financial_Schema_v_2_0.xml` (SAF-T DK v2.0)
- `Danish_SAF-T_Financial_Schema_v_2_1.xsd` — copied from ERST `Danish_SAF-T_Financial_Schema_v_2_1.xsd` (SAF-T DK v2.1)

Used by `includes/saftImport/SaftReader.php` for streaming XSD validation via `XMLReader::setSchema()`.
