<?php
// systemdata/reinvoicingAutomation.php — ver 5.1.1 — 2026.12.05
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Add opt-in recurring invoicing settings, due preview and delivery recovery in the sales settings.

/**
 * Injected by connect.php and online.php below:
 * @var string $db
 * @var string $brugernavn
 * @var string $regnskab
 */
session_start();
$s_id = session_id();
ob_start();
$title = 'Automatisk genfakturering';
$css = '../css/unified-components.css?v=20261108';
$modulnr = 0;
$permission_key = 'settings.sales';
require __DIR__ . '/../includes/connect.php';
require __DIR__ . '/../includes/online.php';
require_once __DIR__ . '/../includes/std_func.php';
require_once __DIR__ . '/../includes/settings/components.php';
require_once __DIR__ . '/settingsRegistry.php';
require_once __DIR__ . '/../includes/settings/layout.php';
require_once __DIR__ . '/../includes/reinvoicingActions.php';
require_once __DIR__ . '/../includes/reinvoicingDelivery.php';

$service = reinvoicing_service();
$installed = $service && $service->installed();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['csrf_token'];
$canWrite = perm_can('debitor.ordre', 'write');
$canConfigure = $canWrite && perm_can('settings.sales', 'write');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!$service) {
            throw new RuntimeException('Automatisk genfakturering kræver PostgreSQL.');
        }
        $_SESSION['reinvoicing_flash'] = array('ok', reinvoicing_action($service, $_POST, $csrf, $db, $brugernavn, $canWrite, $canConfigure));
    } catch (Throwable $error) {
        $_SESSION['reinvoicing_flash'] = array('err', $error->getMessage());
    }
    ob_end_clean();
    header('Location: reinvoicingAutomation.php', true, 303);
    exit;
}
$config = $service ? $service->config() : array('enabled'=>false,'armed'=>false,'start_date'=>date('Y-m-d'),'run_time'=>'08:00','choices'=>ReinvoicingAutomation::choices(),'last_run'=>null,'last_error'=>'');
$canReadOrders = perm_can('debitor.ordre', 'read');
$preview = $installed && $canReadOrders ? $service->preview() : array();
$jobs = $installed && $canReadOrders ? $service->jobs() : array();
$flash = $_SESSION['reinvoicing_flash'] ?? null;
unset($_SESSION['reinvoicing_flash']);
$labels = array('draft'=>'Kladde til behandling','queued'=>'Afventer afsendelse','sending'=>'Afsendelse skal kontrolleres','uncertain'=>'Afsendelse skal kontrolleres','held'=>'På pause','sent'=>'Afsendt','accepted'=>'Overdraget til e-fakturaudbyder','pbs'=>'Lagt i PBS-leverance','manual_delivery'=>'Afventer manuel afsendelse');
$choiceLabels = array('org_nr'=>'Brug originalt ordrenummer','komplet'=>'Komplet fakturering: bogfør og send','fakt_dato'=>'Brug den forvalgte genfaktureringsdato som fakturadato','opdat_pris'=>'Opdater priser fra varekartoteket','opdat_text'=>'Opdater varetekster fra varekartoteket','slet_gfdato'=>'Ryd genfaktureringsdatoen på den gamle faktura');
ob_end_flush();
$notes = $flash ? '<div class="st-flash st-flash-' . st_h($flash[0]) . '" role="status">' . st_h($flash[1]) . '</div>' : '';
settings_layout_open(array('at'=>'sales.reinvoicing','title'=>$title,'lead'=>$regnskab,'notes'=>$notes,'legacy'=>false));
?>
<main class="st-form">
  <section class="st-card" style="padding:24px">
    <h2><?= 'Automatisk genfakturering' ?></h2>
    <p><?= 'Brug de samme valg som ved manuel genfakturering. Intervallet og næste dato hentes fra den seneste faktura i hvert forløb.' ?></p>
    <?php if (!$installed) { ?><p role="alert"><?= 'Funktionen er ikke installeret i dette regnskab. Regnskabet skal opdateres og bruge PostgreSQL.' ?></p><?php } ?>
    <?php if ($config['enabled'] && !$config['armed']) { ?><p role="alert"><?= 'Indstillingen stammer fra en anden installation. Gem den her for at aktivere kørslen.' ?></p><?php } ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= st_h($csrf) ?>"><input type="hidden" name="ledger" value="<?= st_h($db) ?>"><input type="hidden" name="action" value="configure">
      <fieldset style="border:0;padding:0"<?= !$installed || !$canConfigure ? ' disabled' : '' ?>>
        <legend><?= 'Planlagt kørsel' ?></legend>
        <p><label><?= 'Automatisk genfakturering' ?> <select name="enabled"><option value="0"<?= !$config['enabled'] ? ' selected' : '' ?>><?= 'Slået fra' ?></option><option value="1"<?= $config['enabled'] ? ' selected' : '' ?>><?= 'Slået til' ?></option></select></label></p>
        <p><label><?= 'Medtag genfaktureringsdatoer fra' ?> <input type="date" name="start_date" required value="<?= st_h($config['start_date']) ?>"></label></p>
        <p><?= 'Ældre datoer springes over. En dato tilbage i tiden medtager også manglende perioder; kontrollér listen nedenfor, før du aktiverer kørslen.' ?></p>
        <p><label><?= 'Kør dagligt efter kl. (dansk tid)' ?> <input type="time" name="run_time" required value="<?= st_h($config['run_time']) ?>"></label></p>
        <?php foreach ($choiceLabels as $key=>$label) { ?>
        <p><label><?= st_h($label) ?> <select name="<?= st_h($key) ?>"><option value="1"<?= $config['choices'][$key] ? ' selected' : '' ?>><?= 'Ja' ?></option><option value="0"<?= !$config['choices'][$key] ? ' selected' : '' ?>><?= 'Nej' ?></option></select></label></p>
        <?php } ?>
        <p><?= 'Uden komplet fakturering oprettes kladder til manuel behandling. Eksisterende kladder behandles fortsat manuelt, hvis du senere slår komplet fakturering til. Når forvalgt fakturadato er slået fra, bruges kørselsdatoen.' ?></p>
        <p><?= 'Afsendelsen følger fakturaens valgte metode: almindelig fakturamail, betalingslink, Digitalt/NemHandel eller OIOUBL. PBS lægges i den eksisterende leverance. Print og andre manuelle valg kræver fortsat behandling.' ?></p>
        <button class="st-btn st-btn-primary" type="submit"><?= 'Gem indstillinger' ?></button>
      </fieldset>
    </form>
    <p><?= 'Planlagt kørsel skal tilknyttes regnskabet af administratoren. Gem starter ikke en kørsel. Slår du funktionen fra, sættes ventende afsendelser på pause; en allerede startet afsendelse kan færdiggøres.' ?></p>
    <p><?= 'Seneste kørsel: ' ?><?= st_h($config['last_run'] ?: 'Ingen endnu') ?></p>
    <?php if ($config['last_error']) { ?><p role="alert" style="white-space:pre-line"><?= st_h($config['last_error']) ?></p><?php } ?>
  </section>
  <section class="st-card" style="padding:24px;overflow-x:auto">
    <h2><?= 'Klar efter de gemte indstillinger' ?></h2>
    <p><?= 'Listen viser fakturaer med genfaktureringsdato til og med i dag. At åbne siden opretter og sender ingen fakturaer.' ?></p>
    <?php if (!$preview) { ?><p><?= 'Ingen fakturaer er klar til genfakturering.' ?></p><?php } else { ?>
    <table style="width:100%;text-align:left"><thead><tr><th><?= 'Faktura' ?></th><th><?= 'Kunde' ?></th><th><?= 'Genfaktureringsdato' ?></th><th><?= 'Afsendelse' ?></th><th><?= 'Status' ?></th></tr></thead><tbody>
    <?php foreach ($preview as $row) { ?>
    <tr><td><a href="../debitor/ordre.php?id=<?= (int)$row['id'] ?>"><?= st_h($row['fakturanr']) ?></a></td><td><?= st_h($row['firmanavn']) ?></td><td><?= st_h($row['nextfakt']) ?></td><td><?= st_h(reinvoicing_channel($row)) ?></td><td><?= st_h($row['reason'] ?: 'Klar') ?></td></tr>
    <?php } ?></tbody></table><?php } ?>
  </section>
  <section class="st-card" style="padding:24px;overflow-x:auto">
    <h2><?= 'Seneste 100 genfaktureringer' ?></h2>
    <?php if (!$jobs) { ?><p><?= 'Der er endnu ingen automatiske genfaktureringer.' ?></p><?php } else { ?>
    <table style="width:100%;text-align:left"><thead><tr><th><?= 'Faktura / kladde' ?></th><th><?= 'Kunde' ?></th><th><?= 'Status' ?></th><th><?= 'Handling' ?></th></tr></thead><tbody>
    <?php foreach ($jobs as $job) { $deleted = $job['deleted'] === 't'; ?>
    <tr><td><?php if ($deleted) { ?><?= 'Slettet — perioden genoprettes ikke automatisk' ?><?php } else { ?><a href="../debitor/ordre.php?id=<?= (int)$job['order_id'] ?>"><?= st_h($job['fakturanr'] ?: $job['order_id']) ?></a><?php } ?></td><td><?= st_h($job['firmanavn']) ?></td>
      <td><?= st_h($labels[$job['state']] ?? $job['state']) ?><?php if ($job['digital_status']) { ?><br><?= st_h($job['digital_status']) ?><?php } ?><?php if ($job['error']) { ?><br><?= st_h($job['error']) ?><?php } ?></td>
      <td><?php if ($canWrite && !$deleted && in_array($job['state'], array('uncertain','sending','held','manual_delivery'), true)) { ?>
        <?php foreach (array('retry'=>'Godkend nyt afsendelsesforsøg','confirm_sent'=>'Registrér som afsendt') as $action=>$label) { ?>
        <form method="post" style="margin:12px 0"><input type="hidden" name="csrf_token" value="<?= st_h($csrf) ?>"><input type="hidden" name="ledger" value="<?= st_h($db) ?>"><input type="hidden" name="order_id" value="<?= (int)$job['order_id'] ?>"><input type="hidden" name="action" value="<?= st_h($action) ?>">
          <label style="display:block"><input type="checkbox" required name="checked_<?= st_h($action) ?>" value="yes"> <?= st_h($action === 'retry' ? 'Jeg har kontrolleret hos mailserveren eller udbyderen, at fakturaen ikke er afsendt.' : 'Jeg har kontrolleret, at fakturaen er afsendt.') ?></label>
          <button class="st-btn"<?= $action === 'retry' && (!$config['enabled'] || !$config['armed'] || !$config['choices']['komplet']) ? ' disabled' : '' ?>><?= st_h($label) ?></button>
        </form>
        <?php } ?><?php } ?></td></tr>
    <?php } ?></tbody></table><?php } ?>
  </section>
</main>
<?php settings_layout_close(); ?>
