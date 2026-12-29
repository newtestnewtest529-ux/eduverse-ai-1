# eduVerse AI Workforce — Razorpay sandbox acceptance runbook

This adds a **test-only, one-time hosted Payment Link** workflow to the centralized AI Control Center. It simulates the currently saved monthly price. It does not create subscriptions, collect real payments, issue tax invoices, recognize revenue, or enable AI access. Existing free/paid workspace grants and provider keys remain independent. Only implemented, enabled offers priced at ₹1 or more are eligible; Admissions Assistant additionally requires the admissions module.

## 1. Prepare an isolated local checkout

Run PowerShell on your Windows development machine, not against a production database:

```powershell
Set-Location 'C:\Users\vthete\Documents\Codex\2026-11-21\files-pasted-by-the-user-master'
git status
git fetch origin
git switch feature/ai-workforce-central-control
git pull --ff-only origin feature/ai-workforce-central-control
```

Do not switch/overwrite uncommitted work. If the billing change has been supplied as a patch instead of pushed, apply the patch **after** checking out its required baseline.

Use an isolated test database/compose project. Back up any local data you need before migrations. Do not reuse production credentials or expose the entire local app publicly.

## 2. Configure Razorpay Test mode (not Live)

In your Razorpay dashboard select **Test Mode** and create dedicated test API keys. Set up a separate test webhook signing secret; it must not equal the API secret. Find your account identifier (`acc_...`) and configure the following in the local, git-ignored `.env`:

```dotenv
EDUVERSE_WORKFORCE_RAZORPAY_TEST_ENABLED=1
EDUVERSE_WORKFORCE_RAZORPAY_TEST_KEY_ID=rzp_test_REPLACE_WITH_YOUR_TEST_KEY
EDUVERSE_WORKFORCE_RAZORPAY_TEST_KEY_SECRET=REPLACE
EDUVERSE_WORKFORCE_RAZORPAY_TEST_WEBHOOK_SECRET=REPLACE_WITH_DISTINCT_SECRET
EDUVERSE_WORKFORCE_RAZORPAY_TEST_ACCOUNT_ID=acc_REPLACE
```

Do not share, commit or paste credentials into chat. Keep the switch at 0 while configuring. The backend rejects live Key IDs and will not open checkout unless all settings are present. The gate checks configured fields, not provider availability; the real test checkout verifies connectivity.

For webhook-delivery testing you need a **public HTTPS test endpoint** forwarding only the webhook path to your isolated Docker instance, using a trusted HTTPS tunnel or existing test host you control. Do not expose the login, admin or other local routes. In the Razorpay Test dashboard configure URL:

```text
https://YOUR-TEST-HOST/api/v1/webhooks/razorpay/workforce-test
```

Use the same *test* webhook secret. Select only `payment_link.paid`, `payment_link.expired`, and `payment_link.cancelled`. Configure automatic capture in the sandbox. No browser success redirect is trusted; refresh the eduVerse ledger after payment. If the test webhook endpoint is not reachable, the platform operator can reconcile from Razorpay using test-key readback.

