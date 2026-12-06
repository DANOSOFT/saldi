<?php
// includes/reinvoiceCopy.php — ver 5.1.1 — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Share recurring invoice copying, preserving line discounts and reverse VAT; lock and claim each period atomically.
// 20261206 CDX/ASR Claim the effective copy date, retain item variants and restore CVR cleanup.
// 20261206 CDX/ASR Keep each manual copy, delivery and posting in one transaction.

require_once __DIR__ . '/reinvoicingGuard.php';

/** @return string New order id and PBS flag; a failed manual candidate leaves no copy or period claim. */
function reinvoicing_manual_copy($id, $orgNr, $invoiceDate, $updatePrice, $updateText, $clearDate, $year, $complete): string
{
    transaktion('begin');
    try {
        $result = db_checked(function () use ($id,$orgNr,$invoiceDate,$updatePrice,$updateText,$clearDate,$year,$complete) {
            $result = genfakt($id,$orgNr,$invoiceDate,$updatePrice,$updateText,$clearDate,$year,true);
            if ($complete) {
                $copyId = (int)explode(',', $result)[0];
                $GLOBALS['reinvoicing_posting_id'] = $copyId;
                try {
                    $status = levering($copyId,'on','on',true);
                    if ($status !== 'OK') {
                        throw new RuntimeException('Ordre ' . (int)$id . ': ' . $status);
                    }
                    $status = bogfor($copyId,'on','on',true);
                    if ($status !== 'OK') {
                        throw new RuntimeException('Ordre ' . (int)$id . ': ' . $status);
                    }
                } finally {
                    unset($GLOBALS['reinvoicing_posting_id']);
                }
            }
            return $result;
        });
        transaktion('commit');
    } catch (Throwable $error) {
        transaktion('rollback');
        throw $error;
    }
    if ($complete) {
        shopSyncDrainQueue();
    }
    return $result;
}

/** @return string Escaped INSERT built only from the fixed table/column lists below. */
function reinvoicing_copy_insert(string $table, array $values): string
{
    $quoted = array_map(static fn($v)=>$v === null ? 'NULL' : "'" . db_escape_string((string)$v) . "'", $values);
    return 'INSERT INTO ' . $table . ' (' . implode(',',array_keys($values)) . ') VALUES (' . implode(',',$quoted) . ')';
}

/**
 * Copy using the manual dialog's choices. All writes and the period claim share one transaction.
 * @return string New order id and PBS flag, separated by a comma.
 */
