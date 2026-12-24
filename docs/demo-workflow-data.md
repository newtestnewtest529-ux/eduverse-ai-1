# Verified workflow demo data

Created on 29 November 2026 using the application APIs in workflow order, not direct SQL inserts. All people, institutions, payments and service records are fictional. Existing workspaces were not seeded or modified.

## Current complete demo

- Workspace: `workflow_demo_e98e03b9` — Workflow Demo Institute, coaching institute.
- Sign in: http://localhost:8080/sign-in/workflow_demo_e98e03b9
- Owner email: `owner@example.test`.
- Local demo passwords and role account emails: `tmp/demo-workflow/workflow_demo_e98e03b9/credentials.json`. This directory is ignored by Git. Credentials are demo-only; no bearer tokens are written to the evidence files.
- Step-by-step API read-back evidence: `tmp/demo-workflow/workflow_demo_e98e03b9/verification.json`.
- Independent database and mobile UI checks: `tmp/demo-workflow/workflow_demo_e98e03b9/database-and-ui.json`.

## Insertion and verification sequence

| Step | Data/actions | Verification |
| --- | --- | --- |
| 1 | Separate workspace and owner | Authenticated identity and tenant ID |
| 2 | Institution profile, Asia/Kolkata, INR | Read back saved settings |
| 3 | Training cycle → Foundation Mathematics program → Morning Batch; Mathematics subject | Read back program/year and batch/program relationships and subject |
| 4 | Demo Teacher Meera → batch/subject grant | Teacher listing and saved grant ID |
| 5 | Aarav, Diya, Kabir → individual batch enrollment | Three saved profiles and enrollment IDs |
| 6 | Session on 29 November → present/late/absent | Three-person roster before marking, saved roster statuses afterward |
| 7 | Draft course → module → published text lesson → publish course → enroll current batch | Three active course enrollments |
| 8 | Learner signs in and completes lesson | Learner course access and persisted completion timestamp |
| 9 | Assignment → learner submission → version-checked grading | Gradebook shows 9 points |
| 10 | INR 1,200 invoice → INR 500 offline payment | Learner reads partial status and INR 700 balance |
| 11 | Guardian → explicit learner permissions | One linked learner; attendance and invoice visible to guardian |
| 12 | Library title → two barcode copies → active learner loan | Learner loan list contains the issued item |
| 13 | Student announcement | Visible in learner announcement feed |
| 14 | Shuttle/route → transport assignment; hostel/room → hostel assignment | One saved transport and one hostel assignment |
| 15 | Application → admission of Isha into Morning Batch | Admitted status, enrollment ID and four learner profiles |

Direct MySQL checks found four learners, four batch enrollments, three attendance records and one lesson, with zero broken tenant-matched enrollment or session references in the checked joins. Mobile Chromium checks verified saved data in People, the academic session selector, Course catalogue, Finance, and Library without horizontal overflow.

Isha was admitted after batch course enrollment. She has a batch enrollment, but was not automatically enrolled in the course and has no attendance mark. This is intentional evidence of the current application behavior, not a claim of automatic synchronization. Payments are local offline accounting records and do not transfer money. This sample does not seed exams, report publication, deployment operators, online payment providers or unimplemented modules.

## Repeat locally

With the app and database running, run `node scripts/seed-workflow-demo.mjs`, then `node scripts/verify-workflow-demo.mjs tmp/demo-workflow/<new-workspace-slug>`. Set `EDUVERSE_TEST_BROWSER` to a Chrome executable if Playwright Chromium is not installed. Docker is required for the independent database check. The seeder accepts localhost only; each run creates a new isolated workspace and stops immediately on a failed step. It is not a reset or duplicate-free rerun for an existing workspace. The 14-day trial applies to optional modules.

The initial script development run stopped at grading because its request used the wrong version field. The server rejected that request; the script was corrected to use `version_number`. Its partial isolated workspace, `workflow_demo_b3d2a219`, is retained as failed-run evidence and should not be used as the complete demo. The complete workspace above passed all 15 steps.
