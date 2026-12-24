# Workflow guidance

Workspace owners and admins can expand “How to use this section” in 17 operational modules. Each guide explains the record being created, the intended sequence, and a verification step. Guidance is collapsed initially, resets when changing modules, and is rendered only after role and subscription access checks. It does not grant permissions or certify completion.

Important distinctions include learner profile versus enrollment, program versus batch, course catalogue versus learning content, invoice versus received payment, book versus physical copy, application versus admission, and saved results versus report publication. Existing setup checks also include subjects, with progress refreshed after subject saves.

These changes improve guidance; they do not establish that every workflow is free of defects. Next improvements should use observed task completion: preserve drafts across failures, add context-specific prerequisite actions to remaining empty states, and test keyboard/mobile journeys with real school and institute staff. Keep irreversible actions explicit and confirm saved data from the server.

## Completed setup and dashboard

Completed setup items leave the remaining-task list and are available under “View completed steps.” When the existing server-backed checklist becomes complete, its history closes automatically and the guide becomes a compact “Initial setup complete” summary. Users can reopen “Review completed setup” with touch or keyboard. Incomplete tasks and the recommended next action remain visible. This changes presentation, not the global-existence readiness checks documented in the workflow audit.

The Overview now presents grouped module shortcuts with plain descriptions, filtered by the signed-in role and enabled subscription modules. Existing role-specific priorities remain above the shortcuts. The duplicate legacy setup card is suppressed within the React portal. The shortcut total counts available sections; it is not a learner, revenue or operational performance metric.

The approach follows [GOV.UK Details guidance](https://design-system.service.gov.uk/components/details/): keep essential information visible and put supplementary detail behind an expander. Setup instructions are not restricted to hover tooltips; [W3C guidance](https://www.w3.org/WAI/WCAG21/Understanding/content-on-hover-or-focus.html) explains the extra interaction requirements for hover/focus content. This is not a full accessibility conformance claim.

`tests/setup-dashboard.test.mjs` verifies real API-backed final-step completion closes an already-open history, history can reopen, only unfinished steps appear in the remaining list, mobile layout fits, and learner shortcuts exclude administrator sections. Existing setup-save verification also passes. Desktop and mobile screenshots are retained in `tmp/dashboard-qa`.
