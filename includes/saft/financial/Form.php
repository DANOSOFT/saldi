<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Render the Danish Financial 2.1 download selection.
// 20261212 CDX/AST Retain the report's selected chart version.

require_once __DIR__ . '/Mapping.php';

/**
 * @param array{year:int,start:string,end:string,standardVersion?:string} $selection Resolved report dates, not raw query values.
 * @param array{description:string,version:string,download:string} $labels Translated display text.
 * @return string A POST form carrying selection and CSRF token only; amounts stay server-side.
 */
function saftFinancialForm(array $selection, string $token, array $labels, array $groups = []): string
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
    foreach (['2023-01-31', '2026-01-01'] as $date) {
        $version = str_replace('-', '', $date);
        $selected = ($selection['standardVersion'] ?? '20230131') === $version ? ' selected' : '';
        $html .= '<option value="' . $version . '"' . $selected . '>' . $date . '</option>';
    }
    $html .= '</select> ';
    if ($groups) {
        $html .= '<details><summary>' . $escape($labels['mapping']) . '</summary>';
        foreach ($groups as $local => $description) {
            $html .= '<p><label>' . $escape($local . ' ' . $description) . ' <select name="vat_map[' . $escape($local) . ']"><option value="">—</option>';
            foreach (SaftFinancialMapping::codes() as $code => [$name]) {
                if (($local[0] === 'S') === ($code[0] === 'S')) {
                    $html .= '<option value="' . $code . '">' . $escape($code . ' ' . $name) . '</option>';
                }
            }
            $html .= '</select></label></p>';
        }
        $html .= '<input type="hidden" name="vat_complete" value="1"></details>';
    }
    return $html . '<button type="submit">' . $escape($labels['download']) . '</button></form>';
}
