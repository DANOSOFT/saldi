<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// 20261002 MJ SST-814 Pins the short-search minimum on both sides of the account lookup.
//                  finans/kassekladde_includes/accountSearch.php searches adresser with
//                  ILIKE '%term%'; a trigram index cannot match fewer than three
//                  characters, so below that the query is a full table scan however the
//                  table is indexed. Review of PR #691 found the minimum was enforced only
//                  in two of the three JS callers, so a direct GET - or a future caller -
//                  got the unindexed scan back. The gate now lives in the endpoint, and
//                  this pins it there and in all three clients.
//
//                  The endpoint is a request script, not a function, so its gate is lifted
//                  out of the source and evaluated here rather than reimplemented: a
//                  restatement could pass while the real condition is wrong.
// 20261014 MJ SST-814 (CodeRabbit): pins that the two trigram indexes are built CONCURRENTLY
//                  with the invalid-index rebuild, so neither the write lock nor the
//                  skip-an-invalid-index-forever trap can come back unnoticed.
// 20261203 CL/MMR SD-890 A two-character debitor/kreditor term is no longer refused: it is a prefix search ('ew%'), which the trigram indexes serve.
//                 One character, and a term without a letter or digit at any length, are still refused, and the answer says why (refused).
//                 Pins the prefix decision, the reasons, the fence around the prefix page query and that accountAutocomplete.js sends short terms and shows why.
// 20261209 CL/MMR SD-890 (Codex round 5) The prefix search is PostgreSQL only; on MySQL two characters stay refused before any query, minimum 3.
final class AccountSearchShortTermGateTest extends TestCase
{
    private const ENDPOINT = __DIR__ . '/../../../finans/kassekladde_includes/accountSearch.php';

    /** @return array<string, string> the three callers that reach the endpoint */
    private static function clients(): array
    {
        return [
            'ordreAutocomplete.js' => __DIR__ . '/../../../javascript/ordreAutocomplete.js',
            'kreditorOrdreAutocomplete.js' => __DIR__ . '/../../../javascript/kreditorOrdreAutocomplete.js',
            'accountAutocomplete.js' => __DIR__ . '/../../../javascript/accountAutocomplete.js',
        ];
    }

    /**
     * Evaluates the endpoint's own gate conditions, lifted from the source.
     *
     * @param string $search The search term as it arrives from the request.
     * @param string $type   finance, debitor or kreditor.
     * @param int    $exact  The exact=1 flag.
     * @param string $dbType The installation's $db_type (includes/connect.php): postgresql, mysql or mysqli.
     * @return array{refused: bool, reason: string|null, prefix: bool} Whether the endpoint refuses the term
     *         without querying and the reason its answer gives, and whether it matches the term against the
     *         start of kontonr and firmanavn only (SD-890).
     */
    private function gate(string $search, string $type, int $exact = 0, string $dbType = 'postgresql'): array
    {
        $src = file_get_contents(self::ENDPOINT);
        self::assertNotFalse($src, 'could not read accountSearch.php');

        // The gate is three assignments feeding one branch; lift all of them so the test
        // evaluates the real conditions rather than a restatement of them.
        $block = '';
        foreach (array('$searchableType = ', '$searchLength = ', '$searchTooShort = ', '$searchIsPrefix = ', '$searchHasNoTrigram = ') as $name) {
            $at = strpos($src, $name);
            self::assertNotFalse($at, "the gate is missing $name");
            $semicolon = strpos($src, ';', $at);
            self::assertNotFalse($semicolon, "$name is unterminated");
            $block .= substr($src, $at, $semicolon - $at + 1) . "
";
        }

        // The reason the refusal's answer names, lifted the same way.
        $at = strpos($src, "'refused' => ");
        self::assertNotFalse($at, 'a refusal no longer says why');
        $reasonExpression = substr($src, $at + 13, strpos($src, ",\n", $at) - $at - 13);

        $minSearchLength = $this->endpointMinimum();
        $minPrefixLength = $this->endpointPrefixMinimum($dbType);
        eval($block);

        // The endpoint refuses when either condition holds - this mirrors its own branch.
        $refused = (bool)$searchTooShort || (bool)$searchHasNoTrigram;
        return array(
            'refused' => $refused,
            'reason' => $refused ? eval("return $reasonExpression;") : null,
            'prefix' => (bool)$searchIsPrefix,
        );
    }

