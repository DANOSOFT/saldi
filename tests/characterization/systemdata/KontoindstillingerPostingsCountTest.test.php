<?php
// tests/characterization/systemdata/KontoindstillingerPostingsCountTest.test.php
//
// Kontoindstillinger (systemdata/diverse.php?sektion=kontoindstillinger) and the
// postings of the last 12 months (SST-1075).
//
// PR #1033 moved the count to Indstillinger » Virksomhed » Abonnement & konto
// (row Aktivitet), but that section needs the hosted module. Without the module
// Kontoindstillinger shows the count itself, counted like Aktivitet (logdate from
// one year back), and does not link to the section it cannot open. With the module
// the count stays on Abonnement & konto and the link is shown.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261204 CL/MMR SST-1075 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class KontoindstillingerPostingsCountTest extends CharacterizationTestCase
{
    private const COUNT_LINE = '/Der er foretaget (\d+) posteringer de sidste 12 mdr\./';
    private const ACCOUNT_LINK = "settingsSection.php?s=company.account'";

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // A known set of postings: 4 logged within the last year, 2 older than a year.
        self::rows('DELETE FROM transaktioner');
        $days = [0, 30, 200, 360, 370, 800];
        foreach ($days as $i => $daysAgo) {
            $date = date('Y-m-d', strtotime("-$daysAgo days"));
            self::rows(
                "INSERT INTO transaktioner (kontonr, bilag, transdate, logdate, logtime, beskrivelse, debet, kredit, faktura, kladde_id, afd, ansat, projekt, valuta, valutakurs, ordre_id, moms)
                 VALUES (1010, $1, $2, $2, '10:00', $3, 100, 0, '', 0, 0, 0, '', 0, 100, 0, 0)",
                [$i + 1, $date, 'Testpostering ' . ($i + 1)]
            );
        }
    }

    private function hosted(?string $value): void
    {
        self::rows("DELETE FROM settings WHERE var_grp = 'system' AND var_name = 'hosted_licence'");
        if ($value !== null) {
            self::rows("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('hosted_licence', 'system', $1)", [$value]);
        }
    }

    /**
     * The page, with no warnings from the code it depends on. The legacy includes' other diagnostics are
     * printed, not asserted, so they stay visible in a passing run.
     *
     * @return array{html:string, warnings:list<string>, diagnostics:list<string>}
     */
    private function page(): array
    {
        $out = $this->runChildJson('run_kontoindstillinger_page.php', [CharacterizationEnv::sessionId()]);
        foreach ($out['diagnostics'] as $diagnostic) {
            fwrite(STDERR, $this->name() . ": PHP diagnostic (not asserted) $diagnostic\n");
        }
        $this->assertSame([], $out['warnings']);
        $this->assertStringContainsString('Kontoindstillinger', $out['html'], 'the section was rendered');
        return $out;
    }

    public function test_without_the_hosted_module_the_count_is_shown_and_the_link_left_out(): void
    {
        $this->hosted('off');

        $html = $this->page()['html'];

        $this->assertSame(1, preg_match(self::COUNT_LINE, $html, $m), 'the postings count is shown');
        $this->assertSame('4', $m[1], 'only postings logged within the last year count');
        $this->assertStringNotContainsString(self::ACCOUNT_LINK, $html, 'no link to a section that cannot be opened');
        $this->assertStringContainsString("settingsSection.php?s=company.localisation'", $html, 'Lokalisering is still linked');
    }

    public function test_with_the_hosted_module_the_count_stays_on_abonnement_og_konto(): void
    {
        $this->hosted('on');

        $html = $this->page()['html'];

        $this->assertSame(0, preg_match(self::COUNT_LINE, $html), 'the count is shown on Abonnement & konto instead');
        $this->assertStringContainsString(self::ACCOUNT_LINK, $html, 'Abonnement & konto is linked');
    }
}
