# Dynamic Workforce connection setup (eduVerse)

Workforce is the independent entitlement and usage control plane; eduVerse still handles users, institution permissions, teachers, learner consent, provider configuration and model requests. The central Learning Companion grant remains separate from eduVerse's local grant. There are no cross-database writes.

## One-time deployment prerequisites

Deploy the Workforce V1 pairing endpoint first. Deploy the eduVerse adapter update second. Keep the current `EDUVERSE_WORKFORCE_ENABLED=no` until validation is complete. Existing manual links and credentials are preserved; do not remove any existing tenant secret during rollout.

1. Run the additive eduVerse migration in the approved deployment environment (`php spark migrate`) after checking a backup. It adds `ai_workforce_central_credentials` without changing legacy links or reservations.
2. Use the existing `EDUVERSE_WORKFORCE_ORIGIN` set to the trusted Workforce HTTPS origin and `EDUVERSE_AI_CREDENTIAL_KEY` (the existing base64-encoded 32-byte credential encryption key). **Never replace an existing encryption key** just to set up this feature. Preserve it securely and include it in authorized disaster recovery.
3. Keep the global enforcement flag unchanged until the test institution is validated. Setting the global switch to `yes` is a separate rollout action: active links are checked against central policy and central reservations; paused links deny new AI calls; unlinked institutions retain their existing local flow.

## Every new institution

1. In eduVerse **Platform AI Control Center → Central connections**, find/select the institution. Copy the exact reference shown, e.g. `eduverse:42`.
2. In Workforce, register the matching business and grant the Learning Companion offer with the desired daily limit and access period.
3. In that business's **Integrations**, click **Generate pairing code**, choose eduVerse and enter the exact reference. Copy the single-use 10-minute code.
4. Paste it into the institution's **Central connections** form. eduVerse exchanges it over HTTPS, validates the workspace and stores the returned scoped bearer token encrypted with authenticated tenant/workspace/installation context. The browser never receives that token.
5. Review the returned central workspace ID. Select **Verify and activate**. This checks the central grant and remaining allowance. Global enforcement and all existing local AI checks still apply.

No per-institution Railway variable, token copy into server configuration, or Spark command is required. All local and central quotas still apply.

## Legacy migration and rotation

Pair an already-linked institution against its exact same central workspace. Its active/paused status is preserved; active replacements must verify the current grant. The encrypted credential takes precedence over the existing per-tenant environment token and never falls back to it if decryption fails. Validate the new connection and usage, revoke the old installation from Workforce, then remove the old environment secret when convenient (one-time legacy cleanup only). Repeated future credential rotation requires only the dashboards.

A different workspace cannot replace an already-mapped workspace. Any re-mapping needs an explicit migration review. If a connection fails after a code was consumed, check the central installation list, revoke the unused installation, and issue a new code. Old valid installations are intentionally not revoked until an operator verifies the replacement.

## Acceptance before enforcing

- Verify new pair and status, wrong institution reference, expired/replayed code, cancelled code, cross-tenant denial, and operator-only APIs.
- Verify the encrypted credential is not in API responses or logs; use synthetic test identities.
- Pair an already-linked staging tenant and verify the old working connection stays intact if pairing fails; verify the stored credential continues to work without the old environment token.
- Verify allowed requests reserve once, exhausted/paused/expired/revoked/timeout responses block centrally enforced model work, and existing institute/student controls still apply.
- Run `php tests/workforce-central-contract.php`, `php tests/workforce-pairing-contract.php`, and `npm run build:admin`. Test against disposable MySQL and both services before enabling production enforcement. The credential-migration rollback intentionally refuses to drop a nonempty credential table.

Workforce staging V2 still needs the equivalent pairing issuer and UI before switching that deployment. Other projects need a server adapter implementing the shared scoped API contract. Pairing does not migrate student records, configure an AI provider, process payments, or turn a ChatGPT subscription into API credits.

## Assisted WhatsApp messaging

When the institution's Central connection is active, the platform operator can open **AI Workforce Connect** directly from Central connections. The link is derived from the existing validated HTTPS central origin and stored workspace ID (no per-tenant variables or credentials in the browser). Workforce requires its own separate authorized session and enforces workspace access plus per-business assisted permissions. This is a navigation integration: no automatic import of admissions, fees, learner records, consent, or chat history. Record explicit adult customer/parent marketing permission in Workforce before preparing a message. This depends on the new assisted messaging deployment in Workforce V1; test both services in staging before using it. No new eduVerse database migration is needed beyond the pairing migrations already in this PR.