    /**
     * @param string $search The search term as it arrives from the request.
     * @param string $type   finance, debitor or kreditor.
     * @param int    $exact  The exact=1 flag.
     * @return bool Whether the endpoint refuses the term without querying.
     */
    private function gateRefuses(string $search, string $type, int $exact = 0): bool
    {
        return $this->gate($search, $type, $exact)['refused'];
    }

    /** The minimum the endpoint enforces, read from its source. */
    private function endpointMinimum(): int
    {
        $src = file_get_contents(self::ENDPOINT);
        $at = strpos($src, '$minSearchLength = ');
        self::assertNotFalse($at, 'the minimum is gone from accountSearch.php');
        return (int)substr($src, $at + 19, 2);
    }

    /**
     * The shortest debitor/kreditor term the endpoint searches at all (SD-890). Its assignment is lifted
     * from the source and evaluated for the given database type, since the prefix search is PostgreSQL only.
     *
     * @param string $dbType The installation's $db_type (includes/connect.php): postgresql, mysql or mysqli.
     * @return int The minimum length.
     */
    private function endpointPrefixMinimum(string $dbType = 'postgresql'): int
    {
        $src = file_get_contents(self::ENDPOINT);
        $at = strpos($src, '$minPrefixLength = ');
        self::assertNotFalse($at, 'the prefix minimum is gone from accountSearch.php');
        $statement = substr($src, $at, strpos($src, ';', $at) - $at + 1);
        $db_type = $dbType;
        $minSearchLength = $this->endpointMinimum();
        $minPrefixLength = null;
        eval($statement);
        self::assertIsInt($minPrefixLength, 'the prefix minimum is not a number');
        return $minPrefixLength;
    }

    /** Three characters, matching what a trigram index can serve. */
    public function testEndpointMinimumIsThree(): void
    {
        self::assertSame(3, $this->endpointMinimum());
    }

    /**
     * SD-890 Two characters for a prefix search. One character ('s%') was about twice the slowest
     * three-character search on 200,000 rows (954 ms against 500 ms for 'sen'), two ('st') 299 ms.
     */
    public function testEndpointPrefixMinimumIsTwo(): void
    {
        self::assertSame(2, $this->endpointPrefixMinimum());
    }

    /**
     * SD-890 (Codex round 5) The prefix search is PostgreSQL only: its ILIKE and the bare OFFSET 0 fence are
     * not valid MySQL. On MySQL a two-character debitor/kreditor term stays refused before any query, as
     * before SD-890, and the answer's minimum (minPrefixLength) is three, so the popup asks for three.
     */
    public function testOnMysqlTwoCharactersAreStillRefusedBeforeAnyQuery(): void
    {
        foreach (array('mysql', 'mysqli') as $dbType) {
            self::assertSame(3, $this->endpointPrefixMinimum($dbType), "prefix minimum on $dbType");
            foreach (array('debitor', 'kreditor') as $type) {
                foreach (array('xe', 'ew', '69', 'x') as $term) {
                    $gate = $this->gate($term, $type, 0, $dbType);
                    self::assertTrue($gate['refused'], "'$term' ($type) on $dbType reaches the query");
                    self::assertSame('too_short', $gate['reason'], "'$term' ($type) on $dbType");
                    self::assertFalse($gate['prefix'], "'$term' ($type) on $dbType is a prefix search");
                }
                $gate = $this->gate('xe m', $type, 0, $dbType);
                self::assertFalse($gate['refused'], "'xe m' ($type) on $dbType is refused");
                self::assertFalse($gate['prefix'], "'xe m' ($type) on $dbType is a prefix search");
            }
        }
        $gate = $this->gate('xe', 'kreditor');
        self::assertFalse($gate['refused'], "'xe' (kreditor) on postgresql is refused");
        self::assertTrue($gate['prefix'], "'xe' (kreditor) on postgresql is not a prefix search");
    }

