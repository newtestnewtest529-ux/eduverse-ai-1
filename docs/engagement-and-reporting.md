# Learning engagement and platform reporting

Implemented with migrations 000076–000078. The versioned API contract covers 269 operations. Existing broader academic-platform gaps remain tracked separately.

## Platform reporting

Only server-provisioned platform operators can inspect all workspaces or change their usage classification. Classification is explicit: production, test, demo, or unclassified; existing records stay unclassified until reviewed. Changes require a reason and revision and are audited. They do not delete data or change access.

The reporting scope filters directory records, totals, breakdowns, and institution outstanding balances consistently. Text search affects the directory only. Global overview queries use one repeatable-read snapshot. A failed refresh labels cached figures as stale. Accounts seen in 30 days means authenticated session activity, not learning time. Access-active workspaces and recently used workspaces are separate measures.

Growth/enterprise allocations with current grants are plan allocations, not proven payments. Verified paying institutions is null because payment-provider reconciliation is not implemented. Institution fee balances remain separated by currency and do not represent platform revenue.

## Learner progress

Student Overview shows an optional target of 1–30 lessons for the workspace-local Monday–Sunday week, the next unfinished available lesson, and the latest five graded assignments with written feedback. Completion counts use actual completion timestamps and currently visible, published, enrolled content. Archiving content can reduce the count. Targets are not grades or attendance.

GET learning/growth supplies week_start and revision; PUT learning/weekly-goal requires both. A week rollover or conflicting edit requires refresh. Identical retries are safe. Completed visible lessons expose a private reflection of up to 1,000 characters. Only that learner can read or edit it; blank text clears it. Losing course access removes reflection access. There is no manager reflection viewer.

## Daily Spark and editorial control

Workspace owners/admins manage Inspiration studio. Platform operators additionally manage Platform inspiration. Student and teacher feeds support language selection, save, dismiss, restore, and paging. Audience checks apply on every read. No content is automatically seeded, and participation is optional.

Posts support draft, published, archived, UTC start/end schedules, and revision checks. Today excludes expired content. A previously saved published item can remain available after expiry, including its media; a new viewer cannot save an expired item. Archiving withdraws access even for saved items. Platform posts are shared; workspace posts stay in their workspace. Creation receipts survive deletion, so delayed retries cannot resurrect deleted content.

## Video, privacy, and publication

Editors select an existing inspected managed video from an authorized course in their own storage workspace. The studio copies it independently and requires rights confirmation, a rights note, plain WebVTT captions, and a transcript. Video storage shares the existing 250 MiB workspace quota. Deleting the source material does not break the copied post. Removing a post frees its media storage. The original storage owner must replace a shared platform video's source; authorized operators can still edit or withdraw its metadata.

Private video and captions require authenticated audience/course-independent post access. Native controls load media on request, without autoplay; byte ranges are supported. Viewing a Spark never grants lesson completion or attendance. Caption syntax is checked; editorial accuracy remains the publisher's responsibility.

Only a published, currently scheduled platform product tour is public. Product tours have audience all and require a video before publication. Landing markup and VideoObject metadata appear only while such a tour exists. Public media uses /product-tour/{id}/video and /captions; those URLs reject private Sparks and draft/archived tours. Anonymous metadata is available at GET /api/v1/public/product-tour. Local indexing remains disabled by default.

## Verification and remaining scope

Automated coverage exercises local-week boundaries, rollover and stale revisions, real progress, reflection privacy, grading feedback navigation, scheduling, teacher audiences, tenant isolation, saved expiry, media byte ranges, publication/withdrawal, deletion receipts, quota compatibility, mobile interactions, stale reporting, and classification filters. OpenAPI response validation accompanies the new JSON exchanges.

No verified platform billing/revenue, third-party motivational library, automated caption authoring, AI-generated encouragement, live-conference recording, or native mobile application is implied by this release. Public video publication remains an explicit administrator action after editorial review.

Final local verification on 2026-11-29: 21 affected-feature tests plus 8 core browser/setup tests passed (29 total). New engagement exchanges passed 45 response-contract validations; route coverage passed all 269 operations. React production build, PHP syntax checks, and migration application passed. Desktop studio and narrow learner/platform screenshots were visually reviewed. Logs are retained locally in tmp/engagement-final-tests.log and tmp/engagement-browser-final.log. This verifies the tested scenarios, not every possible production environment.

Landing video publication update: the approved 81-second fictional-sample walkthrough is now bundled as public site media and displayed below the hero, with a hero shortcut, captions, transcript, and VideoObject metadata. An active published platform-editor tour replaces this default; withdrawing that override restores the bundled walkthrough. The bundled media is public site content, independent of private workspace posts. Playback/caption/mobile checks and all four GEO checks passed.

Narration update: the bundled landing walkthrough now runs 114.85 seconds with a gentle synthetic English voice (Microsoft Zira), synchronized captions, and the full narration transcript. It covers setup, learning delivery, attendance, forms/admissions, offline fees, role access, platform oversight, and optional learner engagement. No autoplay. Source narration is scripts/product-tour-narration.json; synthesize-product-tour.ps1 and render-voiced-tour.py reproduce the narration/edit locally using the retained silent source.

Hindi and Marathi walkthroughs (2026-11-30): the bundled landing player now offers English / हिन्दी / मराठी controls. Native-language neural voices are hi-IN-SwaraNeural and mr-IN-AarohiNeural, generated with isolated edge-tts 7.4.1. Both localized edits run approximately 116.15 seconds and reuse actual fictional public demo screens. Each has its own narration, captions and transcript. Selecting a language stops playback and requires an explicit play action. Six landing playback/language/GEO checks passed. These are synthetic narrators, not human voice recordings; no independent native-speaker certification is claimed. Scripts and narration text are retained under scripts/product-tour-localizations.json, synthesize-localized-tour.py and render-localized-tour.py.

Marathi editorial revision: replaced literal wording with a shorter conversational Marathi script, clearer brand pronunciation, a welcoming opening, and a more natural closing. Native Aarohi narration uses near-normal pacing (approximately 1.06 final timing adjustment instead of 1.19 previously), with regenerated matching captions/transcript. The public Marathi media URL includes a revision marker to avoid stale playback. English and Hindi media are unchanged. This is synthetic narration; native-speaker listening certification is not claimed.
