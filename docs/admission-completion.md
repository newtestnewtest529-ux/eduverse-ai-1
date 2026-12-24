# Admission completion and fee plans

Open **Operations > Admissions > Review**. Owners and workspace admins can complete admissions when the Admissions module is enabled.

## Staff workflow

1. Read the completion checklist. Accept required documents or request corrections before admission. An email belonging to an inactive account or a non-learner account must be resolved first.
2. Choose **Admit and enroll**, a section matching the application year and grade, and an enrollment date. New learners also need a unique student number, a temporary password and required learner supplemental fields. Existing active learner accounts are reused; their passwords are not replaced.
3. Optionally select an available fee plan when Finance is enabled. Choose start/issue dates and click **Review admission fee schedule**. Review exact totals and installment dates, complete any invoice supplemental fields, and confirm the schedule. Changing the plan or dates clears the earlier review.
4. Click **Complete admission**. Learner creation, learner supplemental values, enrollment, decision history, fee assignment and installment invoices share one transaction. A failure rolls the complete operation back. Required documents, section capacity, closed academic years, current plan revisions, role/workspace boundaries and Finance entitlement are checked on the server.
5. The completed view shows enrollment and fee-assignment references, with actions to open Learning and Fee plans. No payment is collected during admission. Learners see created invoices through their existing authorized Finance view.

Rejection requires a note and does not create enrollment or invoices. Finance is optional: institutions with Admissions but without Finance can admit learners without a fee plan. No available plan or a plan-list loading error does not silently select a plan.

## API and retry behavior

- `GET /api/v1/admissions/{id}` adds `completion`: account requirements/conflicts, existing learner ID, Finance availability and the saved fee-assignment ID.
- `POST /api/v1/admissions/{id}/fee-quote` accepts `plan_id`, `revision`, `start_on` and `issued_on`. It calculates a schedule for a submitted applicant without creating a learner or financial records.
- `POST /api/v1/admissions/{id}/decision` retains admission-only/rejection requests. New optional properties are `request_key`, learner `custom_forms`, and a confirmed `fee_plan` containing plan/revision/dates and invoice `custom_forms`.
- A fee-bearing decision requires a stable request key. An identical completed request returns the original enrollment and assignment with `replayed: true`; changed content or another key conflicts. The UI keeps one key while reviewing an application. On a lost response, retry from the same open form; after reloading, inspect the application outcome before taking another action.
- Request verifiers are stored using a slow salted password hash over canonical request contents. Temporary passwords and raw reusable request digests are not stored in decision receipts.
- Fees use the same shared assignment service and dedicated tenant fee-write lock as the standalone Fee plans module. Lock acquisition precedes enrollment and financial writes. Each assignment keeps immutable terms and uses the ordinary invoice/payment ledger.

Migration `000069` adds the admission decision receipt and fee-assignment reference. OpenAPI describes all 230 versioned operations. Generate these additions with `python scripts/document-admission-completion.py` after the enquiry and fee-plan documentation generators.

## Learning handoff

Academic section enrollment does **not** grant every course automatically. After admission, use **Assign learning courses** to review and grant selected published courses. Existing direct and batch enrollment in Learning remain available. See [reviewed course access](admission-course-access.md). Course authoring/access, lesson completion, assignments, grading and assessments retain their existing permissions. Opening the Learning shortcut itself grants no access and changes no course memberships.

The present release does not implement an admission-to-course mapping policy, provider payments, recurring billing jobs, refunds, automatic guardian account linking or automatic student credential delivery. Staff must share account access through an approved secure process. See `learning-delivery.md` for the audited Learning status and next work.

## Verification

`tests/admission-completion.test.mjs` covers quote isolation, document gating, precise dates/totals, unconfirmed schedules, concurrent sessions and safe retries, changed-request conflicts, required learner/invoice field rollback, stale/archived plans, capacity failure, Finance entitlement, learner role denial and a 390-pixel browser workflow through Learning navigation. Successful admission responses are checked against OpenAPI. These scenarios supplement the existing admission, enquiry, fee-plan, dynamic-form and Learning API tests; they do not establish every device or production capacity.

Local release evidence (29 November 2026): all 33 reported tests passed in `tmp/admission-completion-release.log` (admission completion, existing API, enquiries and fee plans). All 18 admission/dynamic-form scenarios passed in `tmp/admission-completion-final.log`; the five admission scenarios overlap the first run. Two focused existing browser workflows passed in `tmp/admission-learning-browser.log`: mobile attendance/public admissions/document exchange and course authoring/learner assessment/gradebook/fees. The final mobile schedule layout check also passed (`tmp/admission-mobile-final.log`), and its screenshot was visually inspected. All 111 live core API exchanges passed payload validation; all 230 routes have matching contracts; modified PHP files passed syntax checks. The complete historical browser suite and production load tests were not rerun.
