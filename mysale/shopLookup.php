<?php
// 20260915 CDX/PHR Shop/customer lookup for the existing MySale portal.
// 20260915 CDX/PHR Clear customer state on logout while retaining the Saldi staff login.
// 20260917 CL/LH Ignore customer rows (rettigheder='0') when resolving the staff session.
// 20261105 CL/LH A Mit salg sign-in is for one customer of one regnskab: mySaleSignIn() records both and mySaleSignedInAs() asks for both.
//                Logout also clears the regnskab.
// 20261210 CL/MMR SST-1045: mySaleBookingAccess() says whether Mit salg's payment link and confirmation mail may act on a booking for the session.
//                 rental_booking_noted() and rental_booking_mysale_notes() come from includes/stdFunc/rentalBookingCustomer.php, loaded here.
// 20261217 CL/SS SST-816 Logging out of a customer's own Mit salg link returns to that link (which asks for the password), not to the staff login.
//                The logout form carries the link's id (mySaleInviteId()); mySaleLogoutTarget() sends staff to customer-number entry as before, everyone else back to the link.
//                mySaleStaffLogin() is the staff-session check mySaleShopLookup() already made.
// 20261217 CL/SS SST-816 A customer's logout lands on the link with loggedout=1, so the link does not sign a customer without a password straight back in.
//                mySaleLoggedOutNotice() says so and links to the link again.

require_once __DIR__ . '/../includes/stdFunc/rentalBookingCustomer.php';

/**
 * @return bool Whether a valid customer logout was requested.
 */
function mySaleCustomerLogout(array &$session, $token) {
	if (!is_string($token) || empty($session['mySaleLogoutToken'])
		|| !hash_equals($session['mySaleLogoutToken'], $token)) {
		return false;
	}
	foreach (array('mySalePw', 'mySaleAcId', 'mySaleDb', 'mySale', 'linkLog', 'mySaleLogoutToken') as $key) {
		unset($session[$key]);
	}
	return true;
}

/**
 * Signs the Mit salg session in as a customer of a regnskab: the adresser id and the database that row is in.
 * mySaleSignedInAs() asks for both, so a sign-in at one shop is no claim to the customer with the same id at another.
 *
 * @param array<string, mixed> $session   $_SESSION
 * @param string               $sessionId session_id() of the request that signed the customer in
 * @param int|string           $accountId adresser.id of the customer
 * @param string               $db        the regnskab's database
 * @return void
 */
function mySaleSignIn(array &$session, $sessionId, $accountId, $db) {
	$session['mySalePw'] = $sessionId;
	$session['mySaleAcId'] = $accountId;
	$session['mySaleDb'] = $db;
}

/**
 * Whether the Mit salg session is signed in (mySaleSignIn()) as this customer of this regnskab.
 * A session from a sign-in that recorded no regnskab is not.
 *
 * @param array<string, mixed> $session   $_SESSION
 * @param string               $sessionId session_id() of this request
 * @param int|string           $accountId adresser.id the request is about
 * @param string               $db        the regnskab's database the request is about
 * @return bool
 */
function mySaleSignedInAs(array $session, $sessionId, $accountId, $db) {
	return is_string($sessionId) && $sessionId !== '' && ($session['mySalePw'] ?? null) === $sessionId
		&& (int)$accountId > 0 && (int)($session['mySaleAcId'] ?? 0) === (int)$accountId
		&& is_string($db) && $db !== '' && ($session['mySaleDb'] ?? null) === $db;
}

/** @return void */
function mySaleRemoveCustomerSession($sessionId) {
	$session = db_escape_string($sessionId);
	// Only remove temporary customer entries, never the logged-in staff entry.
	db_modify("DELETE FROM online WHERE session_id='$session' AND rettigheder='0' AND regnskabsaar='0'", __FILE__ . ' ' . __LINE__, true);
}

/**
 * The id of a customer's own Mit salg link (mysale.php?id=<hex>), or '' when $value is not one.
 *
 * @param mixed $value
 * @return string
 */
function mySaleInviteId($value) {
	return (is_string($value) && $value !== '' && strlen($value) <= 1000 && ctype_xdigit($value)) ? $value : '';
}

