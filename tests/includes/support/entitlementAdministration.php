<?php
// 20261211 CDX/ASR Minimal presentation adapters for rollout views and legacy-licence regression tests.

/** @return string Danish text, matching the operator's selected language in these isolated tests. */
function vr_t($danish, $english) { return $danish; }
/** @return string HTML-escaped display text. */
function vr_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
/** @return false No legacy licence table; individual licences are then supplied through the cache fixture. */
function db_select($sql, $trace = '', $global = false) { return false; }
