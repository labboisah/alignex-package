# API, credentials, and security contract

This document describes the currently implemented AlignEx API v1 behavior that SDKs must wrap. The AlignEx API remains the source of truth; SDKs must not fork or reinterpret the contract.

## Environment values

The Website Integrations page displays a one-time server-side block:

```dotenv
ALIGNEX_BASE_URL=https://alignex.example.com
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>
```

`ALIGNEX_BASE_URL` is the configured AlignEx application URL. The bearer token authenticates client-to-AlignEx API calls. The webhook secret verifies AlignEx-to-client callbacks. These values belong in server-side environment/configuration, never browser bundles, logs, or source control.

The SDK provides a callback route on the client website and reports its public HTTPS URL to the administrator. The administrator registers that client-domain URL in Website Integrations; AlignEx cannot generate a working endpoint on the client's domain.

## Current API v1 endpoints

All endpoints use the integration bearer token:

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/integrations/v1/me` | Verify credentials and read integration identity/scopes |
| POST | `/api/integrations/v1/exam-packages` | Publish an immutable exam package revision |
| GET | `/api/integrations/v1/exam-packages/{package_id}/{revision}` | Read package, attempt, and callback-delivery status |
| POST | `/api/integrations/v1/candidate-launches` | Issue a one-time candidate launch link |
| POST | `/api/integrations/v1/result-deliveries/{event_id}/acknowledge` | Confirm that the client durably stored a result callback |

Package publishing sends exam metadata, candidates, candidate-specific fixed papers, and questions/options. The current contract supports online single-choice, multiple-choice, and true/false questions. Marks are decimal strings.

The initial package publish returns `201`; an identical retry of the same integration/package/revision/hash returns `200`. Reusing a package ID and revision with different content is a conflict. Publish changes as a higher revision. Save the acknowledgement and AlignEx IDs in the client website.

The SDK must not re-issue a modified package as an identical retry. Preserve the exact request content and hash for retries.

### Current post-publish limitations

The current v1 API has no integration endpoint for rescheduling an accepted package, changing a candidate's exam window, adding extra time, or adjusting an active attempt. The current package service also rejects a higher revision once any candidate attempt for the package has started or completed.

AlignEx has a separate authenticated supervisor web action for adjusting an in-progress candidate attempt by `-180` to `+180` minutes. It clamps the due time to the exam's global end time, rejects not-started and closed attempts, and records an audit event. This is not available through the client integration token.

Do not tell SDK users that these operations work through the current API. The target integration lifecycle API is specified in [exam-lifecycle.md](exam-lifecycle.md) and must be implemented by AlignEx before SDK adapters expose it.

## Canonical package hash

For `package_hash`:

1. Omit the `package_hash` field.
2. Recursively sort object keys lexicographically.
3. Preserve array order.
4. Encode compact UTF-8 JSON without escaped slashes or Unicode characters.
5. SHA-256 the resulting bytes and encode as lowercase hexadecimal.

Every SDK implementation must pass the shared [package hash vectors](../spec/package-hash-vectors.json) before release. Do not rely on default JSON settings that differ between languages.

## Candidate launch

The client backend requests a launch URL using the published `package_id`, `revision`, and `external_candidate_id`. The returned URL is single-use and expires after five minutes or at the exam end time, whichever comes first. The client redirects the candidate to AlignEx and must not log or expose the launch token elsewhere.

The target lifecycle contract will use the candidate's effective schedule end when calculating launch expiry. A reschedule does not make an already issued link reusable; request a fresh one-time link after a schedule change.

## Result callbacks

In the normal candidate submission flow, AlignEx POSTs JSON to the registered callback endpoint **for each candidate attempt** when that attempt is submitted, auto-submitted, or disqualified. It does not wait for every candidate to finish or for the exam package as a whole to end. A candidate who submits early can therefore have a result delivered while other candidates are still taking the exam. An attempt that remains open has no terminal result event yet; it receives one when it is eventually submitted, auto-submitted, or disqualified. Completion events contain result fields; disqualification events do not contain scores.

The result event is created when AlignEx finalizes the individual attempt and is delivered asynchronously to the registered callback. Delivery can be retried, so treat callbacks as **at-least-once**: deduplicate by `event_id` and apply results idempotently. After committing the event to its durable inbox, the client backend must acknowledge it with `POST /api/integrations/v1/result-deliveries/{event_id}/acknowledge`, authenticated with the integration bearer token. The endpoint is idempotent and only accepts event IDs belonging to that integration; it has a separate 1,200-request/minute limit to support exam completion bursts. AlignEx keeps retrying until this explicit acknowledgement is recorded; a callback HTTP `2xx` alone means only that the endpoint responded.

AlignEx persists the full callback payload in its result-delivery outbox. It records callback attempts, last HTTP status/error, and acknowledgment time. Existing deliveries that were marked delivered before acknowledgments were introduced retain that state as acknowledged during migration. Failed or unacknowledged deliveries are retried with backoff by `php artisan client-apps:publish-results`, scheduled every minute by the AlignEx application scheduler. The deployment must run Laravel's scheduler for that schedule to execute. Exam/package completion and callback acknowledgment are separate states.

The status endpoint reports `not_queued`, `pending`, `awaiting_acknowledgement`, or `acknowledged` for result delivery. Receiving a result callback is not itself a candidate-facing result release; the client website applies its own result visibility/release policy.

The entity-scoped Website Integrations page provides paginated delivery history, including exam/candidate references, send attempts, last HTTP status, errors, and acknowledgment state. Entity administrators can manually retry any unacknowledged delivery; retries reuse the same event ID and stored result payload.

**Current forced-end limitation:** the supervisor's bulk **End exam** action currently bypasses the normal per-attempt result finalization/publisher path for regular attempts. Do not assume those forcibly closed attempts will produce callbacks or calculated results. AlignEx must route forced closures through a per-attempt finalizer and enqueue delivery before client integrations rely on this case.

The SDK callback handler must:

1. Read the exact raw request body.
2. Parse `X-AlignEx-Signature` in `t=<unix timestamp>,v1=<hex hmac>` form.
3. Reject stale timestamps and compare the HMAC-SHA256 in constant time. The signed bytes are `<timestamp>.<raw body>`, using `ALIGNEX_WEBHOOK_SECRET`.
4. Verify `X-AlignEx-Event-Id` matches the body's `event_id`.
5. Persist an inbox record with a unique event ID before returning `2xx`.
6. After that commit, call `POST /api/integrations/v1/result-deliveries/{event_id}/acknowledge` using the integration bearer token. Retry acknowledgment if the API call fails; the inbox uniqueness constraint makes repeated callbacks safe.
7. Process the event idempotently, preferably through the host queue. Duplicate events must not duplicate result side effects.

AlignEx retries unsuccessful or unacknowledged deliveries. The callback endpoint should return success only after durable persistence; process the stored event asynchronously where possible.

The Laravel reference package registers `route('alignex.webhooks.results')`, stores each raw signed event in its namespaced `alignex_result_events` inbox before calling the acknowledgment endpoint, and exposes `AlignExResultReceived` for host-side processing. It provides `alignex:results:retry-pending` for failed/lost local processing jobs. Host result handlers must still apply the event idempotently using `event_id`.

Current callbacks cover terminal attempt results only. They do not stream each answer or live proctoring event. The lifecycle API must add signed, idempotent events for schedule changes, candidate schedule/accommodation changes, content revision acceptance, cancellation, and the agreed supervision-event mirror. Event IDs must be stable across retries; callback consumers must be able to reconcile missed events through the package status endpoint or a future supervision read API.

Supervision is handled separately from result callbacks. Current integration credentials cannot read the live monitor or invoke supervisor actions. See [supervision.md](supervision.md) for the current boundary and recommended future operator-access design.

## License and errors

The integration owner must have an active license and the `api_integration` entitlement. AlignEx enforces this at issuance/rotation and on each API request. Existing integration tokens do not bypass later license or entitlement changes.

SDKs should preserve the HTTP status and structured error from AlignEx, surface actionable messages, and distinguish authentication, entitlement, validation, conflict, and rate-limit failures. Never turn a failed API request into a success-shaped local state.

The AlignEx API currently limits package bodies to 10 MiB and package publishing to 10 requests per minute per integration. SDK retry behavior must honor rate limits and must not blindly retry non-retryable validation/conflict responses.
