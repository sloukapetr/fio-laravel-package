<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\Bank\Exceptions\InvalidAmount;
use SloukaPetr\Fio\Data\FioTransactionList;
use SloukaPetr\Fio\Facades\Fio;
use SloukaPetr\Fio\Support\FioAmount;
use SloukaPetr\Fio\Support\FioDate;

final class TransactionMappingTest extends TestCase
{
    public function test_periods_fixture_maps_amounts_symbols_and_dates(): void
    {
        $list = FioTransactionList::fromPayload($this->decoded('periods.json'));

        $this->assertCount(4, $list->transactions);
        $this->assertSame([], $list->skipped);
        $this->assertSame('2000000018', $list->info->accountId);
        $this->assertSame('2010', $list->info->bankId);
        $this->assertSame('CZ8120100000002000000018', $list->info->iban);
        $this->assertNull($list->info->yearList);
        $this->assertNull($list->info->idList);

        $income = $list->transactions[0];
        $this->assertSame('3000000001', $income->id);
        $this->assertSame(150050, $income->amountMinor);
        $this->assertSame('558', $income->constantSymbol);
        $this->assertSame('123456', $income->variableSymbol);
        $this->assertSame('2', $income->specificSymbol);
        $this->assertSame('0100', $income->counterBankCode);
        $this->assertSame('2026-11-01', $income->date->toDateString());
        $this->assertSame('Europe/Prague', $income->date->timezoneName);
        $this->assertSame('4000000001', $income->orderId);
        $this->assertFalse($income->amountInvalid);

        $expense = $list->transactions[1];
        $this->assertSame(-25000, $expense->amountMinor);
        $this->assertNull($expense->comment);
        $this->assertSame('Platba 2', $expense->userIdentification);

        $this->assertSame(2, $list->transactions[2]->amountMinor);
        $this->assertSame('2021-02-13', $list->transactions[3]->date->toDateString());
        $this->assertSame('3000000004', $list->transactions[3]->id);
    }

    public function test_to_transaction_uses_the_amount_sign_and_iban(): void
    {
        $list = FioTransactionList::fromPayload($this->decoded('periods.json'));
        $income = $list->transactions[0]->toTransaction();
        $expense = $list->transactions[1]->toTransaction();
        $foreign = $list->transactions[3]->toTransaction();

        $this->assertSame(Direction::Credit, $income->direction);
        $this->assertTrue($income->isIncoming());
        $this->assertSame('3000000001', $income->externalId);
        $this->assertNull($income->valueOn);
        $this->assertSame('Platba 1', $income->message);
        $this->assertSame('1000000005', $income->counterAccountNumber);
        $this->assertNull($income->counterIban);

        $this->assertSame(Direction::Debit, $expense->direction);
        $this->assertFalse($expense->isIncoming());
        $this->assertSame('Platba 2', $expense->message);

        $this->assertSame('DE89370400440532013000', $foreign->counterIban);
        $this->assertNull($foreign->counterAccountNumber);
        $this->assertFalse($foreign->isReversal);
    }

    public function test_string_date_and_milliseconds_are_the_same_prague_day(): void
    {
        $fromString = FioDate::parse('2021-02-13+0100');
        $fromMilliseconds = FioDate::parse(1613170800000);

        $this->assertTrue($fromString->equalTo($fromMilliseconds));
        $this->assertSame('2021-02-13', $fromString->toDateString());
        $this->assertSame('Europe/Prague', $fromString->timezoneName);
    }

    public function test_amount_with_extra_precision_is_skipped(): void
    {
        $this->expectException(InvalidAmount::class);
        FioAmount::toMinor(12.345);
    }

    public function test_invalid_amount_row_is_skipped_and_the_rest_remain(): void
    {
        $payload = $this->decoded('periods.json');
        $payload['accountStatement']['transactionList']['transaction'][1]['column1']['value'] = 12.345;

        $list = FioTransactionList::fromPayload($payload);

        $this->assertCount(3, $list->transactions);
        $this->assertCount(1, $list->skipped);
        $this->assertSame('invalid_amount', $list->skipped[0]->reason);
        $this->assertSame('3000000001', $list->transactions[0]->id);
    }

    public function test_empty_transaction_lists_keep_the_account_info(): void
    {
        foreach (['[]', 'null'] as $shape) {
            $payload = $this->decoded('periods.json');

            if ($shape === '[]') {
                $payload['accountStatement']['transactionList']['transaction'] = [];
            } else {
                $payload['accountStatement']['transactionList'] = null;
            }

            $list = FioTransactionList::fromPayload($payload);

            $this->assertSame([], $list->transactions);
            $this->assertSame('2000000018', $list->info->accountId);
            $this->assertSame(100000, $list->info->openingBalanceMinor);
        }
    }

    public function test_periods_and_pointer_urls(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->fixture('periods.json'), 200),
        ]);

        $transactions = Fio::withToken($this->token())->transactions();
        $transactions->between(
            CarbonImmutable::parse('2026-11-01', 'Europe/Prague'),
            CarbonImmutable::parse('2026-11-20', 'Europe/Prague'),
        );
        $transactions->setLastId('123');
        $transactions->setLastDate(CarbonImmutable::parse('2026-11-01', 'Europe/Prague'));

        $urls = [];
        Http::assertSent(function (Request $request) use (&$urls): bool {
            $urls[] = $request->url();

            return true;
        });

        $this->assertSame([
            'https://fioapi.fio.cz/v1/rest/periods/'.$this->token().'/2026-11-01/2026-11-20/transactions.json',
            'https://fioapi.fio.cz/v1/rest/set-last-id/'.$this->token().'/123/',
            'https://fioapi.fio.cz/v1/rest/set-last-date/'.$this->token().'/2026-11-01/',
        ], $urls);
    }

    public function test_reversed_period_does_not_call_the_api(): void
    {
        Http::fake();

        try {
            Fio::withToken($this->token())->transactions()->between(
                CarbonImmutable::parse('2026-11-20'),
                CarbonImmutable::parse('2026-11-01'),
            );
            $this->fail('A reversed period must be rejected.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decoded(string $name): array
    {
        $decoded = json_decode($this->fixture($name), true);

        $this->assertIsArray($decoded);

        return $decoded;
    }
}
