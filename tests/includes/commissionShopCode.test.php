<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/commissionShopCode.php';

/**
 * SST-1164: a kommission item number is a 2-character prefix («kb», «kn»), a 3-character shop code and the customer's
 * account number (kbsil10000). Afregn kommission and Loppeafregning read the account from byte 5, so a shop code with
 * æ, ø or å (2 bytes in UTF-8) gave 'l10000' or '110000' instead of '10000'.
 *
 * History:
 * 20261218 CL/MMR Created (SST-1164).
 */
final class commissionShopCode extends TestCase
{
    /**
     * @return array<string, array{mixed, string}>
     */
    public static function itemNumbers(): array
    {
        return [
            'ascii shop code'              => ['kbsil10000', '10000'],
            'new item'                     => ['knsil1234', '1234'],
            'ø, then a letter'             => ['kbsøl10000', '10000'],
            'ø, then a digit'              => ['kbsø110000', '10000'],
            'æ, ø and å'                   => ['knæøå4999', '4999'],
            'another prefix (Loppeafregning)' => ['xxsil10000', '10000'],
            'another prefix, with å'       => ['xxså110000', '10000'],
            'LATIN9 bytes are counted as bytes' => ["kbs\xF8l10000", '10000'],
            'only prefix and shop code'    => ['kbsøl', ''],
            'shorter'                      => ['kbs', ''],
            'empty'                        => ['', ''],
            'null'                         => [null, ''],
            'not a number is returned as it is' => ['kbsilabc', 'abc'],
        ];
    }

    #[DataProvider('itemNumbers')]
    public function test_the_account_part_starts_after_five_characters($itemNo, string $expected): void
    {
        self::assertSame($expected, commissionItemNoAfterShopCode($itemNo));
    }
}
