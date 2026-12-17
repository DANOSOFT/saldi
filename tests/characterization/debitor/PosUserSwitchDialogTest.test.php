<?php
// 20261130 CL/MMR MB-162 The POS user-switch dialog preselects exactly the user the Ekspedient button asked for.
//                 The real skift_bruger() runs in a child process (support/run_pos_user_switch_dialog.php) with the database stood in for.
//                 It needs no database, so it also runs in CI.
// 20261203 CL/MMR MB-162 The Ekspedient URL skift_bruger=2 runs the page's real GET block and writes nothing (no update of online).
//                 It only opens the dialog with that user preselected; skift_bruger=1 and a malformed brugernavn behave the same.
// 20261203 CL/MMR MB-162 runCase() fails the test when the runner exits with a nonzero code, also when it printed valid JSON.
// 20261217 CL/MMR SST-1128 The dialog keeps the order, table and menu it was opened from, and the posted switch (the page's real POST block)
//                 goes back to them after a right and after a wrong password; the timeout switch (id=0) keeps the usual choice of order.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PosUserSwitchDialogTest extends TestCase
{
    /**
     * Shows the dialog for one case.
     *
     * @param list<string> $users
     * @return list<array{name: string, selected: bool}>
     */
    private static function dialog(array $users, string $active, string $preselect): array
    {
        return self::runCase(['users' => $users, 'active' => $active, 'preselect' => $preselect])['options'];
    }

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
     * @param list<array{name: string, selected: bool}> $options
     * @return list<string>
     */
    private static function selected(array $options): array
    {
        return array_values(array_map(fn($o) => $o['name'], array_filter($options, fn($o) => $o['selected'])));
    }

    /**
     * The user names 01 and 1 are different users: asking for one preselects only that one.
     */
    public function testNumericLookingUserNamesAreNotConfused(): void
    {
        $users = ['01', '1', 'anna'];
        self::assertSame(['01'], self::selected(self::dialog($users, 'anna', '01')));
        self::assertSame(['1'], self::selected(self::dialog($users, 'anna', '1')));
    }

    /**
     * The active user is listed first and once; with 01 active, the user 1 is still offered, and the other way round.
     */
    public function testTheActiveUserIsListedOnceAndTheOtherNumericUserStaysInTheList(): void
    {
        $users = ['01', '1', 'anna'];
        $options = self::dialog($users, '01', '1');
        self::assertSame(['01', '1', 'anna'], array_map(fn($o) => $o['name'], $options));
        self::assertSame(['1'], self::selected($options));

        $options = self::dialog($users, '1', '01');
        self::assertSame(['1', '01', 'anna'], array_map(fn($o) => $o['name'], $options));
        self::assertSame(['01'], self::selected($options));
    }

    /**
     * The match ignores case, an unknown name preselects nothing, and no name keeps the active user first and unselected.
     */
    public function testCaseUnknownAndEmptyPreselection(): void
    {
        $users = ['Anna', 'bo'];
        self::assertSame(['Anna'], self::selected(self::dialog($users, 'bo', 'ANNA')));
        self::assertSame([], self::selected(self::dialog($users, 'bo', 'nosuch')));
        $options = self::dialog($users, 'bo', '');
        self::assertSame([], self::selected($options));
        self::assertSame('bo', $options[0]['name']);
    }

    /**
     * The Ekspedient URL used to switch the session's user without a password. Now it writes nothing and only opens
     * the dialog with that user preselected; the user changes only after the password is posted.
     */
    public function testTheEkspedientUrlWritesNothingAndOnlyOpensTheDialog(): void
    {
        $users = ['boss', 'kasse'];
        foreach (['2', '1'] as $mode) {
            $result = self::runCase(['users' => $users, 'active' => 'kasse', 'get' => ['skift_bruger' => $mode, 'brugernavn' => 'boss']]);
            self::assertSame([], $result['writes'], "skift_bruger=$mode");
            self::assertSame(['kasse', 'boss'], array_map(fn($o) => $o['name'], $result['options']), "skift_bruger=$mode");
            self::assertSame(['boss'], self::selected($result['options']), "skift_bruger=$mode");
        }

        $result = self::runCase(['users' => $users, 'active' => 'kasse', 'get' => ['skift_bruger' => '2', 'brugernavn' => ['boss']]]);
        self::assertSame([], $result['writes']);
        self::assertSame([], self::selected($result['options']));
    }

    /**
     * The dialog opened from an order keeps its order, table and menu as hidden fields, whole numbers only.
     * The timeout switch sends id=0, so it keeps nothing and the till chooses the order as before.
     */
    public function testTheDialogKeepsTheOrderTableAndMenu(): void
    {
        $users = ['boss', 'kasse'];
        $get = ['skift_bruger' => '1', 'brugernavn' => 'boss', 'id' => '12', 'bordnr' => '0', 'bundmenu' => '5'];
        $result = self::runCase(['users' => $users, 'active' => 'kasse', 'get' => $get]);
        self::assertSame(['retur_id' => '12', 'retur_bordnr' => '0', 'retur_bundmenu' => '5'], $result['hidden']);
        self::assertSame(['boss'], self::selected($result['options']));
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
}
