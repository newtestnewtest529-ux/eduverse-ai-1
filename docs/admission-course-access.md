# Reviewed course access after admission

A workspace owner/admin opens **Admissions > Review an admitted learner > Assign learning courses**. Admissions must be enabled. Learning remains a basic module; this workflow does not require Finance and does not tie course access to payment.

## Staff workflow

1. Complete admission first, including its active section enrollment and learner account.
2. Open Assign learning courses. Search published courses and use 25-row pages. Existing course memberships are checked and disabled so staff can distinguish them from new access.
3. Select up to 25 courses across pages, click Review selected courses, inspect the titles and explicitly confirm access. Changing the selection clears confirmation. Refresh course selection clears all selections and fetches current review tokens.
4. Grant course access. All selected courses are validated before writes. New memberships, receipt and audit record are committed together. Existing memberships keep their original enrollment timestamps.
5. The refreshed view marks saved courses Already enrolled. The learner sees the selected published courses in My learning. Unselected, draft, archived and foreign-workspace courses are not granted by this operation. A single in-app notification is created when new access is added.

The dialog lists the five latest receipts for this application. These are historical actions, not proof of current entitlement: a later course archive/delete or other membership change can affect current learner access. Existing direct and batch course enrollment remain available in Learning.

## API behavior

- `GET /api/v1/admissions/{id}/courses`: active admitted learner, paginated published courses (`page`, optional `search` up to 100 characters), current membership flags, review tokens and five recent assignment receipts.
- `POST /api/v1/admissions/{id}/courses`: `request_key` (8-64 safe characters), `confirmed: true`, and one to 25 unique `{id, review_token}` objects.
- Review tokens cover the course identity, title, description, publication state, instructor and modification timestamp. New writes recheck current values under course locks; changed/unpublished selections return a conflict and require refresh/review. Tokens grant no permission by themselves.
- Requests are tenant/manager scoped and require an admitted application, active admission enrollment and active learner account. Requests for submitted/rejected applications are refused. Teachers, learners, guardians and deployment operators without a workspace manager role cannot use this administrative flow.
- The receipt key is unique per tenant/application. Identical retries return the first receipt and do not recreate memberships or send another alert. Reusing a key with a different normalized course selection conflicts. A new request for existing memberships returns `already_enrolled: true` without replacing timestamps.
- Application, account/enrollment and course reads use transaction locks. Course locks use ascending IDs. Failure rolls back the entire selected group. Current membership reads use locking queries rather than stale transaction snapshots.

Migration `000070` adds the tenant-scoped assignment receipt table. The two operations bring route coverage to 232. Generate OpenAPI additions with `python scripts/document-admission-courses.py` after the other admission documentation generators.

## Boundaries and validation

This is an explicit access-grant workflow, not an automatic admission/section-to-course mapping policy. It does not revoke memberships, define withdrawal/expiry rules, sell course access, collect payments, enroll every course automatically, deliver credentials or provision managed media/live classrooms. Those policies and integrations remain separate work.

`tests/admission-courses.test.mjs` checks manager/tenant/module boundaries, selected-only learner access, stale/foreign/unpublished rollback, invalid selections, incomplete admission denial, existing memberships, concurrent sessions and idempotent replay after a later archive. Search/pagination tests exclude drafts. A 390-pixel browser scenario changes a reviewed selection, confirms again, simulates a committed request with a lost response, retries and verifies one receipt with one selected course. Captured successful responses are validated against OpenAPI. These tests do not establish every browser, unrestricted scale or production capacity.

Local release verification (29 November 2026): all five new assignment scenarios passed, including malformed/oversized request checks and 16 captured response contracts (`tmp/admission-courses-final.log`). All 30 existing admission, Learning, enquiry and API regression tests passed (`tmp/admission-courses-regression.log`). The existing 111 live core API exchanges passed payload validation; all 232 versioned routes have matching OpenAPI entries. New PHP files passed lint, and the 390-pixel screenshot was visually inspected (`tmp/admission-courses-qa/mobile.png`). The complete historical browser suite and production load tests were not rerun.
