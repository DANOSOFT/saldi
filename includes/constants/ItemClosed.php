<?php
// --- includes/constants/ItemClosed.php --- ver 5.1.1 --- 2026-12-14 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261214 CL/SS MB-222 Created: the stored values of varer.lukket.

/**
 * The values stored in varer.lukket (varchar(2)), the item's Udgået flag.
 *
 * The item card (lager/varekort.php) writes OPEN or CLOSED. Older versions wrote LEGACY_CLOSED from the
 * checkbox, and the column has no default, so items inserted without it hold NULL; the item import wrote ''.
 * Only CLOSED and LEGACY_CLOSED mean the item is discontinued: item_is_closed() and item_closed_sql() in
 * includes/stdFunc/itemClosed.php decide it for every other value too.
 *
 * Set on the item card under Lager -> Varer -> varekort, checkbox Udgået.
 */
final class ItemClosed
{
    /**
     * Dansk: I brug | English: Active
     * Written by the item card when Udgået is not ticked.
     */
    public const OPEN = '0';

    /**
     * Dansk: Udgået | English: Discontinued
     * Written by the item card when Udgået is ticked.
     */
    public const CLOSED = '1';

    /**
     * Dansk: Udgået (gammel værdi) | English: Discontinued (legacy value)
     * The checkbox's own value, stored by older versions of the item card.
     */
    public const LEGACY_CLOSED = 'on';
}
