<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Bank;

use Carbon\CarbonImmutable;
use SloukaPetr\Bank\Contracts\BalanceSource;
use SloukaPetr\Bank\Contracts\PaymentSubmitter;
use SloukaPetr\Bank\Contracts\StatementSource;
use SloukaPetr\Bank\Contracts\TransactionSource;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Balance;
use SloukaPetr\Bank\Data\Cursor;
use SloukaPetr\Bank\Data\Payments\PaymentBatch;
use SloukaPetr\Bank\Data\Payments\PaymentSubmission;
use SloukaPetr\Bank\Data\SkippedTransaction;
use SloukaPetr\Bank\Data\Statement;
use SloukaPetr\Bank\Data\TransactionBatch;
use SloukaPetr\Bank\Enums\Capability;
use SloukaPetr\Bank\Exceptions\AuthenticationFailed;
use SloukaPetr\Bank\Support\Capabilities;
use SloukaPetr\Fio\FioClient;
use SloukaPetr\Fio\FioManager;

/**
 * `fio` driver. Movements use `periods` and a cursor with overlap.
 * Fio's `last` pointer is not used: it moves on the bank side even when the
 * application fails to store the response.
 */
final class FioDriver implements BalanceSource, PaymentSubmitter, StatementSource, TransactionSource
{
    /**
     * Oldest day Fio returns without strong authorization (today minus 89 days).
     */
    private const int HISTORY_DAYS = 89;

    public function __construct(private readonly FioManager $manager) {}

    public function name(): string
    {
        return 'fio';
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return Capabilities::fromInterfaces($this);
    }

    public function supports(Capability $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    public function verify(AccountRef $account): AccountRef
    {
        $today = $this->today();
        $info = $this->client($account)->transactions()->between($today, $today)->info;

        return $info->toAccountRef()
            ->withCredentials($account->credentials)
            ->withMeta(array_merge($account->meta, [
                'fio_account' => $info->accountId.'/'.$info->bankId,
            ]));
    }

    public function fetch(AccountRef $account, ?Cursor $cursor = null): TransactionBatch
    {
        $today = $this->today();
        $from = $this->cursorDate($cursor) ?? $today->subDays((int) config('fio.initial_days'));
        $limit = $today->subDays(self::HISTORY_DAYS);
        $clampedFrom = null;

        if ($from->lt($limit)) {
            $clampedFrom = $from->toDateString();
            $from = $limit;
        }

        $list = $this->client($account)->transactions()->between($from, $today);
        $this->guardAccount($account, $list->info->toAccountRef());

        $transactions = [];

        foreach ($list->transactions as $transaction) {
            $transactions[] = $transaction->toTransaction();
        }

        $skipped = array_map(
            fn ($row): SkippedTransaction => new SkippedTransaction($row->reason, $row->raw),
            $list->skipped,
        );

        $nextFrom = $from->max($today->subDays((int) config('fio.overlap_days')));
        $values = ['from' => $nextFrom->toDateString()];

        if ($clampedFrom !== null) {
            $values['clamped_from'] = $clampedFrom;
        }

        return new TransactionBatch($transactions, Cursor::fromArray($values), $skipped);
    }

    public function balance(AccountRef $account): Balance
    {
        $today = $this->today();
        $list = $this->client($account)->transactions()->between($today, $today);
        $this->guardAccount($account, $list->info->toAccountRef());

        return new Balance(
            account: $list->info->toAccountRef()->withCredentials($account->credentials),
            bookedMinor: $list->info->closingBalanceMinor,
            availableMinor: null,
            currency: $list->info->currency,
            at: $list->info->dateEnd,
            raw: $list->info->raw,
        );
    }

    public function statement(AccountRef $account, int $year, int $number): Statement
    {
        return $this->client($account)->statements()->json($year, $number)->toStatement();
    }

    /**
     * @return array{year: int, number: int}|null
     */
    public function lastStatement(AccountRef $account): ?array
    {
        return $this->client($account)->statements()->lastNumber()?->toArray();
    }

    public function submit(PaymentBatch $batch): PaymentSubmission
    {
        $this->guardMarkedAccount($batch->from);

        return $this->client($batch->from)->payments()->submit($batch);
    }

    private function client(AccountRef $account): FioClient
    {
        return $this->manager->withToken($account->credentials->require('token'));
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Europe/Prague')->startOfDay();
    }

    private function cursorDate(?Cursor $cursor): ?CarbonImmutable
    {
        $from = $cursor?->get('from');

        if (! is_string($from) || $from === '') {
            return null;
        }

        return CarbonImmutable::parse($from, 'Europe/Prague')->startOfDay();
    }

    private function guardAccount(AccountRef $expected, AccountRef $actual): void
    {
        if (! $actual->sameAccountAs($expected)) {
            throw new AuthenticationFailed('token patří jinému účtu');
        }
    }

    private function guardMarkedAccount(AccountRef $account): void
    {
        $marked = $account->meta['fio_account'] ?? null;

        if (! is_string($marked) || $marked === '') {
            return;
        }

        $verified = AccountRef::fromAccountNumber($marked, $account->currency);

        if (! $verified->sameAccountAs($account)) {
            throw new AuthenticationFailed('token patří jinému účtu');
        }
    }
}
