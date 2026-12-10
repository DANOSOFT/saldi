<?php
// tests/shopify/MonitorSyncTest.php
//
// The counterpart scan and the 07:00 overview (SD-768, NF-3) on a throwaway tenant registered in
// master, with Shopify scripted by FakeShopify in the child (support/run_monitor.php). Skips when
// ShopifyEnv is not configured.
//
// History:
// 20261204 CL/LH SD-768: created.
// 20261204 CL/LH SD-768 review: the summary alarms from a cut pass; a refused page cursor, a pageInfo without hasNextPage and a stale scan.
// 20261206 CL/LH SD-768 review: an order marked handled outside the import stops alarming, and the command counterpart-handled.
// 20261207 CL/LH SD-768 review: a mark resolves only what kept the order out of Saldi, and the overview leaves that out.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ShopifyEnv.php';

final class MonitorSyncTest extends TestCase
{
    private static ?string $skip = null;
    private static string $db = '';

    public static function setUpBeforeClass(): void
    {
        self::$skip = ShopifyEnv::unavailableReason();
        if (self::$skip !== null) {
            return;
        }
        try {
            self::$db = ShopifyEnv::testDb('_mon');
            ShopifyEnv::cloneTenant(self::$db);
            ShopifyEnv::registerTenant(self::$db);
            $run = ShopifyEnv::runSchema(self::$db, 'ensure');
            if ($run['exit'] !== 0) {
                throw new RuntimeException('schema ensure failed: ' . $run['stderr']);
            }
        } catch (Throwable $e) {
            self::tearDownAfterClass();
            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== '') {
            ShopifyEnv::removeTempDir(self::$db);
        }
        ShopifyEnv::unregisterTenants();
        ShopifyEnv::dropOwnedTenants();
    }

    protected function setUp(): void
    {
        if (self::$skip !== null) {
            $this->markTestSkipped(self::$skip);
        }
        $conn = ShopifyEnv::connect(self::$db);
        foreach (['shopify_jobs', 'shopify_errors', 'shopify_order_links', 'shopify_shops'] as $table) {
            ShopifyEnv::rows($conn, "DELETE FROM $table");
        }
        ShopifyEnv::rows($conn, "DELETE FROM settings WHERE var_grp = 'shopify_state' OR (var_grp = 'shopify' AND var_name IN ('support_email', 'overview_email'))");
        pg_close($conn);
    }

    private function runMode(string $mode): array
    {
        $run = ShopifyEnv::waitChild(ShopifyEnv::startChild('run_monitor.php', [$mode, self::$db]));
        $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
        $this->assertNotNull($run['result'], $run['stdout']);
        return $run['result'];
    }

