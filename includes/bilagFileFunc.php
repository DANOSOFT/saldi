<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/bilagFileFunc.php --- ver 5.1.1 --- 2026-12-04 ---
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
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261204 CL/MMR SST-1080 Created: file names, folders and image tools for the voucher page includes/bilag.php, handled with PHP file functions and argument lists instead of command lines.
//                 Ret filnavn and Slet for the voucher pool as named handlers.
//                 Pool names (spaces, æøå, extension, image to pdf) are settled by named handlers before the page is drawn, the .desc follows a renamed file, and a taken name is never overwritten.
//                 A voucher and its .desc are renamed as a pair or not at all, and an image is only replaced by a finished, valid pdf.
//                 A file never takes a name whose .desc another file has, and a converted pdf must be complete (bilagPdfIsComplete()).
//                 bilagPdfIsComplete() reads the cross-reference table and follows /Root, /Pages and /Kids to the first page.

/**
 * A voucher file name as a folder holds it: a bare name, never a path.
 *
 * A name with a directory part is refused rather than trimmed, so a request cannot point a copy, rename or
 * delete at a file outside the folder it names. Control characters (a newline ends a command line) and values
 * that are not a scalar (name[]=... arrives as an array) are refused as well. Same rule as poolFileName() in
 * includes/docsIncludes/docPool.php.
 *
 * @param mixed $name The name to check.
 * @return string The bare name, or '' when it is empty, a dot name, not a scalar, or carries a path or control character.
 */
function bilagFileName($name) {
	if (!is_scalar($name)) return '';
	$name = trim((string) $name);
	if ($name === '' || $name === '.' || $name === '..') return '';
	if (strpos($name, '/') !== false || strpos($name, '\\') !== false) return '';
	if (preg_match('/[\x00-\x1f\x7f]/', $name)) return '';
	return $name;
}

/**
 * The full path of a file that lies directly in the given folder.
 *
 * The path is resolved, so a link in the folder that points elsewhere does not count as being in it.
 *
 * @param string $folder The folder, e.g. "../documents/<db>/pulje".
 * @param mixed $name The file's name.
 * @return string The resolved path, or '' when the name is refused, the folder or file is missing, the entry is
 *                not a regular file, or it resolves outside the folder.
 */
function bilagFileInFolder($folder, $name) {
	$name = bilagFileName($name);
	if ($name === '') return '';
	$dir = realpath((string) $folder);
	if ($dir === false || !is_dir($dir)) return '';
	$path = realpath($dir . '/' . $name);
	if ($path === false || !is_file($path) || dirname($path) !== $dir) return '';
	return $path;
}

/**
 * Runs an external program (mogrify, convert) with an argument list: no shell reads the arguments, so a
 * file name reaches the program exactly as it is. Output is discarded, as exec() did before.
 *
 * @param string[] $argv The program's full path followed by its arguments.
 * @return int The program's exit code, or -1 when it could not be started.
 */
function bilagRunProgram(array $argv) {
	if (!$argv || !function_exists('proc_open')) return -1;
	$null = (DIRECTORY_SEPARATOR === '\\') ? 'NUL' : '/dev/null';
	$spec = array(0 => array('file', $null, 'r'), 1 => array('file', $null, 'w'), 2 => array('file', $null, 'w'));
	$process = proc_open(array_map('strval', array_values($argv)), $spec, $pipes);
	if (!is_resource($process)) return -1;
	return proc_close($process);
}

/**
 * The session's CSRF token for the page's forms; the same token perm_require_post_csrf() checks.
 *
 * @return string The token, made when the session has none yet.
 */
function bilagCsrfToken() {
	if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	return (string) $_SESSION['csrf_token'];
}

/**
 * The permission key for a request to includes/bilag.php.
 *
 * Viewing and attaching follow the kilde the page acts on (the posted one only together with a posted
 * kilde_id). The voucher pool (Gennemse, Ret filnavn, Indsæt from the pool, Slet) belongs to the cash journal
 * whatever kilde the request names. Runs before includes/std_func.php is loaded, so it reads the arrays itself.
 *
 * @param array<string, mixed> $get The query values.
 * @param array<string, mixed> $post The posted values.
 * @return string The key for $permission_key.
 */
