# eduVerse → AI Workforce: first business pilot

The two services remain independent, with their own MySQL databases and login systems. Central Workforce controls the **learning_companion** quota; eduVerse still enforces its institute, learner, consent, source and provider checks, and performs the model call. The existing local grant and test Razorpay flow are unchanged. Admissions and other offers are not migrated in this pilot.

## 1. Prepare the central business
- Sign into the AI Workforce operator dashboard.
- Create **eduVerse** (or **eduVerse – TEST-1** for a test institution), industry Education. Use a separate central business per eduVerse institution so quotas and connector access cannot leak between institutions.
- Enable the external **Learning Companion** offer and grant a small manual/test daily allowance. Suggested pilot: 10 requests/day for 7 days (no paid checkout).
- Create a server-only installation with external reference `eduverse:<institution-id>`; type eduVerse if using V1. Grant only `policy:read` and `usage:reserve`. Record the workspace ID (32 lowercase hex characters) and copy the installation token directly into the eduVerse Railway service's secret variables. Do not place it in Git, local source files, browser JavaScript, shared docs or logs.
- V1 and V2 expose the same connector API. V2 requires selecting `Dockerfile.v2` and a NEW dedicated MySQL database; do not point it at populated V1 or eduVerse databases. Changing the existing service image does not migrate workspace accounts or records.

## 2. Deploy the additive migration
Back up the eduVerse database and verify the deployment revision. The new migration adds two tables only; no existing learner records, offers, subscriptions or provider keys are modified. Run on the eduVerse application container (not Workforce):
```sh
php spark migrate:status
php spark migrate
php spark migrate:status
php spark workforce:central status test-1
```
Replace `test-1` with the intended institution's actual tenant slug. The status command identifies the existing numeric institution ID and exact credential variable name. Do not create a new eduVerse tenant just to link the platform.

## 3. Set eduVerse service variables in Railway
```dotenv
EDUVERSE_WORKFORCE_ENABLED=no
EDUVERSE_WORKFORCE_ORIGIN=https://ai-workforce-platform-production-570ed651.up.railway.app
EDUVERSE_WORKFORCE_TOKEN_<numeric-institution-id>=<scoped installation token>
```
Replace placeholders, never commit real credentials. The Workforce service and eduVerse service must retain separate DATABASE_URL/database configuration. After deployment with the variables, run:
```sh
php spark workforce:central link <tenant-slug> <central-workspace-id>
php spark workforce:central status <tenant-slug>
```
The command reads the policy to verify that the supplied credential belongs to that precise workspace, and creates the local mapping. It does not grant eduVerse permissions or send student content. An institution can be linked to one unique central workspace. Existing links cannot be silently remapped. The status command is read-only and does not reserve units.

## 4. Controlled activation
First validate on a staging/test institution with a teacher-approved lesson, a test learner and existing local consent/authorization/provider configuration. Set `EDUVERSE_WORKFORCE_ENABLED=yes` and redeploy only after verifying the mapping and a central manual/test grant. Unlinked institutions retain the current local flow. Each newly authorized learning companion turn persists a cryptographically random opaque event ID, checks the central policy, then makes one reservation; a duplicate or a denied/unavailable/malformed response prevents provider execution. There is no student ID, name, lesson, question, answer, consent record, provider key, or payment data in central API payloads. Local consent and source/provider rechecks still run before each provider call. The reservation consumes one unit per logical turn, not per provider attempt; it remains consumed if later generation or publication fails. No automatic refund or cross-system transaction is claimed.

Test: accepted request increments central usage once; duplicate eduVerse request does not re-execute; central workspace pause, offer disable, revoked key and exhausted grant deny new execution; wrong workspace token is denied; unlinked institution works unchanged; unsupported central endpoint fails closed; local learner consent, institute grant and quotas remain enforced. Test billing remains sandbox-only. No live charges.

## 5. Operations / rollback
```sh
php spark workforce:central pause <tenant-slug>
php spark workforce:central status <tenant-slug>
```
Pause denies new centrally enforced work for that linked tenant. Re-run `link` with the same workspace to resume after checking its policy. To deliberately return all institutions to their previous local entitlement flow, set `EDUVERSE_WORKFORCE_ENABLED=no` and redeploy; this is an explicit bypass of central policy, not an automatic fallback. If migration rollback is required, disable the flag before rolling back and back up the two new tables; rolling back removes only new mapping/receipt metadata. Revoke obsolete tokens in Workforce after confirming the new token and mapping. Never use a shared token across unrelated institutions.

Centrally hosted FAQ/admissions agents and billing consolidation are future independent integrations; local paid/test entitlements must not be treated as central subscriptions or vice versa.
