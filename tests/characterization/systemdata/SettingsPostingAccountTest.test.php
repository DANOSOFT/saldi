<?php
// tests/characterization/systemdata/SettingsPostingAccountTest.test.php
//
// SST-1173: an account field on the settings pages (type 'account', checked by st_posted_to_raw() in
// includes/settings/components.php) took any number in the year's chart, also a heading (kontotype H) or a sum
// account (Z). Nothing can be posted on those: the day close still posted a till's cash difference on such a
// «Differencekonto», and the report Regnskab, which reads only D and S accounts, left the posting out. Such an
// account is now refused with its own message; an operating (D) or balance (S) account is saved as before, and a
// number that is not in the chart gets «Kontoen findes ikke i kontoplanen» as before.
//
// Driven as a user saves the section Indstillinger » POS » Kasser & konti (s=pos.tills), through
// support/run_settings_section_page.php.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261219 CL/MMR SST-1173 Created.
// 20261219 CL/MMR SST-1173 A lower-case d or s is refused too, and stored() fails on a missing POS row (Codex r1).

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class SettingsPostingAccountTest extends CharacterizationTestCase
{
    private const HEADING = 59200;
    private const OPERATING = 59201;
    private const BALANCE = 59202;
    private const SUM = 59290;
    /** The same kind of accounts with the type in lower case, which the report Regnskab does not read (it takes D and S only). */
    private const LOWER_OPERATING = 59203;
    private const LOWER_BALANCE = 59204;

    /** The refusal as drawn in Danish (settings.account.not_posting_account). */
    private const NOT_POSTING = 'Kontoen skal være en drifts- eller statuskonto, ikke en overskrift eller en sumkonto.';
    /** Text 5734, as drawn before and after. */
    private const NOT_IN_CHART = 'Kontoen findes ikke i kontoplanen';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The class has its own throwaway tenant (CharacterizationEnv::bootstrapTenant()), dropped after the class.
        // The change history lives in audit_log, which includes/betweenUpdates.php creates at a ledger's first login.
        self::rows("CREATE TABLE IF NOT EXISTS audit_log (id serial PRIMARY KEY, tidspunkt timestamp NOT NULL DEFAULT now(), bruger_id integer,
            brugernavn varchar(80), handling varchar(60) NOT NULL, objekt_type varchar(30), objekt_id varchar(60), detaljer text, ip varchar(45),
            kilde varchar(30), setting_key varchar(120), section varchar(80), old_value text, new_value text)");
        $y = self::$fx->regnaar();
        self::rows("DELETE FROM grupper WHERE art = 'POS' AND kodenr IN ('1', '2') AND fiscal_year = $1", [$y]);
        // One till, without accounts yet.
        self::rows("INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3, box7, fiscal_year) VALUES ('POS_valg', '', '1', 'POS', '1', '', '0', '0', $1)", [$y]);
        self::rows("INSERT INTO grupper (beskrivelse, kode, kodenr, art, box8, box9, fiscal_year) VALUES ('Pos valg', '', '2', 'POS', '', '', $1)", [$y]);
        self::rows("DELETE FROM kontoplan WHERE regnskabsaar = $1 AND kontonr IN (" . implode(', ', [self::HEADING, self::OPERATING, self::BALANCE, self::SUM, self::LOWER_OPERATING, self::LOWER_BALANCE]) . ")", [$y]);
        self::rows("INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, moms, fra_kto, til_kto, regnskabsaar, primo, saldo) VALUES
            (" . self::HEADING . ", 'SST1173 Kasser', 'H', '', 0, 0, $1, 0, 0),
            (" . self::OPERATING . ", 'SST1173 Kassedifference', 'D', '', 0, 0, $1, 0, 0),
            (" . self::BALANCE . ", 'SST1173 Kasse', 'S', '', 0, 0, $1, 0, 0),
            (" . self::LOWER_OPERATING . ", 'SST1173 drift med lille d', 'd', '', 0, 0, $1, 0, 0),
            (" . self::LOWER_BALANCE . ", 'SST1173 status med lille s', 's', '', 0, 0, $1, 0, 0),
            (" . self::SUM . ", 'SST1173 Kasser i alt', 'Z', '', " . self::OPERATING . ", " . self::BALANCE . ", $1, 0, 0)", [$y]);
    }

    protected function setUp(): void
    {
        self::rows("UPDATE grupper SET box2 = '' WHERE art = 'POS' AND kodenr = '1' AND fiscal_year = $1", [self::$fx->regnaar()]);
        self::rows("UPDATE grupper SET box8 = '', box9 = '' WHERE art = 'POS' AND kodenr = '2' AND fiscal_year = $1", [self::$fx->regnaar()]);
    }

    /** @return array{status:int|bool, html:string} */
    private function page(string $body = ''): array
    {
        return $this->runChildJson('run_settings_section_page.php', ['s=pos.tills', $body, CharacterizationEnv::sessionId()]);
    }

    private static function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new DOMXPath($doc);
    }

    /**
     * What a browser posts for the section's form as drawn: every named, enabled input (ticked boxes only), the chosen
     * option of each select and each textarea.
     *
     * @return array<string, string>
     */
    private static function drawnForm(string $html): array
    {
        $x = self::xpath($html);
        // A list section (Kasser & konti) draws the till's fields in its st-dform.
        $form = $x->query("//form[contains(concat(' ', @class, ' '), ' st-dform ')]")->item(0);
        if ($form === null) {
            self::fail('the section draws its form (st-dform)');
        }
        $fields = [];
        foreach ($x->query('.//input[@name]', $form) as $input) {
            $type = strtolower($input->getAttribute('type'));
            if ($input->hasAttribute('disabled') || in_array($type, ['submit', 'button'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && !$input->hasAttribute('checked')) {
                continue;
            }
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        foreach ($x->query('.//select[@name]', $form) as $select) {
            if ($select->hasAttribute('disabled')) {
                continue;
            }
            $chosen = null;
            foreach ($select->getElementsByTagName('option') as $option) {
                if ($chosen === null || $option->hasAttribute('selected')) {
                    $chosen = $option->getAttribute('value');
                }
            }
            $fields[$select->getAttribute('name')] = (string) $chosen;
        }
        foreach ($x->query('.//textarea[@name]', $form) as $textarea) {
            $fields[$textarea->getAttribute('name')] = $textarea->textContent;
        }
        return $fields;
    }

    /** The error drawn under a field ('' for none). */
    private static function fieldError(string $html, string $key): string
    {
        $x = self::xpath($html);
        $row = $x->query("//div[@data-key='$key']")->item(0);
        if ($row === null) {
            self::fail("the page draws the field $key");
        }
        $error = $x->query(".//span[contains(@class, 'st-error')]", $row)->item(0);
        return $error !== null ? trim($error->textContent) : '';
    }

    /** Draws the section and posts its form with one account field changed, as a browser would. */
    private function saveAccount(string $key, string $account): array
    {
        $form = self::drawnForm($this->page()['html']);
        $this->assertArrayHasKey('csrf_token', $form, 'the form carries the session token');
        $this->assertArrayHasKey("f[$key]", $form, "the section draws $key");
        $form["f[$key]"] = $account;
        return $this->page(http_build_query($form));
    }

    /** The till's stored account (the first entry of the tab-joined list). */
    private static function stored(string $key): string
    {
        [$kodenr, $box] = ['pos.tills.cash_account.1' => ['1', 'box2'], 'pos.tills.interim_account.1' => ['2', 'box8'],
            'pos.tills.difference_account.1' => ['2', 'box9']][$key];
        $row = self::one("SELECT $box AS v FROM grupper WHERE art = 'POS' AND kodenr = '$kodenr' AND fiscal_year = $1", [self::$fx->regnaar()]);
        self::assertNotNull($row, "the till's settings row (grupper POS $kodenr) is still there");
        self::assertArrayHasKey('v', $row);
        return explode("\t", (string) $row['v'])[0];
    }

    /** @return array<string, array{string}> the till's account fields */
    public static function tillAccountFields(): array
    {
        return [
            'Differencekonto' => ['pos.tills.difference_account.1'],
            'Kontantkonto' => ['pos.tills.cash_account.1'],
            'Mellemkonto' => ['pos.tills.interim_account.1'],
        ];
    }

    /** @return array<string, array{string, int}> each account field with a heading and with a sum account */
    public static function refusedAccounts(): array
    {
        $cases = [];
        foreach (self::tillAccountFields() as $name => [$key]) {
            $cases["$name, a heading"] = [$key, self::HEADING];
            $cases["$name, a sum account"] = [$key, self::SUM];
            $cases["$name, an operating account typed d"] = [$key, self::LOWER_OPERATING];
            $cases["$name, a balance account typed s"] = [$key, self::LOWER_BALANCE];
        }
        return $cases;
    }

    #[DataProvider('refusedAccounts')]
    public function test_a_heading_or_sum_account_is_refused_with_its_own_message(string $key, int $account): void
    {
        $saved = $this->saveAccount($key, (string) $account);

        $this->assertSame('', self::stored($key), 'nothing is saved');
        $this->assertSame(self::NOT_POSTING, self::fieldError($saved['html'], $key), 'the field says why');
    }

    /** @return array<string, array{string, int}> each account field with an operating and with a balance account */
    public static function postingAccounts(): array
    {
        $cases = [];
        foreach (self::tillAccountFields() as $name => [$key]) {
            $cases["$name, an operating account"] = [$key, self::OPERATING];
            $cases["$name, a balance account"] = [$key, self::BALANCE];
        }
        return $cases;
    }

    #[DataProvider('postingAccounts')]
    public function test_an_operating_or_balance_account_is_saved_as_before(string $key, int $account): void
    {
        $this->saveAccount($key, (string) $account);

        $this->assertSame((string) $account, self::stored($key), 'the account is saved');
        $this->assertSame('', self::fieldError($this->page()['html'], $key), 'and drawn without an error');
    }

    public function test_an_account_that_is_not_in_the_chart_is_refused_as_before(): void
    {
        $key = 'pos.tills.difference_account.1';
        $saved = $this->saveAccount($key, '59299');

        $this->assertSame(self::NOT_IN_CHART, self::fieldError($saved['html'], $key));
        $this->assertSame('', self::stored($key));
    }
}
