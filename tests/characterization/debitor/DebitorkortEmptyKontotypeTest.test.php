<?php
// tests/characterization/debitor/DebitorkortEmptyKontotypeTest.test.php
//
// A customer card (debitor/debitorkort.php) whose adresser.kontotype is empty.
//
// kontotype was added by includes/opdat_2.0.php without a value, and the webshop
// and API paths still create customers without one. The card gives such a
// customer the type Erhverv the first time it is opened, and reloads. Until
// SD-910 it did so only for a customer without contact persons, so a customer
// with contacts kept the empty type and the card hid the contact list, its Ny
// button, Hjemmeside and EAN-nr.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/SS SD-910 Created.
// 20261215 CL/SS SD-910 The reload keeps the way back to the order.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class DebitorkortEmptyKontotypeTest extends CharacterizationTestCase
{
    private const PAGE = 'debitor/debitorkort.php';
    private const CONTACT = 'Kontakt SD-910 Ærø';

    /** @var list<int> adresser.id of the customers a test made */
    private array $customers = [];

    protected function tearDown(): void
    {
        foreach ($this->customers as $id) {
            self::rows('DELETE FROM ansatte WHERE konto_id = $1', [$id]);
            self::rows('DELETE FROM adresser WHERE id = $1', [$id]);
        }
        $this->customers = [];
    }

    /** A customer with the given kontotype, and one contact person when $contact is true. */
    private function customer(?string $kontotype, bool $contact): int
    {
        $id = self::$fx->debtor()['id'];
        $this->customers[] = $id;
        self::rows('UPDATE adresser SET kontotype = $1 WHERE id = $2', [$kontotype, $id]);
        if ($contact) {
            self::rows("INSERT INTO ansatte (konto_id, navn, posnr, lukket) VALUES ($1, $2, 1, '')", [$id, self::CONTACT]);
        }
        return $id;
    }

    /** @return array{html:string, alerts:list<string>, warnings:list<string>, posted:list<string>} */
    private function open(int $id, string $extraQuery = ''): array
    {
        $query = 'id=' . $id . ($extraQuery === '' ? '' : '&' . $extraQuery);
        return $this->runChildJson('run_account_card_page.php', [self::PAGE, $query, '', CharacterizationEnv::sessionId()]);
    }

    private static function kontotype(int $id): ?string
    {
        return self::one('SELECT kontotype FROM adresser WHERE id = $1', [$id])['kontotype'];
    }

    /** @return array<string, array{0:?string}> */
    public static function emptyTypes(): array
    {
        return ['NULL' => [null], 'empty string' => ['']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emptyTypes')]
    public function test_a_customer_with_contacts_and_no_type_becomes_erhverv_and_the_card_lists_the_contacts(?string $empty): void
    {
        $id = $this->customer($empty, true);

        $first = $this->open($id);
        $this->assertSame('erhverv', self::kontotype($id), 'the first view gives the customer the type Erhverv');
        $this->assertStringContainsString("http-equiv='refresh'", $first['html'], 'and reloads the card');

        $card = $this->open($id)['html'];
        $this->assertStringContainsString(htmlentities(self::CONTACT, ENT_COMPAT, 'UTF-8'), $card, 'the card lists the contact person');
        $this->assertStringContainsString("ansatte.php?returside=", $card, 'the card offers Ny for a contact');
        $this->assertStringContainsString("name='web'", $card, 'the card shows Hjemmeside');
        $this->assertStringContainsString("name='ean'", $card, 'the card shows EAN-nr.');
    }

    public function test_a_customer_with_contacts_and_no_type_opened_as_privat_still_becomes_erhverv(): void
    {
        // A customer with contacts can't be private: Gem refuses the change, and a saved private card with contacts is
        // turned into Erhverv the same way.
        $id = $this->customer('', true);

        $this->open($id, 'privat=privat');

        $this->assertSame('erhverv', self::kontotype($id));
    }

    public function test_the_reload_keeps_the_way_back_to_the_order(): void
    {
        $id = $this->customer('', true);

        $html = $this->open($id, 'returside=ordre.php&ordre_id=4711&fokus=kontonr')['html'];

        $this->assertMatchesRegularExpression("/http-equiv='refresh' content='0;url=([^']*)'/", $html);
        preg_match("/http-equiv='refresh' content='0;url=([^']*)'/", $html, $m);
        parse_str((string) parse_url($m[1], PHP_URL_QUERY), $query);
        $this->assertSame(
            ['id' => (string) $id, 'returside' => 'ordre.php', 'ordre_id' => '4711', 'fokus' => 'kontonr'],
            $query,
            'the reloaded card still goes back to the order'
        );
    }

    public function test_the_reload_without_a_way_back_sends_only_the_id(): void
    {
        $id = $this->customer('', true);

        $html = $this->open($id)['html'];

        $this->assertStringContainsString("content='0;url=debitorkort.php?id=$id'", $html, 'Tilbage falls back to debitor.php as before');
    }

    public function test_a_customer_without_contacts_and_no_type_becomes_erhverv_as_before(): void
    {
        $id = $this->customer(null, false);

        $this->open($id);

        $this->assertSame('erhverv', self::kontotype($id));
    }

    public function test_a_customer_with_a_type_keeps_it(): void
    {
        $privat = $this->customer('privat', false);
        $erhverv = $this->customer('erhverv', true);

        $privatCard = $this->open($privat)['html'];
        $erhvervCard = $this->open($erhverv)['html'];

        $this->assertSame('privat', self::kontotype($privat));
        $this->assertSame('erhverv', self::kontotype($erhverv));
        $this->assertStringNotContainsString("http-equiv='refresh'", $privatCard, 'a private card is not reloaded');
        $this->assertStringNotContainsString("http-equiv='refresh'", $erhvervCard, 'a business card is not reloaded');
        $this->assertStringContainsString(htmlentities(self::CONTACT, ENT_COMPAT, 'UTF-8'), $erhvervCard);
    }
}
