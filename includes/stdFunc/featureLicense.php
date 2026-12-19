<?php
// 20261218 CDX/ASR Booking requires an explicit admin grant; other legacy licence defaults stay unchanged.
// 20261219 CDX/ASR Set licences idempotently and report effective access without removing expiry dates.

/**
 * Whether an absent licence row grants access. Booking is activated only by an administrator.
 *
 * @param string $featureKey The license_features.feature_key value.
 * @return bool The default used by navigation, settings, admin forms and Assist.
 */
function feature_license_default_enabled(string $featureKey): bool
{
    return $featureKey !== 'booking';
}

/**
 * Read the stored flag and effective access without discarding the administrator's expiry date.
 *
 * @param array|null $license The stored licence row, or null when no explicit grant exists.
 * @param string $featureKey The license_features.feature_key value.
 * @return array{
 *   enabled: bool, The stored administrator flag.
 *   new_state: bool, Effective access after applying the expiry date.
 *   expired: bool, Whether the stored expiry date has passed.
 *   expires_at: string|null, The unchanged administrator-set expiry date.
 * }
 */
function feature_license_status(?array $license, string $featureKey): array
{
    $enabled = $license === null
        ? feature_license_default_enabled($featureKey)
        : (bool) ($license['enabled'] && $license['enabled'] !== 'f' && $license['enabled'] !== '0');
    $expiresAt = $license['expires_at'] ?? null;
    $expires = $expiresAt ? strtotime($expiresAt) : false;
    $expired = $expires !== false && $expires < time();
    return array('enabled' => $enabled, 'new_state' => $enabled && !$expired, 'expired' => $expired, 'expires_at' => $expiresAt);
}

/**
 * Set a licence in the current master database after the caller has checked admin rights and CSRF.
 * Repeating an activation keeps it active; an existing expiry date is changed only in the licence form.
 *
 * @param int $regnskabId The account selected in the admin panel.
 * @param string $featureKey A key validated against the admin panel's available features.
 * @param bool $enabled The administrator's requested state, not an instruction to invert the current row.
 * @return array{
 *   enabled: bool, The stored administrator flag.
 *   new_state: bool, Effective access after applying the expiry date.
 *   expired: bool, Whether the stored expiry date has passed.
 *   expires_at: string|null, The unchanged administrator-set expiry date.
 * }
 */
function feature_license_set_enabled(int $regnskabId, string $featureKey, bool $enabled): array
{
    global $db_type;

    $featureSql = db_escape_string($featureKey);
    $enabledSql = $enabled ? 'true' : 'false';
    $qtxt = "INSERT INTO license_features (regnskab_id, feature_key, enabled) VALUES ($regnskabId, '$featureSql', $enabledSql)";
    if ($db_type === 'mysql' || $db_type === 'mysqli') {
        $qtxt .= " ON DUPLICATE KEY UPDATE enabled = $enabledSql, updated_at = NOW()";
    } else {
        $qtxt .= " ON CONFLICT (regnskab_id, feature_key) DO UPDATE SET enabled = $enabledSql, updated_at = NOW()";
    }
    db_modify($qtxt, __FILE__ . ' linje ' . __LINE__);
    $qtxt = "SELECT enabled, expires_at FROM license_features WHERE regnskab_id = $regnskabId AND feature_key = '$featureSql'";
    $license = db_fetch_array(db_select($qtxt, __FILE__ . ' linje ' . __LINE__));
    return feature_license_status($license ?: null, $featureKey);
}
