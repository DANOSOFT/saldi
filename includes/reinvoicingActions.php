<?php
// includes/reinvoicingActions.php — ver 5.1.1 — 2026.12.05
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Validate permissions, tenant and CSRF before changing recurring invoicing.

require_once __DIR__ . '/reinvoicingAutomation.php';

/** @return string Confirmation for the redirected settings page. */
function reinvoicing_action(ReinvoicingAutomation $service, array $input, string $csrf, string $ledger, string $actor, bool $canWrite, bool $canConfigure): string
{
    if (!$canWrite) {
        throw new RuntimeException('Du har ikke adgang til at ændre salgsordrer.');
    }
    if ($csrf === '' || !is_string($input['csrf_token'] ?? null) || !hash_equals($csrf, $input['csrf_token'])) {
        throw new RuntimeException('Siden er udløbet. Genindlæs den før du prøver igen.');
    }
    if (!is_string($input['ledger'] ?? null) || !hash_equals($ledger, $input['ledger'])) {
        throw new RuntimeException('Regnskabet er skiftet. Genindlæs indstillingerne.');
    }
    if (!$service->installed()) {
        throw new RuntimeException('Regnskabet skal opdateres, før automatisk genfakturering kan bruges.');
    }
    $action = $input['action'] ?? '';
    if ($action === 'configure') {
        if (!$canConfigure) {
            throw new RuntimeException('Du har ikke adgang til at ændre salgsindstillinger.');
        }
        $service->configure($input, $actor);
        return 'Indstillingerne er gemt. Der er ikke startet en kørsel.';
    }
    $id = filter_var($input['order_id'] ?? '', FILTER_VALIDATE_INT, array('options'=>array('min_range'=>1)));
    if (!$id || !in_array($action, array('retry','confirm_sent'), true)) {
        throw new RuntimeException('Vælg en faktura og en gyldig handling.');
    }
    $service->resolve($id, $action, ($input['checked_' . $action] ?? '') === 'yes', $actor);
    return $action === 'retry' ? 'Fakturaen er klar til et nyt afsendelsesforsøg ved næste kørsel.' : 'Fakturaen er registreret som afsendt. Den er ikke sendt igen.';
}
