<?php
// includes/reinvoicingDelivery.php — ver 5.1.1 — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Deliver recurring invoices through ordinary PDF mail, Stripe links, EasyUBL, OIOUBL or the existing PBS batch.
// 20261206 CDX/ASR Preflight receiver identifiers and require a public URL for unattended EasyUBL company updates.
// 20261206 CDX/ASR Validate Danish GLN receivers with the shared CVR rules before posting.

require_once __DIR__ . '/reinvoicingGuard.php';

/** @return string Public callback URL, independent of the worker's synthetic request path. */
function reinvoicing_easyubl_webhook(): string
{
    $row = db_fetch_array(db_select("SELECT var_value FROM settings WHERE var_grp='easyUBL' AND var_name='public_base_url'", __FILE__));
    $base = trim((string)($row['var_value'] ?? ''));
    if ($base === '') {
        $row = db_fetch_array(db_select("SELECT var_value FROM settings WHERE var_grp='stripe' AND var_name='public_base_url'", __FILE__));
        $base = trim((string)($row['var_value'] ?? ''));
    }
    $url = parse_url($base);
    if (!filter_var($base, FILTER_VALIDATE_URL) || !$url || ($url['scheme'] ?? '') !== 'https' || empty($url['host'])
        || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
        throw new RuntimeException('Angiv installationens offentlige HTTPS-adresse i easyUBL.public_base_url før automatisk virksomhedsopdatering.');
    }
    return rtrim($base, '/') . '/debitor/easyUBL.php';
}

/** @return string Existing delivery choice; old PBS variants share the same batch implementation. */
function reinvoicing_channel(array $order): string
{
    $channel = trim((string)($order['udskriv_til'] ?? ''));
    if (strpos($channel, 'PBS') === 0 || !empty($order['pbs'])) {
        return 'PBS';
    }
    return $channel ?: (!empty($order['mail_fakt']) ? 'email' : 'PDF');
}

/** @return string Read-only preflight, without requiring Stripe for ordinary mail or electronic invoicing. */
function reinvoicing_delivery_reason(array $order): string
{
    $channel = reinvoicing_channel($order);
    if (in_array($channel,array('email','Link','Stripe'),true)) {
        $recipients = preg_split('/[;,]/',(string)$order['email']);
        foreach ($recipients as $email) {
            if (!filter_var(trim($email),FILTER_VALIDATE_EMAIL)) {
                return 'Fakturaen mangler en gyldig mailadresse.';
            }
        }
        return '';
    }
    if ($channel === 'Digitalt') {
        $row = db_fetch_array(db_select("SELECT var_value FROM settings WHERE var_grp='easyUBL' AND var_name='apiKey'",__FILE__));
        if (trim((string)($row['var_value'] ?? '')) === '') {
            return 'Opsæt Digitalt/NemHandel under Integrationer før automatisk afsendelse.';
        }
        $company = db_fetch_array(db_select("SELECT var_value FROM settings WHERE var_grp='easyUBL' AND var_name='companyID'",__FILE__));
        if (empty($company['var_value'])) {
            return 'Aktivér virksomheden hos Digitalt/NemHandel før automatisk afsendelse.';
        }
        $customerId = (int)($order['konto_id'] ?? 0);
        $customer = db_fetch_array(db_select("SELECT ean,cvrnr FROM adresser WHERE id=$customerId", __FILE__)) ?: array();
        require_once __DIR__ . '/stdFunc/einvoiceCvr.php';
        $ean = trim((string)($order['ean'] ?? '')) ?: trim((string)($customer['ean'] ?? ''));
        $cvr = einvoice_cvr_present($order['cvrnr'] ?? '') ? $order['cvrnr'] : ($customer['cvrnr'] ?? '');
        if ($ean === '' && !einvoice_cvr_present($cvr)) {
            return 'Kunden mangler både CVR-nummer og EAN/GLN-nummer.';
        }
        if (einvoice_cvr_missing($ean, $cvr, $order['land'] ?? '')) {
            return 'Modtageren har EAN/GLN-nummer, men mangler CVR-nummer. Ret ordren eller debitorkortet før automatisk afsendelse.';
        }
        $updated = db_fetch_array(db_select("SELECT var_value FROM settings WHERE var_grp='easyUBL' AND var_name='updatedCompany'", __FILE__));
        if (!$updated) {
            try {
                reinvoicing_easyubl_webhook();
            } catch (RuntimeException $error) {
                return $error->getMessage();
            }
        }
        return '';
    }
    if ($channel === 'oioubl') {
        $row = db_fetch_array(db_select("SELECT box8 FROM grupper WHERE art='DIV' AND kodenr='2'",__FILE__));
        $parts = explode("\t",(string)($row['box8'] ?? ''));
        return count($parts) < 3 || trim($parts[0]) === '' || $parts[1] === '' || $parts[2] === ''
            ? 'Opsæt OIOUBL-afsendelse før automatisk udsendelse. En XML-fil alene er ikke afsendt.' : '';
    }
    if (in_array($channel,array('PBS','PDF','PDF-tekst','localPrint','ingen','historik'),true)) {
        return '';
    }
    return 'Afsendelsesmetoden ' . $channel . ' kræver manuel behandling.';
}

