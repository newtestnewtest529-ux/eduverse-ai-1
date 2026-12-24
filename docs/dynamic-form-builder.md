# Dynamic form builder

## Where to use it

- Workspace managers: **Custom forms → Form builder** at `/portal/custom-forms`.
- Deployment operators: **Platform → Form templates** at `/portal/platform-forms`. This opens the builder with platform-template scope selected.
- Permitted users: **Custom forms → Fill forms**, complete a published assigned form, then open saved submissions to review/edit them.

The builder is implemented, not a mock editor. Its schemas, assignments, published versions, submissions, file metadata and processed file contents persist in MySQL. Migrations 000061–000066 create the form tables, indexed attachment associations, permanent field-type registry, private response drafts and review workflow metadata.

## Guided completion, resume and templates

Choose **Form experience → Guided steps with review** to present one section at a time, with progress, Previous/Continue controls and a final read-only review. All-sections presentation remains available. Guided presentation applies in Custom forms; supplemental core creation dialogs retain their surrounding workflow and show the additional fields together.

**Save and continue later** stores one private response draft per signed-in user/form/workspace. Missing required answers are allowed in a draft, while supplied values still undergo format, field-access, reference and attachment validation. Drafts do not create completed entries or linked domain records. Return to the form and choose **Resume saved progress**; saving is explicit, not automatic. Browser-close guards protect unsaved changes. Draft revision conflicts reject stale writes instead of silently overwriting another session.

Draft attachments have foreign-key associations and cannot be removed through unused-upload cleanup while referenced. Discarding a draft frees those associations; unreferenced files can then be removed separately. Successful submission clears the matching draft revision atomically. A newer draft from another session is retained. Draft retrieval enforces current assignments, module access and field restrictions. If publication changed, earlier answers are available for permitted read-only review; discard the earlier draft and start the current version. There is no automatic migration of answers between versions. Drafts have no automatic expiry in this release.

Managers can start from six curated templates: course enquiry, parent consent, scholarship request, transport request, course feedback and teacher onboarding. Templates copy into an independent editable draft. They do not create user accounts, grant permissions or automatically make public intake forms. Review wording, audience and required fields before publication; parent-consent wording is a starting point, not an electronic-signature service.

Optional field prefill maps top-level text/email fields to the **current signed-in user's name or email**. The respondent explicitly selects **Fill empty fields from my profile**. Existing answers remain intact. Hidden, read-only and conditional fields are excluded from returned prefill values. This does not read another learner's profile or accept arbitrary data-source URLs. Prefilled answers undergo normal submission validation.

## Submission review and summaries

Choose **Submission review → Another workspace manager must review** before publishing. New entries using that version enter `pending`; ordinary forms enter `submitted`. A different owner/admin in the same workspace can approve, reject or request changes. Self-review is rejected. Rejection and change requests require explanatory feedback. The submitter sees the current feedback; a requested correction can be edited and resubmitted to `pending`. Pending, approved and rejected entries are locked against edits. Repeated/stale review decisions reject conflicting revisions. Decision metadata is audited; this is a single-stage review workflow, not a configurable approval chain.

Reviews concern the custom submission only. They do not approve an admission, move funds, create enrollment or suspend a linked core record. Historical entries keep their original workflow setting. Archived forms remain read-only.

Managers see workspace-scoped counts of submissions, pending/approved items and private drafts, plus submission status filters. Draft answers remain private. These are operational counts; per-question abandonment, campaign attribution and completion-funnel analytics are not implemented.

## Authoring workspace

The builder uses Build, Settings and Publish steps. Build contains templates, title/instructions, a searchable field palette, canvas and collapsible field properties. Settings contains audience, context and form behavior. Publish contains the review checklist, version publication, public enquiry configuration, assignments and version history. Public enquiry settings are fetched on entering Publish. Unsaved public settings prompt before leaving that view. The Submissions workspace lists published forms through a server-side filter, including manageable archived forms, with existing access restrictions. Draft edits remain in memory across authoring steps.

See [academic platform readiness](academic-platform-readiness.md) for the small-institute and education-group module review.

## Field and layout capabilities

The 15 standard types are short text, long text, email, phone, URL, number, currency, date, time, date/time, dropdown, multi-select, radio, checkbox and upload. There are also approved record references and repeatable groups.

Configure labels, help, placeholders, defaults, required rules, numeric/length limits, option values/labels, full/half widths and section assignment. Sections provide headings and help text. Drag new fields from the palette onto the canvas or between questions; use the visible Move handle to reorder existing questions. Pointer-based mouse/touch/pen dragging and keyboard-operable Add/Move up/down controls are available. Drops use explicit insertion markers; the canvas and page scroll at their edges. Moves/retirement that break condition dependencies are blocked. Repeatable groups support up to ten rows and ten scalar/reference child fields; nested groups and uploads inside repeated rows are deliberately rejected. Uploads can be separate fields in any ordinary section.

