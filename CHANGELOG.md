# Changelog

All notable changes to this project will be documented in this file.

The format is based on Keep a Changelog, and this project adheres to Semantic Versioning.

## [Unreleased]

## [1.0.0] - 2026-12-08

### Added

- Package skeleton: `FioServiceProvider`, `config/fio.php` and the `Fio` facade alias.
- Fio HTTP client: token on `Credentials`, 30 second throttle per token, status mapping (404, 409, 413, 422, 500, 503) and masked paths in exceptions.
- Movements for a period and since the last download, column mapping to haléře and `Transaction`, and the last-download pointer.
- Official statements as a file or JSON, and the last statement number.
- `fio` driver for bank-core (movements, statements, balances), `Fio::fake()` and the `fio:check` command.
- Payment order import (Fio XML, ABO, pain.001, pain.008) and the `Payments` capability.
- Merchant card transactions (`merchant`) as XML rows or a CSV file.
