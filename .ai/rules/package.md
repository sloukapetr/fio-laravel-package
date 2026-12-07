# Pravidla pro vývoj balíčku fio-laravel-package

Balíček: `sloukapetr/fio-laravel-package`, namespace `SloukaPetr\Fio`. Laravel balíček pro **celé** Fio API bankovnictví: pohyby za období, oficiální výpisy, číslo posledního výpisu, zarážka „od posledního stažení“, import platebních příkazů k autorizaci a karetní transakce obchodníka. Zároveň ovladač `fio` pro `sloukapetr/bank-core-laravel-package`.

Rozhodnutí Petra (22. 11. 2026): balíček umí všechno, co API dovolí. Kdo smí co použít (např. zda zákazník smí zadávat platby), řeší aplikace – balíček žádná oprávnění neřeší.

Podpora: PHP `^8.3`, Laravel 13 (`illuminate/*: ^13.0`, `orchestra/testbench: ^11.0`), `sloukapetr/bank-core-laravel-package: ^1.0`. CI na PHP 8.3 a 8.5. Vydané verze: zatím žádná. Dodržuj SemVer.

Dokumentace: `.ai/specs/fio/API_Bankovnictvi.pdf` (verze 1.9, 16. 10. 2025) a výtah `.ai/specs/fio/README.md`. Jiný zdroj pravdy o API není. Co v PDF není (ve výtahu „OVĚŘIT“), nevymýšlej: ber tvar z reálných odpovědí v `.ai/samples/` (mimo git), a když tam nejsou, napiš otázku.

## Fio API v kostce
- Server `https://fioapi.fio.cz/v1/rest/`. Token (64 znaků) je **v cestě URL**: `/periods/{token}/{od}/{do}/transactions.json`.
- Jeden token = jeden účet. Token jde použít 5 minut po autorizaci, platí max. 180 dní (s automatickým prodlužováním při přihlášení do bankovnictví).
- **Limit: 1 dotaz na token za 30 s** (čtení i zápis, včetně importu příkazů), jinak 409. Max. 50 000 pohybů na dotaz (413). Data starší 90 dní jen se silnou autorizací (422). Neplatný nebo neaktivní token = **500**.
- JSON: `accountStatement.info` + `accountStatement.transactionList.transaction[]`, sloupce `columnN` = `{value, name, id}`, prázdný sloupec `null`. Mapování sloupců je ve výtahu.

## Struktura (drž se jí)
- `src/FioManager.php` – vytváří klienty: `withToken(string $token): FioClient` (token z configu jen jako výchozí pro testy a `fio:check`).
- `src/FioClient.php` – **jediná transportní vrstva**. Každé HTTP volání jde přes `request()`, které: použije `TokenThrottle` z jádra (klíč = otisk tokenu, interval z configu), pošle GET, přeloží chyby na výjimky. Nevytvářej paralelního klienta.
- `src/Services/` – `TransactionService` (`between()`, `sinceLast()`, `setLastId()`, `setLastDate()`), `StatementService` (`get()`, `json()`, `lastNumber()`), `PaymentService` (`submit()`, `uploadFile()`), `MerchantService` (`between()`). Jen skládají cesty a mapují DTO.
- `src/Payments/` – `FioXmlBuilder` (Fio XML podle `importIB.xsd`), `ImportResponseParser` (odpověď podle `responseImportIB.xsd`), validace polí podle tabulky ve výtahu.
- `src/Data/` – `FioAccountInfo`, `FioTransactionData`, `FioTransactionList`, `FioFile`, `FioStatementRef` (`readonly`, `fromArray()`).
- `src/Enums/` – `StatementFormat` (přípony v URL), `TransactionFormat`.
- `src/Support/` – `FioAmount` (JSON číslo → haléře), `FioDate` (datum z JSON → `CarbonImmutable`).
- `src/Exceptions/` – vlastní výjimky dědí z výjimek jádra (`BankException` a potomci), aby je aplikace chytala jednotně.
- `src/Bank/FioDriver.php` – ovladač pro jádro (`TransactionSource`, `StatementSource`, `BalanceSource`, `PaymentSubmitter`).
- `src/Fakes/` – `Fio::fake()`.
- `src/Console/` – `fio:check`.
- `tests/` – kontrakt chování (PHPUnit + Orchestra Testbench), fixtures v `tests/fixtures/`.

