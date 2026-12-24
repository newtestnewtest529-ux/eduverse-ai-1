# Fee plans and installments

Open **Operations → Fee plans** (`/portal/fee-plans`). Owners, workspace admins and accountants can manage plans when Finance is enabled. Learners and guardians continue using their existing authorized Finance/Family invoice views; the administrative plan APIs are not exposed to them.

## Workflow

1. Create a named plan, choose INR/USD/EUR/GBP and enter one to 24 installments. Every installment needs a label, a positive decimal amount and a due-day offset from 0 to 1095. Offsets must be equal or increasing.
2. Save the plan. Edits are revision-protected; existing assignments retain their original schedules.
3. Find an active learner, choose a plan start date and invoice issue date, and select **Review installment schedule**. Search is bounded to 50 learner matches.
4. Review the server-calculated learner, amounts, dates, currency and total. Complete any required invoice custom forms; these additional values apply to every installment. Confirm the schedule and create the installment invoices.
5. The saved assignment shows original terms plus current invoice balances. **Open invoice** navigates to the existing Finance invoice dialog, where authorized staff can record offline payments, download receipts and use existing reversal/void rules.

All invoices are created together in the confirmed operation. Due dates use calendar-day offsets from the selected start date; 30 days is not a calendar-month recurrence. Plan and issue dates must fall between 2000 and 2100, and no generated due date can precede the issue date. This release does not run recurring invoice jobs or charge a card/bank account. Payment gateways, automatic collection, calendar-month billing cycles, reconciliation, provider refunds, late-charge policy, taxes and concessions are separate capabilities.

## Consistency and access

- Amounts use the shared integer-minor-unit Money service. JSON decimal strings or whole-number integers are accepted; JSON floats, excessive precision, zero/negative amounts and totals above the supported bound are rejected.
- Each assignment stores an immutable reviewed snapshot and the plan revision. Editing or archiving a plan does not rewrite, delete or void existing invoices. After the first assignment, changing the plan currency requires creating a different plan.
- A stable request key protects retries. Identical retries return the saved assignment; changed details using that key conflict. A second key cannot create the same plan/learner/start-date assignment again. An authorized retry can retrieve an existing assignment after its plan is archived, but archive blocks new assignments.
- Assignment, all invoice/item rows, additional form values, links, audit events and one in-app learner notification save in one transaction. Invalid required custom data rolls everything back. No payment-provider transaction is implied.
- Dedicated `fee_plan_locks` rows serialize fee-plan writes per tenant without taking an exclusive lock on shared tenant records. Current locking reads protect retry/revision checks and currency changes. Concurrent assignment and currency-edit scenarios are tested. This is a correctness boundary, not a measured high-throughput claim.
- Assignment reads use a consistent database snapshot and the shared balance calculation, so payments, reversals and void states follow the existing ledger rules. Tenant, Finance-role and module checks remain server-side.
- Saved assignments are historical records. This release has no bulk unassign/delete action; adjustments to actual invoices use the existing audited Finance operations.

## API

The versioned endpoints are:

- `GET/POST /fee-plans`
- `GET/PUT /fee-plans/{id}`
- `POST /fee-plans/{id}/quote`
- `POST /fee-plans/{id}/assign`
- `GET /fee-plans/{id}/assignments`
- `GET /fee-plans/assignments/{id}`

`GET /fees/students?search=...` provides a bounded lookup for this workflow. Omitting `search` preserves the older full-list contract. OpenAPI generation is in `scripts/document-fee-plans.py`; route coverage now includes 229 operations. Migrations 000067–000068 create plans, assignment snapshots, invoice links and the dedicated write-lock table.

## Verification

`tests/fee-plans.test.mjs` covers decimal/date validation, exact totals, workspace and role boundaries, module grants, retry conflicts, immutable snapshots, duplicate prevention, required-custom-form rollback, concurrent requests from different sessions, currency-edit races, payment/reversal balances, archive behavior and the mobile browser assignment-to-invoice workflow. Captured successful responses are validated against OpenAPI. Real provider/webhook settlement, bulk assignment, long-running recurring jobs, production load and jurisdiction-specific accounting rules are not established by these checks.

Local verification on 29 November 2026: all five fee-plan scenarios passed, including the concurrent currency-edit/assignment race. The combined regression reported 41 passing tests with no failures (`tmp/final-builder-regression.log`); 20 captured fee-plan response contracts passed validation.
