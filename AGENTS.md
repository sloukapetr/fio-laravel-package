# Agent Instructions for fio-laravel-package

## Purpose
Laravel 13 package for the whole Fio banka API: transactions for a period, official statements, the last statement number, the server-side "last download" mark, payment order import (batches waiting for authorization in internet banking) and merchant card transactions. It is also the `fio` driver for `sloukapetr/bank-core-laravel-package`. No permission logic – the app decides who may use what.

## Source of Truth
- `.ai/specs/fio/API_Bankovnictvi.pdf` (version 1.9, 16 Oct 2025) and the summary `.ai/specs/fio/README.md`. Anything not in the PDF is marked VERIFY there – do not invent it.
- `.ai/samples/` – real responses from Petr's account (git-ignored, never commit); anonymized copies go to `tests/fixtures/`.
- `sloukapetr/bank-core-laravel-package` – contracts and DTOs; read its README and `vendor/sloukapetr/bank-core-laravel-package/src/` (the contract document lives in the bank-core-laravel-package repo, `C:\Users\slouka\bank-core-laravel-package\.ai\specs\contract.md`).
- `tests/` – the contract for supported behavior.

## Working Rules
- The token is part of the URL path. Never let the token or a full Fio URL reach logs, exception messages, DTOs, HTTP events or dumps.
- One request per token per 30 s: every HTTP call goes through `TokenThrottle` from bank-core-laravel-package.
- Amounts are `int` minor units with sign; Fio sends JSON numbers, convert them by the documented helper only.
- No migrations, models, UI, scheduling or payment matching.

## Testing Rules
- Run `composer test` and `vendor/bin/pint --test` after code changes. Use `Http::fake()`; never call the real API from tests.

## Detailed Rules and Tasks
- Detailed rules (Czech) are in `.ai/rules/package.md`; the index is `.ai/rules/index.md`. They take precedence over this summary.
- Work items are in `.ai/tasks/NNN-*.md`; status overview in `.ai/tasks/README.md`. Update the status when a task is done.
- Do not commit or tag; the maintainer does that.
