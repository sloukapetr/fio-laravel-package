# Úkoly – fio-laravel-package

Jeden úkol = jeden soubor `.ai/tasks/NNN-nazev.md` = jeden commit. Části: Cíl, Kontext, Kroky, Nedělat, Hotovo když, Ruční kroky pro Petra, Po dokončení.

V Cursoru: *„Udělej úkol @.ai/tasks/NNN-….md“*. Dělej jen to, co je v zadání; další nálezy napiš do shrnutí. Necommituj.

Stavy: `todo` · `doing` · `done` · `blocked`

| # | Úkol | Stav |
|---|------|------|
| 001 | Kostra repa, dokumentace v `.ai/specs/fio/`, vzorové odpovědi | todo (potřebuje ruční kroky Petra) |
| 002 | Klient, chyby (404/409/413/422/500), limit přes `TokenThrottle`, maskování tokenu | blocked (čeká na `bank-core-laravel-package` 1.0.0) |
| 003 | Pohyby: období, od posledního stažení, zarážky, DTO a mapování sloupců | todo (po 002) |
| 004 | Oficiální výpisy: soubor v libovolném formátu, JSON, číslo posledního výpisu | todo (po 003) |
| 005 | Ovladač `fio` pro `bank-core-laravel-package` (pohyby, výpisy, zůstatek), `Fio::fake()`, příkaz `fio:check` | todo (po 004) |
| 006 | Import platebních příkazů (Fio XML, ABO, pain) a schopnost `Payments` v ovladači | todo (po 005) |
| 007 | Karetní transakce obchodníka (`merchant`) | todo (po 003) |
| 008 | Vydání 1.0.0 | todo (po 006 a 007) |

Pořadí: 001 (kdykoli) → `bank-core-laravel-package` 1.0.0 → 002 → 003 → 004 → 005 → 006; 007 kdykoli po 003; pak 008.

Rozhodnutí Petra (22. 11. 2026): balíček umí všechno, co Fio API dovolí. Kdo smí co použít, řeší aplikace.
