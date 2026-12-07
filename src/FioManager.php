<?php

declare(strict_types=1);

namespace SloukaPetr\Fio;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SloukaPetr\Bank\Data\Credentials;
use SloukaPetr\Fio\Fakes\FioFake;
use SloukaPetr\Fio\Services\MerchantService;
use SloukaPetr\Fio\Services\PaymentService;
use SloukaPetr\Fio\Services\StatementService;
use SloukaPetr\Fio\Services\TransactionService;

/**
 * Creates Fio clients. Not final: {@see FioFake} extends
 * it and replaces {@see perform()} so tests never open a socket.
 */
class FioManager
{
    /**
     * Token must be exactly 64 characters and must not contain whitespace.
     * The exception message never contains the supplied value.
     *
     * @throws InvalidArgumentException
     */
    public function withToken(string $token): FioClient
    {
        $this->guardToken($token);

        return new FioClient($this, Credentials::of(['token' => $token]));
    }

    /**
     * Client for the token in `fio.token` (console and local tests only).
     *
     * @throws InvalidArgumentException
     */
    public function client(): FioClient
    {
        $token = config('fio.token');

        if (! is_string($token) || $token === '') {
            throw new InvalidArgumentException('Fio token is not configured.');
        }

        return $this->withToken($token);
    }

    /**
     * Movements for the configured token. Chapter 5.
     */
    public function transactions(): TransactionService
    {
        return $this->client()->transactions();
    }

    /**
     * Official statements for the configured token. Chapter 5.
     */
    public function statements(): StatementService
    {
        return $this->client()->statements();
    }

    /**
     * Payment import for the configured token. Chapter 6.
     */
    public function payments(): PaymentService
    {
        return $this->client()->payments();
    }

    /**
     * Merchant card transactions for the configured token. Chapter 5.3.2.
     */
    public function merchant(): MerchantService
    {
        return $this->client()->merchant();
    }

    /**
     * @param  array{data?: array<string, string>, files?: list<array{name: string, contents: string, filename?: string}>}  $options
     */
    public function perform(string $method, string $url, array $options = []): Response
    {
        $pending = Http::timeout((int) config('fio.timeout'))
            ->connectTimeout((int) config('fio.connect_timeout'))
            ->withOptions(['http_errors' => false]);

        if (strtoupper($method) === 'POST') {
            $pending = $pending->asMultipart();

            foreach ($options['files'] ?? [] as $file) {
                $pending = $pending->attach($file['name'], $file['contents'], $file['filename'] ?? null);
            }

            return $pending->post($url, $options['data'] ?? []);
        }

        return $pending->send($method, $url);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function guardToken(string $token): void
    {
        if (strlen($token) !== 64 || preg_match('/\s/', $token) === 1) {
            throw new InvalidArgumentException('Fio token must be exactly 64 characters without whitespace.');
        }
    }
}