    /**
     * SD-890 A two-character term that searches adresser is a prefix search, not refused: 'ab%' gives
     * the trigram keys '  a' and ' ab', so the indexes serve it where '%ab%' would be a full scan.
     *
     * @param string $search The term.
     */
    #[DataProvider('shortAdresserTerms')]
    public function testShortAdresserTermsAreAPrefixSearch(string $search, string $type, int $exact = 0): void
    {
        self::assertSame(array('refused' => false, 'reason' => null, 'prefix' => true), $this->gate($search, $type, $exact),
            "'$search' on type=$type (exact=$exact) should be a prefix search");
    }

    /** @return array<string, array{0: string, 1: string, 2?: int}> */
    public static function shortAdresserTerms(): array
    {
        return [
            'two characters, debitor'  => ['ab', 'debitor'],
            'two digits, debitor'      => ['12', 'debitor'],
            'two characters, kreditor' => ['ew', 'kreditor'],
            // Two characters of Danish are two characters, not the four bytes they occupy.
            'two Danish letters'       => ['æø', 'debitor'],
            // exact=1 does not turn an adresser search into a substring search: only the finance
            // branch honours it, so a short debitor/kreditor term stays a prefix search.
            'short but exact, debitor' => ['ab', 'debitor', 1],
            'short but exact, kreditor' => ['ab', 'kreditor', 1],
            // A letter and a character that is not one: 'a-%' still gives keys ('  a', ' a ').
            'letter then punctuation'  => ['a-', 'debitor'],
        ];
    }

    /**
     * SD-890 One character that searches adresser is refused before any query runs, and the answer
     * says it is too short: its single trigram key ('  s') is in most rows.
     *
     * @param string $search The term.
     */
    #[DataProvider('oneCharacterAdresserTerms')]
    public function testOneCharacterAdresserTermsAreRefusedAsTooShort(string $search, string $type, int $exact = 0): void
    {
        self::assertSame(array('refused' => true, 'reason' => 'too_short', 'prefix' => false), $this->gate($search, $type, $exact),
            "'$search' on type=$type (exact=$exact) should be refused as too short");
    }

    /** @return array<string, array{0: string, 1: string, 2?: int}> */
    public static function oneCharacterAdresserTerms(): array
    {
        return [
            'one character, debitor'   => ['a', 'debitor'],
            'one digit, debitor'       => ['1', 'debitor'],
            'one character, kreditor'  => ['a', 'kreditor'],
            // One character of Danish is one character, not the two bytes it occupies.
            'one Danish letter'        => ['æ', 'kreditor'],
            // exact=1 does not exempt an adresser search: only the finance branch honours it.
            'one but exact, debitor'   => ['a', 'debitor', 1],
        ];
    }

    /**
     * A term without a letter or digit must be refused before any query runs, at any length, and
     * the answer says so (SD-890).
     *
     * @param string $search The term.
     */
    #[DataProvider('termsWithoutTrigram')]
    public function testTermsWithoutALetterOrDigitAreRefused(string $search, string $type): void
    {
        $gate = $this->gate($search, $type);
        self::assertTrue($gate['refused'], "'$search' on type=$type should be refused");
        self::assertSame('no_letter_or_digit', $gate['reason'], "'$search' on type=$type should be refused for having no letter or digit");
    }