## Veřejné API a kompatibilita
- Veřejné API = facade `Fio`, veřejné metody `FioManager`, `FioClient` a služeb, DTO, enumy, výjimky, config klíče, ovladač `fio`.
- Každá nová veřejná metoda: `@method` na facade, odkaz na kapitolu dokumentace v PHPDoc, test, README, `CHANGELOG.md` (Unreleased).
- `declare(strict_types=1);`, `final` třídy, `readonly` DTO.

## Peníze a data
- Částky pro výpočty vždy `int` v haléřích **se znaménkem** (`amountMinor`, výdaj záporný).
- Fio posílá částky jako JSON čísla. Převod jen přes `FioAmount::toMinor(int|float|string $value)`: `number_format($value, 2, '.', '')` → `MinorAmount::fromDecimal()` z jádra; když se zaokrouhlená hodnota liší od původní o víc než 0,000001, je částka neplatná (řádek se přeskočí). Nikdy `(int) ($value * 100)`.
- Datum přes `FioDate::parse()`: řetězec `Y-m-dO` (`2021-02-13+0100`) i číslo v ms. Výsledek `CarbonImmutable` jen s datem v `Europe/Prague`.
- `externalId` = `column22` jako string. `column17` (ID pokynu) se může opakovat, jako ID se nepoužívá.
- DTO pohybu nese `raw` (původní sloupce), aby aplikace mohla uložit celou odpověď.

## Bezpečnost
- Token nesmí být v logu, zprávě výjimky, `payload` výjimky, DTO, `__debugInfo`, ani v textu z `Http` výjimek. Laravel/Guzzle dávají URL do zprávy `ConnectionException` a `RequestException` → vždy je chyť a vyhoď vlastní výjimku se **zamaskovanou cestou** (`/periods/***/2026-11-01/2026-11-20/transactions.json`).
- Nevolej `->throw()` bez zachycení. Nepoužívej `Http::dd()` ani `dump()` v kódu.
- Klíč zámku a cache je jen `sha256` tokenu.
- README upozorní aplikaci, že Laravel HTTP události (`RequestSending`, `ResponseReceived`) a nástroje jako Telescope nebo Sentry vidí celou URL včetně tokenu – musí ji skrýt nebo filtrovat.

## Co balíček nedělá
- Žádné migrace, modely, UI, plánování ani párování plateb.
- Žádné odkazy na konkrétní aplikaci (it-elektro, ŘídímTo).
- Neparsuje GPC, CAMT ani MT940 (to je `sloukapetr/bank-statements-laravel-package`). Oficiální výpis pro jádro skládá z JSON (`by-id/…/transactions.json`), ostatní formáty vrací jako soubor.

## Testy
- Po každé změně `composer test` a `vendor/bin/pint --test`. Všechny testy musí projít.
- HTTP vždy přes `Http::fake()`, nikdy skutečné volání Fio API. Čekání throttlu přes `Sleep::fake()`.
- Testy `test_…` ve třídách (PHPUnit styl jako moneta a comgate).
- Fixtures odvozuj z reálných odpovědí v `.ai/samples/` (mimo git), anonymizované ulož do `tests/fixtures/`. Do gitu nikdy nesmí jít skutečné číslo účtu, jméno, zpráva ani token.
- **Dokud reálné vzorky nejsou** (Petr nemá účet u Fio): fixture sestav podle příkladu v PDF, na první řádek (nebo do sousedního `*.source.md`) napiš kapitolu, ze které vychází, a místo zapiš do sekce „Neověřeno“ ve výtahu. Kde dokumentace připouští dva tvary, testuj oba. Vlastní účet `2000000018/2010`, protiúčet `1000000005/0100`, token v testech `str_repeat('a', 64)`.

## Vydání
- Postup v `RELEASE_CHECKLIST.md`, release notes do `RELEASE_NOTES_vX.Y.Z.md`.
- `composer validate --strict` musí projít.
- Necommituj a netaguj. To dělá Petr.