/**
 * Transport adapter. The caller has persisted a sending attempt and committed all posting first.
 * @return array{state:string,channel:string,message?:string} Provider acceptance and PBS export are distinct from a delivered mail.
 */
function reinvoicing_deliver(int $id): array
{
    $row = db_fetch_array(db_select("SELECT * FROM ordrer WHERE id=$id AND art='DO' AND status>=3",__FILE__));
    if (!$row) {
        throw new RuntimeException('Fakturaen findes ikke eller er ikke bogført.');
    }
    $reason = reinvoicing_delivery_reason($row);
    if ($reason !== '') {
        throw new RuntimeException($reason);
    }
    $channel = reinvoicing_channel($row);
    $cwd = getcwd();
    $level = ob_get_level();
    ob_start();
    chdir(__DIR__ . '/../debitor');
    try {
        if (in_array($channel,array('email','Link','Stripe'),true)) {
            require_once __DIR__ . '/formfunk.php';
            require_once __DIR__ . '/var2str.php';
            $GLOBALS['reinvoicing_mail_result'] = null;
            $parent = __DIR__ . '/../temp/' . $GLOBALS['db'];
            if (!is_dir($parent) && !mkdir($parent,0775,true)) {
                throw new RuntimeException('Fakturaens arbejdsmappe kunne ikke oprettes.');
            }
            $work = $parent . '/reinvoice_' . $id . '_' . bin2hex(random_bytes(12));
            if (!mkdir($work,0775)) {
                throw new RuntimeException('Fakturaens arbejdsmappe kunne ikke oprettes.');
            }
            formularprint($id,4,'',$GLOBALS['charset'] ?? 'UTF-8','email',null,$work);
            $delivery = $GLOBALS['reinvoicing_mail_result'];
            $sent = is_array($delivery) && $delivery['error'] === '' && is_string($delivery['result'])
                && ($delivery['result'] === 'OK' || strpos($delivery['result'],'Mail sent to ') === 0);
            if (!$sent) {
                throw new RuntimeException(is_array($delivery) && $delivery['error'] !== '' ? $delivery['error'] : 'Mailafsendelsen er ikke bekræftet. Kontrollér mailserverens log før et nyt forsøg.');
            }
            return array('state'=>'sent','channel'=>$channel);
        }
        if ($channel === 'Digitalt') {
            if (!defined('SALDI_EASYUBL_LIBRARY')) {
                define('SALDI_EASYUBL_LIBRARY',true);
            }
            require_once __DIR__ . '/../debitor/api.php';
            $key = db_fetch_array(db_select("SELECT var_value FROM settings WHERE var_grp='easyUBL' AND var_name='apiKey'",__FILE__));
            $GLOBALS['apiKey'] = $key['var_value'];
            $document = sendInvoice($id,'invoice',array('db_encode'=>$GLOBALS['db_encode'] ?? 'UTF8','sprog_id'=>$GLOBALS['sprog_id'] ?? 1));
            if ((string)$document !== (string)$id) {
                throw new RuntimeException('E-fakturaudbyderen har ikke bekræftet dokumentet.');
            }
            return array('state'=>'accepted','channel'=>'Digitalt','message'=>'Overdraget til e-fakturaudbyderen. Se den digitale status for modtagelsen.');
        }
        if ($channel === 'oioubl') {
            reinvoicing_send_oioubl($id);
            return array('state'=>'accepted','channel'=>'oioubl','message'=>'OIOUBL-filen er overdraget til den konfigurerede udbyder.');
        }
        if ($channel === 'PBS') {
            require_once __DIR__ . '/pbsfunc.php';
            $status = reinvoicing_queue_pbs($id);
            if (!in_array($status['status'], array('i_koe','afventer','betalt'), true)) {
                throw new RuntimeException('Fakturaen kunne ikke lægges i PBS-leverancen.');
            }
            return array('state'=>'pbs','channel'=>'PBS','message'=>$status['status'] === 'betalt'
                ? 'Fakturaen er allerede betalt. Ingen ny PBS-leverance.' : 'Lagt i PBS-leverance. Leverancen afsendes via det eksisterende PBS-forløb.');
        }
        return array('state'=>'manual_delivery','channel'=>$channel,'message'=>'Bogført. Åbn fakturaen for at udskrive eller behandle den manuelt.');
    } finally {
        chdir($cwd);
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        unset($GLOBALS['reinvoicing_mail_result']);
        if (isset($work) && is_dir($work)) {
            foreach (new DirectoryIterator($work) as $file) {
                if ($file->isFile() && !$file->isLink()) {
                    unlink($file->getPathname());
                }
            }
            rmdir($work);
        }
    }
}