    /** @return array<string, array{string, string}> */
    public static function termsWithoutTrigram(): array
    {
        return [
            // No letter or digit anywhere means pg_trgm extracts no key at all, so the
            // index can never serve the term. Measured at 142-179 ms on 200,000 rows.
            'only punctuation'         => ['---', 'debitor'],
            'punctuation with a space' => ['- -', 'debitor'],
            'only spaces'              => ['   ', 'kreditor'],
            // SD-890 The same holds at any length, and the reason wins over "too short": '-' needs a
            // letter or a digit, not a second character.
            'one dash'                 => ['-', 'debitor'],
            'two dashes'               => ['--', 'kreditor'],
            'a percent sign'           => ['%', 'kreditor'],
            'an underscore'            => ['_', 'kreditor'],
            'two percent signs'        => ['%%', 'debitor'],
        ];
    }

    /**
     * Everything else still reaches the query.
     *
     * @param string $search The term.
     */
    #[DataProvider('allowedTerms')]
    public function testAllowedSearchesReachTheQuery(string $search, string $type, int $exact): void
    {
        self::assertSame(array('refused' => false, 'reason' => null, 'prefix' => false), $this->gate($search, $type, $exact),
            "'$search' on type=$type (exact=$exact) should reach the query as before, not as a prefix search");
    }

    /** @return array<string, array{string, string, int}> */
    public static function allowedTerms(): array
    {
        return [
            'three characters'          => ['abc', 'debitor', 0],
            'four digits'               => ['1234', 'debitor', 0],
            'three Danish letters'      => ['æøå', 'debitor', 0],
            // An empty term is a browse, not a search: no ILIKE is built at all.
            'empty, debitor'            => ['', 'debitor', 0],
            // kontoplan is small and its account numbers are legitimately short.
            'one digit, finance'        => ['1', 'finance', 0],
            'two digits, finance'       => ['10', 'finance', 0],
            // exact=1 on finance IS an equality lookup on kontoplan.kontonr, and finance is
            // not gated anyway.
            'short but exact, finance'  => ['7', 'finance', 1],
            // These two are why the gate is not based on the term's shape. Measured on
            // 200,000 rows: 'a b' has no two-character alphanumeric run yet the index
            // serves it in 0.2 ms, while 'Han' has a full trigram and seq scans in 196 ms
            // because it matches every row. Selectivity decides the plan, not the shape,
            // so both are allowed through and only the provably useless cases are refused.
            'single letters and a space' => ['a b', 'debitor', 0],
            'one letter then punctuation' => ['a--', 'debitor', 0],
        ];
    }

    /**
     * The condition has to be wired to an early exit, not merely computed.
     *
     * Evaluating the expression alone would still pass if the branch it guards were
     * disabled, which is exactly the shape the reported bypass had: the knowledge was
     * present, the refusal was not. So this pins the order of the four landmarks -
     * condition, branch, exit, first query - in the source.
     */
    public function testTheGateExitsBeforeAnyQueryRuns(): void
    {
        $src = file_get_contents(self::ENDPOINT);
        self::assertNotFalse($src, 'could not read accountSearch.php');

        $condition = strpos($src, '$searchTooShort = ');
        self::assertNotFalse($condition, 'the gate condition is gone');

        $branch = strpos($src, 'if ($searchTooShort || $searchHasNoTrigram) {', $condition);
        self::assertNotFalse($branch,
            'the gate conditions are computed but the branch does not test both of them');

        $exit = strpos($src, 'exit;', $branch);
        self::assertNotFalse($exit, 'the gate branch does not exit');

        $firstQuery = strpos($src, 'db_select(');
        self::assertNotFalse($firstQuery, 'accountSearch.php no longer queries at all');

        self::assertLessThan($firstQuery, $exit,
            'the gate exits after a query has already run, which is what it exists to prevent');

        // The exit must be inside the branch, not somewhere past its closing brace.
        $closingBrace = strpos($src, "
}", $branch);
        self::assertNotFalse($closingBrace, 'the gate branch is unterminated');
        self::assertLessThan($closingBrace, $exit, 'the exit is outside the gate branch');
    }

