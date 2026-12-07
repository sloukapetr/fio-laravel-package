<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use SimpleXMLElement;
use SloukaPetr\Bank\Exceptions\BankUnavailable;
use SloukaPetr\Fio\Data\FioFile;
use SloukaPetr\Fio\Data\FioMerchantTransactionData;
use SloukaPetr\Fio\Enums\StatementFormat;
use SloukaPetr\Fio\FioClient;
use SloukaPetr\Fio\Support\FioAmount;
use SloukaPetr\Fio\Support\FioDate;
use Throwable;

/**
 * Merchant card transactions. Chapter 5.3.2. Not part of the bank core.
 * The XML shape follows the PDF example and is unverified against a live terminal.
 */
final class MerchantService
{
    public function __construct(private readonly FioClient $client) {}

    /**
     * `GET /merchant/{token}/{from}/{to}/transactions.xml`.
     *
     * @return list<FioMerchantTransactionData>
     */
    public function between(CarbonInterface $from, CarbonInterface $to): array
    {
        [$start, $end] = $this->range($from, $to);
        $response = $this->client->request('merchant/{token}/{from}/{to}/transactions.xml', [
            'from' => $start,
            'to' => $end,
        ]);

        return $this->parse($response->body());
    }

    /**
     * `GET /merchant/{token}/{from}/{to}/transactions.csv`. The file is not parsed.
     */
    public function csv(CarbonInterface $from, CarbonInterface $to): FioFile
    {
        [$start, $end] = $this->range($from, $to);
        $response = $this->client->request('merchant/{token}/{from}/{to}/transactions.csv', [
            'from' => $start,
            'to' => $end,
        ]);

        return new FioFile(
            content: $response->body(),
            format: StatementFormat::Csv,
            filename: 'fio-merchant-'.$start.'-'.$end.'.csv',
            mimeType: StatementFormat::Csv->mimeType(),
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(CarbonInterface $from, CarbonInterface $to): array
    {
        $start = CarbonImmutable::createFromInterface($from)->setTimezone('Europe/Prague')->startOfDay();
        $end = CarbonImmutable::createFromInterface($to)->setTimezone('Europe/Prague')->startOfDay();

        if ($start->greaterThan($end)) {
            throw new InvalidArgumentException('The start date must not be after the end date.');
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * @return list<FioMerchantTransactionData>
     */
    private function parse(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $document = $this->load($xml);
        $nodes = $document->xpath('//TransactionList/Transaction');

        if (! is_array($nodes)) {
            return [];
        }

        $transactions = [];

        foreach ($nodes as $node) {
            if ($node instanceof SimpleXMLElement) {
                $transactions[] = $this->transaction($node);
            }
        }

        return $transactions;
    }

    private function load(string $xml): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($xml, options: LIBXML_NONET);
        } catch (Throwable) {
            $document = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $document instanceof SimpleXMLElement) {
            throw new BankUnavailable('Fio merchant response is not valid XML.');
        }

        return $document;
    }

    private function transaction(SimpleXMLElement $node): FioMerchantTransactionData
    {
        /** @var array<string, string> $values */
        $values = [];

        foreach ($node->children() as $child) {
            $name = $child->getName();
            $text = trim((string) $child);
            $values[$name] = $name === 'cardNumber' ? ($this->maskCard($text) ?? '') : $text;
        }

        $operationId = $this->value($values, 'operationId');

        if ($operationId === null) {
            throw new BankUnavailable('Fio merchant transaction has no operation id.');
        }

        return new FioMerchantTransactionData(
            operationId: $operationId,
            orderId: $this->value($values, 'orderId'),
            date: FioDate::parse($this->required($values, 'date')),
            amountMinor: FioAmount::toMinor($this->required($values, 'amount')),
            note: $this->value($values, 'note'),
            branchName: $this->value($values, 'branchName'),
            transactionId: $this->value($values, 'transactionId'),
            deviceId: $this->value($values, 'deviceId'),
            transactionAt: $this->dateTime($values, 'transactionDateTime'),
            authorizationNumber: $this->value($values, 'autorizationNumber') ?? $this->value($values, 'authorizationNumber'),
            cardNumber: $this->maskCard($this->value($values, 'cardNumber')),
            transactionAmountMinor: $this->minor($values, 'transactionAmount'),
            transactionCurrency: $this->value($values, 'transactionCurrency'),
            type: $this->value($values, 'type'),
            cardIssuer: $this->value($values, 'cardIssuer'),
            totalFeesMinor: $this->minor($values, 'totalFees'),
            fioFeeMinor: $this->minor($values, 'fioFee'),
            interchangeFeeMinor: $this->minor($values, 'interchangeFee'),
            cardAssociationFeeMinor: $this->minor($values, 'cardAsosiationFee') ?? $this->minor($values, 'cardAssociationFee'),
            flexibleCommissionMinor: $this->minor($values, 'flexibleCommission'),
            settled: $this->boolValue($values, 'settlement'),
            settlementDate: $this->dateValue($values, 'settlementDate'),
            variableSymbol: $this->value($values, 'VS') ?? $this->value($values, 'vs'),
            raw: $values,
        );
    }

    /**
     * @param  array<string, string>  $values
     */
    private function required(array $values, string $name): string
    {
        $value = $this->value($values, $name);

        if ($value === null) {
            throw new BankUnavailable('Fio merchant transaction is missing ['.$name.'].');
        }

        return $value;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function value(array $values, string $name): ?string
    {
        $value = trim($values[$name] ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function minor(array $values, string $name): ?int
    {
        $value = $this->value($values, $name);

        return $value === null ? null : FioAmount::toMinor($value);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function dateValue(array $values, string $name): ?CarbonImmutable
    {
        $value = $this->value($values, $name);

        return $value === null ? null : FioDate::parse($value);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function dateTime(array $values, string $name): ?CarbonImmutable
    {
        $value = $this->value($values, $name);

        return $value === null ? null : FioDate::parseDateTime($value);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function boolValue(array $values, string $name): ?bool
    {
        $value = $this->value($values, $name);

        if ($value === null) {
            return null;
        }

        return in_array(strtolower($value), ['true', '1'], true);
    }

    private function maskCard(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (str_contains($value, '*')) {
            return $value;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (strlen($digits) < 13 || strlen($digits) > 19) {
            return $value;
        }

        return substr($digits, 0, 6).str_repeat('*', strlen($digits) - 10).substr($digits, -4);
    }
}