    public function testAScanAcrossTheCursorBoundaryMissesNothingAndCountsNothingTwice(): void
    {
        $r = $this->runMode('boundary');
        $o = fn(int $n): string => "gid://shopify/Order/$n";

        $this->assertSame(['more' => true, 'scanned' => 6, 'missing' => 2, 'open' => 2], $r['r1'], 'the deadline stops the pass after its first page; its finds are summed up already');
        $this->assertSame(['from' => $r['go_live'], 'until' => '2026-12-04T11:55:00Z', 'page' => 'c6', 'seen' => [$o(1), $o(3), $o(4), $o(5), $o(6), $o(2)]],
            $r['state1']['pass'], 'the pass keeps its window, the page cursor and the orders it read');
        $this->assertSame([$o(5), $o(2), 'summary'], array_keys($r['after_first']['errors']),
            'an invoiced order, an echo, a cancelled order and one from before go-live are never missing');
        $this->assertSame(1, $r['after_first']['mails'], 'the summary alarms without waiting for the pass');
        $this->assertSame("updated_at:>='{$r['go_live']}' updated_at:<'2026-12-04T11:55:00Z' (financial_status:paid OR financial_status:partially_refunded)",
            $r['q1'][0]['query'], 'the first pass starts at go-live and stops 5 minutes before now');

        $this->assertSame([$r['q1'][0]['query'], $r['q1'][0]['query']], array_column($r['q2'], 'query'), 'the cut pass goes on with the same window');
        $this->assertSame(['c6', 'c3'], array_column($r['q2'], 'after'), 'from its stored page cursor');
        $this->assertSame(['scanned' => 4, 'missing' => 3, 'open' => 5], $r['r2'], 'order 2 is not read twice; 7, 8 and 9 are missing, 10 is young');
        $this->assertSame('2026-12-04T11:55:00Z', $r['state2']['after']);
        $this->assertArrayNotHasKey('pass', $r['state2']);
        $this->assertSame([$o(10) => ['name' => '#10', 'due' => strtotime('2026-12-04T12:15:00Z')]], $r['state2']['young'], 'paid at 11:45: due at 12:15');
        foreach ([2, 5, 7, 8, 9] as $n) {
            $this->assertSame(['occurrences' => 1, 'severity' => 'info', 'open' => true], $r['after_second']['errors'][$o($n)], "order $n is counted once");
        }
        $this->assertSame(['occurrences' => 2, 'severity' => 'error', 'open' => true], $r['after_second']['errors']['summary']);
        $this->assertSame(1, $r['after_second']['mails'], 'within the hour no second alarm');

        $this->assertSame("updated_at:>='2026-12-04T11:55:00Z' updated_at:<'2026-12-04T12:15:00Z' (financial_status:paid OR financial_status:partially_refunded)",
            $r['q3'][0]['query'], 'the next pass starts where the last ended');
        $this->assertSame(['scanned' => 1, 'missing' => 1, 'open' => 6], $r['r3'], 'order 10 is missing once its 30 minutes are up, and counted once');
        $this->assertSame(['scanned' => 1, 'missing' => 0, 'open' => 4], $r['r4'], 'order 2 was invoiced since, order 5 cancelled');
        $this->assertSame([], $r['state4']['young']);
        $this->assertFalse($r['errors'][$o(2)]['open']);
        $this->assertFalse($r['errors'][$o(5)]['open'], 'a cancelled order resolves its error');
        $this->assertSame(['occurrences' => 1, 'severity' => 'info', 'open' => true], $r['errors'][$o(10)]);
        $this->assertSame(['occurrences' => 4, 'severity' => 'error', 'open' => true], $r['errors']['summary'], 'one summary row counts each scan');
        $this->assertCount(1, $r['mails'], 'alarmed at most hourly');
        $mail = $r['mails'][0];
        $this->assertSame('support@saldi.dk', $mail['to']);
        $this->assertStringContainsString('order.counterpart summary', $mail['subject']);
        $this->assertStringContainsString('2 paid web orders of shop hml have no posted Saldi invoice', $mail['body'], 'sent from the cut first pass');
        $this->assertStringContainsString('paid web order #5 has no posted Saldi invoice 30 minutes after it was paid: the order link is at created without a Saldi order', $mail['body']);
    }

    public function testAFailingShopifyReadRaisesOneErrorAndKeepsThePass(): void
    {
        $r = $this->runMode('apifail');
        $this->assertSame([0, 0, 1, 1, 1], array_column($r['steps'], 'errors'), 'from the third failed scan in a row, one error row');
        $this->assertSame([0, 0, 1, 1, 1], array_column($r['steps'], 'mails'), 'alarmed at most hourly');
        $this->assertSame(array_fill(0, 5, $r['go_live']), array_column($r['steps'], 'from'), 'the pass is kept');
        $this->assertSame(array_fill(0, 5, $r['go_live']), array_column($r['steps'], 'after'), 'the cursor does not move');
        $this->assertSame('retries_exhausted', $r['steps'][0]['error'], 'the client retried the 500s first');
        $this->assertNotNull($r['steps'][2]['error'], 'an answer without its orders is a failed read');
        $this->assertSame(['scan' => ['occurrences' => 3, 'severity' => 'error', 'open' => true]], $r['scan_error']);
        $this->assertSame(['scan' => ['occurrences' => 3, 'severity' => 'error', 'open' => false]], $r['resolved'], 'a scan that reads again resolves it');
        $this->assertSame(['scanned' => 0, 'missing' => 0, 'open' => 0], $r['up']);
        $this->assertSame('2026-12-04T11:55:00Z', $r['state']['after']);
    }

