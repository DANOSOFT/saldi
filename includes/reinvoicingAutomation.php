<?php
// includes/reinvoicingAutomation.php — ver 5.1.1 — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Schedule recurring copies and posting atomically, then dispatch by the invoice's existing delivery channel.
// 20261206 CDX/ASR Keep every unresolved delivery accessible and permit delivery of invoices posted before fiscal-year closure.

require_once __DIR__ . '/reinvoicingGuard.php';

/** Durable PostgreSQL scheduler on the authenticated tenant connection. */
final class ReinvoicingAutomation
{
    private $connection;
    private string $binding;
    private DateTimeImmutable $now;

    /** @param mixed $connection The same tenant connection used by the legacy posting engine. */
    public function __construct($connection, string $ledger, string $root, ?DateTimeImmutable $now = null)
    {
        $this->connection = $connection;
        if ($connection !== ($GLOBALS['connection'] ?? null) || $this->rows('SELECT current_database() AS name')[0]['name'] !== $ledger) {
            throw new RuntimeException('Forkert regnskabsforbindelse.');
        }
        $this->binding = hash('sha256', gethostname() . '|' . realpath($root) . '|' . $ledger);
        $this->now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('Europe/Copenhagen'));
    }

    /** @return array<int,array<string,mixed>> Checked query results. */
    public function rows(string $sql, array $params = array()): array
    {
        $result = pg_query_params($this->connection, $sql, $params);
        if ($result === false) {
            throw new RuntimeException('Genfaktureringen kunne ikke gemmes. Se serverloggen.');
        }
        return pg_num_fields($result) ? (pg_fetch_all($result) ?: array()) : array();
    }

    /** @return bool No schema changes during page views, previews or jobs. */
    public function installed(): bool
    {
        return reinvoicing_installed();
    }

    /** @return array<string,int> Same defaults as the manual Genfakturer dialog. */
    public static function choices(): array
    {
        return array('org_nr'=>1, 'komplet'=>0, 'fakt_dato'=>1, 'opdat_pris'=>1, 'opdat_text'=>1, 'slet_gfdato'=>1);
    }

    /** @return array{enabled:bool,armed:bool,start_date:string,run_time:string,choices:array<string,int>,last_run:?string,last_error:string} */
    public function config(): array
    {
        $row = $this->installed() ? ($this->rows('SELECT * FROM reinvoicing_config WHERE id=1')[0] ?? array()) : array();
        return array('enabled'=>($row['enabled'] ?? '') === 't', 'armed'=>isset($row['binding']) && hash_equals($this->binding, $row['binding']),
            'start_date'=>$row['start_date'] ?? $this->now->format('Y-m-d'), 'run_time'=>$row['run_time'] ?? '08:00',
            'choices'=>array_replace(self::choices(), json_decode($row['choices'] ?? '{}', true) ?: array()),
            'last_run'=>$row['last_run'] ?? null, 'last_error'=>$row['last_error'] ?? '');
    }

    /** @return mixed Atomic legacy work: rejected SQL throws instead of ending a web request. */
    private function atomic(callable $work)
    {
        $nested = pg_transaction_status($this->connection) !== PGSQL_TRANSACTION_IDLE;
        $this->rows($nested ? 'SAVEPOINT reinvoicing' : 'BEGIN');
        $depth = $GLOBALS['db_transaktion_depth'] ?? 0;
        $GLOBALS['db_transaktion_depth'] = $depth + 1;
        $previousFailure = $GLOBALS['db_modify_fejl'] ?? false;
        $GLOBALS['db_modify_fejl'] = false;
        $shopState = function_exists('shopSyncMarkState') ? shopSyncMarkState() : null;
        try {
            $result = db_checked($work);
            if (pg_transaction_status($this->connection) === PGSQL_TRANSACTION_INERROR) {
                throw new RuntimeException('Genfaktureringen er rullet tilbage.');
            }
            $this->rows($nested ? 'RELEASE SAVEPOINT reinvoicing' : 'COMMIT');
            return $result;
        } catch (Throwable $error) {
            $this->rows($nested ? 'ROLLBACK TO SAVEPOINT reinvoicing' : 'ROLLBACK');
            if ($shopState !== null) {
                $state = &shopSyncMarkState();
                $state = $shopState;
            }
            throw $error;
        } finally {
            $GLOBALS['db_transaktion_depth'] = $depth;
            $GLOBALS['db_modify_fejl'] = $previousFailure;
        }
    }

    /** @return void Explicit opt-in; settings never start a run or send a document. */
    public function configure(array $input, string $actor): void
    {
        $choices = array();
        foreach (self::choices() as $key=>$default) {
            if (!isset($input[$key]) || !in_array($input[$key], array('0','1',0,1), true)) {
                throw new InvalidArgumentException('Vælg ja eller nej for alle genfaktureringsindstillinger.');
            }
            $choices[$key] = (int)$input[$key];
        }
        $date = $input['start_date'] ?? null;
        $time = $input['run_time'] ?? null;
        if (!reinvoicing_valid_date($date) || !is_string($time) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time)
            || !in_array($input['enabled'] ?? null, array('0','1',0,1), true)) {
            throw new InvalidArgumentException('Kontrollér startdato, tidspunkt og tilvalg.');
        }
        $enabled = (int)$input['enabled'] === 1;
        $this->atomic(function () use ($choices,$date,$time,$enabled,$actor) {
            $this->rows("INSERT INTO reinvoicing_config(id,enabled,binding,start_date,run_time,choices,actor) VALUES(1,$1,$2,$3,$4,$5,$6)
                ON CONFLICT(id) DO UPDATE SET enabled=excluded.enabled,binding=excluded.binding,start_date=excluded.start_date,
                run_time=excluded.run_time,choices=excluded.choices,actor=excluded.actor,updated_at=current_timestamp",
                array($enabled ? 't':'f', $enabled ? $this->binding:'', $date,$time,json_encode($choices),$actor));
            if (!$enabled || !$choices['komplet']) {
                $this->rows("UPDATE reinvoicing_jobs SET state='held' WHERE state='queued'");
            }
            $this->event(null,'configure',$actor,json_encode(array('enabled'=>$enabled,'start_date'=>$date,'run_time'=>$time,'choices'=>$choices)));
        });
    }

    /** @return void Preserve an audit trail independently of invoice/draft deletion. */
    private function event(?int $id, string $action, string $actor, string $detail = ''): void
    {
        $this->rows('INSERT INTO reinvoicing_events(order_id,action,actor,detail) VALUES($1,$2,$3,$4)',array($id,$action,$actor,$detail));
    }

    /** @return array<string,mixed> Locked configuration, or a refusal after a concurrent stop. */
    private function enabled(): array
    {
        $this->rows('SELECT id FROM reinvoicing_config WHERE id=1 FOR UPDATE');
        $config = $this->config();
        if (!$config['enabled'] || !$config['armed']) {
            throw new RuntimeException('Automatisk genfakturering er slået fra på denne installation.');
        }
        return $config;
    }

    /** @return int Exactly one fiscal year; creation requires an open year, delivery retains the posted invoice’s year. */
    public function fiscalYear(string $date, bool $requireOpen = true): int
    {
        $year = $this->rows("SELECT kodenr,box5 FROM grupper WHERE art='RA' AND (box2 || lpad(box1,2,'0')) <= $1
            AND (box4 || lpad(box3,2,'0')) >= $1", array(substr(str_replace('-','',$date),0,6)));
        if (count($year) !== 1 || ($requireOpen && trim((string)$year[0]['box5']) !== 'on')) {
            throw new RuntimeException('Fakturadatoen skal ligge i ét åbent regnskabsår.');
        }
        return (int)$year[0]['kodenr'];
    }

    /** @return array<int,array<string,mixed>> Read-only due list. A retained old nextfakt never restarts a completed period. */
    public function preview(int $source = 0): array
    {
        if (!$this->installed()) {
            return array();
        }
        $config = $this->config();
        $rows = $this->rows("SELECT o.* FROM ordrer o WHERE o.art='DO' AND o.status>=3 AND o.nextfakt BETWEEN $1 AND $2
            AND ($3::int=0 OR o.id=$3::int)
            AND NOT EXISTS(SELECT 1 FROM reinvoicing_jobs j WHERE j.source_id=o.id AND j.due_date=o.nextfakt)
            AND NOT EXISTS(SELECT 1 FROM ordrer n WHERE n.konto_id=o.konto_id AND n.ordrenr=o.ordrenr
                AND n.art='DO' AND n.id>o.id AND n.nextfakt>=o.nextfakt)
            ORDER BY o.nextfakt,o.id", array($config['start_date'],$this->now->format('Y-m-d'),$source));
        foreach ($rows as &$row) {
            $row['reason'] = '';
            try {
                if (!reinvoicing_valid_date($row['fakturadate']) || $row['nextfakt'] <= $row['fakturadate']) {
                    throw new RuntimeException('Næste fakturadato skal ligge efter den oprindelige fakturadato.');
                }
                $debtor = $this->rows('SELECT lukket FROM adresser WHERE id=$1',array($row['konto_id']))[0] ?? null;
                if (!$debtor || trim((string)$debtor['lukket']) === 'on') {
                    throw new RuntimeException('Kunden er lukket eller findes ikke længere.');
                }
                $previous = $this->job((int)$row['id']);
                if ($previous && !in_array($previous['state'],array('manual','draft','sent','accepted','pbs'),true)) {
                    throw new RuntimeException('Den forrige fakturas afsendelse skal afklares først.');
                }
                $row['invoice_date'] = $config['choices']['fakt_dato'] ? $row['nextfakt'] : $this->now->format('Y-m-d');
                $row['fiscal_year'] = $this->fiscalYear($row['invoice_date']);
                if (function_exists('check_periode_luk') && ($reason = check_periode_luk($row['invoice_date']))) {
                    throw new RuntimeException($reason);
                }
                if ($config['choices']['komplet']) {
                    require_once __DIR__ . '/reinvoicingDelivery.php';
                    $reason = reinvoicing_delivery_reason($row);
                    if ($reason !== '') {
                        throw new RuntimeException($reason);
                    }
                }
            } catch (Throwable $error) {
                $row['reason'] = $error->getMessage();
            }
        }
        unset($row);
        return $rows;
    }

    /** @return array<string,mixed>|null Persistent record, even if its invoice was deleted. */
    public function job(int $id): ?array
    {
        return $this->installed() ? ($this->rows('SELECT * FROM reinvoicing_jobs WHERE order_id=$1',array($id))[0] ?? null) : null;
    }

    /** @return array<int,array<string,mixed>> Recent automatic jobs and every unresolved delivery, including older ones. */
    public function jobs(): array
    {
        return $this->installed() ? $this->rows("SELECT j.*,o.fakturanr,o.firmanavn,o.status,o.digital_status,(o.id IS NULL) AS deleted
            FROM reinvoicing_jobs j LEFT JOIN ordrer o ON o.id=j.order_id WHERE j.state IN ('uncertain','sending','held','manual_delivery') OR j.order_id IN
                (SELECT order_id FROM reinvoicing_jobs WHERE state<>'manual' ORDER BY created_at DESC,order_id DESC LIMIT 100)
            ORDER BY j.created_at DESC,j.order_id DESC") : array();
    }

    /**
     * Run after the configured Copenhagen time. Each copy, its posting and its period claim commit together.
     * Sending only starts after commit. A failed/uncertain delivery is never retried automatically.
     * @return array{created:int,delivered:int,held:int,errors:array<int,string>,skipped?:string}
     */
    public function run(string $actor, ?callable $booker = null, ?callable $sender = null): array
    {
        $result = array('created'=>0,'delivered'=>0,'held'=>0,'errors'=>array());
        $config = $this->config();
        if (!$config['enabled'] || !$config['armed'] || $this->now->format('H:i') < $config['run_time']) {
            return $result + array('skipped'=>'inactive_or_before_time');
        }
        if ($this->rows("SELECT pg_try_advisory_lock(hashtext(current_database()),hashtext('reinvoicing')) AS ok")[0]['ok'] !== 't') {
            return $result + array('skipped'=>'already_running');
        }
        require_once __DIR__ . '/ordrefunc.php';
        require_once __DIR__ . '/reinvoiceCopy.php';
        require_once __DIR__ . '/reinvoicingDelivery.php';
        $booker = $booker ?? 'reinvoicing_book';
        $sender = $sender ?? 'reinvoicing_deliver';
        try {
            $attempted = 0;
            foreach ($this->preview() as $candidate) {
                if ($candidate['reason'] !== '') {
                    $result['held']++;
                    continue;
                }
                if ($attempted++ >= 100) {
                    break;
                }
                try {
                    $created = $this->atomic(function () use ($candidate,$actor,$booker) {
                        $config = $this->enabled();
                        if (!$config['choices']['org_nr'] || $config['choices']['komplet']) {
                            $this->rows('LOCK TABLE ordrer IN EXCLUSIVE MODE');
                        }
                        reinvoicing_copy_lock((int)$candidate['id']);
                        $fresh = $this->preview((int)$candidate['id']);
                        if (!$fresh) {
                            return false;
                        }
                        $row = $fresh[0];
                        if ($row['reason'] !== '') {
                            throw new RuntimeException($row['reason']);
                        }
                        $choices = $config['choices'];
                        $yearBefore = $GLOBALS['regnaar'] ?? null;
                        $GLOBALS['regnaar'] = $row['fiscal_year'];
                        try {
                            $copy = genfakt((int)$row['id'],$choices['org_nr'],$choices['fakt_dato'],$choices['opdat_pris'],
                                $choices['opdat_text'],$choices['slet_gfdato'],$row['fiscal_year'],true,$this->now->format('Y-m-d'));
                            $id = (int)explode(',',$copy)[0];
                            if ($choices['komplet']) {
                                $GLOBALS['reinvoicing_posting_id'] = $id;
                                try {
                                    $booker($id);
                                } finally {
                                    unset($GLOBALS['reinvoicing_posting_id']);
                                }
                            }
                            $state = $choices['komplet'] ? 'queued':'draft';
                            $this->rows('UPDATE reinvoicing_jobs SET state=$2,actor=$3 WHERE order_id=$1',array($id,$state,$actor));
                            $this->event($id,'created',$actor,json_encode($choices));
                            return true;
                        } finally {
                            $GLOBALS['regnaar'] = $yearBefore;
                        }
                    });
                    $result['created'] += (int)$created;
                    if ($created && pg_transaction_status($this->connection) === PGSQL_TRANSACTION_IDLE && function_exists('shopSyncFlush')) {
                        shopSyncFlush(0);
                    }
                } catch (Throwable $error) {
                    $result['errors'][] = 'Ordre ' . (int)$candidate['id'] . ': ' . $error->getMessage();
                }
            }
            foreach ($this->rows("SELECT order_id FROM reinvoicing_jobs WHERE state='queued' ORDER BY order_id LIMIT 100") as $job) {
                try {
                    $state = $this->dispatch((int)$job['order_id'],$actor,$sender);
                    if (in_array($state, array('sent','accepted','pbs'), true)) {
                        $result['delivered']++;
                    } else {
                        $result['held']++;
                    }
                } catch (Throwable $error) {
                    $result['errors'][] = 'Ordre ' . (int)$job['order_id'] . ': ' . $error->getMessage();
                }
            }
            $this->rows('UPDATE reinvoicing_config SET last_run=current_timestamp,last_error=$1 WHERE id=1',array(implode("\n",$result['errors'])));
        } finally {
            $this->rows("SELECT pg_advisory_unlock(hashtext(current_database()),hashtext('reinvoicing'))");
        }
        return $result;
    }

    /** @return string Delivery state. Persist the attempt before any external transport; a timeout stays uncertain. */
    public function dispatch(int $id, string $actor, callable $sender): string
    {
        if ($sender === 'reinvoicing_deliver' && pg_transaction_status($this->connection) !== PGSQL_TRANSACTION_IDLE) {
            throw new RuntimeException('Fakturaen skal være gemt før afsendelse.');
        }
        $year = $this->atomic(function () use ($id,$actor) {
            $config = $this->enabled();
            if (!$config['choices']['komplet']) {
                throw new RuntimeException('Komplet fakturering er slået fra.');
            }
            $job = $this->rows('SELECT * FROM reinvoicing_jobs WHERE order_id=$1 FOR UPDATE',array($id))[0] ?? null;
            if (!$job || $job['state'] !== 'queued') {
                throw new RuntimeException('Fakturaen er ikke klar til automatisk afsendelse.');
            }
            $order = $this->rows('SELECT status,fakturadate FROM ordrer WHERE id=$1',array($id))[0] ?? null;
            if (!$order || (int)$order['status'] < 3) {
                throw new RuntimeException('Fakturaen mangler eller er ikke bogført.');
            }
            $this->rows("UPDATE reinvoicing_jobs SET state='sending',attempted_at=current_timestamp,error='' WHERE order_id=$1",array($id));
            $this->event($id,'sending',$actor);
            return $this->fiscalYear($order['fakturadate'], false);
        });
        try {
            $GLOBALS['reinvoicing_dispatch_id'] = $id;
            $previousYear = $GLOBALS['regnaar'] ?? null;
            $GLOBALS['regnaar'] = $year;
            try {
                $delivery = $sender($id);
            } finally {
                unset($GLOBALS['reinvoicing_dispatch_id']);
                $GLOBALS['regnaar'] = $previousYear;
            }
            if (!is_array($delivery) || !in_array($delivery['state'] ?? '',array('sent','accepted','pbs','manual_delivery'),true)) {
                throw new RuntimeException('Afsendelsen er ikke bekræftet. Kontrollér afsendelsesloggen før et nyt forsøg.');
            }
            $this->atomic(function () use ($id,$actor,$delivery) {
                $this->rows('UPDATE reinvoicing_jobs SET state=$2,channel=$3,completed_at=current_timestamp,error=$4 WHERE order_id=$1',
                    array($id,$delivery['state'],$delivery['channel'],$delivery['message'] ?? ''));
                $this->event($id,$delivery['state'],$actor,$delivery['channel']);
            });
            return $delivery['state'];
        } catch (Throwable $error) {
            $this->rows("UPDATE reinvoicing_jobs SET state='uncertain',error=$2 WHERE order_id=$1",array($id,$error->getMessage()));
            $this->event($id,'uncertain',$actor,$error->getMessage());
            throw $error;
        }
    }

    /** @return void Operator resolves an uncertain attempt from SMTP/provider records, never by deleting an invoice. */
    public function resolve(int $id, string $action, bool $checked, string $actor): void
    {
        if (!$checked || !in_array($action,array('retry','confirm_sent'),true)) {
            throw new RuntimeException('Kontrollér først afsendelsen hos mailserveren eller e-fakturaudbyderen.');
        }
        $this->atomic(function () use ($id,$action,$actor) {
            $config = $action === 'retry' ? $this->enabled() : $this->config();
            $job = $this->rows('SELECT * FROM reinvoicing_jobs WHERE order_id=$1 FOR UPDATE',array($id))[0] ?? null;
            if (!$job || !in_array($job['state'],array('uncertain','sending','held','manual_delivery'),true)) {
                throw new RuntimeException('Denne faktura kan ikke behandles her.');
            }
            // A live send owns the run lock; recovery must never race it.
            if ($this->rows("SELECT pg_try_advisory_xact_lock(hashtext(current_database()),hashtext('reinvoicing')) AS ok")[0]['ok'] !== 't') {
                throw new RuntimeException('En genfakturering er stadig i gang.');
            }
            if ($action === 'retry' && !$config['choices']['komplet']) {
                throw new RuntimeException('Komplet fakturering er slået fra.');
            }
            $this->rows("UPDATE reinvoicing_jobs SET state=$2::varchar,error='',completed_at=CASE WHEN $2::varchar='sent' THEN current_timestamp ELSE NULL END WHERE order_id=$1",array($id,$action === 'retry' ? 'queued':'sent'));
            $this->event($id,$action,$actor,'Afsendelsesstatus kontrolleret af bruger.');
        });
    }
}

/** @return ReinvoicingAutomation|null Uses the caller's authenticated tenant. */
function reinvoicing_service(): ?ReinvoicingAutomation
{
    if (in_array($GLOBALS['db_type'] ?? '',array('mysql','mysqli'),true)) {
        return null;
    }
    return new ReinvoicingAutomation($GLOBALS['connection'],(string)$GLOBALS['db'],dirname(__DIR__));
}

/** @return void Existing delivery/posting engine, within the caller's transaction. No document is sent here. */
function reinvoicing_book(int $id): void
{
    $GLOBALS['baseCurrency'] = get_settings_value('baseCurrency','globals','') ?: 'DKK';
    $result = levering($id,'on','on','on');
    if ($result !== 'OK') {
        throw new RuntimeException((string)$result);
    }
    $result = bogfor($id,'on','on',true);
    if ($result !== 'OK') {
        throw new RuntimeException((string)$result);
    }
    $order = db_fetch_array(db_select("SELECT status FROM ordrer WHERE id=$id",__FILE__));
    if ((int)$order['status'] === 3) {
        $result = bogfor_nu($id,'webservice');
        if ($result !== 'OK') {
            throw new RuntimeException((string)$result);
        }
    }
}
