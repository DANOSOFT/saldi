<?php
// 20261217 CL/MMR SST-1128 The dialog keeps the order, table and menu it was opened from, and the posted switch (the page's real POST block) goes back to them after a right and after a wrong password.
//                 The timeout switch (id=0) keeps the usual choice of order.
//                 With the user 1 active the dialog still offers the user 01, and the other way round.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PosUserSwitchDialogTest extends TestCase
{
    /**
     * Runs the runner for one case.
     *
     * @param array<string, mixed> $case
     * @return array{options: list<array{name: string, selected: bool}>, hidden: array<string, string>, refresh: ?string,
     *     alert: bool, user: string, included: list<string>, writes: list<string>}
     */
    private static function runCase(array $case): array
    {
        $case = json_encode($case);
        $process = proc_open([PHP_BINARY, __DIR__ . '/support/run_pos_user_switch_dialog.php', $case],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = (string)stream_get_contents($pipes[1]);
        $errors = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        // the runner prints its JSON from a shutdown callback, so a failing child can still print valid output
        self::assertSame(0, $exit, "runner exit code $exit; output: $output $errors");
        $lines = array_values(array_filter(explode("\n", trim($output))));
        $result = $lines ? json_decode((string)end($lines), true) : null;
        self::assertIsArray($result, "runner output: $output $errors");
        self::assertSame('', $errors, 'PHP warnings: ' . $errors);
        return $result;
    }

    /**
     * The dialog opened from an order keeps its order, table and menu as hidden fields, whole numbers only.
     * The timeout switch sends id=0, so it keeps nothing and the till chooses the order as before.
     */
    public function testTheDialogKeepsTheOrderTableAndMenu(): void
    {
        $users = ['boss', 'kasse'];
        $get = ['skift_bruger' => '1', 'id' => '12', 'bordnr' => '0', 'bundmenu' => '5'];
        $result = self::runCase(['users' => $users, 'active' => 'kasse', 'get' => $get]);
        self::assertSame(['retur_id' => '12', 'retur_bordnr' => '0', 'retur_bundmenu' => '5'], $result['hidden']);
        self::assertSame(['kasse', 'boss'], array_map(fn($o) => $o['name'], $result['options']));
        self::assertSame([], $result['writes']);

        $result = self::runCase(['users' => $users, 'active' => 'kasse', 'get' => ['skift_bruger' => '1', 'id' => '0', 'menuvalg' => '7']]);
        self::assertSame([], $result['hidden']);

        $get = ['skift_bruger' => '1', 'id' => '12 or 1=1', 'bordnr' => '', 'sidemenu' => ['3'], 'menu_id' => '-1'];
        $result = self::runCase(['users' => $users, 'active' => 'kasse', 'get' => $get]);
        self::assertSame([], $result['hidden']);
    }

    /**
     * The right password switches the user before the order is chosen, and the till goes back to the same order, table and menu.
     */
    public function testTheRightPasswordSwitchesAndGoesBackToTheOrder(): void
    {
        $post = ['ny_bruger' => 'boss', 'kode' => 'x', 'skift_password' => 'OK', 'retur_id' => '12', 'retur_bordnr' => '3', 'retur_bundmenu' => '5'];
        $result = self::runCase(['active' => 'kasse', 'post' => $post, 'passwordOk' => true]);
        self::assertSame('boss', $result['user']);
        self::assertFalse($result['alert']);
        self::assertSame('pos_ordre.php?id=12&bordnr=3&bundmenu=5', $result['refresh']);
        self::assertCount(1, $result['writes']);
        self::assertStringContainsString("set brugernavn='boss'", $result['writes'][0]);
        self::assertSame(['connect.php', 'online.php'], $result['included']);
    }

    /**
     * A wrong password leaves the user and writes nothing; the alert comes before the till, which goes back to the same order.
     */
    public function testAWrongPasswordKeepsTheUserAndGoesBackToTheOrder(): void
    {
        $post = ['ny_bruger' => 'boss', 'kode' => 'x', 'skift_password' => 'OK', 'retur_id' => '12', 'retur_sidemenu' => '4'];
        $result = self::runCase(['active' => 'kasse', 'post' => $post, 'passwordOk' => false]);
        self::assertSame('kasse', $result['user']);
        self::assertTrue($result['alert']);
        self::assertSame('pos_ordre.php?id=12&sidemenu=4', $result['refresh']);
        self::assertSame([], $result['writes']);
        self::assertSame([], $result['included']);
    }

    /**
     * The timeout switch has no order to go back to: the right password leads to the usual choice of order,
     * a wrong one opens the dialog again.
     */
    public function testTheTimeoutSwitchKeepsTheUsualChoiceOfOrder(): void
    {
        $post = ['ny_bruger' => 'boss', 'kode' => 'x', 'skift_password' => 'OK'];
        $result = self::runCase(['active' => 'kasse', 'post' => $post, 'passwordOk' => true]);
        self::assertSame('boss', $result['user']);
        self::assertSame('pos_ordre.php?', $result['refresh']);

        $result = self::runCase(['active' => 'kasse', 'post' => $post, 'passwordOk' => false]);
        self::assertSame('kasse', $result['user']);
        self::assertTrue($result['alert']);
        self::assertSame('pos_ordre.php?skift_bruger=1', $result['refresh']);
    }

    /**
     * The user names 1 and 01 are different users: switching between them works both ways.
     */
    public function testSwitchingBetweenTheUsers1And01(): void
    {
        foreach ([['1', '01'], ['01', '1']] as [$from, $to]) {
            $post = ['ny_bruger' => $to, 'kode' => 'x', 'retur_id' => '12'];
            $result = self::runCase(['active' => $from, 'post' => $post, 'passwordOk' => true]);
            self::assertSame($to, $result['user'], "$from -> $to");
            self::assertCount(1, $result['writes'], "$from -> $to");
            self::assertStringContainsString("set brugernavn='$to'", $result['writes'][0]);
            self::assertSame('pos_ordre.php?id=12', $result['refresh']);
        }
    }

    /**
     * A post without a user name (or with a malformed one) switches nothing and goes back to the order.
     */
    public function testAPostWithoutAUserNameSwitchesNothing(): void
    {
        foreach (['', ['boss']] as $name) {
            $result = self::runCase(['active' => 'kasse', 'post' => ['ny_bruger' => $name, 'kode' => 'x', 'retur_id' => '12'], 'passwordOk' => true]);
            self::assertSame('kasse', $result['user']);
            self::assertSame([], $result['writes']);
            self::assertSame('pos_ordre.php?id=12', $result['refresh']);
        }
    }

    /**
     * The user names 1 and 01 are different users: with either one active, the dialog lists it first and still offers the other.
     */
    public function testTheDialogOffersTheOtherNumericUser(): void
    {
        $users = ['01', '1', 'anna'];
        $result = self::runCase(['users' => $users, 'active' => '01', 'get' => ['skift_bruger' => '1']]);
        self::assertSame(['01', '1', 'anna'], array_map(fn($o) => $o['name'], $result['options']));

        $result = self::runCase(['users' => $users, 'active' => '1', 'get' => ['skift_bruger' => '1']]);
        self::assertSame(['1', '01', 'anna'], array_map(fn($o) => $o['name'], $result['options']));
        self::assertSame([], $result['writes']);
    }
}