    public function testARefusedPageCursorIsDroppedOnTheThirdFailureAndTheSummaryAlarmsMeanwhile(): void
    {
        $r = $this->runMode('stall');
        $this->assertSame([['c1'], ['c1'], ['c1'], [null]], array_column($r['steps'], 'sent'), 'the refused cursor is sent three times, then the first page');
        $this->assertSame(['c1', 'c1', null, 'no pass'], array_column($r['steps'], 'page'), 'the third failure drops it');
        $this->assertSame([null, null, true, false], array_column($r['steps'], 'scan_error'), 'the third failure alarms; the finished pass resolves it');
        $this->assertSame('2026-12-04T11:55:00Z', $r['state']['after']);
        $this->assertSame(['more' => true, 'scanned' => 1, 'missing' => 1, 'open' => 1], $r['r1']);
        $this->assertSame(['occurrences' => 1, 'severity' => 'error', 'open' => true], $r['after_first']['errors']['summary'], 'the cut pass already alarms order 2');
        $this->assertSame(1, $r['after_first']['mails']);
        foreach ([0, 1, 2] as $i) {
            $this->assertSame(1, $r['steps'][$i]['result']['open'], 'the summary is evaluated on a failed run too');
        }
        $this->assertSame(['scanned' => 1, 'missing' => 1, 'open' => 2], $r['steps'][3]['result'], 'order 2 is not read again, order 7 is found');
    }

    public function testAPageInfoWithoutHasNextPageIsAFailedRead(): void
    {
        $r = $this->runMode('pageinfo');
        $this->assertSame('incomplete', $r['r']['error']);
        $this->assertSame($r['go_live'], $r['state']['after'], 'the cursor does not move');
        $this->assertSame($r['go_live'], $r['state']['pass']['from'], 'the pass is kept');
        $this->assertSame(1, $r['state']['failures']);
    }

    public function testAStaleScanDoesNotOverwriteANewerState(): void
    {
        $r = $this->runMode('stale');
        $this->assertSame('another scan moved on', $r['r']['skipped']);
        $this->assertSame($r['newer'], $r['state'], 'the newer state stays');
        $this->assertSame([], $r['errors'], 'nothing of the stale page is recorded');
    }

    public function testTheOverviewMailsTheErrorsOncePerDay(): void
    {
        $r = $this->runMode('overview');
        $this->assertSame(['date' => '2026-12-04', 'errors' => 1, 'mailed' => true, 'to' => 'support@saldi.dk'],
            array_intersect_key($r['first'], ['date' => 1, 'errors' => 1, 'mailed' => 1, 'to' => 1]), "support's address until overview_email is set");
        $this->assertSame(['date' => '2026-12-04', 'already' => true], $r['again']);
        $this->assertSame(['errors' => 2, 'to' => 'hml@example.test'], array_intersect_key($r['to_hml'], ['errors' => 1, 'to' => 1]),
            'the error opened after 07:00 belongs to the next day');
        $this->assertSame(['date' => '2026-12-04', 'already' => true], $r['earlier'], 'a retried overview of an earlier date is not mailed again');
        $this->assertSame(['date' => '2026-12-06', 'errors' => 0, 'mailed' => false], array_intersect_key($r['quiet'], ['date' => 1, 'errors' => 1, 'mailed' => 1]),
            'no mail on a day without errors');
        $this->assertSame('2026-12-06', $r['state']['date'], 'the last overview is kept');
        $overviews = array_values(array_filter($r['mails'], fn(array $m): bool => str_contains($m['subject'], 'fejloversigt')));
        $this->assertCount(2, $overviews, 'one mail per date with errors');
        $this->assertSame('Saldi Shopify: fejloversigt for 2026-12-04 (' . self::dbName() . ')', $overviews[0]['subject']);
        $this->assertSame("Fejl i Shopify-integrationen fra 03-12-2026 07:00 til 04-12-2026 07:00:\n\n"
            . "- [åben] hml order.sku gid://shopify/Order/1 (1 gange): unknown SKU X\n", $overviews[0]['body'], 'info rows are left out');
        $this->assertStringContainsString("- [løst] hml order.freight gid://shopify/Order/2 (1 gange): unmapped rate\n", $overviews[1]['body']);
    }