Conditions compare an earlier scalar field to a typed value for visibility or required status. Cycles and inaccessible dependencies are rejected. Checkbox comparisons use booleans; reference comparisons use record IDs; decimal fields use strings to preserve precision. This does not execute JavaScript, SQL, arbitrary expressions or remote data-source URLs.

Current platform bounds: 60 top-level fields, 20 sections, 100 KB schema, 256 KB submitted values, 25 items per listing page, 50 lookup results and 50 version-history rows shown in the editor. Full history is retained. These are bounded resource controls, not a performance certification.

## Drafts, publication and compatibility

1. Create a form, select standalone collection or a supported core-record context, and choose its audience.
2. Add/configure sections and fields. Preview opens in a modal with its own scrolling, role selection, desktop/mobile widths, guided steps, reset and local validation. File selection works for supported images/PDF/text with local type/size/count checks, image decoding, thumbnails, removal and sample downloads. Preview files stay in browser memory and are released on reset/close; no form entry or server upload is created. Preview does not perform server PDF rebuilding, quota enforcement or antivirus scanning. Record lookups use sample choices. Live submissions still enforce all server permissions, reference and upload policies.
3. Save draft. Draft edits do not change the published schema.
4. Publish. The server validates the complete schema and creates an immutable numbered version. Existing field IDs cannot change type, including after retirement. Labels and layout may change without changing IDs.
5. Platform operators can search workspaces and save availability for up to 100 selected institutions per assignment operation. Unassignment removes access without deleting submissions.
6. Restore a historical version to draft, review it and publish a new version to roll configuration back. Versions and stored data are not overwritten.

Each saved entry pins its original schema. New required fields, option changes and retired fields therefore do not make old entries fail the new schema. **Current field-access restrictions still apply to old entries and their files**; historical versions cannot bypass newly restricted visibility/edit roles. Archiving blocks new submissions and edits but retains permitted history for read-only review. Unarchiving restores access. Form assignment and current form-level audience checks continue to apply.

Draft and entry revisions reject stale edits with HTTP 409. Submission creation requires a stable request key: identical retries return the original entry ID; different content using that key is rejected. Draft/submission values stay in the UI on validation failure. Unsaved edits have page-leave guards; they are not a cross-device autosave service.

## Permissions and record references

Only workspace owners/admins author workspace forms. Deployment operator permission is separately required to create and assign platform templates. Workspace admins cannot modify another institution's form or a platform-owned template. Assigned forms respect their allowed roles, plus each field's view/edit roles. Ordinary users see only their own submission rows; managers can inspect permitted rows in their own tenant, with field-level redaction still applied.

References are restricted to approved learners, programs/classes and batches/sections. Managers see their tenant; teachers see permitted teaching records. Reference fields are restricted to manager/teacher audiences and revalidated on submission. No arbitrary tables, endpoints, role assignment or password fields can be configured as privileged operations.

## Connections to existing workflows

Supplemental forms can target **learner, internal admission, course, batch and invoice creation**. Their fields load into supported creation dialogs. The API accepts a `custom_forms` object keyed by form ID with `version_id` and `data`. Core and custom values save in the same database transaction. Missing required custom data, invalid values or stale schemas roll back the core record as well. The new values are separate from the existing domain columns; custom fields cannot overwrite learner identifiers, enrollment relationships, amounts or permissions.

Learner, internal-admission and batch contexts use manager roles; course context additionally supports teachers and invoice context additionally supports accountants. Existing records can receive supplemental entries from Custom forms by choosing an authorized linked record. Subsequent edits use the saved custom submission; this does not replace every legacy edit screen with a generated form.

Public admissions remain on their existing intake/document workflow and do not expose internal custom forms. Native learner, admissions, course, batch and finance APIs retain their existing core validation. Other core creation/edit screens are not automatically made builder-driven by this release. General module/subtab subscription grants remain separate from per-form assignment and field permissions.

## Private uploads

Allowed formats are configurable subsets of PNG, JPEG, WebP, PDF and plain UTF-8 text. Each field sets size (up to 4 MB), count (up to five), image bounds (up to 1600 × 1600) and optional mandatory antivirus policy. Uploads validate extension, server MIME, size, decoding and ownership. Images are orientation-corrected, resized without stretching/upscaling, and re-encoded as PNG. PDFs are rasterized into fresh image-only PDFs, capped at ten pages and normal page sizes; original scripts, attachments and selectable text are not retained. Text rejects binary/control data.

Attachments are stored privately in tenant-scoped database rows, served through authorized download APIs with attachment disposition, no-store and nosniff. Saved-entry/file relationships have indexed foreign keys. Referenced files cannot be deleted; remove a file from its entry first. “Manage unused uploads” lets uploaders delete their own unreferenced files, including after a template is unassigned. The current workspace storage cap is 50 MB for custom-form files and the upload attempt cap is 30/minute/workspace. Originals and upload history are not retained. This is not general office-document or video hosting.

