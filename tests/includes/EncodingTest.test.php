<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261130 CDX/NTR Check database/PHP encoding names in both directions.
final class EncodingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../includes/stdFunc/encoding.php';
    }

    public function testUtf8NamesCanBeUsedInBothDirections(): void
    {
        self::assertSame('UTF-8', dbEncodingToPhp('UTF8'));
        self::assertSame('UTF8', phpEncodingToDb('UTF-8'));
    }

    public function testLatin9AndLatin1HaveDistinctNamesInBothDirections(): void
    {
        self::assertSame('ISO-8859-15', dbEncodingToPhp('LATIN9'));
        self::assertSame('LATIN9', phpEncodingToDb('ISO-8859-15'));
        self::assertSame('ISO-8859-1', dbEncodingToPhp('LATIN1'));
        self::assertSame('LATIN1', phpEncodingToDb('ISO-8859-1'));

        // The same byte is a euro in Latin-9 and a currency sign in Latin-1.
        self::assertSame('€', mb_convert_encoding("\xA4", 'UTF-8', dbEncodingToPhp('LATIN9')));
        self::assertSame('¤', mb_convert_encoding("\xA4", 'UTF-8', dbEncodingToPhp('LATIN1')));
    }

    public function testNamesIgnoreCaseAndSurroundingWhitespace(): void
    {
        self::assertSame('UTF-8', dbEncodingToPhp(' utf8 '));
        self::assertSame('UTF8', phpEncodingToDb(' utf-8 '));
        self::assertSame('ISO-8859-15', dbEncodingToPhp("\tlatin9\n"));
        self::assertSame('LATIN9', phpEncodingToDb("\tiso-8859-15\n"));
    }

    public function testUnsupportedOrMissingNamesDefaultToUtf8(): void
    {
        self::assertSame('UTF-8', dbEncodingToPhp('unknown'));
        self::assertSame('UTF8', phpEncodingToDb('unknown'));
        self::assertSame('UTF-8', dbEncodingToPhp(''));
        self::assertSame('UTF8', phpEncodingToDb(''));
        self::assertSame('UTF-8', dbEncodingToPhp('  '));
        self::assertSame('UTF8', phpEncodingToDb('  '));
        self::assertSame('UTF-8', dbEncodingToPhp());
        self::assertSame('UTF8', phpEncodingToDb());
    }
}
