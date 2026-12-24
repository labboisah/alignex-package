# AlignEx Laravel SDK

Laravel adapter for the currently live AlignEx integration API. This package is under active development and is not yet a production release.

## Compatibility

- PHP 8.2+
- Laravel 11, 12, or 13
- Laravel 11–13 test suites have been exercised on PHP 8.5; PHP 8.2–8.4 are not yet in the tested runtime matrix
- SQLite is used by the automated migration and feature tests; MySQL and other drivers are not yet release-certified

Laravel 11 is retained as a compatibility target, but its upstream security-support window has ended; use Laravel 12 or later for maintained production applications.

## Install from this repository

Until a stable Packagist release is published, add the Git repository to the client application's `composer.json` and install the current development branch:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/labboisah/alignex-package"
    }
  ]
}
```

```sh
composer require alignex/laravel:dev-main
```

Laravel package discovery registers the service provider. Set server-only credentials in the host application's environment:

```dotenv
ALIGNEX_BASE_URL=https://alignex.example.com
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>
```

Publish and review the config and namespaced schema before migrating:

```sh
php artisan vendor:publish --tag=alignex-config
php artisan vendor:publish --tag=alignex-migrations
php artisan migrate
```

The migrations create only `alignex_*` tables. They do not rewrite host tables. On an upgrade, publish the new migration files and run `php artisan migrate`; do not rerun or edit migrations that have already been applied. Set `alignex.tenant_key` to the host's fixed tenant key for a single-tenant installation; multi-tenant hosts must derive a tenant key from authenticated server-side context and use `forTenant()` when querying the provided models. Never accept the tenant key from candidate or administrator request input.

Register the callback URL shown by:

```php
route('alignex.webhooks.results');
```

It defaults to `/api/alignex/webhooks/results` and must be reachable over public HTTPS. Register that URL on the AlignEx Website Integrations page. The package verifies the raw-body HMAC and timestamp, checks the event-ID header, persists the unique event into `alignex_result_events`, queues processing, and then calls AlignEx's authenticated acknowledgment endpoint. A non-successful ACK remains an HTTP failure so AlignEx retries the callback; repeated event IDs do not create duplicate inbox rows or processing jobs.

## Administration UI and host integration

The optional Blade administration UI is available at `/alignex` and is protected by `web` and `auth` middleware by default. It creates subjects, question banks, candidates, questions/options, exams, and fixed papers; it can publish packages, refresh status, and issue one-time candidate launch redirects. Blade is used so a Laravel client does not need to add Inertia, React, or a frontend build to install the SDK.

Restrict the UI to the host application's assessment administrators by configuring `alignex.admin.middleware`, for example:

```php
'admin' => [
    'enabled' => true,
    'prefix' => 'alignex',
    'middleware' => ['web', 'auth', 'can:manage-assessments'],
],
```

For a multi-tenant application, implement `AlignEx\Laravel\Contracts\TenantKeyResolver` and set `alignex.tenant_resolver` to its class. The resolver receives the authenticated Laravel request; tenant keys are never accepted from form input. Single-tenant sites may use the default `alignex.tenant_key`.

The default administration UI uses the AlignEx palette and supports the `alignex.branding.name`, `alignex.branding.logo_url`, and `alignex.branding.colors` configuration values. Colors are emitted as CSS variables such as `--alignex-color-primary`; host styles can override them through the `alignex-styles` Blade stack. To customize layouts or forms, run `php artisan vendor:publish --tag=alignex-views` and edit the host's `resources/views/vendor/alignex` overrides instead of vendor files.

The dashboard supports editing subjects, banks, candidates, questions/options, and exam metadata. Those edits update only the client site's copy; an accepted AlignEx package remains an immutable snapshot. Publish again to send a new revision. A publish retry reuses the exact saved request body, and publishing unchanged content reuses the latest accepted revision instead of creating duplicates. AlignEx remains authoritative and may reject a new revision when its current exam state does not allow one. Archived candidates cannot be newly assigned or launched, and archived banks cannot be used to create questions or exams.

## Live API client

Resolve the client through Laravel's container. The package computes the canonical package hash when `package_hash` is omitted, validates the supported v1 payload, and preserves structured AlignEx HTTP errors.

```php
use AlignEx\Laravel\Services\AlignExClient;

$client = app(AlignExClient::class);
$identity = $client->me();
$published = $client->publishExamPackage($package);
$status = $client->examPackageStatus('client-exam-001', 1);
$launch = $client->createCandidateLaunch('client-exam-001', 1, 'candidate-123');
```

`$launch['launch_url']` contains a single-use token. Use it only for the immediate server-authorized candidate redirect; do not log or persist it.

The v1 package contract supports online single-choice, multiple-choice, and true/false questions. The SDK can author a local revision and submit it through the live package-publish endpoint, but rescheduling an active exam, per-candidate extra time, and other lifecycle operations after an attempt starts are not available through the current API. Integrated supervision is also not exposed by this SDK.

The shared hash conformance fixtures live at [`spec/package-hash-vectors.json`](../../spec/package-hash-vectors.json).

## Result handling and recovery

The package dispatches `AlignEx\Laravel\Events\AlignExResultReceived` from a queue job after the event is durable. Register a host listener to apply the result to the client's own records. Use `$event->eventId` as an idempotency key in the host result store; a queue retry can deliver the same event more than once. The package inbox stores the original signed body, ACK time, processing attempts, and latest processing error.

Run a Laravel queue worker for the configured queue. To recover events whose processing job failed or was lost, invoke:

```sh
php artisan alignex:results:retry-pending
```

For automatic recovery, schedule the command from the host application's scheduler (for example, every minute). Add `--force` only for an intentional operator retry that should ignore the stored backoff. Do not ACK a callback from custom code before the package has durably received it.

For a Laravel application using `routes/console.php`, the scheduler entry can be:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('alignex:results:retry-pending')
    ->everyMinute()
    ->withoutOverlapping();
```

## Current implementation boundary

The current implementation provides models, namespaced migrations, canonical hashing, v1 payload validation, server-to-server calls for identity/publish/status/launch/acknowledgment, a signed result inbox with queue-based processing/recovery, and the AlignEx-branded administration UI with theme and host-auth overrides. Lifecycle and supervision API operations remain unavailable. Release certification and the Laravel compatibility matrix are still in progress; do not deploy this development package for production until those phases are complete.

See the repository's [implementation guide](../../docs/implementation-guide.md) and [API contract](../../docs/api-contract.md) for current/live boundaries.
