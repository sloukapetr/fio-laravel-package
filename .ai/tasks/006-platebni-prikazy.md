# 006 – Import platebních příkazů (Fio XML, ABO, pain) a schopnost `Payments` v ovladači

## Cíl
Aplikace pošle do Fio dávku platebních příkazů (tuzemské, europlatby, zahraniční), která čeká na autorizaci v internetbankingu. Přes jádro jednotně (`Bank::payments('fio')->submit($batch)`), přes `Fio::payments()` i se vším, co umí jen Fio (inkaso, vlastní soubor).

## Kontext
- Výtah `.ai/specs/fio/README.md`, sekce „Zápis: import platebních příkazů“ (povinná pole, kódy, mapování na jádro). XSD `importIB.xsd` a `responseImportIB.xsd` v `.ai/specs/fio/xsd/` (úkol 001). Kde výtah říká OVĚŘIT, rozhoduje XSD; když XSD chybí, zastav se a napiš to.
- Jádro: `PaymentSubmitter`, `PaymentBatch`, `PaymentOrder` (`Domestic`, `Sepa`, `Foreign`, `priority`, `chargeBearer`, `paymentReason`, `extra`), `PaymentSubmission`, `PaymentMessage`, `PaymentStatus`, `PaymentRejected`, `InvalidPaymentOrder`.
- Token musí být typu „Sledování účtu a zadávání platebních a inkasních příkazů“. S tokenem jen ke čtení Fio import odmítne – **přesnou odpověď OVĚŘIT** (ruční krok) a namapovat na `AuthenticationFailed` se zprávou „Token nemá právo zadávat příkazy“.
- **Oprávnění neřešíme:** balíček pošle, co dostane. Kdo smí platit, rozhoduje aplikace.
- Throttle 30 s platí i pro import.

## Kroky
1. `src/Payments/FioXmlBuilder.php`: `PaymentBatch` → Fio XML podle `importIB.xsd`:
   - pořadí tuzemské → europlatby → zahraniční (přeřadit, zachovat mapu indexů na původní pořadí),
   - mapování: `Domestic` → `DomesticTransaction`, `Sepa` → `T2Transaction`, `Foreign` → `ForeignTransaction`; `accountFrom` = číslo účtu odesílatele bez kódu banky; `amount` z haléřů na text s tečkou (`MinorAmount::toDecimal()`); `date` = `requestedOn`; `messageForRecipient`/`remittanceInfo1–3` ze `message` (rozdělit podle délek z XSD); `comment`; symboly; `paymentType` podle `priority` (tuzemsko 431001/431005, SEPA 431008/431009/431018) nebo `extra['fio_payment_type']` (např. inkaso 431022); `detailsOfCharges` z `chargeBearer` (470501/470502/470503); `paymentReason`,
   - kontrola délek a povinných polí podle tabulky a XSD **před odesláním** → `InvalidPaymentOrder` s indexem příkazu a polem,
   - výstup UTF-8, validace proti `importIB.xsd` v testech.
2. `src/Payments/ImportResponseParser.php`: odpověď → `PaymentSubmission` podle mapování ve výtahu (`errorCode`, `status`, `idInstruction`, hlášky → `PaymentMessage`, `sumDebet`/`sumCredit` do `raw`). `error`/`fatal` nebo `errorCode` ≠ 0 a ≠ 2 → `PaymentRejected`.
3. `src/Services/PaymentService.php` (`Fio::withToken($t)->payments()`):
   - `submit(PaymentBatch|array $orders): PaymentSubmission` – sestaví XML, kontrola 2 MB, `upload('xml', 'fio-import-{datum}-{n}.xml', …)`, rozparsuje odpověď,
   - `uploadFile(string $type, string $filename, string $content): PaymentSubmission` – surový upload `abo`, `xml`, `pain001_xml`, `pain008_xml` (pro SEPA inkasa a hotové soubory); kontrola typu a 2 MB,
   - `@method` na facade.
4. `FioDriver` implementuje `PaymentSubmitter` (`submit()` přes `PaymentService`, token z `batch->from->credentials`); `capabilities()` pak obsahuje `Payments`. Kontrola, že `batch->from` je stejný účet jako token (po `verify()` uloženém v `meta`, jinak bez kontroly – Fio odmítne cizí účet samo).
5. `Fio::fake()`: `acceptImport(string $idInstruction = '1234567', string $status = 'ok')`, `rejectImport(int $errorCode, array $messages)`, aserce `assertPaymentsSubmitted(?callable)` (dostane rozparsované příkazy, ne XML), `assertNoPaymentsSubmitted()`.
6. README: sekce „Payments“ (příklad tuzemské dávky, upozornění, že dávku je nutné autorizovat v bankovnictví, typ tokenu).

## Nedělat
- Stav dávky po odeslání (API ho nemá). Autorizaci (dělá člověk v bankovnictví).
- Jakákoli oprávnění.

## Hotovo když (`composer test`)
- XML z dávky (2 tuzemské, 1 SEPA, 1 zahraniční, zadané v pomíchaném pořadí) projde validací proti `importIB.xsd` a má pořadí tuzemské → SEPA → zahraniční; `orderReferences`/hlášky se vrací k původním indexům.
- Částka 150000 haléřů → `1500.00`; priorita Instant u SEPA → 431018; `chargeBearer` Sha → 470503.
- Příliš dlouhá zpráva nebo chybějící BIC u zahraniční platby → `InvalidPaymentOrder` bez volání API.
- Odpovědi `errorCode` 0/ok → `AwaitingAuthorization`, 2/warning → `AcceptedWithWarnings` s hláškami, 1, 11, 12, 13, 14 a `fatal` → `PaymentRejected`.
- Soubor nad 2 MB → výjimka bez volání API.
- `Bank::payments('fio')->submit($batch)` jde přes fake; `Bank::capabilities()['fio']` obsahuje `Payments`.
- Token se neobjeví v žádné výjimce ani logu (multipart tělo se nikde nevypisuje).
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Ruční kroky pro Petra
- Volitelně (jen s přístupem k účtu u Fio) jedna zkouška naostro: token typu „Sledování účtu a zadávání platebních a inkasních příkazů“, dávka s jedním příkazem 1 Kč na tvůj jiný účet přes `php artisan tinker`. Odpověď (bez tokenu) ulož do `.ai/samples/import-ok.xml`. Dávku pak v internetbankingu **neautorizuj a smaž**. Stejně zkus token jen ke čtení → `.ai/samples/import-readonly-token.xml`.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.
