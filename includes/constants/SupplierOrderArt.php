<?php
// --- includes/constants/SupplierOrderArt.php --- ver 5.1.1 --- 2026-12-18 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261218 CL/MMR SST-1190 Created: the ordrer.art codes of supplier orders, for the Kontonr search of Kreditor > Ordrer.

/**
 * The values stored in ordrer.art (varchar(2)) for a supplier order and a supplier credit note.
 *
 * kreditor/ordre.php writes them when an order is created from Kreditor > Ordrer; Kreditor > Ordrer
 * (kreditor/ordreliste.php) lists both. ordrer.art holds other codes too (customer orders and credit
 * notes, POS); they are not defined here.
 */
final class SupplierOrderArt
{
    /**
     * Dansk: Indkøbsordre | English: Purchase order
     * A supplier order (also once invoiced).
     */
    public const ORDER = 'KO';

    /**
     * Dansk: Kreditnota (leverandør) | English: Supplier credit note
     * A credit note from a supplier.
     */
    public const CREDIT_NOTE = 'KK';
}
