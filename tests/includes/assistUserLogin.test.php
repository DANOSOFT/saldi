<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../assist/identity.php';

/**
 * MB-157: which `online` rows Assist accepts as a SALDI user login (assist/identity.php, assistUserLogin()).
 *
 * index/login.php writes the user's own rights into online.rettigheder and a real regnskabsaar. Mit salg, Mine labels,
 * lager/labelprint.php and booking write a customer row with the placeholder rights '0' and regnskabsaar 0, and
 * labelprint mints that row from a client cookie. Such a row names a user it never logged in as, so Assist must
 * refuse it before it reads that user's rights from brugere.
 */
final class assistUserLogin extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function rows(): array
    {
        return [
            'user login with kassekladde' => [['rettigheder' => '0010000000000', 'regnskabsaar' => '3'], true],
            'user login with reports only' => [['rettigheder' => '0000100000000', 'regnskabsaar' => '1'], true],
            'user login before a year is chosen (NULL year)' => [['rettigheder' => '0010000000000', 'regnskabsaar' => null], true],
            'labelprint cookie row' => [['rettigheder' => '0', 'regnskabsaar' => '0'], false],
            'shop row with full rights string but year 0' => [['rettigheder' => '1111111111111', 'regnskabsaar' => '0'], false],
            'shop row as integers' => [['rettigheder' => '0', 'regnskabsaar' => 0], false],
            'empty rights' => [['rettigheder' => '', 'regnskabsaar' => '2'], false],
            'missing rights' => [['regnskabsaar' => '2'], false],
            'rights without an Assist module' => [['rettigheder' => '1000000000000', 'regnskabsaar' => '2'], false],
            'non-digit rights' => [['rettigheder' => 'on,on,on', 'regnskabsaar' => '2'], false],
        ];
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('rows')]
    public function test_only_a_user_login_row_is_admitted(array $row, bool $admitted): void
    {
        self::assertSame($admitted, assistUserLogin($row));
    }

    public function test_identity_refuses_a_placeholder_row_before_it_reads_brugere(): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../assist/identity.php');
        $check = strpos($source, 'if (!assistUserLogin($login))');
        $lookup = strpos($source, 'FROM brugere b WHERE brugernavn=?');
        self::assertNotFalse($check, 'assistIdentity() must call assistUserLogin()');
        self::assertNotFalse($lookup);
        self::assertLessThan($lookup, $check, 'the session row is checked before the user\'s rights are read');
    }
}
