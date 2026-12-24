# InfinityFree temporary testing upload

This is a limited testing build for https://eduverse.freehosting.dev/, not the full production deployment. It contains no local database records, no real learner accounts, no saved AI provider credentials, and no database password. The application and dependencies have been built already; the host does not need Node, Composer, Docker or a shell.

## Upload and configure

1. Rotate the database password that was shared in chat. Keep the replacement private.
2. Extract the ZIP on your computer. Using FTP or the hosting file manager, upload the CONTENTS of `htdocs/` into the domain's `htdocs` directory. Include hidden `.htaccess` and `.env` files. Do not upload the ZIP, `database/`, manifest or these instructions into the website directory.
3. Visit `https://eduverse.freehosting.dev/_private/eduverse/.env`. It MUST return 403 Forbidden. Confirm `_private/eduverse/composer.json` also returns 403. If either is readable, stop and correct the Apache protection before entering any credentials.
4. Edit `htdocs/_private/eduverse/.env` using the host file manager. Replace `REPLACE_WITH_ROTATED_DATABASE_PASSWORD` with the rotated password. The hostname/database/username are already set to the supplied account. Preserve the two generated encryption keys. Do not copy your local .env over this file.
5. Enable the domain's SSL certificate and HTTPS. Visit `https://eduverse.freehosting.dev/hosting-check.php`. Every prerequisite should pass. The checker does not reveal secrets and does not test the database. Delete it after setup. Do not weaken encryption, permissions or upload validation to pass a check.
6. In phpMyAdmin, select `if0_43575636_eduverse`. It must be EMPTY. Import `database/01-empty-schema.sql`. If it contains existing data, back it up and choose a separate empty database; do not overwrite it. If the database changes, update the private .env accordingly. Do not run schema import repeatedly over an existing application.
7. Open `/register` and create YOUR workspace/owner account. Use a private strong password. There are no bundled login credentials.
8. To make your owner a platform operator, edit `database/02-grant-your-owner.sql` with your exact owner email and workspace slug, then run that SQL in phpMyAdmin. Sign out and back in. This step grants broad platform privileges only to the account you identify.
9. In Platform AI, select a provider/model and save a valid key. Check the saved connection, grant your workspace a small allowance, authorize a synthetic learner and approve a sample lesson. The previously rejected Groq key is not included in this package.
10. Add a learner through the portal and test sign-in, a published course, enrollment, attendance, manual fee records, CSV/Excel, images and text. Use synthetic test data only. Validate email separately before relying on invitations or account recovery.

## Reduced capabilities

PDF upload/export/receipts and PDF board backgrounds are disabled. Server-side video processing is disabled. Images, text, CSV and Excel remain candidates for testing, subject to host extensions and limits. No unsafe upload sanitizer is bypassed. Raw video processing is not substituted with unvalidated file storage. Local Ollama cannot run here. Hosted AI depends on outbound HTTPS, provider limits and valid credentials; it must be tested on this actual account.

The assessment and reminder background workers cannot run on this host. Automatic reminders, scheduled exam finalization and scheduled AI retention cleanup are unavailable. Do not test timed exams as production-ready or enable retention promises requiring these jobs. Do not configure external cron workarounds prohibited by the host. Real email needs a compatible external SMTP service and separate verification.

The site displays a testing notice; PDF choices are disabled and direct PDF requests fail with a descriptive 503 response. Public search indexing is disabled. There is no public installer, migration endpoint, web shell or automatic platform-owner registration. The SQL import is performed through your authenticated hosting control panel.

## Files and security

- Public assets and the single index.php entry point live in `htdocs/`.
- The application, vendor dependencies, configuration, writable cache/logs/sessions/uploads live under the access-denied `_private/eduverse/` directory.
- Only the writable subdirectories need PHP write access. Start with directories 755 and files 644; do not set the whole site to 777.
- The supplied SQL is generated from a fresh MariaDB database with zero users. It is not an export of your local data.
- SQL locking uses syntax shared by MySQL and MariaDB. The schema uses utf8mb4_unicode_ci.
- InfinityFree's browser challenge can restrict automated API clients, mobile apps and service callbacks. This build does not bypass those restrictions.
- Use an FTP client to upload extracted files; the ZIP may exceed the hosting file limit even though individual files do not.

## Verification boundary

Local packaging checks and MariaDB migration checks do not establish compatibility with every setting on the remote account. The domain, certificates, PHP extensions, database import, directory denial, email and real AI must be checked after upload. No remote files or database records were changed while preparing this package.

To replace this test deployment later, preserve its private encryption keys and database backups, then deploy to a server supporting the full workers/Python/video architecture. Do not expose this testing build to real institutes as a complete production release.

Package verification: all 84 migrations ran against a new MariaDB 11.4 database and the export contained zero users. The additional Apache/runtime regression was blocked by a Docker engine stall. The remote host has not been tested. Check private-directory HTTP denial before entering real credentials.