    /**
     * The trigram index migration is Postgres-only, and has to decide that before it probes.
     * pg_extension does not exist on MySQL, so querying it there fails on every login -
     * reported by ZaynSaul on PR #691. gin_trgm_ops is Postgres syntax regardless, so a MySQL
     * tenant keeps the unindexed but correct ILIKE path.
     */
    public function testTheTrigramMigrationSkipsMysqlBeforeProbing(): void
    {
        $src = file_get_contents(__DIR__ . '/../../../includes/opdat_5.0.php');
        self::assertNotFalse($src, 'could not read includes/opdat_5.0.php');

        $guard = strpos($src, "\$trgmIndexMysql = in_array(\$db_type, ['mysql', 'mysqli'], true);");
        self::assertNotFalse($guard, 'the trigram index block no longer checks the database type');

        $probe = strpos($src, "SELECT 1 FROM pg_extension WHERE extname = 'pg_trgm'", $guard);
        self::assertNotFalse($probe, 'the pg_trgm probe is gone from the index block');
        self::assertLessThan($probe, $guard, 'the type check happens after the probe, so MySQL still runs it');

        // Short-circuit, not a nested if: the probe must not be evaluated at all on MySQL.
        self::assertStringContainsString(
            "if (!\$trgmIndexMysql && db_fetch_array(db_select(\"SELECT 1 FROM pg_extension",
            $src,
            'the probe is no longer short-circuited by the database-type check'
        );
    }


    /**
     * The two trigram indexes must be built without locking adresser against writes, and an
     * index an interrupted build left INVALID must be rebuilt rather than skipped forever.
     *
     * Both halves matter and neither is visible at runtime: a plain build takes a lock that
     * blocks every insert, update and delete on adresser until it finishes - measured on a
     * 600,000-row table, an UPDATE arriving during a plain build is still waiting after 300 ms,
     * while during a concurrent build it completes in 134 ms. And CREATE INDEX CONCURRENTLY
     * IF NOT EXISTS would match the invalid leftover of an interrupted build on every later
     * login and never rebuild it, leaving an index the planner ignores while writes still
     * maintain it - verified: the old statement answered "already exists, skipping" against
     * an index with indisvalid = false.
     *
     * This is the shape SST-808 and SST-818 settled on after the same review finding.
     */
    public function testTheTrigramIndexesAreBuiltWithoutBlockingWrites(): void
    {
        $block = $this->trigramIndexBlock();

        // One statement in a loop over both index names, so count statements, not indexes.
        self::assertSame(
            0,
            preg_match_all('/CREATE INDEX (?!CONCURRENTLY)/', $block),
            'a trigram index is built without CONCURRENTLY, so the build locks adresser against writes'
        );
        self::assertStringContainsString('CREATE INDEX CONCURRENTLY', $block, 'nothing builds the trigram indexes');
        foreach (['adresser_firmanavn_trgm_idx', 'adresser_kontonr_trgm_idx'] as $indexName) {
            self::assertStringContainsString($indexName, $block, "$indexName is no longer built here");
        }
        self::assertStringNotContainsString(
            'IF NOT EXISTS',
            $block,
            'IF NOT EXISTS matches an index left INVALID by an interrupted build and then skips the rebuild forever'
        );
        self::assertStringContainsString(
            'pg_index.indisvalid',
            $block,
            'nothing checks index validity, so an interrupted build is never recovered from'
        );
        // Read is not enough: validity has to decide both the drop and the rebuild, or an
        // invalid index is noticed and then left in place anyway.
        self::assertSame(
            2,
            preg_match_all('/\$trgmExisting\[.indisvalid.\] !== .t./', $block),
            'index validity is looked up but does not decide both the drop and the rebuild'
        );
        self::assertStringContainsString(
            'DROP INDEX CONCURRENTLY',
            $block,
            'an index left INVALID is never dropped, so it is never rebuilt'
        );
        // pg_try_advisory_lock, not pg_advisory_lock: waiting for the lock deadlocks against
        // CREATE INDEX CONCURRENTLY, which in turn waits for the waiting login's snapshot.
        self::assertStringContainsString(
            'pg_try_advisory_lock(hashtext(',
            $block,
            'two simultaneous logins can build the same index'
        );
        self::assertStringNotContainsString(
            'SELECT pg_advisory_lock(',
            $block,
            'waiting for the advisory lock deadlocks with CREATE INDEX CONCURRENTLY'
        );
    }

