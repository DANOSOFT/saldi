<?php
// tests/characterization/kreditor/OrderUrlParametersSqlTest.test.php
//
// Three URL values went straight into SQL (MB-146):
// - sort in the Att. contact lookup (ansatopslag()) on creditor orders (kreditor/ordre.php) and debtor orders
//   (includes/ordrefunc.php), which went into "order by";
// - tjek and id on finans/ordre.php, the older copy of the sales order page, which went into its queries unquoted
//   (tjek) or quoted but unescaped (id).
//
// Pins: the lookup sorts by the column a heading links to (navn, tlf, mobil, email) and by name for anything else,
// so neither an unknown column nor a subquery reaches the query; finans/ordre.php reads tjek and id as whole numbers,
// so a value written as SQL cannot reach another order.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261216 CL/SZ Created for MB-146.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class OrderUrlParametersSqlTest extends CharacterizationTestCase
{
    /** A subquery that divides by zero: the page fails if it runs as part of the lookup's "order by". */
    private const DIVIDE_BY_ZERO = '(select 1/(count(*)-count(*)) from brugere)';

    private static int $creditorOrderId;
    private static int $debtorOrderId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $creditor = self::$fx->creditor();
        $debtor = self::$fx->debtor();
        self::$creditorOrderId = self::$fx->creditorOrder($creditor, [])['id'];
        self::$debtorOrderId = self::$fx->order($debtor, [], ['firmanavn' => 'MB146 Hansen'])['id'];
        // By name Anna comes first, by every other column Bente does
        foreach ([$creditor['id'], $debtor['id']] as $kontoId) {
            self::rows(
                "INSERT INTO ansatte (konto_id, navn, tlf, mobil, email) VALUES ($1, 'MB146 Bente', '11', '11', 'a@example.invalid'), ($1, 'MB146 Anna', '22', '22', 'b@example.invalid')",
                [$kontoId]
            );
        }
    }

    /** The contacts the lookup lists, in the order shown. */
    private static function contacts(string $html): array
    {
        preg_match_all('/MB146 (Anna|Bente)/', $html, $m);
        return array_values(array_unique($m[1]));
    }

    /** The Att. lookup of a creditor order, opened by its URL. Returns the HTML. */
    private function creditorLookup(string $sort): string
    {
        $query = http_build_query(['id' => self::$creditorOrderId, 'fokus' => 'kontakt', 'funktion' => 'lookup', 'sort' => $sort]);
        $res = $this->runChildJson('run_kreditor_order_page.php', ['ordre.php', $query, '', CharacterizationEnv::sessionId()]);
        return $res['html'];
    }

    /** The Att. lookup of a debtor order: the order form's Opslag with the cursor in Att., sort added to the form's URL. */
    private function debtorLookup(string $sort): string
    {
        $id = self::$debtorOrderId;
        $res = $this->runChildJson('run_debitor_order_page.php', [
            http_build_query(['id' => $id, 'sort' => $sort]),
            CharacterizationEnv::sessionId(),
            http_build_query(['lookUp' => 'Opslag', 'fokus' => 'kontakt', 'id' => $id]),
        ]);
        return $res['html'];
    }

    /** @return array<string, array{0:string, 1:list<string>}> */
    public static function sorts(): array
    {
        return [
            'no sort'          => ['', ['Anna', 'Bente']],
            'navn'             => ['navn', ['Anna', 'Bente']],
            'tlf'              => ['tlf', ['Bente', 'Anna']],
            'mobil'            => ['mobil', ['Bente', 'Anna']],
            'email'            => ['email', ['Bente', 'Anna']],
            'unknown column'   => ['nosuchcolumn', ['Anna', 'Bente']],
            'a subquery'       => [self::DIVIDE_BY_ZERO, ['Anna', 'Bente']],
        ];
    }

    #[DataProvider('sorts')]
    public function testTheCreditorContactLookupSortsOnlyByItsColumns(string $sort, array $expected): void
    {
        $this->assertSame($expected, self::contacts($this->creditorLookup($sort)), "sort=$sort");
    }

    #[DataProvider('sorts')]
    public function testTheDebtorContactLookupSortsOnlyByItsColumns(string $sort, array $expected): void
    {
        $this->assertSame($expected, self::contacts($this->debtorLookup($sort)), "sort=$sort");
    }

    /** finans/ordre.php opened by its URL. Returns the HTML. */
    private function financeOrder(array $query): string
    {
        $res = $this->runChildJson('run_debitor_order_page.php', [http_build_query($query), CharacterizationEnv::sessionId(), '', 'finans/ordre.php']);
        return $res['html'];
    }

    public function testFinanceOrderOpensAnOrderByItsId(): void
    {
        $this->assertStringContainsString('MB146 Hansen', $this->financeOrder(['id' => self::$debtorOrderId]));
    }

    public function testFinanceOrderIdWrittenAsSqlOpensNoOrder(): void
    {
        $html = $this->financeOrder(['id' => "0' or id='" . self::$debtorOrderId]);
        $this->assertStringNotContainsString('MB146 Hansen', $html, 'the id is read as 0, not as SQL that finds the order');
    }

    /** Another user who had the order open a moment ago. */
    private static function lockByAnotherUser(): void
    {
        self::rows("UPDATE ordrer SET hvem = 'mb146 other', tidspkt = $1 WHERE id = $2", [(string)time(), self::$debtorOrderId]);
    }

    public function testFinanceOrderTjekWarnsWhenAnotherUserHasTheOrder(): void
    {
        self::lockByAnotherUser();
        $html = $this->financeOrder(['tjek' => self::$debtorOrderId, 'id' => self::$debtorOrderId]);
        $this->assertStringContainsString('mb146 other', $html, 'the page says who has the order open');
    }

    public function testFinanceOrderTjekWrittenAsSqlChecksNoOrder(): void
    {
        self::lockByAnotherUser();
        $html = $this->financeOrder(['tjek' => '0 or id=' . self::$debtorOrderId]);
        $this->assertStringNotContainsString('mb146 other', $html, 'tjek is read as 0, not as SQL that finds the order');
    }
}
