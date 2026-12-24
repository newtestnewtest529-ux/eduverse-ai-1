# Education platform experience and AI rollout

## Product direction

Aim for successful tasks with little training, rather than claiming a universally best theme. Measure first-workspace setup completion, time to first enrollment/session/course, validation failures, support requests, keyboard usability, and mobile task completion with real institute staff and learners.

The current foundation includes role-scoped navigation, subscription-gated modules, deferred module loading, guided setup, confirmed saves, attendance prerequisites, and centrally styled controls. Existing forms still use compatibility adapters; a complete native React component migration remains open.

## Workspace appearance controls

Owners and workspace admins use Appearance to save a workspace-wide palette, spacing, and text size. Approved palettes avoid unrestricted CSS or script injection and preserve essential controls. Settings are tenant-scoped, revision-protected, and audited. Members receive the effective settings when loading the admin panel.

Basic includes violet, comfortable/compact spacing, and standard/larger text. Active Growth, Enterprise, trial, and existing full-access grants enable ocean, forest, and slate palettes. On expiry, the effective palette returns to violet while preserving saved preferences. Accessibility options remain available. This is a theme capability attached to the plan, not a purchase flow or user-role permission grant.

The versioned API is GET/PUT `/workspace/theme`. GET is available to authenticated workspace members; PUT requires owner/admin permissions. Unknown properties, raw CSS, unsupported values, and stale revisions are rejected. Existing logo/contact settings stay in Institution profile. Per-module arbitrary CSS, public-site branding, uploads, automatic billing, and shared configurable dashboard layouts are not included in this first theme implementation.

## Make adoption easier

1. Keep one primary action per task, plain field labels, useful examples, and prerequisites adjacent to the action.
2. Show required fields early; reveal optional advanced settings only when relevant. Preserve entered data on validation failure.
3. Confirm saves only after server success. Distinguish a successful save from a failed refresh, and offer an explicit next action.
4. Use consistent status language, progress indicators, search, empty states, keyboard focus, and reliable mobile controls.
5. Test end-to-end journeys with school, coaching, and training-center staff before adding more navigation or configuration choices.

The design should be evaluated against [WCAG 2.2](https://www.w3.org/TR/wcag/), including contrast, focus, target size, and consistent help. Curated palettes and minimum button sizes are useful foundations, not proof of full WCAG conformance.

## AI priorities: planned, not shipped

1. **Setup helper:** explain the current screen and identify missing setup records using authorized workspace data. Link to the correct action; do not change records automatically.
2. **Teacher drafting:** prepare lesson outlines, question drafts, rubrics, and announcements from teacher-supplied material. Require review before publication.
3. **Learner assistance:** explain approved course material with source references, language support, and hints that support learning instead of completing assessments.
4. **Operational summaries:** summarize attendance patterns and missing submissions with underlying records available for review. Avoid labelling learners or making autonomous consequential decisions.
5. **Personalized next steps:** suggest practice from demonstrated gaps, with teacher control and explainable reasons.

Before release, implement a provider adapter, tenant permissions, consent and retention controls, source grounding, evaluation datasets, prompt-injection resistance, rate limits, subscription usage budgets, audit trails, and cost reporting. Keep grades, payments, admissions decisions, and publication under human control. Follow the human-centred approach in [UNESCO's guidance on generative AI in education](https://www.unesco.org/en/articles/guidance-generative-ai-education-and-research).

No external AI requests, student-data transfers, automatic grading, or provider billing integrations were added by the theme work. A mock prompt demonstration does not constitute a production AI feature.

## Workflow audit boundaries

Validation on 29 November 2026: the browser suite passed 25 of 26 checks on its full run; the remaining reservation check passed after changing its reload readiness to DOMContentLoaded (subsequent assertions still wait for the actual controls). API coverage and live payload checks passed for 181 operations and 111 payload exchanges. A final API run passed 18 of 19 checks; the public application upload check hit the existing HTTP 429 throttle after repeated runs. That check passed in the preceding run. Rate limiting was retained, so this is not an all-green final API run. Deployment administrator permissions passed with the Compose fixture enabled.

The automated workflow suite covers authentication/recovery, deployment operations, school and institute setup, attendance, admissions, teaching access, learning/assessments, report cards and printing, family access, Finance, Library, reminders, dashboard functions, setup feedback, and theme grants. It does not establish that every possible scenario, production load, legal requirement, or accessibility criterion is covered. Real-user task testing and production deployment checks remain necessary.

The local Linux Compose app uses four PHP CLI server workers so concurrent asset/API requests do not all depend on one development-server process. This is a local test configuration; production still needs a proper web-server/PHP-FPM deployment. See the [PHP server documentation](https://www.php.net/features.commandline.webserver).
