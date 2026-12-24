# Package implementation guide

> Status: active implementation. The Laravel reference package is being built in `packages/laravel/`; it is not release-certified yet. See the [implementation progress log](../IMPLEMENTATION_PROGRESS.md).

## 1. Product boundary

The package runs inside the client website. The client remains the system of record for its candidates, assessments, business rules, and returned results. AlignEx receives the delivery copy required to run the exam and remains authoritative for the active attempt, timer, and AlignEx-side supervision.

The package must:

- Add an explicit, namespaced assessment schema for new installations and a strict adapter interface for compatible existing schemas.
- Standardize publishing, candidate launch, status reconciliation, signed callbacks, and result acknowledgment across supported stacks.
- Provide an optional assessment administration UI without taking over the host site's authentication, navigation, billing, or unrelated data.
- Keep all client secrets and integration requests on the server.

The package must not:

- Make AlignEx the client's system of record or silently rewrite host tables.
- Send correctness flags or answer keys to candidate-facing pages.
- Claim that proposed post-publication lifecycle endpoints or supervision SSO are available before AlignEx implements and tests them.

Related contracts: [architecture](architecture.md), [API and security](api-contract.md), [exam lifecycle](exam-lifecycle.md), and [supervision](supervision.md).

## 2. Repository and package boundaries

Build one language-neutral contract, then small idiomatic adapters:

```text
spec/                         OpenAPI, JSON schemas, examples, hash/signature vectors
conformance/                  Stack-independent acceptance cases
packages/laravel/             First server-side reference package
packages/node/
packages/python/
web/assessment-admin/         Optional shared React + TypeScript admin UI
docs/                         Install, upgrade, security, and customization guides
```

The server-side SDK is the required integration layer. The shared React UI is optional and must communicate only with authenticated routes on the client website; it must never call AlignEx using the integration bearer token from browser code. A non-React client may omit the shared UI and build a host-native UI against the same SDK services and contract.

Do not begin multiple stack implementations in parallel. Freeze the wire contract and deliver a supported Laravel reference implementation first. Add another stack only after it passes the same conformance suite.

## 3. Implementation phases

### Phase A — Freeze contracts and prerequisites

1. Publish versioned OpenAPI and JSON Schema for the current package, launch, status, result callback, and acknowledgment endpoints.
2. Mark each operation as **live** or **planned**. The current post-publish schedule/accommodation operations and integrated supervisor access are planned, not live.
3. Freeze field names, decimal formats, package hashing, callback signatures, event IDs, error responses, and idempotency rules.
4. Build language-neutral fixtures for valid/invalid packages, hash vectors, webhook signatures, duplicate callbacks, and acknowledgments.
5. Record AlignEx's active license/`api_integration` entitlement and usage-limit behavior as server-enforced requirements.

**Exit gate:** an SDK author can implement the live wire contract from OpenAPI and fixtures without relying on undocumented AlignEx internals.

### Phase B — Client schema and migrations

Implement versioned, reversible, explicitly invoked migrations for the namespaced entities in [architecture](architecture.md): subjects, question banks, questions/options, candidates, exams, assignments/papers, publications/revisions, attempt snapshots, lifecycle history, and an integration-event inbox.

- Prefix tables with `alignex_` or use an equally collision-safe namespace.
- Use stable external IDs, foreign keys, uniqueness constraints, indexes, and timestamps.
- Derive tenant ownership from the host authentication context; never trust a tenant ID from request input.
- Make migration installation opt-in and show the command and expected schema changes before running it.
- For an existing schema, require an explicit mapping adapter and validate it during installation. Reject incomplete mappings rather than guessing.
- Test clean installation, upgrade from each supported package version, and rollback. Never drop or rewrite unrelated host data.

### Phase C — Server SDK core

Provide a configuration object/environment binding for:

- `ALIGNEX_BASE_URL`
- `ALIGNEX_CLIENT_TOKEN`
- `ALIGNEX_WEBHOOK_SECRET`

Implement a server-only HTTP client with explicit timeouts, TLS verification, structured errors, rate-limit handling, safe retry policy, and request/response correlation. Do not log credentials, launch tokens, answer keys, or complete result payloads.

