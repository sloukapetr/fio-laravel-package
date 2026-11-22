# 004 – Oficiální výpisy: soubor v libovolném formátu, JSON, číslo posledního výpisu

## Cíl
Aplikace stáhne oficiální výpis jako soubor k archivaci (PDF, GPC, CAMT…) nebo jako strukturovaná data a zjistí číslo posledního výpisu.

## Kontext
- Výtah `.ai/specs/fio/README.md`: `by-id`, `lastStatement`, formáty výpisů, sekce „Ověřeno na reálných odpovědích“ (které přípony fungují, tvar `lastStatement`).
- Parsování GPC, CAMT a MT940 sem nepatří (`sloukapetr/bank-statements-laravel-package`). Strukturovaný výpis se bere z JSON, který má `info.openingBalance`, `closingBalance`, `yearList`, `idList`.

## Kroky
1. `src/Enums/StatementFormat.php` – jen přípony, které úkol 001 ověřil (předpoklad: `json`, `xml`, `csv`, `gpc`, `html`, `ofx`, `pdf`, `sta`, `cba_xml`, `sba_xml`); metody `extension()`, `mimeType()`, `fileExtension()` (např. `cba_xml` → `.xml`, `sta` → `.sta`).
2. `src/Data/FioFile.php` (`content`, `format`, `filename` ve tvaru `fio-{rok}-{číslo}.{přípona}`, `mimeType`), `FioStatementRef` (`year`, `number`).
3. `src/Services/StatementService.php`:
   - `get(int $year, int $number, StatementFormat $format): FioFile`,
   - `json(int $year, int $number): FioTransactionList`,
   - `lastNumber(): ?FioStatementRef` – podle ověřeného tvaru odpovědi; když výpis zatím není, `null`.
4. `FioClient::statements(): StatementService`, `@method` na facade.
5. `FioTransactionList::toStatement(): Statement` (jádro): číslo `"{rok}/{číslo}"`, období z `dateStart`/`dateEnd`, zůstatky z `info`, `creditsMinor`/`debitsMinor` jako součty pohybů, `format = 'fio-json'`. Jen pro odpověď z `by-id` (`yearList` a `idList` vyplněné), jinak `LogicException`.
6. README: sekce „Statements“.

## Nedělat
- Parsování GPC/CAMT/STA. Ukládání souborů (to dělá aplikace na R2).

## Hotovo když (`composer test`)
- `get(2026, 10, StatementFormat::Pdf)` volá `by-id/{token}/2026/10/transactions.pdf` a vrací binární obsah beze změny (test porovná bajty fixture).
- `json()` + `toStatement()` z fixture: `isBalanced()` true, počet pohybů sedí.
- `lastNumber()` z fixture vrátí rok a číslo; prázdná odpověď → `null`.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.
