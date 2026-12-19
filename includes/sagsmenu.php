<?php
include("../includes/connect.php");
$permission_key = 'any';
include("../includes/online.php");
include("../includes/topline_settings.php");

include_once(__DIR__ . '/stilladsAppbar.php');

	stillads_appbar($sag_rettigheder, $sprog_id, $ansat_navn, stillads_active_tab([
		'sager' => $menu_sager ?? null, 'planlaeg' => $menu_planlaeg ?? null, 'dagbog' => $menu_dagbog ?? null,
		'kunder' => $menu_kunder ?? null, 'loen' => $menu_loen ?? null, 'ansatte' => $menu_ansatte ?? null,
		'medarbejdermappe' => $menu_medarbejdermappe ?? null, 'certificering' => $menu_certificering ?? null,
	]));
	# The page's own buttons; stillads.js moves them into the breadcrumb row.
	if (($menu_loen ?? null) || ($menu_ansatte ?? null)) {
		print "<div class=\"st-pageactions\"><a href=\"../sager/medarbejdermappe.php\" class=\"button orange small headerMM\">".findtekst('2779|Medarbejdermappe', $sprog_id)."</a></div>";
	}
?>
