<?php

declare(strict_types=1);

namespace SloukaPetr\Fio;

use Illuminate\Http\Client\Response;
use SloukaPetr\Bank\Data\Credentials;
use SloukaPetr\Bank\Exceptions\AuthenticationFailed;
use SloukaPetr\Bank\Exceptions\BankUnavailable;
use SloukaPetr\Bank\Exceptions\RateLimited;
use SloukaPetr\Bank\Exceptions\RequestRejected;
use SloukaPetr\Bank\Throttle\TokenThrottle;
use SloukaPetr\Fio\Services\MerchantService;
use SloukaPetr\Fio\Services\PaymentService;
use SloukaPetr\Fio\Services\StatementService;
use SloukaPetr\Fio\Services\TransactionService;
use Throwable;

/**
 * The only HTTP transport. Every call waits on {@see TokenThrottle} and
 * translates Fio statuses. The token stays inside {@see Credentials} and is
 * replaced with `***` in anything this class throws.
 *
 * Limits and errors: API documentation chapter 8.
 */
final class FioClient
{
    public function __construct(
        private readonly FioManager $manager,
        private readonly Credentials $credentials,
    ) {}

    /**
     * @return array{baseUrl: string, credentials: '***'}
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl(),
            'credentials' => '***',
        ];
    }

    /**
     * GET a path template such as `periods/{token}/{from}/{to}/transactions.json`.
     * `{token}` is filled here. Callers never handle the token.
     *
     * @param  array<string, scalar|null>  $params
     */
    public function request(string $pathTemplate, array $params = []): Response
    {
        $params['token'] = $this->token();
        $masked = $this->fill($pathTemplate, array_replace($params, ['token' => '***']));

        return $this->send('GET', $this->url($this->fill($pathTemplate, $params)), $masked);
    }

    /**
     * POST `import/` as multipart. Chapter 6. The body is never written to a log or an exception.
     */
    public function upload(string $type, string $filename, string $content, ?string $lng = 'cs'): Response
    {
        $data = [
            'token' => $this->token(),
            'type' => $type,
        ];

        if ($lng !== null && $lng !== '') {
            $data['lng'] = $lng;
        }

        return $this->send('POST', $this->url('import/'), 'import/', [
            'data' => $data,
            'files' => [[
                'name' => 'file',
                'contents' => $content,
                'filename' => $filename,
            ]],
        ]);
    }

    /**
     * Movements for a period, the download pointer, and pointer updates. Chapter 5.
     */
    public function transactions(): TransactionService
    {
        return new TransactionService($this);
    }

    /**
     * Official statements. Chapter 5.
     */
    public function statements(): StatementService
    {
        return new StatementService($this);
    }

    /**
     * Payment order import. Chapter 6.
     */
    public function payments(): PaymentService
    {
        return new PaymentService($this);
    }

    /**
     * Merchant card transactions. Chapter 5.3.2.
     */
    public function merchant(): MerchantService
    {
        return new MerchantService($this);
    }

    /**
     * @param  array{data?: array<string, string>, files?: list<array{name: string, contents: string, filename?: string}>}  $options
     */
    private function send(string $method, string $url, string $maskedPath, array $options = []): Response
    {
        $throttle = TokenThrottle::for(
            $this->credentials->fingerprint(),
            $this->interval(),
        );

        $response = $throttle->run(function () use ($method, $url, $maskedPath, $options): Response {
            try {
                return $this->manager->perform($method, $url, $options);
            } catch (Throwable) {
                throw new BankUnavailable('Fio is unavailable for ['.$maskedPath.'].');
            }
        });

        if ($response->status() === 409) {
            $throttle->penalize(30);

            throw new RateLimited(30);
        }

        $this->throwForStatus($response, $maskedPath);

        return $response;
    }

    private function throwForStatus(Response $response, string $maskedPath): void
    {
        $status = $response->status();

        if ($status === 404) {
            throw new RequestRejected('bad_request');
        }

        if ($status === 413) {
            throw new RequestRejected('too_many_items');
        }

        if ($status === 422) {
            throw new RequestRejected('history_requires_strong_auth');
        }

        if (in_array($status, [401, 403, 500], true)) {
            throw new AuthenticationFailed('Fio token does not exist or is not active.');
        }

        if ($status >= 500 || $status === 0) {
            throw new BankUnavailable('Fio is unavailable for ['.$maskedPath.'].');
        }

        if ($status >= 400) {
            throw new RequestRejected('bad_request');
        }
    }

    private function token(): string
    {
        return $this->credentials->require('token');
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    private function fill(string $template, array $params): string
    {
        $path = $template;

        foreach ($params as $key => $value) {
            $text = (string) $value;
            $path = str_replace('{'.$key.'}', $text === '***' ? '***' : rawurlencode($text), $path);
        }

        return $path;
    }

    private function url(string $path): string
    {
        return $this->baseUrl().'/'.ltrim($path, '/');
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('fio.base_url'), '/');
    }

    private function interval(): int
    {
        $interval = (int) config('fio.throttle.interval');

        return $interval > 0 ? $interval : 30;
    }
}
