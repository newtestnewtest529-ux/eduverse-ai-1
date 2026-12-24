# Private assignment attachments

Learners open **Learning > Course > Assignment > Submit work / Submit revision**. The answer dialog supports text, up to three attachments, or both. The web client loads the latest own answer before editing and supplies its version when saving.

## Learner workflow

1. Enter answer text if needed. A file-only answer is supported.
2. Choose a PDF, plain UTF-8 text, PNG/JPEG or WebP file, then click Upload answer file. Each original and processed file is limited to 4 MB; PDFs use the existing sanitization pipeline and are limited to ten normal-sized pages. Images are decoded, resized/reencoded using the existing private-upload policy.
3. Uploaded files remain private drafts. Select up to three files, then save the answer. Choosing a file without uploading it is not silently ignored: save asks the learner to finish uploading or clear the selection.
4. After submission, download the current attached files from the assignment. Submitting a revision can retain, add or omit files. Omitting a previously submitted file from a new version does not remove it from historical versions.
5. Discard upload removes only an unused owned file. Up to ten unused uploads are allowed per learner/assignment. Files used by any submitted version cannot be discarded through this endpoint.
6. After grading or the deadline, Review attachments and unused uploads opens a read-only answer view. Current files remain downloadable and unused drafts can be discarded while course access remains valid. The answer cannot be changed. The normal Save control is restored when opening another editable assignment.

Uploads and previews do not create submissions or award marks. Submission requires nonempty text or at least one selected file. Uploading a file and saving an answer are separate operations; if answer validation/version checks fail, the uploaded draft remains available rather than disappearing.

## Instructor workflow and privacy

The current instructor or workspace manager opens Review submissions, expands a learner, then downloads files beside each numbered answer version. Grade submission continues using the existing version check, score bounds and feedback controls.

- A learner can access only their own files for an enrolled, available assignment in a published course. Another learner, foreign workspace or unrelated instructor cannot access the bytes by guessing an ID.
- Instructors/managers cannot download a learner's unsubmitted private uploads. They gain download access only after a file is retained with a submitted version in their authorized course.
- Submitted files remain protected even when a later answer version omits them. File IDs from another learner or another assignment cannot be attached.
- New reads recheck current course access. Archiving a course stops new learner downloads; authorized course staff retain access for review. Previously downloaded files cannot be remotely revoked.
- File retention here is submission-version retention within the course/submission lifetime. It is not an institutional offboarding, legal retention or full backup policy. Archived-course cleanup and broader lifecycle controls need an explicit policy.

## Answer consistency

The web client sends `expected_version` (zero for a new answer). A changed answer from a stale editor is rejected instead of replacing newer text/files. Identical current text/file sets return the existing version, preventing duplicate revisions during normal retries. Assignment locks and the shared delivery lock serialize uploads, file attachment/deletion and answer changes.

Grade/deadline checks remain enforced, including on retries after an assignment closes. Reload the assignment to inspect its stored version if a response is lost across that boundary. Graded answers cannot be changed by learners. Existing grading refuses a stale submission version.

Older text-only API clients can omit `attachment_ids`; that retains the current file set rather than silently dropping attachments they did not know about. Explicit `attachment_ids: []` omits files from the next revision. Legacy clients that omit `expected_version` retain the earlier serialized revision behavior; native/offline clients should supply it to avoid lost edits.

## Storage and processing

Assignment files share the fixed 250 MB workspace learning quota with managed course videos/materials. The course-assets storage indicator now counts both categories, without revealing private answer filenames. Quota writes use the same tenant delivery lock to avoid races. These are bounded local product limits, not measured enterprise capacity or commercial subscription metering.

Files are stored privately in MySQL, not public web paths. MIME/extension/content checks, raster image processing, PDF rebuilding and the existing optional ClamAV configuration apply. `EDUVERSE_LEARNING_REQUIRE_SCAN=true` requires a configured working scanner and fails closed when unavailable. A configured scanner deployment was not verified in local tests. Files used by course content packages remain excluded from those exports.

Upload keys make identical original-file retries return the same draft while that file exists; changed content with the same key conflicts. Discarding a file also removes its upload-key record. No automatic deletion policy is introduced for old unused uploads.

## Versioned APIs

- `GET /api/v1/learning/assignments/{assignmentId}/files`: current own answer/version, current attachments, up to ten unused uploads and whether submission remains open.
- `POST /api/v1/learning/assignments/{assignmentId}/files`: multipart file and stable `request_key`, learner-only while the assignment accepts revisions.
- `GET /api/v1/learning/assignment-files/{id}/content`: authorized private download.
- `DELETE /api/v1/learning/assignment-files/{id}`: discard an owned unused file.
- Existing `PUT /learning/assignments/{id}/submission` adds `attachment_ids` and optional `expected_version`; text may be empty when at least one file is selected.
- Existing learner assignment lists include current attachment metadata. Instructor submission history includes per-version attachment metadata, fetched in a grouped query rather than one file query per historical version.

Migration `000073` creates file storage and submission-version associations. OpenAPI now covers 248 registered operations. Run `python scripts/document-assignment-files.py` after any generators that replace coursework contracts.

## Verification

`tests/assignment-files.test.mjs` covers draft privacy, cross-learner/tenant/assignment denial, upload type/size/count checks, shared quota accounting, upload retries, text-plus-file and file-only answers, stale edits and concurrent retries, legacy file retention, historical downloads, deletion protection, grading/deadlines and archived-course access. The mobile browser workflow covers choosing without uploading, missing answer selection, upload/submit/download, instructor version download, read-only draft cleanup and restored Save behavior in a later editable answer.

Local release verification (29 November 2026): all 20 form/drag/attachment tests passed (`tmp/drag-attachments-release.log`), including four attachment scenarios and 33 captured assignment response contracts. All 31 existing API, managed-media, content-package and player tests passed (`tmp/attachments-learning-regression.log`). The focused existing course/assessment/grading/fees browser scenario passed (`tmp/attachments-browser-regression.log`; six unrelated browser scenarios were skipped). All 111 live core exchanges and 248 route contracts passed. Modified PHP/JavaScript passed syntax checks; the mobile upload screenshot was visually inspected (`tmp/assignment-files-qa/mobile-upload.png`). Production load, configured antivirus availability and the complete historical browser suite were not verified.

In the refreshed Learning workspace, select **Assessments** to open assignments, quizzes and the course gradebook. Assessment lists are requested when that tab is first opened.
