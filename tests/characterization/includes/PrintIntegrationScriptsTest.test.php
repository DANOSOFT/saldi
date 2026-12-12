<?php
// tests/characterization/includes/PrintIntegrationScriptsTest.test.php
//
// Runs the 4 zero-DB Ghostscript/pdftk print integration scripts under phpunit.xml
// CI discovery (Dockerfile installs ghostscript and pdftk-java). Each case skips
// cleanly when its required external renderer binary is absent locally.
//
// History:
// 20261206 GEM/LH Created.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class PrintIntegrationScriptsTest extends TestCase
{
    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function scripts(): array
    {
        return [
            'batch pdf merging' => ['printBatch.php', ['gs', 'ps2pdf', 'pdftk']],
            'description layout wrapping' => ['printDescriptionLayout.php', ['gs']],
            'page break deduplication' => ['printPageBreaks.php', ['gs', 'ps2pdf']],
            'postscript text escaping' => ['printTextEscaping.php', ['gs', 'ps2pdf']],
        ];
    }

    private static function hasBinary(string $name): bool
    {
        $output = [];
        $code = 1;
        exec('command -v ' . escapeshellarg($name) . ' >/dev/null 2>&1', $output, $code);
        return $code === 0;
    }

    /** @param list<string> $requiredBinaries */
    #[DataProvider('scripts')]
    public function testPrintIntegrationScript(string $script, array $requiredBinaries): void
    {
        $missing = array_values(array_filter(
            $requiredBinaries,
            static fn (string $binary): bool => !self::hasBinary($binary)
        ));
        if ($missing !== []) {
            self::markTestSkipped(sprintf(
                '%s requires %s (installed via ghostscript and pdftk-java in Dockerfile for CI).',
                $script,
                implode(', ', $missing)
            ));
        }

        $path = dirname(__DIR__, 2) . '/integration/' . $script;
        $run = CharacterizationEnv::runChild($path);

        self::assertSame(0, $run['exit'], "$script\n{$run['stdout']}\n{$run['stderr']}");
        self::assertStringContainsString('PASS:', $run['stdout'], "$script\n{$run['stdout']}\n{$run['stderr']}");
        self::assertDoesNotMatchRegularExpression(
            '/(?:Warning|Fatal error|Deprecated|Parse error):/',
            $run['stdout'] . $run['stderr']
        );
    }
}
