# 1.0.0

Laravel package for the Fio banka API and the `fio` driver for `sloukapetr/bank-core-laravel-package`.

Petr has no Fio account, so this release was checked against the Fio PDF (version 1.9, 16 October 2025) and its examples. Fixtures use account `2000000018/2010` and counter-account `1000000005/0100`.

## What it does

- Movements for a period and since the last download. Amounts are signed minor units. The token is throttled to one request per 30 seconds.
- Official statements as a file or as JSON, and the last statement number.
- Payment order import (Fio XML, ABO, pain.001, pain.008) for a signature in internet banking.
- Merchant card transactions as XML rows or a CSV file.
- `Bank::extend('fio')` with transactions, statements, balances and payments. `Fio::fake()` and `fio:check`.

HTTP 404, 409, 413, 422, 500, 503 and timeouts map to the bank-core exceptions. The token never appears in an exception message.

## Known limits — checked against the documentation only

- Statement extensions other than `xml` and `cba_xml` (`json`, `gpc`, `sta`, `sba_xml`, `csv`, `html`, `ofx`, `pdf`) follow the format list in the PDF. A live call has not confirmed that each one returns a file.
- JSON dates are accepted both as milliseconds and as `rrrr-mm-dd+GMT`, because the PDF example and the attribute table disagree.
- `column22` and leading zeroes on `column3` follow the PDF example. The parser accepts a number or a string.
- `lastStatement` is read as text `year,number`. The PDF shows the URL and not the body. An empty body is null. Another shape becomes `BankUnavailable`.
- A read-only token on payment import has no specific error. HTTP 500, 401 and 403 stay `AuthenticationFailed`.
- Merchant XML follows PDF 5.3.2, including the element names `autorizationNumber` and `cardAsosiationFee`. It needs an account with a terminal to confirm.
- `accountFrom` in the XSD is 1–10 digits without a prefix. A prefixed account is rejected before HTTP.
- A domestic instant payment is sent as code `431005`.
- `isReversal` is always false. The PDF examples do not show a reversal flag on a movement.

## Install

```bash
composer require sloukapetr/fio-laravel-package
```

`sloukapetr/bank-core-laravel-package` `^1.0` is installed with it.
