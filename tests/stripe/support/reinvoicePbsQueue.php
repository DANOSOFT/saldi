<?php
// 20261206 CDX/ASR Competing queue writer for a parent's fresh UUID tenant; no external transport.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../../characterization/support/database/TestDatabase.php';
require_once __DIR__ . '/../../../includes/db_query.php';
require_once __DIR__ . '/../../../includes/std_func.php';
require_once __DIR__ . '/../../../includes/reinvoicingDelivery.php';
require_once __DIR__ . '/../../../includes/pbsfunc.php';
$db=$argv[1];
if (!preg_match('/^t[a-f0-9]{24}$/D',$db)) {
    throw new RuntimeException('An owned test database is required.');
}
$connection=TestDatabase::connect($db);
$db_type='postgresql';
$brugernavn='pbs_queue_fixture';
$bruger_id=0;
$webservice=true;
$_SERVER['REQUEST_URI']='/saldi/debitor/pbsfile.php';
chdir(dirname(__DIR__,3).'/debitor');
$lock=TestDatabase::query($connection,'SELECT pg_try_advisory_lock(hashtext($1)) AS ok',['pbs_liste_'.$db]);
if (pg_fetch_result($lock,0,'ok')!=='f') {
    throw new RuntimeException('The exporter did not retain the queue lock.');
}
echo "blocked\n";
flush();
$status=reinvoicing_queue_pbs((int)$argv[2]);
$row=pg_fetch_assoc(TestDatabase::query($connection,'SELECT liste_id FROM pbs_ordrer WHERE ordre_id=$1',[(int)$argv[2]]));
echo json_encode(['status'=>$status['status'],'batch'=>(int)$row['liste_id']],JSON_THROW_ON_ERROR);
