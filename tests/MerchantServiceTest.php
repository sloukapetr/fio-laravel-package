<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SloukaPetr\Bank\Exceptions\AuthenticationFailed;
use SloukaPetr\Fio\Facades\Fio;

final class MerchantServiceTest extends TestCase
{
    public function test_merchant_fixture_maps_amounts_and_the_url(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response($this->fixture('merchant.xml'), 200),
        ]);

        $rows = Fio::withToken($this->token())->merchant()->between(
            CarbonImmutable::parse('2026-11-01'),
            CarbonImmutable::parse('2026-11-20'),
        );

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://fioapi.fio.cz/v1/rest/merchant/'.$this->token().'/2026-11-01/2026-11-20/transactions.xml';
        });

        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame('9277937165', $row->operationId);
        $this->assertSame(470000, $row->amountMinor);
        $this->assertSame(20000, $row->transactionAmountMinor);
        $this->assertSame(130, $row->fioFeeMinor);
        $this->assertSame(25, $row->cardAssociationFeeMinor);
        $this->assertSame(184, $row->flexibleCommissionMinor);
        $this->assertSame(0, $row->totalFeesMinor);
        $this->assertSame('2012-07-19', $row->date->toDateString());
        $this->assertSame('Europe/Prague', $row->date->timezoneName);
        $this->assertSame('553937******9052', $row->cardNumber);
        $this->assertSame('997476', $row->authorizationNumber);
        $this->assertTrue($row->settled);
        $this->assertSame('11:28:12', $row->transactionAt?->format('H:i:s'));
        $this->assertStringNotContainsString('553937', str_replace('553937******9052', '', (string) json_encode($row->raw)));
    }

    public function test_merchant_errors_use_the_same_mapping(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response('leaked '.$this->token(), 500),
        ]);

        $this->expectException(AuthenticationFailed::class);

        try {
            Fio::withToken($this->token())->merchant()->between(
                CarbonImmutable::parse('2026-11-01'),
                CarbonImmutable::parse('2026-11-20'),
            );
        } catch (AuthenticationFailed $exception) {
            $this->assertStringNotContainsString($this->token(), $exception->getMessage());
            $this->assertNull($exception->getPrevious());

            throw $exception;
        }
    }

    public function test_fake_merchant_transaction_is_returned(): void
    {
        Fio::fake()->withMerchantTransaction([
            'amount' => '15.50',
            'date' => '2026-11-01+0100',
        ]);

        $rows = Fio::withToken($this->token())->merchant()->between(
            CarbonImmutable::parse('2026-11-01'),
            CarbonImmutable::parse('2026-11-20'),
        );

        $this->assertCount(1, $rows);
        $this->assertSame(1550, $rows[0]->amountMinor);
        $this->assertSame('2026-11-01', $rows[0]->date->toDateString());
    }
}
