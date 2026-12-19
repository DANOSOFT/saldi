<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

// 20261217 CL/SS SST-816 Created. Where a Mit salg logout goes (mySaleLogoutTarget(), mysale/shopLookup.php): a customer
//                back to the link they came in on, staff to customer-number entry. The «Log af» form on mysale.php and the
//                «Logud» entry of the side menu (mysale/sidemenu.php) post the link's id along. Before, both went to
//                mysale.php without it, which sends anyone without a staff login to the staff login (index/index.php).
// 20261217 CL/SS SST-816 The customer's target carries loggedout=1 (see MySaleLoggedOutTest).

require_once __DIR__ . '/../../includes/std_func.php';
require_once __DIR__ . '/../../mysale/shopLookup.php';

final class mySaleLogout extends TestCase
{
    /** The hex of "12|1001@saldi_7@shop.example", the form of the link debitor_kommission.php and the invite mail give. */
    private const LINK = '31327c3130303140736c64695f374073686f702e6578616d706c65';

    public function test_a_customer_goes_back_to_their_own_link(): void
    {
        $this->assertSame('mysale.php?id=' . self::LINK . '&loggedout=1', mySaleLogoutTarget(false, self::LINK));
    }

    public function test_staff_still_go_to_customer_number_entry(): void
    {
        $this->assertSame('mysale.php', mySaleLogoutTarget(true, self::LINK));
    }

    /** @return array<string, array{0: mixed}> */
    public static function notALink(): array
    {
        return [
            'none' => [null],
            'empty' => [''],
            'markup' => ['"><script>alert(1)</script>'],
            'a header' => ["6162\r\nSet-Cookie: x=1"],
            'a list' => [['6162']],
            'too long' => [str_repeat('ab', 501)],
        ];
    }

    #[DataProvider('notALink')]
    public function test_without_a_link_the_logout_goes_to_customer_number_entry_as_before(mixed $id): void
    {
        $this->assertSame('mysale.php', mySaleLogoutTarget(false, $id));
        $this->assertSame('', mySaleInviteId($id));
    }

    public function test_the_log_af_form_posts_the_link_along(): void
    {
        ob_start();
        mySaleCustomerLogoutButton('tok', self::LINK);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('action="mysale.php"', $html);
        $this->assertStringContainsString('name="action" value="logout_customer"', $html);
        $this->assertStringContainsString('name="logoutToken" value="tok"', $html);
        $this->assertStringContainsString('name="id" value="' . self::LINK . '"', $html);
    }

    public function test_the_log_af_form_leaves_out_an_id_that_is_not_a_link(): void
    {
        ob_start();
        mySaleCustomerLogoutButton('tok', '"><b>x</b>');
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('name="id"', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_the_side_menus_logud_logs_out_and_posts_the_link_along(): void
    {
        self::stubOnline([]); // the menu's other entries read their texts (findtekst()); no database here
        $_SESSION = [];
        $newId = self::LINK;
        $condition = '';
        $sprog_id = 1;
        ob_start();
        include __DIR__ . '/../../mysale/sidemenu.php';
        $html = (string) ob_get_clean();
        $this->assertNotEmpty($_SESSION['mySaleLogoutToken'] ?? '', 'the menu makes the logout token when the page has none');
        $this->assertMatchesRegularExpression('#<form method="post" action="mysale.php">\s*<input type="hidden" name="action" value="logout_customer">#', $html);
        $this->assertStringContainsString('name="logoutToken" value="' . $_SESSION['mySaleLogoutToken'] . '"', $html);
        $this->assertStringContainsString('name="id" value="' . self::LINK . '"', $html);
        $this->assertStringNotContainsString('<a href="mysale.php" ', $html, 'no plain link to mysale.php without the id');
    }

    /** @param list<array<string, string>> $rows what the online lookup returns */
    private static function stubOnline(array $rows): void
    {
        $GLOBALS['__online'] = $rows;
        eval('
            function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }
            function db_select($q, $where = "", $global = false) { $GLOBALS["__sql"] = $q; return new ArrayIterator($GLOBALS["__online"]); }
            function db_fetch_array($r) { if (!$r->valid()) { return false; } $row = $r->current(); $r->next(); return $row; }
        ');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_staff_login_of_today_counts_as_staff(): void
    {
        self::stubOnline([['db' => 'saldi_7', 'rettigheder' => '1111', 'logtime' => (string) time()]]);
        require_once __DIR__ . '/../../mysale/shopLookup.php';
        $this->assertSame('saldi_7', mySaleStaffLogin("s'1")['db']);
        $this->assertStringContainsString("session_id='s''1' AND rettigheder <> '0'", $GLOBALS['__sql'], 'customer rows (rights 0) are not a staff login');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_no_login_or_one_older_than_a_day_is_not_staff(): void
    {
        self::stubOnline([]);
        require_once __DIR__ . '/../../mysale/shopLookup.php';
        $this->assertFalse(mySaleStaffLogin('s1'));
        $GLOBALS['__online'] = [['db' => 'saldi_7', 'rettigheder' => '1111', 'logtime' => (string) (time() - 90000)]];
        $this->assertFalse(mySaleStaffLogin('s1'));
    }
}
