<?php
// 20261118 CL/MMR SST-1033 Runs the receipt half of kreditor/modtag.php's lot loop against recorded queries.
//
// A receipt of a batch-controlled item (group box8 and box9 on) is its own lot, so it must not cover negative rest on older lots.
// MEDshop received 5 x 966040 and 1 went to a 2021 return lot, after which an order of 4 could not be delivered.
// Items without batch control keep covering negative rest as before (cost price of earlier sales).
// 20261202 CL/MMR SST-1033 (review) A batch-controlled receipt ties the deficit rows that fit in what it received to the purchase line.
//
// The rule: only the lot written by this receipt is offered, oldest hole first, each must fit whole, nothing while another line of the
// order has negative rest. A tied hole keeps its negative rest and the new lot keeps all its units; the link lets the invoice price it.
namespace ModtagLotRestFixture {

    final class Db
    {
        /** @var array<int, string> */
        public static array $writes = array();
        /** @var array<int, string> */
        public static array $selects = array();
        /** @var array<string, array<int, array<string, mixed>>> */
        public static array $rows = array();
    }

    /** Returns the rows registered for the first fixture key the query contains, less holes already tied, as the database would. */
    function db_select($qtxt, $spor = '')
    {
        Db::$selects[] = (string)$qtxt;
        foreach (Db::$rows as $needle => $rows) {
            if (strpos((string)$qtxt, $needle) !== false) {
                if (strpos((string)$qtxt, "ordre_id='0'") !== false) {
                    $rows = array_values(array_filter($rows, static function (array $row): bool {
                        foreach (Db::$writes as $w) {
                            if (strpos($w, ",linje_id='100' where id = '" . $row['id'] . "'") !== false) {
                                return false;
                            }
                        }
                        return true;
                    }));
                }
                return new \ArrayIterator($rows);
            }
        }
        return new \ArrayIterator(array());
    }

    function db_fetch_array($q)
    {
        if (!$q->valid()) {
            return false;
        }
        $row = $q->current();
        $q->next();
        return $row;
    }

    function db_modify($qtxt, $spor = '')
    {
        Db::$writes[] = (string)$qtxt;
        return true;
    }

    /** Same escaping as includes/db_query.php for PostgreSQL: doubles a quote. */
    function db_escape_string($s)
    {
        return str_replace("'", "''", (string)$s);
    }

}

