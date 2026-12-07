<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * Dates from the Fio JSON. The documentation shows both a millisecond timestamp
 * and a string `Y-m-dO` (for example `2021-02-13+0100`). The result is a
 * date-only instant in Europe/Prague.
 *
 * Chapter 5.3.1. The exact live shape is still unverified.
 */
final class FioDate
{
    private function __construct() {}

    public static function parse(int|float|string $value): CarbonImmutable
    {
        return self::interpret($value, dateOnly: true);
    }

    /**
     * Same inputs as {@see parse()}, but a time of day is kept when the value has one.
     */
    public static function parseDateTime(int|float|string $value): CarbonImmutable
    {
        return self::interpret($value, dateOnly: false);
    }

    private static function interpret(int|float|string $value, bool $dateOnly): CarbonImmutable
    {
        if (is_int($value) || is_float($value)) {
            return self::finish(self::fromMilliseconds($value), $dateOnly);
        }

        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('Fio date is not recognized.');
        }

        if (preg_match('/^-?\d+$/', $value) === 1) {
            return self::finish(self::fromMilliseconds((float) $value), $dateOnly);
        }

        foreach (['Y-m-d\TH:i:sP', 'Y-m-d\TH:i:sO', 'Y-m-d\TH:i:s', 'Y-m-dP', 'Y-m-dO', 'Y-m-d'] as $format) {
            $parsed = self::fromFormat($format, $value);

            if ($parsed instanceof CarbonImmutable) {
                return self::finish($parsed, $dateOnly);
            }
        }

        throw new InvalidArgumentException('Fio date is not recognized.');
    }

    private static function fromMilliseconds(int|float $value): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampMs((int) round($value));
    }

    private static function fromFormat(string $format, string $value): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!'.$format, $value);
        } catch (Throwable) {
            return null;
        }

        return $parsed instanceof CarbonImmutable ? $parsed : null;
    }

    private static function finish(CarbonImmutable $value, bool $dateOnly): CarbonImmutable
    {
        $prague = $value->setTimezone('Europe/Prague');

        return $dateOnly ? $prague->startOfDay() : $prague;
    }
}
