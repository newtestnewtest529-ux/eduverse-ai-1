# Managed learning delivery

Open **Learning**, choose a course, then expand **Course materials and managed videos** (authors), **Course materials** (learners), or **Live classrooms**. These panels load their API data only when opened. Current course instructors and workspace owners/admins manage delivery; enrolled learners access published course content. Learning remains a basic module.

## Uploaded video and course materials

Authors select Upload course asset. Supported uploads are:

| Kind | Input and processing | Bound |
| --- | --- | --- |
| Managed video | MP4 with one H.264/yuv420p video stream and optional AAC audio; server MIME and FFprobe inspection | 25 MB; 1 second to 2 hours; 1920 pixels per side and 1080p pixel area |
| Course material | UTF-8 text, PNG/JPEG/WebP, or unencrypted PDF | 4 MB original and processed size |
| Images | Decoded, resized within 1200 by 1200 and reencoded as PNG; source bounds apply | Source at most 4096 pixels per side and 8 megapixels |
| PDFs | Existing private PDF processor rebuilds pages as rasterized PDF, removing active content | At most 10 normal-sized pages |

The initial local storage implementation keeps private binary contents in MySQL, outside public web paths. There is a fixed 250 MB learning-asset quota per workspace and a 100-asset course limit. These are product bounds, not subscription metering or evidence of large-scale capacity. Large video libraries need a dedicated object-storage/CDN and asynchronous media pipeline.

Materials are draft by default. Publish material makes it available to enrolled learners in a published course. Draft materials remain author-only. Video visibility is controlled by referencing lessons, rather than a separate public file flag:

1. Upload an MP4 video in the intended course.
2. Add/edit a lesson, choose Managed video and select the uploaded file.
3. Publish the lesson. Enrolled learners can load the private video only while at least one referencing lesson is published and currently visible in that course.
4. Learners explicitly click Load private video. The web player fetches the bounded file with bearer authorization and creates a temporary browser object URL. Navigation pauses playback, aborts pending video fetches and releases temporary URLs. Loading errors permit retry. Playback does not automatically mark completion; the existing Mark complete action remains explicit.

The content API supports single byte ranges for authenticated clients, including future native players. The current web player buffers the bounded MP4 as a blob; it is not adaptive/HLS streaming, DRM, transcoding or watch-time analytics. Already downloaded files and buffered bytes cannot be remotely revoked. Every new content request rechecks course enrollment, publication and tenant scope.

While an asset exists, upload keys make identical retries return the original asset. Removing an asset also removes its upload-key record. The digest covers original file bytes and upload terms, so reprocessed PDF timestamps do not change retry identity. Changed content with the same key conflicts. Material visibility changes and removals require current revisions. Referenced videos cannot be deleted; change the referencing lessons first. Quota/file writes and lesson references use a dedicated tenant delivery lock and transaction boundaries, preventing attachment/deletion and quota races.

Optional ClamAV uses the existing `EDUVERSE_CLAMAV_HOST`/`EDUVERSE_CLAMAV_PORT` settings. Set `EDUVERSE_LEARNING_REQUIRE_SCAN=true` to require scanning for all learning uploads; required scanning fails closed if the scanner is not configured or unavailable. Inspection/sanitization without configured antivirus is not a malware-free certification. Scanner availability is not established by the local tests.

## Rich lessons and practice checks

The lesson editor supports Text, HTTPS resource link, Rich content and practice, and Managed video. Rich lessons contain one to 20 ordered blocks: paragraph, heading, callout and multiple-choice practice. Authors can add/remove/move blocks and configure two to five practice choices, a correct answer and explanation. Each block has bounded text; the lesson content retains its 16,000-character bound and requests are bounded to 100 KB.

Content is validated JSON rather than arbitrary HTML or executable embeds. The reader creates text nodes and native controls. Practice checks provide local feedback only: answers are present in the delivered content, no grade is recorded, and checking an answer does not complete a lesson. Use the separate assessment module for graded or timed examinations. This does not implement H5P, SCORM, LTI, prerequisite paths or standards-based package import/export. Native JSON lesson-content transfer is now available separately through [course content packages](course-content-packages.md).

## Scheduled live classrooms

Authors first create a meeting in their provider, then choose Schedule live classroom. Enter a title, local start/end times and its HTTPS provider meeting URL. The client sends UTC timestamps; lists display device-local time and identify this behavior. Duration is five minutes to eight hours. Classrooms can be edited, cancelled and restored with revision checks; creation uses an idempotency key.

