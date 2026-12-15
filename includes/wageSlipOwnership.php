<?php
// --- includes/wageSlipOwnership.php --- ver 5.1.1 --- 2026-12-15 ---
// LICENSE: GNU GPL v2 or later. Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261215 CDX/NTR Preserve wage-slip ownership when either tenant login editor renames a user.

require_once __DIR__ . '/roleTransactions.php';
require_once __DIR__ . '/database/compatibility.php';

/**
 * Move wage-slip ownership inside the transaction that changes the tenant login.
 *
 * @param string $oldName Stored login name in the database connection encoding.
 * @param string $newName Replacement login name from the editor.
 */
function renameWageSlipOwner(string $oldName, string $newName): void
{
    if ($oldName === '' || $oldName === $newName) {
        return;
    }
    $oldNameSql = db_escape_string($oldName, false);
    $newNameSql = db_escape_string($newName);
    // Compare exact usernames even on a case-insensitive database collation.
    $ownerMatch = db_is_mysql()
        ? "cast(oprettet_af as binary) = cast('$oldNameSql' as binary)"
        : "oprettet_af = '$oldNameSql'";
    perm_write("update loen set oprettet_af='$newNameSql' where $ownerMatch");
}
