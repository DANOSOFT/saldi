<?php
// tests/characterization/finans/KassekladdeLookupSqlTest.test.php
//
// The debitor and kreditor lookups and "Åbne poster" in the cash journal
// (finans/kassekladde_includes/debitorLookup.php, creditorLookup.php and
// openpost_inc.php) put the URL's sort, the search text and a posted postId
// straight into their SQL (SST-1044).
//
// Pins: a search text cannot change the lookup's query, and a name with an
// apostrophe is found; only the list's own columns sort it, anything else
// reopens the journal; "Åbne poster" reads a posted postId only when it is a whole
// number of a line in the same journal, and its column headings reopen it for
// the same journal row, sorted by that column (Navn by the account's name).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/SZ Created for SST-1044.
// 20261215 CL/SZ The Åbne poster column links (funktion=openpost, after MB-158 #1212), and the address values it shows and links.
//                The form posts another amount than the stored line, so a page that ignores every postId fails the valid case (CodeRabbit).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class KassekladdeLookupSqlTest extends CharacterizationTestCase
{
    /** @var array{id:int, kontonr:string} */
    private static array $obrienA;
    /** @var array{id:int, kontonr:string} */
    private static array $obrienB;
    /** @var array{id:int, kontonr:string} */
    private static array $creditor;
    private static int $kladdeId;
    private static int $ownLineId;
    private static int $foreignLineId;
    private string $lastHtml = '';
    /** An amount the postId tests post for the line, other than the stored 200,00. */
    private const OTHER_AMOUNT = '300,00';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // finans/kassekladde.php adds the line VAT columns on its first load (ensure_cash_vat_columns()).
        self::rows('ALTER TABLE kassekladde ADD COLUMN IF NOT EXISTS debetvat varchar');
        self::rows('ALTER TABLE kassekladde ADD COLUMN IF NOT EXISTS kreditvat varchar');

        // By name "... O'Brien A" comes first, by account number "... O'Brien B" does
        self::$obrienA = self::$fx->debtor(['kontonr' => '1044902', 'firmanavn' => Fixtures::TAG . " SST1044 O'Brien A"]);
        self::$obrienB = self::$fx->debtor(['kontonr' => '1044901', 'firmanavn' => Fixtures::TAG . " SST1044 O'Brien B"]);
        self::$creditor = self::$fx->creditor(['kontonr' => '1044903', 'firmanavn' => Fixtures::TAG . ' SST1044 Kreditor']);

        [$debet, $kredit] = self::$fx->plainAccounts(2);
        self::$kladdeId = self::$fx->kladde([['amount' => 200, 'debet' => $debet, 'kredit' => $kredit, 'tekst' => 'SST1044 own']]);
        $other = self::$fx->kladde([['amount' => 777, 'debet' => $debet, 'kredit' => $kredit, 'tekst' => 'SST1044 foreign']]);
        // An open journal is '-' (the fixture's '' makes the page take a form post for a browser refresh)
        self::rows("UPDATE kladdeliste SET bogfort = '-' WHERE id = $1", [self::$kladdeId]);
        self::$ownLineId = (int)self::one('SELECT id FROM kassekladde WHERE kladde_id = $1', [self::$kladdeId])['id'];
        self::$foreignLineId = (int)self::one('SELECT id FROM kassekladde WHERE kladde_id = $1', [$other])['id'];
        // An open invoice of the line's amount, so "Åbne poster" has a post to list
        self::$fx->openPost(self::$obrienA, 200, 0, 'SST1044-1');
        // A second one on the other O'Brien: by name SST1044-1 comes first, by account number SST1044-2 does
        self::$fx->openPost(self::$obrienB, 200, 0, 'SST1044-2');
    }

    /** Request finans/kassekladde.php like the browser; $post makes it a form POST. Returns the HTML. */
    private function journalPage(string $query, ?string $post = null): string
    {
        $htmlFile = (string)tempnam(sys_get_temp_dir(), 'chartest-kassekladde-');
        try {
            $args = [$query, CharacterizationEnv::sessionId(), $htmlFile];
            if ($post !== null) {
                $args[] = $post;
            }
            $res = self::runChild('run_kassekladde_page.php', $args);
            $this->assertSame(0, $res['exit'], $res['stderr'] . $res['stdout']);
            return (string)file_get_contents($htmlFile);
        } finally {
            @unlink($htmlFile);
        }
    }

    /**
     * The account numbers a debitor or kreditor lookup lists, in the order shown.
     * Each row links back to the journal with the account in the field the lookup was opened for (kredit here).
     *
     * @return list<string>
     */
    private function lookup(string $function, string $sort, string $find): array
    {
        $html = $this->journalPage(http_build_query([
            'kladde_id' => self::$kladdeId, 'x' => 1, 'fokus' => 'kred1',
            'funktion' => $function, 'sort' => $sort, 'find' => $find,
        ]));
        $this->assertStringContainsString($function === 'debitorLookup' ? 'Debitorliste' : 'Kreditorliste', $html, 'the lookup opened');
        preg_match_all('/kredit=(10449\d\d)&/', $html, $m);
        return array_values(array_unique($m[1]));
    }

    public function testASearchTextCannotWidenTheDebitorLookup(): void
    {
        $this->assertSame([], $this->lookup('debitorLookup', 'firmanavn', "zzz' or kontonr<>'"), 'no account is named like that text');
    }

    public function testASearchTextCannotWidenTheKreditorLookup(): void
    {
        $this->assertSame([], $this->lookup('creditorLookup', 'firmanavn', "zzz' or kontonr<>'"), 'no account is named like that text');
    }

    public function testANameWithAnApostropheIsFound(): void
    {
        $this->assertSame(
            [self::$obrienA['kontonr'], self::$obrienB['kontonr']],
            $this->lookup('debitorLookup', 'firmanavn', "SST1044 O'Brien"),
            'both debitors named O\'Brien, by name'
        );
    }

    /** @return array<string, array{0:string}> */
    public static function lookupFunctions(): array
    {
        return ['debitor' => ['debitorLookup'], 'kreditor' => ['creditorLookup']];
    }

    /** Since MB-158 (#1212) kassekladde.php only opens a lookup for one of its own column names. */
    #[DataProvider('lookupFunctions')]
    public function testAnUnknownSortShowsTheJournal(string $function): void
    {
        $html = $this->journalPage(http_build_query([
            'kladde_id' => self::$kladdeId, 'x' => 1, 'fokus' => 'kred1',
            'funktion' => $function, 'sort' => 'kontonr asc', 'find' => 'SST1044',
        ]));
        $this->assertStringNotContainsString($function === 'debitorLookup' ? 'Debitorliste' : 'Kreditorliste', $html, 'the lookup is not opened');
        $this->assertStringContainsString('kassekladde.php?kladde_id=' . self::$kladdeId, $html, 'the journal is reopened as stored');
    }

    /** @return array<string, array{0:string}> */
    public static function lookupColumns(): array
    {
        $cols = array();
        foreach (array('kontonr', 'firmanavn', 'addr1', 'addr2', 'postnr', 'bynavn', 'kontakt', 'tlf') as $col) {
            $cols[$col] = array($col);
        }
        return $cols;
    }

    #[DataProvider('lookupColumns')]
    public function testEveryColumnHeadingSortsTheLookups(string $column): void
    {
        $this->assertCount(2, $this->lookup('debitorLookup', $column, "O'Brien"), "the debitor lookup sorted by $column");
        $this->assertSame([self::$creditor['kontonr']], $this->lookup('creditorLookup', $column, 'SST1044'), "the kreditor lookup sorted by $column");
    }

    /**
     * The amount "Åbne poster" shows for the line it was opened for, after an Opslag on the line's Fakturanr.
     * with a ticked post and $postId posted, as the page's own form sends it.
     * The list is filtered by the posted amount, so the listing tests post the stored 200,00; the postId tests post
     * OTHER_AMOUNT instead: 200,00 then means the line was read through postId, OTHER_AMOUNT that postId was ignored.
     */
    private function openPostAmount(string $postId, string $sort = '', string $faktura = '', string $postedAmount = '200,00'): string
    {
        $line = self::one('SELECT * FROM kassekladde WHERE id = $1', [self::$ownLineId]);
        $post = http_build_query([
            'kladde_id' => self::$kladdeId, 'fokus' => 'fakt1', 'lookup' => 'Opslag', 'antal_ex' => 1, 'antal_ny' => 1,
            'tidspkt' => (string)self::one('SELECT tidspkt FROM kladdeliste WHERE id = $1', [self::$kladdeId])['tidspkt'],
            'id' => [1 => self::$ownLineId], 'bila1' => $line['bilag'], 'dato1' => date('d-m-Y', strtotime($line['transdate'])),
            'besk1' => $line['beskrivelse'], 'd_ty1' => 'F', 'debe1' => $line['debet'], 'k_ty1' => 'F', 'kred1' => $line['kredit'],
            'belo1' => $postedAmount, 'fakt1' => $faktura,
            'alignThis' => [0 => 'on'], 'postId' => $postId,
        ]);
        $html = $this->lastHtml = $this->journalPage('kladde_id=' . self::$kladdeId . ($sort !== '' ? '&sort=' . urlencode($sort) : ''), $post);
        $this->assertStringContainsString('Åbne poster', $html, 'Åbne poster opened');
        $this->assertSame(1, preg_match("/<td style = 'text-align:right'><b>([^<]*)<\/b>/", $html, $m), 'the line row is shown');
        return $m[1];
    }

    public function testAPostIdOfThisJournalIsRead(): void
    {
        $this->assertSame('200,00', $this->openPostAmount((string)self::$ownLineId, '', '', self::OTHER_AMOUNT), 'the stored line, read through postId');
    }

    /** @return array<string, array{0:string}> */
    public static function ignoredPostIds(): array
    {
        return [
            'text after a number' => ['12abc'],
            'an injected condition' => ['1 or 1=1'],
            'a negative number' => ['-3'],
            'empty' => [''],
        ];
    }

    #[DataProvider('ignoredPostIds')]
    public function testAPostIdThatIsNotAWholeNumberIsIgnored(string $postId): void
    {
        $this->assertSame(self::OTHER_AMOUNT, $this->openPostAmount($postId, '', '', self::OTHER_AMOUNT), 'postId is not used: the posted amount stays');
    }

    public function testAPostIdOfAnotherJournalIsIgnored(): void
    {
        $this->assertSame(self::OTHER_AMOUNT, $this->openPostAmount((string)self::$foreignLineId, '', '', self::OTHER_AMOUNT), 'not the 777,00 of the other journal\'s line');
    }

    /** @return array<string, array{0:string}> */
    public static function openPostSorts(): array
    {
        return [
            'an unknown column' => ['nonsense'],
            'Kontonr.' => ['konto_nr'],
            'Navn' => ['firmanavn'],
            'Fakturanr.' => ['faktnr'],
            'Dato' => ['transdate'],
            'Beløb' => ['amount'],
        ];
    }

    #[DataProvider('openPostSorts')]
    public function testAnyOpenPostSortListsTheOpenPost(string $sort): void
    {
        $this->openPostAmount((string)self::$ownLineId, $sort);
        $this->assertStringContainsString('SST1044-1', $this->lastHtml, "the open post of 200,00 is listed when sorted by $sort");
    }

    /**
     * Follow one of the Åbne poster column headings, as the browser does after an Opslag on the line's Fakturanr.
     * Returns the page the link opens.
     */
    private function followOpenPostHeading(string $sort, string $faktura = ''): string
    {
        $this->openPostAmount((string)self::$ownLineId, '', $faktura);
        $found = preg_match("/href='\\.\\.\/finans\/kassekladde\.php\?(sort=" . preg_quote($sort, '/') . "&[^']*)'/", $this->lastHtml, $m);
        $this->assertSame(1, $found, "the $sort heading links back to the journal");
        $query = html_entity_decode($m[1], ENT_QUOTES); // the href is HTML-escaped, as the browser reads it
        $this->assertStringContainsString('&x=1&', $query, 'the link carries the journal row the list was opened for');
        return $this->journalPage($query);
    }

    /** The invoice numbers of the two test posts, in the order the list shows them. */
    private static function postOrder(string $html): array
    {
        // Each listed post carries its invoice number in data-invoice (a URL elsewhere on the page may contain it too)
        preg_match_all("/data-invoice = '(SST1044-[12])'/", $html, $m);
        return array_values(array_unique($m[1]));
    }

    public function testTheNavnHeadingSortsTheOpenPostsByAccountName(): void
    {
        $html = $this->followOpenPostHeading('firmanavn');
        $this->assertStringContainsString('Åbne poster', $html, 'the heading reopens Åbne poster');
        $this->assertSame(['SST1044-1', 'SST1044-2'], self::postOrder($html), "O'Brien A before O'Brien B");
    }

    public function testTheKontonrHeadingSortsTheOpenPostsByAccountNumber(): void
    {
        $html = $this->followOpenPostHeading('konto_nr');
        $this->assertStringContainsString('Åbne poster', $html, 'the heading reopens Åbne poster');
        $this->assertSame(['SST1044-2', 'SST1044-1'], self::postOrder($html), "account 1044901 before 1044902");
    }

    public function testAHeadingKeepsTheLinesInvoiceNumbers(): void
    {
        // A line with two invoice numbers (from Indsæt) lists both posts, also after a heading is clicked
        $html = $this->followOpenPostHeading('firmanavn', 'SST1044-1;SST1044-2');
        $this->assertSame(['SST1044-1', 'SST1044-2'], self::postOrder($html), 'both invoices of the line, by name');
    }

    /** Åbne poster opened from the address (a column link), for a line of 200,00 on two finance accounts. */
    private function openPostFromAddress(array $extra): string
    {
        return $this->journalPage(http_build_query($extra + [
            'kladde_id' => self::$kladdeId, 'x' => 1, 'fokus' => 'fakt1', 'funktion' => 'openpost', 'sort' => 'konto_nr',
            'id' => self::$ownLineId, 'd_type' => 'F', 'k_type' => 'F', 'belob' => '200,00',
        ]));
    }

    public function testTheLineValuesFromTheAddressAreShownAsText(): void
    {
        $html = $this->openPostFromAddress(['beskrivelse' => '<b>SST1044 probe</b>', 'dato' => '<i>1</i>']);
        $this->assertStringContainsString('Åbne poster', $html, 'the list opened from the address');
        $this->assertStringNotContainsString('<b>SST1044 probe</b>', $html, 'the description is not markup');
        $this->assertStringContainsString('&lt;b&gt;SST1044 probe&lt;/b&gt;', $html, 'the description is shown as text');
        $this->assertStringNotContainsString('<i>1</i>', $html, 'the date is not markup');
    }

    public function testTheLinksFromTheAddressStayInsideTheirHref(): void
    {
        $html = $this->openPostFromAddress(['find' => "f'x", 'fokus' => "fakt1'x"]);
        $this->assertStringContainsString('Åbne poster', $html, 'the list opened from the address');
        $this->assertNotEmpty(self::postOrder($html), 'the open posts of 200,00 are listed with their links');
        $this->assertStringNotContainsString("fokus=fakt1'x", $html, 'a quote in the address cannot end an href');
        $this->assertStringNotContainsString("find=f'x", $html, 'the search text is not put into a link as typed');
    }

    public function testAnOpenPostLinkWithAnUnknownSortShowsTheJournal(): void
    {
        $html = $this->journalPage(http_build_query([
            'kladde_id' => self::$kladdeId, 'x' => 1, 'fokus' => 'fakt1', 'funktion' => 'openpost', 'sort' => 'konto_nr desc',
        ]));
        $this->assertStringNotContainsString('Åbne poster', $html, 'the list is not opened');
        $this->assertStringContainsString('kassekladde.php?kladde_id=' . self::$kladdeId, $html, 'the journal is reopened as stored');
    }
}
