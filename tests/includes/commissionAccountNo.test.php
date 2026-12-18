<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/commissionAccountNo.php';

/**
 * SST-1020: a kommission customer's account number may have any number of digits.
 *
 * A kommission item number is «kb» (used) or «kn» (new), a 3-character shop code and the customer's account number
 * (kbsil4999). The settlement writes «Afr: <account> ...» into the payment reference, which the bank statement and
 * the payment list repeat. Several places read the account as exactly 4 characters, so customer 10000 became 1000.
 *
 * History:
 * 20261217 CL/MMR Created (SST-1020).
 * 20261218 CL/MMR SST-1020 A settlement period needs two real dates, the first not after the second (Codex).
 */
final class commissionAccountNo extends TestCase
{
    /**
     * @return array<string, array{mixed, string}>
     */
    public static function itemNumbers(): array
    {
        return [
            '3 digits'                  => ['kbsil999', '999'],
            '4 digits'                  => ['kbsil1000', '1000'],
            '4 digits, top'             => ['kbsil9999', '9999'],
            '5 digits'                  => ['kbsil10000', '10000'],
            '5 digits, neighbour'       => ['kbsil11000', '11000'],
            '6 digits'                  => ['kbsil100000', '100000'],
            'new item'                  => ['knsil10000', '10000'],
            'multibyte shop code'       => ['kbsøl10000', '10000'],
            'shop code with a digit'    => ['kbab110000', '10000'],
            'no account'                => ['kbsil', ''],
            'letters after the digits'  => ['kbsil1000a', ''],
            'not kb or kn'              => ['kxsil1000', ''],
            'not a kommission item'     => ['VARE10000', ''],
            'shop code too short'       => ['kbs', ''],
            'empty'                     => ['', ''],
            'null'                      => [null, ''],
        ];
    }

    #[DataProvider('itemNumbers')]
    public function test_the_account_in_an_item_number(mixed $itemNo, string $account): void
    {
        $this->assertSame($account, commissionItemNoAccount($itemNo));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function settlementTexts(): array
    {
        return [
            'payment list, 4 digits'      => ['Afr: 1000 - Kunde A', '1000'],
            'payment list, 5 digits'      => ['Afr: 10000 - Kunde B', '10000'],
            'payment list, 5 digits nb'   => ['Afr: 11000 - Kunde C', '11000'],
            'payment list, 3 digits'      => ['Afr: 999 - Kunde D', '999'],
            'settlement period, 4 digits' => ['Afr: 9999 01-11-26 - 30-11-26', '9999'],
            'settlement period, 5 digits' => ['Afr: 10000 01-11-26 - 30-11-26', '10000'],
            '6 digits, text cut off'      => ['Afr: 100000', '100000'],
            'no space after the colon'    => ['Afr:10000 - Kunde', '10000'],
            'no number'                   => ['Afr: Kunde A', ''],
            'not a settlement'            => ['Overførsel 10000', ''],
            'Afr later in the text'       => ['Betaling Afr: 10000', ''],
            'empty'                       => ['', ''],
            'null'                        => [null, ''],
        ];
    }

    #[DataProvider('settlementTexts')]
    public function test_the_account_in_a_settlement_text(mixed $text, string $account): void
    {
        $this->assertSame($account, commissionSettlementAccount($text));
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function settlementPeriods(): array
    {
        return [
            'Afregn kommission, 8 digits'   => ['Afr: 12 01112026 - 30112026', true],
            'dashed, 2-digit year'          => ['Afr: 12 01-11-26 - 30-11-26', true],
            'dashed, 4-digit year'          => ['Afr: 12 01-11-2026 - 30-11-2026', true],
            '6 digits'                      => ['Afr: 12 011126 - 301126', true],
            'with a share after it'         => ['Afr: 12 01-11-2026 - 30-11-2026 (60%)', true],
            'leap day 2024'                 => ['Afr: 12 01022024 - 29022024', true],
            'no leap day 2026'              => ['Afr: 12 01022026 - 29022026', false],
            '31 November'                   => ['Afr: 12 01-11-26 - 31-11-26', false],
            '31 April as the start'         => ['Afr: 12 31-04-2026 - 01-05-2026', false],
            'numbers that are no dates'     => ['Afr: 12 123456 - 654321', false],
            'start after the end'           => ['Afr: 12 30112026 - 01112026', false],
            'end date cut off'              => ['Afr: 12 01112026 - 3011', false],
            'one digit'                     => ['Afr: 12 1', false],
            'a year alone'                  => ['Afr: 12 2026 invoice', false],
            'payment list'                  => ['Afr: 12 - Leverandør 31-12-2026', false],
            'null'                          => [null, false],
        ];
    }

    #[DataProvider('settlementPeriods')]
    public function test_a_settlement_period_needs_two_real_dates(mixed $text, bool $period): void
    {
        $this->assertSame($period, commissionSettlementHasPeriod($text));
    }
}
