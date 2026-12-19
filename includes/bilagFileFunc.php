<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/bilagFileFunc.php --- ver 5.1.1 --- 2026-12-19 ---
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
//                 Ret filnavn and Slet for the voucher pool as named handlers; Slet leaves a .desc that another file with the same base name shares.
//                 Gennemse's pick, space rename, æøå/extension/image steps and temp copy as named handlers that keep the earlier behaviour.
//                 A rename that would land on another file's .desc is left out (bilagPoolDescTaken()), so Slet never takes that .desc along.
//                 The same check guards the conversion's new name, and the page reloads only when the shown file's name has changed.
//                 bilagPostedFields() reads the page's posted pool and voucher fields in one place.
//                 bilagFileInFolder() never takes a link, so Slet and the other steps act on the named entry only.
//                 bilagFileName() keeps the name byte for byte (no trim), so a name with a leading or trailing space never reaches another file.
// 20261207 CL/MMR SST-1080 bilagPostedFields() documents its result as an array shape.
//                 bilagPoolOwnDesc() finds a pool file's own .desc for Slet and Indsæt.
//                 An image is not converted when its pdf name is already taken, so names the shell used to stop (O'Brien.jpg) never replace an existing pdf.
//                 A name taken by a link, also a dangling one, counts as taken (bilagPoolEntryExists()).
// 20261211 CL/MMR SST-1080 A pool request names the cash journal as its kilde, or bilagPoolRefused() turns it away (bilagPoolRequest(), bilagRequestKilde()); the pool's cash-journal key no longer covers another kilde.
//                 bilagPoolTempCopy() also removes links in temp/<db>/pulje, dangling ones included, as rm * did.
//                 bilagPoolTempCopy() clears every entry there, hidden names included, and copies only when the copy's own name is then free (no link, folder or file left) and the folder is not a link.
//                 A temp folder that cannot be written is left as it is and gets no copy (no unlink warning).
// 20261219 CL/MMR SST-1086 Every pool rename (Ret filnavn, the space rule, æøå ( ) ?, a name without extension) goes through bilagPoolMove(): it never replaces another entry, refuses a new base name whose .desc exists, and takes the file's own .desc along.
//                 A .desc that another file shares stays; a .desc that cannot be moved moves the file back, and a file that cannot be moved back is reported (bilagPoolMoveErrors()), nothing is deleted.
//                 The own .desc is not moved to a base name another file has (bilagPoolBaseTaken()); Ret filnavn says whether a name was taken or the move failed.
//                 bilagPoolMoveEntry() answers only a taken name or missing hard-link support silently; any other warning of link() is shown, and rename() is the fallback only without hard links.

/**
 * A voucher file name as a folder holds it: a bare name, never a path.
 *
 * A name with a directory part is refused rather than trimmed, so a request cannot point a copy, rename or
 * delete at a file outside the folder it names. Control characters (a newline ends a command line) and values
 * that are not a scalar (name[]=... arrives as an array) are refused as well. Unlike poolFileName() in
 * includes/docsIncludes/docPool.php the name is not trimmed: it is kept byte for byte, so « a.pdf» and «a.pdf» stay two
 * different files.
 *
 * @param mixed $name The name to check.
 * @return string The bare name, or '' when it is empty, a dot name, not a scalar, or carries a path or control character.
 */
function bilagFileName($name) {
	if (!is_scalar($name)) return '';
	$name = (string) $name;
	if ($name === '' || $name === '.' || $name === '..') return '';
	if (strpos($name, '/') !== false || strpos($name, '\\') !== false) return '';
	if (preg_match('/[\x00-\x1f\x7f]/', $name)) return '';
	return $name;
}

/**
 * The full path of a file that lies directly in the given folder.
 *
 * A link is never taken, also not one that points at another file in the same folder, so a copy, rename or delete
 * always acts on the entry the name names.
 *
 * @param string $folder The folder, e.g. "../documents/<db>/pulje".
 * @param mixed $name The file's name.
 * @return string The resolved path, or '' when the name is refused, the folder or file is missing, or the entry is a
 *                link or not a regular file.
 */
