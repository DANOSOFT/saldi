<?php
// tests/characterization/includes/stdFunc/ItemClosedTest.test.php
//
// item_is_closed() and item_closed_sql() (includes/stdFunc/itemClosed.php): the one test of varer.lukket.
//
// The item card, the item list and the POS scan each read varer.lukket their own way, so an item could be
// closed on one screen and open on another (MB-222): 'on' was closed on the card and at the POS but not red in
// the item lists, '00' was closed on the card and hidden by Vis udgået, Ordrestatus and Indkøb hid '' items, and
// the old-menu list's "lukket != '1'" left out every item with lukket NULL.
// Only '1' and the old 'on' mean discontinued now, for every value the column holds. The SQL form runs in the
// database in lager/ItemListClosedFilterTest; this file needs no database. The readers' wiring is read from source:
// varescan() needs a till and its whole POS screen to run.
//
// History:
// 20261214 CL/SS MB-222 Created.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../includes/stdFunc/itemClosed.php';

final class ItemClosedTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../';

    /** @return array<string, array{0:?string, 1:bool}> stored lukket, discontinued */
    public static function storedValues(): array
    {
        return [
            'never set (NULL)' => [null, false],
            'empty, as the item import wrote it' => ['', false],
            'open (0)' => ['0', false],
            'zero-like 00' => ['00', false],
            'closed (1)' => ['1', true],
            'closed, legacy on' => ['on', true],
        ];
    }

    #[DataProvider('storedValues')]
    public function test_only_1_and_on_are_closed(?string $lukket, bool $closed): void
    {
        $this->assertSame($closed, item_is_closed($lukket));
    }

    public function test_the_sql_form_takes_only_a_column_name(): void
    {
        $this->assertSame("coalesce(trim(varer.lukket),'') in ('1','on')", item_closed_sql('varer.lukket'));
        $this->expectException(InvalidArgumentException::class);
        item_closed_sql("lukket) or (1=1");
    }

    /** @return array<string, array{0:string, 1:string, 2:string}> file, the shared call it makes, the old inline test it no longer has */
    public static function readers(): array
    {
        return [
            'item card' => ['lager/productCardIncludes/notesEtc.php', 'if (!item_is_closed($lukket))', 'if (!$lukket)'],
            'old-menu item list filter' => ['lager/varer.php', "\" and not \" . item_closed_sql('lukket')", "lukket != '1'"],
            'old-menu item list red row' => ['lager/varer.php', '(item_is_closed($lukket[$v]))', "(\$lukket[\$v]=='1')"],
            'POS scan' => ['debitor/func/pos_ordre_itemscan.php', 'if (item_is_closed($lukket[0]))', 'if ($lukket[0])'],
            'Lager → Varer tab Vareliste, Vis udgået' => ['lager/lister/vareliste.php', "\"sqlOff\" => \"(not \" . item_closed_sql('v.lukket') . \")\"", 'v.lukket IS NULL OR'],
            'Lager → Varer tab Vareliste, red row' => ['lager/lister/vareliste.php', "return item_is_closed(\$row['lukket']) ? \"color: #f00;\" : \"\";", "switch (\$row['lukket'])"],
            'Lager → Varer tab Ordrestatus, Vis udgået' => ['lager/lister/ordrestatus.php', "\"sqlOff\" => \"(not \" . item_closed_sql('v.lukket') . \")\"", 'v.lukket IS NULL OR'],
            'Lager → Varer tab Ordrestatus, red row' => ['lager/lister/ordrestatus.php', "return item_is_closed(\$row['lukket']) ? \"color: #f00;\" : \"\";", "switch (\$row['lukket'])"],
            'Lager → Varer tab Indkøb, Vis udgået' => ['lager/lister/indkøb.php', "\"sqlOff\" => \"(not \" . item_closed_sql('v.lukket') . \")\"", 'v.lukket IS NULL OR'],
            'Lager → Varer tab Indkøb, red row' => ['lager/lister/indkøb.php', "return item_is_closed(\$row['lukket']) ? \"color: #f00;\" : \"\";", "switch (\$row['lukket'])"],
            'Lager → Varer tab Styklister, Vis udgået' => ['lager/lister/styklister.php', "\"sqlOff\" => \"(not \" . item_closed_sql('v.lukket') . \")\"", 'v.lukket IS NULL OR'],
            'Lager → Varer tab Styklister, red row' => ['lager/lister/styklister.php', "return item_is_closed(\$row['lukket']) ? \"color: #f00;\" : \"\";", "switch (\$row['lukket'])"],
            'item import' => ['systemdata/importer_varer.php', "\$vare_b=\$vare_b.\",'\" . ItemClosed::OPEN . \"'\";", "\$vare_b=\$vare_b.\",''\";"],
        ];
    }

    #[DataProvider('readers')]
    public function test_each_reader_uses_the_shared_test(string $file, string $shared, string $old): void
    {
        $code = (string)file_get_contents(self::ROOT . $file);
        $this->assertStringContainsString($shared, $code, "$file decides it with the shared test");
        $this->assertStringNotContainsString($old, $code, "$file no longer decides it on its own");
    }
}
