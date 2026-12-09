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
        $lineByService = [];
        $missing = [];
        $inactive = [];

        foreach ($requested as $requestedLine) {
            if (!empty($requestedLine['isCustom'])) {
                $desc = trim((string)($requestedLine['description'] ?? ''));
                $price = (string)($requestedLine['unitPrice'] ?? '0.00');
                $qty = (int)($requestedLine['qty'] ?? 1);
                if ($desc === '') return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => []];
                if ($qty < 1 || $qty > Constants::MAX_QTY) return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$desc]];
                $lineTotal = Money::toDecimalString(Money::multiplyMoney($price, $qty));
                $paid = self::paidContribution($desc, $lineTotal, $requestedLine['paidAmount'] ?? null);
                if (is_array($paid)) return $paid;
                $lines[] = [
                    'serviceId' => null,
                    'serviceNameSnapshot' => $desc,
                    'qty' => $qty,
                    'unitPrice' => $price,
                    'lineTotal' => $lineTotal,
                    'paidAmount' => $paid,
                ];
                continue;
            }

            $serviceId = (string)($requestedLine['serviceId'] ?? '');
            $qty = (int)($requestedLine['qty'] ?? 0);
            if ($qty < 1 || $qty > Constants::MAX_QTY) {
                return ['ok' => false, 'error' => 'quantityTooHigh', 'serviceNames' => [$serviceId]];
            }
            $service = $byId[$serviceId] ?? null;
            if ($service === null) {
                $missing[] = $serviceId;
                continue;
            }
            if (! $service['active']) {
                $inactive[] = $service['name'];
                continue;
            }
            $name = $service['name'];
            $unitPrice = Money::toDecimalString($service['currentPrice']);
            $lineTotal = Money::toDecimalString(Money::multiplyMoney($unitPrice, $qty));
            $paid = self::paidContribution($name, $lineTotal, $requestedLine['paidAmount'] ?? null);
            if (is_array($paid)) return $paid;

            if (! isset($lineByService[$serviceId])) {
                $lineByService[$serviceId] = count($lines);
                $lines[] = [
                    'serviceId' => $serviceId,
                    'serviceNameSnapshot' => $name,
                    'qty' => $qty,
                    'unitPrice' => $unitPrice,
                    'lineTotal' => $lineTotal,
                    'paidAmount' => $paid,
                ];
                continue;
            }

            $merged = &$lines[$lineByService[$serviceId]];
            $merged['qty'] += $qty;
            $merged['lineTotal'] = bcadd($merged['lineTotal'], $lineTotal, 2);
            $merged['paidAmount'] = bcadd($merged['paidAmount'], $paid, 2);
            unset($merged);
        }

        if ($inactive !== []) {
            return ['ok' => false, 'error' => 'serviceInactive', 'serviceNames' => $inactive];
        }
        if ($missing !== []) {
            return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => $missing];
        }
        if ($lines === []) {
            return ['ok' => false, 'error' => 'serviceMissing', 'serviceNames' => []];
        }

        foreach ($lines as &$line) {
            if (bccomp((string)$line['paidAmount'], (string)$line['lineTotal'], 2) >= 0) {
                $line['paidAmount'] = $line['lineTotal'];
            }
            $line['paidAmount'] = number_format((float)$line['paidAmount'], 2, '.', '');
        }
        unset($line);

        $total = Money::sumLineTotals(array_map(
            fn (array $line): array => ['unitPrice' => $line['unitPrice'], 'quantity' => $line['qty']],
            $lines,
        ));

        return ['ok' => true, 'lines' => $lines, 'total' => Money::toDecimalString($total)];
    }

    /**
     * The amount that counts as "received now" for one line: fully paid by
     * default (the whole line total); otherwise the amount received now,
     * which must be above zero and at most the line total (an amount equal
     * to the total simply pays the line in full). Returns an error array
     * when the amount aborts the sale.
     *
     * @return string|array{ok: false, error: string, serviceNames: list<string>}
     */
    private static function paidContribution(string $name, string $lineTotal, $paid): string|array
    {
        if ($paid === null || $paid === '') {
            return $lineTotal;
        }

        $paid = (string) $paid;
        if (bccomp($paid, $lineTotal, 2) > 0) {
            return ['ok' => false, 'error' => 'invalidAmount', 'serviceNames' => [$name]];
        }

        return $paid;
    }
}
