# Architecture and data ownership

## System boundary

The client website remains the system of record. Its administrators and business workflows own candidate eligibility and assessment content. The installed SDK runs inside that website and uses its database, authentication, authorization, queue, and deployment lifecycle.

AlignEx receives an immutable exam package as a delivery copy, runs the online examination, and returns result events to the client website. The client website stores the returned result against its own candidate and exam records. SDK code and schema are installed in the client's environment; this does not transfer ownership of client records to AlignEx.

AlignEx may retain operational delivery records required to run an active examination, audit sensitive activity, and deliver/retry callbacks. Retention and deletion rules for those operational copies must be specified separately; do not imply that SDK installation deletes or replaces client data.

## Package responsibilities

The SDK family should provide these shared capabilities through framework-specific adapters:

- Versioned migrations and namespaced assessment tables.
- Models/entities, validation, and conversion to the AlignEx exam-package contract.
- Backend routes/services for publishing packages, checking delivery status, and requesting candidate launch links.
- Authentication and tenant-scope hooks that integrate with the host website.
- An inbound result webhook route with signature verification, durable event storage, idempotent processing, queue support, and an authenticated AlignEx acknowledgment after persistence.
- A secure supervision handoff to AlignEx, with local event mirroring where supported; the SDK must not expose machine credentials or recreate AlignEx's live proctoring authority.
- A standard assessment-management module where supported, so a new client does not have to build question-bank and exam authoring from scratch.
- An optional assessment-admin UI that uses AlignEx branding by default and exposes supported theme/layout/component overrides without requiring a package fork.
- Extension points for host-specific business rules without changing the wire contract.

An SDK installer must never run destructive schema changes automatically. Migrations are reviewed and run using the host framework's normal migration process.

## Client-side logical schema

The first schema version should provide these namespaced logical entities in the client website. Exact SQL types, indexes, constraints, and migration order are to be frozen in versioned schema files before an SDK release.

| Entity | Minimum data and relationships |
| --- | --- |
| Subjects | Stable local ID, external ID, name, status, timestamps |
| Question banks | Stable local ID, external ID, subject reference, name, status |
| Questions | Stable local ID, external ID, bank reference, type, prompt, marks, status |
| Question options | Stable local ID, external ID, question reference, text, correctness flag, order |
| Candidates | Stable local ID, external candidate ID, candidate number and required identity fields |
| Exams | Stable local ID, external exam ID, title, category, delivery mode, dates, duration, attempt limit, pass mark, timezone, content and schedule revisions |
| Candidate assignments and papers | Exam/candidate references, question order, option order, assignment status, per-candidate schedule and extra-time accommodation |
| Package publications | Package ID, content revision/hash, schedule revision, AlignEx exam ID, publish state and timestamps |
| Schedule/time adjustment history | Actor, reason, idempotency key, previous/new values, effective time and outcome |
| Attempt content/timing snapshot | Content revision, effective start/end, effective duration and server-calculated due time captured for each attempt |
| Integration event inbox | Unique event ID, event type, raw payload, signature verification state, processing state and timestamps; includes result and future supervision/lifecycle events |

Assessment tables should use an `alignex_` prefix or an equivalently collision-safe namespace. Tenant ownership must be derived from the host application's authenticated context; it must not be accepted from an untrusted request body. A single-tenant installation may use a fixed tenant context.

Correctness flags are required in the server-side question store to publish the package. They must never be included in candidate-facing responses or rendered in the exam UI.

For an existing client website, the preferred path is to use the SDK schema. A supported adapter may map compatible existing models, but it must satisfy the same validation and package contract. Do not create one-off payload formats per client.

## End-to-end flow

1. A licensed entity administrator creates credentials on the existing AlignEx Website Integrations page and registers the HTTPS callback URL supplied by the SDK installation.
2. The administrator copies the one-time `ALIGNEX_BASE_URL`, `ALIGNEX_CLIENT_TOKEN`, and `ALIGNEX_WEBHOOK_SECRET` values into the client website's server-side environment.
3. The SDK migrations are run in the client website. The installer connects its assessment module to host authentication and tenant scope.
4. Client administrators create or import candidates, questions, papers, and exams using the SDK module or a supported adapter.
5. The client backend validates and publishes an immutable content revision to AlignEx. It saves the acknowledgement and AlignEx identifiers locally.
6. With the current live API, a published package is an immutable delivery snapshot; changes that need new content require a higher revision, and AlignEx rejects replacement once an attempt has started. Rescheduling and candidate-specific accommodations are future lifecycle operations, not currently available integration calls.
7. When an eligible candidate is ready, the client backend requests a one-time launch link and redirects the candidate to AlignEx.
8. Client staff open AlignEx supervision for the relevant exam using individual, exam-scoped supervisor access. The SDK may provide the link/context, but must not pass the integration bearer token to the browser.
9. AlignEx delivers the exam and owns live monitoring and interventions. It POSTs signed result events today; signed lifecycle/supervision events are a target capability and must not be assumed available yet.
10. The client SDK verifies and persists each event before acknowledging it, then updates the client's own records idempotently.

All package publishing, credential use, launch-link creation, and callback processing are server-to-server operations. Do not expose bearer tokens, webhook secrets, correct answers, or launch tokens to browser code.

## Licensing and tenant security

Each integration credential is permanently bound to the AlignEx entity that issued it. The request cannot choose or override that owner.

AlignEx must enforce the `api_integration` feature entitlement:

- Before credentials are created or rotated.
- On every authenticated integration API request, including status and launch requests.
- During package acceptance and any other asynchronous or deferred operation that consumes entitlements.

AlignEx must also enforce the owner's active license and applicable monthly limits. SDK-side checks may provide helpful errors, but AlignEx remains authoritative because client-installed code can be modified or bypassed.

When an entitlement is absent or revoked, the integration must stop receiving protected API access. The SDK should surface the server error clearly and must not queue a successful-looking local publish result.

## Post-publication lifecycle rules

The package contract distinguishes content from operational controls:

- A content revision is immutable and identified by package ID, revision, and hash. Publish changed questions or papers as a later revision.
- A schedule revision changes availability without changing the content hash or consuming a new exam-content revision.
- Candidate-specific schedule overrides and extra-time accommodations are stored separately from shared exam defaults.
- Every attempt pins the content revision and effective timing it started with. Later publication or scheduling changes must not rewrite a started or closed attempt's question/paper snapshot.
- Rescheduling applies its new start window to not-started candidates and its new end window to both not-started and in-progress candidates. A separate time adjustment changes an individual active attempt's server deadline.
- Submitted, auto-submitted, and disqualified attempts are immutable. Corrections after closure require a separate authorized retake/correction workflow.

The detailed command semantics and current implementation gaps are in [exam-lifecycle.md](exam-lifecycle.md).

Supervision ownership, current limitations, and the target operator-access flow are defined in [supervision.md](supervision.md).

The phased SDK build, UI branding defaults and overrides, and release gates are defined in [implementation-guide.md](implementation-guide.md).
