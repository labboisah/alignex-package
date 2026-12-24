# AlignEx Laravel SDK

Laravel adapter for the currently live AlignEx integration API. This package is under active development and is not yet a production release.

## Compatibility

- PHP 8.2+
- Laravel 11, 12, or 13
- Any database supported by the host Laravel application and the included schema migration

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

The migration creates only `alignex_*` tables. It does not rewrite host tables. Set `alignex.tenant_key` to the host's fixed tenant key for a single-tenant installation; multi-tenant hosts must derive a tenant key from authenticated server-side context and use `forTenant()` when querying the provided models. Never accept the tenant key from candidate or administrator request input.

Register the callback URL shown by:

```php
route('alignex.webhooks.results');
```

It defaults to `/api/alignex/webhooks/results` and must be reachable over public HTTPS. Register that URL on the AlignEx Website Integrations page. The package verifies the raw-body HMAC and timestamp, checks the event-ID header, persists the unique event into `alignex_result_events`, queues processing, and then calls AlignEx's authenticated acknowledgment endpoint. A non-successful ACK remains an HTTP failure so AlignEx retries the callback; repeated event IDs do not create duplicate inbox rows or processing jobs.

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

The v1 package contract supports online single-choice, multiple-choice, and true/false questions. Lifecycle updates after publication and integrated supervision are not implemented by the live API and are intentionally not exposed by this SDK.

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

The current implementation provides models, namespaced migrations, canonical hashing, v1 payload validation, server-to-server calls for identity/publish/status/launch/acknowledgment, and the signed result inbox with queue-based processing and recovery. The AlignEx-branded assessment administration UI and release certification are still in progress. Do not deploy this development package for production until those phases are complete.

See the repository's [implementation guide](../../docs/implementation-guide.md) and [API contract](../../docs/api-contract.md) for current/live boundaries.
