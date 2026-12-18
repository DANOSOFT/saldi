<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/formFuncIncludes/statementInvoices.php --- ver 5.1.1 --- 2026-12-18 ---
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
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261217 CL/MMR SD-916 Open invoices and credit notes attached to an account statement mail: find them, make their PDFs like an invoice mail does.
//                 The mail is kept under a size limit, and what is left out is named. The temporary folder is also removed at shutdown.
//                 statementNotCreatedNotice() names a recipient who got nothing because the statement PDF failed.
// 20261218 CL/MMR SD-916 An open post brings its invoice along only when it is the invoice's own open post (refnr is the order, no kassekladde), not by the sign of its amount (CodeRabbit).
//                 A DO with a negative amount is found as a DO, and a payment row that names a settled credit note no longer brings it along.
//                 Each invoice's subfolder is made and checked before its print, and an error inside its print names that invoice as not made instead of stopping the statement (CodeRabbit).

if (!defined('STATEMENT_MAIL_ATTACHMENT_LIMIT')) {
	/**
	 * Most bytes of attachments, statement included, one account statement mail may carry.
	 *
	 * Attachments grow by a third when they are base64 encoded in the mail, so 7 MB of files
	 * make a mail of about 9.5 MB. That stays under 10 MB, the smallest message size limit
	 * still common at receiving mail servers.
	 */
	define('STATEMENT_MAIL_ATTACHMENT_LIMIT', 7 * 1024 * 1024);
}

if (!function_exists('statementMailLimitMegabytes')) {
	/**
	 * The attachment limit in megabytes as the user reads it, e.g. "7" or "0,5".
	 *
	 * @return string
	 */
	function statementMailLimitMegabytes() {
		return str_replace('.', ',', (string)round(STATEMENT_MAIL_ATTACHMENT_LIMIT / 1024 / 1024, 1));
	}
}

if (!function_exists('statementPdfMailCanAttach')) {
	/**
	 * Whether «Send som PDF» can carry the invoice PDFs on this installation.
	 *
	 * includes/formfunk.php picks the mailer with the same check: with the vendor folder beside the
	 * installation it is sendMail.php (current PHPMailer), otherwise oldSendMail.php. The old mailer
	 * (PHPMailer 5) cannot attach files on PHP 8, and that is not changed here, so the invoices are then
	 * left out of «Send som PDF» and the page says so. «Send mail(s)» uses mail() and attaches them anyway.
	 *
	 * @return bool
	 */
	function statementPdfMailCanAttach() {
		return file_exists(__DIR__ . '/../../../vendor/autoload.php');
	}
}

if (!function_exists('statementOpenInvoices')) {
	/**
	 * Finds the invoices and credit notes that stand open on an account statement.
	 *
	 * A row counts when it is an open post (udlignet is not '1') of the account dated inside the
	 * statement period that the invoice posting wrote for an invoiced order (art DO) or credit note
	 * (art DK) of the same account: its refnr is the order's id, its invoice number the order's, and
	 * it has no kassekladde (kladde_id 0), as includes/openpost.php tells invoice rows from payments.
	 * The order type is the order's own, not the sign of the amount, so a DO with a negative amount
	 * comes along, and a payment row that names an invoice or a settled credit note does not.
	 *
	 * @param int|string $accountId adresser.id of the customer.
	 * @param string $fromDate First statement date, YYYY-MM-DD.
	 * @param string $toDate Last statement date, YYYY-MM-DD.
	 * @return array<int, array{ordre_id: int, fakturanr: string, art: string}> In statement order, each order once.
	 */
	function statementOpenInvoices($accountId, $fromDate, $toDate) {
		$accountId = (int)$accountId;
		$fromDate = db_escape_string((string)$fromDate);
		$toDate = db_escape_string((string)$toDate);
		$invoices = array();
		$seenOrders = array();
		if (!$accountId || !$fromDate || !$toDate) {
			return $invoices;
		}
		$qtxt = "select o.id, o.fakturanr, o.art from openpost p, ordrer o where p.konto_id = '$accountId'";
		$qtxt .= " and p.transdate >= '$fromDate' and p.transdate <= '$toDate'";
		$qtxt .= " and (p.udlignet != '1' or p.udlignet is null) and p.faktnr is not null and p.faktnr != ''";
		$qtxt .= " and (p.kladde_id = 0 or p.kladde_id is null)";
		$qtxt .= " and o.id = p.refnr and o.konto_id = '$accountId' and o.fakturanr = trim(p.faktnr)";
		$qtxt .= " and o.art in ('DO', 'DK') and o.status >= 3";
		$qtxt .= " order by p.transdate, p.faktnr, p.id";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($order = db_fetch_array($q)) {
			if (isset($seenOrders[$order['id']])) {
				continue;
			}
			$seenOrders[$order['id']] = true;
			$invoices[] = array(
				'ordre_id' => (int)$order['id'],
				'fakturanr' => (string)$order['fakturanr'],
				'art' => (string)$order['art'],
			);
		}
		return $invoices;
	}
}

