<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
//
// -----------debitor/bogfor.php--------ver 5.1.1----2026.11.12----------
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg.
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
//
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med saldi.dk aps eller anden rettighedshaver til programmet.
//
// Programmet er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// En dansk oversaettelse af licensen kan laeses her:
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
//  --------------------------------------------------------------------------
//
// 2013.05.06 Tilføjet transaktionskontrol.
// 2015.03.05 Betalinger indsættes nu i POS_betalinger hvis betingelser er opfyldt - søg pos_betalinger
// 20260706 CX/PHR Rollback transaction before alert/redirect when bogfor() returns an error
// 20261028 CDX/MJ SST-876 Drain deferred webshop updates only after the caller commits successfully.
// 20261110 CDX/ASR Require module write access before this mutation endpoint runs.
// 20261112 CL/MMR SD-815 A regnskab that sends e-invoices through Semantic opens the e-invoice page directly after posting with Digitalt; the first send asks with provider-neutral wording instead of the NemHandel question.
//                 Every other regnskab keeps today's question and behaviour.

@session_start();
$s_id=session_id();

$id=NULL;
if (isset($_GET['id'])) $id = (int)$_GET['id'];

if ($id && $id>0) {
	$modulnr=5;
	include(__DIR__ . '/../includes/connect.php');
	$permission_key = 'debitor.ordre';
	$permission_level = 'write';
	include(__DIR__ . '/../includes/online.php');
	include(__DIR__ . '/../includes/std_func.php');
	include(__DIR__ . '/../includes/ordrefunc.php');
	include(__DIR__ . '/pbsfakt.php');
	include_once(__DIR__ . '/../includes/einvoice/einvoiceStatusView.php');

	$genfakt=if_isset($_GET['genfakt']);
	$pbs=if_isset($_GET['pbs']);
	$digital=if_isset($_GET['digital']);
	$oioubl=if_isset($_GET['oioubl']);
	$mail_fakt=if_isset($_GET['mail_fakt']);
	transaktion('begin');
	$svar=bogfor($id,'');
	
	if ($svar && $svar!='OK') {
		transaktion('rollback');
		echo "Svar $svar<br>";;
		print "<BODY onLoad=\"javascript:alert('$svar')\">";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/ordre.php?id=$id\">";
		exit;
	} else {
		transaktion('commit');
		if (empty($GLOBALS['db_modify_fejl'])) {
			shopSyncDrainQueue();
			shopSyncAlertFailedItems();
		}
	}
	if (!$genfakt) {
		if ($pbs) {
			pbsfakt($id);
			// Check if setting is enabled to automatically send email for PBS invoices
			$qtxt = "select var_value from settings where var_name = 'pbs_auto_email' and var_grp = 'invoice_settings'";
			$r_setting = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			
			if ($r_setting && $r_setting['var_value'] == 'on') {
				// Get order information to check if email should be sent
				$r = db_fetch_array(db_select("select email, status, art from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
				
				if ($r['email'] && $r['status'] >= 3 && $r['art'] == 'DO') {
					// Automatically send invoice as email
					print "<BODY onLoad=\"JavaScript:window.open('formularprint.php?id=$id&formular=4&udskriv_til=email' , '' , '$jsvars');\">";
					print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
					exit;
				}
			}
		} elseif ($oioubl) {
			if ($popup) print "<BODY onLoad=\"JavaScript:window.open('oioubl_dok.php?id=$id&doktype=$oioubl' , '' , '$jsvars');\">";
			else {
				print "<meta http-equiv=\"refresh\" content=\"0;URL=oioubl_dok.php?id=$id&doktype=$oioubl\">";
				exit;
			}
		} elseif ($digital) {
			if (einvoice_ui_semantic_enabled()) {
				// SD-815: sent through Semantic; the page it opens asks before a resend
				print einvoice_send_open_script($id, ($digital == 'faktura') ? 'invoice' : 'creditnote', !einvoice_ui_semantic_registered(), $sprog_id);
			} elseif ($digital == 'faktura') {
				$query = db_select("SELECT * FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
					if(db_num_rows($query) <= 0){
					?>
					<script>
					
					if(confirm('Ved at sende fakture digitalt, vil du blive oprettet i nemhandel') == true)
						window.open('peppol.php?id=<?php echo $id;?>&type=invoice' ,'_blank')
					</script>
					<?php
					}else{
					?>
					<script>
					window.open('peppol.php?id=<?php echo $id;?>&type=invoice' ,'_blank')
					</script>
					<?php
					}
			}else{
				$query = db_select("SELECT * FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
				if(db_num_rows($query) <= 0){
				?>
				<script>
				
				if(confirm("ved at sende faktura/kreditnote digitalt, vil du blive oprettet i nemhandel") == true)
					window.open('peppol.php?id=<?php echo $id;?>&type=creditnote' ,'_blank')
				</script>
				<?php
				}else{
				?>
				<script>
				window.open('peppol.php?id=<?php echo $id;?>&type=creditnote' ,'_blank')
				</script>
				<?php
				}
			}
		} else {
			if ($popup) print "<BODY onLoad=\"JavaScript:window.open('formularprint.php?id=$id&formular=4' , '' , '$jsvars');\">";
			else {
				print "<meta http-equiv=\"refresh\" content=\"0;URL=formularprint.php?id=$id&formular=4\">";
				exit;
			}
		}
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
	}
}
?>
</body></html>

