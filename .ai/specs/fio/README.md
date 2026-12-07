# Fio API bankovnictví – ověřená fakta

Zdroj pravdy: `API_Bankovnictvi.pdf` v této složce (Fio banka, **verze 1.9 z 16. 10. 2025**, staženo z https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf). Tento soubor je jen výtah s odkazy na kapitoly. Když se s PDF liší, platí PDF. Co v PDF není, je označeno **OVĚŘIT** a ověří se reálným dotazem (úkol 001, ruční kroky) – nevymýšlet.

Výtah připravil Claude 20. 11. 2026.

**Stav vzorků (22. 11. 2026):** Petr nemá účet u Fio, reálné odpovědi API zatím nejsou. Balíček se staví **podle dokumentace a jejích příkladů**. Body OVĚŘIT zůstávají otevřené do prvního reálného tokenu (zákazník nebo vlastní účet) a parsery musí snést oba možné tvary, kde to jde (např. datum jako řetězec i jako ms). Seznam neověřených míst vede sekce „Neověřeno“ na konci tohoto souboru.

## Token
- 64znakový token vytváří oprávněná osoba v internetovém bankovnictví: **Nastavení → API** (kap. 2–3). Jeden token = jeden účet.
- Pro čtení stačí typ „Pouze sledovat účet“. Pro zadávání plateb je potřeba typ „Sledování účtu a zadávání platebních a inkasních příkazů“ (kap. 6).
- Token jde použít **až 5 minut po autorizaci**.
- Při zakládání se nastavuje **platnost, nejvýše 180 dní**. Se zapnutým automatickým prodlužováním se platnost při každém přihlášení do internetového nebo mobilního bankovnictví obnoví na 180 dní od přihlášení. API vypršení **nijak nehlásí** předem → aplikace se musí ptát uživatele na datum platnosti.
- Data starší **90 dní** vyžadují silnou autorizaci přístupu k historickým datům (kap. 3.1), jinak HTTP 422.
- Token je **součást URL cesty**, hlavička se nepoužívá. Důsledek: URL se nikdy nesmí dostat do logu, výjimky, Telescope, Sentry ani HTTP událostí.

## Základní URL
- `https://fioapi.fio.cz/v1/rest/` (od verze dokumentace 1.8). Stará `https://www.fio.cz/ib_api/rest/` je zrušená – nepoužívat.

## Čtení (kap. 5)
| Účel | Metoda a cesta (za `https://fioapi.fio.cz/v1/rest`) |
|---|---|
| Pohyby za období | `GET /periods/{token}/{od}/{do}/transactions.{format}` |
| Oficiální výpis podle roku a čísla | `GET /by-id/{token}/{rok}/{číslo}/transactions.{format}` |
| Pohyby od poslední zarážky | `GET /last/{token}/transactions.{format}` |
| Číslo posledního vytvořeného výpisu | `GET /lastStatement/{token}/statement` |
| Nastavení zarážky podle ID pohybu | `GET /set-last-id/{token}/{id}/` |
| Nastavení zarážky podle data | `GET /set-last-date/{token}/{rrrr-mm-dd}/` |
| Karetní transakce obchodníka (POS, brána) | `GET /merchant/{token}/{od}/{do}/transactions.{format}` – **nepoužíváme** |

- Datum v URL: `rrrr-mm-dd`, rok výpisu `rrrr`.
- Zarážka (`last`): nová zarážka se zapíše **při každém dotazu, který vrátí pohyby**. Prázdná odpověď zarážku nemění. Co se stane při chybě nebo když klient odpověď nezpracuje, dokument neříká → zarážka je stav na straně banky, který nemáme pod kontrolou.

### Formáty
- Pohyby: CSV, GPC, HTML, JSON, OFX, Fio XML.
- Výpisy (`by-id`): CSV, GPC, HTML, JSON, OFX, XML (Fio), PDF, MT940 (STA), ČBA XML (camt.053), SBA XML (camt.053). ČBA i SBA XML vycházejí z `camt.053.001.02`.
- Přípony v příkladech dokumentu: `transactions.xml`, `transactions.cba_xml`. Ostatní (`json`, `csv`, `gpc`, `html`, `ofx`, `pdf`, `sta`, `sba_xml`) dokument jako příklad URL neuvádí. **OVĚŘIT** reálným dotazem. Kap. 5.3.1.7 říká, že MT940 se generuje s příponou STA a jen pro výpisy; že `transactions.sta` vrátí soubor, PDF neukazuje. Přípony `json` a `gpc` používají i známé knihovny (h4kuna/fio, fiobank), takže je bereme jako pravděpodobné.

