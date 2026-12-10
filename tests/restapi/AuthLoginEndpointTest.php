<?php
// tests/restapi/AuthLoginEndpointTest.php
//
// Integration tests for POST /restapi/endpoints/v1/auth/login.php (SD-602),
// against the local docker stack with a self-provisioned tenant + user.
// Skips cleanly when the stack is absent.
//
// History:
// 20260723 CL/LH SD-602: created.
// 20260904 CL/NTR Seeded credentials now come from RestApiEnv::user()/password()
//                 (gitignored file) instead of public constants.
// 20260904 CL/NTR Drop the throwaway tenant again in tearDownAfterClass().
// 20260928 CL/NTR Account names come from RestApiEnv::accountOpen()/accountClosed()
//                 (per-process suffix) instead of the removed constants.
// 20261105 CL/LH A user whose IP limit does not list the client's address is refused with 403 and no token.
// 20261111 CDX/NTR Give each REST class its own fresh database.
// 20261123 CDX/NTR Port the reviewed test fixture repairs to hml/shopify.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/RestApiEnv.php';

final class AuthLoginEndpointTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $reason = RestApiEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        RestApiEnv::bootstrapTenant(static::class);
    }

    public static function tearDownAfterClass(): void
    {
        RestApiEnv::teardownTenant();
    }

    public function test_login_with_valid_credentials_returns_tokens_and_tenant(): void
    {
        $res = RestApiEnv::login(RestApiEnv::user(), RestApiEnv::password(), RestApiEnv::accountOpen());

        $this->assertSame(200, $res['status'], $res['body']);
        $this->assertTrue($res['json']['success']);
        $data = $res['json']['data'];
        $this->assertNotEmpty($data['access_token']);
        $this->assertNotEmpty($data['refresh_token']);
        $this->assertSame('Bearer', $data['token_type']);
        $this->assertSame(3600, $data['expires_in']);
        $this->assertSame(RestApiEnv::user(), $data['user']['username']);
        $this->assertSame(RestApiEnv::testDb(), $data['tenant']['db']);
    }

    public function test_login_with_wrong_password_is_rejected_401(): void
    {
        $res = RestApiEnv::login(RestApiEnv::user(), 'wrong-password', RestApiEnv::accountOpen());

        $this->assertSame(401, $res['status'], $res['body']);
        $this->assertFalse($res['json']['success']);
    }

    public function test_login_with_unknown_user_is_rejected_401(): void
    {
        $res = RestApiEnv::login('no-such-user', 'whatever', RestApiEnv::accountOpen());

        $this->assertSame(401, $res['status'], $res['body']);
        $this->assertFalse($res['json']['success']);
    }

    public function test_login_against_unknown_account_is_rejected_404(): void
    {
        $res = RestApiEnv::login(RestApiEnv::user(), RestApiEnv::password(), 'no-such-account');

        $this->assertSame(404, $res['status'], $res['body']);
        $this->assertFalse($res['json']['success']);
    }

    public function test_login_against_closed_account_is_rejected_403(): void
    {
        $res = RestApiEnv::login(RestApiEnv::user(), RestApiEnv::password(), RestApiEnv::accountClosed());

        $this->assertSame(403, $res['status'], $res['body']);
        $this->assertFalse($res['json']['success']);
    }

    public function test_login_from_an_address_the_users_ip_limit_does_not_list_is_rejected_403(): void
    {
        // 192.0.2.1 is TEST-NET-1 (RFC 5737): no client ever has it.
        RestApiEnv::setUserIpLimit('192.0.2.1');
        try {
            $res = RestApiEnv::login(RestApiEnv::user(), RestApiEnv::password(), RestApiEnv::accountOpen());
            $wrongPassword = RestApiEnv::login(RestApiEnv::user(), 'wrong-password', RestApiEnv::accountOpen());
        } finally {
            RestApiEnv::setUserIpLimit('');
        }

        $this->assertSame(403, $res['status'], $res['body']);
        $this->assertFalse($res['json']['success']);
        $this->assertSame('Your IP address is not approved to log in.', $res['json']['message']);
        $this->assertNull($res['json']['data'], 'no token for an address the limit does not list');
        $this->assertSame(401, $wrongPassword['status'], 'without the password the answer does not reveal the limit: ' . $wrongPassword['body']);

        $again = RestApiEnv::login(RestApiEnv::user(), RestApiEnv::password(), RestApiEnv::accountOpen());
        $this->assertSame(200, $again['status'], 'an empty limit lets every address in: ' . $again['body']);
    }

    public function test_login_without_required_fields_is_rejected_400(): void
    {
        $res = RestApiEnv::http('POST', '/restapi/endpoints/v1/auth/login.php', ['username' => 'x']);

        $this->assertSame(400, $res['status'], $res['body']);
        $this->assertFalse($res['json']['success']);
    }
}
