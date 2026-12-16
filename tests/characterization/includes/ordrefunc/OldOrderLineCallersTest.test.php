<?php
// tests/characterization/includes/ordrefunc/OldOrderLineCallersTest.test.php
//
// SST-1096: five older entry points call opret_ordrelinje() with 16 arguments (15 in
// api/pbs_tilmelding.php, which also left out the item id), while the function required 21.
// On PHP 8 each call stopped with an ArgumentCountError: the public card payment and PBS sign-up
// forms, the old shop import and the SOAP order line wrote no order line. The last five
// parameters now have defaults, and api/pbs_tilmelding.php passes the item id second.
//
// Two tests read the call sites and the function's parameter list; the others call
// opret_ordrelinje() with the argument lists copied from those call sites.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261216 CL/MMR SST-1096 Created.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class OldOrderLineCallersTest extends CharacterizationTestCase
{
    private const CALL_SITES = [
        'api/pbs_tilmelding.php',
        'api/kortbetaling.php',
        'rotary/pbs_tilmelding2.php',
        'api/hent_ordrer.php',
        'soapserver/addorderline.php',
    ];

    private static function repoFile(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 4) . '/' . $path);
    }

    /**
     * The arguments of every opret_ordrelinje( call in a PHP source, as trimmed source text.
     *
     * @return list<list<string>>
     */
    private static function callArguments(string $source): array
    {
        $tokens = token_get_all($source);
        $calls = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING || $tokens[$i][1] !== 'opret_ordrelinje') {
                continue;
            }
            $prev = $i - 1;
            while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                $prev--;
            }
            if ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_FUNCTION) {
                continue;
            }
            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if ($j >= $count || $tokens[$j] !== '(') {
                continue;
            }
            $depth = 0;
            $args = [];
            $current = '';
            for ($k = $j; $k < $count; $k++) {
                $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                if (in_array($text, ['(', '[', '{', '${'], true)) {
                    $depth++;
                    if ($depth === 1) {
                        continue;
                    }
                } elseif ($text === ')' || $text === ']' || $text === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $args[] = trim($current);
                        break;
                    }
                } elseif ($text === ',' && $depth === 1) {
                    $args[] = trim($current);
                    $current = '';
                    continue;
                }
                $current .= $text;
            }
            $calls[] = $args;
        }
        return $calls;
    }

    public function test_source_every_old_call_site_passes_enough_arguments(): void
    {
        $this->assertSame(1, preg_match('/function opret_ordrelinje\(([^)]*)\)/', self::repoFile('includes/ordrefunc.php'), $m));
        $params = array_map('trim', explode(',', $m[1]));
        $required = count(array_filter($params, static fn(string $p): bool => !str_contains($p, '=')));

        foreach (self::CALL_SITES as $file) {
            $calls = self::callArguments(self::repoFile($file));
            $this->assertNotSame([], $calls, "$file calls opret_ordrelinje()");
            foreach ($calls as $args) {
                $this->assertGreaterThanOrEqual(
                    $required,
                    count($args),
                    "$file passes " . count($args) . " arguments; opret_ordrelinje() requires $required"
                );
            }
        }
    }

    public function test_source_pbs_sign_up_passes_the_item_id_second(): void
    {
        $calls = self::callArguments(self::repoFile('api/pbs_tilmelding.php'));

        $this->assertCount(1, $calls);
        $this->assertSame('$vare_id', $calls[0][1], 'the item id is the second argument');
        $this->assertSame("\$r['varenr']", $calls[0][2], 'the item number is the third');
        $this->assertSame('1', $calls[0][3], 'the quantity is the fourth');
    }

    /** api/kortbetaling.php, rotary/pbs_tilmelding2.php and api/pbs_tilmelding.php: the paid item on the order. */
    public function test_the_card_payment_form_call_writes_the_line(): void
    {
        $item = self::$fx->item(['salgspris' => 200.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), []);

        $out = $this->runChildJson('run_order_line_old_callers.php', ['kortbetaling', $order['id'], $item['id'], '150', CharacterizationEnv::testDb()]);

        $this->assertArrayNotHasKey('error', $out, (string)($out['error'] ?? ''));
        $line = self::one('SELECT vare_id, varenr, antal, pris FROM ordrelinjer WHERE ordre_id = $1', [$order['id']]);
        $this->assertNotNull($line, 'one order line for the paid item');
        $this->assertSame($item['id'], (int)$line['vare_id']);
        $this->assertSame($item['varenr'], (string)$line['varenr']);
        $this->assertEqualsWithDelta(1.0, (float)$line['antal'], 0.0001);
        $this->assertEqualsWithDelta(150.0, (float)$line['pris'], 0.001, 'the amount paid, not the item price');
    }

    /** api/hent_ordrer.php: a shop order line that is not a set. */
    public function test_the_old_shop_import_call_writes_the_line(): void
    {
        $item = self::$fx->item(['salgspris' => 99.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), []);

        $out = $this->runChildJson('run_order_line_old_callers.php', ['hent_ordrer', $order['id'], $item['id'], '3', '80', '1', CharacterizationEnv::testDb()]);

        $this->assertArrayNotHasKey('error', $out, (string)($out['error'] ?? ''));
        $line = self::one('SELECT vare_id, antal, pris FROM ordrelinjer WHERE ordre_id = $1', [$order['id']]);
        $this->assertNotNull($line);
        $this->assertSame($item['id'], (int)$line['vare_id']);
        $this->assertEqualsWithDelta(3.0, (float)$line['antal'], 0.0001);
        $this->assertEqualsWithDelta(80.0, (float)$line['pris'], 0.001);
    }

    /** soapserver/addorderline.php: an order line sent by item number writes the line and answers its sum, a number, which the service reports as success. */
    public function test_the_soap_order_line_call_writes_the_line(): void
    {
        $item = self::$fx->item(['salgspris' => 45.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), []);

        $out = $this->runChildJson('run_order_line_old_callers.php', ['addorderline', (string)$order['id'], $item['varenr'], '2', 'Sendt via SOAP', '40', '1', CharacterizationEnv::testDb()]);

        $this->assertArrayNotHasKey('error', $out, (string)($out['error'] ?? ''));
        $this->assertIsNumeric($out['answer'], 'soapserver/addorderline.php answers 0 (success) only for a number');
        $this->assertEqualsWithDelta(80.0, (float)$out['answer'], 0.001, '2 x 40');
        $line = self::one('SELECT vare_id, antal, pris FROM ordrelinjer WHERE ordre_id = $1', [$order['id']]);
        $this->assertNotNull($line);
        $this->assertSame($item['id'], (int)$line['vare_id']);
        $this->assertEqualsWithDelta(2.0, (float)$line['antal'], 0.0001);
        $this->assertEqualsWithDelta(40.0, (float)$line['pris'], 0.001);
    }
}