function bilagPermissionKey(array $get, array $post) {
	$pool = (isset($get['funktion']) && $get['funktion'] === 'gennemse')
		|| isset($post['pulje']) || isset($post['unlink']) || isset($post['rename'])
		|| (isset($post['puljefil']) && $post['puljefil'] !== '');
	if ($pool) return 'finans.kassekladde';
	if (!empty($post['kilde_id'])) $kilde = isset($post['kilde']) ? (string) $post['kilde'] : '';
	else $kilde = isset($get['kilde']) ? (string) $get['kilde'] : '';
	if ($kilde === 'kassekladde') return 'finans.kassekladde';
	if ($kilde === 'ordrer') return 'debitor.ordre|kreditor.ordre';
	return 'debitor.konti|kreditor.konti';
}

/**
 * Renames a pool file together with its .desc (same name, extension .desc), as one pair.
 *
 * Both new names are checked before anything moves: a new name that is not a bare name, or that another file already
 * has (the file's or its .desc's), leaves both as they are, so nothing is overwritten and the pair is never split.
 * The new .desc name is checked even when the file has no .desc, so a file never takes over another file's .desc.
 * If the .desc cannot be moved after the file was, the file is moved back.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $name The file's present name.
 * @param string $newName The name it should get.
 * @return string The file's name afterwards: the new name, or the old one when it was not renamed.
 */
function bilagPoolMove($poolDir, $name, $newName) {
	$name = bilagFileName($name);
	$newName = bilagFileName($newName);
	if ($name === '' || $newName === '' || $newName === $name || bilagFileInFolder($poolDir, $name) === '' || file_exists("$poolDir/$newName")) return $name;
	$desc = pathinfo($name, PATHINFO_FILENAME) . '.desc';
	$newDesc = pathinfo($newName, PATHINFO_FILENAME) . '.desc';
	$moveDesc = ($desc !== $newDesc && $desc !== $name && bilagFileInFolder($poolDir, $desc) !== '');
	if ($desc !== $newDesc && (bilagFileName($newDesc) === '' || file_exists("$poolDir/$newDesc"))) return $name;
	if (!rename("$poolDir/$name", "$poolDir/$newName")) return $name;
	if ($moveDesc && !rename("$poolDir/$desc", "$poolDir/$newDesc")) {
		rename("$poolDir/$newName", "$poolDir/$name");
		return $name;
	}
	return $newName;
}

/**
 * Ret filnavn: renames a pool file to the typed name. The new name keeps a-z, 0-9, _, - and . (æ/ø/å are spelled
 * ae/oe/aa, anything else becomes _) and the file's own extension.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param mixed $name The pool file's name.
 * @param mixed $newFileName The name the user typed.
 * @return string The file's name afterwards: the new name, or the old one when nothing was renamed.
 */
function bilagPoolRename($poolDir, $name, $newFileName) {
	$name = bilagFileName($name);
	if ($name === '' || bilagFileInFolder($poolDir, $name) === '' || !is_scalar($newFileName)) return $name;
	$legalChars = array('a','b','c','d','e','f','g','h','i','j','k','l','m','n','o','p','q','r','s','t','u','v','x','y','z');
	array_push($legalChars,'0','1','2','3','4','5','6','7','8','9','_','-','.');
	$nfn = trim((string) $newFileName);
	$nfn = str_replace(array('æ', 'Æ', 'ø', 'Ø', 'å', 'Å'), array('ae', 'AE', 'oe', 'OE', 'aa', 'AA'), $nfn);
	$newName = '';
	for ($x = 0; $x < strlen($nfn); $x++) {
		$c1 = substr($nfn, $x, 1);
		if (!in_array(strtolower($c1), $legalChars)) $c1 = '_';
		$newName .= $c1;
	}
	$tmpA = explode('.', $name);
	$ext = (count($tmpA) > 1) ? end($tmpA) : '';
	$newName = trim($newName, ' ._');
	$tmpA = explode('.', $newName);
	$newExt = (count($tmpA) > 1) ? end($tmpA) : '';
	if (strtolower($ext) != strtolower($newExt)) $newName .= ".$ext";
	$newName = trim($newName, ' ._');
	if ($newName === $name) return $name;
	return bilagPoolMove($poolDir, $name, $newName);
}

/**
 * Slet: removes a pool file and its .desc (the same name with the extension .desc), and nothing else.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param mixed $name The pool file's name.
 * @return string[] The names removed from the folder.
 */
