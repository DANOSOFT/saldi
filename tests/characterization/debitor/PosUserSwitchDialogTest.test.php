<?php
// 20261130 CL/MMR MB-162 The POS user-switch dialog preselects exactly the user the Ekspedient button asked for.
//                 The real skift_bruger() runs in a child process (support/run_pos_user_switch_dialog.php) with the database stood in for.
//                 It needs no database, so it also runs in CI.
// 20261203 CL/MMR MB-162 The Ekspedient URL skift_bruger=2 runs the page's real GET block and writes nothing (no update of online).
//                 It only opens the dialog with that user preselected; skift_bruger=1 and a malformed brugernavn behave the same.
// 20261203 CL/MMR MB-162 runCase() fails the test when the runner exits with a nonzero code, also when it printed valid JSON.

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
     * @return array{options: list<array{name: string, selected: bool}>, writes: list<string>}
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
}
