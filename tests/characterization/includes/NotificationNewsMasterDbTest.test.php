<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// tests/characterization/includes/NotificationNewsMasterDbTest.test.php
//
// The "Nyt i Saldi" item in the bell carries the text Saldi staff set on the master database's settings page
// (admin/operator_indstillinger.php, admin/admin_settings.php: settings nyhed/dashboard, saved while $db == $sqdb).
// notif_refresh() runs from index/notifications.php after includes/online.php has connected to the company's database,
// so the text has to be read from the master database (get_settings_value(..., $global = true), which db_select() routes
// through db_query_connection()). Read from the company's own settings table it is never there, and nobody gets the item.
//
// The database layer is a double: a connection is the name of its database, and db_select()/db_modify() pick theirs with
// the real db_query_connection() from includes/db_query.php, so $global = true reaches the master ($sqdb) as on a server.
// get_settings_value() is the real one from includes/std_func.php. The daily summary (tools/notification_digest.php)
// visits several companies in one process; the last test does the same.
//
// History:
// 20261208 CL/LH Created.

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NotificationNewsMasterDbTest extends TestCase
{
    /**
     * @param array<string, string> $masterSettings  grp/name => value in the master database
     * @param array<string, array<string, string>> $companies  database => (grp/name => value)
     */
    private static function boot(array $masterSettings, array $companies = ['firma_a' => []]): void
    {
        $GLOBALS['__dbs'] = ['saldi' => $masterSettings] + $companies;
        $GLOBALS['__writes'] = [];
        $GLOBALS['__reads'] = [];
        $GLOBALS['db_type'] = 'postgresql';
        $GLOBALS['sqdb'] = 'saldi';
        $GLOBALS['sqhost'] = 'localhost';
        $GLOBALS['squser'] = 'saldi';
        $GLOBALS['sqpass'] = '';
        // includes/online.php has replaced the master connection with the company's.
        $GLOBALS['db'] = array_key_first($companies);
        $GLOBALS['connection'] = $GLOBALS['db'];
        eval('
            function db_connect($host, $user, $pass, $database = "", $spor = "") { return $database; }
            function db_select($qtext, $spor, $global = false, $params = null) {
                $where = db_query_connection($global);
                $GLOBALS["__reads"][] = [$where, $qtext];
                if (preg_match("/FROM settings WHERE var_name=\'([^\']*)\' AND var_grp = \'([^\']*)\'/i", $qtext, $m)) {
                    $value = $GLOBALS["__dbs"][$where][$m[2] . "/" . $m[1]] ?? null;
                    return new ArrayIterator($value === null ? [] : [[0 => $value, "var_value" => $value]]);
                }
                return new ArrayIterator([]);
            }
            function db_fetch_array($result) {
                if ($result instanceof ArrayIterator && $result->valid()) { $row = $result->current(); $result->next(); return $row; }
                return false;
            }
            function db_modify($qtext, $spor, $global = false) { $GLOBALS["__writes"][] = [db_query_connection($global), $qtext]; return "0\tquery accepted"; }
            function db_escape_string($text) { return str_replace("\'", "\'\'", (string) $text); }
            function findtekst($key, $sprog_id) { return explode("|", (string) $key, 2)[1]; }
        ');
        $root = dirname(__DIR__, 3);
        require_once $root . '/includes/db_query.php';
        require_once $root . '/includes/std_func.php';
        require_once $root . '/includes/notifications.php';
    }

    /** @return string[] The notification inserts and updates, with the database they went to. */
    private static function stored(): array
    {
        $out = [];
        foreach ($GLOBALS['__writes'] as [$where, $sql]) {
            if (preg_match('/^(insert into|update) notifications\b/i', $sql)) {
                $out[] = $where . ': ' . $sql;
            }
        }
        return $out;
    }

    public function testTheNewsTextSetOnTheMasterDatabaseBecomesAnItemInTheCompany(): void
    {
        self::boot(['dashboard/nyhed' => 'Velkommen til Saldis nye brugerflade']);

        notif_source_news(1);

        $stored = self::stored();
        self::assertCount(1, $stored, 'No news item was stored: the text was looked for in the company database, not the master');
        self::assertStringStartsWith('firma_a: insert into notifications ', $stored[0], 'The item belongs in the company database');
        self::assertStringContainsString("'news', 'Nyt i Saldi', 'Velkommen til Saldis nye brugerflade'", $stored[0]);
        self::assertStringContainsString("'news:" . md5('Velkommen til Saldis nye brugerflade') . "'", $stored[0]);
    }

    public function testACompanySettingOfTheSameNameDoesNotDecideTheNews(): void
    {
        self::boot([], ['firma_a' => ['dashboard/nyhed' => 'company text']]);

        notif_source_news(1);

        self::assertSame([], self::stored(), 'Only the master database says what the news is');
        self::assertContains(['saldi', "SELECT var_value FROM settings WHERE var_name='nyhed' AND var_grp = 'dashboard'"], $GLOBALS['__reads']);
    }

    public function testALongDanishTextWithQuotesAndAnApostropheIsStoredWhole(): void
    {
        $text = 'Saldi har fået en ny brugerflade. Menuen ligger nu til venstre, og øverst finder du søgning, notifikationer og '
            . '"Hjælp", hvor du kan læse om ændringerne og stille spørgsmål. Alle dine data, rapporter og indstillinger er de samme '
            . "som før. Kan du ikke finde noget, så skriv til os på support@saldi.dk – vi hjælper gerne. Saldi's team ønsker god fornøjelse!";
        self::assertGreaterThan(300, mb_strlen($text));
        // The settings page stores what it is given (the caller escapes); the master row holds the plain text.
        self::boot(['dashboard/nyhed' => '  ' . $text . "\n"]);

        notif_source_news(1);

        $stored = self::stored();
        self::assertCount(1, $stored);
        self::assertStringContainsString("'" . str_replace("'", "''", $text) . "'", $stored[0], 'The text was cut or escaped differently');
    }

    public function testNoNewsTextOnTheMasterMeansNoItemAndAnOldItemIsRemoved(): void
    {
        self::boot([]);

        notif_source_news(1);

        self::assertSame([], self::stored());
        $deletes = array_values(array_filter($GLOBALS['__writes'], static fn ($w) => stripos($w[1], "delete from notifications where source_key like 'news:%'") === 0));
        self::assertSame("firma_a", $deletes[0][0] ?? null, 'The earlier news item is removed from the company database');
    }

    public function testTheDailySummaryGivesEveryCompanyItVisitsTheMasterNews(): void
    {
        self::boot(['dashboard/nyhed' => 'Velkommen til Saldis nye brugerflade'], ['firma_a' => [], 'firma_b' => []]);
        // tools/notification_digest.php: connect.php connected to the master first, then each company in turn.
        $GLOBALS['connection'] = db_connect('localhost', 'saldi', '', 'saldi');
        $GLOBALS['global_connection'] = $GLOBALS['connection'];
        foreach (['firma_a', 'firma_b'] as $company) {
            $GLOBALS['connection'] = db_connect('localhost', 'saldi', '', $company);
            $GLOBALS['db'] = $company;
            notif_source_news(1);
        }

        $stored = self::stored();
        self::assertCount(2, $stored);
        self::assertStringStartsWith('firma_a: insert into notifications ', $stored[0]);
        self::assertStringStartsWith('firma_b: insert into notifications ', $stored[1]);
        foreach ($stored as $sql) {
            self::assertStringContainsString("'Velkommen til Saldis nye brugerflade'", $sql);
        }
        self::assertSame('firma_b', $GLOBALS['connection'], 'Reading the master must not leave the company connection switched');
    }
}