### Odpověď JSON (kap. 5.3.1)
```
accountStatement
├── info { accountId, bankId, currency, iban, bic, openingBalance, closingBalance,
│          dateStart, dateEnd, yearList, idList, idFrom, idTo, idLastDownload }
└── transactionList
    └── transaction: [ { "column22": {"value": 1234567890, "name": "ID pohybu", "id": 22}, ... } ]
```
- Každý sloupec je objekt `{value, name, id}`. Prázdný sloupec je `null` (celý objekt).
- `yearList` a `idList` jsou vyplněné jen u `by-id`, jinak `null`.
- `openingBalance`, `closingBalance` a `column1` jsou **JSON čísla** s desetinnou tečkou (např. `-15.00`). Kladné = příjem, záporné = výdaj.
- Datum (`column0`, `dateStart`, `dateEnd`): tabulka v dokumentu uvádí `rrrr-mm-dd+GMT` (např. `2012-07-27+0200`), některé příklady ukazují číslo v ms. Veřejné knihovny dostávají řetězec `2021-02-13+0100`. **Parser musí umět obojí; ověřit na reálné odpovědi.**

| Sloupec | Název | Význam | Pozn. |
|---|---|---|---|
| column22 | ID pohybu | jedinečné ID pohybu | číslo, → `externalId` jako **string** |
| column0 | Datum | datum pohybu | viz výše |
| column1 | Objem | částka se znaménkem | JSON číslo |
| column14 | Měna | ISO 4217 | |
| column2 | Protiúčet | číslo protiúčtu (může obsahovat předčíslí, u zahraničních IBAN) | |
| column3 | Kód banky | kód banky protiúčtu | 4 znaky |
| column12 | Název banky | | |
| column10 | Název protiúčtu | | |
| column4 | KS | konstantní symbol | |
| column5 | VS | variabilní symbol | |
| column6 | SS | specifický symbol | |
| column7 | Uživatelská identifikace | | |
| column16 | Zpráva pro příjemce | | |
| column8 | Typ | typ operace (např. „Příjem převodem uvnitř banky“) | |
| column9 | Provedl | | |
| column18 | Upřesnění | např. původní částka a měna | |
| column25 | Komentář | | |
| column26 | BIC | BIC banky protiúčtu | |
| column17 | ID pokynu | číslo příkazu, **může se opakovat** | nepoužívat jako ID |
| column27 | Reference plátce | | |

Sloupce 11, 13, 15, 19, 20, 21, 23, 24 dokument nepopisuje → jen do `raw`.

### Číslo posledního výpisu
- `GET /lastStatement/{token}/statement` – tvar odpovědi dokument přesně neuvádí. **OVĚŘIT** (pravděpodobně text `rok,číslo`).

## Limity a chyby (kap. 8)
| Stav | Význam podle dokumentu | Mapování v balíčku |
|---|---|---|
| 404 Not Found | dotaz je špatně zaslán (parametry URL) | `RequestRejected('bad_request')` |
| 409 Conflict | nedodržen interval 30 s – „Konkrétní token lze použít pouze 1x pro čtení nebo zápis během 30 sekund“ | `RateLimited(30)` + `TokenThrottle::penalize(30)` |
| 413 | příliš mnoho položek – **limit 50 000 pohybů** na dotaz | `RequestRejected('too_many_items')` |
| 422 | data starší 90 dní bez silné autorizace | `RequestRejected('history_requires_strong_auth')` |
| 500 Internal Server Error | **token neexistuje nebo není aktivní** | `AuthenticationFailed` |
| chyba SSL (unable to get local issuer certificate) | chybí root/intermediate CA v truststore | `BankUnavailable` |
| timeout, spojení, jiné 5xx | – | `BankUnavailable` |

- 401/403 dokument neuvádí. Kdyby přišly, mapovat na `AuthenticationFailed`.
- Pozor: 500 znamená podle dokumentu neplatný token, ale může to být i skutečná chyba serveru. Aplikace proto vypíná synchronizaci až po opakovaném `AuthenticationFailed`.
- Interval 30 s platí pro **čtení i zápis** na stejném tokenu, bez ohledu na formát.

