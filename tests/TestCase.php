<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Carbon\Carbon;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase as Orchestra;
use SloukaPetr\Bank\BankServiceProvider;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Credentials;
use SloukaPetr\Fio\FioServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        putenv('FIO_BASE_URL');
        putenv('FIO_TOKEN');
        unset($_ENV['FIO_BASE_URL'], $_SERVER['FIO_BASE_URL'], $_ENV['FIO_TOKEN'], $_SERVER['FIO_TOKEN']);

        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            BankServiceProvider::class,
            FioServiceProvider::class,
        ];
    }

    protected function token(): string
    {
        return str_repeat('a', 64);
    }

    protected function account(string $number = '2000000018/2010'): AccountRef
    {
        return AccountRef::fromAccountNumber($number, 'CZK', Credentials::of(['token' => $this->token()]));
    }

    protected function fakeFio(mixed $response): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://fioapi.fio.cz/*' => $response,
        ]);
    }

    protected function fixture(string $name): string
    {
        $path = dirname(__DIR__).'/tests/fixtures/'.$name;
        $contents = file_get_contents($path);

        if ($contents === false) {
            $this->fail('Missing fixture ['.$name.'].');
        }

        return $contents;
    }
}