    /**
     * The trigram index block of includes/opdat_5.0.php, read from the source.
     *
     * @return string From the database-type guard to the brace closing its if.
     */
    private function trigramIndexBlock(): string
    {
        $src = file_get_contents(__DIR__ . '/../../../includes/opdat_5.0.php');
        self::assertNotFalse($src, 'could not read includes/opdat_5.0.php');

        $start = strpos($src, "\$trgmIndexMysql = in_array(");
        self::assertNotFalse($start, 'the trigram index block is gone');
        $end = strpos($src, "\n}", $start);
        self::assertNotFalse($end, 'the trigram index block is unterminated');

        return substr($src, $start, $end - $start);
    }

    /** Each client must carry the same minimum, so none sends a request the endpoint refuses. */
    #[DataProvider('clientFiles')]
    public function testEachClientCarriesTheSameMinimum(string $label, string $path): void
    {
        $src = file_get_contents($path);
        self::assertNotFalse($src, "could not read $label");
        self::assertMatchesRegularExpression(
            '/minAccountSearchLength:\s*' . $this->endpointMinimum() . '\b/',
            $src,
            "$label does not carry the endpoint's minimum"
        );
    }

    /** @return array<string, array{string, string}> */
    public static function clientFiles(): array
    {
        $out = [];
        foreach (self::clients() as $label => $path) {
            $out[$label] = [$label, $path];
        }
        return $out;
    }

    /**
     * Only the account field gained a minimum. The other field types query small tables and
     * listed their options when the field was focused empty; review of #691 caught that
     * sending them through the account minimum silently took that away.
     */
    public function testOnlyTheAccountFieldGainedAMinimum(): void
    {
        foreach (['ordreAutocomplete.js', 'kreditorOrdreAutocomplete.js'] as $label) {
            $src = file_get_contents(self::clients()[$label]);

            $helper = strpos($src, 'function minLengthFor(');
            self::assertNotFalse($helper, "$label lost its shared length helper");
            $body = substr($src, $helper, 900);

            self::assertStringContainsString("if (type === 'customer') return CONFIG.minAccountSearchLength;", $body,
                "$label no longer holds the account field to the endpoint's minimum");
            self::assertStringContainsString("if (type === 'item') return CONFIG.minSearchLength;", $body,
                "$label changed the item field's own pre-existing minimum");
            // Everything else: zero, so an empty focus still lists options as it did before.
            self::assertMatchesRegularExpression('/
\s*return 0;/', $body,
                "$label gates the remaining field types, which stops them listing on empty focus");
        }
    }