function bilagPoolDelete($poolDir, $name) {
	$removed = array();
	$name = bilagFileName($name);
	if ($name === '') return $removed;
	foreach (array($name, pathinfo($name, PATHINFO_FILENAME) . '.desc') as $file) {
		$path = bilagFileInFolder($poolDir, $file);
		if ($path !== '' && unlink($path)) $removed[] = $file;
	}
	return $removed;
}

/**
 * Pool file names without spaces: every voucher in the pool folder whose name has a space gets _ instead, together
 * with its .desc (bilagPoolMove()). A voucher whose new name, or whose .desc's new name, another file already has is
 * left as it is.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @return array<string, string> Old name => new name, for the files that were renamed.
 */
function bilagPoolNormalizeSpaces($poolDir) {
	$renamed = array();
	if (!is_dir($poolDir)) return $renamed;
	foreach (scandir($poolDir) ?: array() as $file) {
		if (strpos($file, ' ') === false || substr($file, -5) === '.desc' || bilagFileInFolder($poolDir, $file) === '') continue;
		$newFile = bilagPoolMove($poolDir, $file, str_replace(' ', '_', $file));
		if ($newFile !== $file) $renamed[$file] = $newFile;
	}
	return $renamed;
}

/**
 * The pool file the page shows: the requested name when it is a file in the pool, otherwise the first file in name
 * order. Names starting with a dot and .desc files are never shown.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param mixed $requested The name the request asked for, or ''.
 * @return string The name, or '' when the pool has no file to show.
 */
function bilagPoolSelect($poolDir, $requested) {
	$shown = function ($name) use ($poolDir) {
		return $name !== '' && substr($name, 0, 1) !== '.' && substr($name, -5) !== '.desc' && bilagFileInFolder($poolDir, $name) !== '';
	};
	$name = bilagFileName($requested);
	if ($shown($name)) return $name;
	if (!is_dir($poolDir)) return '';
	$files = scandir($poolDir) ?: array();
	sort($files);
	foreach ($files as $file) {
		if ($shown($file)) return $file;
	}
	return '';
}

/**
 * Makes the shown pool file viewable before the page is drawn: æ ø å Æ Ø Å are spelled ae oe aa AE OE AA and ( ) ?
 * become _, a name without an extension gets .pdf, and an image (bmp, jpg, jpeg, png, tif, tiff) is converted to pdf,
 * shrunk first when it is over 500 kB. The .desc follows a renamed file. A step whose new name another file already
 * has, or that fails, leaves the file as it is.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $name The shown file's name.
 * @param string $execPath The folder that holds mogrify and convert.
 * @return string The file's name afterwards.
 */
function bilagPoolPrepare($poolDir, $name, $execPath) {
	$name = bilagFileName($name);
	if ($name === '' || bilagFileInFolder($poolDir, $name) === '') return $name;
	$newName = strtr($name, array('æ' => 'ae', 'ø' => 'oe', 'å' => 'aa', 'Æ' => 'AE', 'Ø' => 'OE', 'Å' => 'AA', '(' => '_', ')' => '_', '?' => '_'));
	if (pathinfo($newName, PATHINFO_EXTENSION) === '') $newName .= '.pdf';
	if ($newName !== $name) $name = bilagPoolMove($poolDir, $name, $newName);
	$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
	if (!in_array($ext, array('bmp', 'jpg', 'jpeg', 'png', 'tif', 'tiff'), true)) return $name;
	$pdfName = pathinfo($name, PATHINFO_FILENAME) . '.pdf';
	if (file_exists("$poolDir/$pdfName")) return $name;
	// The tools work on temporary files (names starting with a dot are never shown). The image stays untouched until a
	// finished pdf is in place: both tools must end with status 0 and the result must be a complete pdf.
	$work = "$poolDir/.bilagconvert_" . bin2hex(random_bytes(6));
	$source = "$work.$ext";
	$target = "$work.pdf";
	$converted = false;
	if (copy("$poolDir/$name", $source)) {
		$size = filesize($source);
		$resized = ($size <= 500000) || bilagRunProgram(array("$execPath/mogrify", '-resize', round(50000000 / $size) . '%', $source)) === 0;
		if ($resized && bilagRunProgram(array("$execPath/convert", $source, $target)) === 0) {
			clearstatcache();
			$converted = (bilagPdfIsComplete($target) && !file_exists("$poolDir/$pdfName") && rename($target, "$poolDir/$pdfName"));
		}
	}
	foreach (array($source, $target) as $tmp) {
		if (file_exists($tmp)) unlink($tmp);
	}
	if (!$converted) return $name;
	unlink("$poolDir/$name");
	return $pdfName;
}

