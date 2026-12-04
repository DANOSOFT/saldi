<?php
// --- tests/characterization/finans/JournalCsvFormatTest.test.php --- 20261203 CL/MMR ---
// Copyright (c) 2026 Danosoft ApS
// Licensed under the GNU General Public License, version 2 or later.
// 20261203 CL/MMR SD-706 The cash journal CSV export's cells, file name and order, without a database.
//
// finans/kassekladde_includes/journalCsv.php turns kassekladde rows into a file a Danish spreadsheet opens as it is:
// semicolons, dd-mm-yyyy, a decimal comma without thousands separators, UTF-8, and the VAT code each side shows in
// the journal. The database part (journalCsvExport()) is covered by JournalCsvExportTest.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class JournalCsvFormatTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/finans/kassekladde_includes/journalCsv.php';
    }

    /**
     * A kassekladde row as the database returns it, with the given fields replaced.
     *
     * @param array<string, string|null> $fields
     * @return array<string, string|null>
     */
    private static function line(array $fields = array()): array
    {
        return array_merge(array(
            'id' => '11', 'bilag' => '7', 'transdate' => '2026-03-05', 'beskrivelse' => 'Husleje marts',
            'd_type' => 'F', 'debet' => '58010', 'k_type' => 'F', 'kredit' => '55000', 'faktura' => '',
            'amount' => '1234.500', 'momsfri' => '', 'afd' => '0', 'projekt' => '', 'ansat' => '0', 'valuta' => '0',
            'forfaldsdate' => null, 'debetvat' => null, 'kreditvat' => null, 'pos' => '1',
        ), $fields);
    }

    public function testAFinanceLineBecomesTheFixedColumns(): void
    {
        $cells = journalCsvLine(self::line(), array(), array(), 'DKK', 'UTF8');

        $this->assertSame(array('7', '05-03-2026', 'Husleje marts', 'F', '58010', 'F', '55000', '', '1234,50', 'DKK', '', '', '', '', ''), $cells);
    }

    public function testAmountsUseADecimalCommaAndNoThousandsSeparator(): void
    {
        $this->assertSame('1234567,89', journalCsvAmount('1234567.89'));
        $this->assertSame('-250,00', journalCsvAmount('-250'));
        $this->assertSame('0,00', journalCsvAmount('0.000'));
        $this->assertSame('', journalCsvAmount(null));
    }

    public function testDatesAreDayMonthYear(): void
    {
        $this->assertSame('31-12-2026', journalCsvDate('2026-12-31'));
        $this->assertSame('', journalCsvDate(null));
        $this->assertSame('', journalCsvDate(''));
    }

    public function testAccountZeroIsNoAccountAndLeavesItsTypeEmpty(): void
    {
        // The journal saves an empty Debet as 0 (opdater() casts it with (int))
        $cells = journalCsvLine(self::line(array('debet' => '0', 'd_type' => 'F')), array(), array(), 'DKK', 'UTF8');

        $this->assertSame('', $cells[3]);
        $this->assertSame('', $cells[4]);
        $this->assertSame('F', $cells[5]);
        $this->assertSame('55000', $cells[6]);
    }

    public function testDebtorAndCreditorLinesKeepTheirType(): void
    {
        $cells = journalCsvLine(
            self::line(array('d_type' => 'D', 'debet' => '1001', 'k_type' => 'K', 'kredit' => '2002', 'forfaldsdate' => '2026-04-01')),
            array(),
            array('1001' => 'S1', '2002' => 'K1'),
            'DKK',
            'UTF8'
        );

        $this->assertSame(array('D', '1001', 'K', '2002'), array_slice($cells, 3, 4));
        // A debtor or creditor number is no finance account: no VAT code from the chart of accounts
        $this->assertSame(array('', ''), array_slice($cells, 10, 2));
        $this->assertSame('01-04-2026', $cells[14]);
    }

    public function testTheSavedVatCodeWinsOverTheAccountsOwn(): void
    {
        $line = self::line(array('debetvat' => 'K2'));

        $this->assertSame('K2', journalCsvVatCode($line, 'debet', array('58010' => 'K1')));
    }

    public function testWithoutASavedCodeAFinanceAccountShowsItsOwnCode(): void
    {
        $vat = array('58010' => 'K1', '55000' => 'S1');

        $this->assertSame('K1', journalCsvVatCode(self::line(), 'debet', $vat));
        $this->assertSame('S1', journalCsvVatCode(self::line(), 'kredit', $vat));
    }

    public function testNoAccountVatCodeForAVatFreeLineOrWhenTheOtherSideHasOne(): void
    {
        $vat = array('58010' => 'K1', '55000' => 'S1');

        $this->assertSame('', journalCsvVatCode(self::line(array('momsfri' => 'on')), 'debet', $vat));
        $this->assertSame('', journalCsvVatCode(self::line(array('kreditvat' => 'S1')), 'debet', $vat));
        $this->assertSame('S1', journalCsvVatCode(self::line(array('kreditvat' => 'S1')), 'kredit', $vat));
        // '0' is not set, the same truth test as the journal views
        $this->assertSame('K1', journalCsvVatCode(self::line(array('momsfri' => '0')), 'debet', $vat));
    }

    public function testCurrencyIsTheCodeOfTheLinesCurrency(): void
    {
        $currency = array('1' => 'EUR', '2' => 'SEK');

        $this->assertSame('EUR', journalCsvLine(self::line(array('valuta' => '1')), $currency, array(), 'DKK', 'UTF8')[9]);
        $this->assertSame('DKK', journalCsvLine(self::line(array('valuta' => '0')), $currency, array(), 'DKK', 'UTF8')[9]);
        $this->assertSame('DKK', journalCsvLine(self::line(array('valuta' => null)), $currency, array(), 'DKK', 'UTF8')[9]);
        // A currency group that is gone: the code is shown rather than the base currency
        $this->assertSame('9', journalCsvLine(self::line(array('valuta' => '9')), $currency, array(), 'DKK', 'UTF8')[9]);
    }

    public function testDepartmentAndProject(): void
    {
        $cells = journalCsvLine(self::line(array('afd' => '3', 'projekt' => 'P-17')), array(), array(), 'DKK', 'UTF8');

        $this->assertSame('3', $cells[12]);
        $this->assertSame('P-17', $cells[13]);
    }

    public function testTextThatASpreadsheetWouldRunAsAFormulaStaysText(): void
    {
        $this->assertSame("'=SUM(A1:A9)", journalCsvCell('=SUM(A1:A9)', 'UTF8'));
        $this->assertSame("'+45 12345678", journalCsvCell('+45 12345678', 'UTF8'));
        $this->assertSame("'-rettelse", journalCsvCell('-rettelse', 'UTF8'));
        $this->assertSame("'@sum", journalCsvCell('@sum', 'UTF8'));
        $this->assertSame('Husleje', journalCsvCell('Husleje', 'UTF8'));
        // Numbers the code made are not guarded, so a negative amount stays a number
        $this->assertSame('-250,00', journalCsvLine(self::line(array('amount' => '-250')), array(), array(), 'DKK', 'UTF8')[8]);
    }

    public function testALatin9RegnskabIsWrittenAsUtf8(): void
    {
        $latin9 = mb_convert_encoding('Kørsel på Ærø €', 'ISO-8859-15', 'UTF-8');

        $this->assertSame('Kørsel på Ærø €', journalCsvCell($latin9, 'LATIN9'));
        $this->assertSame('Kørsel på Ærø €', journalCsvLine(self::line(array('beskrivelse' => $latin9)), array(), array(), 'DKK', 'LATIN9')[2]);
    }

    public function testTheFileNameHasTheJournalNumberAndItsNote(): void
    {
        $this->assertSame('kassekladde_400_Rettelser_2_kvt_2026.csv', journalCsvFilename(400, 'Rettelser 2. kvt 2026', 'UTF8'));
        $this->assertSame('kassekladde_12_Koersel_aarhus_Oeresund.csv', journalCsvFilename(12, 'Kørsel århus/Øresund', 'UTF8'));
        $this->assertSame('kassekladde_12_Koersel.csv', journalCsvFilename(12, mb_convert_encoding('Kørsel', 'ISO-8859-15', 'UTF-8'), 'LATIN9'));
        $this->assertSame('kassekladde_5.csv', journalCsvFilename(5, '', 'UTF8'));
        // Quotes, semicolons and slashes cannot reach the Content-Disposition header
        $this->assertSame('kassekladde_5_rm_rf.csv', journalCsvFilename(5, '"; rm -rf /', 'UTF8'));
        $long = journalCsvFilename(5, str_repeat('Lang note ', 20), 'UTF8');
        $this->assertMatchesRegularExpression('/^kassekladde_5_[A-Za-z0-9_]+[A-Za-z0-9]\.csv$/', $long);
        $this->assertLessThanOrEqual(strlen('kassekladde_5_') + 60 + strlen('.csv'), strlen($long));
    }

    /**
     * The file is built in memory from journalCsvRecord(), so no stream can take part of a record (CodeRabbit on
     * PR #1268). The records are byte for byte what fputcsv() wrote before: ';', '"', no escape character, CRLF.
     */
    public function testARecordIsWhatFputcsvWrites(): void
    {
        $cells = array(
            '', 'Husleje', 'med mellemrum', 'semi;kolon', 'citat"inde', "linje\nskift", "vogn\rretur", "tab\there",
            'æøå €', "'=SUM(A1)", '-250,00', '"', ' foran', 'bagved ', '\\', 'a\\"b',
        );
        $out = fopen('php://memory', 'w+');
        fputcsv($out, $cells, ';', '"', '', "\r\n");
        rewind($out);
        $fputcsv = stream_get_contents($out);
        fclose($out);

        $this->assertSame($fputcsv, journalCsvRecord($cells));
        $this->assertSame("1;05-03-2026;Husleje;F;58010\r\n", journalCsvRecord(array('1', '05-03-2026', 'Husleje', 'F', '58010')));
        $this->assertSame(array('semi;kolon', 'citat"inde', "linje\nskift"), str_getcsv(rtrim(journalCsvRecord(array('semi;kolon', 'citat"inde', "linje\nskift")), "\r\n"), ';', '"', ''));
    }

    public function testTheLinesFollowTheUsersSavedSorting(): void
    {
        $this->assertSame('bilag asc, transdate asc, id asc', journalCsvOrderBy(null, null));
        $this->assertSame('amount desc, bilag desc, transdate desc, id desc', journalCsvOrderBy('amount', 'desc'));
        $this->assertSame('pos asc, bilag asc, transdate asc, id asc', journalCsvOrderBy('pos', 'asc'));
        $this->assertSame('transdate desc, bilag desc, id desc', journalCsvOrderBy('transdate,bilag', 'desc'));
        // A stored value the journal does not know falls back to its default order (kk_sort_key())
        $this->assertSame('bilag asc, transdate asc, id asc', journalCsvOrderBy('beskrivelse; drop table kassekladde', 'sideways'));
    }
}
