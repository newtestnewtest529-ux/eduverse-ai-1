# Learning delivery status and next work

Reviewed against `LearningController`, `CourseworkController`, `CoursesController`, `learning.js`, API routes and existing automated scenarios on 29 November 2026. This is an implementation review, not a claim that the full LMS roadmap is complete.

## Working now

- Tenant-scoped course catalogues with draft/published/archived states and instructor ownership.
- Course modules with text, HTTPS resource links, validated rich practice blocks and uploaded MP4 lessons; author publication controls and enrolled-learner access.
- Private published course materials and scheduled external classroom joins with current permissions/time checks.
- Explicit learner enrollment and section/batch course enrollment. Admission section enrollment alone does not grant all courses.
- Independent learner lesson completion and a personal enrolled-course list.
- Assignments, deadlines, revised text submissions, grading/feedback, gradebooks and export.
- Separately entitled quiz functionality, including existing timed question-backed assessments, publication and scoring rules.
- Existing responsive web learning pages and role/workspace access checks.

Resource URLs remain external links. Private uploaded MP4s, published course materials, rich practice lessons and scheduled external classroom joins are now implemented; see [managed learning delivery](managed-learning-delivery.md) for bounds and permissions. Assignment answers now support private version-retained attachments; see [assignment files](assignment-attachments.md). Provider meeting provisioning and adaptive streaming/DRM remain pending.

## Learner player release

The Learning page now shows an API-backed progress card, module lesson navigation, one focused lesson reader, previous/next controls, and Continue learning. Continue opens the first incomplete published lesson in module/lesson order; after all published lessons are complete it becomes Review course. Module counts and current/completed states stay visible. Navigation and resource opening do not mark completion. Mark complete writes through the existing idempotent completion API, then refreshes progress and moves to an unfinished lesson. A failed save leaves the lesson incomplete and allows retry.

Within the current page, each course retains its selected lesson. After reload, choosing the course resumes at its first unfinished published lesson. This is completion-based continuation, not cross-device last-read tracking. Courses without published lessons show a useful empty state; assignments and assessments retain their existing panels. Authoring keeps its existing controls.

`GET /api/v1/learning/courses/{id}` adds `progress` for authorized learners: `total`, `completed`, `remaining`, integer `percent`, and nullable `next_lesson_id`. Authors receive null progress. Counts exclude draft/future lessons, and archived or unenrolled course access remains denied. This additive contract is documented in OpenAPI; run `scripts/document-learning-progress.py` to regenerate it.

## Recommended next implementation order

1. Extend the new player with explicit resume/last-read tracking if required, richer lesson content and measured accessibility checks. The current completion-based navigation is implemented. Managed MP4s and scheduled external classrooms are covered by the separate managed-delivery release; prerequisite/content-release policies remain pending.
2. Explicit reviewed post-admission course grants are implemented; see [admission course access](admission-course-access.md). Next define automatic section-to-course mapping, expiry and revocation policies if required. Course selection does not imply payment-based access or automatic enrollment in all courses.
3. Managed course materials now support private processed downloads, publication and bounded storage. Private assignment attachments are now implemented with revision checks and retained file history. Next define broader retention, archive cleanup and storage policies.
4. Uploaded managed MP4 playback and scheduled external-classroom link release are implemented. Next connect a selected conferencing/media provider for meeting provisioning, moderation, recording access, callback verification and asynchronous streaming/transcoding.
5. Add learning paths/prerequisites, content release dates, accommodations and richer engagement/progress reporting.
6. Native JSON course-content export and reviewed draft import are implemented; see [content packages](course-content-packages.md). Standards-based imports/integrations (for example SCORM/LTI/H5P) still need scoped compatibility targets, validated packages and interoperability tests.

## Evidence and limits

The existing `course authoring, enrolled access, publication, and independent learning progress` API scenario covers connected learning paths; the existing scheduling/batch-enrollment scenario checks section course access. Admission-completion tests verify that its Learning handoff navigates to the existing module without automatically granting course memberships. Existing tests also cover assignments, grading, instructor reassignment and related access boundaries. Provider meeting automation, standards imports, full accessibility coverage and production load remain unverified or unimplemented as described above.

Local player verification on 29 November 2026: two new player scenarios and eight captured outline response contracts passed (`tmp/learning-player-final.log`), all 19 existing API tests passed (`tmp/learning-api-regression.log`), and the focused course/learner-assessment/gradebook/fees browser workflow passed (`tmp/learning-browser-regression.log`; six unrelated browser scenarios were skipped). All 111 live core payload exchanges and 230 route contracts passed. The modified controller passed PHP lint. Desktop/mobile screenshots were visually inspected under `tmp/learning-player-qa`. These checks do not establish managed media support, complete accessibility certification or production load capacity.

See [managed learning delivery](managed-learning-delivery.md) for the current upload, live-launch and rich-content release. Native JSON content import/export is now covered by [course content packages](course-content-packages.md). Standards-based packages, provider meeting automation and broader retention/storage policies remain separate work.

Learner outlines now omit modules without visible published lessons, closing the draft-only module-title visibility gap. Content imports retain existing progress and append drafts rather than publishing or replacing course content.

[Assignment attachments](assignment-attachments.md) now covers private upload/answer/review workflows, stale-edit protection and read-only cleanup after grading.
