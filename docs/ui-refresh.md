# UI refresh

The public homepage now introduces the product with a school/institute sample switcher. All displayed preview numbers are labelled fictional and illustrative; working sample links continue to the existing demo workspaces. The previous classroom-photo hero is replaced with this product preview. Default public and admin accents use violet, with quieter surfaces and consistent spacing. Customer-selected workspace palettes, density and large text settings remain in effect.

The admin sidebar uses small decorative SVG icons while retaining text labels, section collapse controls, search, role filtering and subscription filtering. Completed setup is a compact status row with expandable review. The overview keeps four role-authorized metrics visible, retains every other permitted metric under More workspace metrics, and exposes nonzero attendance/grading/admission tasks as pending-work shortcuts. Metrics remain the existing server counts; no trend percentages or synthetic operational data are added.

## Learning sections

- Content: modules, lesson player and course materials. Add module is the main author action.
- Learners (authors): individual and class/batch enrollment actions. This tab does not add a new roster API or learner management capability.
- Assessments: assignments, quizzes when entitled, and the author gradebook.
- Live classes: scheduled external provider meetings and authorized learner join actions.
- Boards: saved whiteboards and instructor create/open actions.
- Settings (authors): visibility, manager instructor assignment and native content packages.

Tabs support arrow keys, Home/End, roving focus, and associated tabpanel labels. The selected tab is retained for each course during the current page session and after editor saves; page reload starts from Content. Assessment lists are fetched on first opening the tab, delivery lists on their relevant tabs, and material lists when their disclosure opens. Course outlines still fetch authorized module/lesson data in one response. Returning to an already loaded tab reuses its view. Failed assignment loads include a retry action. Agenda and overview activity links open the corresponding tab before focusing the target lesson, assignment or quiz. Leaving Content releases private video blobs.

Digital boards have a Focus board toggle that expands the dialog and collapses session/background properties. Pointer drawing, save/conflict handling and private exports continue to use the existing board APIs. Native JSON exports retain drawing data and background references; PNG exports include visible background pixels. Conferencing recording and collaborative drawing remain pending.

## Checks and limits

`tests/ui-refresh.test.mjs` checks actual lazy network requests, keyboard tab navigation, enrollment controls, saving in Settings and desktop/mobile layout. Existing browser workflows now explicitly select course sections when opening enrollment, assessment and gradebook controls. Homepage checks include sample switching, public demos, sign-in/registration, preview enlargement, reduced motion, 320/390/768/1440-pixel layouts and automated accessibility checks. Existing board, attachment, learning player, package, dynamic-form, setup, subscription and role tests cover affected workflows.

No API routes or database migrations were added by this UI refresh. All 255 existing versioned routes still match OpenAPI. This work does not establish full accessibility certification or support every possible device/browser. Screenshots from local checks are in `tmp/ui-refresh-qa/`.

Final local release checks on 2026-11-29: all 10 board/tab/dashboard/setup/theme checks pass (`tmp/ui-refresh-release.log`) and all seven end-to-end browser scenarios pass (`tmp/ui-refresh-browser-release.log`), including public accessibility, demos, platform access, attendance/admissions, batch enrollment, coursework, quizzes, grading and fees. The earlier affected-module runs also passed managed delivery, native packages, assignment files, learner progress, platform overview and dynamic-form checks; their initially failing board status-text and old tab-location expectations were corrected and verified in the final runs.

## Landing first-impression refinement

The landing page now uses a midnight background, lavender headline and primary actions, a subtle static grid, layered interactive sample preview and a classroom image accent. The headline is “One workspace. More room to teach.” Introductory text still identifies schools, coaching institutes and training centers. Browser-access and role-access labels describe implemented capabilities; illustrative numbers remain explicitly fictional. The classroom image is editorial imagery, not a customer testimonial. Its layer stays clear of product-demo controls.

The hero adapts to a single column on smaller screens. Entry and hover motion respects reduced-motion preferences. Public product definitions, visible/structured FAQs, canonical metadata, robots and sitemap behavior are retained. Final verification: all three public browser scenarios pass (`tmp/landing-impact-browser-release.log`) and all four GEO scenarios pass (`tmp/landing-impact-geo.log`). Screenshots: `tmp/landing-impact-desktop-final.png` and `tmp/landing-impact-mobile-final.png`. Conversion or engagement gains have not been measured.
