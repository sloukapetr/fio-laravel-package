# 002 – Klient, chyby (404/409/413/422/500), limit přes `TokenThrottle`, maskování tokenu

Stav: blocked (čeká na vydání `sloukapetr/bank-core-laravel-package` 1.0.0)

## Cíl
Jedna transportní vrstva, která nikdy nepošle dva dotazy na stejný token do 30 s, přeloží chyby Fio na výjimky jádra a nikdy neprozradí token.

## Kontext
- Výtah `.ai/specs/fio/README.md`, kap. „Limity a chyby“ (tabulka mapování je závazná).
- Jádro: `SloukaPetr\Bank\Throttle\TokenThrottle`, `Data\Credentials`, výjimky `AuthenticationFailed`, `RateLimited`, `BankUnavailable`, `RequestRejected`. Přesné signatury ber z vydaného `bank-core-laravel-package`.
- Token je v cestě URL. Laravel HTTP klient i Guzzle dávají URL do zpráv výjimek (`ConnectionException`, `RequestException`).

## Kroky
1. `composer.json`: `sloukapetr/bank-core-laravel-package: ^1.0`.
2. `src/FioManager.php`: `withToken(string $token): FioClient` (validace: přesně 64 znaků bez mezer, jinak `InvalidArgumentException` **bez tokenu ve zprávě**), `client(): FioClient` (token z configu, jinak výjimka). Singleton v provideru, facade `Fio` s `@method`.
3. `src/FioClient.php`:
   - token drží v `Credentials` z jádra, `__debugInfo()` bez tokenu,
   - `request(string $pathTemplate, array $params = []): Response` – `pathTemplate` s `{token}`, např. `periods/{token}/{from}/{to}/transactions.json`; maskovaná cesta pro chyby = šablona s `***`,
   - `upload(string $type, string $filename, string $content, ?string $lng = 'cs'): Response` – `POST import/`, `multipart/form-data` s poli `token`, `type`, `lng` a souborem `file` (kap. 6); stejný throttle a stejné mapování chyb; obsah těla se nikdy neloguje,
   - volání uvnitř `TokenThrottle::for($credentials->fingerprint(), config('fio.throttle.interval'))->run(...)`,
   - timeouty z configu, žádné automatické opakování (opakování řeší aplikace podle výjimky),
   - mapování odpovědí podle tabulky ve výtahu; po 409 navíc `penalize(30)`,
   - `ConnectionException` a ostatní → `BankUnavailable` se zamaskovanou cestou; původní výjimku **nepředávej** jako `previous` (její zpráva obsahuje URL).
4. Vlastní výjimky jen tam, kde přidávají informaci: `FioException` (rozhraní/marker), jinak používej výjimky jádra.
5. README: sekce „Rate limit“ a „Security“ (token v URL, HTTP události, Telescope/Sentry).

## Nedělat
- DTO a služby (003, 004).
- Retry, fronty.

## Hotovo když (`composer test`, `Http::fake()`, `Sleep::fake()`)
- `upload()` posílá multipart s poli `token`, `type`, `file` (s názvem souboru) a `lng` (`Http::assertSent()`), stejný throttle jako čtení.
- 404 → `RequestRejected('bad_request')`, 409 → `RateLimited` (30 s) a další volání čeká 30 s, 413 → `RequestRejected('too_many_items')`, 422 → `RequestRejected('history_requires_strong_auth')`, 500 → `AuthenticationFailed`, 503 a timeout → `BankUnavailable`.
- Dvě volání za sebou se stejným tokenem: druhé čeká 30 s; s jiným tokenem nečeká.
- **Žádný test nenajde token** ve zprávě výjimky, `getPrevious()` řetězci, `__debugInfo()`, `json_encode()` klienta ani v logu (`Log::spy()`). Test pro každou výjimku.
- `withToken('kratky')` → výjimka bez tokenu ve zprávě.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.