The default allowed meeting hosts are `meet.google.com`, `zoom.us` (including Zoom subdomains), `teams.microsoft.com` and `meet.jit.si`. Deployments can set exact trusted hosts using `EDUVERSE_CLASSROOM_HOSTS`; custom/self-hosted hosts require explicit configuration. URLs cannot contain credentials, a port or fragment. The server does not fetch meeting URLs.

Enrolled learners see schedule metadata without the provider URL. Join becomes available from 15 minutes before start through the scheduled end; Refresh classroom availability updates a page left open across a boundary. Request classroom join link rechecks current enrollment, publication, cancellation and time, then displays an explicit external provider link. The request is audited, but it is not attendance or proof that the learner entered a meeting. Cancellation prevents new link requests; a provider URL obtained earlier still requires provider-side security controls.

This is a scheduled external-classroom launch workflow. No live meetings were created by the test suite. Provider API provisioning, host/moderator authentication, participant admission, recording synchronization, native conferencing and webhook-verified attendance are not connected. Meeting ownership, lobbies, participant permissions and provider availability remain the institution/provider responsibility.

## Versioned APIs and operations

- `GET/POST /api/v1/learning/courses/{courseId}/assets`: paginated metadata/storage and multipart upload.
- `GET /api/v1/learning/assets/{id}/content`: private bytes; supports single ranges (206) and invalid-range responses (416).
- `PUT/DELETE /api/v1/learning/assets/{id}`: revision-protected material publication or removal.
- `GET/POST /api/v1/learning/courses/{courseId}/classrooms`: paginated schedules and creation.
- `PUT /api/v1/learning/classrooms/{id}`: revision-protected editing/cancellation/restoration.
- `POST /api/v1/learning/classrooms/{id}/join`: authorized time-bound link release.
- Existing lesson creation/update accepts `blocks` or `video` content types. Video content is a canonical asset ID from the same course; blocks are validated JSON.

All writes enforce current instructor/workspace authority and record audit events. Learners cannot upload or change delivery resources. Migration 000071 creates asset, classroom and delivery-lock tables. OpenAPI now covers 241 operations. Regenerate this addition with `python scripts/document-managed-learning.py` after the learning-progress generator. The Docker runtime includes FFmpeg for video inspection and retains all existing application-level upload limits; its transport ceiling is 25 MB per file/28 MB per POST.

## Verification and references

`tests/managed-learning.test.mjs` covers private/draft/published materials, tenant/role boundaries, upload validation and retries, revision conflicts, real and malformed/unsupported MP4s, same-course video references, draft lesson gating, byte ranges, reference-protected deletion, block validation and malformed/oversized lesson requests. It also covers scheduled joins, cancellation, stale updates, conflicting create retries and omitted learner join URLs. Browser scenarios exercise the author upload/editor/classroom journey and a 390-pixel learner practice/video/material/join journey, including lazy panels and released media on navigation. Practice/video interaction must leave completion unchanged until the explicit completion API is used.

FFprobe inspection follows the [official FFmpeg documentation](https://ffmpeg.org/ffprobe.html). Future embedded/self-hosted conferencing should use the chosen provider integration; Jitsi documents its [IFrame API](https://jitsi.github.io/handbook/docs/dev-guide/dev-guide-iframe/). These references do not imply that provider account provisioning or an embedded Jitsi classroom has been implemented here.

Local release verification on 29 November 2026 passed all five managed-delivery scenarios and 16 captured response contracts (`tmp/managed-learning-final.log`), including actual MP4 decoding/playback, unsupported/malformed media rejection and both author/learner browser flows. All 39 existing API, form, admission-course and player tests passed (`tmp/managed-learning-regression.log`). The focused existing course/assessment/gradebook/fees browser flow passed (`tmp/managed-learning-browser-regression.log`; six unrelated browser scenarios were skipped). The 111 existing live core API exchanges and all 241 route contracts passed validation. Modified PHP/JavaScript passed syntax checks; screenshots under `tmp/managed-learning-qa` were visually inspected. No real provider meeting, provider recording, mandatory-antivirus deployment, full accessibility certification or production load capacity was verified.

Learning navigation: **Content** contains lessons and uploaded materials, **Learners** contains author enrollment controls, **Assessments** contains quizzes/assignments/gradebook, **Live classes** contains external classroom scheduling/joining, **Boards** contains whiteboard sessions, and author **Settings** contains visibility, instructor assignment and native content packages. Tabs load assessment and delivery lists when opened. Course outlines still load the authorized module/lesson data as one bounded response. Learner views omit author-only tabs.