    public function testAnOrderHandledOutsideTheImportStopsAlarmingUntilTheMarkIsUndone(): void
    {
        $r = $this->runMode('handled');
        $o = fn(int $n): string => "gid://shopify/Order/$n";

        $this->assertSame(['scanned' => 2, 'missing' => 2, 'open' => 2], $r['r1']);
        $this->assertSame(['shop' => 'hml', 'order' => $o(2), 'name' => '#2', 'handled' => true, 'by' => 'support', 'note' => 'entered by hand as order 1042', 'at' => '2026-12-04T12:00:00Z'], $r['mark'],
            'found by its name');
        $this->assertFalse($r['after_mark']['errors'][$o(2)]['open'], 'the mark resolves its row');
        $this->assertFalse($r['after_mark']['intake'][$o(2)]['open'], "and intake's refusal, so the 07:00 overview drops the order too");
        $this->assertTrue($r['after_mark']['credit'][$o(2)]['open'], "a row that isn't about bringing the order into Saldi stays");
        $this->assertStringStartsWith("1 paid web orders of shop hml have no posted Saldi invoice:\n", $r['after_mark']['summary'], 'and the summary drops it at once');
        $this->assertStringNotContainsString('#2 ', $r['after_mark']['summary']);

        $this->assertSame(['scanned' => 1, 'missing' => 0, 'open' => 1], $r['r2'], 'read again in a later pass, the marked order opens no row');
        $this->assertSame(['occurrences' => 1, 'severity' => 'info', 'open' => false], $r['after_pass']['errors'][$o(2)]);
        $this->assertStringStartsWith('1 paid web orders', $r['after_pass']['summary']);

        $this->assertSame('order #99 is unknown to the counterpart scan of shop hml: only an order it reported (kind order.counterpart) or one intake refused (by its GID) can be marked', $r['unknown']);

        $this->assertSame(['shop' => 'hml', 'order' => $o(2), 'name' => '#2', 'handled' => false], $r['undo']);
        $this->assertSame(['shop' => 'hml', 'order' => $o(2), 'name' => '#2', 'handled' => false], $r['undo_again']);
        $this->assertSame(1, $r['rows_after_undo'], 'the undo reopens the row the mark resolved, and undoing an order without a mark opens nothing');
        $this->assertSame(['scanned' => 0, 'missing' => 0, 'open' => 2], $r['r3'], 'the undone order alarms again on the next pass, though it was not read');
        $this->assertTrue($r['after_undo']['errors'][$o(2)]['open']);
        $this->assertStringStartsWith('2 paid web orders', $r['after_undo']['summary']);

        $this->assertSame(['order' => $o(7), 'name' => '#7'], array_intersect_key($r['mark7'], ['order' => 1, 'name' => 1]), 'a row without order_name is found by the name in its message');
        $this->assertSame(['scanned' => 1, 'missing' => 0, 'open' => 1], $r['r4'], 'order 7 is marked: only order 2 is left');
        $this->assertSame([$o(7)], array_keys($r['handled']), 'only the marks still in force are listed');
        $this->assertSame('support', $r['handled'][$o(7)]['by']);

        $status = $this->runTool(['status', '--db=' . self::$db]);
        $this->assertSame(0, $status['exit'], $status['stderr']);
        $this->assertSame([$o(7)], array_keys(json_decode($status['stdout'], true)['handled']['hml']), 'status lists the marked orders');

        $cli = $this->runTool(['counterpart-handled', '--db=' . self::$db, '--shop=hml', '--order=#2', '--by=morten', "--note=manual\nentry"]);
        $this->assertSame(0, $cli['exit'], $cli['stderr']);
        $this->assertSame(['shop' => 'hml', 'order' => $o(2), 'name' => '#2', 'handled' => true, 'by' => 'morten', 'note' => "manual\nentry"],
            array_diff_key(json_decode($cli['stdout'], true), ['at' => 1]));
        $unknown = $this->runTool(['counterpart-handled', '--db=' . self::$db, '--shop=hml', '--order=#99', '--by=morten']);
        $this->assertSame(2, $unknown['exit']);
        $this->assertStringContainsString('order #99 is unknown to the counterpart scan of shop hml', $unknown['stderr']);
        $noBy = $this->runTool(['counterpart-handled', '--db=' . self::$db, '--shop=hml', '--order=#2']);
        $this->assertSame(2, $noBy['exit'], 'who marked it is required');
        $this->assertStringContainsString('usage:', $noBy['stderr']);
        $undo = $this->runTool(['counterpart-handled', '--db=' . self::$db, '--shop=hml', '--order=#2', '--by=morten', '--undo']);
        $this->assertSame(0, $undo['exit'], $undo['stderr']);
        $this->assertFalse(json_decode($undo['stdout'], true)['handled']);
        $this->assertSame(['gid://shopify/Order/7'], array_keys(json_decode($this->runTool(['status', '--db=' . self::$db])['stdout'], true)['handled']['hml']));
    }

