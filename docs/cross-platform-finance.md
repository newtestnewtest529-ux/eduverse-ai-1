# Website and mobile finance alignment

Invoice authoring and invoice-register exports use the same versioned API, tenant/role authorization and financial rules. This change validates these workflows and affected handoffs; it does not certify complete website/mobile parity across the entire LMS.

## Implemented

- Website invoices now require review of learner, dates, itemized charges, exact total and supplemental answers before issuing. Search returns up to 50 matching learners.
- Website creation uses the existing actor/workspace-bound request_key receipts. Unknown outcomes lock the reviewed request. Closing/reopening within the same page permits an exact retry, without duplicate invoices, alerts or supplemental entries. Reload warns while a receipt is unconfirmed. Pending details are page memory, not durable offline storage.
- Confirmed saves remain visible and offer Open saved invoice. Rejected requests can reopen the editor with base fields and same-version supplemental answers retained. Changed form versions require current answers.
- Account/tenant changes block stale invoice writes. Explicit reviewed custom_forms payloads are preserved by the shared form collector instead of being silently replaced on retry.
- Website invoice exports now review workspace, format and all-page scope before downloading. They retain individual currencies, enforce CSV/Excel 10,000-row and PDF 500-row server limits, and verify MIME, signatures and a streamed 16 MB limit. Empty registers do not export. Account/screen changes cancel late downloads.
- Existing learner/guardian report permissions remain server-scoped. Mobile report navigation currently targets finance managers; wider role-by-role screen parity remains a separate audit item.

## Validation

Five new parity journeys passed at 390px and 1440px. Existing invoice exports/guardian permissions, shared creation/retry contracts and finance reports API tests passed. Affected course/assessment/gradebook/fees integration, fee-plan-to-finance handoff, visual builder/learner supplements and atomic core supplements passed. Browser tests use direct localhost connections; earlier timeouts disappeared with the same no-proxy setting as mobile QA.

The unchanged mobile invoice and finance-report browser suites passed four and five journeys respectively against the same API. All 342 API operations still match OpenAPI. No mobile native dependency or APK was changed. Physical Android/iOS behavior remains unverified.

Evidence: `tmp/finance-web-parity/report-390.json`, `report-1440.json` and `validation.json`. The mobile runner includes this website regression for future runs (37 suites); a full 37-suite run was not performed in this change.

## Future changes

For each new feature, keep business rules, required fields, subscription/role permissions and retry contracts in the shared API; provide appropriate responsive website and native mobile entry points, and test both clients. Record actual parity gaps rather than assuming API availability proves every screen exists.

## Payment ledger follow-through — 24 December 2026

Website and native payment-ledger exports now share applied filters, UTC date semantics, tenant/role scope, CSV naming, review and 10,000-payment/16 MB limits. The native register adds filter reset and invoice Back navigation. All 39 automated suite areas passed after a Chrome infrastructure retry. See [native ledger documentation](../mobile/PAYMENT-LEDGER.md). APK upload awaits explicit Expo EAS approval; physical validation is still pending.
