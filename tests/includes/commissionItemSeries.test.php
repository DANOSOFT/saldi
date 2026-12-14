<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/commissionItemSeries.php';

/**
 * SD-831: how far the kommission item series (kb/kn + shop code + customer number) is extended, and which customer
 * numbers may extend it at all. A number far past the series (a phone or CVR number used as account number) must
 * never create items (review on PR #1139).
 */
final class commissionItemSeries extends TestCase
{
    public function testTheLastItemGivesTheNextBlock(): void
    {
        $this->assertSame(9999, commissionItemSeriesLastNo(4999, 4999));
        $this->assertSame(14999, commissionItemSeriesLastNo(9999, 9999));
        $this->assertSame(19999, commissionItemSeriesLastNo(14999, 14999));
    }

    public function testACustomerBeforeTheLastItemStillFillsTheNextBlock(): void
    {
        $this->assertSame(9999, commissionItemSeriesLastNo(4964, 4964));
    }

    public function testAJumpFillsUpToTheBlockThatHoldsTheCustomer(): void
    {
        $this->assertSame(14999, commissionItemSeriesLastNo(4999, 12000));
        $this->assertSame(14999, commissionItemSeriesLastNo(4999, 9999));
        $this->assertSame(19999, commissionItemSeriesLastNo(4999, 14999));
    }

    public function testTheLimitIsTwoBlocks(): void
    {
        $this->assertSame(2 * COMMISSION_ITEM_SERIES_BLOCK, COMMISSION_ITEM_SERIES_MAX_JUMP);
        $this->assertSame(10000, COMMISSION_ITEM_SERIES_MAX_JUMP);
    }

    public function testCustomersWithinTwoBlocksOfTheLastItemExtendTheSeries(): void
    {
        $this->assertTrue(commissionItemSeriesInReach(4999, 4999));
        $this->assertTrue(commissionItemSeriesInReach(4999, 12000));
        $this->assertTrue(commissionItemSeriesInReach(4999, 14999));
    }

    public function testCustomersBeforeOrFarPastTheLastItemDoNot(): void
    {
        $this->assertFalse(commissionItemSeriesInReach(4999, 4998));
        $this->assertFalse(commissionItemSeriesInReach(4999, 15000));
        $this->assertFalse(commissionItemSeriesInReach(4999, 12345678));
        $this->assertFalse(commissionItemSeriesInReach(4999, 0));
    }

    public function testNothingIsDoneWhenATransactionIsOpenOrThereIsNoWayToAsk(): void
    {
        // An open transaktion(), no connection, or the old mysql extension (no way to ask) all mean: not now
        $this->assertSame('open', commissionItemSeriesTransactionState(null, 'postgresql', 1));
        $this->assertSame('open', commissionItemSeriesTransactionState(null, 'postgresql', 0));
        $this->assertSame('open', commissionItemSeriesTransactionState(false, 'mysqli', 0));
        $this->assertSame('open', commissionItemSeriesTransactionState(new stdClass(), 'mysql', 0));
    }

    public function testOnlyItemsOfTheSeriesHaveANumber(): void
    {
        // kb/kn + a 3-character shop code without digits + a number without a leading zero (review round 33, PR #1139)
        $this->assertSame(4999, commissionItemSeriesNumber('kb', 'kbsil4999'));
        $this->assertSame(5000, commissionItemSeriesNumber('kn', 'KNsil5000'));
        $this->assertSame(5000, commissionItemSeriesNumber('kb', 'kbab-5000'));
        // An ordinary item that only looks like the next number, e.g. kb + 123 + 5000
        $this->assertSame(0, commissionItemSeriesNumber('kb', 'kb1235000'));
        $this->assertSame(0, commissionItemSeriesNumber('kb', 'kbsil05000'));
        $this->assertSame(0, commissionItemSeriesNumber('kb', 'knsil5000'));
    }

    public function testOneRunCreatesAtMostThreeBlocksPerSeries(): void
    {
        // The furthest customer within reach of 4999 is 14999, a block end, so the block after it is made too
        $topNo = 4999;
        $lastNo = commissionItemSeriesLastNo($topNo, $topNo + COMMISSION_ITEM_SERIES_MAX_JUMP);
        $this->assertSame(3 * COMMISSION_ITEM_SERIES_BLOCK, $lastNo - $topNo);
    }
}
