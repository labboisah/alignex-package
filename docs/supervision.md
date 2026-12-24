# Supervision and operator access

> Status: target SDK/API behavior. The current integration API does not expose the live supervisor monitor or supervisor actions.

## Ownership boundary

The client website owns exam setup, candidate eligibility, and its business records. AlignEx owns the active delivery session: the authoritative timer and attempt state, candidate proctoring events, live monitoring, and any intervention performed through AlignEx.

The SDK must not reproduce a second live monitor with weaker or divergent rules. It may link client administrators to the corresponding AlignEx exam and mirror agreed supervision events into the client's own event inbox. AlignEx remains authoritative for event evidence and the outcome of a supervisor action.

## Current behavior

Today, the candidate exam application reports events to AlignEx. AlignEx records relevant audit/proctoring events and broadcasts monitor updates. Its authenticated supervisor UI can display attempt status, progress, suspicious-event summaries, recent events, and available evidence. The current web controls include active-attempt time adjustment, attempt reset, and ending the exam; configured tab-switch rules can also automatically disqualify an attempt.

The current integration API does not provide:

- Supervisor-user provisioning, identity mapping, or single sign-on from a client website.
- Integration-token access to the live monitor, proctoring-event history, or evidence.
- Integration-token authority to adjust time, reset/terminate attempts, or perform other supervisor interventions.
- Webhook callbacks for each live proctoring event or supervisor action.

The current result callback is not a live supervision feed. It reports a candidate's terminal result/disqualification, as described in [api-contract.md](api-contract.md).

## Recommended client-site experience

1. The client continues to create and manage exams in its own website.
2. The SDK adds an **Open supervision in AlignEx** action on the exam's administration page, carrying only a non-secret exam reference.
3. Each staff member authenticates as themselves. AlignEx authorizes that person for the specific exam and permitted role (for example, read-only observer or supervisor who may intervene).
4. Monitoring and interventions take place in the AlignEx supervisor UI. AlignEx records the actor, action, reason, and timestamp in its audit history.
5. The SDK receives signed, minimal supervision/lifecycle notifications where supported, stores them in the client's event inbox, and updates client-side status/notifications idempotently. It does not store or expose webcam images by default.

The handoff must use per-user delegated access, such as a short-lived, single-use SSO flow that maps the authenticated client user to an AlignEx supervisor identity and grants only the required exam scope. AlignEx must validate the mapping and license entitlement server-side. Until that capability exists, staff need separately provisioned AlignEx accounts and exam assignments; the SDK can only show a normal link to AlignEx, not silently sign the user in.

Never put `ALIGNEX_CLIENT_TOKEN` or the webhook secret in browser code, use a shared machine token to impersonate staff, or trust a client-supplied role/actor ID. If an embedded monitor is considered later, it must use the same per-user delegated authorization and audit rules as the hosted monitor.

## Future API and callback requirements

Before the SDK advertises integrated supervision, AlignEx must define and implement:

- A secure, short-lived per-user handoff and mapping to AlignEx supervisor identities.
- Exam-scoped, least-privilege monitor access, separate from machine-to-machine publishing and launch scopes.
- Explicitly authorized intervention commands with actor attribution, reason, idempotency, and server-side state checks.
- Signed, retryable notifications for the agreed proctoring-event summaries and supervisor interventions.
- A reconciliation mechanism for missed notifications, with evidence access separately permissioned and time-limited.
- License/entitlement checks, tenant isolation, audit retention, and tests for revoked access and cross-exam denial.

The client event inbox should deduplicate by stable event ID and retain only the information necessary for the client's audit and operational workflow. Sensitive evidence should remain under AlignEx's access controls unless a separately reviewed data-sharing contract explicitly requires otherwise.