if (!function_exists('statementInvoicePdfs')) {
	/**
	 * Makes a PDF of each open invoice and credit note on an account statement.
	 *
	 * Each PDF comes from formularprint() in its mode 'kontoudtog', the same layout, language and
	 * background as when the invoice is mailed. Every invoice is printed into a subfolder of one
	 * folder of the statement's own (global $statementPrintFolder tells formularprint() where), so
	 * the user's print folder and a print waiting in it are not touched, and a print in another tab
	 * cannot remove the PDFs before the mail is sent. Remove the folder with statementInvoiceCleanup().
	 *
	 * @param int|string $accountId adresser.id of the customer.
	 * @param string $fromDate First statement date, YYYY-MM-DD.
	 * @param string $toDate Last statement date, YYYY-MM-DD.
	 * @return array{folder: string|null, files: array<int, array{path: string, name: string, fakturanr: string}>, failed: array<int, string>}
	 *         files: the PDFs in statement order; failed: invoice numbers without a PDF (formularprint() returned no
	 *         path, for example after a failed conversion step or without a layout).
	 */
	function statementInvoicePdfs($accountId, $fromDate, $toDate) {
		global $bruger_id, $charset, $db, $formularsprog, $statementPrintFolder;

		$result = array('folder' => null, 'files' => array(), 'failed' => array());
		$invoices = statementOpenInvoices($accountId, $fromDate, $toDate);
		if (!$invoices) {
			return $result;
		}
		$folder = "../temp/$db/kontoudtog_" . abs((int)$bruger_id) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6));
		if (!is_dir("../temp/$db")) {
			mkdir("../temp/$db", 0775);
		}
		if (!mkdir($folder, 0775)) {
			foreach ($invoices as $invoice) {
				$result['failed'][] = $invoice['fakturanr'];
			}
			return $result;
		}
		$result['folder'] = $folder;
		// The caller removes the folder after sending. A mailer that ends the request (exit) on a failed
		// delivery skips that, so the same cleanup also runs at shutdown; it does nothing once the folder is gone.
		$absoluteFolder = realpath($folder);
		if ($absoluteFolder) {
			register_shutdown_function('statementInvoiceCleanup', $absoluteFolder);
		}
		// formularprint() sets the customer's language in this global; the statement keeps its own.
		$statementLanguage = $formularsprog;
		foreach ($invoices as $index => $invoice) {
			$printFolder = "$folder/p$index";
			// Made here, so a folder that cannot be made names the invoice instead of failing inside formularprint().
			if (!mkdir($printFolder, 0775)) {
				$result['failed'][] = $invoice['fakturanr'];
				continue;
			}
			$statementPrintFolder = $printFolder;
			$bufferLevel = ob_get_level();
			ob_start();
			try {
				$pdf = formularprint($invoice['ordre_id'], 4, 0, $charset, 'kontoudtog');
			} catch (\Throwable $printError) {
				// E.g. fwrite() on a file that could not be opened (a full disk) throws a TypeError on PHP 8:
				// this invoice is named as not made, and the statement and the other invoices go on.
				$pdf = null;
			}
			while (ob_get_level() > $bufferLevel) {
				ob_end_clean();
			}
			$made = is_string($pdf) && substr($pdf, -4) == '.pdf' && dirname($pdf) === $printFolder && is_file($pdf) && filesize($pdf) > 0;
			if ($made) {
				$result['files'][] = array('path' => $pdf, 'name' => basename($pdf), 'fakturanr' => $invoice['fakturanr']);
			} else {
				$result['failed'][] = $invoice['fakturanr'];
			}
		}
		$statementPrintFolder = null;
		$formularsprog = $statementLanguage;
		return $result;
	}
}