    /**
     * A response that arrives for a value the field no longer holds must not be painted.
     *
     * The race predates this ticket, but the new minimum made it persistent instead of
     * self-correcting: a value dropping below the minimum sends no further request, so
     * nothing arrives afterwards to replace a stale dropdown.
     */
    #[DataProvider('clientFiles')]
    public function testEachClientDropsStaleSearchResponses(string $label, string $path): void
    {
        $src = file_get_contents($path);
        self::assertNotFalse($src, "could not read $label");

        self::assertStringContainsString('let searchSeq = 0;', $src,
            "$label has no request token, so a slow response can paint stale rows");

        // Every request that paints the shared dropdown has to carry the token. Counting
        // guards against captures alone would miss a newly added handler that captures
        // nothing - which is how the first version of this guard shipped covering only the
        // account search while every other field type went unguarded.
        $fetches = substr_count($src, 'fetch(');
        $selfGuarded = substr_count($src, 'dataset.lookupKey === lookupKey');
        self::assertSame($fetches, substr_count($src, 'const seq = searchSeq;') + ($selfGuarded > 0 ? 1 : 0),
            "$label has a fetch that neither carries the sequence token nor guards itself; "
            . 'a response for an abandoned value can still paint the dropdown');

        $captures = substr_count($src, 'const seq = searchSeq;');
        $guards = substr_count($src, 'if (seq !== searchSeq) return;');
        $bumps = substr_count($src, 'searchSeq++;');
        $dispatches = substr_count($src, 'debounceTimer = setTimeout(');

        self::assertGreaterThan(0, $captures,
            "$label does not capture the token with the request");

        // Both arms of every guarded request: a stale failure must not close the dropdown
        // that a newer request has already filled, any more than a stale success may fill it.
        self::assertSame(2 * $captures, $guards,
            "$label leaves an arm of a search response unguarded ($guards guards for $captures requests, expected " . (2 * $captures) . ")");

        // Every debounced search entry point has to advance the token, or a keystroke it
        // handles leaves an older in-flight response free to land.
        // Every point that starts a search, and every point that abandons one - selecting an
        // account, or dismissing the dropdown - has to advance the token. A selection that
        // does not leaves an in-flight response free to reopen the dropdown it just closed.
        $selections = substr_count($src, 'selectionMade = true;');
        self::assertSame($dispatches + $selections, $bumps,
            "$label has $dispatches searches and $selections abandon points but only $bumps "
            . 'advance the token');

        // The token advances on input, before the request captures it - not after. These
        // files hold other, unrelated fetches, so this compares against the capture point
        // rather than the first fetch in the file.
        self::assertLessThan(strpos($src, 'const seq = searchSeq;'), strpos($src, 'searchSeq++;'),
            "$label advances the token only after dispatching, which leaves the race open");
    }

    /**
     * The two order-form clients gate every field type through one helper, so the account
     * field cannot be the only one left ungated - which is how the original defect arose.
     */
    public function testOrderFormClientsGateThroughOneHelper(): void
    {
        foreach (['ordreAutocomplete.js', 'kreditorOrdreAutocomplete.js'] as $label) {
            $src = file_get_contents(self::clients()[$label]);
            self::assertStringContainsString('function minLengthFor(', $src,
                "$label lost its shared length helper");
            self::assertStringContainsString('value.length < minLengthFor(input.autocompleteType)', $src,
                "$label no longer gates every type through the helper");
            self::assertStringNotContainsString("autocompleteType === 'item' && value.length", $src,
                "$label still gates only the item field, which is the original defect");
        }
    }

    /**
     * SD-890 Below the minimum the pattern is anchored at the start ('ew%'); from the minimum up it
     * matches anywhere, as before ('%ewi%'). Lifted from the source and evaluated.
     */
    public function testThePrefixPatternIsAnchoredAtTheStart(): void
    {
        $src = file_get_contents(self::ENDPOINT);
        self::assertNotFalse($src, 'could not read accountSearch.php');
        $at = strpos($src, '$search_pattern = ');
        self::assertNotFalse($at, 'the debitor/kreditor pattern is gone');
        $statement = substr($src, $at, strpos($src, ';', $at) - $at + 1);

        $search_like = 'ew';
        $searchIsPrefix = true;
        eval($statement);
        self::assertSame('ew%', $search_pattern, 'a short term matches only the start');

        $search_like = 'ewi';
        $searchIsPrefix = false;
        eval($statement);
        self::assertSame('%ewi%', $search_pattern, 'from the minimum up the term matches anywhere, as before');

        // Both adresser branches search kontonr and firmanavn with that pattern.
        self::assertSame(2, substr_count($src, "\$baseWhere .= \" AND (kontonr ILIKE '\$search_pattern' OR firmanavn ILIKE '\$search_pattern')\";"),
            'the debitor and kreditor branches no longer both search with $search_pattern');
    }

