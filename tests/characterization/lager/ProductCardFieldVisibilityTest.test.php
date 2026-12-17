<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// 20261216 CL/MMR SST-1136 Created. Since the release 20261209 the item card's Tilpas visning panel hid Colli, Enheder, Mængderabatter, Beholdning, Lokation, Salg, Kategorier and Varianter for a user with no stored choice.
//                 lager/productCardIncludes/fieldVisibility.php renders here as varekort.php includes it, and its own script runs in node against a small fake card (support/product_card_field_visibility.cjs).
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductCardFieldVisibilityTest extends TestCase
{
    private const INCLUDE = __DIR__ . '/../../../lager/productCardIncludes/fieldVisibility.php';
    private const OLD_KEY = 'saldiPcHidden_regn_7_7_anna';
    private const NEW_KEY = 'saldiPcHiddenV2_regn_7_7_anna';
    private const STOCK_ITEM = array('pcSecPrices', 'pcSecOffer', 'pcSecGroups', 'pcSecColli', 'pcSecUnits', 'pcSecQtyDiscounts', 'pcSecStock', 'pcSecLocation', 'pcSecSales', 'pcSecCategories', 'pcSecVariants', 'pcSecNotes');
    // The list the panel hid by default from 20261114 until this fix
    private const OLD_DEFAULT = array('pcSecColli', 'pcSecUnits', 'pcSecQtyDiscounts', 'pcSecStock', 'pcSecLocation', 'pcSecSales', 'pcSecCategories', 'pcSecVariants');

    protected function setUp(): void
    {
        // findtekst() returns 'T' . id there, so the panel renders without the tekster tables.
        require_once __DIR__ . '/support/product_card_includes_database.php';
    }

    /**
     * Includes fieldVisibility.php in a scope with the card's variables, as lager/varekort.php does.
     *
     * @param array<string, mixed> $variables
     * @return array{0: string, 1: array<int, string>} The output, and every warning, notice or deprecation raised.
     */
    private static function render(array $variables = array()): array
    {
        $variables += array(
            'db' => 'regn_7', 'bruger_id' => 7, 'brugernavn' => 'anna', 'sprog_id' => 1, 'id' => 13,
            'operation' => 0, 'batchExpiryEnabled' => 0, 'batchItem' => '',
        );
        $problems = array();
        set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$problems): bool {
            $problems[] = basename($errfile) . ':' . $errline . ' ' . $errstr;
            return true;
        });
        ob_start();
        try {
            (static function (string $fieldVisibilityInclude, array $cardVariables): void {
                extract($cardVariables);
                include $fieldVisibilityInclude;
            })(self::INCLUDE, $variables);
        } finally {
            $html = (string) ob_get_clean();
            restore_error_handler();
        }
        return array($html, $problems);
    }

    /**
     * Runs the panel's script on a card that has the sections $present, with $storage as the browser's localStorage.
     *
     * @param array<int, string> $present
     * @param array<string, string> $storage
     * @param array<int, array{key: string, checked: bool}> $changes Clicks on panel rows after the page has loaded.
     * @return array{checked: array<string, bool|string>, shown: array<int, string>, hidden: array<int, string>, storage: array<string, string>}
     */
    private static function runPanel(array $present, array $storage = array(), array $changes = array()): array
    {
        [$html, $problems] = self::render();
        self::assertSame(array(), $problems);
        self::assertSame(1, preg_match('/<script>(.*?)<\/script>/s', $html, $script), 'no script in the panel');
        preg_match_all("/<label class='pcVisRow' data-row='(\\w+)'( data-stock-only='1')?/", $html, $labels, PREG_SET_ORDER);
        $rows = array_map(static fn (array $label): array => array('key' => $label[1], 'stockOnly' => isset($label[2]) && $label[2] !== ''), $labels);

        $process = proc_open(array('node', __DIR__ . '/support/product_card_field_visibility.cjs'), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode(array(
            'script' => $script[1], 'rows' => $rows, 'present' => $present,
            'storage' => (object) $storage, 'changes' => $changes,
        )));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        return json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testAUserWithoutAStoredChoiceSeesEverySectionOfAStockItem(): void
    {
        $panel = self::runPanel(self::STOCK_ITEM);

        self::assertSame(self::STOCK_ITEM, $panel['shown']);
        self::assertSame(array(), $panel['hidden']);
        self::assertSame(array_fill_keys(self::STOCK_ITEM, true), $panel['checked']);
        // Only showing the card stores nothing, so a later change starts from the empty default too.
        self::assertSame(array(), $panel['storage']);
    }

    public function testAnyChoiceStoredBeforeTheFixIsResetOnce(): void
    {
        // Morten 20261214: «Nulstil alle». A choice stored under the old key cannot be dated, so a choice made before the release is reset as well.
        $before = array(self::OLD_KEY => json_encode(array_merge(self::OLD_DEFAULT, array('pcSecPrices', 'pcSecNotes'))));
        $panel = self::runPanel(self::STOCK_ITEM, $before);

        self::assertSame(self::STOCK_ITEM, $panel['shown']);
        self::assertSame(array_fill_keys(self::STOCK_ITEM, true), $panel['checked']);
        // The old key is no longer read or written.
        self::assertSame($before, $panel['storage']);
    }

    public function testTheFirstChangeStoresOnlyThatSectionAndTheNewChoiceIsRemembered(): void
    {
        $panel = self::runPanel(self::STOCK_ITEM, array(), array(array('key' => 'pcSecColli', 'checked' => false)));

        self::assertSame(array('pcSecColli'), $panel['hidden']);
        self::assertSame(array(self::NEW_KEY => '["pcSecColli"]'), $panel['storage']);

        // The card opened again with that choice: Colli stays hidden, the rest is shown.
        $again = self::runPanel(self::STOCK_ITEM, $panel['storage']);
        self::assertSame(array('pcSecColli'), $again['hidden']);
        self::assertFalse($again['checked']['pcSecColli']);
        self::assertTrue($again['checked']['pcSecUnits']);

        // Turned on again, nothing is hidden.
        $on = self::runPanel(self::STOCK_ITEM, $panel['storage'], array(array('key' => 'pcSecColli', 'checked' => true)));
        self::assertSame(array(), $on['hidden']);
        self::assertSame(array(self::NEW_KEY => '[]'), $on['storage']);
    }

    public function testAnItemThatIsNotStockManagedKeepsBeholdningAndLokationGreyedOut(): void
    {
        $present = array_values(array_diff(self::STOCK_ITEM, array('pcSecStock', 'pcSecLocation')));
        $panel = self::runPanel($present);

        self::assertSame($present, $panel['shown']);
        self::assertSame('disabled', $panel['checked']['pcSecStock']);
        self::assertSame('disabled', $panel['checked']['pcSecLocation']);
        self::assertTrue($panel['checked']['pcSecSales']);
    }

    public function testThePanelStoresUnderTheNewKeyAndNamesTheStockBoxMontageForAnOperation(): void
    {
        [$html, $problems] = self::render(array('operation' => 1));

        self::assertSame(array(), $problems);
        self::assertStringContainsString("var storeKey = '" . self::NEW_KEY . "';", $html);
        self::assertStringContainsString('var defaultHidden = [];', $html);
        self::assertMatchesRegularExpression("/data-row='pcSecStock' data-stock-only='1'[^>]*><input type='checkbox' data-section='pcSecStock' checked><span>Titems\\.card\\.operation\\|Montage/", $html);
    }
}
