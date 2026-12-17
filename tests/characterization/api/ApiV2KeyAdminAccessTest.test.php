<?php
// 20261217 CL/SZ SD-661 api/v2 key administration answers only a logged-in administrator of the master database.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

/**
 * api/v2/manage_api_keys.php creates, lists and deactivates the keys that open a ledger's data through api/v2.
 * Without a session it answers 401, and inside a ledger (not the master database) it answers 403, before it
 * reads or writes a key. The debug scripts that held a fixed key are gone.
 */
final class ApiV2KeyAdminAccessTest extends CharacterizationTestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** @return array{status: int|false, body: string} */
    private function request(string $sessionId, array $request): array
    {
        $output = (string)tempnam(sys_get_temp_dir(), 'api-v2-keys-');
        try {
            $result = CharacterizationEnv::runChild(
                __DIR__ . '/../support/run_api_v2_manage_keys.php',
                [$sessionId, json_encode($request, JSON_THROW_ON_ERROR), $output]
            );
            self::assertSame(0, $result['exit'], $result['stderr']);
            $status = json_decode((string)file_get_contents($output), true, 512, JSON_THROW_ON_ERROR)['status'];
            return ['status' => $status, 'body' => $result['stdout']];
        } finally {
            unlink($output);
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function actions(): array
    {
        return [
            'list' => [['method' => 'GET', 'get' => ['action' => 'list']]],
            'create' => [['method' => 'POST', 'get' => ['action' => 'create'], 'post' => ['database' => 'saldi_x', 'description' => 'test']]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function testWithoutASessionTheAnswerIs401(array $request): void
    {
        $response = $this->request('sd661nosession' . bin2hex(random_bytes(8)), $request);
        self::assertSame(401, $response['status']);
        self::assertSame(['error' => true, 'message' => 'Access denied'], json_decode($response['body'], true));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function testInsideALedgerTheAnswerIs403(array $request): void
    {
        $response = $this->request(CharacterizationEnv::sessionId(), $request);
        self::assertSame(403, $response['status']);
        self::assertSame(['error' => true, 'message' => 'Access denied'], json_decode($response['body'], true));
    }

    public function testDebugScriptsWithAFixedKeyAreGone(): void
    {
        foreach (['setup_api_key.php', 'verify_api_key.php', 'test.php', 'manage_api_keys.html'] as $file) {
            self::assertFileDoesNotExist(self::ROOT . '/api/v2/' . $file);
        }
        foreach (glob(self::ROOT . '/api/v2/{,includes/}*.php', GLOB_BRACE) as $file) {
            self::assertDoesNotMatchRegularExpression('/\$apiKey\s*=\s*[\'"][0-9a-f]{32,}[\'"]/i', (string)file_get_contents($file), $file);
        }
    }
}
