# Platform owner console

Deployment operators now land on `/portal/platform-overview` when signing into `/portal`. The operator sees platform navigation and a “Platform owner · all workspaces” header, rather than only their institution's daily dashboard. “Open my workspace” explicitly returns to their own institution; it is not impersonation of the inspected institution. Ordinary workspace owners/admins continue to receive their own role dashboard and cannot access the platform inspection APIs.

## Implemented platform-wide visibility

- Totals for all registered workspaces, users, learners, staff, groups, courses, admissions and invoices.
- Workspace-type and access-status distribution.
- Outstanding institutional invoice balances grouped by currency. Void invoices and reversed payments do not contribute; this is not platform subscription revenue or collected cash.
- Searchable, paginated workspace directory (25 rows/page), showing name, slug, ID, type and status.
- Workspace inspection: institution profile, effective subscription, stored record counts, currency balances, paginated member name/email/role/status, latest ten groups and latest ten courses.
- Links to the existing subscription and suspension/reactivation controls. Those controls retain their own reason, revision and audit checks. The inspected workspace ID is displayed for use in those controls; it is not automatically filled.

Platform totals include test fixtures, the operator's registered home workspace, and suspended institutions. No automatic exclusion or fabricated active-customer metric is applied. Users means saved accounts, not monthly active users. Staff and learner counts come from their profile tables.

## API and access boundaries

`GET /api/v1/platform/overview` and `GET /api/v1/platform/workspaces/{workspaceId}/overview?page=1` require an authenticated, server-provisioned deployment operator. A tenant `platform_admin` role alone is insufficient. The request keeps the operator's original tenant header; replacing it with a customer's slug fails authentication. The server resolves the target workspace from the authorized path parameter, not browser-provided SQL or arbitrary table names.

Both responses are private/no-store. Successful platform and institutional inspection requests write `platform.overview_read` or `platform.workspace_overview_read` audit rows; the latter records the target tenant and operator actor. Password hashes, credentials and session tokens are not selected. These new inspection audit events are stored in audit_logs; the existing access-history view still displays status/calendar changes only.

This does not expose every underlying record or attachment. Individual submissions, question/answer content, report snapshots, private messages, uploaded admissions documents and all historical transactions do not have cross-workspace inspector screens. Full audit browsing, operational alerts, platform subscription revenue, user impersonation and bulk cross-tenant mutations are not implemented. Institution dashboards remain tenant-isolated; the new access is a separate operator-only read model.

## Verification

`tests/platform-overview.test.mjs` creates isolated operator/customer fixtures, checks ordinary-owner denial and missing-auth denial, reads a known customer's profile/member/course records and INR 75 balance, checks pagination and unknown workspaces, rejects a mismatched tenant header, verifies inspection audit rows, checks the operator's initial platform landing and mobile drill-down, switches explicitly back to the operator's own workspace, and confirms access is lost after revocation. It revokes its temporary test operator; the user's demo operator remains enabled.

The platform test, existing module grant/navigation test and setup-dashboard test passed. API contract route coverage is now 183 operations. Screenshots are retained in `tmp/platform-qa`. Production performance/load and a full accessibility review remain open.
