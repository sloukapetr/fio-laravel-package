<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use SloukaPetr\Bank\Enums\Capability;
use SloukaPetr\Bank\Exceptions\AuthenticationFailed;
use SloukaPetr\Bank\Facades\Bank;
use SloukaPetr\Fio\Facades\Fio;

final class FioDriverTest extends TestCase
{
    public function test_fetch_uses_periods_overlap_and_clamps_old_cursors(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 15:00:00', 'Europe/Prague'));
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->fixture('periods.json'), 200),
        ]);

        $source = Bank::source('fio');
        $first = $source->fetch($this->account());

        $this->assertSame('2026-12-04', $first->cursor->get('from'));
        $this->assertNull($first->cursor->get('clamped_from'));
        $this->assertCount(4, $first->transactions);

        $second = $source->fetch($this->account(), $first->cursor->with('from', '2026-11-20'));
        $this->assertSame('2026-12-04', $second->cursor->get('from'));

        $clamped = $source->fetch($this->account(), $first->cursor->with('from', '2020-01-01'));
        $this->assertSame('2020-01-01', $clamped->cursor->get('clamped_from'));
        $this->assertSame('2026-12-04', $clamped->cursor->get('from'));

        $urls = [];
        Http::assertSent(function (Request $request) use (&$urls): bool {
            $urls[] = $request->url();

            return true;
        });

        $token = $this->token();
        $this->assertSame([
            "https://fioapi.fio.cz/v1/rest/periods/{$token}/2026-11-07/2026-12-07/transactions.json",
            "https://fioapi.fio.cz/v1/rest/periods/{$token}/2026-11-20/2026-12-07/transactions.json",
            "https://fioapi.fio.cz/v1/rest/periods/{$token}/2026-09-09/2026-12-07/transactions.json",
        ], $urls);
    }

    public function test_token_for_another_account_is_rejected(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->fixture('periods.json'), 200),
        ]);

        $this->expectException(AuthenticationFailed::class);
        $this->expectExceptionMessage('token patří jinému účtu');

        Bank::source('fio')->fetch($this->account('1000000005/0100'));
    }

    public function test_verify_and_balance_read_today_info(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 15:00:00', 'Europe/Prague'));
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->fixture('periods.json'), 200),
        ]);

        $verified = Bank::driver('fio')->verify($this->account());

        $this->assertSame('2000000018', $verified->accountNumber);
        $this->assertSame('2010', $verified->bankCode);
        $this->assertSame('CZ8120100000002000000018', $verified->iban);
        $this->assertSame('CZK', $verified->currency);
        $this->assertSame($this->token(), $verified->credentials->require('token'));

        $balance = Bank::balances('fio')->balance($this->account());

        $this->assertSame(226052, $balance->bookedMinor);
        $this->assertNull($balance->availableMinor);
        $this->assertSame('2026-11-20', $balance->at->toDateString());
    }

    public function test_capabilities_include_transactions_statements_balances_and_payments(): void
    {
        $this->assertEqualsCanonicalizing([
            Capability::Transactions,
            Capability::Statements,
            Capability::Balances,
            Capability::Payments,
        ], Bank::capabilities()['fio']);
    }

    public function test_fake_incoming_payment_is_visible_through_bank_source(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 15:00:00', 'Europe/Prague'));
        $fake = Fio::fake()->incomingPayment(150000, '2026001');

        $batch = Bank::source('fio')->fetch($this->account());
        $transaction = $batch->transactions[0];

        $this->assertSame(150000, $transaction->amountMinor);
        $this->assertSame('2026001', $transaction->variableSymbol);
        $this->assertTrue($transaction->isIncoming());
        $fake->assertTransactionsFetched();
    }

    public function test_check_command_prints_the_account_and_never_the_token(): void
    {
        Fio::fake()->withAccount();

        $this->artisan('fio:check', ['--token' => $this->token()])
            ->expectsOutputToContain('2000000018/2010')
            ->expectsOutputToContain('CZ8120100000002000000018')
            ->expectsOutputToContain('CZK')
            ->assertExitCode(0);

        $this->assertStringNotContainsString($this->token(), Artisan::output());
    }

    public function test_check_command_fails_for_an_inactive_token(): void
    {
        Fio::fake()->failWith(500);

        $this->artisan('fio:check', ['--token' => $this->token()])
            ->expectsOutputToContain('Token neexistuje nebo není aktivní (Fio vrací 500). Nový token funguje až 5 minut po autorizaci.')
            ->assertExitCode(1);

        $this->assertStringNotContainsString($this->token(), Artisan::output());
    }
}
