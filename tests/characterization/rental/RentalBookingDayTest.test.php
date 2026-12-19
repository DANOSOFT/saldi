<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/stdFunc/rentalBookingDate.php';

// 20261219 CL/MMR SST-1122 Pins how createBooking (remoteBooking/api.php, mysale/api.php) reads start_date and end_date.
//                 They were read with strtotime(), so 2026-02-30 became 2 March, 10/12/2026 became 12 October and a time of day was kept.
//                 Only a day written YYYY-MM-DD, as the booking pages send it, is a day now; it is local midnight, as strtotime() gave.
//                 Year 0000 is no day: PostgreSQL does not take it in the order's dates (Codex round 1).
final class RentalBookingDayTest extends TestCase
{
    private static string $tz;

    public static function setUpBeforeClass(): void
    {
        self::$tz = date_default_timezone_get();
        date_default_timezone_set('Europe/Copenhagen');
    }

    public static function tearDownAfterClass(): void
    {
        date_default_timezone_set(self::$tz);
    }

    /** @return array<string, array{string}> days the booking pages send */
    public static function days(): array
    {
        return [
            'an ordinary day'        => ['2026-12-11'],
            'the last of February'   => ['2027-02-28'],
            'a leap day'             => ['2028-02-29'],
            'year 0001'              => ['0001-01-01'],
            'year 9999'              => ['9999-12-31'],
            'the day summer time ends' => ['2026-10-25'],
        ];
    }

    #[DataProvider('days')]
    public function test_a_day_written_yyyy_mm_dd_is_local_midnight_as_before(string $day): void
    {
        $this->assertSame(strtotime($day), rental_booking_day($day));
        $this->assertSame('00:00:00', date('H:i:s', rental_booking_day($day)));
    }

    /** @return array<string, array{mixed}> values that are not a day written YYYY-MM-DD */
    public static function notDays(): array
    {
        return [
            '30 February'          => ['2026-02-30'],
            '29 February, no leap' => ['2027-02-29'],
            '31 April'             => ['2027-04-31'],
            'year 0000'            => ['0000-01-01'],
            'year 0000 leap day'   => ['0000-02-29'],
            'month 13'             => ['2026-13-01'],
            'day 00'               => ['2026-12-00'],
            'DD/MM/YYYY'           => ['10/12/2026'],
            'DD-MM-YYYY'           => ['10-12-2026'],
            'no leading zeros'     => ['2026-1-5'],
            'a time of day'        => ['2026-12-11 12:00'],
            'ISO with time'        => ['2026-12-11T00:00:00Z'],
            'a relative day'       => ['tomorrow'],
            'spaces around'        => [' 2026-12-11'],
            'a line break after'   => ["2026-12-11\n"],
            'empty'                => [''],
            'a number'             => [20261211],
            'null'                 => [null],
            'an array'             => [['2026-12-11']],
        ];
    }

    #[DataProvider('notDays')]
    public function test_anything_else_is_no_day(mixed $text): void
    {
        $this->assertFalse(rental_booking_day($text));
    }

    public function test_both_create_bookings_read_their_days_with_it(): void
    {
        foreach (['remoteBooking/api.php', 'mysale/api.php'] as $script) {
            $src = (string) file_get_contents(__DIR__ . '/../../../' . $script);
            $this->assertStringContainsString('$from = rental_booking_day(ifset($data, "start_date", ""));', $src, $script);
            $this->assertStringContainsString('$to = rental_booking_day(ifset($data, "end_date", ""));', $src, $script);
        }
    }
}
