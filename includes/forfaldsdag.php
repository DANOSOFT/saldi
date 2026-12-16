<?php
// -----------/includes/forfaldsdag.php ----------ver 5.1.1------2026.12.06-------------
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
// 
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med DANOSOFT ApS eller anden rettighedshaver til programmet.
//
// Dette program er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// En dansk oversaettelse af licensen kan laeses her:
// http://www.fundanemt.com/gpl_da.html
//
// Copyright (c) 2004-2026 Danosoft ApS
// ----------------------------------------------------------------------
//
// 2013.02.10 break ændret til break 1
// 20261206 GEM/LH Anchor std_func.php include on __DIR__.

if (!function_exists('dkdato')) include_once(__DIR__ . '/std_func.php');
	
if (!function_exists('forfaldsdag')) { 
	function forfaldsdag($fakturadate, $betalingsbet, $betalingsdage) {
		$betalingsbet=strtolower($betalingsbet);
		
		if (!$fakturadate) return (NULL);
		
		list($faktaar, $faktmd, $faktdag) = explode("-", $fakturadate);
		$forfaldsaar=$faktaar; 
		$forfaldsmd=$faktmd;
		$forfaldsdag=$faktdag;
		$slutdag=31;

		if ($fakturadate && $betalingsbet!="efterkrav"  && $betalingsbet!="kontant") {
			while (!checkdate($forfaldsmd, $slutdag, $forfaldsaar)) {
				$slutdag--;
				if ($slutdag<27) break 1;
			}
			if ($betalingsbet!="netto") $forfaldsdag=$slutdag; # Saa maa det vaere lb. md
			$forfaldsdag=$forfaldsdag+$betalingsdage;
			while ($forfaldsdag>$slutdag) {
				$forfaldsmd++;
				if ($forfaldsmd>12) {
					$forfaldsaar++;
					$forfaldsmd=1;
				}
				$forfaldsdag=$forfaldsdag-$slutdag;
				$slutdag=31;
				while (!checkdate($forfaldsmd, $slutdag, $forfaldsaar)) {
					$slutdag--;
					if ($slutdag<27) break 1;
				}
			}		 
		}
		return(dkdato($forfaldsaar."-".$forfaldsmd."-".$forfaldsdag));
	}
}
?>
