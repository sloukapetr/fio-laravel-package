# Fio API bankovnictví – ověřená fakta

Zdroj pravdy: `API_Bankovnictvi.pdf` v této složce (Fio banka, **verze 1.9 z 16. 10. 2025**, staženo z https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf). Tento soubor je jen výtah s odkazy na kapitoly. Když se s PDF liší, platí PDF. Co v PDF není, je označeno **OVĚŘIT** a ověří se reálným dotazem (úkol 001, ruční kroky) – nevymýšlet.

Výtah připravil Claude 20. 11. 2026.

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
- Přípony v příkladech dokumentu: `transactions.xml`, `transactions.cba_xml`. Ostatní (`json`, `csv`, `gpc`, `html`, `ofx`, `pdf`, `sta`, `sba_xml`) dokument jako příklad URL neuvádí. **OVĚŘIT** reálným dotazem. Přípony `json` a `gpc` používají i známé knihovny (h4kuna/fio, fiobank), takže je bereme jako pravděpodobné.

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

Délky volitelných polí (`vs`, `messageForRecipient`, `comment`…) a přesné pořadí elementů: z `importIB.xsd`. **OVĚŘIT** – XSD stáhnout do `.ai/specs/fio/xsd/` (adresu uvádí dokumentace v kap. 6).

### Odpověď importu
- Vždy XML podle `responseImportIB.xsd`: `errorCode`, `idInstruction` (číslo dávky), `status` (`ok`, `error`, `warning`), seznam `error`/`warning`/`fatal` hlášek, `sumDebet`, `sumCredit`. Kořenový element a detail hlášek u jednotlivých příkazů dokument přesně neuvádí → **OVĚŘIT** na reálné odpovědi.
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
