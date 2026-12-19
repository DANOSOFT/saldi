<?php
// tests/includes/cssAssetUrls.test.php
//
// SST-1191: every image and font the Stillads and top menu stylesheets
// point at exists, so the pages do not request a missing file (404).
// SST-1188 (tests/includes/textInputBackgroundImage.test.php) covers
// textinputbg.gif only; this covers every url() in the same files.
//
// History:
// 20261218 CL/MMR Created for SST-1191.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class cssAssetUrls extends TestCase
{
    private const REPO_ROOT = __DIR__ . '/../..';

    /**
     * Missing files another ticket fixes, per stylesheet. Remove an entry when that fix is merged.
     *
     * @var array<string, array<string, string>>
     */
    private const FIXED_ELSEWHERE = array(
        'css/main.css' => array(
            '../img/close-button-light.png' => 'SST-1185',
            '../img/close-button-dark.png'  => 'SST-1185',
        ),
    );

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
    public function testEveryUrlResolvesToAnExistingFile(string $stylesheet): void
    {
        $path = self::REPO_ROOT . '/' . $stylesheet;
        $css = file_get_contents($path);
        $this->assertIsString($css, "$stylesheet could not be read");

        // Commented-out rules are never requested by the browser.
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        // So are the «#property: …» declarations these files use to switch a line off:
        // the property name is invalid, so the browser drops the declaration unread.
        $css = (string) preg_replace('~([{;]\s*)#[a-z-]+\s*:[^;}]*~i', '$1', $css);
        preg_match_all('~url\(\s*[\'"]?([^\'")]+?)[\'"]?\s*\)~', $css, $matches);
        $this->assertNotEmpty($matches[1], "$stylesheet has no url() left to check");

        $missing = array();
        // A relative url() resolves against the stylesheet's own folder, not the page.
        foreach (array_unique($matches[1]) as $url) {
            if (preg_match('~^(data:|https?:|//)~i', $url) || isset(self::FIXED_ELSEWHERE[$stylesheet][$url])) {
                continue;
            }
            $file = preg_replace('~[?#].*$~', '', $url);
            if (!is_file(dirname($path) . '/' . $file)) {
                $missing[] = $url;
            }
        }
        $this->assertSame(array(), $missing, "$stylesheet points at files that do not exist");
    }
}
