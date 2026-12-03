<?php
// tests/characterization/finans/AccountSearchPrefixTest.test.php
//
// The account lookup endpoint (finans/kassekladde_includes/accountSearch.php) against a real
// tenant: a one- or two-character debitor/kreditor term matches the start of kontonr and
// firmanavn, from three characters up the term matches anywhere in them as before, and finance
// searches are unchanged (SD-890).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261203 CL/MMR SD-890 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class AccountSearchPrefixTest extends CharacterizationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Synthetic accounts. Kreditors that start with "ew", one that only contains it, and the
        // characters LIKE treats as wildcards, which a term must match literally.
        foreach ([
            ['69990', 'EWII Bredbånd A/S'],
            ['69991', 'Ewald Rengøring ApS'],
            ['69992', 'Jensen EWII Service'],
            ['69993', 'Æblehaven ApS'],
            ['30500', 'Bredbånd Nord ApS'],
            ['30501', '5%-Rabat ApS'],
            ['30502', 'A_B Data ApS'],
            ['30503', 'AB Data ApS'],
        ] as [$kontonr, $firmanavn]) {
            self::$fx->creditor(['kontonr' => $kontonr, 'firmanavn' => $firmanavn]);
        }
        // A debitor that starts with "ew" must not reach a kreditor search, and 55 debitors that
        // start with "Ze" fill more than one page of 50.
        self::$fx->debtor(['kontonr' => '10001', 'firmanavn' => 'Ewers Auto ApS']);
        for ($n = 1; $n <= 55; $n++) {
            self::$fx->debtor(['kontonr' => (string)(20000 + $n), 'firmanavn' => sprintf('Zeta Kunde %02d', $n)]);
        }
        // A finance account whose number contains "08" without starting with it.
        self::rows(
            "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, saldo) VALUES (7108, 'SD-890 testkonto', 'D', $1, 0)",
            [self::$regnaar]
        );
    }

    /**
     * Ask the endpoint the way accountAutocomplete.js does.
     *
     * @param array<string,string|int> $query
     * @return array{results: list<array<string,mixed>>, pagination: array<string,mixed>}
     */
    private function search(array $query): array
    {
        $out = $this->runChildJson('run_account_search.php', [http_build_query($query), CharacterizationEnv::sessionId()]);
        $this->assertSame([], $out['warnings'], 'accountSearch.php raised warnings');
        $this->assertIsArray($out['response'], "accountSearch.php did not answer with JSON:\n" . $out['output']);
        return $out['response'];
    }

    /**
     * @param array{results: list<array<string,mixed>>} $response
     * @return list<string> the account numbers found, in the order the endpoint gave them
     */
    private static function kontonumre(array $response): array
    {
        return array_map(static fn(array $row): string => (string)$row['kontonr'], $response['results']);
    }

    public function test_two_characters_find_the_kreditors_whose_name_starts_with_them(): void
    {
        $response = $this->search(['search' => 'ew', 'type' => 'kreditor', 'count' => 1, 'page' => 1]);

        $this->assertSame(['69990', '69991'], self::kontonumre($response),
            'EWII and Ewald start with "ew"; "Jensen EWII Service" only contains it, and "Ewers Auto ApS" is a debitor');
        $this->assertSame('prefix', $response['pagination']['match']);
        $this->assertSame(3, $response['pagination']['minLength']);
        $this->assertSame(2, $response['pagination']['total']);
        $this->assertFalse($response['pagination']['hasMore']);
    }

    public function test_three_characters_still_find_the_name_anywhere(): void
    {
        $response = $this->search(['search' => 'ewi', 'type' => 'kreditor', 'count' => 1, 'page' => 1]);

        $this->assertSame(['69990', '69992'], self::kontonumre($response), 'from three characters "Jensen EWII Service" is found too');
        $this->assertArrayNotHasKey('match', $response['pagination'], 'a three-character search is not a prefix search');
        $this->assertArrayNotHasKey('minLength', $response['pagination']);
        $this->assertSame(2, $response['pagination']['total']);
    }

    public function test_a_short_term_matches_the_start_of_the_account_number(): void
    {
        $this->assertSame(['69990', '69991', '69992', '69993'],
            self::kontonumre($this->search(['search' => '69', 'type' => 'kreditor', 'page' => 1])));
        $this->assertSame([], self::kontonumre($this->search(['search' => '99', 'type' => 'kreditor', 'page' => 1])),
            '"99" is inside 69990-69993 but starts none of them');
    }

    public function test_a_short_term_does_not_match_inside_the_name(): void
    {
        $this->assertSame(['30500'], self::kontonumre($this->search(['search' => 'br', 'type' => 'kreditor', 'page' => 1])),
            'only "Bredbånd Nord ApS" starts with "br"; "EWII Bredbånd A/S" only contains it');
    }

    public function test_one_character_and_a_danish_letter_are_prefix_searches_too(): void
    {
        $response = $this->search(['search' => 'Æ', 'type' => 'kreditor', 'page' => 1]);
        $this->assertSame(['69993'], self::kontonumre($response));
        $this->assertSame('prefix', $response['pagination']['match']);

        $this->assertSame(['10001'], self::kontonumre($this->search(['search' => 'e', 'type' => 'debitor', 'page' => 1])),
            'only the debitor "Ewers Auto ApS" starts with "e"');
    }

    public function test_like_wildcards_in_a_short_term_are_matched_literally(): void
    {
        $this->assertSame(['30501'], self::kontonumre($this->search(['search' => '5%', 'type' => 'kreditor', 'page' => 1])),
            '"5%" must not match every account number that starts with 5');
        $this->assertSame(['30502'], self::kontonumre($this->search(['search' => 'a_', 'type' => 'kreditor', 'page' => 1])),
            '"a_" must not match "AB Data ApS"');
    }

    public function test_a_term_without_a_letter_or_digit_is_still_refused(): void
    {
        $response = $this->search(['search' => '-', 'type' => 'kreditor', 'count' => 1, 'page' => 1]);

        $this->assertSame([], $response['results']);
        $this->assertSame(3, $response['pagination']['minLength']);
        $this->assertNull($response['pagination']['total']);
        $this->assertArrayNotHasKey('match', $response['pagination'], 'a refused term is not a prefix search');
    }

    public function test_a_prefix_search_pages_in_account_number_order(): void
    {
        $first = $this->search(['search' => 'ze', 'type' => 'debitor', 'count' => 1, 'page' => 1]);
        $expected = array_map(static fn(int $n): string => (string)(20000 + $n), range(1, 55));

        $this->assertSame(array_slice($expected, 0, 50), self::kontonumre($first));
        $this->assertTrue($first['pagination']['hasMore']);
        $this->assertSame(55, $first['pagination']['total']);

        $second = $this->search(['search' => 'ze', 'type' => 'debitor', 'count' => 1, 'page' => 2]);
        $this->assertSame(array_slice($expected, 50), self::kontonumre($second));
        $this->assertFalse($second['pagination']['hasMore']);
        $this->assertSame('prefix', $second['pagination']['match']);
    }

    public function test_a_finance_search_still_matches_anywhere(): void
    {
        $response = $this->search(['search' => '08', 'type' => 'finance', 'count' => 1, 'page' => 1]);

        // No account number starts with "08", so a prefix search would find nothing.
        $this->assertContains('7108', self::kontonumre($response), 'a finance account containing "08" is found, as before');
        $this->assertArrayNotHasKey('match', $response['pagination'], 'finance searches are not prefix searches');
    }
}