function bilagFileInFolder($folder, $name) {
	$name = bilagFileName($name);
	if ($name === '') return '';
	$dir = realpath((string) $folder);
	if ($dir === false || !is_dir($dir)) return '';
	if (is_link($dir . '/' . $name)) return '';
	$path = realpath($dir . '/' . $name);
	if ($path === false || !is_file($path) || dirname($path) !== $dir || basename($path) !== $name) return '';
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
 * The posted pool and voucher fields of a request to includes/bilag.php, read in one place for the page's actions.
 *
 * Needs includes/std_func.php (ifset()).
 *
 * @param array<string, mixed> $post The posted values.
 * @return array{
 *   puljefil: mixed,      The pool file name as posted ('' when absent; an array stays an array), so an absent name and a refused one can be told apart.
 *   newFileName: string,  The new name typed for Ret filnavn ('' when absent or not a scalar).
 *   bilag: string,        Voucher number ('' when absent or not a scalar).
 *   dato: string,         Date as typed.
 *   beskrivelse: string,  Text.
 *   debet: string,        Debit account as typed.
 *   kredit: string,       Credit account as typed.
 *   fakturanr: string,    Invoice number.
 *   sum: string,          Amount as typed.
 *   sag: string,          Case.
 *   afd: string,          Department.
 *   projekt: string,      Project.
 *   unlink: bool,         Slet was clicked.
 *   rename: bool,         Ret filnavn was clicked.
 *   indsaet: bool,        The old upload_bilag button value 'inds&aelig;t' was posted.
 * }
 */
function bilagPostedFields(array $post) {
	$posted = array('puljefil' => ifset($post, 'puljefil', ''));
	foreach (array('newFileName', 'bilag', 'dato', 'beskrivelse', 'debet', 'kredit', 'fakturanr', 'sum', 'sag', 'afd', 'projekt') as $field) {
		$value = ifset($post, $field, '');
		$posted[$field] = is_scalar($value) ? (string) $value : '';
	}
	$posted['unlink'] = !empty($post['unlink']);
	$posted['rename'] = !empty($post['rename']);
	$posted['indsaet'] = (ifset($post, 'upload_bilag') === 'inds&aelig;t');
	return $posted;
}

/**
 * True when a request to includes/bilag.php uses the voucher pool (Gennemse, Ret filnavn, Slet, Indsæt from the pool).
 * Runs before includes/std_func.php is loaded, so it reads the arrays itself.
 *
 * @param array<string, mixed> $get The query values.
 * @param array<string, mixed> $post The posted values.
 * @return bool
 */
function bilagPoolRequest(array $get, array $post) {
	return (isset($get['funktion']) && $get['funktion'] === 'gennemse')
		|| isset($post['pulje']) || isset($post['unlink']) || isset($post['rename'])
		|| (isset($post['puljefil']) && $post['puljefil'] !== '');
}

/**
 * The kilde the page acts on, read as the page reads it: the posted one when kilde_id is posted, else the one in the
 * address when kilde_id is there, else none.
 *
 * @param array<string, mixed> $get The query values.
 * @param array<string, mixed> $post The posted values.
 * @return string The kilde, '' when there is none.
 */
function bilagRequestKilde(array $get, array $post) {
	if (!empty($post['kilde_id'])) return (isset($post['kilde']) && is_string($post['kilde'])) ? $post['kilde'] : '';
	if (isset($get['kilde_id'])) return (isset($get['kilde']) && is_string($get['kilde'])) ? $get['kilde'] : '';
	return '';
}

/**
 * True when a pool request acts on another kilde than the cash journal. The page offers the pool only from a cash
 * journal line, and the pool is keyed to the cash-journal right, so a pool request for an order or a Historik entry
 * (or without a kilde) is turned away before anything changes.
 *
 * @param array<string, mixed> $get The query values.
 * @param array<string, mixed> $post The posted values.
 * @return bool
 */
function bilagPoolRefused(array $get, array $post) {
	return bilagPoolRequest($get, $post) && bilagRequestKilde($get, $post) !== 'kassekladde';
}

/**
 * The permission key for a request to includes/bilag.php.
 *
 * Viewing and attaching follow the kilde the page acts on (the posted one only together with a posted
 * kilde_id). The voucher pool (Gennemse, Ret filnavn, Indsæt from the pool, Slet) belongs to the cash journal; a pool
 * request for another kilde is refused on its own (bilagPoolRefused()). Runs before includes/std_func.php is loaded,
 * so it reads the arrays itself.
 *
 * @param array<string, mixed> $get The query values.
 * @param array<string, mixed> $post The posted values.
 * @return string The key for $permission_key.
 */
function bilagPermissionKey(array $get, array $post) {
	if (bilagPoolRequest($get, $post)) return 'finans.kassekladde';
	if (!empty($post['kilde_id'])) $kilde = isset($post['kilde']) ? (string) $post['kilde'] : '';
	else $kilde = isset($get['kilde']) ? (string) $get['kilde'] : '';
	if ($kilde === 'kassekladde') return 'finans.kassekladde';
	if ($kilde === 'ordrer') return 'debitor.ordre|kreditor.ordre';
	return 'debitor.konti|kreditor.konti';
}

/**
 * Ret filnavn: renames a pool file to the typed name. The new name keeps a-z, 0-9, _, - and . (æ/ø/å are spelled
 * ae/oe/aa, anything else becomes _) and the file's own extension. The rename goes through bilagPoolMove(); a name
 * that is taken, or a move that fails, leaves the file as it is and adds a message saying which to bilagPoolMoveErrors()
 * (SST-1086).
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
	if (bilagFileName($newName) === '' || $newName === $name) return $name;
	$reported = count(bilagPoolMoveErrors());
	$taken = false;
	if (bilagPoolMove($poolDir, $name, $newName, $taken)) return $newName;
	if (count(bilagPoolMoveErrors()) === $reported) {
		if ($taken) bilagPoolMoveErrors("$name er ikke omdøbt til $newName: navnet, dets .desc eller en anden fil med samme navn findes allerede i puljen.");
		else bilagPoolMoveErrors("$name er ikke omdøbt til $newName: filen kunne ikke flyttes.");
	}
	return $name;
}

/**
 * Renames a pool file without ever replacing another entry, and takes the file's own .desc along (SST-1086).
 *
 * Nothing moves when the new name is taken (file, folder or link, dangling too), or when the base name changes and a
 * .desc with the new base name exists, also when the file has no .desc of its own, or when the file's own .desc would
 * go to a base name another entry already has (b.jpg for b.pdf): there it would be shared, and Indsæt would leave it
 * behind (bilagPoolBaseTaken()). The .desc moves only when it is the
 * file's alone (bilagPoolOwnDesc()); a .desc that another file with the same base name shares stays where it is. When the
 * .desc cannot be moved the file is moved back; when that fails as well, the state is reported through
 * bilagPoolMoveErrors() and nothing is deleted.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $name The file's present name.
 * @param string $newName The name it gets.
 * @param bool|null $taken Set to true when nothing moved because a name was taken, false otherwise.
 * @return bool True when the file (and its own .desc) now has the new name.
 */
function bilagPoolMove($poolDir, $name, $newName, &$taken = null) {
	$taken = false;
	if (bilagFileInFolder($poolDir, $name) === '' || bilagFileName($newName) === '' || $newName === $name) return false;
	if (substr($newName, -5) === '.desc' || bilagPoolEntryExists("$poolDir/$newName")) {
		$taken = true;
		return false;
	}
	$base = pathinfo($name, PATHINFO_FILENAME);
	$newBase = pathinfo($newName, PATHINFO_FILENAME);
	$desc = '';
	if ($base !== $newBase) {
		$desc = bilagPoolOwnDesc($poolDir, $name);
		if (bilagPoolEntryExists("$poolDir/$newBase.desc") || ($desc !== '' && bilagPoolBaseTaken($poolDir, $newBase, $name))) {
			$taken = true;
			return false;
		}
	}
	if (!bilagPoolMoveEntry("$poolDir/$name", "$poolDir/$newName")) return false;
	if ($desc === '' || bilagPoolMoveEntry($desc, "$poolDir/$newBase.desc")) return true;
	if (!bilagPoolMoveEntry("$poolDir/$newName", "$poolDir/$name")) {
		bilagPoolMoveErrors("$name er omdøbt til $newName, men $base.desc kunne ikke flyttes med, og filen kunne ikke få sit gamle navn igen. Intet er slettet.");
	}
	return false;
}

/**
 * Whether another pool entry than $except has the base name $base (the name before the extension; a name without an
 * extension is its own base), .desc files left out (SST-1086).
 *
 * @param string $poolDir The pool folder.
 * @param string $base The base name.
 * @param string $except The entry that does not count (the file being renamed).
 * @return bool True when such an entry exists.
 */
function bilagPoolBaseTaken($poolDir, $base, $except) {
	foreach (scandir($poolDir) ?: array() as $entry) {
		if ($entry === '.' || $entry === '..' || $entry === $except || substr($entry, -5) === '.desc') continue;
		if (pathinfo($entry, PATHINFO_FILENAME) === $base) return true;
	}
	return false;
}

/**
 * Moves one folder entry to a name that is free, without ever replacing what has that name: a hard link and then the
 * old name removed (link() fails when the name is taken), or, where the file system has no hard links, a rename after
 * checking that the name is free.
 * Only a taken name and missing hard-link support are answered silently; any other failure shows its warning.
 *
 * @param string $from The entry's path.
 * @param string $to The new path.
 * @return bool True when the entry now has the new name only.
 */
function bilagPoolMoveEntry($from, $to) {
	if (bilagPoolEntryExists($to) || is_link($from) || !is_file($from)) return false;
	// link() warns when the name is taken (another request was first) or the file system has no hard links; those two
	// are answered by the return value, every other warning goes on to the handler that was there before (or PHP's).
	$noHardLinks = false;
	$previous = null;
	$previous = set_error_handler(function ($errno, $message, $file = '', $line = 0) use (&$noHardLinks, &$previous) {
		if (stripos($message, 'File exists') !== false) return true;
		if (preg_match('/Operation not (permitted|supported)|Function not implemented|Invalid cross-device link/i', $message)) {
			$noHardLinks = true;
			return true;
		}
		return is_callable($previous) ? (bool) call_user_func($previous, $errno, $message, $file, $line) : false;
	});
	try {
		$linked = link($from, $to);
	} finally {
		restore_error_handler();
	}
	if ($linked) {
		if (unlink($from)) return true;
		unlink($to);
		return false;
	}
	if (!$noHardLinks) return false;
	clearstatcache();
	if (bilagPoolEntryExists($to)) return false;
	return rename($from, $to);
}

/**
 * The messages of pool renames that could not be done as asked, for the page to show (SST-1086).
 *
 * @param string|null $add A message to add, or null to only read.
 * @param bool $clear True to empty the list first (a test runs several page calls in one process).
 * @return string[] The messages so far in this request.
 */
function bilagPoolMoveErrors($add = null, $clear = false) {
	static $errors = array();
	if ($clear) $errors = array();
	if ($add !== null) $errors[] = (string) $add;
	return $errors;
}

/**
 * Whether renaming a pool file would give it a name whose .desc (same base name, extension .desc) already exists.
 *
 * Slet removes a file's .desc by its base name, so a rename that changes the base name must not land on another
 * file's .desc; such a rename is left out and the file keeps its name.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $name The file's present name.
 * @param string $newName The name it would get.
 * @return bool True when the base name changes and the new base name's .desc is there.
 */
function bilagPoolDescTaken($poolDir, $name, $newName) {
	$base = pathinfo($name, PATHINFO_FILENAME);
	$newBase = pathinfo($newName, PATHINFO_FILENAME);
	return $base !== $newBase && bilagPoolEntryExists("$poolDir/$newBase.desc");
}

/**
 * Whether a folder entry exists, a link included even when it points nowhere (file_exists() follows links and says
 * false for a dangling one), so a name taken by a link is never treated as free.
 *
 * @param string $path The entry's path.
 * @return bool True when there is a file, folder or link with that path.
 */
function bilagPoolEntryExists($path) {
	return file_exists($path) || is_link($path);
}

/**
 * Slet: removes a pool file and its .desc (the same name with the extension .desc), and nothing else.
 *
 * The .desc is only removed when it is this file's alone: when another file in the pool has the same name before the
 * extension (invoice.jpg and invoice.pdf), the .desc stays for that file.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param mixed $name The pool file's name.
 * @return string[] The names removed from the folder.
 */
function bilagPoolDelete($poolDir, $name) {
	$removed = array();
	$name = bilagFileName($name);
	if ($name === '') return $removed;
	$path = bilagFileInFolder($poolDir, $name);
	if ($path === '' || !unlink($path)) return $removed;
	$removed[] = $name;
	$desc = bilagPoolOwnDesc($poolDir, $name);
	if ($desc !== '' && unlink($desc)) $removed[] = basename($desc);
	return $removed;
}

/**
 * A pool file's own .desc: the file with the same name and the extension .desc, when no other file in the pool has
 * that base name (invoice.jpg and invoice.pdf share invoice.desc, so it belongs to neither alone).
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $name The pool file's name (it may already be gone, as after Slet).
 * @return string The .desc's resolved path, or '' when there is none or it is shared.
 */
function bilagPoolOwnDesc($poolDir, $name) {
	$name = bilagFileName($name);
	if ($name === '' || substr($name, -5) === '.desc') return '';
	$base = pathinfo($name, PATHINFO_FILENAME);
	foreach (scandir($poolDir) ?: array() as $file) {
		if ($file !== $name && substr($file, -5) !== '.desc' && pathinfo($file, PATHINFO_FILENAME) === $base && bilagFileInFolder($poolDir, $file) !== '') return '';
	}
	return bilagFileInFolder($poolDir, $base . '.desc');
}

/**
 * The pool list's space rule, before the page is drawn: every file whose name has a space (not first) gets _ instead,
 * as the list did with mv, through bilagPoolMove(): a file that already has the new name is never replaced (SST-1086).
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @return array<string, string> Old name => new name, for the files that were renamed.
 */
function bilagPoolRenameSpaces($poolDir) {
	$renamed = array();
	if (!is_dir($poolDir)) return $renamed;
	$files = scandir($poolDir) ?: array();
	sort($files);
	foreach ($files as $file) {
		if (substr($file, -5) === '.desc' || !strpos($file, ' ') || bilagFileInFolder($poolDir, $file) === '') continue;
		$newFile = str_replace(' ', '_', $file);
		if (bilagPoolMove($poolDir, $file, $newFile)) $renamed[$file] = $newFile;
	}
	return $renamed;
}

/**
 * The pool file the page shows: the requested name when it is a regular file in the pool, otherwise the first entry
 * the folder lists that does not start with a dot, is not a .desc and is a regular file in the pool.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param mixed $requested The name the request asked for, or ''.
 * @return string The name, or '' when the pool has no file to show.
 */
function bilagPoolSelect($poolDir, $requested) {
	$name = bilagFileName($requested);
	if ($name !== '' && bilagFileInFolder($poolDir, $name) !== '') return $name;
	if (!is_dir($poolDir) || !($dh = opendir($poolDir))) return '';
	$name = '';
	while (($file = readdir($dh)) !== false) {
		if (substr($file, 0, 1) !== '.' && substr($file, -5) !== '.desc' && bilagFileInFolder($poolDir, $file) !== '') {
			$name = $file;
			break;
		}
	}
	closedir($dh);
	return $name;
}

/**
 * The shown pool file made viewable, as the page did before (same steps and the same test of success): æ ø å Æ Ø Å are
 * spelled ae oe aa AE OE AA and ( ) ? become _ and a name without an extension gets .pdf (bilagPoolMove(): never over
 * another entry, the own .desc along; SST-1086), and an image (bmp, jpg, jpeg, png, tif, tiff) is shrunk with mogrify when over 500 kB and
 * converted with convert; the pdf replaces the image when it exists and is over 10 bytes, otherwise it is removed.
 * The tools get an argument list (bilagRunProgram()), never a command line. A step that would give the file the base
 * name of a .desc already there is left out (bilagPoolDescTaken()). An image whose pdf name is already taken is not
 * converted, so an existing pdf is never replaced (the image stays as it is). The page reloads only when the name has changed.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $name The shown file's name.
 * @param string $execPath The folder that holds mogrify and convert.
 * @return array{0: string, 1: int} The file's name afterwards, and 1 when it changed (the page then reloads), else 0.
 */
function bilagPoolPrepare($poolDir, $name, $execPath) {
	if (bilagFileInFolder($poolDir, $name) === '') return array($name, 0);
	$shown = $name;
	$ext = pathinfo($name, PATHINFO_EXTENSION);
	foreach (array('æ' => 'ae', 'ø' => 'oe', 'å' => 'aa', 'Æ' => 'AE', 'Ø' => 'OE', 'Å' => 'AA', '(' => '_', ')' => '_', '?' => '_') as $from => $to) {
		if (strpos($name, $from) === false) continue;
		$newName = str_replace($from, $to, $name);
		if (bilagPoolMove($poolDir, $name, $newName)) $name = $newName;
	}
	if (!$ext) {
		if (bilagPoolMove($poolDir, $name, "$name.pdf")) $name .= '.pdf';
	}
	$newName = str_replace($ext, 'pdf', $name);
	if (strtolower($ext) != 'pdf' && in_array(strtolower($ext), array('bmp', 'jpg', 'jpeg', 'png', 'tif', 'tiff')) && !bilagPoolEntryExists("$poolDir/$newName") && !bilagPoolDescTaken($poolDir, $name, $newName)) {
		$size = filesize("$poolDir/$name");
		if ($size > 500000) bilagRunProgram(array("$execPath/mogrify", '-resize', round(50000000 / $size, 0) . '%', "$poolDir/$name"));
		bilagRunProgram(array("$execPath/convert", "$poolDir/$name", "$poolDir/$newName"));
		clearstatcache();
		if (file_exists("$poolDir/$newName")) {
			if (filesize("$poolDir/$newName") > 10) {
				unlink("$poolDir/$name");
				$name = $newName;
			} else unlink("$poolDir/$newName");
		}
	}
	return array($name, ($name !== $shown) ? 1 : 0);
}

/**
 * The copy of the shown pool file in temp/<db>/pulje, which holds that one file only (as `rm *; cp` did).
 *
 * Every file and link there goes first, hidden names and dangling links included. The copy is written only when its
 * own name is free afterwards (nothing left there: no link, folder or file that could not be removed) and the folder
 * itself is not a link, so it never writes through a link or outside the folder. A folder that cannot be written is
 * left as it is and gets no copy.
 *
 * @param string $poolDir The pool folder, e.g. "../documents/<db>/pulje".
 * @param string $tempDir The temp folder, e.g. "../temp/<db>/pulje".
 * @param string $name The shown file's name.
 * @return bool True when the copy is there.
 */
function bilagPoolTempCopy($poolDir, $tempDir, $name) {
	$source = bilagFileInFolder($poolDir, $name);
	if ($source === '') return false;
	if (is_link($tempDir)) return false;
	if (!is_dir($tempDir) && !mkdir($tempDir)) return false;
	// Nothing in a folder that cannot be written can be removed or replaced: no clean-up, no copy.
	if (!is_writable($tempDir)) return false;
	foreach (scandir($tempDir) ?: array() as $entry) {
		if ($entry === '.' || $entry === '..') continue;
		$old = "$tempDir/$entry";
		// A link goes too, also a dangling one (is_file() is false for it); folders stay, as rm * left them.
		if (is_link($old) || is_file($old)) unlink($old);
	}
	$target = "$tempDir/" . basename($source);
	if (is_link($target) || file_exists($target)) return false;
	return copy($source, $target);
}
