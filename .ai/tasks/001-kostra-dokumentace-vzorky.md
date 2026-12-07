# 001 – Kostra repa, dokumentace v `.ai/specs/fio/`, vzorové odpovědi

## Cíl
Repo má oficiální dokumentaci Fio API, reálné vzorové odpovědi (mimo git) a funkční kostru Laravel 13 balíčku.

## Kontext
- Repo je nové (`C:\Users\slouka\fio-laravel-package`, větev `main`). Už v něm je `.ai/` (pravidla, výtah dokumentace, úkoly), `.cursor/rules/package.mdc`, `AGENTS.md`, `CHANGELOG.md`, `RELEASE_CHECKLIST.md`, CI, `.gitignore`, `.gitattributes`. Neměň je.
- Vzor: `C:\Users\slouka\moneta-laravel-package` (composer, `phpunit.xml`, `LICENSE`, config, provider, facade).
- `sloukapetr/bank-core-laravel-package` ještě nemusí být vydaný. V tomto úkolu na něm nic nestav; do `require` ho přidej, až bude na Packagistu (úkol 002).
- Výtah `.ai/specs/fio/README.md` uvádí body **OVĚŘIT** (přípony formátů, formát data v JSON, odpověď `lastStatement`). Ověří je vzorové odpovědi z ručních kroků.

## Kroky
1. Zkontroluj, že `.ai/specs/fio/API_Bankovnictvi.pdf` existuje (ruční krok 1). Když chybí, zastav se a napiš to do shrnutí.
2. `composer.json`:
   - `name: sloukapetr/fio-laravel-package`, popis „Laravel package for the Fio banka API (transactions, official statements) and the fio driver for sloukapetr/bank-core-laravel-package.“, `license: MIT`, `keywords` (laravel, fio, fio-banka, banking, transactions, statements, bank-core-laravel-package), `homepage` a `support` na GitHub
   - `require`: `php: ^8.3`, `illuminate/support: ^13.0`, `illuminate/http: ^13.0`, `illuminate/console: ^13.0`
   - `require-dev`: `orchestra/testbench: ^11.0`, `laravel/pint: ^1.0`
   - autoload `SloukaPetr\\Fio\\` → `src/`, testy `SloukaPetr\\Fio\\Tests\\`
   - `extra.laravel`: provider `SloukaPetr\\Fio\\FioServiceProvider`, alias `Fio` → `SloukaPetr\\Fio\\Facades\\Fio`
   - `scripts`: `test`, `lint` jako v jádru; `minimum-stability: stable`, `prefer-stable: true`
3. `config/fio.php`:
   ```php
   return [
       'base_url' => env('FIO_BASE_URL', 'https://fioapi.fio.cz/v1/rest'),
       'token' => env('FIO_TOKEN'),          // jen pro fio:check a lokální testy; aplikace předává token přes withToken()
       'timeout' => 30,
       'connect_timeout' => 10,
       'throttle' => ['interval' => 30, 'max_wait' => 35],
       'initial_days' => 30,                 // první stažení ovladače bez kurzoru
       'overlap_days' => 3,                  // překryv při dalším stažení
   ];
   ```
4. Prázdný `FioServiceProvider` (config, publish tag `fio-config`), `Facades/Fio` (zatím bez metod), `phpunit.xml`, `pint.json`, `LICENSE`, `tests/TestCase.php`, test načtení configu.
5. **Jen když existuje `.ai/samples/`** (ruční krok 2 je volitelný – Petr zatím nemá účet u Fio): projdi vzorové odpovědi a doplň do `.ai/specs/fio/README.md` sekci „Ověřeno na reálných odpovědích (datum)“:
   - které přípony fungují (soubor existuje a není chybová stránka),
   - přesný tvar `column0`, `dateStart`, `dateEnd` (řetězec, nebo ms),
   - tvar odpovědi `lastStatement`,
   - typy hodnot ve sloupcích (`column22` číslo nebo řetězec, `column3` s nulami na začátku…),
   - text těla u chybového tokenu (500).
   Do výtahu nepiš žádná skutečná čísla účtů, jména ani částky. Ověřené řádky smaž ze sekce „Neověřeno“.
   Bez vzorků: projdi v PDF příklady odpovědí (kap. 5.3, 6, 8) a doplň do sekce „Neověřeno“ ve výtahu, co z nich plyne a co zůstává otevřené.
