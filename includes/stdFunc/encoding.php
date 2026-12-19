<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/encoding.php --- ver 5.1.1 --- 2026-11-30 ---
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
// 20261130 CDX/NTR Share encoding name lookups in both directions using one mapping, defaulting to UTF-8.

require_once(__DIR__ . '/../constants/DatabaseEncoding.php');

/**
 * Translate a database encoding name to its PHP name without converting text.
 * Names are case-insensitive and surrounding whitespace is ignored.
 *
 * @param string $dbEncoding Database encoding name, such as UTF8 or LATIN9.
 * @return string PHP encoding name, defaulting to UTF-8 for missing or unsupported names.
 */
function dbEncodingToPhp(string $dbEncoding = 'UTF8'): string
{
    return DatabaseEncoding::PHP_NAMES[strtoupper(trim($dbEncoding))] ?? DatabaseEncoding::PHP_NAMES['UTF8'];
}

/**
 * Translate a PHP encoding name to its database name without converting text.
 * Names are case-insensitive and surrounding whitespace is ignored.
 *
 * @param string $phpEncoding PHP encoding name, such as UTF-8 or ISO-8859-15.
 * @return string Database encoding name, defaulting to UTF8 for missing or unsupported names.
 */
function phpEncodingToDb(string $phpEncoding = 'UTF-8'): string
{
    static $dbNames = null;
    $dbNames = $dbNames ?? array_flip(DatabaseEncoding::PHP_NAMES);

    return $dbNames[strtoupper(trim($phpEncoding))] ?? $dbNames['UTF-8'];
}
