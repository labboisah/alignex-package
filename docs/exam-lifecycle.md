# Exam lifecycle and post-publication changes

> Status: target SDK/API behavior. The package publishing, status, and launch endpoints exist today; the post-publish lifecycle endpoints in this document do not.

This specification covers the full client-side exam lifecycle: author and validate, publish, update content, reschedule, accommodate candidates, launch, adjust an active attempt, cancel, and reconcile results.

## Terminology and invariants

- **Package identity:** `(integration, package_id, revision)`.
- **Content revision:** An immutable exam/question/paper snapshot, identified by its package revision and hash.
- **Schedule revision:** A mutable, audited revision of exam availability. It does not change the package content hash.
- **Candidate accommodation:** A per-candidate duration or availability override, set before that candidate starts.
- **Active time adjustment:** An audited change to a started attempt's server-controlled deadline.
- **Closed attempt:** Submitted, auto-submitted, or disqualified.

Invariants:

1. The client website remains the source of truth. It stores its assessment content, publication state, revisions, candidate mappings, adjustments, and returned results.
2. AlignEx receives a delivery copy and owns the authoritative runtime timer and candidate attempt state while the exam is being delivered.
3. Never mutate a content revision in place. A correction creates a new revision. A started attempt remains bound to its original content snapshot.
4. Schedule/time changes are explicit lifecycle commands, not package re-publishes with a changed hash.
5. All time decisions are server-authoritative. Client clocks and client-submitted remaining-time values are never trusted.
6. Every mutation records its actor/integration, reason, idempotency key, timestamp, old/new values, affected candidates, and result.

## Current implementation versus target behavior

### Available now

- `POST /api/integrations/v1/exam-packages` creates an immutable package revision.
- `GET /api/integrations/v1/exam-packages/{package_id}/{revision}` reports package and candidate attempt state.
- `POST /api/integrations/v1/candidate-launches` requests a one-time launch link.
- A higher package revision is currently rejected if any attempt on the previous revision has started or completed. A higher revision before attempts start supersedes the previous revision.
- AlignEx has a normal administrator exam-edit route, but it is user-authenticated and permission-protected; client integration credentials cannot use it to reschedule an exam.
- AlignEx's authenticated supervisor web UI can adjust an in-progress attempt by `-180` to `+180` minutes. It cannot adjust a not-started or closed attempt and clamps the new due time to the exam's global end time.
- The supervisor's bulk **End exam** action currently updates regular attempts outside the normal result-finalization/publisher path. Forced closure may therefore leave attempts without calculated results or client callbacks; this must be fixed before integrations rely on supervisor-initiated closure.
- These supervisor controls are not exposed to client integration credentials. There is no current integration API for rescheduling or accommodation changes.

### Required target behavior

The SDK must not pretend the unavailable operations exist. AlignEx must add and test the lifecycle API before the SDK exposes those methods. Until then, clients must use the current documented package/launch/status/result workflow and make schedule/content changes in AlignEx's authorized admin UI where applicable.

## Lifecycle behavior

### 1. Draft and publish

The SDK's assessment module creates candidates, questions, options, exams, and candidate papers in the client website's namespaced schema. Validate the whole package before sending it. Save the exact serialized body, hash, package identity, and AlignEx acknowledgement locally.

An identical retry reuses the exact package identity and body. A content change is never an identical retry.

### 2. Content updates after publication

Content corrections remain possible after publication, including after other candidates have started, but are versioned rather than destructive:

- Publish a higher content revision for the same package ID.
- Preserve each earlier revision and its hash for audit/reconciliation.
- The new revision applies to candidates who have not started and to newly assigned candidates.
- Started, submitted, auto-submitted, and disqualified attempts stay pinned to their original content and paper snapshots. Do not silently replace a question or answer option underneath an active attempt.
- A candidate already started on an earlier revision cannot be silently moved to a later revision. Use an explicitly authorized retake/replacement workflow if that candidate must take corrected content.
- Keep the previous revision addressable in status/history. Do not mark an in-progress or completed revision as superseded merely because a newer revision exists.

This is the intended meaning of allowing content updates after start: the exam package can evolve for future candidates while existing attempts remain reproducible. In-place mutation of content already shown to a candidate is not supported.

The current AlignEx package importer blocks all higher revisions once any earlier attempt starts; this behavior must change before SDK documentation advertises post-start content revisions.

