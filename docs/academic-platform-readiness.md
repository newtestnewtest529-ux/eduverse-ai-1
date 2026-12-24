# Academic platform readiness and module roadmap

Assessment date: 29 November 2026. This is a repository and workflow review, not a production certification. Evidence includes the 248 registered API operations, controllers/services, migrations through 000073, existing tests, and the dynamic-form and enquiry workflow guides. A migration, request template or demonstration is not counted as a completed business module. Historical coverage documents contain earlier release counts; this snapshot describes the current direction.

## Product shape

Use the same tenant-isolated academic core with optional capability packs. A small coaching institute should see institution setup, programs/batches, learners, attendance, fees and teaching. A growing institute adds staff responsibilities, admissions follow-up, document review, examinations and management reports. A group adds organization/campus governance, central policies, integrations and measured operating controls. University or professional programs additionally need their own curriculum and progression rules; a renamed batch or an extra form field does not implement those rules.

These are recommended experience profiles, not new commercial plan bundles or new permission grants. Current Basic/Growth/Enterprise entitlements and owner/operator boundaries remain enforced by existing APIs. Templates and sensible defaults should reduce setup; advanced controls should appear when relevant to the role and task.

## Current module inventory

“Working workflows” means connected UI/API/database paths exist with some automated evidence. It does not establish coverage of every scenario, production capacity or institutional regulation. “Foundation” means schema or partial functionality exists without a complete connected workflow.

| Area | Current evidence/status | Important remaining work | Priority |
| --- | --- | --- | --- |
| Institution, identity and roles | Working workspace profiles/logo, approved themes, fixed role checks, invitations, recovery, optional email confirmation and revocable sessions | Mandatory-verification policy, MFA/SSO, delegated granular permissions and organization/campus hierarchy | P0 security; P1 organization hierarchy |
| Academic setup, scheduling and attendance | Working years, classes/programs, sections/batches, subjects, enrollment/bulk enrollment, weekly sessions, conflict checks, rescheduling and attendance | Learner transfer/progression/withdrawal rules, attendance-device adapters and richer timetable constraints | P1 |
| Enquiries and admissions | Working selected-field public forms, consent, assigned counselling, follow-up lists, atomic conversion, document checks/corrections and enrollment decisions | Verified channel connectors, campaign attribution, automatic follow-up delivery, invitation-only intake and escalation | P0 operational follow-up; P1 channels |
| Dynamic forms | Working 17 types, conditions, sections, guided completion/resume, profile prefill, permissions, published versions, uploads, templates and one-stage manager review; authoring now uses Build/Settings/Publish | AND/OR and page branching, translations, reusable governed components, multi-stage routing, answer-indexed reporting and configurable storage quotas | P1 |
| Learning delivery | Working courses/modules, text/resource/rich-practice lessons, private managed MP4/material uploads, scheduled external-classroom joins, enrolled access, progress, assignments and native JSON draft transfer | Provider meeting provisioning/recording sync, adaptive streaming, richer assessed interactive content, broader file retention/storage policies and standards-based package/tool integrations | P1 |
| Assessment and reporting | Working question-backed timed quizzes, negative marking, question shuffling, deterministic scoring, examination marks and versioned report cards/exports | Richer reusable item-bank workflows, assessment blueprints/moderation, accommodations, appeals and optional proctoring/OMR integrations | P1; specialized controls P2 |
| Fees and collection | Working invoices, reusable day-offset installment plans with reviewed learner schedules, offline payments, balances, reversals, ledgers, receipts and exports, including scoped guardian access | Recurring/calendar-month billing, controlled discounts, online gateway/webhook verification, reconciliation and actual provider refunds | P0 |
| Subscription commerce | Working module grants, trial/expiry and operator administration | Self-service purchase/renewal, verified billing events, seats/storage/usage metering, dunning and commercial downgrade policies | P0 before automated paid sales |
| Communication and reminders | Working announcements/private messages and existing in-app/email reminder workers/preferences | WhatsApp/SMS/push connectors, channel consent, reusable templates, delivery retries/bounces and delivery dashboards | P0/P1 |
| Learner and guardian experience | Working scoped learning, attendance, fees, family links and mobile web workflows | Richer profile/lifecycle self-service, support/ticket journeys, translation and broader accessibility validation | P1 |
| Dashboards and analytics | Working role-based home/agenda, metrics, operational lists and selected exports | Enquiry-to-enrollment funnel, retention/outcome trends, custom-field reports, campus-level comparisons and bounded background reporting | P1 |
| Certificates and credentials | Foundation: `CreateCertificates` defines templates and issued-document storage; signed report-card PDFs are a different implemented workflow | Completion eligibility, issuance, public verification, revocation, corrections and alumni access | P1 |
| Scholarships and concessions | Foundation: scholarship tables plus a scholarship request form | Eligibility/approval rules, award accounting, approved fee adjustments and revocation/audit behavior | P1 |
| Staff HR and payroll | Working teacher/staff profiles; employment/payroll tables are foundations | Staff leave/attendance, contracts, payroll calculation/review, payslips, exports and jurisdiction-specific configuration | P2 capability pack |
| Library | Working catalogue, copies, loans/renewals, reservations, fines and exports | Optional procurement/acquisitions, stocktake automation and device integrations | P2 |
| Campus services | Working basic transport/hostel resources and scoped assignments/capacity checks | Optional fleet maintenance/GPS, richer housing workflows, mess billing and operational service requests | P2 |
| General assets and procurement | No complete connected asset/procurement workflow found in the reviewed API surface | Suppliers, purchasing, receipts, asset allocation, maintenance and stock movement | P2 |
| Community and feedback | Community/moderation/review schemas and form-based feedback provide foundations | Course discussion journeys, moderation UI, helpdesk and institution-controlled feedback reporting | P2 |
| Higher education/professional curriculum | Existing program/batch foundations | Semesters, credits, prerequisites, degree audits, academic progression, transcripts and discipline-specific lab/clinical/placement records | Separate P2 curriculum track |
| External interoperability | Versioned APIs and integration-related schema foundations | LTI/SIS/content standards where required, scoped connection administration, signed inbound events and replay/retry handling | P1/P2 |
| AI | First companion workflow implemented: reviewed lesson sources, OpenAI/Groq/OpenRouter/local Ollama adapters and approved fallback, authorization/opt-in, multilingual explanations, ungraded practice, private history and teacher escalation | Live credentials/provisioning, real-model and native-educator evaluation, adaptive planning, teacher/parent summaries, measured cost/outcome reporting | P1 before live rollout |
| Production operations and scale | Local Compose app/MySQL plus assessment/reminder workers and CI definitions | Production web/PHP runtime, durable task processing, object storage/CDN, monitored backups and restore drills, observability, tenant lifecycle/retention, capacity tests and deployment/rollback evidence | P0 before production readiness claims |

