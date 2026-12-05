<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// 20261203 CL/MMR SST-1070 Pins which VAT-number countries cvrnr_omr() counts as EU.
//
//                  Sales (includes/ordrefunc.php), purchases (kreditor/bogfor.php) and the EU sales list
//                  (finans/listeangivelse.php) choose the EU account or list the customer only when
//                  cvrnr_omr(cvrnr_land($cvrnr)) gives "EU". Bulgaria and Croatia were missing from the list,
//                  so their VAT numbers counted as outside the EU.
//
// History:
// 20261203 CL/MMR SST-1070 created.

require_once __DIR__ . '/../../../includes/std_func.php';

final class CvrnrOmrEuCountriesTest extends TestCase
{
    /**
     * A VAT number from each of the 26 other EU countries, in the shape the country uses
     * (Greece writes EL, which cvrnr_land() turns into "gr").
     *
     * @return array<string, array{0: string}>
     */
    public static function euVatNumbers(): array
    {
        $numbers = [
            'ATU12345678', 'BE0123456789', 'BG123456789', 'CY12345678X', 'CZ12345678', 'DE123456789',
            'EE123456789', 'EL123456789', 'ESX1234567X', 'FI12345678', 'FRXX123456789', 'HR12345678901',
            'HU12345678', 'IE1234567X', 'IT12345678901', 'LT123456789', 'LU12345678', 'LV12345678901',
            'MT12345678', 'NL123456789B01', 'PL1234567890', 'PT123456789', 'RO1234567890',
            'SE123456789001', 'SI12345678', 'SK1234567890',
        ];
        $cases = [];
        foreach ($numbers as $number) {
            $cases[$number] = [$number];
        }
        return $cases;
    }

    #[DataProvider('euVatNumbers')]
    public function testEveryOtherEuCountryCountsAsEu(string $vatNumber): void
    {
        self::assertSame('EU', cvrnr_omr(cvrnr_land($vatNumber, 'dk'), 'dk'), $vatNumber);
    }

    public function testBulgariaAndCroatiaCountAsEu(): void
    {
        // The two countries the list missed: before the fix both gave "UD".
        self::assertSame('EU', cvrnr_omr('bg', 'dk'));
        self::assertSame('EU', cvrnr_omr('hr', 'dk'));
        self::assertSame('EU', cvrnr_omr(cvrnr_land('BG123456789', 'dk'), 'dk'));
        self::assertSame('EU', cvrnr_omr(cvrnr_land('HR12345678901', 'dk'), 'dk'));
    }

    public function testTheCompanysOwnCountryIsDomestic(): void
    {
        self::assertSame('DK', cvrnr_omr(cvrnr_land('DK12345678', 'dk'), 'dk'));
        self::assertSame('DK', cvrnr_omr(cvrnr_land('12345678', 'dk'), 'dk'));
    }

    public function testCountriesOutsideTheEuStayOutside(): void
    {
        foreach (['GB123456789', 'NO123456789MVA', 'CHE123456789', 'GL123456'] as $vatNumber) {
            self::assertSame('UD', cvrnr_omr(cvrnr_land($vatNumber, 'dk'), 'dk'), $vatNumber);
        }
    }
}