### 3. Candidate assignment changes after publication

Candidate enrollment is an assignment lifecycle, separate from exam content and scheduling:

- Permit adding eligible candidates after publication without republishing all questions.
- Permit withdrawing a not-started assignment. Preserve its audit and assignment history.
- A started candidate cannot be silently removed or moved to another content revision. An explicit supervisor termination/withdrawal operation is required and must preserve answers and audit history.
- A submitted, auto-submitted, or disqualified assignment is closed and immutable.
- Each assignment records its content revision, paper, schedule override, accommodation, and state.
- Batch requests must be atomic or return per-candidate outcomes; retrying a batch must not duplicate assignments or attempts.

The proposed assignment endpoints are listed below. Until they exist, clients must use a higher package revision only where the current API permits it.

### 4. Exam-wide rescheduling after publication

The selected policy is to apply a schedule update to **not-started and in-progress candidates**, while leaving closed attempts unchanged.

- Rescheduling is a schedule revision, not a content revision. It does not change `package_hash`, question content, or package identity.
- A new `starts_at` applies to not-started candidates. A candidate already in progress has already crossed the start boundary; changing `starts_at` does not rewind or restart that attempt.
- A new `ends_at` applies to not-started and in-progress candidates. Each attempt stores an effective end snapshot that can be updated under a lock.
- Rescheduling does not by itself add to an attempt's allotted duration. Its effective deadline is the earlier of the attempt's duration deadline and effective schedule end. Use the explicit time-adjustment operation to grant more duration.
- If the new end is earlier than an active attempt's deadline, the deadline is clamped to the new end and AlignEx applies its normal server-authoritative expiry/auto-submit behavior. A schedule update must not reopen a closed attempt.
- Closed attempts and their results never change.
- Reject invalid windows (`ends_at` must be after `starts_at`) and stale concurrent writes. The caller supplies the expected schedule revision; the server returns a conflict if another update has already advanced it.
- Lock the exam/package and affected attempts in a transaction so a launch/start racing with a reschedule has one deterministic outcome.
- Notify affected candidates and supervisors through the configured event/callback channel and include the new schedule revision.

### 5. Candidate-specific rescheduling

The SDK must also support moving one not-started candidate without changing everyone else's schedule:

- Record candidate-specific `starts_at` and `ends_at` overrides against the assignment/attempt.
- Apply the override only to that candidate; retain the package-wide schedule as the default.
- Permit an in-progress candidate's end-window override under the same effective-end rules as an exam-wide update.
- Reject changes to submitted, auto-submitted, or disqualified candidates.
- Require a reason and idempotency key; audit the old and new windows.

### 6. Extra-time accommodations before start

Allow a per-candidate `extra_time_minutes` accommodation after publication and before the attempt starts:

- Store it against the candidate assignment/attempt, not by changing the exam-wide duration.
- Calculate effective duration as the published base duration plus the authorized accommodation when the attempt starts.
- Snapshot the effective duration and schedule end onto the attempt; later changes to the exam default do not retroactively rewrite a started attempt.
- Validate the permitted range on AlignEx. Do not trust an SDK-only maximum.
- Require an audit reason and emit a candidate accommodation event.
- A closed attempt cannot be changed; use an explicit retake flow for a new attempt.

### 7. Active attempt time adjustment

Allow the authorized client integration to extend or adjust one in-progress candidate's server timer:

- Identify the candidate by the external candidate ID plus package identity.
- Submit a signed-integration-authenticated adjustment in minutes and a reason. Positive values add time; negative values remove time, within the AlignEx policy limits.
- Require an `Idempotency-Key` (or equivalent stable adjustment ID). Retrying the same key and body returns the original outcome; reusing a key with a different body conflicts. Never add minutes twice because an HTTP response was lost.
- Apply the update transactionally to the server-controlled due time. Clamp it to the candidate's current effective schedule end.
- Reject not-started and closed attempts. If the adjustment makes the due time immediate/past, run the normal authoritative expiry path.
- Record previous/new deadlines, adjustment minutes, integration owner, reason, and timestamp; notify the exam monitor/candidate session.

The current supervisor endpoint's `-180` to `+180` minute per-request range is the reference behavior, not an entitlement to exceed any future integration policy. AlignEx must define the API's cumulative limits and enforce them server-side.

### 8. Candidate and exam cancellation

Cancellation must be explicit and audited:

