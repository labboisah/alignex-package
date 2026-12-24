# AlignEx Integration Package

This repository contains the implementation specification and the first installable AlignEx integration package. It is separate from the AlignEx application repository so SDKs can be versioned and released independently.

> Status: the Laravel package is under active implementation and is not yet a production release. The existing AlignEx Website Integrations page and `/api/integrations/v1` contract remain the current integration path.

## Goal

Install an AlignEx package into a client website so the website can keep its business workflows while the package supplies the standardized assessment schema and integration behavior. The package is expected to provide migrations, models, validation, backend routes and middleware, publishing, candidate launch, durable result callbacks with explicit acknowledgments, and an optional standard assessment-management UI. Supervision remains an AlignEx runtime capability; the intended client-site workflow is a secure, per-user handoff to AlignEx rather than a second implementation of the live proctoring console.

The client website remains the authoritative owner of its candidate and assessment data. AlignEx receives the package data needed to deliver an exam and returns delivery results to the client website. AlignEx is not the source of truth for the client's business or assessment records.

## Integration principles

- Credentials are issued for a licensed AlignEx entity from the existing Website Integrations page.
- The issuing entity must have an active `api_integration` license entitlement.
- AlignEx enforces that entitlement and applicable usage limits on the server. SDK checks are for usability only and are never authorization.
- SDK migrations add a versioned, namespaced schema to the client website. Existing sites can adopt that schema or implement a documented adapter for compatible existing tables.
- The SDK must not silently alter unrelated host tables or expose correct answers to candidate-facing pages.
- Language and framework packages must conform to one language-neutral API and data contract.

## Documentation

- [Architecture and ownership](docs/architecture.md)
- [Current API and security contract](docs/api-contract.md)
- [Exam lifecycle and post-publish changes](docs/exam-lifecycle.md)
- [Supervision and operator access](docs/supervision.md)
- [Package implementation guide](docs/implementation-guide.md)
- [Stack support and implementation plan](docs/stack-support.md)
- [Laravel SDK](packages/laravel/README.md)
- [Implementation progress log](IMPLEMENTATION_PROGRESS.md)

## Proposed repository layout

```text
spec/
  openapi.yaml
  schemas/
  fixtures/
packages/
  laravel/
  node/
  python/
  java/
  dotnet/
  go/
  rust/
web/
  assessment-admin/
docs/
```

The Laravel package is in `packages/laravel/`. Node, Python, and other adapters remain planned until they pass the shared contract and conformance suite.

## Expected install experience

The eventual stack-specific installer should:

1. Install the appropriate package and register its framework services.
2. Publish and run versioned, prefixed migrations in the client website.
3. Register backend routes, authentication/tenant hooks, and the result callback handler.
4. Provide the standard assessment module or a supported adapter to existing assessment models.
5. Show the standard AlignEx-branded assessment UI, with documented theme and component extension points for client developers.
6. Ask the administrator to copy the one-time environment block from AlignEx and register the SDK-provided callback URL on the Website Integrations page.

The current Composer package name is `alignex/laravel`. It can be installed from this Git repository's `main` branch during development; no stable SDK release has been certified yet.
