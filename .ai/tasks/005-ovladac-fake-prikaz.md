# 005 – Ovladač `fio` pro `bank-core-laravel-package` (pohyby, výpisy, zůstatek), `Fio::fake()`, příkaz `fio:check`

## Cíl
Aplikace pracuje s Fio stejně jako s ostatními bankami (`Bank::source('fio')`, `Bank::statements('fio')`, `Bank::balances('fio')`), testuje bez sítě a umí rychle ověřit token z konzole. Platby přidá úkol 006.

## Kontext
- Jádro: `BankDriver`, `TransactionSource`, `StatementSource`, `BalanceSource`, `Capability`, `Support\Capabilities::fromInterfaces()`, `AccountRef` (token v `credentials['token']`), `Cursor` (klíč `from` = datum `Y-m-d`), `TransactionBatch`, `Balance`, `Bank::extend()`.
- **Proč ne zarážka `last`:** Fio ji posune při každé neprázdné odpovědi. Když aplikace odpověď nestihne uložit (pád jobu, timeout), pohyby by se už znovu nestáhly. Navíc stejný token může používat jiný program. Ovladač proto používá `periods` a vlastní kurzor s překryvem; duplicity řeší otisk v jádře (`externalId` = ID pohybu).
- Fio pohyby jsou vždy zaúčtované (žádné čekající).
- Data starší 90 dní vrací 422 bez silné autorizace.
- Vzor fake: `MonetaFake` v `C:\Users\slouka\moneta-laravel-package\src\Fakes` (dědí z manageru, přepisuje transport, builder, aserce).

## Kroky
1. `src/Bank/FioDriver.php` (implementuje `TransactionSource`, `StatementSource`, `BalanceSource`; úkol 006 přidá `PaymentSubmitter`; `capabilities()` přes `Capabilities::fromInterfaces($this)`):
   - `name()` = `fio`,
   - token z `$account->credentials->require('token')`,
   - `fetch(AccountRef, ?Cursor)`:
     - `from` = `cursor.from`, jinak dnes − `config('fio.initial_days')`; když je starší než dnes − 89 dní, posune se na dnes − 89 a do `skipped` se nic nedává, ale kurzor nese `clamped_from` (aplikace může upozornit),
     - jeden dotaz `between(from, dnes)`,
     - pohyby → `toTransaction()`, neplatné řádky → `SkippedTransaction`,
     - kontrola účtu: `info.accountId/bankId` musí odpovídat `AccountRef` (`sameAccountAs()`), jinak `AuthenticationFailed` se zprávou „token patří jinému účtu“,
     - nový kurzor `from` = max(`from`, dnes − `overlap_days`) — tj. příště se stahuje jen pár dní zpět,
   - `verify(AccountRef)`: `between(dnes, dnes)` a vrátí `info->toAccountRef()` s původními credentials,
   - `balance(AccountRef)`: `between(dnes, dnes)` → `Balance` z `info.closingBalance` (`bookedMinor`), `availableMinor = null`, `at` = `dateEnd`; kontrola účtu jako u `fetch()`,
   - `statement(AccountRef, rok, číslo)`: `json()` → `toStatement()`,
   - `lastStatement(AccountRef)`: `lastNumber()`.
2. Registrace v `FioServiceProvider`: `Bank::extend('fio', fn ($app) => new FioDriver($app->make(FioManager::class)))`.
3. `src/Fakes/FioFake.php` + `Fio::fake()`: builder `withAccount(string $accountNumber = '2000000018', string $bankCode = '2010', string $currency = 'CZK')`, `withTransaction(array $overrides = [])`, `incomingPayment(int $amountMinor, ?string $vs = null, array $overrides = [])`, `withStatement(int $year, int $number, array $transactions)`, `failWith(int $status)`; aserce `assertTransactionsFetched(?callable)`, `assertStatementFetched(int $year, int $number)`, `assertNothingFetched()`. Fake musí fungovat i přes `Bank::source('fio')`.
4. `src/Console/FioCheckCommand.php` – `fio:check {--token=}` (jinak `config('fio.token')`): zavolá `verify()`, vypíše číslo účtu, IBAN a měnu, **nikdy token**. Neplatný token → exit 1 s hláškou „Token neexistuje nebo není aktivní (Fio vrací 500). Nový token funguje až 5 minut po autorizaci.“ Registrovat jen v konzoli.
5. README: sekce „Using with bank-core-laravel-package“, „Testing“, „Console“.

## Nedělat
- Platební příkazy (006), karetní transakce (007).
- Ukládání kurzoru (to dělá aplikace).

## Hotovo když (`composer test`)
- `fetch()` bez kurzoru volá `periods` od dnes − 30 dní; s kurzorem od `cursor.from`; nový kurzor je dnes − 3 dny.
- Kurzor starší než 89 dní se posune a nese `clamped_from`.
- Token jiného účtu → `AuthenticationFailed`.
- `verify()` vrátí číslo účtu, kód banky, IBAN a měnu z `info`.
- `balance()` vrátí `closingBalance` v haléřích; `Bank::capabilities()['fio']` = `Transactions`, `Statements`, `Balances`.
- `Fio::fake()->incomingPayment(150000, '2026001')` → `Bank::source('fio')->fetch($ref)` vrátí pohyb s `amountMinor = 150000`, `variableSymbol = '2026001'`, `isIncoming()`.
- `fio:check` s fake: exit 0 a výpis bez tokenu; s `failWith(500)`: exit 1.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Ruční kroky pro Petra
- Po commitu jednou lokálně v it-elektro (nebo v testbench workbench) `php artisan fio:check --token=…` s tvým tokenem jen ke čtení.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.
