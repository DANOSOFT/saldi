<?php
//
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/opretfunc.php --- ver 5.1.1 --- 2026-12-11 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261012 CL/NTR Extracted the account-creation logic out of admin/opret.php so
//                 both that admin page and the new api/signup_api.php endpoint can
//                 reuse one implementation. create_regnskab() is presentation-free
//                 (returns a status array, never prints/exits/redirects); the tenant
//                 schema build is opret_build_tenant() (the former opret()), moved
//                 verbatim except that its importfiler/formularimport paths are now
//                 anchored with __DIR__ so they resolve regardless of the entry
//                 script, and the trailing alert/redirect moved to the callers.
// 20261026 CL/LH stripe_events gets the webhook lease columns (claim_token, claimed_at, attempts,
//                event_created), carried over from master's admin/opret.php (#795).
// 20261027 CL/NTR create_regnskab: roll back and return build_failed when a master-row write
//                fails, before the db_modify_fejl reset hides it (CodeRabbit). Fixed the brugere
//                lookup precedence and '*' check, and skip that grant on the sign-up API.
// 20261028 CL/LH MB-73: ordrelinjer.leveret defaults to 0, as includes/betweenUpdates.php sets it on
//                existing accounts (moved here from admin/opret.php with opret_build_tenant()).
// 20261029 CL/MMR SST-841: rentalperiod gets payment_id and payment_url for the server-side Vibrant payment check.
// 20261105 CL/LH betalinger gets openpost_id, the open post a payment pays, as includes/betweenUpdates.php adds it on existing accounts.
// 20261109 CL/MMR SD-815 (draft) A new regnskab gets the table einvoice_sendlog (e-documents sent through Semantic), as includes/betweenUpdates.php creates it on existing accounts.
// 20261110 CDX/NTR Release 5.1.1: create tekst_key and its lookup index for new tenants.
// 20261112 CL/MMR SD-815 A new regnskab also gets einvoice_incoming and the receiver_* columns of einvoice_sendlog, as includes/betweenUpdates.php adds them.
// 20261112 CL/MMR SD-815 On MySQL einvoice_sendlog and einvoice_incoming are utf8mb4, as in includes/betweenUpdates.php.
// 20261117 CL/ASR kassekladde gets ompost_id, the posted line a line written by Tilbagefør reverses, as includes/betweenUpdates.php adds it on existing accounts.
// 20261118 CL/MMR SD-815 A new regnskab's pool_files gets the current schema (as poolUploadEnsureSchema()): norm_amount, manually_edited, source_sha256, the vendor_* columns, a unique filename and the norm_amount index.
//                 Without them every write into the Bilagspulje (poolUploadRegisterFile(): norm_amount, ON CONFLICT (filename)) failed in a regnskab created at 5.1, where opdat_5.0.php never runs (Codex SD-815 round 6).
// 20261211 CL/MMR SD-815 As in SST-1097 (PR #1290): a new regnskab gets the unique filename key on PostgreSQL only, as a utf8mb4 varchar(255) key on MySQL/MariaDB can exceed ROW_FORMAT=COMPACT's 767 bytes and stop the new regnskab.
//                 There the first login adds the key through ensurePoolFilesSchema() (includes/betweenUpdates.php), which tries it on an empty copy first and logs instead of failing.

/**
 * Create a new regnskab: a master `regnskab` row plus a full dedicated tenant
 * database (schema + seed data + the administrator user).
 *
 * Presentation-free: callers render the outcome. Does NOT authenticate — the
 * caller is responsible for authorization (admin/opret.php via its SD-615
 * session gate; api/signup_api.php via its signed-request check).
 *
 * String arguments are interpolated into SQL as-is, so callers MUST pass values
 * already escaped with db_escape_string() (as admin/opret.php and the endpoint
 * both do), matching the pre-existing convention.
 *
 * On return $connection / $db are restored to the master database on every path.
 *
 * @param string $regnskab      escaped regnskab (account) name
 * @param string $brugernavn    escaped administrator username
 * @param string $passwd        administrator password (hashed via saldikrypt)
 * @param string $email         escaped contact email
 * @param int    $posteringer   posting quota
 * @param int    $brugerantal   user quota
 * @param mixed  $std_kto_plan  truthy to seed the standard chart of accounts
 * @param array  $companyFields optional own-company fields: kontakt, firmanavn,
 *                               addr1, addr2, postnr, bynavn, tlf, email, cvrnr
 *                               (all expected pre-escaped). Non-empty => the
 *                               tenant's own 'S' address is seeded from them.
 * @return array{ok:bool,db_id:?int,db:?string,regnskab?:string,error:?string}
 *               error is 'exists' | 'build_failed' on failure.
 */
