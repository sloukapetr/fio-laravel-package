<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Support\Iban;
use SloukaPetr\Fio\Support\FioAmount;
use SloukaPetr\Fio\Support\FioDate;

/**
 * `accountStatement.info` from chapter 5.3.1.
 */
final readonly class FioAccountInfo
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $accountId,
        public string $bankId,
        public string $currency,
        public ?string $iban,
        public ?string $bic,
        public int $openingBalanceMinor,
        public int $closingBalanceMinor,
        public CarbonImmutable $dateStart,
        public CarbonImmutable $dateEnd,
        public ?int $yearList,
        public ?int $idList,
        public ?string $idFrom,
        public ?string $idTo,
        public ?string $idLastDownload,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $info
     */
    public static function fromArray(array $info): self
    {
        return new self(
            accountId: self::text($info['accountId'] ?? null) ?? '',
            bankId: self::bankCode($info['bankId'] ?? null) ?? '',
            currency: self::text($info['currency'] ?? null) ?? '',
            iban: self::iban($info['iban'] ?? null),
            bic: self::text($info['bic'] ?? null),
            openingBalanceMinor: FioAmount::toMinor(self::amount($info['openingBalance'] ?? 0)),
            closingBalanceMinor: FioAmount::toMinor(self::amount($info['closingBalance'] ?? 0)),
            dateStart: self::date($info['dateStart'] ?? null),
            dateEnd: self::date($info['dateEnd'] ?? null),
            yearList: self::nullableInt($info['yearList'] ?? null),
            idList: self::nullableInt($info['idList'] ?? null),
            idFrom: self::identifier($info['idFrom'] ?? null),
            idTo: self::identifier($info['idTo'] ?? null),
            idLastDownload: self::identifier($info['idLastDownload'] ?? null),
            raw: $info,
        );
    }

    public function toAccountRef(): AccountRef
    {
        return new AccountRef(
            accountNumber: $this->accountId !== '' ? $this->accountId : null,
            bankCode: $this->bankId !== '' ? $this->bankId : null,
            iban: $this->iban,
            currency: $this->currency !== '' ? $this->currency : 'CZK',
        );
    }

    private static function date(mixed $value): CarbonImmutable
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            throw new InvalidArgumentException('Fio date is not recognized.');
        }

        return FioDate::parse($value);
    }

    private static function iban(mixed $value): ?string
    {
        $text = self::text($value);

        if ($text === null) {
            return null;
        }

        return Iban::normalize($text);
    }

    private static function bankCode(mixed $value): ?string
    {
        $text = self::text($value);

        if ($text === null) {
            return null;
        }

        if (preg_match('/^\d{1,4}$/', $text) === 1) {
            return str_pad($text, 4, '0', STR_PAD_LEFT);
        }

        return $text;
    }

    private static function identifier(mixed $value): ?string
    {
        if (is_float($value)) {
            return sprintf('%.0f', $value);
        }

        return self::text($value);
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) || (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1)) {
            return (int) $value;
        }

        return null;
    }

    private static function amount(mixed $value): int|float|string
    {
        if (is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }

        return 0;
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null || is_bool($value) || is_array($value)) {
            return null;
        }

        if (is_int($value)) {
            $text = (string) $value;
        } elseif (is_float($value)) {
            $text = sprintf('%.0f', $value);
        } else {
            $text = trim((string) $value);
        }

        return $text === '' ? null : $text;
    }
}
