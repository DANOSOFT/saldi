<?php
// tests/characterization/debitor/CrmLegacyRouteBackChipTest.test.php
//
// SST-1151: the customer card's «Historik» opens debitor/historikkort.php, which only redirects to the CRM
// (includes/crmLegacyRoute.php). online.php recorded that redirect in the navigation history, so the CRM's
// came-from chip in the topbar («‹ Luk» / «‹ Tilbage») pointed at historikkort.php, which sent the user straight
// back to the CRM: the button seemed to do nothing. With an earlier CRM visit in the history the CRM visit cut the
// history back to that old visit and no chip was shown at all.
//
// The test runs the real entry scripts in a child process with a given navigation history, then records the CRM
// visit the browser makes after the redirect and asks for the chip (support/run_crm_legacy_route.php).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created (SST-1151).
// 20261217 CL/MMR Codex round 1: the card's pop-up window and background requests (fetch, XHR) leave the history as before.

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class CrmLegacyRouteBackChipTest extends CharacterizationTestCase
{
    /**
     * @param list<string> $history
     * @return array{after: list<string>, crm: list<string>, back: array{label: string, href: string}|false}
     */
    private function route(string $page, string $query, array $history, string $crm, array $headers = []): array
    {
        return $this->runChildJson('run_crm_legacy_route.php',
            [CharacterizationEnv::sessionId(), $page, $query, json_encode($history), $crm, json_encode((object) $headers)]);
    }

    /** @return array<string, array{list<string>}> the history before Historik is clicked on the card */
    public static function histories(): array
    {
        return [
            'a fresh session' => [['/saldi/debitor/debitor.php', '/saldi/debitor/debitorkort.php?id=7']],
            'the CRM was visited earlier' => [['/saldi/debitor/crm.php?tab=follow', '/saldi/debitor/debitor.php', '/saldi/debitor/debitorkort.php?id=7']],
        ];
    }

    /** @param list<string> $history */
    #[DataProvider('histories')]
    public function test_historik_on_the_card_leads_back_to_the_card(array $history): void
    {
        $res = $this->route('debitor/historikkort.php', 'id=7&returside=' . rawurlencode('debitorkort.php?id=7'), $history, 'debitor/crm.php?tab=cust&drawer=7');

        $this->assertSame(['/saldi/debitor/debitor.php', '/saldi/debitor/debitorkort.php?id=7'], $res['after'],
            'the redirect is not recorded, and an earlier CRM visit is left out');
        $this->assertSame(['/saldi/debitor/debitor.php', '/saldi/debitor/debitorkort.php?id=7', '/saldi/debitor/crm.php?tab=cust&drawer=7'], $res['crm']);
        $this->assertIsArray($res['back'], 'the CRM shows the came-from chip');
        $this->assertSame('/debitor/debitorkort.php?id=7', $res['back']['href'], 'and it leads to the same customer card');
    }

    public function test_the_history_list_route_keeps_the_list_with_its_filter(): void
    {
        $res = $this->route('debitor/debitor.php', 'valg=historik', ['/saldi/debitor/debitor.php?sort=firmanavn'], 'debitor/crm.php?tab=act');

        $this->assertSame(['/saldi/debitor/debitor.php?sort=firmanavn'], $res['after'], 'the list keeps its own address in the history');
        $this->assertIsArray($res['back']);
        $this->assertSame('/debitor/debitor.php?sort=firmanavn', $res['back']['href']);
    }

    public function test_the_cards_popup_window_keeps_todays_history(): void
    {
        // A user with pop-ups: the card opens window.open('historikkort.php?id=7&returside=../includes/luk.php').
        // Unchanged on purpose (SST-1151 leaves pop-ups as they are): the redirect is not recorded (its address holds
        // luk.php, which the history never records), the earlier CRM visit stays, and the CRM visit in the window cuts
        // the shared history back to it, exactly as before.
        $history = ['/saldi/debitor/crm.php?tab=follow', '/saldi/debitor/debitorkort.php?id=7'];
        $res = $this->route('debitor/historikkort.php', 'id=7&returside=' . rawurlencode('../includes/luk.php'), $history,
            'debitor/crm.php?tab=cust&drawer=7');

        $this->assertSame($history, $res['after'], 'the earlier CRM visit is not removed');
        $this->assertSame(['/saldi/debitor/crm.php?tab=cust&drawer=7'], $res['crm'], 'the CRM visit cuts back to it, as before');
    }

    /** @return array<string, array{array<string, string>}> */
    public static function backgroundRequests(): array
    {
        return [
            'fetch' => [['HTTP_SEC_FETCH_DEST' => 'empty']],
            'XHR' => [['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']],
        ];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('backgroundRequests')]
    public function test_a_background_request_leaves_the_history_alone(array $headers): void
    {
        $history = ['/saldi/debitor/crm.php?tab=follow', '/saldi/debitor/debitorkort.php?id=7'];
        $res = $this->route('debitor/historikkort.php', 'id=7', $history, 'debitor/crm.php?tab=cust&drawer=7', $headers);

        $this->assertSame($history, $res['after'], 'not a page visit: nothing recorded, the earlier CRM visit stays');
        $this->assertSame($history, $res['crm'], 'the CRM request with the same headers records nothing either');
    }

    public function test_a_popup_window_does_not_touch_the_history(): void
    {
        $history = ['/saldi/debitor/crm.php?tab=follow', '/saldi/debitor/debitorkort.php?id=7'];
        $res = $this->route('debitor/historikkort.php', 'id=7&popup=1', $history, 'debitor/crm.php?tab=cust&drawer=7&popup=1');

        $this->assertSame($history, $res['after'], 'a popup=1 window is not recorded and leaves earlier visits alone');
    }
}
