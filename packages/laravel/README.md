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

## Current implementation boundary

This initial package foundation provides models, namespaced migrations, canonical hashing, v1 payload validation, and server-to-server calls for identity, publish, status, candidate launch, and result acknowledgment. Signed callback inbox routing, result processing/retry, administration UI, and release certification are still in progress. Do not deploy this development package for production callbacks until those phases are complete.

See the repository's [implementation guide](../../docs/implementation-guide.md) and [API contract](../../docs/api-contract.md) for current/live boundaries.
