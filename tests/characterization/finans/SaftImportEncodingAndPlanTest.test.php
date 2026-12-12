<?php
// --- tests/characterization/finans/SaftImportEncodingAndPlanTest.test.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Add focused PHPUnit tests for LATIN9 text conversion, StandardAccountID type derivation, and VAT report classification.
// 20261129 CL/LH Add regression tests for currency, account collisions, amount overflow, primo, non-postable accounts, >1000-line tx, reversed dates, fiscal-year group scoping, huge party IDs, exact standard account map, rate-only VAT ambiguity, and pending-upload TTL/sweep.
// 20261129 CL/LH Update offline dbSnapshot shape to prior_import_kladde_ids and add B1 double-import guard unit test.
// 20261129 CL/LH Pass active fiscal year in offline plan tests and add B3 active-year enforcement unit test.
// 20261129 CL/LH Add B6 unit test verifying private pending-upload directory outside install root, 0700/0600 permissions, refusal inside install root, and sweep.
// 20261212 CDX/AST Refuse texts finans/bogfor.php prints unescaped and list the file sections that are not imported.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/saftImport/SaftTextEncoding.php';
require_once __DIR__ . '/../../../includes/saftImport/SaftImportPlan.php';
require_once __DIR__ . '/../../../includes/saftImport/SaftPendingUploads.php';

final class SaftImportEncodingAndPlanTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = array();

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = array();
    }
    /**
     * Test 6: LATIN9 (ISO-8859-15) conversion path preserves Danish characters (æøå, ÆØÅ) and Euro (€) losslessly.
     */
    public function testLatin9ConversionRoundTripsDanishCharactersAndEuro(): void
    {
        $utf8 = 'Åbningsbalance: Østerbro Bageri & Café - æøå ÆØÅ €';

        $latin9Bytes = SaftTextEncoding::toDb($utf8, 'LATIN9');
        self::assertNotSame($utf8, $latin9Bytes);
        // Verify exact ISO-8859-15 single-byte encodings for æ (0xE6), ø (0xF8), å (0xE5), Æ (0xC6), Ø (0xD8), Å (0xC5), € (0xA4).
        self::assertStringContainsString("\xE6\xF8\xE5", $latin9Bytes);
        self::assertStringContainsString("\xC6\xD8\xC5", $latin9Bytes);
        self::assertStringContainsString("\xA4", $latin9Bytes);

        $decoded = SaftTextEncoding::fromDb($latin9Bytes, 'LATIN9');
        self::assertSame($utf8, $decoded);
        self::assertStringContainsString('Åbningsbalance: Østerbro Bageri & Café', $decoded);
        self::assertStringContainsString('æøå ÆØÅ €', $decoded);

        // Pure Danish + Euro string round-trips identically.
        $danishOnly = 'København Ø, Nykøbingvej, Århus — æøå ÆØÅ €';
        $pure = 'København Ø, Nykøbingvej, Århus, æøå ÆØÅ €';
        self::assertSame($pure, SaftTextEncoding::fromDb(SaftTextEncoding::toDb($pure, 'LATIN9'), 'LATIN9'));

        // UTF8 tenant keeps UTF-8 bytes unchanged.
        self::assertSame($danishOnly, SaftTextEncoding::toDb($danishOnly, 'UTF8'));
        self::assertSame($danishOnly, SaftTextEncoding::fromDb($danishOnly, 'UTF8'));
        $this->expectExceptionMessage('uden tab');
        SaftTextEncoding::toDb($danishOnly, 'LATIN9');
    }

    public function testOversizePartyBlocksEntireImport(): void
    {
        $path = $this->writeMinimalSaft21(['customers' => [['id' => '1001', 'name' => 'Kunde']]]);
        file_put_contents($path, str_replace('>Vej<', '>' . str_repeat('Ø', 60) . '<', file_get_contents($path)));
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
        self::assertFalse($plan['can_import']);
        self::assertStringContainsString('overstiger 60 tegn', implode(' ', $plan['blocking_conflicts']));
    }

    public function testTruncateUtf8AndCvrExtractionAndPortablePlaceholders(): void
    {
        $trunc = SaftTextEncoding::truncateUtf8('Århus Østergade 12345', 10);
        self::assertTrue($trunc['truncated']);
        self::assertSame('Århus Øste', $trunc['value']);
        self::assertSame(10, mb_strlen($trunc['value'], 'UTF-8'));

        $noTrunc = SaftTextEncoding::truncateUtf8('Odense', 60);
        self::assertFalse($noTrunc['truncated']);
        self::assertSame('Odense', $noTrunc['value']);

        self::assertSame('19551101', SaftImportPlan::extractCvrNumber(array(
            'tax_registrations' => array(array('tax_registration_number' => 'DK19551101')),
            'cvr' => '19552101',
        )));
        self::assertSame('10150817', SaftImportPlan::extractCvrNumber(array(
            'tax_registrations' => array(),
            'cvr' => '10150817',
        )));

        self::assertSame('$1, $2, $3', SaftTextEncoding::placeholderList(3, 'postgresql'));
        self::assertSame('?, ?, ?', SaftTextEncoding::placeholderList(3, 'mysqli'));
    }

    public function testDerivesKontotypeFromErstStandardAccountId(): void
    {
        self::assertSame(array('kontotype' => 'D', 'derived' => true), SaftImportPlan::deriveKontotype('1010'));
        self::assertSame(array('kontotype' => 'D', 'derived' => true), SaftImportPlan::deriveKontotype('3810'));
        self::assertSame(array('kontotype' => 'S', 'derived' => true), SaftImportPlan::deriveKontotype('5010'));
        self::assertSame(array('kontotype' => 'S', 'derived' => true), SaftImportPlan::deriveKontotype('6956'));
        self::assertSame(array('kontotype' => 'S', 'derived' => true), SaftImportPlan::deriveKontotype('8070'));
        self::assertSame(array('kontotype' => 'D', 'derived' => false), SaftImportPlan::deriveKontotype(null));
        self::assertSame(array('kontotype' => 'D', 'derived' => false), SaftImportPlan::deriveKontotype('999'));
    }

    public function testVatReportClassifiesEntydigFlertydigAndIngen(): void
    {
        $planner = new SaftImportPlan();
        $fixture = __DIR__ . '/fixtures/saft/saft_v2_0.xml';

        // Snapshot 1: one SM 25% group -> entydig.
        $baseSnapshot = array(
            'transaktioner_count' => 0,
            'prior_import_kladde_ids' => array(),
            'active_regnaar' => 1,
            'fiscal_years' => array(
                array('kodenr' => 1, 'beskrivelse' => '2026', 'start' => '2026-01-01', 'end' => '2026-12-31'),
            ),
            'party_groups' => array(
                'DG' => array(array('kodenr' => 1, 'beskrivelse' => 'Debitorer', 'fiscal_year' => 1)),
                'KG' => array(array('kodenr' => 1, 'beskrivelse' => 'Kreditorer', 'fiscal_year' => 1)),
            ),
            'existing_adresser' => array('D' => array(), 'K' => array()),
            'kontoplan_by_fy' => array(1 => array()),
        );

        $snapEntydig = $baseSnapshot;
        $snapEntydig['vat_groups'] = array(
            array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms 25%', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
            array('art' => 'KM', 'kode' => 'K', 'kodenr' => 1, 'beskrivelse' => 'Købsmoms 25%', 'account' => '7740', 'rate' => '25', 'fiscal_year' => 1),
        );
        $plan1 = $planner->build($fixture, $snapEntydig);
        self::assertCount(1, $plan1['vat_report']);
        self::assertSame('entydig', $plan1['vat_report'][0]['status']);

        // Snapshot 2: two SM 25% groups -> flertydig.
        $snapFlertydig = $baseSnapshot;
        $snapFlertydig['vat_groups'] = array(
            array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms A', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
            array('art' => 'SM', 'kode' => 'S', 'kodenr' => 2, 'beskrivelse' => 'Salgsmoms B', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
        );
        $plan2 = $planner->build($fixture, $snapFlertydig);
        self::assertSame('flertydig', $plan2['vat_report'][0]['status']);

        // Snapshot 3: no SM 25% group -> ingen.
        $snapIngen = $baseSnapshot;
        $snapIngen['vat_groups'] = array(
            array('art' => 'KM', 'kode' => 'K', 'kodenr' => 1, 'beskrivelse' => 'Købsmoms 25%', 'account' => '7740', 'rate' => '25', 'fiscal_year' => 1),
        );
        $plan3 = $planner->build($fixture, $snapIngen);
        self::assertSame('ingen', $plan3['vat_report'][0]['status']);
    }

    /**
     * SAFT-04: Valid file with non-DKK DefaultCurrencyCode (EUR) must be refused before writing.
     */
    public function testRefusesNonDkkDefaultCurrencyCode(): void
    {
        $path = $this->writeMinimalSaft21(array('default_currency' => 'EUR'));
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());

        self::assertTrue($plan['valid_xml']);
        self::assertFalse($plan['can_import']);
        $joined = implode("\n", $plan['blocking_conflicts']);
        self::assertStringContainsString('EUR', $joined);
        self::assertStringContainsString('DKK', $joined);
    }

    /**
     * SAFT-05: Leading-zero AccountID collisions ('1' vs '0001') must be blocked while unambiguous '0001' is accepted.
     */
    public function testRefusesCanonicalAccountIdCollisionWhileAllowingUnambiguousLeadingZeros(): void
    {
        $collisionPath = $this->writeMinimalSaft21(array(
            'accounts' => array(
                array('id' => '1', 'desc' => 'Konto 1', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '0001', 'desc' => 'Konto 0001', 'std' => '6810', 'type' => 'Asset'),
            ),
            'transactions' => array(),
        ));
        $collisionPlan = (new SaftImportPlan())->build($collisionPath, $this->defaultSnapshot());
        self::assertTrue($collisionPlan['valid_xml']);
        self::assertFalse($collisionPlan['can_import']);
        self::assertStringContainsString('0001', implode("\n", $collisionPlan['blocking_conflicts']));

        $unambiguousPath = $this->writeMinimalSaft21(array(
            'accounts' => array(
                array('id' => '0001', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '0002', 'desc' => 'Bank', 'std' => '6810', 'type' => 'Asset'),
            ),
            'transactions' => array(
                array(
                    'id' => 'T1',
                    'lines' => array(
                        array('account' => '0002', 'debit' => '50.00'),
                        array('account' => '0001', 'credit' => '50.00'),
                    ),
                ),
            ),
        ));
        $okPlan = (new SaftImportPlan())->build($unambiguousPath, $this->defaultSnapshot());
        self::assertTrue($okPlan['valid_xml']);
        self::assertTrue($okPlan['can_import'], implode("\n", $okPlan['blocking_conflicts']));
    }

    /**
     * SAFT-07: Exact decimal string parsing rejects amounts exceeding NUMERIC(15,3) (12 integer digits) and PHP_INT_MAX.
     */
    public function testRefusesAmountOverflowAndFormatsExactDecimalStrings(): void
    {
        $maxParsed = SaftImportPlan::parseAmountCents('999999999999.99');
        self::assertTrue($maxParsed['ok']);
        self::assertSame(99999999999999, $maxParsed['cents']);

        $negParsed = SaftImportPlan::parseAmountCents('-10.25');
        self::assertTrue($negParsed['ok']);
        self::assertSame(-1025, $negParsed['cents']);
        self::assertSame('-10.25', SaftImportPlan::formatCents(-1025));
        self::assertSame('999999999999.99', SaftImportPlan::formatCents(99999999999999));

        $over1 = SaftImportPlan::parseAmountCents('1000000000000.00');
        self::assertFalse($over1['ok']);
        self::assertTrue($over1['overflow']);

        $over2 = SaftImportPlan::parseAmountCents('184467440737095516');
        self::assertFalse($over2['ok']);
        self::assertTrue($over2['overflow']);

        foreach (array('184467440737095516', '1000000000000.00') as $badAmount) {
            $path = $this->writeMinimalSaft21(array(
                'transactions' => array(
                    array(
                        'id' => 'OVR1',
                        'lines' => array(
                            array('account' => '6810', 'debit' => $badAmount),
                            array('account' => '1010', 'credit' => $badAmount),
                        ),
                    ),
                ),
            ));
            $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
            self::assertTrue($plan['valid_xml'], "Bad amount {$badAmount} fixture should still be XSD-valid.");
            self::assertFalse($plan['can_import'], "Overflow amount {$badAmount} must be blocked.");
            self::assertStringContainsString($badAmount, implode("\n", $plan['blocking_conflicts']));
        }
    }

    /**
     * SAFT-08: Non-zero kontoplan.primo in the matched fiscal year blocks import even with zero transaktioner.
     */
    public function testRefusesNonZeroKontoplanPrimoInMatchedFiscalYear(): void
    {
        $path = $this->writeMinimalSaft21();
        $snap = $this->defaultSnapshot();
        $snap['kontoplan_by_fy'][1] = array(
            6810 => array('kontonr' => 6810, 'beskrivelse' => 'Bank', 'kontotype' => 'S', 'moms' => '', 'map_to' => '', 'primo' => 50000.0, 'lukket' => ''),
            6940 => array('kontonr' => 6940, 'beskrivelse' => 'Egenkapital', 'kontotype' => 'S', 'moms' => '', 'map_to' => '', 'primo' => -50000.0, 'lukket' => ''),
        );

        $plan = (new SaftImportPlan())->build($path, $snap);
        self::assertTrue($plan['valid_xml']);
        self::assertFalse($plan['can_import']);
        self::assertStringContainsString('primo', strtolower(implode("\n", $plan['blocking_conflicts'])));
    }

    /**
     * SAFT-09: Opening balances or transaction lines targeting existing non-posting (H/Z/R) or closed accounts are blocked.
     */
    public function testRefusesLinesTargetingExistingNonPostableOrClosedAccounts(): void
    {
        foreach (array(
            array('kontotype' => 'H', 'lukket' => ''),
            array('kontotype' => 'Z', 'lukket' => ''),
            array('kontotype' => 'R', 'lukket' => ''),
            array('kontotype' => 'D', 'lukket' => 'on'),
        ) as $existingAttr) {
            $path = $this->writeMinimalSaft21(array(
                'accounts' => array(
                    array('id' => '4000', 'desc' => 'Overskrift', 'std' => '1010', 'type' => 'Sale'),
                    array('id' => '6810', 'desc' => 'Bank', 'std' => '6810', 'type' => 'Asset'),
                ),
                'transactions' => array(
                    array(
                        'id' => 'TX-NP',
                        'lines' => array(
                            array('account' => '6810', 'debit' => '100.00'),
                            array('account' => '4000', 'credit' => '100.00'),
                        ),
                    ),
                ),
            ));
            $snap = $this->defaultSnapshot();
            $snap['kontoplan_by_fy'][1] = array(
                4000 => array(
                    'kontonr' => 4000,
                    'beskrivelse' => 'Eksisterende 4000',
                    'kontotype' => $existingAttr['kontotype'],
                    'moms' => '',
                    'map_to' => '',
                    'primo' => 0.0,
                    'lukket' => $existingAttr['lukket'],
                ),
            );

            $plan = (new SaftImportPlan())->build($path, $snap);
            self::assertTrue($plan['valid_xml']);
            self::assertFalse($plan['can_import'], 'Account with ' . json_encode($existingAttr) . ' must block import.');
            self::assertStringContainsString('4000', implode("\n", $plan['blocking_conflicts']));
        }
    }

    /**
     * SAFT-11: A single transaction exceeding 1,000 lines (when total lines <= 50,000) is refused before writing.
     */
    public function testRefusesSingleTransactionOver1000Lines(): void
    {
        $lines = array();
        for ($i = 0; $i < 501; $i++) {
            $lines[] = array('account' => '6810', 'debit' => '1.00');
            $lines[] = array('account' => '1010', 'credit' => '1.00');
        }
        $path = $this->writeMinimalSaft21(array(
            'transactions' => array(
                array('id' => 'HUGE-TX', 'lines' => $lines),
            ),
        ));
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
        self::assertTrue($plan['valid_xml']);
        self::assertFalse($plan['can_import']);
        $joined = implode("\n", $plan['blocking_conflicts']);
        self::assertStringContainsString('1002', $joined);
        self::assertStringContainsString('1000', $joined);
    }

    /**
     * SAFT-15: Reversed SelectionStartDate > SelectionEndDate must be blocked before writing.
     */
    public function testRefusesReversedSelectionPeriodDates(): void
    {
        $path = $this->writeMinimalSaft21(array(
            'selection_start' => '2027-01-01',
            'selection_end' => '2025-12-31',
            'transactions' => array(),
        ));
        $snap = $this->defaultSnapshot();
        $snap['fiscal_years'] = array(
            array('kodenr' => 1, 'beskrivelse' => '2025-2027', 'start' => '2025-01-01', 'end' => '2027-12-31'),
        );
        $plan = (new SaftImportPlan())->build($path, $snap);
        self::assertTrue($plan['valid_xml']);
        self::assertFalse($plan['can_import']);
        self::assertNull($plan['fiscal_year']);
        self::assertStringContainsString('2027-01-01', implode("\n", $plan['blocking_conflicts']));
    }

    /**
     * SAFT-16: Party (DG/KG) and VAT groups must be scoped strictly to the matched fiscal year.
     */
    public function testScopesPartyAndVatGroupsToMatchedFiscalYear(): void
    {
        $path = $this->writeMinimalSaft21(array(
            'customers' => array(
                array('id' => '1001', 'name' => 'Kunde 2026'),
            ),
            'tax_codes' => array(
                array('code' => 'Salg25', 'std' => 'S1', 'desc' => 'Salgsmoms', 'rate' => '25'),
            ),
        ));
        $snap = $this->defaultSnapshot();
        $snap['fiscal_years'] = array(
            array('kodenr' => 1, 'beskrivelse' => '2025', 'start' => '2025-01-01', 'end' => '2025-12-31'),
            array('kodenr' => 2, 'beskrivelse' => '2026', 'start' => '2026-01-01', 'end' => '2026-12-31'),
        );
        $snap['kontoplan_by_fy'] = array(1 => array(), 2 => array());
        // Only 2025 (fiscal_year=1) has DG and SM groups; 2026 (fiscal_year=2) has none.
        $snap['party_groups'] = array(
            'DG' => array(array('kodenr' => 1, 'beskrivelse' => 'Debitorer 2025', 'fiscal_year' => 1)),
            'KG' => array(array('kodenr' => 1, 'beskrivelse' => 'Kreditorer 2025', 'fiscal_year' => 1)),
        );
        $snap['vat_groups'] = array(
            array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms 2025', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
        );

        $planMissing = (new SaftImportPlan())->build($path, $snap, 'UTF8', 'postgresql', true, 2);
        self::assertTrue($planMissing['valid_xml']);
        self::assertSame(2, $planMissing['fiscal_year']['kodenr']);
        self::assertFalse($planMissing['can_import']);
        self::assertStringContainsString('debitorgruppe', strtolower(implode("\n", $planMissing['blocking_conflicts'])));
        self::assertSame('ingen', $planMissing['vat_report'][0]['status']);

        // Adding 2026 DG and SM groups makes 2026 import succeed.
        $snap['party_groups']['DG'][] = array('kodenr' => 1, 'beskrivelse' => 'Debitorer 2026', 'fiscal_year' => 2);
        $snap['vat_groups'][] = array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms 2026', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 2);
        $planOk = (new SaftImportPlan())->build($path, $snap, 'UTF8', 'postgresql', true, 2);
        self::assertTrue($planOk['can_import'], implode("\n", $planOk['blocking_conflicts']));
        self::assertSame('entydig', $planOk['vat_report'][0]['status']);
    }

    /**
     * SAFT-17: 20-digit numeric CustomerID is preserved cleanly and subsequent alphanumeric CustomerID gets a digit-only kontonr without float scientific notation.
     */
    public function testPreservesHugeNumericCustomerIdAndRenumberAlphanumericWithoutFloatOverflow(): void
    {
        $path = $this->writeMinimalSaft21(array(
            'customers' => array(
                array('id' => '99999999999999999999', 'name' => 'Stor Kunde ApS'),
                array('id' => 'ALFA', 'name' => 'Alfa Kunde ApS'),
            ),
        ));
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
        self::assertTrue($plan['valid_xml']);
        self::assertTrue($plan['can_import'], implode("\n", $plan['blocking_conflicts']));

        $ops = $plan['customers']['operations'];
        self::assertCount(2, $ops);
        self::assertSame('99999999999999999999', $ops[0]['kontonr']);
        self::assertSame('1001', $ops[1]['kontonr']);
        self::assertMatchesRegularExpression('/^\d+$/', $ops[1]['kontonr']);
        self::assertStringNotContainsString('E', $ops[1]['kontonr']);
    }

    /**
     * SAFT-18: Unknown StandardAccountID 8888 (not in ERST Standardkontoplan) falls back to 'D' with a warning instead of 'S'.
     */
    public function testUnknownStandardAccountId8888FallsBackToDriftWithWarning(): void
    {
        self::assertSame(array('kontotype' => 'D', 'derived' => false), SaftImportPlan::deriveKontotype('8888'));

        $path = $this->writeMinimalSaft21(array(
            'accounts' => array(
                array('id' => '1010', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '8888', 'desc' => 'Ukendt standardkonto', 'std' => '8888', 'type' => 'Other'),
            ),
            'transactions' => array(),
        ));
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
        self::assertTrue($plan['valid_xml']);
        self::assertTrue($plan['can_import'], implode("\n", $plan['blocking_conflicts']));

        $acc8888 = null;
        foreach ($plan['accounts']['operations'] as $op) {
            if ((int) $op['kontonr'] === 8888) {
                $acc8888 = $op;
            }
        }
        self::assertNotNull($acc8888);
        self::assertSame('D', $acc8888['kontotype']);
        self::assertStringContainsString('8888', implode("\n", $plan['warnings']));
    }

    /**
     * SAFT-19: TaxCode with unknown VAT direction (no StandardTaxCode, neutral description) and a single rate-matching group must be 'flertydig', not 'entydig'.
     */
    public function testVatReportMarksDirectionlessRateOnlyMatchAsFlertydig(): void
    {
        $path = $this->writeMinimalSaft21(array(
            'tax_codes' => array(
                array('code' => 'Z', 'std' => null, 'desc' => 'Speciel sats', 'rate' => '25'),
            ),
        ));
        $snap = $this->defaultSnapshot();
        $snap['vat_groups'] = array(
            array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms 25%', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
        );
        $plan = (new SaftImportPlan())->build($path, $snap);
        self::assertTrue($plan['valid_xml']);
        self::assertCount(1, $plan['vat_report']);
        self::assertSame('Z', $plan['vat_report'][0]['tax_code']);
        self::assertSame('flertydig', $plan['vat_report'][0]['status']);
    }

    /**
     * SAFT-21: Pending uploads enforce TTL expiry, sweep abandoned temp files, and wire logout cleanup in index/logud.php.
     */
    public function testPendingUploadsEnforceTtlSweepAndLogoutCleanup(): void
    {
        $dbName = 'saft_ttl_unit_' . bin2hex(random_bytes(4));
        $tempDir = saft_pending_temp_dir($dbName);
        $src = $tempDir . '/src_' . bin2hex(random_bytes(4)) . '.xml';
        file_put_contents($src, '<AuditFile/>');
        $this->tempFiles[] = $src;

        $stored = saft_pending_store_upload(array(
            'name' => 'sample.xml',
            'tmp_name' => $src,
            'error' => UPLOAD_ERR_OK,
        ), $dbName);
        self::assertNotNull($stored);
        $this->tempFiles[] = $stored['path'];

        $token = 'tok_' . bin2hex(random_bytes(6));
        $_SESSION['saft_import_tokens'][$token] = array(
            'file' => $stored['path'],
            'sha256' => $stored['sha256'],
            'filename' => $stored['filename'],
            'db' => $dbName,
            'kladde_id' => 0,
            'created_at' => 1000,
        );

        // Fresh token (at t=2000) loads cleanly; different company is refused without deleting.
        self::assertNull(saft_pending_load_verified_token($token, 'other_company', SAFT_IMPORT_TOKEN_TTL, 2000));
        self::assertFileExists($stored['path']);
        self::assertNotNull(saft_pending_load_verified_token($token, $dbName, SAFT_IMPORT_TOKEN_TTL, 2000));

        // Expired token (at t=5000 > 1000 + 3600) is refused AND unlinked.
        self::assertNull(saft_pending_load_verified_token($token, $dbName, SAFT_IMPORT_TOKEN_TTL, 5000));
        self::assertFileDoesNotExist($stored['path']);
        self::assertArrayNotHasKey($token, $_SESSION['saft_import_tokens'] ?? array());

        // Sweep deletes abandoned saft_import_*.xml files past TTL while keeping fresh ones.
        $staleFile = $tempDir . '/saft_import_' . bin2hex(random_bytes(8)) . '.xml';
        $freshFile = $tempDir . '/saft_import_' . bin2hex(random_bytes(8)) . '.xml';
        file_put_contents($staleFile, '<stale/>');
        file_put_contents($freshFile, '<fresh/>');
        touch($staleFile, 1000);
        touch($freshFile, 4900);
        $this->tempFiles[] = $staleFile;
        $this->tempFiles[] = $freshFile;

        $removed = saft_pending_sweep($dbName, SAFT_IMPORT_TOKEN_TTL, 5000);
        self::assertGreaterThanOrEqual(1, $removed);
        self::assertFileDoesNotExist($staleFile);
        self::assertFileExists($freshFile);

        // Drop session deletes remaining session-owned upload and clears session arrays.
        $_SESSION['saft_import_tokens']['fresh_tok'] = array(
            'file' => $freshFile,
            'sha256' => hash_file('sha256', $freshFile),
            'filename' => 'fresh.xml',
            'db' => $dbName,
            'kladde_id' => 0,
            'created_at' => 4900,
        );
        $_SESSION['saft_import_results']['res1'] = array('db' => $dbName);
        saft_pending_drop_session();
        self::assertFileDoesNotExist($freshFile);
        self::assertArrayNotHasKey('saft_import_tokens', $_SESSION);
        self::assertArrayNotHasKey('saft_import_results', $_SESSION);

        // Confirm index/logud.php invokes logout cleanup on both normal and revisor exits.
        $logudSrc = file_get_contents(__DIR__ . '/../../../index/logud.php');
        self::assertIsString($logudSrc);
        self::assertGreaterThanOrEqual(2, substr_count($logudSrc, 'saft_pending_drop_session()'));
        self::assertGreaterThanOrEqual(2, substr_count($logudSrc, 'saft_pending_sweep()'));
    }

    /**
     * B1: Offline plan blocks when prior_import_kladde_ids contains existing kladde IDs and allows when empty.
     */
    public function testBlocksWhenPriorImportKladdeIdsExistInSnapshot(): void
    {
        $path = $this->writeMinimalSaft21();
        $snap = $this->defaultSnapshot();
        $snap['prior_import_kladde_ids'] = array(13, 12);

        $blockedPlan = (new SaftImportPlan())->build($path, $snap);
        self::assertTrue($blockedPlan['valid_xml']);
        self::assertFalse($blockedPlan['can_import']);
        $joined = implode("\n", $blockedPlan['blocking_conflicts']);
        self::assertStringContainsString('#12, #13', $joined);
        self::assertStringContainsString('dobbeltimport', strtolower($joined));

        $snap['prior_import_kladde_ids'] = array();
        $okPlan = (new SaftImportPlan())->build($path, $snap);
        self::assertTrue($okPlan['can_import'], implode("\n", $okPlan['blocking_conflicts']));
    }

    /**
     * B3: Planner blocks when matched fiscal year is not the active session year and allows when active.
     */
    public function testBlocksWhenMatchedFiscalYearIsNotActive(): void
    {
        $path = $this->writeMinimalSaft21();
        $snap = $this->defaultSnapshot();
        $snap['fiscal_years'] = array(
            array('kodenr' => 1, 'beskrivelse' => '2026', 'start' => '2026-01-01', 'end' => '2026-12-31'),
            array('kodenr' => 2, 'beskrivelse' => '2027', 'start' => '2027-01-01', 'end' => '2027-12-31'),
        );

        $blocked = (new SaftImportPlan())->build($path, $snap, 'UTF8', 'postgresql', true, 2);
        self::assertFalse($blocked['can_import']);
        self::assertStringContainsString(
            'Filen hører til regnskabsår 1 (2026). Skift til dette regnskabsår først, og upload filen igen.',
            implode("\n", $blocked['blocking_conflicts'])
        );

        $allowed = (new SaftImportPlan())->build($path, $snap, 'UTF8', 'postgresql', true, 1);
        self::assertTrue($allowed['can_import'], implode("\n", $allowed['blocking_conflicts']));
    }

    /**
     * B6 follow-up: when chmod() fails (directory owned by someone else, no posix extension), the mode
     * check alone must refuse anything group/world accessible.
     */
    public function testPendingModeCheckRefusesGroupOrWorldAccess(): void
    {
        self::assertTrue(saft_pending_mode_is_private(040700));
        self::assertFalse(saft_pending_mode_is_private(040777));
        self::assertFalse(saft_pending_mode_is_private(040750));
        self::assertFalse(saft_pending_mode_is_private(040701));
        self::assertFalse(saft_pending_mode_is_private(0), 'fileperms() failure is not private');
    }

    /**
     * B6 follow-up: an existing pending directory that is group/world accessible or owned by another
     * OS user must be refused, not used, because chmod() cannot tighten a directory we don't own.
     */
    public function testPendingPrivateDirRefusesLooseOrForeignDirectory(): void
    {
        $installRoot = realpath(__DIR__ . '/../../..');
        self::assertIsString($installRoot);
        $base = realpath(sys_get_temp_dir()) . '/saft_b6b_' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($base, 0777));
        chmod($base, 0777);
        try {
            if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
                // root can always chmod; simulate a foreign owner instead
                chown($base, 65534);
            } else {
                // non-root CI: an own loose directory must come back tightened to 0700
                $this->assertNotNull(saft_pending_ensure_private_dir($base, $installRoot));
                self::assertSame(0700, fileperms($base) & 0777, 'own directory is tightened to 0700');
                return;
            }
            self::assertNull(saft_pending_ensure_private_dir($base, $installRoot), 'foreign-owned dir must be refused');
        } finally {
            @chmod($base, 0700);
            @rmdir($base);
        }
    }

    /**
     * B6: Pending uploads must be stored in a private 0700 directory outside the install root (0600 files),
     * refuse paths inside the install root with no temp/ fallback, and be swept on expiry.
     */
    public function testPendingUploadsUsePrivateTempDirOutsideInstallRootWithStrictPermissions(): void
    {
        $installRoot = realpath(__DIR__ . '/../../..');
        self::assertIsString($installRoot);
        $sysTempReal = realpath(sys_get_temp_dir());
        self::assertIsString($sysTempReal);

        $dbName = 'saft_b6_unit_' . bin2hex(random_bytes(4));
        $src = $sysTempReal . '/saft_b6_src_' . bin2hex(random_bytes(4)) . '.xml';
        file_put_contents($src, '<AuditFile/>');
        $this->tempFiles[] = $src;

        $stored = saft_pending_store_upload(array(
            'name' => 'b6.xml',
            'tmp_name' => $src,
            'error' => UPLOAD_ERR_OK,
        ), $dbName);
        self::assertNotNull($stored);
        $this->tempFiles[] = $stored['path'];

        $storedReal = realpath($stored['path']);
        self::assertIsString($storedReal);
        $dirReal = realpath(dirname($storedReal));
        self::assertIsString($dirReal);

        $expectedDir = rtrim($sysTempReal, '/') . '/saldi-saft-import/' . sha1($installRoot) . '/' . $dbName;
        self::assertFalse(
            str_starts_with($storedReal, rtrim($installRoot, '/') . '/'),
            'Pending upload must not reside under the Saldi install root: ' . $storedReal
        );
        self::assertStringNotContainsString(
            rtrim($installRoot, '/') . '/temp',
            $storedReal,
            'Pending upload must not reside under install temp/: ' . $storedReal
        );
        self::assertSame($expectedDir, $dirReal);
        self::assertMatchesRegularExpression('/^saft_import_[0-9a-f]{32}\.xml$/', basename($storedReal));

        clearstatcache(true, $storedReal);
        clearstatcache(true, $dirReal);
        clearstatcache(true, dirname($dirReal));
        self::assertSame(0700, fileperms($dirReal) & 0777, 'Tenant pending-upload dir must have mode 0700.');
        self::assertSame(0700, fileperms(dirname($dirReal)) & 0777, 'Install-scoped pending-upload dir must have mode 0700.');
        self::assertSame(0600, fileperms($storedReal) & 0777, 'Pending-upload file must have mode 0600.');

        // Refuses when resolved base temp directory is inside the install root (never falls back to temp/).
        $insideBase = $installRoot . '/temp';
        if (!is_dir($insideBase)) {
            @mkdir($insideBase, 0770, true);
        }
        $refusedDir = saft_pending_temp_dir($dbName, $insideBase, $installRoot);
        self::assertNull($refusedDir, 'saft_pending_temp_dir() must refuse a base temp dir inside the install root.');
        $refusedUpload = saft_pending_store_upload(array(
            'name' => 'b6.xml',
            'tmp_name' => $src,
            'error' => UPLOAD_ERR_OK,
        ), $dbName, $insideBase, $installRoot);
        self::assertNull($refusedUpload, 'saft_pending_store_upload() must refuse when storage resolves inside the install root.');

        // Global sweep (null dbName, as called by index/logud.php) removes expired files in this private location.
        $staleFile = $dirReal . '/saft_import_' . bin2hex(random_bytes(8)) . '.xml';
        $freshFile = $dirReal . '/saft_import_' . bin2hex(random_bytes(8)) . '.xml';
        file_put_contents($staleFile, '<stale/>');
        file_put_contents($freshFile, '<fresh/>');
        chmod($staleFile, 0600);
        chmod($freshFile, 0600);
        touch($staleFile, 1000);
        touch($freshFile, 4900);
        $this->tempFiles[] = $staleFile;
        $this->tempFiles[] = $freshFile;

        $removed = saft_pending_sweep(null, SAFT_IMPORT_TOKEN_TTL, 5000);
        self::assertGreaterThanOrEqual(1, $removed);
        self::assertFileDoesNotExist($staleFile, 'Expired pending upload in private dir must be swept.');
        self::assertFileExists($freshFile, 'Fresh pending upload in private dir must not be swept.');
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * finans/bogfor.php (kept unchanged) prints kontoplan.beskrivelse and adresser.firmanavn raw in <td> and the
     * kladdenote raw in value='...'; the planner refuses file texts that would break out there.
     */
    public function testRefusesTextsThePostingConfirmationPrintsUnescaped(): void
    {
        $path = $this->writeMinimalSaft21(array(
            'accounts' => array(
                array('id' => '1010', 'desc' => 'Salg<img src=x onerror=alert(1)>', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '6810', 'desc' => 'Bank & kasse', 'std' => '6810', 'type' => 'Asset'),
            ),
            'customers' => array(array('id' => '1001', 'name' => '<b>Kunde</b>')),
            'journal_desc' => "Finans' onfocus='alert(1)",
        ));
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
        self::assertFalse($plan['can_import']);
        $joined = implode("\n", $plan['blocking_conflicts']);
        self::assertStringContainsString('(3 stk.)', $joined);
        self::assertStringContainsString('Konto 1010', $joined);
        self::assertStringContainsString('Debitor/kreditor 1001', $joined);
        self::assertStringContainsString('Journal Finans', $joined);
        self::assertStringNotContainsString('Konto 6810', $joined);

        $safe = $this->writeMinimalSaft21(array('customers' => array(array('id' => '1001', 'name' => 'Kunde & Søn ApS'))));
        $safePlan = (new SaftImportPlan())->build($safe, $this->defaultSnapshot());
        self::assertTrue($safePlan['can_import'], implode("\n", $safePlan['blocking_conflicts']));
        self::assertStringNotContainsString('importeres ikke', implode("\n", $safePlan['warnings']));
    }

    /**
     * Sections the import does not read are named in the preview, not dropped silently.
     */
    public function testListsFileSectionsThatAreNotImported(): void
    {
        $snap = $this->defaultSnapshot();
        $plan = (new SaftImportPlan())->build(__DIR__ . '/fixtures/saft/saft_v2_1.xml', $snap);
        $joined = implode("\n", $plan['warnings']);
        self::assertStringContainsString('Disse dele af filen importeres ikke: MasterFiles/UOMTable', $joined);
        self::assertStringContainsString('MasterFiles/Products', $joined);
        self::assertStringContainsString('MasterFiles/Assets', $joined);
    }

    public function testOversizedOpeningVoucherIsRefusedEvenWithFewTransactions(): void
    {
        $accounts = [];
        foreach (range(10000, 11001) as $number) {
            $accounts[] = ['id' => $number, 'desc' => 'Status', 'std' => '6810', 'type' => 'Asset'];
        }
        $path = $this->writeMinimalSaft21(['accounts' => $accounts, 'transactions' => [
            ['id' => 'T1', 'lines' => [['account' => '10000', 'debit' => '10.00'], ['account' => '10001', 'credit' => '10.00']]],
        ]]);
        $counter = 0;
        $xml = preg_replace_callback('~<OpeningDebitBalance>0.00</OpeningDebitBalance>~', static function () use (&$counter): string {
            return ++$counter % 2 ? '<OpeningDebitBalance>1.00</OpeningDebitBalance>' : '<OpeningCreditBalance>1.00</OpeningCreditBalance>';
        }, file_get_contents($path));
        file_put_contents($path, $xml);
        $plan = (new SaftImportPlan())->build($path, $this->defaultSnapshot());
        self::assertFalse($plan['can_import']);
        self::assertStringContainsString('Åbningsbalancen har 1002', implode("\n", $plan['blocking_conflicts']));
        self::assertStringContainsString('ValueDate', implode("\n", $plan['warnings']));
    }

    private function defaultSnapshot(): array
    {
        return array(
            'transaktioner_count' => 0,
            'prior_import_kladde_ids' => array(),
            'active_regnaar' => 1,
            'fiscal_years' => array(
                array('kodenr' => 1, 'beskrivelse' => '2026', 'start' => '2026-01-01', 'end' => '2026-12-31'),
            ),
            'party_groups' => array(
                'DG' => array(array('kodenr' => 1, 'beskrivelse' => 'Debitorer', 'fiscal_year' => 1)),
                'KG' => array(array('kodenr' => 1, 'beskrivelse' => 'Kreditorer', 'fiscal_year' => 1)),
            ),
            'vat_groups' => array(
                array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms 25%', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
            ),
            'existing_adresser' => array('D' => array(), 'K' => array()),
            'kontoplan_by_fy' => array(1 => array()),
        );
    }

    /**
     * Build a minimal XSD-valid SAF-T 2.1 XML document with customizable sections.
     *
     * @param array<string, mixed> $opts
     */
    private function writeMinimalSaft21(array $opts = array()): string
    {
        $currency = (string) ($opts['default_currency'] ?? 'DKK');
        $selStart = (string) ($opts['selection_start'] ?? '2026-01-01');
        $selEnd = (string) ($opts['selection_end'] ?? '2026-12-31');
        $accounts = $opts['accounts'] ?? array(
            array('id' => '1010', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
            array('id' => '6810', 'desc' => 'Bank', 'std' => '6810', 'type' => 'Asset'),
        );
        $customers = $opts['customers'] ?? array();
        $taxCodes = $opts['tax_codes'] ?? array(
            array('code' => 'Salg25', 'std' => 'S1', 'desc' => 'Salgsmoms', 'rate' => '25'),
        );
        $transactions = $opts['transactions'] ?? array(
            array(
                'id' => 'T1',
                'lines' => array(
                    array('account' => '6810', 'debit' => '100.00'),
                    array('account' => '1010', 'credit' => '100.00'),
                ),
            ),
        );

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK">' . "\n";
        $xml .= "<Header>\n";
        $xml .= "  <AuditFileVersion>2.1</AuditFileVersion>\n";
        $xml .= "  <AuditFileCountry>DK</AuditFileCountry>\n";
        $xml .= "  <AuditFileDateCreated>2026-12-31</AuditFileDateCreated>\n";
        $xml .= "  <SoftwareCompanyName>Saldi Test</SoftwareCompanyName>\n";
        $xml .= "  <SoftwareID>Saldi</SoftwareID>\n";
        $xml .= "  <SoftwareVersion>5.1.1</SoftwareVersion>\n";
        $xml .= "  <Company>\n";
        $xml .= "    <CVR>10150817</CVR>\n";
        $xml .= "    <Name>Test ApS</Name>\n";
        $xml .= "    <Address><StreetName>Vej</StreetName><Number>1</Number><City>Aarhus</City><PostalCode>8000</PostalCode><Country>DK</Country></Address>\n";
        $xml .= "    <BankAccount><IBANNumber>DK5000400440116243</IBANNumber></BankAccount>\n";
        $xml .= "  </Company>\n";
        $xml .= "  <DefaultCurrencyCode>{$currency}</DefaultCurrencyCode>\n";
        $xml .= "  <SelectionCriteria><SelectionStartDate>{$selStart}</SelectionStartDate><SelectionEndDate>{$selEnd}</SelectionEndDate></SelectionCriteria>\n";
        $xml .= "  <TaxAccountingBasis>Regnskabsdata</TaxAccountingBasis>\n";
        $xml .= "  <TaxEntity>DFV</TaxEntity>\n";
        $xml .= "</Header>\n";
        $xml .= "<MasterFiles>\n";
        $xml .= "  <GeneralLedgerAccounts>\n";
        $xml .= "    <NameOfStandardAccount>Standardkontoplanen</NameOfStandardAccount>\n";
        $xml .= "    <VersionOfStandardAccount>20260101</VersionOfStandardAccount>\n";
        foreach ($accounts as $acc) {
            $id = htmlspecialchars((string) $acc['id'], ENT_XML1);
            $desc = htmlspecialchars((string) $acc['desc'], ENT_XML1);
            $std = isset($acc['std']) && $acc['std'] !== null ? '<StandardAccountID>' . htmlspecialchars((string) $acc['std'], ENT_XML1) . '</StandardAccountID>' : '';
            $type = htmlspecialchars((string) ($acc['type'] ?? 'Other'), ENT_XML1);
            $xml .= "    <Account><AccountID>{$id}</AccountID><AccountDescription>{$desc}</AccountDescription>{$std}<AccountType>{$type}</AccountType><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>0.00</ClosingDebitBalance></Account>\n";
        }
        $xml .= "  </GeneralLedgerAccounts>\n";
        if ($customers !== array()) {
            $xml .= "  <Customers>\n";
            foreach ($customers as $c) {
                $cid = htmlspecialchars((string) $c['id'], ENT_XML1);
                $cname = htmlspecialchars((string) $c['name'], ENT_XML1);
                $xml .= "    <Customer><CustomerID>{$cid}</CustomerID><CVR>12345678</CVR><Name>{$cname}</Name><Address><StreetName>Vej</StreetName><Number>2</Number><City>Odense</City><PostalCode>5000</PostalCode><Country>DK</Country></Address><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>0.00</ClosingDebitBalance></Customer>\n";
            }
            $xml .= "  </Customers>\n";
        }
        $xml .= "  <TaxTable><TaxTableEntry><TaxType>VAT</TaxType><Description>VAT</Description>\n";
        foreach ($taxCodes as $tc) {
            $code = htmlspecialchars((string) $tc['code'], ENT_XML1);
            $std = !empty($tc['std']) ? '<StandardTaxCode>' . htmlspecialchars((string) $tc['std'], ENT_XML1) . '</StandardTaxCode>' : '';
            $desc = htmlspecialchars((string) $tc['desc'], ENT_XML1);
            $rate = htmlspecialchars((string) $tc['rate'], ENT_XML1);
            $xml .= "    <TaxCodeDetails><TaxCode>{$code}</TaxCode>{$std}<EffectiveDate>2020-01-01</EffectiveDate><Description>{$desc}</Description><TaxPercentage>{$rate}</TaxPercentage><Country>DK</Country></TaxCodeDetails>\n";
        }
        $xml .= "  </TaxTableEntry></TaxTable>\n";
        $xml .= "</MasterFiles>\n";

        $lineTotal = 0;
        foreach ($transactions as $t) {
            $lineTotal += count($t['lines']);
        }
        $xml .= "<GeneralLedgerEntries>\n";
        $xml .= "  <NumberOfEntries>{$lineTotal}</NumberOfEntries>\n";
        $xml .= "  <TotalDebit>0.00</TotalDebit>\n";
        $xml .= "  <TotalCredit>0.00</TotalCredit>\n";
        $journalDesc = htmlspecialchars((string) ($opts['journal_desc'] ?? 'Finans'), ENT_XML1);
        $xml .= "  <Journal><JournalID>J1</JournalID><Description>{$journalDesc}</Description><Type>GL</Type>\n";
        $recId = 1;
        foreach ($transactions as $t) {
            $tid = htmlspecialchars((string) $t['id'], ENT_XML1);
            $xml .= "    <Transaction><TransactionID>{$tid}</TransactionID><Period>1</Period><PeriodYear>2026</PeriodYear><TransactionDate>2026-02-01</TransactionDate><Description>Post</Description><SystemEntryDate>2026-02-01</SystemEntryDate><GLPostingDate>2026-02-01</GLPostingDate><SystemID>{$tid}</SystemID>\n";
            foreach ($t['lines'] as $l) {
                $accId = htmlspecialchars((string) $l['account'], ENT_XML1);
                $xml .= "      <Line><RecordID>{$recId}</RecordID><AccountID>{$accId}</AccountID><Description>Linje {$recId}</Description>";
                if (isset($l['debit'])) {
                    $amt = htmlspecialchars((string) $l['debit'], ENT_XML1);
                    $xml .= "<DebitAmount><Amount>{$amt}</Amount><CurrencyCode>{$currency}</CurrencyCode><CurrencyAmount>{$amt}</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></DebitAmount>";
                } else {
                    $amt = htmlspecialchars((string) ($l['credit'] ?? '0.00'), ENT_XML1);
                    $xml .= "<CreditAmount><Amount>{$amt}</Amount><CurrencyCode>{$currency}</CurrencyCode><CurrencyAmount>{$amt}</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></CreditAmount>";
                }
                $xml .= "</Line>\n";
                $recId++;
            }
            $xml .= "    </Transaction>\n";
        }
        $xml .= "  </Journal>\n";
        $xml .= "</GeneralLedgerEntries>\n";

        $xml .= "</AuditFile>\n";
        $path = sys_get_temp_dir() . '/saldi-saft-unit-' . bin2hex(random_bytes(8)) . '.xml';
        file_put_contents($path, $xml);
        $this->tempFiles[] = $path;
        return $path;
    }
}
