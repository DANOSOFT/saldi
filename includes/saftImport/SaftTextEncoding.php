<?php
// --- includes/saftImport/SaftTextEncoding.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Add UTF-8/LATIN9 text conversion, truncation, and portable SQL parameter helpers for SAF-T import.
// 20261212 CDX/AST Refuse fields not representable in the tenant encoding.

/**
 * Encoding, truncation, HTML-escaping, and portable SQL placeholder helpers for SAF-T import.
 *
 * SAF-T XML files are UTF-8, while Saldi tenants run on either UTF8 or LATIN9 (ISO-8859-15).
 * Binding LATIN9 strings as query parameters preserves connection-encoded bytes without passing
 * through db_escape_string(), which normalizes non-UTF-8 text back to UTF-8.
 */
final class SaftTextEncoding
{
    /**
     * Convert UTF-8 text from SAF-T XML to the tenant's database encoding (UTF-8 or ISO-8859-15/LATIN9).
     */
    public static function toDb(string $utf8Text, string $dbEncode = 'UTF8'): string
    {
        $bytes = strtoupper(trim($dbEncode)) === 'UTF8' ? $utf8Text : mb_convert_encoding($utf8Text, 'ISO-8859-15', 'UTF-8');
        if (str_contains($bytes, "\0") || self::fromDb($bytes, $dbEncode) !== $utf8Text) {
            throw new RuntimeException('Tekst kan ikke gemmes uden tab i regnskabets tegnsæt. Kontakt Saldi for hjælp.');
        }
        return $bytes;
    }

    /**
     * Convert database-encoded text (UTF-8 or ISO-8859-15/LATIN9) to UTF-8 for comparisons and display.
     */
    public static function fromDb(string $dbText, string $dbEncode = 'UTF8'): string
    {
        if (strtoupper(trim($dbEncode)) === 'UTF8') {
            return $dbText;
        }
        return mb_convert_encoding($dbText, 'UTF-8', 'ISO-8859-15');
    }

    /**
     * Truncate a UTF-8 string to a maximum character length for a varchar(N) column.
     *
     * @return array{
     *   value: string,     Truncated (or unchanged) UTF-8 string.
     *   truncated: bool,   True when characters were removed.
     * }
     */
    public static function truncateUtf8(string $utf8Text, int $maxLength): array
    {
        $clean = str_replace("\0", '', trim($utf8Text));
        if ($maxLength <= 0) {
            return array('value' => '', 'truncated' => $clean !== '');
        }
        if (mb_strlen($clean, 'UTF-8') <= $maxLength) {
            return array('value' => $clean, 'truncated' => false);
        }
        return array(
            'value' => mb_substr($clean, 0, $maxLength, 'UTF-8'),
            'truncated' => true,
        );
    }

    /**
     * Escape UTF-8 text safely for HTML output on both UTF-8 and ISO-8859-1/LATIN9 pages.
     */
    public static function html(string $utf8Text): string
    {
        $escaped = htmlspecialchars($utf8Text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return mb_encode_numericentity($escaped, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8');
    }

    /**
     * Escape text that is already in the tenant's page charset (such as findtekst() output).
     */
    public static function htmlPageText(string $pageText, string $dbEncode = 'UTF8'): string
    {
        return self::html(self::fromDb($pageText, $dbEncode));
    }

    /**
     * Build a portable SQL parameter placeholder for db_select()/db_modify() ($params mode).
     */
    public static function placeholder(int $oneBasedIndex, string $dbType = 'postgresql'): string
    {
        $lower = strtolower(trim($dbType));
        if ($lower === 'mysql' || $lower === 'mysqli') {
            return '?';
        }
        return '$' . $oneBasedIndex;
    }

    /**
     * Build a comma-separated placeholder list for N parameters (e.g. "$1, $2, $3" or "?, ?, ?").
     */
    public static function placeholderList(int $count, string $dbType = 'postgresql', int $startIndex = 1): string
    {
        $parts = array();
        for ($i = 0; $i < $count; $i++) {
            $parts[] = self::placeholder($startIndex + $i, $dbType);
        }
        return implode(', ', $parts);
    }
}
