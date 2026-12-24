# Admin navigation and subscription modules

The admin panel uses a React shell with searchable, role-aware navigation, clean `/portal/{module}` URLs, browser history, mobile navigation, loading states, and error recovery. React owns the shell and subscription editor. Existing module forms remain in compatibility adapters during the incremental migration.

Each selected module downloads its HTML fragment and initializes its scripts and API reads once per page session. Switching tabs preserves the initialized module state. Mutations retain their existing refresh behavior. Reloading the page fetches current data for the selected route. Overview loads its own next-step API, without starting all other modules. Authentication identity is shared during the page session; server authorization still runs for every API request. Module grants are refreshed when navigating, and expired grants are rejected by the server.

The initial generated shell is approximately 5 KB, compared with the original approximately 35 KB page. The Node build extracts fragments from `portal.html` so existing forms have one source of truth. `admin/module-panels.json` defines the fragment boundaries; `admin/runtime.js` declares script dependencies. Shared dialogs and small helpers remain in the shell. React's `lazy` and `Suspense` split the page adapters and subscription editor. Module data loading uses explicit loading/error states, since Suspense does not automatically handle API calls in effects.

## Included modules

| Basic modules, always available | Optional modules |
| --- | --- |
| Identity, workspace settings, people, academic setup, attendance, learning, agenda, family access, and basic communications | Admissions, Finance, Assessments, Report cards, Library, Campus, and Connected workspace reporting |

Role permissions remain independent of subscription access. Enabling Finance never grants a teacher or student finance management permissions. Library fine workflows require both Library and Finance. Assessments are an add-on within the otherwise basic learning module. Disabled assessment results are excluded from family summaries, gradebook totals, agenda activities, calendar feeds, and due reminder generation.

## Access plans

| Plan | Optional modules included |
| --- | --- |
| Basic | Individually assigned add-ons only |
| Growth | Admissions, Finance, Assessments, and Report cards, plus individually assigned add-ons |
| Enterprise | All optional modules |
| Full access trial | All optional modules for 14 days after registration |
| Existing full access | Existing workspaces retain their previous module access through migration |

The trial duration and plan bundles are initial product defaults, not pricing offers. Paid grants whose UTC expiry has passed fall back to Basic, including removal of optional add-ons. Core modules remain available and records are retained. No scheduled task is required for expiry enforcement. Missing entitlement records fail closed to Basic.

`tenant_module_access` stores the current plan, additional modules, expiry, and revision. It is separate from the existing billing foundation tables, whose records are preserved. The server checks the resolved API controller and normalized route, so hiding navigation is not the enforcement mechanism. Public admissions and composite overview/agenda/family responses also respect module access.

## Administration

Workspace IDs are shown in the Platform workspaces directory. Use that ID in the subscription editor to load and review the target workspace name before saving.

Workspace owners can inspect their plan in **Plan & modules**. Only a server-provisioned deployment operator can load another workspace subscription and replace its plan, add-ons, and expiry. Changes require an audit reason and the last observed revision. Concurrent stale saves return 409. The audit event retains the old and new access settings and the actor.

Provision or revoke a deployment operator using the existing `php spark platform:operator grant|revoke <workspace-slug> <email>` command. Granting a workspace role through an invitation does not create deployment operator access.

The versioned endpoints are `GET /workspace/modules` and deployment-operator-only `GET` and `PUT /platform/workspaces/{id}/subscription`. Native clients can use the same entitlements and continue to depend on server-side module and role enforcement.

## Build and checks

Run `npm ci` and `npm run build:admin` for a local asset build. The Docker build runs the same build in a Node stage, then copies the assets into the PHP image. Templates and scripts are downloaded lazily; installing React does not move business rules out of the APIs.

`tests/admin-modules.test.mjs` covers deferred requests and markup, repeat navigation, browser history, clean deep links, role and tenant restrictions, trial/basic/add-on/expiry behavior, stale saves, operator editing, and narrow layouts. Existing browser workflows now open the module they exercise. The CI browser suite limits concurrency because the local PHP development server is a shared resource.

The completed validation run passed all 24 browser scenarios, all 19 API integration checks (including nested academic scenarios), and 110 live OpenAPI payload checks. Route coverage includes all 179 versioned operations. Desktop and narrow-screen layouts were visually reviewed.

The component-loading approach follows the official [React Suspense guidance](https://react.dev/reference/react/Suspense).

## Remaining rollout work

1. Move legacy module forms into native React components incrementally, retaining their API contracts and existing scenario tests. A full form rewrite is not included in the initial shell migration.
2. Connect verified billing provider webhooks to audited entitlement changes, including renewals, cancellations, payment failure grace periods, reconciliation, and refunds. The current operator editor assigns access and does not collect money.
3. Define commercial pricing, seat/storage limits, AI token budgets, metered usage, upgrade/downgrade policies, and billing notifications before selling subscriptions.
4. Add a shared query-cache policy, explicit refresh controls, fine-grained permission descriptors, and consistent accessible form/table components across modules. Extend visual, accessibility, and cross-browser testing as each module is migrated.
5. Validate production hosting, cache invalidation, CSP, monitoring, load behavior, and data recovery. The local PHP development server is not the production deployment target.

## Shared controls and guided setup

`admin-shell.css` centralizes button appearance across the React shell, legacy module controls, and dialogs, including primary, disabled, hover, and keyboard focus states. The overview provides a Start here sequence for institution profile, academic structure, people, enrollment/scheduling, and learning content. The guide now calculates completion from saved workspace records: official email/time zone/currency, academic period/class/section, learner records, active enrollment plus a scheduled session or published course, and at least one lesson. It shows progress and the first unfinished step. This is an initial setup checklist, not a production-readiness certification.

Workspace managers can customize navigation to show only subscription-enabled modules. The preference is stored per workspace and user in the current browser. It does not change grants or role permissions, and is not a shared server-stored workspace layout. Server-persisted layouts, custom module ordering, and configurable dashboard widgets remain future work.

Navigation groups support keyboard-accessible collapse/expand controls. Group state is saved per account and workspace in this browser. Navigating to a module expands its group; searching temporarily expands groups to reveal matching links. Collapsing a group does not initialize its modules or change permissions.

## Saving during setup

Successful setup writes refresh the checklist from the home API. A persistent confirmation highlights the recommended next module and offers an explicit Continue action; it does not navigate away before the administrator can review the saved details. Its navigation group expands automatically. Profile saves repaint fields using the server response and show a five-second toast. Failed writes retain form errors and do not advance setup. If a progress refresh fails after a successful save, the UI distinguishes that refresh failure from a save failure.

Attendance now explains its setup prerequisites and automatic per-learner saving. Managers see readiness checks and direct actions for missing academic records. Class, section, enrollment, bulk enrollment, and session forms are disabled until their required choices exist. Learners must be enrolled on or before the session date to appear in the roster.