function genfakt($id, $org_nr, $fakt_dato, $opdat_pris, $opdat_text, $slet_gfdato, $regnaar, $callerOwnsTransaction = false, $runDate = null)
{
    $id = (int)$id;
    $regnaar = (int)$regnaar;
    $runDate = $runDate ?? date('Y-m-d');
    if (!$callerOwnsTransaction) {
        transaktion('begin');
    }
    try {
        return db_checked(function () use ($id,$org_nr,$fakt_dato,$opdat_pris,$opdat_text,$slet_gfdato,$regnaar,$callerOwnsTransaction,$runDate) {
            // Match the ordinary order-number allocator before taking individual row locks.
            if (!$org_nr && !in_array($GLOBALS['db_type'] ?? '', array('mysql','mysqli'), true)) {
                db_modify('LOCK TABLE ordrer IN EXCLUSIVE MODE', __FILE__);
            }
            reinvoicing_copy_lock($id);
            $source = db_fetch_array(db_select("SELECT * FROM ordrer WHERE id=$id AND art='DO'", __FILE__));
            if (!$source) {
                throw new RuntimeException('Den oprindelige faktura findes ikke.');
            }
            $due = $source['nextfakt'] ?: $runDate;
            if (!reinvoicing_valid_date($source['fakturadate']) || !reinvoicing_valid_date($due) || $due <= $source['fakturadate']) {
                throw new RuntimeException('Genfaktureringsdatoen skal ligge efter fakturadatoen.');
            }
            reinvoicing_copy_check($id, $due);
            $account = (int)$source['konto_id'];
            $debtor = db_fetch_array(db_select("SELECT kontonr FROM adresser WHERE id=$account", __FILE__));
            if (!$debtor) {
                throw new RuntimeException('Kunden findes ikke længere.');
            }
            $columns = explode(',', 'ordrenr,konto_id,firmanavn,addr1,addr2,postnr,bynavn,land,betalingsdage,betalingsbet,cvrnr,ean,institution,notes,art,ordredate,momssats,moms,ref,valuta,sprog,kontakt,kundeordnr,lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_land,sum,projekt,email,mail_fakt,pbs,udskriv_til,procenttillag,omvbet');
            $copy = array_intersect_key($source,array_flip($columns));
            $copy['omvbet'] = (string)($copy['omvbet'] ?? '');
            $copy['kontonr'] = $debtor['kontonr'];
            $copy['cvrnr'] = str_replace(' ', '', (string)($copy['cvrnr'] ?? ''));
            if ($copy['cvrnr'] !== '' && !is_numeric(substr($copy['cvrnr'], 2))) {
                $copy['cvrnr'] = '';
                $warning = 'Ugyldigt CVR-nummer fjernet fra genfakturering af ordre ' . $id . '.';
                error_log($warning);
                if (PHP_SAPI !== 'cli') {
                    alert($warning);
                }
            }
            $copy['status'] = 2;
            $copy['fakturadate'] = $fakt_dato ? $due : $runDate;
            $copy['levdate'] = $copy['fakturadate'];
            $copy['nextfakt'] = find_nextfakt($source['fakturadate'],$due);
            if (!reinvoicing_valid_date($copy['nextfakt']) || $copy['nextfakt'] <= $copy['fakturadate']) {
                throw new RuntimeException('Næste genfaktureringsdato er passeret. Brug den forvalgte fakturadato, eller ret datoerne på den oprindelige faktura.');
            }
            if (!$org_nr) {
                if (in_array($GLOBALS['db_type'] ?? '', array('mysql','mysqli'), true)) {
                    $number = db_fetch_array(db_select("SELECT COALESCE(MAX(ordrenr),0)+1 AS nr FROM ordrer WHERE art IN ('DO','DK')",__FILE__));
                    $copy['ordrenr'] = (int)$number['nr'];
                } else {
                    $copy['ordrenr'] = get_next_order_number('DO', false);
                }
            }
            if (in_array($copy['udskriv_til'],array('email','Link','Stripe'),true)) {
                require_once __DIR__ . '/stripeIncludes/stripeEnrol.php';
                $copy['udskriv_til'] = stripe_enrolled_copy_delivery($source, $copy['fakturadate']);
            }
            $newId = reinvoicing_insert_order(reinvoicing_copy_insert('ordrer',$copy));
            $sum = 0;
            $lines = db_select("SELECT * FROM ordrelinjer WHERE ordre_id=$id AND (kdo!='on' or kdo is NULL) ORDER BY posnr", __FILE__);
            while ($line = db_fetch_array($lines)) {
                $itemId = (int)$line['vare_id'];
                if (!$itemId) {
                    db_modify(reinvoicing_copy_insert('ordrelinjer',array('ordre_id'=>$newId,'posnr'=>(int)$line['posnr'],'beskrivelse'=>$line['beskrivelse'])),__FILE__);
                    continue;
                }
                $item = db_fetch_array(db_select("SELECT varenr,gruppe,salgspris,kostpris,beskrivelse FROM varer WHERE id=$itemId",__FILE__));
                if (!$item) {
                    throw new RuntimeException('En vare på fakturaen er slettet.');
                }
                $groupId = (int)$item['gruppe'];
                $group = db_fetch_array(db_select("SELECT box4,box7 FROM grupper WHERE art='VG' AND kodenr='$groupId' AND fiscal_year=$regnaar",__FILE__));
                if (!$group) {
                    throw new RuntimeException('Varegruppen mangler i fakturaens regnskabsår.');
                }
                $posting = (int)$group['box4'];
                $vat = 0;
                $vatAccount = 0;
                if ($posting && !$group['box7']) {
                    $account = db_fetch_array(db_select("SELECT moms FROM kontoplan WHERE kontonr=$posting AND regnskabsaar=$regnaar",__FILE__));
                    $vatCode = trim((string)($account['moms'] ?? ''));
                    if ($vatCode !== '') {
                        $vatGroup = db_escape_string(substr($vatCode,1));
                        $tax = db_fetch_array(db_select("SELECT box1,box2 FROM grupper WHERE art='SM' AND kodenr='$vatGroup'",__FILE__));
                        $vatAccount = (int)($tax['box1'] ?? 0);
                        $vat = (float)($tax['box2'] ?? 0);
                    } else {
                        $vat = (float)$source['momssats'];
                    }
                }
                if (!$group['box7'] && !$vatAccount && $vat) {
                    throw new RuntimeException("Momskontoen mangler for varegruppe $groupId i regnskabsår $regnaar.");
                }
                $columns = explode(',', 'posnr,vare_id,variant_id,enhed,antal,rabat,rabatart,procent,lev_varenr,omvbet,samlevare,projekt');
                $newLine = array_intersect_key($line,array_flip($columns));
                $newLine['omvbet'] = (string)($newLine['omvbet'] ?? '');
                $newLine['rabatart'] = (string)($newLine['rabatart'] ?? '');
                $newLine += array('ordre_id'=>$newId,'varenr'=>$item['varenr'],'beskrivelse'=>$opdat_text ? $item['beskrivelse'] : $line['beskrivelse'],
                    'pris'=>(float)($opdat_pris ? $item['salgspris'] : $line['pris']), 'kostpris'=>(float)($opdat_pris ? $item['kostpris'] : $line['kostpris']),
                    'momsfri'=>$group['box7'],'leveres'=>$line['antal'],'bogf_konto'=>$posting);
                db_modify(reinvoicing_copy_insert('ordrelinjer',$newLine),__FILE__);
                $net = $newLine['pris'] - ($line['rabatart'] === 'amount' ? (float)$line['rabat'] : $newLine['pris'] * (float)$line['rabat'] / 100);
                $sum += (float)$line['antal'] * $net;
            }
            if ($opdat_pris) {
                db_modify("UPDATE ordrer SET sum=" . (float)$sum . " WHERE id=$newId",__FILE__);
            }
            reinvoicing_copy_record($id,$due,$newId);
            if ($slet_gfdato) {
                db_modify("UPDATE ordrer SET nextfakt=NULL WHERE id=$id",__FILE__);
            }
            if (!$callerOwnsTransaction) {
                transaktion('commit');
            }
            return $newId . ',' . $source['pbs'];
        });
    } catch (Throwable $error) {
        if (!$callerOwnsTransaction) {
            transaktion('rollback');
        }
        throw $error;
    }
}
