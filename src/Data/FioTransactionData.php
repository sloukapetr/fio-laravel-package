<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use SloukaPetr\Bank\Data\Transaction;
use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\Bank\Enums\TransactionStatus;
use SloukaPetr\Bank\Exceptions\InvalidAmount;
use SloukaPetr\Bank\Support\Iban;
use SloukaPetr\Bank\Support\Symbols;
use SloukaPetr\Fio\Support\FioAmount;
use SloukaPetr\Fio\Support\FioDate;

/**
 * One movement. Column numbers are from chapter 5.3.1.
 * `id` is column 22. Column 17 (`orderId`) may repeat and is not an id.
 * Fio sends a reversal as a new movement with the opposite sign, so `isReversal` stays false.
 */
final readonly class FioTransactionData
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public CarbonImmutable $date,
        public int $amountMinor,
        public string $currency,
        public ?string $counterAccount,
        public ?string $counterBankCode,
        public ?string $counterBankName,
        public ?string $counterName,
        public ?string $constantSymbol,
        public ?string $variableSymbol,
        public ?string $specificSymbol,
        public ?string $userIdentification,
        public ?string $type,
        public ?string $executedBy,
        public ?string $specification,
        public ?string $message,
        public ?string $comment,
        public ?string $bic,
        public ?string $orderId,
        public ?string $payerReference,
        public array $raw,
        public bool $amountInvalid = false,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromRow(array $row, string $currency): self
    {
        $id = self::identifier(self::column($row, 'column22'));

        if ($id === null) {
            throw new InvalidArgumentException('missing_id');
        }

        $amountValue = self::column($row, 'column1');

        if (! is_int($amountValue) && ! is_float($amountValue) && ! is_string($amountValue)) {
            throw new InvalidAmount('invalid_amount');
        }

        $dateValue = self::column($row, 'column0');

        if (! is_int($dateValue) && ! is_float($dateValue) && ! is_string($dateValue)) {
            throw new InvalidArgumentException('invalid_date');
        }

        try {
            $date = FioDate::parse($dateValue);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('invalid_date');
        }

        $amountMinor = FioAmount::toMinor($amountValue);

        $rowCurrency = self::text(self::column($row, 'column14')) ?? $currency;

        return new self(
            id: $id,
            date: $date,
            amountMinor: $amountMinor,
            currency: $rowCurrency,
            counterAccount: self::text(self::column($row, 'column2')),
            counterBankCode: self::bankCode(self::column($row, 'column3')),
            counterBankName: self::text(self::column($row, 'column12')),
            counterName: self::text(self::column($row, 'column10')),
            constantSymbol: Symbols::normalize(self::text(self::column($row, 'column4'))),
            variableSymbol: Symbols::normalize(self::text(self::column($row, 'column5'))),
            specificSymbol: Symbols::normalize(self::text(self::column($row, 'column6'))),
            userIdentification: self::text(self::column($row, 'column7')),
            type: self::text(self::column($row, 'column8')),
            executedBy: self::text(self::column($row, 'column9')),
            specification: self::text(self::column($row, 'column18')),
            message: self::text(self::column($row, 'column16')),
            comment: self::text(self::column($row, 'column25')),
            bic: self::text(self::column($row, 'column26')),
            orderId: self::identifier(self::column($row, 'column17')),
            payerReference: self::text(self::column($row, 'column27')),
            raw: $row,
        );
    }

    public function toTransaction(): Transaction
    {
        $counterAccount = $this->counterAccount;
        $counterIban = null;

        if ($counterAccount !== null && Iban::isValid($counterAccount)) {
            $counterIban = Iban::normalize($counterAccount);
            $counterAccount = null;
        }

        return new Transaction(
            externalId: $this->id,
            bookedOn: $this->date,
            valueOn: null,
            amountMinor: $this->amountMinor,
            currency: $this->currency,
            direction: $this->amountMinor >= 0 ? Direction::Credit : Direction::Debit,
            status: TransactionStatus::Booked,
            isReversal: false,
            counterAccountNumber: $counterAccount,
            counterBankCode: $this->counterBankCode,
            counterIban: $counterIban,
            counterName: $this->counterName,
            variableSymbol: $this->variableSymbol,
            constantSymbol: $this->constantSymbol,
            specificSymbol: $this->specificSymbol,
            message: $this->message ?? $this->userIdentification,
            type: $this->type,
            raw: $this->raw,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function column(array $row, string $name): mixed
    {
        $column = $row[$name] ?? null;

        if (! is_array($column)) {
            return null;
        }

        return $column['value'] ?? null;
    }

    private static function identifier(mixed $value): ?string
    {
        if (is_float($value)) {
            return sprintf('%.0f', $value);
        }

        return self::text($value);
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
