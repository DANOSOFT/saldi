<?php
// 20261218 CDX/ASR Create the master licence table during installation/update, without enabling any modules.

require_once(__DIR__ . '/../database/compatibility.php');

/**
 * Create the master database's licence table if absent. Existing grants are never changed.
 * Called only by installation/update paths; every lookup, lock and write uses the master connection.
 *
 * @return bool True when created here; false when already present or another updater holds the lock.
 */
function license_features_schema(): bool
{
    $existsSql = "SELECT table_name FROM information_schema.tables WHERE table_name = 'license_features'" . opdat_schema_filter(db_type());
    if (db_fetch_array(db_select($existsSql, __FILE__ . ' linje ' . __LINE__, true))) {
        return false;
    }
    if (!db_lock('license_features_schema', 0, true)) {
        return false;
    }
    try {
        if (db_fetch_array(db_select($existsSql, __FILE__ . ' linje ' . __LINE__, true))) {
            return false;
        }
        $id = opdat_id_column(db_type());
        $timestamp = opdat_timestamp_column(db_type());
        $sql = "CREATE TABLE IF NOT EXISTS license_features ($id, regnskab_id INT NOT NULL, feature_key VARCHAR(50) NOT NULL, ";
        $sql .= "enabled BOOLEAN DEFAULT false, expires_at DATE NULL, created_at $timestamp, updated_at $timestamp, ";
        $sql .= "UNIQUE (regnskab_id, feature_key))";
        db_modify($sql, __FILE__ . ' linje ' . __LINE__, true);
        return true;
    } finally {
        db_unlock('license_features_schema', true);
    }
}
