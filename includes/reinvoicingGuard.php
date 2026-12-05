<?php
// includes/reinvoicingGuard.php — ver 5.1.1 — 2026.12.05
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Share period claims between manual and automatic recurring invoices; never install schema at runtime.

/** @return bool A calendar date in ISO format. */
function reinvoicing_valid_date($date): bool
{
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
        return false;
    }
    return checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4));
}

/** @return bool Only PostgreSQL has the opt-in scheduler; ordinary copying also works without its tables. */
function reinvoicing_installed(): bool
{
    if (in_array($GLOBALS['db_type'] ?? '', array('mysql', 'mysqli'), true)) {
        return false;
    }
    $r = db_fetch_array(db_select("SELECT to_regclass('reinvoicing_config') IS NOT NULL AND to_regclass('reinvoicing_jobs') IS NOT NULL AND to_regclass('reinvoicing_events') IS NOT NULL AS ok", __FILE__));
    return ($r['ok'] ?? '') === 't';
}

/** @return void Caller owns the transaction; lock the source before reading its dates. */
function reinvoicing_copy_lock(int $id): void
{
    db_select("SELECT id FROM ordrer WHERE id=$id FOR UPDATE", __FILE__);
}

/** @return void Refuse a source period that already produced an order, including a deleted draft. */
function reinvoicing_copy_check(int $id, $date): void
{
    if (!reinvoicing_valid_date($date) || !reinvoicing_installed()) {
        return;
    }
    $date = db_escape_string($date);
    $r = db_fetch_array(db_select("SELECT order_id FROM reinvoicing_jobs WHERE source_id=$id AND due_date='$date'", __FILE__));
    if ($r) {
        throw new RuntimeException('Perioden er allerede genfaktureret. Åbn den eksisterende ordre ' . (int)$r['order_id'] . '.');
    }
}

/** @return void The copy and its claim commit together, also for the manual form. */
function reinvoicing_copy_record(int $id, $date, int $copy): void
{
    if (!reinvoicing_valid_date($date) || !reinvoicing_installed()) {
        return;
    }
    $date = db_escape_string($date);
    $actor = db_escape_string((string)($GLOBALS['brugernavn'] ?? ''));
    db_modify("INSERT INTO reinvoicing_jobs(source_id,due_date,order_id,state,actor) VALUES($id,'$date',$copy,'manual','$actor')", __FILE__);
}

/** @return string Block a manual send that could race or repeat an unresolved automatic attempt. */
function reinvoicing_delivery_guard(int $id): string
{
    if (($GLOBALS['reinvoicing_dispatch_id'] ?? 0) === $id || !reinvoicing_installed()) {
        return '';
    }
    $job = db_fetch_array(db_select("SELECT state FROM reinvoicing_jobs WHERE order_id=$id", __FILE__));
    return $job && in_array($job['state'], array('queued','sending','uncertain','held'), true)
        ? 'Fakturaen indgår i automatisk genfakturering. Kontrollér afsendelsen under Indstillinger → Automatisk genfakturering.' : '';
}

/** @return int The id from this INSERT, never a later MAX(id) lookup. The SQL comes only from the copy implementation. */
function reinvoicing_insert_order(string $sql): int
{
    if (in_array($GLOBALS['db_type'] ?? '', array('mysql', 'mysqli'), true)) {
        db_modify($sql, __FILE__);
        return (int)mysqli_insert_id($GLOBALS['connection']);
    }
    $r = db_fetch_array(db_select($sql . ' RETURNING id', __FILE__));
    if (empty($r['id'])) {
        throw new RuntimeException('Ordren kunne ikke oprettes.');
    }
    return (int)$r['id'];
}
