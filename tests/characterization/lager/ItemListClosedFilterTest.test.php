<?php
// tests/characterization/lager/ItemListClosedFilterTest.test.php
//
// The item list (lager/varer.php) without Vis udgåede: which items its open view keeps, for every value
// varer.lukket holds, run in the database as the list runs it.
//
// The list left items out with "lukket != '1'", which is never true for NULL, so an item with lukket NULL was
// missing from the open list, and an item stored with the old 'on' was listed although the card and the POS
// treat it as discontinued (MB-222). The list now uses item_closed_sql(), the SQL form of item_is_closed().
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/SS MB-222 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../../includes/stdFunc/itemClosed.php';

final class ItemListClosedFilterTest extends CharacterizationTestCase
{
    /** @var list<int> varer.id of the items this test made */
    private array $items = [];

    protected function tearDown(): void
    {
        foreach ($this->items as $id) {
            self::rows('DELETE FROM varer WHERE id = $1', [$id]);
        }
        $this->items = [];
    }

    public function test_the_open_view_keeps_exactly_the_items_item_is_closed_calls_open(): void
    {
        $stored = [null, '', '0', '00', '1', 'on'];
        $byId = [];
        foreach ($stored as $lukket) {
            $id = self::$fx->item()['id'];
            $this->items[] = $id;
            self::rows('UPDATE varer SET lukket = $1 WHERE id = $2', [$lukket, $id]);
            $byId[$id] = $lukket;
        }
        $ids = implode(',', array_keys($byId));

        // The list's own condition, as lager/varer.php adds it to $udvalg when Vis udgåede is off.
        $listed = array_map(
            static fn(array $row): int => (int)$row['id'],
            self::rows("SELECT id FROM varer WHERE id IN ($ids) and not " . item_closed_sql('lukket') . ' ORDER BY id')
        );

        $expected = array_keys(array_filter($byId, static fn(?string $lukket): bool => !item_is_closed($lukket)));
        sort($expected);
        $this->assertSame($expected, $listed, 'the open list holds the items the card and the POS treat as open');
        $this->assertCount(4, $listed, "NULL, '', '0' and '00' are listed; '1' and 'on' are not");
    }
}