    /**
     * SD-890 A prefix search reads its matches behind an OFFSET 0 fence and sorts them after.
     *
     * Without the fence the planner walks the (kontonr, art) index in kontonr order and filters
     * row by row. A kontonr prefix's matches sit together far down that index ('50' finds
     * 50000-50999), so the walk read 140,000 rows first: 0.4-0.55 s on 200,000 rows, against
     * 4-5 ms through the trigram indexes. The function is lifted from the source and evaluated.
     */
    public function testThePrefixPageQueryReadsItsMatchesBehindAFence(): void
    {
        $src = file_get_contents(self::ENDPOINT);
        self::assertNotFalse($src, 'could not read accountSearch.php');
        $start = strpos($src, 'function accountSearchPrefixPage(');
        self::assertNotFalse($start, 'the prefix page query is gone');
        $end = strpos($src, "\n}\n", $start);
        self::assertNotFalse($end, 'the prefix page query is unterminated');
        if (!function_exists('accountSearchPrefixPage')) {
            eval(substr($src, $start, $end - $start + 2));
        }

        $sql = preg_replace('/\s+/', ' ', accountSearchPrefixPage("art = 'K' AND (kontonr ILIKE 'ew%' OR firmanavn ILIKE 'ew%')", 51, 50));
        self::assertSame(
            "SELECT id, kontonr, firmanavn, kontakt FROM (SELECT id, kontonr, firmanavn, kontakt FROM adresser"
            . " WHERE art = 'K' AND (kontonr ILIKE 'ew%' OR firmanavn ILIKE 'ew%') OFFSET 0) AS prefix_matches"
            . " ORDER BY kontonr LIMIT 51 OFFSET 50",
            $sql
        );

        // Both adresser branches use it, and only for a prefix search.
        self::assertSame(2, substr_count($src, "    if (\$searchIsPrefix) {\n        \$qtxt = accountSearchPrefixPage(\$baseWhere, \$fetchLimit, \$offset);\n    }"),
            'the debitor and kreditor branches no longer both read a prefix search behind the fence');
    }

    /**
     * SD-890 The answer to a prefix search says so, with the minimum, so the lookup can tell the
     * user why a name that merely contains the term is missing.
     */
    public function testAPrefixAnswerSaysItOnlyMatchedTheStart(): void
    {
        $src = file_get_contents(self::ENDPOINT);
        self::assertNotFalse($src, 'could not read accountSearch.php');
        self::assertStringContainsString(
            "if (\$searchIsPrefix) {\n    \$response['pagination']['match'] = 'prefix';\n    \$response['pagination']['minLength'] = \$minSearchLength;\n}",
            $src,
            'a prefix answer no longer carries pagination.match and pagination.minLength'
        );
    }

    /**
     * SD-890 accountAutocomplete.js sends a one- or two-character debitor/kreditor term instead of
     * showing nothing, and shows why under the header of both the results and the no-results popup:
     * a prefix answer, or a refusal for one character or for a term without a letter or digit.
     * The order forms keep their own three-character minimum (testOnlyTheAccountFieldGainedAMinimum).
     */
    public function testTheJournalLookupSendsShortTermsAndSaysWhy(): void
    {
        $src = file_get_contents(self::clients()['accountAutocomplete.js']);
        self::assertNotFalse($src, 'could not read accountAutocomplete.js');
        self::assertStringNotContainsString('searchValue.length < CONFIG.minAccountSearchLength', $src,
            'accountAutocomplete.js still keeps a short debitor/kreditor term from the server');
        self::assertMatchesRegularExpression('/minPrefixSearchLength:\s*' . $this->endpointPrefixMinimum() . '\b/', $src,
            "accountAutocomplete.js does not carry the endpoint's prefix minimum");
        foreach (["pagination.match === 'prefix'", "pagination.refused === 'too_short'", "pagination.refused === 'no_letter_or_digit'"] as $answer) {
            self::assertStringContainsString($answer, $src, "the hint no longer explains the answer $answer");
        }
        self::assertStringContainsString("'</div>' + renderSearchHint(pagination, trans) + noResultHtml;", $src,
            'the no-results popup (also the one with recent postings) no longer shows the hint under its header');
        self::assertStringContainsString("html += '</div>';\n        html += renderSearchHint(pagination, trans);", $src,
            'the results popup no longer shows the hint under its header');
    }
}
