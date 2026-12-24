# Role-aware operational dashboard

The portal Overview now uses live `/api/v1/home` data rather than making the module directory the main content. `RoleOverview` provides the additive `overview` response documented in OpenAPI; mobile apps can consume the same data later. Requests are authenticated, tenant-scoped, and private/no-store. No external analytics or AI integration is used.

| Current role | Dashboard content |
| --- | --- |
| Organization owner / workspace platform admin | Workspace learner and group counts, today's sessions, unmarked attendance entries, ungraded submissions, submitted admissions when enabled, outstanding invoice balances when Finance is enabled, attendance recording progress and first six sessions today |
| Teacher | Visible learner and permitted group counts, today's permitted sessions and attendance recording progress, submissions waiting in their instructor-owned courses. No institution-wide Finance or Admissions cards |
| Accountant | Outstanding invoice balances, separated by currency, when Finance is enabled |
| Librarian | Catalogue title count, active and overdue loans when Library is enabled |
| Student | Their enrolled published courses, published lesson completions and completed focus minutes this week, plus existing next-action items |
| Guardian / parent | Linked learner count plus existing permission-scoped family overview items |

Coaching institute and training center manager headers use their workspace type. A manager is currently an owner/admin account; this change does not introduce a separate principal or institute-manager permission role.

## Meaning of the figures

- Learners means saved profiles, not daily attendance or active paid subscribers.
- Teaching groups means accessible sections/batches, not only groups with a session today.
- Today follows the institution's configured time zone, including UTC day-boundary conversion and legacy null-UTC wall-time handling.
- Expected attendance is the count of active enrolled learner/session pairs for today's sessions with enrollment date on/before the session date. Future sessions today are included. Recording coverage is marked/expected, not an attendance percentage. Absence is shown only for recorded absent marks in that roster scope.
- Grading backlog means submitted assignments with no graded_at, scoped to instructor-owned courses for teachers.
- Outstanding balances use invoice item totals minus status=paid payments of the matching currency. Void invoices are excluded; reversed payments do not reduce the balance. Each currency remains separate, and all due dates are included. These figures are not collected revenue or overdue-only debt.
- Sessions are sorted chronologically and capped at six displayed rows; the count card includes all matching sessions today.

## Presentation and interaction

The dashboard has a dated header, explicit last-loaded time and refresh control, responsive metric cards linking to relevant modules, a recording progress indicator and daily schedule. All-section links are secondary and collapsed by default. Existing role-specific priority cards remain available below. Setup history remains compact after completion. The sticky save banner was removed so it cannot cover dashboard headings.

Loading and refresh failures are explicit; a failed refresh retains previously loaded values with their previous timestamp. Data refreshes on overview mount or manual refresh, not continuously. Other devices' changes require refresh. Pending task lists remain separately refreshable through the existing overview control.

## Validation and limits

The expanded setup-dashboard test verifies known invoice totals after partial payment, zero visible learners/sessions before a teaching grant, permitted attendance after a grant, no teacher Finance/Admissions cards, and a separate workspace with no leaked learner or balance values. It also checks real setup completion and learner navigation. Setup-save and personal-metrics browser tests pass. The API regression run passed 19 checks; route coverage and 111 live payload checks passed. Desktop/mobile screenshots are retained under `tmp/dashboard-qa`.

This is an operational summary, not a complete BI system. Historical trends, comparisons, configurable widgets, intervention recommendations, exact-row drill-down for every card and production load testing remain unimplemented or unverified. No invented growth percentages, predicted risk labels or placeholder chart values were added. Accountant/librarian/guardian summary branches still need dedicated dashboard-specific regression fixtures beyond the existing underlying workflow tests.
