<?php

declare(strict_types=1);

namespace App\Support\Sales;

use App\Support\Money;

final class Lines
{
    /**
     * @param  list<array{id: string, name: string, currentPrice: string, active: bool}>  $services
     * @param  list<array<string,mixed>>  $requested
     * @return array{ok: true, lines: list<array{serviceId: string|null, serviceNameSnapshot: string, qty: int, unitPrice: string, lineTotal: string, paidAmount: string}>, total: string}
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
        $mergedServicePaid = []; // serviceId => paid (string)

        foreach ($requested as $requestedLine) {
            if (!empty($requestedLine['isCustom'])) {
                $desc = trim((string)($requestedLine['description'] ?? ''));
                $price = (string)($requestedLine['unitPrice'] ?? '0.00');
                $qty = (int)($requestedLine['qty'] ?? 1);
                $paid = (string)($requestedLine['paidAmount'] ?? '0.00');
                if ($desc === '') return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => []];
                if ($qty < 1 || $qty > Constants::MAX_QTY) return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$desc]];
                $lineTotal = Money::toDecimalString(Money::multiplyMoney($price, $qty));
                if (bccomp($paid, $lineTotal, 2) > 0) {
                    return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$desc]];
                }
                $lines[] = [
                    'serviceId' => null,
                    'serviceNameSnapshot' => $desc,
                    'qty' => $qty,
                    'unitPrice' => $price,
                    'lineTotal' => $lineTotal,
                    'paidAmount' => number_format((float)$paid, 2, '.', ''),
                ];
                continue;
            }

            $serviceId = (string)($requestedLine['serviceId'] ?? '');
            $qty = (int)($requestedLine['qty'] ?? 0);
            $paid = (string)($requestedLine['paidAmount'] ?? '0.00');
            if (!isset($mergedServiceQty[$serviceId])) {
                $mergedServiceQty[$serviceId] = 0;
                $mergedServicePaid[$serviceId] = '0.00';
            }
            $mergedServiceQty[$serviceId] += $qty;
            $mergedServicePaid[$serviceId] = bcadd($mergedServicePaid[$serviceId], $paid, 2);
        }

        // Process merged service lines in order of first appearance
        $seen = [];
        foreach ($requested as $requestedLine) {
            if (!empty($requestedLine['isCustom'])) continue;
            $sid = (string)($requestedLine['serviceId'] ?? '');
            if (isset($seen[$sid])) continue;
            $seen[$sid] = true;
            $qty = $mergedServiceQty[$sid] ?? 0;
            $paid = $mergedServicePaid[$sid] ?? '0.00';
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
            $lineTotal = Money::toDecimalString(Money::multiplyMoney($service['currentPrice'], $qty));
            if (bccomp($paid, $lineTotal, 2) > 0) {
                return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$service['name']]];
            }
            $lines[] = [
                'serviceId' => $service['id'],
                'serviceNameSnapshot' => $service['name'],
                'qty' => $qty,
                'unitPrice' => Money::toDecimalString($service['currentPrice']),
                'lineTotal' => $lineTotal,
                'paidAmount' => number_format((float)$paid, 2, '.', ''),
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
