# Stack support and implementation plan

## One contract, multiple SDKs

There cannot be one installable binary that runs natively in every website stack. Use one language-neutral contract and publish small, idiomatic packages for each runtime. All implementations share:

- The same versioned package schema and AlignEx API v1 paths.
- The same content-revision, schedule-revision, candidate-accommodation, and attempt-snapshot semantics.
- Shared JSON examples and package-hash test vectors.
- The same callback signature, timestamp, durable inbox, authenticated result acknowledgment, retry, and idempotency rules.
- The same logical client-side assessment schema and licensing expectations.

Framework adapters may differ in syntax and database tooling, but must not change behavior or wire formats.

## Proposed stack targets

These are proposed targets, not production-certified packages. The Laravel adapter is under active implementation; other stacks remain planned. A stack is supported only after its conformance suite passes and its install, migration, upgrade, and security guidance is published.

| Website stack | Proposed distribution | Framework integration |
| --- | --- | --- |
| PHP | Composer package | Laravel service provider, migrations, middleware, routes, Artisan install command |
| JavaScript / TypeScript | npm package | Server-only HTTP client plus Express and NestJS adapters; ORM migration adapters selected explicitly |
| Python | PyPI package | Django and FastAPI adapters; Django migrations and supported SQLAlchemy integration |
| Java | Maven/Gradle artifact | Spring Boot starter, filters/interceptors, migration integration |
| .NET | NuGet package | ASP.NET Core services, middleware, endpoint and migration integration |
| Go | Go module | `net/http` client and middleware/handler helpers |
| Rust | Cargo crate | HTTP client and framework-neutral callback verification, then framework adapters |
| Other | OpenAPI/HTTP contract | Direct server-side HTTP implementation using the published schemas and test vectors |

Start with Laravel because it is the AlignEx backend's native stack and provides a concrete reference implementation. Add Node/TypeScript and Python next. Do not advertise Java, .NET, Go, or Rust as supported until their packages are implemented and tested.

The Website Integrations page's optional platform field is informational only. It must not be treated as proof that a particular SDK exists or as a license/security control.

## Repository layout

The separate `alignex-package` repository should evolve toward:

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
conformance/
docs/
```

`spec/` is the canonical wire and schema definition. `conformance/` contains language-neutral cases that each SDK runs. `web/assessment-admin/` is a shared optional interface if it can be mounted safely through each host application's authentication; framework packages must not weaken host authorization to make it work.

The optional administration UI uses AlignEx visual branding by default. Client developers can override documented theme tokens, assets, and component/layout extension points without editing vendor files. The UI is optional; non-React websites can use the server SDK and render host-native administration pages against the same SDK services. Branding applies to the client-site administration module, not the AlignEx-hosted candidate exam UI. See [implementation-guide.md](implementation-guide.md) for the theme contract.

## Database and schema strategy

- Use namespaced tables and versioned migrations so SDK tables do not collide with the client's business tables.
- Support adopting the SDK-provided assessment schema as the default for new websites.
- For existing websites, support a strict adapter interface that maps their models to the canonical schema. Reject incomplete mappings early; do not add custom payload branches per client.
- Keep database migrations explicit and reversible. Never migrate automatically during a web request.
- Select production database dialects and minimum versions before the first release. The AlignEx server's MySQL choice does not automatically constrain the client website's database.
- Store correctness flags only in server-side assessment tables and never expose them through candidate views.

## Host integration points

Every framework package should accept explicit adapters/hooks for:

- Authenticated user and roles/permissions.
- Tenant/organization scope.
- Queue/job dispatch and retry handling.
- Public application URL and HTTPS proxy configuration.
- Database transaction and migration lifecycle.

The SDK should ship a default assessment module for sites without assessment tables. It should not silently take over host users, login, billing, or business-specific registration.

## Phased delivery

### Phase 0: Freeze the live contract

- Freeze the currently live package publication, status, candidate launch, result callback, and acknowledgment operations for the first SDK.
- Mark post-publication rescheduling, candidate accommodations, active time adjustments, cancellation, and integrated supervision as planned until AlignEx exposes and tests those APIs.
- Add canonical hash vectors, signature vectors, and duplicate/replay test cases for live operations.
- Keep future lifecycle semantics documented separately; do not add SDK methods that imply unavailable endpoints exist.

### Phase 1: Laravel reference SDK

- Implement Composer package discovery, config, namespaced schema/models, routes, current-API client, package hash/validation, candidate launch/status, and a signed durable result inbox with explicit acknowledgment and recovery.
- Provide the default assessment-management module for the supported current package workflow, with host authentication and tenant scope supplied by the installer.
- Treat AlignEx's active license and `api_integration` entitlement as server-authoritative; surface API denials without success-shaped local states.
- Persist the exact package identity/content required for safe retries and reconcile ambiguous publish outcomes with the status endpoint.
- Run conformance fixtures and framework tests; never use unavailable post-publish lifecycle or supervision endpoints.

### Phase 2: Node/TypeScript and Python

- Reuse the same schemas, vectors, and acceptance tests.
- Provide framework adapters and database migrations without changing package semantics.
- Document supported Node/Python framework and ORM combinations explicitly.

### Phase 3: Java, .NET, Go, and Rust

- Implement only against the frozen contract.
- Publish after conformance tests, security review, and upgrade/rollback tests pass.
- Keep OpenAPI as the fallback for unsupported stacks.

### Release and compatibility rules

- Version SDK packages independently using semantic versioning.
- Version breaking API/data changes explicitly; do not silently change a published v1 payload.
- Add expand/contract migrations and upgrade tests for persisted client-side data.
- Maintain one compatibility matrix listing package version, supported runtime, framework, database, and AlignEx API contract version.
- Publish a security policy and supported-version window before production release.