/**
 * Where a Mit salg logout goes: staff (a Saldi login in this session) to customer-number entry, a customer back to the
 * link they came in on, marked loggedout=1: it asks for the password again, or for a customer without one says they
 * are logged out (mySaleLoggedOutNotice()). Without a link it is customer-number entry, as before.
 *
 * @param bool  $staff    Whether the session has a Saldi staff login (mySaleStaffLogin()).
 * @param mixed $inviteId The link's id the logout form sent.
 * @return string
 */
function mySaleLogoutTarget($staff, $inviteId) {
	$id = mySaleInviteId($inviteId);
	return (!$staff && $id !== '') ? 'mysale.php?id=' . $id . '&loggedout=1' : 'mysale.php';
}

/**
 * What mysale.php shows a customer without a password who has just logged out: opening the link alone signs such a
 * customer in, so after a logout the page says they are logged out and links to the link again instead.
 *
 * @param mixed $inviteId The link's id.
 * @return void
 */
function mySaleLoggedOutNotice($inviteId) {
	$id = mySaleInviteId($inviteId);
	print "<center><p>" . htmlspecialchars(findtekst('9510|Du er logget ud.', 1), ENT_QUOTES, 'UTF-8') . "</p>";
	if ($id !== '') {
		print "<p><a href='mysale.php?id=$id'>" . htmlspecialchars(findtekst('9511|Åbn Mit salg igen', 1), ENT_QUOTES, 'UTF-8') . "</a></p>";
	}
	print "</center>";
}

/**
 * The session's Saldi staff login from the master's online table, or false. Customer portal rows share the session_id
 * but carry rights '0', and a login older than a day does not count.
 *
 * @param string $sessionId The PHP session id.
 * @return array{db: string, rettigheder: string, logtime: string}|false
 */
function mySaleStaffLogin($sessionId) {
	$session = db_escape_string($sessionId);
	$q = db_select("SELECT db,rettigheder,logtime FROM online WHERE session_id='$session' AND rettigheder <> '0' ORDER BY logtime DESC LIMIT 1", __FILE__ . ' ' . __LINE__, true);
	$login = db_fetch_array($q);
	if (!$login || empty($login['db']) || empty($login['rettigheder']) || (int)$login['logtime'] < time() - 86400) {
		return false;
	}
	return $login;
}

/**
 * The «Log af» form. It posts the logout with its token, and the id of the link the page was opened with, so the
 * logout can return a customer to it (mySaleLogoutTarget()).
 *
 * @param string $token    The session's logout token (mySaleLogoutToken).
 * @param mixed  $inviteId The link's id the page was opened with; left out when it is not one (mySaleInviteId()).
 * @return void
 */
function mySaleCustomerLogoutButton($token, $inviteId = null) {
	$id = mySaleInviteId($inviteId);
	?>
	<form method="post" action="mysale.php" style="text-align:right;padding:12px;">
		<input type="hidden" name="action" value="logout_customer">
		<input type="hidden" name="logoutToken" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
<?php if ($id !== '') { ?>
		<input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>">
<?php } ?>
		<button type="submit" style="padding:10px 20px;cursor:pointer;"><?= 'Log af' ?></button>
	</form>
	<?php
}

/**
 * Resolve the active Saldi staff session and look up a debtor in its tenant.
 *
 * @return array{shop: string, error: string, redirect: string}
 */
