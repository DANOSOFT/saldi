<?php
// 20261212 CDX/AST Resolve address countries and validate the user's per-download ERST VAT mapping.

require_once __DIR__ . '/../../stdFunc/countryCode.php';

final class SaftFinancialMapping
{
    /** @return string ISO alpha-2, or empty for an unrecognised non-blank address. */
    public static function country(string $name): string
    {
        static $countries = [];
        $name = trim($name);
        if ($name === '') {
            return 'DK';
        }
        if (!$countries) {
            foreach (array_slice(file(__DIR__ . '/Countries.tsv', FILE_IGNORE_NEW_LINES), 1) as $row) {
                $fields = explode("\t", $row);
                foreach ($fields as $alias) {
                    $countries[mb_strtolower($alias, 'UTF-8')] = $fields[0];
                }
            }
        }
        return $countries[mb_strtolower($name, 'UTF-8')] ?? countryCodeIso2($name, '');
    }

    /** @return array<string,array{0:string,1:string}> Description and nominal rate by standard code. */
    public static function codes(): array
    {
        static $codes = [];
        if (!$codes) {
            foreach (array_slice(file(__DIR__ . '/VatCodes.tsv', FILE_IGNORE_NEW_LINES), 1) as $row) {
                [$code, $description, $rate] = explode("\t", $row);
                $codes[$code] = [$description, $rate];
            }
        }
        return $codes;
    }

    /** @param array<string,array> $taxes Local groups from the current snapshot. */
    public static function apply(array &$taxes, array $mapping): void
    {
        $codes = self::codes();
        foreach ($mapping as $local => $standard) {
            if ($standard === '') {
                continue;
            }
            if (!is_string($standard) || !isset($codes[$standard], $taxes[$local])
                || ($local[0] === 'S') !== ($standard[0] === 'S')) {
                throw new InvalidArgumentException('Ugyldig kobling af momskoder. Åbn rapporten igen.');
            }
            $rate = $codes[$standard][1];
            if ($rate !== 'x%' && (float) $rate !== (float) $taxes[$local]['rate']) {
                throw new InvalidArgumentException("Momssatsen på $local svarer ikke til $standard.");
            }
            $taxes[$local]['standard'] = $standard;
        }
    }
}
