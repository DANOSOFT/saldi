<?php
// --- includes/stdFunc/itemClosed.php --- ver 5.1.1 --- 2026-12-14 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261214 CL/SS MB-222 Created: one test of varer.lukket for the item card, the item list and the POS scan.

require_once __DIR__ . '/../constants/ItemClosed.php';

/**
 * Whether an item with this varer.lukket is discontinued (Udgået).
 *
 * Only ItemClosed::CLOSED and ItemClosed::LEGACY_CLOSED are; NULL, '', '0' and any other value are not.
 *
 * @param string|null $lukket varer.lukket as stored
 */
function item_is_closed(?string $lukket): bool
{
	return in_array(trim((string)$lukket), array(ItemClosed::CLOSED, ItemClosed::LEGACY_CLOSED), true);
}

/**
 * The SQL condition that is true for a discontinued item, the same test as item_is_closed().
 * NULL counts as open: negate it with "not (...)" and a NULL row is still listed.
 *
 * @param string $column the lukket column as the query names it, e.g. 'lukket' or 'varer.lukket'
 */
function item_closed_sql(string $column = 'lukket'): string
{
	if (!preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $column)) {
		throw new InvalidArgumentException("item_closed_sql(): not a column name: $column");
	}
	return "coalesce(trim($column),'') in ('" . ItemClosed::CLOSED . "','" . ItemClosed::LEGACY_CLOSED . "')";
}
