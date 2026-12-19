<?php 
	global $sprog_id; // includes/ordrefunc.php includes this file inside a function
	include_once(__DIR__ . '/stilladsAppbar.php');
	stillads_appbar($sag_rettigheder ?? null, $sprog_id, $ansat_navn ?? '', stillads_active_tab([
		'sager' => $menu_sager ?? null, 'planlaeg' => $menu_planlaeg ?? null, 'dagbog' => $menu_dagbog ?? null,
		'kunder' => $menu_kunder ?? null, 'loen' => $menu_loen ?? null, 'ansatte' => $menu_ansatte ?? null,
		'medarbejdermappe' => $menu_medarbejdermappe ?? null, 'certificering' => $menu_certificering ?? null,
	]));
	# The page's own buttons; stillads.js moves them into the breadcrumb row.
	print "	<div class=\"st-pageactions\">";
		if ($menu_planlaeg && $planlaeg_sager) {
			if (if_isset($_SESSION['nysager'])) $vis=$_SESSION['nysager'];
			if (if_isset($_SESSION['ASC'])) $sort=$_SESSION['ASC'];
			
			if ($sort=='ASC') {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_sager.php?sort=DESC\" class=\"button gray small headerMM\">&#9660;</a>
				</div>";
			} else {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_sager.php?sort=ASC\" class=\"button gray small headerMM\">&#9650;</a>
				</div>";
			}
			if ($vis=='nysager') {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_sager.php?vis=aktsager\" class=\"button green small headerMM\">".findtekst('8418|Aktuelle sager', $sprog_id)."</a>
				</div>";
			} else {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_sager.php?vis=nysager\" class=\"button green small headerMM\">".findtekst('8419|Alle sager', $sprog_id)."</a>
				</div>";
			}
		}
		if ($menu_planlaeg && $planlaeg_opgaver) {
			if (if_isset($_SESSION['nyopgaver'])) $vis=$_SESSION['nyopgaver'];
			if (if_isset($_SESSION['ASCopg'])) $sort=$_SESSION['ASCopg'];
			if ($sort=='ASCopg') {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_opgaver.php?sort=DESC\" class=\"button gray small headerMM\">&#9660;</a>
				</div>";
			} else {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_opgaver.php?sort=ASCopg\" class=\"button gray small headerMM\">&#9650;</a>
				</div>";
			}
			if ($vis=='nyopgaver') {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_opgaver.php?vis=aktopgaver\" class=\"button green small headerMM\">".findtekst('8411|Aktuelle opgaver', $sprog_id)."</a>
				</div>";
			} else {
				print "
				<div class=\"headerLft\"><p>&nbsp;</p>
					<a href=\"../sager/planlaeg_opgaver.php?vis=nyopgaver\" class=\"button green small headerMM\">".findtekst('2949|Alle opgaver', $sprog_id)."</a>
				</div>";
			}
		}
		print "</div>";
?>
