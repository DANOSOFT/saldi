<?php
// tests/includes/SharedLibraryIncludePathsTest.test.php
//
// Verifies that the six multi-directory shared libraries under includes/ anchor
// all include/require paths on __DIR__, remain loadable regardless of caller CWD,
// and preserve non-once include semantics where required.
//
// History:
// 20261206 GEM/LH Created to cover __DIR__-anchored shared library includes.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SharedLibraryIncludePathsTest extends TestCase
{
    private const REPO_ROOT = __DIR__ . '/../..';

    /**
     * Runs a PHP snippet in an isolated child process with CWD set to sys_get_temp_dir().
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function runFromTempDir(string $code): array
    {
        $repoRoot = realpath(self::REPO_ROOT);
        self::assertIsString($repoRoot);

        $wrapper = '$repoRoot = ' . var_export($repoRoot, true) . ";\n"
            . "chdir(sys_get_temp_dir());\n"
            . "error_reporting(E_ALL & ~E_DEPRECATED);\n"
            . "ini_set('display_errors', 'stderr');\n"
            . $code;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open([PHP_BINARY, '-d', 'display_errors=stderr'], $descriptors, $pipes, sys_get_temp_dir());
        self::assertIsResource($proc);

        fwrite($pipes[0], "<?php\n" . $wrapper);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        return [
            'exitCode' => $exitCode,
            'stdout' => $stdout === false ? '' : $stdout,
            'stderr' => $stderr === false ? '' : $stderr,
        ];
    }

    /**
     * Extracts all include/include_once/require/require_once statements from a PHP file.
     *
     * @return array<int, array{kind: int, line: int, usesDir: bool, target: string|null}>
     */
    private static function parseIncludeStatements(string $absPath): array
    {
        $source = file_get_contents($absPath);
        self::assertIsString($source, "Failed to read $absPath");

        $tokens = token_get_all($source);
        $includeKinds = [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE];
        $results = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            if (!is_array($tok) || !in_array($tok[0], $includeKinds, true)) {
                continue;
            }

            $kind = $tok[0];
            $line = $tok[2];
            $exprTokens = [];

            for ($j = $i + 1; $j < $count; $j++) {
                $t = $tokens[$j];
                if ($t === ';') {
                    break;
                }
                if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $exprTokens[] = $t;
            }

            if (count($exprTokens) >= 2 && $exprTokens[0] === '(' && $exprTokens[count($exprTokens) - 1] === ')') {
                $exprTokens = array_slice($exprTokens, 1, -1);
            }

            $usesDir = false;
            $target = null;
            if (
                count($exprTokens) === 3
                && is_array($exprTokens[0]) && $exprTokens[0][0] === T_DIR
                && $exprTokens[1] === '.'
                && is_array($exprTokens[2]) && $exprTokens[2][0] === T_CONSTANT_ENCAPSED_STRING
            ) {
                $usesDir = true;
                $raw = $exprTokens[2][1];
                $target = substr($raw, 1, -1);
            }

            $results[] = [
                'kind' => $kind,
                'line' => $line,
                'usesDir' => $usesDir,
                'target' => $target,
            ];
        }

        return $results;
    }

    public function testForfaldsdagLoadsStdFuncFromArbitraryWorkingDirectory(): void
    {
        $res = self::runFromTempDir(<<<'PHP'
require_once $repoRoot . '/includes/forfaldsdag.php';
echo forfaldsdag('2026-12-06', 'Netto', 14);
PHP);

        self::assertSame(0, $res['exitCode'], 'stderr: ' . $res['stderr']);
        self::assertSame('', $res['stderr'], 'Unexpected PHP warnings/errors when loading forfaldsdag.php from /tmp');
        self::assertSame('20-12-2026', $res['stdout']);
    }

    public function testOioublfunkLoadsForfaldsdagFromArbitraryWorkingDirectory(): void
    {
        $res = self::runFromTempDir(<<<'PHP'
require_once $repoRoot . '/includes/oioublfunk.php';
$out = oioubldoc_faktura('');
echo json_encode([
    'result' => $out,
    'hasForfaldsdag' => function_exists('forfaldsdag'),
]);
PHP);

        self::assertSame(0, $res['exitCode'], 'stderr: ' . $res['stderr']);
        self::assertSame('', $res['stderr'], 'Unexpected PHP warnings/errors when calling oioubldoc_faktura() from /tmp');
        self::assertSame(
            ['result' => '', 'hasForfaldsdag' => true],
            json_decode($res['stdout'], true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testUdvaelgLoadsStdFuncFromArbitraryWorkingDirectory(): void
    {
        $res = self::runFromTempDir(<<<'PHP'
function db_escape_string($value) {
    return (string) $value;
}
require_once $repoRoot . '/includes/udvaelg.php';
$first = udvaelg('12,50', 'amount', 'BELOB');
$second = udvaelg('12,50', 'amount', 'BELOB');
echo json_encode(['first' => $first, 'second' => $second]);
PHP);

        self::assertSame(0, $res['exitCode'], 'stderr: ' . $res['stderr']);
        self::assertSame('', $res['stderr'], 'Unexpected PHP warnings/errors when calling udvaelg() from /tmp');
        self::assertSame(
            [
                'first' => "and amount >= '12.495' and amount <= '12.504'",
                'second' => "and amount >= '12.495' and amount <= '12.504'",
            ],
            json_decode($res['stdout'], true, 512, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function sharedLibraryProvider(): array
    {
        return [
            'forfaldsdag.php' => ['includes/forfaldsdag.php', 1],
            'oioublfunk.php' => ['includes/oioublfunk.php', 1],
            'udvaelg.php' => ['includes/udvaelg.php', 1],
            'uploadDoc.php' => ['includes/docsIncludes/uploadDoc.php', 1],
            'productLookup.php' => ['includes/orderFuncIncludes/productLookup.php', 1],
            'accountLookup.php' => ['includes/kreditorOrderFuncIncludes/accountLookup.php', 8],
        ];
    }

    #[DataProvider('sharedLibraryProvider')]
    public function testSharedLibraryAnchorsEveryIncludeOnDirAndTargetExists(string $relPath, int $expectedCount): void
    {
        $absPath = realpath(self::REPO_ROOT . '/' . $relPath);
        self::assertIsString($absPath, "Missing file: $relPath");

        $includes = self::parseIncludeStatements($absPath);
        self::assertCount($expectedCount, $includes, "Unexpected include count in $relPath");

        foreach ($includes as $entry) {
            self::assertTrue(
                $entry['usesDir'],
                sprintf('%s:%d must anchor its include/require path on __DIR__', $relPath, $entry['line'])
            );
            self::assertIsString($entry['target']);
            self::assertStringStartsWith('/', $entry['target']);

            $resolved = realpath(dirname($absPath) . $entry['target']);
            self::assertIsString(
                $resolved,
                sprintf('%s:%d target "%s" does not resolve to an existing file', $relPath, $entry['line'], $entry['target'])
            );
            self::assertFileExists($resolved);
        }
    }

    public function testStatefulIncludesPreserveIncludeInsteadOfIncludeOnce(): void
    {
        $uploadDocIncludes = self::parseIncludeStatements(realpath(self::REPO_ROOT . '/includes/docsIncludes/uploadDoc.php'));
        self::assertCount(1, $uploadDocIncludes);
        self::assertSame(T_INCLUDE, $uploadDocIncludes[0]['kind'], 'uploadDoc.php must keep include (not include_once) for insertDoc.php');
        self::assertSame('/insertDoc.php', $uploadDocIncludes[0]['target']);

        $accountLookupIncludes = self::parseIncludeStatements(realpath(self::REPO_ROOT . '/includes/kreditorOrderFuncIncludes/accountLookup.php'));
        $toplineMatches = array_values(array_filter(
            $accountLookupIncludes,
            static fn (array $item): bool => $item['target'] === '/../topline_settings.php'
        ));
        self::assertCount(1, $toplineMatches);
        self::assertSame(T_INCLUDE, $toplineMatches[0]['kind'], 'accountLookup.php must keep include (not include_once) for topline_settings.php');
    }
}
