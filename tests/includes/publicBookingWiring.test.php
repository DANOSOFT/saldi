<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261130 CL/MMR SST-1045 Created. Pins where the public booking pages check the booking's key and the Mit Salg login:
//                 before any action reads or changes a booking, an order or a customer. Asserted on the source, so it runs
//                 without a database or a web server.

final class publicBookingWiring extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private function source(string $file): string
    {
        $text = file_get_contents(self::ROOT . '/' . $file);
        $this->assertIsString($text, $file);
        return $text;
    }

    /** @return array<string, array{0: string}> */
    public static function apiFiles(): array
    {
        return ['remoteBooking' => ['remoteBooking/api.php'], 'mysale' => ['mysale/api.php']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('apiFiles')]
    public function testGuardRunsBeforeEveryBookingAction(string $file): void
    {
        $src = $this->source($file);
        $guard = strpos($src, 'public_booking_guard($db);');
        $this->assertNotFalse($guard, "$file calls public_booking_guard()");
        $this->assertNotFalse(strpos($src, 'publicBookingKey.php'), "$file loads includes/publicBookingKey.php");
        foreach (['createBooking', 'updateBooking', 'getOrder'] as $action) {
            $handler = strpos($src, 'isset($_GET["' . $action . '"])');
            $this->assertNotFalse($handler, "$file has $action");
            $this->assertLessThan($handler, $guard, "$file checks the caller before $action");
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('apiFiles')]
    public function testCreateBookingAnswersWithTheKey(string $file): void
    {
        $this->assertStringContainsString('"key" => public_booking_key($data["booking_id"])', $this->source($file));
    }

    public function testMySaleCustomerActionsAreGuardedAndGetUserHasNoPassword(): void
    {
        $src = $this->source('mysale/api.php');
        $guard = strpos($src, 'public_booking_guard($db);');
        foreach (['getUser', 'getAllBookingsByUser'] as $action) {
            $handler = strpos($src, 'isset($_GET["' . $action . '"])');
            $this->assertNotFalse($handler);
            $this->assertLessThan($handler, $guard, "the login check runs before $action");
        }
        $this->assertStringContainsString("\$key !== 'password'", $src, 'getUser drops the password field');
        $this->assertStringContainsString("'getUser', 'getAllBookingsByUser'", $this->source('includes/publicBookingKey.php'));
    }

    /** @return array<string, array{0: string}> */
    public static function bookingEndpoints(): array
    {
        return [
            'remoteBooking payment link' => ['remoteBooking/vibrantPaymentLink.php'],
            'mysale payment link' => ['mysale/vibrantPaymentLink.php'],
            'remoteBooking mail' => ['remoteBooking/sendMail.php'],
            'mysale mail' => ['mysale/sendMail.php'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bookingEndpoints')]
    public function testKeyIsCheckedBeforeTheBookingIsRead(string $file): void
    {
        $src = $this->source($file);
        $check = strpos($src, 'public_booking_require_key($bookingId');
        $read = strpos($src, 'SELECT * FROM rentalperiod WHERE id = $bookingId');
        $this->assertNotFalse($check, "$file requires the booking's key");
        $this->assertNotFalse($read);
        $this->assertLessThan($read, $check, "$file checks the key before it reads the booking");
    }

    /** @return array<string, array{0: string}> */
    public static function bookingPages(): array
    {
        return ['remoteBooking' => ['remoteBooking/index.js'], 'mysale' => ['mysale/remote.js']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bookingPages')]
    public function testPagesSendTheKeyAndStopWithoutIt(string $file): void
    {
        $src = $this->source($file);
        // payment link, rejected (no link), approved, confirmation mail, failed, timeout
        $this->assertSame(6, substr_count($src, '"key": response.key,'), "$file sends the key with every booking request");
        $this->assertStringContainsString('if (!response || !response.id || !response.key) {', $src, "$file stops before the payment without a key");
    }
}
