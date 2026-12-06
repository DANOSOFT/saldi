<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Render the Danish Financial 2.1 download selection.

/**
 * @param array{year:int,start:string,end:string} $selection Resolved report dates, not raw query values.
 * @param array{description:string,version:string,download:string} $labels Translated display text.
 * @return string A POST form carrying selection and CSRF token only; amounts stay server-side.
 */
function saftFinancialForm(array $selection, string $token, array $labels): string
{
    $escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $fields = ['regnaar' => $selection['year'], 'saft_token' => $token];
    foreach (['fra' => 'start', 'til' => 'end'] as $suffix => $key) {
        [$year, $month, $day] = explode('-', $selection[$key]);
        $fields['aar_' . $suffix] = $year;
        $fields['maaned_' . $suffix] = $month;
        $fields['dato_' . $suffix] = $day;
    }
    $html = '<form method="post" action="saftCreator.php"><p>' . $escape($labels['description']) . '</p>';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . $escape($name) . '" value="' . $escape($value) . '">';
    }
    $html .= '<label for="saft-standard-version">' . $escape($labels['version']) . '</label> ';
    $html .= '<select id="saft-standard-version" name="standard_version">';
    $html .= '<option value="20230131">2023-01-31</option><option value="20260101">2026-01-01</option></select> ';
    return $html . '<button type="submit">' . $escape($labels['download']) . '</button></form>';
}
