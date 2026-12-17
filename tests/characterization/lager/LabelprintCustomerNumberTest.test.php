<?php
// tests/characterization/lager/LabelprintCustomerNumberTest.test.php
//
// SST-1020: a label printed from the item card shows the kommission customer's number ($kundenr) from the item.
//
// The item card links to lager/labelprint.php?id=<item>&stregkode=<item number> without account and condition. When
// the layout has $kundenr, the page reads the item number and took the customer as the text from byte 5, so a shop
// code with ø moved it: kbsø110000 (shop «sø1») printed 110000 and kbsøl10000 (shop «søl») printed «l10000». It now
// takes the customer with commissionItemNoAccount(); other item numbers keep the text from position 5.
//
// The test opens the page as the item card does, with a layout that prints $kundenr and $minbeskrivelse (so the
// label is made by newlabel.php), and reads the customer number on the printed label.
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created (SST-1020, Codex round 2).

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class LabelprintCustomerNumberTest extends CharacterizationTestCase
{
    private const LAYOUT = 'SST1020 kundenr';

    /** @var array<string, int> item number => varer.id */
    private static array $items = [];

    /** The regnskab's temp directory, when this class made it (an installation has it; a fresh checkout may not). */
    private static ?string $madeTemp = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $temp = dirname(__DIR__, 3) . '/temp/' . CharacterizationEnv::testDb();
        if (!is_dir($temp)) {
            mkdir($temp, 0700, true);
            self::$madeTemp = $temp;
        }
        self::$fx->debtor(['kontonr' => '10000', 'firmanavn' => 'Kommissionskunde 10000']);
        foreach (['kbsil10000', 'knsil10000', 'kbsø110000', 'kbsøl10000', 'VARE12345'] as $varenr) {
            $item = self::$fx->item(['varenr' => $varenr, 'salgspris' => 0, 'kostpris' => 0.6, 'stocked' => false]);
            self::$items[$varenr] = $item['id'];
        }
        self::rows(
            'INSERT INTO labels (account_id, labeltype, labelname, labeltext) VALUES (0, $1, $2, $3)',
            ['label', self::LAYOUT, "<top>\n<div id=\"main\">\n</top>\n\n<p>\nCUSTOMER=[\$kundenr] \$minbeskrivelse<br>\n</p>\n\n<bottom>\n</div>\n/bottom;"]
        );
    }

    public static function tearDownAfterClass(): void
    {
        // The page leaves each printed label in ../temp/<db>/label<n>html.
        foreach (glob(dirname(__DIR__, 3) . '/temp/' . CharacterizationEnv::testDb() . '/label*html') ?: [] as $file) {
            unlink($file);
        }
        if (self::$madeTemp !== null && is_dir(self::$madeTemp) && (scandir(self::$madeTemp) ?: []) === ['.', '..']) {
            rmdir(self::$madeTemp);
        }
        parent::tearDownAfterClass();
    }

    /** @return array<string, array{string, string}> case => [item number, the customer number on the label] */
    public static function itemNumbers(): array
    {
        return [
            'used, plain shop code'          => ['kbsil10000', '10000'],
            'new, plain shop code'           => ['knsil10000', '10000'],
            'multibyte shop code with digit' => ['kbsø110000', '10000'],
            'multibyte shop code'            => ['kbsøl10000', '10000'],
            // Not a kommission item: the text from position 5, as before.
            'ordinary item'                  => ['VARE12345', '2345'],
        ];
    }

    #[DataProvider('itemNumbers')]
    public function test_the_item_card_label_prints_the_customer_in_the_item_number(string $varenr, string $account): void
    {
        $query = http_build_query([
            'id' => self::$items[$varenr],
            'stregkode' => $varenr,
            'src' => 'local.png',
            'labelName' => self::LAYOUT,
            'single' => 1,
        ]);
        $res = $this->runChildJson('run_labelprint_page.php', [CharacterizationEnv::sessionId(), $query]);
        $html = (string)$res['html'];
        $diagnostics = (array)$res['diagnostics'];

        $this->assertSame(1, preg_match('/CUSTOMER=\[([^\]]*)\]/', $html, $m), "the label is printed.\n$html");
        $this->assertSame($account, $m[1]);
        $changed = array_values(array_filter(
            $diagnostics,
            static fn (string $d): bool => str_contains($d, 'commissionAccountNo.php') || str_contains($d, 'itemAccount')
        ));
        $this->assertSame([], $changed, "diagnostics from the changed code.\nAll diagnostics:\n" . implode("\n", $diagnostics));
    }
}
