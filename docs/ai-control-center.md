# Platform and workspace AI control center

Migration 000082 adds platform grants, encrypted provider configuration and an add-on request queue. This extends the working companion; it does not replace learner authorization, source review, opt-in or private teacher escalation.

## Ownership and navigation

**Platform owner:** sign in with a server-provisioned platform-operator account, then open **Platform → AI access & providers**, or `/portal/platform-ai`.

- Platform provider: save the shared provider model/key, check the connection, pause it, replace the key, or explicitly remove it.
- Workspace access: search an institute and grant **Free**, **Paid allowance**, or **Disabled**. Set workspace and learner request ceilings, BYOK permission, an optional expiry, and a required workspace-visible reason. Changes are audited. Free defaults in the editor are 2 workspace requests and 1 per learner per UTC day; the operator can choose other limits within deployment ceilings.
- Upgrade requests: respond to workspace requests. A companion request links directly to that workspace's access editor. Reviewing a request does not itself grant access, charge money, or activate a planned feature.

**Workspace owner/admin:** open **Learning → AI learning companion**, or `/portal/learning-companion`.

- Overview shows effective access, current usage, the account responsible for provider charges and an activation checklist. Completed setup guidance collapses and can be reopened. Source counts describe saved approvals, not a guarantee that every learner or lesson is ready.
- Provider setup offers **Use platform AI** or, if permitted, **Use my own OpenAI key or another provider**. Save and check a newly entered key. Choose one source explicitly; there is no silent fallback to another payer.
- Learning setup lazily opens institute controls, learner authorization and teacher-approved notes. It remains separate from the provider and commercial access grant.
- Plans & add-ons shows free/paid access, an upgrade request form, recent platform responses and a link to other existing workspace modules. Adaptive study planning, teacher briefs, parent digests and voice/photo tutoring are marked **Planned · not active**. Registering interest does not implement or enable those features.

Teachers retain their source-review view. Learners retain the companion study interface. Neither can configure billing credentials or grant platform access. A normal workspace administrator cannot read/change platform provider settings or another workspace's key.

## Activation journey

1. Platform operator configures and checks the shared provider, or permits BYOK for a workspace.
2. Platform operator grants free or paid companion access and its limits.
3. Workspace owner selects platform AI or saves/checks their own permitted key.
4. Workspace owner enables institute AI, chooses languages and limits, and records required learner/guardian authorization.
5. Teacher approves current lesson notes; learner opts in and starts studying.

The checklist guides users to the relevant section. Returning to Overview refreshes the saved setup state. Unsaved provider, grant, request-note and learning changes are guarded against unintended navigation. Save confirmations remain visible alongside the toast.

## Free, paid and BYOK behavior

An AI grant is a separate feature allocation from the existing Basic/Growth/Enterprise module policy. A paid AI allocation does not unlock unrelated academic/finance modules. Workspace owners cannot upgrade themselves by changing institute preferences.

Free and paid are platform-controlled allowance tiers. A paid allocation may be made after an external/manual commercial review. **Automatic subscription purchase, online checkout, payment verification, renewals, refunds and actual monetary billing are not implemented here.** No price or completed payment is fabricated. Requesting an upgrade creates a review item only.

BYOK means provider API usage is billed by the selected hosted provider to the workspace owner's provider account. A platform subscription, if applicable, is separate. BYOK still requires an active feature grant and obeys workspace/learner/platform-deployment per-workspace ceilings. It does not consume the shared platform-provider daily request ledger. Platform-managed requests use both workspace limits and that shared platform ledger.

All provider attempts that reach reservation count toward workspace daily usage, including failures. Changing tiers, keys or limits does not reset today's usage. Grant expiry is enforced by the server and does not silently revert to a free allocation. Disabling a grant overrides an old server allowlist entry.

## Credential security and configuration

Saved keys are encrypted with AES-256-GCM using a server-only 32-byte base64 key in `EDUVERSE_AI_CREDENTIAL_KEY`. A local development key was generated in the ignored runtime `.env`; preserve it securely. Other deployments must provision their own key before allowing UI credential saves. Keep database backups and the encryption key under appropriate separate access controls. Replacing/loss of the master key can make previously saved credentials unreadable; this release does not provide automatic master-key rotation.

API keys are write-only. Responses return presence, last four characters and verification metadata, never plaintext or ciphertext. Key fields are cleared after successful saving. Audit events contain no provider key. Do not paste keys into grant reasons, upgrade requests or review messages. Use HTTPS for deployed administration.

