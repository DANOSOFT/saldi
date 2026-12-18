<?php
// --- includes/constants/CommissionItemNo.php --- ver 5.1.1 --- 2026-12-18 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261218 CL/MMR SST-1164 Created: the position of the customer's account number in a kommission item number (varer.varenr).

/**
 * Positions in a kommission item number, varer.varenr (and ordrelinjer.varenr), e.g. kbsil10000.
 *
 * The item number is a 2-character prefix («kb» used, «kn» new, or the prefix Loppeafregning is given), a 3-character
 * shop code and the customer's account number (adresser.kontonr). The SQL patterns count the shop code in characters
 * ('kb___10000'), so the positions are character positions: on an UTF8 installation æ, ø and å are one character but
 * two bytes (see commissionItemNoAfterShopCode() in includes/commissionShopCode.php).
 *
 * Kommission items are made under Mit salg (mysale/) and on the item card; Afregn kommission runs in Kasseoptælling
 * (debitor/pos_ordre.php) and Loppeafregning under Kassekladde -> Import (finans/loppeafregning.php).
 */
final class CommissionItemNo
{
    /**
     * Dansk: Kundens kontonummer (efter prefix og butikskode) | English: Customer account number (after prefix and shop code)
     * Zero-based character offset 5, i.e. the account starts at character 6 and runs to the end of the item number.
     */
    public const ACCOUNT_OFFSET = 5;
}