Add host adapters for authentication, roles/permissions, tenant scope, database transactions, queues, public HTTPS URL/proxy settings, and logging. Keep domain operations independent of the selected framework so the same contract can be reused by Node, Python, and other adapters.

### Phase D — Assessment authoring and publishing

The optional assessment module should cover candidate, subject, bank, question, option, exam, assignment, and fixed-paper workflows. Include loading, validation, empty, and error states, plus authorization checks for each host tenant.

The Laravel reference dashboard now provides create and edit flows for subjects, question banks, candidates, questions/options, and exam metadata. It archives banks and candidates rather than deleting records. Client-side edits do not mutate an accepted AlignEx package snapshot; the administrator must publish a new revision. Retries of an ambiguous publish reuse its persisted request body, and identical content does not create a duplicate accepted revision. AlignEx remains authoritative and may refuse a revision when the live exam state disallows it. This does not implement post-start rescheduling, extra time, or exam supervision.

Before publishing:

1. Validate all references, question types, marks, candidates, and candidate papers.
2. Construct the canonical package and calculate its hash using the shared vectors.
3. Persist the exact request body, hash, package identity, and local publication state before sending.
4. Submit from the server using the integration token.
5. Store AlignEx's response and reconcile ambiguous timeouts by retrying the exact same package identity and body.

Never treat an HTTP timeout as proof that publishing failed; use an identical retry or status reconciliation. A content edit is a new revision, not a modified retry. Enforce the live API's current limitations rather than exposing unsupported controls in the UI.

### Phase E — Candidate launch and delivery state

The client backend requests a one-time launch link for the eligible candidate and redirects the candidate to AlignEx. Never render or log the launch token in client-site pages, analytics, or application logs.

Use the status endpoint for reconciliation. Store AlignEx attempt IDs and state locally. Show the client-side delivery state separately from the host's own result-release state.

### Phase F — Durable result callback and acknowledgment

Implement the callback as a server-side webhook receiver, not as a browser route:

1. Read the exact raw body and verify the HMAC signature, timestamp, and matching event-ID header.
2. Insert the raw event into the client's inbox under a unique `event_id`, in a transaction.
3. Commit the inbox record before returning HTTP `2xx`.
4. After commit, call `POST /api/integrations/v1/result-deliveries/{event_id}/acknowledge` with the server-side integration token.
5. Process the inbox event idempotently, preferably through the host queue.
6. On a duplicate callback, do not repeat result side effects; acknowledge the existing event again.

An AlignEx callback `2xx` alone is not the receipt. AlignEx considers a result acknowledged only after the authenticated acknowledgment endpoint records it. If the acknowledgment call fails, keep the local event and retry the acknowledgment; AlignEx will retry the callback until it receives the ACK. The client must therefore tolerate duplicate delivery.

The client should store the callback result against its own candidate/exam identifiers and apply its own result visibility policy. Receipt does not mean the client must immediately show the score to the candidate.

### Phase G — Lifecycle and supervision

Implement only lifecycle operations that AlignEx exposes and documents as live. The schedule revisions, extra-time accommodations, assignment changes, and post-start content revision policies in [exam-lifecycle](exam-lifecycle.md) are target requirements until their API endpoints are implemented.

Keep live supervision in AlignEx. The client SDK may provide a secure handoff link and mirror allowed event summaries, but must not recreate the monitor or expose the machine token. Per-user, exam-scoped SSO/delegation and intervention APIs are prerequisites for seamless client-site supervision; see [supervision](supervision.md).

## 4. Admin UI and AlignEx branding

The SDK-provided assessment administration UI must use **AlignEx branding by default**. Branding applies to the optional administration module installed in the client website, not automatically to the candidate exam UI hosted by AlignEx.

Use semantic theme tokens instead of hard-coded colors. The initial defaults should follow AlignEx's palette:

