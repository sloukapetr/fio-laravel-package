# Release Checklist

## Before Tagging

- Confirm the version (SemVer).
- Review `README.md` for newly added public API or config keys.
- Review `composer.json` metadata, keywords and support links.
- Ensure no local-only files are intended for distribution (`.ai/samples/` stays ignored; fixtures are anonymized).

## Validation

- Run `composer validate --strict`.
- Run `composer test`.
- Run `vendor/bin/pint --test`.
- Run `composer outdated --direct` and confirm direct dependencies are current (`sloukapetr/bank-core-laravel-package`).

## Compatibility

- Laravel support target: 13 (`orchestra/testbench:^11`).
- PHP support target: 8.3, 8.4, 8.5 (CI runs 8.3 and 8.5).
- Verify the package against at least one Laravel 13 app before release (it-elektro, branch `dev`).

## Fio Coverage

- URLs and formats still match `.ai/specs/fio/API_Bankovnictvi.pdf`; if Fio published a new version, download it and diff the summary.
- Error mapping (404, 409, 413, 422, 500, timeout) is covered by tests.
- No test or log output contains the token or a full `fioapi.fio.cz` URL with a token.
- One manual smoke test with a real read-only token (`php artisan fio:check`) before tagging, if a token is available. Otherwise list the "Neověřeno" section of `.ai/specs/fio/README.md` as known limitations in the release notes.

## Release

- Update `CHANGELOG.md` and write `RELEASE_NOTES_vX.Y.Z.md`.
- Commit the final diff.
- Tag the release (`git tag X.Y.Z`).
- Push and publish the release notes on GitHub.
- Update the package on Packagist.
