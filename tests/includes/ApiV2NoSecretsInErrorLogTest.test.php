<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * api/v2 wrote every request's headers (the X-API-Key included), the key lookup query and the key row to the
 * PHP error log, so anyone who could read the log got working API keys (MB-248). No error_log() call under
 * api/v2 may log the key, the headers (getallheaders() or $_SERVER), a query or a database row.
 */
final class ApiV2NoSecretsInErrorLogTest extends TestCase
{
    private const API_V2 = __DIR__ . '/../../api/v2';

    public function testNoErrorLogCallLogsAKeyHeadersQueryOrRow(): void
    {
        $found = array();
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::API_V2, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $tokens = token_get_all((string) file_get_contents($file->getPathname()));
            foreach ($tokens as $i => $token) {
                if (!is_array($token) || $token[0] !== T_STRING || strtolower($token[1]) !== 'error_log') {
                    continue;
                }
                $call = $this->callText($tokens, $i);
                if (preg_match('/\$(apiKey|headers|query|row|_SERVER)\b|getallheaders|print_r|var_export|json_encode/i', $call)) {
                    $found[] = basename($file->getPathname()) . ':' . $token[2] . ' ' . $call;
                }
            }
        }
        $this->assertSame(array(), $found);
    }

    /** The source of the call that starts at $start, up to its closing parenthesis. */
    private function callText(array $tokens, int $start): string
    {
        $text = '';
        $depth = 0;
        for ($i = $start; $i < count($tokens); $i++) {
            $piece = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
            $text .= $piece;
            if ($piece === '(') {
                $depth++;
            } elseif ($piece === ')' && --$depth === 0) {
                break;
            }
        }
        return $text;
    }
}
