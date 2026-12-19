<?php
// 20261219 CDX/ASR Cover posted legacy debtor selectors without accessing a database.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LegacyDebtorBookingAccessTest extends TestCase
{
    /** @return array<string, array{string, array<string, string>, array<string, string>}> */
    public static function deniedRequests(): array
    {
        $cases = [];
        foreach (['missing', 'disabled', 'expired'] as $state) {
            $cases["$state direct rental"] = [$state, ['valg' => 'rental'], []];
            foreach ([[], ['valg' => 'debitor'], ['valg' => 'rental']] as $get) {
                $cases[$state . ' POST over ' . ($get['valg'] ?? 'default')] = [
                    $state, $get, ['search' => '1', 'valg' => 'rental'],
                ];
            }
        }
        return $cases;
    }

    #[DataProvider('deniedRequests')]
    public function test_effective_booking_selection_is_denied_before_tenant_reads_or_writes(string $state, array $get, array $post): void
    {
        $result = $this->request($state, $get, $post);
        $this->assertSame(403, $result['status']);
        $this->assertSame([], $result['tenantQueries']);
        $this->assertSame([], $result['writes']);
        $this->assertStringContainsString('Booking er ikke aktiveret', $result['output']);
    }

    public function test_explicit_grant_allows_get_and_post_booking_selection(): void
    {
        foreach ([[['valg' => 'rental'], []], [[], ['search' => '1', 'valg' => 'rental']]] as [$get, $post]) {
            $result = $this->request('enabled', $get, $post);
            $this->assertSame(200, $result['status']);
            $this->assertSame('rental', $result['selection']);
            $this->assertNotEmpty($result['tenantQueries']);
        }
    }

    public function test_ordinary_debtors_remain_available_and_only_search_posts_override_the_view(): void
    {
        foreach ([
            [[], []],
            [[], ['valg' => 'rental']],
            [[], ['search' => '0', 'valg' => 'rental']],
            [[], ['search' => '1', 'valg' => 'debitor']],
            [['valg' => 'rental'], ['search' => '1', 'valg' => 'debitor']],
            [['valg' => 'rental'], ['search' => '1']],
        ] as [$get, $post]) {
            $result = $this->request('disabled', $get, $post);
            $this->assertSame(200, $result['status']);
            $this->assertSame('debitor', $result['selection']);
            $this->assertNotEmpty($result['tenantQueries']);
        }
    }

    public function test_existing_commission_and_crm_routes_take_precedence_over_a_posted_selector(): void
    {
        foreach (['kommission', 'historik'] as $route) {
            $result = $this->request('disabled', ['valg' => $route], ['search' => '1', 'valg' => 'rental']);
            $this->assertSame(200, $result['status']);
            $this->assertSame($route, $result['route']);
            $this->assertSame([], $result['tenantQueries']);
            $this->assertSame([], $result['writes']);
            $this->assertStringNotContainsString('Booking er ikke aktiveret', $result['output']);
        }
    }

    /** @return array{status:int, tenantQueries:list<string>, writes:list<string>, selection:?string, route:?string, output:string, error:?string} */
    private function request(string $state, array $get, array $post): array
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/support/legacyDebtorBookingAccess.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode(['state' => $state, 'get' => $get, 'post' => $post], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        $this->assertSame(0, $status, $errors . $output);
        $this->assertSame('', $errors, $output);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($result);
        $this->assertNull($result['error'], $output);
        return $result;
    }
}
