<?php
// 20261022 CDX/LH Dispatch each rendered mail using its recorded order id; report Stripe fallback failures.
// 20261022 CL/LH S5 Udskriv til = Stripe sends the pre-charge notice (invoice link, card, charge date); PDF mail on failure.
// 20261025 CL/ASR Link/Stripe mails also prepare the payment page's invoice page images (stripe_invoice_page_images).
// 20261126 CL/ASR Review round 1 (I9): a Stripe invoice that cannot be charged automatically (dated before the enrolment, below the card minimum, ...) is sent as the link mail, not the classic PDF mail.
// 20261205 CDX/ASR Guard queued recurring invoices against a concurrent manual send and expose the actual mail result to the scheduler.
// 20261206 CDX/ASR Never attempt a second transport after an uncertain scheduled link-mail attempt.

require_once __DIR__ . '/../reinvoicingGuard.php';

/**
 * Deliver one rendered batch entry. The mail index is independent of the source order index.
 * Classic mail keeps its existing arguments and result; Stripe failures always attempt it too.
 *
 * @param array<int, int|string> $mailOrderIds Order ids recorded when the mail entries were queued.
 * @param int $mailnr One-based mail index, also passed through to the classic sender.
 * @param string $pdf PDF rendered for this mail entry.
 * @param string $email Entry's recipient list.
 * @param string $language Entry's form language.
 * @param int|string $form Entry's form number.
 * @param string $subject Classic subject/template override.
 * @param string $text Classic body/template override.
 * @param string $attachments Classic attachment override.
 * @param callable $classicSender Classic mail transport; injectable for regression tests.
 * @return array{result: mixed, error: string} Classic result and a persistent batch error after fallback.
 */
function formSendMailEntryUntracked($mailOrderIds, $mailnr, $pdf, $email, $language, $form, $subject, $text, $attachments, $classicSender = 'send_mails') {
	if (!isset($mailOrderIds[$mailnr]) || (int)$mailOrderIds[$mailnr] <= 0) {
		throw new InvalidArgumentException('Missing order id for batch mail entry');
	}
	$ordreId = (int)$mailOrderIds[$mailnr];
	$failed = false;
	if ((int)$form === 4 && is_file(__DIR__ . '/../stripeIncludes/stripeInvoice.php')) {
		include_once(__DIR__ . '/../stripeIncludes/stripeInvoice.php');
		try {
			$delivery = stripe_invoice_delivery($ordreId);
			if ($delivery === 'link' || $delivery === 'stripe') {
				if (!stripe_invoice_pdf_cache($ordreId, $pdf)) {
					throw new RuntimeException('Invoice PDF cache failed');
				}
				// 20261025 CL/ASR prepare the payment page's invoice images now, not on the customer's first view
				stripe_invoice_page_images($ordreId, true);
				$inv = stripe_invoice_load($ordreId);
				if (!$inv) {
					throw new RuntimeException('Invoice not found for ' . $delivery . ' mail');
				}
				// Use the recipients queued with this PDF, as classic mail does.
				$inv['email'] = $email;
				// A Stripe invoice the charge job will not collect gets the link mail, so the customer can pay it from the page.
				if ($delivery === 'stripe' && !stripe_auto_charge_allowed($inv)) {
					$delivery = 'link';
				}
				if ($delivery === 'link' && !stripe_mail_invoice_link($inv)) {
					throw new RuntimeException('Invoice link mail failed');
				}
				// R18: an enrolled debtor still receives the invoice, with card and charge date, before the charge.
				if ($delivery === 'stripe' && !stripe_mail_invoice_notice($inv)) {
					throw new RuntimeException('Invoice pre-charge notice failed');
				}
				return array('result' => 'OK', 'error' => '');
			}
		} catch (Throwable $e) {
			if (($GLOBALS['reinvoicing_dispatch_id'] ?? 0) === $ordreId || isset($GLOBALS['reinvoicing_manual_attempt'][$ordreId])) {
				throw $e;
			}
			$failed = true;
			stripe_log('invoice delivery order ' . $ordreId . ': ' . $e->getMessage());
		}
	}
	if (!$failed) {
		return array('result' => $classicSender((string)$ordreId, $pdf, $email, $language, $form, $subject, $text, $attachments, $mailnr), 'error' => '');
	}
	try {
		$result = $classicSender((string)$ordreId, $pdf, $email, $language, $form, $subject, $text, $attachments, $mailnr);
		$sent = is_string($result) && ($result === 'OK' || strpos($result, 'Mail sent to ') === 0);
	} catch (Throwable $e) {
		stripe_log('classic invoice fallback order ' . $ordreId . ': ' . $e->getMessage());
		$result = false;
		$sent = false;
	}
	return array('result' => $result, 'error' => 'Ordre ' . $ordreId . ': Fakturamailen med link kunne ikke sendes. '
		. ($sent ? 'Klassisk PDF-mail er forsøgt.' : 'Klassisk PDF-mail kunne heller ikke sendes.'));
}

/** @return array{result:mixed,error:string} Dispatch one mail; preserve the result for an active scheduled attempt. */
function formSendMailEntry($mailOrderIds, $mailnr, $pdf, $email, $language, $form, $subject, $text, $attachments, $classicSender = 'send_mails') {
    $id = (int)($mailOrderIds[$mailnr] ?? 0);
    $reason = (int)$form === 4 ? reinvoicing_delivery_guard($id) : '';
    if ($reason !== '') {
        return array('result'=>false,'error'=>$reason);
    }
    if (($GLOBALS['reinvoicing_dispatch_id'] ?? 0) === $id && (!is_readable($pdf) || file_get_contents($pdf, false, null, 0, 5) !== '%PDF-')) {
        throw new RuntimeException('Fakturaens PDF kunne ikke dannes. Mailen er ikke sendt.');
    }
    $confirmed = false;
    try {
        $result = formSendMailEntryUntracked($mailOrderIds,$mailnr,$pdf,$email,$language,$form,$subject,$text,$attachments,$classicSender);
        $confirmed = $result['error'] === '' && is_string($result['result'])
            && ($result['result'] === 'OK' || strpos($result['result'], 'Mail sent to ') === 0);
        if (($GLOBALS['reinvoicing_dispatch_id'] ?? 0) === $id) {
            $GLOBALS['reinvoicing_mail_result'] = $result;
        }
        return $result;
    } finally {
        reinvoicing_manual_complete($id, $confirmed, 'sent', 'email');
    }
}