## Zápis: import platebních příkazů (kap. 6)
- `POST https://fioapi.fio.cz/v1/rest/import/`, `multipart/form-data`. Pole: `token` (M), `type` (M: `abo`, `xml`, `pain001_xml`, `pain008_xml`), `file` (M, s původním názvem souboru v `content-disposition`), `lng` (O: `cs`, `sk`, `en` – jazyk hlášek v odpovědi). **Token tu je v těle, ne v URL.**
- Token musí být typu **„Sledování účtu a zadávání platebních a inkasních příkazů“**. Token „Pouze sledovat účet“ slouží jen k exportu dat. API typ tokenu předem neprozradí.
- Příkazy se **neprovedou hned**: sdruží se do dávky, kterou musí dodatečně autorizovat oprávněná osoba v bankovnictví (SMS, podpis Fio). Bez autorizace se nezpracují.
- Limit souboru **2 MB**. Limit počtu příkazů kap. 6 neuvádí. Interval 30 s na token platí i pro zápis.
- Typy souborů:
  - `abo` – jen CZK do českých bank, jiné měny jen v rámci Fio (2010),
  - `xml` (Fio XML, schéma `importIB.xsd`) – tuzemské, europlatby a zahraniční; víc typů v jednom souboru jen v pořadí **tuzemské → europlatby → zahraniční**, jinak se soubor odmítne,
  - `pain001_xml` – SEPA převody jen v EUR (verze `001.001.03` nebo `001.001.09`),
  - `pain008_xml` – SEPA inkasa (verze `001.001.02`).
- Balíček posílá **Fio XML** (umí všechny tři typy). ABO a pain.001/008 jen jako „surový“ upload (`Fio::payments()->uploadFile()`).

### Fio XML – povinná pole
| Typ | Povinná | Volitelná |
|---|---|---|
| `DomesticTransaction` (tuzemská) | `accountFrom` (16n), `currency` (3!x), `amount` (18d), `accountTo` (6n–10n), `bankCode` (4!n), `date` (RRRR-MM-DD) | `ks`, `vs`, `ss`, `messageForRecipient`, `comment`, `paymentReason`, `paymentType` (431001 standardní, 431005 prioritní, 431022 inkaso) |
| `T2Transaction` (europlatba) | `accountFrom`, `currency` (EUR), `amount`, `accountTo` (IBAN, 34x), `date`, `benefName` (35e) | `bic`, `benefStreet`, `benefCity`, `benefCountry`, `remittanceInfo1–3`, `ks`, `vs`, `ss`, `comment`, `paymentType` (431008 standardní, 431009 prioritní, 431018 okamžitá); `paymentReason` jen u účtů pobočky zahraniční banky v SR nad 50 000 EUR |
| `ForeignTransaction` (zahraniční) | `accountFrom`, `currency`, `amount`, `accountTo` (34x), `bic` (11!x), `date`, `benefName`, `benefStreet`, `benefCity`, `benefCountry`, `remittanceInfo1`, `detailsOfCharges` (470501 OUR, 470502 BEN, 470503 SHA), `paymentReason` (3!n) | `comment`, `remittanceInfo2–4` |

Pořadí elementů je v `importIB.xsd`, délky typů v `fio_xml_type.xsd` (obojí staženo 22. 11. 2026 do `.ai/specs/fio/xsd/`, adresy z kap. 6). `ks` max. 4, `vs` a `ss` max. 10, `messageForRecipient` a `comment` max. 140, `benefName` (`string_50_type`) max. 50, `remittanceInfo` max. 35. PDF u `accountFrom` uvádí `16n` (příklad má 7 číslic), XSD typ `account_fio_type` je 1–10 číslic.

### Odpověď importu
- Vždy XML podle `responseImportIB.xsd` (staženo do `.ai/specs/fio/xsd/`): kořen `responseImport`. V `result` je `errorCode`, `idInstruction` (0..n, číslo dávky), `status` (`ok`, `error`, `warning`, `fatal`), `message` (0..n) a volitelně `sums/sum` (`sumCredit`, `sumDebet`, atribut `id`). Hlášky k jednotlivým příkazům jsou `ordersDetails/detail` (atribut `id`) → `messages/message` (text, atributy `status` a `errorCode`). Živá odpověď importu pořád **OVĚŘIT** — schéma není ukázka z banky.
- `errorCode`: `0` přijato, `1` chyby při kontrole příkazů, `2` varování (chybně vyplněné hodnoty), `11` syntaktická chyba, `12` prázdný import, `13` soubor nad 2 MB, `14` prázdný soubor.
- `status`: `error` = hrubá chyba, dávka se nepřijme; `warning` = něco nesouhlasí (např. měna platby a účtu), příkazy **jsou přijaty**; `fatal` = chyba banky, vše odmítnuto.
- Mapování na jádro: `0`/`ok` → `PaymentStatus::AwaitingAuthorization`; `2`/`warning` → `AcceptedWithWarnings` (také čeká na autorizaci); ostatní → `PaymentRejected` s hláškami. `bankReference` = `idInstruction`.
- Stav dávky po odeslání (autorizována, provedena) API nevrací → ovladač **neumí** `PaymentStatus`; provedení aplikace pozná z pohybů na účtu.