namespace {

    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class ModtagLotRestTest extends TestCase
    {
        private const MODTAG = __DIR__ . '/../../../kreditor/modtag.php';

        private static function source(): string
        {
            $src = file_get_contents(self::MODTAG);
            self::assertNotFalse($src, 'could not read kreditor/modtag.php');
            return $src;
        }

        /**
         * Lifts the second line loop (the lot rest bookkeeping after the stock update) and runs it for one
         * received line: 5 units of item 2294 on purchase order 10, line 100, own lot 500.
         *
         * @param array<string, array<int, array<string, mixed>>> $rows
         * @param array<int, int> $lotsBefore lots the line had before this receipt (400; 500 is this receipt's own lot)
         * @return array<int, string> the db_modify() calls
         */
        private function receive(bool $lotOwnReceipt, array $rows, array $lotsBefore = array(400)): array
        {
            $src = self::source();
            $from = strpos($src, "\tfor (\$x=1; \$x<=\$linjeantal; \$x++) {\n\t\tif (\$leveres[\$x]<0) { #returnering af vare");
            $to = strpos($src, "\ttransaktion(\"commit\");", (int)$from);
            self::assertNotFalse($from, 'the lot loop no longer starts with the return branch');
            self::assertNotFalse($to, 'the lot loop no longer ends before the commit');
            $block = substr($src, $from, $to - $from);

            \ModtagLotRestFixture\Db::$writes = array();
            \ModtagLotRestFixture\Db::$selects = array();
            \ModtagLotRestFixture\Db::$rows = $rows;
            $id = 10;
            $levdate = '2026-11-18';
            $linjeantal = 1;
            $leveres = array(1 => 5);
            $vare_id = array(1 => 2294);
            $linje_id = array(1 => 100);
            $lager = array(1 => 1);
            $lotOwnReceipt = array(1 => $lotOwnReceipt);
            $lotsBefore = array(1 => $lotsBefore);
            eval('namespace ModtagLotRestFixture; ' . $block);
            return \ModtagLotRestFixture\Db::$writes;
        }

        /**
         * The receipt's own lot, and a 2021 return lot on another purchase order left at rest -1.
         *
         * @return array<string, array<int, array{id: int, rest: int, kobsdate: string|null}>> rows per query fragment
         */
        private static function otherOrderRows(): array
        {
            return array(
                "ordre_id='10' and vare_id='2294' and linje_id='100'" => array(
                    array('id' => 500, 'rest' => 5, 'kobsdate' => '2026-11-18'),
                ),
                "ordre_id!='0' and ordre_id!='10' and vare_id='2294' and rest<'0'" => array(
                    array('id' => 81843, 'rest' => -1, 'kobsdate' => '2021-03-10'),
                ),
            );
        }

        /**
         * The receipt's own lot, and a hole (antal 0, ordre 0) from a sale before the item had a lot.
         *
         * @return array<string, array<int, array{id: int, rest: int, kobsdate: string|null}>> rows per query fragment
         */
        private static function holeRows(): array
        {
            return array(
                "ordre_id='10' and vare_id='2294' and linje_id='100'" => array(
                    array('id' => 500, 'rest' => 5, 'kobsdate' => '2026-11-18'),
                ),
                "antal='0' and ordre_id='0' and vare_id='2294' and rest<'0'" => array(
                    array('id' => 167696, 'rest' => -2, 'kobsdate' => null),
                ),
            );
        }

        /**
         * The rows a batch-controlled receipt reads: negative rest on other lines of order 10, the lots on line 100 in
         * id order, and the holes in id order.
         *
         * @param array<int, array{id: int, rest: float|string}> $lots 500 is this receipt's lot, 400 is from an earlier receipt
         * @param array<int, array{id: int, rest: int|string, kobsdate: string|null}> $holes
         * @param array<int, array{id: int}> $sameOrderNegative rows with negative rest on other lines of order 10
         * @return array<string, array<int, array<string, mixed>>> rows per query fragment
         */
        private static function batchRows(array $lots, array $holes, array $sameOrderNegative = array()): array
        {
            return array(
                "ordre_id='10' and vare_id='2294' and rest<'0' and antal!='0' and linje_id!='100'" => $sameOrderNegative,
                "linje_id='100' and antal!='0' order by id" => $lots,
                "antal='0' and ordre_id='0' and vare_id='2294' and rest<'0'" => $holes,
            );
        }

        /** @return array<int, array{id: int, rest: float}> the receipt's own lot 500 with the given rest */
        private static function lot(float $rest): array
        {
            return array(array('id' => 500, 'rest' => $rest));
        }

        /** @return string the tie of one hole to purchase order 10, line 100 */
        private static function tie(int $hole, string $kobsdate = '2026-11-18'): string
        {
            return "update batch_kob set kobsdate='$kobsdate',ordre_id='10',linje_id='100' where id = '$hole'";
        }

        public function testABatchControlledReceiptLeavesNegativeRestOnAnotherOrderAlone(): void
        {
            self::assertSame(array(), $this->receive(true, self::otherOrderRows()));
        }

        public function testABatchControlledReceiptTiesAHoleToItsLineWithoutTakingUnits(): void
        {
            $writes = $this->receive(true, self::batchRows(self::lot(5), array(
                array('id' => 167696, 'rest' => -2, 'kobsdate' => null),
            )));
            self::assertSame(array(self::tie(167696)), $writes,
                'the hole is tied to the purchase line, and neither its rest nor the new lot changes');
        }

        public function testATiedHoleKeepsItsOwnKobsdate(): void
        {
            $writes = $this->receive(true, self::batchRows(self::lot(5), array(
                array('id' => 167696, 'rest' => -2, 'kobsdate' => '2026-10-01'),
            )));
            self::assertSame(array(self::tie(167696, '2026-10-01')), $writes);
        }

        public function testOldestHolesThatFitWholeAreTied(): void
        {
            // Lot rest 5: -7 does not fit, -3 does (2 left), -4 does not, -2 does (0 left), -1 is not read.
            $writes = $this->receive(true, self::batchRows(self::lot(5), array(
                array('id' => 1, 'rest' => -7, 'kobsdate' => null),
                array('id' => 2, 'rest' => -3, 'kobsdate' => null),
                array('id' => 3, 'rest' => -4, 'kobsdate' => null),
                array('id' => 4, 'rest' => -2, 'kobsdate' => null),
                array('id' => 5, 'rest' => -1, 'kobsdate' => null),
            )));
            self::assertSame(array(self::tie(2), self::tie(4)), $writes);
        }

        public function testAHoleThatExactlyFitsIsTied(): void
        {
            $writes = $this->receive(true, self::batchRows(self::lot(3), array(
                array('id' => 700, 'rest' => '-3.000', 'kobsdate' => null),
            )));
            self::assertSame(array(self::tie(700)), $writes);
        }

        public function testTwoPartialReceiptsAreNotPooled(): void
        {
            $writes = $this->receive(true, self::batchRows(
                array(array('id' => 400, 'rest' => 2), array('id' => 500, 'rest' => 2)),
                array(array('id' => 700, 'rest' => -3, 'kobsdate' => null))
            ));
            self::assertSame(array(), $writes);
        }

        public function testALotFromAnEarlierReceiptIsNotOfferedAgain(): void
        {
            // Lot 400 has 3 now, whatever happened to it since its own receipt; only this receipt's 2 is offered.
            $writes = $this->receive(true, self::batchRows(
                array(array('id' => 400, 'rest' => 3), array('id' => 500, 'rest' => 2)),
                array(array('id' => 700, 'rest' => -3, 'kobsdate' => null), array('id' => 701, 'rest' => -2, 'kobsdate' => null))
            ));
            self::assertSame(array(self::tie(701)), $writes);
            self::assertSame(array(), $this->receive(true, self::batchRows(
                array(array('id' => 400, 'rest' => 3), array('id' => 500, 'rest' => 2)),
                array(array('id' => 700, 'rest' => -3, 'kobsdate' => null))
            )), 'a hole of 3 does not fit this receipt\'s 2');
        }

        public function testHolesTiedAtAnEarlierReceiptDoNotReduceThisReceiptsLot(): void
        {
            $writes = $this->receive(true, self::batchRows(
                array(array('id' => 400, 'rest' => 2), array('id' => 500, 'rest' => 3)),
                array(array('id' => 9, 'rest' => -3, 'kobsdate' => null))
            ));
            self::assertSame(array(self::tie(9)), $writes);
        }

        public function testALotTheLineHadBeforeThisReceiptIsNotOffered(): void
        {
            // reservation() updated a lot that was already there (antal not 0 before): it is not this receipt's lot.
            $writes = $this->receive(true, self::batchRows(array(array('id' => 400, 'rest' => 5)), array(
                array('id' => 700, 'rest' => -2, 'kobsdate' => null),
            )));
            self::assertSame(array(), $writes);
        }

        public function testNothingIsTiedWhileAnotherLineOfTheOrderHasNegativeRest(): void
        {
            $holes = array(array('id' => 700, 'rest' => '-3.000', 'kobsdate' => null));
            $other = array(array('id' => 601));
            self::assertSame(array(), $this->receive(true, self::batchRows(self::lot(3), $holes, $other)));
            self::assertSame(array(), $this->receive(true, self::batchRows(
                array(array('id' => 400, 'rest' => '0.000'), array('id' => 500, 'rest' => '3.000')), $holes, $other)));
        }

        public function testNothingIsTiedWhenTheLotHasNothingLeft(): void
        {
            $writes = $this->receive(true, self::batchRows(self::lot(0), array(
                array('id' => 7, 'rest' => -1, 'kobsdate' => null),
            )));
            self::assertSame(array(), $writes);
        }

        public function testTheTieCastsTheHoleIdAndEscapesItsDate(): void
        {
            $writes = $this->receive(true, self::batchRows(self::lot(5), array(
                array('id' => '167696', 'rest' => '-2.000', 'kobsdate' => "2026-10-01'"),
            )));
            self::assertSame(array("update batch_kob set kobsdate='2026-10-01''',ordre_id='10',linje_id='100' where id = '167696'"), $writes);
        }

        public function testTheHoleLookupStaysInTheReceivingWarehouseInIdOrder(): void
        {
            $this->receive(true, self::batchRows(self::lot(5), array()));
            $holeQueries = array_values(array_filter(\ModtagLotRestFixture\Db::$selects,
                static fn(string $q): bool => strpos($q, "antal='0' and ordre_id='0'") !== false));
            self::assertCount(1, $holeQueries);
            self::assertStringEndsWith(" and lager = '1' order by id", $holeQueries[0]);
        }

        public function testAReceiptWithoutBatchControlStillCoversNegativeRestOnAnotherOrder(): void
        {
            self::assertSame(array(
                "update batch_kob set kobsdate='2021-03-10',rest='0' where id = 81843",
                "update batch_kob set kobsdate='2026-11-18',rest='4' where id = 500",
            ), $this->receive(false, self::otherOrderRows()));
        }

        public function testAReceiptWithoutBatchControlStillFillsAHole(): void
        {
            self::assertSame(array(
                "update batch_kob set kobsdate='2026-11-18',antal='2',ordre_id='10',linje_id='100',rest='0' where id = 167696",
                "update batch_kob set kobsdate='2026-11-18',antal=antal-2,rest='3' where id = '500'",
            ), $this->receive(false, self::holeRows()));
        }

        /**
         * box9 only takes the reservation() lot path when the group is also stock-managed (box8).
         *
         * @return array<string, array{0: string, 1: string, 2: bool}> box8, box9 and the expected flag per case
         */
        public static function groupCases(): array
        {
            return array(
                'stock-managed with batch control' => array('on', 'on', true),
                'stock-managed without batch control' => array('on', '', false),
                'batch control on a group that is not stock-managed' => array('', 'on', false),
                'neither' => array('', '', false),
            );
        }

        #[DataProvider('groupCases')]
        public function testOnlyStockManagedBatchControlledGroupsKeepTheReceiptOnItsOwnLot(string $box8, string $box9, bool $expected): void
        {
            self::assertSame(1, preg_match('/^\s*(\$lotOwnReceipt\[\$x\]\s*=.*;)\s*$/m', self::source(), $m),
                'the batch-control flag is no longer set in the stock loop');
            $x = 1;
            $lotOwnReceipt = array();
            eval($m[1]);
            self::assertSame($expected, $lotOwnReceipt[1]);
        }
    }
}