/** @return void Use the existing OIOUBL document and configured FTP destination, with a checked upload result. */
function reinvoicing_send_oioubl(int $id): void
{
    global $oioxmlubl;
    require_once __DIR__ . '/oioublfunk.php';
    $settings = db_fetch_array(db_select("SELECT box8 FROM grupper WHERE art='DIV' AND kodenr='2'",__FILE__));
    list($server,$user,$password) = explode("\t",$settings['box8']);
    $url = strpos($server,'://') === false ? 'ftp://' . $server : $server;
    if (!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),array('ftp','ftps'),true)) {
        throw new RuntimeException('OIOUBL-serveren skal bruge FTP eller FTPS.');
    }
    $xml = oioubldoc_faktura($id,'faktura',null);
    if (!is_string($xml) || strpos($xml,'<Invoice') === false) {
        throw new RuntimeException('OIOUBL-fakturaen kunne ikke dannes.');
    }
    $file = tmpfile();
    if (!$file) {
        throw new RuntimeException('OIOUBL-filen kunne ikke klargøres.');
    }
    $curl = curl_init(rtrim($url,'/') . '/doktype-faktura_dokid-' . $id . '.xml');
    try {
        fwrite($file,$xml);
        rewind($file);
        curl_setopt_array($curl,array(CURLOPT_USERPWD=>$user . ':' . $password,CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$file,
            CURLOPT_INFILESIZE=>strlen($xml),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>60));
        $result = curl_exec($curl);
        $code = curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
        if ($result === false || $code < 200 || $code >= 300) {
            throw new RuntimeException('OIOUBL-upload er ikke bekræftet. Kontrollér hos udbyderen før et nyt forsøg.');
        }
    } finally {
        curl_close($curl);
        fclose($file);
    }
}

/** @return array<string,mixed> Existing PBS queue functions, with rollback and lock release also on database errors. */
function reinvoicing_queue_pbs(int $id): array
{
    $connection = $GLOBALS['connection'];
    $nested = pg_transaction_status($connection) !== PGSQL_TRANSACTION_IDLE;
    if (!pbs_laas()) {
        throw new RuntimeException('PBS-leverancen er optaget.');
    }
    $previousFailure = $GLOBALS['db_modify_fejl'] ?? false;
    $GLOBALS['db_modify_fejl'] = false;
    try {
        pg_query($connection,$nested ? 'SAVEPOINT reinvoicing_pbs' : 'BEGIN');
        try {
            $status = db_checked(static function () use ($id) {
                $status = pbs_ordre_status($id);
                if ($status['ordre'] && in_array($status['status'],array('ikke_sendt','afvist'),true)) {
                    if (!pbs_tilfoej($id,$status['sidste'] ? (int)$status['sidste']['id'] : 0)) {
                        throw new RuntimeException('Fakturaen kunne ikke lægges i PBS-leverancen.');
                    }
                }
                return pbs_ordre_status($id);
            });
            pg_query($connection,$nested ? 'RELEASE SAVEPOINT reinvoicing_pbs' : 'COMMIT');
            return $status;
        } catch (Throwable $error) {
            pg_query($connection,$nested ? 'ROLLBACK TO SAVEPOINT reinvoicing_pbs' : 'ROLLBACK');
            throw $error;
        }
    } finally {
        $GLOBALS['db_modify_fejl'] = $previousFailure;
        pbs_frigiv();
    }
}
