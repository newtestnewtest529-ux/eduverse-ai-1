# Enquiry to admission

This release connects a deliberately published dynamic form to staff enquiry handling, application creation, document review and the existing enrollment decision. It does not connect Meta accounts or send WhatsApp, SMS, marketing or email messages.

## Start receiving enquiries

1. In **Custom forms → Form builder**, use the **Course enquiry** template or create a standalone form. Publish the internal form version.
2. Open **Public enquiry link**. Select the exact fields to expose without sign-in. Name and email require unconditional text/email mappings; phone and program are optional mappings. Set the public URL name, consent explanation and optional UTC expiry, then enable and save.
3. Preview the public `/enquire/{workspace}/{name}` page before sharing its URL. It works without an account and supports guided sections and a final review. Publishing a newer internal schema pauses the public link until a manager reviews and republishes its configuration. Archiving, unassignment, workspace suspension, expiry or disabling admissions also removes public availability.

Only ordinary fields editable/viewable by the full internal form audience are eligible. Restricted fields, uploads, references and repeatable groups cannot be exposed. Condition dependencies must also be selected. Profile prefill is stripped. Public answers are validated against the approved published version; they are saved as enquiries, not authenticated custom-form submissions. Consent to enquiry follow-up is required; optional marketing consent is separate and unchecked by default. Both the exact consent wording and consent time are retained. Public-page progress is not saved before submission.

The public API returns a random receipt reference, never an internal enquiry ID or an existing contact's status. Identical request-key retries return the same receipt. Conflicting reuse rejects the request. Repeated active enquiries with the same normalized name, email, program and publication share one enquiry without overwriting the first answers; receipts remain separate. Different learners sharing a parent's email remain separate when their supplied contact names differ. Staff must confirm who the actual learner is during conversion. Source is a supplied label, not verified campaign attribution.

Public reads are limited to 120 per IP per five minutes, submissions to 60 per IP per five minutes and successful transactional submission attempts to 500 per institution per five minutes. A honeypot, body/schema limits and server validation provide additional bounds. CAPTCHA, verified-contact OTP, automatic spam scoring, invitation-only links, QR generation and cross-origin embedding configuration are not implemented here.

## Work the enquiry pipeline

Open **Enquiries & counselling** under Operations. Owners/admins see their institution's enquiries and can assign an active owner, admin or teacher. Teachers see and update only enquiries explicitly assigned to them. Assignment selection currently lists up to 100 active staff. All listed follow-up times are UTC.

Use `new → contacted → counselled`, with a note for each stage change. Add a follow-up time and use **Only follow-ups due now** to find work needing attention. This is a due-work list, not a scheduled notification service. Enquiries can close, or reopen as new if no conflicting active enquiry exists. Assignment and counselling events remain in history. Unsaved notes and application edits have navigation/close guards, and write controls are disabled during saving or uploads. Revision guards reject stale updates; publication and enquiry locks protect concurrent changes.

After counselling, a manager selects **Prepare application**. Verify the learner's name and email separately from the enquiry contact, choose an academic year that is not closed, enter the grade/program level, optional guardian details and required document types. Any assigned admission custom forms load here too.

Conversion saves the application, guardian, supplemental form values, enquiry link and conversion event in one transaction. Invalid required custom fields roll the entire conversion back. The same conversion payload can retry or race safely and returns one linked application; different details on an already converted enquiry conflict. An existing submitted/admitted application for that email/year blocks a second conversion for staff review. After conversion the enquiry is read-only and displays the actual application's current status and enrollment ID.

## Applicant access and document corrections

Conversion supplies a private applicant tracking code once. Share it privately along with `/admissions/{workspace}`. It is not included in the URL and only its hash is stored. Managers can **Generate or replace applicant access code** from the enquiry or admission review; this revokes the earlier code. No message is sent automatically.

Applicants enter their code to see status, required-document checklist and document feedback. The original status-only API response is preserved by default; the applicant page explicitly requests document details with `include_documents: true`. Existing admission uploads remain private PDF attachments, up to five files of 2 MB each. This workflow does not claim antivirus scanning or change the existing admission PDF processing policy.

In **Admissions → Review**, managers may configure document requirements while the application is submitted. Expected checklist values prevent conflicting edits. They can accept or reject each uploaded document; rejection requires a reason and document revisions prevent stale reviews. Applicants can select a rejected document to replace with a PDF of the same type. Replacement reuses its slot, returns it to pending and retains metadata/review history; previous file contents are not retained. Finalized applications reject reviews and new uploads.

Admission is blocked until at least one accepted document exists for every required type. Optional documents do not automatically block a decision. A rejection decision does not require accepted documents. An admission decision continues through the existing section, academic year/grade, capacity, learner account and enrollment checks. Document acceptance alone never creates enrollment.

## API and verification

Versioned APIs cover public form delivery/submission, enquiry publication settings, scoped lists/details/staff, counselling updates, transactional conversion, access-code rotation, requirement updates and document reviews. See `docs/api-v1.yaml`. Generate the enquiry additions with `python scripts/document-enquiries.py` after generating dynamic-form documentation. Route coverage currently includes 230 operations. Admission decision extensions are documented in [admission completion](admission-completion.md); run its documentation generator after the enquiry generator.

`tests/enquiries.test.mjs` covers explicit public exposure, restricted fields, consent, retries/deduplication, stale publication/expiry, tenant and assigned-staff access, enquiry stages, conversion retries and concurrency, supplemental-data rollback, checklist gating, document rejection/replacement, access-code revocation and a browser journey from public enquiry through enrollment. Captured successful responses are checked against OpenAPI. Test logs are under `tmp/enquiries-test.log`; screenshots, when requested through the QA environment, are under `tmp/enquiries-qa`.

Local verification on 29 November 2026 passed all four enquiry scenarios and 39 captured response contracts, all 19 existing API regression tests, all ten dynamic-form scenarios, the existing mobile admissions/document-exchange browser scenario, and 111 existing live API payload contracts. All 162 PHP files inspected passed syntax checks. Suites ran separately; the ten dynamic-form scenarios preceded the final status-response compatibility adjustment. The final enquiry suite and API suite include that adjustment. The complete historical browser suite was not rerun for this release.

`scripts/seed-enquiry-demo.mjs` uses the existing demo account through the APIs to create one clearly fictional form/enquiry and record counselling. It records IDs in the ignored demo directory and verifies them on repeat runs without overwriting user edits.

The existing demo workspace now has `/enquire/workflow_demo_e98e03b9/demo-courses` and a fictional counselled enquiry available in its **Enquiries & counselling** module. Conversion remains an explicit manager action after reviewing the academic setup and applicant identity.

## Remaining scope

Meta lead ingestion/attribution, WhatsApp/native Flows, invitation-only forms, notifications and escalation, multi-stage approval routing, advanced AND/OR/page branching, multilingual authoring, AI-generated schemas and abandonment analytics remain separate work. This release does not establish unlimited scale, every browser/device, a full accessibility certification or a retention/offboarding policy for enquiry data.

Admission review now provides a completion checklist, required learner supplemental fields and optional reviewed fee-plan assignment within the same transaction as enrollment. See [admission completion](admission-completion.md).
