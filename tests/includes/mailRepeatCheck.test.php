<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/formFuncIncludes/mailRepeatCheck.php';

/**
 * The 30-second repeat-send check of send_mails() (MB-250). It kept the last mail in temp/<db>/mailchk.php as PHP
 * source and included that file on the next send, so a subject with a quote in it ran as PHP code. The check is now
 * kept as data in mailchk.json (a hash of the mail and the time); an old mailchk.php is deleted without being included.
 *
 * History:
 * 20261217 CL/SZ MB-250: created.
 */
final class mailRepeatCheck extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mailRepeatCheck_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testTheSameMailWithin30SecondsIsTooSoon(): void
    {
        mailRepeatRemember($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1000);

        $this->assertTrue(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1029));
        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1030));
    }

    public function testAnotherMailIsNotTooSoon(): void
    {
        mailRepeatRemember($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1000);

        $this->assertFalse(mailRepeatTooSoon($this->dir, 8, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1001));
        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'anden@example.invalid', 'Faktura 12', 'fakt12.pdf', 1001));
        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 13', 'fakt12.pdf', 1001));
        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt13.pdf', 1001));
    }

    public function testNoEarlierMailIsNotTooSoon(): void
    {
        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1000));
    }

    public function testASubjectWithQuotesAndPhpIsKeptAsText(): void
    {
        $subject = "Rykker ' . \$GLOBALS['mb250_ran'] = 1 . ' <?php \$GLOBALS['mb250_ran'] = 2; ?> æøå \"x\"";
        mailRepeatRemember($this->dir, 7, 'kunde@example.invalid', $subject, 'fakt12.pdf', 1000);

        $this->assertTrue(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', $subject, 'fakt12.pdf', 1001));
        $this->assertArrayNotHasKey('mb250_ran', $GLOBALS);
        $this->assertStringNotContainsString('Rykker', (string)file_get_contents($this->dir . '/mailchk.json'));
    }

    public function testALatin9SubjectIsStillARepeat(): void
    {
        $subject = "P\xe5mindelse"; // «Påmindelse» on a LATIN9 install: not valid UTF-8
        mailRepeatRemember($this->dir, 7, 'kunde@example.invalid', $subject, 'fakt12.pdf', 1000);

        $this->assertTrue(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', $subject, 'fakt12.pdf', 1001));
        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', "P\xe6mindelse", 'fakt12.pdf', 1001));
    }

    public function testAnOldMailchkPhpIsDeletedWithoutRunning(): void
    {
        file_put_contents($this->dir . '/mailchk.php', "<?php \$GLOBALS['mb250_old_ran'] = 1; \$chkOid='7';\n");

        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1000));
        $this->assertArrayNotHasKey('mb250_old_ran', $GLOBALS);
        $this->assertFileDoesNotExist($this->dir . '/mailchk.php');
    }

    public function testAnUnreadableCheckFileIsNotTooSoon(): void
    {
        file_put_contents($this->dir . '/mailchk.json', 'not json');

        $this->assertFalse(mailRepeatTooSoon($this->dir, 7, 'kunde@example.invalid', 'Faktura 12', 'fakt12.pdf', 1000));
    }

    /** @return array<string, array{string}> */
    public static function senders(): array
    {
        return ['sendMail.php' => ['sendMail.php'], 'oldSendMail.php' => ['oldSendMail.php']];
    }

    /** Neither sender writes the check as PHP source or includes it. */
    #[\PHPUnit\Framework\Attributes\DataProvider('senders')]
    public function testNoSenderIncludesOrWritesMailchkPhp(string $file): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../includes/formFuncIncludes/' . $file);

        $this->assertDoesNotMatchRegularExpression('~(include|require)(_once)?\s*\(?\s*["\'][^"\']*mailchk\.php~', $source);
        $this->assertDoesNotMatchRegularExpression('~fopen\s*\(\s*["\'][^"\']*mailchk\.php~', $source);
        $this->assertStringContainsString('mailRepeatTooSoon(', $source);
        $this->assertStringContainsString('mailRepeatRemember(', $source);
    }
}
