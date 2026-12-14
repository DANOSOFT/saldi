<?php
// 20261214 CDX/NTR SD-599 Provision the stock-warning approval log at tenant creation and upgrade.

require_once __DIR__ . '/../database/compatibility.php';

/**
 * Create the approval log and its order index in the connected tenant.
 * @return void
 */
function stock_warning_log_schema(): void
{
    $dbType = db_type();
    $indexQuery = opdat_index_query($dbType, 'order_stock_warning_log', 'idx_oswl_ordre');
    if (db_fetch_array(db_select($indexQuery, __FILE__ . " linje " . __LINE__))) {
        return;
    }

    $lock = 'stock_warning_log_schema:' . ($GLOBALS['db'] ?? '');
    if (!db_lock($lock)) {
        throw new RuntimeException('Could not lock the stock-warning approval log schema.');
    }

    try {
        if (db_fetch_array(db_select($indexQuery, __FILE__ . " linje " . __LINE__))) {
            return;
        }

        db_modify("CREATE TABLE IF NOT EXISTS order_stock_warning_log (
            id serial NOT NULL,
            ordre_id integer NOT NULL,
            linje_id integer NULL,
            vare_id integer NULL,
            varenr varchar(50) NULL,
            beskrivelse varchar(255) NULL,
            beholdning numeric(15,3) NULL,
            min_lager numeric(15,3) NULL,
            employee_id integer NULL,
            employee_name varchar(100) NULL,
            note text NOT NULL,
            logged_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        )", __FILE__ . " linje " . __LINE__);
        db_modify("CREATE INDEX idx_oswl_ordre ON order_stock_warning_log (ordre_id)", __FILE__ . " linje " . __LINE__);
    } finally {
        db_unlock($lock);
    }
}