/**
 * Whether a file is a complete pdf whose first page can be reached: it starts with %PDF-, ends with
 * startxref <offset> %%EOF, the offset points at a cross-reference table, the trailer's /Root points at a catalog,
 * the catalog's /Pages at a page tree with /Count 1 or more, and following the first /Kids entry (at most ten levels)
 * reaches a /Type /Page object. Every object is looked up through the cross-reference table.
 *
 * Only a single classic cross-reference table is read (what the image converter writes). A file that needs more
 * (a cross-reference stream, an earlier section through /Prev) counts as not complete, so the image is kept.
 *
 * @param string $path The file.
 * @return bool True when all of the above hold.
 */
function bilagPdfIsComplete($path) {
	if (!is_file($path)) return false;
	$size = filesize($path);
	if ($size < 64) return false;
	$data = (string) file_get_contents($path);
	if (strncmp($data, '%PDF-', 5) !== 0) return false;
	if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', substr($data, -1024), $m)) return false;
	$offset = (int) $m[1];
	if ($offset <= 0 || $offset >= $size) return false;
	if (!preg_match('/\G\s*xref\s*/', $data, $m, 0, $offset)) return false;
	$pos = $offset + strlen($m[0]);
	$table = array();
	while (preg_match('/\G(\d+)\s+(\d+)\s*[\r\n]+/', $data, $m, 0, $pos)) {
		$pos += strlen($m[0]);
		$first = (int) $m[1];
		$count = (int) $m[2];
		if ($count > 100000) return false;
		for ($n = 0; $n < $count; $n++) {
			if (!preg_match('/\G(\d{10}) (\d{5}) ([nf])\s*/', $data, $e, 0, $pos)) return false;
			$pos += strlen($e[0]);
			if ($e[3] === 'n') $table[$first + $n] = (int) $e[1];
		}
	}
	if (!preg_match('/\G\s*trailer\s*(<<.*?>>)\s*startxref/s', $data, $m, 0, $pos)) return false;
	$trailer = $m[1];
	if (preg_match('#/Prev\b#', $trailer) || !preg_match('#/Root\s+(\d+)\s+\d+\s+R#', $trailer, $m)) return false;
	$object = function ($num) use ($data, $table, $size) {
		if (!isset($table[$num]) || $table[$num] <= 0 || $table[$num] >= $size) return null;
		if (!preg_match('/\G\s*' . $num . '\s+\d+\s+obj\b(.*?)\bendobj\b/s', $data, $o, 0, $table[$num])) return null;
		return $o[1];
	};
	$catalog = $object((int) $m[1]);
	if ($catalog === null || !preg_match('#/Type\s*/Catalog\b#', $catalog) || !preg_match('#/Pages\s+(\d+)\s+\d+\s+R#', $catalog, $m)) return false;
	$node = $object((int) $m[1]);
	if ($node === null || !preg_match('#/Type\s*/Pages\b#', $node) || !preg_match('#/Count\s+([1-9]\d*)#', $node)) return false;
	for ($depth = 0; $depth < 10; $depth++) {
		if (!preg_match('#/Kids\s*\[\s*(\d+)\s+\d+\s+R#', $node, $m)) return false;
		$node = $object((int) $m[1]);
		if ($node === null) return false;
		if (preg_match('#/Type\s*/Page(?![A-Za-z])#', $node)) return true;
		if (!preg_match('#/Type\s*/Pages\b#', $node)) return false;
	}
	return false;
}

/**
 * The copy of the shown pool file in temp/<db>/pulje, which holds that one file only.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $tempDir The temp folder, e.g. "../temp/<db>/pulje".
 * @param string $name The shown file's name.
 * @return bool True when the copy is there.
 */
function bilagPoolTempCopy($poolDir, $tempDir, $name) {
	$source = bilagFileInFolder($poolDir, $name);
	if ($source === '') return false;
	if (!is_dir($tempDir) && !mkdir($tempDir)) return false;
	foreach (glob("$tempDir/*") ?: array() as $old) {
		if (is_file($old)) unlink($old);
	}
	return copy($source, "$tempDir/" . basename($source));
}
