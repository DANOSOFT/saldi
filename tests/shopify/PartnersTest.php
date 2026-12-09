<?php
// tests/shopify/PartnersTest.php
//
// Static check: the names outside parties own (includes/shopify/partners.php) are written
// nowhere else in includes/shopify, so a rename by DTAILS or EasyRoutes changes one file.
// No database needed.
//
// History:
// 20261204 CL/LH SD-732: created.

use PHPUnit\Framework\TestCase;

final class PartnersTest extends TestCase
{
    private const DIR = __DIR__ . '/../../includes/shopify';

    /**
     * The string values partners.php defines, by constant name.
     *
     * @return array<string, string>
     */
    private static function partnerValues(): array
    {
        preg_match_all("/^const (SHOPIFY_\\w+) = '([^']+)';/m", (string)file_get_contents(self::DIR . '/partners.php'), $m);
        return array_combine($m[1], $m[2]);
    }

    public function testPartnersFileDefinesTheOutsideNames(): void
    {
        $values = self::partnerValues();
        $this->assertSame('Tildelt dato', $values['SHOPIFY_EASYROUTES_DATE_ATTRIBUTE'] ?? null);
        $this->assertSame('saldi', $values['SHOPIFY_METAFIELD_NAMESPACE'] ?? null);
        $this->assertGreaterThanOrEqual(17, count($values));
    }

    /**
     * A name with a space, a capital or a hyphen is an outside name wherever it is written. A plain
     * identifier (saldi, ordre_nr, vat_rate) is also a Saldi array key or column, so it counts only
     * as a metafield's 'namespace' or 'key' value, in an array or in a GraphQL query.
     */
    public function testOutsideNamesAreWrittenOnlyInPartnersFile(): void
    {
        $values = array_flip(self::partnerValues());
        $hits = array();
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::DIR, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = $file->getPathname();
            if (substr($path, -4) !== '.php' || realpath($path) === realpath(self::DIR . '/partners.php')) {
                continue;
            }
            $tokens = array_values(array_filter(token_get_all((string)file_get_contents($path)),
                fn($t): bool => !is_array($t) || !in_array($t[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)));
            foreach ($tokens as $i => $t) {
                if (!is_array($t) || $t[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                $value = substr($t[1], 1, -1);
                preg_match_all('/\b(?:namespace|key)\s*:\s*\\\\?"([^"\\\\]+)/', $value, $graphql);
                foreach ($graphql[1] as $name) {
                    if (isset($values[$name])) {
                        $hits[] = basename($path) . ":{$t[2]} '$name' in a query (use {$values[$name]})";
                    }
                }
                if (!isset($values[$value])) {
                    continue;
                }
                // 'key' => 'x', or ['key'] = 'x'
                $field = ($tokens[$i - 1][0] ?? null) === T_DOUBLE_ARROW && ($tokens[$i - 2][0] ?? null) === T_CONSTANT_ENCAPSED_STRING
                    ? substr($tokens[$i - 2][1], 1, -1) : null;
                if (($tokens[$i - 1] ?? null) === '=' && ($tokens[$i - 2] ?? null) === ']' && ($tokens[$i - 3][0] ?? null) === T_CONSTANT_ENCAPSED_STRING) {
                    $field = substr($tokens[$i - 3][1], 1, -1);
                }
                if (!preg_match('/^[a-z_]+$/', $value) || in_array($field, array('namespace', 'key'), true)) {
                    $hits[] = basename($path) . ":{$t[2]} '$value' (use {$values[$value]})";
                }
            }
        }
        $this->assertSame(array(), $hits, 'outside names written outside includes/shopify/partners.php');
    }
}
