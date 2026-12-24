# Native course content import and export

Open **Learning**, choose a course, then select **Settings** and use **Course content import and export**. Current course instructors and workspace owners/admins can transfer their authorized teaching content. Learners cannot use these administrative APIs.

## Export

Click Export course content to download `course-content.eduverse.json`. A consistent database snapshot preserves course title/description, ordered modules and ordered text, HTTPS-resource and rich-practice lessons. Source publication flags and database positions/IDs are not transferred; array order describes the teaching sequence.

Private video lessons become `video_placeholder` entries with instructions to upload an authorized file and reattach it. The export does not read or include video binaries, course materials, assignments, quizzes, enrolled users, progress, grades, custom-record forms or scheduled classroom/provider links. Authored resource URLs and text are retained as teaching content: inspect sharing rights and any sensitive information embedded in those values before distributing a file. This is a teaching-content package, not a full institutional backup or a secret-redaction service.

The source must have at least one module. Packages are bounded to 8 MB, 100 modules and 500 total lessons. Larger courses must be split before export; archives and media bundles are not produced.

## Review and import

1. Choose the destination course. A fresh course with no modules is supported; the destination title, description and visibility are retained.
2. Click Import course content, choose a native v1 JSON file, then Preview content import. Validation and preview do not change the course.
3. Read the destination, source package, module/lesson counts and any video-placeholder/external-resource notices. Expand Modules to add to review the module titles and lesson counts.
4. Confirm the reviewed draft import, then click Import draft modules. Controls are frozen while saving to avoid changing a reviewed file during its request.
5. The server appends new modules after existing positions. All imported lessons are drafts, including lessons originally published in the source. Video placeholders become draft text instructions; reattach a new upload through the Managed video editor after reviewing rights/content.
6. Review each imported lesson and publish intentionally. Draft-only modules are excluded from learner outlines as well as the learner navigation. Existing enrollments, lesson completion and original content are retained.

Import does not replace/merge existing modules, rename the destination, assign users or copy provider settings. An empty module can be imported as a syllabus placeholder. Source module numbering gaps are normalized to sequential new positions. A destination without sufficient remaining module positions rejects the operation before writes.

## Consistency and retries

- The preview returns a review token for the current destination course/module layout. Changes to that layout or relevant course metadata require a new preview. Existing lesson edits do not need to block an append that does not overwrite them.
- The import revalidates the complete package; a preview is not permission to bypass payload validation. Unknown fields such as source tenant/user IDs or lesson publication flags are rejected. Unsupported raw video references, unsafe resource schemes and invalid practice blocks are rejected.
- Module/lesson writes, the receipt and audit event share a transaction. Invalid trailing content cannot leave earlier modules imported. The operation uses the existing tenant delivery lock, current course authorization and locked module reads.
- Identical requests with the same request key return the original receipt, even after its first response is lost. Reusing a key for changed content/review details conflicts.
- A normalized package is imported only once per destination course. A different request key or another preview does not add another copy. Property ordering/formatting differences do not defeat normal package identity. Deliberately changed package contents are a distinct package; this is not semantic text deduplication.
- Receipts store created module IDs, counts and a timestamp rather than a second copy of the lesson content. A historical receipt is not a rollback/overwrite operation. Course deletion cascades its receipts.

## Native JSON v1

```json
{
  "format": "eduverse.course",
  "version": 1,
  "title": "Foundation teaching",
  "description": "A reusable introductory module",
  "modules": [
    {
      "title": "Start here",
      "lessons": [
        {
          "title": "Introduction",
          "content_type": "text",
          "content": "Welcome to the course."
        }
      ]
    }
  ]
}
```

Allowed lesson types are `text`, `resource`, `blocks` and `video_placeholder`. `blocks` content is a JSON-encoded block list using the same validated heading/paragraph/callout/practice format as the lesson editor. No arbitrary HTML, scripts, executable embeds, file paths or archive extraction are supported. Practice remains ungraded. Native JSON is not SCORM, H5P or LTI interoperability; standards-based package support remains separate work.

## API and implementation

- `GET /api/v1/learning/courses/{courseId}/content-package`: authorized content package plus summary.
- `POST /api/v1/learning/courses/{courseId}/content-import/preview`: `{package}`; returns summary, package hash and destination review token without content writes.
- `POST /api/v1/learning/courses/{courseId}/content-import`: `{package, review_token, request_key, confirmed: true}`; returns receipt ID, created module IDs and draft counts.

Requests remain tenant scoped; a user may intentionally share an exported package with another institution, whose authorized instructor must import it into their own course. No source IDs or permissions grant access in the destination. The preview/import transport bound is 8 MB plus 4096 bytes of review metadata. Request keys use the existing 8-64-character safe-key format.

Migration `000072` adds per-course request/package uniqueness and receipt storage. All 244 versioned API operations are documented. Generate these additions with `python scripts/document-course-packages.py`; the updated learning-progress generator also documents omitted draft-only learner modules.

## Verification

`tests/course-packages.test.mjs` covers ordered round trips, rich-content preservation, video placeholders, excluded system/provider data, fresh empty destinations, bounded module positions, invalid trailing lessons, unsafe links, unknown/private fields, raw video references, oversized requests, stale target previews, author/tenant boundaries, concurrent sessions, normalized retry identity and duplicate prevention. It also checks retained learner completion and omitted draft-only modules.

The 390-pixel browser workflow downloads an actual package, previews it without writes, explicitly confirms and imports it, then simulates a committed import with a lost response and retries without duplicate modules. Related player/media/classroom and existing API/browser regressions establish compatibility; these checks do not establish standards interoperability, unrestricted course size or production load capacity.

Local release evidence (29 November 2026): all 12 course-package/player/managed-delivery scenarios passed in `tmp/course-packages-release.log`, including five package scenarios and 14 captured package response contracts. All 19 existing API tests passed in `tmp/course-packages-api-final.log`, and the focused existing author/learner assessment/gradebook/fees browser workflow passed in `tmp/course-packages-browser-final.log` (six unrelated browser scenarios were skipped). The 111 live core payload exchanges passed; all 244 routes have matching contracts. Modified PHP/JavaScript passed syntax checks, and the mobile import review screenshot was visually inspected (`tmp/course-packages-qa/import-mobile.png`). The complete historical browser suite, standards interoperability and production load capacity were not verified.
