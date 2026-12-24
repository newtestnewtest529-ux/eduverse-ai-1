# AI Learning Companion — first release

This release implements lesson explanations, mistake-based help, independent practice, and explicit teacher escalation. It is a text-first English/Hindi/Marathi learning workflow. Migrations 000080–000081 add reviewed source versions, learner authorization, private study requests and a platform request ledger.

No real AI provider credentials are bundled. Until a provider is configured, the app reports setup pending and never substitutes fixture answers for real AI. The configured flow is exercised in a separate, disposable testing container against a protocol fixture.

## Where to find it

- **Learning → AI learning companion**, or `/portal/learning-companion`.
- Learners can choose **Understand with AI** from an available lesson.
- Overview includes a companion entry point and the existing private support card.
- Course staff use the same module as **AI learning studio** to review source notes. Workspace owners/admins additionally control institute availability, request limits, languages and learner authorization.

## Deployment and institute setup

Use the new [platform/workspace AI control center](ai-control-center.md) for platform provider keys, explicit workspace grants, free/paid allowances and workspace-owned keys. Platform operators manage `/portal/platform-ai`; workspace owners use `/portal/learning-companion` with Overview, Provider setup, Learning setup and Plans & add-ons.

The deployment administrator still provisions `EDUVERSE_AI_CREDENTIAL_KEY` for encryption and hard request ceilings. Existing environment provider settings and exact workspace allowlists remain a transitional fallback until explicit UI configuration supersedes them. A UI-managed provider never silently falls back to a different key or payer. OpenAI, Groq, OpenRouter and local Ollama are implemented providers.

Institute enablement, learner/guardian authorization, current teacher-approved notes and learner opt-in remain required. BYOK requires an explicit platform grant permitting it. Paid allocations are manually granted access; automatic checkout/payment verification remains pending. See the control-center documentation for full setup, security and billing boundaries.

Credentials are never returned to the browser. Docker builds create an empty `.env`; the real `.env` and temporary QA files are excluded from build context. Compose supplies actual configuration through env_file and a read-only runtime mount for the app and workers. AI settings prefer explicitly supplied process environment values.

## Source grounding and language behavior

AI receives only the selected approved notes, requested action, learning question and attempted work. Notes are at most 6,000 characters; question and attempt are at most 1,000 each. The notes are split into numbered source excerpts. Ordinary lesson text and non-assessment rich blocks can prefill the review editor. Practice answer keys are excluded from that automatic prefill. Video and external-link lessons require manually reviewed notes; no external URL is fetched automatically.

Approval is tied to a fingerprint of the lesson title, content type, contents and publication timestamp, plus a source revision. Material edits require reapproval. Old response versions cannot be used for new practice/escalation. Course visibility and enrollment are checked on every request.

The model is instructed to explain in natural English, Hindi or Marathi, retain useful subject terminology, respond to attempted reasoning, and use guiding questions for hint requests. It must decline unsupported/off-topic questions and supply exact quotes from allowed source IDs for supported answers. The server verifies output types, bounds, source IDs and exact quote matches. Those checks verify attribution syntax and source existence; they do not establish semantic correctness or mathematical accuracy. AI responses and practice remain visibly unreviewed by a teacher.

A new practice question has three choices. The answer index and explanatory feedback stay on the server until the first submitted choice. Repeated identical submissions are safe; changed submissions conflict. Practice does not update grades, attendance, course completion, exam results or weekly lesson counts. AI can still make mistakes, and the learner can request teacher help.

## Privacy and teacher escalation

Only a signed-in student can generate and read their own AI study requests. Teachers and managers cannot browse private AI history. They see approved source notes and authorized aggregate usage/control data. AI receives no server-supplied learner name, email, tenant identity or account IDs. Best-effort redaction removes email addresses and common Indian mobile numbers from supplied text; it is not a comprehensive personal-data detector. Users and reviewers must avoid unrelated personal information.

The OpenAI request specifies `store:false`. That is a provider API request setting, not a promise of zero provider retention; review the provider's applicable data-processing terms and configuration before enabling children or other real learners. The revised learner notice identifies the configured primary and backup provider names. Audio recording, voice input and image/OCR submission to AI are not implemented in this release.

**Ask my teacher with this context** shows an exact bounded preview and requires an explicit sharing checkbox. It includes the question, attempted work, the unverified AI explanation, and attempted practice context when available. Before a practice attempt, its answer and feedback are not included in the preview. Sharing creates one normal private lesson-help thread and returns the same thread on retries. Only authorized course staff can read it.

