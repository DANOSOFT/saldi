<?php
// includes/reinvoicingGuard.php — ver 5.1.1 — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Share period claims between manual and automatic recurring invoices; never install schema at runtime.
// 20261206 CDX/ASR Reserve manual delivery against scheduler/recovery and persist its result or interruption.
// 20261206 CDX/ASR Allow read-only exports without creating a manual transport attempt.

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

/**
 * @param bool $reserve False for a file-only export, which starts no transport or shutdown recovery.
 * @return string Block unresolved sends and reserve manual continuations against concurrent work or recovery.
 */
function reinvoicing_delivery_guard(int $id, bool $reserve = true): string
{
    if (($GLOBALS['reinvoicing_dispatch_id'] ?? 0) === $id || isset($GLOBALS['reinvoicing_manual_attempt'][$id]) || !reinvoicing_installed()) {
        return '';
    }
    $job = db_fetch_array(db_select("SELECT state FROM reinvoicing_jobs WHERE order_id=$id", __FILE__));
    if ($job && $job['state'] === 'manual_delivery') {
        if (!$reserve) {
            return '';
        }
        $connection = $GLOBALS['connection'];
        $lock = pg_query($connection, "SELECT pg_try_advisory_lock(hashtext(current_database()),hashtext('reinvoicing')) AS ok");
        if (!$lock || pg_fetch_result($lock, 0, 'ok') !== 't') {
            return 'En genfakturering eller afsendelse er stadig i gang.';
        }
        $reserved = pg_query_params($connection, "UPDATE reinvoicing_jobs SET state='sending',attempted_at=current_timestamp,error='' WHERE order_id=$1 AND state='manual_delivery' RETURNING order_id", array($id));
        if (!$reserved || pg_num_rows($reserved) !== 1) {
            pg_query($connection, "SELECT pg_advisory_unlock(hashtext(current_database()),hashtext('reinvoicing'))");
            return 'Fakturaens afsendelsesstatus er ændret. Åbn indstillingerne igen.';
        }
        $GLOBALS['reinvoicing_manual_attempt'][$id] = $connection;
        register_shutdown_function(static function () use ($id) {
            reinvoicing_manual_complete($id, false, '', '');
        });
        return '';
    }
    return $job && in_array($job['state'], array('queued','sending','uncertain','held'), true)
        ? 'Fakturaen indgår i automatisk genfakturering. Kontrollér afsendelsen under Indstillinger → Automatisk genfakturering.' : '';
}

/** @return void Finish a manually reserved send; shutdown records an interrupted request as uncertain. */
function reinvoicing_manual_complete(int $id, bool $confirmed, string $state, string $channel): void
{
    $connection = $GLOBALS['reinvoicing_manual_attempt'][$id] ?? null;
    if (!$connection) {
        return;
    }
    unset($GLOBALS['reinvoicing_manual_attempt'][$id]);
    $state = $confirmed ? $state : 'uncertain';
    $message = $confirmed ? '' : 'Manuel afsendelse blev ikke bekræftet. Kontrollér SMTP-/udbyderloggen.';
    try {
        $result = pg_query_params($connection, "UPDATE reinvoicing_jobs SET state=$2::varchar,channel=$3,error=$4,completed_at=CASE WHEN $2::varchar='uncertain' THEN NULL ELSE current_timestamp END WHERE order_id=$1", array($id,$state,$channel,$message));
        if (!$result) {
            throw new RuntimeException('Den manuelle afsendelsesstatus kunne ikke gemmes.');
        }
        $event = pg_query_params($connection, 'INSERT INTO reinvoicing_events(order_id,action,actor,detail) VALUES($1,$2,$3,$4)', array($id,'manual_' . $state,(string)($GLOBALS['brugernavn'] ?? ''),$message));
        if (!$event) {
            throw new RuntimeException('Den manuelle afsendelseslog kunne ikke gemmes.');
        }
    } finally {
        pg_query($connection, "SELECT pg_advisory_unlock(hashtext(current_database()),hashtext('reinvoicing'))");
    }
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
