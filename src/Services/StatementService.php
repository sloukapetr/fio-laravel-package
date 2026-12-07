<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Services;

use SloukaPetr\Bank\Exceptions\BankUnavailable;
use SloukaPetr\Fio\Data\FioFile;
use SloukaPetr\Fio\Data\FioStatementRef;
use SloukaPetr\Fio\Data\FioTransactionList;
use SloukaPetr\Fio\Enums\StatementFormat;
use SloukaPetr\Fio\FioClient;

/**
 * Official statements. Chapter 5. GPC, CAMT and MT940 are returned as files and are not parsed.
 */
final class StatementService
{
    public function __construct(private readonly FioClient $client) {}

    /**
     * `GET /by-id/{token}/{year}/{number}/transactions.{format}`.
     */
    public function get(int $year, int $number, StatementFormat $format): FioFile
    {
        $response = $this->client->request($this->path($format), [
            'year' => $year,
            'number' => $number,
        ]);

        return new FioFile(
            content: $response->body(),
            format: $format,
            filename: 'fio-'.$year.'-'.$number.$format->fileExtension(),
            mimeType: $format->mimeType(),
        );
    }

    /**
     * Structured statement from the JSON `by-id` response.
     */
    public function json(int $year, int $number): FioTransactionList
    {
        $payload = $this->get($year, $number, StatementFormat::Json)->content;
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            throw new BankUnavailable('Fio statement JSON could not be read.');
        }

        return FioTransactionList::fromPayload($decoded);
    }

    /**
     * `GET /lastStatement/{token}/statement`.
     *
     * The PDF does not show the body. Empty body means there is no statement yet.
     * A non-empty body is read as `year,number` (unverified).
     */
    public function lastNumber(): ?FioStatementRef
    {
        $body = trim($this->client->request('lastStatement/{token}/statement')->body());

        if ($body === '') {
            return null;
        }

        if (preg_match('/^(\d{4})\s*,\s*(\d+)$/', $body) !== 1) {
            throw new BankUnavailable('Fio last statement response is not in the expected year,number form.');
        }

        preg_match('/^(\d{4})\s*,\s*(\d+)$/', $body, $matches);

        return new FioStatementRef((int) $matches[1], (int) $matches[2]);
    }

    private function path(StatementFormat $format): string
    {
        return 'by-id/{token}/{year}/{number}/transactions.'.$format->extension();
    }
}
