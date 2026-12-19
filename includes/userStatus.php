<?php
// ---- includes/userStatus.php --- ver 5.1.1 --- 2026.12.15 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261215 CL/MMR SST-1141 / SST-1146: one rule for a closed user (brugere.status), the same as the conversion to boolean in includes/betweenUpdates.php reads it.

if (!function_exists('user_status_closed')) {
	/**
	 * Whether a brugere.status value marks a closed user.
	 *
	 * The column is boolean, but older PostgreSQL ledgers keep it as smallint or varchar until includes/betweenUpdates.php
	 * converts it (and while PostgreSQL refuses the conversion). Text is read without case and surrounding spaces, as the
	 * conversion reads it: 'f', 'false' and '0' are closed. Native false and 0 are closed; NULL, '', true, other numbers and
	 * other text are active.
	 *
	 * @param mixed $status brugere.status as the database returns it
	 */
	function user_status_closed($status): bool
	{
		if (is_string($status)) {
			// Only spaces, as PostgreSQL's trim() in the conversion removes (PHP's trim() would also take tabs and line breaks).
			$status = strtolower(trim($status, ' '));
		}
		return in_array($status, array('f', 'false', false, '0', 0), true);
	}
}
