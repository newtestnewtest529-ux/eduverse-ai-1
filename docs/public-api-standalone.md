# Public HTTPS API and standalone APK readiness

The current public host returned HTTP 200 text/html with a browser challenge at /api/v1/health, not the JSON API. No challenge bypass was attempted. Existing shared-hosting packaging also disables workers/PDF/video; it is not a complete public backend for the mobile platform.

Hosting access is required to proceed. Deploy the current PHP 8.3/MySQL application and the existing exam/reminder workers, persistent private uploads and backups behind HTTPS. Preserve production encryption keys and existing database data; use reviewed migrations rather than importing an empty schema over it. Keep website and mobile on the same versioned API and database. No hosting account was provisioned, billed or published in this change.

The new mobile standalone profile sets developmentClient=false and produces an internally distributed APK with embedded JavaScript. It rejects missing, HTTP and local API addresses. Supply EXPO_PUBLIC_API_URL with the actual deployed public HTTPS /api/v1 base; no placeholder URL has been configured for a real build. Run scripts/check-public-api.mjs, then authenticated workflow tests, before submitting EAS build --profile standalone. Health alone does not verify authentication, uploads, payment history or worker delivery.

The standalone APK and public deployment remain pending hosting/provider access. Existing development APK is unchanged and still requires local Metro/API services.

Validation: TypeScript, ESLint and all 60 core/configuration tests passed. Live health probing confirmed the existing address serves HTML rather than JSON. See `mobile/test-results/standalone-readiness.json`.