Official provider references:
- [Payment Links API](https://razorpay.com/docs/api/payments/payment-links/)
- [Payment Links webhook events](https://razorpay.com/docs/webhooks/payment-links/)
- [Fetch standard link with ID](https://razorpay.com/docs/api/payments/payment-links/fetch-id-standard/)
- [Fetch links by reference](https://razorpay.com/docs/api/payments/payment-links/fetch-all-standard/)
- [Test payments](https://razorpay.com/docs/payments/payments/test-card-details/)

## 3. Build, migrate and run checks

```powershell
docker compose up -d --build
docker compose exec -T app php spark migrate
docker compose exec -T app php spark migrate:status
# Tests are not copied into the app image; mount them into one-off app containers.
docker compose run --rm --no-deps -v "${PWD}/tests:/var/www/html/tests:ro" app php tests/ai-workforce-billing.php
docker compose run --rm --no-deps -v "${PWD}/tests:/var/www/html/tests:ro" app php tests/ai-workforce.php
docker compose run --rm --no-deps -v "${PWD}/tests:/var/www/html/tests:ro" app php tests/admissions-assistant.php
# Frontend build already runs during docker compose build (npm ci + npm run build:admin).
docker compose logs --tail 100 app
```

The static API checks can also be run on the host with Python 3, PyYAML and jsonschema:
```powershell
python tests/ai-workforce-billing-contract.py
python tests/ai-workforce-contract.py
python tests/admissions-assistant-contract.py
```

## 4. UI / real sandbox acceptance checklist

- [ ] Open the existing local eduVerse portal (default http://localhost:8080) as the platform operator.
- [ ] In Platform AI Control Center → Workforce offers, enable Learning Companion and set a test monthly amount (for example ₹499); publish the saved revision. Do not turn on planned offers.
- [ ] Switch to an active workspace owner; open AI Control Center → Test billing. Confirm the exact saved amount and test-only notice appear.
- [ ] Create test checkout, click the hosted test URL and verify Razorpay shows **test mode**. Use official sandbox payment details only, never real payment details.
- [ ] Complete the sandbox payment. Refresh the workspace ledger. Expect a verified test payment, matching amount/currency and a provider payment ID. Confirm the workspace's access grant did not change.
- [ ] Open the platform operator's Test billing tab; filter by the workspace ID and confirm the exact same order appears. Another workspace owner should not see it.
- [ ] Resend the same event from the Razorpay test dashboard. Expect a successful acknowledgement and no extra payment/order or change to totals.
- [ ] Test a failed or abandoned checkout. It must not show paid. The operator may reconcile from Razorpay, which reads only the provider's test link and matching captured payment. After the link expires/cancels, reconcile and verify the order closes without changing grants.
- [ ] Pause the offer or change the published revision. A stale quote must be rejected; an already-created order keeps its stored price.
- [ ] Disable the test switch (set 0 and recreate the app container). Existing test ledger remains visible but no checkout link is exposed and no new link can be created.
- [ ] Run the PowerShell smoke checks below with an authenticated test workspace owner and a distinct platform operator to validate API authorization and idempotency. No real money or automated payment is taken.

Ambiguous creation: an order is committed BEFORE the external create call. A timeout leaves an uncertain order; a second open link for the same workspace/offer is blocked. The platform operator can reconcile using its stored reference even if link ID was not saved. If no matching link exists, retry reconciliation later; only after 25 hours and a successful provider lookup showing no link can the old missing order expire. No manual paid status is accepted.

Totals are historical captured **sandbox** amounts, not cash, settlements, net refunds or recognized earnings. A paid record never regresses. Refunds, tax invoices, recurring subscriptions, usage billing and live activation are explicitly outside this release.

## 5. API smoke test (PowerShell)

Run `scripts/test-workforce-billing.ps1` against the local app after migrations. It prompts for each access token securely, checks the workspace ledger, operator restrictions, an unsigned webhook, invalid/stale quotes, and optionally creates a sandbox checkout twice with the *same* request key to verify order idempotency. The optional checkout should be done in a dedicated test workspace without an open order for the selected offer.

```powershell
.\scripts\test-workforce-billing.ps1 -WorkspaceSlug 'your-test-workspace' -OperatorSlug 'operator-workspace'
# Optional: creates one hosted test link (no payment); only after the sandbox is configured.
.\scripts\test-workforce-billing.ps1 -WorkspaceSlug 'your-test-workspace' -OperatorSlug 'operator-workspace' -CreateTestCheckout
```

A non-operator workspace token and operator token must belong to actual development accounts. Use a separate test workspace to verify isolation. Do not merge production until PHP/unit tests, MySQL migrations, React build, authenticated API tests, the real Razorpay Test hosted checkout and webhook tests all pass.
