<?php
// systemdata/reinvoicingAutomation.php — ver 5.1.1 — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Add opt-in recurring invoicing settings, due preview and delivery recovery in the sales settings.
// 20261205 CDX/ASR Explain every scheduling and invoicing choice with help available on hover, click and keyboard focus.
// 20261205 CDX/ASR Place help after each control and use the shared settings field design.
// 20261205 CDX/ASR Use the standard settings rows, switches, sections and shared unsaved-change/save-bar behaviour.
// 20261206 CDX/ASR Label the history as recent invoices plus every unresolved delivery.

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
$configureDisabled = !$installed || !$canConfigure;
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
$fieldLabels = array('enabled'=>'Automatisk genfakturering','start_date'=>'Medtag genfaktureringsdatoer fra','run_time'=>'Kør dagligt efter kl. (dansk tid)') + $choiceLabels;
$fieldHelp = array(
    'enabled'=>'Slå til for at lade den planlagte kørsel oprette nye fakturaer efter dine valg. Gem starter ikke en kørsel med det samme. Slå fra sætter også ventende afsendelser på pause; en afsendelse, der allerede er startet, kan dog færdiggøres.',
    'start_date'=>'Kun fakturaer med genfaktureringsdato på eller efter denne dato medtages. Fremtidige datoer afventer deres tur. Vælger du en dato tilbage i tiden, kan manglende perioder blive faktureret. Kontrollér derfor listen nedenfor, før du slår automatikken til.',
    'run_time'=>'Kørslen må starte efter dette tidspunkt i dansk tid, også ved skift mellem sommer- og vintertid. Det præcise starttidspunkt afhænger af serverens planlagte kørsel.',
    'org_nr'=>'Slået til: Den nye faktura beholder det oprindelige ordrenummer. Slået fra: Den får et nyt ordrenummer. Fakturanummeret tildeles stadig ved bogføring.',
    'komplet'=>'Slået til: De nye fakturaer bogføres og sendes automatisk med den afsendelsesmetode, der er valgt på fakturaen. Print og andre manuelle valg kræver fortsat behandling. Slået fra: Der oprettes kladder, som du selv skal bogføre og sende. Eksisterende kladder behandles ikke automatisk, hvis du senere slår valget til.',
    'fakt_dato'=>'Slået til: Den nye fakturas dato bliver den genfaktureringsdato, der står på den gamle faktura. Slået fra: Fakturadatoen bliver den dag, kørslen sker. Det kan give forskellige datoer, hvis en faktura genfaktureres forsinket.',
    'opdat_pris'=>'Slået til: Salgs- og kostpriser hentes fra varekartoteket, når den nye faktura oprettes. Slået fra: Priserne kopieres fra den gamle faktura. Antal og rabatter kopieres i begge tilfælde.',
    'opdat_text'=>'Slået til: Varebeskrivelserne hentes fra varekartoteket. Slået fra: Beskrivelserne kopieres fra den gamle faktura, så eventuelle tilpassede varetekster bevares.',
    'slet_gfdato'=>'Slået til: Genfaktureringsdatoen fjernes på den gamle faktura. Den nye faktura får næste dato, så forløbet fortsætter derfra. Ved månedlig genfakturering den 6. december får den nye faktura fx næste dato den 6. januar. Slået fra: Datoen bevares også på den gamle faktura. Den samme periode oprettes ikke igen.'
);
ob_end_flush();
$notes = $flash ? '<div class="st-flash st-flash-' . st_h($flash[0]) . '" role="status">' . st_h($flash[1]) . '</div>' : '';
settings_layout_open(array('at'=>'sales.reinvoicing','title'=>$title,'lead'=>$regnskab,'notes'=>$notes,'kit'=>true,'legacy'=>false));
?>
<link rel="stylesheet" href="../css/reinvoicing-help.css?v=20261205c">
<script>window.SALDI_SETTINGS = <?= json_encode(array('unsavedN'=>mb_convert_encoding(st_txt(6043), 'UTF-8', st_charset()),'unsaved1'=>mb_convert_encoding(st_txt(6044), 'UTF-8', st_charset())), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="../javascript/settingsSection.js?v=20261205" defer></script>
<script src="../javascript/reinvoicing-help.js?v=20261205" defer></script>
<main class="st-form">
  <?php if (!$installed) { ?><div class="st-flash st-flash-err" role="alert"><?= 'Funktionen er ikke installeret i dette regnskab. Regnskabet skal opdateres og bruge PostgreSQL.' ?></div><?php } ?>
  <?php if ($config['enabled'] && !$config['armed']) { ?><div class="st-flash" role="alert"><?= 'Indstillingen stammer fra en anden installation. Gem den her for at aktivere kørslen.' ?> <?php if (!$configureDisabled) { ?><button class="st-btn" type="submit" form="st-form"><?= 'Gem indstillinger' ?></button><?php } ?></div><?php } ?>
  <form class="st-form" id="st-form" method="post">
    <input type="hidden" name="csrf_token" value="<?= st_h($csrf) ?>"><input type="hidden" name="ledger" value="<?= st_h($db) ?>"><input type="hidden" name="action" value="configure">
    <?php foreach (array('schedule'=>array_slice($fieldLabels, 0, 3, true),'invoicing'=>$choiceLabels) as $group=>$fields) { ?>
    <section class="st-sect">
      <h2><?php if ($group === 'schedule') { ?><?= 'Planlagt kørsel' ?><?php } else { ?><?= 'Fakturering og afsendelse' ?><?php } ?></h2>
      <?php if ($group === 'schedule') { ?><p><?= 'Brug de samme valg som ved manuel genfakturering. Intervallet og næste dato hentes fra den seneste faktura i hvert forløb.' ?></p><?php } ?>
      <div class="st-card">
        <?php foreach ($fields as $key=>$label) { $isDate = $key === 'start_date' || $key === 'run_time'; $on = $key === 'enabled' ? $config['enabled'] : (!$isDate && $config['choices'][$key]); ?>
        <div class="st-field st-type-<?= $isDate ? 'date' : 'bool' ?>" id="setting-<?= st_h($key) ?>" data-key="<?= st_h($key) ?>">
          <div class="st-tx">
            <span class="st-labelrow">
              <label class="st-label" id="label-<?= st_h($key) ?>" for="ri-<?= st_h($key) ?>"><?php if ($key === 'enabled') { ?><?= 'Automatisk genfakturering' ?><?php } elseif ($key === 'start_date') { ?><?= 'Medtag genfaktureringsdatoer fra' ?><?php } elseif ($key === 'run_time') { ?><?= 'Kør dagligt efter kl. (dansk tid)' ?><?php } else { ?><?= st_h($label) ?><?php } ?></label>
              <i class="st-chg" aria-hidden="true"></i>
            </span>
            <?php if ($key === 'start_date') { ?><span class="st-help"><?= 'Ældre datoer springes over. En dato tilbage i tiden medtager også manglende perioder; kontrollér listen nedenfor, før du aktiverer kørslen.' ?></span><?php } ?>
          </div>
          <div class="st-ctl ri-control-help">
            <?php if ($isDate) { ?>
            <input class="st-input st-input-short st-input-date" id="ri-<?= st_h($key) ?>" type="<?= $key === 'start_date' ? 'date' : 'time' ?>" name="<?= st_h($key) ?>" required value="<?= st_h($config[$key]) ?>" data-control<?= $configureDisabled ? ' disabled' : '' ?>>
            <?php } else { ?>
            <button type="button" role="switch" class="st-switch" id="ri-<?= st_h($key) ?>" aria-checked="<?= $on ? 'true' : 'false' ?>" aria-labelledby="label-<?= st_h($key) ?>"<?= $configureDisabled ? ' disabled' : '' ?>><span></span></button>
            <input type="hidden" name="<?= st_h($key) ?>" value="<?= $on ? '1' : '0' ?>" data-control<?= $configureDisabled ? ' disabled' : '' ?>>
            <?php } ?>
            <details class="ri-help">
              <summary class="st-qhelp" aria-label="<?= st_h('Hjælp: ' . $label) ?>" aria-describedby="ri-help-<?= st_h($key) ?>">?</summary>
              <div class="ri-help-text" id="ri-help-<?= st_h($key) ?>" role="tooltip"><?= st_h($fieldHelp[$key]) ?></div>
            </details>
          </div>
        </div>
        <?php } ?>
      </div>
      <?php if ($group === 'invoicing') { ?>
      <p><?= 'Uden komplet fakturering oprettes kladder til manuel behandling. Eksisterende kladder behandles fortsat manuelt, hvis du senere slår komplet fakturering til. Når forvalgt fakturadato er slået fra, bruges kørselsdatoen.' ?></p>
      <p><?= 'Afsendelsen følger fakturaens valgte metode: almindelig fakturamail, betalingslink, Digitalt/NemHandel eller OIOUBL. PBS lægges i den eksisterende leverance. Print og andre manuelle valg kræver fortsat behandling.' ?></p>
      <?php } ?>
    </section>
    <?php } ?>
    <?php if (!$configureDisabled) { ?>
    <footer class="st-savebar" id="st-savebar" hidden>
      <div class="st-savebar-in">
        <span class="st-status"><i class="st-dotw st-dot-warn" aria-hidden="true"></i><span id="st-status" role="status"></span></span>
        <span class="st-savebar-btns"><kbd aria-hidden="true">Ctrl S</kbd><button type="button" class="st-btn st-btn-quiet" id="st-undo" disabled><?= st_t(159) ?></button><button type="submit" class="st-btn st-btn-primary" id="st-save"><?= 'Gem indstillinger' ?></button></span>
      </div>
    </footer>
    <?php } ?>
  </form>
  <section class="st-sect">
    <h2><?= 'Kørselsstatus' ?></h2>
    <p><?= 'Planlagt kørsel skal tilknyttes regnskabet af administratoren. Gem starter ikke en kørsel. Slår du funktionen fra, sættes ventende afsendelser på pause; en allerede startet afsendelse kan færdiggøres.' ?></p>
    <div class="st-card"><div class="st-field"><span class="st-label"><?= 'Seneste kørsel: ' ?></span><span class="st-info"><?= st_h($config['last_run'] ?: 'Ingen endnu') ?></span></div></div>
    <?php if ($config['last_error']) { ?><div class="st-flash st-flash-err" role="alert" style="white-space:pre-line"><?= st_h($config['last_error']) ?></div><?php } ?>
  </section>
  <section class="st-sect">
    <h2><?= 'Klar efter de gemte indstillinger' ?></h2>
    <p><?= 'Listen viser fakturaer med genfaktureringsdato til og med i dag. At åbne siden opretter og sender ingen fakturaer.' ?></p>
    <div class="st-card st-rows">
    <?php if (!$preview) { ?><p class="st-list-empty"><?= 'Ingen fakturaer er klar til genfakturering.' ?></p><?php } else { ?>
    <table class="st-rt"><thead><tr><th><?= 'Faktura' ?></th><th><?= 'Kunde' ?></th><th><?= 'Genfaktureringsdato' ?></th><th><?= 'Afsendelse' ?></th><th><?= 'Status' ?></th></tr></thead><tbody>
    <?php foreach ($preview as $row) { ?>
    <tr><td><a href="../debitor/ordre.php?id=<?= (int)$row['id'] ?>"><?= st_h($row['fakturanr']) ?></a></td><td><?= st_h($row['firmanavn']) ?></td><td><?= st_h($row['nextfakt']) ?></td><td><?= st_h(reinvoicing_channel($row)) ?></td><td><?= st_h($row['reason'] ?: 'Klar') ?></td></tr>
    <?php } ?></tbody></table><?php } ?>
    </div>
  </section>
  <section class="st-sect">
    <h2><?= 'Seneste genfaktureringer og uafklarede afsendelser' ?></h2>
    <div class="st-card st-rows">
    <?php if (!$jobs) { ?><p class="st-list-empty"><?= 'Der er endnu ingen automatiske genfaktureringer.' ?></p><?php } else { ?>
    <table class="st-rt"><thead><tr><th><?= 'Faktura / kladde' ?></th><th><?= 'Kunde' ?></th><th><?= 'Status' ?></th><th><?= 'Handling' ?></th></tr></thead><tbody>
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
    </div>
  </section>
</main>
<?php settings_layout_close(); ?>
