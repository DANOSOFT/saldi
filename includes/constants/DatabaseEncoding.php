<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/constants/DatabaseEncoding.php --- ver 5.1.1 --- 2026-11-30 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261130 CDX/NTR Define the database-to-PHP encoding name mapping.

/**
 * Encoding names from $db_encode in includes/connect.php and tenant configuration.
 * LATIN9 is ISO-8859-15; legacy HTML pages may declare ISO-8859-1 separately.
 */
final class DatabaseEncoding
{
    /**
     * Dansk: Databasens tegnsæt til PHP-tegnsæt. | English: Database encoding to PHP encoding.
     * Add unique PHP names here; the reverse lookup is derived from this mapping.
     *
     * @var array<string, string>
     */
    public const PHP_NAMES = [
        'UTF8' => 'UTF-8',
        'LATIN1' => 'ISO-8859-1',
        'LATIN9' => 'ISO-8859-15',
    ];
}