- Cancelling an exam/package prevents new launches and withdraws not-started assignments.
- In-progress attempts may finish unless an authorized supervisor explicitly terminates them with a reason.
- Cancellation never deletes package revisions, audit records, saved answers, or results.
- A cancelled or closed attempt is not reopened by rescheduling. Create an authorized retake/new attempt instead.

## Proposed integration API surface

These paths are proposals, not live endpoints. Final route names and schemas must be added to OpenAPI before SDK implementation.

| Operation | Proposed route | Scope |
| --- | --- | --- |
| Publish a new content revision | Existing `POST /api/integrations/v1/exam-packages` with a higher revision | `exam-packages:publish` |
| Add candidates after publication | `POST /api/integrations/v1/exam-packages/{package_id}/{revision}/candidates` | New `candidate-assignments:manage` |
| Withdraw a candidate assignment | `DELETE /api/integrations/v1/exam-packages/{package_id}/{revision}/candidates/{external_candidate_id}` | New `candidate-assignments:manage` |
| Reschedule an entire logical exam across its content revisions | `PATCH /api/integrations/v1/exam-packages/{package_id}/schedule` | New `exam-schedule:manage` |
| Reschedule one candidate | `PATCH /api/integrations/v1/exam-packages/{package_id}/{revision}/candidates/{external_candidate_id}/schedule` | New `candidate-schedule:manage` |
| Set/remove pre-start accommodation | `PUT /api/integrations/v1/exam-packages/{package_id}/{revision}/candidates/{external_candidate_id}/accommodation` | New `candidate-time:manage` |
| Adjust an active attempt | `POST /api/integrations/v1/exam-packages/{package_id}/{revision}/candidates/{external_candidate_id}/time-adjustments` | New `candidate-time:manage` |
| Cancel package/exam | `POST /api/integrations/v1/exam-packages/{package_id}/{revision}/cancel` | New `exam-cancel:manage` |
| Reconcile lifecycle state | Existing package status endpoint, extended with revisions, windows, accommodations, and lifecycle events | `delivery-status:read` |

Mutation requests should carry a reason and an idempotency key. Schedule requests should carry `expected_schedule_revision`. Responses should return the canonical new state and server-generated revision/operation IDs.

## Callback events

In addition to terminal result events, the target callback contract should include:

- `exam.content_revision.published`
- `exam.schedule.updated`
- `candidate.assignment.created`
- `candidate.assignment.withdrawn`
- `candidate.schedule.updated`
- `candidate.time_accommodation.updated`
- `candidate.time_adjusted`
- `candidate.supervision.event`
- `candidate.supervision.intervention`
- `exam.cancelled`
- `candidate.withdrawn`

Every event carries `event_id`, contract version, integration/package identity, affected external candidate ID where relevant, revision, effective values, and occurrence time. Supervision events should carry only the operational metadata needed by the client (for example event type, severity, action, actor reference, and time); sensitive evidence such as webcam snapshots should remain access-controlled in AlignEx and must not be copied into general callbacks by default. Existing webhook signature and durable-inbox rules still apply. A client must reconcile via status if it misses an event.

Terminal result delivery is per attempt, not a single exam-end batch. The target contract must emit one stable result event whenever an attempt reaches a terminal state—including candidate submit, timeout/auto-submit, disqualification, or an authorized supervisor end—and must make the event available for retry independently of other candidates' progress. Package completion and callback delivery are separate states.

## Local SDK schema and testing requirements

Persist at minimum:

- Current content revision and immutable snapshot hash per package revision.
- Schedule revision and current default window.
- Candidate-specific schedule overrides and pre-start extra-time accommodation.
- Per-attempt content revision, effective duration, effective window, and current due time.
- Adjustment/cancellation history and idempotency keys.
- A lifecycle-event inbox/outbox so callbacks and client-to-AlignEx operations are retry-safe.

Each stack's conformance suite must cover: rescheduling before launch, rescheduling while a candidate is in progress, schedule-update/start races, extra time before start, repeated active adjustments with the same idempotency key, closed-attempt rejection, content revision after another candidate starts, preservation of an older active attempt's content, cancellation, callback retry until explicit client acknowledgment, duplicate callback/acknowledgment handling, and entitlement revocation.

All lifecycle API operations remain bound to the integration's credential owner and require an active license plus the `api_integration` entitlement. AlignEx must apply its usage limits and audit policy server-side.
