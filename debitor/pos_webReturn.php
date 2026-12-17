<?php
// --- debitor/pos_webReturn.php ---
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
// "Retur af webordre" in the till (SD-882): find the invoiced web order, pick what the customer brings back and
// whether it goes back on stock, and how the till pays them back. The return itself is written by
// includes/orderFuncIncludes/webReturn.php.
//
// History:
// 20261215 CL/SS SD-882 Created: search, line picker, summary and Udfør retur, which a second click cannot repeat.
// 20261216 CL/SS SD-882 Follow items show under their item, with what they add to the refund.

/**
 * Session/account context supplied by includes/online.php.
 * @var int $regnaar
 * @var int $sprog_id
 */
@session_start();
$s_id = session_id();
ob_start();
$modulnr = 5;
$permission_key = 'pos.kasse';
$title = 'Retur af webordre';
$css = '../css/standard.css';
require __DIR__ . '/../includes/connect.php';
require __DIR__ . '/../includes/online.php';
require_once __DIR__ . '/../includes/std_func.php';
require_once __DIR__ . '/../includes/ordrefunc.php';
require_once __DIR__ . '/../includes/orderFuncIncludes/webReturn.php';

function web_return_html($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function web_return_qty(float $qty): string
{
	return rtrim(rtrim(dkdecimal($qty, 3), '0'), ',');
}

$regnaar = (int)$regnaar;
$search = trim((string)($_POST['search'] ?? $_GET['search'] ?? ''));
$orderId = (int)($_POST['ordre_id'] ?? $_GET['ordre_id'] ?? 0);
$step = (string)($_POST['step'] ?? '');
$methods = web_return_refund_methods($regnaar);
$method = in_array($_POST['method'] ?? '', $methods, true) ? $_POST['method'] : $methods[0];
$picks = is_array($_POST['picks'] ?? null) ? $_POST['picks'] : array();
$errors = array(
	'nothing_picked' => findtekst('8080|Vælg mindst én vare', $sprog_id),
	'too_many' => findtekst('8081|Mere end der er tilbage på linjen', $sprog_id),
	'bad_quantity' => findtekst('8082|Ugyldigt antal', $sprog_id),
	'unknown_line' => findtekst('8083|Linjen hører ikke til ordren', $sprog_id),
	'not_allowed' => findtekst('8074|Retur af webordre kræver, at kassen afregner debitorordrer (POS-indstillingen for sæt og debitorordrer).', $sprog_id),
	'unknown_method' => findtekst('8091|Ukendt betalingsform', $sprog_id),
	'not_a_web_order' => findtekst('8092|Ordren er ikke en faktureret webordre', $sprog_id),
	'no_register' => findtekst('8093|Vælg en kasse i kassesystemet først', $sprog_id),
);
$kasse = (int)($_COOKIE['saldi_pos'] ?? 0);
$done = null;
$notice = '';
$hits = array();
$order = null;
$checked = null;

if ($orderId && !($order = web_return_order($orderId))) {
	$orderId = 0;
}
if (!$order && $search !== '') {
	$hits = web_return_find($search);
	if (count($hits) === 1) {
		$order = $hits[0];
		$orderId = $order['id'];
	} elseif (!$hits) {
		$notice = findtekst('8073|Ingen fakturerede webordrer fundet', $sprog_id);
	}
}
if ($order && $step === 'finish') {
	$token = (string)($_POST['token'] ?? '');
	if ($token !== '' && isset($_SESSION['web_return_done'][$token])) {
		$done = $_SESSION['web_return_done'][$token];
	} elseif ($token === '' || !hash_equals((string)($_SESSION['web_return_token'] ?? ''), $token)) {
		$notice = findtekst('8089|Siden er udløbet. Kontrollér returneringen igen.', $sprog_id);
		$step = 'check';
	} else {
		unset($_SESSION['web_return_token']);
		$result = web_return_create($orderId, $picks, $method, $kasse, $regnaar, (string)$brugernavn);
		if ($result['ok']) {
			$done = $result + array('method' => $method, 'order_name' => $order['order_name']);
			$_SESSION['web_return_done'] = array_slice((array)($_SESSION['web_return_done'] ?? array()), -9, null, true) + array($token => $done);
		} else {
			$notice = $errors[$result['error']] ?? $result['error'];
			$step = 'check';
		}
	}
}
$lines = $order && !$done ? web_return_lines($orderId) : array();
if ($order && !$done && !$lines) {
	$notice = findtekst('8085|Der er intet tilbage at returnere på ordren', $sprog_id);
}
if ($order && $lines && $step === 'check') {
	$checked = web_return_check_picks($orderId, $picks);
	if (!$checked['ok']) {
		$notice = $notice !== '' ? $notice : $errors[$checked['error']];
		$checked = null;
	} else {
		$_SESSION['web_return_token'] = bin2hex(random_bytes(16));
	}
}

$returnUrl = 'pos_ordre.php';
$picked = static fn(int $lineId): array => is_array($picks[$lineId] ?? null) ? $picks[$lineId] : array();
?>
<style>
.web-return {font-family: sans-serif; font-size: 18px; max-width: 1000px; margin: 20px auto;}
.web-return h1 {font-size: 26px; margin: 0 0 16px;}
.web-return table {border-collapse: collapse; width: 100%; margin: 12px 0;}
.web-return th, .web-return td {padding: 8px; border-bottom: 1px solid #ccc; text-align: left;}
.web-return .num {text-align: right;}
.web-return tr.follow td {color: #555; font-size: 15px;}
.web-return input[type=text], .web-return select {font-size: 20px; padding: 6px;}
.web-return input.qty {width: 80px; text-align: right;}
.web-return input[type=checkbox] {transform: scale(1.6);}
.web-return button, .web-return .button {font-size: 20px; padding: 12px 24px; margin: 8px 8px 8px 0; cursor: pointer;}
.web-return .button {display: inline-block; border: 1px solid #888; background: #eee; color: #000; text-decoration: none;}
.web-return .notice {background: #fff3cd; border: 1px solid #e0c060; padding: 10px;}
.web-return .total {font-size: 24px; font-weight: bold;}
</style>
<main class="web-return">
<h1><?= web_return_html(findtekst('8070|Retur af webordre', $sprog_id)) ?></h1>
<?php if (!web_return_allowed($regnaar)): ?>
	<p class="notice"><?= web_return_html(findtekst('8074|Retur af webordre kræver, at kassen afregner debitorordrer (POS-indstillingen for sæt og debitorordrer).', $sprog_id)) ?></p>
	<a class="button" href="<?= web_return_html($returnUrl) ?>"><?= web_return_html(findtekst('30|Tilbage', $sprog_id)) ?></a>
</main>
<?php
	exit;
endif;
?>
<?php if ($notice !== ''): ?><p class="notice"><?= web_return_html($notice) ?></p><?php endif; ?>

<?php if ($done): ?>
	<p class="total"><?= web_return_html(findtekst('8088|Returneringen er bogført', $sprog_id)) ?>: <?= web_return_html($done['order_name']) ?>,
		<?= web_return_html(findtekst('1102|Kreditnota', $sprog_id)) ?> <?= web_return_html($done['fakturanr']) ?>,
		<?= web_return_html(dkdecimal(abs($done['amount']), 2)) ?> (<?= web_return_html($done['method'] === 'Kontant' ? findtekst('370|Kontant', $sprog_id) : $done['method']) ?>)</p>
	<a class="button" href="pos_webReturn.php"><?= web_return_html(findtekst('8079|Ny søgning', $sprog_id)) ?></a>
	<a class="button" href="<?= web_return_html($returnUrl) ?>"><?= web_return_html(findtekst('8090|Til kassen', $sprog_id)) ?></a>

<?php elseif (!$order): ?>
	<form method="post" action="pos_webReturn.php" autocomplete="off">
		<label for="search"><?= web_return_html(findtekst('8071|Shopify-ordre eller fakturanr.', $sprog_id)) ?></label><br>
		<input type="text" id="search" name="search" value="<?= web_return_html($search) ?>" autofocus>
		<button type="submit"><?= web_return_html(findtekst('8072|Søg', $sprog_id)) ?></button>
	</form>
	<?php if (count($hits) > 1): ?>
		<table>
			<tr><th><?= web_return_html(findtekst('8086|Webordre', $sprog_id)) ?></th><th><?= web_return_html(findtekst('643|Faktura', $sprog_id)) ?></th>
				<th><?= web_return_html(findtekst('35|Kunde', $sprog_id)) ?></th><th><?= web_return_html(findtekst('438|Dato', $sprog_id)) ?></th>
				<th class="num"><?= web_return_html(findtekst('2373|I alt', $sprog_id)) ?></th><th></th></tr>
			<?php foreach ($hits as $hit): ?>
				<tr><td><?= web_return_html($hit['order_name']) ?></td><td><?= web_return_html($hit['fakturanr']) ?></td>
					<td><?= web_return_html($hit['firmanavn']) ?></td><td><?= web_return_html(dkdato($hit['fakturadate'])) ?></td>
					<td class="num"><?= web_return_html(dkdecimal($hit['sum'] + $hit['moms'], 2)) ?></td>
					<td><form method="post" action="pos_webReturn.php">
						<input type="hidden" name="ordre_id" value="<?= $hit['id'] ?>">
						<button type="submit"><?= web_return_html(findtekst('586|Vælg', $sprog_id)) ?></button>
					</form></td></tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>
	<a class="button" href="<?= web_return_html($returnUrl) ?>"><?= web_return_html(findtekst('30|Tilbage', $sprog_id)) ?></a>

<?php else: ?>
	<p><b><?= web_return_html($order['order_name']) ?></b> &middot; <?= web_return_html(findtekst('643|Faktura', $sprog_id)) ?> <?= web_return_html($order['fakturanr']) ?>
		&middot; <?= web_return_html($order['firmanavn']) ?> &middot; <?= web_return_html(dkdato($order['fakturadate'])) ?></p>
	<form method="post" action="pos_webReturn.php" autocomplete="off">
		<input type="hidden" name="ordre_id" value="<?= $orderId ?>">
		<?php if ($checked): ?>
			<table>
				<tr><th><?= web_return_html(findtekst('917|Varenr.', $sprog_id)) ?></th><th><?= web_return_html(findtekst('914|Beskrivelse', $sprog_id)) ?></th>
					<th class="num"><?= web_return_html(findtekst('8076|Antal retur', $sprog_id)) ?></th><th><?= web_return_html(findtekst('8077|Læg på lager', $sprog_id)) ?></th>
					<th class="num"><?= web_return_html(findtekst('2373|I alt', $sprog_id)) ?></th></tr>
				<?php
				foreach ($lines as $line):
					if (!isset($checked['picks'][$line['line_id']])) {
						continue;
					}
					$pick = $checked['picks'][$line['line_id']];
				?>
					<tr><td><?= web_return_html($line['varenr']) ?></td><td><?= web_return_html($line['beskrivelse']) ?></td>
						<td class="num"><?= web_return_html(web_return_qty($pick['antal'])) ?></td>
						<td><?= $pick['restock'] ? '&#10003;' : '&ndash;' ?></td>
						<td class="num"><?= web_return_html(dkdecimal($pick['antal'] * $line['unit_amount'], 2)) ?>
							<input type="hidden" name="picks[<?= $line['line_id'] ?>][antal]" value="<?= web_return_html($pick['antal']) ?>">
							<input type="hidden" name="picks[<?= $line['line_id'] ?>][restock]" value="<?= $pick['restock'] ? '1' : '' ?>"></td></tr>
					<?php foreach ($line['followers'] as $follower): $followQty = $pick['antal'] * $follower['per_unit']; ?>
						<tr class="follow"><td>+ <?= web_return_html($follower['varenr']) ?></td><td><?= web_return_html($follower['beskrivelse']) ?></td>
							<td class="num"><?= web_return_html(web_return_qty($followQty)) ?></td><td></td>
							<td class="num"><?= web_return_html(dkdecimal($followQty * $follower['unit_amount'], 2)) ?></td></tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</table>
			<p class="total"><?= web_return_html(findtekst('8084|Udbetales til kunden', $sprog_id)) ?>:
				<?= web_return_html(dkdecimal(web_return_refund_amount($orderId, $checked['picks']), 2)) ?> (<?= web_return_html($method === 'Kontant' ? findtekst('370|Kontant', $sprog_id) : $method) ?>)</p>
			<input type="hidden" name="method" value="<?= web_return_html($method) ?>">
			<input type="hidden" name="token" value="<?= web_return_html($_SESSION['web_return_token']) ?>">
			<button type="submit" name="step" value="edit"><?= web_return_html(findtekst('30|Tilbage', $sprog_id)) ?></button>
			<button type="submit" name="step" value="finish" onclick="this.form.querySelectorAll('button').forEach(b => b.style.visibility = 'hidden')"><?= web_return_html(findtekst('8087|Udfør retur', $sprog_id)) ?></button>
		<?php elseif ($lines): ?>
			<table>
				<tr><th><?= web_return_html(findtekst('917|Varenr.', $sprog_id)) ?></th><th><?= web_return_html(findtekst('914|Beskrivelse', $sprog_id)) ?></th>
					<th class="num"><?= web_return_html(findtekst('915|Pris', $sprog_id)) ?></th><th class="num"><?= web_return_html(findtekst('8075|Tilbage at returnere', $sprog_id)) ?></th>
					<th class="num"><?= web_return_html(findtekst('8076|Antal retur', $sprog_id)) ?></th><th><?= web_return_html(findtekst('8077|Læg på lager', $sprog_id)) ?></th></tr>
				<?php
				foreach ($lines as $line):
					$pick = $picked($line['line_id']);
					$restock = $step === '' || !empty($pick['restock']);
				?>
					<tr><td><?= web_return_html($line['varenr']) ?></td><td><?= web_return_html($line['beskrivelse']) ?></td>
						<td class="num"><?= web_return_html(dkdecimal($line['unit_amount'], 2)) ?></td>
						<td class="num"><?= web_return_html(web_return_qty($line['remaining_antal'])) ?></td>
						<td class="num"><input class="qty" type="text" inputmode="decimal" name="picks[<?= $line['line_id'] ?>][antal]" value="<?= web_return_html($pick['antal'] ?? '') ?>"></td>
						<td><input type="checkbox" name="picks[<?= $line['line_id'] ?>][restock]" value="1"<?= $restock ? ' checked' : '' ?>></td></tr>
					<?php foreach ($line['followers'] as $follower): ?>
						<tr class="follow"><td>+ <?= web_return_html($follower['varenr']) ?></td><td><?= web_return_html($follower['beskrivelse']) ?></td>
							<td class="num"><?= web_return_html(dkdecimal($follower['unit_amount'] * $follower['per_unit'], 2)) ?></td><td></td><td></td><td></td></tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</table>
			<label for="method"><?= web_return_html(findtekst('8078|Udbetales som', $sprog_id)) ?></label>
			<select id="method" name="method">
				<?php foreach ($methods as $option): ?>
					<option value="<?= web_return_html($option) ?>"<?= $option === $method ? ' selected' : '' ?>><?= web_return_html($option === 'Kontant' ? findtekst('370|Kontant', $sprog_id) : $option) ?></option>
				<?php endforeach; ?>
			</select><br>
			<button type="submit" name="step" value="check"><?= web_return_html(findtekst('1991|Fortsæt', $sprog_id)) ?></button>
		<?php endif; ?>
	</form>
	<a class="button" href="pos_webReturn.php"><?= web_return_html(findtekst('8079|Ny søgning', $sprog_id)) ?></a>
	<a class="button" href="<?= web_return_html($returnUrl) ?>"><?= web_return_html(findtekst('81|Afbryd', $sprog_id)) ?></a>
<?php endif; ?>
</main>
</body>
</html>