function mySaleShopLookup($sessionId, $customerNumber, $host, callable $connectTenant) {
	$result = array('shop' => '', 'error' => '', 'redirect' => '');
	$session = db_escape_string($sessionId);
	// Customer portal rows share the session_id but carry rights='0', so a newer customer row cannot shadow the staff login.
	$login = mySaleStaffLogin($sessionId);
	if (!$login) {
		$result['redirect'] = '../index/index.php';
		return $result;
	}
	$tenant = db_escape_string($login['db']);
	$q = db_select("SELECT regnskab,db,lukket,lukkes FROM regnskab WHERE db='$tenant'", __FILE__ . ' ' . __LINE__, true);
	$account = db_fetch_array($q);
	if (!$account || $account['lukket'] === 'on'
		|| (!empty($account['lukkes']) && $account['lukkes'] !== '2099-12-31'
			&& strtotime($account['lukkes']) <= strtotime(date('Y-m-d')))) {
		$result['error'] = 'Regnskabet er lukket eller findes ikke. Kontakt butikken.';
		return $result;
	}
	$now = time();
	db_modify("UPDATE online SET logtime='$now' WHERE session_id='$session'", __FILE__ . ' ' . __LINE__, true);
	$result['shop'] = $account['regnskab'];
	if ($customerNumber === '') {
		return $result;
	}
	if (!ctype_digit($customerNumber)) {
		$result['error'] = 'Indtast et gyldigt kundenummer.';
		return $result;
	}
	if (!$connectTenant($account['db'])) {
		$result['error'] = 'Butikken kunne ikke åbnes. Prøv igen senere.';
		return $result;
	}
	$number = db_escape_string($customerNumber);
	$q = db_select("SELECT id,kontonr FROM adresser WHERE kontonr='$number' AND art='D' ORDER BY id LIMIT 2", __FILE__ . ' ' . __LINE__);
	$customer = db_fetch_array($q);
	if (!$customer || db_fetch_array($q)) {
		$result['error'] = 'Kundenummeret blev ikke fundet entydigt. Kontrollér nummeret eller kontakt butikken.';
		return $result;
	}
	$id = bin2hex((int)$customer['id'] . '|' . $customer['kontonr'] . '@' . $account['db'] . '@' . $host);
	$result['redirect'] = 'mysale.php?id=' . $id;
	return $result;
}

/**
 * @param array{shop: string, error: string, redirect: string} $lookup
 * @return void
 */
function mySaleShopLookupForm($customerNumber, array $lookup) {
	$escape = function ($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); };
	?>
<!doctype html>
<html lang="da">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Mit salg</title>
	<style>
		body { font-family: Arial, sans-serif; background: #eeeef0; margin: 0; color: #222; }
		main { max-width: 360px; margin: 10vh auto; padding: 24px; background: white; border-radius: 8px; }
		label, input, button { display: block; box-sizing: border-box; width: 100%; margin-top: 12px; }
		input, button { padding: 12px; font: inherit; }
		button { background: #114691; color: white; border: 0; border-radius: 4px; cursor: pointer; }
		.error { color: #a21c1c; }
	</style>
</head>
<body><main>
	<h1><?= 'Mit salg' ?></h1>
	<?php if ($lookup['error'] !== '') { ?>
		<p class="error" role="alert"><?= $escape($lookup['error']) ?></p>
	<?php } ?>
	<?php if ($lookup['shop'] !== '') { ?>
		<h2><?= $escape($lookup['shop']) ?></h2>
		<form method="post" action="mysale.php">
			<label for="kundenummer"><?= 'Kundenummer' ?></label>
			<input id="kundenummer" name="kundenummer" inputmode="numeric" pattern="[0-9]+" value="<?= $escape($customerNumber) ?>" required autofocus>
			<button type="submit"><?= 'Fortsæt' ?></button>
		</form>
	<?php } ?>
</main></body></html>
	<?php
}

/**
 * Whether Mit salg's payment link and confirmation mail (vibrantPaymentLink.php, sendMail.php) may act on this booking
 * for the session, as updateBooking in mysale/api.php asks: only a booking this session made through Mit salg
 * (rental_booking_noted() under rental_booking_mysale_notes()), and only while Mit salg has the booking's customer
 * signed in at this regnskab. The booking's customer is asked for only once the booking is known to be the session's.
 * A booking that is gone has no customer: then the customer the session is signed in as is asked about.
 *
 * @param array<string, mixed> $session         the visitor's session (rental_booking_session_read())
 * @param string               $sessionId       session_id() of this request
 * @param mixed                $bookingId       the booking id as the request sent it; anything but a whole number or its digits is unknown
 * @param string               $db              the regnskab's database
 * @param callable             $bookingCustomer the booking's adresser.id from its id, 0 when it is gone (rental_booking_cust_id())
 * @return string 'ok', 'unknown' (not a booking this session made through Mit salg) or 'signed_out'
 */
function mySaleBookingAccess(array $session, $sessionId, $bookingId, $db, callable $bookingCustomer) {
	if (!rental_booking_noted($session, $bookingId, rental_booking_mysale_notes($db))) {
		return 'unknown';
	}
	$customer = (int)$bookingCustomer((int)$bookingId);
	if ($customer <= 0) {
		$customer = (int)ifset($session, 'mySaleAcId', 0);
	}
	return mySaleSignedInAs($session, $sessionId, $customer, $db) ? 'ok' : 'signed_out';
}
