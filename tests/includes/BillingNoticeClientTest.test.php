<?php
// 20261207 CDX/ASR Prevent cross-customer cache reuse, unsafe links and false overdue notices after transport failures.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/billingNotice.php';

final class BillingNoticeClientTest extends TestCase
{
    private function api(): array
    {
        return ['base' => 'https://billing.example.invalid/finans/restapi/endpoints/v1', 'user' => 'fixture',
            'pass' => bin2hex(random_bytes(16)), 'account' => 'fixture-account'];
    }

    private function fixtureResponse(string $customer = '1299'): array
    {
        return ['success' => true, 'data' => ['status' => 'overdue', 'customer' => ['number' => $customer, 'name' => 'Example'],
            'invoice' => ['number' => '100', 'due' => '2026-01-01', 'amount_ore' => 10000, 'currency' => 'DKK',
                'url' => 'https://billing.example.invalid/finans/api/stripe/faktura.php?o=42', 'enrol' => true], 'count' => 1]];
    }

    public function testOptOutAndUnmappedLedgerNeverContactBilling(): void
    {
        $cache = [];
        $transport = static function (): never { throw new RuntimeException('Unexpected network request'); };
        $this->assertSame('disabled', billing_notice_fetch(['enabled' => false, 'customer' => '1299'], $this->api(), $cache, $transport)['status']);
        foreach (['', '1e10', '-12', '12.3', '0', '1299 OR 1=1'] as $customer) {
            $this->assertSame('unmapped', billing_notice_fetch(['enabled' => true, 'customer' => $customer], $this->api(), $cache, $transport)['status']);
        }
    }

    public function testCachedStatusIsBoundToCustomerAndCredentials(): void
    {
        $cache = [];
        $requests = [];
        $token = bin2hex(random_bytes(16));
        $transport = function ($url, $body, $auth) use (&$requests, $token): array {
            $requests[] = [$url, $body, $auth];
            if ($body !== null) return ['success' => true, 'data' => ['access_token' => $token]];
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            return $this->fixtureResponse($query['customer']);
        };
        $api = $this->api();
        $config = ['enabled' => true, 'customer' => '1299'];
        $this->assertSame('1299', billing_notice_fetch($config, $api, $cache, $transport)['customer']['number']);
        billing_notice_fetch($config, $api, $cache, $transport);
        $this->assertCount(2, $requests);
        $config['customer'] = '1300';
        $this->assertSame('1300', billing_notice_fetch($config, $api, $cache, $transport)['customer']['number']);
        $this->assertCount(3, $requests);
        $api['pass'] = bin2hex(random_bytes(16));
        billing_notice_fetch($config, $api, $cache, $transport);
        $this->assertCount(5, $requests);
    }

    public function testRefreshFailureHidesOldArrearsAndSuccessfulPaymentClearsThem(): void
    {
        $cache = [];
        $api = $this->api();
        $config = ['enabled' => true, 'customer' => '1299'];
        $response = $this->fixtureResponse();
        $token = bin2hex(random_bytes(16));
        $transport = static function ($url, $body) use (&$response, $token): ?array {
            return $body !== null ? ['success' => true, 'data' => ['access_token' => $token]] : $response;
        };
        $this->assertSame('overdue', billing_notice_fetch($config, $api, $cache, $transport)['status']);
        $response = null;
        $cache['until'] = 0;
        $this->assertSame(['status' => 'unavailable'], billing_notice_fetch($config, $api, $cache, $transport));
        $cache['until'] = 0;
        $response = ['success' => true, 'data' => ['status' => 'clear', 'customer' => ['number' => '1299', 'name' => 'Example'], 'count' => 0]];
        $this->assertSame('clear', billing_notice_fetch($config, $api, $cache, $transport)['status']);
    }

    public function testForeignCustomerAndUnsafePaymentLinksAreRejected(): void
    {
        $api = $this->api();
        foreach (['javascript:alert(1)', 'http://billing.example.invalid/finans/api/stripe/faktura.php',
            'https://other.example.invalid/api/stripe/faktura.php', 'https://billing.example.invalid/redirect.php',
            'https://user@billing.example.invalid/finans/api/stripe/faktura.php'] as $url) {
            $this->assertFalse(billing_notice_url_valid($url, $api['base']));
        }
        $cache = [];
        $token = bin2hex(random_bytes(16));
        $transport = function ($url, $body) use ($token): array {
            return $body !== null ? ['success' => true, 'data' => ['access_token' => $token]] : $this->fixtureResponse('1300');
        };
        $this->assertSame(['status' => 'unavailable'], billing_notice_fetch(['enabled' => true, 'customer' => '1299'], $api, $cache, $transport));
    }

    public function testMalformedOrNotYetOverdueDataCannotBecomeAPaymentWarning(): void
    {
        $api = $this->api();
        foreach (['amount_ore' => 0, 'currency' => '<script>', 'due' => '2099-01-01', 'number' => [], 'enrol' => 'true'] as $field => $value) {
            $response = $this->fixtureResponse();
            $response['data']['invoice'][$field] = $value;
            $this->assertSame(['status' => 'unavailable'], billing_notice_response($response, '1299', $api['base']));
        }
    }
}
