<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Fakes;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use PHPUnit\Framework\Assert;
use SloukaPetr\Bank\Support\AccountNumber;
use SloukaPetr\Bank\Support\MinorAmount;
use SloukaPetr\Fio\FioClient;
use SloukaPetr\Fio\FioManager;

/**
 * In-memory Fio transport. Calls still pass through {@see FioClient}
 * (throttle, errors, mapping). Nothing is sent to fioapi.fio.cz.
 */
final class FioFake extends FioManager
{
    private string $accountNumber = '2000000018';

    private string $bankCode = '2010';

    private string $currency = 'CZK';

    /** @var list<array<string, mixed>> */
    private array $transactions = [];

    /** @var list<array{year: int, number: int, transactions: list<array<string, mixed>>}> */
    private array $statements = [];

    /** @var list<array<string, mixed>> */
    private array $merchant = [];

    private ?int $failureStatus = null;

    private ?string $importXml = null;

    private int $sequence = 0;

    /** @var list<array<string, mixed>> */
    private array $calls = [];

    public function withAccount(string $accountNumber = '2000000018', string $bankCode = '2010', string $currency = 'CZK'): static
    {
        $this->accountNumber = $accountNumber;
        $this->bankCode = $bankCode;
        $this->currency = $currency;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function withTransaction(array $overrides = []): static
    {
        $this->transactions[] = $this->transactionRow($overrides);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function incomingPayment(int $amountMinor, ?string $vs = null, array $overrides = []): static
    {
        return $this->withTransaction(array_replace([
            'amountMinor' => $amountMinor,
            'variableSymbol' => $vs,
            'type' => 'Příjem převodem uvnitř banky',
        ], $overrides));
    }

    /**
     * @param  list<array<string, mixed>>  $transactions
     */
    public function withStatement(int $year, int $number, array $transactions): static
    {
        $rows = [];

        foreach ($transactions as $transaction) {
            $rows[] = $this->transactionRow(is_array($transaction) ? $transaction : []);
        }

        $this->statements[] = [
            'year' => $year,
            'number' => $number,
            'transactions' => $rows,
        ];

        return $this;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function withMerchantTransaction(array $overrides = []): static
    {
        $this->merchant[] = array_replace([
            'operationId' => '9277937165',
            'orderId' => '8216165940',
            'date' => '2026-11-01+0100',
            'amount' => '100.00',
            'note' => 'Zauctovani POS 1',
            'branchName' => 'Provozovna 1',
            'transactionId' => '28',
            'deviceId' => '00203O999999 1',
            'transactionDateTime' => '2026-11-01T11:28:12+01:00',
            'autorizationNumber' => '997476',
            'cardNumber' => '553937******9052',
            'transactionAmount' => '100.00',
            'transactionCurrency' => 'CZK',
            'type' => 'ON_US',
            'cardIssuer' => 'MASTERCARD',
            'totalFees' => '0.00',
            'fioFee' => '1.30',
            'settlement' => 'true',
            'settlementDate' => '2026-11-01+0100',
        ], $overrides);

        return $this;
    }

    public function failWith(int $status): static
    {
        $this->failureStatus = $status;

        return $this;
    }

    public function acceptImport(string $idInstruction = '1234567', string $status = 'ok'): static
    {
        $errorCode = match ($status) {
            'ok' => 0,
            'warning' => 2,
            default => 1,
        };

        $this->importXml = $this->importResponse($errorCode, $status, $idInstruction, []);

        return $this;
    }

    /**
     * @param  list<string>  $messages
     */
    public function rejectImport(int $errorCode, array $messages): static
    {
        $this->importXml = $this->importResponse($errorCode, 'error', '0', $messages);

        return $this;
    }

    public function assertTransactionsFetched(?callable $callback = null): void
    {
        $matches = array_filter(
            $this->callsOf('transactions'),
            function (array $call) use ($callback): bool {
                if ($callback === null) {
                    return true;
                }

                return $callback($call) === true;
            },
        );

        Assert::assertNotEmpty($matches, 'Expected a Fio movement request, but none was recorded.');
    }

    public function assertStatementFetched(int $year, int $number): void
    {
        $matches = array_filter(
            $this->callsOf('statement'),
            fn (array $call): bool => ($call['year'] ?? null) === $year && ($call['number'] ?? null) === $number,
        );

        Assert::assertNotEmpty($matches, 'Expected a Fio statement request for '.$year.'/'.$number.', but none was recorded.');
    }

    public function assertNothingFetched(): void
    {
        Assert::assertSame([], $this->calls, 'A Fio request was recorded, but none were expected.');
    }

    /**
     * @param  (callable(list<array<string, ?string>>): bool)|null  $callback
     */
    public function assertPaymentsSubmitted(?callable $callback = null): void
    {
        $matches = array_filter(
            $this->callsOf('import'),
            function (array $call) use ($callback): bool {
                if ($callback === null) {
                    return true;
                }

                $orders = is_array($call['orders'] ?? null) ? $call['orders'] : [];

                return $callback($orders) === true;
            },
        );

        Assert::assertNotEmpty($matches, 'Expected a Fio payment import, but none was recorded.');
    }

    public function assertNoPaymentsSubmitted(): void
    {
        Assert::assertSame([], $this->callsOf('import'), 'A Fio payment import was recorded, but none were expected.');
    }

    /**
     * @param  array{data?: array<string, string>, files?: list<array{name: string, contents: string, filename?: string}>}  $options
     */
    public function perform(string $method, string $url, array $options = []): Response
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $call = $this->describe($path, $options);
        $this->calls[] = $call;

        if ($this->failureStatus !== null) {
            return $this->http($this->failureStatus, '');
        }

        return match ($call['kind']) {
            'transactions', 'last' => $this->http(200, $this->statementJson(null, null, $this->transactions)),
            'statement' => $this->statementResponse($call),
            'last-statement' => $this->http(200, $this->lastStatementBody()),
            'merchant' => $this->http(200, ($call['format'] ?? '') === 'csv' ? $this->merchantCsv() : $this->merchantXml(), ($call['format'] ?? '') === 'csv' ? 'text/csv' : 'application/xml'),
            'import' => $this->http(200, $this->importXml ?? $this->importResponse(0, 'ok', '1234567', []), 'application/xml'),
            default => $this->http(200, ''),
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function transactionRow(array $overrides): array
    {
        $this->sequence++;

        return array_replace([
            'id' => (string) (3000000000 + $this->sequence),
            'date' => CarbonImmutable::now('Europe/Prague')->format('Y-m-dP'),
            'amountMinor' => 0,
            'currency' => $this->currency,
            'variableSymbol' => null,
            'constantSymbol' => null,
            'specificSymbol' => null,
            'counterAccount' => '1000000005',
            'counterBankCode' => '0100',
            'counterName' => 'Firma A s.r.o.',
            'message' => 'Platba 1',
            'type' => 'Příjem převodem uvnitř banky',
            'orderId' => (string) (4000000000 + $this->sequence),
        ], $overrides);
    }

    /**
     * @param  array{data?: array<string, string>, files?: list<array{name: string, contents: string, filename?: string}>}  $options
     * @return array<string, mixed>
     */
    private function describe(string $path, array $options): array
    {
        if (preg_match('#/periods/[^/]+/(\d{4}-\d{2}-\d{2})/(\d{4}-\d{2}-\d{2})/transactions\.#', $path, $matches) === 1) {
            return ['kind' => 'transactions', 'from' => $matches[1], 'to' => $matches[2]];
        }

        if (preg_match('#/by-id/[^/]+/(\d{4})/(\d+)/transactions\.([A-Za-z0-9_]+)$#', $path, $matches) === 1) {
            return [
                'kind' => 'statement',
                'year' => (int) $matches[1],
                'number' => (int) $matches[2],
                'format' => $matches[3],
            ];
        }

        if (preg_match('#/lastStatement/[^/]+/statement$#', $path) === 1) {
            return ['kind' => 'last-statement'];
        }

        if (preg_match('#/merchant/[^/]+/(\d{4}-\d{2}-\d{2})/(\d{4}-\d{2}-\d{2})/transactions\.([A-Za-z0-9_]+)$#', $path, $matches) === 1) {
            return ['kind' => 'merchant', 'from' => $matches[1], 'to' => $matches[2], 'format' => $matches[3]];
        }

        if (preg_match('#/import/?$#', $path) === 1) {
            $content = '';

            foreach ($options['files'] ?? [] as $file) {
                if (($file['name'] ?? '') === 'file') {
                    $content = (string) ($file['contents'] ?? '');
                }
            }

            return [
                'kind' => 'import',
                'type' => $options['data']['type'] ?? null,
                'orders' => $this->parsedOrders($content),
            ];
        }

        if (preg_match('#/last/[^/]+/transactions\.#', $path) === 1) {
            return ['kind' => 'last'];
        }

        return ['kind' => 'other'];
    }

    /**
     * @param  array<string, mixed>  $call
     */
    private function statementResponse(array $call): Response
    {
        $year = (int) ($call['year'] ?? 0);
        $number = (int) ($call['number'] ?? 0);
        $format = (string) ($call['format'] ?? 'json');

        foreach ($this->statements as $statement) {
            if ($statement['year'] === $year && $statement['number'] === $number) {
                if ($format !== 'json') {
                    return $this->http(200, 'fio-fake-'.$year.'-'.$number, 'application/octet-stream');
                }

                return $this->http(200, $this->statementJson($year, $number, $statement['transactions']));
            }
        }

        return $this->http(200, $this->statementJson($year, $number, []));
    }

    /**
     * @param  list<array<string, mixed>>  $transactions
     */
    private function statementJson(?int $year, ?int $number, array $transactions): string
    {
        $sum = 0;

        foreach ($transactions as $transaction) {
            $sum += (int) ($transaction['amountMinor'] ?? 0);
        }

        $rows = [];

        foreach ($transactions as $transaction) {
            $rows[] = $this->columns($transaction);
        }

        $today = CarbonImmutable::now('Europe/Prague')->toDateString();

        $payload = [
            'accountStatement' => [
                'info' => [
                    'accountId' => $this->accountNumber,
                    'bankId' => $this->bankCode,
                    'currency' => $this->currency,
                    'iban' => AccountNumber::parse($this->accountNumber.'/'.$this->bankCode)->toIban(),
                    'bic' => 'FIOBCZPPXXX',
                    'openingBalance' => '0.00',
                    'closingBalance' => MinorAmount::toDecimal($sum),
                    'dateStart' => $today.'+0100',
                    'dateEnd' => $today.'+0100',
                    'yearList' => $year,
                    'idList' => $number,
                    'idFrom' => null,
                    'idTo' => null,
                    'idLastDownload' => null,
                ],
                'transactionList' => [
                    'transaction' => $rows,
                ],
            ],
        ];

        return (string) json_encode($payload, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $transaction
     * @return array<string, mixed>
     */
    private function columns(array $transaction): array
    {
        $amount = MinorAmount::toDecimal((int) ($transaction['amountMinor'] ?? 0));

        return [
            'column22' => $this->column(22, 'ID pohybu', $transaction['id'] ?? null),
            'column0' => $this->column(0, 'Datum', $transaction['date'] ?? null),
            'column1' => $this->column(1, 'Objem', $amount),
            'column14' => $this->column(14, 'Měna', $transaction['currency'] ?? $this->currency),
            'column2' => $this->column(2, 'Protiúčet', $transaction['counterAccount'] ?? null),
            'column3' => $this->column(3, 'Kód banky', $transaction['counterBankCode'] ?? null),
            'column10' => $this->column(10, 'Název protiúčtu', $transaction['counterName'] ?? null),
            'column4' => $this->column(4, 'KS', $transaction['constantSymbol'] ?? null),
            'column5' => $this->column(5, 'VS', $transaction['variableSymbol'] ?? null),
            'column6' => $this->column(6, 'SS', $transaction['specificSymbol'] ?? null),
            'column16' => $this->column(16, 'Zpráva pro příjemce', $transaction['message'] ?? null),
            'column8' => $this->column(8, 'Typ', $transaction['type'] ?? null),
            'column17' => $this->column(17, 'ID pokynu', $transaction['orderId'] ?? null),
        ];
    }

    /**
     * @return array{value: string, name: string, id: int}|null
     */
    private function column(int $id, string $name, mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        return [
            'value' => (string) $value,
            'name' => $name,
            'id' => $id,
        ];
    }

    private function lastStatementBody(): string
    {
        $latest = $this->statements[array_key_last($this->statements)] ?? null;

        if ($latest === null) {
            return '';
        }

        return $latest['year'].','.$latest['number'];
    }

    private function merchantXml(): string
    {
        $transactions = '';

        foreach ($this->merchant as $transaction) {
            $transactions .= '<Transaction>';

            foreach ($transaction as $name => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $transactions .= '<'.$name.'>'.htmlspecialchars((string) $value, ENT_XML1).'</'.$name.'>';
            }

            $transactions .= '</Transaction>';
        }

        $account = AccountNumber::parse($this->accountNumber.'/'.$this->bankCode);

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<MerchantStatement><Info>'
            .'<accountId>'.htmlspecialchars($this->accountNumber, ENT_XML1).'</accountId>'
            .'<bankId>'.htmlspecialchars($this->bankCode, ENT_XML1).'</bankId>'
            .'<currency>'.htmlspecialchars($this->currency, ENT_XML1).'</currency>'
            .'<iban>'.htmlspecialchars($account->toIban(), ENT_XML1).'</iban>'
            .'<bic>FIOBCZPPXXX</bic>'
            .'<dateStart>2026-11-01</dateStart>'
            .'<dateEnd>2026-11-20</dateEnd>'
            .'</Info><TransactionList>'.$transactions.'</TransactionList></MerchantStatement>';
    }

    private function merchantCsv(): string
    {
        return "accountId;{$this->accountNumber}\n";
    }

    /**
     * @param  list<string>  $messages
     */
    private function importResponse(int $errorCode, string $status, string $idInstruction, array $messages): string
    {
        $lines = '';

        foreach ($messages as $message) {
            $safe = htmlspecialchars($message, ENT_XML1);
            $lines .= '<message status="error" errorCode="'.$errorCode.'">'.$safe.'</message>';
        }

        $details = $lines === '' ? '' : '<ordersDetails><detail id="1"><messages>'.$lines.'</messages></detail></ordersDetails>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<responseImport><result>'
            .'<errorCode>'.$errorCode.'</errorCode>'
            .'<idInstruction>'.htmlspecialchars($idInstruction, ENT_XML1).'</idInstruction>'
            .'<status>'.htmlspecialchars($status, ENT_XML1).'</status>'
            .'</result>'.$details.'</responseImport>';
    }

    /**
     * @return list<array<string, ?string>>
     */
    private function parsedOrders(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded !== true) {
            return [];
        }

        $orders = [];

        foreach ($document->getElementsByTagName('Orders') as $parent) {
            if (! $parent instanceof DOMElement) {
                continue;
            }

            foreach ($parent->childNodes as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }

                $orders[] = [
                    'type' => match ($child->localName) {
                        'DomesticTransaction' => 'domestic',
                        'T2Transaction' => 'sepa',
                        'ForeignTransaction' => 'foreign',
                        default => 'unknown',
                    },
                    'amount' => $this->elementText($child, 'amount'),
                    'currency' => $this->elementText($child, 'currency'),
                    'accountTo' => $this->elementText($child, 'accountTo'),
                    'bankCode' => $this->elementText($child, 'bankCode'),
                    'paymentType' => $this->elementText($child, 'paymentType'),
                    'detailsOfCharges' => $this->elementText($child, 'detailsOfCharges'),
                    'bic' => $this->elementText($child, 'bic'),
                    'date' => $this->elementText($child, 'date'),
                ];
            }
        }

        return $orders;
    }

    private function elementText(DOMElement $parent, string $name): ?string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                $text = trim($child->textContent);

                return $text === '' ? null : $text;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function callsOf(string $kind): array
    {
        return array_values(array_filter(
            $this->calls,
            fn (array $call): bool => ($call['kind'] ?? null) === $kind,
        ));
    }

    private function http(int $status, string $body, string $type = 'application/json'): Response
    {
        return new Response(new PsrResponse($status, ['Content-Type' => $type], $body));
    }
}
