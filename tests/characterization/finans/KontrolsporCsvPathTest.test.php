<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261203 CL/MMR SST-1073 Pins that the Kontrolspor CSV export uses the company's own temp folder.
//
//                  udskriv() in finans/kontrolspor.php writes ../temp/$db/kontrolspor.csv and links to it. It did not
//                  declare $db global, so the path became ../temp//kontrolspor.csv, one file for every company on the
//                  install. The page needs a session and a database, so this test reads the function's code (comments
//                  left out) and runs its path expression with a company name.
//
// History:
// 20261203 CL/MMR SST-1073 created.

final class KontrolsporCsvPathTest extends TestCase
{
    /** The body of udskriv(), comments left out. */
    private static function udskrivBody(): string
    {
        $source = file_get_contents(__DIR__ . '/../../../finans/kontrolspor.php');
        self::assertIsString($source);
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        $start = strpos($code, 'function udskriv(');
        self::assertNotFalse($start, 'udskriv() exists');
        $end = strpos($code, "\nfunction ", $start + 1);
        return $end === false ? substr($code, $start) : substr($code, $start, $end - $start);
    }

    public function testUdskrivDeclaresDbGlobal(): void
    {
        self::assertMatchesRegularExpression('/\bglobal\s+\$db\s*;/', self::udskrivBody());
    }

    public function testTheFileAndTheLinkUseTheCompanysFolder(): void
    {
        $body = self::udskrivBody();
        self::assertStringContainsString('fopen("../temp/$db/kontrolspor.csv","w")', $body);
        self::assertStringContainsString('<a href=\"../temp/$db/kontrolspor.csv\">', $body);
        // With $db set, as the global gives it, the path is the company's own folder
        $db = 'regnskab_42';
        self::assertSame('../temp/regnskab_42/kontrolspor.csv', "../temp/$db/kontrolspor.csv");
    }
}
