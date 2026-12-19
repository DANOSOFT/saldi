<?php
// tests/includes/textInputBackgroundImage.test.php
//
// SST-1188: the text input and select rules in the Stillads and top menu
// stylesheets point at a background image that exists, so the pages do not
// request a missing file (404).
//
// History:
// 20261218 CL/MMR Created for SST-1188.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class textInputBackgroundImage extends TestCase
{
    private const REPO_ROOT = __DIR__ . '/../..';

    /**
     * Stylesheets the Stillads pages (sager/*.php, includes/top_header_sager*.php)
     * and the top menu (includes/top_header.php) load.
     *
     * @return array<string, array{0: string}>
     */
    public static function stylesheets(): array
    {
        return array(
            'css/main.css'        => array('css/main.css'),
            'css/main_tilbud.css' => array('css/main_tilbud.css'),
            'css/top_menu.css'    => array('css/top_menu.css'),
        );
    }

    #[DataProvider('stylesheets')]
    public function testTextInputBackgroundResolvesToAnExistingFile(string $stylesheet): void
    {
        $path = self::REPO_ROOT . '/' . $stylesheet;
        $css = file_get_contents($path);
        $this->assertIsString($css, "$stylesheet could not be read");

        // Commented-out rules are never requested by the browser.
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        preg_match_all('~url\(\s*[\'"]?([^\'")]*textinputbg\.gif)[\'"]?\s*\)~', $css, $matches);
        $this->assertNotEmpty($matches[1], "$stylesheet has no textinputbg.gif rule left to check");

        // A relative url() resolves against the stylesheet's own folder, not the page.
        foreach (array_unique($matches[1]) as $url) {
            $target = dirname($path) . '/' . $url;
            $this->assertFileExists($target, "$stylesheet: url('$url') points at a file that does not exist");
        }
    }
}
