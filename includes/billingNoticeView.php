<?php
// 20261207 CDX/ASR Payment banner in the shared shell and per-customer controls in the central admin panel.

/** Render an initially hidden banner; all customer data comes from the authenticated endpoint. */
function billing_notice_banner(int $language): void
{
	$text = static function (string $key) use ($language): string {
		return htmlspecialchars(topbar_utf8(findtekst($key, $language)), ENT_QUOTES, 'UTF-8');
	};
	?>
	<aside class="billing-notice" id="billing-notice" hidden role="status"
		data-invoice="<?= $text('billing.notice.invoice|Faktura %s · %s %s · forfaldt %s') ?>"
		data-enrol="<?= $text('billing.notice.enrol|Betal og tilknyt kort') ?>"
		data-pay="<?= $text('billing.notice.pay|Se og betal faktura') ?>">
		<div class="billing-notice__text">
			<strong><?= $text('billing.notice.title|Du har en ubetalt faktura fra Saldi') ?></strong>
			<p><?= $text('billing.notice.body|Fakturaen er forfalden. Betal den for at undgå afbrydelse af din adgang.') ?></p>
			<p data-billing-enrol><?= $text('billing.notice.automatic|Tilknyt et kort på betalingssiden, så fremtidige fakturaer betales automatisk.') ?></p>
			<span data-billing-invoice></span>
		</div>
		<a class="billing-notice__button" data-billing-link target="_blank" rel="noopener noreferrer"></a>
	</aside>
	<?php
}

/**
 * Render the same status that ledger administrators receive, plus master-owned mapping and opt-out.
 * @param array{enabled: bool, customer: string} $config
 * @param array<string, mixed> $result
 */
function billing_notice_admin_card(int $ledgerId, array $config, array $result, string $csrf): void
{
	$h = static function ($value): string {
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	};
	$labels = array('disabled' => 'Beskeden er slået fra for dette regnskab.', 'unmapped' => 'Angiv kundens kundenummer i jeres faktureringsregnskab for at aktivere kontrollen.',
		'unavailable' => 'Betalingsstatus kan ikke hentes. Kunden får ingen betalingsbesked, før status kan bekræftes.',
		'not_found' => 'Kundenummeret kunne ikke findes entydigt i faktureringsregnskabet.', 'clear' => 'Ingen forfaldne, ubetalte fakturaer. Kunden får ingen betalingsbesked.',
		'overdue' => 'Der er en forfalden, ubetalt faktura. Regnskabets administratorer får betalingsbeskeden.');
	?>
	<div class="card">
		<div class="card-header">Betalingsbesked i kundens regnskab</div>
		<div class="card-body">
			<p><?= $h($labels[$result['status']] ?? $labels['unavailable']) ?></p>
			<?php if (!empty($result['customer'])) { ?>
				<p><strong><?= $h($result['customer']['name']) ?></strong> · Kundenr. <?= $h($result['customer']['number']) ?></p>
			<?php } ?>
			<?php if (!empty($result['invoice'])) { ?>
				<p>Faktura <?= $h($result['invoice']['number']) ?> · <?= $h(number_format($result['invoice']['amount_ore'] / 100, 2, ',', '.')) ?> <?= $h($result['invoice']['currency']) ?></p>
				<p><a href="<?= $h($result['invoice']['url']) ?>" target="_blank" rel="noopener noreferrer">Åbn kundens betalingsside</a></p>
			<?php } ?>
			<form method="post" action="admin_panel.php?regnskab_id=<?= (int)$ledgerId ?>">
				<input type="hidden" name="action" value="save_billing_notice">
				<input type="hidden" name="regnskab_id" value="<?= (int)$ledgerId ?>">
				<input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
				<div class="form-group">
					<label for="billing-customer">Kundenummer i faktureringsregnskabet</label>
					<input id="billing-customer" name="billing_customer" value="<?= $h($config['customer']) ?>" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" autocomplete="off">
					<p>Brug kundenummeret fra debitorkortet. Navn og CVR bruges ikke til at vælge kunden.</p>
				</div>
				<div class="license-row">
					<label for="billing-enabled">Vis automatisk betalingsbesked til regnskabets administratorer</label>
					<label class="toggle-switch">
						<input id="billing-enabled" type="checkbox" name="billing_enabled" value="1"<?= $config['enabled'] ? ' checked' : '' ?>>
						<span class="toggle-slider"></span>
					</label>
				</div>
				<p>Beskeden forsvinder, når betalingen er registreret. Planlagt lukning styres fortsat under Kontoindstillinger.</p>
				<button class="btn btn-small btn-success" type="submit">Gem betalingsbesked</button>
			</form>
		</div>
	</div>
	<?php
}
