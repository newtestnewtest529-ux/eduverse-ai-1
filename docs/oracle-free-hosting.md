# Oracle Always Free setup for EduVerse

Recommended for a small pilot, not a guaranteed production SLA. Verified 24 December 2026 against Oracle's Always Free resource and Free Tier FAQ documentation. A1 free allowance currently equals 2 OCPUs/12 GB total for Always Free tenancies, with 200 GB combined boot/block storage. Account-specific usage/labels remain authoritative. Capacity shortages and idle reclamation are possible. Do not upgrade to paid resources just to bypass capacity limits without reviewing cost.

Sources:
- https://docs.oracle.com/en-us/iaas/Content/FreeTier/freetier_topic-Always_Free_Resources.htm
- https://www.oracle.com/cloud/free/faq/
- https://render.com/docs/free

## Required user step

Register or sign in at https://signup.cloud.oracle.com/. Complete identity, payment-card verification and MFA personally. Never send the card, password, one-time codes or SSH private key in chat. Use a single legitimate account. Choose an available home region close to intended learners; Always Free resources must be created in the home region.

Create an Ubuntu VM using the Always Free-eligible VM.Standard.A1.Flex option only if the console confirms the configuration is within your allowance. Target 2 OCPUs/12 GB and a 50 GB boot volume, while accounting for other resources already in the tenancy. Use SSH public-key authentication. Keep the private key on your computer. If no free capacity is available, stop rather than selecting a paid shape automatically.

Share the VM public IP, SSH username, intended hostname and the local path to the private key (not its contents), or connect secure server access. An existing domain requires DNS control; the current freehosting.dev subdomain must not be assumed transferable. A domain purchase is not included in free compute.

## Deployment to prepare on the VM

Use a production PHP 8.3 FPM image, an HTTPS reverse proxy and MySQL with persistent storage. The current local Dockerfile uses PHP's development server and must not be exposed as a production server unchanged. Build/test all native dependencies on ARM64 before choosing A1 for this image; do not assume Python/PDF/video dependency compatibility solely from x86 local tests.

Serve website and /api/v1 on the same HTTPS hostname and use one database. Point the standalone app EXPO_PUBLIC_API_URL at that hostname plus /api/v1. Keep MySQL private; do not expose port 3306. Permit public 80/443, restrict SSH to the administrator source address, and configure both OCI networking and the OS firewall. Configure trusted proxy handling and application base URL for HTTPS without trusting arbitrary forwarded headers.

Persist private uploads, database, encryption keys and required signing/AI configuration. Configure CI_ENVIRONMENT=production, disable development CORS/debug mode and preserve all existing keys when migrating data. Back up existing data first; apply reviewed migrations, not an empty-schema import over existing records. Run exam/reminder workers on the same release as the website. Add bounded log rotation, backups and a restore test. Keep credentials outside the source archive and public web root.

## Verification before the standalone APK

1. Verify valid public TLS and an anonymous /api/v1/health JSON response from outside the local network, without a browser challenge.
2. Run mobile/scripts/check-public-api.mjs with EXPO_PUBLIC_API_URL set to the live endpoint.
3. Validate actual login, workspace isolation, required forms/uploads, courses, attendance, invoice/payment history and background worker operation. Keep production data out of destructive fixture tests.
4. Build with EAS profile standalone only after the public API is verified. This profile embeds the app JavaScript and requires a public HTTPS API address.
5. Install on a compatible Android device and test on mobile data and unrelated Wi-Fi with the development PC/Metro turned off. Validate native sharing and permissions separately.

## Current status

No Oracle account, VM, domain, public deployment or standalone APK has been provisioned by this guide. User account verification and server access are the next dependency. The existing development APK remains unchanged.
