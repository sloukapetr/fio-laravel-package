# 003 – Pohyby: období, od posledního stažení, zarážky, DTO a mapování sloupců

## Cíl
Aplikace stáhne pohyby za období nebo od poslední zarážky a dostane typovaná DTO s částkami v haléřích.

## Kontext
- Výtah `.ai/specs/fio/README.md`: tabulka čtecích URL, „Odpověď JSON“, tabulka sloupců, sekce „Ověřeno na reálných odpovědích“ (z úkolu 001).
- Vzorky v `.ai/samples/periods.json` a `by-id-*.json` (mimo git), **pokud existují**; jinak fixtures sestav podle příkladů JSON v PDF (kap. 5.3.1) podle pravidla v `.ai/rules/package.md`. Fixtures ulož do `tests/fixtures/` (účet `2000000018/2010`, protiúčty `1000000005/0100` atd., jména „Firma A s.r.o.“, zprávy „Platba 1“…, částky můžeš ponechat, ale zachovej různé tvary: celé číslo, desetinné, záporné, malé `0.02`).
- Zarážka `last`: Fio ji posune při každé neprázdné odpovědi.

## Kroky
1. `src/Support/FioAmount.php` a `FioDate.php` podle `.ai/rules/package.md` („Peníze a data“).
2. `src/Data/FioAccountInfo.php` (`accountId`, `bankId`, `currency`, `iban`, `bic`, `openingBalanceMinor`, `closingBalanceMinor`, `dateStart`, `dateEnd`, `yearList`, `idList`, `idFrom`, `idTo`, `idLastDownload`) a `toAccountRef(): AccountRef` z jádra.
3. `src/Data/FioTransactionData.php`:
   - vlastnosti podle tabulky sloupců: `id` (22), `date` (0), `amountMinor` (1), `currency` (14), `counterAccount` (2), `counterBankCode` (3), `counterBankName` (12), `counterName` (10), `constantSymbol` (4), `variableSymbol` (5), `specificSymbol` (6), `userIdentification` (7), `type` (8), `executedBy` (9), `specification` (18), `message` (16), `comment` (25), `bic` (26), `orderId` (17), `payerReference` (27), `raw`, `amountInvalid` (bool),
   - symboly přes `Symbols::normalize()` z jádra,
   - `toTransaction(): Transaction` (jádro): `externalId` = `id`, `bookedOn` = `date`, `valueOn` = null, `direction` podle znaménka, status `Booked`, `isReversal` false (Fio storno posílá jako protipohyb – **ověř ve vzorcích** typ operace „Storno“ a napiš do shrnutí), protiúčet: když `counterAccount` obsahuje IBAN, dej ho do `counterIban`, `message` = zpráva pro příjemce, jinak uživatelská identifikace.
4. `src/Data/FioTransactionList.php`: `info`, `transactions` (list), `skipped` (řádky s neplatnou částkou nebo datem, s důvodem).
5. `src/Services/TransactionService.php`:
   - `between(CarbonInterface $from, CarbonInterface $to): FioTransactionList` → `periods/{token}/{from}/{to}/transactions.json`,
   - `sinceLast(): FioTransactionList` → `last/{token}/transactions.json`,
   - `setLastId(string $id): void`, `setLastDate(CarbonInterface $date): void`,
   - `between()` s `from > to` → `InvalidArgumentException` bez volání API.
6. `FioClient::transactions(): TransactionService`, `@method` na facade.
7. README: sekce „Transactions“ (příklad, varování, že `sinceLast()` posouvá zarážku na straně banky).

## Nedělat
- Výpisy (004), ovladač pro jádro (005), platby (006), karetní transakce (007).

## Hotovo když (`composer test`)
- Fixture `periods.json` se namapuje: počet pohybů, `id` jako string, příjem kladný a výdaj záporný v haléřích, `0.02` → 2, symboly bez nul, datum v `Europe/Prague`.
- Datum ve tvaru `2021-02-13+0100` i jako číslo v ms dává stejný den.
- Částka `12.345` → řádek ve `skipped`, ostatní projdou.
- Prázdná odpověď (`transaction: []` i `transactionList: null`, pokud to vzorky ukážou) → prázdný seznam, `info` vyplněné.
- `toTransaction()` dává platný `Transaction` jádra (směr sedí se znaménkem).
- URL v `Http::assertSent()`: přesně `https://fioapi.fio.cz/v1/rest/periods/{token}/2026-11-01/2026-11-20/transactions.json`, `set-last-id/{token}/123/`, `set-last-date/{token}/2026-11-01/`.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.
