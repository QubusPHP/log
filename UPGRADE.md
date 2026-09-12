# Upgrading from v4 to v5

v5 requires PHP 8.4+, PSR Log 3, Flysystem 3, and Qubus Mail 6 (Symfony Mailer). The package version is supplied by the release tag; this branch prepares v5.0.0.

## Mail loggers

Prefer `Qubus\Log\Loggers\MailerLogger` over `PHPMailerLogger`. The old class name still works as a deprecated subclass, but no longer has any PHPMailer dependency or exception handling.

```php
// v4 forced the SMTP transport regardless of the injected configuration.
$logger = new PHPMailerLogger($mailer, 'error', $options);

// v5 preserves the injected configuration.
$logger = new MailerLogger($mailer, 'error', $options);
// To explicitly select a configured SMTP transport:
$logger = new MailerLogger($mailer->withSmtp(), 'error', $options);
```

`PhpMailLogger` now requires a mailer as its first argument:

```php
// Before
$logger = new PhpMailLogger('error', $options);

// After: Symfony's native transport is selected by this class.
$logger = new PhpMailLogger($mailer, 'error', $options);
```

Remove `header`, `parameter`, `contentType`, and `maxColumn` options and calls to `setHeader()`, `setParameter()`, and `setContentType()` on the logger. Configure custom headers/transport settings on the Qubus mailer instead. Arbitrary native mail shell parameters are intentionally removed.

Mail records are always plain text, including text with HTML tags. `subject` is a non-null string and defaults to `Log notification`. `from`, `to`, `subject`, and `encoding` assignments go through validated setters. Missing addresses fail before delivery. `setLogFormat()` is now available on both mail backends.

Catch `Symfony\Component\Mailer\Exception\TransportExceptionInterface` when handling transport failures. Failures propagate once; they are no longer swallowed or recursively logged through the failing mailer. A mailer returning `false` raises `RuntimeException`.

## Levels, configuration, and fan-out

- `Format::create()` and `Filename::create()` accept a string level; `LogLevel` is a constants class, not an enum. Update custom signatures to use `string`.
- The mutable `$levels` priority map is removed. Use `setThreshold()` and `enabled` for filtering. `Level::PRIORITIES` provides the fixed PSR-3 severity mapping.
- Thresholds are validated and mutable through `setThreshold()`, `getThreshold()`, or the `threshold` property. `enabled = false` now suppresses all backends.
- Unsupported levels throw `Psr\Log\InvalidArgumentException` rather than causing undefined-offset errors. Validation happens even for disabled loggers.
- Invalid/unknown constructor options raise `InvalidArgumentException`. Unknown magic properties raise `LogicException`. Magic reads now call the getter correctly.
- Formatter and filename options supplied in the constructor are retained. Previously defaults overwrote them.
- `Logger` accepts any iterable of PSR-3 loggers, snapshots it at construction, and rejects invalid entries immediately. Mutating the original iterator/storage after construction no longer changes the collection. Delivery remains ordered and stops on an exception.

## Output and security changes

Default text records escape CR, LF, tabs, terminal controls, and Unicode line separators. Parsers expecting multiline messages must decode escaped values or move to `JsonFormat`. Text timestamps use a zero-padded hour.

Both default formatters redact credential fields recursively, including interpolated placeholders. Review `Context::SENSITIVE_KEYS` and configure a formatter if your application needs a different list. Arbitrary object serialization is replaced with bounded normalization; exception context now contains structured diagnostics without stack arguments. Invalid UTF-8 is substituted. Message placeholders are no longer replaced inside serialized context.

Custom formatters control their own output safety. They must return the record without a final newline.

The default filename generator rejects directory separators and control characters in the rendered date, and accepts only alphanumeric extensions. For subdirectories, implement `Filename` explicitly or set the filesystem root.

## Database

Database inserts now work with all four named parameters. `table` goes through a validated setter and accepts only a single SQL identifier. Replace schema-qualified table strings or SQL expressions with a simple table name. Missing configuration and silent PDO errors raise exceptions. Empty context is now the JSON string `[]`, and structured context uses the same default redaction as other backends. The schema remains `date`, `level`, `message`, and `context`.

## Filesystems and dependencies

`qubus/filesystem`, `qubus/support`, and `qubus/exception` are no longer direct dependencies. The logger depends directly on `league/flysystem` and uses native PHP dates/exceptions. Applications importing those Qubus packages or bundled filesystem adapters must require them explicitly. Qubus Mail may still bring some of them transitively; do not rely on that.

Flysystem logging still reads and rewrites the complete object and cannot safely append concurrently. Use the new `StreamLogger` for local files with multiple writers. It appends under a lock, supports stdout/stderr, and can close/reopen handles after external log rotation. File paths and stream resources must be writable; parent directories are not created automatically.

Tests now use isolated temporary directories. PHPUnit 12 configuration replaces obsolete PHPUnit XML attributes.
