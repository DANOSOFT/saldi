<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An XML invoice is shown through EasyUBL with the key from the master database.
 *
 * includes/opdat_5.0.php stores the EasyUBL key (settings, var_grp 'easyUBL', var_name 'apiKey') in the master database.
 * The document viewer (showDoc.php) and the pool preview (docPool.php) read it after an include of connect.php, which
 * switched the request to the master database for that query. The integration on PR #1199 removed that include (the
 * viewer now runs only inside documents.php, after its login), so the query read the tenant's settings, found no key and
 * every XML invoice showed "EasyUBL API-nøgle mangler" with the raw XML. The query now asks db_select() for the master
 * connection ($global, db_query_connection() in includes/db_query.php).
 *
 * Pinned on the source: the key's db_select() in each file passes true as its third argument.
 *
 * History:
 * 20261207 CL/LH Created.
 */
final class EasyUblKeyFromMasterTest extends TestCase
{
    public static function viewers(): array
    {
        return [
            'document viewer' => ['includes/docsIncludes/showDoc.php'],
            'pool preview' => ['includes/docsIncludes/docPool.php'],
        ];
    }

    #[DataProvider('viewers')]
    public function testTheEasyUblKeyIsReadFromTheMasterDatabase(string $file): void
    {
        $calls = self::keyQueries((string) file_get_contents(dirname(__DIR__, 4) . '/' . $file));
        self::assertCount(1, $calls, "$file reads the EasyUBL key once");
        self::assertCount(3, $calls[0], 'db_select(query, location, $global)');
        self::assertSame('true', strtolower($calls[0][2]), 'the key is read on the master connection');
    }

    /**
     * The argument lists (top-level arguments as source text) of every db_select() call whose query names the EasyUBL key.
     *
     * @return list<list<string>>
     */
    private static function keyQueries(string $source): array
    {
        $tokens = token_get_all($source);
        $calls = [];
        $n = count($tokens);
        for ($i = 0; $i < $n; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING || $tokens[$i][1] !== 'db_select') {
                continue;
            }
            $j = $i + 1;
            while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if ($j >= $n || $tokens[$j] !== '(') {
                continue;
            }
            $depth = 0;
            $args = [''];
            for ($k = $j; $k < $n; $k++) {
                $t = $tokens[$k];
                $text = is_array($t) ? $t[1] : $t;
                if ($text === '(' || $text === '[') {
                    $depth++;
                    if ($depth === 1) {
                        continue;
                    }
                } elseif ($text === ')' || $text === ']') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                } elseif ($text === ',' && $depth === 1) {
                    $args[] = '';
                    continue;
                }
                $args[count($args) - 1] .= $text;
            }
            $args = array_map('trim', $args);
            if (strpos($args[0], 'easyUBL') !== false && strpos($args[0], 'apiKey') !== false) {
                $calls[] = $args;
            }
        }
        return $calls;
    }
}