| Token | Default |
| --- | --- |
| Primary | `#0F7A3A` |
| Primary dark | `#064E3B` |
| Accent / warning | `#F59E0B` |
| Brown accent | `#7C4A21` |
| Main text | `#0F172A` |
| Page background | `#F8FAFC` |
| Border | `#E2E8F0` |
| Success | `#16A34A` |
| Danger | `#DC2626` |
| Info | `#2563EB` |

Client developers must be able to customize the administration UI without editing vendor package files or maintaining a fork. The Laravel reference package currently exposes:

- Configurable brand name, logo URL, and semantic color tokens.
- CSS custom properties for colors, with host stylesheets able to override them through a Blade stack.
- Publishable Blade view overrides for host-native layout and form changes.

Favicon configuration, React component slots, and a shared React administration UI are not part of the Laravel reference package.

Example of the intended CSS override contract:

```css
:root {
  --alignex-color-primary: #0f766e;
  --alignex-color-primary-dark: #134e4a;
  --alignex-color-accent: #d97706;
}
```

This is a target interface, not a claim that the CSS variables or configuration file already exist. Freeze the names and override precedence before the first UI package release. Keep semantic states (success, warning, danger, informational) accessible and distinct even when a client changes brand colors. Validate contrast and keyboard/focus behavior after theme overrides.

The AlignEx-hosted candidate exam UI remains controlled by AlignEx. Client-specific candidate-facing logos or colors require a separate, explicitly designed feature and must not be implied by administration UI theming.

## 5. Admin delivery history and operations

The client-side SDK should provide a durable inbox and clear operational states for received events. AlignEx's entity Website Integrations page should show paginated result delivery history, distinguish pending / awaiting acknowledgment / acknowledged, and allow authorized entity admins to retry unacknowledged deliveries. Retrying must preserve the original event ID and payload.

Operational requirements:

- Schedule the AlignEx result retry command through Laravel's scheduler and monitor the scheduler in production.
- Surface the last HTTP status, retry count, last error, and acknowledgment timestamp without exposing webhook secrets.
- Keep package completion separate from result callback acknowledgment.
- Provide a reconciliation path through package status and the entity delivery history.
- Audit manual retry actions and scope every view/action to the credential-owning entity.

## 6. Testing and release gates

Every supported SDK must pass the shared conformance suite and framework-specific tests for:

- Fresh install, migration upgrade/rollback, tenant isolation, and authorization.
- Package validation, canonical hash, idempotent publish retry, and error propagation.
- One-time launch URL handling and status reconciliation.
- Signature validation on raw bytes, stale timestamp rejection, and event-ID matching.
- Durable inbox commit before acknowledgment, duplicate callback/ACK idempotency, ACK ownership isolation, and retries after lost ACK responses.
- Rate-limit handling, timeout behavior, secret redaction, and license/entitlement denial.
- UI loading/error/empty states, default AlignEx theme, developer theme overrides, accessibility, and host-auth integration.
- No candidate-facing correctness flags, webhook secrets, bearer tokens, or launch tokens.

Release a stack only when its package version, runtime/framework/database support, API version, migration path, security guidance, and conformance results are published in the compatibility matrix. Keep API contract versions and SDK package versions independent.

## 7. Current implementation status

| Capability | AlignEx status |
| --- | --- |
| Package publish, launch, status, signed result callback | Implemented |
| Result outbox, client acknowledgment endpoint, retries, entity delivery history/retry UI | Implemented; deployment must run Laravel's scheduler |
| Post-publish reschedule/accommodation/content lifecycle API | Specified, not implemented |
| Integrated supervisor identity handoff and monitor APIs | Specified, not implemented |
| Laravel package foundation (models, namespaced migration, canonical hash, v1 validation and API client) | Implemented and tested on Laravel 12/13 with SQLite |
| Durable signed callback inbox, ACK retry, Laravel routes and result processing | Implemented and tested on Laravel 12/13 with SQLite |
| AlignEx-branded assessment administration UI with developer overrides | Implemented and tested for Laravel Blade on Laravel 12/13 |
| Node/Python/other stack SDKs | Planned |

Do not expose planned package features as production-ready until the corresponding AlignEx API and SDK implementation has passed its release gates.
