<?php
// 20261218 CDX/ASR Exercise the actual booking entry scripts against isolated master-data doubles.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class BookingAccessTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function endpoints(): array
    {
        $paths = [
            'rental/header.php', 'rental/rental.php', 'rental/upload.php', 'debitor/rental.php',
            'remoteBooking/index.php', 'remoteBooking/api.php', 'remoteBooking/createCust.php',
            'remoteBooking/sendMail.php', 'remoteBooking/vibrantPaymentLink.php', 'remoteBooking/vibrantPaymentIntent.php',
            'mysale/api.php', 'mysale/mybooking.php', 'mysale/remoteBooking.php', 'mysale/sendMail.php',
            'mysale/vibrantPaymentLink.php', 'mysale/vibrantPaymentIntent.php',
        ];
        return array_combine($paths, array_map(static fn ($path) => [$path], $paths));
    }

    #[DataProvider('endpoints')]
    public function test_disabled_booking_stops_before_tenant_data_or_writes(string $endpoint): void
    {
        foreach (['missing', 'disabled', 'expired', 'other-account', 'missing-table'] as $state) {
            $result = $this->request($endpoint, $state);
            $this->assertSame(403, $result['status'], "$endpoint / $state: " . json_encode($result));
            $this->assertFalse($result['tenantAccess'], "$endpoint / $state touched tenant data or wrote to the master");
            $this->assertNull($result['error']);
            $this->assertStringContainsString('Booking', $result['output']);
        }
    }

    public function test_an_explicit_grant_reaches_the_normal_booking_work(): void
    {
        foreach (['rental/header.php', 'rental/rental.php', 'remoteBooking/index.php', 'remoteBooking/api.php', 'mysale/api.php'] as $endpoint) {
            $result = $this->request($endpoint, 'enabled');
            $this->assertTrue($result['tenantAccess'], "$endpoint: " . json_encode($result));
            $this->assertNull($result['error']);
        }
    }

    public function test_the_legacy_public_page_also_requires_an_explicit_grant(): void
    {
        $result = $this->request('booking/index.php', 'missing');
        $this->assertFalse($result['tenantAccess']);
        $this->assertStringContainsString('Booking er ikke aktiveret', $result['output']);
        $this->assertNull($result['error']);
    }

    public function test_public_tenant_ids_are_resolved_in_master_not_guessed_from_the_database_name(): void
    {
        $result = $this->request('remoteBooking/api.php', 'enabled');
        $this->assertTrue($result['tenantAccess']);
        $this->assertSame(902, $result['globalDbId'], 'a public lookup must not overwrite the authenticated context');
        $result = $this->request('remoteBooking/api.php', 'unregistered');
        $this->assertSame(403, $result['status']);
        $this->assertFalse($result['tenantAccess']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_booking_menu_items_are_hidden_without_a_grant_and_commission_links_remain(): void
    {
        foreach ([false, true] as $bookingAvailable) {
            $newId = 'fixture';
            $condition = 'used';
            $sprog_id = 1;
            if (!function_exists('findtekst')) {
                function findtekst($key, $language) { return 'Labels'; }
            }
            ob_start();
            include __DIR__ . '/../../mysale/sidemenu.php';
            $html = ob_get_clean();
            $this->assertSame($bookingAvailable, str_contains($html, 'mybooking.php'));
            $this->assertSame($bookingAvailable, str_contains($html, 'remoteBooking.php'));
            $this->assertStringContainsString('mylabel.php', $html);
            $this->assertStringContainsString('editProfile=1', $html);
            $this->assertStringContainsString('Oversigt', $html);
        }
    }

    /** @return array{status:int, tenantAccess:bool, globalDbId:int, output:string, error:?string} */
    private function request(string $endpoint, string $state): array
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/support/bookingAccess/run.php', $endpoint, $state], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode(['db' => 'fixture_7', 'id' => 1, 'booking_id' => 1, 'start_date' => '', 'end_date' => '', 'price' => 0]));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        $this->assertSame(0, $status, $errors . $output);
        $this->assertSame('', $errors);
        $result = json_decode($output, true);
        $this->assertIsArray($result, $output);
        return $result;
    }
}