    public function testAMarkResolvesOnlyWhatKeptTheOrderOutOfSaldiAndItsUndoReopensOnlyThat(): void
    {
        $r = $this->runMode('handledscope');
        $open = fn(array $rows): array => array_column($rows, 'open');

        $this->assertSame(['scanned' => 4, 'missing' => 4, 'open' => 4], $r['r1']);
        $this->assertSame([false], $open($r['after_mark2']['counterpart']), 'the mark resolves the counterpart row');
        $this->assertSame([false], $open($r['after_mark2']['edited']), "and intake's refusal");
        $this->assertSame([true], $open($r['after_mark2']['shortage']), "intake's warnings are not about bringing the order into Saldi and stay");
        $this->assertSame([true], $open($r['after_mark2']['payment']), 'a warning of a kind that can also refuse stays too');
        $this->assertFalse($r['undo2']['handled']);
        $this->assertSame([true], $open($r['after_undo2']['counterpart']), 'the undo reopens the counterpart row the mark resolved');
        $this->assertSame([true], $open($r['after_undo2']['edited']), "and intake's refusal");
        $this->assertSame([true], $open($r['after_undo2']['shortage']));

        $this->assertIsArray($r['mark3'], 'an order intake refused before the scan saw it is marked by its GID: ' . json_encode($r['mark3']));
        $this->assertSame(['order' => 'gid://shopify/Order/3', 'name' => '#3', 'handled' => true], array_intersect_key($r['mark3'], ['order' => 1, 'name' => 1, 'handled' => 1]));
        $this->assertSame([false], $open($r['after_mark3']));

        $this->assertSame('#7', $r['mark7']['name'], 'a row without order_name, marked by GID, keeps the name in its message');
        $this->assertSame('#7', $r['undo7']['name']);
        $this->assertSame([true], $open($r['after_undo7']));
        $this->assertStringStartsWith('paid web order #7 has no posted Saldi invoice', $r['after_undo7'][0]['message'], 'the reopened alarm names the order, not its GID');

        $this->assertSame(['scanned' => 2, 'missing' => 0], array_intersect_key($r['r2'], ['scanned' => 1, 'missing' => 1]));
        $this->assertFalse($r['undo8']['handled']);
        $this->assertSame([false], $open($r['after_undo8']), 'an order the scan saw cancelled while it was marked does not alarm again');
        $this->assertSame([false], $open($r['after_undo9']), "nor one the scan saw cancelled before it was marked: intake's refusal stays resolved");

        $this->assertSame(['order' => 'gid://shopify/Order/10', 'handled' => true], array_intersect_key($r['mark10'], ['order' => 1, 'handled' => 1]), 'a config.* refusal is a refusal too');
        $this->assertSame([false], $open($r['after_mark10']));
        $this->assertSame([false, true], $open($r['after_undo11']), 'marked again after intake ran again, the undo reopens the latest row of the key only');
    }

    public function testTheOverviewLeavesOutWhatAMarkResolved(): void
    {
        $r = $this->runMode('handledoverview');
        $this->assertSame(['errors' => 2, 'mailed' => true], array_intersect_key($r['overview'], ['errors' => 1, 'mailed' => 1]));
        $overviews = array_values(array_filter($r['mails'], fn(array $m): bool => str_contains($m['subject'], 'fejloversigt')));
        $this->assertCount(1, $overviews);
        $this->assertSame("Fejl i Shopify-integrationen fra 03-12-2026 07:00 til 04-12-2026 07:00:\n\n"
            . "- [åben] hml order.sku gid://shopify/Order/5 (1 gange): order #5: line 1 is no item in Saldi\n"
            . "- [åben] hml order.shortage gid://shopify/Order/2 (1 gange): order #2: line 1 is short by 1 on lager 1; invoiced anyway\n",
            $overviews[0]['body'], "the marked order's refusal is left out; its warning is not");
    }

    /** @return array{exit: int, stdout: string, stderr: string} */
    private function runTool(array $args): array
    {
        $cmd = array_merge([PHP_BINARY, ShopifyEnv::repoRoot() . '/tools/shopify_worker.php'], $args);
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ShopifyEnv::repoRoot());
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return ['exit' => proc_close($proc), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    private static function dbName(): string
    {
        return self::$db;
    }
}
