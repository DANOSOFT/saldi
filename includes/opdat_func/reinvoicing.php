<?php
// includes/opdat_func/reinvoicing.php — ver 5.1.1 — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Install opt-in recurring invoice settings, period claims and delivery history through the update/install paths.
// 20261206 CDX/ASR Check schema writes and avoid table-exclusive locks when PBS columns already exist.

/** @return void PostgreSQL scheduler schema. No configuration or automatic work is enabled by installation. */
function reinvoicing_schema_install(): void
{
    if (in_array($GLOBALS['db_type'] ?? '', array('mysql', 'mysqli'), true)) {
        return;
    }
    db_checked(static function () {
        db_modify("CREATE TABLE IF NOT EXISTS reinvoicing_config (
            id integer PRIMARY KEY CHECK(id=1), enabled boolean NOT NULL DEFAULT false,
            binding varchar(64) NOT NULL DEFAULT '', start_date date NOT NULL,
            run_time varchar(5) NOT NULL DEFAULT '08:00', choices text NOT NULL,
            actor text NOT NULL DEFAULT '', updated_at timestamptz NOT NULL DEFAULT current_timestamp,
            last_run timestamptz, last_error text NOT NULL DEFAULT ''
        )", __FILE__);
        db_modify("CREATE TABLE IF NOT EXISTS reinvoicing_jobs (
            source_id integer NOT NULL, due_date date NOT NULL, order_id integer NOT NULL UNIQUE,
            state varchar(24) NOT NULL, actor text NOT NULL DEFAULT '', channel text NOT NULL DEFAULT '',
            error text NOT NULL DEFAULT '', attempted_at timestamptz, completed_at timestamptz,
            created_at timestamptz NOT NULL DEFAULT current_timestamp,
            PRIMARY KEY(source_id,due_date)
        )", __FILE__);
        db_modify("CREATE TABLE IF NOT EXISTS reinvoicing_events (
            id bigserial PRIMARY KEY, order_id integer, action varchar(30) NOT NULL,
            actor text NOT NULL, detail text NOT NULL DEFAULT '', created_at timestamptz NOT NULL DEFAULT current_timestamp
        )", __FILE__);
        // The historical 5.0 update supplied these PBS attempt fields, but fresh tenants did not get them.
        $existing = array();
        $columns = db_select("SELECT column_name FROM information_schema.columns WHERE table_schema=current_schema() AND table_name='pbs_ordrer'", __FILE__);
        while ($row = db_fetch_array($columns)) {
            $existing[$row['column_name']] = true;
        }
        $missing = array();
        foreach (array('oprettet'=>'timestamp','bruger_id'=>'integer','brugernavn'=>'text','gensendt_fra'=>'integer',
            'resultat'=>'varchar(16)','resultat_ref'=>'text','resultat_dato'=>'date','resultat_bruger_id'=>'integer') as $column=>$type) {
            if (!isset($existing[$column])) {
                $missing[] = "ADD COLUMN IF NOT EXISTS $column $type";
            }
        }
        if ($missing) {
            db_modify('ALTER TABLE pbs_ordrer ' . implode(', ', $missing), __FILE__);
        }
    });
}
