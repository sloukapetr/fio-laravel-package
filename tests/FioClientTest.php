<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use SloukaPetr\Bank\Exceptions\AuthenticationFailed;
use SloukaPetr\Bank\Exceptions\BankUnavailable;
use SloukaPetr\Bank\Exceptions\RateLimited;
use SloukaPetr\Bank\Exceptions\RequestRejected;
use SloukaPetr\Fio\Facades\Fio;
use SloukaPetr\Fio\FioClient;
use Throwable;

final class FioClientTest extends TestCase
{
    private string $logged = '';

    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged .= $event->message.' '.json_encode($event->context);
        });
    }

    public function test_short_token_is_rejected_without_echoing_it(): void
    {
        try {
            Fio::withToken('kratky');
            $this->fail('A short token must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringNotContainsString('kratky', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }

    public function test_upload_sends_multipart_fields_and_shares_the_throttle(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response('', 200),
        ]);

        $client = Fio::withToken($this->token());
        $client->request('periods/{token}/{from}/{to}/transactions.json', [
            'from' => '2026-11-01',
            'to' => '2026-11-20',
        ]);
        $client->upload('xml', 'prikazy.xml', '<Import/>', 'cs');

        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/import/')
                && str_contains($body, 'name="token"')
                && str_contains($body, $this->token())
                && str_contains($body, 'name="type"')
                && str_contains($body, 'xml')
                && str_contains($body, 'name="file"')
                && str_contains($body, 'filename="prikazy.xml"')
                && str_contains($body, 'name="lng"')
                && str_contains($body, 'cs');
        });
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalSeconds === 30);
    }

    public function test_status_errors_are_mapped_and_hide_the_token(): void
    {
        $cases = [
            404 => RequestRejected::class,
            409 => RateLimited::class,
            413 => RequestRejected::class,
            422 => RequestRejected::class,
            500 => AuthenticationFailed::class,
            503 => BankUnavailable::class,
            401 => AuthenticationFailed::class,
            403 => AuthenticationFailed::class,
        ];

        foreach ($cases as $status => $class) {
            $this->fakeFio(Http::response('leaked '.$this->token(), $status));

            $client = Fio::withToken($this->token());

            try {
                $client->request('periods/{token}/{from}/{to}/transactions.json', [
                    'from' => '2026-11-01',
                    'to' => '2026-11-20',
                ]);
                $this->fail('Status '.$status.' must throw.');
            } catch (Throwable $exception) {
                $this->assertInstanceOf($class, $exception);
                $this->assertTokenHidden($exception, $client);
            }
        }
    }

    public function test_conflict_penalizes_the_token_for_thirty_seconds(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::sequence()
                ->push('leaked '.$this->token(), 409)
                ->push('', 200),
        ]);

        $client = Fio::withToken($this->token());

        try {
            $client->request('periods/{token}/{from}/{to}/transactions.json', [
                'from' => '2026-11-01',
                'to' => '2026-11-20',
            ]);
            $this->fail('409 must throw.');
        } catch (RateLimited $exception) {
            $this->assertSame(30, $exception->retryAfterSeconds);
            $this->assertTokenHidden($exception, $client);
        }

        $client->request('periods/{token}/{from}/{to}/transactions.json', [
            'from' => '2026-11-01',
            'to' => '2026-11-20',
        ]);

        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalSeconds === 30);
    }

    public function test_same_token_waits_and_another_token_does_not(): void
    {
        Http::fake([
            'https://fioapi.fio.cz/*' => Http::response('', 200),
        ]);

        $first = Fio::withToken($this->token());
        $second = Fio::withToken(str_repeat('b', 64));

        $first->request('last/{token}/transactions.json');
        $second->request('last/{token}/transactions.json');
        Sleep::assertNeverSlept();

        $first->request('last/{token}/transactions.json');
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalSeconds === 30);
    }

    public function test_connection_failure_hides_the_url_and_drops_the_previous_exception(): void
    {
        Http::fake(function (): void {
            throw new ConnectionException(
                'cURL error 28: https://fioapi.fio.cz/v1/rest/periods/'.$this->token().'/2026-11-01/2026-11-20/transactions.json',
            );
        });

        $client = Fio::withToken($this->token());

        try {
            $client->request('periods/{token}/{from}/{to}/transactions.json', [
                'from' => '2026-11-01',
                'to' => '2026-11-20',
            ]);
            $this->fail('A timeout must throw.');
        } catch (BankUnavailable $exception) {
            $this->assertStringContainsString('periods/***/2026-11-01/2026-11-20/transactions.json', $exception->getMessage());
            $this->assertTokenHidden($exception, $client);
        }
    }

    private function assertTokenHidden(Throwable $exception, FioClient $client): void
    {
        $current = $exception;
        $guard = 0;

        while ($current instanceof Throwable && $guard < 8) {
            $this->assertStringNotContainsString($this->token(), $current->getMessage());
            $current = $current->getPrevious();
            $guard++;
        }

        $this->assertStringNotContainsString($this->token(), (string) json_encode($client->__debugInfo()));
        $this->assertStringNotContainsString($this->token(), (string) json_encode($client));
        $this->assertStringNotContainsString($this->token(), $this->logged);
        $this->assertNull($exception->getPrevious());
    }
}
