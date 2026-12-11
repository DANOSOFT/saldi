<?php
// 20261211 CDX/ASR Show per-ledger rollout status and operator controls within the existing subscription tab.
// 20261211 CDX/ASR Explain that new ledgers already have package-specific menus during observation.

/** @return string Operator-facing rollout label shared by the account list and subscription card. */
function ent_rollout_label(string $mode): string
{
	if ($mode === EntitlementMode::ENFORCE) return vr_t('Pakkebegrænsninger aktive', 'Package restrictions active');
	if ($mode === EntitlementMode::OBSERVE) return vr_t('Logtilstand', 'Observation');
	return vr_t('Hidtidig adgang', 'Existing access');
}

/** @return string Feedback for a validated operator action; error keys never appear in the UI. */
function ent_rollout_feedback(?string $error): string
{
	$messages = array(
		'operator_required' => vr_t('Kun Saldis operatører kan ændre pakkereglerne.', 'Only Saldi operators may change package enforcement.'),
		'not_ready' => vr_t('Pakkereglerne afventer installationsopdateringen.', 'Package enforcement awaits the installation update.'),
		'invalid_mode' => vr_t('Vælg logtilstand eller aktive pakkebegrænsninger.', 'Choose observation or active package restrictions.'),
		'reason_required' => vr_t('Skriv en begrundelse på højst 500 tegn.', 'Enter a reason of at most 500 characters.'),
		'review_required' => vr_t('Bekræft, at loggen og regnskabets aftale er gennemgået før aktivering.', 'Confirm that the log and this ledger’s agreement were reviewed before activation.'),
		'legacy_account' => vr_t('Regnskabet beholder sin hidtidige adgang og kan ikke aktiveres i denne udrulning.', 'This ledger retains its existing access and cannot be enrolled in this rollout.'),
		'stale_mode' => vr_t('Status er ændret, efter du åbnede siden. Kontrollér status og prøv igen.', 'The mode changed since this page was opened. Check the current mode and try again.'),
		'save_failed' => vr_t('Pakkereglerne blev ikke gemt. Prøv igen.', 'Package enforcement was not saved. Try again.'),
	);
	return $error === null ? vr_t('Pakkeregler gemt for dette regnskab.', 'Package enforcement saved for this ledger.')
		: ($messages[$error] ?? $messages['save_failed']);
}

/** @return void Draw current rollout status and controls; the existing panel supplies CSRF protection and PRG. */
function ent_rollout_render(array $ent): void
{
	$mode = ent_rollout_mode($ent['row'] ?? null);
	print '<section class="vr-sect"><h2>' . vr_t('Pakkeregler for dette regnskab', 'Package enforcement for this ledger') . '</h2><div class="vr-card">';
	print '<div class="vr-foot" style="display:block"><b>' . vr_h(ent_rollout_label($mode)) . '</b><p class="vr-sub">';
	if ($mode === EntitlementMode::LEGACY) {
		print vr_t('Regnskabet beholder sin hidtidige adgang. Pakke, tilkøb og fakturering kan fortsat administreres her uden at aktivere nye begrænsninger. Nye regnskaber oprettet via hjemmesiden følger deres egne pakkeregler, også for samme kunde.', 'This ledger retains its existing access. Its plan, add-ons and billing can still be managed here without activating new restrictions. New website ledgers have their own package enforcement, including ledgers for the same customer.');
	} else {
		print vr_t('Regnskabets menuer følger pakken og de købte tilkøb. I logtilstand registreres forsøg på at bruge funktioner uden for pakken, men de afvises endnu ikke. Aktivering gælder de allerede implementerede kontroller; blandt andet vareantal og handlinger i fælles ordreskærme afventer færdiggørelse.', 'The ledger’s menus follow its package and purchased add-ons. Observation records attempts to use features outside the package, but does not yet refuse them. Activation applies to the implemented checks; item counts and actions in shared order screens still await completion.');
	}
	print '</p></div>';
	if ($mode !== EntitlementMode::LEGACY && ent_runtime_ready()) {
		print '<form method="post" class="vr-form"><input type="hidden" name="ent_action" value="set_enforcement"><input type="hidden" name="expected_mode" value="' . vr_h($mode) . '">';
		print '<label>' . vr_t('Status', 'Status') . '<select class="vr-sel" name="enforcement">';
		foreach (array(EntitlementMode::OBSERVE, EntitlementMode::ENFORCE) as $option) {
			print '<option value="' . $option . '"' . ($option === $mode ? ' selected' : '') . '>' . vr_h(ent_rollout_label($option)) . '</option>';
		}
		print '</select></label><label>' . vr_t('Begrundelse', 'Reason') . '<input class="vr-inp" name="reason" required maxlength="500"></label>';
		print '<label class="vr-chk"><input type="checkbox" name="reviewed" value="1">' . vr_t('Jeg har gennemgået loggen og aftalen, herunder prøveperiode, brugere og tilkøb. Påkrævet ved aktivering.', 'I have reviewed the log and agreement, including the trial, users and add-ons. Required for activation.') . '</label>';
		print '<button class="vr-btn" type="submit">' . vr_t('Gem pakkeregler', 'Save package enforcement') . '</button></form>';
	}
	print '</div></section>';
}