Configure `EDUVERSE_CLAMAV_HOST` and optionally `EDUVERSE_CLAMAV_PORT` (default 3310) for a reachable ClamAV daemon using INSTREAM. If configured, all accepted uploads are scanned and scanner failure rejects the file. A mandatory-scan field cannot be published without scanner configuration, and scanner unavailability fails closed during upload. **No antivirus daemon was provisioned or exercised in local QA**; re-encoding/rasterization is not labelled an antivirus verdict. Office documents, encrypted PDFs, SVG/GIF and unsupported types are rejected.

## API and verification

The OpenAPI document includes forms CRUD/draft controls, publication, reference lookups, submissions, private attachments, unused-upload cleanup and the supplemental core payload. All writes are server-authorized and audited; schemas and file IDs are never trusted merely because the UI generated them.

`tests/dynamic-forms.test.mjs` checks all field types, conditions/defaults, ranges/choices/dates, hidden/read-only rejection, version compatibility, stale revisions, retry conflicts, cross-workspace references, private PNG/JPEG/WebP/PDF/text processing, attachment retention/cleanup, historical permission tightening, archiving, platform assignment/revocation and atomic core integrations. Browser checks cover visual creation/publication, real drag/drop, keyboard reordering, conditional entry, canonical save confirmation and mobile learner extensions. Captured successful responses are validated by `tests/check_dynamic_form_contracts.py` against OpenAPI.

Local verification on 29 November 2026 passed all 41 reported tests in the combined dynamic-form, enquiry, fee-plan and existing API regression run (`tmp/final-builder-regression.log`). This includes 13 dynamic-form scenarios, four enquiry scenarios, five fee-plan scenarios and the existing API suite. A separate focused browser run verified the popup at a 390-pixel viewport, without horizontal overflow (`tmp/final-preview-mobile.log`). Preview checks cover real palette/handle dragging, simulated touch pointer insertion, keyboard movement, local file type/size/count validation, attachment cleanup and absence of preview writes. OpenAPI coverage includes all 229 routes; 111 live core API exchanges also passed payload validation (`tmp/final-payload-contract.log`). These checks do not certify every device, production load or the entire historical browser suite.

The existing demo workspace has two published examples: “Demo learner support request” (standalone platform template) and “Demo learner additional information” (learner creation). Use Find form to search for “Demo”. `scripts/seed-custom-forms.mjs` records their IDs in the ignored demo credentials directory and verifies existing examples on repeat runs without overwriting edits.

Load/soak testing, every browser engine, external antivirus availability, bulk tenant offboarding, configurable storage billing, arbitrary custom-field report indexes and a full accessibility certification are not established by these checks. No claim of unlimited scale or zero defects is made.

## Remaining experience roadmap

Public enquiry forms and the enquiry-to-admission journey are now implemented; see [the workflow guide](enquiry-to-admission.md). WhatsApp messages/native Flows, Meta lead ingestion, invitation-only links, scheduled completion reminders, multilingual authoring, AI-generated schema drafts and detailed abandonment analytics remain unimplemented. External channels will require tenant-owned account connections and a reachable authenticated webhook deployment; no messages are sent by this release. These items are separate from the working guided forms, private resume, profile prefill, curated templates, reviews and basic summaries described above.

## Drag reliability repair

The palette and move handles now use pointer events for mouse, touch and pen rather than depending on HTML5 drag support in the host browser. Field clicks still select/add normally; capture begins after movement crosses a threshold. Row-center drops account for upward/downward movement, explicit drop slots remain available, and a no-op move does not dirty the draft. Escape/pointer cancellation discards the gesture.

The reproduced narrow-screen failure was an offscreen canvas below a long palette: earlier code scrolled only inside the canvas, so the user could not drag a field down to it. Dragging near a viewport edge now scrolls the page; when the pointer reaches a scrollable canvas, its own scrolling takes priority. The floating indicator stays inside the viewport. Existing condition-order validation and keyboard Move up/down controls remain in effect.

`tests/form-drag.test.mjs` uses explicit physical mouse moves for insertion and upward row-body reordering, checks immediate click/keyboard actions after dragging, exercises Escape/pen cancellation, and uses touch pointer events to scroll to an offscreen mobile canvas and complete the drop. `tmp/form-drag-reproduction.log` records the old failing page-scroll case. Touch/pen event tests do not certify every physical device. Save current edits and refresh an already-open application tab after deploying the updated scripts.

The final combined repair release passed 20 form/drag/attachment tests, 31 Learning/API regressions and the existing focused learning browser scenario (52 reported passing tests in total), plus 111 live core API contract exchanges. Logs: `tmp/drag-attachments-release.log`, `tmp/attachments-learning-regression.log`, `tmp/attachments-browser-regression.log`. The whole historical browser suite and every physical touch device were not tested.