Provider selection supports **OpenAI, Groq, OpenRouter and local Ollama**. Hosted endpoints are fixed server-side. Arbitrary provider endpoints are never accepted from API clients. A trusted local Ollama endpoint is deployment configuration; testing overrides are restricted to the testing environment. A connection check reads model visibility without learner data; it is not an actual lesson generation or a guarantee of billing availability or model-output accuracy. Checks have a cooldown and failures leave the saved connection unverified.

Changing provider details invalidates verification. Platform Off and explicit workspace source selection fail closed. A bad or unverified BYOK key never falls back to the shared provider. Decryption errors expose no key. Provider and grant versions are captured at reservation and rechecked before publishing an answer; revoked grants or changed configurations prevent publication of an in-flight result. Already-sent provider requests may still incur upstream charges.

Existing runtime `EDUVERSE_AI_API_KEY`, `EDUVERSE_AI_MODEL` and exact workspace allowlists remain a transitional server fallback only where no explicit control-center setting/grant supersedes them. On the first explicit UI save of an existing server-default provider, leaving its key blank imports that server key into encrypted storage. The imported key must then be checked. Once UI-managed platform configuration exists, an Off, removed or unverified key does not silently fall back to the environment key. Deployment hard ceilings and the global shared-provider cap remain server configuration.

## Add-ons and request controls

The catalogue is backed by actual implemented capability states. The companion is available; other listed AI capabilities are planned. The request API validates catalogue keys, prevents duplicate open requests, supports exact retries, and retains review status and comments. Requests are scoped to the owner workspace; operators review a paged cross-workspace queue. Existing non-AI module management remains in Plan & modules.

## API coverage

Twelve versioned operations cover platform provider read/save/check, workspace provider read/save/check, workspace AI grant directory/update, platform request list/review, workspace plan/readiness and add-on requests. The existing companion endpoints use the selected provider and effective grant. OpenAPI route coverage now includes **302 operations**.

## Verification

The control-center suite creates a temporary database and testing-only provider container; it never replaces the real platform provider while testing. It verifies secret encryption and metadata-only reads, owner/operator permissions, free exhaustion, paid upgrade, BYOK permission, provider routing and payer isolation, no fallback for invalid keys, grant withdrawal during generation, expiry, duplicate upgrade requests and planned capability labels. Browser tests exercise workspace key entry/save/check with clearing of the key field, mobile overview/provider screens, operator grant changes and request navigation. Scoped automated accessibility checks run on owner and operator screens.

Compatibility checks also cover the existing companion, private lesson help, engagement, setup dashboard, module access and core browser journeys. Fixture-backed provider tests verify protocol/routing behavior, not live-account billing or native-language teaching quality.

Authorization-service failures on protected APIs return a sanitized 503 response, without exposing the submitted provider key in a framework debug trace. The control-center test verifies this against its own disposable database after the normal workflow checks.

Previous control-center release verification on 2026-11-30 (before multi-provider routing): all 22 control-center/companion/support/engagement/setup/module/core-browser release scenarios passed. The final owner key-choice and UI check was rerun after the last visual labels, and passed. Twenty-three successful control-center JSON responses passed OpenAPI validation; companion compatibility also validated 63 responses. Route coverage passed 302 operations. The control-center checks include workspace and operator scoped WCAG automation, mobile layout, real browser key entry/save/check, request-to-grant navigation, safe database-auth failure, expiry, no silent fallback, and encrypted metadata-only storage. Screenshots were visually reviewed. Evidence: tmp/ai-control-release-verified.log, tmp/ai-control-final-ui-tests.log and tmp/ai-control-qa/. Tests use synthetic credentials and a disposable database/provider fixture, not live OpenAI billing.

## Provider routing and testing

Existing requests that omit `provider`, `free_only` and `fallback` keep the existing provider selection (OpenAI on migrated rows). Existing keys remain encrypted and valid. Existing lesson APIs and answer fields are unchanged; actual successful provider/model is reported. API version remains v1. Learner consent changes to `learning-companion-v2`, requiring a fresh opt-in for the expanded provider disclosure.

In Platform AI or workspace Learning companion → Provider setup, choose a provider, model and key (no key for local Ollama). Optionally configure one backup with its own key and explicit data-sharing approval. Save and check: both connections must pass before generation. A connection check only verifies model visibility, not lesson generation or billing capacity. Changing details invalidates the whole connection check. Blank keys keep credentials only for the same provider; switching provider never reuses another provider's key. Setting `fallback: null` removes the backup. Omitted fallback preserves it for old clients.

