<?php
// --- includes/docsIncludes/uploadDoc.php -----ver 5.1.1 ----2026-12-06------
//                           LICENSE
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
//20230706 LOE Some modifications relating to bilag_id and kassekladde made 
//20230806 LOE bilag directory explicitly created, globalId initilized to 1
// 20261206 GEM/LH Anchor insertDoc.php include on __DIR__ and remove dead commented and post-exit code.


$sth = dirname(dirname(dirname(__FILE__)));

isset($_GET['bilag_id'])? $bilag_id = $_GET['bilag_id']: $bilag_id = null;
isset($_GET['bilag'])? $bilag = $_GET['bilag']: $bilag = null;
if(!isset($globalId)) $globalId =1;
if (isset($_FILES) && isset($_FILES['uploadedFile']['name'])) {
    $servername = $_SERVER['SERVER_NAME'];
   // $kladde_id = $_GET['kladde_id'];
	

	$fileTypes = array('jpg','jpeg','pdf','png');
	$fileName = basename($_FILES['uploadedFile']['name']);
	list($tmp,$fileType) = explode("/",$_FILES['uploadedFile']['type']);
	if (!in_array(strtolower($fileType),$fileTypes)) {
		alert ("File must be either pdf or jpg, not $fileType");
		$fileType = NULL;
	}
	$qtxt = "select var_value from settings where var_name = 'globalId'";
	if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) $globalId = $r['var_value'];
	else alert ('Missing global ID');

	include(__DIR__ . '/insertDoc.php');
	exit;
}

print "<tr><td width='100%' valign = 'top' align='center'>";
if($source == 'kassekladde'){
	#print "<form enctype='multipart/form-data' action='documents.php?source=$source&sourceId=$sourceId&fokus=$fokus&showDoc=".urlencode($showDoc)."' method='POST'>";
	print "<form enctype='multipart/form-data' action='documents.php?$params&showDoc=".urlencode($showDoc)."' method='POST'>";
}else{
	print "<form enctype='multipart/form-data' action='documents.php?$params&showDoc=".urlencode($showDoc)."' method='POST'>";
	
}
print "<input type='hidden' name='MAX_FILE_SIZE' value='100000000'>";
print findtekst(1414, $sprog_id).":<br><br><input class='inputbox' name='uploadedFile' type='file' accept='.pdf,.jpg,.png'><br><br>";
print "<input type='submit' value='".findtekst(1078, $sprog_id)."'>";
print "</form>";
?>
