# fio-laravel-package

Laravel package for the Fio banka API (transactions, official statements, payment order import and merchant card transactions) and the `fio` driver for [sloukapetr/bank-core-laravel-package](https://github.com/sloukapetr/bank-core-laravel-package).

The package does not decide who may call the API. The application does.

## Installation

`sloukapetr/bank-core-laravel-package` is not on Packagist. Point Composer at a local checkout (the branch alias `1.0.x-dev` satisfies `^1.0`; with `minimum-stability: stable` the constraint needs `@dev`):

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../bank-core-laravel-package",
            "options": { "symlink": true }
        }
    ],
    "require": {
        "sloukapetr/bank-core-laravel-package": "^1.0@dev",
        "sloukapetr/fio-laravel-package": "^1.0"
    }
}
```

Publish the configuration:

```bash
php artisan vendor:publish --tag=fio-config
```

`FIO_TOKEN` in [config/fio.php](config/fio.php) is only a default for the `fio:check` command and local tests. The application passes the account token in when it calls the API.

## Documentation

Official Fio API documentation, version 1.9 (16 October 2025): [API_Bankovnictvi.pdf](https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf).

## Rate limit

Fio allows one request per token every 30 seconds, for reads and for the payment import. A `409` response adds another 30 second penalty. The client waits through `TokenThrottle` (`fio.throttle.interval`, default 30). It does not retry a failed call.

## Security

The token is part of the request path (`/periods/{token}/...`). Do not write that URL to a log, an exception message or a dump. This client replaces the token with `***` in exception messages and does not keep the HTTP client exception (its message contains the real URL). The token is also absent from `__debugInfo`.

Laravel HTTP events (`Illuminate\Http\Client\Events\RequestSending`, `Illuminate\Http\Client\Events\ResponseReceived`) and tools such as Telescope or Sentry record the full URL, including the token. Redact or drop that URL in the application before those tools store it. The import body is not logged.

## Transactions

```php
use SloukaPetr\Fio\Facades\Fio;

$list = Fio::withToken($token)->transactions()->between(
    now()->subDays(7),
    now(),
);

foreach ($list->transactions as $row) {
    $movement = $row->toTransaction(); // external id is the movement id, amount in haléře
}
```

`sinceLast()` calls `/last/{token}/transactions.json`. A non-empty response moves Fio's download pointer on the bank side, even when the application then fails to store the rows. Prefer `between()` and keep your own cursor. `setLastId()` and `setLastDate()` move that pointer explicitly.

Amounts that are not a two-decimal value (for example `12.345`) are skipped. A reversal is a separate movement with the opposite sign; `isReversal` stays `false` because the JSON examples do not mark a storno type.

## Statements

```php
use SloukaPetr\Fio\Enums\StatementFormat;

$file = Fio::withToken($token)->statements()->get(2026, 10, StatementFormat::Pdf);
$list = Fio::withToken($token)->statements()->json(2026, 10);
$statement = $list->toStatement(); // only when yearList and idList are present
$last = Fio::withToken($token)->statements()->lastNumber(); // ?FioStatementRef
```

`get()` returns the file bytes unchanged. Formats other than `xml` and `cba_xml` follow the task's assumed extensions; only those two appear in the PDF examples. `lastNumber()` expects a body `year,number`. An empty body is `null`. Any other body throws `BankUnavailable`. The PDF does not show that body, so the parser is unverified.

The package does not parse GPC, CAMT or MT940.

## Using with bank-core

`FioServiceProvider` registers the `fio` driver. It implements movements, statements, balances and payment submission.

```php
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Credentials;
use SloukaPetr\Bank\Facades\Bank;

$account = AccountRef::fromAccountNumber('2000000018/2010', 'CZK', new Credentials([
    'token' => $token,
]));

$batch = Bank::source('fio')->fetch($account, $cursor);
$balance = Bank::balances('fio')->balance($account);
```

The driver reads `/periods/`, not `/last/`, so a failed save does not move Fio's pointer. The first fetch without a cursor starts `fio.initial_days` (30) back and then overlaps by `fio.overlap_days` (3). A start older than 89 days is clamped; the original date is stored on the cursor as `clamped_from`. Data older than 90 days needs strong authentication at Fio (HTTP 422). Movements are always booked. The external id is the movement id.

`verify()` checks the token against today's movements and returns the account number, bank code, IBAN and currency. The returned reference keeps the credentials and adds `meta.fio_account`.

## Payments

Orders are not executed until someone authorizes them in Fio internet banking. Use a token that is allowed to import orders. The exact response of a read-only token is not documented here and is not mapped to a special message.

```php
use SloukaPetr\Bank\Data\PaymentBatch;
use SloukaPetr\Bank\Facades\Bank;

$submission = Bank::payments('fio')->submit($batch);
// status AwaitingAuthorization, bankReference = idInstruction
```

`submit()` needs a `PaymentBatch` (the debtor account). A bare list of orders is rejected. The debtor account number must be 1–10 digits with no prefix; the Fio XSD does not accept a prefixed Czech account. Domestic instant priority is sent as the priority code `431005` (the XSD has no separate domestic instant code). Foreign orders require a BIC even when the IBAN is present.

`uploadFile()` accepts `abo`, `xml`, `pain001_xml` and `pain008_xml`. Files larger than 2 MB are rejected before the HTTP call. The package does not validate the XML against the XSD at runtime.

## Merchant card transactions

```php
$rows = Fio::withToken($token)->merchant()->between($from, $to);
$csv = Fio::withToken($token)->merchant()->csv($from, $to);
```

The DTO follows the example in chapter 5.3.2.1 of the PDF, including the element names `autorizationNumber` and `cardAsosiationFee`. A live terminal sample was not available, so this mapping is unverified. A full card number is reduced to the first 6 and last 4 digits before it leaves the parser. These rows are not paired to payouts.

## Console

```bash
php artisan fio:check --token=the-64-character-token
```

Without `--token` the command uses `fio.token`. It prints the account number, bank code, IBAN and currency. It never prints the token. An invalid token exits with code 1 and the message `Token neexistuje nebo není aktivní (Fio vrací 500). Nový token funguje až 5 minut po autorizaci.`

## Testing

```bash
composer test
composer lint
```

Tests must use `Http::fake()` and `Sleep::fake()`. They must not call the real Fio API.

```php
use SloukaPetr\Bank\Facades\Bank;
use SloukaPetr\Fio\Facades\Fio;

Fio::fake()
    ->withAccount()
    ->incomingPayment(150000, '2026001');

$batch = Bank::source('fio')->fetch($account);
```

`assertTransactionsFetched()`, `assertStatementFetched()`, `assertNothingFetched()`, `assertPaymentsSubmitted()` and `assertNoPaymentsSubmitted()` record the call without the token.