Learners can withdraw AI opt-in and clear their own saved AI content, including when AI access has been withdrawn. Content is erased while minimal retry/usage metadata remains to prevent duplicate processing and allowance bypass. Clearing AI history does not retract a conversation explicitly shared with a teacher.

For retention, configure `EDUVERSE_AI_RETENTION_DAYS` (7–365, default 30) and schedule `php spark ai:prune <workspace-slug>` for each workspace. Each invocation clears up to 1,000 expired records and can be repeated. The command requires an explicit workspace; the scheduler is a deployment responsibility. Without scheduling it, the software does not guarantee automatic age-based erasure. Account/workspace/lesson deletion follows the configured foreign-key lifecycle.

## Reliability and usage accounting

A short database reservation precedes the network call. One request per learner can be pending; request keys prevent duplicate calls. Provider work occurs outside database locks with a 25-second network timeout, no automatic retry, bounded response size and at most 1,800 output tokens. Failed and interrupted provider attempts consume the reserved allowance. Pending reservations older than 90 seconds can be ended on the next request and are not blindly replayed.

Learner and workspace counts are enforced under the delivery lock. The platform ledger serializes its daily reservation and survives content or workspace deletion. Testing has a separate budget namespace. Provider settings and approval are deployment-controlled; clients cannot supply an endpoint or model. The testing endpoint override is accepted only in CodeIgniter's testing environment.

Before publication, the server rechecks consent, authorization revision, policy revision, source version and deployment approval. Deletion or revocation during a request prevents publication; it cannot undo a request already sent to the provider. Deleted content is never resurrected by completion of an in-flight request. Provider failures, invalid citations and incomplete outputs publish no partial AI answer. The teacher-help workflow remains available.

Provider/model provenance is retained with study records and appears in an optional response-details panel. Token counts are recorded when a valid provider response completes. They are not verified monetary charges, and failed calls may still incur upstream costs not represented by token totals.

## API-first contract

Thirteen operations are under `/api/v1/learning/companion`: status, policy update, paged authorizations and authorization update, learner opt-in/revocation, accessible lessons, source review and approval, paged private history, generation, history erasure, practice submission, and teacher escalation. Bearer and tenant authentication apply throughout. OpenAPI covers these alongside the existing API; current route coverage is 290 operations.

## Verification and rollout limits

Tests cover the honest missing-provider state and an isolated provider fixture. They verify source-citation rejection, model-request constraints, Hindi/Marathi selection, hidden practice answers, retry behavior, cross-learner and teacher privacy, authorization and deployment denial, provider failures, insufficient support, daily learner/workspace/platform ceilings, policy revocation while processing, deletion while processing, stale source versions, retention, and exact teacher sharing. Browser checks cover mobile learning → AI → practice → private teacher conversation, staff studio layout and scoped automated WCAG checks. Successful JSON exchanges are validated against OpenAPI, including component references.

Fixture-backed tests validate integration behavior, not real-model teaching quality. Before a live pilot, evaluate the configured model with representative board/subject material, independent-answer checks, adversarial inputs and native-speaking Hindi/Marathi educators. Validate correctness, comprehensibility, teacher time saved, latency and cost. No exam-score improvement, compliance certification or universal syllabus coverage is claimed.

Daily adaptive study planning, knowledge-graph mastery, teacher misconception briefs, parent digests, voice/OCR, WhatsApp delivery, commercial AI add-on billing and learning-outcome dashboards remain later releases. This release does not claim to implement those features.

Provider protocol reference: [OpenAI Responses API](https://developers.openai.com/api/reference/resources/responses/methods/create).

Final local verification on 2026-11-30: 27 release scenarios passed under the final runtime configuration, including the two companion integration scenarios and 25 support/engagement/player/managed-learning/setup/core-browser regressions. The companion captured 63 successful JSON exchanges for schema validation. Route coverage passed 290 operations. The React production build, PHP checks and migrations passed; the learner module passed scoped automated WCAG checks. Mobile and staff-studio screenshots were visually reviewed. Evidence: tmp/companion-release-checked.log and tmp/companion-qa/. The live application has no configured provider credentials/model or approved AI workspace; simulated answers ran only in the disposable test instance.

Control-center update: migration 000082 adds provider selection, encrypted keys and UI-managed grants. The shared platform request ledger applies to platform-managed calls; BYOK uses its own provider account while retaining workspace/learner caps. Provider and grant revisions are rechecked before publishing. Current route coverage is 302 operations.

Provider selection and approved fallback now support OpenAI, Groq, OpenRouter and local Ollama; see [AI controls](ai-control-center.md#provider-routing-and-testing). Learners must accept the revised v2 notice.
