<?php
// 20261207 CDX/ASR Authenticated read-only customer billing status and signed invoice link for the central admin panel.

require_once __DIR__ . '/../../../../core/BaseEndpoint.php';
require_once __DIR__ . '/../../../../../includes/stripeIncludes/stripeBillingNotice.php';

class PaymentNoticeEndpoint extends BaseEndpoint
{
	protected $permissionKey = 'debitor.ordre';

	protected function handleGet($id = null)
	{
		$customer = is_string($_GET['customer'] ?? null) ? $_GET['customer'] : '';
		if (preg_match('/^[0-9]{1,20}$/D', $customer) !== 1) {
			$this->sendResponse(false, null, 'A customer account number is required', 400);
			return;
		}
		$this->sendResponse(true, stripe_billing_notice($customer));
	}
}

(new PaymentNoticeEndpoint())->handleRequestMethod();
