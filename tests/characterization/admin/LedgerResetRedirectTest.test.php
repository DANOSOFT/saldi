<?php
//
// strict_types is off on purpose: eval'd code inherits the calling file's setting, and the lifted functions run as on the page.

use PHPUnit\Framework\TestCase;

/**
 * Nulstil regnskab on the Admin Panel (admin/admin_panel.php, action reset_ledger) ends a successful reset with a redirect
 * (Post/Redirect/Get), so reloading the page afterwards is a GET and does not send the reset again (Saul on PR #1199,
 * admin/admin_panel.php:334).
 *
 * Before, the page answered the POST itself; the CSRF token and the typed name stayed valid, and a reload that the browser
 * sent again ran the same reset a second time and deleted whatever the ledger's users had entered since.
 *
 * Pins: the success path of the reset_ledger block sends a 303 to admin_panel_reset_redirect_url() and exits before the
 * page is drawn; the URL is this page for the same ledger, with klassisk=1 so the operator panel redirect for GET does not
 * take staff away from the message; the message goes through the session once (admin_panel_take_flash()), so a second
 * load of that URL shows nothing and resets nothing. The page is a script (session, includes, output), so the two
 * functions and the block are lifted out of its source rather than loaded with it.
 *
 * History:
 * 20261208 CL/LH Created.
 */
final class LedgerResetRedirectTest extends TestCase
{
    private const PAGE = __DIR__ . '/../../../admin/admin_panel.php';

    private static function source(): string
    {
        $source = file_get_contents(self::PAGE);
        self::assertNotFalse($source, 'could not read admin/admin_panel.php');
        return $source;
    }

    /** The source of one function in admin/admin_panel.php, from `function` to its closing brace. */
    private static function functionSource(string $name): string
    {
        $tokens = token_get_all(self::source());
        foreach ($tokens as $i => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }
            $j = $i + 1;
            while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $name) {
                continue;
            }
            $depth = 0;
            for ($k = $j; $k < count($tokens); $k++) {
                $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                if ($text === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($text === '}') {
                    $depth--;
                    if ($depth === 0) {
                        return implode('', array_map(static fn($t) => is_array($t) ? $t[1] : $t, array_slice($tokens, $i, $k - $i + 1)));
                    }
                }
            }
        }
        self::fail("function $name() is not in admin/admin_panel.php");
    }

    private static function lift(string $name): void
    {
        if (!function_exists($name)) {
            eval(self::functionSource($name));
        }
    }

    /** The `if ($action === 'reset_ledger') { ... }` block of the page. */
    private static function resetBlock(): string
    {
        $source = self::source();
        $start = strpos($source, "if (\$action === 'reset_ledger') {");
        self::assertNotFalse($start, 'the reset_ledger action is gone from admin/admin_panel.php');
        $depth = 0;
        for ($k = $start + strlen("if (\$action === 'reset_ledger') "); $k < strlen($source); $k++) {
            if ($source[$k] === '{') {
                $depth++;
            } elseif ($source[$k] === '}' && --$depth === 0) {
                return substr($source, $start, $k - $start + 1);
            }
        }
        self::fail('the reset_ledger block does not close');
    }

    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function test_a_successful_reset_redirects_with_303_and_exits_before_the_page_is_drawn(): void
    {
        $block = self::resetBlock();
        $this->assertMatchesRegularExpression(
            '/if \(\$message_type === \'success\'\) \{\s*header\(\'Location: \' \. admin_panel_reset_redirect_url\(\$regnskab_id, \$message, \$message_type\), true, 303\);\s*exit;\s*\}\s*\}\s*$/',
            $block,
            'after a successful reset the block ends with a 303 redirect and exit, so a reload is a GET'
        );
        $this->assertStringContainsString('perm_require_post_csrf(false);', $block, 'the reset still needs the session token');
        $this->assertLessThan(
            strpos(self::source(), '<!DOCTYPE html>'),
            strpos(self::source(), "if (\$action === 'reset_ledger') {"),
            'the redirect runs before the page sends any HTML'
        );
    }

    public function test_the_redirect_goes_to_this_page_for_the_same_ledger_and_keeps_the_message_once(): void
    {
        self::lift('admin_panel_reset_redirect_url');
        self::lift('admin_panel_take_flash');
        $url = admin_panel_reset_redirect_url('42', 'Regnskabet Test er nulstillet (3 posteringer slettet).', 'success');
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('admin_panel.php', parse_url($url, PHP_URL_PATH));
        $this->assertSame(['regnskab_id' => '42', 'klassisk' => '1'], $query, 'the same ledger, and klassisk so the GET is not sent on to the operator panel');

        $this->assertSame(['Regnskabet Test er nulstillet (3 posteringer slettet).', 'success'], admin_panel_take_flash(), 'the page after the redirect shows the message');
        $this->assertNull(admin_panel_take_flash(), 'a reload of that page shows it no more');
    }

    public function test_the_page_reads_the_message_from_the_session_before_it_handles_a_post(): void
    {
        $source = self::source();
        $take = strpos($source, '= admin_panel_take_flash()');
        $this->assertNotFalse($take, 'the page reads the message the redirect left');
        $this->assertLessThan(strpos($source, '// Handle form submissions'), $take);
        $this->assertGreaterThan(strpos($source, "\$message_type = 'success';"), $take, 'after the defaults, so the message is not overwritten');
    }
}
