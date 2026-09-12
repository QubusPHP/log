# Changelog

## 5.0.0 (2026.09.12)

### Security

- Validate database table identifiers and bind every record value.
- Replace raw native email construction/shell parameters with Symfony-backed Qubus Mail.
- Reject control characters in mail header configuration and send log content as plain text.
- Escape line breaks and terminal controls in default text records to prevent forged log lines.
- Redact common credential context keys recursively, including interpolated values.
- Bound context traversal and omit exception stack arguments.
- Reject unsafe default filename components.

### Fixed

- Broken first database INSERT placeholder and undetected silent PDO failures.
- Recursive email logging when mail delivery fails.
- Ignored `enabled` flags and inconsistent threshold filtering.
- Invalid log levels causing PHP errors instead of PSR-3 exceptions.
- Constructor configuration overwritten by default formatters/filenames.
- Broken magic getters and third-party logger dispatch.
- Context serialization failures for recursive arrays, resources, invalid UTF-8, non-finite floats, and throwing string conversions.
- Placeholder replacement corrupting serialized context.
- Native mail body type errors and incorrect HTML content detection.

### Added

- `MailerLogger` using `qubus/mail:^6` and the injected Symfony transport configuration.
- `StreamLogger` for locked local append, stdout/stderr, partial-write handling, and explicit close/reopen.
- `JsonFormat`, configurable formatter timezones, and configurable credential key redaction.
- Structured exception diagnostics and safe object/date normalization.
- Iterable PSR-3 logger collections, including reusable generator input.
- Regression tests covering mail composition/failure, security boundaries, database, and concurrent file writers.
- Usage documentation and a v4-to-v5 migration guide.

See [UPGRADE.md](UPGRADE.md) for breaking API and output changes. `PHPMailerLogger` is retained as a deprecated name for `MailerLogger`.
