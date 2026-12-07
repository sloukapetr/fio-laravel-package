<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use SloukaPetr\Fio\Data\FioTransactionList;
use SloukaPetr\Fio\Enums\TransactionFormat;
use SloukaPetr\Fio\FioClient;

/**
 * Movement download. Chapter 5.
 * `sinceLast()` moves Fio's server-side pointer whenever the response is not empty.
 */
final class TransactionService
{
    public function __construct(private readonly FioClient $client) {}

    /**
     * `GET /periods/{token}/{from}/{to}/transactions.json`.
     */
    public function between(CarbonInterface $from, CarbonInterface $to): FioTransactionList
    {
        $start = $this->date($from);
        $end = $this->date($to);

        if ($start->greaterThan($end)) {
            throw new InvalidArgumentException('The start date must not be after the end date.');
        }

        $response = $this->client->request(
            'periods/{token}/{from}/{to}/transactions.'.TransactionFormat::Json->extension(),
            [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
        );

        return $this->list($response->json());
    }

    /**
     * `GET /last/{token}/transactions.json`. A non-empty response moves the bank pointer.
     */
    public function sinceLast(): FioTransactionList
    {
        return $this->list($this->client->request('last/{token}/transactions.'.TransactionFormat::Json->extension())->json());
    }

    /**
     * `GET /set-last-id/{token}/{id}/`.
     */
    public function setLastId(string $id): void
    {
        $this->client->request('set-last-id/{token}/{id}/', [
            'id' => $id,
        ]);
    }

    /**
     * `GET /set-last-date/{token}/{date}/`.
     */
    public function setLastDate(CarbonInterface $date): void
    {
        $this->client->request('set-last-date/{token}/{date}/', [
            'date' => $this->date($date)->toDateString(),
        ]);
    }

    private function date(CarbonInterface $value): CarbonImmutable
    {
        return CarbonImmutable::createFromInterface($value)->setTimezone('Europe/Prague')->startOfDay();
    }

    private function list(mixed $payload): FioTransactionList
    {
        if (! is_array($payload)) {
            return FioTransactionList::fromPayload([]);
        }

        return FioTransactionList::fromPayload($payload);
    }
}
