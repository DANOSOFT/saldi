<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Render the Danish Financial 2.1 download selection.
// 20261214 CL/ASR Review of #1288 (CodeRabbit): the standard chart version the report resolved stays selected, and the form is escaped in the page's charset (ISO-8859-1 on a Latin1 regnskab, as includes/online.php declares it).

/**
 * @param array{year:int,start:string,end:string,standardVersion?:string} $selection Resolved report dates, not raw query values.
 * @param array{description:string,version:string,download:string} $labels Translated display text, in $charset.
 * @param string $charset The page's charset: 'UTF-8' or 'ISO-8859-1'.
 * @return string A POST form carrying selection and CSRF token only; amounts stay server-side.
 */
function saftFinancialForm(array $selection, string $token, array $labels, string $charset = 'UTF-8'): string
{
    $escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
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
    $selected = $selection['standardVersion'] ?? '20230131';
    foreach (['20230131' => '2023-01-31', '20260101' => '2026-01-01'] as $value => $label) {
        // PHP stores the numeric keys as integers.
        $html .= '<option value="' . $value . '"' . ((string) $value === (string) $selected ? ' selected' : '') . '>' . $label . '</option>';
    }
    $html .= '</select> ';
    return $html . '<button type="submit">' . $escape($labels['download']) . '</button></form>';
}
