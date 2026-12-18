<?php
// 20261218 CDX/ASR Booking requires an explicit admin grant; other legacy licence defaults stay unchanged.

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
 * Toggle a licence in the current master database, after the caller has checked admin rights and CSRF.
 * An absent booking row starts disabled, so the first toggle enables it.
 *
 * @param int $regnskabId The account selected in the admin panel.
 * @param string $featureKey A key validated against the admin panel's available features.
 * @return bool The stored enabled flag after the toggle.
 */
function feature_license_toggle(int $regnskabId, string $featureKey): bool
{
    $featureSql = db_escape_string($featureKey);
    $qtxt = "SELECT id, enabled FROM license_features WHERE regnskab_id = $regnskabId AND feature_key = '$featureSql'";
    $existing = db_fetch_array(db_select($qtxt, __FILE__ . ' linje ' . __LINE__));
    $wasEnabled = $existing
        ? ($existing['enabled'] && $existing['enabled'] !== 'f' && $existing['enabled'] !== '0')
        : feature_license_default_enabled($featureKey);
    $enabled = !$wasEnabled;
    $enabledSql = $enabled ? 'true' : 'false';
    if ($existing) {
        $id = (int) $existing['id'];
        $qtxt = "UPDATE license_features SET enabled = $enabledSql, updated_at = NOW() WHERE id = $id";
    } else {
        $qtxt = "INSERT INTO license_features (regnskab_id, feature_key, enabled) VALUES ($regnskabId, '$featureSql', $enabledSql)";
    }
    db_modify($qtxt, __FILE__ . ' linje ' . __LINE__);
    return $enabled;
}
