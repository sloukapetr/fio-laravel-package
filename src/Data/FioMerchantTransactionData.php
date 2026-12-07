<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

use Carbon\CarbonImmutable;

/**
 * One merchant card transaction from chapter 5.3.2. Field names follow the PDF
 * XML example, including the documented spellings `autorizationNumber` and
 * `cardAsosiationFee`. A live sample is still missing, so this mapping is unverified.
 * The card number is stored only in the masked form Fio sends.
 */
final readonly class FioMerchantTransactionData
{
    /**
     * @param  array<string, string>  $raw
     */
    public function __construct(
        public string $operationId,
        public ?string $orderId,
        public CarbonImmutable $date,
        public int $amountMinor,
        public ?string $note,
        public ?string $branchName,
        public ?string $transactionId,
        public ?string $deviceId,
        public ?CarbonImmutable $transactionAt,
        public ?string $authorizationNumber,
        public ?string $cardNumber,
        public ?int $transactionAmountMinor,
        public ?string $transactionCurrency,
        public ?string $type,
        public ?string $cardIssuer,
        public ?int $totalFeesMinor,
        public ?int $fioFeeMinor,
        public ?int $interchangeFeeMinor,
        public ?int $cardAssociationFeeMinor,
        public ?int $flexibleCommissionMinor,
        public ?bool $settled,
        public ?CarbonImmutable $settlementDate,
        public ?string $variableSymbol,
        public array $raw,
    ) {}
}
