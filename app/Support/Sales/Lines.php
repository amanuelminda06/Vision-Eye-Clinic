<?php

declare(strict_types=1);

namespace App\Support\Sales;

use App\Support\Money;

final class Lines
{
    /**
     * @param  list<array{id: string, name: string, currentPrice: string, active: bool}>  $services
     * @param  list<array<string,mixed>>  $requested
     * @return array{ok: true, lines: list<array{serviceId: string|null, serviceNameSnapshot: string, qty: int, unitPrice: string, lineTotal: string}>, total: string}
     *                                                                                                                                                            |array{ok: false, error: string, serviceNames: list<string>}
     */
    public static function computeSaleLines(array $services, array $requested): array
    {
        $byId = [];
        foreach ($services as $service) {
            $byId[$service['id']] = $service;
        }

        $lines = [];
        $mergedServiceQty = []; // serviceId => qty

        foreach ($requested as $requestedLine) {
            if (!empty($requestedLine['isCustom'])) {
                $desc = trim((string)($requestedLine['description'] ?? ''));
                $price = (string)($requestedLine['unitPrice'] ?? '0.00');
                $qty = (int)($requestedLine['qty'] ?? 1);
                if ($desc === '') return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => []];
                if ($qty < 1 || $qty > Constants::MAX_QTY) return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$desc]];
                $lines[] = [
                    'serviceId' => null,
                    'serviceNameSnapshot' => $desc,
                    'qty' => $qty,
                    'unitPrice' => $price,
                    'lineTotal' => Money::toDecimalString(Money::multiplyMoney($price, $qty)),
                ];
                continue;
            }

            $serviceId = (string)($requestedLine['serviceId'] ?? '');
            $qty = (int)($requestedLine['qty'] ?? 0);
            if (!isset($mergedServiceQty[$serviceId])) {
                $mergedServiceQty[$serviceId] = 0;
            }
            $mergedServiceQty[$serviceId] += $qty;
        }

        // Process merged service lines in order of first appearance
        $seen = [];
        foreach ($requested as $requestedLine) {
            if (!empty($requestedLine['isCustom'])) continue;
            $sid = (string)($requestedLine['serviceId'] ?? '');
            if (isset($seen[$sid])) continue;
            $seen[$sid] = true;
            $qty = $mergedServiceQty[$sid] ?? 0;
            $service = $byId[$sid] ?? null;
            if ($service === null) {
                return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => [$sid]];
            }
            if (! $service['active']) {
                return ['ok' => false, 'error' => 'serviceInactive', 'serviceNames' => [$service['name']]];
            }
            if ($qty < 1 || $qty > Constants::MAX_QTY) {
                return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$service['name']]];
            }
            $lines[] = [
                'serviceId' => $service['id'],
                'serviceNameSnapshot' => $service['name'],
                'qty' => $qty,
                'unitPrice' => Money::toDecimalString($service['currentPrice']),
                'lineTotal' => Money::toDecimalString(Money::multiplyMoney($service['currentPrice'], $qty)),
            ];
        }

        if ($lines === []) {
            return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => []];
        }

        $total = Money::sumLineTotals(array_map(
            fn (array $line): array => ['unitPrice' => $line['unitPrice'], 'quantity' => $line['qty']],
            $lines,
        ));

        return ['ok' => true, 'lines' => $lines, 'total' => Money::toDecimalString($total)];
    }
}
