# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **MySQL TLS CA verification** via optional `DB_SSL_CA` / `ssl_ca` and `DB_SSL_VERIFY_SERVER_CERT` / `ssl_verify_server_cert`. When a CA path is configured, `PdoConnection` applies `Pdo\Mysql::ATTR_SSL_CA` and `Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT` on PHP 8.5+ (`PDO::MYSQL_ATTR_*` fallback on PHP 8.2–8.4). An unreadable CA path fails closed with no unverified or plaintext fallback. Empty `ssl_ca` preserves existing MySQL behavior.

## [2.0.1] - 2026-12-08

### Fixed

- Resolve `Pdo\Mysql::ATTR_INIT_COMMAND` and `Pdo\Mysql::ATTR_USE_BUFFERED_QUERY` via `constant()` with `PDO::MYSQL_ATTR_*` fallback so PHPStan Level 9 passes cleanly across PHP 8.2, 8.3, 8.4, and 8.5.

### Documentation

- Sync README and CHANGELOG with `v2.0.0` and `gemvc/connection-contracts ^2.0`.

## [2.0.0] - 2026-12-05

### Changed (Breaking)

- **Migrated to `gemvc/connection-contracts: ^2.0`**
- **`PdoConnection::releaseConnection(ConnectionInterface $connection, bool $discard = false): void`** — healthy connections (`$discard = false`) stay cached for reuse within the request; broken connections (`$discard = true`) are evicted from the cache and closed via `$connection->release()`
- **`PdoConnectionAdapter::release(): void`** — clears the underlying PDO reference and resets transaction state

## [1.1.0] - 2026-06-01

### Added

- **PostgreSQL support** (`DB_DRIVER=pgsql`), with driver-specific defaults (port `5432`, username `postgres`, charset `UTF8`) and optional `DB_SSLMODE` environment variable (e.g. `require`, `verify-full`)

### Fixed

- **PostgreSQL DSN no longer includes an invalid `charset` parameter** — PDO_PGSQL does not support `charset` in the DSN (unlike MySQL) and previously rejected connections with "invalid connection option" when the generic driver branch was used for `pgsql`. Charset/encoding is now applied via `SET NAMES` immediately after connecting.

## [1.0.1] - 2026-05-17

### Fixed

- PHP 8.5 compatibility: use `Pdo\Mysql::ATTR_INIT_COMMAND` and `Pdo\Mysql::ATTR_USE_BUFFERED_QUERY` when available, with fallback to `PDO::MYSQL_ATTR_*` on older PHP versions

### Changed

- Test suite: removed obsolete `ReflectionMethod::setAccessible()` and `ReflectionProperty::setAccessible()` calls (deprecated in PHP 8.5; unnecessary since PHP 8.1)

## [1.0.0] - 2025-12-09

### Added

- Initial release of `gemvc/connection-pdo`
- `PdoConnection` — PDO connection manager implementing `ConnectionManagerInterface` from `gemvc/connection-contracts`
- `PdoConnectionAdapter` — adapter implementing `ConnectionInterface` for wrapping PDO instances
- MySQL (default), SQLite, and other PDO driver support via environment configuration
- MySQL optimizations: charset/collation init command, strict SQL mode, buffered queries, persistent connections
- Programmatic configuration via `setConfig()` / `resetConfig()` (CLI/Docker overrides)
- Simple connection caching per pool name (PHP-FPM friendly; not connection pooling)
- Transaction support on `PdoConnectionAdapter` (`beginTransaction`, `commit`, `rollback`)
- Comprehensive test suite with 100% code coverage target

[Unreleased]: https://github.com/gemvc/connection-pdo/compare/2.0.1...HEAD
[2.0.1]: https://github.com/gemvc/connection-pdo/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/gemvc/connection-pdo/compare/1.1.0...2.0.0
[1.1.0]: https://github.com/gemvc/connection-pdo/compare/1.0.1...1.1.0
[1.0.1]: https://github.com/gemvc/connection-pdo/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/gemvc/connection-pdo/releases/tag/1.0.0