## Karetní transakce obchodníka (kap. 5.3.2)
- `GET /merchant/{token}/{od}/{do}/transactions.{format}` – pro podnikatelské účty s platebním terminálem nebo platební bránou Fio. Formáty **XML a CSV** (příklad v dokumentaci jen XML). Struktura XML: **OVĚŘIT** na reálné odpovědi (potřebuje účet s terminálem).
- Jen Fio → zůstává v API balíčku (`Fio::merchant()`), do jádra nepatří.

## Co ovladač `fio` pro jádro (ne)používá
- Synchronizace jde přes `periods` a vlastní kurzor, ne přes zarážku `last` (ta se posune na straně banky i při chybě aplikace). Metody klienta pro `last`, `set-last-id`, `set-last-date` ale existují.
- Schopnosti ovladače: `Transactions`, `Statements`, `Balances` (z `info.closingBalance` dotazu za dnešek), `Payments`. Ne: `Accounts` (token = jeden účet), `PaymentStatus` (API ho nemá).

## Související dokumenty
- `struktura-abo.pdf` (https://www.fio.cz/docs/cz/struktura-abo.pdf) popisuje **jen vstupní** ABO soubor pro zadávání plateb, ne výpisy. Struktura GPC výpisu (věty 074/075) je v `API_Bankovnictvi.pdf`, kap. 5.3.1.3; MT940 v 5.3.1.7; ČBA/SBA XML v 5.3.1.8–9.
- XSD: dokument je od verze 1.7.1 neodkazuje jako funkční (pro JSON nejsou potřeba).

## Ověřeno na reálných odpovědích (22. 11. 2026)

Složka `.ai/samples/` v repu není. Živé API se nevolalo, takže žádný bod níže není potvrzený z účtu.

Z PDF 1.9, ne z banky:

- Příklady JSON v kap. 5.3.1.6 mají `dateStart`, `dateEnd` a `column0.value` jako číslo v milisekundách. Tabulka atributů ve stejné kapitole uvádí řetězec `rrrr-mm-dd+GMT`.
- Ve stejném příkladu jsou `column22`, `column1` a `column17` JSON čísla, `column3` je řetězec (v příkladu bez vodicí nuly), `column4` je řetězec s vodicí nulou. Prázdný sloupec je `null`.
- `GET /lastStatement/{token}/statement` má v PDF jen URL, ne tělo odpovědi.
- Kap. 8 u HTTP 500 popisuje význam (token neexistuje nebo není aktivní). Text těla neuvádí.

Pořád **OVĚŘIT** na živé odpovědi (ruční krok 2): které přípony vrací soubor a ne chybovou stránku, přesný tvar data, tělo `lastStatement`, typ `column22` a vodicí nuly u `column3`, text těla při neplatném tokenu (500). Do tohoto výtahu nepatří čísla účtů, jména ani částky.

## Neověřeno (maže se po ověření na reálném tokenu)
| Místo | Co předpokládáme | Zdroj předpokladu | Ověřit jak |
|---|---|---|---|
| Přípony `json`, `gpc`, `sta`, `sba_xml`, `csv`, `html`, `ofx`, `pdf` | fungují jako `xml` a `cba_xml` | seznam formátů v PDF, veřejné knihovny | skript z úkolu 001, ruční krok 2 |
| Datum v JSON (`column0`, `dateStart`, `dateEnd`) | číslo v ms **nebo** řetězec `rrrr-mm-dd+GMT` – parser umí obojí | kap. 5.3.1.6 (příklad ms, tabulka řetězec) | skript z úkolu 001 |
| Typy sloupců (`column22` číslo/řetězec, vodicí nuly `column3`) | jako v příkladu PDF, parser přijme obojí | kap. 5.3.1.6 | skript z úkolu 001 |
| Odpověď `lastStatement` | text `rok,číslo` | – (PDF tělo neuvádí) | skript z úkolu 001 |
| Tělo odpovědi při neplatném tokenu (500) | nečte se, mapuje se jen stav | kap. 8 | skript z úkolu 001 |
| Živá odpověď importu | podle `responseImportIB.xsd` | XSD | úkol 006, ruční krok |
| Import s tokenem jen ke čtení | odmítnutí (kód neznámý) | – | úkol 006, ruční krok |
| XML karetních transakcí | podle příkladu v PDF | kap. 5.3.2 | účet s terminálem |