if (!function_exists('create_regnskab')) {
	function create_regnskab($regnskab, $brugernavn, $passwd, $email, $posteringer, $brugerantal, $std_kto_plan, $companyFields = array()) {
		global $connection, $db, $db_id, $db_type;
		global $sqdb, $sqhost, $squser, $sqpass;

		// Expose the per-request values opret_build_tenant() reads as globals.
		$GLOBALS['regnskab'] = $regnskab;
		$fra_formular = !empty($companyFields);
		$GLOBALS['fra_formular'] = $fra_formular ? '1' : NULL;
		if ($fra_formular) {
			$GLOBALS['kontakt']   = $companyFields['kontakt']   ?? '';
			$GLOBALS['firmanavn'] = $companyFields['firmanavn'] ?? '';
			$GLOBALS['addr1']     = $companyFields['addr1']     ?? '';
			$GLOBALS['addr2']     = $companyFields['addr2']     ?? '';
			$GLOBALS['postnr']    = $companyFields['postnr']    ?? '';
			$GLOBALS['bynavn']    = $companyFields['bynavn']    ?? '';
			$GLOBALS['tlf']       = $companyFields['tlf']       ?? '';
			$GLOBALS['email']     = $companyFields['email']     ?? '';
			$GLOBALS['cvrnr']     = $companyFields['cvrnr']     ?? '';
		}

		// Defensive uniqueness guard (callers also check, but never create twice).
		if (db_fetch_array(db_select("select id from regnskab where regnskab='$regnskab'", __FILE__ . " linje " . __LINE__))) {
			return array('ok' => false, 'db_id' => null, 'db' => null, 'error' => 'exists');
		}

		$brugerantal = (int) $brugerantal;
		$posteringer = (int) $posteringer;

		// --- master-row block: runs while $connection still points at $sqdb ---
		// (kept identical to the former admin/opret.php inline block)
		transaktion('begin');
		db_modify("insert into regnskab (regnskab,dbhost,dbuser,brugerantal,posteringer,email,bilag) values ('$regnskab','$sqhost','$squser','$brugerantal','$posteringer','$email','0')", __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array(db_select("select id from regnskab where regnskab='$regnskab' and dbhost='$sqhost' and dbuser='$squser'", __FILE__ . " linje " . __LINE__));
		$db_id = $row['id'];
		$db = $sqdb . "_" . $row['id'];
		db_modify("update regnskab set db='$db' where id=$row[id]", __FILE__ . " linje " . __LINE__);
		// Skipped on the sign-up API: there $brugernavn is the new account's
		// administrator, so matching it against master users would grant access
		// to whoever happens to share the name.
		if (empty($GLOBALS['webservice'])) {
			$q = db_select("select * from brugere where brugernavn = '$brugernavn'", __FILE__ . " linje " . __LINE__);
			if (($r = db_fetch_array($q)) && isset($r) && $bruger_id = $r['id']) {
				$rettigheder = $r['rettigheder'];
				list($admin, $oprette, $slette, $tmp) = explode(",", $rettigheder, 4);
				$adgang_til = explode(",", $tmp);
				if (!in_array("*", $adgang_til, true)) {
					if (substr($rettigheder, -1) == ",") $rettigheder = $rettigheder . $db_id;
					else $rettigheder = $rettigheder . "," . $db_id;
					db_modify("update brugere set rettigheder='$rettigheder' where id='$bruger_id'", __FILE__ . " linje " . __LINE__);
				}
			}
		}
		// A failed master-row write must stop here: the reset below would
		// otherwise hide it and the tenant build would run against a bad $db.
		if (!empty($GLOBALS['db_modify_fejl']) || empty($db_id)) {
			transaktion('rollback');
			return array('ok' => false, 'db_id' => null, 'db' => null, 'error' => 'build_failed');
		}
		transaktion('commit');

		$tenantDb = $db;
		// Reset the write-failure flag before the tenant build; db_modify()
		// sets it true on a failed write when $webservice is on (SD-595), which
		// is how the sign-up endpoint detects a half-built tenant to roll back.
		$GLOBALS['db_modify_fejl'] = false;

		// --- tenant build: db_create() switches $connection to the new tenant ---
		opret_build_tenant($sqhost, $squser, $sqpass, $db, $brugernavn, $passwd, $std_kto_plan);

		$failed = !empty($GLOBALS['db_modify_fejl']);

		// --- restore the master connection on every path ---
		if (!empty($connection)) db_close($connection);
		$connection = db_connect($sqhost, $squser, $sqpass, $sqdb, __FILE__ . " linje " . __LINE__);
		db_select_database($connection, $sqdb);
		$db = $sqdb;
		$GLOBALS['db'] = $sqdb;

		if ($failed) {
			// Best-effort compensation: CREATE DATABASE is non-transactional, so a
			// mid-build failure leaves an orphan row + partial db. Drop both so the
			// caller sees a clean "nothing created" failure.
			db_modify("DROP DATABASE IF EXISTS $tenantDb", __FILE__ . " linje " . __LINE__);
			db_modify("delete from regnskab where id=" . (int) $db_id, __FILE__ . " linje " . __LINE__);
			return array('ok' => false, 'db_id' => null, 'db' => null, 'error' => 'build_failed');
		}

		return array('ok' => true, 'db_id' => (int) $db_id, 'db' => $tenantDb, 'regnskab' => $regnskab);
	}
}

/**
 * Build the tenant database schema + seed data + administrator user for $db.
 *
 * This is the former admin/opret.php opret(), moved verbatim. The only changes:
 * the importfiler/formularimport file paths are anchored with __DIR__ (so they
 * resolve from any entry script), and the trailing alert/redirect is gone (the
 * caller renders the outcome). db_create($db) switches the global $connection to
 * the new tenant database; everything below runs against that tenant.
 */
if (!function_exists('opret_build_tenant')) {
	function opret_build_tenant ($sqhost,$squser,$sqpass,$db,$brugernavn,$passwd,$std_kto_plan) {
	global $bruger_id,$connection;
	global $db_id,$db_encode,$db_type;
	global $fra_formular,$regnskab;
	global $s_id,$sqdb,$version;
	if ($fra_formular) {
		global $cvrnr,$kontakt,$firmanavn;
		global $addr1,$addr2;
		global $postnr,$bynavn;
		global $tlf,$email;
	}

	$importBase = __DIR__ . '/../importfiler'; // anchor seed-file paths to this file, not the entry script's CWD

	db_create($db);



/*
		############################## 
		function getFiscalYear() {
				
			$fiscalYearStart = strtotime(date('Y') . '-01-01'); // Assuming fiscal year starts on January 1st
			$fiscalYearEnd = strtotime((date('m') >= 1 ? (date('Y') + 1) : date('Y')) . '-12-31');

			// Get the current date as a Unix timestamp
			$currentDate = strtotime(date('Y-m-d'));

			// Check if the current date is within the fiscal year
			if ($currentDate >= $fiscalYearStart && $currentDate <= $fiscalYearEnd) {
				// Current date is in the fiscal year
				return date('Y', $fiscalYearStart);
			} else {
				// Current date is in the next fiscal year
				return date('Y', $fiscalYearEnd);
			}
		}
		##############################



	$fiscalYear  = getFiscalYear();
*/	
/*
	if ($db_type=="mysql" or $db_type=="mysqli") { #RG_mysqli
		db_modify("CREATE DATABASE $db",__FILE__ . " linje " . __LINE__);
		if ($db_type=="mysql") mysql_select_db("$db");
		else mysqli_select_db($connection,$db);
		if ($db_encode=="UTF8") db_modify("SET character_set_client = 'UTF8'",__FILE__ . " linje " . __LINE__);
		else db_modify("SET character_set_client = 'LATIN1'",__FILE__ . " linje " . __LINE__);
	} else {
		if ($db_encode=="UTF8") db_modify("CREATE DATABASE $db encoding = 'UTF8' template template0",__FILE__ . " linje " . __LINE__);
		else db_modify("CREATE DATABASE $db encoding = 'LATIN9' template template0",__FILE__ . " linje " . __LINE__);
#		db_modify("delete from online where session_id='$s_id'",__FILE__ . " linje " . __LINE__);
#		db_modify("insert into online (session_id, brugernavn, db, dbuser, regnskabsaar, logtime) values ('$s_id', '".db_escape_string($brugernavn)."', '$db', '$squser', '1', '".date("U")."')",__FILE__ . " linje " . __LINE__);
		db_close($connection);
		$connection = db_connect ("$sqhost","$squser","$sqpass","$db",__FILE__ . " linje " . __LINE__);
	}
#	include ("../includes/online.php");
*/	

	transaktion("begin");

// Use conditionals to adjust for MySQL vs PostgreSQL
if ($db_type=="mysql" or $db_type=="mysqli") {

	echo '<p style="color: #1E90FF; font-weight: bold;">Installation in progress.... This may take up to 15 minutes. Thank you for your patience.</p>';
    // MySQL-specific adjustments
    $id_column = 'id INT AUTO_INCREMENT NOT NULL';
    $boolean_type = 'TINYINT(1) DEFAULT 0';
    $stripe_active_type = 'TINYINT(1) NOT NULL DEFAULT 1';
    $decimal_type = 'DECIMAL';
    $text_type = 'TEXT';
	$longlat = "`long` $decimal_type(10,6), lat $decimal_type(9,6)";
	$rowValue = "`row`"; //reserved word in mysql, another variable should be considered perhaps.
	$varchar = "VARCHAR";  // MySQL uses VARCHAR
    $quote_offset = "`offset`";
	$column_modifier = '(255)';

} else {
    // PostgreSQL-specific adjustments
    $id_column = 'id SERIAL NOT NULL';
    $boolean_type = 'BOOLEAN DEFAULT FALSE';
    $stripe_active_type = 'BOOLEAN NOT NULL DEFAULT true';
    $decimal_type = 'NUMERIC';
    $text_type = 'TEXT';
	$longlat = "\"long\" $decimal_type(10,6), lat $decimal_type(9,6)";
	$rowValue = "\"row\"";
	$varchar = "CHARACTER VARYING";  // PostgreSQL uses CHARACTER VARYING
    $quote_offset = "\"offset\""; 
	$column_modifier = '';

}


#	db_modify("CREATE SEQUENCE id START 1 INCREMENT 1 MAXVALUE 9223372036854775807 MINVALUE 1 CACHE 1",__FILE__ . " linje " . __LINE__);
	######## Adresser ##########
	$qtxt = "CREATE TABLE adresser ";
	$qtxt.= "($id_column,firmanavn varchar(90),addr1 varchar(60),addr2 varchar(60),postnr varchar(10),";
	$qtxt.= "bynavn varchar(60),land varchar(60),kontakt varchar(60),tlf varchar(60),mobile varchar(15),email varchar(60),";
	$qtxt.= "web varchar(60),bank_navn varchar(60),bank_reg varchar(15),bank_konto varchar(15),bank_fi varchar(15),";
	$qtxt.= "erh varchar(15),swift varchar(15),iban varchar(40),productlimit $decimal_type(15,0),notes text,rabat $decimal_type(15,3),momskonto integer,";
	$qtxt.= "kreditmax $decimal_type(15,3),betalingsbet varchar(15),betalingsdage integer DEFAULT 0,kontonr varchar(30),";
	$qtxt.= "cvrnr varchar(20),ean varchar(20),institution varchar(15),art varchar(2),gruppe integer,rabatgruppe integer,";
	$qtxt.= "kontoansvarlig integer,oprettet date,kontaktet date,kontaktes date,pbs varchar(2),";
	$qtxt.= "pbs_nr text,pbs_date date,mailfakt varchar(2),udskriv_til varchar(10),felt_1 text,felt_2 text,";
	$qtxt.= "felt_3 text,felt_4 text,felt_5 text,vis_lev_addr varchar(2),kontotype varchar(15),fornavn varchar(60),";
	$qtxt.= "efternavn varchar(60),lev_firmanavn varchar(90),lev_fornavn varchar(60),lev_efternavn varchar(60),lev_addr1 varchar(60),"; $qtxt.= "lev_addr2 varchar(60),lev_postnr varchar(15),lev_bynavn varchar(60),lev_land varchar(60),lev_kontakt varchar(60),";
	$qtxt.= "lev_tlf varchar(15),lev_email varchar(60),status varchar(15),lukket varchar(2),stripe_fravalg varchar(2),kategori varchar(15),saldo $decimal_type(15,3),";
	$qtxt.= "invoiced date,mysale varchar(2),hidden varchar(2),medlem text,$longlat,PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	######## Ansatte ########
	db_modify("CREATE TABLE ansatte ($id_column,konto_id integer,navn text,addr1 text,addr2 text,postnr text,bynavn text,tlf text,mobile text,mobil text,privattlf text,initialer text,email text,notes text,cprnr text,posnr integer,afd integer,provision $decimal_type(15,3),nummer integer,loen $decimal_type(15,3),hold integer,lukket varchar(2),bank text,startdate date,slutdate date,gruppe $decimal_type(15,3),extraloen $decimal_type(15,3),trainee text,password text,overtid $decimal_type(1,0),sag_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);

	######## crm ########
	db_modify("CREATE TABLE  crm ($id_column,konto_id int,kontakt_id int,ansat_id int,notat text,notedate date,spor text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);

	######## Brugere ########
	db_modify("CREATE TABLE brugere($id_column,brugernavn text,kode text,email text,twofactor $boolean_type,tmp_kode text,status boolean,regnskabsaar integer,rettigheder text,ansat_id integer,sprog_id integer,language_id integer,ip_address varchar(45),tlf varchar(20),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);

	######## Grupper ########
	db_modify("CREATE TABLE grupper ($id_column,beskrivelse text,kode text,kodenr integer,art text,box1 text,box2 text,box3 text,box4 text,box5 text,box6 text,box7 text,box8 text,box9 text,box10 text,box11 text,box12 text,box13 text,box14 text,fiscal_year integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);

	######## Kassekladde ########
	$qtxt = "CREATE TABLE kassekladde ";
	$qtxt.= "($id_column,bilag integer,transdate date,beskrivelse text,d_type varchar(1),debet $decimal_type(15,0),";
	$qtxt.= "k_type varchar(1),kredit $decimal_type(15,0),faktura text,amount $decimal_type(15,3),kladde_id integer,";
	$qtxt.= "momsfri varchar(2),medarb integer,ansat text,afd integer,projekt text,valuta integer,";
	$qtxt.= "valutakurs $decimal_type(15,3),ordre_id integer,forfaldsdate date,betal_id text,dokument text,";
	// $qtxt.= "saldo $decimal_type(15,3),PRIMARY KEY (id))";
	$qtxt.= "saldo $decimal_type(15,3),pos integer DEFAULT 0,ompost_id integer,PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	// db_modify("CREATE TABLE tmpkassekl (id integer,lobenr integer,bilag text,transdate text,beskrivelse text,d_type text,debet text,k_type text,kredit text,faktura text,amount text,kladde_id integer,momsfri text,afd text,projekt text,ansat text,valuta text,valutakurs text,forfaldsdate text,betal_id text,dokument text)",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE tmpkassekl (id integer,lobenr integer,bilag text,transdate text,beskrivelse text,d_type text,debet text,k_type text,kredit text,faktura text,amount text,kladde_id integer,momsfri text,afd text,projekt text,ansat text,valuta text,valutakurs text,forfaldsdate text,betal_id text,dokument text,pos integer DEFAULT 0)",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE kladdeliste ($id_column,kladdedate date,bogforingsdate date,kladdenote text,bogfort varchar(2),oprettet_af text,bogfort_af text,hvem text,tidspkt text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE kontoplan ($id_column,kontonr $decimal_type(15,0),beskrivelse text,kontotype varchar(1),";
	$qtxt.= "moms text,fra_kto $decimal_type(15,0),til_kto $decimal_type(15,0),lukket varchar(2),primo $decimal_type(15,3),";
	$qtxt.= "saldo $decimal_type(15,3),regnskabsaar integer,genvej varchar(2),overfor_til $decimal_type(15,0),anvendelse text,";
	$qtxt.= "modkonto $decimal_type(15,0),valuta integer,valutakurs $decimal_type(15,4),system_account boolean,account_group integer,";
	$qtxt.= "map_to $decimal_type(15,0),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE kontokort ($id_column,ref_id integer,faktnr integer,refnr integer,beskrivelse text,";
	$qtxt.= "kredit $decimal_type(15,0),debet $decimal_type(15,0),transdate date,PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE ordrer ($id_column,konto_id integer,firmanavn text,addr1 text,addr2 text,postnr text,";
	$qtxt.= "bynavn text,land text,kontakt text,email text,mail_fakt varchar(2),udskriv_til varchar(10),kundeordnr text,";
	$qtxt.= "lev_navn text,lev_addr1 text,lev_addr2 text,lev_postnr text,lev_bynavn text,lev_kontakt text,lev_email varchar(60),lev_land varchar(60),ean text,";
	$qtxt.= "institution text,betalingsbet text,betalingsdage integer,kontonr varchar(30),cvrnr text,art varchar(2),";
	$qtxt.= "valuta text,valutakurs $decimal_type(15,3),sprog text,projekt text,ordredate date,levdate date,fakturadate date,";
	$qtxt.= "notes text,ordrenr integer,sum $decimal_type(15,3),momssats $decimal_type(15,3),status integer,ref text,fakturanr text,";
	$qtxt.= "modtagelse integer,kred_ord_id integer,lev_adr text,kostpris $decimal_type(15,3),moms $decimal_type(15,3),hvem text,performed_by text,";
	$qtxt.= "tidspkt text,betalt varchar(12),nextfakt date,pbs varchar(2),mail varchar(2),mail_cc text,mail_bcc text,";
	$qtxt.= "mail_subj text,mail_text text,felt_1 text,felt_2 text,felt_3 text,felt_4 text,felt_5 text,"; 
	$qtxt.= "vis_lev_addr varchar(2),restordre $decimal_type(2,0), betalings_id text,sag_id integer,tilbudnr $decimal_type(15,0),";
	$qtxt.= "datotid text,nr $decimal_type(15,0),returside text,sagsnr $decimal_type(15,0),dokument text,";
	$qtxt.= "procenttillag $decimal_type(15,3),mail_bilag varchar(2),omvbet varchar(2),afd integer,lager integer,";
	$qtxt.= "kontakt_tlf text,copied boolean,phone varchar(50),report_number int default 0,";
	$qtxt.= "consignmentid varchar(25),shop_status varchar(20),shop_id int,scan_id int,";
	$qtxt.= "due_date date,settletime $decimal_type(15,0) default 0,digital_status varchar(25), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE ordrelinjer ";
	$qtxt.= "($id_column,varenr text,beskrivelse text,enhed text,posnr integer,pris $decimal_type(15,3),";
	$qtxt.= "vat_price $decimal_type(15,3),rabat $decimal_type(15,3),lev_varenr text,ordre_id integer,serienr text,vare_id integer,";
	$qtxt.= "antal $decimal_type(15,3),leveres $decimal_type(15,3),leveret $decimal_type(15,3) default 0,bogf_konto integer,oprettet_af text,";
	$qtxt.= "bogfort_af text,hvem text,tidspkt text,kred_linje_id integer,momsfri varchar(2),momssats $decimal_type(15,3),";
	$qtxt.= "vat_account $decimal_type(15,0),kostpris $decimal_type(15,3),samlevare varchar(2),projekt text,m_rabat $decimal_type(15,3),";
	$qtxt.= "rabatgruppe integer,folgevare integer,kdo varchar(2),rabatart varchar(10),variant_id text,";
	$qtxt.= "procent $decimal_type(15,3),omvbet varchar(2),saet integer,fast_db $decimal_type(15,3),afd integer,lager integer,";
	$qtxt.= "discounttxt varchar(25),comment varchar(25),rental_id int,tilfravalg text,barcode varchar(20),";
	$qtxt.= "batch_due_date date,batch_batch_no varchar(100),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE ordretekster ($id_column,tekst text,sort $decimal_type(15,0),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE openpost ($id_column,konto_id integer,konto_nr text,faktnr text,amount $decimal_type(15,3),refnr integer,beskrivelse text,udlignet varchar(2),transdate date,uxtid text,kladde_id integer,bilag_id integer,udlign_id integer,udlign_date date,valuta text,projekt text,valutakurs $decimal_type(15,3),forfaldsdate date,betal_id text,betalings_id text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE transaktioner ($id_column,kontonr $decimal_type(15,0),bilag $decimal_type(15,0),transdate date,";
	$qtxt.= "logtime time,beskrivelse text,debet $decimal_type(15,3),kredit $decimal_type(15,3),faktura text,kladde_id integer,";
	$qtxt.= "projekt text,ansat $decimal_type(15,0),logdate date,afd integer,ordre_id integer,valuta text,";
	$qtxt.= "valutakurs $decimal_type(15,3),moms $decimal_type(15,3),adresser_id int4,kasse_nr $decimal_type(15,0),land varchar(3),";
	$qtxt.= "report_number int default 0,pos smallint default 0,PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE simulering ($id_column,kontonr $decimal_type(15,0),bilag $decimal_type(15,0),transdate date,beskrivelse text,debet $decimal_type(15,3),kredit $decimal_type(15,3),faktura text,kladde_id int4,projekt text,ansat $decimal_type(15,0),logdate date,logtime time,afd int4,ordre_id int4,valuta text,valutakurs $decimal_type(15,3),moms $decimal_type(15,3),adresser_id int4,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE varer ";
	$qtxt.= "($id_column,varenr text,stregkode text,beskrivelse text,enhed text,enhed2 text,indhold $decimal_type(15,3)";
	$qtxt.= ",forhold $decimal_type(15,3),gruppe integer,salgspris $decimal_type(15,3),vat_price $decimal_type(15,3),kostpris $decimal_type(15,3),";
	$qtxt.= "provisionsfri varchar(2),notes text,lukket varchar(2),serienr text,beholdning $decimal_type(15,3),samlevare varchar(2),";
	$qtxt.= "delvare varchar(2),min_lager $decimal_type(15,3),max_lager $decimal_type(15,3), trademark text,location text,";
	$qtxt.= "retail_price $decimal_type(15,3),special_price $decimal_type(15,3),campaign_cost $decimal_type(15,3),tier_price $decimal_type(15,3),";
	$qtxt.= "open_colli_price $decimal_type(15,3),colli $decimal_type(15,3),outer_colli $decimal_type(15,3),outer_colli_price $decimal_type(15,3),";
	$qtxt.= "special_from_date date,special_to_date date,special_from_time time,special_to_time time,komplementaer text,";
	$qtxt.= "circulate integer,operation integer,prisgruppe integer,tilbudgruppe integer,rabatgruppe integer,dvrg integer,";
	$qtxt.= "m_type varchar(10),m_rabat text,m_antal text,folgevare text,kategori text,varianter text,publiceret varchar(2),";
	$qtxt.= "montage $decimal_type(15,3),demontage $decimal_type(15,3),fotonavn text,tilbudsdage text,provision integer,netweight $decimal_type(15,3),";
	$qtxt.= "netweightunit varchar(2),grossweight $decimal_type(15,3),grossweightunit varchar(2),gavekort varchar(2),";
	$qtxt.= "specialtype varchar(10),address_id int,length $decimal_type(15,3),width $decimal_type(15,3),height $decimal_type(15,3),";
	$qtxt.= "tier_price_multiplier $decimal_type(15,2) default 0,tier_price_method varchar(15) default 'percentage',";
	$qtxt.= "tier_price_rounding varchar(15) default 'no_rounding',salgspris_multiplier $decimal_type(15,2) default 0,";
	$qtxt.= "salgspris_method varchar(15) default 'percentage',salgspris_rounding varchar(15) default 'no_rounding',";
	$qtxt.= "retail_price_multiplier $decimal_type(15,2) default 0,retail_price_method varchar(15) default 'percentage',";
	$qtxt.= "retail_price_rounding varchar(15) default 'no_rounding',on_price_list integer default 1,";
	$qtxt.= "wolt_intergereted $boolean_type,notesinternal text,colli_webfragt float DEFAULT 0,";
	$qtxt.= "varenr_alias varchar(255),beskrivelse_alias varchar(255),";
	$qtxt.= "has_due_date $boolean_type,default_shelf_life_days integer,PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE lagerstatus ($id_column,lager integer,vare_id integer,variant_id integer,beholdning $decimal_type(15,3),lok1 text,lok2 text,lok3 text,lok4 text,lok5 text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE batch_kob ($id_column,kobsdate date,fakturadate date,vare_id integer,variant_id integer,linje_id integer,ordre_id integer,pris $decimal_type(15,3),antal $decimal_type(15,3),rest $decimal_type(15,3),lager integer,due_date date,batch_no varchar(100),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE batch_salg ($id_column,salgsdate date,fakturadate date,batch_kob_id integer,vare_id integer,variant_id integer,linje_id integer,ordre_id integer,pris $decimal_type(15,3),antal $decimal_type(15,3),lev_nr integer,lager integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE serienr ($id_column,vare_id integer,kobslinje_id integer,salgslinje_id integer,batch_kob_id integer,batch_salg_id integer,serienr text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE styklister ($id_column,vare_id integer,indgaar_i integer,antal $decimal_type(15,3),posnr integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE enheder ($id_column,betegnelse text,beskrivelse text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE materialer ($id_column,beskrivelse text,densitet $decimal_type(15,3),materialenr text,tykkelse $decimal_type(15,3),kgpris $decimal_type(15,3),avance $decimal_type(15,3),enhed text,opdat_date date,opdat_time time,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE vare_lev ($id_column,posnr integer,lev_id integer,vare_id integer,lev_varenr text,kostpris $decimal_type(15,3),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE reservation (linje_id integer,batch_kob_id integer,batch_salg_id integer,vare_id integer,antal $decimal_type(15,3),lager integer)",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE formularer ($id_column,formular integer,art integer,beskrivelse text,justering text,xa $decimal_type(15,3),ya $decimal_type(15,3),xb $decimal_type(15,3),yb $decimal_type(15,3),str $decimal_type(15,3),color integer,font text,fed varchar(2),kursiv varchar(2),side varchar(2),sprog text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE provision ($id_column,gruppe_id integer,ansat_id integer,provision $decimal_type(15,3),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE historik ($id_column,konto_id int,kontakt_id int,ansat_id int,notat text,notedate date,kontaktet date,kontaktes date,dokument text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE valuta ($id_column,gruppe integer,valdate date,kurs $decimal_type(15,3),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE betalingsliste ($id_column,listedate date,udskriftsdate date,listenote text,bogfort varchar(2),oprettet_af text,bogfort_af text,hvem text,tidspkt text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE betalinger ($id_column,bet_type text,fra_kto text,egen_ref text,til_kto text,modt_navn text,belob text,betalingsdato text,valuta text,kort_ref text,kvittering text,ordre_id integer,bilag_id integer,liste_id integer,openpost_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE tidsreg ($id_column,person integer,ordre integer,pnummer integer,operation integer,materiale integer,tykkelse $decimal_type(15,3),laengde $decimal_type(15,3),bredde $decimal_type(15,3),antal_plader $decimal_type(15,3), gaa_hjem integer,tid integer,forbrugt_tid integer,opsummeret_tid integer,beregnet integer,pause integer,antal $decimal_type(15,3), faerdig integer,circ_time integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE tabeller ($id_column,person integer,ordre integer,pnummer integer,	operation integer,materiale integer,tykkelse $decimal_type(15,3),laengde $decimal_type(15,3),bredde $decimal_type(15,3),antal_plader $decimal_type(15,3), gaa_hjem integer,tid integer,forbrugt_tid integer,opsummeret_tid integer,beregnet integer,pause integer,antal $decimal_type(15,3), faerdig integer,circ_time integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE tekster ($id_column,sprog_id integer,tekst_id integer,tekst_key varchar(190),tekst text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE INDEX idx_tekster_sprog_key ON tekster(sprog_id, tekst_key)",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE varetekster ($id_column,sprog_id integer,vare_id integer,tekst text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE jobkort ($id_column,konto_id integer,ordre_id integer,kontonr $decimal_type(30),firmanavn text,addr1 text,addr2 text,postnr text,bynavn text,kontakt text,tlf text,initdate date,oprettet_af text,startdate date,slutdate date,hvem text,tidspkt text,felt_1 text,felt_2 text,felt_3 text,felt_4 text,felt_5 text,felt_6 text,felt_7 text,felt_8 text,felt_9 text,felt_10 text,felt_11 text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE jobkort_felter ($id_column,job_id integer,art text,feltnr integer,subnr integer,feltnavn text,indhold text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE modtageliste ($id_column,initdate date,modtagdate date,modtagnote text,modtaget text,init_af text,modtaget_af text,hvem text,tidspkt text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE modtagelser ($id_column,varenr text,beskrivelse text,leveres $decimal_type(15,3),liste_id integer,lager $decimal_type(15,3),ordre_id integer,vare_id integer,antal $decimal_type(15,3),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE pbs_kunder($id_column,konto_id integer,kontonr varchar(30),pbs_nr text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE pbs_liste($id_column,liste_date date,afsendt varchar(8),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE pbs_ordrer($id_column,liste_id integer,ordre_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE pos_betalinger ($id_column, ordre_id integer, betalingstype varchar(40), ";
	$qtxt.= "amount $decimal_type(15,3), valuta varchar(3), valutakurs $decimal_type(15,3), receipt_id varchar(75), payment_id integer, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE pbs_linjer($id_column,liste_id integer,linje text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE budget ($id_column,regnaar integer,md integer, kontonr $decimal_type(15,0),amount $decimal_type(15,0),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE rabat($id_column,rabat $decimal_type(6,2),debitorart varchar(2),debitor int,vareart varchar(2),vare int,rabatart varchar(6),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE pos_buttons ($id_column,menu_id integer,col $decimal_type(2,0),$rowValue $decimal_type(2,0),";
	$qtxt.= "colspan $decimal_type(1,0),rowspan $decimal_type(1,0),beskrivelse text,vare_id $decimal_type(10,0),funktion $decimal_type(1,0),";
	$qtxt.= "color varchar(6),fontcolor varchar(6),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE regulering ($id_column,vare_id integer, variant_id integer,lager integer,beholdning $decimal_type(15,3),optalt $decimal_type(15,3),tidspkt text,bogfort bool,transdate date,logtime time,bogfort_af text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE navigator (bruger_id integer,session_id text,side text,returside text,konto_id integer,ordre_id integer,vare_id integer)",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE kostpriser ($id_column,vare_id integer,transdate date,kostpris $decimal_type(15,3),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE sager ($id_column,konto_id integer,firmanavn text,addr1 text,addr2 text,postnr text,";
	$qtxt.= "bynavn text,land text,kontakt text,email text,beskrivelse text,omfang text,ref text,udf_firmanavn text,";
	$qtxt.= "udf_addr1 text,udf_addr2 text,udf_postnr text,udf_bynavn text,udf_kontakt text,status text,tidspkt text,";
	$qtxt.= "hvem text,oprettet_af text,kunde_ref text,planfraop text,plantilop text,planfraned text,plantilned text,";
	$qtxt.= "beregn_opret text,beregn_tilbud text,beregner text,beregn_beskrivelse text,sagsnr varchar(15),";
	$qtxt.= "PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	
	db_modify("CREATE TABLE bilag ($id_column,navn text,beskrivelse text,datotid text,hvem text,assign_to text,assign_id int,fase $decimal_type(15,3),kategori text,filtype text,bilag_fase text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE noter ($id_column,notat text,beskrivelse text,datotid text,hvem text,besked_til text,";
	$qtxt.= "assign_to text,assign_id integer,status integer,fase $decimal_type(15,3),notat_fase text,kategori text,";
	$qtxt.= "nr $decimal_type(15,0),sagsnr varchar(15),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	
	db_modify("CREATE TABLE tjekliste ($id_column,tjekpunkt text,fase $decimal_type(15,3),assign_to text,assign_id integer,sagsnr text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	
	db_modify("CREATE TABLE tjekpunkter ($id_column,tjekliste_id integer,assign_id integer,status integer,status_tekst text,tjekskema_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE sagstekster ($id_column,tekstnr $decimal_type(15,0),beskrivelse text,tekst text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE loen ($id_column,nummer $decimal_type(15,0),kategori integer,loendate date,sag_id integer, ";
	$qtxt.= "sag_nr $decimal_type(15,0),tekst text,ansatte text,fordeling text,timer text,hourType text,t50pct text,t100pct text,";
	$qtxt.= "hvem text,oprettet text,afsluttet text,godkendt text,sum $decimal_type(15,3),oprettet_af text,afsluttet_af text,";
	$qtxt.= "godkendt_af text,master_id integer,loen text,afvist text,afvist_af text,udbetalt text,art text,skur text,";
	$qtxt.= "datoer text,afregnet text,afregnet_af text,korsel text,opg_id integer,opg_nr integer,afvist_pga text,sag_ref text,";
	$qtxt.= "feriefra text,ferietil text,mentor text,mentor_rate $decimal_type(15,3),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE loen_enheder ($id_column,loen_id integer,vare_id integer,op $decimal_type(15,3),ned $decimal_type(15,3),tekst text,pris_op $decimal_type(15,3),pris_ned $decimal_type(15,3),op_25 $decimal_type(15,3),ned_25 $decimal_type(15,3),op_30m $decimal_type(15,3),ned_30m $decimal_type(15,3),op_40 $decimal_type(15,3),ned_40 $decimal_type(15,3),op_60 $decimal_type(15,3),ned_60 $decimal_type(15,3),op_tag $decimal_type(15,3),ned_tag $decimal_type(15,3),varenr text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE opgaver ($id_column,assign_id integer,assign_to text,nr $decimal_type(15,0),beskrivelse text,omfang text,ref text,status text,tidspkt text,hvem text,oprettet_af text,kunde_ref text,opg_planfra text,opg_plantil text,opg_tilknyttil text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE tjekskema ($id_column,tjekliste_id integer,datotid text,opg_art text,sjak text,sag_id integer,hvem text,man_trans text,stillads_til text,opg_navn text,opg_beskrivelse text,sjakid text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE mappe ($id_column,beskrivelse text,sort $decimal_type(15,0),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE mappebilag ($id_column,navn text,beskrivelse text,datotid text,hvem text,assign_to text,assign_id int4,filtype text,sort $decimal_type(15,0),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE ansatmappe ($id_column,beskrivelse text,ans_id int4,sort $decimal_type(15,0),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE ansatmappebilag ($id_column,navn text,beskrivelse text,datotid text,hvem text,assign_to text,assign_id int4,filtype text,sort $decimal_type(15,0),PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE bilag_tjekskema ($id_column,tjekskema_id integer,bilag_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt="CREATE TABLE settings ";
	$qtxt.= "($id_column, var_name text, var_grp text, var_value text, var_description text, ";
	$qtxt.= "user_id integer, group_id integer, pos_id integer, digital_status varchar(25), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE shop_adresser ($id_column,saldi_id integer,shop_id integer,afd integer DEFAULT 0,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE shop_varer ($id_column,saldi_id integer,saldi_variant integer,shop_id integer,shop_variant integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE shop_ordrer ($id_column,saldi_id integer,shop_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE varianter ($id_column,beskrivelse text,shop_id integer,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE variant_typer ($id_column,variant_id integer,shop_id integer,beskrivelse text,PRIMARY KEY (id))",__FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE variant_varer ($id_column,vare_id integer,variant_type integer,variant_beholdning $decimal_type(15,3),";
	$qtxt.= "variant_stregkode text,lager integer,variant_id int, variant_kostpris $decimal_type(15,3),variant_salgspris $decimal_type(15,3),";
	$qtxt.= "variant_vejlpris $decimal_type(15,3),variant_text varchar(25),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE varetilbud ($id_column,vare_id integer,startdag $decimal_type(15,0),slutdag $decimal_type(15,0),";
	$qtxt.= "starttid time,sluttid time,ugedag integer,salgspris $decimal_type(15,2),kostpris $decimal_type(15,2),PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt="CREATE TABLE misc_meta_data ";
	$qtxt.="($id_column, meta_name text, meta_grp text, meta_no integer,";
	$qtxt.=" meta_value text, meta_description text, user_id integer, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE drawer (id integer, openings integer)", __FILE__ . " linje " . __LINE__);
	$qtxt="CREATE TABLE proforma ($id_column, price $decimal_type(15,3), count integer, report_number integer, kasse integer, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt="CREATE TABLE deleted_order ($id_column, price $decimal_type(15,3), kasse integer, ordre_id integer,report_number integer default 0, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE corrections (id integer, price $decimal_type(15,3), kasse integer,report_number integer default 0, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE report ($id_column, date date, type text, description text, count integer, total $decimal_type(15,3), report_number integer, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);
	db_modify("CREATE TABLE price_correction (id integer, price $decimal_type(15,3), kasse integer,report_number integer default 0, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE mylabel ($id_column, account_id integer, page integer, $rowValue integer, col integer, ";
	$qtxt.= "price $decimal_type(15,3), description varchar (40), state varchar(10), barcode varchar (20), hidden boolean, ";
	$qtxt.= "sold integer, created varchar(15), lastprint varchar(15), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE labeltemplate ($id_column, account_id integer, description varchar (40), ";
	$qtxt.= "labeltext text, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt="CREATE TABLE gavekort ($id_column, gavekortnr $decimal_type(15,0), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt="CREATE TABLE gavekortbrug ($id_column, gavekortid integer, saldo $decimal_type(15,2), ordre_id integer, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE queries ($id_column, query text, query_descrpition text, user_id integer, ";
	$qtxt.= "PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE labels ($id_column, account_id integer, labeltype varchar (10), labelname varchar (40), ";
	$qtxt.= "labeltext text, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE stocklog ($id_column, item_id integer, username varchar (10), initials varchar (10), ";
	$qtxt.= "correction $decimal_type(15,3), reason text,logtime varchar (10), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE rental ($id_column,rt_item_id int, rt_name varchar(40), rt_no int, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt ="CREATE TABLE rentalitems ($id_column,rt_item_id int,item_id int, qty $decimal_type(15,0),";
	$qtxt.=" unit varchar(1), item_name varchar(255), product_id int, saved smallint, PRIMARY KEY (id) )";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE rentalperiod ($id_column, rt_id int, rt_cust_id int, rt_from $decimal_type(15,0),";
	$qtxt.= "rt_to $decimal_type(15,0), item_id int, cust_id int, order_id int, expiry_time timestamp, payment_id varchar(100), payment_url varchar(500), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt="CREATE TABLE returnings ($id_column, price $decimal_type(15,3), kasse integer, report_number integer default 0, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE voucher ($id_column, item_id int, barcode $decimal_type(15,3), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE voucheruse ($id_column, voucher_id int, order_id int, amount $decimal_type(15,3), "; 
	$qtxt.= "vat $decimal_type(15,3), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE paperflow ($id_column,scan_id int,upload_user_id int, upload_date varchar(10), ";
	$qtxt.= "insertion_user_id int, insertion_date varchar(10), linecount int, ";
	$qtxt.= "PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE documents ($id_column,global_id int,filename text, filepath text, source varchar(20), ";
	$qtxt.= "source_id int, timestamp varchar(10), user_id int, PRIMARY KEY (id) )";
	
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE table_plan ($id_column, height int, width int, posx int, posy int, ";
	$qtxt.= "name varchar(25), tooltip varchar(40), type varchar(25), pageid int, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt = "CREATE TABLE table_pages ($id_column, name varchar(40), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	
	$qtxt = "CREATE TABLE pos_events (ev_$id_column,ev_type varchar(20),ev_time varchar(12),cash_register_id int,";
	$qtxt .= "employee_id int,product_id int, order_id int,file text,line int, PRIMARY KEY (ev_id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE saf_t_codes ($id_column, basic_id int, eng_name varchar(100), ";
	$qtxt .= "local_name varchar(100), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE IF NOT EXISTS datatables (id SERIAL PRIMARY KEY, user_id INTEGER NOT NULL, tabel_id TEXT, column_setup TEXT, search_setup TEXT, filter_setup TEXT, rowcount INTEGER, " . $quote_offset . " INTEGER, sort TEXT, date_range_meta TEXT)", __FILE__ . " line " . __LINE__);

	db_modify("CREATE TABLE IF NOT EXISTS tutorials (id SERIAL PRIMARY KEY, user_id INTEGER NOT NULL, tutorial_id VARCHAR(10), selector TEXT)", __FILE__ . " line " . __LINE__);

	######## Missing tables from sql.txt ########
	$qtxt = "CREATE TABLE betalingslink ($id_column, payment_intent_id varchar(255), amount integer, ";
	$qtxt.= "betalings_link varchar(255), kontonr integer, created_at timestamp, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE kds_records ($id_column, data text, bumped $boolean_type, timestamp integer, ";
	$qtxt.= "time_to_complete integer, rush $boolean_type, last_undo $boolean_type, sort_timestamp integer, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	######## Stripe subscriptions (doc/stripe/INTERFACE_CONTRACT.md; indexes live in includes/betweenUpdates.php) ########
	$qtxt = "CREATE TABLE stripe_catalog ($id_column, varenr text, stripe_price_id varchar(255), ";
	$qtxt.= "stripe_product_id varchar(255), unit_ore integer, billing_interval varchar(10) NOT NULL DEFAULT 'month', ";
	$qtxt.= "interval_count integer NOT NULL DEFAULT 1, currency varchar(3) NOT NULL DEFAULT 'DKK', ";
	$qtxt.= "active $stripe_active_type, created_at timestamp DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE stripe_events ($id_column, event_id varchar(255) NOT NULL, event_type varchar(100), ";
	$qtxt.= "payload text, status varchar(30) NOT NULL DEFAULT 'received', saldi_order_id integer, ";
	$qtxt.= "invoice_number varchar(30), error text, received_at timestamp DEFAULT CURRENT_TIMESTAMP, ";
	$qtxt.= "processed_at timestamp, claim_token varchar(64), claimed_at timestamp, attempts integer NOT NULL DEFAULT 0, ";
	$qtxt.= "event_created bigint, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE stripe_customers ($id_column, stripe_customer_id varchar(255) NOT NULL, ";
	$qtxt.= "stripe_subscription_id varchar(255), konto_id integer, kontonr varchar(30), order_id integer, ";
	$qtxt.= "status varchar(30) NOT NULL DEFAULT 'active', created_at timestamp DEFAULT CURRENT_TIMESTAMP, ";
	$qtxt.= "updated_at timestamp, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE stripe_import_failures ($id_column, event_id varchar(255), stripe_invoice_id varchar(255), ";
	$qtxt.= "reason varchar(50), http_code integer, message text, payload_json text, ";
	$qtxt.= "created_at timestamp DEFAULT CURRENT_TIMESTAMP, resolved_at timestamp, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE notifications ($id_column, msg varchar(255), read_status integer, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE rentalclosed ($id_column, day integer, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE rentalmail ($id_column, host varchar(255), username varchar(255), password varchar(255), PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE rentalpayment ($id_column, apikey varchar(255), trade_conditions varchar(255), PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE rentalremote ($id_column, product_id integer, descript text, is_active smallint, ";
	$qtxt.= "choose_periods smallint, max integer, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE rentalremoteperiods ($id_column, rentalremote_id integer, amount integer, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE rentalreserved ($id_column, item_id integer, rr_from $decimal_type(15,0), ";
	$qtxt.= "rr_to $decimal_type(15,0), comment varchar(255), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE rentalsettings ($id_column, booking_format integer, search_cust_name integer, ";
	$qtxt.= "search_cust_number integer, search_cust_tlf integer, start_day integer, deletion integer, ";
	$qtxt.= "find_weeks integer, end_day integer, put_together integer, pass varchar(255), ";
	$qtxt.= "invoice_date smallint, use_password integer, toggle_order integer DEFAULT 1, PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE stockmovement ($id_column, vareid integer, beholdning integer, PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	// SD-815: the schema the pool writers expect (poolUploadEnsureSchema(), includes/opdat_func/ensurePoolFilesSchema.php).
	$qtxt = "CREATE TABLE pool_files ($id_column, filename varchar(255) NOT NULL, subject text, account varchar(50), ";
	$qtxt.= "amount varchar(50), norm_amount numeric(15,3), file_date varchar(50), updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP, ";
	$qtxt.= "invoice_number varchar(100), description text, manually_edited boolean NOT NULL DEFAULT false, currency varchar(10), ";
	$qtxt.= "content_sha256 char(64), source_sha256 char(64), vendor_name text, vendor_cvr varchar(20), vendor_iban varchar(40), ";
	$qtxt.= "vendor_konto_id integer, vendor_score numeric(4,3), vendor_match varchar(10), PRIMARY KEY (id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	// SST-1097: PostgreSQL only, where ON CONFLICT (filename) needs it. On MySQL/MariaDB a full utf8mb4 varchar(255) key
	// can exceed the 767-byte limit of ROW_FORMAT=COMPACT and stop the new regnskab; ON DUPLICATE KEY works without it.
	if ($db_type != "mysql" && $db_type != "mysqli") {
		db_modify("CREATE UNIQUE INDEX pool_files_filename_uidx ON pool_files (filename)", __FILE__ . " linje " . __LINE__);
	}
	db_modify("CREATE INDEX idx_pool_files_norm_amount ON pool_files (norm_amount)", __FILE__ . " linje " . __LINE__);

	db_modify("CREATE TABLE kontakt_emails ($id_column, konto_id integer NOT NULL, email varchar(255) NOT NULL, email_type varchar(50) DEFAULT '', PRIMARY KEY (id))", __FILE__ . " linje " . __LINE__);

	$qtxt = "CREATE TABLE delivery_addresses ($id_column, account_id integer NOT NULL,";
	$qtxt.= " is_primary $boolean_type NOT NULL, sort_order smallint NOT NULL DEFAULT 0,";
	$qtxt.= " description varchar(100), company_name varchar(255), first_name varchar(100),";
	$qtxt.= " last_name varchar(100), address_line1 varchar(255), address_line2 varchar(255),";
	$qtxt.= " postal_code varchar(20), city varchar(100), country varchar(100),";
	$qtxt.= " contact_name varchar(100), phone varchar(50), email varchar(255),";
	$qtxt.= " created_at timestamp DEFAULT CURRENT_TIMESTAMP,";
	$qtxt.= " PRIMARY KEY (id), FOREIGN KEY (account_id) REFERENCES adresser(id) ON DELETE CASCADE)";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE INDEX idx_delivery_addresses_account_id ON delivery_addresses (account_id)", __FILE__ . " linje " . __LINE__);

	// SD-815 (draft): one row per e-document sent through Semantic (includes/einvoice/semanticSendLog.php); the same
	// structure as the einvoice_sendlog block in includes/betweenUpdates.php.
	$qtxt = "CREATE TABLE einvoice_sendlog ($id_column, ordre_id INTEGER, art VARCHAR(2), fakturanr VARCHAR(20), provider VARCHAR(20), ";
	$qtxt.= "network SMALLINT, sender_endpoint_id VARCHAR(64), semantic_doc_id VARCHAR(40), ubl_doc_id VARCHAR(64), status VARCHAR(30), ";
	$qtxt.= "status_text TEXT, xml " . (($db_type == "mysql" || $db_type == "mysqli") ? "LONGTEXT" : "TEXT") . ", xml_sha256 CHAR(64), db_name VARCHAR(64), ";
	$qtxt.= "created TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, updated TIMESTAMP NULL, created_by VARCHAR(80), ";
	$qtxt.= "receiver_status VARCHAR(10) NULL, receiver_status_text TEXT NULL, receiver_status_date TIMESTAMP NULL, receiver_response_id VARCHAR(40) NULL, PRIMARY KEY (id))";
	$qtxt.= ($db_type == "mysql" || $db_type == "mysqli") ? " DEFAULT CHARSET=utf8mb4" : "";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	db_modify("CREATE INDEX einvoice_sendlog_order_idx ON einvoice_sendlog (ordre_id, art)", __FILE__ . " linje " . __LINE__);
	db_modify("CREATE INDEX einvoice_sendlog_semantic_idx ON einvoice_sendlog (semantic_doc_id)", __FILE__ . " linje " . __LINE__);
	// SD-815: each incoming e-document handled once (includes/einvoice/semanticIncoming.php); the same structure as the
	// einvoice_incoming block in includes/betweenUpdates.php.
	$qtxt = "CREATE TABLE einvoice_incoming ($id_column, semantic_incoming_id VARCHAR(40) NOT NULL, ubl_doc_id VARCHAR(64), document_type VARCHAR(30), ";
	$qtxt.= "document_number VARCHAR(100), sender_endpoint VARCHAR(100), sender_name VARCHAR(255), status VARCHAR(30), status_text TEXT, ";
	$qtxt.= "pool_filename VARCHAR(255), sendlog_id INTEGER, claim_token VARCHAR(64), claimed_at TIMESTAMP NULL, attempts INTEGER NOT NULL DEFAULT 0, ";
	$qtxt.= "received TIMESTAMP NULL, xml " . (($db_type == "mysql" || $db_type == "mysqli") ? "LONGTEXT" : "TEXT") . ", db_name VARCHAR(64), ";
	$qtxt.= "created TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, updated TIMESTAMP NULL, PRIMARY KEY (id), ";
	$qtxt.= "CONSTRAINT einvoice_incoming_semantic_id_key UNIQUE (semantic_incoming_id))";
	$qtxt.= ($db_type == "mysql" || $db_type == "mysqli") ? " DEFAULT CHARSET=utf8mb4" : "";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	if ($db_type=="mysql" || $db_type=="mysqli") {
		db_modify("ALTER TABLE adresser ADD modtime TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP", __FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE batch_kob ADD modtime TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP", __FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE batch_salg ADD modtime TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP", __FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE varer ADD modtime TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP", __FILE__ . " linje " . __LINE__);
	} else {
		$qtxt="SELECT lanname from pg_language WHERE lanname = 'plpgsql'";
		$r=db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (!$r['lanname']) {
		db_modify("CREATE language plpgsql", __FILE__ . " linje " . __LINE__);
		}
		db_modify("ALTER TABLE adresser ADD modtime TIMESTAMP DEFAULT now()", __FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE batch_kob ADD modtime TIMESTAMP DEFAULT now()", __FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE batch_salg ADD modtime TIMESTAMP DEFAULT now()", __FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE varer ADD modtime TIMESTAMP DEFAULT now()", __FILE__ . " linje " . __LINE__);
		$qtxt = "CREATE OR REPLACE FUNCTION update_modtime_column() \n";
		$qtxt.= "RETURNS TRIGGER AS $$ ";
		$qtxt.= "BEGIN ";
		$qtxt.= "NEW.modtime = now(); "; 
		$qtxt.= "RETURN NEW; ";
		$qtxt.= "END; ";
		$qtxt.= "$$ language 'plpgsql';";
		pg_query($connection, $qtxt);
		$qtxt = "CREATE TRIGGER update_adresser_modtime BEFORE UPDATE ";
		$qtxt.= "ON adresser FOR EACH ROW EXECUTE PROCEDURE ";
		$qtxt.= "update_modtime_column(); ";
		pg_query($connection, $qtxt);
		$qtxt = "CREATE TRIGGER update_batch_kob_modtime BEFORE UPDATE ";
		$qtxt.= "ON batch_kob FOR EACH ROW EXECUTE PROCEDURE ";
		$qtxt.= "update_modtime_column(); ";
		pg_query($connection, $qtxt);
		$qtxt = "CREATE TRIGGER update_batch_salg_modtime BEFORE UPDATE ";
		$qtxt.= "ON batch_salg FOR EACH ROW EXECUTE PROCEDURE ";
		$qtxt.= "update_modtime_column(); ";
		pg_query($connection, $qtxt);
		$qtxt = "CREATE TRIGGER update_varer_modtime BEFORE UPDATE ";
		$qtxt.= "ON varer FOR EACH ROW EXECUTE PROCEDURE ";
		$qtxt.= "update_modtime_column(); ";
		pg_query($connection, $qtxt);
	}
	$qtxt = file_get_contents($importBase.'/saf_t_codes.sql');
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	#if ($db_type == "postgresql") {
		db_modify("CREATE INDEX batch_kob_antal_idx ON batch_kob (antal)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_kob_fakturadate_idx ON batch_kob (fakturadate)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_kob_id_idx ON batch_kob (id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_kob_kobsdate_idx ON batch_kob (kobsdate)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_kob_linje_id_idx ON batch_kob (linje_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_kob_vare_id_idx ON batch_kob (vare_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_salg_antal_idx ON batch_salg (antal)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_salg_fakturadate_idx ON batch_salg (fakturadate)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_salg_salgsdate_idx ON batch_salg (salgsdate)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX batch_salg_vare_id_idx ON batch_salg (vare_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX openpost_id_idx ON openpost (id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX openpost_konto_id_idx ON openpost (konto_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX openpost_udlign_id_idx ON openpost (udlign_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrelinjer_id_idx ON ordrelinjer (id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrelinjer_ordre_id_idx ON ordrelinjer (ordre_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrelinjer_vare_id_idx ON ordrelinjer (vare_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrer_art_idx ON ordrer (art)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrer_betalt_idx ON ordrer (betalt)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrer_id_idx ON ordrer (id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrer_fakturadate_idx ON ordrer (fakturadate)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrer_felt_5_idx ON ordrer (felt_5$column_modifier)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX ordrer_ordrenr_idx ON ordrer (ordrenr)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX pos_betalinger_ordre_id_idx ON pos_betalinger (ordre_id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX pos_betalinger_betalingstype_idx ON pos_betalinger (betalingstype)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX transaktioner_id_idx ON transaktioner (id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX transaktioner_transdate_idx ON transaktioner (transdate)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX transaktioner_kontonr_idx ON transaktioner (kontonr)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX varer_beskrivelse_idx ON varer (beskrivelse$column_modifier)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX varer_id_idx ON varer (id)",__FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX varer_varenr_idx ON varer (varenr$column_modifier)",__FILE__ . " linje " . __LINE__);
	#}
	db_modify("INSERT INTO brugere (brugernavn,rettigheder,regnskabsaar) values ('$brugernavn','11111111111111111111',1)",__FILE__ . " linje " . __LINE__);
	$r=db_fetch_array(db_select("select id from brugere where brugernavn='$brugernavn'",__FILE__ . " linje " . __LINE__));
	$pw=saldikrypt($r['id'],$passwd);
	db_modify("UPDATE brugere set kode ='$pw' where id='$r[id]'",__FILE__ . " linje " . __LINE__);
	db_modify("insert into grupper (beskrivelse,art,box1) values ('Version','VE','$version')",__FILE__ . " linje " . __LINE__);
	db_modify("insert into grupper (beskrivelse,kodenr,art,box4,box5) values ('Div_valg','2','DIV','','')",__FILE__ . " linje " . __LINE__);
	db_modify("insert into grupper (beskrivelse,kodenr,art,box1,box2,box3,box4,box5,box6,box7,box8,box9,box10) values ('Div_valg','3','DIV','','','','on','on','on','','','','')",__FILE__ . " linje " . __LINE__);
	db_modify("insert into grupper (beskrivelse,kode,kodenr,art) values ('Dansk','DA','1','SPROG')",__FILE__ . " linje " . __LINE__);
	db_modify("insert into enheder (betegnelse,beskrivelse) values ('stk','styk')",__FILE__ . " linje " . __LINE__);
	db_modify("insert into grupper (beskrivelse,kode,kodenr,art,box1,box2) values ('Administratorer','','0','brgrp','','11111111')",__FILE__ . " linje " . __LINE__);

	$fp=fopen($importBase."/settings.txt","r");
	while ($line=fgets($fp)) {
		if (trim($line)) {
			#list($var_name,$var_value,$description)=explode("\t",$line); 
			$exploded_values = explode("\t", $line); #20240621
			if (count($exploded_values) >= 3) { #// Check if there are enough elements
				list($var_name, $var_value, $description) = $exploded_values;
				
				$var_name=db_escape_string($var_name);
				$var_value=db_escape_string($var_value);
				$description=db_escape_string($description);
				$qtxt = "insert into settings(var_name,var_grp,var_value,var_description,user_id) ";
				$qtxt.= "values ('$var_name','globals','$var_value','$description','0')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
	}
	fclose($fp);
	if ($std_kto_plan) {
#	 include("../includes/kontoplan.php"); 
		if (file_exists($importBase."/egen_kontoplan.txt")) $fp=fopen($importBase."/egen_kontoplan.txt","r");
		else $fp=fopen($importBase."/kontoplan.txt","r");
		if ($fp) {
			$x=0;
			while (!feof($fp)) {
				$line=trim(fgets($fp));
				if ($line && strpos($line,chr(9))) {
					list($kontonr[$x],$beskrivelse[$x],$kontotype[$x],$moms[$x],$fra_kto[$x],$valuta[$x],$valutakurs[$x]) = explode(chr(9),$line);
					$x++;
				}
			}
			for ($x=0; $x<count($kontonr); $x++){
				$beskrivelse[$x]=db_escape_string(trim(str_replace('"','',$beskrivelse[$x])));
#				if ($db_encode=="UTF8") $beskrivelse[$x]=mb_convert_encoding($beskrivelse[$x], 'UTF-8', 'ISO-8859-1');
				$kontotype[$x]=trim(str_replace('"','',$kontotype[$x]));
				$moms[$x]=trim(str_replace('"','',$moms[$x]));
				(is_numeric($fra_kto[$x]))?$fra_kto[$x]*= 1:$fra_kto[$x] = 0;
				if (!$valuta[$x]) $valuta[$x]='0';
				if (!$valutakurs[$x]) $valutakurs[$x]='100';
				$qtxt = "INSERT INTO kontoplan (kontonr,beskrivelse,kontotype,fra_kto,moms,regnskabsaar,lukket,valuta,valutakurs) ";
				$qtxt.= "values ";
				$qtxt.= "('$kontonr[$x]','$beskrivelse[$x]','$kontotype[$x]','$fra_kto[$x]','$moms[$x]','1','',";
				$qtxt.= "'$valuta[$x]','$valutakurs[$x]')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			fclose($fp);
		}
		if (file_exists($importBase."/egne_grupper.txt")) $fp=fopen($importBase."/egne_grupper.txt","r");
		else $fp=fopen($importBase."/grupper.txt","r");
		if ($fp) {
			while (!feof($fp)) {
				$x++;
				$linje=fgets($fp);
				if ($linje && substr($linje,0,1)!="#") {
					$linje=trim($linje);
#					if ($db_encode!="UTF8") $linje=mb_convert_encoding($linje, 'ISO-8859-1', 'UTF-8');
					$qtxt = "insert into grupper (beskrivelse,kode,kodenr,art,";
					$qtxt.= "	box1,box2,box3,box4,box5,box6,box7,box8,box9,box10,box11,box12,box13,box14,fiscal_year)";
					//$qtxt.= "values ($linje,'1')";  //1
					$qtxt.= "values ($linje,'1')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					# else print "<BODY onLoad=\"javascript:alert('Fejl i gruppefil, regnskab ikke oprettet korrekt')\">";
				}
			}
			fclose($fp);
			if ($sqdb=='rotary') {
				$startmd='07';
				$slutmd='06';
				(date('m')>=7)?$startaar=date("Y"):$startaar=date("Y")-1;
				$slutaar=$startaar+1;
				$ra_besk=$startaar."/".$slutaar;
	} else {
				$startmd='01';
				$slutmd='12';
				$startaar=date("Y");
				$slutaar=date("Y");
				$ra_besk=$startaar;
			}
			$qtxt = "insert into grupper (beskrivelse,kode,kodenr,art,";
			$qtxt.= "box1,box2,box3,box4,box5,box6,box7,box8,box9,box10,box11,box12,box13,box14,fiscal_year) ";
			$qtxt.= "values ('$ra_besk','','1','RA','$startmd','$startaar','$slutmd','$slutaar','on','0','','','','','','','','','1')";
			db_modify($qtxt ,__FILE__ . " linje " . __LINE__);
		}
		if (file_exists($importBase."/egne_varer.txt")) {
			$fp=fopen($importBase."/egne_varer.txt","r");
			if ($fp) {
				while (!feof($fp)) {
					$x++;
					$linje=fgets($fp);
					if ($linje && substr($linje,0,1)!="#") {
						$linje=trim($linje);
#						if ($db_encode!="UTF8") $linje=mb_convert_encoding($linje, 'ISO-8859-1', 'UTF-8');
						$qtxt = "insert into varer (varenr,beskrivelse,gruppe,salgspris,kostpris,lukket) values ($linje)";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
				}
				fclose($fp);
			}
		} else {
			$qtxt = "insert into varer (varenr,gruppe,salgspris,kostpris,lukket) values ('S1','1','0','0','')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
		include_once(__DIR__ . "/formularimport.php");
		formularimport($importBase."/formular.txt","0"); #20200227
		db_modify("update formularer set sprog = 'Dansk'",__FILE__ . " linje " . __LINE__);
		if ($fra_formular) {
			$qtxt = "insert into adresser (firmanavn,addr1,addr2,postnr,bynavn,kontakt,tlf,email,cvrnr,art) ";
			$qtxt.= "values('$firmanavn','$addr1','$addr2','$postnr','$bynavn','','$tlf','$email','$cvrnr','S')";
		} else $qtxt = "insert into adresser (art) values ('S')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		db_modify("insert into grupper (beskrivelse,kodenr,art,box1,box2,box3,box4,box5,box6,box7,box8,box9,box10,box11,box12,box13,box14) values ('Div_valg (Rykker)','4','DIV','','','','','','','','','1','','','','','')",__FILE__ . " linje " . __LINE__); //since table indexes starts from one, manual insertions gives id =1
	}
	transaktion("commit");
	}
}
