# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [4.5.0] - 2026-12-20

### Fixed

- Allow historical dependencies only in Laravel 9–11 CI compatibility jobs, keeping advisory blocking for Laravel 12.
- Normalize enabled flags to booleans so empty configuration values do not break application bootstrap.

### Changed

- Telegram notifications always show at most five frames per stack trace, prioritizing application frames.
- Preserve the full heading and extra context, fitting diagnostic context into one Unicode-safe message.
- Split oversized mandatory content into messages; Telegram 6.x/7.x requires the documented application patch.

## [4.4.0] - 2026-02-28

### Added

- Added `enabled` config option and `CONTEXTIFY_ENABLED` environment variable to fully disable Contextify. When disabled:
  - No context providers are booted
  - Monolog processor is not registered
  - Exception reporting is not hooked
  - `notify()` calls are ignored
  - `touch()` becomes a no-op
  - Logging methods (`debug`, `info`, etc.) still forward messages to Laravel's Log facade, but without any context enrichment
- Added `Contextify::isEnabled()` and `Contextify::isNotificationsEnabled()` static methods for checking package state

### Changed

- Reportable handler is now registered only when both `enabled` and `notifications.enabled` are true
- Moved notification/reportable checks from `Reportable` class to `ContextifyServiceProvider` for earlier short-circuit

## [4.3.0] - 2026-02-27

### Changed

- Optimized duration formatting in `Loggable` trait (`formatDuration` method)

## [4.2.0] - 2026-02-11

### Added

- Added `notifications.enabled` config option and `CONTEXTIFY_NOTIFICATIONS_ENABLED` environment variable to disable all notifications (both inline `notify()` and automatic exception reporting). When disabled, the reportable handler is not registered.

## [4.1.0] - 2025-12-16

### Added

- Added `shouldNotify` parameter to `notify()` method for conditional notification sending
  - Allows controlling notification sending based on external conditions
  - Defaults to `true` for backward compatibility
  - Example: `Contextify::error('Payment failed')->notify(shouldNotify: App::isProduction())`
  - When set to `false`, the log entry is still written but no notification is sent

---

## [4.0.0] - 2025-12-03

This release is a complete redesign of the package concept and implementation. The v4 series introduces a context provider architecture, a fluent API, and first-class notification integration while removing legacy traits and console helpers.

### Added

- New context provider system with clear separation between static and dynamic providers
  - Built-in providers: Trace ID, Process ID, Hostname, Environment, Call file:line, DateTime, Peak Memory Usage
- Group-based context: independent provider sets for logs and notifications
- `Faustoff\\Contextify\\Facades\\Contextify` facade with a fluent API for all PSR-3 levels
- Inline notification flow: `Contextify::error(...)->notify(only: [...], except: [...])`
- Monolog processor that injects extra context automatically into log records
- Extensible notification stack
  - Configurable notification class (`notifications.class`)
  - Configurable notifiable (`notifications.notifiable`)
  - Channel filtering and per-channel queues (`notifications.channels` supports array or map)
- Exception notification support
  - `ExceptionNotification` class for sending exception details through notification channels
  - `Reportable` class for automatic exception handling via Laravel's exception handler
  - Automatic exception notifications with context enrichment from notification providers
- Legacy traits restored for backward compatibility:
  - `Loggable` trait for easy logging in classes
  - Console traits: `BaseTerminatable`, `TerminatableV62`, `TerminatableV63`, `TerminatableV70`, `Trackable`, `Outputable`
  - These traits provide compatibility with v3 code while encouraging migration to the new facade API
- New configuration file format (`config/contextify.php`)
- New test suite and CI workflow

### Changed

- Minimum requirements: PHP 8.0+, Laravel 9.0+, Monolog 2.x/3.x
- Configuration revamped:
  - `logs.providers` and `notifications.providers` list provider classes
  - `notifications.channels` may be a simple array (uses default queue) or an associative map of `channel => queue` for `viaQueues()`
  - `notifications.mail_addresses` is populated from `CONTEXTIFY_MAIL_ADDRESSES`
  - `notifications.exception_class` configures the exception notification class (default: `ExceptionNotification`)
  - `notifications.reportable` configures the exception handler class for automatic exception notifications (set to `null` to disable)

### Removed (Breaking)

- Legacy traits and console helpers removed (later restored for backward compatibility):
  - `Loggable`, `HasLog`, `DummyLoggable`
  - Console mixins: `BaseTerminatable`, `TerminatableV62`, `TerminatableV63`, `TerminatableV70`, `Trackable`, `Outputable`, `Loggable`
- Exception notification class replaced:
  - `ExceptionOccurredNotification` replaced with `ExceptionNotification` (new implementation with improved context support)
  - `resources/views/exception.blade.php` updated (not removed) to work with the new `ExceptionNotification` class

### Migration Guide

1) Replace legacy traits/helpers with the new facade API

```php
use Faustoff\Contextify\Facades\Contextify;

Contextify::error('Payment failed', ['order_id' => 456])->notify();
Contextify::critical('DB down')->notify(only: ['mail']);
```

2) Publish and review the new configuration

```bash
php artisan vendor:publish --tag=contextify-config
```

Update `config/contextify.php`:
- Move to `logs.providers` and `notifications.providers`
- Configure `notifications.channels` (array or `channel => queue` map)
- Set `notifications.class` and `notifications.notifiable` if you customize them
- Configure `notifications.exception_class` if you need a custom exception notification class
- Configure `notifications.reportable` to enable/disable automatic exception notifications (set to `null` to disable)
- Set recipients via `CONTEXTIFY_MAIL_ADDRESSES` in `.env`

3) Custom notifications/notifiables (if any)

- If you extended the old notification classes, migrate to extending `Faustoff\\Contextify\\Notifications\\LogNotification`
- If you routed custom channels, implement them in a custom notifiable and set it via `notifications.notifiable`
- If you used `ExceptionOccurredNotification`, migrate to `ExceptionNotification` or set a custom class via `notifications.exception_class`

4) Exception notifications (optional)

- Automatic exception notifications are enabled by default via `notifications.reportable`
- To disable automatic exception notifications, set `notifications.reportable` to `null` in config
- To customize exception notifications, extend `ExceptionNotification` and set `notifications.exception_class`

5) Optional: Add your own context providers

- Implement `StaticContextProviderInterface` or `DynamicContextProviderInterface`
- Register them under the appropriate group in `config/contextify.php`

### Notes

- `notify()` now sends a notification for the last logged message and returns `void`
- Context enrichment is automatic for logs via the Monolog processor; notification payloads also receive grouped context
- Automatic exception notifications are enabled by default and can be configured via `notifications.reportable` in config
- Exception notifications include context from notification providers and are sent through configured channels
- The `Reportable` class integrates with Laravel's exception handler to automatically send notifications when exceptions occur

---

## [3.x] - 2024-xx-xx

Legacy series with traits and console helpers. See the repository history for details.

[4.0.0]: https://github.com/faustoff/laravel-contextify/compare/main...v4
[4.3.0]: https://github.com/faustoff/laravel-contextify/compare/v4.2.0...v4.3.0
[4.4.0]: https://github.com/faustoff/laravel-contextify/compare/v4.3.0...v4.4.0

