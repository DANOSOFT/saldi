<?php
// 20261216 CL/MMR SST-1139 The serial number window's purchase order column for delivered serial numbers.
//                 The display loop is lifted out of debitor/serienummer.php and run against a fake database, so the test sees the cell the page prints.
namespace SerialNumberPurchaseOrderFixture {

    /** One query's worth of rows, handed back by db_fetch_array() one at a time. */
    final class Result
    {
        private array $rows;

        public function __construct(array $rows)
        {
            $this->rows = $rows;
        }

        public function next()
        {
            if ($this->rows === array()) {
                return false;
            }
            return array_shift($this->rows);
        }
    }

    /** Routes each query to fixture rows by pattern; an unplanned query is an error. */
    final class Db
    {
        /** @var array<int, array{0: string, 1: array}> */
        public static array $plan = array();

        public static function select(string $sql): Result
        {
            foreach (self::$plan as $entry) {
                if (preg_match($entry[0], $sql)) {
                    return new Result($entry[1]);
                }
            }
            throw new \RuntimeException('no fixture matches query: ' . $sql);
        }
    }

    function db_select($sql, $context = null)
    {
        return Db::select((string)$sql);
    }

    function db_fetch_array($result)
    {
        return $result->next();
    }
}

namespace {

    use PHPUnit\Framework\TestCase;

    final class SerialNumberPurchaseOrderTest extends TestCase
    {
        private const PAGE = __DIR__ . '/../../../debitor/serienummer.php';

        /** The loop that prints the serial numbers already delivered on the sales line. */
        private static function deliveredBlock(): string
        {
            $src = file_get_contents(self::PAGE);
            self::assertNotFalse($src, 'could not read debitor/serienummer.php');
            $start = strpos($src, '$query = db_select("select * from serienr where vare_id=$vare_id and batch_salg_id > 0');
            self::assertNotFalse($start, 'delivered serial number query not found');
            $end = strpos($src, 'if ($sn_antal < $antal){', $start);
            self::assertNotFalse($end, 'end of the delivered serial number loop not found');
            return substr($src, $start, $end - $start);
        }

        /**
         * Runs the loop for one delivered serial number bought on purchase order id 9120, order number 41.
         *
         * @param array<int, array{ordrenr: string, id: string}> $orderRows rows the order lookup returns
         */
        private static function render(array $orderRows): string
        {
            \SerialNumberPurchaseOrderFixture\Db::$plan = array(
                array('/^select \* from serienr where vare_id=/', array(
                    array('id' => '1', 'serienr' => 'SN-0001', 'kobslinje_id' => '5501'),
                )),
                array('/^select ordre_id from ordrelinjer where id=\'5501\'/', array(
                    array('ordre_id' => '9120'),
                )),
                array('/^select ordrer\.ordrenr, ordrer\.id from ordrelinjer,ordrer where ordrelinjer\.id=\'5501\' and ordrer\.id=ordrelinjer\.ordre_id$/', $orderRows),
            );
            $vare_id = 5;
            $linje_id = 7;
            $sn_antal = 0;
            ob_start();
            eval('namespace SerialNumberPurchaseOrderFixture; ' . self::deliveredBlock());
            return (string)ob_get_clean();
        }

        public function testDeliveredSerialNumberShowsTheOrderNumberAndLinksByTheId(): void
        {
            $html = self::render(array(array('ordrenr' => '41', 'id' => '9120')));

            $this->assertStringContainsString('<td>SN-0001</td>', $html);
            $this->assertStringContainsString("window.open('../kreditor/ordre.php?id=9120')", $html);
            $this->assertStringContainsString('<u>41</u></td>', $html);
            $this->assertStringNotContainsString('>9120<', $html);
        }

        public function testMissingPurchaseLineLeavesTheCellEmpty(): void
        {
            $html = self::render(array());

            $this->assertStringContainsString('<td>SN-0001</td>', $html);
            $this->assertStringContainsString("window.open('../kreditor/ordre.php?id=')", $html);
            $this->assertStringContainsString('<u></u></td>', $html);
        }
    }
}
