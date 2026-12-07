<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Support;

use SloukaPetr\Bank\Exceptions\InvalidAmount;
use SloukaPetr\Bank\Support\MinorAmount;

/**
 * Converts a Fio JSON amount into signed minor units (haléře).
 *
 * Fio sends amounts as JSON numbers. The value is formatted to two decimal
 * places and then parsed. A value that is more than 0.000001 away from that
 * rounding is rejected so the row can be skipped.
 */
final class FioAmount
{
    private function __construct() {}

    public static function toMinor(int|float|string $value): int
    {
        if (is_string($value)) {
            $normalized = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($value));
            $normalized = str_replace(',', '.', $normalized);

            if (preg_match('/^[+-]?\d+(\.\d+)?$/', $normalized) !== 1) {
                throw new InvalidAmount('Amount must be a decimal number with at most 2 decimal places.');
            }

            $fraction = explode('.', ltrim($normalized, '+-'))[1] ?? '';

            if (strlen(rtrim($fraction, '0')) > 2) {
                throw new InvalidAmount('Amount must be a decimal number with at most 2 decimal places.');
            }

            $numeric = (float) $normalized;
        } else {
            $numeric = (float) $value;
        }

        $formatted = number_format($numeric, 2, '.', '');

        if (abs((float) $formatted - $numeric) > 0.000001) {
            throw new InvalidAmount('Amount must be a decimal number with at most 2 decimal places.');
        }

        return MinorAmount::fromDecimal($formatted);
    }
}
