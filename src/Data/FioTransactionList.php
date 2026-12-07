<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

use InvalidArgumentException;
use LogicException;
use SloukaPetr\Bank\Data\Statement;
use SloukaPetr\Bank\Exceptions\InvalidAmount;

/**
 * `accountStatement` from chapter 5.3.1. `transaction: []` and `transactionList: null`
 * are both an empty list. `yearList` and `idList` are set only on a `by-id` response.
 */
final readonly class FioTransactionList
{
    /**
     * @param  list<FioTransactionData>  $transactions
     * @param  list<FioSkippedRow>  $skipped
     */
    public function __construct(
        public FioAccountInfo $info,
        public array $transactions,
        public array $skipped,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $statement = $payload['accountStatement'] ?? $payload;
        $info = is_array($statement['info'] ?? null) ? $statement['info'] : [];
        $account = FioAccountInfo::fromArray($info);
        $transactions = [];
        $skipped = [];

        foreach (self::rows($statement['transactionList'] ?? null) as $row) {
            if (! is_array($row)) {
                $skipped[] = new FioSkippedRow('invalid_date', []);

                continue;
            }

            try {
                $transactions[] = FioTransactionData::fromRow($row, $account->currency);
            } catch (InvalidAmount) {
                $skipped[] = new FioSkippedRow('invalid_amount', $row);
            } catch (InvalidArgumentException $exception) {
                $reason = $exception->getMessage() === 'missing_id' ? 'missing_id' : 'invalid_date';
                $skipped[] = new FioSkippedRow($reason, $row);
            }
        }

        return new self($account, $transactions, $skipped);
    }

    /**
     * Official statement for the bank core. Only a `by-id` response has `yearList` and `idList`.
     */
    public function toStatement(): Statement
    {
        if ($this->info->yearList === null || $this->info->idList === null) {
            throw new LogicException('Official statement totals are available only for a by-id response.');
        }

        $transactions = [];
        $credits = 0;
        $debits = 0;

        foreach ($this->transactions as $transaction) {
            $mapped = $transaction->toTransaction();
            $transactions[] = $mapped;

            if ($mapped->amountMinor > 0) {
                $credits += $mapped->amountMinor;
            } elseif ($mapped->amountMinor < 0) {
                $debits += -$mapped->amountMinor;
            }
        }

        return new Statement(
            number: $this->info->yearList.'/'.$this->info->idList,
            account: $this->info->toAccountRef(),
            from: $this->info->dateStart,
            to: $this->info->dateEnd,
            openingMinor: $this->info->openingBalanceMinor,
            closingMinor: $this->info->closingBalanceMinor,
            creditsMinor: $credits,
            debitsMinor: $debits,
            currency: $this->info->currency,
            transactions: $transactions,
            format: 'fio-json',
            raw: $this->info->raw,
        );
    }

    /**
     * @return list<mixed>
     */
    private static function rows(mixed $transactionList): array
    {
        if (! is_array($transactionList)) {
            return [];
        }

        $transaction = $transactionList['transaction'] ?? [];

        if (! is_array($transaction)) {
            return [];
        }

        if ($transaction === []) {
            return [];
        }

        if (! array_is_list($transaction)) {
            return [$transaction];
        }

        return $transaction;
    }
}
