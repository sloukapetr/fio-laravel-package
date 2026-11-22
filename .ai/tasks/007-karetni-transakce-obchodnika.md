# 007 – Karetní transakce obchodníka (`merchant`)

## Cíl
Podnikatel s platebním terminálem nebo bránou Fio stáhne karetní transakce za období (`Fio::withToken($t)->merchant()->between($od, $do)`).

## Kontext
- Výtah `.ai/specs/fio/README.md`, sekce „Karetní transakce obchodníka“: `GET /merchant/{token}/{od}/{do}/transactions.{format}`, formáty XML a CSV, struktura **OVĚŘIT** na vzorku (`.ai/samples/merchant.xml`, `merchant.csv` z úkolu 001).
- Jen Fio, do jádra nepatří (žádné rozhraní `bank-core-laravel-package`).

## Kroky
1. Když vzorek `merchant.xml` chybí, udělej jen klienta a DTO podle dokumentace, testy na ručně vytvořené minimální fixture podle příkladu v PDF a do shrnutí napiš, že mapování čeká na vzorek.
2. `src/Data/FioMerchantTransactionData.php` – pole podle vzorku/dokumentace (datum, částka v haléřích, měna, poplatek, číslo terminálu/obchodníka, typ karty, maskované číslo karty, stav…), vše ostatní do `raw`. Plné číslo karty se nikdy neukládá (Fio ho maskuje – ověř ve vzorku).
3. `src/Services/MerchantService.php`: `between(CarbonInterface $from, CarbonInterface $to): list<FioMerchantTransactionData>` (XML), `csv(…): FioFile`.
4. `FioClient::merchant()`, `@method` na facade, fake: `withMerchantTransaction(array $overrides = [])`.
5. README: sekce „Merchant card transactions“.

## Nedělat
- Párování na výplaty (aplikace).

## Hotovo když (`composer test`)
- Fixture se namapuje (počet, částky v haléřích, datum), URL je `merchant/{token}/2026-11-01/2026-11-20/transactions.xml`.
- Chyby mapované stejně jako u ostatních volání.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.