Evidence examples: `app/Controllers/Api/V1/AdmissionsController.php`, `EnquiriesController.php`, `SchoolController.php`, `LearningController.php`, `QuizzesController.php`, `FeesController.php`, `CampusController.php`, `app/Services/AssessmentScoring.php`, and migrations `000009`, `000010`, `000012`, `000020`, `000023`–`000025`, `000060`–`000066`. The absence findings concern connected workflows in the inspected code, not a claim that no related table or prototype exists anywhere.

## Suggested release order

1. **Reliable coaching operations:** finish fee plans and verified collections, follow-up delivery, learner lifecycle and production security/backup controls. Validate the complete setup → enquiry → enrollment → attendance → assessment → fees journey with actual institute staff.
2. **Growing institutes:** credentials, scholarships/concessions, governed custom forms, richer management reports, communications integrations and configurable quotas. Add bulk imports with a preview, validation report, duplicate handling, retry strategy and an auditable outcome.
3. **Education groups:** organization/campus hierarchy, scoped delegation, shared template rollout, SSO, central reporting and migration/restore exercises. Load-test agreed workloads and record recovery targets before capacity claims.
4. **Specialized institutions:** activate optional HR, campus, procurement and advanced university/professional curriculum packs as each domain's rules are implemented and verified. Preserve a concise workspace for teams that use only the coaching core.

A generic dynamic form should collect supplementary information and initiate approved workflows. Academic records, grades, enrollment relationships and money movements still need dedicated service rules and transactions. A scholarship approval must explicitly create an authorized award/fee adjustment; a consent checkbox alone is not an electronic-signature service; a course-completion form alone does not issue a verifiable credential.

## Builder experience delivered in this change

- **Build:** education templates, clear title/instructions, searchable grouped field palette, question canvas, section tools and collapsible field settings. Existing questions show their section and required/optional status.
- **Settings:** audience, supported record context, guided/continuous presentation, review behavior and platform scope. These values persist while changing steps.
- **Publish:** a plain-language review checklist, version publication, public enquiry configuration, institution assignment and version history. Publication endpoints load when this step is opened, rather than while editing questions.
- **Submissions:** a separate workspace listing published forms, filtered before API pagination. Draft-only forms do not occupy submission pages. Existing row/field/tenant permissions still apply.
- Save/readback feedback, unsaved-change guards and small-screen layouts accompany the authoring steps. Public enquiry edits have their own dirty-state guard when leaving their view. This is an original education-focused layout, not a claim of Jotform visual or feature parity.

Validation for this workspace change passed 16 form/enquiry scenarios (12 dynamic-form tests and four enquiry-journey tests), all 19 existing API regression tests, route-contract coverage for all 221 operations and syntax checking of the modified PHP controller. Browser scenarios cover step switching without losing draft values, field search, inspector visibility, public-configuration dirty guards, lazy publication loading, published-only submission lists, desktop and 390-pixel layouts, and the enquiry-to-enrollment journey. Desktop/mobile screenshots were inspected. The complete historical browser suite, production load tests and full accessibility certification were not performed for this change. Current logs: `tmp/builder-workspace-test.log`, `tmp/builder-workspace-api.log`; screenshots: `tmp/builder-workspace-qa/builder-build-desktop.png` and `builder-build-mobile.png`.

## Completion evidence required per module