Routing tries the primary once, then the approved fallback once for transport failures, 408, 429, 5xx, unfinished output or failed lesson-answer validation. There is no automatic retry of an ambiguous upstream request: it may already be billed. There is no background circuit breaker in this release. Each generation uses a 12-second transport/read deadline and a 150 KB response cap. DNS/TLS setup and local storage can add overhead; this is not a hard wall-clock guarantee for the entire web request. Credential/access rejection and explicit safety refusal stop routing. An unsupported lesson answer is returned normally and never triggers a fallback. If both fail, existing teacher-help and lesson material remain available; no partial answer is published.

Both connections belong to the selected platform or workspace configuration. Fallback never switches payment ownership. Workspace/learner quotas count logical study requests, while the shared platform deployment cap reserves each upstream attempt separately. `ai_provider_attempts` records provider/model, outcome and known tokens without prompts, answers or keys. Tokens for failed attempts are unknown, not assumed zero. Provider usage is not an authoritative billing ledger.

Free-only mode permits explicit OpenRouter `:free` models and local Ollama models; it rejects OpenAI, Groq and paid OpenRouter models. Groq free-account eligibility cannot be verified by this application. OpenRouter provider fallback is disabled and data-collection-denying routing is requested; unavailable compliant routes fail closed. Availability and upstream terms can change.

Deployment options:

- `EDUVERSE_AI_PROVIDERS=openai,groq,openrouter,ollama` restricts provider availability for both primary and backup.
- `EDUVERSE_AI_OLLAMA_URL=http://host.docker.internal:11434` points to a trusted local server reachable from the app container. Configure access at deployment level; do not expose Ollama publicly. Run Ollama with cloud features disabled (`OLLAMA_NO_CLOUD=1`) and installed local models. Cloud-backed models are outside this adapter's supported scope. The app does not install Ollama or download models automatically.

Synthetic integration tests exercise native request/response shapes for all four adapters, primary outages, rate limits, invalid citations, authentication rejection, refusal, fallback approval, free-only restrictions, metadata-only keys, actual provider attribution and local keyless generation. These tests do not establish the quality or availability of a real upstream model. Test with a real key or installed local model before student rollout, including reviewed English/Hindi/Marathi curriculum answers.

Provider documentation: [Groq compatibility](https://console.groq.com/docs/openai), [OpenRouter API](https://openrouter.ai/docs/api_reference/overview), [Ollama chat API](https://docs.ollama.com/api/chat).

Routing release verification: 3 integration/browser scenarios passed, with 96 successful responses validated against OpenAPI. The expanded routing suite also passed both-provider failure and grant withdrawal before fallback. Mobile fallback setup/save/check passed scoped WCAG automation and horizontal-overflow checks. Evidence: `tmp/ai-routing-release-tests.log`, `tmp/ai-routing-failures-tests.log`, `tmp/ai-control-qa/workspace-fallback-mobile.png`. Existing 302 route contracts remain covered. Authorization is rechecked before every upstream disclosure and before publication.

Action feedback remains visible at the top of AI controls until the next action. Save/check/grant/request success and errors scroll into view and receive keyboard focus; reduced-motion preferences are respected. The browser suite verifies visibility and focus after both a successful save and a server validation error on the mobile provider form.

## Saved settings visibility

The provider form includes a read-only saved configuration summary showing mode, provider/model, masked key presence/suffix, free-only setting, backup provider/model and masked backup key, save timestamp, check timestamp and verification status. Unsaved form changes do not alter this persisted summary. Key input fields are replacement-only and clear after saving; full saved credentials are never returned to the browser.

Workspace owners using platform AI see the effective shared provider/model and check status without receiving platform key suffixes or credentials. Migration 000084 retains sanitized connection-check errors, so reloading still shows why a saved connection failed. A failed check reloads its saved metadata immediately. Changing provider settings clears the old error and requires a fresh check.

`tests/ai-settings-summary.test.mjs` runs the real React screen against a simulated local API without Docker. It verifies saved versus draft details, replacement key clearing/masking, reload, persistent failed checks, successful check state, inherited platform metadata, mobile layout and scoped WCAG automation. It does not verify PHP/MySQL persistence. During this update Docker's engine remained unresponsive; the migration, live deployment and database integration rerun are pending engine recovery. This limitation must not be described as live-verified functionality.
