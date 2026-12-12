<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Include product, unit and historical stock master data in SAF-T.
// 20261212 CDX/AST Ignore undated zero-quantity allocation placeholders, never real receipts.

/** Historical physical quantities follow SALDI's batch receipt/delivery dates. */
final class SaftFinancialInventory
{
    /**
     * @param array<string,array> $rows Database snapshot.
     * @param array<string,mixed> $data Export receiving the MIFU master data.
     * @param Closure(mixed):string $text Connection-encoding conversion.
     * @return void
     */
    public static function append(array $rows, array &$data, Closure $text): void
    {
        $data['products'] = [];
        $data['units'] = [];
        $data['stock'] = [];
        $data['stockMovements'] = [];
        $groups = [];
        $fifo = false;
        foreach ($rows['groups'] as $group) {
            if ($group['art'] === 'VG') {
                $groups[(string) $group['kodenr']] = $group;
            }
            if ($group['art'] === 'DIV' && (int) $group['kodenr'] === 3) {
                $fifo = ($group['box6'] ?? '') === 'on';
            }
        }
        foreach ($rows['units'] ?? [] as $unit) {
            $code = $text($unit['betegnelse']);
            if ($code !== '' && mb_strlen($code) <= 9) {
                $data['units'][$code] = $text($unit['beskrivelse']);
            }
        }
        $productIds = [];
        foreach ($rows['products'] ?? [] as $product) {
            $code = $text($product['varenr']);
            if ($code === '' || isset($data['products'][$code])) {
                throw new RuntimeException('Manglende eller dubleret varenummer ved vare ' . $product['id'] . '.');
            }
            $group = $groups[(string) $product['gruppe']] ?? [];
            $kind = $group['box5'] ?? '';
            if (!in_array($kind, ['varer', 'ydelser'], true)) {
                throw new RuntimeException('Angiv varer/ydelser på varegruppe ' . $product['gruppe'] . ' før SAF-T-eksport.');
            }
            $unit = $text($product['enhed'] ?? '');
            $standardUnit = $text($product['enhed2'] ?? '');
            foreach ([$unit, $standardUnit] as $unitCode) {
                if (mb_strlen($unitCode) > 9) {
                    throw new RuntimeException("Vare $code: enheden $unitCode er længere end ni tegn.");
                }
                if ($unitCode !== '' && !isset($data['units'][$unitCode])) {
                    $data['units'][$unitCode] = $unitCode;
                }
            }
            $data['products'][$code] = [
                'id' => $code, 'kind' => $kind === 'varer' ? 'Goods' : 'Services',
                'group' => (string) $product['gruppe'], 'description' => $text($product['beskrivelse']),
                'barcode' => $text($product['stregkode'] ?? ''), 'unit' => $unit, 'standardUnit' => $standardUnit,
                // SALDI labels forhold as enhed2/enhed; SAF-T wants base units per standard unit.
                'conversion' => (float) ($product['forhold'] ?? 0) > 0 ? number_format(1 / (float) $product['forhold'], 8, '.', '') : '',
                'valuation' => $fifo && ($group['box8'] ?? '') === 'on' ? 'FIFO' : '',
            ];
            $productIds[(string) $product['id']] = $code;
        }
        $locations = [];
        foreach ($rows['locations'] ?? [] as $row) {
            $id = self::stockId($row);
            $location = $text($row['lok1']);
            if (mb_strlen($location) > 18 || (isset($locations[$id]) && $location !== $locations[$id])) {
                throw new RuntimeException("Lagerplaceringen for $id er for lang eller ikke entydig.");
            }
            $locations[$id] = $location;
        }
        foreach (['purchases' => ['kobsdate', 1], 'sales' => ['salgsdate', -1]] as $collection => [$dateColumn, $sign]) {
            foreach ($rows[$collection] ?? [] as $row) {
                if (preg_match('/^-?0+(?:\.0+)?$/D', (string) $row['antal'])) {
                    continue;
                }
                $code = $productIds[(string) $row['vare_id']] ?? null;
                if ($code === null) {
                    throw new RuntimeException('Lagerbevægelse henviser til manglende vare ' . $row['vare_id'] . '.');
                }
                if (($groups[$data['products'][$code]['group']]['box8'] ?? '') !== 'on') {
                    continue;
                }
                if (empty($row[$dateColumn])) {
                    throw new RuntimeException('Lagerbevægelse ' . $collection . ' ' . $row['id'] . ' mangler dato.');
                }
                if ($row[$dateColumn] > $data['end']) {
                    continue;
                }
                $warehouse = (string) (($row['lager'] ?? 0) ?: 1);
                $variant = (string) (($row['variant_id'] ?? 0) ?: 0);
                $id = self::stockId($row);
                if (!isset($data['stock'][$id])) {
                    $data['stock'][$id] = ['id' => $id, 'product' => $code, 'warehouse' => $warehouse, 'variant' => $variant, 'unit' => $data['products'][$code]['unit'], 'opening' => 0, 'closing' => 0];
                    $data['stock'][$id]['location'] = $locations[$id] ?? '';
                }
                if (!preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,3}))?$/D', (string) $row['antal'], $match)) {
                    throw new RuntimeException('Ugyldig lagermængde ved vare ' . $row['vare_id'] . '.');
                }
                $quantity = ((int) $match[2] * 1000 + (int) str_pad($match[3] ?? '', 3, '0')) * ($match[1] === '-' ? -1 : 1) * $sign;
                if ($row[$dateColumn] < $data['start']) {
                    $data['stock'][$id]['opening'] += $quantity;
                }
                $data['stock'][$id]['closing'] += $quantity;
                if ($row[$dateColumn] >= $data['start']) {
                    $data['stockMovements'][] = [
                        'id' => ($collection === 'purchases' ? 'K' : 'S') . $row['id'],
                        'date' => $row[$dateColumn], 'product' => $code, 'stock' => $id,
                        'type' => $quantity < 0 ? 'Issue' : 'Receipt',
                        'subtype' => ($quantity < 0 ? -1 : 1) === $sign ? 'Normal' : 'Return',
                        'quantity' => abs($quantity), 'unit' => $data['products'][$code]['unit'],
                    ];
                }
            }
        }
    }

    /** @return string Shared key for warehouse master data and dated batches. */
    private static function stockId(array $row): string
    {
        return 'V' . $row['vare_id'] . '-L' . (($row['lager'] ?? 0) ?: 1) . '-X' . (($row['variant_id'] ?? 0) ?: 0);
    }

    /** @return string Exact decimal quantity from SALDI's three-decimal stored precision. */
    public static function quantity(int $value): string
    {
        return ($value < 0 ? '-' : '') . intdiv(abs($value), 1000) . '.' . str_pad((string) (abs($value) % 1000), 3, '0', STR_PAD_LEFT);
    }
}
