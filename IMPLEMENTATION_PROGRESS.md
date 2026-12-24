# Implementation progress

This log tracks completed implementation phases and their pushed commits. Update it in the same phase commit so the repository records what changed, how it was validated, and what remains.

## Confirmed scope

- Implement the Laravel reference SDK first.
- Target only the currently live AlignEx API. Post-publish lifecycle operations and integrated supervision APIs remain out of scope until AlignEx exposes them.
- Push each completed phase as a separate commit directly to `main`.
- The client website remains the system of record. The SDK installs and owns only its namespaced client-side schema and integration code.

## Phase status

| Phase | Scope | Status | Commit |
| --- | --- | --- | --- |
| 0 | Bootstrap the GitHub repository, consolidate the existing package specifications, and establish this progress log | Complete | `3d91f32` |
| 1 | Laravel package foundation: Composer metadata, configuration, API client, validation, migrations, and core services | Complete | `a9cc305` |
| 2 | Laravel routes, candidate launch/status, signed callback inbox, result acknowledgment, and retry behavior | Complete | `134e6d0` |
| 3 | AlignEx-branded assessment administration UI with documented developer theme overrides | Complete | `67ae23b` |
| 4 | Conformance/feature tests, install and upgrade guidance, release validation, and compatibility notes | Complete for Laravel 12/13 + SQLite | `2ec6ffa` |

## Phase entries

### Phase 0 — Repository bootstrap

- **Started:** 2026-12-24
- **Scope:** Preserve the existing GitHub `main` history, integrate the local implementation specifications, and publish this progress log.
- **Validation:** Documentation link targets exist; staged `git diff --check` passed.
- **Outcome / commit:** Local specifications were committed as `c3892a6`; the Phase 0 completion log was pushed as `3d91f32`.
- **Follow-ups:** Pending.

### Phase 1 — Laravel package foundation

- **Started:** 2026-12-24
- **Scope:** Create a Composer package that can be installed into a Laravel host application without coupling to the AlignEx application.
- **Validation:** Composer metadata validation passed; Laravel 13 package tests passed (10 tests, 27 assertions); PHP syntax checks and migration install/rollback tests passed.
- **Outcome / commit:** Composer distribution metadata, Laravel provider/config, API client, canonical package hashing, strict contract validation, tenant-aware assessment models, and reversible `alignex_*` migrations are implemented. The package is installable from the repository's `main` branch during development. Pushed as `a9cc305`.
- **Follow-ups:** Signed result callback routing, durable result inbox processing, and retry recovery are Phase 2.

### Phase 2 — Result callback and delivery integration

- **Started:** 2026-12-24
- **Scope:** Register the client-site signed callback route, persist results to a durable unique inbox, acknowledge after commit, and provide safe retry behavior.
- **Validation:** Composer metadata validation passed; Laravel package tests passed (21 tests, 67 assertions); PHP syntax checks passed for 30 package files; tests cover raw-body signatures, stale/replayed/mismatched callbacks, durable ACK failure, duplicate delivery, queue recovery, and migrations.
- **Outcome / commit:** Namespaced result inbox, HMAC verification, result event job/event, explicit ACK flow, pending-event retry command, and route configuration are implemented. Pushed as `134e6d0`.
- **Follow-ups:** Phase 3 adds the optional branded admin experience and host-auth/theme extension points.

### Phase 3 — Assessment administration UI

- **Started:** 2026-12-24
- **Scope:** Add a host-authenticated, tenant-scoped Laravel UI for managing assessment data and publishing/monitoring current-API exam packages, with AlignEx branding and documented overrides.
- **Validation:** Laravel package suite passed (29 tests, 128 assertions); strict Composer validation passed for the repository and package; PHP syntax checks passed for all package PHP files; staged `git diff --check` passed.
- **Outcome / commit:** AlignEx-branded Blade administration, host-auth and tenant resolver hooks, create/edit flows for assessment records, fixed-paper exam creation, safe package publishing/retry/status, candidate launch, and exact revision snapshots are implemented. Published `67ae23b`.
- **Follow-ups:** Lifecycle and supervision actions remain unavailable until AlignEx exposes the corresponding APIs.

### Phase 4 — Conformance and release validation

- **Started:** 2026-12-24
- **Scope:** Verify install/upgrade paths, supported Laravel compatibility, API conformance and security boundaries; publish accurate release guidance and a compatibility matrix.
- **Validation:** CI passed Laravel 12 on PHP 8.2 and Laravel 13 on PHP 8.3 (32 tests, 137 assertions per job). The same supported Laravel versions passed locally on PHP 8.5. Strict Composer validation passed for both distribution manifests, Composer audit found no advisories on the Laravel 13 dependency set, and PHP syntax checks passed for 50 package files.
- **Outcome / commit:** Shared UTF-8/canonical-hash fixtures, upgrade migration coverage, launch-response identity/expiry validation, installation/compatibility guidance, and the CI matrix are published in `d0ad608`, `689d6ea`, and `2ec6ffa`. Laravel 11 was removed from supported constraints after Composer's security-advisory policy blocked its framework dependency; no advisories were suppressed.
- **Follow-ups:** SQLite is the only database covered by automated tests. MySQL and other drivers are not release-certified; the package documentation states this limitation. The SDK remains limited to currently live AlignEx APIs.
