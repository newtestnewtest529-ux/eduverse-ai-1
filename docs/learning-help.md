# Private lesson questions

Migration 000079 adds an API-first learning-support workflow. This extends the core Learning module and does not require a paid add-on. It is a private learner/course-team conversation, not a public community forum or a live chat service.

## User journey

Learners can open **Learning → Lesson questions**, use the Overview support card, or choose **Ask about this lesson** in the course player. They select an available lesson, give the question a short title, explain what they tried, and optionally attach a screenshot. The question appears as **Waiting for teacher**.

Course instructors see only questions for courses they own. Workspace owners/admins oversee questions in their own workspace. A staff reply changes the state to **Waiting for learner**. A learner follow-up returns it to **Waiting for teacher**. The learner or a workspace manager can resolve or reopen a question; instructors cannot close it on the learner's behalf. Resolved conversations stay readable. Replying requires reopening first.

The dashboard shows waiting counts and conversations with unread messages. These are support workflow counts, not learning achievement or attendance. Opening a conversation records the last message actually returned to the UI. Read receipts are per viewer; one instructor's read does not hide activity for a manager. Older receipts cannot hide newer messages. Refresh questions/conversation retrieves new activity; this release does not provide push, WhatsApp, email notifications, or automatic live polling for questions.

## Permissions and retention

Every list, read, reply, state change, read receipt and image download checks current workspace and course access. Learners see their own conversations only and require current enrollment, a published course, and an available published lesson. Another learner, guardian, unrelated teacher or workspace cannot read the conversation or its images. Losing enrollment or course visibility withdraws learner access; authorized course staff retain oversight. An instructor change changes staff access.

Messages are plain text rendered without HTML interpretation and are retained as a conversation history. They cannot be edited or deleted individually in this release. Deleting the lesson/course removes the associated conversations and image storage through foreign-key cascades. A configurable retention/moderation policy remains future work. Question content and images are not sent to an AI provider.

## Validation and reliability

Titles: 1–120 characters. Message text: 1–2,000 characters. An optional PNG/JPEG screenshot is limited to 2 MiB and 8 megapixels, validated from its actual contents and re-encoded to PNG without source metadata. The processed image must also fit 2 MiB. Images are authenticated, non-cacheable and included in the existing shared 250 MiB workspace quota. Storage-full errors preserve the draft and still permit text-only replies.

Each learner can have 50 unresolved questions; each conversation holds at most 100 messages. Thread pages contain 20 entries; lesson choices contain 25. At the conversation limit, start another lesson question. Stable request keys prevent duplicate creation/replies, including concurrent retries and retries after a limit is reached. Reusing a key for different content fails. Writes serialize through the existing per-workspace delivery lock; current course rows are locked for write access checks. Revision conflicts preserve the draft so the user can refresh and retry intentionally.

The composer warns before leaving with an unsent draft. Drafts remain in memory during the open page, not durable offline storage. A browser crash or forced reload can lose an unsent draft. A failed refresh shows an error; it does not report a successful send. No guarantee of a staff response time is implied.

## Versioned APIs

All endpoints are under `/api/v1/learning/help` with bearer authentication and tenant headers:

- `GET /lessons`: paged accessible lesson choices.
- `GET /threads`: paged list, optional status filter, authorized summary counts.
- `POST /threads`: learner question with lesson_id, title, body, stable request_key and optional image data URL.
- `GET /threads/{threadId}`: thread context and chronological messages.
- `POST /threads/{threadId}/replies`: body, revision, stable request_key, optional image.
- `PUT /threads/{threadId}/status`: revision and resolved/waiting_teacher.
- `PUT /threads/{threadId}/seen`: last rendered message_id.
- `GET /threads/{threadId}/messages/{messageId}/image`: authorized sanitized PNG.

OpenAPI documents these eight operations; route coverage now includes 277 operations across the application. Native mobile clients can use the same API without the web UI.

## Verification

The feature suite covers instructor ownership, tenant/learner isolation, authentication, unpublished courses, revoked enrollment, validation, exact and conflicting retries, simultaneous replies, unread receipts, resolution/reopening, private screenshots, storage-full rollback/text fallback, pagination and both limits. A real browser journey covers asking from a lesson, teacher feedback, resolution/reopening, concurrent activity, draft recovery, and narrow-screen layout. Live successful JSON responses are validated against OpenAPI.

For local Windows environments with inherited proxy settings, `EDUVERSE_TEST_DIRECT_BROWSER=1` and `node --import ./tests/direct-local-browser.mjs --test ...` opt into direct loopback browser traffic. This is a QA-only preload and does not change application networking.

Release verification on 2026-11-30: all 5 feature scenarios passed, including the real browser screenshot-sharing journey and scoped WCAG 2 A/AA + WCAG 2.1 AA automated checks. All 192 captured successful support JSON responses passed schema validation. Twenty existing engagement/player/managed-learning/setup/core-browser regression scenarios also passed (25 total across the release checks). Route coverage passed all 277 operations; PHP syntax, React production build, and migration application passed. Desktop and 390-pixel learner screenshots were visually reviewed. Evidence is retained locally in tmp/help-final-verified.log, tmp/help-regressions.log and tmp/help-qa/. These checks cover the named scenarios, not every production environment or a complete manual accessibility audit.