if (!function_exists('statementAttachmentsWithinLimit')) {
	/**
	 * Picks the invoice PDFs that fit in the mail next to the statement.
	 *
	 * A statement that alone passes the limit is reported, and nothing is attached to it. Otherwise
	 * the PDFs are taken in statement order. One that would take the mail over the limit is left
	 * out, and the next ones are still tried, so a smaller invoice later on can still come along.
	 * Exactly the limit still fits.
	 *
	 * @param int $usedBytes Bytes the mail already carries (the statement itself).
	 * @param array<int, array{path: string, name: string, fakturanr: string}> $attachments
	 * @param int|null $limitBytes Defaults to STATEMENT_MAIL_ATTACHMENT_LIMIT.
	 * @return array{statementTooLarge: bool, included: array<int, array{path: string, name: string, fakturanr: string}>, skipped: array<int, string>}
	 *         skipped: invoice numbers left out because of the size.
	 */
	function statementAttachmentsWithinLimit($usedBytes, array $attachments, $limitBytes = null) {
		if ($limitBytes === null) {
			$limitBytes = STATEMENT_MAIL_ATTACHMENT_LIMIT;
		}
		$total = (int)$usedBytes;
		$result = array('statementTooLarge' => $total > $limitBytes, 'included' => array(), 'skipped' => array());
		foreach ($attachments as $attachment) {
			$size = is_file($attachment['path']) ? (int)filesize($attachment['path']) : 0;
			if (!$result['statementTooLarge'] && $size > 0 && $total + $size <= $limitBytes) {
				$total += $size;
				$result['included'][] = $attachment;
			} else {
				$result['skipped'][] = $attachment['fakturanr'];
			}
		}
		return $result;
	}
}

if (!function_exists('statementInvoiceNotice')) {
	/**
	 * Tells the user which invoices went with the statement and which were left out, and why.
	 *
	 * @param array<int, string> $attached Invoice numbers attached.
	 * @param array<int, string> $tooLarge Invoice numbers left out because of the mail size.
	 * @param array<int, string> $failed Invoice numbers whose PDF could not be made.
	 * @return string HTML; empty when there is nothing to tell.
	 */
	function statementInvoiceNotice(array $attached, array $tooLarge, array $failed) {
		global $sprog_id;

		$lines = array();
		if ($attached) {
			$lines[] = findtekst('statement.invoices_attached|Vedhæftede fakturaer:', $sprog_id) . ' ' . htmlspecialchars(implode(', ', $attached), ENT_QUOTES);
		} elseif (!$tooLarge && !$failed) {
			$lines[] = findtekst('statement.no_open_invoices|Der var ingen åbne fakturaer i perioden at vedhæfte.', $sprog_id);
		}
		if ($tooLarge) {
			$text = sprintf(findtekst('statement.invoices_too_large|Ikke vedhæftet, fordi mailen ellers ville blive for stor (over %s MB):', $sprog_id), statementMailLimitMegabytes());
			$lines[] = "<b style='color:#b00000'>" . $text . ' ' . htmlspecialchars(implode(', ', $tooLarge), ENT_QUOTES) . '</b>';
		}
		if ($failed) {
			$text = findtekst('statement.invoices_not_created|Ikke vedhæftet, fordi PDF-filen ikke kunne dannes:', $sprog_id);
			$lines[] = "<b style='color:#b00000'>" . $text . ' ' . htmlspecialchars(implode(', ', $failed), ENT_QUOTES) . '</b>';
		}
		return implode('<br>', $lines);
	}
}

if (!function_exists('statementTooLargeNotice')) {
	/**
	 * Tells the user that a statement was not sent because it alone passes the mail size limit.
	 *
	 * @param string $email The recipient the statement was for.
	 * @return string HTML.
	 */
	function statementTooLargeNotice($email) {
		global $sprog_id;

		$text = findtekst('statement.too_large_not_sent|Kontoudtoget til %s er ikke sendt, fordi det alene fylder mere end mailens grænse på %s MB.', $sprog_id);
		return "<b style='color:#b00000'>" . sprintf($text, htmlspecialchars((string)$email, ENT_QUOTES), statementMailLimitMegabytes()) . '</b>';
	}
}

if (!function_exists('statementNotCreatedNotice')) {
	/**
	 * Tells the user that nothing was sent to a recipient because the statement PDF could not be made or attached.
	 *
	 * @param string $email The recipient the statement was for.
	 * @return string HTML.
	 */
	function statementNotCreatedNotice($email) {
		global $sprog_id;

		$text = findtekst('statement.not_created_not_sent|Kontoudtoget til %s kunne ikke laves eller vedhæftes, så mailen er ikke sendt.', $sprog_id);
		return "<b style='color:#b00000'>" . sprintf($text, htmlspecialchars((string)$email, ENT_QUOTES)) . '</b>';
	}
}

if (!function_exists('statementInvoiceCleanup')) {
	/**
	 * Removes the folder statementInvoicePdfs() made, with the prints in it, once the mail has gone.
	 *
	 * Only a folder named kontoudtog_* is removed, so nothing else can be deleted by mistake.
	 *
	 * @param string|null $folder The folder from statementInvoicePdfs().
	 * @return void
	 */
	function statementInvoiceCleanup($folder) {
		if (!$folder || !is_dir($folder) || is_link($folder) || strpos(basename($folder), 'kontoudtog_') !== 0) {
			return;
		}
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($items as $item) {
			if ($item->isDir() && !$item->isLink()) {
				rmdir($item->getPathname());
			} else {
				unlink($item->getPathname());
			}
		}
		rmdir($folder);
	}
}
