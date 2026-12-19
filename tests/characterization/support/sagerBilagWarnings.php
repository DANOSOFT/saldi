<?php
// tests/characterization/support/sagerBilagWarnings.php
//
// The error handler of run_sager_bilag_page.php, in a file of its own so a test can check it without a page run.
//
// History:
// 20261208 CL/MMR SST-1076 Created: diagnostics from the voucher page and sager/sagerIncludes/bilagRequest.php are recorded.
//                 Every other enabled diagnostic goes to the given stream (stderr in the runner) instead of being dropped.

/**
 * An error handler that records the diagnostics of the watched files and shows every other one.
 *
 * Calls suppressed with @ (the pages' @session_start()) arrive with error_reporting() masked and are left alone.
 *
 * @param list<string> $watched Path endings of the files whose diagnostics are recorded, e.g. '/sager/bilag_sager.php'.
 * @param list<string> $recorded Receives one entry per recorded diagnostic: "<file name> line <n>: <message>".
 * @param resource $other The stream every other enabled diagnostic is written to.
 * @return callable(int, string, string, int): bool The handler for set_error_handler(); it always returns true, so PHP
 *                                                   prints nothing on stdout (the runner's JSON stays readable).
 */
function sagerBilagWarningHandler(array $watched, array &$recorded, $other): callable
{
	return static function (int $errno, string $errstr, string $errfile, int $errline) use ($watched, &$recorded, $other): bool {
		if (!(error_reporting() & $errno)) {
			return true;
		}
		foreach ($watched as $ending) {
			if (str_ends_with($errfile, $ending)) {
				$recorded[] = basename($errfile) . " line $errline: $errstr";
				return true;
			}
		}
		fwrite($other, "PHP diagnostic $errno in $errfile line $errline: $errstr\n");
		return true;
	};
}