6. `README.md` (krátký, anglicky): k čemu balíček je, instalace, odkaz na dokumentaci Fio, varování o tokenu v URL.

## Nedělat
- Žádný HTTP klient ani DTO (úkoly 002–004).
- Necommitovat nic z `.ai/samples/` (je v `.gitignore`, ověř `git status`).

## Hotovo když
- `composer validate --strict`, `composer test` a `vendor/bin/pint --test` projdou.
- `git status` neukazuje nic z `.ai/samples/`.
- Body OVĚŘIT jsou buď potvrzené vzorky, nebo zapsané v sekci „Neověřeno“ ve výtahu.

## Ruční kroky pro Petra
1. **Dokumentace** (PowerShell):
   ```powershell
   cd C:\Users\slouka\fio-laravel-package
   New-Item -ItemType Directory -Force .ai\specs\fio | Out-Null
   Invoke-WebRequest https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf -OutFile .ai\specs\fio\API_Bankovnictvi.pdf
   Invoke-WebRequest https://www.fio.cz/docs/cz/struktura-abo.pdf -OutFile .ai\specs\fio\struktura-abo-import.pdf
   ```
   (`struktura-abo.pdf` popisuje vstupní ABO soubor pro import plateb.) Do `.ai\specs\fio\xsd\` ulož i `importIB.xsd` a `responseImportIB.xsd` – odkazy jsou v PDF v kapitole 6 (import platebních příkazů).
2. **Vzorové odpovědi (volitelné – až bude k dispozici token Fio, vlastní nebo od zákazníka).** Ve Fio internetbankingu vytvoř token „Pouze sledovat účet“ (Nastavení → API), počkej 5 minut. Pak (skript čeká 31 s mezi dotazy; token se nikam neukládá):
   ```powershell
   $sec = Read-Host "Fio token (jen ke čtení)" -AsSecureString
   $t = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec))
   $y = Read-Host "Rok posledního oficiálního výpisu (např. 2026)"
   $n = Read-Host "Číslo toho výpisu (např. 10)"
   $base = "https://fioapi.fio.cz/v1/rest"
   $out = "C:\Users\slouka\fio-laravel-package\.ai\samples"
   New-Item -ItemType Directory -Force $out | Out-Null
   $to = Get-Date -Format yyyy-MM-dd
   $from = (Get-Date).AddDays(-30).ToString("yyyy-MM-dd")
   function Get-Fio([string]$path, [string]$file) {
     try { Invoke-WebRequest "$base/$path" -OutFile "$out\$file" -UseBasicParsing; Write-Host "OK   $file" }
     catch { Write-Host "CHYBA $file HTTP $($_.Exception.Response.StatusCode.value__)" }
     Start-Sleep -Seconds 31
   }
   Get-Fio "periods/$t/$from/$to/transactions.json" "periods.json"
   Get-Fio "lastStatement/$t/statement" "lastStatement.txt"
   foreach ($f in "json","gpc","sta","cba_xml","sba_xml","xml","csv","pdf") {
     Get-Fio "by-id/$t/$y/$n/transactions.$f" "by-id-$y-$n.$f"
   }
   Get-Fio "periods/$('x' * 64)/$to/$to/transactions.json" "error-invalid-token.txt"
   # jen pokud máš na účtu platební terminál nebo bránu Fio:
   Get-Fio "merchant/$t/$from/$to/transactions.xml" "merchant.xml"
   Get-Fio "merchant/$t/$from/$to/transactions.csv" "merchant.csv"
   Remove-Variable t, sec
   ```
   Celé to trvá asi 7 minut. Vypiš mi, které řádky skončily CHYBA. Výpis vyber takový, kde je příchozí i odchozí platba, ideálně i poplatek nebo platba kartou.
3. Na GitHubu založ prázdné repo `sloukapetr/fio-laravel-package` a nastav `origin`.

## Po dokončení
Stav do `.ai/tasks/README.md`, shrnutí (vč. výsledku kroku 5), necommitovat.
