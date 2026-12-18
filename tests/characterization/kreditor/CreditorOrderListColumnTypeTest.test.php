<?php

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Kreditor > Ordrer (SST-1156): a column added from the ordrer table is a number only when its database type is numeric.
 * A text field whose name holds nr, id or sum (kundeordnr, postnr, cvrnr, betalings_id, consignmentid, phone) is searched
 * as text, so a search no longer casts an empty text to numeric and stops the list with a database error.
 *
 * The page's auto-column loop is lifted out of kreditor/ordreliste.php and run on the ordrer columns with their types;
 * the search SQL comes from the real DEFAULT_GENERATE_SEARCH().
 *
 * History:
 * 20261218 CL/MMR SST-1156 Created.
 */
#[RunTestsInSeparateProcesses]
final class CreditorOrderListColumnTypeTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** The ordrer columns and their information_schema data_type (PostgreSQL). */
    private const ORDRER = [
        'id' => 'integer', 'konto_id' => 'integer', 'firmanavn' => 'text', 'postnr' => 'text', 'kundeordnr' => 'text',
        'lev_postnr' => 'text', 'betalingsdage' => 'integer', 'kontonr' => 'character varying', 'cvrnr' => 'text',
        'valutakurs' => 'numeric', 'ordredate' => 'date', 'ordrenr' => 'integer', 'sum' => 'numeric', 'status' => 'integer',
        'fakturanr' => 'text', 'kred_ord_id' => 'integer', 'kostpris' => 'numeric', 'moms' => 'numeric', 'betalt' => 'character varying',
        'betalings_id' => 'text', 'sag_id' => 'integer', 'tilbudnr' => 'numeric', 'nr' => 'numeric', 'procenttillag' => 'numeric',
        'kontakt_tlf' => 'text', 'phone' => 'character varying', 'report_number' => 'integer', 'consignmentid' => 'character varying',
        'shop_id' => 'integer', 'due_date' => 'date',
    ];

    /** @return array<string, array<string, mixed>> the page's automatic column definitions, by field */
    private static function columns(): array
    {
        $src = file_get_contents(self::ROOT . '/kreditor/ordreliste.php');
        $start = strpos($src, '// Add all other database columns dynamically');
        self::assertNotFalse($start, 'auto-column loop not found');
        $end = strpos($src, "\n    \$columns[] = \$column_def;\n}\n", $start);
        self::assertNotFalse($end, 'end of the auto-column loop not found');
        $all_db_columns = self::ORDRER;
        $custom_columns = [];
        $active_column_names = [];
        $valg = 'ordrer';
        $columns = [];
        eval(substr($src, $start, $end - $start) . "\n    \$columns[] = \$column_def;\n}\n");
        $out = [];
        foreach ($columns as $c) {
            $out[$c['field']] = $c;
        }
        return $out;
    }

    public function testTextFieldsAreTextWhateverTheirName(): void
    {
        $c = self::columns();
        foreach (['kundeordnr', 'postnr', 'lev_postnr', 'cvrnr', 'fakturanr', 'betalings_id', 'consignmentid', 'kontakt_tlf', 'phone', 'firmanavn'] as $f) {
            $this->assertSame('text', $c[$f]['type'], $f);
        }
        $this->assertSame('text', $c['konto_id']['type']);
    }

    public function testNumericFieldsStayNumbers(): void
    {
        $c = self::columns();
        foreach (['ordrenr' => 0, 'betalingsdage' => 0, 'report_number' => 0, 'kred_ord_id' => 0, 'sag_id' => 0, 'shop_id' => 0,
            'sum' => 2, 'valutakurs' => 2, 'kostpris' => 2, 'moms' => 2, 'tilbudnr' => 2, 'nr' => 2, 'procenttillag' => 2] as $f => $dec) {
            $this->assertSame('number', $c[$f]['type'], $f);
            $this->assertSame($dec, $c[$f]['decimalPrecision'], $f);
        }
        $this->assertSame('date', $c['due_date']['type']);
        $this->assertSame('dropdown', $c['status']['type']);
    }

    public function testSearchingATextFieldWithANumberIsATextSearch(): void
    {
        $c = self::columns();
        eval('
            function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }
        ');
        require_once self::ROOT . '/includes/std_func.php';
        require_once self::ROOT . '/includes/kreditorOrderFuncIncludes/creditor_orderlist_grid.php';
        $sql = DEFAULT_GENERATE_SEARCH($c['kundeordnr'], '408107');
        $this->assertStringNotContainsString('::numeric', $sql);
        $this->assertStringContainsString("lower(ordrer.kundeordnr) LIKE '%408107%'", $sql);
        $this->assertStringContainsString('round(ordrer.ordrenr::numeric, 0) >= ', DEFAULT_GENERATE_SEARCH($c['ordrenr'], '5'));
    }
}
