<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// 20261209 CL/SS Created (SST-807). New commission items (kbgks<kontonr>) were closed soon after they were set up.
//                An item stored with lukket='' opened with Udgået ticked, as '' == 0 is false on PHP 8, and saving the card wrote lukket='1'.
//                notesEtc.php runs here as varekort.php runs it, in the caller's scope, against the fake database of ProductCardIncludesWarningsTest.
// 20261214 CL/SS MB-222 '00' is open, as the item list and the POS scan read it (item_is_closed()).
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductCardClosedFlagTest extends TestCase
{
    private const LAGER = __DIR__ . '/../../../lager/';

    protected function setUp(): void
    {
        require_once __DIR__ . '/support/product_card_includes_database.php';
        require_once __DIR__ . '/../../../includes/std_func.php';
        ProductCardIncludesDb::$plan = array(
            array('/from vare_lev where vare_id/', array(array('lev_antal' => 0))),
        );
        ProductCardIncludesDb::$writes = array();
    }

    /** Renders notesEtc.php for an item with this varer.lukket and returns whether Udgået is ticked. */
    private static function closedTicked(?string $lukket): bool
    {
        $cwd = getcwd();
        // notesEtc.php includes ../includes/topline_settings.php relative to lager/, as varekort.php runs it
        chdir(self::LAGER);
        ob_start();
        try {
            (static function (string $include, ?string $lukket): void {
                $id = 1;
                $sprog_id = 1;
                $buttonStyle = '';
                $note_on_orderline = false;
                $notes = $notesInternal = $serienr = $stockItem = $samlevare = '';
                $beholdning = $lev_antal = $varianter = 0;
                include $include;
            })(self::LAGER . 'productCardIncludes/notesEtc.php', $lukket);
        } finally {
            $html = (string) ob_get_clean();
            chdir((string) $cwd);
        }
        if (!preg_match('/<input[^>]*name=lukket[^>]*>/', $html, $match)) {
            self::fail('notesEtc.php printed no Udgået checkbox');
        }
        return (bool) preg_match('/\bchecked\b/', $match[0]);
    }

    /** @return array<string, array{0: ?string, 1: bool}> */
    public static function storedValues(): array
    {
        return array(
            'never set (NULL)' => array(null, false),
            'empty, as lager/optalling.php leaves it' => array('', false),
            'open (0)' => array('0', false),
            'zero-like 00' => array('00', false),
            'closed (1)' => array('1', true),
            'closed, legacy on' => array('on', true),
        );
    }

    #[DataProvider('storedValues')]
    public function testUdgaaetIsTickedOnlyForAClosedItem(?string $lukket, bool $ticked): void
    {
        self::assertSame($ticked, self::closedTicked($lukket));
    }
}
