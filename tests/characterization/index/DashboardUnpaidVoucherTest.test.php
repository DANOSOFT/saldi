<?php

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Oversigt, Ubetalte salgsfakturaer (SST-1140): an open item posted from a cash journal shows its voucher number as
 * «Bilag <nr>» when its invoice field is empty or holds the voucher number, and the first column is headed
 * «Fakturanr./Bilag». A journal item with another invoice number, and an invoice from an order, show the invoice number.
 *
 * dash_unpaid() runs whole on an in-memory sqlite database shaped like the tables it reads; the card is drawn by the
 * unpaid_invoices block lifted out of index/dashboard.php.
 *
 * History:
 * 20261216 CL/MMR SST-1140 Created.
 */
#[RunTestsInSeparateProcesses]
final class DashboardUnpaidVoucherTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** konto_id, faktnr, amount, forfaldsdate, refnr, kladde_id */
    private const ITEMS = [
        [1, '777001', 500.00, '2026-01-10', 777001, 2],  // journal item, invoice field = voucher number
        [1, '', 300.00, '2026-01-11', 6400, 3],          // journal item without an invoice number
        [2, '10589', 200.00, '2026-01-12', 6427, 3],     // journal item with a real invoice number
        [2, '1001', 100.00, '2026-01-13', 5, 0],         // invoice from order id 5
        [2, 'r123', 50.00, '2026-01-14', 6430, 3],       // journal item with a real invoice number starting with r
        [1, null, 40.00, '2026-01-15', 6431, 3],         // journal item with a NULL invoice field
        [2, '', 30.00, '2026-01-16', 0, 0],              // an item with neither invoice nor voucher number
    ];

    /** @return list<array<string, mixed>> dash_unpaid()'s list */
    private static function boot(): array
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required for the isolated dashboard database.');
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $db->exec("CREATE TABLE openpost (id INTEGER PRIMARY KEY, konto_id INTEGER, faktnr TEXT, amount NUMERIC, valuta TEXT, valutakurs NUMERIC,
            transdate TEXT, forfaldsdate TEXT, refnr INTEGER, kladde_id INTEGER, beskrivelse TEXT, udlignet TEXT)");
        $db->exec("CREATE TABLE adresser (id INTEGER PRIMARY KEY, art TEXT, kontonr TEXT, firmanavn TEXT, betalingsbet TEXT, betalingsdage INTEGER)");
        $db->exec("CREATE TABLE ordrer (id INTEGER PRIMARY KEY, art TEXT)");
        $db->exec("INSERT INTO adresser (id, art, kontonr, firmanavn, betalingsbet, betalingsdage) VALUES (1, 'D', '1000', 'Kunde A', 'Netto', 8), (2, 'D', '1001', 'Kunde B', 'Netto', 8)");
        $db->exec("INSERT INTO ordrer (id, art) VALUES (5, 'DO')");
        $insert = $db->prepare("INSERT INTO openpost (konto_id, faktnr, amount, valuta, valutakurs, transdate, forfaldsdate, refnr, kladde_id, beskrivelse, udlignet)
            VALUES (?, ?, ?, '', 100, ?, ?, ?, ?, '', '0')");
        foreach (self::ITEMS as [$konto, $faktnr, $amount, $due, $refnr, $kladde]) {
            $insert->execute([$konto, $faktnr, $amount, $due, $due, $refnr, $kladde]);
        }
        $GLOBALS['dashDb'] = $db;
        $GLOBALS['db_type'] = 'postgresql';
        eval('
            function db_select($q, $where = "") { return $GLOBALS["dashDb"]->query($q); }
            function db_fetch_array($r) { return $r === false ? false : $r->fetch(PDO::FETCH_ASSOC); }
            function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }
            function findtekst($key, $sprog_id = 1) { $p = explode("|", (string) $key, 2); return $p[1] ?? $p[0]; }
        ');
        require_once self::ROOT . '/includes/std_func.php'; // before forfaldsdag.php, whose live copy includes it by a relative path
        require_once self::ROOT . '/index/dashboardIncludes/unpaidInvoices.php';
        return dash_unpaid('DKK')['list'];
    }

    public function testJournalItemsAreMarkedAsVouchersOnlyWithoutTheirOwnInvoiceNumber(): void
    {
        $list = self::boot();
        $this->assertCount(7, $list);
        $rows = [];
        foreach ($list as $it) {
            $rows[(string) $it['amount']] = [$it['nr'], $it['voucher'], $it['href']];
        }
        $this->assertSame(['777001', true, '../finans/kassekladde.php?kladde_id=2&visipop=on'], $rows['500'], 'invoice field holds the voucher number');
        $this->assertSame(['6400', true, '../finans/kassekladde.php?kladde_id=3&visipop=on'], $rows['300'], 'no invoice number: the voucher number');
        $this->assertSame(['10589', false, '../finans/kassekladde.php?kladde_id=3&visipop=on'], $rows['200'], 'a journal item with its own invoice number keeps it');
        $this->assertSame(['1001', false, '../debitor/ordre.php?id=5'], $rows['100'], 'an invoice from an order is unchanged');
        $this->assertSame(['r123', false, '../finans/kassekladde.php?kladde_id=3&visipop=on'], $rows['50'], 'a real invoice number starting with r is not a voucher');
        $this->assertSame(['6431', true, '../finans/kassekladde.php?kladde_id=3&visipop=on'], $rows['40'], 'a NULL invoice field: the voucher number');
        $this->assertSame('', $rows['30'][0], 'no number to show');
        $this->assertFalse($rows['30'][1]);
    }

    public function testTheCardHeadsTheColumnAndWritesBilag(): void
    {
        $list = self::boot();
        $src = file_get_contents(self::ROOT . '/index/dashboard.php');
        $start = strpos($src, "\$blocks['unpaid_invoices'] = function () use (");
        $this->assertNotFalse($start, 'unpaid_invoices block not found');
        $end = strpos($src, "\n};\n", $start);
        $this->assertNotFalse($end, 'end of the unpaid_invoices block not found');
        $unpaid = ['groups' => ['late' => ['sum' => 1220.0, 'n' => 7], 'warn' => ['sum' => 0.0, 'n' => 0], 'ok' => ['sum' => 0.0, 'n' => 0]],
            'list' => $list, 'unapplied' => 0.0, 'total' => 1220.0, 'count' => 7];
        $widgets = ['unpaid_invoices' => true];
        $tx = fn ($t) => findtekst($t, 1);
        $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $num = fn ($v, int $dec = 0) => number_format((float) $v, $dec, ',', '.');
        $gone = fn (bool $on) => $on ? '' : ' gone';
        $blockHead = fn (string $title, string $sub, string $tools) => "<h2>" . $h($title) . "</h2>";
        $blocks = [];
        eval(substr($src, $start, $end - $start + 3));
        ob_start();
        $blocks['unpaid_invoices']();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('<thead><tr><th>Fakturanr./Bilag</th>', $html);
        $this->assertStringContainsString('>Bilag 777001</a>', $html);
        $this->assertStringContainsString("title='Åbn Bilag 777001'", $html);
        $this->assertStringContainsString('>Bilag 6400</a>', $html);
        $this->assertStringContainsString('>10589</a>', $html);
        $this->assertStringContainsString("<a href='../debitor/ordre.php?id=5'>1001</a>", $html);
        $this->assertStringContainsString('>r123</a>', $html);
        $this->assertStringContainsString('>Bilag 6431</a>', $html);
        $this->assertStringNotContainsString('>777001</a>', $html);
    }
}