Each release should have a documented versioned API, validated forms, server-enforced tenant/role/module rules, persistent state, appropriate transaction/retry/revision behavior, useful loading/empty/error/success states and scenario tests for the actual workflow. Operational features additionally need provider failure handling, reconciliation or recovery behavior as applicable. Large-scale claims require measured load/soak results, restore evidence and monitoring against agreed targets. The current 60-field/20-section limits and 50 MB custom-upload cap are product bounds, not proof of enterprise capacity.

## Platform references

Canvas describes account-level controls, APIs, SIS/LTI integrations and analytics in its [official feature comparison](https://community.instructure.com/en/instructure/kb/articles/664412-canvas-tier-feature-comparison). Open edX describes course delivery, certificate generation, user management and analytics in its [platform overview](https://openedx.org/platform/), and documents [completion-based certificates](https://docs.openedx.org/en/latest/educators/concepts/open_edx_platform/about_certificates.html). These inform the capability roadmap; we have not established parity with those products or adopted their capacity claims.

Builder/finance follow-up: palette dragging now adds new questions, explicit drop slots and touch/pen handles support placement, and Preview uses a separately scrolling modal with local sample uploads. [Fee plans and installments](fee-plans.md) implements the first fee-priority slice; it creates invoices and does not perform online collection or automatic recurring billing.

Admission completion now connects required-document checks, learner supplemental fields, section enrollment and optional reviewed installment invoices in one transaction, with receipt-based retries and Finance entitlement checks. See [admission completion](admission-completion.md) and [Learning delivery status](learning-delivery.md) for verification evidence and the course-access handoff.

Learning follow-up: an API-backed learner course player now provides module navigation, visible lesson progress, first-unfinished Continue learning and previous/next controls. Completion persists through the existing permission-checked API; navigation alone does not write completion. See [Learning delivery](learning-delivery.md) for release evidence and pending course-access mapping/media capabilities.

Explicit post-admission course selection now grants reviewed published courses atomically, with current-course tokens, preserved existing memberships and retry receipts. [Admission course access](admission-course-access.md) documents permissions, verification and the remaining automatic mapping/revocation scope.

Managed delivery now includes private inspected MP4s/materials, validated rich practice blocks and scheduled external-classroom joins. [Managed learning delivery](managed-learning-delivery.md) records bounds, permissions, test evidence and the provider automation/streaming/import work still pending.

Native JSON course-content packages now support consistent export and reviewed, atomic draft imports into new or existing courses, with duplicate/receipt controls and draft-only module privacy. See [content transfer](course-content-packages.md). This is not a full course backup, media bundle, SCORM/H5P import or LTI integration.

The reproduced mobile field-drag failure is repaired with unified pointer handling, viewport/canvas scrolling and row-center movement. Private answer attachments now retain submitted-version files and support closed/graded draft cleanup. See [assignment attachments](assignment-attachments.md) for current behavior and limits.

### Saved digital boards (migration 000074)
Instructor whiteboard pages, autosave, visibility controls, authenticated learner polling and PNG/JSON exports are implemented. See `digital-board.md` for scope and pending items. Managed conferencing recording and collaborative drawing remain pending. OpenAPI currently covers 255 operations.

Board background annotation now supports private course images and rendered PDF pages, authenticated background access, source retention protection, and instructor deletion with storage cleanup (migration 000075). Conferencing recording, collaborative drawing, replay, and portable board imports remain pending.

Public GEO/SEO foundations now include server-rendered product facts, shared visible/structured FAQs, canonical/social metadata, robots/sitemap routes and private-page noindex headers. Production-domain configuration, public crawl verification and webmaster-account sitemap submission remain deployment tasks. See [GEO readiness](geo-readiness.md).

Learning engagement and explicit platform usage reporting are implemented through migration 000078: weekly goals, private reflections, written feedback navigation, optional controlled Daily Spark media, and approved public product tours. See [engagement and reporting](engagement-and-reporting.md). The current OpenAPI route check covers 269 operations. Verified subscription payments/revenue and the broader pending items above remain open.

Private lesson support is implemented through migration 000079: learner questions/screenshots, instructor-owned queues, role-scoped conversations, reply states, unread activity and learner/manager resolution. This closes part of the course-help journey; public discussions/moderation, support SLAs, outbound question notifications and configurable retention remain separate work. See [private lesson questions](learning-help.md). Current API route coverage is 277 operations.

AI companion release (migrations 000080–000081): the first lesson → explanation → practice → teacher-help journey is implemented with private records, versioned source approval, runtime-only provider configuration and deployment/request ceilings. No real provider key is configured locally; tests use an isolated labeled fixture. See [AI companion](learning-companion.md) for exact rollout gates and remaining scope. Current route coverage is 290 operations.

AI ownership controls now include a platform provider/grant console and workspace provider/readiness console (migration 000082). Free/paid access allocations, BYOK routing, encrypted keys, checks, expiry and upgrade requests are implemented. Migration 000083 adds Groq/OpenRouter/local Ollama and approved same-payer fallback. Automated payment collection, real-provider educational evaluation and the explicitly planned AI add-ons remain open. See [AI ownership control center](ai-control-center.md). API coverage is now 302 operations.
